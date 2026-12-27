<?php

namespace App\Filament\Widgets;

use App\Models\MonthlyClosing;
use App\Services\SettlementCalculator;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Full-width bar chart on the year planning page: incomes vs. costs per
 * month as grouped bars.
 *
 * Closed months show their frozen snapshot, open months the live calculation
 * — the same numbers as the planning table. Months with invalid data are
 * drawn as a gap. The year arrives as a Livewire prop from the page; on every
 * change the parent re-renders and the chart updates itself.
 */
class MonthlyCostsChart extends ChartWidget
{
    /** Year shown in the chart, passed down from the year planning page. */
    public string $year = '';

    /** Compact totals supplied by the year page to avoid calculating the same reports again.
     * @var list<array{income_cents: int|null, cost_cents: int|null}>|null
     */
    #[Locked]
    public ?array $monthlyTotals = null;

    protected ?string $pollingInterval = null;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $heading = null;

    protected ?string $maxHeight = '18rem';

    protected int|string|array $columnSpan = 'full';

    /**
     * Chart heading (translated).
     */
    public function getHeading(): string
    {
        return __('yearplan.chart.heading');
    }

    /**
     * Chart.js type: vertical bars.
     */
    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * Incomes and costs per month in euros; labels are the short German
     * month names.
     *
     * @return array{datasets: list<array{label: string, data: list<float|null>, backgroundColor: string}>, labels: list<string>}
     */
    public function getData(): array
    {
        $totals = $this->monthlyTotals;
        if ($totals === null) {
            $year = ctype_digit($this->year) && $this->year >= 2000 && $this->year <= 2100 ? (int) $this->year : (int) now()->format('Y');
            $months = array_map(fn (int $month): string => sprintf('%04d-%02d', $year, $month), range(1, 12));
            $closings = MonthlyClosing::whereIn('month', $months)->whereNotNull('closed_at')->get()->keyBy('month');
            $reports = app(SettlementCalculator::class)->calculateMany(array_values(array_diff($months, $closings->keys()->all())));
            $totals = [];
            foreach ($months as $month) {
                $report = $closings[$month]->snapshot ?? $reports[$month];
                $totals[] = $report instanceof ValidationException
                    ? ['income_cents' => null, 'cost_cents' => null]
                    : ['income_cents' => $report['total_income_cents'], 'cost_cents' => $report['total_expense_cents']];
            }
        }
        $incomes = array_map(fn (array $total): ?float => $total['income_cents'] === null ? null : round($total['income_cents'] / 100, 2), $totals);
        $costs = array_map(fn (array $total): ?float => $total['cost_cents'] === null ? null : round($total['cost_cents'] / 100, 2), $totals);

        return [
            'datasets' => [
                ['label' => __('yearplan.chart.incomes'), 'data' => $incomes, 'backgroundColor' => '#14b8a6'],
                ['label' => __('yearplan.chart.costs'), 'data' => $costs, 'backgroundColor' => '#f43f5e'],
            ],
            'labels' => __('yearplan.chart.months'),
        ];
    }

    /**
     * Chart.js options: German euro formatting for the value axis and tooltips.
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                scales: {
                    y: {
                        ticks: {
                            callback: (value) => new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(value),
                        },
                    },
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (context) => ' ' + new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(context.parsed.y),
                        },
                    },
                },
            }
            JS);
    }
}
