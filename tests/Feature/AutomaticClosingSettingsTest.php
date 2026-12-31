<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Verify opt-in financial automation and reminder/deadline validation through the actual settings form. */
class AutomaticClosingSettingsTest extends TestCase
{
    use RefreshDatabase;

    /** Open the real settings form as its responsible administrator. */
    private function page(): Testable
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::test(SystemSettings::class);
    }

    /** Enable, reload and disable automation independently of reminder delivery.
     * Expects safe defaults, persisted deadlines and no loss of durable completed-month markers.
     */
    public function test_administrator_can_enable_and_disable_automatic_closing(): void
    {
        $page = $this->page();
        $page->assertSet('data.automatic_closing_enabled', false)
            ->assertSet('data.automatic_closing_target', 'previous')
            ->set('data.automatic_closing_enabled', true)->set('data.automatic_closing_day', '7')
            ->set('data.automatic_closing_time', '18:30')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['enabled' => true, 'day' => '7', 'time' => '18:30', 'target' => 'previous', 'user_id' => (string) auth()->id()], Settings::automaticClosing());
        Settings::set('automatic_closing_completed:2027-01', '1');
        DB::table('automatic_closing_attempts')->insert(['month' => '2027-02', 'configuration_key' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now()]);

        Livewire::test(SystemSettings::class)->assertSet('data.automatic_closing_time', '18:30')
            ->set('data.automatic_closing_enabled', false)->call('save')->assertHasNoFormErrors();

        $this->assertFalse(Settings::automaticClosing()['enabled']);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        $this->assertSame('1', Settings::get('automatic_closing_completed:2027-01'));
    }

    /** Save the requested advance-month workflow through the actual Filament form.
     * Expects both next-month choices, days and times to survive a fresh page load without enabling anything implicitly.
     */
    public function test_next_month_reminder_and_closing_settings_persist(): void
    {
        $this->page()->set('data.closing_reminder_enabled', true)->set('data.automatic_closing_enabled', true)
            ->set('data.closing_reminder_target', 'next')->set('data.closing_reminder_day', '29')->set('data.closing_reminder_time', '09:00')
            ->set('data.automatic_closing_target', 'next')->set('data.automatic_closing_day', '30')->set('data.automatic_closing_time', '10:00')
            ->call('save')->assertHasNoFormErrors();

        Livewire::test(SystemSettings::class)
            ->assertSet('data.closing_reminder_enabled', true)->assertSet('data.closing_reminder_target', 'next')
            ->assertSet('data.closing_reminder_day', '29')->assertSet('data.closing_reminder_time', '09:00')
            ->assertSet('data.automatic_closing_enabled', true)->assertSet('data.automatic_closing_target', 'next')
            ->assertSet('data.automatic_closing_day', '30')->assertSet('data.automatic_closing_time', '10:00');
        $this->assertSame('next', Settings::closingReminder()['target']);
        $this->assertSame('next', Settings::automaticClosing()['target']);
    }

    /** Compare deadlines for the same target month instead of merely comparing their day numbers.
     * Expects accepted advance/retrospective schedules and rejection of reminders at or after closing, including short months.
     */
    #[DataProvider('chronologyCases')]
    public function test_reminders_must_precede_the_closing_deadline(string $reminderTarget, string $reminderDay, string $reminderTime, string $closingTarget, string $closingDay, string $closingTime, bool $valid): void
    {
        $page = $this->page()->set('data.closing_reminder_enabled', true)->set('data.automatic_closing_enabled', true)
            ->set('data.closing_reminder_target', $reminderTarget)->set('data.closing_reminder_day', $reminderDay)->set('data.closing_reminder_time', $reminderTime)
            ->set('data.automatic_closing_target', $closingTarget)->set('data.automatic_closing_day', $closingDay)->set('data.automatic_closing_time', $closingTime)
            ->call('save');

        if ($valid) {
            $page->assertHasNoFormErrors();
            $this->assertTrue(Settings::automaticClosing()['enabled']);
            $this->assertTrue(Settings::closingReminder()['enabled']);
        } else {
            $page->assertHasFormErrors(['automatic_closing_time', 'closing_reminder_time']);
            $this->assertDatabaseCount('settings', 0);
        }
    }

    /** Supply schedules whose relative order changes with target choice and month length.
     * @return array<string, array{string, string, string, string, string, string, bool}>
     */
    public static function chronologyCases(): array
    {
        return [
            'next month before it starts' => ['next', '29', '09:00', 'next', '30', '10:00', true],
            'next month same instant in February' => ['next', '29', '09:00', 'next', '30', '09:00', false],
            'next month same instant' => ['next', '15', '09:00', 'next', '15', '09:00', false],
            'next month later reminder' => ['next', '30', '10:00', 'next', '29', '09:00', false],
            'next month reminder before current month closing' => ['next', '31', '23:59', 'current', '1', '00:00', true],
            'next month reminder before previous month closing' => ['next', '31', '23:59', 'previous', '1', '00:00', true],
            'current month reminder after next month closing' => ['current', '1', '00:00', 'next', '31', '23:59', false],
            'previous month reminder after next month closing' => ['previous', '1', '00:00', 'next', '31', '23:59', false],
            'normal previous month' => ['previous', '1', '09:00', 'previous', '5', '09:00', true],
            'normal current month' => ['current', '25', '09:00', 'current', '28', '09:00', true],
            'same day later time' => ['previous', '5', '09:00', 'previous', '5', '10:00', true],
            'same instant' => ['previous', '5', '09:00', 'previous', '5', '09:00', false],
            'later reminder' => ['previous', '6', '09:00', 'previous', '5', '09:00', false],
            'February collapses days' => ['current', '30', '09:00', 'current', '31', '09:00', false],
            'February still has time gap' => ['current', '30', '09:00', 'current', '31', '10:00', true],
            'advance reminder then following month closing' => ['current', '25', '09:00', 'previous', '1', '09:00', true],
            'retrospective reminder after advance closing' => ['previous', '1', '09:00', 'current', '25', '09:00', false],
        ];
    }

    /** Submit malformed new settings alongside an otherwise valid preference change.
     * Expects validation feedback and no partial writes or accidental enablement.
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_fields_do_not_save_any_settings(string $field, mixed $value): void
    {
        $this->page()->set('data.automatic_closing_enabled', true)->set('data.'.$field, $value)
            ->set('data.mail_body', 'Changed statement text')->call('save')->assertHasFormErrors([$field]);

        $this->assertDatabaseCount('settings', 0);
    }

    /** Cover malformed days/times/targets, explicit opt-in and nonexistent responsible administrators.
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFields(): array
    {
        return [
            'zero day' => ['automatic_closing_day', '0'],
            'overflow day' => ['automatic_closing_day', '32'],
            'fractional day' => ['automatic_closing_day', '1.5'],
            'time' => ['automatic_closing_time', '25:00'],
            'target' => ['automatic_closing_target', 'unsupported'],
            'opt-in' => ['automatic_closing_enabled', 'invalid'],
            'missing administrator' => ['automatic_closing_user_id', '999999'],
        ];
    }

    /** Choose an existing ordinary user as the closing actor.
     * Expects validation to prevent financial automation under an unprivileged account.
     */
    public function test_responsible_user_must_be_an_administrator(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $this->page()->set('data.automatic_closing_enabled', true)->set('data.automatic_closing_user_id', (string) $user->id)
            ->call('save')->assertHasFormErrors(['automatic_closing_user_id']);

        $this->assertDatabaseCount('settings', 0);
    }

    /** Revoke the caller's administrator access after opening the form.
     * Expects a forbidden response and no persisted automation settings.
     */
    public function test_revoked_administrator_cannot_enable_financial_automation(): void
    {
        $page = $this->page()->set('data.automatic_closing_enabled', true);
        auth()->user()->update(['is_admin' => false]);

        $page->call('save')->assertForbidden();

        $this->assertDatabaseCount('settings', 0);
    }
}
