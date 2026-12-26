<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Income;
use App\Models\Participant;
use App\Support\Money;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Calculates the monthly settlement: income-weighted expense shares per
 * participant and the resulting balancing transfers between them.
 */
final class SettlementCalculator
{
    /**
     * Calculate the full settlement for one month.
     *
     * Sums up incomes and expenses per participant, splits every expense
     * according to its split mode and derives the balancing transfers.
     * Joint-account shares are paid into that account separately and excluded
     * from private balancing; deposits are funding transfers, not extra costs.
     * Savings shares already reduce available income, so the increase in the
     * holder’s reserves is added back when deriving freely available money.
     * Distributed bills use monthly equivalents for balancing and separately freeze
     * the payer’s cash correction for bank forecasts using actual billing dates.
     *
     * @return array{version: int, month: string, currency: string, participants: list<array<string, mixed>>, incomes: list<array<string, mixed>>, expenses: list<array<string, mixed>>, budgets: list<array<string, mixed>>, total_expense_cents: int, total_income_cents: int, allocation_income_cents: int, other_income_cents: int, remaining_cents: int, transfers: list<array<string, mixed>>, payment_instructions: list<array<string, mixed>>}
     *
     * @throws ValidationException When the month is invalid, no participants exist or an expense cannot be allocated.
     */
    public function calculate(string $month): array
    {
        Validator::make(['month' => $month], ['month' => ['required', 'date_format:Y-m']])->validate();
        $incomes = Income::with(['budget', 'expense', 'sender'])->orderBy('id')->get();
        $expenses = Expense::with('savingsBudget')->orderBy('id')->get();
        $funding = app(BudgetFunding::class)->calculate($month, $incomes, $expenses);
        $validatedExpenses = [];

        return $this->calculateWithRecords($month, Participant::orderBy('id')->get(), $incomes, $expenses, $funding, $validatedExpenses);
    }

    /** Calculate several live reports using one set of records and sequential budget carryovers.
     * @param  list<string>  $months
     * @return array<string, array<string, mixed>|ValidationException>
     */
    public function calculateMany(array $months): array
    {
        Validator::make(['months' => $months], ['months' => ['array', 'list'], 'months.*' => ['required', 'date_format:Y-m', 'distinct']])->validate();
        if ($months === []) {
            return [];
        }
        sort($months, SORT_STRING);
        $participants = Participant::orderBy('id')->get();
        $incomes = Income::with(['budget', 'expense', 'sender'])->orderBy('id')->get();
        $expenses = Expense::with('savingsBudget')->orderBy('id')->get();
        $funding = app(BudgetFunding::class)->calculateMany($months, $incomes, $expenses);
        $results = $validatedExpenses = [];
        foreach ($months as $month) {
            try {
                if ($funding[$month] instanceof ValidationException) {
                    throw $funding[$month];
                }
                $results[$month] = $this->calculateWithRecords($month, $participants, $incomes, $expenses, $funding[$month], $validatedExpenses);
            } catch (ValidationException $exception) {
                $results[$month] = $exception;
            }
        }

        return $results;
    }

