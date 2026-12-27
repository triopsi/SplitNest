<?php

namespace Tests\Feature;

use App\Filament\Pages\SavingsOverview;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Models\User;
use App\Services\AccountBalanceForecast;
use App\Services\CloseMonth;
use App\Services\HouseholdBackup;
use App\Services\ResetBudgetCarryover;
use App\Services\SettlementCalculator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/** Dated resets release only opening reserves and retain historical receipts, closings and future funding. */
class BudgetCarryoverResetTest extends TestCase
{
    use RefreshDatabase;

    /** Authenticate an administrator for confirmed carryover mutations. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** Create a recurring receipt whose unspent balance can be carried and reset.
     * @return array{Budget, Participant}
     */
    private function pot(): array
    {
        $person = Participant::create(['name' => 'Alex']);
        $budget = Budget::factory()->create();
        Income::create(['name' => 'Saving', 'participant_id' => $person->id, 'budget_id' => $budget->id, 'amount_cents' => 1000, 'start_month' => '2027-01', 'interval_months' => 1]);

        return [$budget, $person];
    }

    /** Reset February between January and March, then undo the reset.
     * Expects January unchanged, February's own receipt retained and March to carry the new balance.
     */
    public function test_reset_is_dated_idempotent_and_reversible(): void
    {
        [$budget] = $this->pot();
        $service = app(ResetBudgetCarryover::class);
        $service->reset($budget->id, '2027-02');
        $service->reset($budget->id, '2027-02');

        $reports = app(SettlementCalculator::class)->calculateMany(['2027-01', '2027-02', '2027-03']);

        $this->assertSame([1000, 1000, 2000], array_map(fn (array $report): int => $report['budgets'][0]['closing_cents'], array_values($reports)));
        $this->assertSame(0, $reports['2027-02']['budgets'][0]['opening_cents']);
        $this->assertTrue($reports['2027-02']['budgets'][0]['carryover_reset']);
        $this->assertSame(['2027-02'], $budget->fresh()->carryover_resets);
        $this->assertDatabaseCount('incomes', 1);
        $service->undo($budget->id, '2027-02');
        $this->assertSame(3000, app(SettlementCalculator::class)->calculate('2027-03')['budgets'][0]['closing_cents']);
    }

