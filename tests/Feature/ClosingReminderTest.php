<?php

namespace Tests\Feature;

use App\Mail\ClosingReminderMail;
use App\Models\MonthlyClosing;
use App\Models\User;
use App\Services\SendClosingReminders;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Protect opt-in scheduling, administrator privacy and persistent reminder delivery semantics. */
class ClosingReminderTest extends TestCase
{
    use RefreshDatabase;

    /** Enable a known schedule, allowing each test to override only relevant settings.
     * @param  array<string, string>  $overrides
     */
    private function enableReminders(array $overrides = []): void
    {
        foreach (array_replace(['enabled' => '1', 'day' => '1', 'time' => '09:00', 'target' => 'previous'], $overrides) as $key => $value) {
            Settings::set('closing_reminder_'.$key, $value);
        }
    }

    /** Leave reminders untouched on a due date.
     * Expects no outgoing mail or delivery history until an administrator explicitly enables them.
     */
    public function test_disabled_by_default_does_not_send(): void
    {
        Mail::fake();
        User::factory()->create(['is_admin' => true]);
        $this->travelTo(Carbon::parse('2027-01-31 12:00', 'Europe/Berlin'));

        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('closing_reminder_deliveries', 0);
    }

    /** Exercise local calendar boundaries, catch-up and DST transitions.
     * Expects only due reminders with the selected previous/current/next calendar month.
     */
    #[DataProvider('scheduleCases')]
    public function test_schedule_uses_local_calendar_rules(string $instant, string $timezone, string $day, string $time, string $target, ?string $expectedMonth): void
    {
        Mail::fake();
        config(['app.timezone' => $timezone]);
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders(compact('day', 'time', 'target'));
        $this->travelTo(Carbon::parse($instant));

        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        if ($expectedMonth === null) {
            Mail::assertNothingSent();
            $this->assertDatabaseCount('closing_reminder_deliveries', 0);
        } else {
            Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->month === $expectedMonth);
            Mail::assertSentCount(1);
            $this->assertDatabaseHas('closing_reminder_deliveries', ['month' => $expectedMonth]);
            $this->assertNotNull(DB::table('closing_reminder_deliveries')->value('sent_at'));
        }
    }

    /** Supply meaningful calendar examples instead of relying on the machine timezone.
     * @return array<string, array{string, string, string, string, string, ?string}>
     */
    public static function scheduleCases(): array
    {
        return [
            'next month in advance' => ['2027-01-29T08:00:00Z', 'Europe/Berlin', '29', '09:00', 'next', '2027-02'],
            'next month after short February' => ['2027-02-28T08:00:00Z', 'Europe/Berlin', '29', '09:00', 'next', '2027-03'],
            'next month after leap February' => ['2028-02-29T08:00:00Z', 'Europe/Berlin', '29', '09:00', 'next', '2028-03'],
            'next year' => ['2027-12-29T08:00:00Z', 'Europe/Berlin', '29', '09:00', 'next', '2028-01'],
            'next month before local due time' => ['2027-01-29T07:59:00Z', 'Europe/Berlin', '29', '09:00', 'next', null],
            'before day' => ['2027-01-09T12:00:00Z', 'Europe/Berlin', '10', '09:00', 'previous', null],
            'before time' => ['2027-01-10T07:59:00Z', 'Europe/Berlin', '10', '09:00', 'previous', null],
            'due previous year' => ['2027-01-10T08:00:00Z', 'Europe/Berlin', '10', '09:00', 'previous', '2026-12'],
            'current in advance' => ['2027-01-25T08:00:00Z', 'Europe/Berlin', '25', '09:00', 'current', '2027-01'],
            'catch up missed day' => ['2027-01-31T12:00:00Z', 'Europe/Berlin', '10', '09:00', 'previous', '2026-12'],
            'short month before last day' => ['2027-02-27T12:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', null],
            'short month last day' => ['2027-02-28T08:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', '2027-02'],
            'leap month before last day' => ['2028-02-28T12:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', null],
            'leap month last day' => ['2028-02-29T08:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', '2028-02'],
            'local new year ahead of UTC' => ['2026-12-31T23:00:00Z', 'Europe/Berlin', '1', '00:00', 'previous', '2026-12'],
            'local prior year behind UTC' => ['2027-01-01T01:00:00Z', 'America/New_York', '31', '20:00', 'current', '2026-12'],
            'DST skipped time catches up' => ['2027-03-28T01:00:00Z', 'Europe/Berlin', '28', '02:30', 'current', '2027-03'],
        ];
    }

    /** Run repeatedly across a repeated DST hour and edit the schedule afterward.
     * Expects one successful mail per target month and mailbox, including after a reopen.
     */
    public function test_successful_delivery_is_not_repeated(): void
    {
        Mail::fake();
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders(['day' => '31', 'time' => '02:30', 'target' => 'current']);
        $this->travelTo(Carbon::parse('2027-10-31T00:30:00Z'));
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        $this->travelTo(Carbon::parse('2027-10-31T01:30:00Z'));
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Settings::set('closing_reminder_day', '1');
        $closing = MonthlyClosing::create(['month' => '2027-10', 'closed_at' => now(), 'snapshot' => []]);
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        $closing->update(['closed_at' => null, 'snapshot' => null]);
        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        Mail::assertSentCount(1);
        $this->assertDatabaseCount('closing_reminder_deliveries', 1);
    }

    /** Mix admins, ordinary users, duplicate mailbox casing and an invalid address.
     * Expects separate private messages only to valid, distinct administrator mailboxes.
     */
    public function test_only_administrators_receive_individual_localized_messages(): void
    {
        Mail::fake();
        $this->enableReminders();
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        User::factory()->create(['is_admin' => true, 'email' => 'admin@example.test', 'locale' => 'de']);
        User::factory()->create(['is_admin' => true, 'email' => 'ADMIN@example.test', 'locale' => 'de']);
        User::factory()->create(['is_admin' => true, 'email' => 'second@example.test', 'locale' => null]);
        User::factory()->create(['is_admin' => false, 'email' => 'regular@example.test']);
        User::factory()->create(['is_admin' => true, 'email' => 'invalid']);

        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        Mail::assertSentCount(2);
        Mail::assertSent(ClosingReminderMail::class, function (ClosingReminderMail $mail): bool {
            $this->assertCount(1, $mail->to);
            $this->assertEmpty($mail->cc);
            $this->assertEmpty($mail->bcc);
            $this->assertEmpty($mail->attachments);
            $this->assertStringContainsString('/admin?month=2026-12', $mail->url);

            return $mail->hasTo('ADMIN@example.test') && $mail->locale === 'de';
        });
        Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->hasTo('second@example.test') && $mail->locale === 'en');
        Mail::assertNotSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->hasTo('regular@example.test'));
    }

    /** Render both languages through the real application mail views.
     * Expects the correct month/link and shared design without statement amounts or PDF attachments.
     */
    public function test_mail_renders_localized_html_and_plain_text(): void
    {
        $mail = (new ClosingReminderMail('2026-12', 'https://splitnest.example.test/admin?month=2026-12'))->locale('de');
        $mail->assertSeeInHtml('Euer Monatsplan ist noch offen');
        $mail->assertSeeInHtml('Dezember 2026');
        $mail->assertSeeInHtml('background:#15816F');
        $mail->assertSeeInText('https://splitnest.example.test/admin?month=2026-12');
        $mail->assertDontSeeInHtml('€');
        $mail->assertDontSeeInText('€');
        $this->assertEmpty($mail->attachments);
        $this->assertSame('SplitNest – Offener Monatsplan 2026-12', $mail->subject);
        $english = (new ClosingReminderMail('2026-12', 'https://splitnest.example.test/admin?month=2026-12'))->locale('en');
        $english->assertSeeInHtml('December 2026');
        $english->assertSeeInText('Your monthly plan is still open');
    }

    /** Compare a closed target with an unfinished closing draft.
     * Expects closed months to be skipped while a draft can still trigger a reminder.
     */
    public function test_closed_month_is_skipped_but_unfinished_draft_is_reminded(): void
    {
        Mail::fake();
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders();
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        MonthlyClosing::create(['month' => '2026-12', 'closed_at' => now(), 'snapshot' => []]);
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('closing_reminder_deliveries', 0);

        $this->travelTo(Carbon::parse('2027-02-01 09:00', 'Europe/Berlin'));
        MonthlyClosing::create(['month' => '2027-01', 'closed_at' => null]);
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->month === '2027-01');
    }

    /** Simulate SMTP failure for one admin while another succeeds.
     * Expects a safe failure status/log, no duplicate success and a delayed retry across year boundaries.
     */
    public function test_failures_retry_after_fifteen_minutes_and_survive_year_rollover(): void
    {
        $fake = Mail::fake();
        $failedAdmin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['is_admin' => true]);
        Mail::shouldReceive('to')->andReturnUsing(function (string $email) use ($failedAdmin, $fake) {
            if ($email === $failedAdmin->email) {
                throw new RuntimeException('SMTP unavailable');
            }

            return $fake->to($email);
        });
        Log::spy();
        $this->enableReminders(['day' => '31', 'time' => '23:59', 'target' => 'current']);
        $this->travelTo(Carbon::parse('2026-12-31 23:59', 'Europe/Berlin'));

        $this->artisan('splitnest:remind-closings')->assertFailed();
        $fake->assertSentCount(1);
        $this->assertDatabaseHas('closing_reminder_deliveries', ['recipient' => $failedAdmin->email, 'sent_at' => null, 'claim_token' => null]);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['user_id'] === $failedAdmin->id && $context['month'] === '2026-12');

        Mail::swap($fake->manager);
        Mail::fake();
        $this->travelTo(Carbon::parse('2027-01-01 00:13', 'Europe/Berlin'));
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Mail::assertNothingSent();
        $this->travelTo(Carbon::parse('2027-01-01 00:14', 'Europe/Berlin'));
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->hasTo($failedAdmin->email) && $mail->month === '2026-12');
        Mail::assertSentCount(1);
        $this->assertSame(2, DB::table('closing_reminder_deliveries')->whereNotNull('sent_at')->count());
    }

    /** Attempt a second invocation while the first invocation is sending.
     * Expects the persisted claim to suppress a duplicate without relying on the scheduler lock.
     */
    public function test_delivery_claim_prevents_overlapping_manual_invocations(): void
    {
        $fake = Mail::fake();
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders();
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        Mail::shouldReceive('to')->once()->andReturnUsing(function (string $email) use ($fake) {
            $this->assertSame(['sent' => 0, 'skipped' => 1, 'failed' => 0], app(SendClosingReminders::class)->run());

            return $fake->to($email);
        });

        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        $fake->assertSentCount(1);
    }

    /** Recover an abandoned process claim rather than leaving its reminder stuck forever.
     * Expects no immediate duplicate and a successful retry after the 15-minute lease expires.
     */
    public function test_abandoned_delivery_claim_expires(): void
    {
        Mail::fake();
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders();
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        DB::table('closing_reminder_deliveries')->update(['sent_at' => null, 'claim_token' => '00000000-0000-4000-8000-000000000001']);
        Mail::fake();

        $this->travel(14)->minutes();
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        Mail::assertNothingSent();
        $this->travel(1)->minutes();
        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        Mail::assertSentCount(1);
        $this->assertNotNull(DB::table('closing_reminder_deliveries')->value('sent_at'));
        $this->assertNull(DB::table('closing_reminder_deliveries')->value('claim_token'));
    }

    /** Interrupt delivery, then change authorization, target state or opt-in before retry.
     * Expects pending work never to mail former admins or remind a newly closed month.
     */
    #[DataProvider('cancelRetryCases')]
    public function test_pending_deliveries_respect_current_state(string $change): void
    {
        $fake = Mail::fake();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP unavailable'));
        $admin = User::factory()->create(['is_admin' => true]);
        $this->enableReminders();
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        $this->artisan('splitnest:remind-closings')->assertFailed();
        $originalEmail = $admin->email;
        match ($change) {
            'disabled' => Settings::set('closing_reminder_enabled', '0'),
            'closed' => MonthlyClosing::create(['month' => '2026-12', 'closed_at' => now(), 'snapshot' => []]),
            'revoked' => $admin->update(['is_admin' => false]),
            'email changed' => $admin->update(['email' => 'new@example.test']),
            'schedule changed' => Settings::set('closing_reminder_day', '20'),
        };
        Mail::swap($fake->manager);
        Mail::fake();
        $this->travel(15)->minutes();
        $this->artisan('splitnest:remind-closings')->assertSuccessful();
        if ($change === 'email changed') {
            Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->hasTo('new@example.test'));
            Mail::assertSentCount(1);
        } else {
            Mail::assertNothingSent();
        }
        Mail::assertNotSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->hasTo($originalEmail));
    }

    /** Enumerate changes that must invalidate an old retry's permission to send.
     * @return array<string, array{string}>
     */
    public static function cancelRetryCases(): array
    {
        return array_combine(['disabled', 'closed', 'revoked', 'email changed', 'schedule changed'], array_map(fn (string $change): array => [$change], ['disabled', 'closed', 'revoked', 'email changed', 'schedule changed']));
    }

    /** Corrupt enabled configuration outside the settings form.
     * Expects a logged failure and no mail instead of silently choosing another schedule.
     */
    #[DataProvider('invalidScheduleCases')]
    public function test_invalid_persisted_schedule_fails_closed(string $key, string $value): void
    {
        Mail::fake();
        Log::spy();
        User::factory()->create(['is_admin' => true]);
        $this->enableReminders([$key => $value]);
        $this->travelTo(Carbon::parse('2027-01-31 12:00', 'Europe/Berlin'));

        $this->artisan('splitnest:remind-closings')->assertFailed();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('closing_reminder_deliveries', 0);
        Log::shouldHaveReceived('warning')->once();
    }

    /** Provide malformed schedule values that must not trigger unrequested e-mail.
     * @return array<string, array{string, string}>
     */
    public static function invalidScheduleCases(): array
    {
        return ['zero day' => ['day', '0'], 'overflow day' => ['day', '32'], 'fractional day' => ['day', '1.5'], 'invalid time' => ['time', '25:00'], 'missing time' => ['time', ''], 'unsupported target' => ['target', 'unsupported']];
    }
}
