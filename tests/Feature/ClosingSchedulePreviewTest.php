<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\User;
use App\Support\ClosingSchedulePreview;
use App\Support\Settings;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Protect the live calendar visualization without performing or persisting financial automation. */
class ClosingSchedulePreviewTest extends TestCase
{
    use RefreshDatabase;

    /** Build representative dates on the same axis for a particular settlement month.
     * Expects correct target offsets, end-of-month clamping and separate markers even when dates coincide.
     */
    #[DataProvider('calendarCases')]
    public function test_preview_positions_both_events_on_the_selected_calendar(string $month, string $target, string $reminderDate, string $closingDate, bool $clamped): void
    {
        $preview = ClosingSchedulePreview::make($month,
            ['enabled' => true, 'day' => '29', 'time' => '09:00', 'target' => $target],
            ['enabled' => true, 'day' => '30', 'time' => '10:00', 'target' => $target],
        );

        $this->assertSame([$reminderDate.'T09:00', $closingDate.'T10:00'], array_column($preview['events'], 'datetime'));
        $this->assertSame(['reminder', 'closing'], array_column($preview['events'], 'kind'));
        $this->assertSame($clamped, $preview['events'][1]['clamped']);
        $this->assertFalse($preview['conflict']);
        $this->assertFalse($preview['invalid']);
        $this->assertGreaterThanOrEqual(0, $preview['events'][0]['position']);
        $this->assertLessThan(100, $preview['events'][1]['position']);
        $this->assertLessThan($preview['events'][1]['position'], $preview['events'][0]['position']);
        $this->assertSame([false, true, false], array_column($preview['months'], 'target'));
    }

    /** Supply previous/current/next offsets and Gregorian month boundaries with concrete expected dates.
     * @return array<string, array{string, string, string, string, bool}>
     */
    public static function calendarCases(): array
    {
        return [
            'January plans February' => ['2027-02', 'next', '2027-01-29', '2027-01-30', false],
            'short February plans March' => ['2027-03', 'next', '2027-02-28', '2027-02-28', true],
            'leap February plans March' => ['2028-03', 'next', '2028-02-29', '2028-02-29', true],
            'previous year' => ['2027-01', 'next', '2026-12-29', '2026-12-30', false],
            'current month' => ['2027-01', 'current', '2027-01-29', '2027-01-30', false],
            'current short month' => ['2027-02', 'current', '2027-02-28', '2027-02-28', true],
            'previous month in January' => ['2026-12', 'previous', '2027-01-29', '2027-01-30', false],
        ];
    }

    /** Place a reminder before the target month and a closing after it at the scale's calendar boundaries.
     * Expects distinct chronological markers at the beginning/end rather than both being plotted in the plan month.
     */
    public function test_cross_month_targets_use_the_full_scale(): void
    {
        $preview = ClosingSchedulePreview::make('2027-02',
            ['enabled' => true, 'day' => '1', 'time' => '00:00', 'target' => 'next'],
            ['enabled' => true, 'day' => '31', 'time' => '23:59', 'target' => 'previous'],
        );

        $this->assertSame(['2027-01-01T00:00', '2027-03-31T23:59'], array_column($preview['events'], 'datetime'));
        $this->assertSame([0.0, 99.9992], array_column($preview['events'], 'position'));
        $this->assertFalse($preview['conflict']);
    }

    /** Disable either action independently or leave an enabled schedule incomplete.
     * Expects only valid enabled markers and a warning for incomplete settings instead of invented dates or an exception.
     */
    public function test_disabled_and_incomplete_schedules_do_not_create_markers(): void
    {
        $valid = ['enabled' => true, 'day' => '29', 'time' => '09:00', 'target' => 'next'];
        $disabled = array_replace($valid, ['enabled' => false]);
        $this->assertSame(['reminder'], array_column(ClosingSchedulePreview::make('2027-02', $valid, $disabled)['events'], 'kind'));
        $this->assertSame(['closing'], array_column(ClosingSchedulePreview::make('2027-02', $disabled, $valid)['events'], 'kind'));
        $this->assertSame([], ClosingSchedulePreview::make('2027-02', $disabled, $disabled)['events']);
        $invalid = ClosingSchedulePreview::make('2027-02', array_replace($valid, ['time' => '']), $valid);
        $this->assertTrue($invalid['invalid']);
        $this->assertSame(['closing'], array_column($invalid['events'], 'kind'));
    }

