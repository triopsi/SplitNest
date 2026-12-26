<?php

namespace Tests\Feature;

use App\Filament\Pages\ParticipantMonth;
use App\Filament\Pages\Settlement;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Mail\MonthClosedMail;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Models\User;
use App\Services\CloseMonth;
use App\Services\ClosingReportPdf;
use App\Services\ParticipantStatement;
use App\Services\SettlementCalculator;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Joint-account contributions are cent-exact and remain separate from private balancing. */
class JointAccountTest extends TestCase
{
    use RefreshDatabase;

    /** Build the two household members without introducing an artificial account participant.
     * @return array{Participant, Participant}
     */
    private function household(): array
    {
        return [Participant::create(['name' => 'Daniel']), Participant::create(['name' => 'Svenja'])];
    }

    /** Create a monthly joint bill with the supplied allocation rule.
     * @param  list<Participant>  $people
     * @param  array<string, mixed>  $attributes
     */
    private function bill(array $people, array $attributes = []): Expense
    {
        return Expense::create([
            'name' => 'Joint rent', 'payer_id' => null, 'amount_cents' => 100000,
            'split_mode' => 'equal', 'shares' => array_map(fn (Participant $person): array => ['participant_id' => $person->id], $people),
            'start_month' => '2027-01', 'interval_months' => 1, ...$attributes,
        ]);
    }

    /** Combine weighted rent, an equal fee and a privately paid shared bill.
     * Expects exact deposits, a separate private transfer and no duplicated expenses or income.
     */
    public function test_joint_contributions_do_not_offset_private_balancing(): void
    {
        [$first, $second] = $this->household();
        foreach ([[$first, 200000], [$second, 300000]] as [$person, $amount]) {
            Income::create(['name' => 'Salary', 'participant_id' => $person->id, 'amount_cents' => $amount, 'start_month' => '2027-01', 'interval_months' => 1]);
        }
        $this->bill([$first, $second], ['split_mode' => 'income']);
        $this->bill([$first, $second], ['name' => 'Account fee', 'amount_cents' => 499]);
        $this->bill([$first, $second], ['name' => 'Private electricity', 'payer_id' => $first->id, 'amount_cents' => 20000]);

        $report = app(SettlementCalculator::class)->calculate('2027-01');

        $this->assertSame([40250, 60249], array_column($report['participants'], 'joint_account_cents'));
        $this->assertSame([10000, -10000], array_column($report['participants'], 'balance_cents'));
        $this->assertSame([149750, 229751], array_column($report['participants'], 'remaining_cents'));
        $this->assertSame([['from_id' => $second->id, 'from_name' => 'Svenja', 'to_id' => $first->id, 'to_name' => 'Daniel', 'amount_cents' => 10000]], $report['transfers']);
        $this->assertSame([10000, 40250, 60249], array_column($report['payment_instructions'], 'amount_cents'));
        $this->assertSame([null, null], array_column(array_slice($report['payment_instructions'], 1), 'to_id'));
        $this->assertSame(120499, $report['total_expense_cents']);
        $this->assertSame(500000, $report['total_income_cents']);
        $this->assertDatabaseCount('participants', 2);
    }

    /** Fund only an odd-cent fee without salaries or privately paid bills.
     * Expects €2.50 and €2.49 deposits and no balancing payment between participants.
     */
    public function test_equal_fee_is_fully_funded_without_private_creditors(): void
    {
        [$first, $second] = $this->household();
        $this->bill([$first, $second], ['amount_cents' => 499]);

        $report = app(SettlementCalculator::class)->calculate('2027-01');

        $this->assertSame([250, 249], array_column($report['payment_instructions'], 'amount_cents'));
        $this->assertSame([], $report['transfers']);
        $this->assertSame([0, 0], array_column($report['participants'], 'balance_cents'));
    }

