<?php

use App\Http\Middleware\WebsiteSettingsSecurity;
use App\Models\Cart;
use App\Models\Service\ServiceType;
use App\Services\BookingFlowService;
use App\Services\CartService;
use App\Services\CurrencyService;
use App\Services\GoogleMapsService;
use App\Services\WebsiteSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
    });

    $this->vehicleGroupIds = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
    foreach ($this->vehicleGroupIds as $id) {
        DB::table('vehicle_groups')->insert(['id' => $id]);
    }

    $service = new ServiceType(['code' => 'hotel_transfers', 'name' => 'Hotel Transfers']);
    $service->id = (string) Str::uuid();
    $settings = Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('getHotelTransferService')->with(true)->andReturn($service)->byDefault();
    $this->app->instance(WebsiteSettingsService::class, $settings);
    $this->app->instance(GoogleMapsService::class, Mockery::mock(GoogleMapsService::class));
    $this->app->instance(BookingFlowService::class, Mockery::mock(BookingFlowService::class));
    $this->app->instance(CurrencyService::class, Mockery::mock(CurrencyService::class));
    $this->app->instance(CartService::class, Mockery::mock(CartService::class));
});

function hotelTransferLeg(string $groupId, string $pickupId, string $dropoffId, bool $isReturn = false): array
{
    return [
        'is_return' => $isReturn,
        'vehicle_group_id' => $groupId,
        'pickup' => ['place_id' => $pickupId, 'name' => 'Pickup'],
        'dropoff' => ['place_id' => $dropoffId, 'name' => 'Drop-off'],
        'date' => now()->addDays(2)->format('Y-m-d'),
        'time' => '09:00',
    ];
}

it('requires the return transfer to remain the final leg', function () {
    $legs = [
        hotelTransferLeg($this->vehicleGroupIds[0], 'airport-1', 'hotel-1'),
        hotelTransferLeg($this->vehicleGroupIds[1], 'hotel-1', 'airport-1', true),
        hotelTransferLeg($this->vehicleGroupIds[2], 'airport-1', 'hotel-2'),
    ];

    $this->withoutMiddleware()->postJson('/hotel-transfers/checkout/start', [
        'adults' => 2,
        'children' => 0,
        'luggage' => 1,
        'legs' => $legs,
    ])->assertUnprocessable()->assertJsonValidationErrors('legs');
});

it('requires every transfer leg to begin where its previous leg ended', function () {
    $legs = [
        hotelTransferLeg($this->vehicleGroupIds[0], 'airport-1', 'hotel-1'),
        hotelTransferLeg($this->vehicleGroupIds[1], 'hotel-2', 'hotel-3'),
    ];

    $this->withoutMiddleware()->postJson('/hotel-transfers/checkout/start', [
        'adults' => 2,
        'children' => 0,
        'luggage' => 1,
        'legs' => $legs,
    ])->assertUnprocessable()->assertJsonValidationErrors('legs.1.pickup');
});

