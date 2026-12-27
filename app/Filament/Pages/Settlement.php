<?php

namespace App\Filament\Pages;

use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\CloseMonth;
use App\Services\ReopenMonth;
use App\Services\SettlementCalculator;
use App\Support\Month;
use App\Support\MonthlyDashboardLayout;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;

/**
 * Monthly overview page: shows the live settlement for the selected month,
 * its frozen snapshot once closed, and the action to close a month.
 */
class Settlement extends Dashboard
{
    protected string $view = 'filament.pages.settlement';

    protected static ?string $slug = '/';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    /** Currently selected month (Y-m), kept in the URL query string. */
    #[Url]
    public string $month = '';

    /** Month number (1-12) of the month dropdown. */
    public string $monthPicker = '';

    /** Year of the year dropdown. */
    public string $yearPicker = '';

    /**
     * Default to the configured open/calendar month while respecting explicit bookmarked months.
     */
    public function mount(): void
    {
        $this->selectMonth($this->month ?: $this->defaultMonth());
    }

    /** Find the first open month at or after today, without jumping over a gap in closings. */
    private function defaultMonth(): string
    {
        $month = now()->startOfMonth();
        if (Settings::preferOpenSettlementMonth()) {
            $closed = MonthlyClosing::whereNotNull('closed_at')->where('month', '>=', $month->format('Y-m'))
                ->orderBy('month')->pluck('month');
            foreach ($closed as $closedMonth) {
                if ($closedMonth !== $month->format('Y-m') || $closedMonth === '2100-12') {
                    break;
                }
                $month->addMonth();
            }
        }

        return $month->format('Y-m');
    }

