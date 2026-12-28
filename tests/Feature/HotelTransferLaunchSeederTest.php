<?php

use App\Models\Service\ServiceType;
use Database\Seeders\HotelTransferLaunchSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Schema::dropAllTables();

    Schema::create('service_types', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('code')->unique();
        $table->string('name');
        $table->string('context');
        $table->string('type')->nullable();
        $table->string('slug')->nullable();
        $table->string('pricing_mode')->nullable();
        $table->string('pricing_basis');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('is_internal')->default(false);
        $table->boolean('is_inquiry')->default(false);
        $table->boolean('allow_return_trip')->default(false);
        $table->boolean('allow_multiple_pickup_locations')->default(false);
        $table->boolean('allow_multiple_dropoff_locations')->default(false);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('business_settings', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('type')->unique();
        $table->text('value')->nullable();
        $table->timestamps();
    });
    Schema::create('booking_form_tabs', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('code')->unique();
        $table->string('label');
        $table->string('service_type_code')->nullable();
        $table->unsignedInteger('sort_order')->default(0);
        $table->boolean('enabled')->default(false);
        $table->string('icon_type')->nullable();
        $table->string('icon_data')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_pricing_slab_definitions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('service_type_id');
        $table->string('name');
        $table->unsignedInteger('min_days')->nullable();
        $table->unsignedInteger('max_days')->nullable();
        $table->unsignedInteger('min_hours')->nullable();
        $table->unsignedInteger('max_hours')->nullable();
        $table->string('type')->nullable();
        $table->string('service_package_id')->nullable();
        $table->string('owner_type')->nullable();
        $table->string('owner_id')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_pricing_common_rate_definitions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('service_type_id')->nullable();
        $table->string('code')->nullable();
        $table->string('name');
        $table->string('owner_type')->nullable();
        $table->string('owner_id')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_pricing_calculation_definitions', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('service_type_id');
        $table->string('name');
        $table->text('formula');
        $table->text('description')->nullable();
        $table->json('variables')->nullable();
        $table->json('conditions')->nullable();
        $table->string('status')->default('active');
        $table->string('owner_type')->nullable();
        $table->string('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->string('created_by')->nullable();
        $table->string('updated_by')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_group_pricing', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('slab_definition_id');
        $table->string('vehicle_group_id')->nullable();
        $table->decimal('rate', 12, 2)->nullable();
        $table->string('rate_type')->nullable();
        $table->decimal('minimum_charge', 12, 2)->nullable();
        $table->boolean('includes_fuel')->default(false);
        $table->boolean('includes_driver')->default(false);
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->string('owner_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_group_common_rate_pricing', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('vehicle_group_id')->nullable();
        $table->string('common_rate_definition_id');
        $table->decimal('value', 12, 2)->nullable();
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->string('owner_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('vehicle_group_id');
        $table->string('service_type_id');
        $table->boolean('is_inquiry_only')->default(false);
        $table->boolean('is_hidden')->default(false);
        $table->timestamps();
        $table->softDeletes();
        $table->unique(['vehicle_group_id', 'service_type_id']);
    });

    DB::table('service_types')->insert([
        ['id' => 'ride-now', 'code' => 'ride_now', 'name' => 'Ride Now', 'context' => 'public', 'pricing_basis' => 'vehicle_group', 'is_active' => true],
    ]);
    DB::table('vehicle_groups')->insert(['id' => 'group-a', 'is_active' => true]);
    DB::table('vehicle_pricing_slab_definitions')->insert([
        'id' => 'ride-slab', 'service_type_id' => 'ride-now', 'name' => 'Default', 'type' => 'distance', 'is_active' => true,
    ]);
    DB::table('vehicle_pricing_common_rate_definitions')->insert([
        'id' => 'ride-common', 'service_type_id' => 'ride-now', 'code' => 'pickup_fee', 'name' => 'Pickup fee', 'is_active' => true,
    ]);
    DB::table('vehicle_pricing_calculation_definitions')->insert([
        'id' => 'ride-calc', 'service_type_id' => 'ride-now', 'name' => 'Distance', 'formula' => 'distance * rate', 'created_by' => 'system',
    ]);
    DB::table('vehicle_group_pricing')->insert([
        'id' => 'ride-rate', 'slab_definition_id' => 'ride-slab', 'vehicle_group_id' => 'group-a', 'rate' => 1000, 'rate_type' => 'per_km', 'is_active' => true,
    ]);
    DB::table('vehicle_group_common_rate_pricing')->insert([
        'id' => 'ride-common-rate', 'vehicle_group_id' => 'group-a', 'common_rate_definition_id' => 'ride-common', 'value' => 500, 'is_active' => true,
    ]);
});

it('preserves the business toggle and staff-edited hotel transfer rates on repeat setup', function (): void {
    $seeder = app(HotelTransferLaunchSeeder::class);
    ServiceType::withoutEvents(fn () => $seeder->run());

    $serviceId = DB::table('service_types')->where('code', 'hotel_transfers')->value('id');
    $hotelSlabId = DB::table('vehicle_pricing_slab_definitions')->where('service_type_id', $serviceId)->value('id');
    $hotelRate = DB::table('vehicle_group_pricing')->where('slab_definition_id', $hotelSlabId)->first();
    expect($serviceId)->not->toBeNull()
        ->and(DB::table('business_settings')->where('type', 'hotel_transfers_enabled')->value('value'))->toBe('false')
        ->and($hotelSlabId)->not->toBe('ride-slab')
        ->and($hotelRate->id)->not->toBe('ride-rate')
        ->and((float) $hotelRate->rate)->toBe(1000.0);

    DB::table('business_settings')->where('type', 'hotel_transfers_enabled')->update(['value' => 'true']);
    DB::table('vehicle_group_pricing')->where('slab_definition_id', $hotelSlabId)->update(['rate' => 2750]);

    ServiceType::withoutEvents(fn () => $seeder->run());

    expect(DB::table('business_settings')->where('type', 'hotel_transfers_enabled')->value('value'))->toBe('true')
        ->and((float) DB::table('vehicle_group_pricing')->where('slab_definition_id', $hotelSlabId)->value('rate'))->toBe(2750.0)
        ->and(DB::table('service_types')->where('code', 'hotel_transfers')->count())->toBe(1)
        ->and(DB::table('vehicle_pricing_slab_definitions')->where('service_type_id', $serviceId)->count())->toBe(1)
        ->and(DB::table('vehicle_group_pricing')->where('slab_definition_id', $hotelSlabId)->count())->toBe(1);
});