    /** Allocate one month's costs using preloaded records and already computed funding.
     * @param  Collection<int, Participant>  $participants
     * @param  Collection<int, Income>  $incomes
     * @param  Collection<int, Expense>  $expenses
     * @param  array{budgets: list<array<string, mixed>>, expenses: array<int, array<string, mixed>>}  $funding
     * @param  array<int, true>  $validatedExpenses
     * @return array<string, mixed>
     */
    private function calculateWithRecords(string $month, Collection $participants, Collection $incomes, Collection $expenses, array $funding, array &$validatedExpenses): array
    {
        $people = $participants->filter(fn (Participant $participant): bool => $participant->archived_from_month === null || $participant->archived_from_month > $month)->mapWithKeys(fn ($p) => [$p->id => [
            'id' => $p->id, 'name' => $p->name, 'income_cents' => 0, 'paid_cents' => 0,
            'share_cents' => 0, 'balance_cents' => 0, 'remaining_cents' => 0,
            'joint_account_cents' => 0, 'cash_adjustment_cents' => 0,
            'savings_deposited_cents' => 0, 'allocation_income_cents' => 0, 'other_income_cents' => 0, 'reserved_cents' => 0, 'opening_reserved_cents' => 0,
        ]])->all();
        if (! $people) {
            throw ValidationException::withMessages(['month' => __('settlement.calculator.no_participants')]);
        }
        $incomeLines = [];
        foreach ($funding['budgets'] as $budget) {
            foreach ($budget['balances'] as $participantId => $cents) {
                if (isset($people[$participantId])) {
                    $people[$participantId]['reserved_cents'] += $cents;
                } elseif ($cents > 0) {
                    throw ValidationException::withMessages(['month' => __('participants.archive.has_reserves', ['name' => $participants->find($participantId)?->name])]);
                }
            }
            foreach ($budget['opening_balances'] as $participantId => $cents) {
                if (isset($people[$participantId])) {
                    $people[$participantId]['opening_reserved_cents'] += $cents;
                } elseif ($cents > 0) {
                    throw ValidationException::withMessages(['month' => __('participants.archive.has_reserves', ['name' => $participants->find($participantId)?->name])]);
                }
            }
        }
        foreach ($incomes as $income) {
            if ($income->appliesTo($month)) {
                $people[$income->participant_id]['income_cents'] += $income->amount_cents;
                $relevant = $income->affects_allocation && ! $income->budget_id && ! $income->expense_id && ! $income->sender_id;
                $people[$income->participant_id][$relevant ? 'allocation_income_cents' : 'other_income_cents'] += $income->amount_cents;
                $incomeLines[] = ['name' => $income->name, 'participant_id' => $income->participant_id, 'amount_cents' => $income->amount_cents, 'affects_allocation' => $relevant, 'budget_name' => $income->budget?->name, 'expense_name' => $income->expense?->name,
                    'sender_id' => $income->sender_id, 'sender_name' => $income->sender?->name ?? $income->sender_name,
                    'include_in_payment_plan' => $income->include_in_payment_plan,
                ];
            }
        }
        $lines = [];
        foreach ($expenses as $expense) {
            if (! $expense->appliesToSettlement($month)) {
                continue;
            }
            if (! $expense->savings_budget_id && ! isset($validatedExpenses[$expense->id])) {
                $expense->validateAllocation();
                $validatedExpenses[$expense->id] = true;
            }
            $weights = [];
            foreach ($expense->shares as $share) {
                $id = (int) $share['participant_id'];
                $weights[$id] = match ($expense->split_mode) {
                    'income' => $people[$id]['allocation_income_cents'],
                    'percentage' => Money::cents($share['percentage'], 'shares'),
                    default => 1,
                };
            }
            $amount = $expense->settlementAmountForMonth($month);
            $billed = $expense->appliesTo($month) ? $expense->amountForMonth($month) : 0;
            $funded = $funding['expenses'][$expense->id];
            $uncovered = $amount - $funded['reimbursed_cents'] - $funded['budget_cents'];
            if ($uncovered > 0 && array_sum($weights) === 0) {
                throw ValidationException::withMessages(['month' => __('settlement.calculator.missing_income', ['name' => $expense->name])]);
            }
            $allocations = $uncovered > 0 ? $this->allocate($uncovered, $weights) : array_fill_keys(array_keys($weights), 0);
            foreach ($funded['allocations'] as $id => $cents) {
                $allocations[$id] = ($allocations[$id] ?? 0) + $cents;
            }
            foreach ($allocations as $id => $cents) {
                $people[$id]['share_cents'] += $cents;
                if ($expense->payer_id === null) {
                    $people[$id]['joint_account_cents'] += $cents;
                }
            }
            if ($expense->payer_id !== null) {
                $people[$expense->payer_id]['paid_cents'] += $amount;
                if ($expense->monthly_distribution && ! $expense->savings_budget_id) {
                    $people[$expense->payer_id]['cash_adjustment_cents'] += $amount - $billed;
                }
            }
            if ($expense->savings_budget_id) {
                $people[$expense->payer_id]['savings_deposited_cents'] += $amount;
            }
            $lines[] = [
                'id' => $expense->id, 'name' => $expense->name, 'amount_cents' => $amount,
                'monthly_distribution' => $expense->monthly_distribution,
                'billing_amount_cents' => $expense->amountForMonth($month), 'interval_months' => $expense->interval_months,
                'billed_cents' => $billed,
                'savings_budget_id' => $expense->savings_budget_id,
                'savings_budget_name' => $expense->savingsBudget?->name,
                'payer_id' => $expense->payer_id, 'split_mode' => $expense->split_mode,
                'weights' => $weights, 'allocations' => $allocations,
                'reimbursed_cents' => $funded['reimbursed_cents'], 'budget_cents' => $funded['budget_cents'],
                'uncovered_cents' => $uncovered,
            ];
        }
        foreach ($people as &$person) {
            $person['balance_cents'] = $person['paid_cents'] - $person['share_cents'] + $person['joint_account_cents'];
            $person['remaining_cents'] = $person['income_cents'] - $person['share_cents'] - $person['reserved_cents'] + $person['opening_reserved_cents'] + $person['savings_deposited_cents'];
        }
        unset($person);
        $transfers = $this->transfers($people);
        $payments = app(PaymentPlan::class)->calculate($transfers, $incomeLines, $people);
        foreach ($people as $person) {
            if ($person['joint_account_cents'] > 0) {
                $payments[] = [
                    'from_id' => $person['id'], 'from_name' => $person['name'],
                    'to_id' => null, 'to_name' => __('expenses.joint_account.name'),
                    'amount_cents' => $person['joint_account_cents'], 'settlement_cents' => 0, 'income_cents' => 0,
                    'reasons' => [['name' => __('expenses.joint_account.deposit'), 'amount_cents' => $person['joint_account_cents']]],
                ];
            }
        }

        return [
            'version' => 6, 'month' => $month, 'currency' => 'EUR',
            'participants' => array_values($people), 'incomes' => $incomeLines, 'expenses' => $lines,
            'budgets' => $funding['budgets'],
            'allocation_income_cents' => array_sum(array_column($people, 'allocation_income_cents')),
            'other_income_cents' => array_sum(array_column($people, 'other_income_cents')),
            'remaining_cents' => array_sum(array_column($people, 'remaining_cents')),
            'total_expense_cents' => array_sum(array_column($lines, 'amount_cents')),
            'total_income_cents' => array_sum(array_column($people, 'income_cents')),
            'transfers' => $transfers,
            'payment_instructions' => $payments,
        ];
    }

