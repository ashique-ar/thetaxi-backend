<?php

use App\Support\BusinessOpeningHours;

it('normalizes weekly opening hours for structured data', function () {
    expect(BusinessOpeningHours::normalize('[{"dayOfWeek":["monday","Tuesday"],"opens":"22:00","closes":"02:00"}]'))
        ->toBe([
            [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['https://schema.org/Monday', 'https://schema.org/Tuesday'],
                'opens' => '22:00',
                'closes' => '02:00',
            ],
        ]);
});

it('omits blank hours and rejects invalid days, times, and JSON shapes', function () {
    expect(BusinessOpeningHours::normalize(null))->toBe([])
        ->and(BusinessOpeningHours::normalize(''))->toBe([]);

    foreach ([
        '[{"dayOfWeek":["Funday"],"opens":"09:00","closes":"17:00"}]',
        '[{"dayOfWeek":["Monday"],"opens":"25:00","closes":"17:00"}]',
        '[{"dayOfWeek":["Monday"],"opens":"09:00","closes":"09:00"}]',
        '{"dayOfWeek":["Monday"],"opens":"09:00","closes":"17:00"}',
        'not json',
    ] as $hours) {
        expect(fn () => BusinessOpeningHours::normalize($hours))
            ->toThrow(InvalidArgumentException::class);
    }
});