    /** Validate a navigation target, synchronize selectors and refresh all month-specific widget data. */
    public function selectMonth(string $month): void
    {
        Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
        ])->validate();
        $this->month = $month;
        $this->syncPickers();
        unset($this->settlementData, $this->monthNavigation);
        $this->resetValidation('month');
    }

    /** Validate URL/history changes while retaining the last synchronized month if validation fails. */
    public function updatedMonth(): void
    {
        $requestedMonth = $this->month;
        $this->month = sprintf('%04d-%02d', (int) $this->yearPicker, (int) $this->monthPicker);
        $this->selectMonth($requestedMonth);
    }

    /** Build accessible previous/next targets and the selected plus six upcoming calendar months.
     * @return array{previous: string|null, next: string|null, months: list<array{value: string, label: string}>}
     */
    #[Computed]
    public function monthNavigation(): array
    {
        $selected = Carbon::createFromFormat('!Y-m', $this->month);
        $months = [];
        for ($offset = 0; $offset <= 6; $offset++) {
            $month = $selected->copy()->addMonths($offset)->format('Y-m');
            if ($month > '2100-12') {
                break;
            }
            $months[] = ['value' => $month, 'label' => Month::format($month)];
        }

        return [
            'previous' => $this->month > '2000-01' ? $selected->copy()->subMonth()->format('Y-m') : null,
            'next' => $this->month < '2100-12' ? $selected->copy()->addMonth()->format('Y-m') : null,
            'months' => $months,
        ];
    }

    /**
     * Page title (translated).
     */
    public function getTitle(): string
    {
        return __('settlement.title');
    }

    /**
     * Navigation label (translated).
     */
    public static function getNavigationLabel(): string
    {
        return __('settlement.title');
    }

    /**
     * Sidebar group (translated).
     */
    public static function getNavigationGroup(): string
    {
        return __('nav.groups.overview');
    }

    /**
     * Update the settlement month when the month dropdown changes.
     */
    public function updatedMonthPicker(): void
    {
        $this->updateMonthFromPickers();
    }

    /**
     * Update the settlement month when the year dropdown changes.
     */
    public function updatedYearPicker(): void
    {
        $this->updateMonthFromPickers();
    }

    /**
     * Push the canonical month (Y-m) into the two dropdown properties.
     */
    private function syncPickers(): void
    {
        [$year, $month] = explode('-', $this->month);
        $this->yearPicker = $year;
        $this->monthPicker = (string) (int) $month;
    }

    /**
     * Combine both dropdown values into the canonical month (Y-m).
     */
    private function updateMonthFromPickers(): void
    {
        $requestedMonth = ctype_digit($this->monthPicker) && ctype_digit($this->yearPicker)
            ? sprintf('%04d-%02d', (int) $this->yearPicker, (int) $this->monthPicker) : '';
        $this->syncPickers();
        $this->selectMonth($requestedMonth);
    }

    /**
     * "Close month" action: freezes the settlement after a confirmation dialog.
     *
     * Validation problems are shown as a notification instead of an exception.
     */
    public function closeMonthAction(): Action
    {
        return Action::make('closeMonth')->label(__('settlement.close_action.label'))->icon('heroicon-o-lock-closed')
            ->requiresConfirmation()->modalHeading(__('settlement.close_action.heading'))
            ->modalDescription(__('settlement.close_action.description'))
            ->action(function (): void {
                abort_unless(Auth::user()?->is_admin, 403);
                try {
                    app(CloseMonth::class)->close($this->month, (int) Auth::id());
                    unset($this->settlementData);
                    Notification::make()->success()->title(__('settlement.close_action.success'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(__('settlement.close_action.error'))->body(collect($e->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    /**
     * "Reopen month" action: discards the frozen snapshot after a confirmation
     * dialog, so forgotten entries can be added before closing the month anew.
     *
     * Validation problems are shown as a notification instead of an exception.
     */
    public function reopenMonthAction(): Action
    {
        return Action::make('reopenMonth')->label(__('settlement.reopen_action.label'))->icon('heroicon-o-lock-open')->color('gray')
            ->requiresConfirmation()->modalHeading(__('settlement.reopen_action.heading'))
            ->modalDescription(__('settlement.reopen_action.description'))
            ->action(function (): void {
                abort_unless(Auth::user()?->is_admin, 403);
                try {
                    app(ReopenMonth::class)->reopen($this->month);
                    unset($this->settlementData);
                    Notification::make()->success()->title(__('settlement.reopen_action.success'))->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title(__('settlement.reopen_action.error'))->body(collect($e->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    /**
     * Provide the closing, the report (snapshot or live calculation) and an
     * optional problem message to the view.
     *
     * @return array{closing: MonthlyClosing|null, report: array<string, mixed>|null, problem: string|null, emails: Collection<int, string|null>}
     */
    #[Computed]
    public function settlementData(): array
    {
        $closing = MonthlyClosing::where('month', $this->month)->whereNotNull('closed_at')->first();
        try {
            $report = $closing?->snapshot ?? app(SettlementCalculator::class)->calculate($this->month);
            $problem = null;
        } catch (ValidationException $e) {
            $report = null;
            $problem = collect($e->errors())->flatten()->implode(' ');
        }

        return compact('closing', 'report', 'problem') + ['emails' => Participant::pluck('email', 'id')];
    }

    /**
     * Register the independently placeable monthly widgets in their default order.
     *
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return array_column(MonthlyDashboardLayout::widgets(), 'widget');
    }

    /**
     * Render the personal grid while keeping the hero and closing controls outside it.
     */
    public function getWidgetsContentComponent(): Component
    {
        return View::make('filament.widgets.monthly-dashboard-grid');
    }

    /**
     * Resolve the current account's layout without accepting another user's identifier.
     *
     * @return list<array{id: string, x: int, y: int, w: int, h: int}>
     */
    #[Computed]
    public function dashboardLayout(): array
    {
        return MonthlyDashboardLayout::resolve(Auth::user()?->monthly_dashboard_layout);
    }

    /**
     * Validate and save only the authenticated administrator's widget geometry.
     *
     * @param  array<array-key, mixed>  $layout
     * @return list<array{id: string, x: int, y: int, w: int, h: int}>
     */
    #[Renderless]
    public function saveDashboardLayout(array $layout): array
    {
        $user = $this->dashboardUser();
        $layout = MonthlyDashboardLayout::validate($layout);
        $user->forceFill(['monthly_dashboard_layout' => $layout])->save();
        unset($this->dashboardLayout);

        return $layout;
    }

    /**
     * Clear only the authenticated account's preferences and return the standard layout.
     *
     * @return list<array{id: string, x: int, y: int, w: int, h: int}>
     */
    #[Renderless]
    public function resetDashboardLayout(): array
    {
        $this->dashboardUser()->forceFill(['monthly_dashboard_layout' => null])->save();
        unset($this->dashboardLayout);

        return MonthlyDashboardLayout::defaults();
    }

    /**
     * Resolve the concrete Eloquent account and reject missing or revoked administrator access.
     */
    private function dashboardUser(): User
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->is_admin) {
            abort(403);
        }

        return $user;
    }

    /**
     * Use one widget column on small screens and three from the medium breakpoint.
     *
     * @return array<string, int>
     */
    public function getColumns(): array
    {
        return ['default' => 1, 'md' => 3];
    }

    /**
     * Pass the same selected month, report and participant e-mails to every widget.
     *
     * @return array{month: string, report: array<string, mixed>|null, emails: array<int, string|null>}
     */
    public function getWidgetData(): array
    {
        return [
            'month' => $this->month,
            'report' => $this->settlementData['report'],
            'emails' => $this->settlementData['emails']->all(),
        ];
    }

    /**
     * Expose the shared report, closing state and validation feedback to the page view.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return $this->settlementData;
    }
}
