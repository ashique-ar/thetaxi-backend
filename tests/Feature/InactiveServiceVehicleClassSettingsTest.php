<?php

use App\Http\Controllers\Api\Service\ServiceVehicleClassController;
use App\Models\Service\ServiceType;
use App\Services\Pricing\PricingContextPolicyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    activity()->disableLogging();

    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('pricing_basis');
        $table->string('context')->default('public');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_classes', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('class_id')->nullable();
        $table->string('name');
        $table->unsignedInteger('passengers_count')->nullable();
        $table->unsignedInteger('hand_luggages')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('service_vehicle_class_settings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->uuid('vehicle_class_id');
        $table->unsignedSmallInteger('max_passengers');
        $table->unsignedSmallInteger('max_luggage');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(false);
        $table->boolean('is_hidden')->default(false);
        $table->boolean('is_inquiry_only')->default(false);
        $table->unsignedSmallInteger('sort_order')->default(0);
        $table->json('eligible_vehicle_group_ids')->nullable();
        $table->json('allowed_upgrade_class_ids')->nullable();
        $table->json('allowed_substitute_class_ids')->nullable();
        $table->string('customer_display_name')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    $serviceId = (string) Str::uuid();
    $classId = (string) Str::uuid();
    $groupId = (string) Str::uuid();
    $settingId = (string) Str::uuid();

    DB::table('service_types')->insert([
        'id' => $serviceId, 'name' => 'Tours', 'code' => 'tours', 'pricing_basis' => 'vehicle_class',
        'context' => 'public', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('vehicle_classes')->insert([
        'id' => $classId, 'name' => 'Premium', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('vehicle_groups')->insert([
        'id' => $groupId, 'class_id' => $classId, 'name' => 'Legacy fleet group', 'passengers_count' => 4,
        'hand_luggages' => 3, 'is_active' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_vehicle_class_settings')->insert([
        'id' => $settingId, 'service_type_id' => $serviceId, 'vehicle_class_id' => $classId,
        'max_passengers' => 4, 'max_luggage' => 3, 'is_active' => true,
        'eligible_vehicle_group_ids' => json_encode([$groupId]),
        'allowed_upgrade_class_ids' => json_encode([]), 'allowed_substitute_class_ids' => json_encode([]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->serviceId = $serviceId;
    $this->classId = $classId;
    $this->groupId = $groupId;
});

function inactiveVehicleClassController(): ServiceVehicleClassController
{
    $policy = Mockery::mock(PricingContextPolicyService::class);
    $policy->shouldReceive('effectiveServiceType')->andReturnUsing(fn ($serviceType) => $serviceType);
    $policy->shouldReceive('assertServiceTypeIsWritable')->zeroOrMoreTimes()->andReturnNull();

    return new ServiceVehicleClassController($policy);
}

it('shows an inactive assigned vehicle group in service class management', function (): void {
    $serviceType = ServiceType::withInactive()->findOrFail($this->serviceId);

    $response = inactiveVehicleClassController()->index($serviceType)->getData(true);
    $groups = collect($response['data']['classes'])->flatMap(fn ($class) => $class['vehicle_groups']);

    expect($groups->firstWhere('id', $this->groupId))
        ->not->toBeNull()
        ->and($groups->firstWhere('id', $this->groupId)['is_active'])->toBeFalse();
});

it('allows retaining an existing inactive group while saving other class settings', function (): void {
    $serviceType = ServiceType::withInactive()->findOrFail($this->serviceId);
    $request = Request::create('/api/service-types/'.$this->serviceId.'/classes/'.$this->classId, 'PUT', [
        'max_passengers' => 4,
        'max_luggage' => 3,
        'eligible_vehicle_group_ids' => [$this->groupId],
        'description' => 'Updated service promise',
    ]);

    $response = inactiveVehicleClassController()->update(
        $request,
        $serviceType,
        \App\Models\Vehicle\VehicleClass::withInactive()->findOrFail($this->classId),
    );

    expect($response->getStatusCode())->toBe(200)
        ->and(json_decode(DB::table('service_vehicle_class_settings')->value('eligible_vehicle_group_ids'), true))->toBe([$this->groupId])
        ->and(DB::table('service_vehicle_class_settings')->value('description'))->toBe('Updated service promise');
});

it('rejects adding an inactive vehicle group to a new service class assignment', function (): void {
    $serviceId = (string) Str::uuid();
    $classId = (string) Str::uuid();
    DB::table('service_types')->insert([
        'id' => $serviceId, 'name' => 'Tours Copy', 'code' => 'tours', 'pricing_basis' => 'vehicle_class',
        'context' => 'public', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('vehicle_classes')->insert([
        'id' => $classId, 'name' => 'Economy', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $serviceType = ServiceType::withInactive()->findOrFail($serviceId);
    $request = Request::create('/api/service-types/'.$serviceId.'/classes/'.$classId, 'PUT', [
        'max_passengers' => 4,
        'max_luggage' => 3,
        'eligible_vehicle_group_ids' => [$this->groupId],
    ]);

    expect(fn () => inactiveVehicleClassController()->update(
        $request,
        $serviceType,
        \App\Models\Vehicle\VehicleClass::withInactive()->findOrFail($classId),
    ))->toThrow(ValidationException::class);
});
