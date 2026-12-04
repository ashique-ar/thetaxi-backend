<?php

namespace Tests\Unit;

use Tests\TestCase;

class PublicTourLocationPickerContractTest extends TestCase
{
    public function test_route_place_names_are_the_location_controls(): void
    {
        $view = file_get_contents(resource_path('views/tours/index.blade.php'));

        self::assertStringContainsString('data-location-trigger', $view);
        self::assertStringContainsString('id="tour-location-picker"', $view);
        self::assertStringContainsString('id="tour-location-search"', $view);
        self::assertStringContainsString('longestPlaceLabel', $view);
        self::assertStringContainsString('tour-location-option small', $view);
        self::assertStringNotContainsString('tour-day-end-visible', $view);
        self::assertStringNotContainsString('tour-itinerary-endpoint', $view);
    }
}
