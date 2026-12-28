<?php

namespace Database\Seeders;

use App\Models\BookingFormTab;
use App\Models\Service\ServiceType;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Vehicle\VehiclePricing\VehicleGroupCommonRatePricing;
use App\Models\Vehicle\VehiclePricing\VehicleGroupPricing;
use App\Models\Vehicle\VehiclePricing\VehicleGroupServicePricingSetting;
use App\Models\Vehicle\VehiclePricing\VehiclePricingCalculationDefinition;
use App\Models\Vehicle\VehiclePricing\VehiclePricingCommonRateDefinition;
use App\Models\Vehicle\VehiclePricing\VehiclePricingSlabDefinition;
use App\Services\DynamicServiceConfigurationService;
use App\Support\InstallationCacheKey;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class HotelTransferLaunchSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $rideNow = ServiceType::query()
                ->where('code', 'ride_now')
                ->where('context', 'public')
                ->where('pricing_basis', 'vehicle_group')
                ->where('is_active', true)
                ->first();
            if (! $rideNow) {
                throw new RuntimeException('Hotel Transfers setup requires an active public vehicle-group Ride Now service before copying its pricing.');
            }

            $service = ServiceType::query()
                ->where('code', 'hotel_transfers')
                ->where('context', 'public')
                ->where('pricing_basis', 'vehicle_group')
                ->first();
            if (! $service) {
                $service = ServiceType::query()->create([
                    'code' => 'hotel_transfers',
                    'name' => 'Hotel Transfers',
                    'context' => 'public',
                    'type' => 'with_driver',
                    'slug' => 'hotel-transfers',
                    'pricing_mode' => 'dynamic',
                    'pricing_basis' => 'vehicle_group',
                    'description' => 'Plan one-way or return transfers between airports, hotels and other locations.',
                    'is_active' => true,
                    'is_internal' => false,
                    'is_inquiry' => false,
                    'allow_return_trip' => true,
                    'allow_multiple_pickup_locations' => true,
                    'allow_multiple_dropoff_locations' => true,
                ]);
            }

            if ($service->context !== 'public' || $service->pricing_basis !== 'vehicle_group') {
                throw new RuntimeException('The existing hotel_transfers service must remain public and use vehicle-group pricing.');
            }

            DB::table('business_settings')->insertOrIgnore([
                ['id' => (string) Str::uuid(), 'type' => 'hotel_transfers_enabled', 'value' => 'false', 'created_at' => now(), 'updated_at' => now()],
                ['id' => (string) Str::uuid(), 'type' => 'hotel_transfer_service_type_id', 'value' => (string) $service->id, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $configuredServiceId = DB::table('business_settings')->where('type', 'hotel_transfer_service_type_id')->value('value');
            if ($configuredServiceId && (string) $configuredServiceId !== (string) $service->id) {
                throw new RuntimeException('Hotel Transfer service assignment already points to another service. Resolve the business setting before seeding.');
            }

            BookingFormTab::query()->firstOrCreate(
                ['code' => 'hotel_transfers'],
                ['label' => 'Hotel Transfers', 'service_type_code' => $service->code, 'sort_order' => 80, 'enabled' => false, 'icon_type' => 'svg', 'icon_data' => '<path d="M3 21h18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M5 21V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 21v-4h6v4M9 9h1M14 9h1M9 13h1M14 13h1" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>'],
            );

            $slabMap = $this->copySlabs($rideNow, $service);
            $commonRateMap = $this->copyCommonRateDefinitions($rideNow, $service);
            $this->copyCalculationDefinitions($rideNow, $service);
            $groupsWithRates = $this->copyGroupRates($rideNow, $service, $slabMap, $commonRateMap);
            $this->seedGroupBookingSettings($service, $groupsWithRates);
        });

        app(DynamicServiceConfigurationService::class)->clearCache();
        Cache::forget('booking_form_tabs');
        Cache::forget('sitemap:'.sha1((string) config('app.url')));
        $serviceTypesVersionKey = InstallationCacheKey::make('ref.service-types.v');
        Cache::put($serviceTypesVersionKey, ((int) Cache::get($serviceTypesVersionKey, 0)) + 1, 86400);
    }

    /** @return array<string, string> */
    private function copySlabs(ServiceType $source, ServiceType $target): array
    {
        $sourceSlabs = VehiclePricingSlabDefinition::query()->where('service_type_id', $source->id)->get();
        foreach ($sourceSlabs as $sourceSlab) {
            $exists = VehiclePricingSlabDefinition::query()->where('service_type_id', $target->id)
                ->where('name', $sourceSlab->name)->where('min_days', $sourceSlab->min_days)
                ->where('max_days', $sourceSlab->max_days)->where('min_hours', $sourceSlab->min_hours)
                ->where('max_hours', $sourceSlab->max_hours)->where('type', $sourceSlab->type)->exists();
            if (! $exists) {
                $copy = $sourceSlab->replicate();
                $copy->id = (string) Str::uuid();
                $copy->service_type_id = $target->id;
                $copy->service_package_id = null;
                $copy->owner_type = null;
                $copy->owner_id = null;
                $copy->save();
            }
        }

        $targetSlabs = VehiclePricingSlabDefinition::query()->where('service_type_id', $target->id)->get();
        $map = [];
        foreach ($sourceSlabs as $sourceSlab) {
            $targetSlab = $targetSlabs->first(fn (VehiclePricingSlabDefinition $candidate): bool => $candidate->name === $sourceSlab->name
                && $candidate->min_days === $sourceSlab->min_days
                && $candidate->max_days === $sourceSlab->max_days
                && $candidate->min_hours === $sourceSlab->min_hours
                && $candidate->max_hours === $sourceSlab->max_hours
                && $candidate->type === $sourceSlab->type
            );
            if ($targetSlab) {
                $map[(string) $sourceSlab->id] = (string) $targetSlab->id;
            }
        }

        return $map;
    }

    /** @return array<string, string> */
    private function copyCommonRateDefinitions(ServiceType $source, ServiceType $target): array
    {
        $sourceDefinitions = VehiclePricingCommonRateDefinition::query()
            ->where('service_type_id', $source->id)->whereNull('owner_type')->whereNull('owner_id')->get();
        $targetDefinitions = VehiclePricingCommonRateDefinition::query()->where('service_type_id', $target->id)->get();
        foreach ($sourceDefinitions as $definition) {
            if ($targetDefinitions->contains(fn ($existing): bool => $existing->code === $definition->code)) {
                continue;
            }
            $copy = $definition->replicate();
            $copy->id = (string) Str::uuid();
            $copy->service_type_id = $target->id;
            $copy->owner_type = null;
            $copy->owner_id = null;
            $copy->save();
        }

        $targetDefinitions = VehiclePricingCommonRateDefinition::query()->where('service_type_id', $target->id)->get();
        $map = [];
        foreach ($sourceDefinitions as $definition) {
            $targetDefinition = $targetDefinitions->firstWhere('code', $definition->code);
            if ($targetDefinition) {
                $map[(string) $definition->id] = (string) $targetDefinition->id;
            }
        }

        return $map;
    }

    private function copyCalculationDefinitions(ServiceType $source, ServiceType $target): void
    {
        $targetDefinitions = VehiclePricingCalculationDefinition::query()->where('service_type_id', $target->id)->get();
        foreach (VehiclePricingCalculationDefinition::query()->where('service_type_id', $source->id)->get() as $definition) {
            if ($targetDefinitions->contains(fn ($existing): bool => $existing->name === $definition->name
                && $existing->formula === $definition->formula)) {
                continue;
            }
            $copy = $definition->replicate();
            $copy->id = (string) Str::uuid();
            $copy->service_type_id = $target->id;
            $copy->owner_type = null;
            $copy->owner_id = null;
            $copy->save();
        }
    }

    /** @param array<string, string> $slabMap @param array<string, string> $commonRateMap @return array<string, bool> */
    private function copyGroupRates(ServiceType $source, ServiceType $target, array $slabMap, array $commonRateMap): array
    {
        $sourceSlabIds = array_keys($slabMap);
        foreach (VehicleGroupPricing::query()->whereIn('slab_definition_id', $sourceSlabIds)->whereNull('owner_type')->whereNull('owner_id')->get() as $rate) {
            $targetSlabId = $slabMap[(string) $rate->slab_definition_id] ?? null;
            if (! $targetSlabId || VehicleGroupPricing::query()->where('slab_definition_id', $targetSlabId)->where('vehicle_group_id', $rate->vehicle_group_id)->whereNull('owner_type')->whereNull('owner_id')->exists()) {
                continue;
            }
            $copy = $rate->replicate();
            $copy->id = (string) Str::uuid();
            $copy->slab_definition_id = $targetSlabId;
            $copy->owner_type = null;
            $copy->owner_id = null;
            $copy->save();
        }

        foreach (VehicleGroupCommonRatePricing::query()->whereIn('common_rate_definition_id', array_keys($commonRateMap))->whereNull('owner_type')->whereNull('owner_id')->get() as $rate) {
            $targetDefinitionId = $commonRateMap[(string) $rate->common_rate_definition_id] ?? null;
            if (! $targetDefinitionId || VehicleGroupCommonRatePricing::query()->where('common_rate_definition_id', $targetDefinitionId)->where('vehicle_group_id', $rate->vehicle_group_id)->whereNull('owner_type')->whereNull('owner_id')->exists()) {
                continue;
            }
            $copy = $rate->replicate();
            $copy->id = (string) Str::uuid();
            $copy->common_rate_definition_id = $targetDefinitionId;
            $copy->owner_type = null;
            $copy->owner_id = null;
            $copy->save();
        }

        $pricedSlabIds = array_values(array_map('strval', array_values($slabMap)));
        $pricedGroups = VehicleGroupPricing::query()->whereIn('slab_definition_id', $pricedSlabIds)
            ->where('is_active', true)->whereNull('owner_type')->whereNull('owner_id')->pluck('vehicle_group_id');
        $pricedCommonRateIds = array_values(array_map('strval', array_values($commonRateMap)));
        $groupsWithCommonRates = VehicleGroupCommonRatePricing::query()
            ->whereIn('common_rate_definition_id', $pricedCommonRateIds)
            ->where('is_active', true)
            ->whereNull('owner_type')->whereNull('owner_id')
            ->pluck('vehicle_group_id');

        return $pricedGroups->merge($groupsWithCommonRates)
            ->unique()
            ->mapWithKeys(fn ($id): array => [(string) $id => true])->all();
    }

    /** @param array<string, bool> $groupsWithRates */
    private function seedGroupBookingSettings(ServiceType $service, array $groupsWithRates): void
    {
        foreach (VehicleGroup::query()->where('is_active', true)->get(['id']) as $group) {
            $attributes = ['vehicle_group_id' => $group->id, 'service_type_id' => $service->id];
            $setting = VehicleGroupServicePricingSetting::withTrashed()->firstOrNew($attributes);
            if (! $setting->exists) {
                $setting->fill([
                    'is_inquiry_only' => ! isset($groupsWithRates[(string) $group->id]),
                    'is_hidden' => false,
                ])->save();
            }
        }
    }
}
