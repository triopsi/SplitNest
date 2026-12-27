<?php

namespace Tests\Feature;

use App\Filament\Pages\ParticipantMonth;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Filament\Widgets\MonthlyExpensesTable;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\AccountBalanceForecast;
use App\Services\ArchiveParticipant;
use App\Services\CloseMonth;
use App\Services\HouseholdBackup;
use App\Services\SettlementCalculator;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/** Monthly planning preserves actual bills, exact cents, frozen reports and observed account balances. */
class MonthlyExpenseDistributionTest extends TestCase
{
    use RefreshDatabase;

    /** Create an annual shared bill with optional overrides using the project's existing model convention.
     * @param  array<string, mixed>  $attributes
     */
    private function expense(Participant $payer, Participant $other, array $attributes = []): Expense
    {
        return Expense::create([
            'name' => 'Car insurance', 'payer_id' => $payer->id, 'amount_cents' => 60000,
            'start_month' => '2027-01', 'interval_months' => 12, 'monthly_distribution' => true,
            'split_mode' => 'equal', 'shares' => [['participant_id' => $payer->id], ['participant_id' => $other->id]],
            ...$attributes,
        ]);
    }

    /** An annual EUR 600 bill is planned at EUR 50 and settled at EUR 25 every month; billing remains annual. */
    public function test_annual_cost_produces_a_fixed_monthly_settlement_and_retains_due_dates(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        $expense = $this->expense($payer, $other);
        $reports = app(SettlementCalculator::class)->calculateMany(['2027-01', '2027-02', '2027-12', '2028-01']);

        foreach ($reports as $report) {
            $this->assertSame(5000, $report['total_expense_cents']);
            $this->assertSame([2500, 2500], array_column($report['participants'], 'share_cents'));
            $this->assertSame(2500, $report['transfers'][0]['amount_cents']);
            $this->assertSame($payer->id, $report['transfers'][0]['to_id']);
            $this->assertSame(60000, $report['expenses'][0]['billing_amount_cents']);
        }
        $this->assertSame(60000, $reports['2027-01']['expenses'][0]['billed_cents']);
        $this->assertSame(0, $reports['2027-02']['expenses'][0]['billed_cents']);
        $this->assertFalse($expense->appliesTo('2027-02'));
        $this->assertSame('2028-01', $expense->nextBillingMonth('2027-02'));
        $this->assertSame(60000, $expense->fresh()->amount_cents);
    }

    /** Opting out restores the existing EUR 600 due-month bill and no off-month settlement. */
    public function test_existing_due_month_accounting_remains_the_default(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        $expense = $this->expense($payer, $other, ['monthly_distribution' => false]);

        $this->assertFalse($expense->fresh()->monthly_distribution);
        $this->assertSame(60000, app(SettlementCalculator::class)->calculate('2027-01')['total_expense_cents']);
        $this->assertSame([], app(SettlementCalculator::class)->calculate('2027-02')['expenses']);
    }

    /** Fractional cents are distributed deterministically and each full cycle equals its bill, including cross-year cycles. */
    #[DataProvider('cycles')]
    public function test_cycle_rounding_never_creates_or_loses_cents(int $interval, int $amount, array $expected): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($payer, $payer, ['interval_months' => $interval, 'amount_cents' => $amount, 'start_month' => '2027-11', 'shares' => [['participant_id' => $payer->id]]]);
        $amounts = [];
        $cursor = Carbon::createFromFormat('!Y-m', '2027-11');
        for ($offset = 0; $offset < $interval; $offset++) {
            $month = $cursor->format('Y-m');
            $amounts[] = app(SettlementCalculator::class)->calculate($month)['total_expense_cents'];
            $cursor->addMonth();
        }

