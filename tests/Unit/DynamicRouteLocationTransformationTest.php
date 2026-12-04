<?php

namespace Tests\Unit;

use App\Http\Controllers\BookingController;
use App\Models\Service\ServiceType;
use Tests\TestCase;

class DynamicRouteLocationTransformationTest extends TestCase
{
    public function test_distinct_dropoff_mapping_is_not_overwritten_by_shared_route_option(): void
    {
        $params = $this->controller()->transform([
            'route_choice_type' => 'doorstep',
            'pickup_location' => 'Colombo Airport',
            'dropoff_location' => 'Galle Face',
        ]);

        $this->assertSame('Colombo Airport', $params['pickup_location']['address']);
        $this->assertSame('Galle Face', $params['dropoff_location']['address']);
    }

    private function controller(): object
    {
        return new class extends BookingController {
            public function __construct()
            {
            }

            public function transform(array $requestData): array
            {
                return $this->transformDynamicSearchParams(
                    $requestData,
                    new ServiceType(['code' => 'configured-service']),
                    [],
                    'configured-service'
                );
            }

            protected function resolveServiceFormConfiguration(ServiceType $serviceType): array
            {
                return [
                    'fields' => [
                        'route_choice' => [
                            'type' => 'location',
                            'label' => 'Pickup and drop-off location',
                            'submit_as' => 'route_choice',
                            'options' => [[
                                'value' => 'doorstep',
                                'action' => 'google_search',
                                'route_mode' => 'shared',
                            ]],
                        ],
                        'pickup_location' => [
                            'type' => 'location',
                            'label' => 'Pickup location',
                            'submit_as' => 'pickup_location',
                        ],
                        'dropoff_location' => [
                            'type' => 'location',
                            'label' => 'Drop-off location',
                            'submit_as' => 'dropoff_location',
                        ],
                    ],
                    'field_mappings' => [
                        'locations' => [
                            'pickup_location' => 'pickup_location',
                            'dropoff_location' => 'dropoff_location',
                        ],
                    ],
                    'uses_dropoff_time' => true,
                    'allow_return_trip' => false,
                ];
            }
        };
    }
}
