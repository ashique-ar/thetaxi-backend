<?php

use App\Services\WebsiteSettingsService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('passes hotel-only Google place types to autocomplete when requested', function (): void {
    config(['services.google.maps_api_key' => 'test-google-places-key']);
    Cache::flush();
    Http::fake([
        'https://places.googleapis.com/v1/places:autocomplete' => Http::response([
            'suggestions' => [[
                'placePrediction' => [
                    'placeId' => 'google-hotel-id',
                    'structuredFormat' => [
                        'mainText' => ['text' => 'Example Hotel'],
                        'secondaryText' => ['text' => 'Colombo'],
                    ],
                ],
            ]],
        ]),
    ]);
    $settings = Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('get')->with('default_country_code', '')->andReturn('LK');
    $this->app->instance(WebsiteSettingsService::class, $settings);

    $this->withoutMiddleware()->getJson('/api/places/search?'.http_build_query([
        'query' => 'Example Hotel',
        'limit' => 5,
        'place_types' => ['hotel', 'lodging', 'resort_hotel', 'motel', 'hostel'],
        'refresh' => true,
    ]))->assertOk()
        ->assertJsonPath('data.0.place_id', 'google-hotel-id');

    Http::assertSent(fn (HttpRequest $request): bool => $request->data()['includedPrimaryTypes'] === ['hotel', 'lodging', 'resort_hotel', 'motel', 'hostel']
    );
});
