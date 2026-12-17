<?php

use App\Http\Controllers\Api\BusinessSettingController;
use App\Http\Controllers\Api\Website\WebsiteSettingController;
use App\Models\BusinessSetting;
use App\Models\Website\WebsiteSetting;
use App\Services\WebsiteSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('loads and saves tour settings and service options through website settings', function () {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:');

    (require database_path('migrations/2025_07_07_110140_create_website_settings_table.php'))->up();
    (require database_path('migrations/2025_07_07_110341_create_business_settings_table.php'))->up();

    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('code');
        $table->string('context')->default('public');
        $table->string('pricing_basis')->default('vehicle_class');
        $table->boolean('is_active')->default(true);
        $table->softDeletes();
        $table->timestamps();
    });
    Schema::create('predefined_locations', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('code')->unique();
        $table->string('type');
        $table->string('city')->nullable();
        $table->string('google_place_id')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('tour_destinations', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->uuid('predefined_location_id');
        $table->string('code');
        $table->string('name');
        $table->string('timezone')->nullable();
        $table->unsignedInteger('sort_order')->default(0);
        $table->boolean('is_published')->default(false);
        $table->timestamps();
        $table->softDeletes();
    });

    $tourServiceId = (string) Str::uuid();
    $nonTourServiceId = (string) Str::uuid();
    $tourStartDestinationId = (string) Str::uuid();
    $unpublishedDestinationId = (string) Str::uuid();
    $tourLocationId = (string) Str::uuid();
    DB::table('service_types')->insert([
        [
            'id' => $tourServiceId,
            'name' => 'Multi-Day Tours',
            'code' => 'tours',
            'context' => 'public',
            'pricing_basis' => 'vehicle_class',
            'is_active' => true,
        ],
        [
            'id' => $nonTourServiceId,
            'name' => 'Airport Transfer',
            'code' => 'airport',
            'context' => 'public',
            'pricing_basis' => 'vehicle_group',
            'is_active' => true,
        ],
    ]);
    DB::table('predefined_locations')->insert([
        'id' => $tourLocationId,
        'name' => 'Example pickup',
        'code' => 'example-pickup',
        'type' => 'tour',
        'city' => 'Example city',
        'google_place_id' => 'test-place-id',
        'is_active' => true,
    ]);
    DB::table('tour_destinations')->insert([
        'id' => $tourStartDestinationId,
        'service_type_id' => $tourServiceId,
        'predefined_location_id' => $tourLocationId,
        'code' => 'example-pickup',
        'name' => 'Example pickup',
        'is_published' => true,
    ]);
    DB::table('tour_destinations')->insert([
        'id' => $unpublishedDestinationId,
        'service_type_id' => $tourServiceId,
        'predefined_location_id' => $tourLocationId,
        'code' => 'unpublished-pickup',
        'name' => 'Unpublished pickup',
        'is_published' => false,
    ]);

    DB::table('business_settings')->insert([
        ['id' => (string) Str::uuid(), 'type' => 'tours_enabled', 'value' => 'true'],
        ['id' => (string) Str::uuid(), 'type' => 'tour_service_type_id', 'value' => $tourServiceId],
        ['id' => (string) Str::uuid(), 'type' => 'tour_default_start_destination_id', 'value' => $tourStartDestinationId],
    ]);

    $websiteController = $this->app->make(WebsiteSettingController::class);
    $loaded = $websiteController->getAllCategorized(Request::create('/api/website-settings/all/categorized', 'GET', [
        'area' => 'website',
    ]))->getData(true);

    expect($loaded['status'])->toBe('success')
        ->and($loaded['data']['booking']['tours_enabled'])->toBeTrue()
        ->and($loaded['data']['booking']['tour_service_type_id'])->toBe($tourServiceId)
        ->and($loaded['data']['booking']['tour_default_start_destination_id'])->toBe($tourStartDestinationId)
        ->and($loaded['meta']['tour_service_types'])->toBe([
            ['id' => $tourServiceId, 'name' => 'Multi-Day Tours'],
        ]);

    // Rejects invalid service type when enabling tours
    $invalidRequest = Request::create('/api/website-settings/category/booking', 'PUT', [
        'settings' => [
            'tours_enabled' => true,
            'tour_service_type_id' => $nonTourServiceId,
        ],
    ]);
    $invalidRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $invalidResponse = WebsiteSetting::withoutEvents(fn () => $websiteController->updateCategory($invalidRequest, 'booking'));
    expect($invalidResponse->getStatusCode())->toBe(422);

    $invalidDestinationRequest = Request::create('/api/website-settings/category/booking', 'PUT', [
        'settings' => [
            'tours_enabled' => true,
            'tour_service_type_id' => $tourServiceId,
            'tour_default_start_destination_id' => $unpublishedDestinationId,
        ],
    ]);
    $invalidDestinationRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $invalidDestinationResponse = WebsiteSetting::withoutEvents(fn () => $websiteController->updateCategory($invalidDestinationRequest, 'booking'));
    expect($invalidDestinationResponse->getStatusCode())->toBe(422);

    // Persists valid tour settings to business_settings via website-settings endpoint
    $saveRequest = Request::create('/api/website-settings/category/booking', 'PUT', [
        'settings' => [
            'tours_enabled' => false,
            'tour_service_type_id' => $tourServiceId,
            'tour_default_start_destination_id' => $tourStartDestinationId,
        ],
    ]);
    $saveRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $saveResponse = WebsiteSetting::withoutEvents(fn () => BusinessSetting::withoutEvents(
        fn () => $websiteController->updateCategory($saveRequest, 'booking')
    ));
    expect($saveResponse->getStatusCode())->toBe(200)
        ->and(BusinessSetting::getSetting('tours_enabled'))->toBe('false')
        ->and(BusinessSetting::getSetting('tour_service_type_id'))->toBe($tourServiceId)
        ->and(WebsiteSetting::query()->where('type', 'tour_default_start_destination_id')->value('value'))->toBe($tourStartDestinationId);

    // The portal's reset action sends null and must remove the saved default.
    $clearDefaultRequest = Request::create('/api/website-settings/category/booking', 'PUT', [
        'settings' => [
            'tour_default_start_destination_id' => null,
        ],
    ]);
    $clearDefaultRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $clearDefaultResponse = WebsiteSetting::withoutEvents(fn () => BusinessSetting::withoutEvents(
        fn () => $websiteController->updateCategory($clearDefaultRequest, 'booking')
    ));
    expect($clearDefaultResponse->getStatusCode())->toBe(200)
        ->and(WebsiteSetting::query()->where('type', 'tour_default_start_destination_id')->value('value'))->toBeNull();

    // BusinessSettingController remains consistent
    $businessController = $this->app->make(BusinessSettingController::class);
    $businessLoaded = $businessController->getAllCategorized()->getData(true);
    expect($businessLoaded['meta']['tour_service_types'])->toBe([
        ['id' => $tourServiceId, 'name' => 'Multi-Day Tours'],
    ])
        ->and($businessLoaded['meta']['tour_start_destinations'])->toBe([
            [
                'id' => $tourStartDestinationId,
                'name' => 'Example pickup — Example city (Multi-Day Tours)',
                'service_type_id' => $tourServiceId,
            ],
        ]);
});

it('caches missing website settings without repeated database reads', function () {
    (require database_path('migrations/2025_07_07_110140_create_website_settings_table.php'))->up();
    (require database_path('migrations/2025_07_07_110341_create_business_settings_table.php'))->up();

    $service = $this->app->make(WebsiteSettingsService::class);
    $key = 'missing_setting_cache_probe';

    expect($service->getMultiple([$key]))->toBe([$key => null])
        ->and($service->get($key, 'fallback'))->toBe('fallback');

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect($service->getMultiple([$key]))->toBe([$key => null]);
    $websiteSettingQueries = collect(DB::getQueryLog())
        ->filter(fn (array $entry) => str_contains($entry['query'] ?? '', 'website_settings'));

    expect($websiteSettingQueries)->toHaveCount(0);
});
