<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\MonthlyClosing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Apply reversible month boundaries to reserves without deleting financial history. */
class ResetBudgetCarryover
{
    /** Clear only the balance carried into the selected month; current receipts remain available. */
    public function reset(int $budgetId, string $month): void
    {
        $this->update($budgetId, $month, true);
    }

    /** Restore the original carryover by removing this month's reset boundary. */
    public function undo(int $budgetId, string $month): void
    {
        $this->update($budgetId, $month, false);
    }

    /** Authorize and persist the reset ledger atomically, refusing changes that could invalidate frozen carryovers. */
    private function update(int $budgetId, string $month, bool $reset): void
    {
        abort_unless(Auth::user()?->is_admin === true, 403);
        Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
        ])->validate();
        DB::transaction(function () use ($budgetId, $month, $reset): void {
            $budget = Budget::whereKey($budgetId)->lockForUpdate()->firstOrFail();
            if (MonthlyClosing::where('month', '>=', $month)->whereNotNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['month' => __('funding.savings.reset_closed')]);
            }
            $months = array_values(array_diff($budget->carryover_resets ?? [], [$month]));
            if ($reset) {
                $months[] = $month;
            }
            sort($months, SORT_STRING);
            $budget->forceFill(['carryover_resets' => $months])->save();
        });
    }
}
