<?php

use App\Models\Corporate\Corporate;
use App\Services\CorporateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    activity()->disableLogging();

    Schema::create('corporates', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('code')->nullable();
        $table->string('context')->default('corporate');
        $table->string('pricing_basis')->default('vehicle_group');
        $table->unsignedInteger('priority')->default(0);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('corporate_service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('corporate_id');
        $table->uuid('service_type_id');
        $table->boolean('is_active')->default(true);
        $table->uuid('created_user_id')->nullable();
        $table->uuid('updated_user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('corporate_vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('corporate_id');
        $table->uuid('vehicle_group_id');
        $table->timestamps();
    });
    Schema::create('audit_logs', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('user_id')->nullable();
        $table->string('action');
        $table->string('entity');
        $table->string('entity_id')->nullable();
        $table->timestamp('timestamp');
        $table->json('details')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    $this->corporateId = (string) Str::uuid();
    $this->assignedInactiveServiceId = (string) Str::uuid();
    $this->newInactiveServiceId = (string) Str::uuid();
    $this->assignedInactiveGroupId = (string) Str::uuid();
    $this->newInactiveGroupId = (string) Str::uuid();

    DB::table('corporates')->insert([
        'id' => $this->corporateId, 'name' => 'Example corporate', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('service_types')->insert([
        ['id' => $this->assignedInactiveServiceId, 'name' => 'Assigned inactive service', 'context' => 'corporate', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
        ['id' => $this->newInactiveServiceId, 'name' => 'Unassigned inactive service', 'context' => 'corporate', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('corporate_service_types')->insert([
        'id' => (string) Str::uuid(), 'corporate_id' => $this->corporateId,
        'service_type_id' => $this->assignedInactiveServiceId, 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('vehicle_groups')->insert([
        ['id' => $this->assignedInactiveGroupId, 'name' => 'Assigned inactive group', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
        ['id' => $this->newInactiveGroupId, 'name' => 'Unassigned inactive group', 'is_active' => false, 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('corporate_vehicle_groups')->insert([
        'id' => (string) Str::uuid(), 'corporate_id' => $this->corporateId,
        'vehicle_group_id' => $this->assignedInactiveGroupId, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('retains an existing inactive global service assignment during corporate edits', function (): void {
    $corporate = Corporate::findOrFail($this->corporateId);

    app(CorporateService::class)->assignServiceTypes($corporate, [$this->assignedInactiveServiceId]);

    expect(DB::table('corporate_service_types')->where('corporate_id', $this->corporateId)
        ->where('service_type_id', $this->assignedInactiveServiceId)->whereNull('deleted_at')->exists())->toBeTrue();
});

it('rejects adding an inactive global service that is not already assigned', function (): void {
    $corporate = Corporate::findOrFail($this->corporateId);

    expect(fn () => app(CorporateService::class)->assignServiceTypes($corporate, [$this->newInactiveServiceId]))
        ->toThrow(ValidationException::class);
});

it('retains an existing inactive vehicle group during corporate edits', function (): void {
    $corporate = Corporate::findOrFail($this->corporateId);

    app(CorporateService::class)->assignVehicleGroups($corporate, [$this->assignedInactiveGroupId]);

    expect(DB::table('corporate_vehicle_groups')->where('corporate_id', $this->corporateId)
        ->where('vehicle_group_id', $this->assignedInactiveGroupId)->exists())->toBeTrue();
});

it('rejects adding an inactive vehicle group that is not already assigned', function (): void {
    $corporate = Corporate::findOrFail($this->corporateId);

    expect(fn () => app(CorporateService::class)->assignVehicleGroups($corporate, [$this->newInactiveGroupId]))
        ->toThrow(ValidationException::class);
});
