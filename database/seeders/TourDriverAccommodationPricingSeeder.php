<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TourDriverAccommodationPricingSeeder extends Seeder
{
    private const RATE_CODE = 'driver_accommodation_rate';
    private const RATE = 3500;
    private const TRANSPORT_FORMULA = 'duration_days * slab_rate + extra_km * distance_rate';

    public function run(): void
    {
        DB::transaction(function (): void {
            $serviceId = DB::table('business_settings')->where('type', 'tour_service_type_id')->value('value');
            $service = $serviceId ? DB::table('service_types')->where('id', $serviceId)->first() : null;
            if (!$service || $service->code !== 'tours' || $service->pricing_basis !== 'vehicle_class') {
                throw new RuntimeException('The selected Tours service is missing or is not vehicle-class priced.');
            }

            $definition = DB::table('vehicle_pricing_calculation_definitions')
                ->where('service_type_id', $serviceId)
                ->where('name', 'Tour transport price')
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();
            if (!$definition || !in_array($definition->formula, [self::TRANSPORT_FORMULA, self::TRANSPORT_FORMULA.' + driver_accommodation_nights * driver_accommodation_rate'], true)) {
                throw new RuntimeException('Run the Tour pricing consolidation seeder before adding driver accommodation.');
            }

            $classes = DB::table('service_vehicle_class_settings')
                ->where('service_type_id', $serviceId)
                ->where('is_active', true)
                ->where('is_hidden', false)
                ->whereNull('deleted_at')
                ->pluck('vehicle_class_id');
            if ($classes->isEmpty()) {
                throw new RuntimeException('The Tours service has no active vehicle classes to price.');
            }

            $rateDefinition = DB::table('vehicle_pricing_common_rate_definitions')
                ->where('service_type_id', $serviceId)
                ->where('code', self::RATE_CODE)
                ->first();
            $rateId = $rateDefinition->id ?? (string) Str::uuid();
            $rateValues = [
                'name' => 'Driver accommodation per night',
                'code' => self::RATE_CODE,
                'service_type_id' => $serviceId,
                'vehicle_group_id' => null,
                'description' => 'Driver accommodation charge for each overnight stay during a multi-day tour.',
                'common_rate_type' => 'fixed_amount',
                'display_unit' => 'LKR/night',
                'is_mandatory' => true,
                'is_active' => true,
                'sort_order' => 2,
                'deleted_at' => null,
                'updated_at' => now(),
            ];
            if ($rateDefinition) {
                DB::table('vehicle_pricing_common_rate_definitions')->where('id', $rateId)->update($rateValues);
            } else {
                DB::table('vehicle_pricing_common_rate_definitions')->insert($rateValues + [
                    'id' => $rateId,
                    'created_at' => now(),
                ]);
            }

            foreach ($classes as $classId) {
                $rate = DB::table('vehicle_group_common_rate_pricing')
                    ->where('vehicle_class_id', $classId)
                    ->where('common_rate_definition_id', $rateId)
                    ->whereNull('owner_type')
                    ->whereNull('owner_id')
                    ->first();
                $values = [
                    'vehicle_group_id' => null,
                    'vehicle_class_id' => $classId,
                    'common_rate_definition_id' => $rateId,
                    'value' => self::RATE,
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => now(),
                ];
                if ($rate) {
                    DB::table('vehicle_group_common_rate_pricing')->where('id', $rate->id)->update($values);
                } else {
                    DB::table('vehicle_group_common_rate_pricing')->insert($values + [
                        'id' => (string) Str::uuid(),
                        'created_at' => now(),
                    ]);
                }
            }

            $variables = [
                ['name' => 'duration_days', 'type' => 'duration'],
                ['name' => 'slab_rate', 'type' => 'slab_rate'],
                ['name' => 'extra_km', 'type' => 'distance'],
                ['name' => 'distance_rate', 'type' => 'common_rate'],
                ['name' => 'driver_accommodation_nights', 'type' => 'number', 'description' => 'Tour nights requiring driver accommodation', 'default_value' => 0],
                ['name' => self::RATE_CODE, 'type' => 'common_rate', 'description' => 'Managed driver accommodation charge for each tour night'],
            ];
            DB::table('vehicle_pricing_calculation_definitions')->where('id', $definition->id)->update([
                'description' => 'Daily vehicle class price, extra distance and configured driver accommodation per night.',
                'formula' => self::TRANSPORT_FORMULA.' + driver_accommodation_nights * '.self::RATE_CODE,
                'variables' => json_encode($variables),
                'updated_at' => now(),
            ]);
        });
    }
}
