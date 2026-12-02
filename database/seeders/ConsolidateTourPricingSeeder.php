<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ConsolidateTourPricingSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $serviceId = DB::table('business_settings')->where('type', 'tour_service_type_id')->value('value');
            $service = $serviceId ? DB::table('service_types')->where('id', $serviceId)->first() : null;
            if (!$service || $service->code !== 'tours' || $service->pricing_basis !== 'vehicle_class') {
                throw new RuntimeException('The selected Tours service is missing or is not vehicle-class priced.');
            }

            $definitions = DB::table('vehicle_pricing_calculation_definitions')
                ->where('service_type_id', $serviceId)
                ->whereNull('deleted_at')
                ->whereIn('name', ['Tour transport price', 'Tour daily class price', 'Tour distance class price'])
                ->lockForUpdate()
                ->get();
            $canonical = $definitions->firstWhere('name', 'Tour transport price');
            $daily = $definitions->firstWhere('name', 'Tour daily class price');
            $distance = $definitions->firstWhere('name', 'Tour distance class price');

            if (!$canonical && (!$daily || !$distance
                || $daily->formula !== 'duration_days * slab_rate'
                || $distance->formula !== 'journey_distance * distance_rate')) {
                throw new RuntimeException('Expected Tour daily and whole-distance definitions were not found; no pricing data was changed.');
            }

            $canonicalId = $canonical->id ?? $daily->id;
            DB::table('vehicle_pricing_calculation_definitions')->where('id', $canonicalId)->update([
                'name' => 'Tour transport price',
                'description' => 'Daily class slab price plus the configured rate for kilometres above the included allowance.',
                'formula' => 'duration_days * slab_rate + extra_km * distance_rate',
                'variables' => json_encode([
                    ['name' => 'duration_days', 'type' => 'duration'],
                    ['name' => 'slab_rate', 'type' => 'slab_rate'],
                    ['name' => 'extra_km', 'type' => 'distance'],
                    ['name' => 'distance_rate', 'type' => 'common_rate'],
                ]),
                'conditions' => json_encode([]),
                'status' => 'active',
                'priority' => 20,
                'updated_at' => now(),
            ]);

            DB::table('vehicle_pricing_calculation_definitions')
                ->where('service_type_id', $serviceId)
                ->whereNull('deleted_at')
                ->whereIn('name', ['Tour daily class price', 'Tour distance class price'])
                ->where('id', '!=', $canonicalId)
                ->update(['status' => 'inactive', 'deleted_at' => now(), 'updated_at' => now()]);
        });
    }
}
