<?php

namespace Tests\Unit;

use App\Http\Requests\BookingSearchRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DynamicPredefinedLocationNormalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('predefined_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 6);
            $table->decimal('longitude', 10, 6);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });

        DB::table('predefined_locations')->insert([
            [
                'id' => '00000000-0000-0000-0000-000000000001',
                'code' => 'cmb',
                'name' => 'Colombo Office',
                'address' => '100 Galle Road, Colombo',
                'latitude' => 6.927079,
                'longitude' => 79.861244,
                'is_active' => true,
            ],
            [
                'id' => '00000000-0000-0000-0000-000000000002',
                'code' => 'retired-office',
                'name' => 'Retired Office',
                'address' => 'Old Road',
                'latitude' => 6.900000,
                'longitude' => 79.800000,
                'is_active' => false,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('predefined_locations');

        parent::tearDown();
    }

    public function test_configured_location_submit_key_resolves_an_active_predefined_location(): void
    {
        $request = $this->configuredLocationRequest([
            'service_type' => 'configured-service',
            'origin_predefined' => 'cmb',
        ]);

        $request->normalizeForValidation();

        $this->assertSame('100 Galle Road, Colombo', $request->input('origin'));
        $this->assertSame('6.927079', $request->input('origin_lat'));
        $this->assertSame('79.861244', $request->input('origin_lng'));
    }

    public function test_configured_location_rule_rejects_unknown_and_inactive_codes(): void
    {
        $request = $this->configuredLocationRequest([
            'service_type' => 'configured-service',
            'origin' => 'A custom address',
        ]);
        $rules = $request->rules();

        $this->assertFalse(Validator::make([
            'service_type' => 'configured-service',
            'origin' => 'A custom address',
            'origin_predefined' => 'cmb',
        ], $rules)->fails());
        $this->assertTrue(Validator::make([
            'service_type' => 'configured-service',
            'origin' => 'A custom address',
            'origin_predefined' => 'retired-office',
        ], $rules)->fails());
        $this->assertTrue(Validator::make([
            'service_type' => 'configured-service',
            'origin' => 'A custom address',
            'origin_predefined' => 'unknown',
        ], $rules)->fails());
    }

    public function test_portal_mode_and_public_selector_share_the_predefined_submit_contract(): void
    {
        $portalEditor = file_get_contents(
            base_path('../portal-thetaxi/src/app/modules/services-management/service-types/form-config/service-type-form-config.component.ts')
        );
        $publicSelector = file_get_contents(
            resource_path('views/components/predefined-location-selector.blade.php')
        );
        $defaults = \App\Services\DefaultFormConfigService::getDefaults('self_drive');

        $this->assertStringContainsString("value: 'predefined_or_custom'", $portalEditor);
        $this->assertStringContainsString("'fixed_location' | 'google_search'", $portalEditor);
        $this->assertStringContainsString('onOptionLocationSelected', $portalEditor);
        $this->assertStringContainsString('window.setTimeout(() => toast.dismiss(), 3000)', $portalEditor);
        $this->assertStringContainsString("'action' => \$isCustom ? 'custom' : 'configured'", $publicSelector);
        $this->assertStringContainsString('name="{{ $name }}_predefined"', $publicSelector);
        $this->assertSame(
            ['CASONS_HQ', 'MATTALA_AIRPORT', 'BIA_AIRPORT', 'JAFFNA_AIRPORT', 'custom'],
            array_column($defaults['pickup_location']['options'], 'value')
        );
        $this->assertFileExists(database_path('seeders/RentalServiceFormLocationOptionsSeeder.php'));
        $this->assertFileExists(database_path('seeders/CasonsHeadOfficeRentalDefaultsSeeder.php'));
        $this->assertSame('Pickup and Drop-off Location', $defaults['pickup_location']['label']);
        $this->assertSame('Pickup Location', $defaults['pickup_location']['custom_label']);
    }

    public function test_location_route_mode_is_preserved_without_label_inference(): void
    {
        $fields = \App\Services\DynamicServiceConfigurationService::hydrateSavedLocations([
            'pickup_location' => [
                'type' => 'location',
                'options' => [
                    ['value' => 'custom', 'label' => 'Search another location', 'action' => 'google_search', 'route_mode' => 'separate'],
                    ['value' => 'doorstep', 'label' => 'My Doorstep (Search Google)', 'action' => 'google_search', 'route_mode' => 'separate'],
                    ['value' => 'legacy', 'label' => 'Legacy search option', 'action' => 'google_search'],
                ],
            ],
        ]);

        $this->assertSame('separate', $fields['pickup_location']['options'][0]['route_mode']);
        $this->assertSame('separate', $fields['pickup_location']['options'][1]['route_mode']);
        $this->assertArrayNotHasKey('route_mode', $fields['pickup_location']['options'][2]);

        $apiController = file_get_contents(app_path('Http/Controllers/Api/Service/ServiceFormConfigController.php'));
        $this->assertStringContainsString(
            'getServiceFormConfiguration($serviceType->code, $serviceType)',
            $apiController
        );
    }

    public function test_doorstep_route_keeps_a_separately_mapped_dropoff(): void
    {
        $request = new class extends BookingSearchRequest {
            public function normalizeForValidation(): void
            {
                $this->prepareForValidation();
            }

            protected function resolveServiceFormConfig(string $serviceCode): array
            {
                return [[
                    'pickup_location' => [
                        'type' => 'location', 'submit_as' => 'pickup',
                        'options' => [['value' => 'doorstep', 'route_mode' => 'separate']],
                    ],
                    'dropoff_location' => ['type' => 'location', 'submit_as' => 'dropoff'],
                ], true, false, null, ['locations' => [
                    'pickup_location' => 'pickup', 'dropoff_location' => 'dropoff',
                ]]];
            }
        };
        $request->initialize([
            'service_type' => 'configured-service',
            'pickup' => 'Home address', 'pickup_predefined' => 'doorstep',
            'pickup_lat' => '6.9', 'pickup_lng' => '79.8',
            'dropoff' => 'Office address', 'dropoff_lat' => '7.1', 'dropoff_lng' => '80.0',
        ]);

        $request->normalizeForValidation();

        $this->assertSame('Home address', $request->input('pickup'));
        $this->assertSame('Office address', $request->input('dropoff'));
        $this->assertSame('7.1', $request->input('dropoff_lat'));
        $this->assertSame('80.0', $request->input('dropoff_lng'));
    }

    public function test_doorstep_route_keeps_dropoff_when_mapping_reuses_the_single_source_field(): void
    {
        $request = new class extends BookingSearchRequest {
            public function normalizeForValidation(): void
            {
                $this->prepareForValidation();
            }

            protected function resolveServiceFormConfig(string $serviceCode): array
            {
                return [[
                    'pickup_location' => [
                        'type' => 'location', 'submit_as' => 'pickup',
                        'options' => [['value' => 'doorstep', 'route_mode' => 'separate']],
                    ],
                ], true, false, null, ['locations' => [
                    'pickup_location' => 'pickup_location', 'dropoff_location' => 'pickup_location',
                ]]];
            }
        };
        $request->initialize([
            'service_type' => 'configured-service',
            'pickup_type' => 'doorstep',
            'pickup' => 'Pickup address', 'pickup_lat' => '6.9', 'pickup_lng' => '79.8',
            'dropoff' => 'Drop-off address', 'dropoff_lat' => '7.1', 'dropoff_lng' => '80.0',
        ]);

        $request->normalizeForValidation();

        $this->assertSame('Pickup address', $request->input('pickup'));
        $this->assertSame('Drop-off address', $request->input('dropoff'));
        $this->assertSame('7.1', $request->input('dropoff_lat'));
        $this->assertSame('80.0', $request->input('dropoff_lng'));
    }

    public function test_doorstep_dropoff_is_rendered_next_to_the_dynamic_pickup_field(): void
    {
        $renderer = file_get_contents(resource_path('views/components/dynamic-booking-form.blade.php'));
        $bookingForm = file_get_contents(resource_path('views/components/booking-form.blade.php'));
        $pickupField = strpos($renderer, "@include('components.dynamic-form-field'");
        $dropoffField = strpos($renderer, 'id="{{ $prefix }}_dropoff_wrapper"');
        $fieldLoopEnd = strpos($renderer, '@endforeach', $pickupField);

        $this->assertNotFalse($pickupField);
        $this->assertGreaterThan($pickupField, $dropoffField);
        $this->assertLessThan($fieldLoopEnd, $dropoffField);
        $this->assertStringContainsString("\$useConfiguredLocationDefault = \$locationMode === 'predefined_or_custom'", $renderer);
        $sharedLocationHandler = substr(
            $bookingForm,
            strpos($bookingForm, 'function applySharedLocation()'),
            strpos($bookingForm, "form.addEventListener('pls-selection'", strpos($bookingForm, 'function applySharedLocation()'))
                - strpos($bookingForm, 'function applySharedLocation()')
        );
        $this->assertStringContainsString('dropoffInput.disabled = true', $sharedLocationHandler);
        $this->assertStringNotContainsString('dropoffInput.value =', $sharedLocationHandler);
    }

    private function configuredLocationRequest(array $input): BookingSearchRequest
    {
        $request = new class extends BookingSearchRequest {
            public function normalizeForValidation(): void
            {
                $this->prepareForValidation();
            }

            protected function resolveServiceFormConfig(string $serviceCode): array
            {
                return [[
                    'origin_location' => [
                        'type' => 'location',
                        'label' => 'Origin',
                        'required' => true,
                        'submit_as' => 'origin',
                        'location_mode' => 'predefined_or_custom',
                    ],
                ], true, false];
            }
        };
        $request->initialize($input);

        return $request;
    }
}
