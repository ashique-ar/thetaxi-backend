<?php

use App\Models\Service\ServiceType;
use App\Services\BookingFlowService;
use App\Services\WebsiteSettingsService;

it('calculates hotel transfer prices using its assigned public vehicle-group service', function () {
    $service = new ServiceType;
    $service->id = 'hotel-transfer-service';

    $settings = \Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('getHotelTransferService')
        ->once()
        ->with(true)
        ->andReturn($service);
    app()->instance(WebsiteSettingsService::class, $settings);

    $params = [
        'vehicle_group_id' => 'group-17',
        'distance_km' => 42.5,
        'passengers' => 3,
        'luggage' => 2,
    ];
    $expected = array_merge($params, [
        'service_type_id' => 'hotel-transfer-service',
        'pricing_context' => 'public',
        'mode' => 'full_calculation',
    ]);
    $result = ['total_price' => 155.00, 'currency' => 'LKR'];

    $flow = \Mockery::mock(BookingFlowService::class)->makePartial();
    $flow->shouldReceive('calculateDynamicPricing')
        ->once()
        ->with($expected)
        ->andReturn($result);

    expect($flow->calculateHotelTransferPricing('hotel-transfer-service', $params))->toBe($result);
});

it('rejects hotel transfer pricing when the requested service is not the enabled service', function () {
    $settings = \Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('getHotelTransferService')
        ->once()
        ->with(true)
        ->andReturn(null);
    app()->instance(WebsiteSettingsService::class, $settings);

    $flow = \Mockery::mock(BookingFlowService::class)->makePartial();
    $flow->shouldNotReceive('calculateDynamicPricing');

    expect(fn () => $flow->calculateHotelTransferPricing('inactive-service', ['vehicle_group_id' => 'group-17']))
        ->toThrow(DomainException::class);
});