    /** Enter a month from an untrusted Livewire property.
     * Expects a safe empty preview for malformed and out-of-range values rather than parsing or rendering them as dates.
     */
    #[DataProvider('invalidMonths')]
    public function test_invalid_example_months_are_handled_without_parsing(string $month): void
    {
        $schedule = ['enabled' => true, 'day' => '1', 'time' => '09:00', 'target' => 'next'];

        $preview = ClosingSchedulePreview::make($month, $schedule, $schedule);

        $this->assertFalse($preview['validMonth']);
        $this->assertSame([], $preview['months']);
        $this->assertSame([], $preview['events']);
    }

    /** Cover incomplete, impossible, unsupported-range and HTML-bearing example months.
     * @return array<string, array{string}>
     */
    public static function invalidMonths(): array
    {
        return ['empty' => [''], 'impossible' => ['2027-13'], 'early' => ['1999-12'], 'late' => ['2101-01'], 'HTML' => ['<script>alert(1)</script>']];
    }

    /** Enter a reminder later than the closing, including a February coincidence.
     * Expects a visible conflict flag while retaining the two markers for inspection in chronological order.
     */
    public function test_conflicts_remain_visible_without_hiding_either_marker(): void
    {
        $preview = ClosingSchedulePreview::make('2027-03',
            ['enabled' => true, 'day' => '29', 'time' => '10:00', 'target' => 'next'],
            ['enabled' => true, 'day' => '30', 'time' => '09:00', 'target' => 'next'],
        );

        $this->assertTrue($preview['conflict']);
        $this->assertSame(['closing', 'reminder'], array_column($preview['events'], 'kind'));
        $this->assertSame(['2027-02-28T09:00', '2027-02-28T10:00'], array_column($preview['events'], 'datetime'));
    }

    /** Preview a persisted next-month schedule, then edit dates, opt-ins and the example month without saving.
     * Expects localized visible updates in the form, no outgoing mail and the original persisted settings untouched.
     */
    public function test_live_form_changes_update_dates_without_saving_or_running_automation(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-20 12:00', 'Europe/Berlin'));
        app()->setLocale('de');
        $this->actingAs(User::factory()->create(['is_admin' => true, 'locale' => 'de']));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (['enabled' => '1', 'target' => 'next', 'day' => '29', 'time' => '09:00'] as $key => $value) {
            Settings::set('closing_reminder_'.$key, $value);
        }
        $original = Settings::closingReminder();
        $page = Livewire::test(SystemSettings::class)->assertSet('closingPreviewMonth', '2027-02')
            ->assertSee('Zeitplan-Vorschau')->assertSee('29.01.2027 · 09:00')
            ->set('data.automatic_closing_enabled', true)->set('data.automatic_closing_target', 'next')
            ->set('data.automatic_closing_day', '30')->set('data.automatic_closing_time', '10:00')
            ->assertSee('30.01.2027 · 10:00')
            ->set('closingPreviewMonth', '2027-03')->assertSee('28.02.2027 · 09:00')->assertSee('28.02.2027 · 10:00')
            ->assertSee('Auf den Monatsletzten verschoben')
            ->set('data.automatic_closing_time', '08:00')->assertSee(__('settings.automatic_closing_order_error'))
            ->set('data.automatic_closing_enabled', false)->assertSee('Automatischer Abschluss deaktiviert');
        $page->set('closingPreviewMonth', '<script>alert(1)</script>')->assertSee(__('settings.timeline.invalid_month'))
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->assertSame($original, Settings::closingReminder());
        $this->assertFalse(Settings::automaticClosing()['enabled']);
        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseCount('closing_reminder_deliveries', 0);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertNothingSent();
    }
}
