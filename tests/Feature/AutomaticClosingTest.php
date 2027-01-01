<?php

namespace Tests\Feature;

use App\Events\MonthClosed;
use App\Mail\ClosingReminderMail;
use App\Mail\MonthClosedMail;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\Income;
use App\Models\MonthlyClosing;
use App\Models\Participant;
use App\Models\User;
use App\Services\CloseDueMonths;
use App\Services\CloseMonth;
use App\Services\HouseholdBackup;
use App\Services\ReopenMonth;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Protect optional automatic financial closings and their coordination with reminders and manual corrections. */
class AutomaticClosingTest extends TestCase
{
    use RefreshDatabase;

    /** Enable a deadline under a specific administrator without changing any live household settings.
     * @param  array<string, string>  $overrides
     */
    private function enable(User $admin, array $overrides = []): void
    {
        foreach (array_replace(['enabled' => '1', 'day' => '5', 'time' => '09:00', 'target' => 'previous', 'user_id' => (string) $admin->id], $overrides) as $key => $value) {
            Settings::set('automatic_closing_'.$key, $value);
        }
    }

    /** Keep an otherwise eligible month open with the factory-default settings.
     * Expects no closing, statement mail or retry work until explicitly enabled.
     */
    public function test_default_settings_do_not_close_any_month(): void
    {
        Mail::fake();
        User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertNothingSent();
    }

