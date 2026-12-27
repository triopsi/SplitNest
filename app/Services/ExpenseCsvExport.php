<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Participant;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export configured expense records as a localized spreadsheet-safe CSV without storing files. */
final class ExpenseCsvExport
{
    /** Stream every matching expense, keeping the table's grouping and sorting but ignoring pagination.
     * @param  Builder<Expense>  $query
     */
    public function download(Builder $query): StreamedResponse
    {
        $exportedAt = now();
        $month = $exportedAt->format('Y-m');
        $query = clone $query;
        $query->with(['payer', 'budget', 'savingsBudget']);
        $names = Participant::pluck('name', 'id')->all();
        $locale = app()->getLocale();
        $columns = ['id', 'name', 'payer', 'amount', 'currency', 'interval', 'start', 'end', 'next', 'next_amount', 'split', 'shares', 'budget', 'savings', 'prices', 'notes', 'accounting'];
        $headers = array_map(fn (string $column): string => __('expenses.export.columns.'.$column), $columns);

        return response()->streamDownload(function () use ($query, $names, $month, $locale, $headers): void {
            $output = fopen('php://output', 'wb');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $headers, ';', '"', '', "\r\n");
                foreach ($query->lazy(200) as $expense) {
                    $row = $this->row($expense, $names, $month, $locale);
                    fputcsv($output, array_map($this->sanitizeCell(...), $row), ';', '"', '', "\r\n");
                }
            } finally {
                fclose($output);
            }
        }, 'splitnest-expenses-'.$exportedAt->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Keep base prices distinct from the next scheduled price and describe configuration rather than a monthly settlement.
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private function row(Expense $expense, array $names, string $month, string $locale): array
    {
        $next = $expense->nextBillingMonth($month);
        $shares = array_map(function (array $share) use ($expense, $names): string {
            $name = $names[$share['participant_id']] ?? '#'.$share['participant_id'];

            return $expense->split_mode === 'percentage' ? $name.' ('.$share['percentage'].'%)' : $name;
        }, $expense->shares);
        $prices = collect($expense->price_changes ?? [])->sortBy('month')->map(
            fn (array $price): string => $price['month'].': '.$this->decimal(Money::cents($price['amount']), $locale).' EUR',
        )->implode(' | ');

        return [
            (string) $expense->id, $expense->name, $expense->payer?->name ?? __('expenses.joint_account.name'),
            $this->decimal($expense->amount_cents, $locale), 'EUR', (string) $expense->interval_months,
            $expense->start_month, $expense->end_month ?? '', $next ?? '',
            $next !== null ? $this->decimal($expense->amountForMonth($next), $locale) : '',
            Expense::modeLabels()[$expense->split_mode], implode(' | ', $shares),
            $expense->budget?->name ?? '', $expense->savingsBudget?->name ?? '', $prices, $expense->notes ?? '',
            __($expense->monthly_distribution ? 'schedule.monthly_distribution' : 'schedule.on_due_date'),
        ];
    }

    /** Format exact integer cents with the decimal separator used by the selected interface language. */
    private function decimal(int $cents, string $locale): string
    {
        $amount = Money::decimal($cents);

        return str_starts_with($locale, 'de') ? str_replace('.', ',', $amount) : $amount;
    }

    /** Prevent spreadsheet software from treating user-controlled text as a formula, even after leading whitespace. */
    private function sanitizeCell(string $value): string
    {
        return preg_match('/^(?:[\t\r\n]|[\s\p{C}]*[=+\-@])/u', $value) ? "'".$value : $value;
    }
}
