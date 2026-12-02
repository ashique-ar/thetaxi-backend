<?php

namespace App\Support\Tours;

final class TourRouteFormatter
{
    /**
     * Return ordered route segments with consecutive duplicate locations removed.
     * This handles a final stop that is also the day's end location.
     *
     * @return array<int, array{name: string, kind: string, stop?: array}>
     */
    public static function segments(array $day): array
    {
        $segments = [];
        $append = static function (string $name, string $kind, ?array $stop = null) use (&$segments): void {
            $name = trim((string) preg_replace('/\s+/u', ' ', $name));
            if ($name === '') {
                return;
            }

            $key = mb_strtolower($name);
            $last = $segments[array_key_last($segments)] ?? null;
            if ($last && mb_strtolower($last['name']) === $key) {
                return;
            }

            $segment = ['name' => $name, 'kind' => $kind];
            if ($stop !== null) {
                $segment['stop'] = $stop;
            }
            $segments[] = $segment;
        };

        $append(self::locationName($day['start_location'] ?? $day['start'] ?? null) ?? 'Start', 'start');
        foreach (($day['stops'] ?? []) as $stop) {
            if (!is_array($stop)) {
                continue;
            }
            $append(self::locationName($stop) ?? 'Selected stop', 'stop', $stop);
        }
        $append(self::locationName($day['end_location'] ?? $day['end'] ?? null) ?? 'End', 'end');

        return $segments;
    }

    /** @return array<int, string> */
    public static function names(array $day): array
    {
        return array_column(self::segments($day), 'name');
    }

    /** @return array{from: string, to: string, via: array<int, array{name: string, kind: string, stop?: array}>} */
    public static function summary(array $day): array
    {
        $segments = self::segments($day);
        $first = $segments[0]['name'] ?? 'Start';
        $last = $segments[array_key_last($segments)]['name'] ?? 'End';

        return [
            'from' => $first,
            'to' => $last,
            'via' => count($segments) > 2 ? array_slice($segments, 1, -1) : [],
        ];
    }

    private static function locationName(mixed $value): ?string
    {
        if (is_string($value)) {
            return trim($value) !== '' ? trim($value) : null;
        }
        if (!is_array($value)) {
            return null;
        }

        foreach ([
            $value['name'] ?? null,
            $value['location']['name'] ?? null,
            $value['location_snapshot']['name'] ?? null,
            $value['address'] ?? null,
        ] as $name) {
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return null;
    }
}
