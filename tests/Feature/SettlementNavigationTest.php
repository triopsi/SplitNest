<?php

namespace Tests\Feature;

use App\Filament\Pages\Settlement;
use App\Filament\Pages\SystemSettings;
use App\Filament\Widgets\MonthlyExpensesTable;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\CloseMonth;
use App\Services\ReopenMonth;
use App\Services\SettlementCalculator;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Dashboard navigation and footer totals retain month context, saved statements and household preferences. */
class SettlementNavigationTest extends TestCase
{
    use RefreshDatabase;

    /** Activate the installed admin panel, freeze the current date and isolate closing notifications. */
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        Mail::fake();
    }

    /** Authenticate a household administrator and supply a participant so an empty report can render. */
    private function administrator(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Participant::create(['name' => 'Alex']);

        return $admin;
    }

    /** Without a setting or current closing, the dashboard starts in today's calendar month. */
    public function test_default_starts_with_the_current_month_when_it_is_open(): void
    {
        $this->administrator();
        MonthlyClosing::create(['month' => '2026-12', 'closed_at' => now(), 'snapshot' => []]);
        MonthlyClosing::create(['month' => '2027-03', 'closed_at' => now(), 'snapshot' => []]);

        Livewire::test(Settlement::class)->assertSet('month', '2027-01')->assertSet('monthPicker', '1')->assertSet('yearPicker', '2027');
        $this->assertTrue(Settings::preferOpenSettlementMonth());
    }

    /** Consecutive closed months are skipped, but a later closing never hides an earlier open month. */
    public function test_default_skips_consecutive_closings_and_stops_at_the_first_open_month(): void
    {
        $admin = $this->administrator();
        foreach (['2027-01', '2027-02', '2027-04'] as $month) {
            app(CloseMonth::class)->close($month, $admin->id);
        }

        Livewire::test(Settlement::class)->assertSet('month', '2027-03')->assertSet('monthPicker', '3');
    }

    /** Reopening today's month makes it the default again, even if a future month remains closed. */
    public function test_reopened_month_is_no_longer_skipped(): void
    {
        $admin = $this->administrator();
        app(CloseMonth::class)->close('2027-01', $admin->id);
        app(CloseMonth::class)->close('2027-02', $admin->id);
        app(ReopenMonth::class)->reopen('2027-01');

        Livewire::test(Settlement::class)->assertSet('month', '2027-01');
    }

    /** Closing keeps the PDF accessible in the selected view while the next default visit advances. */
    public function test_closing_advances_the_next_default_visit_without_hiding_the_statement(): void
    {
        $this->administrator();
        $page = Livewire::test(Settlement::class)->callAction('closeMonth')->assertHasNoActionErrors()->assertSet('month', '2027-01');
        $closing = MonthlyClosing::sole();

        $page->assertSee(route('closings.pdf', $closing), false);
        Livewire::test(Settlement::class)->assertSet('month', '2027-02');
        $this->get(Settlement::getUrl(['month' => '2027-01']))->assertOk()->assertSee(route('closings.pdf', $closing), false);
    }

    /** A December closing advances the initial selection to January with correctly synchronized pickers. */
    public function test_default_advancement_crosses_the_year_boundary(): void
    {
        $this->travelTo(Carbon::parse('2027-12-15 12:00:00'));
        $admin = $this->administrator();
        app(CloseMonth::class)->close('2027-12', $admin->id);

        Livewire::test(Settlement::class)->assertSet('month', '2028-01')->assertSet('monthPicker', '1')->assertSet('yearPicker', '2028');
    }

    /** Explicit open or closed bookmarks override the default and remain viewable as selected. */
    public function test_explicit_months_are_never_replaced_by_the_default(): void
    {
        $admin = $this->administrator();
        app(CloseMonth::class)->close('2027-01', $admin->id);

        Livewire::test(Settlement::class, ['month' => '2027-01'])->assertSet('month', '2027-01');
        Livewire::test(Settlement::class, ['month' => '2026-11'])->assertSet('month', '2026-11');
        $this->get(Settlement::getUrl(['month' => '2027-06']))->assertOk()->assertSee(__('settlement.open_badge', ['month' => 'June 2027']));
    }

    /** Household settings persist disabling/re-enabling automatic advancement and affect subsequent dashboard loads. */
    public function test_settings_can_switch_between_calendar_and_first_open_month(): void
    {
        $admin = $this->administrator();
        app(CloseMonth::class)->close('2027-01', $admin->id);

        Livewire::test(SystemSettings::class)->assertSet('data.dashboard_open_month', true)
            ->set('data.dashboard_open_month', false)->call('save')->assertHasNoFormErrors();

        $this->assertFalse(Settings::preferOpenSettlementMonth());
        Livewire::test(Settlement::class)->assertSet('month', '2027-01');
        Livewire::test(SystemSettings::class)->assertSet('data.dashboard_open_month', false)
            ->set('data.dashboard_open_month', true)->call('save')->assertHasNoFormErrors();
        Livewire::test(Settlement::class)->assertSet('month', '2027-02');
    }

    /** The selected plus six future links cross December correctly and navigation refreshes pickers and widget keys. */
    public function test_shortcuts_and_arrows_keep_month_year_and_widgets_in_sync(): void
    {
        $this->administrator();
        $page = Livewire::test(Settlement::class, ['month' => '2027-12']);
        $navigation = $page->instance()->monthNavigation;

        $this->assertSame('2027-11', $navigation['previous']);
        $this->assertSame('2028-01', $navigation['next']);
        $this->assertSame(['2027-12', '2028-01', '2028-02', '2028-03', '2028-04', '2028-05', '2028-06'], array_column($navigation['months'], 'value'));
        foreach ($navigation['months'] as $shortcut) {
            $page->assertSee(Settlement::getUrl(['month' => $shortcut['value']]), false)->assertSee($shortcut['label']);
        }
        $page->call('selectMonth', '2028-01')->assertSet('month', '2028-01')
            ->assertSet('monthPicker', '1')->assertSet('yearPicker', '2028')
            ->assertSee('wire:key="monthly-dashboard-2028-01"', false);
        $page->set('monthPicker', '3')->assertSet('month', '2028-03');
        $this->assertSame('2028-04', $page->instance()->monthNavigation['next']);
        $page->set('month', '2027-12')->assertSet('monthPicker', '12')->assertSet('yearPicker', '2027');
    }

    /** Invalid navigation targets return validation feedback while retaining the last valid month. */
    #[DataProvider('invalidMonths')]
    public function test_invalid_navigation_targets_do_not_change_the_displayed_month(string $month): void
    {
        $this->administrator();

        Livewire::test(Settlement::class, ['month' => '2027-01'])->call('selectMonth', $month)
            ->assertHasErrors(['month'])->assertSet('month', '2027-01');
        Livewire::test(Settlement::class, ['month' => '2027-01'])->set('month', $month)
            ->assertHasErrors(['month'])->assertSet('month', '2027-01');
    }

    /** Calendar syntax and supported date bounds prevent invalid dates in navigation and widget queries.
     * @return array<string, array{string}>
     */
    public static function invalidMonths(): array
    {
        return ['invalid month' => ['2027-13'], 'non-canonical' => ['2027-1'], 'not a date' => ['<script>'], 'too early' => ['1999-12'], 'too late' => ['2101-01']];
    }

    /** At supported date boundaries, navigation never offers links outside the valid range. */
    public function test_navigation_respects_the_first_and_last_supported_months(): void
    {
        $this->administrator();
        $page = Livewire::test(Settlement::class, ['month' => '2000-01']);
        $this->assertNull($page->instance()->monthNavigation['previous']);

        $page->call('selectMonth', '2100-12');

        $this->assertNull($page->instance()->monthNavigation['next']);
        $this->assertSame(['2100-12'], array_column($page->instance()->monthNavigation['months'], 'value'));
    }

    /** Mixed private, joint and budget-funded rows sum exact assigned cents; frozen totals survive live edits. */
    public function test_cost_summaries_match_payment_shares_and_preserve_frozen_values(): void
    {
        $admin = $this->administrator();
        $first = Participant::sole();
        $second = Participant::create(['name' => 'Sam']);
        $attributes = ['name' => 'Private bill', 'payer_id' => $first->id, 'amount_cents' => 10001, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'equal', 'shares' => [['participant_id' => $first->id], ['participant_id' => $second->id]]];
        $expense = Expense::create($attributes);
        Expense::create([...$attributes, 'name' => 'Joint bill', 'payer_id' => null, 'amount_cents' => 2000]);
        $budget = Budget::factory()->create();
        Expense::create([...$attributes, 'name' => 'Budget-funded bill', 'payer_id' => $second->id, 'amount_cents' => 3000, 'budget_id' => $budget->id]);
        Income::create(['name' => 'Budget funding', 'participant_id' => $second->id, 'budget_id' => $budget->id, 'amount_cents' => 500, 'start_month' => '2027-01', 'interval_months' => 1]);
        $report = app(SettlementCalculator::class)->calculate('2027-01');

        Livewire::test(MonthlyExpensesTable::class, ['month' => '2027-01', 'report' => $report])
            ->assertTableColumnSummarySet('amount_cents', 'total', 15001)
            ->assertTableColumnSummarySet('allocation_'.$first->id, 'total', 7251)
            ->assertTableColumnSummarySet('allocation_'.$second->id, 'total', 7750)
            ->assertSee('72,51 €')->assertSee('77,50 €')->assertSee('150,01 €');
        $this->assertSame([7251, 7750], array_column($report['participants'], 'share_cents'));
        $this->assertSame(3750, $report['transfers'][0]['amount_cents']);
        $closing = app(CloseMonth::class)->close('2027-01', $admin->id);
        $expense->update(['amount_cents' => 90000]);
        Livewire::test(MonthlyExpensesTable::class, ['month' => '2027-01'])
            ->assertTableColumnSummarySet('amount_cents', 'total', 15001)
            ->assertTableColumnSummarySet('allocation_'.$first->id, 'total', 7251);
        $this->assertSame($report, $closing->fresh()->snapshot);
    }

    /** An unassigned participant has an explicit zero summary instead of a missing or invented share. */
    public function test_cost_summaries_show_zero_for_participants_without_allocations(): void
    {
        $this->administrator();
        $first = Participant::sole();
        $second = Participant::create(['name' => 'Sam']);
        Expense::create(['name' => 'Personal cost', 'payer_id' => $first->id, 'amount_cents' => 101, 'start_month' => '2027-01', 'interval_months' => 1, 'split_mode' => 'personal', 'shares' => [['participant_id' => $first->id]]]);

        Livewire::test(MonthlyExpensesTable::class, ['month' => '2027-01'])
            ->assertTableColumnSummarySet('allocation_'.$second->id, 'total', 0)->assertSee('0,00 €');
    }

    /** Submit invalid picker values, then an invalid history target and finally a valid shortcut.
     * Expects selectors/report to retain the last valid month and validation errors to clear on recovery.
     */
    #[DataProvider('invalidPickerValues')]
    public function test_invalid_picker_updates_cannot_poison_subsequent_navigation(string $picker, string $value): void
    {
        $this->administrator();
        $page = Livewire::test(Settlement::class, ['month' => '2027-06']);

        $page->set($picker, $value)->assertHasErrors(['month'])
            ->assertSet('month', '2027-06')->assertSet('monthPicker', '6')->assertSet('yearPicker', '2027');
        $page->set('month', 'not-a-month')->assertHasErrors(['month'])->assertSet('month', '2027-06');
        $page->call('selectMonth', '2027-07')->assertHasNoErrors()
            ->assertSet('month', '2027-07')->assertSet('monthPicker', '7')
            ->assertSee('wire:key="monthly-dashboard-2027-07"', false);
    }

    /** Reject malformed and out-of-range values independently for both dropdowns.
     * @return array<string, array{string, string}>
     */
    public static function invalidPickerValues(): array
    {
        return [
            'zero month' => ['monthPicker', '0'], 'thirteenth month' => ['monthPicker', '13'],
            'text month' => ['monthPicker', 'June'], 'fractional month' => ['monthPicker', '1.5'],
            'early year' => ['yearPicker', '1999'], 'late year' => ['yearPicker', '2101'],
            'text year' => ['yearPicker', 'year'],
        ];
    }

    /** Ignore a draft closing whose closed_at remains null.
     * Expects the draft month to stay the default even when later months are already closed.
     */
    public function test_unfinished_closings_are_not_treated_as_completed_months(): void
    {
        $admin = $this->administrator();
        MonthlyClosing::create(['month' => '2027-01', 'closed_at' => null]);
        app(CloseMonth::class)->close('2027-02', $admin->id);

        Livewire::test(Settlement::class)->assertSet('month', '2027-01');
    }
}
