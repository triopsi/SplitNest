<?php

namespace App\Filament\Pages;

use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Services\BudgetFunding;
use App\Services\ResetBudgetCarryover;
use App\Support\Month;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/** Show accumulated earmarked funds and their account holders for a selected month. */
class SavingsOverview extends Page
{
    protected string $view = 'filament.pages.savings-overview';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    /** Month whose projected or frozen closing reserves are displayed. */
    #[Url]
    public string $month = '';

    /** Default to this month while retaining direct links to historical months. */
    public function mount(): void
    {
        $this->month = $this->month ?: now()->format('Y-m');
    }

    /** Navigate without reloading the page while validating direct shortcut targets. */
    public function selectMonth(string $month): void
    {
        Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
        ])->validate();
        $this->month = $month;
        unset($this->monthNavigation);
        $this->resetValidation('month');
    }

    /** Keep navigation targets current when the native month input or URL changes. */
    public function updatedMonth(): void
    {
        unset($this->monthNavigation);
    }

    /** Reuse the monthly dashboard's bounded arrows and future month shortcuts.
     * @return array{previous: string|null, next: string|null, months: list<array{value: string, label: string}>}
     */
    #[Computed]
    public function monthNavigation(): array
    {
        return Month::navigation($this->month);
    }

    /** Confirm resetting the selected pot's incoming carryover, preserving this month's receipts. */
    public function resetCarryoverAction(): Action
    {
        return $this->carryoverAction('resetCarryover', false);
    }

    /** Confirm restoring the original carryover by removing this month's reset. */
    public function undoCarryoverResetAction(): Action
    {
        return $this->carryoverAction('undoCarryoverReset', true);
    }

    /** Build confirmed actions whose service rechecks permissions, month boundaries and frozen statements. */
    private function carryoverAction(string $name, bool $undo): Action
    {
        return Action::make($name)->label(__($undo ? 'funding.savings.undo_reset' : 'funding.savings.reset'))
            ->color('gray')->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __('funding.savings.reset_heading', [
                'name' => Budget::find((int) ($arguments['budget'] ?? 0))?->name ?? '–',
                'month' => $this->monthNavigation['months'][0]['label'] ?? $this->month,
            ]))
            ->modalSubmitActionLabel(__($undo ? 'funding.savings.undo_reset' : 'funding.savings.reset'))
            ->modalDescription(__('funding.savings.reset_help'))
            ->action(function (array $arguments) use ($undo): void {
                abort_unless(Auth::user()?->is_admin === true, 403);
                $validated = Validator::make($arguments, ['budget' => ['required', 'integer', 'exists:budgets,id']])->validate();
                try {
                    $service = app(ResetBudgetCarryover::class);
                    if ($undo) {
                        $service->undo((int) $validated['budget'], $this->month);
                    } else {
                        $service->reset((int) $validated['budget'], $this->month);
                    }
                    Notification::make()->success()->title(__('funding.savings.reset_saved'))->send();
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title(__('funding.savings.reset_error'))
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();
                }
            });
    }

    /** Name the page and browser title. */
    public function getTitle(): string
    {
        return __('funding.savings.title');
    }

    /** Name the separate overview entry in the sidebar. */
    public static function getNavigationLabel(): string
    {
        return __('funding.savings.title');
    }

    /** Keep the balance overview beside monthly and annual planning. */
    public static function getNavigationGroup(): string
    {
        return __('nav.groups.overview');
    }

    /** Resolve reserves without requiring unrelated household bills to be allocatable.
     * @return array{budgets: list<array<string, mixed>>, names: array<int, string>, total: int, closed: bool, problem: string|null}
     */
    protected function getViewData(): array
    {
        $data = ['budgets' => [], 'names' => [], 'total' => 0, 'closed' => false, 'problem' => null];
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $this->month) !== 1 || $this->month < '2000-01' || $this->month > '2100-12') {
            return [...$data, 'problem' => __('funding.savings.invalid_month')];
        }
        $closing = MonthlyClosing::where('month', $this->month)->whereNotNull('closed_at')->first();
        if ($closing) {
            if (! array_key_exists('budgets', $closing->snapshot)) {
                return [...$data, 'closed' => true, 'problem' => __('funding.savings.no_snapshot')];
            }
            $budgets = $closing->snapshot['budgets'];
            $names = array_column($closing->snapshot['participants'], 'name', 'id');
        } else {
            try {
                $budgets = app(BudgetFunding::class)->calculate($this->month, Income::orderBy('id')->get(), Expense::orderBy('id')->get())['budgets'];
            } catch (ValidationException $exception) {
                return [...$data, 'problem' => collect($exception->errors())->flatten()->implode(' ')];
            }
            $names = Participant::pluck('name', 'id')->all();
        }

        return ['budgets' => $budgets, 'names' => $names, 'total' => array_sum(array_column($budgets, 'closing_cents')), 'closed' => $closing !== null, 'problem' => null];
    }
}