    /** Close January, reset February and add a February bill funded by that pot.
     * Expects only new receipts to fund the bill and the original January snapshot to stay immutable.
     */
    public function test_reset_preserves_prior_closings_and_limits_current_bill_funding(): void
    {
        [$budget, $person] = $this->pot();
        $closing = app(CloseMonth::class)->close('2027-01', auth()->id());
        $snapshot = $closing->snapshot;
        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-02');
        Expense::create(['name' => 'Bill', 'payer_id' => $person->id, 'budget_id' => $budget->id, 'amount_cents' => 1500, 'start_month' => '2027-02', 'interval_months' => 0, 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]]]);

        $report = app(SettlementCalculator::class)->calculate('2027-02');

        $this->assertSame(1000, $report['expenses'][0]['budget_cents']);
        $this->assertSame(500, $report['expenses'][0]['uncovered_cents']);
        $this->assertSame($snapshot, $closing->fresh()->snapshot);
    }

    /** Try to alter the carryover of a month with a later frozen statement.
     * Expects a validation error and no reset ledger to be persisted.
     */
    public function test_future_closings_block_reset_and_undo(): void
    {
        [$budget] = $this->pot();
        app(CloseMonth::class)->close('2027-03', auth()->id());

        foreach (['reset', 'undo'] as $method) {
            try {
                app(ResetBudgetCarryover::class)->{$method}($budget->id, '2027-02');
                $this->fail('Frozen carryover was altered');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('month', $exception->errors());
            }
        }
        $this->assertNull($budget->fresh()->carryover_resets);
    }

    /** Use the new savings shortcuts and confirmed reset/undo actions.
     * Expects current-month totals to change and month navigation to cross December correctly.
     */
    public function test_savings_navigation_and_confirmed_actions_update_balances(): void
    {
        [$budget] = $this->pot();
        $page = Livewire::test(SavingsOverview::class, ['month' => '2027-02']);
        $page->assertViewHas('total', 2000)->callAction('resetCarryover', arguments: ['budget' => $budget->id])
            ->assertHasNoActionErrors()->assertViewHas('total', 1000)->assertSee(__('funding.savings.reset_applied'));
        $page->callAction('undoCarryoverReset', arguments: ['budget' => $budget->id])->assertHasNoActionErrors()->assertViewHas('total', 2000);
        $page->call('selectMonth', '2027-12');
        $this->assertSame('2028-01', $page->instance()->monthNavigation['next']);
        $page->call('selectMonth', '2028-01')->assertSet('month', '2028-01');
    }

    /** Revoke admin rights after opening the overview and submit an existing reset action.
     * Expects HTTP 403 and no reserve mutation.
     */
    public function test_revoked_administrator_cannot_reset_reserves(): void
    {
        [$budget] = $this->pot();
        $page = Livewire::test(SavingsOverview::class, ['month' => '2027-02']);
        auth()->user()->update(['is_admin' => false]);

        $page->callAction('resetCarryover', arguments: ['budget' => $budget->id])->assertForbidden();

        $this->assertNull($budget->fresh()->carryover_resets);
    }

    /** Restore a backup containing two dated resets for the same pot.
     * Expects both boundaries and future reserve calculations to survive the round trip.
     */
    public function test_multiple_resets_survive_backup_and_restore(): void
    {
        [$budget] = $this->pot();
        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-02');
        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-04');
        $path = tempnam(sys_get_temp_dir(), 'reset-backup-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            app(HouseholdBackup::class)->importFromZip($path);

            $this->assertSame(['2027-02', '2027-04'], Budget::sole()->carryover_resets);
            $this->assertSame(2000, app(SettlementCalculator::class)->calculate('2027-05')['budgets'][0]['closing_cents']);
        } finally {
            unlink($path);
        }
    }

    /** Reset a virtual reserve without making a bank transfer.
     * Expects the bank balance to remain unchanged while the released carryover becomes freely available.
     */
    public function test_reset_releases_reserved_cash_without_changing_the_bank_balance(): void
    {
        [$budget, $person] = $this->pot();
        $person->update(['account_balance' => '100', 'account_balance_month' => '2026-12']);
        $before = app(AccountBalanceForecast::class)->between('2027-02', '2027-02')['2027-02'][$person->id];

        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-02');
        $after = app(AccountBalanceForecast::class)->between('2027-02', '2027-02')['2027-02'][$person->id];

        $this->assertSame($before['balance_cents'], $after['balance_cents']);
        $this->assertSame(1000, $after['available_cents'] - $before['available_cents']);
    }

    /** Attempt to create invalid month boundaries or alter an already frozen target month.
     * Expects validation errors and no changes to the pot's stored reset ledger.
     */
    #[DataProvider('invalidResetMonths')]
    public function test_invalid_reset_months_are_rejected(string $month): void
    {
        [$budget] = $this->pot();

        try {
            app(ResetBudgetCarryover::class)->reset($budget->id, $month);
            $this->fail('Invalid reset month accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('month', $exception->errors());
        }
        $this->assertNull($budget->fresh()->carryover_resets);
    }

    /** Cover malformed dates and both supported calendar boundaries.
     * @return array<string, array{string}>
     */
    public static function invalidResetMonths(): array
    {
        return ['malformed' => ['not-a-month'], 'invalid month' => ['2027-13'], 'early' => ['1999-12'], 'late' => ['2101-01']];
    }

    /** Close a month containing a previously applied reset and try to undo it.
     * Expects rejection while the frozen reset and its exact reserve amounts remain unchanged.
     */
    public function test_reset_is_frozen_when_its_month_is_closed(): void
    {
        [$budget] = $this->pot();
        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-02');
        $closing = app(CloseMonth::class)->close('2027-02', auth()->id());

        Livewire::test(SavingsOverview::class, ['month' => '2027-02'])
            ->assertViewHas('closed', true)->assertDontSee('mountAction(\'undoCarryoverReset\'', false);
        try {
            app(ResetBudgetCarryover::class)->undo($budget->id, '2027-02');
            $this->fail('Frozen reset was removed');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('month', $exception->errors());
        }
        $this->assertSame(['2027-02'], $budget->fresh()->carryover_resets);
        $this->assertTrue($closing->fresh()->snapshot['budgets'][0]['carryover_reset']);
    }

    /** Supply malformed reset ledgers directly to the model boundary.
     * Expects validation errors before invalid reset metadata can enter the database.
     */
    #[DataProvider('invalidResetLedgers')]
    public function test_malformed_reset_ledgers_are_not_persisted(mixed $months): void
    {
        [$budget] = $this->pot();
        try {
            $budget->forceFill(['carryover_resets' => $months])->save();
            $this->fail('Invalid reset ledger accepted');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }
        $this->assertNull($budget->fresh()->carryover_resets);
    }

    /** Reject scalar, duplicate, noncanonical and out-of-range ledger entries.
     * @return array<string, array{mixed}>
     */
    public static function invalidResetLedgers(): array
    {
        return ['scalar' => ['2027-02'], 'duplicate' => [['2027-02', '2027-02']], 'malformed' => [['2027-13']], 'out of range' => [['2101-01']]];
    }

    /** Modify a reset ledger inside a backup while retaining a valid checksum.
     * Expects structural validation to reject the archive before replacing the current pot or receipts.
     */
    public function test_invalid_reset_metadata_in_backups_is_rejected_atomically(): void
    {
        [$budget] = $this->pot();
        $path = tempnam(sys_get_temp_dir(), 'reset-invalid-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            $zip = new ZipArchive;
            $zip->open($path);
            $rows = json_decode($zip->getFromName('budgets.json'), true);
            $rows[0]['carryover_resets'] = json_encode(['2027-13']);
            $json = json_encode($rows);
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            $manifest['checksums']['budgets'] = hash('sha256', $json);
            $zip->addFromString('budgets.json', $json);
            $zip->addFromString('manifest.json', json_encode($manifest));
            $zip->close();
            $budget->update(['name' => 'Current pot']);

            try {
                app(HouseholdBackup::class)->importFromZip($path);
                $this->fail('Invalid reset metadata imported');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }
            $this->assertSame('Current pot', $budget->fresh()->name);
            $this->assertNull($budget->fresh()->carryover_resets);
            $this->assertDatabaseCount('incomes', 1);
        } finally {
            unlink($path);
        }
    }

    /** Reset one pot while another pot receives money on the same account.
     * Expects only the chosen pot's opening reserve to be cleared.
     */
    public function test_reset_does_not_clear_other_pots(): void
    {
        [$budget, $person] = $this->pot();
        $other = Budget::factory()->create();
        Income::create(['name' => 'Other saving', 'participant_id' => $person->id, 'budget_id' => $other->id, 'amount_cents' => 2000, 'start_month' => '2027-01', 'interval_months' => 1]);

        app(ResetBudgetCarryover::class)->reset($budget->id, '2027-02');
        $balances = collect(app(SettlementCalculator::class)->calculate('2027-02')['budgets'])->keyBy('id');

        $this->assertSame(1000, $balances[$budget->id]['closing_cents']);
        $this->assertSame(4000, $balances[$other->id]['closing_cents']);
        $this->assertNull($other->fresh()->carryover_resets);
    }
}
