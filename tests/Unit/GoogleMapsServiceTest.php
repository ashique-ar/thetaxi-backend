<?php

namespace Tests\Unit;

use App\Services\GoogleMapsService;
use Tests\TestCase;

class GoogleMapsServiceTest extends TestCase
{
    public function test_maps_lookup_stays_disabled_when_no_optional_api_key_is_configured(): void
    {
        config([
            'services.google.maps_api_key' => null,
            'services.google.places_api_key' => null,
        ]);

        self::assertNull((new GoogleMapsService())->coordinatesForPlaceId('places/example'));
    }
}
