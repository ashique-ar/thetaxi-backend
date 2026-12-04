<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Tours\TourCatalogueController;
use App\Models\Service\ServiceType;
use App\Services\CurrencyService;
use App\Services\WebsiteSettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TourServiceRatesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        activity()->disableLogging();

        Schema::create('service_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->string('context')->default('public');
            $table->string('pricing_basis')->default('vehicle_class');
            $table->json('form_config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_classes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('passengers_count')->nullable();
            $table->integer('hand_luggages')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('service_vehicle_class_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id');
            $table->uuid('vehicle_class_id');
            $table->string('customer_display_name')->nullable();
            $table->text('description')->nullable();
            $table->json('eligible_vehicle_group_ids')->nullable();
            $table->integer('max_passengers')->default(3);
            $table->integer('max_luggage')->default(2);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_inquiry_only')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('service_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->uuid('default_vehicle_class_id')->nullable();
            $table->json('allowed_upgrade_class_ids')->nullable();
            $table->json('tour_itinerary_template')->nullable();
            $table->integer('tour_itinerary_template_version')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_pricing_slab_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id');
            $table->uuid('service_package_id')->nullable();
            $table->string('name');
            $table->string('type')->default('daily');
            $table->integer('min_days')->nullable();
            $table->integer('max_days')->nullable();
            $table->integer('max_km_per_day')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->string('owner_type')->nullable();
            $table->string('owner_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('vehicle_group_pricing', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('slab_definition_id');
            $table->uuid('vehicle_group_id')->nullable();
            $table->uuid('vehicle_class_id')->nullable();
            $table->decimal('rate', 12, 2);
            $table->string('rate_type')->default('per_day');
            $table->boolean('is_active')->default(true);
            $table->string('owner_type')->nullable();
            $table->string('owner_id')->nullable();
            $table->integer('priority')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('vehicle_pricing_common_rate_definitions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('service_type_id')->nullable();
            $table->string('code');
            $table->string('name');
            $table->string('common_rate_type')->default('per_km');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->string('owner_type')->nullable();
            $table->string('owner_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('vehicle_group_common_rate_pricing', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('common_rate_definition_id');
            $table->uuid('vehicle_group_id')->nullable();
            $table->uuid('vehicle_class_id')->nullable();
            $table->decimal('value', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->string('owner_type')->nullable();
            $table->string('owner_id')->nullable();
            $table->integer('priority')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_published_services_include_per_day_rate_included_km_and_extra_km_rate(): void
    {
        $serviceId = '11111111-1111-1111-1111-111111111111';
        $classId = '22222222-2222-2222-2222-222222222222';
        $groupId = '33333333-3333-3333-3333-333333333333';
        $slabId = '44444444-4444-4444-4444-444444444444';
        $commonDefId = '55555555-5555-5555-5555-555555555555';

        DB::table('service_types')->insert([
            'id' => $serviceId, 'name' => 'Tours', 'code' => 'tours', 'context' => 'public', 'pricing_basis' => 'vehicle_class',
        ]);
        DB::table('vehicle_classes')->insert([
            'id' => $classId, 'name' => 'Economy', 'description' => 'Economy class',
        ]);
        DB::table('vehicle_groups')->insert([
            'id' => $groupId, 'name' => 'Prius', 'passengers_count' => 3, 'hand_luggages' => 2,
        ]);
        DB::table('service_vehicle_class_settings')->insert([
            'id' => '66666666-6666-6666-6666-666666666666',
            'service_type_id' => $serviceId,
            'vehicle_class_id' => $classId,
            'customer_display_name' => 'Economy car',
            'eligible_vehicle_group_ids' => json_encode([$groupId]),
            'max_passengers' => 3,
            'max_luggage' => 2,
        ]);
        DB::table('vehicle_pricing_slab_definitions')->insert([
            'id' => $slabId, 'service_type_id' => $serviceId, 'name' => 'Tours 1-60 days',
            'min_days' => 1, 'max_days' => 60, 'max_km_per_day' => 100,
        ]);
        DB::table('vehicle_group_pricing')->insert([
            'id' => '77777777-7777-7777-7777-777777777777',
            'slab_definition_id' => $slabId, 'vehicle_class_id' => $classId, 'rate' => 15000, 'rate_type' => 'per_day',
        ]);
        DB::table('vehicle_pricing_common_rate_definitions')->insert([
            'id' => $commonDefId, 'service_type_id' => $serviceId, 'code' => 'distance_rate', 'name' => 'Tour extra km rate',
        ]);
        DB::table('vehicle_group_common_rate_pricing')->insert([
            'id' => '88888888-8888-8888-8888-888888888888',
            'common_rate_definition_id' => $commonDefId, 'vehicle_class_id' => $classId, 'value' => 160,
        ]);

        $settings = \Mockery::mock(WebsiteSettingsService::class);
        $settings->shouldReceive('get')->with('tour_ai_itinerary_enabled', false)->andReturn(false);
        $settings->shouldReceive('get')->with('tour_round_trip_default', true)->andReturn(true);
        $settings->shouldReceive('getTourService')->with(true)->andReturn(ServiceType::findOrFail($serviceId));
        app()->instance(WebsiteSettingsService::class, $settings);

        $currencyService = \Mockery::mock(CurrencyService::class);
        $currencyService->shouldReceive('getBookingBaseCurrency')->andReturn('LKR');
        app()->instance(CurrencyService::class, $currencyService);

        $response = (new TourCatalogueController)->publishedServices()->getData(true);
        $class = $response['data']['services'][0]['classes'][0];

        self::assertTrue($response['data']['services'][0]['round_trip_required']);
        self::assertSame(15000.0, (float) $class['per_day_rate']);
        self::assertSame(100, $class['included_km_per_day']);
        self::assertSame(160.0, (float) $class['extra_km_rate']);
        self::assertCount(1, $class['rate_slabs']);
    }
}
