<?php

use App\Http\Controllers\Api\CMS\FooterLinkController;
use App\Http\Controllers\Api\CMS\NavigationMenuController;
use App\Http\Controllers\Api\Admin\FAQCategoryController;
use App\Http\Controllers\Api\Admin\FAQController;
use App\Http\Controllers\Api\Corporate\CorporateDistancePolicyController;
use App\Http\Controllers\Api\Vehicle\VehicleMakeController;
use App\Http\Controllers\Api\Vehicle\VehicleModelController;
use App\Http\Controllers\Api\Vehicle\VehicleGroupController;
use App\Http\Controllers\Api\NotificationTemplateController;
use App\Http\Controllers\Api\Vehicle\VehiclePricing\VehicleGroupPricingController;
use App\Models\Customer;
use App\Models\Corporate\Corporate;
use App\Models\Corporate\CorporateContractLocation;
use App\Models\Vehicle\VehicleMake;
use App\Models\Vehicle\VehicleModel;
use App\Models\Driver\Driver;
use App\Services\Customer\DeviceService;
use App\Services\BookingFlowService;
use App\Services\CorporateDistancePolicyService;
use App\Http\Requests\Vehicle\VehicleMake\UpdateVehicleMakeRequest;
use App\Http\Requests\Vehicle\VehicleModel\UpdateVehicleModelRequest;
use App\Models\FooterLink;
use App\Models\NavigationMenu;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Schema::dropIfExists('navigation_menus');
    Schema::dropIfExists('footer_links');
    Schema::dropIfExists('faqs');
    Schema::dropIfExists('faq_categories');
    Schema::dropIfExists('notification_templates');
    Schema::dropIfExists('vehicle_group_pricing');
    Schema::dropIfExists('vehicle_pricing_slab_definitions');
    Schema::dropIfExists('vehicle_groups');
    Schema::dropIfExists('service_types');
    Schema::dropIfExists('customer_devices');
    Schema::dropIfExists('driver_devices');
    Schema::dropIfExists('corporate_contract_locations');
    Schema::dropIfExists('vehicle_makes');
    Schema::dropIfExists('vehicle_models');

    Schema::create('navigation_menus', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('parent_id')->nullable();
        $table->string('title');
        $table->string('url')->nullable();
        $table->string('route_name')->nullable();
        $table->json('route_params')->nullable();
        $table->string('target')->default('_self');
        $table->string('icon')->nullable();
        $table->text('description')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
        $table->boolean('show_in_header')->default(true);
        $table->boolean('show_in_footer')->default(false);
        $table->json('permissions')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('footer_links', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('footer_group_id')->nullable();
        $table->string('title');
        $table->string('url')->nullable();
        $table->string('route_name')->nullable();
        $table->json('route_params')->nullable();
        $table->string('target')->default('_self');
        $table->string('icon')->nullable();
        $table->text('description')->nullable();
        $table->string('footer_section')->default('links');
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
        $table->json('additional_attributes')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('faq_categories', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('slug')->unique();
        $table->text('description')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('faqs', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('faq_category_id')->nullable();
        $table->string('question');
        $table->text('answer');
        $table->integer('sort_order')->default(0);
        $table->boolean('is_featured')->default(false);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('notification_templates', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('code')->unique();
        $table->string('channel');
        $table->string('subject')->nullable();
        $table->text('body');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('service_types', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->string('context')->default('public');
        $table->string('pricing_basis')->default('vehicle_group');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('vehicle_pricing_slab_definitions', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('service_type_id');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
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

    Schema::create('vehicle_group_pricing', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('slab_definition_id');
        $table->uuid('vehicle_group_id');
        $table->decimal('rate', 10, 2)->default(0);
        $table->boolean('is_active')->default(true);
        $table->string('owner_type')->nullable();
        $table->uuid('owner_id')->nullable();
        $table->integer('priority')->default(0);
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('customer_devices', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('customer_id');
        $table->string('device_uuid')->unique();
        $table->string('device_fingerprint')->nullable();
        $table->string('device_name')->nullable();
        $table->string('device_model')->nullable();
        $table->string('device_manufacturer')->nullable();
        $table->string('platform')->default('unknown');
        $table->string('os_version')->nullable();
        $table->string('app_version')->nullable();
        $table->string('app_build')->nullable();
        $table->string('push_token')->nullable();
        $table->string('push_provider')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamp('last_active_at')->nullable();
        $table->timestamp('registered_at')->nullable();
        $table->string('ip_address')->nullable();
        $table->string('locale')->nullable();
        $table->string('timezone')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('driver_devices', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('driver_id');
        $table->string('device_uuid')->unique();
        $table->string('device_fingerprint')->nullable();
        $table->string('device_name')->nullable();
        $table->string('device_model')->nullable();
        $table->string('device_manufacturer')->nullable();
        $table->string('platform')->default('unknown');
        $table->string('os_version')->nullable();
        $table->string('app_version')->nullable();
        $table->string('app_build')->nullable();
        $table->string('push_token')->nullable();
        $table->string('push_provider')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamp('last_active_at')->nullable();
        $table->timestamp('registered_at')->nullable();
        $table->string('ip_address')->nullable();
        $table->string('locale')->nullable();
        $table->string('timezone')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('corporate_contract_locations', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('corporate_id')->nullable();
        $table->string('owner_type');
        $table->string('name');
        $table->text('address');
        $table->decimal('latitude', 10, 7);
        $table->decimal('longitude', 10, 7);
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

});

it('filters inactive notification templates in management lists', function (): void {
    $inactiveId = (string) Str::uuid();
    $activeId = (string) Str::uuid();
    foreach ([[$inactiveId, false], [$activeId, true]] as [$id, $isActive]) {
        DB::table('notification_templates')->insert([
            'id' => $id,
            'code' => $isActive ? 'active-template' : 'inactive-template',
            'channel' => 'email',
            'body' => 'Test message',
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $response = (new NotificationTemplateController())->index(Request::create('/api/notification-templates', 'GET', [
        'is_active' => 'false',
    ]))->response()->getData(true);

    expect(collect($response['data'])->pluck('id')->all())->toBe([$inactiveId]);
});

it('filters and opens inactive vehicle group pricing with inactive definitions', function (): void {
    $serviceId = (string) Str::uuid();
    $slabId = (string) Str::uuid();
    $groupId = (string) Str::uuid();
    $pricingId = (string) Str::uuid();
    DB::table('service_types')->insert([
        'id' => $serviceId,
        'name' => 'Inactive service',
        'context' => 'public',
        'pricing_basis' => 'vehicle_group',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('vehicle_pricing_slab_definitions')->insert([
        'id' => $slabId,
        'service_type_id' => $serviceId,
        'name' => 'Inactive slab',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('vehicle_groups')->insert([
        'id' => $groupId,
        'name' => 'Inactive group',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('vehicle_group_pricing')->insert([
        'id' => $pricingId,
        'slab_definition_id' => $slabId,
        'vehicle_group_id' => $groupId,
        'rate' => 1250,
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $controller = new VehicleGroupPricingController();
    $listing = $controller->index(Request::create('/api/vehicles/vehicle-group-pricing', 'GET', [
        'is_active' => 'false',
    ]))->getData(true)['data']['data'];
    $detail = $controller->show($pricingId)->getData(true)['data'];

    expect(collect($listing)->pluck('id'))->toContain($pricingId)
        ->and($detail['slab_definition']['id'])->toBe($slabId)
        ->and($detail['slab_definition']['service_type']['id'])->toBe($serviceId)
        ->and($detail['vehicle_group']['id'])->toBe($groupId);
});

it('shows inactive customer devices and reactivates the same device on registration', function (): void {
    activity()->disableLogging();
    $customerId = (string) Str::uuid();
    $deviceId = (string) Str::uuid();
    DB::table('customer_devices')->insert([
        'id' => $deviceId,
        'customer_id' => $customerId,
        'device_uuid' => 'customer-device-1',
        'platform' => 'android',
        'is_active' => false,
        'registered_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $customer = (new Customer())->forceFill(['id' => $customerId]);
    $service = app(DeviceService::class);

    expect($service->getCustomerDevices($customer)->pluck('id')->all())->toBe([$deviceId])
        ->and($service->getCustomerDevices($customer, true))->toHaveCount(0);

    $reactivated = $service->registerDevice($customer, [
        'device_uuid' => 'customer-device-1',
        'platform' => 'android',
    ]);

    expect($reactivated->id)->toBe($deviceId)
        ->and($reactivated->is_active)->toBeTrue()
        ->and($service->getCustomerDevices($customer, true))->toHaveCount(1);
});

it('shows inactive driver devices and reactivates the same device on registration', function (): void {
    activity()->disableLogging();
    $driverId = (string) Str::uuid();
    $deviceId = (string) Str::uuid();
    DB::table('driver_devices')->insert([
        'id' => $deviceId,
        'driver_id' => $driverId,
        'device_uuid' => 'driver-device-1',
        'platform' => 'android',
        'is_active' => false,
        'registered_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $driver = (new Driver())->forceFill(['id' => $driverId]);
    $service = app(\App\Services\Driver\DeviceService::class);

    expect($service->getDriverDevices($driver)->pluck('id')->all())->toBe([$deviceId])
        ->and($service->getDriverDevices($driver, true))->toHaveCount(0);

    $reactivated = $service->registerDevice($driver, [
        'device_uuid' => 'driver-device-1',
        'platform' => 'android',
    ]);

    expect($reactivated->id)->toBe($deviceId)
        ->and($reactivated->is_active)->toBeTrue()
        ->and($service->getDriverDevices($driver, true))->toHaveCount(1);
});

it('lists inactive navigation menus and resolves them for reactivation', function (): void {
    $id = (string) Str::uuid();
    DB::table('navigation_menus')->insert([
        'id' => $id,
        'title' => 'Hidden menu',
        'sort_order' => 1,
        'is_active' => false,
        'show_in_header' => true,
        'show_in_footer' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = (new NavigationMenuController())->index(Request::create('/api/navigation-menus', 'GET', [
        'is_active' => 'false',
        'per_page' => 100,
    ]));
    $rows = $response->getData(true)['data'];

    expect(collect($rows)->pluck('id'))->toContain($id)
        ->and((new NavigationMenu())->resolveRouteBinding($id))->not->toBeNull();

    $tree = (new NavigationMenuController())->tree(Request::create('/api/navigation-menus/tree/structure', 'GET', [
        'is_active' => 'false',
    ]))->getData(true)['data'];

    expect(collect($tree)->pluck('id'))->toContain($id);
});

it('lists inactive footer links and resolves them for reactivation', function (): void {
    $id = (string) Str::uuid();
    DB::table('footer_links')->insert([
        'id' => $id,
        'title' => 'Hidden footer link',
        'footer_section' => 'links',
        'sort_order' => 1,
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = (new FooterLinkController())->index(Request::create('/api/footer-links', 'GET', [
        'is_active' => 'false',
        'per_page' => 100,
    ]));
    $rows = $response->getData(true)['data'];

    expect(collect($rows)->pluck('id'))->toContain($id)
        ->and((new FooterLink())->resolveRouteBinding($id))->not->toBeNull();
});

it('shows inactive footer links in management sections while keeping public sections active-only', function (): void {
    $inactiveId = (string) Str::uuid();
    $activeId = (string) Str::uuid();
    foreach ([[$inactiveId, false], [$activeId, true]] as [$id, $isActive]) {
        DB::table('footer_links')->insert([
            'id' => $id,
            'title' => $isActive ? 'Visible link' : 'Hidden link',
            'footer_section' => 'links',
            'sort_order' => 1,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $controller = new FooterLinkController();
    $management = $controller->grouped(Request::create('/api/footer-links/grouped/sections', 'GET', [
        'include_inactive' => '1',
    ]))->getData(true)['data']['links'];
    $public = $controller->grouped(Request::create('/api/public/footer-links/grouped', 'GET'))->getData(true)['data']['links'];

    expect(collect($management)->pluck('id'))->toContain($inactiveId, $activeId)
        ->and(collect($public)->pluck('id'))->toContain($activeId)
        ->not->toContain($inactiveId);
});

it('lists inactive FAQs and categories with their inactive relationships for management', function (): void {
    $categoryId = (string) Str::uuid();
    $faqId = (string) Str::uuid();
    DB::table('faq_categories')->insert([
        'id' => $categoryId,
        'name' => 'Hidden category',
        'slug' => 'hidden-category',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('faqs')->insert([
        'id' => $faqId,
        'faq_category_id' => $categoryId,
        'question' => 'Hidden question',
        'answer' => 'Hidden answer',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $faqResponse = (new FAQController())->index(Request::create('/api/admin/faqs', 'GET', ['active' => 'false']));
    $categoryResponse = (new FAQCategoryController())->index(Request::create('/api/admin/faq-categories', 'GET', ['active' => 'false']));
    $faq = $faqResponse->getData(true)['data'][0];
    $category = $categoryResponse->getData(true)['data'][0];

    expect($faq['id'])->toBe($faqId)
        ->and($faq['category']['id'])->toBe($categoryId)
        ->and($category['id'])->toBe($categoryId)
        ->and($category['faqs_count'])->toBe(1);
});

it('opens inactive vehicle groups by id for management', function (): void {
    Schema::dropIfExists('vehicle_groups');
    $relatedTables = [
        'vehicle_grades', 'vehicle_makes', 'vehicle_models', 'vehicle_transmissions',
        'vehicle_fuel_types', 'vehicle_categories', 'vehicle_classes',
    ];
    foreach ($relatedTables as $tableName) {
        Schema::create($tableName, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }
    Schema::create('vehicle_groups', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('grade_id')->nullable();
        $table->uuid('make_id')->nullable();
        $table->uuid('model_id')->nullable();
        $table->uuid('transmission_id')->nullable();
        $table->uuid('fuel_type_id')->nullable();
        $table->uuid('category_id')->nullable();
        $table->uuid('class_id')->nullable();
        $table->string('name');
        $table->string('seo_slug')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });

    $id = (string) Str::uuid();
    DB::table('vehicle_groups')->insert([
        'id' => $id,
        'name' => 'Inactive group',
        'seo_slug' => 'inactive-group',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $group = (new VehicleGroupController())->show($id)->getData(true)['data']['group'];

    expect($group['id'])->toBe($id)
        ->and($group['is_active'])->toBeFalse();
});

it('lists inactive corporate contract locations for management', function (): void {
    $corporateId = (string) Str::uuid();
    $locationId = (string) Str::uuid();
    DB::table('corporate_contract_locations')->insert([
        'id' => $locationId,
        'corporate_id' => $corporateId,
        'owner_type' => 'corporate',
        'name' => 'Inactive site',
        'address' => '1 Main Street',
        'latitude' => 6.9271000,
        'longitude' => 79.8612000,
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $controller = new CorporateDistancePolicyController(
        Mockery::mock(CorporateDistancePolicyService::class),
        Mockery::mock(BookingFlowService::class),
    );
    $corporate = new Corporate();
    $corporate->id = $corporateId;

    $response = $controller->locations($corporate);

    expect($response->getData(true)['data']['locations'])->toHaveCount(1)
        ->and($response->getData(true)['data']['locations'][0]['id'])->toBe($locationId)
        ->and($response->getData(true)['data']['locations'][0]['is_active'])->toBeFalse();

    activity()->disableLogging();
    $inactiveLocation = CorporateContractLocation::withInactive()->findOrFail($locationId);
    $reactivated = $controller->updateLocation(Request::create('/', 'PUT', [
        'owner_type' => 'corporate',
        'name' => 'Inactive site',
        'address' => '1 Main Street',
        'latitude' => 6.9271000,
        'longitude' => 79.8612000,
        'is_active' => true,
    ]), $corporate, $inactiveLocation);

    expect($reactivated->getData(true)['data']['location']['is_active'])->toBeTrue()
        ->and(CorporateContractLocation::withInactive()->findOrFail($locationId)->is_active)->toBeTrue();
});

it('reactivates an inactive vehicle make through its management update endpoint', function (): void {
    activity()->disableLogging();
    Schema::create('vehicle_makes', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->uuid('created_user_id')->nullable();
        $table->uuid('updated_user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    $makeId = (string) Str::uuid();
    DB::table('vehicle_makes')->insert([
        'id' => $makeId,
        'name' => 'Inactive make',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $make = VehicleMake::withInactive()->findOrFail($makeId);
    $request = Mockery::mock(UpdateVehicleMakeRequest::class);
    $request->shouldReceive('validated')->once()->andReturn(['is_active' => true]);
    $request->shouldReceive('user')->once()->andReturn((object) ['id' => (string) Str::uuid()]);

    $response = (new VehicleMakeController())->update($request, $make);

    expect($response->getData(true)['data']['make']['is_active'])->toBeTrue()
        ->and((bool) VehicleMake::withInactive()->findOrFail($makeId)->is_active)->toBeTrue();
});

it('reactivates an inactive vehicle model through its management update endpoint', function (): void {
    activity()->disableLogging();
    Schema::create('vehicle_models', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('make_id')->nullable();
        $table->string('name');
        $table->text('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->uuid('created_user_id')->nullable();
        $table->uuid('updated_user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    $modelId = (string) Str::uuid();
    DB::table('vehicle_models')->insert([
        'id' => $modelId,
        'name' => 'Inactive model',
        'is_active' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $model = VehicleModel::withInactive()->findOrFail($modelId);
    $request = Mockery::mock(UpdateVehicleModelRequest::class);
    $request->shouldReceive('validated')->once()->andReturn(['is_active' => true]);
    $request->shouldReceive('user')->once()->andReturn((object) ['id' => (string) Str::uuid()]);

    $response = (new VehicleModelController())->update($request, $model);

    expect($response->getData(true)['data']['model']['is_active'])->toBeTrue()
        ->and((bool) VehicleModel::withInactive()->findOrFail($modelId)->is_active)->toBeTrue();
});