it('rolls back replaced itinerary cart items if a later transfer cannot be built', function () {
    Schema::create('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->uuid('service_type_id');
        $table->boolean('is_inquiry_only')->default(false);
        $table->boolean('is_hidden')->default(false);
        $table->boolean('is_active')->default(true);
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::table('vehicle_groups', function (Blueprint $table): void {
        $table->string('name')->default('Test group');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_inquiry_only')->default(true);
        $table->json('thumbnail')->nullable();
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::create('vehicles', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->boolean('is_active')->default(true);
        $table->integer('passengers_count')->default(8);
        $table->integer('hand_luggages')->default(8);
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::create('hotel_transfer_probe', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('cart_key');
    });

    foreach ($this->vehicleGroupIds as $groupId) {
        DB::table('vehicle_groups')->where('id', $groupId)->update([
            'name' => 'Test group',
            'is_active' => true,
            'is_inquiry_only' => true,
        ]);
        DB::table('vehicles')->insert([
            'id' => (string) Str::uuid(),
            'vehicle_group_id' => $groupId,
            'is_active' => true,
            'passengers_count' => 8,
            'hand_luggages' => 8,
        ]);
    }

    $settings = Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('getHotelTransferService')->times(3)->with(true)->andReturn(
        new ServiceType(['id' => (string) Str::uuid(), 'code' => 'hotel_transfers', 'name' => 'Hotel Transfers'])
    );
    $this->app->instance(WebsiteSettingsService::class, $settings);

    $maps = Mockery::mock(GoogleMapsService::class);
    $maps->shouldReceive('detailsForPlaceId')->andReturnUsing(fn (string $placeId): array => [
        'place_id' => $placeId,
        'name' => $placeId,
        'formatted_address' => $placeId,
        'latitude' => 6.9,
        'longitude' => 79.8,
        'types' => str_contains($placeId, 'hotel') ? ['lodging'] : ['airport'],
    ]);
    $maps->shouldReceive('distanceAndDuration')->andReturn(['distance_km' => 10, 'duration_seconds' => 900]);
    $this->app->instance(GoogleMapsService::class, $maps);

    $currency = Mockery::mock(CurrencyService::class);
    $currency->shouldReceive('getBookingBaseCurrency')->twice()->andReturn('LKR');
    $this->app->instance(CurrencyService::class, $currency);
    $this->app->instance(BookingFlowService::class, Mockery::mock(BookingFlowService::class));

    $cart = new Cart(['items' => []]);
    $cartService = Mockery::mock(CartService::class);
    $cartService->shouldReceive('getOrCreateCart')->once()->andReturn($cart);
    $cartService->shouldReceive('addItem')->twice()->andReturnUsing(function (Cart $cart, array $item, string $cartKey): void {
        DB::table('hotel_transfer_probe')->insert(['cart_key' => $cartKey]);
        if (DB::table('hotel_transfer_probe')->count() === 2) {
            throw new RuntimeException('Simulated later-leg failure');
        }
    });
    $this->app->instance(CartService::class, $cartService);

    $legs = [
        hotelTransferLeg($this->vehicleGroupIds[0], 'airport-start', 'hotel-middle'),
        hotelTransferLeg($this->vehicleGroupIds[1], 'hotel-middle', 'airport-final'),
    ];

    try {
        $this->withoutMiddleware(WebsiteSettingsSecurity::class)
            ->withoutExceptionHandling()
            ->postJson('/hotel-transfers/checkout/start', [
                'adults' => 2,
                'children' => 0,
                'luggage' => 1,
                'legs' => $legs,
            ]);
        $this->fail('The simulated failure was expected to escape the request handler.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Simulated later-leg failure');
    }

    expect(DB::table('hotel_transfer_probe')->count())->toBe(0);
});

it('preserves priced and inquiry-only transfer legs together for the shared checkout', function () {
    Schema::create('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->uuid('service_type_id');
        $table->boolean('is_inquiry_only')->default(false);
        $table->boolean('is_hidden')->default(false);
        $table->boolean('is_active')->default(true);
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::table('vehicle_groups', function (Blueprint $table): void {
        $table->string('name')->default('Test group');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_inquiry_only')->default(false);
        $table->json('thumbnail')->nullable();
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::create('vehicles', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->boolean('is_active')->default(true);
        $table->integer('passengers_count')->default(8);
        $table->integer('hand_luggages')->default(8);
        $table->softDeletes();
        $table->timestamps();
    });

    foreach (array_slice($this->vehicleGroupIds, 0, 2) as $groupId) {
        DB::table('vehicle_groups')->where('id', $groupId)->update(['name' => 'Test group', 'is_active' => true]);
        DB::table('vehicles')->insert([
            'id' => (string) Str::uuid(),
            'vehicle_group_id' => $groupId,
            'is_active' => true,
            'passengers_count' => 8,
            'hand_luggages' => 8,
        ]);
    }

    $serviceId = (string) Str::uuid();
    foreach (array_slice($this->vehicleGroupIds, 0, 2) as $index => $groupId) {
        DB::table('vehicle_group_service_pricing_settings')->insert([
            'id' => (string) Str::uuid(),
            'vehicle_group_id' => $groupId,
            'service_type_id' => $serviceId,
            'is_inquiry_only' => $index === 0,
            'is_hidden' => false,
            'is_active' => true,
        ]);
    }

    $service = new ServiceType(['code' => 'hotel_transfers', 'name' => 'Hotel Transfers']);
    $service->id = $serviceId;
    $settings = Mockery::mock(WebsiteSettingsService::class);
    $settings->shouldReceive('getHotelTransferService')->times(3)->with(true)->andReturn($service);
    $this->app->instance(WebsiteSettingsService::class, $settings);

    $maps = Mockery::mock(GoogleMapsService::class);
    $maps->shouldReceive('detailsForPlaceId')->andReturnUsing(fn (string $placeId): array => [
        'place_id' => $placeId,
        'name' => $placeId,
        'formatted_address' => $placeId,
        'latitude' => 6.9,
        'longitude' => 79.8,
        'types' => str_contains($placeId, 'hotel') ? ['lodging'] : ['airport'],
    ]);
    $maps->shouldReceive('distanceAndDuration')->twice()->andReturn(['distance_km' => 10, 'duration_seconds' => 900]);
    $this->app->instance(GoogleMapsService::class, $maps);

    $bookingFlow = Mockery::mock(BookingFlowService::class);
    $bookingFlow->shouldReceive('calculateHotelTransferPricing')->once()->andReturn([
        'calculation_metadata' => ['definition_used' => true],
        'total_amount' => 12500,
        'breakdown' => ['base_amount' => 12500],
    ]);
    $this->app->instance(BookingFlowService::class, $bookingFlow);

    $currency = Mockery::mock(CurrencyService::class);
    $currency->shouldReceive('getBookingBaseCurrency')->twice()->andReturn('LKR');
    $currency->shouldReceive('convertPricingStructure')->once()->andReturnUsing(fn (array $pricing): array => $pricing);
    $currency->shouldReceive('convert')->once()->with(12500.0, 'LKR', 'LKR')->andReturn(12500.0);
    $currency->shouldReceive('roundAmount')->once()->with(12500.0, 'LKR')->andReturn(12500.0);
    $this->app->instance(CurrencyService::class, $currency);

    $cart = new Cart(['items' => []]);
    $addedItems = [];
    $cartService = Mockery::mock(CartService::class);
    $cartService->shouldReceive('getOrCreateCart')->once()->andReturn($cart);
    $cartService->shouldReceive('addItem')->twice()->andReturnUsing(function (Cart $cart, array $item, string $cartKey) use (&$addedItems): void {
        $addedItems[] = $item;
    });
    $this->app->instance(CartService::class, $cartService);

    $response = $this->withoutMiddleware(WebsiteSettingsSecurity::class)
        ->postJson('/hotel-transfers/checkout/start', [
            'adults' => 2,
            'children' => 1,
            'luggage' => 2,
            'legs' => [
                hotelTransferLeg($this->vehicleGroupIds[0], 'airport-start', 'hotel-middle'),
                hotelTransferLeg($this->vehicleGroupIds[1], 'hotel-middle', 'airport-final'),
            ],
        ]);
    $response->assertCreated()
        ->assertJsonPath('data.payable_legs', 1)
        ->assertJsonPath('data.inquiry_legs', 1);

    expect($addedItems)->toHaveCount(2)
        ->and($addedItems[0]['is_hotel_transfer_inquiry_only'])->toBeTrue()
        ->and($addedItems[0]['price_lkr'])->toBe(0.0)
        ->and($addedItems[1]['is_hotel_transfer_inquiry_only'])->toBeFalse()
        ->and($addedItems[1]['price_lkr'])->toBe(12500.0)
        ->and(session('hotel_transfer_checkout.payable_count'))->toBe(1)
        ->and(session('hotel_transfer_checkout.inquiry_count'))->toBe(1);
});