    /** Catch up a deadline and an earlier reminder during the same scheduler run.
     * Expects one frozen settlement and real statement PDF, with no obsolete reminder or duplicate mail.
     */
    public function test_due_closing_precedes_reminders_and_sends_the_normal_statement_once(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        Expense::create(['name' => 'Rent', 'payer_id' => $person->id, 'amount' => '100', 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]], 'start_month' => '2027-01', 'interval_months' => 1]);
        $this->enable($admin);
        Settings::set('closing_reminder_enabled', '1');
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $closing = MonthlyClosing::sole();
        $this->assertSame('2027-01', $closing->month);
        $this->assertSame($admin->id, $closing->closed_by);
        $this->assertNotNull($closing->closed_at);
        $this->assertSame(10000, $closing->snapshot['total_expense_cents']);
        $this->assertSame('1', Settings::get('automatic_closing_completed:2027-01'));
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertSent(MonthClosedMail::class, fn (MonthClosedMail $mail): bool => $mail->hasTo('alex@example.test') && str_starts_with($mail->pdfData, '%PDF'));
        Mail::assertSentCount(1);
        Mail::assertNotSent(ClosingReminderMail::class);
    }

    /** Apply the same wall-clock rules to automatic closings as to reminders.
     * Expects the correct previous/current/next target and no premature closing at month, leap-year or DST boundaries.
     */
    #[DataProvider('calendarCases')]
    public function test_deadline_uses_local_calendar_rules(string $instant, string $timezone, string $day, string $time, string $target, ?string $expected): void
    {
        Mail::fake();
        config(['app.timezone' => $timezone]);
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin, compact('day', 'time', 'target'));
        $this->travelTo(Carbon::parse($instant));

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        if ($expected === null) {
            $this->assertDatabaseCount('monthly_closings', 0);
            $this->assertDatabaseCount('automatic_closing_attempts', 0);
        } else {
            $this->assertSame($expected, MonthlyClosing::sole()->month);
            $this->assertNotNull(MonthlyClosing::sole()->closed_at);
        }
        Mail::assertNothingSent();
    }

    /** Supply controlled local-time examples, including early closure of the current planning month.
     * @return array<string, array{string, string, string, string, string, ?string}>
     */
    public static function calendarCases(): array
    {
        return [
            'next month before day' => ['2027-01-29T12:00:00Z', 'Europe/Berlin', '30', '10:00', 'next', null],
            'next month before time' => ['2027-01-30T08:59:00Z', 'Europe/Berlin', '30', '10:00', 'next', null],
            'next month due' => ['2027-01-30T09:00:00Z', 'Europe/Berlin', '30', '10:00', 'next', '2027-02'],
            'next month across year' => ['2027-12-30T09:00:00Z', 'Europe/Berlin', '30', '10:00', 'next', '2028-01'],
            'next month behind UTC' => ['2027-01-01T01:00:00Z', 'America/New_York', '31', '20:00', 'next', '2027-01'],
            'before day' => ['2027-02-04T12:00:00Z', 'Europe/Berlin', '5', '09:00', 'previous', null],
            'before time' => ['2027-02-05T07:59:00Z', 'Europe/Berlin', '5', '09:00', 'previous', null],
            'at deadline' => ['2027-02-05T08:00:00Z', 'Europe/Berlin', '5', '09:00', 'previous', '2027-01'],
            'current in advance' => ['2027-02-25T08:00:00Z', 'Europe/Berlin', '25', '09:00', 'current', '2027-02'],
            'catch up' => ['2027-02-20T08:00:00Z', 'Europe/Berlin', '5', '09:00', 'previous', '2027-01'],
            'short month early' => ['2027-02-27T12:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', null],
            'short month due' => ['2027-02-28T08:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', '2027-02'],
            'leap month early' => ['2028-02-28T12:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', null],
            'leap month due' => ['2028-02-29T08:00:00Z', 'Europe/Berlin', '31', '09:00', 'current', '2028-02'],
            'previous year' => ['2026-12-31T23:00:00Z', 'Europe/Berlin', '1', '00:00', 'previous', '2026-12'],
            'timezone behind UTC' => ['2027-01-01T01:00:00Z', 'America/New_York', '31', '20:00', 'current', '2026-12'],
            'DST gap' => ['2027-03-28T01:00:00Z', 'Europe/Berlin', '28', '02:30', 'current', '2027-03'],
        ];
    }

    /** Remind about an upcoming plan, then freeze it only when its later deadline arrives.
     * Expects the upcoming month's link, deadline, amounts and PDF exactly once across short months and year boundaries.
     */
    #[DataProvider('nextMonthWorkflowCases')]
    public function test_next_month_workflow_reminds_then_closes_or_preserves_a_manual_closing(string $reminderAt, string $closingAt, string $month, bool $manual): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        Expense::create(['name' => 'Upcoming rent', 'payer_id' => $person->id, 'amount' => '100', 'split_mode' => 'personal', 'shares' => [['participant_id' => $person->id]], 'start_month' => $month, 'interval_months' => 1]);
        $this->enable($admin, ['target' => 'next', 'day' => '30', 'time' => '10:00']);
        Settings::set('closing_reminder_enabled', '1');
        Settings::set('closing_reminder_target', 'next');
        Settings::set('closing_reminder_day', '29');
        $this->travelTo(Carbon::parse($reminderAt, 'Europe/Berlin')->subMinute());
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo(Carbon::parse($reminderAt, 'Europe/Berlin'));
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertSent(ClosingReminderMail::class, function (ClosingReminderMail $mail) use ($month, $closingAt): bool {
            $this->assertSame($month, $mail->month);
            $this->assertStringContainsString('month='.$month, $mail->url);
            $this->assertSame($closingAt.' Europe/Berlin', $mail->automaticClosingDeadline);
            $mail->assertSeeInHtml($closingAt.' Europe/Berlin');
            $mail->assertSeeInText($closingAt.' Europe/Berlin');

            return $mail->hasTo(User::sole()->email);
        });
        $this->travelTo(Carbon::parse($closingAt, 'Europe/Berlin')->subMinute());
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->assertDatabaseCount('monthly_closings', 0);
        if ($manual) {
            app(CloseMonth::class)->close($month, $admin->id);
        }
        $this->travelTo(Carbon::parse($closingAt, 'Europe/Berlin'));
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $closing = MonthlyClosing::sole();
        $this->assertSame($month, $closing->month);
        $this->assertNotNull($closing->closed_at);
        $this->assertSame($admin->id, $closing->closed_by);
        $this->assertSame(10000, $closing->snapshot['total_expense_cents']);
        $this->assertSame('1', Settings::get('automatic_closing_completed:'.$month));
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertSent(ClosingReminderMail::class, 1);
        Mail::assertSent(MonthClosedMail::class, fn (MonthClosedMail $mail): bool => $mail->hasTo('alex@example.test') && $mail->closing->month === $month && str_starts_with($mail->pdfData, '%PDF'));
        Mail::assertSentCount(2);
    }

    /** Supply concrete end-of-month schedules, preserving a reminder/time gap when days coincide in February.
     * @return array<string, array{string, string, string, bool}>
     */
    public static function nextMonthWorkflowCases(): array
    {
        return [
            'January plans February' => ['2027-01-29 09:00', '2027-01-30 10:00', '2027-02', false],
            'manual closing before deadline' => ['2027-01-29 09:00', '2027-01-30 10:00', '2027-02', true],
            'short February plans March' => ['2027-02-28 09:00', '2027-02-28 10:00', '2027-03', false],
            'leap February plans March' => ['2028-02-29 09:00', '2028-02-29 10:00', '2028-03', false],
            'December plans next year' => ['2027-12-29 09:00', '2027-12-30 10:00', '2028-01', false],
        ];
    }

    /** Reach a deadline for a month already closed manually.
     * Expects the original snapshot to remain unchanged, no mail and a recorded completed deadline.
     */
    public function test_manual_closing_is_preserved_and_not_sent_again(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        MonthlyClosing::create(['month' => '2027-01', 'closed_at' => now(), 'closed_by' => $admin->id, 'snapshot' => ['preserved' => true]]);
        $this->enable($admin);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $this->assertSame(['preserved' => true], MonthlyClosing::sole()->snapshot);
        $this->assertSame('1', Settings::get('automatic_closing_completed:2027-01'));
        Mail::assertNothingSent();
    }

    /** Reopen an automatically closed plan and then restore its portable backup.
     * Expects the durable completion marker to survive restore and leave the reopened month for manual correction.
     */
    public function test_reopened_month_stays_open_even_after_a_portable_backup_restore(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        app(ReopenMonth::class)->reopen('2027-01');
        $path = tempnam(sys_get_temp_dir(), 'automatic-closing-backup-');
        try {
            app(HouseholdBackup::class)->exportToZip($path);
            DB::table('settings')->where('key', 'automatic_closing_completed:2027-01')->delete();
            app(HouseholdBackup::class)->importFromZip($path);
            $this->travel(1)->days();

            $this->artisan('splitnest:process-closings')->assertSuccessful();

            $this->assertNull(MonthlyClosing::sole()->closed_at);
            $this->assertSame('1', Settings::get('automatic_closing_completed:2027-01'));
            Mail::assertNothingSent();
        } finally {
            unlink($path);
        }
    }

    /** Fail a calculation, repair the missing income and pass into the next month.
     * Expects no partial snapshot, a 15-minute retry delay and a retry of the original target rather than the new month.
     */
    public function test_calculation_failure_retries_original_target_after_fifteen_minutes(): void
    {
        Mail::fake();
        Log::spy();
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Alex']);
        Expense::create(['name' => 'Rent', 'payer_id' => $person->id, 'amount' => '100', 'split_mode' => 'income', 'shares' => [['participant_id' => $person->id]], 'start_month' => '2027-01', 'interval_months' => 1]);
        $this->enable($admin, ['target' => 'current', 'day' => '31', 'time' => '23:59']);
        $this->travelTo(Carbon::parse('2027-01-31 23:59', 'Europe/Berlin'));
        $this->artisan('splitnest:process-closings')->assertFailed();
        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseHas('automatic_closing_attempts', ['month' => '2027-01', 'claim_token' => null]);
        Log::shouldHaveReceived('error')->once();
        Income::create(['participant_id' => $person->id, 'name' => 'Salary', 'amount' => '1000', 'start_month' => '2027-01', 'interval_months' => 1]);
        $this->travel(14)->minutes();
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->assertDatabaseCount('monthly_closings', 0);
        $this->travel(1)->minutes();

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $this->assertSame('2027-01', MonthlyClosing::sole()->month);
        $this->assertNotNull(MonthlyClosing::sole()->closed_at);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertNothingSent();
    }

    /** Start a second processing run while the first closing's post-commit event is still being delivered.
     * Expects the active lease to suppress overlapping work and exactly one statement dispatch.
     */
    public function test_overlapping_run_does_not_close_or_deliver_twice(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        $this->enable($admin);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));
        Event::listen(MonthClosed::class, function (): void {
            $this->assertSame(['closed' => 0, 'skipped' => 1, 'failed' => 0], app(CloseDueMonths::class)->run());
        });

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        Mail::assertSent(MonthClosedMail::class, 1);
        $this->assertDatabaseCount('monthly_closings', 1);
    }

    /** Fail statement delivery after the normal closing transaction has committed.
     * Expects the frozen closing to remain saved and no whole-batch retry that could duplicate already accepted mail.
     */
    public function test_post_commit_mail_failure_does_not_reclose_the_month(): void
    {
        $fake = Mail::fake();
        Mail::shouldReceive('to')->andReturnUsing(function (Participant $participant) use ($fake) {
            if ($participant->email === 'failed@example.test') {
                throw new RuntimeException('SMTP unavailable');
            }

            return $fake->to($participant);
        });
        Log::spy();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex', 'email' => 'alex@example.test']);
        Participant::create(['name' => 'Sam', 'email' => 'failed@example.test']);
        $this->enable($admin);
        Settings::set('closing_reminder_enabled', '1');
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertNotNull(MonthlyClosing::sole()->closed_at);
        $this->assertSame('1', Settings::get('automatic_closing_completed:2027-01'));
        $fake->assertSent(MonthClosedMail::class, fn (MonthClosedMail $mail): bool => $mail->hasTo('alex@example.test'));
        $fake->assertSentCount(1);
        $fake->assertNotSent(ClosingReminderMail::class);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => str_contains($message, 'statement delivery failed'));
        Mail::swap($fake->manager);
        Mail::fake();
        $this->travel(16)->minutes();
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('monthly_closings', 1);
    }

    /** Encounter a later saved closing while budgets make the earlier month order-sensitive.
     * Expects the existing manual-closing guard to reject automation rather than silently rewriting carryovers.
     */
    public function test_existing_budget_closing_order_validation_is_preserved(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        Budget::factory()->create();
        MonthlyClosing::create(['month' => '2027-02', 'closed_at' => now(), 'snapshot' => ['budgets' => []]]);
        $this->enable($admin);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertDatabaseMissing('monthly_closings', ['month' => '2027-01']);
        $this->assertDatabaseHas('automatic_closing_attempts', ['month' => '2027-01']);
        Mail::assertNothingSent();
    }

    /** Revoke the responsible administrator, with another administrator still present.
     * Expects no implicit actor substitution or automatic financial action.
     */
    public function test_revoked_responsible_administrator_blocks_closing(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin);
        $admin->update(['is_admin' => false]);
        $this->travelTo(Carbon::parse('2027-02-05 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertNothingSent();
    }

    /** Corrupt enabled configuration outside the administrator form.
     * Expects a logged failure and no closing, mail or pending financial work.
     */
    #[DataProvider('invalidPersistedSettings')]
    public function test_invalid_persisted_settings_fail_closed(string $key, string $value): void
    {
        Mail::fake();
        Log::spy();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin, [$key => $value]);
        $this->travelTo(Carbon::parse('2027-02-28 12:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseCount('automatic_closing_attempts', 0);
        Mail::assertNothingSent();
        Log::shouldHaveReceived('warning')->once();
    }

    /** Supply malformed deadlines and actor identifiers without relying on form validation.
     * @return array<string, array{string, string}>
     */
    public static function invalidPersistedSettings(): array
    {
        return ['day' => ['day', '32'], 'time' => ['time', '25:00'], 'target' => ['target', 'unsupported'], 'actor' => ['user_id', 'invalid'], 'missing actor' => ['user_id', '999999'], 'overflow actor' => ['user_id', '9999999999999999999999999']];
    }

    /** Persist a reminder after the closing deadline, bypassing normal form validation.
     * Expects automatic financial action to fail closed while the ordinary reminder can still alert an administrator.
     */
    public function test_inconsistent_persisted_reminder_order_blocks_automatic_closing(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin);
        Settings::set('closing_reminder_enabled', '1');
        Settings::set('closing_reminder_day', '7');
        $this->travelTo(Carbon::parse('2027-02-08 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->automaticClosingDeadline === null);
        Mail::assertNotSent(MonthClosedMail::class);
    }

    /** Keep an invalid earlier plan pending while a later month's data is otherwise valid.
     * Expects no out-of-order automatic closing that could prevent repairing the earlier month.
     */
    public function test_earlier_failure_holds_back_later_automatic_closings(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $person = Participant::create(['name' => 'Alex']);
        Expense::create(['name' => 'Rent', 'payer_id' => $person->id, 'amount' => '100', 'split_mode' => 'income', 'shares' => [['participant_id' => $person->id]], 'start_month' => '2027-01', 'interval_months' => 1]);
        Income::create(['participant_id' => $person->id, 'name' => 'Salary', 'amount' => '1000', 'start_month' => '2027-02', 'interval_months' => 1]);
        $this->enable($admin, ['target' => 'current', 'day' => '1']);
        $this->travelTo(Carbon::parse('2027-01-01 09:00', 'Europe/Berlin'));
        $this->artisan('splitnest:process-closings')->assertFailed();
        $this->travelTo(Carbon::parse('2027-02-01 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertFailed();

        $this->assertDatabaseCount('monthly_closings', 0);
        $this->assertDatabaseCount('automatic_closing_attempts', 2);
        $this->assertDatabaseHas('automatic_closing_attempts', ['month' => '2027-02', 'claimed_at' => null]);
        Mail::assertNothingSent();
    }

    /** Remind in advance while the configured closing happens in the following calendar month.
     * Expects the displayed deadline to clamp February correctly and carry December into the next year.
     */
    #[DataProvider('deadlineLabels')]
    public function test_advance_reminders_show_the_correct_following_month_deadline(string $now, string $expected): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->enable($admin, ['day' => '31']);
        Settings::set('closing_reminder_enabled', '1');
        Settings::set('closing_reminder_target', 'current');
        Settings::set('closing_reminder_day', '25');
        $this->travelTo(Carbon::parse($now, 'Europe/Berlin'));

        $this->artisan('splitnest:remind-closings')->assertSuccessful();

        Mail::assertSent(ClosingReminderMail::class, fn (ClosingReminderMail $mail): bool => $mail->automaticClosingDeadline === $expected);
        $this->assertDatabaseCount('monthly_closings', 0);
    }

    /** Supply deadline labels spanning short months, leap years and year rollover.
     * @return array<string, array{string, string}>
     */
    public static function deadlineLabels(): array
    {
        return [
            'February' => ['2027-01-25 09:00', '2027-02-28 09:00 Europe/Berlin'],
            'leap February' => ['2028-01-25 09:00', '2028-02-29 09:00 Europe/Berlin'],
            'year rollover' => ['2027-12-25 09:00', '2028-01-31 09:00 Europe/Berlin'],
        ];
    }

    /** Send an early reminder with the automatic closing deadline attached.
     * Expects the reminder before the deadline, then a closing without another reminder when it becomes due.
     */
    public function test_early_reminder_mentions_the_upcoming_automatic_closing(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        Participant::create(['name' => 'Alex']);
        $this->enable($admin);
        Settings::set('closing_reminder_enabled', '1');
        $this->travelTo(Carbon::parse('2027-02-01 09:00', 'Europe/Berlin'));

        $this->artisan('splitnest:process-closings')->assertSuccessful();

        $this->assertDatabaseCount('monthly_closings', 0);
        Mail::assertSent(ClosingReminderMail::class, function (ClosingReminderMail $mail): bool {
            $this->assertSame('2027-01', $mail->month);
            $this->assertSame('2027-02-05 09:00 Europe/Berlin', $mail->automaticClosingDeadline);
            $mail->assertSeeInHtml('2027-02-05 09:00 Europe/Berlin');
            $mail->assertSeeInText('2027-02-05 09:00 Europe/Berlin');

            return true;
        });
        $this->travel(4)->days();
        $this->artisan('splitnest:process-closings')->assertSuccessful();
        $this->assertNotNull(MonthlyClosing::sole()->closed_at);
        Mail::assertSent(ClosingReminderMail::class, 1);
    }
}
