<?php

use App\Http\Controllers\Api\Service\ServicePackageController;
use App\Models\Service\ServicePackage;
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
        $table->string('context')->default('public');
        $table->string('pricing_basis')->default('vehicle_group');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('service_packages', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->string('name');
        $table->string('code');
        $table->text('description')->nullable();
        $table->decimal('price_multiplier', 8, 4)->default(1);
        $table->uuid('base_rate_package_id')->nullable();
        $table->string('rate_type')->default('flat');
        $table->unsignedInteger('default_duration_hours')->default(1);
        $table->unsignedInteger('default_duration_minutes')->default(0);
        $table->boolean('charges_extra_hours')->default(false);
        $table->boolean('charges_extra_km')->default(false);
        $table->unsignedInteger('sort_order')->default(0);
        $table->uuid('default_vehicle_class_id')->nullable();
        $table->json('allowed_upgrade_class_ids')->nullable();
        $table->json('tour_itinerary_template')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('supports_return_trip')->default(false);
        $table->uuid('created_user_id')->nullable();
        $table->uuid('updated_user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_classes', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('service_vehicle_class_settings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->uuid('vehicle_class_id');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_hidden')->default(false);
        $table->json('allowed_upgrade_class_ids')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    $this->serviceId = (string) Str::uuid();
    $this->packageId = (string) Str::uuid();
    $this->inactiveBaseId = (string) Str::uuid();

    DB::table('service_types')->insert([
        'id' => $this->serviceId, 'name' => 'Rental', 'code' => 'rental', 'context' => 'public',
        'pricing_basis' => 'vehicle_group', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_packages')->insert([
        [
            'id' => $this->packageId, 'service_type_id' => $this->serviceId, 'name' => 'Current package',
            'code' => 'CURRENT', 'price_multiplier' => 1, 'rate_type' => 'flat',
            'default_duration_hours' => 1, 'default_duration_minutes' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'id' => $this->inactiveBaseId, 'service_type_id' => $this->serviceId, 'name' => 'Inactive rate source',
            'code' => 'INACTIVE-SOURCE', 'price_multiplier' => 1, 'rate_type' => 'flat',
            'default_duration_hours' => 1, 'default_duration_minutes' => 0, 'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ],
    ]);
    DB::table('service_packages')->where('id', $this->packageId)->update(['base_rate_package_id' => $this->inactiveBaseId]);
});

function inactiveServicePackageController(): ServicePackageController
{
    $policy = Mockery::mock(PricingContextPolicyService::class);
    $policy->shouldReceive('assertServicePackageIsWritable')->zeroOrMoreTimes()->andReturnNull();
    $policy->shouldReceive('assertServiceTypeIsWritable')->zeroOrMoreTimes()->andReturnNull();

    return new ServicePackageController($policy);
}

function servicePackageUpdateRequest(string $serviceId, ?string $baseRatePackageId): Request
{
    return Request::create('/api/service-packages/package-id', 'PUT', [
        'service_type_id' => $serviceId,
        'name' => 'Updated package',
        'code' => 'CURRENT',
        'description' => 'Changed package description',
        'price_multiplier' => 1.2,
        'base_rate_package_id' => $baseRatePackageId,
        'rate_type' => 'flat',
        'default_duration_hours' => 1,
        'default_duration_minutes' => 0,
        'charges_extra_hours' => false,
        'charges_extra_km' => false,
        'sort_order' => 0,
        'is_active' => true,
        'supports_return_trip' => false,
    ]);
}

it('allows an existing inactive package to remain as the base rate source during edits', function (): void {
    $package = ServicePackage::withInactive()->findOrFail($this->packageId);

    $response = inactiveServicePackageController()->update(
        servicePackageUpdateRequest($this->serviceId, $this->inactiveBaseId),
        $package,
    );

    expect($response->getStatusCode())->toBe(200)
        ->and((string) DB::table('service_packages')->where('id', $this->packageId)->value('base_rate_package_id'))->toBe($this->inactiveBaseId);
});

it('rejects adding a new inactive package as a base rate source', function (): void {
    DB::table('service_packages')->where('id', $this->packageId)->update(['base_rate_package_id' => null]);
    $package = ServicePackage::withInactive()->findOrFail($this->packageId);

    expect(fn () => inactiveServicePackageController()->update(
        servicePackageUpdateRequest($this->serviceId, $this->inactiveBaseId),
        $package,
    ))->toThrow(ValidationException::class);
});

it('allows retaining an inactive default vehicle class while editing a package', function (): void {
    $classId = (string) Str::uuid();
    DB::table('service_types')->where('id', $this->serviceId)->update(['pricing_basis' => 'vehicle_class']);
    DB::table('vehicle_classes')->insert([
        'id' => $classId, 'name' => 'Retired class', 'is_active' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_vehicle_class_settings')->insert([
        'id' => (string) Str::uuid(), 'service_type_id' => $this->serviceId,
        'vehicle_class_id' => $classId, 'is_active' => false, 'is_hidden' => false,
        'allowed_upgrade_class_ids' => json_encode([]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_packages')->where('id', $this->packageId)->update(['default_vehicle_class_id' => $classId]);
    $request = servicePackageUpdateRequest($this->serviceId, $this->inactiveBaseId);
    $request->merge(['default_vehicle_class_id' => $classId, 'allowed_upgrade_class_ids' => []]);
    $package = ServicePackage::withInactive()->findOrFail($this->packageId);

    $response = inactiveServicePackageController()->update($request, $package);

    expect($response->getStatusCode())->toBe(200)
        ->and((string) DB::table('service_packages')->where('id', $this->packageId)->value('default_vehicle_class_id'))->toBe($classId);
});

it('rejects selecting a new inactive default vehicle class during a package edit', function (): void {
    $classId = (string) Str::uuid();
    DB::table('service_types')->where('id', $this->serviceId)->update(['pricing_basis' => 'vehicle_class']);
    DB::table('vehicle_classes')->insert([
        'id' => $classId, 'name' => 'Retired class', 'is_active' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_vehicle_class_settings')->insert([
        'id' => (string) Str::uuid(), 'service_type_id' => $this->serviceId,
        'vehicle_class_id' => $classId, 'is_active' => false, 'is_hidden' => false,
        'allowed_upgrade_class_ids' => json_encode([]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $request = servicePackageUpdateRequest($this->serviceId, $this->inactiveBaseId);
    $request->merge(['default_vehicle_class_id' => $classId, 'allowed_upgrade_class_ids' => []]);
    $package = ServicePackage::withInactive()->findOrFail($this->packageId);

    expect(fn () => inactiveServicePackageController()->update($request, $package))
        ->toThrow(ValidationException::class);
});
