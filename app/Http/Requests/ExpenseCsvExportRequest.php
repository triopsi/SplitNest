<?php

namespace App\Http\Requests;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate the expense table state accepted by the direct CSV download endpoint. */
class ExpenseCsvExportRequest extends FormRequest
{
    /** Recheck administrator privileges when the download starts, including previously generated links. */
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    /** Allow only the current resource's search, filter, sorting and grouping controls.
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $sorts = collect(['name', 'payer.name', 'amount_cents', 'start_month'])
            ->flatMap(fn (string $column): array => [$column.':asc', $column.':desc'])->all();
        $groups = collect(['interval_months', 'split_mode', 'payer.name', 'budget_pool'])
            ->flatMap(fn (string $column): array => [$column.':asc', $column.':desc'])->prepend('none')->all();

        return [
            'search' => ['nullable', 'string', 'max:1000'],
            'sort' => ['nullable', 'string', Rule::in($sorts)],
            'grouping' => ['nullable', 'string', Rule::in($groups)],
            'filters' => ['nullable', 'array:payer,joint_account,split_mode'],
            'filters.*' => ['array:value'],
            'filters.payer.value' => ['nullable', 'integer', 'exists:participants,id'],
            'filters.joint_account.value' => ['nullable', Rule::in(['joint'])],
            'filters.split_mode.value' => ['nullable', Rule::in(Expense::MODE_KEYS)],
        ];
    }
}
