<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('returns Google place types needed to validate hotel transfer locations', function () {
    config(['services.google.maps_api_key' => 'test-google-places-key']);
    Cache::forget('place_details:' . hash('sha256', 'test-hotel-place'));

    Http::fake([
        'https://places.googleapis.com/v1/places/test-hotel-place' => Http::response([
            'id' => 'test-hotel-place',
            'displayName' => ['text' => 'Example Hotel'],
            'formattedAddress' => '1 Example Road, Kandy',
            'location' => ['latitude' => 7.29, 'longitude' => 80.63],
            'types' => ['lodging', 'hotel'],
        ]),
    ]);

    $response = $this->getJson('/api/places/details?place_id=test-hotel-place');

    $response->assertOk()
        ->assertJsonPath('data.name', 'Example Hotel')
        ->assertJsonPath('data.types', ['lodging', 'hotel']);

    Http::assertSent(fn ($request) => $request->hasHeader('X-Goog-FieldMask', 'id,displayName,formattedAddress,location,addressComponents,types'));
});
