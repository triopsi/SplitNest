<?php

namespace App\Filament\Pages;

use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Services\AccountBalanceForecast;
use App\Services\SettlementCalculator;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Year planning page: lists all twelve months of the chosen year with their
 * settlement (live or frozen snapshot) and closing state.
 */
class YearPlan extends Page
{
    protected string $view = 'filament.pages.year-plan';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    /** Selected year for the planning view. */
    public string $year = '';

    /** Keep expensive calculations out of the initial page response. */
    #[Locked]
    public bool $planningLoaded = false;

    /**
     * Default the view to the current year on first load.
     */
    public function mount(): void
    {
        $this->year = $this->year ?: now()->format('Y');
    }

    /** Start planning after Livewire has displayed the page shell and loading indicator. */
    public function loadPlanning(): void
    {
        abort_unless(Auth::user()?->is_admin === true, 403);
        $this->planningLoaded = true;
    }

    /** Show a fresh loading state before calculating a different year. */
    public function updatedYear(): void
    {
        $this->planningLoaded = false;
    }

    /**
     * Page title (translated).
     */
    public function getTitle(): string
    {
        return __('yearplan.title');
    }

    /**
     * Navigation label (translated).
     */
    public static function getNavigationLabel(): string
    {
        return __('yearplan.title');
    }

    /**
     * Sidebar group (translated).
     */
    public static function getNavigationGroup(): string
    {
        return __('nav.groups.overview');
    }

    /**
     * Build one row per month for the selected year.
     *
     * @return array{rows: list<array{month: string, closed: bool, report: array<string, mixed>|null, error: string|null}>, problem: string|null, accountForecast: array<string, array<int, array<string, mixed>>>, accountParticipants: Collection<int, Participant>}
     */
    protected function getViewData(): array
    {
        $rows = [];
        if (strlen($this->year) !== 4 || ! ctype_digit($this->year) || $this->year < 2000 || $this->year > 2100) {
            return ['rows' => [], 'problem' => __('yearplan.invalid_year'), 'accountForecast' => [], 'accountParticipants' => collect()];
        }
        if (! $this->planningLoaded) {
            return ['rows' => [], 'problem' => null, 'accountForecast' => [], 'accountParticipants' => collect()];
        }
        $closings = MonthlyClosing::where('month', 'like', $this->year.'-%')->whereNotNull('closed_at')->get()->keyBy('month');
        $months = array_map(fn (int $month): string => sprintf('%04d-%02d', $this->year, $month), range(1, 12));
        $reports = app(SettlementCalculator::class)->calculateMany(array_values(array_diff($months, $closings->keys()->all())));
        foreach ($months as $month) {
            try {
                $report = $closings[$month]->snapshot ?? $reports[$month];
                if ($report instanceof ValidationException) {
                    throw $report;
                }
                $rows[] = ['month' => $month, 'closed' => isset($closings[$month]), 'report' => $report, 'error' => null];
            } catch (ValidationException $e) {
                $rows[] = ['month' => $month, 'closed' => false, 'report' => null, 'error' => collect($e->errors())->flatten()->implode(' ')];
            }
        }

        return ['rows' => $rows, 'problem' => null, 'accountForecast' => app(AccountBalanceForecast::class)->between($this->year.'-01', $this->year.'-12', $reports), 'accountParticipants' => Participant::whereNotNull('account_balance_month')->orderBy('id')->get()];
    }
}