        $this->assertSame($expected, $amounts);
        $this->assertSame($amount, array_sum($amounts));
        $this->assertSame($expected[0], $expense->settlementAmountForMonth($cursor->format('Y-m')));
    }

    /** Cover every supported non-monthly interval, free prices and sub-cent equivalents.
     * @return array<string, array{int, int, list<int>}>
     */
    public static function cycles(): array
    {
        return [
            'quarterly' => [3, 100, [34, 33, 33]],
            'four-monthly' => [4, 499, [125, 125, 125, 124]],
            'half-yearly' => [6, 36000, [6000, 6000, 6000, 6000, 6000, 6000]],
            'annual one cent' => [12, 1, [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            'free' => [3, 0, [0, 0, 0]],
        ];
    }

    /** Monthly amounts respect inclusive end boundaries and a price effective between actual bills, without catch-up. */
    public function test_price_changes_and_end_boundaries_apply_in_their_calendar_months(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($payer, $payer, ['end_month' => '2027-03', 'shares' => [['participant_id' => $payer->id]], 'price_changes' => [['month' => '2027-02', 'amount' => '720']]]);
        $reports = app(SettlementCalculator::class)->calculateMany(['2026-12', '2027-01', '2027-02', '2027-03', '2027-04']);

        $this->assertSame([0, 5000, 6000, 6000, 0], array_column($reports, 'total_expense_cents'));
        $this->assertSame(72000, $reports['2027-02']['expenses'][0]['billing_amount_cents']);
        $this->assertSame(0, $reports['2027-02']['expenses'][0]['billed_cents']);
        $this->assertNull($expense->nextBillingMonth('2027-02'));
    }

    /** Every existing split strategy allocates the monthly equivalent, not the full annual bill. */
    #[DataProvider('splits')]
    public function test_all_split_modes_use_the_monthly_equivalent(string $mode, array $percentages, array $expected): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        foreach ([$payer, $other] as $index => $person) {
            Income::create(['name' => 'Salary', 'participant_id' => $person->id, 'amount_cents' => $index === 0 ? 100000 : 300000, 'start_month' => '2027-01', 'interval_months' => 1]);
        }
        $shares = [['participant_id' => $payer->id, 'percentage' => $percentages[0]], ['participant_id' => $other->id, 'percentage' => $percentages[1]]];
        $this->expense($payer, $other, ['split_mode' => $mode, 'shares' => $mode === 'personal' ? [$shares[0]] : $shares]);

        $report = app(SettlementCalculator::class)->calculate('2027-02');

        $this->assertSame($expected, array_column($report['participants'], 'share_cents'));
        $this->assertSame(5000, $report['total_expense_cents']);
    }

    /** Provide expected allocations for equal, income-weighted, percentage and personal strategies.
     * @return array<string, array{string, list<string>, list<int>}>
     */
    public static function splits(): array
    {
        return ['equal' => ['equal', ['50', '50'], [2500, 2500]], 'income' => ['income', ['50', '50'], [1250, 3750]], 'percentage' => ['percentage', ['40', '60'], [2000, 3000]], 'personal' => ['personal', ['100', '0'], [5000, 0]]];
    }

    /** Joint-account bills produce monthly deposits without an additional private balancing payment. */
    public function test_joint_account_deposits_use_monthly_shares(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        $this->expense($payer, $other, ['payer_id' => null]);

        $report = app(SettlementCalculator::class)->calculate('2027-02');

        $this->assertSame([], $report['transfers']);
        $this->assertSame([2500, 2500], array_column($report['payment_instructions'], 'amount_cents'));
        $this->assertSame([0, 0], array_column($report['participants'], 'cash_adjustment_cents'));
    }

    /** Monthly budget withdrawals and reimbursements fund only the monthly equivalent and preserve reserves. */
    public function test_budget_funding_and_reimbursements_use_the_same_monthly_basis(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        $budget = Budget::factory()->create();
        $expense = $this->expense($payer, $other, ['budget_id' => $budget->id]);
        Income::create(['name' => 'Budget', 'participant_id' => $payer->id, 'amount_cents' => 4000, 'budget_id' => $budget->id, 'start_month' => '2027-01', 'interval_months' => 1]);
        Income::create(['name' => 'Refund', 'participant_id' => $other->id, 'amount_cents' => 1000, 'expense_id' => $expense->id, 'start_month' => '2027-01', 'interval_months' => 1]);

        $report = app(SettlementCalculator::class)->calculate('2027-02');

        $this->assertSame(4000, $report['expenses'][0]['budget_cents']);
        $this->assertSame(1000, $report['expenses'][0]['reimbursed_cents']);
        $this->assertSame(0, $report['expenses'][0]['uncovered_cents']);
        $this->assertSame(0, $report['budgets'][0]['closing_cents']);
        $this->assertSame(1000, $report['transfers'][0]['amount_cents']);
    }

    /** Savings distribution reserves the monthly plan on the holder's account without inventing outgoing bank payments. */
    public function test_savings_contributions_preserve_cash_and_build_monthly_reserves(): void
    {
        $payer = Participant::create(['name' => 'Alex', 'account_balance' => '1000', 'account_balance_month' => '2026-12']);
        $budget = Budget::factory()->create();
        $this->expense($payer, $payer, ['savings_budget_id' => $budget->id, 'shares' => [['participant_id' => $payer->id]]]);

        $forecast = app(AccountBalanceForecast::class)->between('2027-01', '2027-02');

        $this->assertSame(100000, $forecast['2027-02'][$payer->id]['balance_cents']);
        $this->assertSame(90000, $forecast['2027-02'][$payer->id]['available_cents']);
        $this->assertSame(10000, $forecast['2027-02'][$payer->id]['reserved_cents']);
    }

    /** The payer advances the annual invoice while the partner pays monthly, including when a closing is frozen. */
    public function test_account_forecast_uses_actual_invoice_timing_and_frozen_adjustments(): void
    {
        $payer = Participant::create(['name' => 'Alex', 'account_balance' => '1000', 'account_balance_month' => '2026-12']);
        $other = Participant::create(['name' => 'Sam', 'account_balance' => '1000', 'account_balance_month' => '2026-12']);
        $expense = $this->expense($payer, $other);
        $closing = app(CloseMonth::class)->close('2027-01', User::factory()->create(['is_admin' => true])->id);
        $expense->update(['amount_cents' => 72000]);

        $forecast = app(AccountBalanceForecast::class)->between('2027-01', '2027-02');

        $this->assertSame(42500, $forecast['2027-01'][$payer->id]['balance_cents']);
        $this->assertSame(97500, $forecast['2027-01'][$other->id]['balance_cents']);
        $this->assertSame(45500, $forecast['2027-02'][$payer->id]['balance_cents']);
        $this->assertSame(94500, $forecast['2027-02'][$other->id]['balance_cents']);
        $this->assertSame(5000, $closing->fresh()->snapshot['expenses'][0]['amount_cents']);
        $this->assertSame(60000, $closing->snapshot['expenses'][0]['billed_cents']);
    }

    /** Invalid flags and unsupported intervals must fail before an expense is written. */
    #[DataProvider('invalidDistribution')]
    public function test_invalid_distribution_is_rejected_without_saving(mixed $flag, int $interval): void
    {
        $payer = Participant::create(['name' => 'Alex']);

        try {
            $this->expense($payer, $payer, ['monthly_distribution' => $flag, 'interval_months' => $interval, 'shares' => [['participant_id' => $payer->id]]]);
            $this->fail('Invalid monthly distribution accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('monthly_distribution', $exception->errors());
        }
        $this->assertDatabaseCount('expenses', 0);
    }

    /** Reject meaningless one-off/monthly distribution and malformed flags.
     * @return array<string, array{mixed, int}>
     */
    public static function invalidDistribution(): array
    {
        return ['one-off' => [true, 0], 'monthly' => [true, 1], 'invalid boolean' => ['invalid', 12]];
    }

    /** Admin forms save the flag and the dashboard, personal view and frozen PDF explain planning versus billing. */
    public function test_admin_form_and_report_views_expose_distribution(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $other = Participant::create(['name' => 'Sam']);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageExpenses::class)->callAction('create', data: [
            'name' => 'Annual insurance', 'payer_id' => $payer->id, 'amount' => '600',
            'start_month' => '2027-01', 'interval_months' => 12, 'monthly_distribution' => true,
            'split_mode' => 'equal', 'shares' => [['participant_id' => $payer->id], ['participant_id' => $other->id]],
        ])->assertHasNoActionErrors();

        $this->assertDatabaseHas('expenses', ['name' => 'Annual insurance', 'monthly_distribution' => true, 'amount_cents' => 60000]);
        $report = app(SettlementCalculator::class)->calculate('2027-02');
        $description = __('schedule.distribution_summary', ['amount' => '600,00 €', 'count' => 12, 'due' => '0,00 €']);
        Livewire::test(MonthlyExpensesTable::class, ['month' => '2027-02', 'report' => $report])->assertSee($description);
        $this->get(ParticipantMonth::getUrl(['participant' => $other->id, 'month' => '2027-02']))->assertOk()->assertSee($description);
        $closing = app(CloseMonth::class)->close('2027-02', $admin->id);
        $html = view('pdf.closing', ['closing' => $closing, 'report' => $closing->snapshot])->render();
        $this->assertStringContainsString(e($description), $html);
        $this->get(route('closings.pdf', $closing))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /** Editing an annual distributed bill back to monthly resets the now-inapplicable preference before saving. */
    public function test_changing_interval_in_the_form_disables_distribution(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($payer, $payer, ['shares' => [['participant_id' => $payer->id]]]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageExpenses::class)
            ->mountAction(TestAction::make('edit')->table($expense))
            ->set('mountedActions.0.data.interval_months', 1)
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame(1, $expense->fresh()->interval_months);
        $this->assertFalse($expense->fresh()->monthly_distribution);
    }

    /** A participant with remaining distributed months cannot be archived just because no further invoice is due. */
    public function test_archiving_is_blocked_by_remaining_monthly_allocations(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $this->expense($payer, $payer, ['end_month' => '2027-03', 'shares' => [['participant_id' => $payer->id]]]);

        try {
            app(ArchiveParticipant::class)->archive($payer, '2027-02');
            $this->fail('Active monthly allocation lost its participant');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('archived_from_month', $exception->errors());
        }
        $this->assertNull($payer->fresh()->archived_from_month);
        app(ArchiveParticipant::class)->archive($payer, '2027-04');
        $this->assertSame('2027-04', $payer->fresh()->archived_from_month);
    }

    /** New schedules cannot assign an archived person to monthly shares that outlive the last physical invoice. */
    public function test_archived_participants_cannot_receive_new_distributed_assignments(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        app(ArchiveParticipant::class)->archive($payer, '2027-02');

        $this->expectException(ValidationException::class);
        $this->expense($payer, $payer, ['end_month' => '2027-03', 'shares' => [['participant_id' => $payer->id]]]);
    }

    /** A refund exceeding the monthly cost is rejected rather than creating negative allocations. */
    public function test_reimbursements_cannot_exceed_the_distributed_monthly_cost(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($payer, $payer, ['shares' => [['participant_id' => $payer->id]]]);
        Income::create(['name' => 'Refund', 'participant_id' => $payer->id, 'amount_cents' => 60000, 'expense_id' => $expense->id, 'start_month' => '2027-01', 'interval_months' => 12]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('funding.refund_exceeds_cost', ['name' => 'Car insurance']));
        app(SettlementCalculator::class)->calculate('2027-01');
    }

    /** A schema-compatible but meaningless backup preference must fail validation before replacing the live bill. */
    public function test_backup_rejects_distribution_for_one_off_costs_atomically(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($payer, $payer, ['shares' => [['participant_id' => $payer->id]]]);
        $path = tempnam(sys_get_temp_dir(), 'monthly-backup-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            $zip = new ZipArchive;
            $zip->open($path);
            $rows = json_decode($zip->getFromName('expenses.json'), true);
            $rows[0]['interval_months'] = 0;
            $json = json_encode($rows);
            $zip->addFromString('expenses.json', $json);
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            $manifest['checksums']['expenses'] = hash('sha256', $json);
            $zip->addFromString('manifest.json', json_encode($manifest));
            $zip->close();
            try {
                app(HouseholdBackup::class)->importFromZip($path);
                $this->fail('Invalid monthly distribution imported');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }
            $this->assertSame(12, $expense->fresh()->interval_months);
            $this->assertTrue($expense->fresh()->monthly_distribution);
        } finally {
            unlink($path);
        }
    }

    /** New backups retain the preference, while older backups without the column restore due-month accounting. */
    public function test_backup_round_trip_and_legacy_default_preserve_meaning(): void
    {
        $payer = Participant::create(['name' => 'Alex']);
        $this->expense($payer, $payer, ['shares' => [['participant_id' => $payer->id]]]);
        $path = tempnam(sys_get_temp_dir(), 'monthly-backup-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            app(HouseholdBackup::class)->importFromZip($path);
            $this->assertTrue(Expense::sole()->monthly_distribution);
            $this->assertSame(5000, app(SettlementCalculator::class)->calculate('2027-02')['total_expense_cents']);

            $zip = new ZipArchive;
            $zip->open($path);
            $rows = json_decode($zip->getFromName('expenses.json'), true);
            unset($rows[0]['monthly_distribution']);
            $json = json_encode($rows);
            $zip->addFromString('expenses.json', $json);
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            $manifest['checksums']['expenses'] = hash('sha256', $json);
            $zip->addFromString('manifest.json', json_encode($manifest));
            $zip->close();
            app(HouseholdBackup::class)->importFromZip($path);

            $this->assertFalse(Expense::sole()->monthly_distribution);
            $this->assertSame(0, app(SettlementCalculator::class)->calculate('2027-02')['total_expense_cents']);
        } finally {
            unlink($path);
        }
    }

    /** Forecast a private annual bill and render its bank-balance equation.
     * Expects every displayed summand, including actual billing timing, to add up exactly to the projected balance.
     */
    public function test_forecast_exposes_cash_timing_in_its_displayed_calculation(): void
    {
        $payer = Participant::create(['name' => 'Alex', 'account_balance' => '1000', 'account_balance_month' => '2026-12']);
        $other = Participant::create(['name' => 'Sam']);
        $this->expense($payer, $other);
        $forecast = app(AccountBalanceForecast::class)->between('2027-01', '2027-02');

        foreach (['2027-01' => -55000, '2027-02' => 5000] as $month => $adjustment) {
            $row = $forecast[$month][$payer->id];
            $this->assertSame($adjustment, $row['cash_adjustment_cents'] ?? null);
            $this->assertSame($row['balance_cents'], $row['opening_balance_cents'] + $row['income_cents'] - $row['share_cents'] + $row['savings_deposited_cents'] + $row['cash_adjustment_cents']);
            $html = view('components.account-calculation', ['forecast' => $row])->render();
            $this->assertStringContainsString(e(__('participants.account.cash_timing')), $html);
        }
    }

    /** Distribute a complete year across three income-weighted participants at supported intervals and amount limits.
     * Expects cycle cents to be conserved, every allocation to balance and cash corrections to equal planning minus billing.
     */
    #[DataProvider('annualConservationCases')]
    public function test_annual_distribution_conserves_costs_shares_and_bank_adjustments(int $interval, int $amount): void
    {
        $people = [];
        foreach ([10000, 20000, 30000] as $index => $income) {
            $people[] = $person = Participant::create(['name' => 'Person '.$index]);
            Income::create(['name' => 'Salary', 'participant_id' => $person->id, 'amount_cents' => $income, 'start_month' => '2027-01', 'interval_months' => 1]);
        }
        $this->expense($people[1], $people[0], ['interval_months' => $interval, 'amount_cents' => $amount, 'split_mode' => 'income', 'shares' => array_map(fn (Participant $person): array => ['participant_id' => $person->id], $people)]);
        $months = array_map(fn (int $month): string => sprintf('2027-%02d', $month), range(1, 12));

        $reports = app(SettlementCalculator::class)->calculateMany($months);

        $this->assertSame($amount * intdiv(12, $interval), array_sum(array_column($reports, 'total_expense_cents')));
        foreach ($reports as $report) {
            $this->assertSame($report['total_expense_cents'], array_sum(array_column($report['participants'], 'share_cents')));
            $this->assertSame(0, array_sum(array_column($report['participants'], 'balance_cents')));
            $this->assertSame($report['expenses'][0]['amount_cents'] - $report['expenses'][0]['billed_cents'], array_sum(array_column($report['participants'], 'cash_adjustment_cents')));
        }
    }

    /** Cover free, one-cent and maximum supported bills at every non-monthly interval.
     * @return array<string, array{int, int}>
     */
    public static function annualConservationCases(): array
    {
        $cases = [];
        foreach ([3, 4, 6, 12] as $interval) {
            foreach ([0, 1, 999999999] as $amount) {
                $cases[$interval.' months, '.$amount.' cents'] = [$interval, $amount];
            }
        }

        return $cases;
    }

    /** Disable monthly distribution through an edit without changing the annual billing schedule.
     * Expects the full bill in January and no expense in February after saving the flag as false.
     */
    public function test_editing_distribution_off_restores_the_original_billing_rhythm(): void
    {
        $person = Participant::create(['name' => 'Alex']);
        $expense = $this->expense($person, $person, ['shares' => [['participant_id' => $person->id]]]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageExpenses::class)->mountAction(TestAction::make('edit')->table($expense))
            ->fillForm(['monthly_distribution' => false])->callMountedAction()->assertHasNoActionErrors();

        $this->assertFalse($expense->fresh()->monthly_distribution);
        $this->assertSame(12, $expense->fresh()->interval_months);
        $this->assertSame(60000, app(SettlementCalculator::class)->calculate('2027-01')['total_expense_cents']);
        $this->assertSame(0, app(SettlementCalculator::class)->calculate('2027-02')['total_expense_cents']);
    }

    /** Record a bank balance after the annual bill was already paid in the anchor month.
     * Expects no second cash correction for that month and only the following month's planned balancing.
     */
    public function test_observed_month_does_not_repeat_the_distributed_bills_cash_adjustment(): void
    {
        $payer = Participant::create(['name' => 'Alex', 'account_balance' => '1000', 'account_balance_month' => '2027-01']);
        $other = Participant::create(['name' => 'Sam']);
        $this->expense($payer, $other);

        $forecast = app(AccountBalanceForecast::class)->between('2027-01', '2027-02');

        $this->assertSame(0, $forecast['2027-01'][$payer->id]['cash_adjustment_cents']);
        $this->assertSame(100000, $forecast['2027-01'][$payer->id]['balance_cents']);
        $this->assertSame(102500, $forecast['2027-02'][$payer->id]['balance_cents']);
    }

    /** Project an old closing that predates cash-adjustment metadata.
     * Expects the legacy share-based result and a zero adjustment, without consulting changed live bills.
     */
    public function test_legacy_closings_without_cash_adjustments_remain_forecastable(): void
    {
        $payer = Participant::create(['name' => 'Alex', 'account_balance' => '1000', 'account_balance_month' => '2026-12']);
        $other = Participant::create(['name' => 'Sam']);
        $expense = $this->expense($payer, $other, ['monthly_distribution' => false]);
        $snapshot = app(SettlementCalculator::class)->calculate('2027-01');
        $snapshot['version'] = 5;
        foreach ($snapshot['participants'] as &$person) {
            unset($person['cash_adjustment_cents']);
        }
        unset($person);
        MonthlyClosing::create(['month' => '2027-01', 'closed_at' => now(), 'snapshot' => $snapshot]);
        $expense->update(['amount_cents' => 99999, 'monthly_distribution' => true]);

        $forecast = app(AccountBalanceForecast::class)->between('2027-01', '2027-01');

        $this->assertSame(0, $forecast['2027-01'][$payer->id]['cash_adjustment_cents']);
        $this->assertSame(70000, $forecast['2027-01'][$payer->id]['balance_cents']);
    }
}
