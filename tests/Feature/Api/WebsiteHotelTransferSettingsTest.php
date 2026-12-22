<?php

use App\Models\BusinessSetting;
use App\Models\Service\ServiceType;
use App\Services\DynamicServiceConfigurationService;
use App\Services\WebsiteSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('keeps hotel transfer booking disabled unless an active public vehicle-group service is assigned', function () {
    (require database_path('migrations/2025_07_07_110140_create_website_settings_table.php'))->up();
    (require database_path('migrations/2025_07_07_110341_create_business_settings_table.php'))->up();
    (require database_path('migrations/2026_03_05_093353_create_booking_form_tabs_table.php'))->up();

    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('code');
        $table->string('context')->default('public');
        $table->string('pricing_basis')->default('vehicle_group');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_portal_hidden')->default(false);
        $table->integer('priority')->nullable();
        $table->softDeletes();
        $table->timestamps();
    });

    $vehicleGroupServiceId = (string) Str::uuid();
    $vehicleClassServiceId = (string) Str::uuid();
    DB::table('service_types')->insert([
        ['id' => $vehicleGroupServiceId, 'name' => 'Hotel Transfers', 'code' => 'hotel_transfers', 'context' => 'public', 'pricing_basis' => 'vehicle_group', 'is_active' => true],
        ['id' => $vehicleClassServiceId, 'name' => 'Class-priced service', 'code' => 'class_service', 'context' => 'public', 'pricing_basis' => 'vehicle_class', 'is_active' => true],
    ]);
    DB::table('booking_form_tabs')->insert([
        'id' => (string) Str::uuid(),
        'code' => 'hotel_transfers',
        'label' => 'Hotel Transfers',
        'service_type_code' => 'hotel_transfers',
        'enabled' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $settings = $this->app->make(WebsiteSettingsService::class);
    expect($settings->getHotelTransferService())->toBeNull()
        ->and($settings->getBusinessFeatureFlags()['feature_hotel_transfer_booking_enabled'])->toBeFalse()
        ->and($settings->getHotelTransferServiceOptions())->toBe([['id' => $vehicleGroupServiceId, 'name' => 'Hotel Transfers']])
        ->and($settings->validateHotelTransferBookingSettings([
            'hotel_transfers_enabled' => true,
            'hotel_transfer_service_type_id' => $vehicleClassServiceId,
        ]))->not->toBeNull()
        ->and($settings->validateHotelTransferBookingSettings([
            'hotel_transfers_enabled' => true,
            'hotel_transfer_service_type_id' => $vehicleGroupServiceId,
        ]))->toBeNull();

    BusinessSetting::withoutEvents(fn () => $settings->saveHotelTransferBookingSettings([
        'hotel_transfers_enabled' => false,
        'hotel_transfer_service_type_id' => $vehicleGroupServiceId,
    ], 'settings-editor'));
    $this->getJson('/api/public/hotel-transfers/options')->assertNotFound();
    $this->getJson('/hotel-transfers')->assertNotFound();
    $this->withoutMiddleware()->getJson('/api/booking-flow/service-types?context=public')->assertDontSee($vehicleGroupServiceId);
    expect($settings->isVisibleServiceTypeCode('hotel_transfers'))->toBeFalse();
    expect(fn () => app(DynamicServiceConfigurationService::class)->getServiceFormConfiguration(
        'hotel_transfers',
        ServiceType::withInactive()->findOrFail($vehicleGroupServiceId)
    ))->toThrow(HttpException::class);

    BusinessSetting::withoutEvents(fn () => $settings->saveHotelTransferBookingSettings([
        'hotel_transfers_enabled' => true,
        'hotel_transfer_service_type_id' => $vehicleGroupServiceId,
    ], 'settings-editor'));

    expect($settings->getBusinessFeatureFlags()['feature_hotel_transfer_booking_enabled'])->toBeTrue()
        ->and(DB::table('business_settings')->where('type', 'hotel_transfers_enabled')->value('value'))->toBe('true')
        ->and(DB::table('business_settings')->where('type', 'hotel_transfer_service_type_id')->value('value'))->toBe($vehicleGroupServiceId)
        ->and((bool) DB::table('booking_form_tabs')->where('code', 'hotel_transfers')->value('enabled'))->toBeTrue();
    expect($settings->isVisibleServiceTypeCode('hotel_transfers'))->toBeTrue();
    $this->withoutMiddleware()->getJson('/api/booking-flow/service-types?context=public')->assertSee($vehicleGroupServiceId);

    BusinessSetting::withoutEvents(fn () => $settings->saveHotelTransferBookingSettings([
        'hotel_transfers_enabled' => false,
    ], 'settings-editor'));

    expect($settings->getBusinessFeatureFlags()['feature_hotel_transfer_booking_enabled'])->toBeFalse()
        ->and((bool) DB::table('booking_form_tabs')->where('code', 'hotel_transfers')->value('enabled'))->toBeFalse();
    $this->getJson('/api/public/hotel-transfers/options')->assertNotFound();
    $this->getJson('/hotel-transfers')->assertNotFound();
    $this->withoutMiddleware()->getJson('/api/booking-flow/service-types?context=public')->assertDontSee($vehicleGroupServiceId);
});
