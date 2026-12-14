<?php

use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehicleGroupPricingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    activity()->disableLogging();

    foreach ([
        'vehicle_group_service_pricing_settings',
        'vehicle_group_common_rate_pricing',
        'vehicle_group_pricing',
        'vehicle_pricing_common_rate_definitions',
        'vehicle_pricing_slab_definitions',
        'vehicle_groups',
        'service_types',
    ] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->text('description')->nullable();
        $table->string('code');
        $table->string('context')->default('public');
        $table->string('pricing_basis')->default('vehicle_group');
        $table->boolean('is_active')->default(true);
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('grade_id')->nullable();
        $table->uuid('make_id')->nullable();
        $table->uuid('model_id')->nullable();
        $table->string('name');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_pricing_slab_definitions', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->uuid('service_package_id')->nullable();
        $table->string('name');
        $table->decimal('min_hours', 8, 2)->nullable();
        $table->decimal('max_hours', 8, 2)->nullable();
        $table->decimal('max_km_per_package', 10, 2)->nullable();
        $table->string('type')->nullable();
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_pricing_common_rate_definitions', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id')->nullable();
        $table->string('code');
        $table->string('name');
        $table->text('description')->nullable();
        $table->string('common_rate_type');
        $table->string('display_unit')->nullable();
        $table->boolean('is_mandatory')->default(false);
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_group_pricing', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->uuid('slab_definition_id');
        $table->decimal('rate', 10, 2)->default(0);
        $table->string('rate_type')->nullable();
        $table->decimal('minimum_charge', 10, 2)->nullable();
        $table->boolean('includes_fuel')->default(false);
        $table->boolean('includes_driver')->default(false);
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_group_common_rate_pricing', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->uuid('common_rate_definition_id');
        $table->decimal('value', 10, 2)->nullable();
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('vehicle_group_id');
        $table->uuid('service_type_id');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_inquiry_only')->default(false);
        $table->boolean('is_hidden')->default(false);
        $table->boolean('show_in_internal_bookings')->default(false);
        $table->timestamps();
        $table->softDeletes();
    });
});

it('includes inactive pricing groups, services, and definitions when requested', function (): void {
    $serviceId = (string) str()->uuid();
    $groupId = (string) str()->uuid();
    $rateId = (string) str()->uuid();
    DB::table('service_types')->insert([
        'id' => $serviceId,
        'name' => 'Inactive public service',
        'code' => 'inactive-public-service',
        'context' => 'public',
        'pricing_basis' => 'vehicle_group',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('vehicle_groups')->insert([
        'id' => $groupId,
        'name' => 'Inactive vehicle group',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('vehicle_pricing_common_rate_definitions')->insert([
        'id' => $rateId,
        'service_type_id' => $serviceId,
        'code' => 'inactive-rate',
        'name' => 'Inactive common rate',
        'common_rate_type' => 'fixed_amount',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = (new VehicleGroupPricingController())->unifiedPricing(Request::create('/api/vehicles/pricing/unified', 'GET', [
        'context' => 'public',
        'include_inactive' => '1',
        'per_page' => 20,
        'refresh' => '1',
    ]))->getData(true);

    expect($response['success'])->toBeTrue()
        ->and($response['data'])->toHaveCount(1)
        ->and($response['data'][0]['vehicle_group']['is_active'])->toBeFalse()
        ->and((bool) $response['data'][0]['services'][0]['service_type']['is_active'])->toBeFalse()
        ->and($response['data'][0]['services'][0]['common_rate_definitions'][0]['definition']['id'])->toBe($rateId)
        ->and($response['data'][0]['services'][0]['common_rate_definitions'][0]['definition']['is_active'])->toBeFalse();
});