    /**
     * Split an amount into exact cents, proportional to the given weights.
     *
     * Largest remainder allocation: exact cents, stable participant-ID tie break.
     *
     * @param  array<int, int>  $weights  Participant ID => non-negative weight.
     * @return array<int, int> Participant ID => allocated cents.
     *
     * @throws \InvalidArgumentException When the amount is negative or the weights are empty/negative.
     */
    public function allocate(int $amount, array $weights): array
    {
        ksort($weights, SORT_NUMERIC);
        $sum = array_sum($weights);
        if ($amount < 0 || $sum <= 0 || min($weights) < 0) {
            throw new \InvalidArgumentException(__('settlement.calculator.invalid_amount'));
        }
        $allocations = $remainders = [];
        foreach ($weights as $id => $weight) {
            [$whole, $remainder] = BigInteger::of($amount)->multipliedBy($weight)->quotientAndRemainder($sum);
            $allocations[$id] = $whole->toInt();
            $remainders[$id] = $remainder->toInt();
        }
        arsort($remainders, SORT_NUMERIC);
        $remaining = $amount - array_sum($allocations);
        foreach ($remainders as $id => $remainder) {
            if ($remaining-- <= 0) {
                break;
            }
            $allocations[$id]++;
        }

        return $allocations;
    }

    /**
     * Convert participant balances into a set of balancing transfers.
     *
     * Debtors pay creditors greedily; every transfer is as large as possible.
     *
     * @param  array<int, array{id: int, name: string, income_cents: int, paid_cents: int, share_cents: int, balance_cents: int, remaining_cents: int}>  $people
     * @return list<array{from_id: int, from_name: string, to_id: int, to_name: string, amount_cents: int}>
     */
    private function transfers(array $people): array
    {
        $creditors = $debtors = $transfers = [];
        foreach ($people as $id => $person) {
            if ($person['balance_cents'] > 0) {
                $creditors[$id] = $person['balance_cents'];
            } elseif ($person['balance_cents'] < 0) {
                $debtors[$id] = -$person['balance_cents'];
            }
        }
        foreach ($debtors as $from => $debt) {
            foreach ($creditors as $to => &$credit) {
                $amount = min($debt, $credit);
                if ($amount > 0) {
                    $transfers[] = ['from_id' => $from, 'from_name' => $people[$from]['name'], 'to_id' => $to, 'to_name' => $people[$to]['name'], 'amount_cents' => $amount];
                    $debt -= $amount;
                    $credit -= $amount;
                }
            }
            unset($credit);
        }

        return $transfers;
    }
}
