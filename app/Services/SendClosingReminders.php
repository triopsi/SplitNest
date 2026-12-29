<?php

namespace App\Services;

use App\Filament\Pages\Settlement;
use App\Mail\ClosingReminderMail;
use App\Models\MonthlyClosing;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/** Deliver opt-in closing reminders with persistent recipient deduplication and retry leases. */
class SendClosingReminders
{
    /**
     * Schedule this month's reminders and retry outstanding deliveries, without including financial data.
     *
     * @return array{sent: int, skipped: int, failed: int}
     */
    public function run(): array
    {
        $result = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        $settings = Settings::closingReminder();
        if (! $settings['enabled']) {
            return $result;
        }
        if (Validator::make($settings, [
            'day' => ['required', 'integer', 'between:1,31'],
            'time' => ['required', 'date_format:H:i'],
            'target' => ['required', 'in:current,previous'],
        ])->fails()) {
            Log::warning('Closing reminders skipped: invalid schedule settings.');
            $result['failed']++;

            return $result;
        }

        $configurationKey = hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR));
        $localNow = CarbonImmutable::now(config('app.timezone'));
        $dueDay = min((int) $settings['day'], $localNow->daysInMonth);
        $isDue = $localNow->day > $dueDay || ($localNow->day === $dueDay && $localNow->format('H:i') >= $settings['time']);
        $admins = User::query()->where('is_admin', true)->orderBy('id')->get()
            ->filter(fn (User $admin): bool => filter_var($admin->email, FILTER_VALIDATE_EMAIL) !== false)
            ->keyBy(fn (User $admin): string => Str::lower(trim($admin->email)));

        if ($isDue) {
            $month = ($settings['target'] === 'previous' ? $localNow->startOfMonth()->subMonth() : $localNow->startOfMonth())->format('Y-m');
            if (! $this->isClosed($month)) {
                foreach ($admins->keys() as $recipient) {
                    DB::table('closing_reminder_deliveries')->insertOrIgnore([
                        'month' => $month,
                        'recipient' => $recipient,
                        'configuration_key' => $configurationKey,
                        'created_at' => $localNow->utc(),
                        'updated_at' => $localNow->utc(),
                    ]);
                    DB::table('closing_reminder_deliveries')->where('month', $month)->where('recipient', $recipient)
                        ->whereNull('sent_at')->where('configuration_key', '!=', $configurationKey)
                        ->update(['configuration_key' => $configurationKey]);
                }
            }
        }

        $deliveries = DB::table('closing_reminder_deliveries')->whereNull('sent_at')
            ->where('configuration_key', $configurationKey)->orderBy('id')->get();
        foreach ($deliveries as $delivery) {
            if (Settings::closingReminder() !== $settings) {
                break;
            }
            $admin = isset($admins[$delivery->recipient]) ? $admins[$delivery->recipient]->fresh() : null;
            if (! $admin?->is_admin || Str::lower(trim($admin->email)) !== $delivery->recipient || $this->isClosed($delivery->month)) {
                DB::table('closing_reminder_deliveries')->where('id', $delivery->id)->whereNull('sent_at')->delete();
                $result['skipped']++;

                continue;
            }
            $now = CarbonImmutable::now('UTC');
            $token = (string) Str::uuid();
            $claimed = DB::table('closing_reminder_deliveries')->where('id', $delivery->id)->whereNull('sent_at')
                ->where(fn (Builder $query): Builder => $query->whereNull('claimed_at')->orWhere('claimed_at', '<=', $now->subMinutes(15)))
                ->update(['claimed_at' => $now, 'claim_token' => $token, 'updated_at' => $now]);
            if ($claimed !== 1) {
                $result['skipped']++;

                continue;
            }
            try {
                $locale = in_array($admin->locale, ['en', 'de'], true) ? $admin->locale : config('app.locale');
                Mail::to($admin->email)->locale($locale)->send(new ClosingReminderMail(
                    $delivery->month,
                    Settlement::getUrl(['month' => $delivery->month], panel: 'admin'),
                ));
                DB::table('closing_reminder_deliveries')->where('id', $delivery->id)->where('claim_token', $token)
                    ->update(['sent_at' => CarbonImmutable::now('UTC'), 'claim_token' => null, 'updated_at' => CarbonImmutable::now('UTC')]);
                $result['sent']++;
            } catch (Throwable $exception) {
                DB::table('closing_reminder_deliveries')->where('id', $delivery->id)->where('claim_token', $token)
                    ->update(['claim_token' => null, 'updated_at' => CarbonImmutable::now('UTC')]);
                Log::warning('Closing reminder delivery failed; retry eligible after 15 minutes.', [
                    'user_id' => $admin->id,
                    'month' => $delivery->month,
                    'exception_type' => $exception::class,
                ]);
                $result['failed']++;
            }
        }

        return $result;
    }

    /** Determine whether a monthly plan has already been closed. */
    private function isClosed(string $month): bool
    {
        return MonthlyClosing::query()->where('month', $month)->whereNotNull('closed_at')->exists();
    }
}
