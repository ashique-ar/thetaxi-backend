<?php

namespace App\Support;

use InvalidArgumentException;

final class BusinessOpeningHours
{
    private const DAYS = [
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
        'sunday' => 'Sunday',
    ];

    public static function normalize(mixed $value): array
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return [];
        }

        if (is_string($value)) {
            if (strlen($value) > 10000) {
                throw new InvalidArgumentException('Opening hours must be 10,000 characters or fewer.');
            }

            $value = json_decode($value, true);
        }

        if (! is_array($value) || ! array_is_list($value) || count($value) > 35) {
            throw new InvalidArgumentException('Enter opening hours as a JSON list with up to 35 time periods.');
        }

        $normalized = [];
        foreach ($value as $period) {
            if (! is_array($period)
                || array_diff(array_keys($period), ['dayOfWeek', 'opens', 'closes']) !== []
                || ! array_key_exists('dayOfWeek', $period)
                || ! array_key_exists('opens', $period)
                || ! array_key_exists('closes', $period)) {
                throw new InvalidArgumentException('Each opening-hours item needs dayOfWeek, opens, and closes only.');
            }

            $days = is_array($period['dayOfWeek']) ? $period['dayOfWeek'] : [$period['dayOfWeek']];
            if ($days === [] || ! array_is_list($days)) {
                throw new InvalidArgumentException('Each time period needs one or more weekdays.');
            }

            $normalizedDays = [];
            foreach ($days as $day) {
                if (! is_string($day)) {
                    throw new InvalidArgumentException('Weekdays must be written as Monday through Sunday.');
                }

                $dayName = str_ireplace('https://schema.org/', '', trim($day));
                $canonicalDay = self::DAYS[strtolower($dayName)] ?? null;
                if ($canonicalDay === null || in_array($canonicalDay, $normalizedDays, true)) {
                    throw new InvalidArgumentException('Use each valid weekday once in a time period.');
                }

                $normalizedDays[] = $canonicalDay;
            }

            $opens = $period['opens'];
            $closes = $period['closes'];
            if (! is_string($opens) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $opens)
                || ! is_string($closes) || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $closes)
                || $opens === $closes) {
                throw new InvalidArgumentException('Use different 24-hour times in HH:MM format for opening and closing.');
            }

            $normalized[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(static fn (string $day): string => 'https://schema.org/' . $day, $normalizedDays),
                'opens' => $opens,
                'closes' => $closes,
            ];
        }

        return $normalized;
    }
}
