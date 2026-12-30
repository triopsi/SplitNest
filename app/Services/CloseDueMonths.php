<?php

namespace App\Services;

use App\Models\MonthlyClosing;
use App\Models\User;
use App\Support\MonthlyClosingSchedule;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Close overdue plans through the normal settlement service, retaining durable per-month completion markers. */
final class CloseDueMonths
{
    /** Reuse the same calculations, locks and post-commit statement delivery as a manual closing. */
    public function __construct(private CloseMonth $closer) {}

    /** Close due plans once; retry calculation failures with a lease and preserve reopened months for manual correction.
     * @return array{closed: int, skipped: int, failed: int}
     */
    public function run(): array
    {
        $result = ['closed' => 0, 'skipped' => 0, 'failed' => 0];
        $settings = Settings::automaticClosing();
        if (! $settings['enabled']) {
            return $result;
        }
        $userId = filter_var($settings['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $admin = $userId !== false ? User::query()->where('is_admin', true)->find($userId) : null;
        if (! MonthlyClosingSchedule::isValid($settings) || ! MonthlyClosingSchedule::hasReminderBeforeClosing(Settings::closingReminder(), $settings) || ! $admin) {
            Log::warning('Automatic closing skipped: invalid schedule or responsible administrator.');
            $result['failed']++;

            return $result;
        }
        $configurationKey = hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR));
        $now = CarbonImmutable::now('UTC');
        $month = MonthlyClosingSchedule::dueMonth($settings, $now);
        if ($month !== null && ! $this->completed($month)) {
            DB::table('automatic_closing_attempts')->insertOrIgnore([
                'month' => $month, 'configuration_key' => $configurationKey, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('automatic_closing_attempts')->where('month', $month)->where('configuration_key', '!=', $configurationKey)
                ->update(['configuration_key' => $configurationKey]);
        }
        $attempts = DB::table('automatic_closing_attempts')->where('configuration_key', $configurationKey)->orderBy('month')->get();
        foreach ($attempts as $attempt) {
            if (Settings::automaticClosing() !== $settings || ! $admin->fresh()?->is_admin) {
                break;
            }
            if ($this->completed($attempt->month)) {
                DB::table('automatic_closing_attempts')->where('id', $attempt->id)->delete();
                $result['skipped']++;

                continue;
            }
            $token = (string) Str::uuid();
            $now = CarbonImmutable::now('UTC');
            $claimed = DB::table('automatic_closing_attempts')->where('id', $attempt->id)
                ->where(fn (Builder $query): Builder => $query->whereNull('claimed_at')->orWhere('claimed_at', '<=', $now->subMinutes(15)))
                ->update(['claimed_at' => $now, 'claim_token' => $token, 'updated_at' => $now]);
            if ($claimed !== 1) {
                $result['skipped']++;
                break;
            }
            if (MonthlyClosing::query()->where('month', $attempt->month)->whereNotNull('closed_at')->exists()) {
                $this->complete($attempt->month, $token);
                $result['skipped']++;

                continue;
            }
            try {
                $this->closer->close($attempt->month, $admin->id);
                $this->complete($attempt->month, $token);
                $result['closed']++;
                Log::info('Monthly plan closed automatically.', ['month' => $attempt->month, 'user_id' => $admin->id]);
            } catch (Throwable $exception) {
                $closed = MonthlyClosing::query()->where('month', $attempt->month)->whereNotNull('closed_at')->exists();
                if ($closed) {
                    $this->complete($attempt->month, $token);
                    $result['closed']++;
                } else {
                    DB::table('automatic_closing_attempts')->where('id', $attempt->id)->where('claim_token', $token)
                        ->update(['claim_token' => null, 'updated_at' => CarbonImmutable::now('UTC')]);
                }
                Log::error($closed ? 'Automatic closing saved, but statement delivery failed; inspect delivery before resending.' : 'Automatic closing failed; retry eligible after 15 minutes.', [
                    'month' => $attempt->month, 'user_id' => $admin->id, 'exception_type' => $exception::class,
                ]);
                $result['failed']++;
                if (! $closed) {
                    break;
                }
            }
        }

        return $result;
    }

    /** Read a durable marker included with settings in portable backups, even after a manual reopening. */
    private function completed(string $month): bool
    {
        return Settings::get('automatic_closing_completed:'.$month) === '1';
    }

    /** Preserve completion and remove only the owned retry lease atomically. */
    private function complete(string $month, string $token): void
    {
        DB::transaction(function () use ($month, $token): void {
            Settings::set('automatic_closing_completed:'.$month, '1');
            DB::table('automatic_closing_attempts')->where('month', $month)->where('claim_token', $token)->delete();
        });
    }
}
