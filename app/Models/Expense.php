<?php

namespace App\Models;

use App\Models\Concerns\HasSchedule;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A recurring or one-off household expense with its allocation across participants.
 *
 * Amounts are stored as integer cents ({@see Expense::$amount_cents}); the decimal
 * representation is exposed through the {@see Expense::$amount} accessor.
 *
 * @property int|null $payer_id Participant paying the bill, or null for the joint account.
 * @property int|null $budget_id Pool used before splitting uncovered costs.
 * @property int|null $savings_budget_id Pool receiving this savings contribution.
 * @property string $name
 * @property string $amount Decimal amount (mapped to cents on write).
 * @property int $amount_cents
 * @property string $split_mode One of the {@see Expense::MODES} keys.
 * @property array<int, array{participant_id: int, percentage?: string}> $shares
 * @property string $start_month First applicable month (Y-m).
 * @property string|null $end_month Last applicable month (Y-m), null = open-ended.
 * @property bool $monthly_distribution Use a monthly equivalent for settlement rather than billing dates.
 * @property int $interval_months 0 = one-off, otherwise every n months.
 */
class Expense extends Model
{
    use HasSchedule;

    /** Available cost-splitting strategies (keys, see {@see Expense::modeLabels()}). */
    public const MODE_KEYS = ['percentage', 'income', 'equal', 'personal'];

    protected $fillable = ['payer_id', 'name', 'amount', 'amount_cents', 'split_mode', 'shares', 'start_month', 'end_month', 'interval_months', 'notes', 'budget_id', 'savings_budget_id', 'price_changes', 'monthly_distribution'];

    protected $attributes = ['monthly_distribution' => false];

    protected $appends = ['amount'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'interval_months' => 'integer', 'shares' => 'array', 'price_changes' => 'array', 'monthly_distribution' => 'boolean'];
    }

    /**
     * The participant who pays this expense.
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'payer_id');
    }

    /** The earmarked pool used before splitting the remaining cost. */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** The pool receiving this savings contribution from existing household income. */
    public function savingsBudget(): BelongsTo
    {
        return $this->belongsTo(Budget::class, 'savings_budget_id');
    }

    /**
     * The split strategies as translated UI labels (key => label).
     *
     * @return array<string, string>
     */
    public static function modeLabels(): array
    {
        return [
            'percentage' => __('expenses.modes.percentage'),
            'income' => __('expenses.modes.income'),
            'equal' => __('expenses.modes.equal'),
            'personal' => __('expenses.modes.personal'),
        ];
    }

    /**
     * Register model hooks: validate the allocation on every save.
     */
    protected static function booted(): void
    {
        static::saving(fn (self $expense) => $expense->validateAllocation());
    }

    /**
     * Validate payer, split mode and shares, including the 100 % rule for percentage splits.
     *
     * @throws ValidationException When the allocation is incomplete or inconsistent.
     */
    public function validateAllocation(): void
    {
        $this->validatePriceChanges();
        $this->validateMonthlyDistribution();
        Validator::make(['payer_id' => $this->payer_id, 'split_mode' => $this->split_mode, 'shares' => $this->shares, 'budget_id' => $this->budget_id, 'savings_budget_id' => $this->savings_budget_id], [
            'budget_id' => ['nullable', 'exists:budgets,id', 'prohibits:savings_budget_id'],
            'savings_budget_id' => ['nullable', 'exists:budgets,id', ...($this->payer_id === null ? ['prohibited'] : [])],
            'payer_id' => ['nullable', 'integer', 'exists:participants,id'],
            'split_mode' => ['required', 'in:percentage,income,equal,personal'],
            'shares' => ['required', 'array', 'min:1'],
            'shares.*.participant_id' => ['required', 'integer', 'distinct', 'exists:participants,id'],
        ])->validate();
        if ($this->savings_budget_id && $this->exists && Income::where('expense_id', $this->id)->exists()) {
            throw ValidationException::withMessages(['savings_budget_id' => __('funding.savings_no_refund')]);
        }
        foreach (Participant::whereIn('id', array_unique([$this->payer_id, ...array_column($this->shares, 'participant_id')]))->get() as $participant) {
            $participant->validateSchedule($this, 'shares');
        }

        if ($this->split_mode === 'personal' && count($this->shares) !== 1) {
            throw ValidationException::withMessages(['shares' => __('expenses.validation.personal_one')]);
        }
        if ($this->split_mode === 'percentage') {
            $total = 0;
            foreach ($this->shares as $share) {
                $percentage = Money::cents($share['percentage'] ?? '', 'shares');
                if ($percentage > 10000) {
                    throw ValidationException::withMessages(['shares' => __('expenses.validation.max_100')]);
                }
                $total += $percentage;
            }
            if ($total !== 10000) {
                throw ValidationException::withMessages(['shares' => __('expenses.validation.sum_100')]);
            }
        }
    }

    /** Reject distribution for one-off/monthly entries rather than silently changing their meaning. */
    public function validateMonthlyDistribution(): void
    {
        Validator::make($this->getAttributes(), [
            'monthly_distribution' => ['sometimes', 'required', 'boolean'],
        ])->validate();
        if ($this->monthly_distribution && ! in_array($this->interval_months, [3, 4, 6, 12], true)) {
            throw ValidationException::withMessages(['monthly_distribution' => __('schedule.distribution_recurring_only')]);
        }
    }

    /** Include every active month for distributed bills while keeping physical billing dates unchanged. */
    public function appliesToSettlement(string $month): bool
    {
        return $this->monthly_distribution
            ? $month >= $this->start_month && (! $this->end_month || $month <= $this->end_month)
            : $this->appliesTo($month);
    }

    /**
     * Resolve the month's planning amount in exact cents, using the price effective that month.
     * A cycle's first remainder months receive one extra cent so an unchanged full cycle
     * sums to the original bill. Start/end boundaries truncate distribution without catch-up.
     */
    public function settlementAmountForMonth(string $month): int
    {
        if (! $this->appliesToSettlement($month)) {
            return 0;
        }
        $amount = $this->amountForMonth($month);
        if (! $this->monthly_distribution) {
            return $amount;
        }
        $distance = ((int) substr($month, 0, 4) - (int) substr($this->start_month, 0, 4)) * 12
            + (int) substr($month, 5, 2) - (int) substr($this->start_month, 5, 2);

        return intdiv($amount, $this->interval_months)
            + ($distance % $this->interval_months < $amount % $this->interval_months ? 1 : 0);
    }

    /** Validate unique calendar-month changes while leaving the original billing rhythm untouched. */
    public function validatePriceChanges(): void
    {
        Validator::make(['start_month' => $this->start_month, 'end_month' => $this->end_month, 'price_changes' => $this->price_changes], [
            'price_changes' => ['nullable', 'array', 'list', 'max:120'],
            'price_changes.*' => ['array:month,amount'],
            'price_changes.*.month' => ['required', 'date_format:Y-m', 'distinct', 'after_or_equal:start_month', ...($this->end_month ? ['before_or_equal:end_month'] : []), ...($this->interval_months === 0 ? ['before_or_equal:start_month'] : [])],
            'price_changes.*.amount' => ['required', 'regex:/^\d{1,7}([.,]\d{1,2})?$/D'],
        ])->validate();
    }

    /** Resolve the most recent effective price without mutating the original amount. */
    public function amountForMonth(string $month): int
    {
        $change = collect($this->price_changes ?? [])->filter(fn (array $change): bool => $change['month'] <= $month)->sortByDesc('month')->first();

        return $change ? Money::cents($change['amount']) : $this->amount_cents;
    }
}