    /** Replay a quarterly joint bill alongside a fee starting the following month.
     * Expects deposits only for scheduled occurrences and effective prices, including a zero-cost month.
     */
    public function test_joint_deposits_follow_start_end_interval_and_price_changes(): void
    {
        [$first, $second] = $this->household();
        $this->bill([$first, $second], ['amount_cents' => 10000, 'interval_months' => 3, 'end_month' => '2027-04', 'price_changes' => [['month' => '2027-02', 'amount' => '120']]]);
        $this->bill([$first, $second], ['amount_cents' => 499, 'start_month' => '2027-02', 'end_month' => '2027-04']);

        $reports = app(SettlementCalculator::class)->calculateMany(['2027-01', '2027-02', '2027-04', '2027-05']);

        $this->assertSame([5000, 5000], array_column($reports['2027-01']['payment_instructions'], 'amount_cents'));
        $this->assertSame([250, 249], array_column($reports['2027-02']['payment_instructions'], 'amount_cents'));
        $this->assertSame([6250, 6249], array_column($reports['2027-04']['payment_instructions'], 'amount_cents'));
        $this->assertSame([], $reports['2027-05']['payment_instructions']);
    }

    /** Spend a budget held on one participant's private account on a joint bill.
     * Expects that holder to transfer funded cash plus their remaining share, without private balancing.
     */
    public function test_budget_holder_contributes_funded_cash_to_the_joint_account(): void
    {
        [$first, $second] = $this->household();
        $budget = Budget::factory()->create();
        Income::create(['name' => 'Earmarked income', 'participant_id' => $first->id, 'budget_id' => $budget->id, 'amount_cents' => 10000, 'start_month' => '2027-01', 'interval_months' => 1]);
        $this->bill([$first, $second], ['amount_cents' => 20000, 'budget_id' => $budget->id]);

        $report = app(SettlementCalculator::class)->calculate('2027-01');

        $this->assertSame([15000, 5000], array_column($report['payment_instructions'], 'amount_cents'));
        $this->assertSame([], $report['transfers']);
        $this->assertSame(0, $report['budgets'][0]['closing_cents']);
    }

    /** Try to keep savings without a participant holder in the savings model.
     * Expects validation and no unsupported expense to be stored.
     */
    public function test_joint_account_cannot_be_used_as_a_savings_holder(): void
    {
        [$first] = $this->household();
        $budget = Budget::factory()->create();

        try {
            $this->bill([$first], ['savings_budget_id' => $budget->id]);
            $this->fail('Joint-account savings holder accepted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('savings_budget_id', $exception->errors());
        }

        $this->assertDatabaseCount('expenses', 0);
    }

    /** Create a recurring joint-account expense through the ordinary expense action.
     * Expects the standard form to save arbitrary amounts and schedules without a dedicated fee action.
     */
    public function test_standard_create_action_saves_joint_expenses_without_a_fee_shortcut(): void
    {
        [$first, $second] = $this->household();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageExpenses::class)
            ->assertActionDoesNotExist('jointAccountFee')
            ->callAction('create', data: [
                'name' => 'Shared subscription', 'payer_id' => 'joint', 'amount' => '12.75',
                'start_month' => '2027-02', 'interval_months' => 1, 'split_mode' => 'equal',
                'shares' => [['participant_id' => $first->id], ['participant_id' => $second->id]],
            ])->assertHasNoActionErrors();

        $expense = Expense::sole();
        $this->assertNull($expense->payer_id);
        $this->assertSame(1275, $expense->amount_cents);
        $this->assertSame('equal', $expense->split_mode);
        $this->assertSame(1, $expense->interval_months);
        $this->assertSame('2027-02', $expense->start_month);
        $this->assertCount(2, $expense->shares);
    }

