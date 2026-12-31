<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemSettings;
use App\Models\User;
use App\Support\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Verify administrator-controlled reminder configuration and safe validation boundaries. */
class ClosingReminderSettingsTest extends TestCase
{
    use RefreshDatabase;

    /** Authenticate a settings administrator through the project's Filament panel. */
    private function signInAdmin(): User
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    /** Enable a schedule, reload it and then disable it.
     * Expects safe defaults and persisted administrator choices without altering closing-mail content.
     */
    public function test_schedule_can_be_enabled_changed_and_disabled(): void
    {
        $this->signInAdmin();
        $body = Settings::mailBody();
        Livewire::test(SystemSettings::class)
            ->assertSet('data.closing_reminder_enabled', false)
            ->assertSet('data.closing_reminder_target', 'previous')
            ->set('data.closing_reminder_enabled', true)
            ->set('data.closing_reminder_target', 'current')
            ->set('data.closing_reminder_day', '25')
            ->set('data.closing_reminder_time', '18:30')
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['enabled' => true, 'day' => '25', 'time' => '18:30', 'target' => 'current'], Settings::closingReminder());
        $this->assertSame($body, Settings::mailBody());
        Livewire::test(SystemSettings::class)->assertSet('data.closing_reminder_time', '18:30')
            ->set('data.closing_reminder_enabled', false)->call('save')->assertHasNoFormErrors();
        $this->assertSame(['enabled' => false, 'day' => '25', 'time' => '18:30', 'target' => 'current'], Settings::closingReminder());
    }

    /** Submit invalid reminder fields alongside a valid closing-mail edit.
     * Expects field validation and no partial settings writes.
     */
    #[DataProvider('invalidFields')]
    public function test_invalid_schedule_does_not_partially_save(string $field, mixed $value): void
    {
        $this->signInAdmin();
        Livewire::test(SystemSettings::class)->set('data.closing_reminder_enabled', true)
            ->set('data.'.$field, $value)->set('data.mail_body', 'Changed statement body')
            ->call('save')->assertHasFormErrors([$field]);

        $this->assertDatabaseCount('settings', 0);
    }

    /** Supply out-of-range and malformed user input for every new setting.
     * @return array<string, array{string, mixed}>
     */
    public static function invalidFields(): array
    {
        return [
            'day below range' => ['closing_reminder_day', '0'],
            'day above range' => ['closing_reminder_day', '32'],
            'fractional day' => ['closing_reminder_day', '1.5'],
            'time' => ['closing_reminder_time', '25:00'],
            'seconds' => ['closing_reminder_time', '09:00:01'],
            'target' => ['closing_reminder_target', 'unsupported'],
            'opt-in' => ['closing_reminder_enabled', 'invalid'],
        ];
    }

    /** Change a schedule with both pending and successful delivery records present.
     * Expects canceled pending work while preserving deduplication history for successful sends.
     */
    public function test_schedule_changes_cancel_pending_retries_only(): void
    {
        $this->signInAdmin();
        foreach (['2026-11', '2026-12'] as $month) {
            DB::table('closing_reminder_deliveries')->insert([
                'month' => $month, 'recipient' => 'admin@example.test', 'configuration_key' => str_repeat('a', 64),
                'sent_at' => $month === '2026-11' ? now() : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Livewire::test(SystemSettings::class)->set('data.closing_reminder_enabled', true)
            ->call('save')->assertHasNoFormErrors();

        $this->assertDatabaseCount('closing_reminder_deliveries', 1);
        $this->assertDatabaseHas('closing_reminder_deliveries', ['month' => '2026-11']);
    }

    /** Revoke administrator permission after loading the reminder form.
     * Expects a forbidden response with all persisted settings unchanged.
     */
    public function test_revoked_admin_cannot_enable_reminders(): void
    {
        $admin = $this->signInAdmin();
        $page = Livewire::test(SystemSettings::class)->set('data.closing_reminder_enabled', true);
        $admin->update(['is_admin' => false]);

        $page->call('save')->assertForbidden();

        $this->assertFalse(Settings::closingReminder()['enabled']);
        $this->assertDatabaseCount('settings', 0);
    }
}
