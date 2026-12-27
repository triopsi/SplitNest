<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Format stored calendar months consistently in the active application language. */
final class Month
{
    /** Display a canonical year-month value as a full month name and year. */
    public static function format(string $month): string
    {
        return Carbon::createFromFormat('!Y-m', $month)->locale(app()->getLocale())->translatedFormat('F Y');
    }

    /** Build bounded previous/next targets and six future shortcuts, returning no links for invalid input.
     * @return array{previous: string|null, next: string|null, months: list<array{value: string, label: string}>}
     */
    public static function navigation(string $month): array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1 || $month < '2000-01' || $month > '2100-12') {
            return ['previous' => null, 'next' => null, 'months' => []];
        }
        $selected = Carbon::createFromFormat('!Y-m', $month);
        $months = [];
        for ($offset = 0; $offset <= 6; $offset++) {
            $target = $selected->copy()->addMonths($offset)->format('Y-m');
            if ($target > '2100-12') {
                break;
            }
            $months[] = ['value' => $target, 'label' => self::format($target)];
        }

        return [
            'previous' => $month > '2000-01' ? $selected->copy()->subMonth()->format('Y-m') : null,
            'next' => $month < '2100-12' ? $selected->copy()->addMonth()->format('Y-m') : null,
            'months' => $months,
        ];
    }
}
