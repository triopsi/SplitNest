<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Present configured wall-clock dates on a calendar scale without executing or saving scheduled work. */
final class ClosingSchedulePreview
{
    /** Build the previous/current/following-month scale and up to two independently enabled markers.
     * Calendar coordinates deliberately use UTC to keep equal local days equal in width across DST changes.
     *
     * @param  array{enabled: bool, day: string, time: string, target: string}  $reminder
     * @param  array{enabled: bool, day: string, time: string, target: string}  $closing
     * @return array{month: string, validMonth: bool, invalid: bool, conflict: bool, months: list<array{label: string, width: float, target: bool}>, events: list<array{kind: string, datetime: string, label: string, position: float, clamped: bool}>}
     */
    public static function make(string $month, array $reminder, array $closing): array
    {
        $preview = ['month' => $month, 'validMonth' => Month::navigation($month)['months'] !== [], 'invalid' => false, 'conflict' => false, 'months' => [], 'events' => []];
        if (! $preview['validMonth']) {
            return $preview;
        }
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'UTC')->subMonth();
        $end = $start->addMonths(3);
        $duration = $end->getTimestamp() - $start->getTimestamp();
        for ($offset = 0; $offset < 3; $offset++) {
            $date = $start->addMonths($offset);
            $preview['months'][] = [
                'label' => $date->locale(app()->getLocale())->translatedFormat('M Y'),
                'width' => 100 * ($date->addMonth()->getTimestamp() - $date->getTimestamp()) / $duration,
                'target' => $offset === 1,
            ];
        }
        foreach (['reminder' => $reminder, 'closing' => $closing] as $kind => $settings) {
            if (! $settings['enabled']) {
                continue;
            }
            if (! MonthlyClosingSchedule::isValid($settings)) {
                $preview['invalid'] = true;

                continue;
            }
            $date = MonthlyClosingSchedule::deadlineDate($month, $settings);
            $wallTime = $date->format('Y-m-d').' '.$settings['time'];
            $coordinate = CarbonImmutable::createFromFormat('!Y-m-d H:i', $wallTime, 'UTC');
            $preview['events'][] = [
                'kind' => $kind,
                'datetime' => $date->format('Y-m-d').'T'.$settings['time'],
                'label' => $date->locale(app()->getLocale())->translatedFormat(__('settings.timeline.date_format')).' · '.$settings['time'],
                'position' => round(100 * ($coordinate->getTimestamp() - $start->getTimestamp()) / $duration, 4),
                'clamped' => $date->day !== (int) $settings['day'],
            ];
        }
        usort($preview['events'], fn (array $first, array $second): int => strcmp($first['datetime'], $second['datetime']));
        $preview['conflict'] = ! $preview['invalid'] && ! MonthlyClosingSchedule::hasReminderBeforeClosing($reminder, $closing);

        return $preview;
    }
}
