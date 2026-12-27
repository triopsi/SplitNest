<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Validator;

/** An earmarked pool whose unspent funds remain with their income recipients.
 * @property array<int, string>|null $carryover_resets Months whose opening reserves are reset to zero.
 */
class Budget extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    /** Validate the budget name before persisting changes. */
    protected static function booted(): void
    {
        static::saving(function (self $budget): void {
            $budget->validateCarryoverResets();
            Validator::make($budget->getAttributes(), ['name' => ['required', 'string', 'max:255']])->validate();
        });
    }

    /** Cast the dated reset ledger while retaining compatibility with older budgets.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['carryover_resets' => 'array'];
    }

    /** Validate reset boundaries for model writes and raw backup rows. */
    public function validateCarryoverResets(): void
    {
        Validator::make(['carryover_resets' => $this->carryover_resets], [
            'carryover_resets' => ['nullable', 'array', 'list', 'max:1212'],
            'carryover_resets.*' => ['required', 'date_format:Y-m', 'distinct', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
        ])->validate();
    }

    /** Receipts reserved for this purpose. */
    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    /** Expenses funded from this pool before allocating any uncovered remainder. */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
