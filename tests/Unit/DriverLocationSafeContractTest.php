<?php

namespace Tests\Unit;

use Tests\TestCase;

class DriverLocationSafeContractTest extends TestCase
{
    public function test_location_api_has_structured_acknowledgements_and_no_raw_exception_payloads(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Api/Driver/Mobile/LocationController.php'));
        $service = file_get_contents(app_path('Services/Driver/LocationService.php'));

        self::assertStringContainsString("'accepted_count'", $controller);
        self::assertStringContainsString("'quarantined_count'", $controller);
        self::assertStringContainsString("'retryable_count'", $controller);
        self::assertStringContainsString("'correlation_id'", $controller);
        self::assertStringContainsString("'outcomes'", $controller);
        self::assertStringNotContainsString("'error' => \$e->getMessage()", $controller);
        self::assertStringContainsString('session_context_mismatch', $service);
        self::assertStringContainsString('assignment_context_mismatch', $service);
        self::assertStringContainsString('outside_assignment_window', $service);
    }

    public function test_coordinate_validation_accepts_global_locations_without_a_country_box(): void
    {
        $service = new \App\Services\Driver\LocationService();

        self::assertTrue($service->validateCoordinates(51.5072, -0.1276));
        self::assertTrue($service->validateCoordinates(-33.8688, 151.2093));
        self::assertFalse($service->validateCoordinates(91, 0));
        self::assertFalse($service->validateCoordinates(0, 181));
        self::assertFalse(method_exists($service, 'isWithinServiceArea'));
    }
}
