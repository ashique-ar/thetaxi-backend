<?php

namespace App\Services;

use App\Support\InstallationCacheKey;
use App\Models\Service\ServiceType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class HomepageVehicleSections
{
    public function __construct(
        private WebsiteSettingsService $settings,
        private VehicleService $vehicles,
    ) {}

    public function visible(): array
    {
        $configured = $this->settings->get('homepage_vehicle_sections', '[]');
        $configured = is_string($configured) ? json_decode($configured, true) : $configured;
        if (!is_array($configured)) {
            return [];
        }

        $configured = array_values(array_filter($configured, fn ($section) =>
            is_array($section) && !empty($section['enabled']) && !empty($section['service_type'])
        ));
        if (!$configured) {
            return [];
        }

        $services = ServiceType::publicContext()->active()
            ->where(fn ($query) => $query->where('is_internal', false)->orWhereNull('is_internal'))
            ->whereIn('code', array_column($configured, 'service_type'))
            ->get()->keyBy('code');
        $today = Carbon::today();
        $sections = [];

        foreach ($configured as $sectionIndex => $section) {
            $service = $services->get($section['service_type']);
            if (!$service) {
                continue;
            }

            $days = max(1, min(60, (int) ($section['duration_days'] ?? 1)));
            $sortOrder = in_array($section['sort_order'] ?? '', ['price_asc', 'price_desc', 'name_asc', 'name_desc'], true)
                ? $section['sort_order']
                : 'name_asc';
            $params = [
                'service_type' => $service->code,
                'duration_days' => $days,
                'package_id' => $section['package_id'] ?? null,
                'package_hours' => max(0, min(720, (int) ($section['package_hours'] ?? 0))) ?: null,
                'estimated_distance_km' => max(0, min(5000, (int) ($section['estimated_distance_km'] ?? 0))) ?: null,
                'from_date' => $today->toDateString(),
                'to_date' => $today->copy()->addDays($days)->toDateString(),
                'to_time' => '09:00',
                'limit' => max(1, min(24, (int) ($section['limit'] ?? 8))),
                'sort_order' => $sortOrder,
            ];
            $cacheKey = InstallationCacheKey::make('homepage_vehicles_' . sha1(json_encode($params)));
            $result = Cache::remember($cacheKey, now()->addMinutes(2), fn () => $this->vehicles->getFeaturedVehicles($params));
            $vehicles = array_values(array_filter($result['data'], fn ($vehicle) =>
                $service->is_inquiry || (float) data_get($vehicle, 'pricing_info.total_amount', 0) > 0
            ));
            if (in_array($sortOrder, ['price_asc', 'price_desc'], true)) {
                usort($vehicles, static function (array $left, array $right) use ($sortOrder): int {
                    $comparison = $sortOrder === 'price_desc'
                        ? (float) data_get($right, 'pricing_info.total_amount', 0) <=> (float) data_get($left, 'pricing_info.total_amount', 0)
                        : (float) data_get($left, 'pricing_info.total_amount', 0) <=> (float) data_get($right, 'pricing_info.total_amount', 0);

                    return $comparison !== 0
                        ? $comparison
                        : strnatcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
                });
            }
            $vehicles = array_slice($vehicles, 0, $params['limit']);
            if (!$vehicles) {
                continue;
            }

            $modeServiceTypes = [];
            $modeVehicles = [];
            if (in_array($service->code, ['self_drive', 'self_driven', 'with_driver', 'day_rental'], true)) {
                $rentalServices = ServiceType::publicContext()->active()
                    ->where(fn ($query) => $query->where('is_internal', false)->orWhereNull('is_internal'))
                    ->whereIn('code', ['self_drive', 'self_driven', 'with_driver', 'day_rental'])
                    ->orderBy('priority')->get();
                $isSelfDriveSection = ServiceType::isSelfDriveType($service->type)
                    || in_array($service->code, ['self_drive', 'self_driven'], true);
                $selfDriveService = $isSelfDriveSection
                    ? $service
                    : $rentalServices->first(fn ($candidate) => ServiceType::isSelfDriveType($candidate->type)
                        || in_array($candidate->code, ['self_drive', 'self_driven'], true));
                $chauffeurService = !$isSelfDriveSection && in_array($service->code, ['with_driver', 'day_rental'], true)
                    ? $service
                    : $rentalServices->first(fn ($candidate) => !ServiceType::isSelfDriveType($candidate->type)
                        && in_array($candidate->code, ['with_driver', 'day_rental'], true));

                if ($selfDriveService && $chauffeurService) {
                    $modeServiceTypes = [
                        'self' => $selfDriveService->code,
                        'driver' => $chauffeurService->code,
                    ];
                    foreach ($modeServiceTypes as $mode => $modeServiceCode) {
                        $modeParams = [...$params, 'service_type' => $modeServiceCode];
                        $modeCacheKey = InstallationCacheKey::make('homepage_vehicles_' . sha1(json_encode($modeParams)));
                        $modeResult = $modeServiceCode === $service->code
                            ? $result
                            : Cache::remember($modeCacheKey, now()->addMinutes(2), fn () => $this->vehicles->getFeaturedVehicles($modeParams));
                        $modeVehicles[$mode] = collect($modeResult['data'] ?? [])->keyBy('id');
                    }

                    foreach ($vehicles as &$vehicle) {
                        $vehicle['mode_pricing'] = [];
                        foreach ($modeVehicles as $mode => $vehiclesForMode) {
                            $modeVehicle = $vehiclesForMode->get($vehicle['id'] ?? null);
                            if ($modeVehicle) {
                                $vehicle['mode_pricing'][$mode] = data_get($modeVehicle, 'pricing_info.total_amount');
                            }
                        }
                    }
                    unset($vehicle);
                }
            }

            $sections[] = [
                'order_key' => 'vehicle:' . (trim((string) ($section['section_id'] ?? '')) ?: 'legacy-' . $sectionIndex),
                'title' => trim((string) ($section['title'] ?? '')) ?: $service->name,
                'eyebrow' => trim((string) ($section['eyebrow'] ?? '')),
                'description' => trim((string) ($section['description'] ?? '')),
                'service_type' => $service->code,
                'duration_days' => $days,
                'package_id' => $section['package_id'] ?? null,
                'mode_service_types' => $modeServiceTypes,
                'vehicles' => $vehicles,
            ];
        }

        return $sections;
    }
}
