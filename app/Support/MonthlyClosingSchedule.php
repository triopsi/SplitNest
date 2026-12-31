<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Share local-calendar rules between monthly reminders and automatic closing deadlines. */
final class MonthlyClosingSchedule
{
    /** Target month relative to the calendar month in which the schedule runs. */
    private const TARGET_OFFSETS = ['previous' => -1, 'current' => 0, 'next' => 1];

    /** Validate a persisted monthly schedule before allowing any automated action.
     * @param  array{enabled: bool, day: string, time: string, target: string}  $settings
     */
    public static function isValid(array $settings): bool
    {
        return ! Validator::make($settings, [
            'day' => ['required', 'integer', 'between:1,31'],
            'time' => ['required', 'date_format:H:i'],
            'target' => ['required', 'in:current,previous,next'],
        ])->fails();
    }

    /** Resolve this run's target only after its local day/time, clamping missing month days.
     * @param  array{enabled: bool, day: string, time: string, target: string}  $settings
     */
    public static function dueMonth(array $settings, CarbonImmutable $now): ?string
    {
        if (! $settings['enabled'] || ! self::isValid($settings)) {
            return null;
        }
        $now = $now->setTimezone(config('app.timezone'));
        $day = min((int) $settings['day'], $now->daysInMonth);
        if ($now->day < $day || ($now->day === $day && $now->format('H:i') < $settings['time'])) {
            return null;
        }

        return $now->startOfMonth()->addMonths(self::TARGET_OFFSETS[$settings['target']])->format('Y-m');
    }

    /** Require the reminder to precede closing for the same target, including February and cross-month schedules.
     * @param  array{enabled: bool, day: string, time: string, target: string}  $reminder
     * @param  array{enabled: bool, day: string, time: string, target: string}  $closing
     */
    public static function hasReminderBeforeClosing(array $reminder, array $closing): bool
    {
        if (! $reminder['enabled'] || ! $closing['enabled']) {
            return true;
        }
        if (! self::isValid($reminder) || ! self::isValid($closing)) {
            return false;
        }
        if ($reminder['target'] !== $closing['target']) {
            return self::TARGET_OFFSETS[$reminder['target']] > self::TARGET_OFFSETS[$closing['target']];
        }
        foreach ([28, 29, 30, 31] as $days) {
            if ([min((int) $reminder['day'], $days), $reminder['time']] >= [min((int) $closing['day'], $days), $closing['time']]) {
                return false;
            }
        }

        return true;
    }

    /** Display the configured local deadline for a particular target month without inventing UTC offsets.
     * @param  array{enabled: bool, day: string, time: string, target: string}  $settings
     */
    public static function deadlineLabel(string $month, array $settings): string
    {
        return self::deadlineDate($month, $settings)->format('Y-m-d').' '.$settings['time'].' '.config('app.timezone');
    }

    /** Resolve the local execution date for a valid schedule and target month, clamping missing month days.
     * @param  array{enabled: bool, day: string, time: string, target: string}  $settings
     */
    public static function deadlineDate(string $month, array $settings): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m', $month, config('app.timezone'))
            ->subMonths(self::TARGET_OFFSETS[$settings['target']]);

        return $date->day(min((int) $settings['day'], $date->daysInMonth));
    }
}