    /** Switch an existing private bill to the joint account and back in the editor.
     * Expects both payer choices to persist and all relevant pages to render.
     */
    public function test_existing_expense_can_switch_payment_accounts(): void
    {
        [$first, $second] = $this->household();
        $bill = $this->bill([$first, $second], ['payer_id' => $first->id]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageExpenses::class)->callTableAction('edit', $bill, data: ['payer_id' => 'joint'])->assertHasNoTableActionErrors();

        $this->assertNull($bill->fresh()->payer_id);
        Livewire::test(ManageExpenses::class)->assertSee(__('expenses.joint_account.name'));
        $this->get(Settlement::getUrl(['month' => '2027-01']))->assertOk()->assertSee(__('expenses.joint_account.name'));
        $this->get(ParticipantMonth::getUrl(['participant' => $first->id, 'month' => '2027-01']))->assertOk()->assertSee(__('expenses.joint_account.name'));
        Livewire::test(ManageExpenses::class)->callTableAction('edit', $bill->fresh(), data: ['payer_id' => (string) $second->id])->assertHasNoTableActionErrors();
        $this->assertSame($second->id, $bill->fresh()->payer_id);
    }

    /** Switch a saved savings expense to the joint account through its live payer selector.
     * Expects the disabled savings destination to be cleared in both the form and the saved record.
     */
    public function test_switching_to_joint_account_clears_and_saves_the_savings_destination(): void
    {
        [$first, $second] = $this->household();
        $budget = Budget::factory()->create();
        $bill = $this->bill([$first, $second], ['payer_id' => $first->id, 'savings_budget_id' => $budget->id]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ManageExpenses::class)->mountTableAction('edit', $bill);
        $schemaName = $page->instance()->getMountedActionSchemaName();
        $path = $page->instance()->{$schemaName}->getStatePath();

        $page->set($path.'.payer_id', 'joint')
            ->assertSet($path.'.savings_budget_id', null)
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertNull($bill->fresh()->payer_id);
        $this->assertNull($bill->fresh()->savings_budget_id);
        $this->assertSame('equal', $bill->fresh()->split_mode);
        $this->assertDatabaseCount('budgets', 1);
    }

    /** Change a new joint-paid expense from the default shared split to personal.
     * Expects exactly one editable cost bearer and successful saving for the chosen person.
     */
    public function test_joint_paid_personal_expense_keeps_one_editable_participant(): void
    {
        [$first, $second] = $this->household();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(ManageExpenses::class)->mountAction('create')->fillForm([
            'name' => 'Personal phone', 'amount' => '15', 'start_month' => '2027-01',
        ]);
        $schemaName = $page->instance()->getMountedActionSchemaName();
        $path = $page->instance()->{$schemaName}->getStatePath();

        $page->set($path.'.payer_id', 'joint')->set($path.'.split_mode', 'personal');

        $shares = array_values($page->get($path.'.shares'));
        $this->assertCount(1, $shares);
        $this->assertSame($first->id, $shares[0]['participant_id']);
        $page->fillForm(['shares' => [['participant_id' => $second->id]]])
            ->callMountedAction()->assertHasNoActionErrors();
        $expense = Expense::sole();
        $this->assertNull($expense->payer_id);
        $this->assertSame('personal', $expense->split_mode);
        $this->assertSame([['participant_id' => $second->id]], $expense->shares);
    }

    /** Close a joint-fee month, then change its live payer and price.
     * Expects frozen deposits in full and private PDFs and correctly addressed closing e-mails.
     */
    public function test_closings_pdfs_and_emails_preserve_joint_account_instructions(): void
    {
        [$first, $second] = $this->household();
        $first->update(['email' => 'daniel@example.test']);
        $second->update(['email' => 'svenja@example.test', 'only_own_report' => true]);
        $bill = $this->bill([$first, $second], ['amount_cents' => 499]);
        $admin = User::factory()->create(['is_admin' => true]);
        Mail::fake();

        $closing = app(CloseMonth::class)->close('2027-01', $admin->id);
        $bill->update(['payer_id' => $first->id, 'amount_cents' => 999]);

        $this->assertSame([250, 249], array_column($closing->fresh()->snapshot['payment_instructions'], 'amount_cents'));
        $statement = app(ParticipantStatement::class)->forParticipant($closing, $second);
        $this->assertSame(249, $statement['outgoing_cents']);
        $this->assertSame(__('expenses.joint_account.name'), $statement['payments'][0]['to_name']);
        $this->assertStringStartsWith('%PDF-', app(ClosingReportPdf::class)->render($closing));
        Mail::assertSent(MonthClosedMail::class, 2);
    }
}
