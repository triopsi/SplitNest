<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Replace household planning with fictional, internally consistent examples without changing login credentials. */
final class LoadDemoHousehold
{
    /**
     * Replace the household atomically after the caller has collected explicit confirmation.
     * Accounts, passkeys and unrelated preferences survive; financial automation and saved layouts are reset.
     */
    public function replace(User $administrator, string $month): void
    {
        abort_unless($administrator->fresh()?->is_admin === true, 403);
        Validator::make(['month' => $month], ['month' => ['required', 'date_format:Y-m', 'after_or_equal:2001-01', 'before_or_equal:2099-12']])->validate();
        $reference = CarbonImmutable::createFromFormat('!Y-m', $month);

        DB::transaction(function () use ($administrator, $reference): void {
            Budget::orderBy('id')->lockForUpdate()->get();
            abort_unless(User::query()->lockForUpdate()->find($administrator->id)?->is_admin === true, 403);
            foreach (['closing_reminder_deliveries', 'automatic_closing_attempts', 'monthly_closings', 'household_invitations', 'incomes', 'expenses', 'budgets', 'participants'] as $table) {
                DB::table($table)->delete();
            }
            Settings::set('closing_reminder_enabled', '0');
            Settings::set('automatic_closing_enabled', '0');
            DB::table('settings')->where('key', 'like', 'automatic_closing_completed:%')->delete();
            User::query()->update(['monthly_dashboard_layout' => null]);

            $start = $reference->startOfYear()->subMonths(3)->format('Y-m');
            $month = $reference->format('Y-m');
            $people = [];
            foreach (['Alex Morgan' => 125000, 'Mia Bennett' => -30000, 'Noah Parker' => 78000] as $name => $balance) {
                $people[] = Participant::create([
                    'name' => $name, 'email' => null, 'notes' => __('demo.fictional'),
                    'only_own_report' => $name === 'Mia Bennett',
                    'account_balance_cents' => $balance, 'account_balance_month' => $reference->subMonth()->format('Y-m'),
                ]);
            }
            [$alex, $mia, $noah] = $people;
            $shares = array_map(fn (Participant $person): array => ['participant_id' => $person->id], $people);
            $groceries = Budget::create(['name' => __('demo.data.groceries_budget')]);
            $holiday = Budget::create(['name' => __('demo.data.holiday_budget')]);
            $reserve = Budget::create(['name' => __('demo.data.reserve_budget')]);

            foreach ([320000, 240000, 180000] as $index => $amount) {
                $this->income($people[$index], 'salary', $amount, $start);
            }
            $this->income($alex, 'side_project', 18000, $month, ['interval_months' => 0, 'affects_allocation' => false]);
            $this->income($mia, 'groceries_funding', 48000, $start, ['budget_id' => $groceries->id]);
            $this->income($noah, 'tax_refund', 42000, $reference->addMonths(2)->format('Y-m'), ['interval_months' => 0, 'affects_allocation' => false]);
            $this->income($mia, 'mobility_allowance', 9000, $start, ['sender_id' => $alex->id, 'include_in_payment_plan' => true]);

            $this->expense('rent', 145000, $start, $shares, ['payer_id' => null, 'split_mode' => 'income']);
            $this->expense('electricity', 12400, $start, $shares, ['payer_id' => null]);
            $internet = $this->expense('internet', 4499, $start, $shares, [
                'payer_id' => $alex->id, 'split_mode' => 'percentage',
                'shares' => [['participant_id' => $alex->id, 'percentage' => '50'], ['participant_id' => $mia->id, 'percentage' => '30'], ['participant_id' => $noah->id, 'percentage' => '20']],
                'price_changes' => [['month' => $reference->addMonths(2)->format('Y-m'), 'amount' => '49.99']],
            ]);
            $this->income($alex, 'internet_refund', 500, $start, ['expense_id' => $internet->id, 'sender_name' => 'Taylor Reed', 'include_in_payment_plan' => true]);
            $this->expense('groceries', 62000, $start, $shares, ['payer_id' => $mia->id, 'split_mode' => 'income', 'budget_id' => $groceries->id]);
            $this->expense('insurance', 18000, $month, $shares, ['payer_id' => $noah->id, 'interval_months' => 12, 'monthly_distribution' => true]);
            $this->expense('water', 9000, $month, $shares, ['payer_id' => null, 'interval_months' => 3]);
            $this->expense('gym', 2990, $start, [['participant_id' => $mia->id]], ['payer_id' => $mia->id, 'split_mode' => 'personal']);
            $this->expense('transport', 4900, $start, [['participant_id' => $noah->id]], ['payer_id' => $noah->id, 'split_mode' => 'personal']);
            $this->expense('streaming', 1799, $start, array_slice($shares, 0, 2), ['payer_id' => $alex->id]);
            $this->expense('furniture', 14900, $month, $shares, ['payer_id' => $noah->id, 'interval_months' => 0]);
            $this->expense('holiday_saving', 30000, $start, $shares, ['payer_id' => $alex->id, 'split_mode' => 'income', 'savings_budget_id' => $holiday->id]);
            $this->expense('reserve_saving', 15000, $start, $shares, ['payer_id' => $noah->id, 'savings_budget_id' => $reserve->id]);
            $this->expense('repair', 9500, $month, [['participant_id' => $noah->id]], ['payer_id' => $noah->id, 'split_mode' => 'personal', 'interval_months' => 0, 'budget_id' => $reserve->id]);
            $this->expense('cleaning', 12000, $month, $shares, ['payer_id' => $mia->id, 'interval_months' => 3, 'end_month' => $reference->addMonths(4)->format('Y-m')]);
            $this->expense('phone', 2500, $start, [['participant_id' => $alex->id]], ['payer_id' => $alex->id, 'split_mode' => 'personal']);
            $this->expense('maintenance', 12000, $month, $shares, ['payer_id' => null, 'interval_months' => 6]);

            foreach ([2, 1] as $offset) {
                $previous = $reference->subMonths($offset);
                MonthlyClosing::create([
                    'month' => $previous->format('Y-m'), 'closed_by' => $administrator->id,
                    'closed_at' => $previous->endOfMonth(),
                    'snapshot' => app(SettlementCalculator::class)->calculate($previous->format('Y-m')),
                ]);
            }
        });
    }

    /**
     * Create a translated receipt through the regular model validation rules.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function income(Participant $person, string $name, int $cents, string $start, array $attributes = []): Income
    {
        return Income::create(array_replace([
            'participant_id' => $person->id, 'name' => __('demo.data.'.$name), 'amount_cents' => $cents,
            'start_month' => $start, 'interval_months' => 1,
        ], $attributes));
    }

    /**
     * Create a translated expense with valid shares through the same model rules as the UI.
     *
     * @param  list<array{participant_id: int}>  $shares
     * @param  array<string, mixed>  $attributes
     */
    private function expense(string $name, int $cents, string $start, array $shares, array $attributes = []): Expense
    {
        return Expense::create(array_replace([
            'name' => __('demo.data.'.$name), 'amount_cents' => $cents, 'start_month' => $start,
            'interval_months' => 1, 'split_mode' => 'equal', 'shares' => $shares,
        ], $attributes));
    }
}
