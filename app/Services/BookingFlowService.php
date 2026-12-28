<?php

namespace App\Services;

use App\Enums\BookingLifecycleStatus;
use App\Mail\GeneralMail;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingActivity;
use App\Models\Booking\BookingAddon;
use App\Models\Booking\BookingApproval;
use App\Models\Booking\BookingChannel;
use App\Models\Booking\BookingHistoryEvent;
use App\Models\Booking\BookingItem;
use App\Models\Booking\BookingStatus;
use App\Models\Booking\BookingVariableCustomization;
use App\Models\Company;
use App\Models\Corporate\Corporate;
use App\Models\Corporate\CorporateEmployee;
use App\Models\Customer;
use App\Models\Driver\Driver;
use App\Models\DriverAssignment;
use App\Models\IntegrationWebhookEvent;
use App\Models\PhoneCall;
use App\Models\PromoCode;
use App\Models\PromoCodeUsage;
use App\Models\Service\ServicePackage;
use App\Models\Service\ServiceType;
use App\Models\User;
use App\Models\Vehicle\Vehicle;
use App\Models\Vehicle\VehicleAddon;
use App\Models\Vehicle\VehicleAssignment;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Vehicle\VehiclePricing\PriceAdjustment;
use App\Models\Vehicle\VehiclePricing\VehicleGroupCommonRatePricing;
use App\Models\Vehicle\VehiclePricing\VehicleGroupPricing;
use App\Models\Vehicle\VehiclePricing\VehicleGroupServicePricingSetting;
use App\Models\Vehicle\VehiclePricing\VehiclePricingCalculationDefinition;
use App\Models\Vehicle\VehiclePricing\VehiclePricingCommonRateDefinition;
use App\Models\Vehicle\VehiclePricing\VehiclePricingSlabDefinition;
use App\Models\Vehicle\VehiclePricing\VehicleUnavailabilityRule;
use App\Models\Website\WebsiteSetting;
use App\Notifications\BookingLifecycleNotification;
use App\Services\Driver\RouteService;
use App\Services\Pricing\PricingContextPolicyService;
use App\Support\InstallationCacheKey;
use App\Services\Pricing\PricingDefinitionOrchestrator;
use App\Services\Pricing\PricingHolidayCalendarService;
use App\Services\Sales\SalesPolicySettingsService;
use App\Services\Sms\SmsAutomationService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use App\Notifications\BookingApprovalRequested;
use App\Notifications\BookingApprovalCompleted;

class BookingFlowService
{
    private static ?bool $bookingListDriverAssignmentItemColumnExists = null;

    private const CANONICAL_SUBMIT_AS_ALIASES = [
        'from_date' => ['from_date', 'pickup_date', 'date'],
        'from_time' => ['from_time', 'pickup_time', 'time'],
        'to_date' => ['to_date', 'dropoff_date', 'return_date'],
        'to_time' => ['to_time', 'dropoff_time', 'return_time'],
        'pickup_location' => ['pickup_location', 'pickup', 'from', 'origin'],
        'dropoff_location' => ['dropoff_location', 'dropoff', 'to', 'destination'],
    ];

    /**
     * Request-scope cache for distance calculations to avoid repeated external calls
     * when the same route is priced across multiple vehicle groups.
     */
    private array $routeDistanceCache = [];

    private ?bool $includeGarageDistanceForPricing = null;
    private ?float $configuredDefaultMinimumKm = null;

    /** Reuse pricing metadata while ranking groups in one availability request. */
    private array $availabilityPricingDefinitionCache = [];

    /** Reuse the shared extra-distance rate definition across vehicle groups in one search. */
    private array $availabilityExtraKmDefinitionCache = [];

    /** Avoid emitting the same missing-rate warning once for every vehicle group. */
    private array $availabilityExtraKmWarningCache = [];

    protected CurrencyService $currencyService;

    protected PricingVariableService $pricingVariableService;

    protected AssignmentService $assignmentService;

    protected AvailabilityEnforcementService $availabilityEnforcement;

    protected MailDispatchService $mailDispatchService;

    protected SmsAutomationService $smsAutomationService;

    public function __construct(
        CurrencyService $currencyService,
        PricingVariableService $pricingVariableService,
        AssignmentService $assignmentService,
        AvailabilityEnforcementService $availabilityEnforcement,
        MailDispatchService $mailDispatchService,
        SmsAutomationService $smsAutomationService
    )
    {
        $this->currencyService = $currencyService;
        $this->pricingVariableService = $pricingVariableService;
        $this->assignmentService = $assignmentService;
        $this->availabilityEnforcement = $availabilityEnforcement;
        $this->mailDispatchService = $mailDispatchService;
        $this->smsAutomationService = $smsAutomationService;
    }

    /**
     * Normalize dynamic form payload keys into canonical calculation keys.
     */
    public function normalizeDynamicCalculationParams(array $params): array
    {
        foreach (['service_type', 'service_type_id'] as $serviceTypeKey) {
            if (is_array($params[$serviceTypeKey] ?? null)) {
                $params[$serviceTypeKey] = $params[$serviceTypeKey]['id']
                    ?? $params[$serviceTypeKey]['code']
                    ?? $params[$serviceTypeKey]['name']
                    ?? null;
            }
        }

        $context = $this->resolveDynamicFieldContext($params);
        $fieldMappings = $context['field_mappings'];
        $usesDropoffTime = $context['uses_dropoff_time'];
        $tripMode = $context['trip_mode'];

        // Multi-trip requests are canonical, while the dynamic form rules still inspect
        // the first trip through legacy top-level keys. Promote only missing values so
        // explicit top-level input remains authoritative and nullable placeholders are
        // not injected ahead of validation.
        $firstBookingItem = is_array($params['booking_items'] ?? null)
            ? ($params['booking_items'][0] ?? null)
            : null;
        if (is_array($firstBookingItem)) {
            foreach ([
                'service_type',
                'service_type_id',
                'vehicle_group_id',
                'from_date',
                'from_time',
                'to_date',
                'to_time',
                'pickup_location',
                'dropoff_location',
            ] as $canonicalKey) {
                if (
                    !$this->hasFilledValue($params[$canonicalKey] ?? null)
                    && $this->hasFilledValue($firstBookingItem[$canonicalKey] ?? null)
                ) {
                    $params[$canonicalKey] = $firstBookingItem[$canonicalKey];
                }
            }
        }

        if (empty($params['service_type']) && !empty($context['service_type'])) {
            $params['service_type'] = (string) ($context['service_type']->id ?? '');
        }
        if (empty($params['service_type_id']) && !empty($context['service_type'])) {
            $params['service_type_id'] = (string) ($context['service_type']->id ?? '');
        }

        $fromDate = $this->resolveMappedValue(
            $params,
            'from_date',
            data_get($fieldMappings, 'dates.from_date'),
            ['pickup_date', 'date', 'from_date']
        );
        if ($this->hasFilledValue($fromDate)) {
            $params['from_date'] = $fromDate;
        }

        $fromTime = $this->resolveMappedValue(
            $params,
            'from_time',
            data_get($fieldMappings, 'dates.from_time'),
            ['pickup_time', 'time', 'from_time'],
            '00:00'
        );
        if ($this->hasFilledValue($fromTime)) {
            $params['from_time'] = $fromTime;
        }

        if ($usesDropoffTime) {
            $toDate = $this->resolveMappedValue(
                $params,
                'to_date',
                data_get($fieldMappings, 'dates.to_date'),
                ['dropoff_date', 'return_date', 'to_date']
            );
            $toTime = $this->resolveMappedValue(
                $params,
                'to_time',
                data_get($fieldMappings, 'dates.to_time'),
                ['dropoff_time', 'return_time', 'to_time']
            );

            // Match frontend behavior: if dropoff fields are absent in config, mirror pickup values.
            $params['to_date'] = $this->hasFilledValue($toDate) ? $toDate : ($params['from_date'] ?? null);
            $params['to_time'] = $this->hasFilledValue($toTime) ? $toTime : ($params['from_time'] ?? null);
        } else {
            $params['to_date'] = $params['from_date'] ?? ($params['to_date'] ?? null);
            $params['to_time'] = $params['from_time'] ?? ($params['to_time'] ?? null);
        }

        $pickupLocation = $this->resolveMappedLocationValue(
            $params,
            'pickup_location',
            data_get($fieldMappings, 'locations.pickup_location'),
            ['pickup', 'from']
        );
        if ($pickupLocation !== null) {
            $params['pickup_location'] = $pickupLocation;
        }

        $dropoffLocation = $this->resolveMappedLocationValue(
            $params,
            'dropoff_location',
            data_get($fieldMappings, 'locations.dropoff_location'),
            ['dropoff', 'to']
        );
        if ($dropoffLocation !== null) {
            $params['dropoff_location'] = $dropoffLocation;
        } elseif ($tripMode === 'open_package') {
            unset($params['dropoff_location']);
        }

        if (isset($params['additional_pickup_locations']) && is_string($params['additional_pickup_locations'])) {
            $params['additional_pickup_locations'] = json_decode($params['additional_pickup_locations'], true) ?? [];
        }
        if (isset($params['additional_dropoff_locations']) && is_string($params['additional_dropoff_locations'])) {
            $params['additional_dropoff_locations'] = json_decode($params['additional_dropoff_locations'], true) ?? [];
        }
        if (isset($params['ordered_additional_stops']) && is_string($params['ordered_additional_stops'])) {
            $params['ordered_additional_stops'] = json_decode($params['ordered_additional_stops'], true) ?? [];
        }
        if (isset($params['vehicle_group_filter']) && is_string($params['vehicle_group_filter'])) {
            $params['vehicle_group_filter'] = json_decode($params['vehicle_group_filter'], true) ?? null;
        }
        $params = $this->sanitizeCanonicalLocationParam($params, 'pickup_location');
        $params = $this->sanitizeCanonicalLocationParam($params, 'dropoff_location');

        return $params;
    }

    private function normalizeTaxiMeterBookingItems(array $params): array
    {
        if (is_array($params['booking_items'] ?? null)) {
            foreach ($params['booking_items'] as $index => $item) {
                if (is_array($item)) {
                    $params['booking_items'][$index] = $this->normalizeTaxiMeterItem($item);
                }
            }
            return $params;
        }

        $serviceTypeId = $params['service_type_id'] ?? $params['service_type'] ?? null;
        $serviceType = $serviceTypeId ? ServiceType::find($serviceTypeId) : null;
        if ($serviceType?->code !== 'taxi_meter') {
            return $params;
        }

        $item = $this->normalizeTaxiMeterItem([
            'service_type_id' => $serviceTypeId,
            'metadata' => is_array($params['metadata'] ?? null) ? $params['metadata'] : [],
        ] + $params);
        $params['metadata'] = $item['metadata'];
        foreach (['meter_package_kind', 'meter_included_km', 'meter_included_hours', 'meter_fixed_price', 'meter_extra_per_km', 'meter_extra_per_hour'] as $key) {
            $params[$key] = $item['metadata'][$key];
        }
        return $params;
    }

    private function normalizeTaxiMeterItem(array $item): array
    {
        $serviceTypeId = $item['service_type_id'] ?? $item['service_type'] ?? null;
        $serviceType = $serviceTypeId ? ServiceType::find($serviceTypeId) : null;
        if ($serviceType?->code !== 'taxi_meter') {
            return $item;
        }

        $metadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
        $package = is_array($metadata['taxi_meter_package'] ?? null) ? $metadata['taxi_meter_package'] : [];
        $package = app(TaxiMeterPricingService::class)->normalize([
            'meter_package_kind' => $package['package_kind'] ?? $metadata['meter_package_kind'] ?? $item['meter_package_kind'] ?? null,
            'meter_included_km' => $package['included_km'] ?? $metadata['meter_included_km'] ?? $item['meter_included_km'] ?? null,
            'meter_included_hours' => $package['included_hours'] ?? $metadata['meter_included_hours'] ?? $item['meter_included_hours'] ?? null,
            'meter_fixed_price' => $package['fixed_price'] ?? $metadata['meter_fixed_price'] ?? $item['meter_fixed_price'] ?? null,
            'meter_extra_per_km' => $package['extra_per_km'] ?? $metadata['meter_extra_per_km'] ?? $item['meter_extra_per_km'] ?? null,
            'meter_extra_per_hour' => $package['extra_per_hour'] ?? $metadata['meter_extra_per_hour'] ?? $item['meter_extra_per_hour'] ?? null,
        ]);
        $metadata = array_merge($metadata, [
            'trip_mode' => 'open_package',
            'taxi_meter_package' => $package,
            'meter_package_kind' => $package['package_kind'],
            'meter_included_km' => $package['included_km'],
            'meter_included_hours' => $package['included_hours'],
            'meter_fixed_price' => $package['fixed_price'],
            'meter_extra_per_km' => $package['extra_per_km'],
            'meter_extra_per_hour' => $package['extra_per_hour'],
        ]);

        $item['metadata'] = $metadata;
        return $item;
    }

    public function normalizeCorporateEmployeeReferences(array $params): array
    {
        $employeeId = $params['employee_id'] ?? null;
        $corporateEmployeeId = $params['corporate_employee_id'] ?? null;

        // General corporate bookings may select the passenger on the trip card
        // without setting a booking-level employee. The bookings table still
        // requires a customer, so promote the primary pickup employee before
        // resolving the corresponding user/customer record.
        if (
            (!is_string($employeeId) || trim($employeeId) === '')
            && (!is_string($corporateEmployeeId) || trim($corporateEmployeeId) === '')
        ) {
            foreach (($params['booking_items'] ?? []) as $item) {
                $primaryEmployeeId = data_get($item, 'metadata.primary_pickup_contact.employee_id');
                if (is_string($primaryEmployeeId) && trim($primaryEmployeeId) !== '') {
                    $corporateEmployeeId = trim($primaryEmployeeId);
                    $employeeId = $corporateEmployeeId;
                    break;
                }
            }
        }

        if ((!is_string($employeeId) || trim($employeeId) === '') && is_string($corporateEmployeeId) && trim($corporateEmployeeId) !== '') {
            $employeeId = $corporateEmployeeId;
        }

        if (is_string($corporateEmployeeId) && trim($corporateEmployeeId) !== '') {
            $employeeQuery = CorporateEmployee::query()
                ->whereHas('user')
                ->when(
                    !empty($params['corporate_account_id'] ?? $params['corporate_id'] ?? null),
                    fn ($query) => $query->where(
                        'corporate_id',
                        $params['corporate_account_id'] ?? $params['corporate_id']
                    )
                );
            $employee = (clone $employeeQuery)
                ->whereKey(trim($corporateEmployeeId))
                ->first();
            $employee ??= $employeeQuery->where('user_id', trim($corporateEmployeeId))->first();

            if (!$employee) {
                throw ValidationException::withMessages([
                    'corporate_employee_id' => 'The selected employee does not belong to this Corporate account.',
                ]);
            }

            $params['corporate_employee_id'] = (string) $employee->id;
            $params['employee_id'] = (string) $employee->user_id;

            return $params;
        }

        if (!is_string($employeeId) || trim($employeeId) === '') {
            return $params;
        }

        if (User::whereKey($employeeId)->exists()) {
            return $params;
        }

        $employee = CorporateEmployee::query()
            ->whereKey($employeeId)
            ->when(
                !empty($params['corporate_account_id'] ?? $params['corporate_id'] ?? null),
                fn($query) => $query->where(
                    'corporate_id',
                    $params['corporate_account_id'] ?? $params['corporate_id']
                )
            )
            ->whereHas('user')
            ->first();

        if ($employee) {
            $params['corporate_employee_id'] = (string) $employee->id;
            $params['employee_id'] = (string) $employee->user_id;
        }

        return $params;
    }

    public function isValidBookingEmployeeId(?string $employeeId): bool
    {
        if (!is_string($employeeId) || trim($employeeId) === '') {
            return true;
        }

        return User::whereKey($employeeId)->exists()
            || CorporateEmployee::query()
                ->whereKey($employeeId)
                ->whereHas('user')
                ->exists();
    }

    /**
     * Resolve validation requirements from service form configuration.
     */
    public function getDynamicCalculationRequirements(array $params): array
    {
        $context = $this->resolveDynamicFieldContext($params);

        return [
            'uses_dropoff_time' => $context['uses_dropoff_time'],
            'pickup_location_required' => $context['pickup_location_required'],
            'dropoff_location_required' => $context['dropoff_location_required'],
            'trip_mode' => $context['trip_mode'],
            'disable_route_preview' => $context['disable_route_preview'],
            'disable_distance_estimate' => $context['disable_distance_estimate'],
        ];
    }

    /**
     * Resolve service type config context for dynamic field canonicalization.
     */
    private function resolveDynamicFieldContext(array $params): array
    {
        $serviceType = $this->resolveServiceTypeFromParams($params);
        $usesDropoffTime = (bool) ($serviceType?->uses_dropoff_time ?? true);

        $storedConfig = is_array($serviceType?->form_config) ? $serviceType->form_config : [];
        $tripMode = $this->resolveTripModeFromServiceConfig($storedConfig);
        $disableRoutePreview = (bool) ($storedConfig['disable_route_preview'] ?? $storedConfig['route_preview_disabled'] ?? false);
        $disableDistanceEstimate = (bool) ($storedConfig['disable_distance_estimate'] ?? $storedConfig['distance_estimate_disabled'] ?? false);
        $fieldMappings = [];
        if (isset($storedConfig['field_mappings']) && is_array($storedConfig['field_mappings'])) {
            $fieldMappings = $storedConfig['field_mappings'];
        } elseif (isset($storedConfig['fields']['field_mappings']) && is_array($storedConfig['fields']['field_mappings'])) {
            $fieldMappings = $storedConfig['fields']['field_mappings'];
        }

        $fieldsCandidate = $storedConfig['fields'] ?? $storedConfig;
        if (isset($fieldsCandidate['field_mappings'])) {
            unset($fieldsCandidate['field_mappings']);
        }

        $defaultFields = $serviceType
            ? DefaultFormConfigService::getDefaults((string) $serviceType->code)
            : [];

        if (empty($fieldsCandidate) && !empty($defaultFields)) {
            $fieldsCandidate = $defaultFields;
        }

        $fields = array_filter($fieldsCandidate, function ($fieldConfig) {
            return is_array($fieldConfig)
                && isset($fieldConfig['type'])
                && isset($fieldConfig['label']);
        });

        $derivedFieldMappings = $this->deriveFieldMappingsFromFields($fields);
        $defaultMappings = $serviceType
            ? $this->getDefaultFieldMappingsForServiceType($serviceType)
            : [];
        $fieldMappings = $this->resolveFieldMappingsForContext(
            $fields,
            $fieldMappings,
            $derivedFieldMappings,
            $defaultMappings
        );

        $hasConfiguredFields = !empty($fields);
        $pickupRequired = $this->resolveLocationFieldRequired(
            $fields,
            $fieldMappings,
            'pickup_location',
            $hasConfiguredFields ? true : true
        );
        $dropoffRequired = $this->resolveLocationFieldRequired(
            $fields,
            $fieldMappings,
            'dropoff_location',
            $hasConfiguredFields ? false : true
        );

        if ($tripMode === null) {
            $packageRequired = (bool) ($fields['package_id']['required'] ?? $fields['service_package_id']['required'] ?? false);
            $tripMode = ($pickupRequired && !$dropoffRequired && $packageRequired) ? 'open_package' : 'fixed_route';
        }

        if ($tripMode === 'open_package') {
            $dropoffRequired = false;
            $disableRoutePreview = true;
            $disableDistanceEstimate = true;
        }

        return [
            'service_type' => $serviceType,
            'uses_dropoff_time' => $usesDropoffTime,
            'field_mappings' => $fieldMappings,
            'fields' => $fields,
            'pickup_location_required' => $pickupRequired,
            'dropoff_location_required' => $dropoffRequired,
            'trip_mode' => $tripMode,
            'disable_route_preview' => $disableRoutePreview,
            'disable_distance_estimate' => $disableDistanceEstimate,
        ];
    }

    private function resolveTripModeFromServiceConfig(array $storedConfig): ?string
    {
        $mode = $storedConfig['trip_mode']
            ?? $storedConfig['booking_mode']
            ?? $storedConfig['service_mode']
            ?? null;

        if (!is_string($mode)) {
            return null;
        }

        $mode = trim($mode);

        return $mode !== '' ? $mode : null;
    }

    private function resolveFieldMappingsForContext(
        array $fields,
        array $storedMappings,
        array $derivedMappings,
        array $defaultMappings
    ): array
    {
        $hasConfiguredFields = !empty($fields);
        $mappingShape = [
            'dates' => ['from_date', 'from_time', 'to_date', 'to_time'],
            'locations' => ['pickup_location', 'dropoff_location'],
        ];
        $resolved = [
            'dates' => [],
            'locations' => [],
        ];

        foreach ($mappingShape as $group => $keys) {
            foreach ($keys as $canonicalKey) {
                $fieldName = $this->resolveMappedFieldNameForContext(
                    $fields,
                    data_get($storedMappings, "{$group}.{$canonicalKey}"),
                    data_get($derivedMappings, "{$group}.{$canonicalKey}"),
                    $hasConfiguredFields ? null : data_get($defaultMappings, "{$group}.{$canonicalKey}")
                );

                if ($fieldName !== null) {
                    $resolved[$group][$canonicalKey] = $fieldName;
                }
            }
        }

        return $resolved;
    }

    private function resolveMappedFieldNameForContext(
        array $fields,
        $preferred,
        $derived,
        $fallback
    ): ?string
    {
        foreach ([$preferred, $derived, $fallback] as $candidate) {
            $normalized = $this->normalizeCanonicalMappingValue($candidate);
            if ($normalized === null) {
                continue;
            }

            if (empty($fields) || array_key_exists($normalized, $fields)) {
                return $normalized;
            }
        }

        return null;
    }

    private function deriveFieldMappingsFromFields(array $fields): array
    {
        $derived = [
            'dates' => [],
            'locations' => [],
        ];
        $mappingShape = [
            'dates' => ['from_date', 'from_time', 'to_date', 'to_time'],
            'locations' => ['pickup_location', 'dropoff_location'],
        ];

        foreach ($mappingShape as $group => $keys) {
            foreach ($keys as $canonicalKey) {
                $fieldName = $this->findCanonicalFieldInConfig($fields, $canonicalKey);
                if ($fieldName !== null) {
                    $derived[$group][$canonicalKey] = $fieldName;
                }
            }
        }

        return $derived;
    }

    private function findCanonicalFieldInConfig(array $fields, string $canonicalKey): ?string
    {
        $aliases = self::CANONICAL_SUBMIT_AS_ALIASES[$canonicalKey] ?? [$canonicalKey];
        $normalizedAliases = array_map(
            fn($value) => strtolower(trim((string) $value)),
            $aliases
        );
        $expectedTypes = $this->getExpectedFieldTypesForCanonicalKey($canonicalKey);

        foreach ($fields as $fieldName => $fieldConfig) {
            if (!$this->isFieldTypeCompatibleForCanonical($fieldConfig, $expectedTypes)) {
                continue;
            }

            $submitAs = strtolower((string) ($this->normalizeCanonicalMappingValue($fieldConfig['submit_as'] ?? null) ?? ''));
            if ($submitAs === strtolower($canonicalKey)) {
                return $fieldName;
            }
        }

        foreach ($fields as $fieldName => $fieldConfig) {
            if (!$this->isFieldTypeCompatibleForCanonical($fieldConfig, $expectedTypes)) {
                continue;
            }

            $submitAs = strtolower((string) ($this->normalizeCanonicalMappingValue($fieldConfig['submit_as'] ?? null) ?? ''));
            if ($submitAs !== '' && in_array($submitAs, $normalizedAliases, true)) {
                return $fieldName;
            }
        }

        foreach ($fields as $fieldName => $fieldConfig) {
            if (!$this->isFieldTypeCompatibleForCanonical($fieldConfig, $expectedTypes)) {
                continue;
            }

            if (in_array(strtolower($fieldName), $normalizedAliases, true)) {
                return $fieldName;
            }
        }

        return null;
    }

    private function normalizeCanonicalMappingValue($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function getExpectedFieldTypesForCanonicalKey(string $canonicalKey): array
    {
        if (in_array($canonicalKey, ['from_date', 'to_date'], true)) {
            return ['date', 'datetime'];
        }
        if (in_array($canonicalKey, ['from_time', 'to_time'], true)) {
            return ['time', 'datetime'];
        }
        if (in_array($canonicalKey, ['pickup_location', 'dropoff_location'], true)) {
            return ['location'];
        }

        return [];
    }

    private function isFieldTypeCompatibleForCanonical($fieldConfig, array $expectedTypes): bool
    {
        if (empty($expectedTypes)) {
            return true;
        }
        if (!is_array($fieldConfig)) {
            return false;
        }

        $fieldType = strtolower((string) ($fieldConfig['type'] ?? ''));

        return in_array($fieldType, $expectedTypes, true);
    }

    private function resolveServiceTypeFromParams(array $params, bool $includeInactive = false): ?ServiceType
    {
        $candidate = $params['service_type_id'] ?? $params['service_type'] ?? null;
        if (is_array($candidate)) {
            $candidate = $candidate['id'] ?? $candidate['code'] ?? $candidate['name'] ?? null;
        }
        if (!$this->hasFilledValue($candidate)) {
            return null;
        }

        $query = ServiceType::query();
        if ($includeInactive) {
            $query->withInactive()->withTrashed();
        }
        $find = fn($query) => $query->where(function ($query) use ($candidate) {
            if (is_string($candidate) && Str::isUuid($candidate)) {
                $query->where('id', $candidate)->orWhere('code', $candidate);
            } else {
                $query->where('code', $candidate);
            }

            $query
                ->orWhere('name', $candidate)
                ->orWhere('slug', $candidate);
        });
        if ($this->shouldUsePublicServiceContext($params)) {
            $serviceType = $find((clone $query)->publicContext())->first();
        } else {
            $serviceType = $find($query)->first();
        }

        return $serviceType;
    }

    private function getDefaultFieldMappingsForServiceType(ServiceType $serviceType): array
    {
        if ($serviceType->code === 'airport_transfers') {
            return [
                'dates' => [
                    'from_date' => 'date',
                    'from_time' => 'time',
                    'to_date' => 'date',
                    'to_time' => 'time',
                ],
                'locations' => [
                    'pickup_location' => 'pickup_location',
                    'dropoff_location' => 'dropoff_location',
                ],
            ];
        }

        return [
            'dates' => [
                'from_date' => 'pickup_date',
                'from_time' => 'pickup_time',
                'to_date' => 'dropoff_date',
                'to_time' => 'dropoff_time',
            ],
            'locations' => [
                'pickup_location' => 'pickup_location',
                'dropoff_location' => 'dropoff_location',
            ],
        ];
    }

    private function resolveMappedValue(
        array $params,
        string $canonicalKey,
        ?string $mappedKey,
        array $fallbackKeys = [],
        $default = null
    )
    {
        $keys = array_values(array_filter(array_unique(array_merge(
            [$canonicalKey],
            $mappedKey ? [$mappedKey] : [],
            $fallbackKeys
        ))));

        foreach ($keys as $key) {
            if (array_key_exists($key, $params) && $this->hasFilledValue($params[$key])) {
                return $params[$key];
            }
        }

        return $default;
    }

    private function resolveMappedLocationValue(
        array $params,
        string $canonicalKey,
        ?string $mappedKey,
        array $fallbackPrefixes = []
    ): ?array
    {
        $keys = array_values(array_filter(array_unique(array_merge(
            [$canonicalKey],
            $mappedKey ? [$mappedKey] : [],
            $fallbackPrefixes
        ))));

        foreach ($keys as $key) {
            if (!array_key_exists($key, $params)) {
                continue;
            }

            $raw = $params[$key];
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $raw = $decoded;
                } elseif ($this->hasFilledValue($raw)) {
                    $raw = ['address' => $raw];
                }
            }

            if (is_array($raw)) {
                $normalized = $this->normalizeLocationInput($raw);
                if ($this->isLocationPayloadUsable($normalized)) {
                    return $normalized;
                }
            }
        }

        foreach ($keys as $prefix) {
            $flatLocation = $this->extractFlatLocationByPrefix($params, $prefix);
            if ($flatLocation !== null) {
                return $flatLocation;
            }
        }

        return null;
    }

    private function extractFlatLocationByPrefix(array $params, string $prefix): ?array
    {
        $address = $params[$prefix . '_address'] ?? null;
        $latitude = $params[$prefix . '_latitude'] ?? null;
        $longitude = $params[$prefix . '_longitude'] ?? null;

        if (!$this->hasFilledValue($address) && !$this->hasFilledValue($latitude) && !$this->hasFilledValue($longitude)) {
            return null;
        }

        return $this->normalizeLocationInput([
            'address' => $address ?? '',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'city' => $params[$prefix . '_city'] ?? '',
            'country' => $params[$prefix . '_country'] ?? '',
            'place_id' => $params[$prefix . '_place_id'] ?? ($params[$prefix . '_placeId'] ?? ''),
        ]);
    }

    private function resolveLocationFieldRequired(
        array $fields,
        array $fieldMappings,
        string $canonicalKey,
        bool $defaultWhenMissing
    ): bool
    {
        if (empty($fields)) {
            return $defaultWhenMissing;
        }

        $mappedFieldName = data_get($fieldMappings, 'locations.' . $canonicalKey);
        if (is_string($mappedFieldName) && isset($fields[$mappedFieldName])) {
            return (bool) ($fields[$mappedFieldName]['required'] ?? false);
        }

        if (isset($fields[$canonicalKey])) {
            return (bool) ($fields[$canonicalKey]['required'] ?? false);
        }

        return $defaultWhenMissing;
    }

    private function isLocationPayloadUsable(array $location): bool
    {
        $hasAddress = !empty(trim((string) ($location['address'] ?? '')));
        $hasCoordinates = isset($location['latitude'], $location['longitude'])
            && $location['latitude'] !== ''
            && $location['longitude'] !== '';

        return $hasAddress || $hasCoordinates;
    }

    private function hasFilledValue($value): bool
    {
        if (is_array($value)) {
            return !empty($value);
        }

        return $value !== null && $value !== '';
    }

    private function sanitizeCanonicalLocationParam(array $params, string $key): array
    {
        if (!array_key_exists($key, $params)) {
            return $params;
        }

        $raw = $params[$key];

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (!is_array($raw)) {
            unset($params[$key]);

            return $params;
        }

        $normalized = $this->normalizeLocationInput($raw);

        if ($this->isLocationPayloadUsable($normalized)) {
            $params[$key] = $normalized;

            return $params;
        }

        unset($params[$key]);

        return $params;
    }

    public function buildVehicleSearchQuery(
        Carbon $fromDate,
        Carbon $toDate,
        ?string $excludeBookingId = null,
        bool $isPublic = false
    )
    {

        $query = $isPublic
            ? VehicleGroup::query()
            : VehicleGroup::withInactive();

        if ($isPublic) {
            // Retain active fleet groups even when every vehicle conflicts for the
            // requested dates. The shared result contract will make the group
            // bookable or quotation-only according to the Website setting.
            $activeVehicleConstraint = fn($query) => $query->where('is_active', true);
            $query->with([
                'grade',
                'make',
                'model',
                'transmission',
                'fuelType',
                'category',
                'class',
                'vehicles' => fn($vehicles) => $activeVehicleConstraint($vehicles)->with([
                    'assignments.booking',
                ]),
            ])->whereHas('vehicles', $activeVehicleConstraint);
        } else {
            $query->with([
                'grade',
                'make',
                'model',
                'transmission',
                'fuelType',
                'category',
                'class',
            ]);
        }

        return $query;
    }

    public function getAvailableVehicleGroups(array $params, bool $isPublic = false): array
    {
        $availabilityRequestStartedAt = microtime(true);
        $availabilityDbConnection = DB::connection();
        $availabilityDbQueryDurationAtStart = $availabilityDbConnection->totalQueryDuration();
        $pricingCallCount = 0;
        $pricingCacheHitCount = 0;
        $pricingCacheFailureLogged = false;
        $pricingCalculationDurationMs = 0.0;

        // Reset request-local pricing metadata caches for long-lived workers.
        $this->availabilityPricingDefinitionCache = [];
        $this->availabilityExtraKmDefinitionCache = [];
        $this->availabilityExtraKmWarningCache = [];

        $params = $this->sanitizeCanonicalLocationParam($params, 'pickup_location');
        $params = $this->sanitizeCanonicalLocationParam($params, 'dropoff_location');
        $serviceType = $params['service_type'];
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = isset($params['to_date']) ? Carbon::parse($params['to_date']) : $fromDate;
        $fromTime = $params['from_time'];
        $toTime = isset($params['to_time']) ? Carbon::parse($params['to_time']) : null;
        $pickupLocation = $params['pickup_location'] ?? null;
        $dropoffLocation = $params['dropoff_location'] ?? null;
        $additionalPickupLocations = $this->extractAdditionalLocationsFromParams($params, 'pickup');
        $additionalDropoffLocations = $this->extractAdditionalLocationsFromParams($params, 'dropoff');
        $orderedAdditionalStops = $this->extractOrderedAdditionalStopsFromParams($params);
        $customerId = $params['customer_id'] ?? null;
        $excludeBookingId = $params['exclude_booking_id'] ?? null; // For edit mode
        $availabilityEnforced = $this->publicWebsiteAvailabilityEnforced();
        $bypassPublicAvailability = $isPublic && !$availabilityEnforced;

        // New filtering and pagination parameters
        $search = trim((string) (
            $params['vehicle_group_filter']['search']
            ?? $params['search']
            ?? ''
        ));

        $categoryId = $params['vehicle_group_filter']['category_id'] ?? ($params['vehicle_group_filter']['category_filter'] ?? null);
        $makeId = $params['vehicle_group_filter']['make_id'] ?? null;
        $modelId = $params['vehicle_group_filter']['model_id'] ?? null;
        $classId = $params['vehicle_group_filter']['class_id'] ?? null;
        $fuelTypeId = $params['vehicle_group_filter']['fuel_type_id'] ?? null;
        $transmissionId = $params['vehicle_group_filter']['transmission_id'] ?? null;
        $gradeId = $params['vehicle_group_filter']['grade_id'] ?? null;

        $page = (int) ($params['page'] ?? 1);
        $perPage = (int) ($params['per_page'] ?? 20);
        $sortBy = $params['sort_by'] ?? 'price_low';
        $sortBy = in_array($sortBy, ['price_low', 'price_high', 'name_asc', 'name_desc'], true)
            ? $sortBy
            : 'price_low';
        $deferAvailabilityForCards = filter_var($params['defer_availability'] ?? false, FILTER_VALIDATE_BOOL);
        $deferPricingForCards = filter_var($params['defer_pricing'] ?? false, FILTER_VALIDATE_BOOL);
        $includeDistanceDetails = filter_var($params['include_distance_details'] ?? false, FILTER_VALIDATE_BOOL);
        if ($deferPricingForCards) {
            $sortBy = 'name_asc';
        }
        $forceRefresh = filter_var($params['force_refresh'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $baseQuery = $this->buildVehicleSearchQuery($fromDate, $toDate, $excludeBookingId, $isPublic);

        // Apply search filter
        if ($search !== '') {
            $searchPattern = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $baseQuery->where(function ($q) use ($searchPattern) {
                $q->whereRaw('LOWER(name) LIKE ?', [$searchPattern])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$searchPattern])
                    ->orWhereHas('make', fn($qq) => $qq->whereRaw('LOWER(name) LIKE ?', [$searchPattern]))
                    ->orWhereHas('model', fn($qq) => $qq->whereRaw('LOWER(name) LIKE ?', [$searchPattern]))
                    ->orWhereHas('category', fn($qq) => $qq->whereRaw('LOWER(name) LIKE ?', [$searchPattern]))
                    ->orWhereHas('grade', fn($qq) => $qq->whereRaw('LOWER(name) LIKE ?', [$searchPattern]))
                    ->orWhereHas('class', fn($qq) => $qq->whereRaw('LOWER(name) LIKE ?', [$searchPattern]));
            });
        }

        // ----- Exact ID filters (all optional) -----
        if (!empty($categoryId)) {
            $baseQuery->where('category_id', $categoryId);
        }
        if (!empty($makeId)) {
            $baseQuery->where('make_id', $makeId);
        }
        if (!empty($modelId)) {
            $baseQuery->where('model_id', $modelId);
        }
        if (!empty($classId)) {
            $baseQuery->where('class_id', $classId);
        }
        if (!empty($fuelTypeId)) {
            $baseQuery->where('fuel_type_id', $fuelTypeId);
        }
        if (!empty($transmissionId)) {
            $baseQuery->where('transmission_id', $transmissionId);
        }
        if (!empty($gradeId)) {
            $baseQuery->where('grade_id', $gradeId);
        }
        if (!empty($params['vehicle_group_id'])) {
            $baseQuery->where('id', $params['vehicle_group_id']);
        }
        if (array_key_exists('eligible_vehicle_group_ids', $params)) {
            $eligibleGroupIds = array_values(array_filter($params['eligible_vehicle_group_ids'], 'is_string'));
            $eligibleGroupIds
                ? $baseQuery->whereIn('id', $eligibleGroupIds)
                : $baseQuery->whereRaw('1 = 0');
        }

        $corporateAccountId = $params['corporate_account_id'] ?? null;
        if (!empty($corporateAccountId)) {
            $corporate = Corporate::with('vehicleGroups:id')->find($corporateAccountId);
            $assignedVehicleGroupIds = $corporate?->vehicleGroups?->pluck('id')->filter()->values()->all() ?? [];

            if (empty($assignedVehicleGroupIds)) {
                return [
                    'data' => [],
                    'availability_reason' => 'no_corporate_vehicle_groups_assigned',
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'total' => 0,
                        'last_page' => 1,
                        'from' => null,
                        'to' => null,
                    ],
                ];
            }

            $baseQuery->whereIn('id', $assignedVehicleGroupIds);
        }

        // Resource assignment selectors need identity and active vehicle counts,
        // not pricing previews or conflict details for every vehicle.
        if (filter_var($params['resource_lookup'] ?? false, FILTER_VALIDATE_BOOL)) {
            $groupsPage = (clone $baseQuery)
                ->setEagerLoads([])
                ->select(['id', 'name'])
                ->whereHas('vehicles', fn($query) => $query->where('is_active', true)->where('status', 'active'))
                ->withCount(['vehicles' => fn($query) => $query->where('is_active', true)->where('status', 'active')])
                ->orderBy('name')
                ->paginate($perPage, ['*'], 'page', $page);

            return [
                'data' => $groupsPage->items(),
                'pagination' => [
                    'current_page' => $groupsPage->currentPage(),
                    'per_page' => $groupsPage->perPage(),
                    'total' => $groupsPage->total(),
                    'last_page' => $groupsPage->lastPage(),
                    'from' => $groupsPage->firstItem(),
                    'to' => $groupsPage->lastItem(),
                ],
            ];
        }

        $selectedServiceTypeModel = $this->resolveServiceTypeFromParams([
            ...$params,
            'service_type' => $serviceType,
            'service_type_context' => ($isPublic || $this->shouldUsePublicServiceContext($params)) ? 'public' : null,
        ]);
        $hideAllGroups = false;
        $hideGroupIds = [];
        $quotationAllGroups = false;
        $quotationGroupIds = [];
        if ($isPublic && $selectedServiceTypeModel) {
            $serviceTypeId = $selectedServiceTypeModel->id;
            $unavailabilityEndDate = !empty($params['is_return_trip']) && !empty($params['return_date'])
                ? (Carbon::parse($params['return_date'])->greaterThan($toDate) ? Carbon::parse($params['return_date']) : $toDate)
                : $toDate;
            $blockedGroups = VehicleUnavailabilityRule::query()->where('is_active', true)
                ->whereDate('valid_from', '<=', $unavailabilityEndDate->toDateString())
                ->whereDate('valid_to', '>=', $fromDate->toDateString())
                ->whereJsonContains('applicable_contexts', 'public')
                ->get()
                ->filter(fn (VehicleUnavailabilityRule $rule) => empty($rule->service_type_ids)
                    || in_array($serviceTypeId, $rule->service_type_ids, true));
            $hideRules = $blockedGroups->where('action', 'hide');
            $quotationRules = $blockedGroups->where('action', 'quotation');
            $hideAllGroups = $hideRules->contains(fn (VehicleUnavailabilityRule $rule) => empty($rule->vehicle_group_ids));
            $hideGroupIds = $hideRules->flatMap(fn (VehicleUnavailabilityRule $rule) => $rule->vehicle_group_ids)->unique()->all();
            $quotationAllGroups = $quotationRules->contains(fn (VehicleUnavailabilityRule $rule) => empty($rule->vehicle_group_ids));
            $quotationGroupIds = $quotationRules->flatMap(fn (VehicleUnavailabilityRule $rule) => $rule->vehicle_group_ids)->unique()->all();
            if ($hideAllGroups) {
                $baseQuery->whereRaw('1 = 0');
            } elseif ($hideGroupIds) {
                $baseQuery->whereNotIn('id', $hideGroupIds);
            }
        }

        $total = (clone $baseQuery)->count();
        $canPaginateBeforePricing = in_array($sortBy, ['name_asc', 'name_desc'], true);
        // Price ranking evaluates every candidate group, but related display
        // metadata is only needed for the page returned to the caller.
        $deferAvailabilityAnalysis = !$canPaginateBeforePricing || $deferAvailabilityForCards;
        $vehicleGroupsQuery = clone $baseQuery;
        if ($deferAvailabilityAnalysis) {
            $vehicleGroupsQuery->setEagerLoads([]);
            // Price sorts must load every candidate to preserve global price
            // ordering, but ranking only reads these scalar fields. Keep large
            // descriptions, JSON features, and other display columns out of the
            // all-candidate query; the returned page is hydrated below.
            $vehicleGroupsQuery->select([
                'id',
                'name',
                'is_active',
                'is_inquiry_only',
                'force_quotation_request',
            ]);
        }
        if ($canPaginateBeforePricing) {
            $vehicleGroupsQuery->orderBy('name', $sortBy === 'name_desc' ? 'desc' : 'asc')->orderBy('id', 'asc');
            $vehicleGroupsQuery->skip(max(0, ($page - 1) * $perPage))->take($perPage);
        } else {
            // Price ordering depends on calculated prices, so it needs all groups.
            $vehicleGroupsQuery->orderBy('id', 'asc');
        }
        $vehicleGroups = $vehicleGroupsQuery->get();
        if ($canPaginateBeforePricing && !$deferAvailabilityForCards) {
            $vehicleGroups->load(['vehicles' => fn($query) => $query->where('is_active', true)->where('status', 'active')]);
        }

        $pricingServiceTypeModel = $selectedServiceTypeModel;

        $servicePricingSettings = $pricingServiceTypeModel
            ? VehicleGroupServicePricingSetting::query()
                ->where('service_type_id', $pricingServiceTypeModel->id)
                ->whereIn('vehicle_group_id', $vehicleGroups->pluck('id'))
                ->get()
                ->keyBy('vehicle_group_id')
            : collect();

        $calculationRequirements = $this->getDynamicCalculationRequirements([
            ...$params,
            'service_type_id' => $pricingServiceTypeModel?->id,
        ]);
        $routeDistanceRequired = $selectedServiceTypeModel?->pricing_mode !== 'day'
            && ($calculationRequirements['trip_mode'] ?? null) !== 'open_package'
            && !($calculationRequirements['disable_distance_estimate'] ?? false);
        $hasUsablePickup = is_array($pickupLocation) && $this->isLocationPayloadUsable($pickupLocation);
        $hasUsableDropoff = is_array($dropoffLocation) && $this->isLocationPayloadUsable($dropoffLocation);
        $hasRequiredPricingLocations =
            (!(bool) ($calculationRequirements['pickup_location_required'] ?? true) || $hasUsablePickup)
            && (!(bool) ($calculationRequirements['dropoff_location_required'] ?? true) || $hasUsableDropoff);
        $packageSelectionRequired = (bool) data_get($selectedServiceTypeModel?->form_config, 'package_id.required', false)
            || (bool) data_get($selectedServiceTypeModel?->form_config, 'fields.package_id.required', false)
            || (bool) data_get($selectedServiceTypeModel?->form_config, 'service_package_id.required', false)
            || (bool) data_get($selectedServiceTypeModel?->form_config, 'fields.service_package_id.required', false);
        $hasSelectedPackage = !empty($params['service_package_id']) || !empty($params['package_id']);

        // These values are identical for every group in this request. Compute
        // them once instead of repeating Carbon/date work for every candidate.
        $durationInfo = $this->calculatePricingDuration($fromDate, $toDate, $pricingServiceTypeModel);
        $usesDropoffTime = $selectedServiceTypeModel?->uses_dropoff_time ?? true;
        $effectiveToDate = $usesDropoffTime ? $toDate : $fromDate;
        $effectiveToTime = $usesDropoffTime
            ? ($toTime ? $toTime->format('H:i') : null)
            : $fromTime;
        $pricingFromDate = $fromDate->format('Y-m-d');
        $pricingToDate = $effectiveToDate->format('Y-m-d');
        $shouldCalculateGroupPricing = (!$deferPricingForCards || $includeDistanceDetails)
            && $pricingServiceTypeModel
            && $hasRequiredPricingLocations
            && (!$packageSelectionRequired || $hasSelectedPackage);
        $availabilityHolidayContext = $shouldCalculateGroupPricing
            ? app(PricingHolidayCalendarService::class)->evaluate($fromDate)
            : null;
        $availabilityCustomerProfile = null;
        if ($shouldCalculateGroupPricing && $customerId) {
            $customer = Customer::find($customerId);
            $availabilityCustomerProfile = $customer ? [
                'customer_type' => $customer->customer_type ?? 'regular',
                'customer_tier' => $customer->tier ?? 'standard',
            ] : [];
        }

        $availability = [];

        foreach ($vehicleGroups as $group) {
            $quotationByRule = $isPublic && !$hideAllGroups && !in_array($group->id, $hideGroupIds, true)
                && ($quotationAllGroups || in_array($group->id, $quotationGroupIds, true));
            $servicePricingSetting = $servicePricingSettings->get($group->id);
            if ($isPublic && $servicePricingSetting?->is_hidden) {
                continue;
            }
            if (!$isPublic && !$servicePricingSetting?->show_in_internal_bookings) {
                continue;
            }

            // In sales-first public mode the administrator deliberately bypasses
            // date conflicts. Internal and corporate allocation remains unchanged.
            $vehicleAnalysis = ($bypassPublicAvailability || $deferAvailabilityAnalysis)
                ? [
                    'available_count' => $bypassPublicAvailability ? $group->vehicles->count() : 0,
                    'total_count' => $bypassPublicAvailability ? $group->vehicles->count() : 0,
                    'booked_count' => 0,
                    'conflict_count' => 0,
                    'vehicle_details' => [],
                    'concurrent_possible' => false,
                    'override_available' => false,
                ]
                : $this->analyzeVehicleAvailability($group, $fromDate, $toDate, $excludeBookingId, $isPublic);

            $availableCount = $vehicleAnalysis['available_count'];
            $totalCount = $vehicleAnalysis['total_count'];
            $bookedCount = $vehicleAnalysis['booked_count'];
            $conflictCount = $vehicleAnalysis['conflict_count'];

            // Calculate pricing for this vehicle group
            $pricingInfo = null;
            $isPricingConfigured = false;
            $pricingError = null;
            $serviceTypeModel = $pricingServiceTypeModel;

            try {
                if ($shouldCalculateGroupPricing) {
                    // Use the same comprehensive pricing calculation as the final pricing API
                    // This ensures vehicle card prices match the final calculated prices
                    $pricingParams = [
                        'service_type_id' => $serviceTypeModel->id,
                        'service_type' => $serviceType,
                        'is_self_driven' => array_key_exists('is_self_driven', $params)
                            ? (bool) $params['is_self_driven']
                            : in_array(strtolower((string) $serviceTypeModel->code), ['self_drive', 'self_driven'], true),
                        'vehicle_group_id' => $group->id,
                        'from_date' => $pricingFromDate,
                        'to_date' => $pricingToDate,
                        'from_time' => $fromTime,
                        'to_time' => $effectiveToTime,
                        'pickup_location' => $pickupLocation,
                        'dropoff_location' => $dropoffLocation,
                        'additional_pickup_locations' => $additionalPickupLocations,
                        'additional_dropoff_locations' => $additionalDropoffLocations,
                        'ordered_additional_stops' => $orderedAdditionalStops,
                        'service_package_id' => $params['service_package_id'] ?? ($params['package_id'] ?? null),
                        'package_id' => $params['package_id'] ?? ($params['service_package_id'] ?? null),
                        'package_type' => $params['package_type'] ?? null,
                        'customer_id' => $customerId,
                        // Preserve the booking owner context while calculating each
                        // availability card. Corporate vehicle-group rates are stored
                        // separately from the shared calculation definition, so dropping
                        // these fields makes assigned groups resolve public rates instead.
                        'is_corporate_booking' => filter_var(
                            $params['is_corporate_booking'] ?? !empty($corporateAccountId),
                            FILTER_VALIDATE_BOOL
                        ),
                        'corporate_account_id' => $corporateAccountId,
                        'owner_type' => !empty($corporateAccountId) ? 'corporate' : null,
                        'owner_id' => $corporateAccountId,
                        'pricing_context' => !empty($corporateAccountId)
                            ? 'corporate'
                            : (($isPublic || $this->shouldUsePublicServiceContext($params)) ? 'public' : 'portal'),
                        'currency' => $isPublic
                            ? $this->currencyService->getSelectedCurrency()
                            : $this->currencyService->getBookingBaseCurrency(),
                        'base_currency' => $this->currencyService->getBookingBaseCurrency(),
                        'is_preview_calculation' => true,
                        // Shared request inputs: avoid repeating identical
                        // holiday-setting and customer lookups for each group.
                        'precomputed_holiday_context' => $availabilityHolidayContext,
                        'pricing_customer_profile_resolved' => (bool) $customerId,
                        'pricing_customer_profile' => $availabilityCustomerProfile,
                    ];

                    // Debug logging for pricing params

                    // Use the same calculatePricing method as the final pricing API
                    $pricingCallCount++;
                    $pricingStartedAt = microtime(true);
                    try {
                        if ($isPublic && !$forceRefresh) {
                            // Public price-sorted pages must calculate every configured
                            // candidate to preserve global ordering. Reuse previews for
                            // identical inputs across page requests so later pages do
                            // not rerun database-heavy pricing for the same groups.
                            $pricingCacheKey = 'booking-flow.availability-pricing.' . hash(
                                'sha256',
                                serialize($pricingParams)
                            );
                            $pricingCache = null;
                            $pricingResult = null;
                            try {
                                $pricingCache = Cache::store('file');
                                $pricingResult = $pricingCache->get($pricingCacheKey);
                            } catch (\Throwable $cacheException) {
                                if (!$pricingCacheFailureLogged) {
                                    Log::notice('Availability price cache unavailable; calculating previews without cache', [
                                        'error' => $cacheException->getMessage(),
                                    ]);
                                    $pricingCacheFailureLogged = true;
                                }
                            }

                            if ($pricingResult !== null) {
                                $pricingCacheHitCount++;
                            } else {
                                $pricingResult = $this->calculatePricing($pricingParams);
                                try {
                                    $pricingCache?->put($pricingCacheKey, $pricingResult, now()->addSeconds(60));
                                } catch (\Throwable $cacheException) {
                                    if (!$pricingCacheFailureLogged) {
                                        Log::notice('Availability price cache unavailable; calculating previews without cache', [
                                            'error' => $cacheException->getMessage(),
                                        ]);
                                        $pricingCacheFailureLogged = true;
                                    }
                                }
                            }
                        } else {
                            $pricingResult = $this->calculatePricing($pricingParams);
                        }
                    } finally {
                        $pricingCalculationDurationMs += (microtime(true) - $pricingStartedAt) * 1000;
                    }

                    // Debug logging for pricing result

                    if ($pricingResult && isset($pricingResult['summary']['total']) && $pricingResult['summary']['total'] > 0) {
                        $isPricingConfigured = true;

                        // Extract pricing information from the comprehensive result
                        $summary = $pricingResult['summary'];
                        $basePricingData = $pricingResult['base_pricing'] ?? [];
                        $adjustmentDetails = $basePricingData['adjustment_details'] ?? null;

                        $pricingInfo = [
                            'base_amount' => $summary['total'], // Use the final total from summary
                            'currency' => $pricingResult['currency'] ?? $this->currencyService->getBookingBaseCurrency(),
                            'breakdown' => $basePricingData['breakdown'] ?? [],
                            'distance_details' => $basePricingData['distance_details'] ?? null,
                            'duration_info' => $pricingResult['duration'] ?? $durationInfo,
                            'pricing_note' => $this->generatePricingNote($basePricingData, $pricingResult['duration'] ?? $durationInfo),
                            // Include adjustment details for discount display on frontend
                            'adjustment_details' => $adjustmentDetails,
                            'has_discount' => $adjustmentDetails['has_discount'] ?? false,
                            'original_amount' => $adjustmentDetails['original_amount'] ?? $summary['total'],
                            'discount_amount' => $adjustmentDetails['total_discount'] ?? 0,
                            'discount_percentage' => $adjustmentDetails['discount_percentage'] ?? 0,
                            'savings_display' => $adjustmentDetails['savings_display'] ?? null,
                            // Include subtotal and addons for transparency
                            'subtotal' => $summary['subtotal'] ?? $summary['total'],
                            'addons_total' => $summary['addons_total'] ?? 0,
                        ];

                        // Log for debugging
                    }
                }
            } catch (\DomainException $e) {
                $pricingError = 'Pricing calculation failed: ' . $e->getMessage();
            } catch (\Exception $e) {
                $pricingError = 'Pricing calculation failed: ' . $e->getMessage();
                Log::warning("Pricing calculation failed for vehicle group {$group->id}: " . $e->getMessage());
            }
            if ($deferPricingForCards) {
                $pricingError = null;
            }
            $hasLongTermAssignments = false;

            // Check if service type requires inquiry (is_inquiry flag)
            $serviceTypeRequiresInquiry = false;
            if ($isPublic && $serviceTypeModel) {
                $serviceTypeRequiresInquiry = $serviceTypeModel->is_inquiry ?? false;
            }

            // Check if vehicle group is active
            $isGroupActive = $group->is_active ?? true;

            // Check if pricing amount is 0 or not configured
            $hasPricing = $isPricingConfigured &&
                isset($pricingInfo['base_amount']) &&
                $pricingInfo['base_amount'] > 0;

            // Check if any vehicles are available in the group
            $hasAvailableVehicles = $availableCount > 0;

            // Check if vehicle group is inquiry-only (force quotation)
            // Website flags do not restrict portal bookings, even with website pricing.
            $isInquiryOnly = $isPublic && (($group->is_inquiry_only ?? false) || ($servicePricingSetting?->is_inquiry_only ?? false));

            // Determine if this vehicle group should show Request Quotation instead of Add to Cart/Book Now
            // Conditions for quotation-only mode:
            // 1. Price is 0 or not configured
            // 2. Vehicle group is not active
            // 3. No vehicles available in the group
            // 4. Vehicle group is marked as inquiry-only
            // 5. Service type requires inquiry
            // 6. Pricing calculation error occurred
            // 7. Force quotation request flag is set
            $quotationOnlyReasons = [];

            if ($quotationByRule) {
                $quotationOnlyReasons[] = 'vehicle_unavailable_quotation';
            }

            if (!$hasPricing && !$deferPricingForCards) {
                $quotationOnlyReasons[] = 'pricing_not_configured';
            }
            if (!$isGroupActive) {
                $quotationOnlyReasons[] = 'group_inactive';
            }
            if (!$bypassPublicAvailability && !$hasAvailableVehicles && $totalCount > 0) {
                $quotationOnlyReasons[] = 'no_vehicles_available';
            }
            if ($isInquiryOnly) {
                $quotationOnlyReasons[] = ($servicePricingSetting?->is_inquiry_only ?? false)
                    ? 'service_vehicle_inquiry_only'
                    : 'inquiry_only_vehicle';
            }
            if ($serviceTypeRequiresInquiry) {
                $quotationOnlyReasons[] = 'service_requires_inquiry';
            }
            if ($pricingError) {
                $quotationOnlyReasons[] = 'pricing_error';
            }
            if ($isPublic && ($group->force_quotation_request ?? false)) {
                $quotationOnlyReasons[] = 'force_quotation';
            }

            $isQuotationOnly = !empty($quotationOnlyReasons);

            $allowRequestQuotation = $isQuotationOnly;

            // Determine if booking/cart is allowed (opposite of quotation-only)
            $allowBooking = !$isQuotationOnly && $hasAvailableVehicles && ($hasPricing || $deferPricingForCards) && $isGroupActive;

            // Build availability entry (include all groups, even those without pricing)
            $availabilityEntry = [
                'id' => $group->id,
                'name' => $group->name,
                'category' => $deferAvailabilityAnalysis ? null : $group->category,
                'description' => $group->description,
                'thumbnail' => $group->thumbnail,
                'images' => $group->images ?? [],
                'features' => $group->features ?? [],
                'available_count' => $availableCount,
                'total_count' => $totalCount,
                'booked_count' => $bookedCount,
                'conflict_count' => $conflictCount,
                'vehicle_details' => $vehicleAnalysis['vehicle_details'],
                'has_long_term' => $hasLongTermAssignments,
                'pricing_configured' => $isPricingConfigured,
                'pricing_deferred' => $deferPricingForCards,
                'pricing_info' => ($deferPricingForCards || $quotationByRule) ? null : $pricingInfo,
                'distance_details' => isset($pricingInfo['distance_details'])
                    ? [...$pricingInfo['distance_details'], 'duration_days' => $durationInfo['days'] ?? 1]
                    : null,
                'pricing_error' => $pricingError,
                'supports_self_driven' => $group->supports_self_driven ?? false,
                'requires_driver' => $group->requires_driver ?? true,
                'disabled' => false, // Don't disable - show Request Quotation instead
                'disabled_reason' => null,
                'allow_request_quotation' => $allowRequestQuotation,
                'show_request_quotation' => $isQuotationOnly,
                'quotation_only' => $isQuotationOnly,
                'quotation_only_reasons' => $quotationOnlyReasons,
                'allow_booking' => $allowBooking,
                'is_group_active' => $isGroupActive,
                'is_inquiry_only' => $isInquiryOnly,
                'service_requires_inquiry' => $serviceTypeRequiresInquiry,
                'availability_status' => $this->determineGroupAvailabilityStatus($availableCount, $totalCount, $conflictCount),
                'availability_enforced' => $availabilityEnforced,
                'concurrent_bookings_possible' => $vehicleAnalysis['concurrent_possible'],
                'override_options_available' => $vehicleAnalysis['override_available'],
                // Add new vehicle group fields
                'passengers_count' => $group->passengers_count,
                'hand_luggages' => $group->hand_luggages,
                'air_conditioning' => $group->air_conditioning,
                'refundable_deposit' => $group->refundable_deposit,
                // Add make, model, grade for easier access
                'make' => $deferAvailabilityAnalysis ? null : $group->make,
                'model' => $deferAvailabilityAnalysis ? null : $group->model,
                'grade' => $deferAvailabilityAnalysis ? null : $group->grade,
                'transmission' => $deferAvailabilityAnalysis ? null : $group->transmission,
                'fuel_type' => $deferAvailabilityAnalysis ? null : $group->fuelType,
                'class' => $deferAvailabilityAnalysis ? null : $group->class,
            ];

            $availability[] = $availabilityEntry;
        }

        $availability = collect($availability)->sort(function ($left, $right) use ($sortBy) {
            $leftPrice = $left['pricing_info']['base_amount'] ?? null;
            $rightPrice = $right['pricing_info']['base_amount'] ?? null;
            $leftName = mb_strtolower((string) ($left['name'] ?? ''));
            $rightName = mb_strtolower((string) ($right['name'] ?? ''));

            $comparison = match ($sortBy) {
                'price_high' => ($rightPrice ?? PHP_INT_MIN) <=> ($leftPrice ?? PHP_INT_MIN),
                'name_asc' => $leftName <=> $rightName,
                'name_desc' => $rightName <=> $leftName,
                default => ($leftPrice ?? PHP_INT_MAX) <=> ($rightPrice ?? PHP_INT_MAX),
            };

            // Keep unpriced groups last for price sorts and use id as a stable
            // tie-breaker so pagination boundaries do not shift arbitrarily.
            if (str_starts_with($sortBy, 'price_') && (($leftPrice === null) !== ($rightPrice === null))) {
                return $leftPrice === null ? 1 : -1;
            }

            return $comparison ?: ((string) $left['id'] <=> (string) $right['id']);
        })->values();

        if ($deferAvailabilityAnalysis) {
            // Name sorts were already sliced by the database before pricing.
            // Price sorts contain the full ranked set and must be sliced here.
            $pageEntries = $canPaginateBeforePricing
                ? $availability->values()
                : $availability->forPage($page, $perPage)->values();
            $pageGroupsQuery = VehicleGroup::with([
                'grade',
                'make',
                'model',
                'transmission',
                'fuelType',
                'category',
                'class',
            ])->withCount([
                        'vehicles as active_vehicles_count' => fn($query) => $query
                            ->where('is_active', true)
                            ->where('status', 'active')
                    ]);
            if (!$deferAvailabilityForCards) {
                $pageGroupsQuery->with(['vehicles' => fn($query) => $query->where('is_active', true)]);
            }
            $pageGroups = $pageGroupsQuery->whereIn('id', $pageEntries->pluck('id'))->get()->keyBy('id');

            $pageEntries = $pageEntries->map(function (array $entry) use ($pageGroups, $fromDate, $toDate, $excludeBookingId, $isPublic, $bypassPublicAvailability, $deferAvailabilityForCards) {
                $group = $pageGroups->get($entry['id']);
                if (!$group) {
                    return $entry;
                }

                // Hydrate display fields only for the selected page. The full
                // candidate set above is used only to calculate global price rank.
                $entry['name'] = $group->name;
                $entry['description'] = $group->description;
                $entry['thumbnail'] = $group->thumbnail;
                $entry['images'] = $group->images ?? [];
                $entry['features'] = $group->features ?? [];
                $entry['category'] = $group->category;
                $entry['make'] = $group->make;
                $entry['model'] = $group->model;
                $entry['grade'] = $group->grade;
                $entry['transmission'] = $group->transmission;
                $entry['fuel_type'] = $group->fuelType;
                $entry['class'] = $group->class;
                $entry['supports_self_driven'] = $group->supports_self_driven ?? false;
                $entry['requires_driver'] = $group->requires_driver ?? true;
                $entry['passengers_count'] = $group->passengers_count;
                $entry['hand_luggages'] = $group->hand_luggages;
                $entry['air_conditioning'] = $group->air_conditioning;
                $entry['refundable_deposit'] = $group->refundable_deposit;

                if ($deferAvailabilityForCards) {
                    $reasons = array_values(array_filter(
                        $entry['quotation_only_reasons'] ?? [],
                        fn($reason) => $reason !== 'no_vehicles_available'
                    ));
                    $isQuotationOnly = count($reasons) > 0;
                    $entry['available_count'] = null;
                    $entry['total_count'] = (int) $group->active_vehicles_count;
                    $entry['booked_count'] = null;
                    $entry['conflict_count'] = null;
                    $entry['vehicle_details'] = [];
                    $entry['has_long_term'] = false;
                    $entry['availability_status'] = 'not_checked';
                    $entry['availability_deferred'] = true;
                    $entry['quotation_only_reasons'] = $reasons;
                    $entry['quotation_only'] = $isQuotationOnly;
                    $entry['allow_request_quotation'] = $isQuotationOnly;
                    $entry['show_request_quotation'] = $isQuotationOnly;
                    $entry['allow_booking'] = !$isQuotationOnly
                        && !empty($entry['is_group_active'])
                        && (int) $group->active_vehicles_count > 0
                        && (!empty($entry['pricing_deferred']) || (
                            !empty($entry['pricing_configured'])
                            && (float) ($entry['pricing_info']['base_amount'] ?? 0) > 0
                        ));

                    return $entry;
                }

                $analysis = $bypassPublicAvailability
                    ? [
                        'available_count' => $group->vehicles->count(),
                        'total_count' => $group->vehicles->count(),
                        'booked_count' => 0,
                        'conflict_count' => 0,
                        'vehicle_details' => [],
                        'concurrent_possible' => false,
                        'override_available' => false,
                    ]
                    : $this->analyzeVehicleAvailability($group, $fromDate, $toDate, $excludeBookingId, $isPublic);
                $entry['available_count'] = $analysis['available_count'];
                $entry['total_count'] = $analysis['total_count'];
                $entry['booked_count'] = $analysis['booked_count'];
                $entry['conflict_count'] = $analysis['conflict_count'];
                $entry['vehicle_details'] = $analysis['vehicle_details'];
                $entry['availability_status'] = $this->determineGroupAvailabilityStatus(
                    $analysis['available_count'],
                    $analysis['total_count'],
                    $analysis['conflict_count']
                );
                $entry['concurrent_bookings_possible'] = $analysis['concurrent_possible'];
                $entry['override_options_available'] = $analysis['override_available'];
                $available = $analysis['available_count'] > 0;
                $reasons = array_values(array_filter(
                    $entry['quotation_only_reasons'] ?? [],
                    fn($reason) => $reason !== 'no_vehicles_available'
                ));
                if (!$bypassPublicAvailability && !$available && $analysis['total_count'] > 0) {
                    $reasons[] = 'no_vehicles_available';
                }
                $hasPricing = !empty($entry['pricing_configured'])
                    && (float) ($entry['pricing_info']['base_amount'] ?? 0) > 0;
                $active = (bool) ($entry['is_group_active'] ?? true);
                $isQuotationOnly = count($reasons) > 0;
                $entry['quotation_only_reasons'] = $reasons;
                $entry['quotation_only'] = $isQuotationOnly;
                $entry['allow_request_quotation'] = $isQuotationOnly;
                $entry['show_request_quotation'] = $isQuotationOnly;
                $entry['allow_booking'] = !$isQuotationOnly && $available && $hasPricing && $active;
                $entry['has_long_term'] = false;
                if (!$bypassPublicAvailability && $group->vehicles->isNotEmpty()) {
                    $entry['has_long_term'] = BookingItem::query()
                        ->join('bookings', 'booking_items.booking_id', '=', 'bookings.id')
                        ->whereIn('booking_items.vehicle_id', $group->vehicles->pluck('id'))
                        ->whereNotIn('bookings.status', ['cancelled', 'completed'])
                        ->where(function ($query) use ($fromDate, $toDate) {
                            $query->whereBetween('booking_items.from_date', [$fromDate, $toDate])
                                ->orWhereBetween('booking_items.to_date', [$fromDate, $toDate])
                                ->orWhere(function ($inner) use ($fromDate, $toDate) {
                                    $inner->where('booking_items.from_date', '<=', $fromDate)
                                        ->where('booking_items.to_date', '>=', $toDate);
                                });
                        })->exists();
                }

                return $entry;
            });

            $availability = $pageEntries;
        } else {
            $pageEntries = $availability->values();
        }

        // Calculate total journey distance if locations are provided
        $totalJourneyDistance = null;
        $totalJourneyDuration = null;
        $minimumKmApplied = false;
        $minimumKm = null;
        $actualDistanceKm = null;

        // Return trip distance tracking
        $outboundDistanceKm = null;
        $returnDistanceKm = null;
        $outboundDurationSeconds = null;
        $returnDurationSeconds = null;
        $isReturnTrip = $params['is_return_trip'] ?? false;

        if ($routeDistanceRequired && $hasUsablePickup && $hasUsableDropoff) {
            $distanceData = $this->calculateRouteDistances(
                $pickupLocation,
                $dropoffLocation,
                $serviceType,
                $additionalPickupLocations,
                $additionalDropoffLocations,
                $orderedAdditionalStops
            );
            $outboundDistanceKm = $distanceData['journey_distance'] ?? null;
            $outboundDurationSeconds = $distanceData['journey_duration_seconds'] ?? null;

            // For return trips, calculate the return journey distance (dropoff back to pickup)
            if ($isReturnTrip && $outboundDistanceKm) {
                $returnDistanceData = $this->calculateRouteDistances($dropoffLocation, $pickupLocation, $serviceType);
                $returnDistanceKm = $returnDistanceData['journey_distance'] ?? null;
                $returnDurationSeconds = $returnDistanceData['journey_duration_seconds'] ?? null;

                // Total distance is outbound + return
                $totalJourneyDistance = $outboundDistanceKm + ($returnDistanceKm ?? 0);
                $totalJourneyDuration = $outboundDurationSeconds + ($returnDurationSeconds ?? 0);

            } else {
                // One-way trip
                $totalJourneyDistance = $outboundDistanceKm;
                $totalJourneyDuration = $outboundDurationSeconds;
            }

            // Check if minimum KM was applied
            $minimumKmApplied = $distanceData['minimum_km_applied'] ?? false;
            $minimumKm = $distanceData['minimum_km'] ?? null;
            $actualDistanceKm = $distanceData['actual_journey_distance'] ?? $totalJourneyDistance;

            // Apply minimum KM rule if service type has it configured
            $serviceTypeId = $params['service_type_id'] ?? $params['service_type'] ?? null;
            if ($serviceTypeId && !$minimumKmApplied) {
                // Try to find service type by ID, code, or name
                $serviceTypeModel = ServiceType::where('id', $serviceTypeId)
                    ->orWhere('code', $serviceTypeId)
                    ->orWhere('name', $serviceTypeId)
                    ->first();

                if ($serviceTypeModel && $serviceTypeModel->minimum_km > 0) {
                    $minimumKm = (float) $serviceTypeModel->minimum_km;
                    if ($totalJourneyDistance !== null && $totalJourneyDistance > 0 && $totalJourneyDistance < $minimumKm) {
                        $actualDistanceKm = $totalJourneyDistance;
                        $totalJourneyDistance = $minimumKm;
                        $minimumKmApplied = true;

                    }
                }
            }
        }

        $distanceCalculationFailed = $routeDistanceRequired
            && $hasUsablePickup
            && $hasUsableDropoff
            && !is_numeric($outboundDistanceKm);

        if ($distanceCalculationFailed) {
            // Never expose minimum/base prices for a mileage-based journey whose
            // route could not be verified. A minimum charge is valid only after
            // an actual distance has been calculated.
            $availability = [];
            $pageEntries = collect();
            $total = 0;
            $minimumKmApplied = false;
            Log::error('Public vehicle pricing withheld because route distance is unavailable', [
                'service_type' => $serviceType,
                'pickup_location' => $pickupLocation,
                'dropoff_location' => $dropoffLocation,
            ]);
        }

        // Name-sorted rows were paginated before expensive per-group work;
        // calculated-price sorts still need a global sort before slicing.
        $availability = $pageEntries->values()->all();

        $totalDurationMs = (microtime(true) - $availabilityRequestStartedAt) * 1000;
        $databaseQueryDurationMs = max(
            0,
            $availabilityDbConnection->totalQueryDuration() - $availabilityDbQueryDurationAtStart
        );
        if ($totalDurationMs >= 1000) {
            Log::warning('Slow vehicle-group availability request', [
                'duration_ms' => (int) round($totalDurationMs),
                'database_query_duration_ms' => (int) round($databaseQueryDurationMs),
                'price_calculation_duration_ms' => (int) round($pricingCalculationDurationMs),
                'candidate_group_count' => $vehicleGroups->count(),
                'pricing_call_count' => $pricingCallCount,
                'pricing_cache_hit_count' => $pricingCacheHitCount,
                'returned_group_count' => count($availability),
                'sort_by' => $sortBy,
                'page' => $page,
                'per_page' => $perPage,
                'availability_deferred' => $deferAvailabilityForCards,
            ]);
        }

        // Return with pagination if requested
        if (isset($params['page']) || isset($params['per_page'])) {
            return [
                'data' => $availability,
                'availability_reason' => $availability === [] && !empty($corporateAccountId)
                    ? 'no_active_corporate_vehicle_groups'
                    : null,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => ceil($total / $perPage),
                    'from' => ($page - 1) * $perPage + 1,
                    'to' => min($page * $perPage, $total),
                ],
                'total_journey_distance_km' => $totalJourneyDistance,
                'total_journey_duration_seconds' => $totalJourneyDuration,
                'minimum_km_applied' => $minimumKmApplied,
                'minimum_km' => $minimumKm,
                'actual_distance_km' => $actualDistanceKm,
                'distance_calculation_failed' => $distanceCalculationFailed,
                // Return trip breakdown
                'is_return_trip' => $isReturnTrip,
                'outbound_distance_km' => $outboundDistanceKm,
                'return_distance_km' => $returnDistanceKm,
                'outbound_duration_seconds' => $outboundDurationSeconds,
                'return_duration_seconds' => $returnDurationSeconds,
            ];
        }

        return [
            'data' => $availability,
            'total_journey_distance_km' => $totalJourneyDistance,
            'total_journey_duration_seconds' => $totalJourneyDuration,
            'minimum_km_applied' => $minimumKmApplied,
            'minimum_km' => $minimumKm,
            'actual_distance_km' => $actualDistanceKm,
            'distance_calculation_failed' => $distanceCalculationFailed,
            // Return trip breakdown
            'is_return_trip' => $isReturnTrip,
            'outbound_distance_km' => $outboundDistanceKm,
            'return_distance_km' => $returnDistanceKm,
            'outbound_duration_seconds' => $outboundDurationSeconds,
            'return_duration_seconds' => $returnDurationSeconds,
        ];
    }

    /**
     * Whether public website dates must be checked before cart and checkout.
     * Existing installations default to the safer enforced behavior.
     */
    public function publicWebsiteAvailabilityEnforced(): bool
    {
        $value = app(WebsiteSettingsService::class)->get(
            'public_booking_enforce_vehicle_availability',
            true
        );

        if ($value === null || $value === '') {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * Resolve one selected group through the canonical public search contract.
     */
    public function getPublicVehicleGroupAvailability(array $params): ?array
    {
        $vehicleGroupId = trim((string) ($params['vehicle_group_id'] ?? ''));
        if ($vehicleGroupId === '') {
            return null;
        }

        $params['vehicle_group_id'] = $vehicleGroupId;
        $params['page'] = 1;
        $params['per_page'] = 1;

        $result = $this->getAvailableVehicleGroups($params, true);

        return collect($result['data'] ?? $result)
            ->first(fn(array $group) => (string) ($group['id'] ?? '') === $vehicleGroupId);
    }

    /** Serialize capacity checks and booking writes for the selected vehicle groups. */
    public function lockVehicleGroupCapacity(array $vehicleGroupIds): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Vehicle-group capacity must be locked inside a transaction.');
        }

        $ids = collect($vehicleGroupIds)->filter()->map(fn($id) => (string) $id)->unique()->sort()->values();
        if ($ids->isEmpty()) {
            return;
        }

        DB::table('vehicle_groups')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function assertGroupPricedBookingPath(array $params, bool $lock = false): void
    {
        $selections = [$params];
        foreach (['booking_items', 'vehicle_groups', 'vehicles'] as $key) {
            foreach (($params[$key] ?? []) as $selection) {
                if (is_array($selection)) {
                    $selections[] = $selection;
                }
            }
        }
        $services = collect();
        foreach ($selections as $selection) {
            $lookup = array_replace($params, $selection);
            if (isset($selection['service_type']) && !isset($selection['service_type_id'])) {
                unset($lookup['service_type_id']);
            }
            $service = $this->resolveServiceTypeFromParams($lookup, true);
            if ($service) {
                $services->put($service->id, $service);
            }
        }
        if ($lock && $services->isNotEmpty()) {
            // Serialize basis changes with booking creation before locking fleet capacity.
            $services = ServiceType::withInactive()->withTrashed()->whereKey($services->keys()->all())->orderBy('id')->lockForUpdate()->get();
        }
        foreach ($services as $service) {
            if ($service->pricing_basis === 'vehicle_class') {
                if ($this->trustedTourQuoteMatches($params, $service)) {
                    continue;
                }
                throw ValidationException::withMessages([
                    'service_type_id' => 'This service requires the Tours itinerary and accepted class quote. Use the Tours booking flow.',
                ]);
            }
        }
    }

    private function trustedTourQuoteMatches(array $params, ServiceType $service): bool
    {
        $candidate = $params['_trusted_tour_quote'] ?? null;
        if (!$candidate instanceof \App\Models\Tours\TourQuote || !$candidate->exists) {
            return false;
        }

        $quote = \App\Models\Tours\TourQuote::query()
            ->whereKey($candidate->getKey())
            ->where('status', 'accepted')
            ->with('itinerary')
            ->first();
        $itinerary = $quote?->itinerary;
        if (
            !$itinerary || $itinerary->status !== 'accepted'
            || (int) $quote->itinerary_revision !== (int) $itinerary->revision
            || (string) $itinerary->service_type_id !== (string) $service->id
            || !is_numeric($quote->total_amount)
            || !is_numeric(data_get($quote->pricing_snapshot, 'total_amount'))
            || abs((float) data_get($quote->pricing_snapshot, 'total_amount') - (float) $quote->total_amount) > 0.01
            || !data_get($quote->pricing_snapshot, 'calculation_metadata.definition_used')
            || (string) data_get($quote->pricing_snapshot, 'tour_pricing_lock.definition_id') !== (string) data_get($quote->pricing_snapshot, 'calculation_metadata.definition_used')
            || (string) data_get($quote->pricing_snapshot, 'tour_pricing_lock.definition.id') !== (string) data_get($quote->pricing_snapshot, 'calculation_metadata.definition_used')
        ) {
            return false;
        }

        $items = collect($params['booking_items'] ?? [])->filter(fn($item) => is_array($item));
        $item = $items->first() ?? [];
        $lastDay = $itinerary->start_date->copy()->addDays($itinerary->duration_days - 1)->toDateString();
        return $items->count() === 1
            && (string) ($item['service_type_id'] ?? $params['service_type_id'] ?? '') === (string) $service->id
            && ($item['pricing_basis'] ?? null) === 'vehicle_class'
            && (string) ($item['vehicle_class_id'] ?? '') === (string) $itinerary->vehicle_class_id
            && (string) ($item['service_package_id'] ?? '') === (string) ($itinerary->service_package_id ?? '')
            && (string) ($item['from_date'] ?? '') === $itinerary->start_date->toDateString()
            && (string) ($item['to_date'] ?? '') === $lastDay
            && (string) ($params['currency'] ?? '') === (string) $quote->currency
            && (int) ($params['passenger_count'] ?? 0) === (int) $itinerary->adult_count + (int) $itinerary->child_count
            && (int) ($params['luggage_count'] ?? 0) === (int) $itinerary->luggage_count
            && (string) ($params['_tour_itinerary_id'] ?? '') === (string) $itinerary->id;
    }

    private function trustedTourBookingItem(array $params, string $serviceTypeId): ?BookingItem
    {
        $item = $params['_trusted_tour_booking_item'] ?? null;
        if (
            !$item instanceof BookingItem || !$item->exists
            || $item->pricing_basis !== 'vehicle_class'
            || (string) $item->service_type_id !== $serviceTypeId
            || empty(data_get($item->metadata, 'tour_itinerary_id'))
            || !BookingItem::query()->whereKey($item->getKey())
                ->where('booking_id', $item->booking_id)
                ->where('service_type_id', $serviceTypeId)
                ->where('pricing_basis', 'vehicle_class')
                ->exists()
        ) {
            return null;
        }

        return $item;
    }

    private function lockBookingCapacityGroups(array $params, ?Booking $booking = null): void
    {
        $this->assertGroupPricedBookingPath($params, true);
        $ids = collect([$params['vehicle_group_id'] ?? null]);
        foreach (($params['vehicle_groups'] ?? []) as $group) {
            $ids->push($group['id'] ?? $group['vehicle_group_id'] ?? null);
        }
        foreach (($params['booking_items'] ?? []) as $item) {
            $ids->push($item['vehicle_group_id'] ?? null);
        }
        foreach (($params['vehicles'] ?? []) as $vehicle) {
            $ids->push($vehicle['group_id'] ?? $vehicle['vehicle_group_id'] ?? null);
        }
        if ($booking) {
            $ids = $ids->merge($booking->bookingItems->pluck('vehicle_group_id'));
        }

        $vehicleIds = collect([$params['vehicle_id'] ?? null]);
        foreach (($params['vehicles'] ?? []) as $vehicle) {
            $vehicleIds->push($vehicle['id'] ?? null);
        }
        foreach (($params['booking_items'] ?? []) as $item) {
            $vehicleIds->push($item['vehicle_id'] ?? null);
        }
        if ($vehicleIds->filter()->isNotEmpty()) {
            $ids = $ids->merge(Vehicle::query()->whereIn('id', $vehicleIds->filter()->unique())->pluck('vehicle_group_id'));
        }

        $this->lockVehicleGroupCapacity($ids->all());

        if (($params['_trusted_tour_quote'] ?? null) instanceof \App\Models\Tours\TourQuote) {
            $this->lockTourClassInventory($params, $booking);
        }
    }

    private function lockTourClassInventory(array $params, ?Booking $booking): void
    {
        $quote = $params['_trusted_tour_quote'];
        $itinerary = $quote->itinerary()->firstOrFail();
        if ($itinerary->start_date->lt(today())) {
            throw ValidationException::withMessages(['from_date' => 'This Tour start date has passed. Choose new dates and request a current quote.']);
        }
        $setting = \App\Models\Service\ServiceVehicleClassSetting::query()
            ->where('service_type_id', $itinerary->service_type_id)
            ->where('vehicle_class_id', $itinerary->vehicle_class_id)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->lockForUpdate()
            ->first();
        if (!$setting || $setting->is_inquiry_only) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'This class is no longer available for instant booking.']);
        }

        $partySize = (int) $itinerary->adult_count + (int) $itinerary->child_count;
        if ((int) $itinerary->child_seat_count > (int) $itinerary->child_count) {
            throw ValidationException::withMessages(['child_seat_count' => 'Child seats cannot exceed the number of children travelling.']);
        }
        if ($partySize < 1 || $partySize > $setting->max_passengers || (int) $itinerary->luggage_count > $setting->max_luggage) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'The selected class no longer fits this party and luggage.']);
        }

        $eligibleGroupIds = $setting->eligible_vehicle_group_ids ?? [];
        if (!$eligibleGroupIds) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'This class has no verified vehicle groups available yet.']);
        }
        $groups = VehicleGroup::query()
            ->whereIn('id', $eligibleGroupIds)
            ->where('is_active', true)
            ->whereNotNull('passengers_count')->where('passengers_count', '>=', $setting->max_passengers)
            ->whereNotNull('hand_luggages')->where('hand_luggages', '>=', $setting->max_luggage)
            ->orderBy('id')
            ->pluck('id');
        $this->lockVehicleGroupCapacity($groups->all());

        $firstDay = $itinerary->start_date->toDateString();
        $lastDay = $itinerary->start_date->copy()->addDays($itinerary->duration_days - 1)->toDateString();
        $dayOne = $itinerary->days()->orderBy('day_number')->first();
        $lastItineraryDay = $itinerary->days()->orderByDesc('day_number')->first();
        $availability = $this->getAvailableVehicleGroups([
            'service_type' => $itinerary->service_type_id,
            'from_date' => $firstDay,
            'to_date' => $lastDay,
            'from_time' => '00:00',
            'to_time' => '23:59',
            'pickup_location' => $dayOne?->start_location_snapshot,
            'dropoff_location' => $lastItineraryDay?->end_location_snapshot,
            'vehicle_group_filter' => [],
            'eligible_vehicle_group_ids' => $groups->all(),
            'per_page' => 500,
            'sort_by' => 'name_asc',
            'defer_pricing' => true,
            'exclude_booking_id' => $booking?->id,
        ]);
        $freeFleet = collect($availability['data'] ?? [])->sum(
            fn(array $group): int =>
                !empty($group['is_group_active']) ? (int) ($group['available_count'] ?? 0) : 0
        );
        $unassignedReservations = BookingItem::query()
            ->where('vehicle_class_id', $itinerary->vehicle_class_id)
            ->where('pricing_basis', 'vehicle_class')
            ->whereNull('vehicle_group_id')
            ->whereDate('from_date', '<=', $lastDay)
            ->whereDate('to_date', '>=', $firstDay)
            ->whereHas('booking', fn($query) => $query->whereIn('status', BookingLifecycleStatus::activeOperationalValues()))
            ->when($booking, fn($query) => $query->where('booking_id', '!=', $booking->id))
            ->count();

        if ($freeFleet - $unassignedReservations < 1) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'There is no available vehicle in this class for the selected dates. Choose other dates or ask staff to review the request.']);
        }
    }

    public function lockTourClassInventoryForCheckout(string $itineraryId, string $quoteId): void
    {
        $itinerary = \App\Models\Tours\TourItinerary::query()->whereKey($itineraryId)->lockForUpdate()->firstOrFail();
        $quote = $itinerary->quotes()->whereKey($quoteId)->lockForUpdate()->firstOrFail();
        if (
            $itinerary->status !== 'accepted'
            || $itinerary->booking_id
            || $quote->status !== 'accepted'
            || (int) $quote->itinerary_revision !== (int) $itinerary->revision
            || !is_numeric($quote->total_amount)
            || abs((float) $quote->total_amount - (float) data_get($quote->pricing_snapshot, 'total_amount')) >= 0.01
            || !data_get($quote->pricing_snapshot, 'calculation_metadata.definition_used')
        ) {
            throw ValidationException::withMessages(['tour' => 'This Tour quote is no longer valid. Return to Tours and request a current quote.']);
        }

        $this->lockTourClassInventory(['_trusted_tour_quote' => $quote], null);
    }

    private function assertBookingGroupCapacityAvailable(array $params, ?Booking $booking = null): void
    {
        if (!$this->publicWebsiteAvailabilityEnforced()) {
            return;
        }

        $items = $params['booking_items'] ?? [];
        $groupSelection = $items === [] && !empty($params['vehicle_groups']);
        if ($items === [] && !empty($params['vehicle_groups'])) {
            $items = collect($params['vehicle_groups'])->map(fn($group) => array_merge($params, [
                'vehicle_group_id' => $group['id'] ?? $group['vehicle_group_id'] ?? null,
                'quantity' => $group['quantity'] ?? 1,
            ]))->all();
        }
        if ($items === []) {
            $items = [$params];
        }

        foreach ($items as $item) {
            $groupId = $item['vehicle_group_id'] ?? null;
            if (!$groupId) {
                continue;
            }
            if (!empty($item['vehicle_id'])) {
                continue;
            }

            $serviceType = $item['service_type'] ?? $item['service_type_id'] ?? $params['service_type'] ?? $params['service_type_id'] ?? null;
            $fromDate = $item['from_date'] ?? $params['from_date'] ?? null;
            if (!$serviceType || !$fromDate) {
                continue;
            }

            $selection = array_merge($params, $item, [
                'vehicle_group_id' => $groupId,
                'from_time' => $item['from_time'] ?? $params['from_time'] ?? '00:00',
                'exclude_booking_id' => $booking?->id,
            ]);
            $result = $this->getAvailableVehicleGroups($selection, false);
            $availableGroup = collect($result['data'] ?? $result)
                ->first(fn($group) => (string) ($group['id'] ?? '') === (string) $groupId);
            $quantity = $groupSelection ? max(1, (int) ($item['quantity'] ?? 1)) : 1;
            $selectedVehicles = collect($params['vehicles'] ?? [])
                ->filter(fn($vehicle) => (string) ($vehicle['group_id'] ?? $vehicle['vehicle_group_id'] ?? '') === (string) $groupId)
                ->count();
            $needed = max(0, $quantity - $selectedVehicles);

            if ($needed > 0 && (!$availableGroup || (int) ($availableGroup['available_count'] ?? 0) < $needed)) {
                throw ValidationException::withMessages([
                    'vehicle_group_id' => ['There is not enough availability for this vehicle group and time. Choose another option or change the dates.'],
                ]);
            }
        }
    }

    /**
     * Recheck persisted public cart items immediately before checkout.
     *
     * @return array{
     *     available: bool,
     *     failures: array<int, array{cart_key: string, vehicle_group_id: string|null, reasons: array}>
     * }
     */
    public function validatePublicCartAvailability(array $items): array
    {
        $failures = [];
        $cartReservations = [];

        foreach ($items as $cartKey => $item) {
            if (!is_array($item)) {
                $failures[] = [
                    'cart_key' => (string) $cartKey,
                    'vehicle_group_id' => null,
                    'reasons' => ['invalid_cart_item'],
                ];

                continue;
            }

            if (($item['pricing_basis'] ?? null) === 'vehicle_class') {
                if (!empty($item['is_tour']) && !empty($item['tour_itinerary_id']) && !empty($item['tour_quote_id'])) {
                    continue;
                }
                $failures[] = [
                    'cart_key' => (string) $cartKey,
                    'vehicle_group_id' => null,
                    'reasons' => ['invalid_class_priced_cart_item'],
                ];
                continue;
            }

            $params = $this->publicAvailabilityParamsFromCartItem($item);
            $vehicleGroupId = $params['vehicle_group_id'] ?? null;
            if (!$vehicleGroupId || empty($params['service_type']) || empty($params['from_date'])) {
                $failures[] = [
                    'cart_key' => (string) $cartKey,
                    'vehicle_group_id' => $vehicleGroupId,
                    'reasons' => ['missing_availability_context'],
                ];

                continue;
            }

            $availability = $this->getPublicVehicleGroupAvailability($params);
            if (!$availability || !($availability['allow_booking'] ?? false)) {
                $failures[] = [
                    'cart_key' => (string) $cartKey,
                    'vehicle_group_id' => $vehicleGroupId,
                    'reasons' => $availability['quotation_only_reasons']
                        ?? [$availability ? 'booking_not_allowed' : 'vehicle_group_unavailable'],
                ];

                continue;
            }

            $fromDate = Carbon::parse($params['from_date']);
            $toDate = Carbon::parse($params['to_date'] ?? $params['from_date']);
            $sameGroupDemand = 1;
            foreach ($cartReservations as $reservation) {
                if (
                    $reservation['vehicle_group_id'] === (string) $vehicleGroupId
                    && $reservation['from_date'] <= $toDate
                    && $reservation['to_date'] >= $fromDate
                ) {
                    $sameGroupDemand++;
                }
            }
            if ((int) ($availability['available_count'] ?? 0) < $sameGroupDemand) {
                $failures[] = [
                    'cart_key' => (string) $cartKey,
                    'vehicle_group_id' => $vehicleGroupId,
                    'reasons' => ['vehicle_group_capacity_exceeded'],
                ];

                continue;
            }

            $cartReservations[] = [
                'vehicle_group_id' => (string) $vehicleGroupId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ];
        }

        return [
            'available' => empty($failures),
            'failures' => $failures,
        ];
    }

    protected function publicAvailabilityParamsFromCartItem(array $item): array
    {
        $serviceTypeData = $item['service_type_data'] ?? null;
        $serviceTypeId = is_array($serviceTypeData)
            ? ($serviceTypeData['id'] ?? null)
            : (is_object($serviceTypeData) ? ($serviceTypeData->id ?? null) : null);

        return [
            'vehicle_group_id' => $item['vehicle_group_id'] ?? null,
            'service_type' => $serviceTypeId ?: ($item['service_type'] ?? null),
            'from_date' => $item['from_date'] ?? ($item['pickup_date'] ?? ($item['date'] ?? null)),
            'from_time' => $item['from_time'] ?? ($item['pickup_time'] ?? ($item['time'] ?? '10:00')),
            'to_date' => $item['to_date']
                ?? ($item['return_date'] ?? ($item['dropoff_date'] ?? ($item['from_date'] ?? ($item['pickup_date'] ?? null)))),
            'to_time' => $item['to_time']
                ?? ($item['return_time'] ?? ($item['dropoff_time'] ?? ($item['from_time'] ?? ($item['pickup_time'] ?? '10:00')))),
            'pickup_location' => [
                'address' => $item['pickup_location'] ?? null,
                'latitude' => $item['pickup_latitude'] ?? ($item['pickup_lat'] ?? null),
                'longitude' => $item['pickup_longitude'] ?? ($item['pickup_lng'] ?? null),
            ],
            'dropoff_location' => [
                'address' => $item['dropoff_location'] ?? null,
                'latitude' => $item['dropoff_latitude'] ?? ($item['dropoff_lat'] ?? null),
                'longitude' => $item['dropoff_longitude'] ?? ($item['dropoff_lng'] ?? null),
            ],
            'package_id' => $item['service_package_id'] ?? null,
            'service_type_context' => 'public',
        ];
    }

    /**
     * Generate a human-readable pricing note
     */
    private function generatePricingNote(array $basePricing, array $durationInfo): string
    {
        $amount = $basePricing['total_amount'] ?? 0;
        $days = $durationInfo['days'] ?? 0;
        $hours = $durationInfo['hours'] ?? 0;

        $note = "Starting from {$this->currencyService->getBookingBaseCurrency()} " . number_format(floor(max(0, $amount)), 0);

        if ($days > 0) {
            $note .= " for {$days} day(s)";
            if (empty($durationInfo['calendar_date_pricing']) && $hours > 0) {
                $note .= " and {$hours} hour(s)";
            }
        } else {
            $note .= " for {$hours} hour(s)";
        }

        if (isset($basePricing['distance_details'])) {
            $distance = $basePricing['distance_details']['journey_distance'] ?? 0;
            if ($distance > 0) {
                $note .= ' (≈ ' . number_format($distance, 1) . ' km)';
            }
        }

        return $note;
    }

    /**
     * Get available vehicles in a specific group
     */
    public function getAvailableVehiclesInGroup(array $params): array
    {
        $vehicleGroupId = $params['vehicle_group_id'];
        $serviceType = $params['service_type'];
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date']);
        $fromTime = $params['from_time'];
        $toTime = $params['to_time'];
        $includeLongTerm = $params['include_long_term'] ?? false;
        $excludeBookingId = $params['exclude_booking_id'] ?? null; // For edit mode

        // Get ALL vehicles in the group instead of filtering out conflicted ones
        // We'll determine availability status for each vehicle individually
        $query = Vehicle::where('vehicle_group_id', $vehicleGroupId)
            ->where('is_active', true)
            ->where('status', 'active');

        // if (!$includeLongTerm) {
        //     $query->where('is_long_term_only', false);
        // }

        /** @var \Illuminate\Database\Eloquent\Collection<int, Vehicle> $vehicles */
        $vehicles = $query->with([
            'maintenanceRecords' => function ($q) {
                $q->where('status', 'scheduled')->orWhere('status', 'in_progress');
            },
        ])->get();

        return $vehicles->map(function (Vehicle $vehicle) use ($serviceType, $fromDate, $toDate, $excludeBookingId) {
            // Get enhanced assignment information
            $enhancedAvailability = $this->assignmentService->getEnhancedVehicleAvailability(
                $vehicle->id,
                $fromDate,
                $toDate,
                $excludeBookingId,
                $vehicle
            );

            $conflicts = $enhancedAvailability['conflicts'];
            $availabilityStatus = $enhancedAvailability['availability_status'];
            $requiresConfirmation = $availabilityStatus !== 'available';

            return [
                'id' => $vehicle->id,
                'group_id' => $vehicle->vehicle_group_id,
                'name' => $vehicle->title,
                'make' => $vehicle->group->make,
                'model' => $vehicle->group->model,
                'year' => $vehicle->year,
                'license_plate' => $vehicle->license_plate,
                'image_url' => $vehicle->image_url,
                'fuel_type' => $vehicle->fuel_type,
                'seating_capacity' => $vehicle->seating_capacity,
                'transmission' => $vehicle->transmission,
                'mileage' => $vehicle->current_mileage,
                'last_service_date' => $vehicle->last_service_date,
                'next_service_due' => $vehicle->next_service_due,
                'features' => $vehicle->features ?? [],
                'condition_score' => $vehicle->condition_score ?? 100,
                'fuel_level' => $vehicle->fuel_level ?? 100,
                'is_premium' => $vehicle->is_premium ?? false,
                'has_maintenance_due' => $vehicle->maintenanceRecords->isNotEmpty(),
                'pricing_multiplier' => $vehicle->pricing_multiplier ?? 1.0,

                // Enhanced assignment information
                'availability_status' => $availabilityStatus,
                'requires_confirmation' => $requiresConfirmation,
                'requires_approval' => $requiresConfirmation && $enhancedAvailability['has_conflicts'],
                'conflicts' => $enhancedAvailability['conflicts'],
                'allows_concurrent' => $enhancedAvailability['allows_concurrent'],

                // Driver assignment information
                'current_driver' => $enhancedAvailability['current_driver'],
                'default_driver' => $enhancedAvailability['default_driver'],
                'recommended_driver' => $enhancedAvailability['current_driver'] ?? $enhancedAvailability['default_driver'],
                'default_driver_id' => $vehicle->default_driver_id,
                'assigned_driver_id' => $enhancedAvailability['current_driver']['id'] ?? null,
                'force_default_driver' => $vehicle->hasForceDefaultDriver(),
                'auto_select_driver' => $enhancedAvailability['current_driver'] !== null || $enhancedAvailability['default_driver'] !== null,

                // Assignment options and recommendations
                'assignment_options' => $this->assignmentService->generateAssignmentOptions($vehicle, $enhancedAvailability['conflicts'], $fromDate, $toDate),
                'assignment_recommendations' => $enhancedAvailability['assignment_recommendations'],

                // Legacy compatibility
                'assignment_details' => $this->getVehicleAssignmentDetails($vehicle, $conflicts),
                'is_self_driven_compatible' => $this->isVehicleSelfDrivenCompatible($vehicle, $serviceType),
                'override_allowed' => $this->isVehicleOverrideAllowed($vehicle, $conflicts),
                'concurrent_assignment_possible' => $enhancedAvailability['allows_concurrent'],
                'current_assignment' => $this->getCurrentVehicleAssignment($vehicle, $fromDate, $toDate),
                'availability_percentage' => $this->calculateVehicleAvailabilityPercentage($vehicle, $fromDate, $toDate),
            ];
        })->toArray();
    }

    /**
     * Get available drivers for a specific vehicle group and time period
     */
    public function getAvailableDrivers(array $params): array
    {
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date']);
        $fromTime = $params['from_time'];
        $toTime = $params['to_time'];
        $excludeBookingId = $params['exclude_booking_id'] ?? null; // For edit mode

        // Get ALL drivers instead of filtering out conflicted ones
        // We'll determine availability status for each driver individually
        $drivers = Driver::where('status', 'active')
            // ->where(function($query) use ($requiredLicenseTypes) {
            //     foreach ($requiredLicenseTypes as $type) {
            //         $query->orWhereJsonContains('license_type', $type);
            //     }
            // })
            // ->with(['ratings', 'emergencyContact'])
            ->get();

        return $drivers->map(function ($driver) use ($fromDate, $toDate, $excludeBookingId) {
            // Get enhanced assignment information
            $enhancedAvailability = $this->assignmentService->getEnhancedDriverAvailability(
                $driver->id,
                $fromDate,
                $toDate,
                $excludeBookingId
            );

            // Legacy conflict detection for backward compatibility
            $conflicts = $this->getDriverConflictsDetailed($driver, $fromDate, $toDate, $excludeBookingId);
            $availabilityStatus = $enhancedAvailability['availability_status'];

            return [
                'id' => $driver->id,
                'name' => $driver->user?->first_name . ' ' . $driver->user?->last_name,
                'phone' => $driver->user?->phone,
                'email' => $driver->user?->email,
                'license_number' => $driver->license_no ?? $driver->license_number,
                'license_type' => $driver->license_type ?? [],
                'experience_years' => $driver->experience_years,
                'rating' => $driver->ratings?->avg('rating') ?? 0,
                'total_trips' => $driver->total_trips ?? 0,
                'profile_image' => $driver->profile_image,
                'languages' => $driver->languages ?? [],
                'specializations' => $driver->specializations ?? [],
                'is_premium' => $driver->is_premium ?? false,
                'hourly_rate' => $driver->hourly_rate,
                'daily_rate' => $driver->daily_rate,
                'pricing_multiplier' => $driver->pricing_multiplier ?? 1.0,
                'status' => $driver->status ?? 'active',

                // Enhanced assignment information
                'availability_status' => $availabilityStatus,
                'has_conflicts' => $enhancedAvailability['has_conflicts'],
                'conflicts' => $enhancedAvailability['conflicts'],
                'requires_confirmation' => $enhancedAvailability['has_conflicts'],
                'requires_approval' => $enhancedAvailability['has_conflicts'],

                // Vehicle assignment information
                'current_vehicle' => $enhancedAvailability['current_vehicle'],
                'default_vehicle' => $enhancedAvailability['default_vehicle'],

                // Assignment recommendations
                'assignment_recommendations' => $enhancedAvailability['assignment_recommendations'],

                // Legacy compatibility
                'override_allowed' => $this->isDriverOverrideAllowed($driver, $conflicts),
                'emergency_contact' => $driver->emergencyContact ? [
                    'name' => $driver->emergencyContact->name,
                    'phone' => $driver->emergencyContact->phone,
                ] : null,
            ];
        })->toArray();
    }

    /**
     * Check for conflicts when selecting a specific vehicle
     */
    public function checkVehicleConflicts(string $vehicleId, array $params): array
    {
        $serviceType = $params['service_type'];
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date'] ?? $params['from_date']);
        $fromTime = $params['from_time'];
        $toTime = $params['to_time'] ?? $fromTime;
        $vehicle = Vehicle::findOrFail($vehicleId);

        $conflicts = [];

        // Check for existing bookings through booking_items
        $existingBookings = BookingItem::where('booking_items.vehicle_id', $vehicleId)
            ->join('bookings', 'booking_items.booking_id', '=', 'bookings.id')
            ->when(
                $params['exclude_booking_id'] ?? null,
                fn($query, $bookingId) => $query->where('booking_items.booking_id', '!=', $bookingId)
            )
            ->whereNotIn('bookings.status', ['cancelled', 'completed'])
            ->where(fn($query) => $this->whereBookingItemOverlaps(
                $query,
                $fromDate,
                $fromTime,
                $toDate,
                $toTime
            ))
            ->with('booking.customer')
            ->select('booking_items.*')
            ->get()
            ->map(fn($item) => $item->booking)
            ->filter();

        foreach ($existingBookings as $booking) {
            $conflicts[] = [
                'type' => 'booking_conflict',
                'booking_id' => $booking->id,
                'customer_name' => $booking->customer->name ?? 'Unknown',
                'from_date' => $booking->from_date,
                'to_date' => $booking->to_date,
                'status' => $booking->status,
                'severity' => 'high',
            ];
        }

        // Check for maintenance schedules
        $scheduleDateColumn = Schema::hasColumn('vehicle_maintenance_schedules', 'scheduled_date')
            ? 'scheduled_date'
            : 'next_due_date';

        $maintenanceQuery = DB::table('vehicle_maintenance_schedules')
            ->where('vehicle_id', $vehicleId)
            ->whereBetween($scheduleDateColumn, [$fromDate, $toDate]);

        if (Schema::hasColumn('vehicle_maintenance_schedules', 'status')) {
            $maintenanceQuery->where('status', 'scheduled');
        }

        $maintenanceConflicts = $maintenanceQuery->get();

        foreach ($maintenanceConflicts as $maintenance) {
            $conflicts[] = [
                'type' => 'maintenance_conflict',
                'maintenance_id' => $maintenance->id,
                'description' => $maintenance->description ?? ($maintenance->type ?? 'Scheduled maintenance'),
                'scheduled_date' => $maintenance->{$scheduleDateColumn},
                'estimated_duration' => $maintenance->estimated_duration ?? null,
                'severity' => 'medium',
            ];
        }

        return [
            'has_conflicts' => count($conflicts) > 0,
            'conflicts' => $conflicts,
            'vehicle_status' => $vehicle->status,
            'recommendations' => $this->generateConflictRecommendations($conflicts, $vehicleId, $params),
        ];
    }

    /**
     * Check for conflicts when selecting a specific driver
     */
    public function checkDriverConflicts(string $driverId, array $params): array
    {
        $vehicleGroupId = $params['vehicle_group_id'];
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date'] ?? $params['from_date']);
        $fromTime = $params['from_time'];
        $toTime = $params['to_time'] ?? $fromTime;

        $conflicts = [];

        // Check for existing bookings through booking_items
        $existingBookings = BookingItem::where('booking_items.driver_id', $driverId)
            ->join('bookings', 'booking_items.booking_id', '=', 'bookings.id')
            ->when(
                $params['exclude_booking_id'] ?? null,
                fn($query, $bookingId) => $query->where('booking_items.booking_id', '!=', $bookingId)
            )
            ->whereNotIn('bookings.status', ['cancelled', 'completed'])
            ->where(fn($query) => $this->whereBookingItemOverlaps(
                $query,
                $fromDate,
                $fromTime,
                $toDate,
                $toTime
            ))
            ->with('booking.customer', 'booking.vehicle')
            ->select('booking_items.*')
            ->get()
            ->map(fn($item) => $item->booking)
            ->filter();

        foreach ($existingBookings as $booking) {
            $conflicts[] = [
                'type' => 'booking_conflict',
                'booking_id' => $booking->id,
                'customer_name' => $booking->customer->name ?? 'Unknown',
                'vehicle_info' => $booking->vehicle ?
                    $booking->vehicle->make . ' ' . $booking->vehicle->model : 'Unknown',
                'from_date' => $booking->from_date,
                'to_date' => $booking->to_date,
                'status' => $booking->status,
                'severity' => 'high',
            ];
        }

        // Check for driver availability preferences
        $driver = Driver::findOrFail($driverId);
        if ($driver->availability_schedule) {
            $availabilityConflicts = $this->checkDriverAvailabilitySchedule(
                $driver->availability_schedule,
                $fromDate,
                $toDate,
                $fromTime,
                $toTime
            );
            $conflicts = array_merge($conflicts, $availabilityConflicts);
        }

        return [
            'has_conflicts' => count($conflicts) > 0,
            'conflicts' => $conflicts,
            'driver_status' => $driver->status,
            'recommendations' => [],
        ];
    }

    private function whereBookingItemOverlaps($query, Carbon $fromDate, string $fromTime, Carbon $toDate, string $toTime): void
    {
        $fromDate = $fromDate->toDateString();
        $toDate = $toDate->toDateString();

        $query
            ->where(function ($start) use ($toDate, $toTime) {
                $start->where('booking_items.from_date', '<', $toDate)
                    ->orWhere(function ($sameDay) use ($toDate, $toTime) {
                        $sameDay->whereDate('booking_items.from_date', $toDate)
                            ->where('booking_items.from_time', '<=', $toTime);
                    });
            })
            ->where(function ($end) use ($fromDate, $fromTime) {
                $end->where('booking_items.to_date', '>', $fromDate)
                    ->orWhere(function ($sameDay) use ($fromDate, $fromTime) {
                        $sameDay->whereDate('booking_items.to_date', $fromDate)
                            ->where('booking_items.to_time', '>=', $fromTime);
                    });
            });
    }

    /**
     * Get available add-ons for a specific vehicle group and service type
     */
    public function getAvailableAddons($params): array
    {
        // Handle both old string parameter and new array parameter for backward compatibility
        if (is_string($params)) {
            $serviceType = $params;
            $vehicleGroupId = null;
            $search = null;
            $categoryFilter = null;
            $page = 1;
            $perPage = 50;
        } else {
            $serviceType = $params['service_type'] ?? null;
            $vehicleGroupId = $params['vehicle_group_id'] ?? null;
            $search = $params['search'] ?? null;
            $categoryFilter = $params['category_filter'] ?? null;
            $page = (int) ($params['page'] ?? 1);
            $perPage = (int) ($params['per_page'] ?? 50);
        }

        $serviceTypeParams = app(PricingContextPolicyService::class)->normalizeCalculationParams([
            'service_type' => $serviceType,
            'pricing_context' => is_array($params)
                ? ($params['pricing_context'] ?? 'portal')
                : 'portal',
        ]);
        $serviceType = $serviceTypeParams['service_type'] ?? $serviceType;
        $serviceTypeModel = is_string($serviceType) && Str::isUuid($serviceType)
            ? ServiceType::whereKey($serviceType)->first()
            : ServiceType::where(function ($query) use ($serviceType) {
                $query->where('name', $serviceType)->orWhere('code', $serviceType);
            })->first();
        $serviceTypeId = $serviceTypeModel ? $serviceTypeModel->id : null;

        $query = VehicleAddon::where('is_active', true);

        // Filter by service type
        if ($serviceTypeId) {
            $query->where(function ($q) use ($serviceTypeId) {
                $q->where('service_type_id', $serviceTypeId)
                    ->orWhereNull('service_type_id');
            });
        } else {
            $query->whereNull('service_type_id');
        }

        // Apply search filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereLikeInsensitive('name', $search)
                    ->orWhereLikeInsensitive('description', $search)
                    ->orWhereLikeInsensitive('category', $search);
            });
        }

        // Apply category filter
        if ($categoryFilter) {
            $query->where('category', $categoryFilter);
        }

        // Get total count for pagination
        $total = $query->count();

        // Apply pagination
        $addons = $query->orderBy('name', 'asc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $selectedCurrency = $this->currencyService->getSelectedCurrency();

        $data = $addons->map(function ($addon) use ($selectedCurrency) {
            $isDynamicPriced = is_string(data_get($addon->integration_settings, 'dynamic_pricing.formula'))
                && trim((string) data_get($addon->integration_settings, 'dynamic_pricing.formula')) !== '';
            $priceLkr = (float) ($addon->amount ?? 0);
            $converted = $this->currencyService->convertFromLKR($priceLkr, $selectedCurrency);

            return [
                'id' => $addon->id,
                'name' => $addon->name,
                'description' => $addon->description,
                'category' => $addon->category,
                'billing_type' => $addon->billing_type, // 'fixed', 'per_day', 'per_hour', 'percentage'
                'price' => (float) $converted,
                'original_price' => (float) $priceLkr, // original LKR for comparison
                'is_dynamic_priced' => $isDynamicPriced,
                'pricing_formula' => $isDynamicPriced ? data_get($addon->integration_settings, 'dynamic_pricing.formula') : null,
                'currency' => $selectedCurrency,
                'is_required' => $addon->is_required ?? false,
                'max_quantity' => $addon->max_quantity ?? 1,
                'dependencies' => $addon->dependencies ?? [],
                'conflicts_with' => $addon->conflicts_with ?? [],
                'image_url' => $addon->image_url,
                'allows_custom_pricing' => !$isDynamicPriced,
            ];
        })->toArray();

        // Return in consistent format
        if (is_string($params)) {
            // Old format for backward compatibility
            return $data;
        } else {
            // New format with pagination
            return [
                'data' => $data,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'last_page' => ceil($total / $perPage),
                    'from' => ($page - 1) * $perPage + 1,
                    'to' => min($page * $perPage, $total),
                ],
            ];
        }
    }

    public function submitBookingForApproval(array $params): Booking
    {
        $deferStaffApproval = (bool) ($params['_defer_staff_approval'] ?? false);
        $this->assertGroupPricedBookingPath($params);
        $this->assertCanOverrideTripPrices($params);
        $params = $this->sanitizeCorporateRequestPayload($params);
        $params = $this->normalizeCorporateEmployeeReferences($params);
        $params = $this->validateAndPricePromoDiscounts($params);

        return DB::transaction(function () use ($params, $deferStaffApproval) {
            $draft = $this->prepareDraftForTransition($params);
            $this->lockBookingCapacityGroups($params, $draft);
            $this->assertBookingGroupCapacityAvailable($params, $draft);

            // 1) Calculate pricing with the same payload you got from the controller
            $pricing = $this->calculatePricing($params);

            // 2) Extract quick totals + snapshot from pricing
            $totals = $this->extractTotalsFromPricing($pricing);
            $approvalTriggers = $this->resolveApprovalTriggers(
                $params,
                is_array($pricing['addons_pricing'] ?? null) ? $pricing['addons_pricing'] : null,
                $draft
            );
            $requiresApproval = !empty($approvalTriggers);

            // 3) Create the booking in "pending_approval"
            $booking = $draft ?: new Booking;

            // (No normalization: we use $params directly)
            $booking->customer_id = $this->resolveBookingCustomerId($params);
            $this->applyCorporateBookingFields($booking, $params);
            $this->applyPortalBookingSource($booking, $params);
            $this->assignCreatingStaffAsResponsible($booking);
            $this->applyBookingPaymentFields($booking, $params);
            $this->applyRecurringBookingFields($booking, $params);

            // pricing snapshot + quick numbers
            $booking->pricing_snapshot = $totals['pricing_snapshot'];
            $booking->base_amount = $totals['base_amount'];
            $booking->addons_cost = $totals['addons_cost'];
            $booking->discount_amount = $totals['discount_amount'];
            $booking->tax_amount = (float) ($pricing['tax_amount'] ?? 0);
            $booking->total_estimated = $totals['total_estimated'];
            $booking->duration_metrics = $totals['duration_metrics'] ?? null;
            $booking->distance_metrics = $totals['distance_metrics'] ?? null;
            $booking->discounts = $params['applied_discounts'] ?? [];

            // status + approval flags
            $booking->status = $requiresApproval ? 'pending_approval' : 'confirmed';
            $booking->confirmed = !$requiresApproval;
            $booking->confirmed_at = $requiresApproval ? null : now();
            $booking->requires_approval = $requiresApproval;
            $booking->approval_status = $requiresApproval ? 'pending' : 'not_required';
            $booking->approval_requested_by = $requiresApproval ? Auth::id() : null;
            $booking->approval_requested_at = $requiresApproval ? now() : null;

            if (!$requiresApproval && method_exists(Booking::class, 'generateConfirmationNumber')) {
                $booking->confirmation_number = Booking::generateConfirmationNumber();
            }

            $overrideReasons = is_array($params['override_reasons'] ?? null) ? $params['override_reasons'] : [];
            $booking->override_reasons = $this->mergeApprovalReasonValues(
                $overrideReasons,
                $approvalTriggers
            );
            $booking->has_overrides = in_array('has_overrides', $approvalTriggers, true);
            $booking->approval_justification = $params['approval_reason'] ?? ($params['review_notes']['booking_notes'] ?? null);
            $booking->review_notes = $params['review_notes'] ?? null;

            $booking->workflow_step = $requiresApproval ? 'pending_approval' : 'confirmed';
            $workflowParams = $params;
            unset($workflowParams['_trusted_tour_quote'], $workflowParams['_tour_itinerary_id'], $workflowParams['_defer_staff_approval']);
            $booking->workflow_data = array_merge(is_array($booking->workflow_data) ? $booking->workflow_data : [], [
                ($requiresApproval ? 'submitted_at' : 'confirmed_at') => now()->toISOString(),
                ($requiresApproval ? 'submitted_by' : 'confirmed_by') => Auth::id(),
                'frontend_data' => $workflowParams,
            ]);
            $booking->workflow_data = $this->attachCorporateContactToWorkflowData(
                $booking->workflow_data,
                $params
            );

            $booking->save();
            if (($params['_trusted_tour_quote'] ?? null) instanceof \App\Models\Tours\TourQuote) {
                foreach ($params['booking_items'] as $itemData) {
                    $this->createSingleGroupBookingItem(
                        $booking,
                        $itemData,
                        $pricing['items'][$itemData['id'] ?? ''] ?? $pricing
                    );
                }
                $this->syncBookingTotalsFromItems($booking);
            }
            if ($booking->wasRecentlyCreated && !$requiresApproval && !$deferStaffApproval) {
                app(BookingResponsibilityService::class)->notifyBookingCreated($booking);
            }

            $this->recordPortalPromoUsage($booking, $params);

            // 4) Persist addons (straight from selected_addons)
            if (!empty($params['selected_addons'])) {
                $this->syncBookingAddons($booking, $params['selected_addons']);
            }

            // 5) Persist variable customizations for this booking (if any)
            if (!empty($params['variable_customizations'])) {
                $this->storeVariableCustomizations($params['variable_customizations'], $booking->id, $params['session_id'] ?? null);
            }

            // 6) Handle vehicle and driver assignments
            $this->createBookingAssignments($booking, $params, $requiresApproval ? 'pending_approval' : 'active');

            // 7) Open approval record + notify when approval is required
            if ($requiresApproval && !$deferStaffApproval) {
                $approval = new BookingApproval;
                $approval->booking_id = $booking->id;
                $approval->requested_by = Auth::id();
                $approval->status = BookingApproval::STATUS_PENDING;
                $approval->override_reasons = $booking->override_reasons ?? [];
                $approval->justification = $booking->approval_justification ?? null;
                $approval->priority = $this->determineApprovalPriority($params);
                $approval->conditions = $this->approvalStepSnapshot();
                $approval->save();

                if (method_exists($this, 'notifyApprovalRequested')) {
                    $this->notifyApprovalRequested($booking, $approval);
                }
            }

            $this->createFutureRecurringBookings($booking, $params);

            return $booking->load(['customer', 'vehicle', 'driver', 'serviceType', 'vehicleGroup', 'approvals']);
        });
    }

    /** Revalidate portal-entered promo codes against server-calculated booking pricing. */
    private function validateAndPricePromoDiscounts(array $params): array
    {
        $discounts = (array) ($params['applied_discounts'] ?? []);
        $promoDiscounts = array_values(array_filter(
            $discounts,
            fn($discount) => is_array($discount) && !empty($discount['code'])
                && (($discount['source'] ?? null) === 'promo_code' || ($discount['type'] ?? null) === 'promo')
        ));
        if ($promoDiscounts === []) {
            return $params;
        }
        if (count($promoDiscounts) > 1) {
            throw ValidationException::withMessages(['applied_discounts' => ['Only one promo code can be applied to a booking.']]);
        }

        $promoDiscount = $promoDiscounts[0];
        $promoService = app(PromoCodeService::class);
        $code = strtoupper(trim((string) $promoDiscount['code']));
        $promo = $promoService->getByCode($code);
        if (!$promo) {
            throw ValidationException::withMessages(['promo_code' => ['This promo code is no longer available.']]);
        }

        $baseParams = $params;
        $baseParams['applied_discounts'] = array_values(array_filter(
            $discounts,
            fn($discount) => !(is_array($discount) && !empty($discount['code'])
                && (($discount['source'] ?? null) === 'promo_code' || ($discount['type'] ?? null) === 'promo'))
        ));
        $basePricing = $this->calculatePricing($baseParams);
        $orderAmount = (float) ($basePricing['summary']['total'] ?? 0);
        $baseCurrency = $this->currencyService->getBookingBaseCurrency();
        $currency = strtoupper((string) ($params['currency'] ?? $baseCurrency));
        $baseOrderAmount = $orderAmount * $this->currencyService->getExchangeRate($currency, $baseCurrency);
        $customerId = $this->resolveBookingCustomerId($params);
        $validation = $promoService->validatePromoCode($code, $baseOrderAmount, $customerId);
        $alreadyUsedByThisBooking = !empty($params['booking_id'])
            && PromoCodeUsage::query()
                ->where('promo_code_id', $promo->id)
                ->where('booking_id', $params['booking_id'])
                ->exists();
        if (
            $alreadyUsedByThisBooking && !($validation['valid'] ?? false)
            && in_array($validation['error_code'] ?? null, ['PROMO_CODE_USAGE_LIMIT_REACHED', 'PROMO_CODE_CUSTOMER_LIMIT_REACHED'], true)
        ) {
            // Editing the booking that consumed the promo must not invalidate
            // its existing redemption merely because it reached its cap.
            $validation['valid'] = true;
        }
        if (!($validation['valid'] ?? false)) {
            throw ValidationException::withMessages(['promo_code' => [$validation['message'] ?? 'This promo code cannot be applied.']]);
        }

        $discountBase = $promoService->calculateDiscount($promo, $baseOrderAmount);
        $discountInCurrency = round($discountBase * $this->currencyService->getExchangeRate($baseCurrency, $currency), 2);
        $promoDiscount = array_merge($promoDiscount, [
            'id' => 'promo-' . $promo->id,
            'name' => $promo->name ?: $promo->code,
            'description' => $promo->description ?: ('Promo code ' . $promo->code),
            'type' => 'promo',
            'source' => 'promo_code',
            'method' => 'fixed_amount',
            'value' => $discountInCurrency,
            'discount_amount' => $discountInCurrency,
            'calculated_amount' => $discountInCurrency,
            'currency' => $currency,
            'promo_code_id' => $promo->id,
            'promo_order_amount_base' => round($baseOrderAmount, 2),
            'promo_discount_amount_base' => $discountBase,
        ]);
        $baseParams['applied_discounts'][] = $promoDiscount;

        return $baseParams;
    }

    /** Record portal promo redemption once per booking after the booking row exists. */
    private function recordPortalPromoUsage(Booking $booking, array $params): void
    {
        foreach ((array) ($params['applied_discounts'] ?? []) as $discount) {
            if (!is_array($discount) || ($discount['source'] ?? null) !== 'promo_code' || empty($discount['promo_code_id'])) {
                continue;
            }
            $exists = PromoCodeUsage::query()
                ->where('promo_code_id', $discount['promo_code_id'])
                ->where('booking_id', $booking->id)
                ->exists();
            if ($exists) {
                continue;
            }
            $promo = PromoCode::find($discount['promo_code_id']);
            if (!$promo) {
                continue;
            }
            app(PromoCodeService::class)->recordUsage(
                $promo,
                $booking->customer_id,
                $booking->id,
                (float) ($discount['promo_discount_amount_base'] ?? 0),
                (float) ($discount['promo_order_amount_base'] ?? 0)
            );
        }
    }

    private function sanitizeCorporateRequestPayload(array $params): array
    {
        $isCorporateBooking = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);

        // Staff create both individual and corporate bookings with explicit
        // resource selections. This portal-only scrub applies exclusively to
        // customer submitted corporate requests; customer individual requests
        // are scrubbed by CustomerPortalBookingController.
        if (!$isCorporateBooking || $this->isInternalStaffBookingRequest()) {
            return $params;
        }

        unset(
            $params['vehicle_id'],
            $params['driver_id'],
            $params['specific_vehicle_id'],
            $params['specific_driver_id'],
            $params['vehicle_driver_assignments']
        );

        if (isset($params['booking_items']) && is_array($params['booking_items'])) {
            foreach ($params['booking_items'] as $index => $item) {
                if (is_array($item)) {
                    unset($item['vehicle_id'], $item['driver_id']);
                    $params['booking_items'][$index] = $item;
                }
            }
        }

        $corporateId = $params['corporate_account_id'] ?? null;
        $corporate = $corporateId ? Corporate::find($corporateId) : null;
        if ($corporate && isset($params['booking_items']) && is_array($params['booking_items'])) {
            foreach ($params['booking_items'] as $item) {
                if (is_array($item)) {
                    $this->assertCorporateBookingItemAllowed($corporate, $item);
                }
            }
        } elseif ($corporate) {
            $this->assertCorporateBookingItemAllowed($corporate, $params);
        }

        return $params;
    }

    /**
     * Corporate bookings entered by internal staff may include concrete vehicle
     * and driver assignments. Requests without an internal staff context are
     * restricted to vehicle-group selection.
     */
    private function isInternalStaffBookingRequest(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        $context = app(UserContextService::class)
            ->resolveActiveContextFromRequest($user, request());

        return ($context['portal_profile'] ?? null) === 'internal';
    }

    private function assertCorporateBookingItemAllowed(Corporate $corporate, array $item): void
    {
        $serviceTypeId = $item['service_type_id'] ?? ($item['service_type'] ?? null);
        $vehicleGroupId = $item['vehicle_group_id'] ?? null;

        if ($serviceTypeId && !$corporate->serviceTypes()->where('service_types.id', $serviceTypeId)->exists()) {
            abort(422, 'The selected service is not assigned to this corporate.');
        }

        if ($vehicleGroupId && !$corporate->vehicleGroups()->where('vehicle_groups.id', $vehicleGroupId)->exists()) {
            abort(422, 'The selected vehicle group is not assigned to this corporate.');
        }
    }

    /**
     * Get Service Package information.
     */
    private function getServicePackageInformation(array $inputs): ?array
    {
        $packageId = $inputs['package_id'] ?? ($inputs['service_package_id'] ?? null);

        if (!$packageId) {
            return null;
        }

        $request = request();
        $packageCacheKey = (string) $packageId;
        $packageCache = $request->attributes->get('booking_flow.service_package_information', []);
        if (array_key_exists($packageCacheKey, $packageCache)) {
            return $packageCache[$packageCacheKey];
        }

        $servicePackage = ServicePackage::find($packageId);

        if (!$servicePackage) {
            $packageCache[$packageCacheKey] = null;
            $request->attributes->set('booking_flow.service_package_information', $packageCache);

            return null;
        }

        $packageInformation = [
            'id' => $servicePackage->id,
            'name' => $servicePackage->name,
            'code' => $servicePackage->code,
            'service_package' => $servicePackage,
            'max_km_per_day' => $servicePackage->max_km_per_day,
            'max_km_per_package' => $servicePackage->max_km_per_package,
            'price_multiplier' => $servicePackage->price_multiplier,
            'rate_type' => $servicePackage->rate_type,
            'default_duration_hours' => $servicePackage->default_duration_hours,
            'default_duration_minutes' => $servicePackage->default_duration_minutes,
            'charges_extra_hours' => (bool) $servicePackage->charges_extra_hours,
            'charges_extra_km' => (bool) $servicePackage->charges_extra_km,
        ];
        $packageCache[$packageCacheKey] = $packageInformation;
        $request->attributes->set('booking_flow.service_package_information', $packageCache);

        return $packageInformation;
    }

    /**
     * Ensure package money comes only from the normal slab/common-rate tables
     * and cannot silently fall back to a zero fare.
     */
    private function assertSelectedPackagePricingConfigured(array $inputs, string $serviceTypeId): void
    {
        $packageId = $inputs['service_package_id'] ?? null;
        $vehicleGroupId = $inputs['vehicle_group_id'] ?? null;
        if (!$packageId || !$vehicleGroupId) {
            return;
        }

        $slab = VehiclePricingSlabDefinition::query()
            ->where('service_type_id', $serviceTypeId)
            ->where('service_package_id', $packageId)
            ->when(
                $inputs['slab_definition_id'] ?? null,
                fn($query, $slabId) => $query->whereKey($slabId)
            )
            ->where('is_active', true)
            ->first();
        if (!$slab) {
            return; // Existing website packages use their established flow.
        }

        $ownerType = $inputs['owner_type'] ?? null;
        $ownerId = $inputs['owner_id'] ?? null;
        $scopeValues = static function ($query) use ($ownerType, $ownerId) {
            return $query->when($ownerType && $ownerId, function ($query) use ($ownerType, $ownerId) {
                $query->where(function ($scope) use ($ownerType, $ownerId) {
                    $scope->where(function ($exact) use ($ownerType, $ownerId) {
                        $exact->where('owner_type', $ownerType)->where('owner_id', $ownerId);
                    })->orWhere(function ($global) {
                        $global->whereNull('owner_type')->whereNull('owner_id');
                    });
                });
            }, fn($query) => $query->whereNull('owner_type')->whereNull('owner_id'));
        };

        $hasSlabRate = $scopeValues(VehicleGroupPricing::query()
            ->where('vehicle_group_id', $vehicleGroupId)
            ->where('slab_definition_id', $slab->id)
            ->where('is_active', true))
            ->where('rate', '>', 0)
            ->exists();

        $requiredCodes = ['extra_km_rate'];
        if (($inputs['package_has_hour_limit'] ?? 0) > 0) {
            $requiredCodes[] = 'extra_hour_rate';
        }
        $configuredCodes = $scopeValues(VehicleGroupCommonRatePricing::query()
            ->where('vehicle_group_id', $vehicleGroupId)
            ->where('is_active', true)
            ->whereNotNull('value')
            ->whereHas('commonRateDefinition', fn($query) => $query
                ->where('service_type_id', $serviceTypeId)
                ->whereIn('code', $requiredCodes)
                ->where('is_active', true)))
            ->with('commonRateDefinition:id,code')
            ->get()
            ->pluck('commonRateDefinition.code')
            ->unique();

        $missing = collect($requiredCodes)->diff($configuredCodes)->values()->all();
        if (!$hasSlabRate) {
            array_unshift($missing, 'package slab rate');
        }
        if ($missing !== []) {
            throw new \DomainException(
                'The selected package is not priced for this corporate vehicle group: ' . implode(', ', $missing)
            );
        }
    }

    /**
     * Calculate return trip pricing based on service package return rules.
     *
     * This method calculates the fare for a return trip based on:
     * - The one-way fare
     * - The day offset between outbound and return trip
     * - The trip distance (kilometers) for KM-based rules
     * - Applicable return rules for the service package
     *
     * @param  array  $params  Parameters including:
     *                         - package_id: Service package ID
     *                         - vehicle_group_id: Optional vehicle group for specific rules
     *                         - outbound_date: Date of outbound trip (Y-m-d or Carbon)
     *                         - return_date: Date of return trip (Y-m-d or Carbon)
     *                         - one_way_fare: The calculated fare for the outbound trip
     *                         - kilometers: Optional trip distance for KM-based rules
     *                         - journey_distance: Alternative parameter name for kilometers
     * @return array Return trip pricing details
     */
    public function calculateReturnTripPricing(array $params): array
    {
        $params = app(PricingContextPolicyService::class)->normalizeCalculationParams($params);
        $packageId = $params['package_id'] ?? null;
        $vehicleGroupId = $params['vehicle_group_id'] ?? null;
        $oneWayFare = (float) ($params['one_way_fare'] ?? 0);

        // Get kilometers from multiple possible parameter names
        $kilometers = $params['kilometers']
            ?? $params['journey_distance']
            ?? $params['distance_km']
            ?? $params['total_journey_distance_km']
            ?? null;

        // Parse dates
        $outboundDate = $params['outbound_date'] instanceof Carbon
            ? $params['outbound_date']->startOfDay()
            : Carbon::parse($params['outbound_date'])->startOfDay();

        $returnDate = $params['return_date'] instanceof Carbon
            ? $params['return_date']->startOfDay()
            : Carbon::parse($params['return_date'])->startOfDay();

        // Calculate day offset
        $dayOffset = $outboundDate->diffInDays($returnDate);

        // Default response (no discount)
        $result = [
            'has_return_rule' => false,
            'day_offset' => $dayOffset,
            'kilometers' => $kilometers,
            'charge_percentage' => 100,
            'discount_percentage' => 0,
            'one_way_fare' => round($oneWayFare, 2),
            'return_fare' => round($oneWayFare, 2),
            'total_fare' => round($oneWayFare * 2, 2),
            'discount_amount' => 0,
            'rule_label' => null,
            'message' => null,
        ];

        if (!$packageId) {
            $result['message'] = 'No service package specified for return trip calculation';

            return $result;
        }

        $servicePackage = ServicePackage::find($packageId);
        if (!$servicePackage) {
            $result['message'] = 'Service package not found';

            return $result;
        }

        // Find matching return rule with KM parameter
        $rule = $servicePackage->findReturnRule($dayOffset, $vehicleGroupId, null, $kilometers);

        if (!$rule) {
            $result['message'] = 'No return discount available';

            return $result;
        }

        // Calculate return fare with rule
        $returnFare = $rule->calculateReturnFare($oneWayFare);
        $discountAmount = $oneWayFare - $returnFare;

        $result = [
            'has_return_rule' => true,
            'day_offset' => $dayOffset,
            'kilometers' => $kilometers,
            'charge_percentage' => $rule->charge_percentage,
            'discount_percentage' => $rule->discount_percentage,
            'one_way_fare' => round($oneWayFare, 2),
            'return_fare' => round($returnFare, 2),
            'total_fare' => round($oneWayFare + $returnFare, 2),
            'discount_amount' => round($discountAmount, 2),
            'rule_id' => $rule->id,
            'rule_label' => $rule->label ?? $rule->day_range_description,
            'km_range_description' => $rule->km_range_description,
            'same_vehicle_required' => $rule->same_vehicle_required,
            'same_driver_required' => $rule->same_driver_required,
            'message' => $rule->label
                ? "{$rule->label}: {$rule->discount_percentage}% off return trip"
                : "{$rule->day_range_description}: {$rule->discount_percentage}% off return trip",
        ];

        return $result;
    }

    /** Apply a return rule already loaded for a batch of search result cards. */
    public function calculateReturnTripPricingFromRules($rules, int $dayOffset, string $vehicleGroupId, float $oneWayFare, ?float $kilometers): array
    {
        $rule = $rules->first(function ($candidate) use ($kilometers) {
            $minimumKm = $candidate->km_min;
            $maximumKm = $candidate->km_max;
            if ($minimumKm !== null && ($kilometers === null || $kilometers < (float) $minimumKm)) {
                return false;
            }
            if ($maximumKm !== null && ($kilometers === null || $kilometers > (float) $maximumKm)) {
                return false;
            }

            return true;
        });

        if (!$rule) {
            $returnFare = round($oneWayFare, 2);

            return [
                'has_return_rule' => false,
                'day_offset' => $dayOffset,
                'kilometers' => $kilometers,
                'charge_percentage' => 100,
                'discount_percentage' => 0,
                'one_way_fare' => $returnFare,
                'return_fare' => $returnFare,
                'total_fare' => round($oneWayFare * 2, 2),
                'discount_amount' => 0,
                'rule_label' => null,
                'message' => 'No return discount available',
            ];
        }

        $returnFare = $rule->calculateReturnFare($oneWayFare);
        $discountAmount = $oneWayFare - $returnFare;

        return [
            'has_return_rule' => true,
            'day_offset' => $dayOffset,
            'kilometers' => $kilometers,
            'charge_percentage' => $rule->charge_percentage,
            'discount_percentage' => $rule->discount_percentage,
            'one_way_fare' => round($oneWayFare, 2),
            'return_fare' => round($returnFare, 2),
            'total_fare' => round($oneWayFare + $returnFare, 2),
            'discount_amount' => round($discountAmount, 2),
            'rule_id' => $rule->id,
            'rule_label' => $rule->label ?? $rule->day_range_description,
            'km_range_description' => $rule->km_range_description,
            'same_vehicle_required' => $rule->same_vehicle_required,
            'same_driver_required' => $rule->same_driver_required,
            'message' => $rule->label
                ? "{$rule->label}: {$rule->discount_percentage}% off return trip"
                : "{$rule->day_range_description}: {$rule->discount_percentage}% off return trip",
        ];
    }

    /**
     * Get available return rules for a service package.
     * Used for frontend to display return options to users.
     */
    public function getAvailableReturnRules(string $packageId, ?string $vehicleGroupId = null): array
    {
        $normalizedParams = app(PricingContextPolicyService::class)->normalizeCalculationParams([
            'package_id' => $packageId,
        ]);
        $packageId = $normalizedParams['package_id'] ?? $packageId;
        $servicePackage = ServicePackage::find($packageId);

        if (!$servicePackage) {
            return [
                'supports_return_trip' => false,
                'rules' => [],
            ];
        }

        $rulesQuery = $servicePackage->returnRules()
            ->active()
            ->effectiveOn()
            ->orderBy('day_offset_min')
            ->orderByDesc('priority');

        if ($vehicleGroupId) {
            $rulesQuery->where(function ($q) use ($vehicleGroupId) {
                $q->where('vehicle_group_id', $vehicleGroupId)
                    ->orWhereNull('vehicle_group_id');
            });
        } else {
            $rulesQuery->whereNull('vehicle_group_id');
        }

        $rules = $rulesQuery->get()->map(function ($rule) {
            return [
                'id' => $rule->id,
                'label' => $rule->label ?? $rule->day_range_description,
                'description' => $rule->description,
                'day_offset_min' => $rule->day_offset_min,
                'day_offset_max' => $rule->day_offset_max,
                'charge_percentage' => $rule->charge_percentage,
                'discount_percentage' => $rule->discount_percentage,
                'same_vehicle_required' => $rule->same_vehicle_required,
                'same_driver_required' => $rule->same_driver_required,
            ];
        });

        return [
            'supports_return_trip' => $rules->isNotEmpty(),
            'package_id' => $packageId,
            'package_name' => $servicePackage->name,
            'rules' => $rules,
        ];
    }

    public function confirmBooking(array $params): Booking
    {
        $this->assertGroupPricedBookingPath($params);
        $this->assertCanOverrideTripPrices($params);
        $params = $this->sanitizeCorporateRequestPayload($params);
        $params = $this->normalizeTaxiMeterBookingItems($params);
        $params = $this->normalizeCorporateEmployeeReferences($params);
        $params = $this->validateAndPricePromoDiscounts($params);

        // Pricing reads these settings. Warm database-backed cache entries
        // before opening the booking transaction so cache misses never write
        // to the cache table while booking rows are locked.
        app(WebsiteSettingsService::class)->getBookingSettings();

        $approvalDraft = !empty($params['booking_id'])
            ? Booking::with('bookingItems')->findOrFail($params['booking_id'])
            : null;
        if ($this->serviceRequiresBookingApproval($params, $approvalDraft, null)) {
            return $this->submitBookingForApproval($params);
        }

        return DB::transaction(function () use ($params) {
            $draft = $this->prepareDraftForTransition($params);
            $this->lockBookingCapacityGroups($params, $draft);
            $this->assertBookingGroupCapacityAvailable($params, $draft);
            $deferConfirmation = filter_var($params['defer_confirmation'] ?? false, FILTER_VALIDATE_BOOL);

            // 1) Calculate pricing
            $pricing = $this->calculatePricing($params);

            // 2) Extract totals
            $totals = $this->extractTotalsFromPricing($pricing);

            // 3) Create confirmed booking (booking-level data only)
            $booking = $draft ?: new Booking;

            $booking->customer_id = $this->resolveBookingCustomerId($params);
            $booking->booking_date = now();
            $this->applyCorporateBookingFields($booking, $params);
            $this->applyPortalBookingSource($booking, $params);
            $this->assignCreatingStaffAsResponsible($booking);
            $this->applyBookingPaymentFields($booking, $params);
            $this->applyRecurringBookingFields($booking, $params);

            // Booking-level metadata only
            $booking->passenger_count = $params['passenger_count'] ?? 1;
            $booking->luggage_count = $params['luggage_count'] ?? null;
            $booking->special_requirements = $params['special_requirements'] ?? null;

            $booking->pricing_snapshot = $totals['pricing_snapshot'];
            $booking->base_amount = $totals['base_amount'];
            $booking->addons_cost = $totals['addons_cost'];
            $booking->discount_amount = $totals['discount_amount'];
            $booking->tax_amount = (float) ($pricing['tax_amount'] ?? 0);
            $booking->total_estimated = $totals['total_estimated'];
            $booking->duration_metrics = $totals['duration_metrics'] ?? null;
            $booking->distance_metrics = $totals['distance_metrics'] ?? null;
            $booking->discounts = $params['applied_discounts'] ?? [];

            $booking->status = $deferConfirmation ? 'pending' : 'confirmed';
            $booking->confirmed = !$deferConfirmation;
            $booking->confirmed_at = $deferConfirmation ? null : now();
            $booking->requires_approval = false;
            $booking->approval_status = 'not_required';
            $booking->notification_sms = filter_var($params['send_confirmation_sms'] ?? false, FILTER_VALIDATE_BOOL);
            // Internal confirmation is email-silent by default. Opting in enables the
            // booking's customer email lifecycle, including this confirmation email.
            $booking->skip_all_emails = !filter_var(
                $params['send_confirmation_emails'] ?? false,
                FILTER_VALIDATE_BOOL
            );
            if ($deferConfirmation) {
                $booking->skip_all_emails = false;
            }

            if (!$deferConfirmation && method_exists(Booking::class, 'generateConfirmationNumber')) {
                $booking->confirmation_number = Booking::generateConfirmationNumber();
            }

            // Determine if multi-group booking
            $isMultiGroup = !empty($params['vehicle_groups']) && count($params['vehicle_groups']) > 1;
            $workflowParams = $params;
            unset($workflowParams['_trusted_tour_quote'], $workflowParams['_tour_itinerary_id']);

            $booking->workflow_step = $deferConfirmation ? 'pending_internal_confirmation' : 'confirmed';
            $booking->workflow_data = array_merge(is_array($booking->workflow_data) ? $booking->workflow_data : [], [
                ($deferConfirmation ? 'submitted_at' : 'confirmed_at') => now()->toISOString(),
                ($deferConfirmation ? 'submitted_by' : 'confirmed_by') => Auth::id(),
                'frontend_data' => $workflowParams,
                'is_multi_group' => $isMultiGroup,
            ]);
            $booking->workflow_data = $this->attachCorporateContactToWorkflowData(
                $booking->workflow_data,
                $params
            );

            // initialize actuals with estimated
            $booking->total_actual = $booking->total_estimated;
            $booking->save();
            if ($booking->wasRecentlyCreated) {
                app(BookingResponsibilityService::class)->notifyBookingCreated($booking);
            }
            $this->recordPortalPromoUsage($booking, $params);

            // Handle multi-group booking items creation

            // Handle multi-group booking items creation
            if ($draft) {
                // saveBookingDraft already synchronized the canonical booking items for this ID.
                $booking->bookingItems()->get()->each(function (BookingItem $item) use ($booking): void {
                    $item->status = $booking->status;
                    $item->save();
                });
                if (!empty($params['selected_addons'])) {
                    $this->syncBookingAddons($booking, $params['selected_addons']);
                }
                if (!empty($params['variable_customizations'])) {
                    $this->storeVariableCustomizations($params['variable_customizations'], $booking->id, $params['session_id'] ?? null);
                }
                $this->createBookingAssignments($booking, $params, $deferConfirmation ? 'pending' : 'active');
            } elseif (!empty($params['booking_items']) && is_array($params['booking_items'])) {
                // Angular submits every trip through the canonical booking_items
                // contract. Persist those exact selections even when confirmation
                // is performed without a previously saved draft.
                foreach ($params['booking_items'] as $itemData) {
                    $itemPricing = $pricing['items'][$itemData['id'] ?? ''] ?? $pricing;
                    $this->createSingleGroupBookingItem($booking, $itemData, $itemPricing);
                }

                if (!empty($params['selected_addons'])) {
                    $this->syncBookingAddons($booking, $params['selected_addons']);
                }
                if (!empty($params['variable_customizations'])) {
                    $this->storeVariableCustomizations($params['variable_customizations'], $booking->id, $params['session_id'] ?? null);
                }
                $this->createBookingAssignments($booking, $params, $deferConfirmation ? 'pending' : 'active');
            } elseif ($isMultiGroup) {
                $this->createMultiGroupBookingItems($booking, $params, $pricing);
                $this->createBookingAssignments($booking, $params, $deferConfirmation ? 'pending' : 'active');
            } else {
                // Handle single group booking - create booking item
                $this->createSingleGroupBookingItem($booking, $params, $pricing);

                // Legacy addon and customization handling
                if (!empty($params['selected_addons'])) {
                    $this->syncBookingAddons($booking, $params['selected_addons']);
                }
                if (!empty($params['variable_customizations'])) {
                    $this->storeVariableCustomizations($params['variable_customizations'], $booking->id, $params['session_id'] ?? null);
                }

                // Handle vehicle and driver assignments for confirmed booking
                $this->createBookingAssignments($booking, $params, $deferConfirmation ? 'pending' : 'active');
            }

            $this->syncBookingTotalsFromItems($booking);

            if (!$deferConfirmation && !$booking->skip_all_emails && method_exists($this, 'sendBookingConfirmation')) {
                $notifyInternalTeam = filter_var($params['notify_internal_team'] ?? true, FILTER_VALIDATE_BOOL);
                $this->sendBookingConfirmation($booking, $notifyInternalTeam);
            }

            if (!$deferConfirmation) {
                $this->smsAutomationService->queueBookingConfirmation(
                    $booking,
                    filter_var($params['send_confirmation_sms'] ?? false, FILTER_VALIDATE_BOOL)
                );
            }

            $this->createFutureRecurringBookings($booking, $params);

            return $booking->load(['customer', 'vehicle', 'driver', 'serviceType', 'vehicleGroup', 'bookingItems']);
        }, 3);
    }

    /**
     * Create booking items for multi-group bookings
     */
    private function createMultiGroupBookingItems(Booking $booking, array $params, array $pricing): void
    {
        if (empty($params['vehicle_groups']) || !isset($pricing['groups'])) {
            return;
        }

        $dynamicRequirements = $this->getDynamicCalculationRequirements($params);
        $baseItemMetadata = array_merge($params['metadata'] ?? [], [
            'trip_mode' => $params['trip_mode'] ?? $dynamicRequirements['trip_mode'] ?? 'fixed_route',
            'dropoff_location_required' => $dynamicRequirements['dropoff_location_required'] ?? null,
            'disable_route_preview' => $dynamicRequirements['disable_route_preview'] ?? false,
            'disable_distance_estimate' => $dynamicRequirements['disable_distance_estimate'] ?? false,
        ]);

        $vehicleGroups = $params['vehicle_groups'];
        $vehicles = $params['vehicles'] ?? [];
        $drivers = $params['drivers'] ?? [];
        $vehicleDriverAssignments = $params['vehicle_driver_assignments'] ?? [];

        foreach ($pricing['groups'] as $groupPricing) {
            $groupId = $groupPricing['group_id'];
            $quantity = $groupPricing['quantity'];

            // Find group selection data
            $groupSelection = collect($vehicleGroups)->firstWhere('id', $groupId);
            if (!$groupSelection) {
                continue;
            }

            // Get group-specific vehicles and drivers
            $groupVehicles = array_filter($vehicles, function ($vehicle) use ($groupId) {
                return $vehicle['group_id'] === $groupId;
            });

            $groupDrivers = array_filter($drivers, function ($driver) use ($groupId) {
                return !isset($driver['group_id']) || $driver['group_id'] === $groupId;
            });

            // Create booking items for each quantity of this group
            for ($i = 0; $i < $quantity; $i++) {
                // Assign specific vehicle if available
                $availableVehicles = array_values($groupVehicles);
                $assignedVehicleId = null;
                if (!empty($availableVehicles) && isset($availableVehicles[$i])) {
                    $assignedVehicleId = $availableVehicles[$i]['id'];
                }

                // Assign driver based on vehicle-driver assignments
                $assignedDriverId = null;
                if ($assignedVehicleId) {
                    foreach ($vehicleDriverAssignments as $assignment) {
                        if ($assignment['vehicle_id'] === $assignedVehicleId) {
                            $assignedDriver = collect($groupDrivers)->firstWhere('id', $assignment['driver_id']);
                            if ($assignedDriver) {
                                $assignedDriverId = $assignedDriver['id'];
                            }
                            break;
                        }
                    }
                }

                // Extract location coordinates
                $pickupLocation = $params['pickup_location'] ?? null;
                $dropoffLocation = $params['dropoff_location'] ?? null;

                $pickupLatitude = null;
                $pickupLongitude = null;
                $pickupLandmark = null;
                $dropoffLatitude = null;
                $dropoffLongitude = null;
                $dropoffLandmark = null;

                if (is_array($pickupLocation)) {
                    $pickupLatitude = $pickupLocation['latitude'] ?? $pickupLocation['lat'] ?? null;
                    $pickupLongitude = $pickupLocation['longitude'] ?? $pickupLocation['lng'] ?? null;
                    $pickupLandmark = $pickupLocation['landmark'] ?? $pickupLocation['name'] ?? null;
                }

                if (is_array($dropoffLocation)) {
                    $dropoffLatitude = $dropoffLocation['latitude'] ?? $dropoffLocation['lat'] ?? null;
                    $dropoffLongitude = $dropoffLocation['longitude'] ?? $dropoffLocation['lng'] ?? null;
                    $dropoffLandmark = $dropoffLocation['landmark'] ?? $dropoffLocation['name'] ?? null;
                }

                $bookingItem = BookingItem::create([
                    'booking_id' => $booking->id,
                    'vehicle_group_id' => $groupId,
                    'service_type_id' => $params['service_type'] ?? $params['service_type_id'] ?? null,
                    'vehicle_id' => $assignedVehicleId,
                    'driver_id' => $assignedDriverId,
                    'quantity' => 1, // Each item represents 1 unit
                    'unit_price' => $groupPricing['base_pricing']['total_amount'] ?? 0,
                    'total_price' => $groupPricing['base_pricing']['total_amount'] ?? 0,
                    'from_date' => $params['from_date'] ?? null,
                    'to_date' => $params['to_date'] ?? null,
                    'from_time' => $params['from_time'] ?? null,
                    'to_time' => $params['to_time'] ?? null,
                    'pickup_location' => $pickupLocation,
                    'dropoff_location' => $dropoffLocation,
                    'pickup_latitude' => $pickupLatitude,
                    'pickup_longitude' => $pickupLongitude,
                    'pickup_landmark' => $pickupLandmark,
                    'dropoff_latitude' => $dropoffLatitude,
                    'dropoff_longitude' => $dropoffLongitude,
                    'dropoff_landmark' => $dropoffLandmark,
                    'is_self_driven' => $params['is_self_driven'] ?? false,
                    'duration_days' => $groupPricing['duration']['days'] ?? 0,
                    'duration_hours' => (int) ceil($groupPricing['duration']['hours'] ?? 0),
                    'duration_minutes' => $groupPricing['duration']['minutes']
                        ?? (int) round(($groupPricing['duration']['hours'] ?? 0) * 60),
                    'currency' => $groupPricing['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency(),
                    'exchange_rate' => (string) $this->getPricingExchangeRate($groupPricing, $groupPricing['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency()),
                    'status' => 'confirmed',
                    'requires_approval' => $groupPricing['requires_approval'] ?? false,
                    'approved_at' => ($groupPricing['requires_approval'] ?? false) ? null : now(),
                    'approved_by' => ($groupPricing['requires_approval'] ?? false) ? null : Auth::id(),
                    'item_type' => 'vehicle_group',
                ]);

                // Update additional JSON fields after creation
                $bookingItem->update([
                    'pricing_breakdown' => [
                        'base_pricing' => $groupPricing['base_pricing'] ?? [],
                        'addons_pricing' => $groupPricing['addons_pricing'] ?? [],
                        'summary' => $groupPricing['summary'] ?? [],
                        'calculations' => $groupPricing['calculations'] ?? [],
                    ],
                    'addons' => $groupPricing['addons_pricing']['breakdown'] ?? [],
                    'customizations' => $groupPricing['applied_customizations'] ?? [],
                    'discounts' => [], // Can be implemented later for group-specific discounts
                    'metadata' => array_merge($baseItemMetadata, [
                        'group_info' => $groupPricing['group_info'] ?? [],
                        'vehicle_details' => $availableVehicles[$i] ?? null,
                        'driver_details' => $assignedDriverId ? collect($groupDrivers)->firstWhere('id', $assignedDriverId) : null,
                        'assignment_index' => $i,
                        // Persist distance/duration details so emails and audits have canonical data
                        'distance_details' => $groupPricing['distance_details'] ?? $groupPricing['base_pricing']['distance_details'] ?? null,
                        'calculation_type' => $groupPricing['distance_details']['calculation_type'] ?? null,
                        'effective_days' => $groupPricing['distance_details']['effective_days'] ?? null,
                        'journey_duration_seconds' => $groupPricing['distance_details']['journey_duration_seconds'] ?? null,
                    ]),
                ]);

            }
        }
    }

    /**
     * Create a single booking item for single-group bookings
     */
    private function createSingleGroupBookingItem(
        Booking $booking,
        array $params,
        array $pricing,
        ?BookingItem $bookingItem = null
    ): BookingItem
    {
        $dynamicRequirements = $this->getDynamicCalculationRequirements($params);
        $itemMetadata = array_merge($params['metadata'] ?? [], [
            'trip_mode' => $params['trip_mode'] ?? $dynamicRequirements['trip_mode'] ?? 'fixed_route',
            'service_package_id' => $params['service_package_id'] ?? $params['package_id'] ?? null,
            'dropoff_location_required' => $dynamicRequirements['dropoff_location_required'] ?? null,
            'disable_route_preview' => $dynamicRequirements['disable_route_preview'] ?? false,
            'disable_distance_estimate' => $dynamicRequirements['disable_distance_estimate'] ?? false,
        ]);

        // Extract location data
        $pickupLocation = $params['pickup_location'] ?? null;
        $dropoffLocation = $params['dropoff_location'] ?? null;

        // Extract coordinates from location arrays if available
        $pickupLatitude = null;
        $pickupLongitude = null;
        $pickupLandmark = null;
        $dropoffLatitude = null;
        $dropoffLongitude = null;
        $dropoffLandmark = null;

        if (is_array($pickupLocation)) {
            $pickupLatitude = $pickupLocation['latitude'] ?? $pickupLocation['lat'] ?? null;
            $pickupLongitude = $pickupLocation['longitude'] ?? $pickupLocation['lng'] ?? null;
            $pickupLandmark = $pickupLocation['landmark'] ?? $pickupLocation['name'] ?? null;
        }

        if (is_array($dropoffLocation)) {
            $dropoffLatitude = $dropoffLocation['latitude'] ?? $dropoffLocation['lat'] ?? null;
            $dropoffLongitude = $dropoffLocation['longitude'] ?? $dropoffLocation['lng'] ?? null;
            $dropoffLandmark = $dropoffLocation['landmark'] ?? $dropoffLocation['name'] ?? null;
        }

        $calculatedTotal = (float) ($pricing['total_amount'] ?? $booking->total_estimated ?? 0);
        $overrideAttributes = $this->resolveItemPriceOverride($params, $calculatedTotal, $bookingItem, $pricing['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency());
        $itemAttributes = [
            'booking_id' => $booking->id,
            'vehicle_group_id' => $params['vehicle_group_id'] ?? null,
            'vehicle_class_id' => ($params['pricing_basis'] ?? null) === 'vehicle_class' ? ($params['vehicle_class_id'] ?? null) : null,
            'pricing_basis' => ($params['pricing_basis'] ?? null) === 'vehicle_class' ? 'vehicle_class' : 'vehicle_group',
            'service_type_id' => $params['service_type'] ?? $params['service_type_id'] ?? null,
            'vehicle_id' => $params['vehicle_id'] ?? null,
            'driver_id' => $params['driver_id'] ?? null,
            'quantity' => 1,
            'unit_price' => $overrideAttributes['effective_price'],
            'total_price' => $overrideAttributes['effective_price'],
            'from_date' => $params['from_date'] ?? null,
            'to_date' => $params['to_date'] ?? null,
            'from_time' => $params['from_time'] ?? null,
            'to_time' => $params['to_time'] ?? null,
            'pickup_location' => $pickupLocation,
            'dropoff_location' => $dropoffLocation,
            'pickup_latitude' => $pickupLatitude,
            'pickup_longitude' => $pickupLongitude,
            'pickup_landmark' => $pickupLandmark,
            'dropoff_latitude' => $dropoffLatitude,
            'dropoff_longitude' => $dropoffLongitude,
            'dropoff_landmark' => $dropoffLandmark,
            'is_self_driven' => $params['is_self_driven'] ?? false,
            'duration_days' => $pricing['duration']['days'] ?? 0,
            'duration_hours' => (int) ceil($pricing['duration']['hours'] ?? 0),
            'duration_minutes' => $pricing['duration']['minutes']
                ?? (int) round(($pricing['duration']['hours'] ?? 0) * 60),
            'currency' => $pricing['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency(),
            'exchange_rate' => (string) $this->getPricingExchangeRate($pricing, $pricing['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency()),
            'status' => $booking->status ?? 'confirmed',
            'requires_approval' => $booking->requires_approval ?? false,
            'approved_at' => $booking->confirmed_at,
            'approved_by' => Auth::id(),
            'item_type' => ($params['pricing_basis'] ?? null) === 'vehicle_class' ? 'vehicle_class' : 'vehicle_group',
            'pricing_breakdown' => $pricing['breakdown'] ?? [],
            'addons' => $pricing['addons'] ?? [],
            'customizations' => $params['variable_customizations'] ?? [],
            'discounts' => $params['applied_discounts'] ?? [],
            'metadata' => array_merge($itemMetadata, [
                'distance_details' => $pricing['distance_details'] ?? null,
                'calculation_type' => $pricing['calculation_type'] ?? null,
                'package_info' => $pricing['package_info'] ?? null,
                ...(($params['pricing_basis'] ?? null) === 'vehicle_class' && is_array($pricing['pricing_snapshot'] ?? null)
                    ? ['pricing_snapshot' => $pricing['pricing_snapshot']]
                    : []),
            ]),
        ];

        $previousPrice = $bookingItem ? (float) $bookingItem->total_price : $calculatedTotal;
        $previousCurrency = $bookingItem?->currency ?: $itemAttributes['currency'];
        $itemAttributes = array_merge($itemAttributes, $overrideAttributes['columns']);
        if ($bookingItem) {
            if ($bookingItem->trashed()) {
                $bookingItem->restore();
            }
            $bookingItem->update($itemAttributes);
        } else {
            $bookingItem = BookingItem::create($itemAttributes);
        }

        $this->recordItemPriceOverride($bookingItem, $previousPrice, $overrideAttributes, $previousCurrency);

        return $bookingItem;
    }

    private function assertCanOverrideTripPrices(array $params): void
    {
        $bookingId = $params['booking_id'] ?? null;
        $hasPriceOverride = collect($params['booking_items'] ?? [])->contains(function ($item) use ($bookingId): bool {
            if (!is_array($item) || !array_key_exists('final_price', $item) || $item['final_price'] === null || $item['final_price'] === '') {
                return false;
            }

            if ($bookingId && !empty($item['id'])) {
                $existing = BookingItem::query()
                    ->where('booking_id', $bookingId)
                    ->whereKey($item['id'])
                    ->first();
                if ($existing && abs((float) $existing->total_price - (float) $item['final_price']) < 0.01) {
                    return false;
                }
            }

            return true;
        });

        if ($hasPriceOverride && !Gate::allows('bookings.price_override')) {
            throw new AuthorizationException('You do not have permission to change trip prices.');
        }
    }

    private function withoutOriginalPriceFields(array $values): array
    {
        foreach ($values as $key => $value) {
            if (preg_match('/(^original_|_original_|price_before_|calculated_(price|base))/', (string) $key)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->withoutOriginalPriceFields($value);
            }
        }

        return $values;
    }

    private function resolveItemPriceOverride(array $itemData, float $calculatedPrice, ?BookingItem $existing = null, ?string $currency = null): array
    {
        $hasSubmittedPrice = array_key_exists('final_price', $itemData) && $itemData['final_price'] !== null && $itemData['final_price'] !== '';
        if ($hasSubmittedPrice && (!is_scalar($itemData['final_price']) || !is_numeric($itemData['final_price']))) {
            throw ValidationException::withMessages(['booking_items' => 'Every trip final price must be a valid number.']);
        }
        $currency = strtoupper(trim((string) ($currency ?: $existing?->currency ?: $this->currencyService->getBookingBaseCurrency())));
        $calculatedPrice = $this->currencyService->roundAmount($calculatedPrice, $currency);
        $effectivePrice = $hasSubmittedPrice
            ? $this->currencyService->roundAmount((float) $itemData['final_price'], $currency)
            : ($existing?->price_override_amount !== null ? $this->currencyService->roundAmount((float) $existing->price_override_amount, $currency) : $calculatedPrice);

        if ($effectivePrice < 0) {
            throw ValidationException::withMessages(['booking_items' => 'Trip final prices cannot be negative.']);
        }

        $isOverride = abs($effectivePrice - $calculatedPrice) > 0.00000001;
        $reason = trim((string) ($itemData['price_adjustment_reason'] ?? ($existing?->price_override_reason ?? '')));
        if (mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['booking_items' => 'Trip price change reasons cannot exceed 500 characters.']);
        }
        if ($isOverride && $reason === '') {
            throw ValidationException::withMessages(['booking_items' => 'A reason is required for every changed trip price.']);
        }

        return [
            'effective_price' => $effectivePrice,
            'calculated_price' => $calculatedPrice,
            'reason' => $isOverride ? $reason : null,
            'changed' => $isOverride && $hasSubmittedPrice && (!$existing || abs($this->currencyService->roundAmount((float) $existing->total_price, $currency) - $effectivePrice) > 0.00000001),
            'columns' => [
                'price_override_amount' => $isOverride ? $effectivePrice : null,
                'price_override_reason' => $isOverride ? $reason : null,
                'price_overridden_by' => $isOverride ? Auth::id() : null,
                'price_overridden_at' => $isOverride ? now() : null,
            ],
        ];
    }

    private function recordItemPriceOverride(BookingItem $item, float $previousPrice, array $override, ?string $previousCurrency = null): void
    {
        if (!$override['changed']) {
            return;
        }

        BookingActivity::create([
            'booking_id' => $item->booking_id,
            'booking_item_id' => $item->id,
            'event_key' => 'trip_price_changed',
            'channel' => 'system',
            'result_status' => 'completed',
            'source' => 'portal',
            'title' => 'Trip price changed',
            'detail' => $override['reason'],
            'idempotency_key' => 'trip-price-' . Str::uuid(),
            'meta' => [
                'previous_price' => $this->currencyService->roundAmount($previousPrice, $previousCurrency ?: $item->currency ?: $this->currencyService->getBookingBaseCurrency()),
                'calculated_price' => $override['calculated_price'],
                'final_price' => $override['effective_price'],
                'changed_by' => Auth::id(),
                'changed_by_name' => trim((string) (Auth::user()?->full_name ?: Auth::user()?->email)),
                'currency' => $item->currency ?: $this->currencyService->getBookingBaseCurrency(),
                'previous_currency' => $previousCurrency ?: $item->currency ?: $this->currencyService->getBookingBaseCurrency(),
            ],
            'event_at' => now(),
        ]);
    }

    private function syncBookingTotalsFromItems(Booking $booking): void
    {
        $total = (float) $booking->bookingItems()
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('total_price');

        $booking->forceFill([
            'base_amount' => $total,
            'total_estimated' => $total,
            'total_actual' => $total,
        ])->save();
    }

    /**
     * Create assignments for individual booking items
     */
    public function updateBooking(string $bookingId, array $params, array $changeAnalytics): Booking
    {
        $this->assertCanOverrideTripPrices($params);

        return app(BookingHistoryService::class)->withReasonContext(
            isset($params['change_reason']) && is_string($params['change_reason']) ? $params['change_reason'] : null,
            fn () => DB::transaction(function () use ($bookingId, $params) {

            $booking = Booking::with(['bookingItems', 'bookingAddons', 'variableCustomizations'])->lockForUpdate()->findOrFail($bookingId);
            $this->lockBookingCapacityGroups($params, $booking);
            $original = $booking->replicate();
            $originalItemAttributes = BookingItem::withTrashed()->where('booking_id', $booking->id)
                ->get()->keyBy('id')->map(fn(BookingItem $item) => $item->getAttributes())->all();

            // 1) Include booking_id in params for edit-mode customizations
            $params['booking_id'] = $bookingId;
            $params = $this->validateAndPricePromoDiscounts($params);
            $this->assertBookingGroupCapacityAvailable($params, $booking);

            // 2) Update booking-level fields
            $booking->customer_id = $this->resolveBookingCustomerId($params, $booking);
            $booking->passenger_count = $params['passenger_count'] ?? $booking->passenger_count;
            $booking->luggage_count = $params['luggage_count'] ?? $booking->luggage_count;
            $booking->special_requirements = $params['special_requirements'] ?? $booking->special_requirements;
            $this->applyCorporateBookingFields($booking, $params);
            $this->applyBookingPaymentFields($booking, $params);

            // Optional user-provided meta
            if (array_key_exists('override_reasons', $params)) {
                $booking->override_reasons = $params['override_reasons'] ?? [];
                $booking->has_overrides = !empty($booking->override_reasons);
            }
            if (array_key_exists('review_notes', $params)) {
                $booking->review_notes = $params['review_notes'];
            }
            if (array_key_exists('corporate_contact', $params)) {
                $booking->workflow_data = $this->attachCorporateContactToWorkflowData(
                    is_array($booking->workflow_data) ? $booking->workflow_data : [],
                    $params
                );
            }
            if (array_key_exists('applied_discounts', $params)) {
                $booking->discounts = is_array($params['applied_discounts']) ? $params['applied_discounts'] : [];
            }

            // 3) Handle booking items (NEW: support for multiple items with addons per item)
            if (array_key_exists('booking_items', $params) && is_array($params['booking_items'])) {
                $existingBookingItems = BookingItem::withTrashed()
                    ->where('booking_id', $booking->id)
                    ->get()
                    ->keyBy(fn(BookingItem $item) => (string) $item->id);
                $retainedBookingItemIds = [];

                $totalBaseAmount = 0;
                $totalAddonsCost = 0;
                $totalDiscountAmount = 0;
                $totalEstimated = 0;

                // Create new booking items with their addons
                foreach ($params['booking_items'] as $itemData) {

                    // IMPORTANT: When a specific vehicle is selected, we should use the vehicle_group_id
                    // that was originally selected in the UI, NOT the vehicle's actual vehicle_group_id.
                    // This is because the user explicitly chose a vehicle group for pricing purposes,
                    // and selecting a specific vehicle is just for assignment, not for changing pricing.
                    $vehicleGroupId = $itemData['vehicle_group_id'];

                    // Only resolve vehicle_group_id if it's missing but vehicle_id is present
                    if (empty($vehicleGroupId) && !empty($itemData['vehicle_id'])) {
                        $vehicle = Vehicle::find($itemData['vehicle_id']);
                        if ($vehicle && $vehicle->vehicle_group_id) {
                            $vehicleGroupId = $vehicle->vehicle_group_id;
                        }
                    } elseif (!empty($itemData['vehicle_id'])) {
                        // Log when we're keeping the original vehicle_group_id despite having a vehicle_id
                    }

                    // Calculate pricing for this item - USE THE SELECTED vehicle_group_id
                    // Pass vehicle_id for saved-location distance calculations; pricing still uses vehicle_group_id.
                    $itemPricingParams = [
                        'service_type' => $itemData['service_type_id'] ?? $itemData['service_type'],
                        'vehicle_group_id' => $vehicleGroupId, // Use the selected vehicle_group_id for pricing
                        'vehicle_id' => $itemData['vehicle_id'] ?? null, // Used only for saved-location distance calculation.
                        'from_date' => $itemData['from_date'],
                        'to_date' => $itemData['to_date'],
                        'from_time' => $itemData['from_time'] ?? null,
                        'to_time' => $itemData['to_time'] ?? null,
                        'pickup_location' => $itemData['pickup_location'] ?? null,
                        'dropoff_location' => $itemData['dropoff_location'] ?? null,
                        'corporate_account_id' => $params['corporate_account_id'] ?? null,
                        'is_corporate_booking' => $params['is_corporate_booking'] ?? false,
                        'pricing_context' => $params['pricing_context'] ?? null,
                        'is_self_driven' => $itemData['is_self_driven'] ?? false,
                        'selected_addons' => $itemData['addons'] ?? [],
                        'service_package_id' => $itemData['service_package_id']
                            ?? $itemData['package_id']
                            ?? data_get($itemData, 'metadata.service_package_id')
                            ?? data_get($itemData, 'metadata.package_id'),
                        'slab_definition_id' => $itemData['slab_definition_id']
                            ?? data_get($itemData, 'metadata.slab_definition_id'),
                        'booking_id' => $bookingId,
                        'include_tax' => $params['include_tax'] ?? false,
                        'preserve_custom_pricing' => $params['preserve_custom_pricing'] ?? false,
                        'variable_customizations' => $params['variable_customizations'] ?? [],
                    ];

                    $itemPricing = $this->calculatePricing($itemPricingParams);
                    $extraKm = min(10000, max(0, (int) ($itemData['extra_km'] ?? data_get($itemData, 'metadata.extra_km', 0))));
                    $serviceCode = strtolower((string) ($this->resolveCalculationServiceType($itemPricingParams['service_type'], $itemPricingParams)?->code ?? ''));
                    $extraKmRate = (float) data_get($itemPricing, 'distance_details.extra_km_price', data_get($itemPricing, 'base_pricing.distance_details.extra_km_price', 0));
                    if (
                        $extraKm > 0
                        && empty($itemData['is_tour'])
                        && !str_contains($serviceCode, 'tour')
                        && VehiclePricingSlabDefinition::query()
                            ->forServiceType((string) $itemPricingParams['service_type'])
                            ->active()
                            ->exists()
                        && $extraKmRate > 0
                    ) {
                        $extraKmCharge = round($extraKm * $extraKmRate, 2);
                        $itemPricing['base_pricing']['total_amount'] = (float) ($itemPricing['base_pricing']['total_amount'] ?? 0) + $extraKmCharge;
                        $itemPricing['summary']['subtotal'] = (float) ($itemPricing['summary']['subtotal'] ?? 0) + $extraKmCharge;
                        $itemPricing['summary']['total'] = (float) ($itemPricing['summary']['total'] ?? 0) + $extraKmCharge;
                        if (isset($itemPricing['final_breakdown']['final_amount'])) {
                            $itemPricing['final_breakdown']['final_amount'] += $extraKmCharge;
                        }
                        $itemPricing['distance_details'] ??= $itemPricing['base_pricing']['distance_details'] ?? [];
                        $itemPricing['distance_details']['extra_km_selected'] = $extraKm;
                        $itemPricing['distance_details']['extra_km_charge'] = $extraKmCharge;
                        $itemPricing['distance_details']['extra_km_price'] = $extraKmRate;
                    }
                    $itemTotals = $this->extractTotalsFromPricing($itemPricing);

                    // Extract location data
                    $pickupLocation = $itemData['pickup_location'] ?? null;
                    $dropoffLocation = $itemData['dropoff_location'] ?? null;

                    $pickupLatitude = null;
                    $pickupLongitude = null;
                    $pickupLandmark = null;
                    $dropoffLatitude = null;
                    $dropoffLongitude = null;
                    $dropoffLandmark = null;

                    if (is_array($pickupLocation)) {
                        $pickupLatitude = $pickupLocation['latitude'] ?? $pickupLocation['lat'] ?? null;
                        $pickupLongitude = $pickupLocation['longitude'] ?? $pickupLocation['lng'] ?? null;
                        $pickupLandmark = $pickupLocation['landmark'] ?? $pickupLocation['name'] ?? null;
                    }

                    if (is_array($dropoffLocation)) {
                        $dropoffLatitude = $dropoffLocation['latitude'] ?? $dropoffLocation['lat'] ?? null;
                        $dropoffLongitude = $dropoffLocation['longitude'] ?? $dropoffLocation['lng'] ?? null;
                        $dropoffLandmark = $dropoffLocation['landmark'] ?? $dropoffLocation['name'] ?? null;
                    }

                    // Log what we're about to save

                    $itemAttributes = [
                        'booking_id' => $booking->id,
                        'service_type_id' => $itemData['service_type_id'] ?? $itemData['service_type'],
                        'vehicle_group_id' => $vehicleGroupId, // Use resolved vehicle_group_id
                        'vehicle_id' => $itemData['vehicle_id'] ?? null,
                        'driver_id' => $itemData['driver_id'] ?? null,
                        'quantity' => 1,
                        'unit_price' => $itemTotals['base_amount'],
                        'total_price' => $itemTotals['total_estimated'],
                        'from_date' => $itemData['from_date'],
                        'to_date' => $itemData['to_date'],
                        'from_time' => $itemData['from_time'] ?? null,
                        'to_time' => $itemData['to_time'] ?? null,
                        'pickup_location' => $pickupLocation,
                        'dropoff_location' => $dropoffLocation,
                        'pickup_latitude' => $pickupLatitude,
                        'pickup_longitude' => $pickupLongitude,
                        'pickup_landmark' => $pickupLandmark,
                        'dropoff_latitude' => $dropoffLatitude,
                        'dropoff_longitude' => $dropoffLongitude,
                        'dropoff_landmark' => $dropoffLandmark,
                        'is_self_driven' => $itemData['is_self_driven'] ?? false,
                        'currency' => $itemTotals['currency'] ?? $itemData['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency(),
                        'exchange_rate' => (string) $this->getPricingExchangeRate($itemTotals['pricing_snapshot'] ?? $itemPricing, $itemTotals['currency'] ?? $itemData['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency()),
                        'status' => $booking->status,
                        'item_type' => 'vehicle_group',
                        'pricing_breakdown' => $itemTotals['pricing_snapshot'] ?? [],
                        'addons' => $itemData['addons'] ?? [], // Store addons per item
                        'customizations' => $itemData['customizations'] ?? [],
                        'discounts' => $itemData['discounts'] ?? [],
                        'metadata' => array_merge(
                            is_array($itemData['metadata'] ?? null) ? $itemData['metadata'] : [],
                            [
                                'extra_km' => $extraKm,
                                'extra_km_rate' => $extraKmRate,
                                'extra_km_total' => $extraKm > 0 ? round($extraKm * $extraKmRate, 2) : 0,
                                'distance_details' => $itemPricing['distance_details'] ?? data_get($itemPricing, 'base_pricing.distance_details'),
                                'service_package_id' => $itemPricingParams['service_package_id']
                                    ?? data_get($itemPricing, 'calculation_metadata.runtime_context.package_id'),
                                'slab_definition_id' => data_get($itemPricing, 'calculation_metadata.runtime_context.slab_definition_id'),
                                'package_info' => $itemPricing['package_info'] ?? null,
                            ]
                        ),
                    ];

                    $submittedItemId = !empty($itemData['id'])
                        ? (string) $itemData['id']
                        : null;
                    $bookingItem = $submittedItemId
                        ? $existingBookingItems->get($submittedItemId)
                        : null;

                    $overrideAttributes = $this->resolveItemPriceOverride(
                        $itemData,
                        (float) $itemTotals['total_estimated'],
                        $bookingItem,
                        $itemTotals['currency'] ?? $itemData['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency()
                    );
                    $previousPrice = $bookingItem
                        ? (float) $bookingItem->total_price
                        : (float) $itemTotals['total_estimated'];
                    $previousCurrency = $bookingItem?->currency ?: $itemAttributes['currency'];
                    $itemAttributes['unit_price'] = $overrideAttributes['effective_price'];
                    $itemAttributes['total_price'] = $overrideAttributes['effective_price'];
                    $itemAttributes = array_merge($itemAttributes, $overrideAttributes['columns']);

                    if ($bookingItem && ($bookingItem->approved_at || $bookingItem->dispatch()->exists())) {
                        $lockedPackageId = data_get($bookingItem->metadata, 'service_package_id')
                            ?? data_get($bookingItem->metadata, 'package_info.id');
                        $requestedPackageId = $itemPricingParams['service_package_id'] ?? null;
                        if ($lockedPackageId && (string) $requestedPackageId !== (string) $lockedPackageId) {
                            throw new \DomainException('The selected package is locked after approval or dispatch.');
                        }
                    }

                    if ($bookingItem) {
                        if ($bookingItem->trashed()) {
                            $bookingItem->restore();
                        }
                        $bookingItem->update($itemAttributes);
                    } else {
                        $bookingItem = BookingItem::create($itemAttributes);
                    }

                    $this->recordItemPriceOverride($bookingItem, $previousPrice, $overrideAttributes, $previousCurrency);

                    $retainedBookingItemIds[] = (string) $bookingItem->id;

                    // Accumulate totals
                    $totalBaseAmount += $overrideAttributes['effective_price'];
                    $totalAddonsCost += $itemTotals['addons_cost'];
                    $totalDiscountAmount += $itemTotals['discount_amount'];
                    $totalEstimated += $overrideAttributes['effective_price'];
                }

                $booking->bookingItems()
                    ->when(
                        $retainedBookingItemIds !== [],
                        fn($query) => $query->whereNotIn('id', $retainedBookingItemIds)
                    )
                    ->get()->each(fn (BookingItem $item) => $item->delete());
                $booking->unsetRelation('bookingItems');

                // Booking-level discounts are separate from per-item pricing.
                // Preserve them when an edit payload contains trips but the
                // discount was not attached to an individual booking item.
                $bookingLevelDiscount = 0.0;
                foreach ((array) ($params['applied_discounts'] ?? []) as $discount) {
                    if (!is_array($discount)) {
                        continue;
                    }
                    $explicitAmount = $discount['calculated_amount'] ?? $discount['discount_amount'] ?? null;
                    if (is_numeric($explicitAmount)) {
                        $bookingLevelDiscount += max(0, (float) $explicitAmount);

                        continue;
                    }
                    $value = max(0, (float) ($discount['value'] ?? 0));
                    $method = strtolower((string) ($discount['method'] ?? 'fixed'));
                    $bookingLevelDiscount += $method === 'percentage'
                        ? ($totalEstimated * min(100, $value) / 100)
                        : $value;
                }
                $bookingLevelDiscount = min($totalEstimated, $bookingLevelDiscount);
                $totalDiscountAmount += $bookingLevelDiscount;
                $totalEstimated = max(0, $totalEstimated - $bookingLevelDiscount);
                $taxAmount = filter_var($params['include_tax'] ?? false, FILTER_VALIDATE_BOOL)
                    ? (float) ($params['tax_amount'] ?? 0)
                    : 0;
                if ($taxAmount <= 0 && filter_var($params['include_tax'] ?? false, FILTER_VALIDATE_BOOL)) {
                    $taxSettings = app(WebsiteSettingsService::class);
                    $taxRate = (float) ($taxSettings->get('tax_rate') ?? config('booking.tax.rate', 0.18));
                    $taxRate = max(0, min(1, $taxRate > 1 ? $taxRate / 100 : $taxRate));
                    if ($taxRate > 0 && filter_var($taxSettings->get('tax_enabled', config('booking.tax.enabled', true)), FILTER_VALIDATE_BOOL)) {
                        $taxAmount = round($totalEstimated * $taxRate, 2);
                    }
                }
                $totalEstimated += $taxAmount;

                // Update booking totals
                $booking->base_amount = $totalBaseAmount;
                $booking->addons_cost = $totalAddonsCost;
                $booking->discount_amount = $totalDiscountAmount;
                $booking->tax_amount = $taxAmount;
                $booking->total_estimated = $totalEstimated;
                $booking->pricing_snapshot = [
                    'items_count' => count($params['booking_items']),
                    'total_base' => $totalBaseAmount,
                    'total_addons' => $totalAddonsCost,
                    'total_discount' => $totalDiscountAmount,
                    'tax_amount' => $taxAmount,
                    'total' => $totalEstimated,
                ];
            }
            // Legacy support: single item update (backward compatibility)
            elseif (
                array_key_exists('vehicle_id', $params) ||
                array_key_exists('driver_id', $params) ||
                array_key_exists('service_type', $params) ||
                array_key_exists('service_type_id', $params) ||
                array_key_exists('vehicle_group_id', $params) ||
                array_key_exists('from_date', $params) ||
                array_key_exists('to_date', $params) ||
                array_key_exists('pickup_location', $params) ||
                array_key_exists('dropoff_location', $params)
            ) {

                // Recalculate pricing using the same flat payload
                $pricing = $this->calculatePricing($params);
                $totals = $this->extractTotalsFromPricing($pricing);

                // Update booking totals
                $booking->pricing_snapshot = $totals['pricing_snapshot'];
                $booking->base_amount = $totals['base_amount'];
                $booking->addons_cost = $totals['addons_cost'];
                $booking->discount_amount = $totals['discount_amount'];
                $booking->tax_amount = (float) ($pricing['tax_amount'] ?? 0);
                $booking->total_estimated = $totals['total_estimated'];
                if (array_key_exists('booking_items', $params)) {
                    $booking->tax_amount = (float) ($booking->pricing_snapshot['tax_amount'] ?? 0);
                }
                $booking->duration_metrics = $totals['duration_metrics'] ?? $booking->duration_metrics;
                $booking->distance_metrics = $totals['distance_metrics'] ?? $booking->distance_metrics;
                $booking->discounts = $params['applied_discounts'] ?? ($booking->discounts ?? []);

                // Update primary booking item or create if doesn't exist
                $primaryItem = $booking->bookingItems()->first();

                // Extract location data
                $pickupLocation = $params['pickup_location'] ?? ($primaryItem?->pickup_location ?? null);
                $dropoffLocation = $params['dropoff_location'] ?? ($primaryItem?->dropoff_location ?? null);

                $pickupLatitude = null;
                $pickupLongitude = null;
                $pickupLandmark = null;
                $dropoffLatitude = null;
                $dropoffLongitude = null;
                $dropoffLandmark = null;

                if (is_array($pickupLocation)) {
                    $pickupLatitude = $pickupLocation['latitude'] ?? $pickupLocation['lat'] ?? ($primaryItem?->pickup_latitude ?? null);
                    $pickupLongitude = $pickupLocation['longitude'] ?? $pickupLocation['lng'] ?? ($primaryItem?->pickup_longitude ?? null);
                    $pickupLandmark = $pickupLocation['landmark'] ?? $pickupLocation['name'] ?? ($primaryItem?->pickup_landmark ?? null);
                }

                if (is_array($dropoffLocation)) {
                    $dropoffLatitude = $dropoffLocation['latitude'] ?? $dropoffLocation['lat'] ?? ($primaryItem?->dropoff_latitude ?? null);
                    $dropoffLongitude = $dropoffLocation['longitude'] ?? $dropoffLocation['lng'] ?? ($primaryItem?->dropoff_longitude ?? null);
                    $dropoffLandmark = $dropoffLocation['landmark'] ?? $dropoffLocation['name'] ?? ($primaryItem?->dropoff_landmark ?? null);
                }

                // Get addons for this item
                $itemAddons = $params['selected_addons'] ?? [];

                if ($primaryItem) {
                    // Update existing item
                    $primaryItem->update([
                        'service_type_id' => $params['service_type'] ?? $params['service_type_id'] ?? $primaryItem->service_type_id,
                        'vehicle_id' => $params['vehicle_id'] ?? $primaryItem->vehicle_id,
                        'driver_id' => $params['driver_id'] ?? $primaryItem->driver_id,
                        'vehicle_group_id' => $params['vehicle_group_id'] ?? $primaryItem->vehicle_group_id,
                        'from_date' => $params['from_date'] ?? $primaryItem->from_date,
                        'to_date' => $params['to_date'] ?? $primaryItem->to_date,
                        'from_time' => $params['from_time'] ?? $primaryItem->from_time,
                        'to_time' => $params['to_time'] ?? $primaryItem->to_time,
                        'pickup_location' => $pickupLocation,
                        'dropoff_location' => $dropoffLocation,
                        'pickup_latitude' => $pickupLatitude ?? $primaryItem->pickup_latitude,
                        'pickup_longitude' => $pickupLongitude ?? $primaryItem->pickup_longitude,
                        'pickup_landmark' => $pickupLandmark ?? $primaryItem->pickup_landmark,
                        'dropoff_latitude' => $dropoffLatitude ?? $primaryItem->dropoff_latitude,
                        'dropoff_longitude' => $dropoffLongitude ?? $primaryItem->dropoff_longitude,
                        'dropoff_landmark' => $dropoffLandmark ?? $primaryItem->dropoff_landmark,
                        'is_self_driven' => $params['is_self_driven'] ?? $primaryItem->is_self_driven,
                        'unit_price' => $totals['base_amount'],
                        'total_price' => $totals['total_estimated'],
                        'status' => $booking->status,
                        'addons' => $itemAddons, // Store addons in item
                    ]);
                } else {
                    // Create new booking item
                    BookingItem::create([
                        'booking_id' => $booking->id,
                        'service_type_id' => $params['service_type'] ?? $params['service_type_id'] ?? null,
                        'vehicle_group_id' => $params['vehicle_group_id'] ?? null,
                        'vehicle_id' => $params['vehicle_id'] ?? null,
                        'driver_id' => $params['driver_id'] ?? null,
                        'quantity' => 1,
                        'unit_price' => $totals['base_amount'],
                        'total_price' => $totals['total_estimated'],
                        'from_date' => $params['from_date'] ?? null,
                        'to_date' => $params['to_date'] ?? null,
                        'from_time' => $params['from_time'] ?? null,
                        'to_time' => $params['to_time'] ?? null,
                        'pickup_location' => $pickupLocation,
                        'dropoff_location' => $dropoffLocation,
                        'pickup_latitude' => $pickupLatitude,
                        'pickup_longitude' => $pickupLongitude,
                        'pickup_landmark' => $pickupLandmark,
                        'dropoff_latitude' => $dropoffLatitude,
                        'dropoff_longitude' => $dropoffLongitude,
                        'dropoff_landmark' => $dropoffLandmark,
                        'is_self_driven' => $params['is_self_driven'] ?? false,
                        'currency' => $totals['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency(),
                        'exchange_rate' => (string) $this->getPricingExchangeRate($totals['pricing_snapshot'] ?? $totals, $totals['currency'] ?? $params['currency'] ?? $booking->currency ?? $this->currencyService->getBookingBaseCurrency()),
                        'status' => $booking->status,
                        'item_type' => 'vehicle_group',
                        'pricing_breakdown' => $totals['pricing_snapshot'] ?? [],
                        'addons' => $itemAddons, // Store addons in item
                    ]);
                }
            }

            $booking->save();

            // 4) Replace variable customizations only if provided
            if (array_key_exists('variable_customizations', $params)) {
                $booking->variableCustomizations()->get()->each->delete();
                if (!empty($params['variable_customizations'])) {
                    $this->storeVariableCustomizations($params['variable_customizations'], $booking->id, $params['session_id'] ?? null);
                }
            }

            // 5) Handle assignment updates when vehicle/driver or dates change
            $assignmentChanged = false;
            $bookingItems = $booking->bookingItems;

            if ($bookingItems->isNotEmpty()) {
                foreach ($bookingItems as $item) {
                    // Get original values before update
                    $originalItem = $item->getOriginal();

                    $itemAssignmentChanged = (
                        (isset($originalItem['vehicle_id']) && $originalItem['vehicle_id'] !== $item->vehicle_id) ||
                        (isset($originalItem['driver_id']) && $originalItem['driver_id'] !== $item->driver_id) ||
                        (isset($originalItem['from_date']) && optional($originalItem['from_date'])->toDateString() !== optional($item->from_date)->toDateString()) ||
                        (isset($originalItem['to_date']) && optional($originalItem['to_date'])->toDateString() !== optional($item->to_date)->toDateString())
                    );

                    if ($itemAssignmentChanged) {
                        $assignmentChanged = true;
                        break;
                    }
                }
            }

            if ($assignmentChanged) {
                // Update assignments when vehicle/driver or dates change
                $this->updateBookingAssignments($booking, $params, $original);
            }

            // 6) Re-approval logic based on unified approval triggers.
            $addonsPricingForApproval = isset($pricing) && is_array($pricing['addons_pricing'] ?? null)
                ? $pricing['addons_pricing']
                : null;
            $approvalTriggers = $this->resolveApprovalTriggers($params, $addonsPricingForApproval, $booking);
            $requiresApprovalNow = !empty($approvalTriggers);

            $hasOverridesTrigger = in_array('has_overrides', $approvalTriggers, true);

            if ($requiresApprovalNow) {
                $booking->requires_approval = true;
                $booking->approval_status = 'pending';
                $booking->approval_requested_at = now();
                $booking->approval_requested_by = Auth::id();
                $booking->confirmed = false;
                $booking->confirmed_at = null;
                $booking->has_overrides = $hasOverridesTrigger;
                $booking->override_reasons = $this->mergeApprovalReasonValues(
                    is_array($booking->override_reasons ?? null) ? $booking->override_reasons : [],
                    $approvalTriggers
                );

                if ($booking->status !== 'pending_approval') {
                    $booking->status = 'pending_approval';
                    $booking->save();

                    $approval = new BookingApproval;
                    $approval->booking_id = $booking->id;
                    $approval->requested_by = Auth::id();
                    $approval->status = BookingApproval::STATUS_PENDING;
                    $approval->override_reasons = $booking->override_reasons ?? [];
                    $approval->justification = $params['approval_reason'] ?? null;
                    $approval->priority = $this->determineApprovalPriority($params);
                    $approval->conditions = $this->approvalStepSnapshot();
                    $approval->save();

                    if (method_exists($this, 'notifyApprovalRequested')) {
                        $this->notifyApprovalRequested($booking, $approval);
                    }
                } else {
                    $booking->save();
                }
            } else {
                $booking->requires_approval = false;
                $booking->approval_status = 'not_required';
                $booking->approval_requested_at = null;
                $booking->approval_requested_by = null;
                $booking->has_overrides = false;

                if ($booking->status === 'pending_approval') {
                    $booking->status = 'confirmed';
                    $booking->confirmed = true;
                    $booking->confirmed_at = $booking->confirmed_at ?? now();
                }

                $booking->save();
            }

            // 7) Optional: allow explicit status override if client sent it AND no approval needed
            if (isset($params['status']) && $params['status'] === 'confirmed' && !$booking->requires_approval) {
                $booking->status = 'confirmed';
                $booking->confirmed = true;
                $booking->confirmed_at = now();
                $booking->save();
            }

            $booking->bookingItems()->get()->each(function (BookingItem $item) use ($booking): void {
                $item->status = $booking->status;
                $item->requires_approval = (bool) $booking->requires_approval;
                $item->save();
            });

            $this->recordPortalPromoUsage($booking, $params);
            $actor = Auth::user();
            $changedFields = $this->bookingUpdateChangedFieldLabels($original, $originalItemAttributes, $booking);
            BookingActivity::query()->create([
                'booking_id' => $booking->id,
                'event_key' => 'booking_updated',
                'channel' => 'system',
                'result_status' => 'completed',
                'source' => $actor ? 'staff' : 'system',
                'title' => 'Booking details updated',
                'detail' => ($actor ? 'Updated by ' . trim((string) ($actor->full_name ?: $actor->name)) : 'Updated by system.')
                    . ($changedFields ? ' · Changed: ' . implode(', ', $changedFields) : ''),
                'idempotency_key' => 'booking-updated:' . Str::uuid(),
                'meta' => ['actor_user_id' => $actor?->id, 'changed_fields' => $changedFields],
                'event_at' => now(),
            ]);

            $currentItems = BookingItem::withTrashed()->where('booking_id', $booking->id)->get()->keyBy('id');
            $vehicleChanges = $currentItems->filter(function (BookingItem $item, string $itemId) use ($originalItemAttributes): bool {
                return array_key_exists($itemId, $originalItemAttributes)
                    && ($originalItemAttributes[$itemId]['vehicle_id'] ?? null) !== ($item->getAttributes()['vehicle_id'] ?? null);
            });
            if ($vehicleChanges->isNotEmpty()) {
                $vehicleIds = $vehicleChanges->flatMap(fn(BookingItem $item, string $itemId) => [
                    $originalItemAttributes[$itemId]['vehicle_id'] ?? null,
                    $item->getAttributes()['vehicle_id'] ?? null,
                ])->filter()->unique()->values();
                $vehicles = Vehicle::query()->whereIn('id', $vehicleIds)->get(['id', 'title', 'license_plate'])->keyBy('id');
                foreach ($vehicleChanges as $itemId => $item) {
                    $previousId = $originalItemAttributes[$itemId]['vehicle_id'] ?? null;
                    $newId = $item->getAttributes()['vehicle_id'] ?? null;
                    $previousVehicle = $previousId ? $vehicles->get($previousId) : null;
                    $newVehicle = $newId ? $vehicles->get($newId) : null;
                    $vehicleLabel = fn($vehicle): string => $vehicle
                        ? trim(($vehicle->title ?: 'Vehicle') . ($vehicle->license_plate ? ' · ' . $vehicle->license_plate : ''))
                        : 'Unassigned';
                    BookingActivity::query()->create([
                        'booking_id' => $booking->id,
                        'booking_item_id' => $item->id,
                        'event_key' => 'booking_vehicle_changed',
                        'channel' => 'system',
                        'result_status' => 'completed',
                        'source' => $actor ? 'staff' : 'system',
                        'title' => 'Trip vehicle changed',
                        'detail' => trim((string) $item->item_code) . ' · ' . $vehicleLabel($previousVehicle) . ' → ' . $vehicleLabel($newVehicle)
                            . ' · by ' . ($actor ? trim((string) ($actor->full_name ?: $actor->name)) : 'System'),
                        'idempotency_key' => 'booking-vehicle-changed:' . Str::uuid(),
                        'meta' => [
                            'actor_user_id' => $actor?->id,
                            'booking_item_id' => $item->id,
                            'item_code' => $item->item_code,
                            'previous_vehicle_id' => $previousId,
                            'previous_vehicle_name' => $vehicleLabel($previousVehicle),
                            'new_vehicle_id' => $newId,
                            'new_vehicle_name' => $vehicleLabel($newVehicle),
                        ],
                        'event_at' => now(),
                    ]);
                }
            }

                return $booking->load(['customer', 'vehicleGroup', 'bookingItems.vehicle', 'bookingItems.driver', 'bookingItems.serviceType', 'bookingItems.vehicleGroup', 'approvals']);
            })
        );
    }

    private function generateConflictRecommendations(array $conflicts, string $vehicleId, array $params): array
    {
        $recommendations = [];

        if (!empty($conflicts)) {
            // Find alternative vehicles in the same group
            $vehicle = Vehicle::findOrFail($vehicleId);
            $alternatives = $this->getAvailableVehiclesInGroup([
                'vehicle_group_id' => $vehicle->vehicle_group_id,
                'service_type' => $params['service_type'],
                'from_date' => $params['from_date'],
                'to_date' => $params['to_date'],
                'from_time' => $params['from_time'],
                'to_time' => $params['to_time'],
            ]);

            if (!empty($alternatives)) {
                $recommendations[] = [
                    'type' => 'alternative_vehicles',
                    'message' => 'Consider these alternative vehicles in the same group',
                    'alternatives' => array_slice($alternatives, 0, 3),
                ];
            }
        }

        return $recommendations;
    }

    private function checkDriverAvailabilitySchedule(array $schedule, Carbon $fromDate, Carbon $toDate, string $fromTime, string $toTime): array
    {
        // Implementation for checking driver availability schedule
        // This would check against the driver's preferred working hours, days off, etc.
        return [];
    }

    private function requiresApproval(array $pricingOverrides, array $customerDiscounts, array $dynamicAdjustments): bool
    {
        // Logic to determine if booking requires approval
        return $pricingOverrides['has_overrides'] ||
            $customerDiscounts['total_discount'] > 100 ||
            abs($dynamicAdjustments['adjustment_amount']) > 50;
    }

    /**
     * Additional methods to implement all frontend endpoints...
     */

    /**
     * Validate self-driven eligibility for a customer.
     * Optionally scoped to a specific vehicle and booking start date.
     */
    public function validateSelfDrivenEligibility(
        string $customerId,
        ?string $vehicleId = null,
        ?Carbon $from = null
    ): array
    {
        $customer = Customer::with('user')->findOrFail($customerId);
        $from = $from ?? Carbon::now();

        if ($vehicleId) {
            $vehicle = Vehicle::findOrFail($vehicleId);
            $result = $this->availabilityEnforcement->checkSelfDrivenEligibility($customer, $vehicle, $from);

            return [
                'is_eligible' => $result['available'],
                'blocking_reasons' => $result['blocking_reasons'],
                'warnings' => $result['warnings'],
                'vehicle_compatible' => $vehicle->self_driven_compatible ?? false,
            ];
        }

        // Customer-only checks when no vehicle is specified yet
        $blocking = [];
        $warnings = [];

        $license = DB::table('driving_licenses')
            ->where('customer_id', $customer->id)
            ->where('is_active', true)
            ->orderByDesc('expiry_date')
            ->first();

        if (!$license) {
            $blocking[] = 'No valid driving licence on file.';
        } elseif ($license->expiry_date && Carbon::parse($license->expiry_date)->isPast()) {
            $blocking[] = 'Driving licence has expired.';
        }

        $minAge = (int) (WebsiteSetting::getValue('self_driven_min_age', 21) ?? 21);
        if ($customer->user?->dob) {
            $age = Carbon::parse($customer->user->dob)->age;
            if ($age < $minAge) {
                $blocking[] = "Customer must be at least $minAge years old.";
            }
        } else {
            $warnings[] = 'Date of birth not on record — minimum age cannot be verified.';
        }

        return [
            'is_eligible' => empty($blocking),
            'blocking_reasons' => $blocking,
            'warnings' => $warnings,
            'vehicle_compatible' => null,
        ];
    }

    public function getVehicleSelfDrivenSuitability(string $vehicleId): array
    {
        $vehicle = Vehicle::findOrFail($vehicleId);

        return [
            'is_suitable' => $vehicle->supports_self_driven ?? false,
            'features' => $vehicle->self_driven_features ?? [],
            'insurance_coverage' => $vehicle->self_driven_insurance ?? [],
            'restrictions' => $vehicle->self_driven_restrictions ?? [],
        ];
    }

    public function getApprovalStatus(string $bookingId): array
    {
        $booking = Booking::with('approvals.approver')->findOrFail($bookingId);

        return [
            'booking_id' => $booking->id,
            'status' => $booking->status,
            'approvals' => $booking->approvals->map(function ($approval) {
                return [
                    'id' => $approval->id,
                    'status' => $approval->status,
                    'approver_name' => $approval->approver->name ?? null,
                    'approved_at' => $approval->approved_at,
                    'comments' => $approval->comments,
                ];
            }),
        ];
    }

    public function requestManagerApproval(string $bookingId, array $approvalData): array
    {
        $booking = Booking::findOrFail($bookingId);

        $approval = new BookingApproval;
        $approval->booking_id = $bookingId;
        $approval->requested_by = Auth::id();
        $approval->manager_id = $approvalData['manager_id'] ?? null;
        $approval->priority = $approvalData['priority'];
        $approval->override_reasons = $approvalData['override_reasons'];
        $approval->justification = $approvalData['justification'];
        $approval->status = 'pending';
        $approval->conditions = $this->approvalStepSnapshot();
        $approval->save();

        $this->notifyBookingCustomer(
            $booking,
            'Approval requested',
            'Your booking is awaiting approval.',
            'booking_approval_requested'
        );

        return [
            'approval_id' => $approval->id,
            'status' => 'requested',
            'message' => 'Manager approval requested successfully',
        ];
    }

    /**
     * Validate if location array has valid coordinates
     */
    private function isValidLocationArray(array $location): bool
    {
        $lat = $this->extractLatitude($location);
        $lng = $this->extractLongitude($location);

        return $lat !== null && $lng !== null &&
            $lat >= -90 && $lat <= 90 &&
            $lng >= -180 && $lng <= 180;
    }

    private function matchesSavedLocation(array $location, Company $company): bool
    {
        $latitude = $this->extractLatitude($location);
        $longitude = $this->extractLongitude($location);

        return $latitude !== null && $longitude !== null
            && $company->latitude !== null && $company->longitude !== null
            && round($latitude, 5) === round((float) $company->latitude, 5)
            && round($longitude, 5) === round((float) $company->longitude, 5);
    }

    private function isConfiguredSavedLocation(array $location): bool
    {
        $locationId = $location['location_id'] ?? null;

        /** @var \Illuminate\Database\Eloquent\Collection<int, Company> $companies */
        $companies = Company::query()->where('is_active', true)
            ->when($locationId, fn($query) => $query->whereKey($locationId))
            ->get(['id', 'latitude', 'longitude']);

        return $companies->contains(fn(Company $company): bool => $this->matchesSavedLocation($location, $company));
    }

    private function isDefaultGarageLocation(array $location): bool
    {
        $garage = Company::query()
            ->where('is_garage', true)
            ->where('is_active', true)
            ->first(['latitude', 'longitude']);

        return $garage !== null && $this->matchesSavedLocation($location, $garage);
    }

    /**
     * Extract latitude from location array with multiple key formats
     */
    private function extractLatitude(array $location): ?float
    {
        if (isset($location['lat'])) {
            return (float) $location['lat'];
        }
        if (isset($location['latitude'])) {
            return (float) $location['latitude'];
        }
        if (isset($location['y'])) {
            return (float) $location['y'];
        }

        return null;
    }

    /**
     * Extract longitude from location array with multiple key formats
     */
    private function extractLongitude(array $location): ?float
    {
        if (isset($location['lng'])) {
            return (float) $location['lng'];
        }
        if (isset($location['longitude'])) {
            return (float) $location['longitude'];
        }
        if (isset($location['lon'])) {
            return (float) $location['lon'];
        }
        if (isset($location['x'])) {
            return (float) $location['x'];
        }

        return null;
    }

    public function getDynamicPricingAdjustments(array $params): array
    {
        $service = ServiceType::query()
            ->where('code', $params['service_type'])
            ->orWhere('id', $params['service_type'])
            ->first();
        if (!$service) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'service_type' => 'The selected service type is not configured.',
            ]);
        }

        $from = Carbon::parse($params['from_date'])->startOfDay();
        $to = Carbon::parse($params['to_date'])->endOfDay();
        $rules = \App\Models\Vehicle\VehiclePricing\PriceAdjustment::query()
            ->active()->valid($from, $to)->withinUsageLimit()
            ->forService((string) $service->id)
            ->forVehicleGroup((string) $params['vehicle_group_id'])
            ->forPricingContext($params['pricing_context'] ?? 'public')
            ->orderByPriority()
            ->get();

        $selected = collect();
        foreach ($rules as $rule) {
            if ($selected->isEmpty() || $rule->is_cumulative) {
                $selected->push($rule);
                if (!$rule->is_cumulative) break;
            }
        }

        $percentage = (float) $selected->where('adjustment_type', 'percentage')->sum('percentage_change');
        $fixed = (float) $selected->where('adjustment_type', 'fixed_amount')->sum('fixed_amount_change');
        return [
            'adjustment_type' => $selected->count() > 1 ? 'combined' : ($selected->first()?->adjustment_type ?? null),
            'adjustment_percentage' => $percentage,
            'adjustment_amount' => $fixed,
            'reason' => $selected->isEmpty() ? 'No active pricing adjustments apply' : $selected->pluck('name')->implode(', '),
            'applied_adjustments' => $selected->map(fn ($rule) => [
                'id' => $rule->id,
                'name' => $rule->name,
                'adjustment_type' => $rule->adjustment_type,
                'percentage_change' => (float) $rule->percentage_change,
                'fixed_amount_change' => (float) $rule->fixed_amount_change,
            ])->values()->all(),
        ];
    }

    /**
     * Calculate one canonical duration while keeping the independent units
     * needed by minute, hour, and calendar-day pricing rules.
     */
    public function calculateDurationInDaysAndHours(Carbon $fromDate, Carbon $toDate): array
    {
        if ($toDate->lessThan($fromDate)) {
            throw new \InvalidArgumentException('Booking end date/time must be after the start date/time.');
        }

        // Calculate calendar days (not 24-hour blocks)
        // This counts the number of calendar days between two dates
        // Example: 10 PM today to 8 PM tomorrow = 2 calendar days
        $calendarDays = (int) $fromDate->copy()->startOfDay()
            ->diffInDays($toDate->copy()->startOfDay()) + 1; // +1 because we count both start and end day
        $totalMinutes = (int) ceil($fromDate->diffInSeconds($toDate) / 60);
        $totalHours = $totalMinutes / 60;
        $elapsedDays = intdiv($totalMinutes, 1440);
        $remainingMinutes = $totalMinutes % 1440;
        $remainingHours = intdiv($remainingMinutes, 60);
        $minuteRemainder = $remainingMinutes % 60;

        return [
            'total_hours' => $totalHours,
            'total_minutes' => $totalMinutes,
            'days' => $calendarDays,
            'calendar_days' => $calendarDays,
            'elapsed_days' => $elapsedDays,
            'hours' => $totalHours,
            'minutes' => $totalMinutes,
            'remaining_hours' => $remainingHours,
            'remaining_minutes' => $minuteRemainder,
            'formatted' => $this->formatDuration($elapsedDays, $remainingHours, $minuteRemainder),
            'breakdown' => [
                'days_text' => $calendarDays > 0 ? "{$calendarDays} " . ($calendarDays === 1 ? 'day' : 'days') : '',
                'hours_text' => $remainingHours > 0 ? "{$remainingHours} " . ($remainingHours === 1 ? 'hour' : 'hours') : '',
                'minutes_text' => $minuteRemainder > 0 ? "{$minuteRemainder} " . ($minuteRemainder === 1 ? 'minute' : 'minutes') : '',
            ],
        ];
    }

    private function calculatePricingDuration(Carbon $fromDate, Carbon $toDate, ?ServiceType $serviceType): array
    {
        if ($serviceType?->pricing_mode !== 'day') {
            return $this->calculateDurationInDaysAndHours($fromDate, $toDate);
        }

        $duration = $this->calculateDurationInDaysAndHours(
            $fromDate->copy()->startOfDay(),
            $toDate->copy()->startOfDay()
        );
        $days = $duration['calendar_days'];
        $duration['hours'] = $duration['total_hours'] = $days * 24;
        $duration['minutes'] = $duration['total_minutes'] = $days * 1440;
        $duration['elapsed_days'] = $days;
        $duration['remaining_hours'] = $duration['remaining_minutes'] = 0;
        $duration['formatted'] = $days . ' ' . ($days === 1 ? 'day' : 'days');
        $duration['calendar_date_pricing'] = true;
        $duration['breakdown']['hours_text'] = '';
        $duration['breakdown']['minutes_text'] = '';

        return $duration;
    }

    private function bookingDateTime(mixed $date, mixed $time = null): Carbon
    {
        $dateTime = $date instanceof Carbon ? $date->copy() : Carbon::parse($date);
        if ($time === null || $time === '') {
            return $dateTime;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', (string) $time, $matches)) {
            $dateTime->setTime((int) $matches[1], (int) $matches[2], (int) ($matches[3] ?? 0));
        }

        return $dateTime;
    }

    /**
     * Format duration as human-readable string
     */
    private function formatDuration(int $days, int $hours, int $minutes = 0): string
    {
        $parts = [];

        if ($days > 0) {
            $parts[] = "{$days} " . ($days === 1 ? 'day' : 'days');
        }

        if ($hours > 0) {
            $parts[] = "{$hours} " . ($hours === 1 ? 'hour' : 'hours');
        }

        if ($minutes > 0) {
            $parts[] = "{$minutes} " . ($minutes === 1 ? 'minute' : 'minutes');
        }

        if (empty($parts)) {
            return '0 minutes';
        }

        return implode(' ', $parts);
    }

    /**
     * Parse duration string to hours (e.g., "10 days 5 hours" -> 245 hours)
     */
    public function parseDurationToHours(string $duration): int
    {
        $totalHours = 0;

        // Extract days
        if (preg_match('/(\d+)\s*days?/i', $duration, $matches)) {
            $totalHours += intval($matches[1]) * 24;
        }

        // Extract hours
        if (preg_match('/(\d+)\s*hours?/i', $duration, $matches)) {
            $totalHours += intval($matches[1]);
        }

        return $totalHours;
    }

    /**
     * Convert hours to days and hours format
     */
    public function convertHoursToDaysAndHours(int $totalHours): array
    {
        $days = intval($totalHours / 24);
        $hours = $totalHours % 24;

        return [
            'total_hours' => $totalHours,
            'days' => $days,
            'hours' => $hours,
            'formatted' => $this->formatDuration($days, $hours),
        ];
    }

    public function validateBookingRules(array $bookingData): array
    {
        $violations = [];

        // Implement business rule validation
        // Example rules: minimum advance booking time, maximum booking duration, etc.

        return [
            'is_valid' => empty($violations),
            'violations' => $violations,
        ];
    }

    public function getAlternativeSuggestions(array $params): array
    {
        // Implementation for alternative suggestions
        return [
            'suggestions' => [],
            'message' => 'No alternatives found',
        ];
    }

    public function processAddonDependencies(array $selectedAddons): array
    {
        // Implementation for add-on dependencies processing
        return [
            'dependencies_met' => true,
            'conflicts' => [],
            'recommendations' => [],
        ];
    }

    public function generateBookingConfirmation(string $bookingId, string $format): array
    {
        $booking = Booking::with(['customer', 'vehicle', 'driver'])->findOrFail($bookingId);

        // Implementation for generating booking confirmation
        return [
            'confirmation_number' => $booking->confirmation_number,
            'format' => $format,
            'download_url' => null,
            'message' => 'Confirmation generated successfully',
        ];
    }

    /** Search specific vehicles by readable name or registration details. */
    public function searchSpecificVehicles(array $params): array
    {
        $searchTerm = trim((string) ($params['search_term'] ?? ''));
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date'] ?? $params['from_date']);
        $includeUnavailable = $params['include_unavailable'] ?? false;
        $vehicleGroupId = $params['vehicle_group_id'] ?? null;
        $excludeBookingId = $params['exclude_booking_id'] ?? null;

        $query = Vehicle::query()
            ->where('is_active', true)
            ->where('status', 'active')
            ->when($vehicleGroupId, fn($q) => $q->where('vehicle_group_id', $vehicleGroupId))
            ->with(['vehicleGroup', 'defaultDriver.user'])
            ->when($searchTerm !== '', function ($q) use ($searchTerm) {
                $searchPattern = '%' . mb_strtolower($searchTerm, 'UTF-8') . '%';
                $q->where(function ($q) use ($searchPattern) {
                    $q->whereRaw('LOWER(title) LIKE ?', [$searchPattern])
                        ->orWhereRaw('LOWER(license_plate) LIKE ?', [$searchPattern])
                        ->orWhereRaw('LOWER(registration_no) LIKE ?', [$searchPattern]);
                });
            });

        $resourcePage = null;
        if ($includeUnavailable && isset($params['page'], $params['per_page'])) {
            $resourcePage = $query->orderBy('title')->paginate(
                (int) $params['per_page'],
                ['*'],
                'page',
                (int) $params['page']
            );
            $vehicleRows = $resourcePage->getCollection();
        } else {
            $vehicleRows = $query->get();
        }

        $vehicles = $vehicleRows->map(function ($vehicle) use ($fromDate, $toDate, $excludeBookingId) {
            $availability = $this->assignmentService->getEnhancedVehicleAvailability(
                $vehicle->id,
                $fromDate,
                $toDate,
                $excludeBookingId,
                $vehicle
            );

            return [
                'id' => $vehicle->id,
                'name' => $vehicle->title,
                'title' => $vehicle->title,
                'license_plate' => $vehicle->license_plate,
                'registration_no' => $vehicle->registration_no,
                'group_id' => $vehicle->vehicle_group_id,
                'vehicle_group' => $vehicle->vehicleGroup ? [
                    'id' => $vehicle->vehicleGroup->id,
                    'name' => $vehicle->vehicleGroup->name,
                ] : null,
                'availability_status' => $availability['availability_status'],
                'is_available' => in_array($availability['availability_status'], ['available', 'available_concurrent'], true),
                'availability_percentage' => $this->calculateAvailabilityPercentage($availability['conflicts'], $fromDate, $toDate),
                'conflicts' => $availability['conflicts'],
                'blocking_reasons' => $availability['enforcement']['blocking_reasons'] ?? [],
                'availability_warnings' => $availability['enforcement']['warnings'] ?? [],
                'requires_approval' => !empty($availability['conflicts']),
                'allows_concurrent' => $availability['allows_concurrent'],
                'concurrent_bookings_allowed' => $availability['allows_concurrent'],
                'current_driver' => $availability['current_driver'],
                'default_driver' => $availability['default_driver'],
                'recommended_driver' => $availability['current_driver'] ?? $availability['default_driver'],
                'default_driver_id' => $vehicle->default_driver_id,
                'assigned_driver_id' => $availability['current_driver']['id'] ?? null,
                'force_default_driver' => $vehicle->hasForceDefaultDriver(),
                'is_self_driven_compatible' => $vehicle->self_driven_compatible ?? false,
            ];
        })->when(!$includeUnavailable, function ($vehicles) {
            return $vehicles->filter(
                fn(array $vehicle) => in_array($vehicle['availability_status'], ['available', 'available_concurrent'], true)
            )->values();
        });

        if ($resourcePage) {
            return [
                'data' => $vehicles->values()->all(),
                'pagination' => [
                    'current_page' => $resourcePage->currentPage(),
                    'per_page' => $resourcePage->perPage(),
                    'total' => $resourcePage->total(),
                    'last_page' => $resourcePage->lastPage(),
                    'from' => $resourcePage->firstItem(),
                    'to' => $resourcePage->lastItem(),
                ],
            ];
        }

        return $vehicles->toArray();
    }

    /** Search specific drivers by readable name, license or code. */
    public function searchSpecificDrivers(array $params): array
    {
        $searchTerm = trim((string) ($params['search_term'] ?? ''));
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date'] ?? $params['from_date']);
        $includeUnavailable = $params['include_unavailable'] ?? false;
        $excludeBookingId = $params['exclude_booking_id'] ?? null;

        $query = Driver::with(['user', 'defaultVehicle']);

        if (!empty($searchTerm)) {
            $searchPattern = '%' . mb_strtolower($searchTerm, 'UTF-8') . '%';
            $query->where(function ($q) use ($searchPattern) {
                $q->whereRaw('LOWER(license_no) LIKE ?', [$searchPattern])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$searchPattern])
                    ->orWhereHas('user', function ($userQuery) use ($searchPattern) {
                        $userQuery->whereRaw('LOWER(first_name) LIKE ?', [$searchPattern])
                            ->orWhereRaw('LOWER(last_name) LIKE ?', [$searchPattern])
                            ->orWhereRaw('LOWER(phone) LIKE ?', [$searchPattern]);
                    });
            });
        }

        $resourcePage = null;
        if ($includeUnavailable && isset($params['page'], $params['per_page'])) {
            $resourcePage = $query->orderBy('id')->paginate(
                (int) $params['per_page'],
                ['*'],
                'page',
                (int) $params['page']
            );
            $driverRows = $resourcePage->getCollection();
        } else {
            $driverRows = $query->get();
        }

        $driverAppEnabled = app(WebsiteSettingsService::class)->isDriverMobileAppEnabled();
        $drivers = $driverRows->map(function ($driver) use ($fromDate, $toDate, $excludeBookingId, $driverAppEnabled) {
            $availability = $this->assignmentService->getEnhancedDriverAvailability(
                $driver->id,
                $fromDate,
                $toDate,
                $excludeBookingId
            );

            return [
                'id' => $driver->id,
                'name' => $driver->name ?? "{$driver->user?->first_name} {$driver->user?->last_name}",
                'code' => $driver->code,
                'phone' => $driver->user?->phone,
                'license_type' => $driver->license_type,
                'license_number' => $driver->license_no ?? $driver->license_number,
                'license_no' => $driver->license_no,
                'experience_years' => $driver->experience_years,
                'availability_status' => $availability['availability_status'],
                'is_available' => $availability['availability_status'] === 'available',
                'is_online' => $driverAppEnabled && ($driver->is_online ?? false),
                'last_active_at' => $driverAppEnabled ? $driver->last_active_at?->toIso8601String() : null,
                'current_latitude' => $driverAppEnabled ? $driver->current_latitude : null,
                'current_longitude' => $driverAppEnabled ? $driver->current_longitude : null,
                'availability_percentage' => $this->calculateAvailabilityPercentage($availability['conflicts'], $fromDate, $toDate),
                'conflicts' => $availability['conflicts'],
                'schedule_conflicts' => [],
                'requires_approval' => !empty($availability['conflicts']),
                'current_vehicle' => $availability['current_vehicle'],
                'default_vehicle' => $availability['default_vehicle'],
                'working_schedule' => $driver->working_schedule,
                'hourly_rate' => $driver->hourly_rate,
                'overtime_rate' => $driver->overtime_rate,
                'can_override' => false,
            ];
        })->when(!$includeUnavailable, function ($drivers) {
            return $drivers->where('availability_status', 'available')->values();
        });

        if ($resourcePage) {
            return [
                'data' => $drivers->values()->all(),
                'pagination' => [
                    'current_page' => $resourcePage->currentPage(),
                    'per_page' => $resourcePage->perPage(),
                    'total' => $resourcePage->total(),
                    'last_page' => $resourcePage->lastPage(),
                    'from' => $resourcePage->firstItem(),
                    'to' => $resourcePage->lastItem(),
                ],
            ];
        }

        return $drivers->toArray();
    }

    /**
     * Check vehicle time conflicts
     */
    private function checkVehicleTimeConflicts($vehicle, $fromDate, $toDate, $fromTime, $toTime): array
    {
        $conflicts = [];
        $requestStart = Carbon::parse($fromDate->format('Y-m-d'));
        $requestEnd = Carbon::parse($toDate->format('Y-m-d'));

        foreach ($vehicle->bookings as $booking) {
            $bookingStart = Carbon::parse($booking->from_date);
            $bookingEnd = Carbon::parse($booking->to_date);

            $bookingStartTime = Carbon::parse($booking->from_time);
            $bookingEndTime = Carbon::parse($booking->to_time);

            // Check for overlap
            if ($requestStart < $bookingEnd && $requestEnd > $bookingStart) {
                $conflicts[] = [
                    'booking_id' => $booking->id,
                    'customer_name' => $booking->customer?->user?->first_name . ' ' . $booking->customer?->user?->last_name ?? null,
                    'driver_name' => $booking->driver?->user?->first_name . ' ' . $booking->driver?->user?->last_name ?? null,
                    'from' => $bookingStart->toISOString(),
                    'to' => $bookingEnd->toISOString(),
                    'from_time' => $bookingStartTime->toISOString(),
                    'to_time' => $bookingEndTime->toISOString(),
                    'type' => $booking->booking_type,
                    'status' => $booking->status,
                    'service_type' => $booking->serviceType?->name,
                    'overlap_type' => $this->determineOverlapType($requestStart, $requestEnd, $bookingStart, $bookingEnd),
                    'can_override' => $vehicle->concurrent_bookings_allowed ?? false,
                ];
            }
        }

        return $conflicts;
    }

    /**
     * Check driver time conflicts
     */
    private function checkDriverTimeConflicts($driver, $fromDate, $toDate, $fromTime, $toTime): array
    {
        $conflicts = [];
        $requestStart = Carbon::parse($fromDate->format('Y-m-d'));
        $requestEnd = Carbon::parse($toDate->format('Y-m-d'));

        foreach ($driver->bookings as $booking) {
            $bookingStart = Carbon::parse($booking->from_date);
            $bookingEnd = Carbon::parse($booking->to_date);

            $bookingStartTime = Carbon::parse($booking->from_time);
            $bookingEndTime = Carbon::parse($booking->to_time);

            // Check for overlap
            if ($requestStart < $bookingEnd && $requestEnd > $bookingStart) {
                $conflicts[] = [
                    'booking_id' => $booking->id,
                    'customer_name' => $booking->customer?->user?->first_name . ' ' . $booking->customer?->user?->last_name ?? null,
                    'vehicle_name' => $booking->vehicle?->title ?? null,
                    'from' => $bookingStart->toISOString(),
                    'to' => $bookingEnd->toISOString(),
                    'from_time' => $bookingStartTime->toISOString(),
                    'to_time' => $bookingEndTime->toISOString(),
                    'type' => $booking->booking_type,
                    'status' => $booking->status,
                    'service_type' => $booking->serviceType?->name,
                    'overlap_type' => $this->determineOverlapType($requestStart, $requestEnd, $bookingStart, $bookingEnd),
                    'can_override' => false, // Drivers typically cannot have concurrent bookings
                ];
            }
        }

        return $conflicts;
    }

    /**
     * Check driver schedule conflicts
     */
    private function checkDriverScheduleConflicts($driver, $fromDate, $toDate, $fromTime, $toTime): array
    {
        $conflicts = [];

        if (!$driver->working_schedule) {
            return $conflicts;
        }

        $currentDate = $fromDate->copy();
        $requestStart = Carbon::parse($fromDate->format('Y-m-d') . ' ' . $fromTime);
        $requestEnd = Carbon::parse($toDate->format('Y-m-d') . ' ' . $toTime);

        while ($currentDate->lte($toDate)) {
            $dayOfWeek = strtolower($currentDate->format('l'));
            $daySchedule = $driver->working_schedule[$dayOfWeek] ?? null;

            if (!$daySchedule || !($daySchedule['available'] ?? false)) {
                // Driver not available on this day
                $dayStart = max($requestStart, $currentDate->copy()->startOfDay());
                $dayEnd = min($requestEnd, $currentDate->copy()->endOfDay());

                if ($dayStart < $dayEnd) {
                    $conflicts[] = [
                        'type' => 'schedule_unavailable',
                        'reason' => "Driver not available on {$currentDate->format('l')}",
                        'from' => $dayStart->toISOString(),
                        'to' => $dayEnd->toISOString(),
                        'can_override' => true,
                    ];
                }
            } else {
                // Check working hours
                $workStart = $currentDate->copy()->setTimeFromTimeString($daySchedule['start_time']);
                $workEnd = $currentDate->copy()->setTimeFromTimeString($daySchedule['end_time']);

                $requestDayStart = max($requestStart, $currentDate->copy()->startOfDay());
                $requestDayEnd = min($requestEnd, $currentDate->copy()->endOfDay());

                // Before work hours conflict
                if ($requestDayStart < $workStart && $requestDayEnd > $requestDayStart) {
                    $conflicts[] = [
                        'type' => 'outside_work_hours',
                        'reason' => "Before working hours on {$currentDate->format('l')}",
                        'from' => $requestDayStart->toISOString(),
                        'to' => min($workStart, $requestDayEnd)->toISOString(),
                        'can_override' => true,
                    ];
                }

                // After work hours conflict
                if ($requestDayEnd > $workEnd && $requestDayStart < $requestDayEnd) {
                    $conflicts[] = [
                        'type' => 'outside_work_hours',
                        'reason' => "After working hours on {$currentDate->format('l')}",
                        'from' => max($workEnd, $requestDayStart)->toISOString(),
                        'to' => $requestDayEnd->toISOString(),
                        'can_override' => true,
                    ];
                }
            }

            $currentDate->addDay();
        }

        return $conflicts;
    }

    /**
     * Calculate availability percentage
     */
    private function calculateAvailabilityPercentage(array $conflicts, $fromDate, $toDate): float
    {
        $totalMinutes = $fromDate->diffInMinutes($toDate);
        $conflictMinutes = 0;

        foreach ($conflicts as $conflict) {
            $conflictFrom = $conflict['from'] ?? $conflict['from_datetime'] ?? null;
            $conflictTo = $conflict['to'] ?? $conflict['to_datetime'] ?? null;

            if (!$conflictFrom || !$conflictTo) {
                continue;
            }

            $conflictStart = Carbon::parse($conflictFrom);
            $conflictEnd = Carbon::parse($conflictTo);
            $conflictMinutes += $conflictStart->diffInMinutes($conflictEnd);
        }

        // Prevent division by zero
        if ($totalMinutes == 0) {
            return 100; // If no time range, consider 100% available
        }

        return max(0, ($totalMinutes - $conflictMinutes) / $totalMinutes * 100);
    }

    /**
     * Determine overlap type
     */
    private function determineOverlapType($requestStart, $requestEnd, $assignmentStart, $assignmentEnd): string
    {
        if ($requestStart >= $assignmentStart && $requestEnd <= $assignmentEnd) {
            return 'complete_overlap';
        } elseif ($requestStart < $assignmentStart && $requestEnd > $assignmentEnd) {
            return 'contains_assignment';
        } elseif ($requestStart < $assignmentEnd && $requestEnd > $assignmentStart) {
            return 'partial_overlap';
        }

        return 'no_overlap';
    }

    /**
     * Determine vehicle availability status
     */
    private function determineVehicleAvailabilityStatus($vehicle, $conflicts, $fromDate, $toDate): string
    {
        if (empty($conflicts)) {
            return 'available';
        }

        // Simplified logic - in reality you'd check conflict types
        return 'booked';
    }

    /**
     * Get vehicle assignment details
     */
    private function getVehicleAssignmentDetails($vehicle, $conflicts): ?string
    {
        if (empty($conflicts)) {
            return null;
        }

        return 'Vehicle has scheduling conflicts';
    }

    /**
     * Check if vehicle is self-driven compatible
     */
    private function isVehicleSelfDrivenCompatible($vehicle, $serviceType): bool
    {
        $resolvedType = $this->resolveCalculationServiceType($serviceType, [])?->type ?? (string) $serviceType;

        return !ServiceType::isSelfDriveType($resolvedType) || ($vehicle->is_self_driven_eligible ?? true);
    }

    /**
     * Check if vehicle override is allowed
     */
    private function isVehicleOverrideAllowed($vehicle, $conflicts): bool
    {
        return !empty($conflicts);
    }

    /**
     * Check if concurrent assignment is possible
     */
    private function isConcurrentAssignmentPossible($vehicle, $conflicts): bool
    {
        return !empty($conflicts);
    }

    /**
     * Get current vehicle assignment
     */
    private function getCurrentVehicleAssignment($vehicle, $fromDate, $toDate): ?array
    {
        return null;
    }

    /**
     * Calculate vehicle availability percentage
     */
    private function calculateVehicleAvailabilityPercentage($vehicle, $fromDate, $toDate): int
    {
        return 100;
    }

    /**
     * Calculate dynamic pricing using calculation definitions
     * This is the core method that integrates with the dynamic calculation system
     */
    /**
     * Hotel Transfer pricing entry point. This keeps the Ride Now calculation
     * engine while resolving rates exclusively from the assigned Hotel
     * Transfers service type and public vehicle-group pricing context.
     */
    public function calculateHotelTransferPricing(string $serviceTypeId, array $params): array
    {
        $hotelTransferService = app(WebsiteSettingsService::class)->getHotelTransferService(true);
        if (! $hotelTransferService || (string) $hotelTransferService->id !== $serviceTypeId) {
            throw new \DomainException('Hotel Transfers pricing is not enabled for this service type.');
        }
        if (empty($params['vehicle_group_id'])) {
            throw new \InvalidArgumentException('Hotel Transfer pricing requires a vehicle group.');
        }

        return $this->calculateDynamicPricing(array_merge($params, [
            'service_type_id' => $hotelTransferService->id,
            'pricing_context' => 'public',
            'mode' => 'full_calculation',
        ]));
    }

    public function calculateDynamicPricing(array $params, bool $captureTourPricingBranches = false): array
    {
        try {
            $params = app(PricingContextPolicyService::class)->normalizeCalculationParams($params);

            // Support both service_type and service_type_id
            $serviceTypeId = $params['service_type_id'] ?? $params['service_type'] ?? null;
            $mode = $params['mode'] ?? 'full_calculation';
            $appliedCustomizations = $params['applied_customizations'] ?? [];

            if (!$serviceTypeId) {
                Log::warning('No service type ID provided for dynamic pricing calculation');

                return $this->getDefaultPricingStructure();
            }

            $ownerType = !empty($params['corporate_account_id']) ? 'corporate' : null;
            $ownerId = $params['corporate_account_id'] ?? null;

            // Calculation structure is shared. Corporate ownership is applied
            // only while resolving vehicle-group pricing values below.
            $definitionsCacheKey = (string) $serviceTypeId;
            if (!array_key_exists($definitionsCacheKey, $this->availabilityPricingDefinitionCache)) {
                $this->availabilityPricingDefinitionCache[$definitionsCacheKey] = VehiclePricingCalculationDefinition::where('service_type_id', $serviceTypeId)
                    ->where('status', 'active')
                    ->orderBy('priority', 'desc')
                    ->orderBy('created_at', 'desc')
                    ->get();
            }
            $calculationDefinitions = $this->availabilityPricingDefinitionCache[$definitionsCacheKey];

            $trustedTourItem = $this->trustedTourBookingItem($params, (string) $serviceTypeId);
            if ($trustedTourItem) {
                $lock = data_get($trustedTourItem->metadata, 'pricing_snapshot.tour_pricing_lock');
                $branchSnapshots = data_get($lock, 'branches');
                if (is_array($branchSnapshots) && $branchSnapshots !== []) {
                    $calculationDefinitions = collect($branchSnapshots)
                        ->filter(fn ($branch, $id) => is_array($branch)
                            && is_array($branch['definition'] ?? null)
                            && (string) ($branch['definition']['id'] ?? '') === (string) $id)
                        ->sortBy(fn (array $branch) => (int) ($branch['order'] ?? PHP_INT_MAX))
                        ->map(function (array $branch) use ($serviceTypeId, $params) {
                            $definition = (new VehiclePricingCalculationDefinition)->forceFill($branch['definition']);
                            $serviceType = $this->resolveCalculationServiceType($serviceTypeId, $params);
                            if ($serviceType) {
                                $serviceType = clone $serviceType;
                                $serviceType->pricing_basis = 'vehicle_class';
                            }
                            $definition->setRelation('serviceType', $serviceType);

                            return $definition;
                        })->values();
                    if ($calculationDefinitions->isEmpty()) {
                        throw new \DomainException('The accepted Tour pricing branch snapshots are incomplete. Final pricing was stopped.');
                    }
                } else {
                    $definitionData = data_get($lock, 'definition');
                    if (!is_array($definitionData) || (string) ($definitionData['id'] ?? '') !== (string) data_get($lock, 'definition_id')) {
                        throw new \DomainException('The accepted Tour pricing definition snapshot is missing or incomplete. Final pricing was stopped.');
                    }
                    $definition = (new VehiclePricingCalculationDefinition)->forceFill($definitionData);
                    $definition->setRelation('serviceType', $this->resolveCalculationServiceType($serviceTypeId, $params));
                    $calculationDefinitions = collect([$definition]);
                }
            }

            if ($calculationDefinitions->isEmpty()) {
                $serviceType = $this->resolveCalculationServiceType($serviceTypeId, $params);
                Log::warning('No active calculation definition found for service type', [
                    'service_type_id' => $serviceTypeId,
                    'service_type_name' => $serviceType?->name,
                ]);

                return $this->calculateFallbackPricing(
                    $params,
                    'No active calculation definition found for this service type',
                    ['reason_code' => 'no_active_calculation_definition']
                );
            }

            // Prepare calculation inputs
            $calculationInputs = $this->prepareCalculationInputs($params);
            $calculationInputs['owner_type'] = $ownerType;
            $calculationInputs['owner_id'] = $ownerId;

            // Ensure journey duration seconds flow through to distance_details
            // (used later for email/cart displays)
            if (!isset($params['duration_seconds'])) {
                $params['duration_seconds'] =
                    $params['journey_duration_seconds'] ?? ($calculationInputs['journey_duration_seconds'] ?? null);
            }

            // Package and slab are two references to the same managed price.
            $usesPackagePricing = $calculationDefinitions->contains(fn($definition) => collect($definition->variables ?? [])
                ->contains(fn($variable) => in_array($variable['name'] ?? null, [
                    'package_included_km',
                    'package_included_hours',
                    'package_has_hour_limit',
                ], true)));
            if ($usesPackagePricing || !empty($calculationInputs['package_id']) || !empty($calculationInputs['slab_definition_id'])) {
                $selection = app(VehiclePricingSlabConfigurationService::class)->resolvePackageSlab(
                    (string) $serviceTypeId,
                    $calculationInputs['package_id'] ?? $calculationInputs['service_package_id'] ?? null,
                    $calculationInputs['slab_definition_id'] ?? null,
                    (float) ($calculationInputs['duration_minutes'] ?? 0),
                    isset($calculationInputs['duration_days']) ? (float) $calculationInputs['duration_days'] : null,
                    $calculationInputs['pricing_mode'] ?? null
                );
                $calculationInputs['slab_definition_id'] = $selection['slab']?->id;
                if ($selection['package']) {
                    $calculationInputs['package_id'] = $selection['package']->id;
                }
            }

            // Resolve Service Package information
            $servicePackageInfo = $this->getServicePackageInformation($calculationInputs);
            if ($trustedTourItem) {
                $lock = data_get($trustedTourItem->metadata, 'pricing_snapshot.tour_pricing_lock', []);
                $primaryBranch = data_get($lock, 'branches.' . (string) ($lock['definition_id'] ?? ''));
                if (is_array($primaryBranch) && array_key_exists('service_package_info', $primaryBranch)) {
                    $servicePackageInfo = $primaryBranch['service_package_info'];
                }
            }

            // No district fallback is applied. Pricing uses the configured
            // calculation rules rather than a country-specific district default.
            $districtInfo = null;

            $orchestration = app(PricingDefinitionOrchestrator::class)->resolve(
                $calculationDefinitions,
                $calculationInputs,
                $appliedCustomizations,
                $servicePackageInfo,
                $districtInfo
            );
            $calculationDefinition = $orchestration['definition'];
            $calculationResult = $orchestration['result'];
            $candidateFailures = $orchestration['candidate_failures'];

            $tourPricingBranches = [];
            if ($captureTourPricingBranches
                && $this->resolveCalculationServiceType($serviceTypeId, $params)?->pricing_basis === 'vehicle_class') {
                $adjustmentQuery = PriceAdjustment::query()
                    ->active()
                    ->valid(
                        Carbon::parse($calculationInputs['from_date'] ?? now()),
                        Carbon::parse($calculationInputs['to_date'] ?? $calculationInputs['from_date'] ?? now())
                    )
                    ->withinUsageLimit()
                    ->forPricingContext($calculationInputs['pricing_context'] ?? 'public')
                    ->forService((string) $serviceTypeId)
                    ->whereNull('vehicle_group_id');
                if ($ownerType && $ownerId) {
                    $adjustmentQuery->where(function ($query) use ($ownerType, $ownerId) {
                        $query->where(fn ($scoped) => $scoped
                            ->where('owner_type', $ownerType)
                            ->where('owner_id', $ownerId))
                            ->orWhereNull('owner_type');
                    });
                } else {
                    $adjustmentQuery->whereNull('owner_type')->whereNull('owner_id');
                }
                $acceptedAdjustments = $adjustmentQuery->orderByPriority()->get()->map(
                    fn (PriceAdjustment $adjustment) => $adjustment->only([
                        'id', 'name', 'description', 'scope', 'service_type_id', 'vehicle_group_id',
                        'owner_type', 'owner_id', 'adjustment_type', 'percentage_change',
                        'fixed_amount_change', 'applies_to', 'applicable_contexts',
                        'minimum_booking_amount', 'maximum_discount_amount', 'is_active',
                        'priority', 'is_cumulative', 'valid_from', 'valid_to', 'usage_limit',
                        'usage_count', 'created_at',
                    ])
                )->values()->all();
                $branchOrder = 0;
                foreach ($calculationDefinitions as $candidate) {
                    $candidateOrder = $branchOrder++;
                    $definition = clone $candidate;
                    $definition->setRelation('serviceType', $this->resolveCalculationServiceType($serviceTypeId, $params));
                    $definition->conditions = [];
                    $branchResult = $definition->calculatePrice(
                        $calculationInputs,
                        $appliedCustomizations,
                        $servicePackageInfo,
                        $districtInfo
                    );
                    if (($branchResult['calculation_success'] ?? false) !== true) {
                        continue;
                    }
                    $conditionFields = collect($candidate->conditions ?? [])
                        ->flatMap(fn ($condition) => array_filter([
                            $condition['field'] ?? null,
                            $condition['value_field'] ?? null,
                        ]))
                        ->unique();
                    $tourPricingBranches[(string) $candidate->id] = [
                        'order' => $candidateOrder,
                        'definition' => $candidate->only([
                            'id', 'service_type_id', 'name', 'formula', 'variables', 'conditions',
                            'owner_type', 'owner_id', 'priority',
                        ]),
                        'condition_inputs' => $conditionFields
                            ->filter(fn ($field) => array_key_exists($field, $calculationInputs))
                            ->mapWithKeys(fn ($field) => [$field => $calculationInputs[$field]])
                            ->all(),
                        'resolved_variables' => $branchResult['resolved_variables'] ?? [],
                        'rate_sources' => $branchResult['rate_sources'] ?? [],
                        'service_package_info' => $servicePackageInfo,
                        'package_included_km' => $calculationInputs['package_included_km']
                            ?? data_get($branchResult, 'km_calculations.allowed_km'),
                        'slab_information' => $branchResult['slab_info'] ?? null,
                        'price_adjustments' => $acceptedAdjustments,
                    ];
                }
            }

            if (!$calculationDefinition || !$calculationResult) {
                Log::warning('No calculation definition matched the pricing scenario', [
                    'service_type_id' => $serviceTypeId,
                    'service_type_name' => $this->resolveCalculationServiceType($serviceTypeId, $params)?->name,
                    'candidate_ids' => $calculationDefinitions->pluck('id')->all(),
                    'candidate_names' => $calculationDefinitions->pluck('name')->all(),
                    'candidate_failures' => $candidateFailures,
                    'inputs' => $calculationInputs,
                ]);

                return $this->calculateFallbackPricing(
                    $params,
                    'No calculation definition could price this scenario',
                    [
                        'reason_code' => 'no_matching_calculation_definition',
                        'candidate_failures' => collect($candidateFailures)
                            ->map(fn(array $failure) => [
                                'definition_id' => $failure['definition_id'] ?? null,
                                'reason' => $failure['reason'] ?? 'unknown',
                                'missing_variables' => array_values($failure['missing_variables'] ?? []),
                            ])
                            ->values()
                            ->all(),
                    ]
                );
            }

            // Transform result to standard pricing structure
            if (isset($calculationInputs['distance_policy'])) {
                $params['contractual_distance_calculation'] = $calculationInputs;
            }
            $transformed = $this->transformCalculationResult($calculationResult, $params, $mode, $servicePackageInfo);
            foreach (['pickup_distance', 'delivery_distance', 'total_distance'] as $distanceKey) {
                if (array_key_exists($distanceKey, $calculationInputs)) {
                    $transformed['distance_details'][$distanceKey] = $calculationInputs[$distanceKey];
                }
            }
            $transformed['calculation_metadata']['candidate_failures'] = collect($candidateFailures)
                ->map(fn(array $failure) => [
                    'definition_id' => $failure['definition_id'] ?? null,
                    'reason' => $failure['reason'] ?? 'unknown',
                    'missing_variables' => array_values($failure['missing_variables'] ?? []),
                    'condition_results' => $failure['condition_results'] ?? [],
                ])
                ->values()
                ->all();
            if ($tourPricingBranches !== []) {
                $transformed['_tour_pricing_branches'] = $tourPricingBranches;
            }
            $transformed['calculation_metadata']['runtime_context'] = collect($calculationInputs)
                ->only([
                    'from_date',
                    'to_date',
                    'from_time',
                    'to_time',
                    'is_weekend',
                    'is_holiday',
                    'month',
                    'day_of_week',
                    'holiday_context',
                    'customer_type',
                    'customer_tier',
                    'owner_type',
                    'owner_id',
                    'pricing_context',
                    'requested_pricing_context',
                    'requested_service_type_id',
                    'pricing_service_type_id',
                    'requested_service_package_id',
                    'pricing_service_package_id',
                    'is_self_driven',
                    'booking_type',
                    'package_id',
                    'slab_definition_id',
                    'package_included_km',
                    'additional_stops',
                    'stops',
                    'manual_additional_charge',
                    'late_return_fee',
                ])
                ->all();
            $transformed['pricing_scope'] = [
                'source' => 'global_definition',
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
                'pricing_context' => $calculationInputs['pricing_context'] ?? 'public',
                'requested_pricing_context' => $params['requested_pricing_context']
                    ?? ($calculationInputs['pricing_context'] ?? 'public'),
                'requested_service_type_id' => $params['requested_service_type_id'] ?? $serviceTypeId,
                'pricing_service_type_id' => $params['pricing_service_type_id'] ?? $serviceTypeId,
                'requested_service_package_id' => $params['requested_service_package_id']
                    ?? ($params['package_id'] ?? $params['service_package_id'] ?? null),
                'pricing_service_package_id' => $params['pricing_service_package_id']
                    ?? ($params['package_id'] ?? $params['service_package_id'] ?? null),
                'calculation_definition_id' => $calculationDefinition->id,
                'calculation_definition_name' => $calculationDefinition->name,
            ];

            return $transformed;

        } catch (\DomainException $e) {
            throw ValidationException::withMessages([
                'distance_policy' => $e->getMessage(),
            ]);
        } catch (QueryException $e) {
            // A PostgreSQL transaction cannot continue after a failed query.
            // Let the outer transaction roll back (and retry deadlocks) rather
            // than returning fallback pricing from an aborted transaction.
            throw $e;
        } catch (\Exception $e) {
            Log::error('Dynamic pricing calculation failed: ' . $e->getMessage(), [
                'params' => $params,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->calculateFallbackPricing(
                $params,
                'Pricing calculation failed unexpectedly',
                ['reason_code' => 'calculation_error']
            );
        }
    }

    /**
     * Prepare inputs for calculation definition execution
     * Supports saved-location distance calculations and airport pricing.
     */
    private function resolveCalculationServiceType(mixed $serviceTypeId, array $params): ?ServiceType
    {
        if (!$serviceTypeId) {
            return null;
        }

        $isUuid = is_string($serviceTypeId) && Str::isUuid($serviceTypeId);
        $requestedContext = $isUuid ? null : $this->resolvePricingContext($params);
        $cacheKey = $isUuid
            ? 'id:' . strtolower($serviceTypeId)
            : 'lookup:' . $requestedContext . ':' . (string) $serviceTypeId;
        $request = request();
        $cache = $request->attributes->get('booking_flow.calculation_service_types', []);

        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        if ($isUuid) {
            // UUID inputs retain the exact persisted service type, independent
            // of the current pricing surface.
            $serviceType = ServiceType::query()->where('id', $serviceTypeId)->first();
        } else {
            $serviceTypeQuery = match ($requestedContext) {
                'portal' => ServiceType::portalContext(),
                'public' => ServiceType::publicContext(),
                default => ServiceType::query(),
            };
            $serviceType = $serviceTypeQuery
                ->where(function ($query) use ($serviceTypeId) {
                    $query->where('code', $serviceTypeId)
                        ->orWhere('name', $serviceTypeId);
                })
                ->first();
        }

        $cache[$cacheKey] = $serviceType;
        $request->attributes->set('booking_flow.calculation_service_types', $cache);

        return $serviceType;
    }

    private function includeGarageDistanceForPricing(): bool
    {
        if ($this->includeGarageDistanceForPricing === null) {
            $settings = app(WebsiteSettingsService::class)->getBookingSettings();
            $this->includeGarageDistanceForPricing = filter_var(
                $settings['include_garage_distance_in_pricing'] ?? true,
                FILTER_VALIDATE_BOOLEAN
            );
        }

        return $this->includeGarageDistanceForPricing;
    }

    private function prepareCalculationInputs(array $params): array
    {
        $hasDurationMinutes = array_key_exists('duration_minutes', $params) && is_numeric($params['duration_minutes']);
        $hasDurationHours = array_key_exists('duration_hours', $params) && is_numeric($params['duration_hours']);
        $hasDurationDays = array_key_exists('duration_days', $params) && is_numeric($params['duration_days']);

        $inputs = [];
        if (array_key_exists('vehicle_group_id', $params)) {
            $inputs['vehicle_group_id'] = $params['vehicle_group_id'];
        }
        if (array_key_exists('vehicle_class_id', $params)) {
            $inputs['vehicle_class_id'] = $params['vehicle_class_id'];
        }

        // Missing duration is missing evidence, not an implicit one-day hire.
        // When multiple units are supplied, exact minutes are canonical.
        if ($hasDurationMinutes || $hasDurationHours || $hasDurationDays) {
            $durationMinutes = $hasDurationMinutes
                ? (float) $params['duration_minutes']
                : ($hasDurationHours
                    ? (float) $params['duration_hours'] * 60
                    : (float) $params['duration_days'] * 1440);
            $durationHours = $durationMinutes / 60;
            $durationDays = $hasDurationDays
                ? (float) $params['duration_days']
                : ($durationHours >= 24 ? (float) ceil($durationHours / 24) : 0.0);

            $inputs += [
                'duration_hours' => $durationHours,
                'duration_minutes' => $durationMinutes,
                'duration_days' => $durationDays,
                'number_of_days' => array_key_exists('number_of_days', $params) && is_numeric($params['number_of_days'])
                    ? max(1, (int) $params['number_of_days'])
                    : max(1, (int) ceil($durationMinutes / 1440)),
            ];
        }

        if (isset($params['pricing_mode'])) {
            $inputs['pricing_mode'] = $params['pricing_mode'];
        }

        // Runtime/final-pricing flows provide measured values directly instead
        // of asking Google Maps to estimate the original route again.
        foreach ([
            'journey_distance',
            'total_distance',
            'actual_distance',
            'delivery_distance',
            'pickup_distance',
            'accepted_to_pickup_distance',
            'extra_km',
            'extra_hours',
            'extra_minutes',
            'waiting_hours',
            'waiting_minutes',
            'pickup_waiting_minutes',
            'hire_waiting_minutes',
            'total_waiting_minutes',
            'recovery_hours',
            'recovery_minutes',
            'overtime_hours',
            'overtime_minutes',
            'additional_stops',
            'stops',
            'manual_additional_charge',
            'late_return_fee',
        ] as $runtimeInput) {
            if (array_key_exists($runtimeInput, $params) && is_numeric($params[$runtimeInput])) {
                $inputs[$runtimeInput] = (float) $params[$runtimeInput];
            }
        }
        $inputs['pickup_distance'] = is_numeric($inputs['pickup_distance'] ?? null)
            ? (float) $inputs['pickup_distance']
            : 0.0;
        $inputs['delivery_distance'] = is_numeric($inputs['delivery_distance'] ?? null)
            ? (float) $inputs['delivery_distance']
            : 0.0;
        $inputs['additional_stops_count'] = is_numeric($params['additional_stops_count'] ?? null)
            ? (float) $params['additional_stops_count']
            : (float) ($inputs['additional_stops'] ?? $inputs['stops'] ?? 0);
        if (array_key_exists('is_self_driven', $params)) {
            $inputs['is_self_driven'] = filter_var(
                $params['is_self_driven'],
                FILTER_VALIDATE_BOOL,
                FILTER_NULL_ON_FAILURE
            ) ?? (bool) $params['is_self_driven'];
        }
        if (!empty($params['booking_type'])) {
            $inputs['booking_type'] = (string) $params['booking_type'];
        } elseif (array_key_exists('is_self_driven', $inputs)) {
            $inputs['booking_type'] = $inputs['is_self_driven'] ? 'self_drive' : 'with_driver';
        }

        // Preserve the booking/search date window for downstream pricing rules
        // such as price adjustment validity checks.
        if (!empty($params['from_date'])) {
            $inputs['from_date'] = $params['from_date'];
        }
        if (!empty($params['to_date'])) {
            $inputs['to_date'] = $params['to_date'];
        }
        if (!empty($params['from_time'])) {
            $inputs['from_time'] = $params['from_time'];
        }
        if (!empty($params['to_time'])) {
            $inputs['to_time'] = $params['to_time'];
        }
        if (!empty($params['pickup_date'])) {
            $inputs['pickup_date'] = $params['pickup_date'];
        }
        if (!empty($params['dropoff_date'])) {
            $inputs['dropoff_date'] = $params['dropoff_date'];
        }
        if (!empty($params['return_date'])) {
            $inputs['return_date'] = $params['return_date'];
        }

        // Detect airport locations (for applying airport pricing rules)
        $pickupIsAirport = false;
        $dropoffIsAirport = false;

        // Get service type for minimum KM lookup
        $serviceTypeId = $params['service_type_id'] ?? $params['service_type'] ?? null;
        $minimumKm = null;

        $serviceType = $this->resolveCalculationServiceType($serviceTypeId, $params);
        $inputs['include_garage_distance'] = $this->includeGarageDistanceForPricing();
        $isWithDriver = $this->isWithDriverService($serviceType?->code ?? (string) $serviceTypeId);
        $dropoffLocation = $this->normalizeLocationInput($params['dropoff_location'] ?? []);
        $deliveryLocation = $isWithDriver && $this->isValidLocationArray($dropoffLocation)
            ? $dropoffLocation
            : ($params['pickup_location'] ?? []);
        $inputs['delivery_location_is_default_garage'] = $this->isDefaultGarageLocation(
            $this->normalizeLocationInput($deliveryLocation)
        );
        $pickupLocationForWaiver = $this->normalizeLocationInput($params['pickup_location'] ?? []);
        $dropoffLocationForWaiver = $this->normalizeLocationInput($params['dropoff_location'] ?? []);
        if (!$this->isValidLocationArray($dropoffLocationForWaiver)) {
            $dropoffLocationForWaiver = $pickupLocationForWaiver;
        }
        $inputs['pickup_and_dropoff_at_saved_location'] = $this->isConfiguredSavedLocation(
            $pickupLocationForWaiver
        ) && $this->isConfiguredSavedLocation($dropoffLocationForWaiver);

        if ($serviceType && $serviceType->minimum_km > 0) {
            $minimumKm = (float) $serviceType->minimum_km;
            $inputs['minimum_km'] = $minimumKm;
            $inputs['minimum_km_source'] = 'service_type';
        }

        if ($serviceType !== null && $minimumKm === null) {
            $configuredMinimumKm = $this->configuredDefaultMinimumKm ??= (float) (
                app(WebsiteSettingsService::class)->getBookingSettings()['booking_default_minimum_km']
                ?? config('booking.default_minimum_km', 1)
            );
            if ($configuredMinimumKm > 0) {
                $minimumKm = $configuredMinimumKm;
                $inputs['minimum_km'] = $minimumKm;
                $inputs['minimum_km_source'] = 'system_default';

                Log::warning('prepareCalculationInputs: Using configured system minimum KM', [
                    'service_type_id' => $serviceType?->id ?? $serviceTypeId,
                    'service_type_name' => $serviceType?->name,
                    'minimum_km' => $minimumKm,
                ]);
            }
        }

        $inputs['pricing_context'] = $this->resolvePricingContext($params, $serviceType);
        foreach ([
            'requested_pricing_context',
            'requested_service_type_id',
            'pricing_service_type_id',
        ] as $auditKey) {
            if (array_key_exists($auditKey, $params)) {
                $inputs[$auditKey] = $params[$auditKey];
            }
        }

        // Final/mobile pricing supplies measured telemetry directly rather than
        // route locations. Enforce the same minimum charge used by route-based
        // pricing while retaining the measured value for audit/display.
        if (
            $minimumKm !== null
            && isset($inputs['journey_distance'])
            && is_numeric($inputs['journey_distance'])
            && (float) $inputs['journey_distance'] < $minimumKm
        ) {
            $actualDistance = max(0, (float) $inputs['journey_distance']);
            $inputs['actual_journey_distance'] = $actualDistance;
            $inputs['journey_distance'] = $minimumKm;
            $inputs['total_distance'] = max(
                $minimumKm,
                is_numeric($inputs['total_distance'] ?? null)
                ? (float) $inputs['total_distance']
                : 0
            );
            $inputs['minimum_km_applied'] = true;
            $inputs['distance_source'] = 'measured_below_'
                . ($inputs['minimum_km_source'] ?? 'service_type')
                . '_minimum';
        } elseif (isset($inputs['journey_distance']) && is_numeric($inputs['journey_distance'])) {
            $inputs['minimum_km_applied'] = false;
            $inputs['distance_source'] = $inputs['distance_source'] ?? 'measured';
        }

        if (isset($params['district_id'])) {
            $inputs['district_id'] = $params['district_id'];
        }

        if (isset($params['package_id']) || isset($params['service_package_id'])) {
            $inputs['package_id'] = $params['package_id'] ?? $params['service_package_id'];
        }
        if (isset($params['slab_definition_id'])) {
            $inputs['slab_definition_id'] = $params['slab_definition_id'];
        }

        if (isset($params['package_included_km']) && is_numeric($params['package_included_km'])) {
            $inputs['package_included_km'] = (float) $params['package_included_km'];
        }

        $calculationRequirements = $this->getDynamicCalculationRequirements($params);
        $routeDistanceRequired = $serviceType?->pricing_mode !== 'day'
            && ($calculationRequirements['trip_mode'] ?? null) !== 'open_package'
            && !($calculationRequirements['disable_distance_estimate'] ?? false);

        if (
            !$routeDistanceRequired && $inputs['include_garage_distance']
            && is_array($params['pickup_location'] ?? null) && is_array($params['dropoff_location'] ?? null)
            && $this->isLocationPayloadUsable($params['pickup_location'])
            && $this->isLocationPayloadUsable($params['dropoff_location'])
            && !isset($params['journey_distance'])
        ) {
            [$pickupLeg, $deliveryLeg, $garageDistanceError] = $this->calculateGarageLegs(
                $this->normalizeLocationInput($params['pickup_location']),
                $this->normalizeLocationInput($params['dropoff_location'])
            );
            if ($pickupLeg === null || $deliveryLeg === null) {
                throw new \DomainException($garageDistanceError);
            }
            $inputs['pickup_distance'] = round((float) $pickupLeg['distance_km'], 2);
            $inputs['delivery_distance'] = round((float) $deliveryLeg['distance_km'], 2);
            $inputs['total_distance'] = round((float) ($inputs['journey_distance'] ?? 0) + $inputs['pickup_distance'] + $inputs['delivery_distance'], 2);
        }

        if (
            $routeDistanceRequired
            && is_array($params['pickup_location'] ?? null)
            && is_array($params['dropoff_location'] ?? null)
            && $this->isLocationPayloadUsable($params['pickup_location'])
            && $this->isLocationPayloadUsable($params['dropoff_location'])
        ) {
            $pickupLocation = $this->normalizeLocationInput($params['pickup_location']);
            $dropoffLocation = $this->normalizeLocationInput($params['dropoff_location']);
            $additionalPickupLocations = $this->extractAdditionalLocationsFromParams($params, 'pickup');
            $additionalDropoffLocations = $this->extractAdditionalLocationsFromParams($params, 'dropoff');
            $orderedAdditionalStops = $this->extractOrderedAdditionalStopsFromParams($params);

            $pickupIsAirport = $this->isAirportLocation($pickupLocation);
            $dropoffIsAirport = $this->isAirportLocation($dropoffLocation);

            $inputs['pickup_is_airport'] = $pickupIsAirport;
            $inputs['dropoff_is_airport'] = $dropoffIsAirport;

            $corporatePolicyServiceTypeId = isset($serviceType) && $serviceType instanceof ServiceType
                ? (string) $serviceType->id
                : (is_string($serviceTypeId) && Str::isUuid($serviceTypeId) ? $serviceTypeId : null);
            $serviceType = $params['service_type'] ?? null;

            $distanceCalculations = $this->calculateRouteDistances(
                $pickupLocation,
                $dropoffLocation,
                $serviceType,
                $additionalPickupLocations,
                $additionalDropoffLocations,
                $orderedAdditionalStops,
                $params['corporate_account_id'] ?? null,
                $corporatePolicyServiceTypeId,
                $params['currency'] ?? null,
            );

            if (!is_numeric($distanceCalculations['journey_distance'] ?? null)) {
                throw new \RuntimeException(
                    'Verified journey distance is required before route pricing can be calculated.'
                );
            }

            if ($distanceCalculations['garage_distance_failed'] ?? false) {
                throw new \DomainException($distanceCalculations['garage_distance_error'] ?? 'Garage route distances could not be calculated. Check Google Routes API access and location coordinates.');
            }

            // Apply minimum KM rule: if journey distance is below minimum, use minimum for pricing
            if ($minimumKm !== null && isset($distanceCalculations['journey_distance'])) {
                $actualDistance = (float) $distanceCalculations['journey_distance'];
                if ($actualDistance >= 0 && $actualDistance < $minimumKm) {
                    // Store original distance for display purposes
                    $distanceCalculations['actual_journey_distance'] = $actualDistance;
                    $distanceCalculations['minimum_km_applied'] = true;
                    $distanceCalculations['minimum_km'] = $minimumKm;
                    // Use minimum KM for pricing calculations
                    $distanceCalculations['journey_distance'] = $minimumKm;

                    // CRITICAL: Update total_distance to reflect minimum km
                    // If include_garage_distance is false, total_distance = journey_distance
                    // If include_garage_distance is true, total_distance = journey + pickup + delivery
                    $includeGarageDistance = $distanceCalculations['include_garage_distance'] ?? false;
                    if (!$includeGarageDistance) {
                        // When garage distance is not included, total_distance should equal journey_distance
                        $distanceCalculations['total_distance'] = $minimumKm;
                    } else {
                        // When garage distance is included, recalculate total with minimum km
                        $pickupDistance = $distanceCalculations['pickup_distance'] ?? 0;
                        $deliveryDistance = $distanceCalculations['delivery_distance'] ?? 0;
                        $distanceCalculations['total_distance'] = round($minimumKm + $pickupDistance + $deliveryDistance, 2);
                    }

                } else {
                    $distanceCalculations['minimum_km_applied'] = false;
                    $distanceCalculations['minimum_km'] = $minimumKm;
                    $distanceCalculations['actual_journey_distance'] = $actualDistance;
                }
            }

            $inputs = array_merge($inputs, $distanceCalculations);

            // Log distance calculation mode for debugging
        }

        // Add customer-specific inputs
        if (!empty($params['pricing_customer_profile_resolved'])) {
            $customerProfile = $params['pricing_customer_profile'] ?? [];
            if (is_array($customerProfile) && $customerProfile !== []) {
                $inputs['customer_type'] = $customerProfile['customer_type'] ?? 'regular';
                $inputs['customer_tier'] = $customerProfile['customer_tier'] ?? 'standard';
            }
        } elseif (isset($params['customer_id'])) {
            $customer = Customer::find($params['customer_id']);
            if ($customer) {
                $inputs['customer_type'] = $customer->customer_type ?? 'regular';
                $inputs['customer_tier'] = $customer->tier ?? 'standard';
            }
        }

        // Add time-based factors
        if (isset($params['from_date'])) {
            $fromDate = Carbon::parse($params['from_date']);
            $holidayContext = $params['precomputed_holiday_context']
                ?? app(PricingHolidayCalendarService::class)->evaluate($fromDate);
            $inputs['is_weekend'] = $fromDate->isWeekend() ? 1 : 0;
            $inputs['is_holiday'] = $holidayContext['is_holiday'] ? 1 : 0;
            $inputs['holiday_context'] = $holidayContext;
            $inputs['month'] = $fromDate->month;
            $inputs['day_of_week'] = $fromDate->dayOfWeek;
        }

        // Location-free administrative previews may use the configured minimum.
        // A real route with unavailable distance must never be priced this way.
        $hasRequestedRoute = !empty($params['pickup_location']) && !empty($params['dropoff_location']);
        if (!$hasRequestedRoute && !isset($inputs['total_distance']) && isset($inputs['minimum_km']) && $inputs['minimum_km'] > 0) {
            $inputs['total_distance'] = $inputs['minimum_km'];
            $inputs['journey_distance'] = $inputs['minimum_km'];
            $inputs['minimum_km_applied'] = true;
            $inputs['distance_source'] = ($inputs['minimum_km_source'] ?? 'service_type') . '_minimum';

        }
        if (($params['_trusted_tour_booking_item'] ?? null) instanceof BookingItem) {
            $inputs['_trusted_tour_booking_item'] = $params['_trusted_tour_booking_item'];
        }

        return $inputs;
    }

    private function shouldUsePublicServiceContext(array $params): bool
    {
        $flag = $params['service_type_context']
            ?? $params['service_context']
            ?? $params['request_context']
            ?? $params['pricing_context']
            ?? null;

        if (is_string($flag)) {
            return strtolower(trim($flag)) === 'public';
        }

        return $flag === true;
    }

    private function resolvePricingContext(array $params, ?ServiceType $serviceType = null): string
    {
        $isCorporate = !empty($params['corporate_account_id']) || filter_var(
            $params['is_corporate_booking'] ?? false,
            FILTER_VALIDATE_BOOL
        );

        if ($isCorporate) {
            return 'corporate';
        }

        $candidate = $params['pricing_context']
            ?? $params['service_type_context']
            ?? $params['service_context']
            ?? $params['request_context']
            ?? $serviceType?->context;
        $candidate = is_string($candidate) ? strtolower(trim($candidate)) : null;

        $candidate = in_array($candidate, PriceAdjustment::APPLICABLE_CONTEXTS, true)
            ? $candidate
            : 'public';

        return $candidate === 'portal'
            ? app(PricingContextPolicyService::class)->effectiveContext($candidate)
            : $candidate;
    }

    /**
     * Transform calculation result to standard pricing structure
     * Enhanced to properly extract distance_details and adjustment_details for frontend consumption
     */
    private function transformCalculationResult(
        array $calculationResult,
        array $params,
        string $mode,
        ?array $resolvedServicePackageInfo = null
    ): array
    {
        $totalAmount = $calculationResult['total_amount'] ?? 0;
        $totalAmountWithoutCustomizations = $calculationResult['total_amount_without_customizations'] ?? 0;
        $breakdown = $calculationResult['breakdown'] ?? [];
        $kmCalculations = $calculationResult['km_calculations'] ?? [];
        $slabInfo = $calculationResult['slab_info'] ?? [];
        $servicePackageInfo = $calculationResult['service_package_info']
            ?? $resolvedServicePackageInfo
            ?? $this->resolveServicePackageInfoFromParams($params);
        $adjustmentDetails = $calculationResult['adjustment_details'] ?? [];
        $contractual = $params['contractual_distance_calculation'] ?? null;
        $movementCharge = (float) ($contractual['contractual_movement_charge'] ?? 0);
        if ($movementCharge > 0) {
            $totalAmount += $movementCharge;
            $totalAmountWithoutCustomizations += $movementCharge;
            $breakdown[] = [
                'component' => 'Contractual movement charge',
                'amount' => $movementCharge,
                'calculation' => 'Defined origin/pickup and drop-off/defined return legs',
            ];
        }

        // Build distance_details from km_calculations, selected service package, and slab info.
        // For day packages the selected service package is the canonical source of allowed KM.
        $distanceDetails = $this->buildDistanceDetails(
            $kmCalculations,
            $slabInfo,
            $servicePackageInfo,
            $params['service_type_id'] ?? null,
            $params['vehicle_group_id'] ?? null,
            $params['duration_seconds'] ?? null,
            !empty($params['corporate_account_id']) ? 'corporate' : null,
            $params['corporate_account_id'] ?? null
        );
        // Keep the published extra-kilometre rate in step with every price
        // adjustment component, including the default total_price component.
        $extraKmRate = (float) ($distanceDetails['extra_km_price'] ?? 0);
        $rateAdjustmentGroups = collect(data_get($adjustmentDetails, 'adjustments', []))
            ->filter(fn (array $adjustment): bool => in_array($adjustment['applies_to'] ?? null, ['base_price', 'km_charges', 'total_price'], true))
            ->groupBy('applies_to');
        foreach ($rateAdjustmentGroups as $componentAdjustments) {
            $firstOriginal = $componentAdjustments->first()['original_amount'] ?? null;
            $lastFinal = $componentAdjustments->last()['final_amount'] ?? null;
            if (is_numeric($firstOriginal) && (float) $firstOriginal > 0 && is_numeric($lastFinal)) {
                $extraKmRate *= max(0, (float) $lastFinal / (float) $firstOriginal);
            }
        }
        if ($extraKmRate > 0) {
            $distanceDetails['extra_km_price'] = round($extraKmRate, 2);
        }
        if (is_array($contractual)) {
            $distanceDetails += [
                'origin_to_pickup_distance' => $contractual['origin_to_pickup_distance'],
                'pickup_distance' => $contractual['pickup_distance'],
                'journey_distance' => $contractual['journey_distance'],
                'dropoff_to_return_distance' => $contractual['dropoff_to_return_distance'],
                'delivery_distance' => $contractual['delivery_distance'],
                'total_billable_distance' => $contractual['total_billable_distance'],
                'total_distance' => $contractual['total_distance'],
            ];
        }
        $resolvedVariables = $calculationResult['resolved_variables']
            ?? data_get($calculationResult, 'calculation_metadata.resolved_variables', []);
        $resolvedVariables = is_array($resolvedVariables) ? $resolvedVariables : [];
        if (is_numeric($resolvedVariables['accepted_to_pickup_distance'] ?? null)) {
            $distanceDetails['accepted_to_pickup_distance'] = (float) $resolvedVariables['accepted_to_pickup_distance'];
        }

        // Build standard pricing structure
        $result = [
            'base_amount' => $totalAmount,
            'total_amount' => $totalAmount,
            'total_amount_without_customizations' => $totalAmountWithoutCustomizations,
            'breakdown' => $this->formatPricingBreakdown($breakdown),
            'distance_details' => $distanceDetails,
            'adjustment_details' => $adjustmentDetails,
            'distance_charge_totals' => $calculationResult['distance_charge_totals'] ?? [],
            'distance_charge_rates' => $calculationResult['distance_charge_rates'] ?? [],
            'distance_policy' => $contractual['distance_policy'] ?? null,
            'contractual_route' => $contractual['contractual_route'] ?? null,
            'contractual_movement_charge' => $movementCharge ?: null,
            'formula_evaluation' => $calculationResult['formula_evaluation'] ?? null,
            'package_info' => $servicePackageInfo ? [
                'id' => (string) $servicePackageInfo['id'],
                'name' => $servicePackageInfo['name'] ?? null,
                'code' => $servicePackageInfo['code'] ?? null,
                'description' => data_get($servicePackageInfo, 'service_package.description'),
                'max_km_per_day' => $servicePackageInfo['max_km_per_day'] ?? null,
                'max_km_per_package' => $servicePackageInfo['max_km_per_package'] ?? null,
                'default_duration_hours' => $servicePackageInfo['default_duration_hours'] ?? 0,
                'default_duration_minutes' => $servicePackageInfo['default_duration_minutes'] ?? 0,
                'charges_extra_hours' => (bool) ($servicePackageInfo['charges_extra_hours'] ?? false),
                'charges_extra_km' => (bool) ($servicePackageInfo['charges_extra_km'] ?? true),
                'rate_type' => $servicePackageInfo['rate_type'] ?? null,
                'snapshotted_at' => now()->toIso8601String(),
            ] : null,
            'calculation_metadata' => [
                'definition_used' => $calculationResult['definition_id'] ?? null,
                'variables_used' => $calculationResult['variables_used'] ?? [],
                'resolved_variables' => $calculationResult['resolved_variables'] ?? [],
                'distance_charge_totals' => $calculationResult['distance_charge_totals'] ?? [],
                'distance_charge_rates' => $calculationResult['distance_charge_rates'] ?? [],
                'rate_sources' => $calculationResult['rate_sources'] ?? [],
                'formula_evaluation' => $calculationResult['formula_evaluation'] ?? null,
                'conditions_evaluated' => $calculationResult['conditions_evaluated'] ?? [],
                'calculation_mode' => $mode,
            ],
        ];

        // Add detailed breakdown if full calculation mode
        if (in_array($mode, ['full_calculation', 'final_calculation'], true)) {
            $result['detailed_breakdown'] = $calculationResult['detailed_breakdown'] ?? [];
            $result['km_calculations'] = $kmCalculations;
            $result['slab_information'] = $slabInfo;
        }

        return $result;
    }

    private function resolveServicePackageInfoFromParams(array $params): ?array
    {
        $packageType = $params['package_type'] ?? null;
        if (is_array($packageType) && !empty($packageType)) {
            return [
                'id' => $packageType['id'] ?? null,
                'name' => $packageType['name'] ?? null,
                'code' => $packageType['code'] ?? null,
                'service_package' => null,
                'max_km_per_day' => $packageType['max_km_per_day'] ?? null,
                'max_km_per_package' => $packageType['max_km_per_package'] ?? null,
                'price_multiplier' => $packageType['price_multiplier'] ?? null,
                'rate_type' => $packageType['rate_type'] ?? null,
                'default_duration_hours' => $packageType['default_duration_hours'] ?? null,
                'default_duration_minutes' => $packageType['default_duration_minutes'] ?? 0,
            ];
        }

        $packageId = $params['package_id'] ?? ($params['service_package_id'] ?? null);
        if (!$packageId) {
            return null;
        }

        return $this->getServicePackageInformation([
            'package_id' => $packageId,
        ]);
    }

    /**
     * Build distance_details structure for frontend consumption
     *
     * This method consolidates km limits and extra km rates from:
     * - km_calculations (actual distances and overages)
     * - slab_info (package/daily km limits)
     * - common rate definitions (extra_km_rate per vehicle group)
     *
     * @param  array  $kmCalculations  KM calculations from pricing calculation
     * @param  array|null  $slabInfo  Slab information including km limits
     * @param  string|null  $serviceTypeId  Service type for rate lookup
     * @param  string|null  $vehicleGroupId  Vehicle group for rate lookup
     * @param  int|null  $durationSeconds  Duration in seconds from Google API
     * @return array Distance details for frontend display
     */
    private function buildDistanceDetails(
        array $kmCalculations,
        ?array $slabInfo,
        ?array $servicePackageInfo,
        ?string $serviceTypeId,
        ?string $vehicleGroupId,
        ?int $durationSeconds = null,
        ?string $ownerType = null,
        ?string $ownerId = null
    ): array
    {
        $distanceDetails = [
            'journey_distance' => $kmCalculations['journey_distance'] ?? 0,
            'actual_journey_distance' => $kmCalculations['actual_journey_distance'] ?? ($kmCalculations['journey_distance'] ?? 0),
            'minimum_km' => $kmCalculations['minimum_km'] ?? null,
            'minimum_km_applied' => $kmCalculations['minimum_km_applied'] ?? false,
            'minimum_km_source' => $kmCalculations['minimum_km_source'] ?? null,
            'distance_source' => $kmCalculations['distance_source'] ?? null,
            'allowed_total_km' => null,
            'extra_km' => $kmCalculations['extra_km'] ?? 0,
            'extra_km_price' => null,
            'calculation_type' => $kmCalculations['calculation_type'] ?? 'none',
            'effective_days' => $kmCalculations['effective_days'] ?? 1,
            'free_km_per_day' => null,
            'free_km_per_package' => null,
            'journey_duration_seconds' => $durationSeconds,
        ];

        $allowedKm = $kmCalculations['allowed_km'] ?? null;
        if (
            $allowedKm !== null
            && (float) $allowedKm > 0
            && in_array($distanceDetails['calculation_type'], ['daily', 'package'], true)
        ) {
            $distanceDetails['allowed_total_km'] = (float) $allowedKm;
        }

        // Extract per-day or per-package limits.
        // Prefer the selected service package when present because day-package searches
        // can have package KM that differs from generic slab limits.
        if ($servicePackageInfo) {
            if (isset($servicePackageInfo['max_km_per_day']) && $servicePackageInfo['max_km_per_day'] > 0) {
                $distanceDetails['free_km_per_day'] = (float) $servicePackageInfo['max_km_per_day'];
            }

            if (isset($servicePackageInfo['max_km_per_package']) && $servicePackageInfo['max_km_per_package'] > 0) {
                $distanceDetails['free_km_per_package'] = (float) $servicePackageInfo['max_km_per_package'];
            }
        }

        if ($slabInfo) {
            $slabDefinition = $slabInfo['slab_definition'] ?? null;

            if ($distanceDetails['free_km_per_day'] === null && isset($slabInfo['max_km_per_day']) && $slabInfo['max_km_per_day'] > 0) {
                $distanceDetails['free_km_per_day'] = (float) $slabInfo['max_km_per_day'];
            } elseif ($distanceDetails['free_km_per_day'] === null && $slabDefinition && isset($slabDefinition->max_km_per_day) && $slabDefinition->max_km_per_day > 0) {
                $distanceDetails['free_km_per_day'] = (float) $slabDefinition->max_km_per_day;
            }

            if ($distanceDetails['free_km_per_package'] === null && isset($slabInfo['max_km_per_package']) && $slabInfo['max_km_per_package'] > 0) {
                $distanceDetails['free_km_per_package'] = (float) $slabInfo['max_km_per_package'];
            } elseif ($distanceDetails['free_km_per_package'] === null && $slabDefinition && isset($slabDefinition->max_km_per_package) && $slabDefinition->max_km_per_package > 0) {
                $distanceDetails['free_km_per_package'] = (float) $slabDefinition->max_km_per_package;
            }
        }

        // Get extra_km_rate from common rate definitions
        if ($serviceTypeId && $vehicleGroupId) {
            $extraKmRate = $this->getExtraKmRateForVehicleGroup($serviceTypeId, $vehicleGroupId, $ownerType, $ownerId);

            if ($extraKmRate !== null) {
                $distanceDetails['extra_km_price'] = (float) $extraKmRate;
            }

            $extraHourRate = $this->getCommonRateForVehicleGroup($serviceTypeId, $vehicleGroupId, 'extra_hour_rate', $ownerType, $ownerId);
            if ($extraHourRate && $extraHourRate['value'] !== null) {
                $distanceDetails['extra_hour_price'] = (float) $extraHourRate['value'];
                $distanceDetails['extra_hour_label'] = $extraHourRate['name'] ?: 'Extra Hour Rate';
            }

        }

        return $distanceDetails;
    }

    /**
     * Get extra km rate for a specific vehicle group and service type
     *
     * Looks up the extra_km_rate from common rate definitions.
     * This rate is used for charging extra kilometers beyond the allowed limit.
     *
     * @param  string  $serviceTypeId  Service type ID
     * @param  string  $vehicleGroupId  Vehicle group ID
     * @return float|null Extra km rate or null if not configured
     */
    private function getExtraKmRateForVehicleGroup(string $serviceTypeId, string $vehicleGroupId, ?string $ownerType = null, ?string $ownerId = null): ?float
    {
        try {
            // Look up the extra_km_rate common rate definition for this service type
            /** @var \Illuminate\Database\Eloquent\Collection<int, VehicleGroupCommonRatePricing> $commonRatePricings */
            $commonRatePricings = VehicleGroupCommonRatePricing::with('commonRateDefinition')
                ->whereHas('commonRateDefinition', function ($query) use ($serviceTypeId) {
                    $query->where('code', 'extra_km_rate')
                        ->where(function ($serviceQuery) use ($serviceTypeId) {
                            $serviceQuery->where('service_type_id', $serviceTypeId)
                                ->orWhereNull('service_type_id');
                        })
                        ->where('is_active', true);
                })
                ->where('vehicle_group_id', $vehicleGroupId)
                ->where('is_active', true)
                ->when($ownerType && $ownerId, function ($query) use ($ownerType, $ownerId) {
                    $this->applyOwnerScopeToQuery($query, $ownerType, $ownerId);
                }, fn($query) => $query->whereNull('owner_type')->whereNull('owner_id'))
                ->tap(fn($query) => $this->applyOwnerPriorityOrder($query, $ownerType, $ownerId))
                ->orderBy('priority', 'desc')
                ->get();

            $commonRatePricing = $commonRatePricings->sort(fn($left, $right) => $this->commonRatePricingRank(
                    $left,
                    $serviceTypeId,
                    $ownerType,
                    $ownerId
                ) <=> $this->commonRatePricingRank(
                            $right,
                            $serviceTypeId,
                            $ownerType,
                            $ownerId
                        ))
                ->first();

            if ($commonRatePricing && $commonRatePricing->value !== null) {
                return (float) $commonRatePricing->value;
            }

            // Fallback: Try to get a default rate from the common rate definition itself
            if (!array_key_exists($serviceTypeId, $this->availabilityExtraKmDefinitionCache)) {
                $this->availabilityExtraKmDefinitionCache[$serviceTypeId] = VehiclePricingCommonRateDefinition::where('code', 'extra_km_rate')
                    ->where(function ($query) use ($serviceTypeId) {
                        $query->where('service_type_id', $serviceTypeId)
                            ->orWhereNull('service_type_id');
                    })
                    ->where('is_active', true)
                    ->orderByRaw('CASE WHEN service_type_id = ? THEN 0 ELSE 1 END', [$serviceTypeId])
                    ->orderBy('priority', 'desc')
                    ->first();
            }
            $commonRateDefinition = $this->availabilityExtraKmDefinitionCache[$serviceTypeId];

            $warningKey = $serviceTypeId . ':' . ($commonRateDefinition?->id ?? 'missing-definition');
            if (!isset($this->availabilityExtraKmWarningCache[$warningKey])) {
                $this->availabilityExtraKmWarningCache[$warningKey] = true;
                if ($commonRateDefinition) {
                    Log::warning('Extra KM Rate not configured for vehicle group, no default available', [
                    'vehicle_group_id' => $vehicleGroupId,
                    'vehicle_group_name' => $this->getVehicleGroupInfo($vehicleGroupId)['name'],
                    'service_type_id' => $serviceTypeId,
                    'service_type_name' => $this->resolveCalculationServiceType($serviceTypeId, [])?->name,
                    'common_rate_definition_id' => $commonRateDefinition->id,
                    'common_rate_definition_name' => $commonRateDefinition->name,
                    ]);
                } else {
                    Log::warning('Extra KM Rate definition not found for service type', [
                    'service_type_id' => $serviceTypeId,
                    'service_type_name' => $this->resolveCalculationServiceType($serviceTypeId, [])?->name,
                    ]);
                }
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Error fetching extra km rate', [
                'service_type_id' => $serviceTypeId,
                'service_type_name' => $this->resolveCalculationServiceType($serviceTypeId, [])?->name,
                'vehicle_group_id' => $vehicleGroupId,
                'vehicle_group_name' => $this->getVehicleGroupInfo($vehicleGroupId)['name'],
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Get a configured common rate for a vehicle group and service type.
     */
    private function getCommonRateForVehicleGroup(string $serviceTypeId, string $vehicleGroupId, string $code, ?string $ownerType = null, ?string $ownerId = null): ?array
    {
        try {
            $normalizedCode = Str::lower($code);

            /** @var \Illuminate\Database\Eloquent\Collection<int, VehicleGroupCommonRatePricing> $commonRatePricings */
            $commonRatePricings = VehicleGroupCommonRatePricing::with('commonRateDefinition')
                ->whereHas('commonRateDefinition', function ($query) use ($serviceTypeId, $normalizedCode) {
                    $query->whereRaw('LOWER(code) = ?', [$normalizedCode])
                        ->where(function ($serviceQuery) use ($serviceTypeId) {
                            $serviceQuery->where('service_type_id', $serviceTypeId)
                                ->orWhereNull('service_type_id');
                        })
                        ->where('is_active', true);
                })
                ->where('vehicle_group_id', $vehicleGroupId)
                ->where('is_active', true)
                ->when($ownerType && $ownerId, function ($query) use ($ownerType, $ownerId) {
                    $this->applyOwnerScopeToQuery($query, $ownerType, $ownerId);
                }, fn($query) => $query->whereNull('owner_type')->whereNull('owner_id'))
                ->tap(fn($query) => $this->applyOwnerPriorityOrder($query, $ownerType, $ownerId))
                ->orderBy('priority', 'desc')
                ->get();

            $commonRatePricing = $commonRatePricings->sort(fn($left, $right) => $this->commonRatePricingRank(
                    $left,
                    $serviceTypeId,
                    $ownerType,
                    $ownerId
                ) <=> $this->commonRatePricingRank(
                            $right,
                            $serviceTypeId,
                            $ownerType,
                            $ownerId
                        ))
                ->first();

            if (!$commonRatePricing || $commonRatePricing->value === null) {
                return null;
            }

            return [
                'name' => $commonRatePricing->commonRateDefinition->name ?? null,
                'value' => (float) $commonRatePricing->value,
                'type' => $commonRatePricing->commonRateDefinition->common_rate_type ?? null,
            ];
        } catch (\Exception $e) {
            Log::error('Error fetching common rate for vehicle group', [
                'service_type_id' => $serviceTypeId,
                'service_type_name' => $this->resolveCalculationServiceType($serviceTypeId, [])?->name,
                'vehicle_group_id' => $vehicleGroupId,
                'vehicle_group_name' => $this->getVehicleGroupInfo($vehicleGroupId)['name'],
                'code' => $code,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function applyOwnerScopeToQuery($query, ?string $ownerType, ?string $ownerId): void
    {
        if ($ownerType && $ownerId) {
            $query->where(function ($scopeQuery) use ($ownerType, $ownerId) {
                $scopeQuery->where(function ($scoped) use ($ownerType, $ownerId) {
                    $scoped->where('owner_type', $ownerType)->where('owner_id', $ownerId);
                })->orWhereNull('owner_type');
            });

            return;
        }

        $query->whereNull('owner_type')->whereNull('owner_id');
    }

    private function commonRatePricingRank(
        VehicleGroupCommonRatePricing $pricing,
        string $serviceTypeId,
        ?string $ownerType,
        ?string $ownerId
    ): array
    {
        $ownerExact = $ownerType && $ownerId
            && $pricing->owner_type === $ownerType
            && (string) $pricing->owner_id === (string) $ownerId;

        return [
            (string) $pricing->commonRateDefinition?->service_type_id === (string) $serviceTypeId ? 0 : 1,
            $ownerExact ? 0 : 1,
            -((int) $pricing->priority),
            -((int) ($pricing->commonRateDefinition?->priority ?? 0)),
            (string) $pricing->id,
        ];
    }

    private function applyOwnerPriorityOrder($query, ?string $ownerType, ?string $ownerId): void
    {
        if ($ownerType && $ownerId) {
            $query->orderByRaw(
                'CASE WHEN owner_type = ? AND owner_id = ? THEN 0 ELSE 1 END',
                [$ownerType, $ownerId]
            );

            return;
        }

        $query->orderByRaw('1');
    }

    /**
     * Format pricing breakdown for frontend consumption
     */
    private function formatPricingBreakdown(array $breakdown): array
    {
        $formatted = [];

        foreach ($breakdown as $item) {
            $formatted[] = [
                'name' => $item['description'] ?? $item['component'] ?? 'Unknown Component',
                'amount' => (float) ($item['amount'] ?? 0),
                'calculation' => $item['calculation'] ?? null,
            ];
        }

        return $formatted;
    }

    /**
     * Calculate fallback pricing when dynamic calculation fails
     */
    private function calculateFallbackPricing(
        array $params,
        string $reason = 'No active calculation definition found for this service type',
        array $metadata = []
    ): array
    {
        // Do NOT return fake prices — vehicles without proper pricing
        // should show "Request Quotation" instead of misleading amounts
        return [
            'base_amount' => 0,
            'total_amount' => 0,
            'breakdown' => [],
            'calculation_metadata' => array_merge([
                'fallback_used' => true,
                'requires_quotation' => true,
                'reason' => $reason,
            ], $metadata),
        ];
    }

    /**
     * Get default pricing structure
     */
    private function getDefaultPricingStructure(): array
    {
        return [
            'base_amount' => 0,
            'total_amount' => 0,
            'breakdown' => [],
            'calculation_metadata' => [
                'default_structure' => true,
                'reason' => 'Insufficient parameters for calculation',
            ],
        ];
    }

    /**
     * Enhanced pricing calculation with session-scoped variable customizations
     * Implements session-scoped design: preview vs persist pattern
     * Now supports multi-vehicle group selection
     */
    public function calculatePricing(array $params): array
    {
        try {
            if (empty($params['package_id']) && !empty($params['service_package_id'])) {
                $params['package_id'] = $params['service_package_id'];
            }

            // Get base currency and target currency
            $baseCurrency = $params['base_currency'] ?? $this->currencyService->getBookingBaseCurrency();
            $targetCurrency = $params['currency'] ?? $baseCurrency;
            $sessionId = $params['session_id'] ?? null;
            $bookingId = $params['booking_id'] ?? null;
            $isPreviewCalculation = $params['is_preview_calculation'] ?? true;

            // Calculate rental duration (days and hours)
            $durationServiceType = $this->resolveCalculationServiceType(
                $params['service_type_id'] ?? $params['service_type'] ?? null,
                $params
            );
            $duration = $this->calculatePricingDuration(
                $this->bookingDateTime($params['from_date'], $params['from_time'] ?? null),
                $this->bookingDateTime($params['to_date'], $params['to_time'] ?? null),
                $durationServiceType
            );
            $params['pricing_mode'] ??= $durationServiceType?->pricing_mode;

            // Check if this is multi-group selection or single group
            $isMultiGroup = !empty($params['vehicle_groups']) && count($params['vehicle_groups']) > 1;

            // IMPORTANT: Only resolve vehicle_group_id from vehicle_id if vehicle_group_id is NOT provided
            // When both are provided, the vehicle_group_id takes precedence for pricing
            if (empty($params['vehicle_group_id']) && !empty($params['vehicle_id'])) {
                $vehicle = Vehicle::find($params['vehicle_id']);
                if ($vehicle) {
                    $params['vehicle_group_id'] = $vehicle->vehicle_group_id;
                }
            }

            // Also check 'vehicles' array (multi-select format but with only one item)
            if (empty($params['vehicle_group_id']) && !empty($params['vehicles']) && count($params['vehicles']) === 1) {
                $params['vehicle_group_id'] = $params['vehicles'][0]['group_id'] ?? null;
                if (!empty($params['vehicles'][0]['id']) && empty($params['vehicle_group_id'])) {
                    $vehicle = Vehicle::find($params['vehicles'][0]['id']);
                    if ($vehicle) {
                        $params['vehicle_group_id'] = $vehicle->vehicle_group_id;
                    }
                }
            }

            $hasSingleGroup = !empty($params['vehicle_group_id']) || (!empty($params['vehicle_groups']) && count($params['vehicle_groups']) === 1);

            if ($isMultiGroup) {
                // Handle multi-group pricing calculation
                $result = $this->calculateMultiGroupPricing($params, $duration, $baseCurrency, $targetCurrency);
            } elseif (!empty($params['booking_items'])) {
                // Handle multi-trip (booking items) pricing calculation
                $result = $this->calculateBookingItemsPricing($params, $baseCurrency, $targetCurrency);
            } elseif ($hasSingleGroup) {
                // Handle single group pricing (existing logic)
                $result = $this->calculateSingleGroupPricing($params, $duration, $baseCurrency, $targetCurrency);
            } else {
                throw new \Exception('No vehicle groups specified for pricing calculation');
            }

            return $this->applyOptionalBookingTax($result, $params);
        } catch (\InvalidArgumentException $e) {
            Log::notice('Pricing calculation rejected invalid input', [
                'error' => $e->getMessage(),
                'params' => $params,
            ]);

            throw $e;
        } catch (\DomainException $e) {
            Log::notice('Pricing configuration is incomplete', [
                'error' => $e->getMessage(),
                'params' => $params,
            ]);

            throw $e;
        } catch (\Exception $e) {
            Log::error('Pricing calculation failed', [
                'error' => $e->getMessage(),
                'params' => $params,
            ]);

            throw $e;
        }
    }

    private function applyOptionalBookingTax(array $pricing, array $params): array
    {
        $taxEnabled = filter_var($params['include_tax'] ?? false, FILTER_VALIDATE_BOOL);
        $settings = app(WebsiteSettingsService::class);
        $rate = (float) ($settings->get('tax_rate') ?? config('booking.tax.rate', 0.18));
        if ($rate > 1) {
            $rate /= 100;
        }
        $rate = max(0, min(1, $rate));
        if (isset($pricing['groups']) && isset($pricing['summary'])) {
            $pricing['summary']['total'] = array_sum(array_map(
                fn (array $group): float => (float) data_get($group, 'summary.total', 0),
                $pricing['groups']
            ));
        }
        $taxAmount = 0.0;
        $discount = (float) data_get($pricing, 'discount_summary.total_discount_amount', 0);
        $configuredTaxEnabled = filter_var($settings->get('tax_enabled', config('booking.tax.enabled', true)), FILTER_VALIDATE_BOOL);
        if ($taxEnabled && $configuredTaxEnabled && $rate > 0) {
            $taxableAmount = max(0, (float) data_get($pricing, 'summary.total', 0) - $discount);
            $taxAmount = round($taxableAmount * $rate, 2);
            if (isset($pricing['groups']) && is_array($pricing['groups'])) {
                $remainingTax = $taxAmount;
                foreach ($pricing['groups'] as $index => &$group) {
                    $groupTax = $index === array_key_last($pricing['groups'])
                        ? $remainingTax
                        : round((float) data_get($group, 'summary.total', 0) * $rate, 2);
                    $remainingTax -= $groupTax;
                    $group['tax_amount'] = $groupTax;
                    $group['tax_rate'] = $rate * 100;
                    $group['summary']['total_before_tax'] = (float) data_get($group, 'summary.total', 0);
                    $group['summary']['total'] += $groupTax;
                    if (isset($group['final_breakdown'])) {
                        $group['final_breakdown']['tax_amount'] = $groupTax;
                        $group['final_breakdown']['final_amount'] = (float) data_get($group, 'final_breakdown.amount_after_discount', data_get($group, 'summary.total_before_tax')) + $groupTax;
                    }
                    $itemId = array_keys($pricing['items'] ?? [])[$index] ?? null;
                    if ($itemId !== null) {
                        $pricing['items'][$itemId] = $group;
                    }
                }
                unset($group);
            }
        }

        $pricing['tax_amount'] = $taxAmount;
        $pricing['tax_rate'] = $taxEnabled ? $rate * 100 : 0;
        $pricing['summary']['total_before_tax'] = (float) ($pricing['summary']['total'] ?? 0);
        if (!isset($pricing['groups'])) {
            $pricing['summary']['total'] = (float) ($pricing['summary']['total'] ?? 0) + $taxAmount;
        }
        if (isset($pricing['final_breakdown'])) {
            $pricing['final_breakdown']['tax_amount'] = $taxAmount;
            $pricing['final_breakdown']['final_amount'] = (float) ($pricing['final_breakdown']['amount_after_discount'] ?? $pricing['final_breakdown']['final_amount'] ?? 0) + $taxAmount;
        } elseif ($taxAmount > 0) {
            $pricing['final_breakdown'] = [
                'subtotal_before_discount' => (float) ($pricing['summary']['total_before_tax'] ?? 0),
                'total_discount' => $discount,
                'amount_after_discount' => max(0, (float) ($pricing['summary']['total_before_tax'] ?? 0) - $discount),
                'tax_amount' => $taxAmount,
                'final_amount' => (float) $pricing['summary']['total'],
            ];
        }
        return $pricing;
    }

    /**
     * Calculate pricing for multiple vehicle groups
     */
    private function calculateMultiGroupPricing(array $params, array $duration, string $baseCurrency, string $targetCurrency): array
    {
        $vehicleGroups = $params['vehicle_groups'] ?? [];
        $vehicles = $params['vehicles'] ?? [];
        $selectedAddons = $params['selected_addons'] ?? [];
        $variableCustomizations = $params['variable_customizations'] ?? [];

        $groupPricingResults = [];
        $totalSubtotal = 0;
        $totalAddons = 0;
        $totalAmount = 0;
        $allAppliedCustomizations = [];

        foreach ($vehicleGroups as $groupSelection) {
            $groupId = $groupSelection['id'];
            $quantity = $groupSelection['quantity'];

            // Get group-specific vehicles
            $groupVehicles = array_filter($vehicles, function ($vehicle) use ($groupId) {
                return $vehicle['group_id'] === $groupId;
            });

            // Get group-specific addons
            $groupAddons = array_filter($selectedAddons, function ($addon) use ($groupId) {
                return !isset($addon['vehicle_group_id']) || $addon['vehicle_group_id'] === $groupId;
            });

            // Get group-specific customizations
            $groupCustomizations = array_filter($variableCustomizations, function ($customization) use ($groupId) {
                return !isset($customization['vehicle_group_id']) || $customization['vehicle_group_id'] === $groupId;
            });

            // Calculate pricing for this specific group
            $groupParams = array_merge($params, [
                'vehicle_group_id' => $groupId,
                'vehicles' => array_values($groupVehicles),
                'selected_addons' => array_values($groupAddons),
                'variable_customizations' => array_values($groupCustomizations),
                'quantity' => $quantity,
            ]);

            $groupResult = $this->calculateSingleGroupPricing($groupParams, $duration, $baseCurrency, $targetCurrency);

            // Multiply by quantity for this group
            $groupResult['base_pricing']['total_amount'] *= $quantity;
            $groupResult['addons_pricing']['addons_total'] *= $quantity;
            $groupResult['summary']['total'] *= $quantity;
            $groupResult['summary']['subtotal'] *= $quantity;
            $groupResult['summary']['addons_total'] *= $quantity;

            // Add group metadata
            $groupResult['group_id'] = $groupId;
            $groupResult['quantity'] = $quantity;
            $groupResult['group_info'] = $this->getVehicleGroupInfo($groupId);

            $groupPricingResults[] = $groupResult;

            // Aggregate totals
            $totalSubtotal += $groupResult['summary']['subtotal'];
            $totalAddons += $groupResult['summary']['addons_total'];
            $totalAmount += $groupResult['summary']['total'];

            // Collect all customizations
            if (!empty($groupResult['applied_customizations'])) {
                $allAppliedCustomizations = array_merge($allAppliedCustomizations, $groupResult['applied_customizations']);
            }
        }

        return [
            'success' => true,
            'is_multi_group' => true,
            'currency' => $targetCurrency,
            'duration' => $duration,
            'groups' => $groupPricingResults,
            'applied_customizations' => $allAppliedCustomizations,
            'summary' => [
                'subtotal' => $totalSubtotal,
                'addons_total' => $totalAddons,
                'total' => $totalAmount,
                'currency' => $targetCurrency,
                'group_count' => count($vehicleGroups),
                'total_vehicles' => array_sum(array_column($vehicleGroups, 'quantity')),
            ],
            'calculations' => [
                'base_currency' => $baseCurrency,
                'target_currency' => $targetCurrency,
                'duration_days' => $duration['days'],
                'duration_hours' => $duration['hours'],
                'duration_minutes' => $duration['minutes'],
                'calculated_at' => now()->toISOString(),
            ],
        ];
    }

    /**
     * Calculate pricing for booking items (multi-trip)
     */
    private function calculateBookingItemsPricing(array $params, string $baseCurrency, string $targetCurrency): array
    {
        $bookingItems = $params['booking_items'] ?? [];
        $selectedAddons = $params['selected_addons'] ?? [];
        $variableCustomizations = $params['variable_customizations'] ?? [];

        $itemPricingResults = [];
        $pricingByItemId = [];
        $totalSubtotal = 0;
        $totalAddons = 0;
        $totalAmount = 0;
        $allAppliedCustomizations = [];

        foreach ($bookingItems as $index => $item) {
            // Determine vehicle group ID
            $vehicleGroupId = $item['vehicle_group_id'] ?? null;
            if (!$vehicleGroupId && !empty($item['vehicle_id'])) {
                $vehicle = Vehicle::find($item['vehicle_id']);
                $vehicleGroupId = $vehicle?->vehicle_group_id;
            }

            $vehicleClassId = $item['vehicle_class_id'] ?? null;
            $classPricedItem = ($item['pricing_basis'] ?? null) === 'vehicle_class' && $vehicleClassId;
            if (!$vehicleGroupId && !$classPricedItem) {
                Log::warning("Skipping pricing for item $index: No vehicle group ID found");

                continue;
            }

            // Calculate duration for this item
            $fromDate = $this->bookingDateTime($item['from_date'], $item['from_time'] ?? null);
            $toDate = $this->bookingDateTime($item['to_date'], $item['to_time'] ?? null);
            $itemDurationServiceType = $this->resolveCalculationServiceType(
                $item['service_type_id'] ?? $params['service_type_id'] ?? $params['service_type'] ?? null,
                array_merge($params, $item)
            );
            $duration = $this->calculatePricingDuration($fromDate, $toDate, $itemDurationServiceType);

            // Get item-specific addons and customizations
            // Addons can be in item['addons'] or item['selected_addons']
            $itemAddons = $item['addons'] ?? $item['selected_addons'] ?? [];

            $itemMetadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];

            $itemParams = array_merge($params, $item, [
                'vehicle_group_id' => $vehicleGroupId,
                'from_date' => $item['from_date'],
                'to_date' => $item['to_date'],
                'from_time' => $item['from_time'] ?? '00:00',
                'to_time' => $item['to_time'] ?? '00:00',
                'pricing_mode' => $itemDurationServiceType?->pricing_mode ?? $params['pricing_mode'] ?? null,
                // Overwrite top-level locations with item-specific locations
                'pickup_location' => $item['pickup_location'] ?? $params['pickup_location'] ?? null,
                'dropoff_location' => $item['dropoff_location'] ?? $params['dropoff_location'] ?? null,
                // Route stops for multi-stop point-to-point calculations
                'additional_pickup_locations' => $item['additional_pickup_locations']
                    ?? $itemMetadata['multi_pickup_locations']
                    ?? $params['additional_pickup_locations']
                    ?? [],
                'additional_dropoff_locations' => $item['additional_dropoff_locations']
                    ?? $itemMetadata['multi_dropoff_locations']
                    ?? $params['additional_dropoff_locations']
                    ?? [],
                'ordered_additional_stops' => $item['ordered_additional_stops']
                    ?? $itemMetadata['multi_route_stop_order']
                    ?? $params['ordered_additional_stops']
                    ?? [],
                'service_package_id' => $item['service_package_id']
                    ?? $item['package_id']
                    ?? $itemMetadata['service_package_id']
                    ?? $itemMetadata['package_id']
                    ?? null,
                'slab_definition_id' => $item['slab_definition_id']
                    ?? $itemMetadata['slab_definition_id']
                    ?? null,
                // Use item-specific addons
                'selected_addons' => $itemAddons,
            ]);
            unset($itemParams['extra_km']);

            $itemServiceType = $this->resolveCalculationServiceType(
                $item['service_type_id'] ?? $item['service_type'] ?? null,
                $itemParams
            );
            if ($itemServiceType?->code === 'taxi_meter') {
                $meterPackage = is_array($itemMetadata['taxi_meter_package'] ?? null)
                    ? $itemMetadata['taxi_meter_package']
                    : [];
                $itemParams = array_merge($itemParams, [
                    'meter_package_kind' => $meterPackage['package_kind'] ?? $itemMetadata['meter_package_kind'] ?? null,
                    'meter_included_km' => $meterPackage['included_km'] ?? $itemMetadata['meter_included_km'] ?? null,
                    'meter_included_hours' => $meterPackage['included_hours'] ?? $itemMetadata['meter_included_hours'] ?? null,
                    'meter_fixed_price' => $meterPackage['fixed_price'] ?? $itemMetadata['meter_fixed_price'] ?? null,
                    'meter_extra_per_km' => $meterPackage['extra_per_km'] ?? $itemMetadata['meter_extra_per_km'] ?? null,
                    'meter_extra_per_hour' => $meterPackage['extra_per_hour'] ?? $itemMetadata['meter_extra_per_hour'] ?? null,
                    'meter_actual_km' => 0,
                    'meter_actual_hours' => 0,
                ]);
            }

            if ($classPricedItem) {
                $serviceType = $this->resolveCalculationServiceType($itemParams['service_type_id'] ?? null, $itemParams);
                if ($serviceType?->pricing_basis !== 'vehicle_class') {
                    throw ValidationException::withMessages(['booking_items' => 'A class-priced item must use a class-priced service.']);
                }
                $trustedQuote = $params['_trusted_tour_quote'] ?? null;
                if ($trustedQuote instanceof \App\Models\Tours\TourQuote && $this->trustedTourQuoteMatches($params, $serviceType)) {
                    $classPricing = $trustedQuote->pricing_snapshot ?? [];
                    $classPricing['total_amount'] = (float) $trustedQuote->total_amount;
                } else {
                    $classPricing = $this->calculateDynamicPricing(array_merge($itemParams, ['mode' => 'full_calculation']));
                    if ($targetCurrency !== $baseCurrency) {
                        $classPricing = $this->currencyService->convertPricingStructure($classPricing, $baseCurrency, $targetCurrency);
                    }
                }
                if (
                    !is_numeric($classPricing['total_amount'] ?? null)
                    || !isset($classPricing['calculation_metadata']['definition_used'])
                    || !empty($classPricing['calculation_metadata']['requires_quotation'])
                ) {
                    throw ValidationException::withMessages(['pricing' => 'This class and itinerary need a complete active pricing definition before booking.']);
                }
                $classTotal = (float) $classPricing['total_amount'];
                $groupResult = [
                    'success' => true,
                    'currency' => $targetCurrency,
                    'total_amount' => $classTotal,
                    'breakdown' => $classPricing['breakdown'] ?? [],
                    'duration' => $duration,
                    'distance_details' => $classPricing['distance_details'] ?? null,
                    'calculation_type' => 'dynamic_definition',
                    'package_info' => $classPricing['package_info'] ?? null,
                    'summary' => ['subtotal' => $classTotal, 'addons_total' => 0, 'total' => $classTotal],
                    'pricing_snapshot' => $classPricing,
                ];
            } else {
                $groupResult = $this->calculateSingleGroupPricing($itemParams, $duration, $baseCurrency, $targetCurrency);
            }

            // Extra kilometres are a separate checkout charge, not a formula input.
            $extraKm = min(10000, max(0, (int) ($item['extra_km'] ?? $itemMetadata['extra_km'] ?? 0)));
            $serviceCode = strtolower((string) ($itemServiceType?->code ?? ''));
            if (
                $extraKm > 0
                && empty($item['is_tour'])
                && !str_contains($serviceCode, 'tour')
                && VehiclePricingSlabDefinition::query()
                    ->forServiceType((string) ($item['service_type_id'] ?? $item['service_type'] ?? ''))
                    ->active()
                    ->exists()
            ) {
                $extraKmRate = (float) data_get($groupResult, 'distance_details.extra_km_price', 0);
                if ($extraKmRate > 0) {
                    $extraKmCharge = round($extraKm * $extraKmRate, 2);
                    $groupResult['summary']['subtotal'] += $extraKmCharge;
                    $groupResult['summary']['total'] += $extraKmCharge;
                    $groupResult['distance_details']['extra_km_selected'] = $extraKm;
                    $groupResult['distance_details']['extra_km_charge'] = $extraKmCharge;
                }
            }
            // Add item metadata
            $groupResult['item_index'] = $index;
            $groupResult['group_id'] = $vehicleGroupId;
            $groupResult['vehicle_class_id'] = $classPricedItem ? $vehicleClassId : null;
            $groupResult['group_info'] = $vehicleGroupId ? $this->getVehicleGroupInfo($vehicleGroupId) : null;

            $itemPricingResults[] = $groupResult;
            if (!empty($item['id'])) {
                $pricingByItemId[$item['id']] = $groupResult;
            }

            // Aggregate totals
            $totalSubtotal += $groupResult['summary']['subtotal'];
            $totalAddons += $groupResult['summary']['addons_total'];
            $totalAmount += $groupResult['summary']['total'];

            // Collect customizations
            if (!empty($groupResult['applied_customizations'])) {
                $allAppliedCustomizations = array_merge($allAppliedCustomizations, $groupResult['applied_customizations']);
            }
        }

        return [
            'success' => true,
            'is_multi_trip' => true,
            'currency' => $targetCurrency,
            'groups' => $itemPricingResults, // Using 'groups' key to maintain frontend compatibility
            'items' => $pricingByItemId,
            'base_pricing' => ['total_amount' => $totalSubtotal, 'currency' => $targetCurrency],
            'addons_pricing' => ['addons_total' => $totalAddons, 'currency' => $targetCurrency],
            'applied_customizations' => $allAppliedCustomizations,
            'summary' => [
                'subtotal' => $totalSubtotal,
                'addons_total' => $totalAddons,
                'total' => $totalAmount,
                'currency' => $targetCurrency,
                'item_count' => count($itemPricingResults),
                'total_vehicles' => count($itemPricingResults), // Assuming 1 vehicle per trip item
            ],
            'calculations' => [
                'base_currency' => $baseCurrency,
                'target_currency' => $targetCurrency,
                'calculated_at' => now()->toISOString(),
            ],
        ];
    }

    /**
     * Calculate pricing for single vehicle group (existing logic, refactored)
     */
    private function calculateSingleGroupPricing(array $params, array $duration, string $baseCurrency, string $targetCurrency): array
    {
        $sessionId = $params['session_id'] ?? null;
        $bookingId = $params['booking_id'] ?? null;

        // Ensure we have a vehicle_group_id for single group calculation
        if (empty($params['vehicle_group_id']) && !empty($params['vehicle_groups'])) {
            $params['vehicle_group_id'] = $params['vehicle_groups'][0]['id'];
        }

        $serviceType = $this->resolveCalculationServiceType(
            $params['service_type_id'] ?? $params['service_type'] ?? null,
            $params
        );
        if ($serviceType?->code === 'taxi_meter' && strtoupper($targetCurrency) !== strtoupper($baseCurrency)) {
            foreach (['meter_fixed_price', 'meter_extra_per_km', 'meter_extra_per_hour'] as $rateField) {
                if (is_numeric($params[$rateField] ?? null)) {
                    $params[$rateField] = $this->currencyService->convert(
                        (float) $params[$rateField],
                        $targetCurrency,
                        $baseCurrency
                    );
                }
            }
        }

        // === SESSION-SCOPED DESIGN: PREVIEW vs PERSIST ===
        $appliedCustomizations = [];

        if (!empty($params['variable_customizations'])) {
            $appliedCustomizations = $this->applyVariableCustomizations($params['variable_customizations'], $params);
        } elseif (!empty($bookingId)) {
            // Edit mode: Load existing persisted customizations for this vehicle group
            $vehicleGroupId = $params['vehicle_group_id'] ?? null;
            $query = BookingVariableCustomization::where('booking_id', $bookingId);

            if ($vehicleGroupId) {
                $query->where('vehicle_group_id', $vehicleGroupId);
            }

            $existingCustomizations = $query->orderBy('updated_at', 'desc')
                ->get()
                ->groupBy('variable_name')
                ->map(function ($customizations) {
                    // Return the most recent customization for each variable
                    $latest = $customizations->first();

                    return [
                        'variable_name' => $latest->variable_name,
                        'variable_type' => $latest->variable_type,
                        'original_value' => $latest->original_value,
                        'custom_value' => $latest->custom_value,
                        'reason' => $latest->customization_reason,
                        'context' => $latest->context,
                        'vehicle_group_id' => $latest->vehicle_group_id,
                    ];
                })
                ->values()
                ->toArray();

            if (!empty($existingCustomizations)) {
                $appliedCustomizations = $this->applyVariableCustomizations($existingCustomizations, $params);
            }
        }

        // Calculate base pricing with duration and variable customizations
        $basePricingResult = $this->calculateDynamicPricingWithCustomizations(
            array_merge($params, [
                'duration_days' => $duration['days'],
                'duration_hours' => $duration['hours'],
                'duration_minutes' => $duration['minutes'],
                'mode' => 'base_with_duration',
                'duration' => $duration,
                'applied_customizations' => $appliedCustomizations,
                'session_id' => $sessionId,
            ])
        );

        // Calculate addons with enhanced handling and duration awareness
        $addonsPricingResult = $this->calculateAddonsPricingWithDuration(
            $params['selected_addons'] ?? [],
            $params['vehicle_group_id'],
            $duration,
            array_merge($params, [
                'addon_pricing_scope' => array_merge(
                    (array) ($basePricingResult['calculation_metadata']['resolved_variables']
                        ?? $basePricingResult['resolved_variables']
                        ?? []),
                    [
                        'duration_days' => $duration['days'],
                        'duration_hours' => $duration['hours'],
                        'duration_minutes' => $duration['minutes'],
                    ]
                ),
            ])
        );

        // Apply currency conversion if needed
        if ($targetCurrency !== $baseCurrency) {
            $basePricingResult = $this->currencyService->convertPricingStructure($basePricingResult, $baseCurrency, $targetCurrency);
            $addonsPricingResult = $this->currencyService->convertPricingStructure($addonsPricingResult, $baseCurrency, $targetCurrency);
        }

        // Calculate totals with proper duration multipliers applied in backend
        $subtotal = $basePricingResult['total_amount'] ?? 0;
        $addonsTotal = $addonsPricingResult['addons_total'] ?? 0;
        $addonsTotalWithoutCustomizations = $addonsPricingResult['addons_total_without_customizations'] ?? 0;
        $subtotalWithoutCustomizations = $basePricingResult['total_amount_without_customizations'] ?? 0;
        $totalAmount = $subtotal + $addonsTotal;
        $totalAmountWithoutCustomizations = $subtotalWithoutCustomizations + $addonsTotalWithoutCustomizations;

        $approvalTriggers = $this->resolveApprovalTriggers($params, $addonsPricingResult);
        $appliedPricingAdjustments = data_get($basePricingResult, 'adjustment_details.adjustments', []);

        $result = [
            'success' => true,
            'currency' => $targetCurrency,
            'base_pricing' => $basePricingResult,
            'addons_pricing' => $addonsPricingResult,
            'duration' => $duration,
            'applied_customizations' => $appliedCustomizations,
            'km_range_pricing' => array_values(array_filter($appliedPricingAdjustments, fn (array $adjustment): bool => ($adjustment['type'] ?? null) === 'km_range_pricing')),
            'price_adjustments' => array_values(array_filter($appliedPricingAdjustments, fn (array $adjustment): bool => ($adjustment['type'] ?? null) === 'price_adjustment')),
            'summary' => [
                'subtotal' => $subtotal,
                'addons_total' => $addonsTotal,
                'addons_total_without_customizations' => $addonsTotalWithoutCustomizations,
                'subtotal_without_customizations' => $subtotalWithoutCustomizations,
                'total' => $totalAmount,
                'currency' => $targetCurrency,
                'total_without_customizations' => $totalAmountWithoutCustomizations,
                'exchange_rate' => $this->currencyService->getExchangeRate($baseCurrency, $targetCurrency),
            ],
            'requires_approval' => !empty($approvalTriggers),
            'approval_triggers' => $approvalTriggers,
            'approval_trigger_labels' => $this->formatApprovalTriggerLabels($approvalTriggers),
        ];

        $totalDiscountAmount = 0;
        $breakdown = [];
        $appliedDiscounts = $params['applied_discounts'] ?? [];
        if ($appliedDiscounts) {
            foreach ($appliedDiscounts as $discount) {
                $total = $result['summary']['total'] ?? 0;
                $discountPercentageorAmount = $discount['value'] ?? 0;

                $discountAmount = $discount['method'] === 'percentage' ? ($total * $discountPercentageorAmount) / 100 : $discountPercentageorAmount;
                $totalDiscountAmount += $discountAmount;

                $breakdown[] = [
                    'id' => $discount['id'] ?? null,
                    'name' => $discount['name'] ?? $discount['discount_name'] ?? 'Discount',
                    'type' => $discount['type'] ?? 'manual',
                    'amount' => $discountAmount,
                    'method' => $discount['method'],
                    'value' => $discount['value'] ?? 0,
                    'description' => $discount['description'] ?? $discount['reason'] ?? '',
                ];
            }
        }

        $discountSummary = [
            'total_discount_amount' => $totalDiscountAmount,
            'discount_count' => count($appliedDiscounts),
            'breakdown' => $breakdown,
        ];

        $result['discount_summary'] = $discountSummary;
        $result['final_breakdown'] = [
            'subtotal_before_discount' => ($result['summary']['total'] ?? $result['summary']['subtotal'] ?? 0),
            'total_discount' => $discountSummary['total_discount_amount'] ?? 0,
            'final_amount' => ($result['summary']['total'] ?? 0) - ($discountSummary['total_discount_amount'] ?? 0),
            'requires_approval' => $result['requires_approval'] ?? false,
        ];

        // Update final breakdown to include all adjustments
        $result['final_breakdown'] = [
            'subtotal_before_discount' => ($result['summary']['total'] ?? $result['summary']['subtotal'] ?? 0),
            'total_discount' => $discountSummary['total_discount_amount'] ?? 0,
            'amount_after_discount' => ($result['summary']['total'] ?? 0) - ($discountSummary['total_discount_amount'] ?? 0),
            'requires_approval' => $result['requires_approval'] ?? false,
        ];

        // Enhanced pricing breakdown with before/after customizations
        $result['detailed_breakdown'] = [
            'price_before_customizations' => [
                'base_amount' => $result['summary']['subtotal_without_customizations'] ?? 0,
                'addon_amount' => $result['summary']['addons_total_without_customizations'] ?? 0,
                'subtotal' => $result['summary']['total_without_customizations'] ?? 0,
            ],
            'customizations_applied' => [
                'base_overrides' => $result['summary']['subtotal_without_customizations'] != $result['summary']['subtotal'] ? true : false,
                'addon_overrides' => $result['summary']['addons_total_without_customizations'] != $result['summary']['addons_total'] ? true : false,
                'discount_overrides' => $result['discount_summary']['total_discount_amount'] > 0 ? true : false,
                'variable_customizations' => !empty($params['variable_customizations']),
            ],
            'price_after_customizations' => [
                'base_amount' => $result['summary']['subtotal'] ?? $result['summary']['subtotal'] ?? 0,
                'addon_amount' => $result['summary']['addons_total'] ?? $result['summary']['addons_total'] ?? 0,
                'subtotal' => $result['summary']['total'] ?? 0,
            ],
            'discounts_applied' => $result['discount_summary'],
            'km_range_pricing_applied' => $result['km_range_pricing'],
            'price_adjustments_applied' => $result['price_adjustments'],
            'final_totals' => $result['final_breakdown'],
        ];

        return $result;
    }

    /**
     * Get vehicle group information for multi-group pricing
     */
    private function getVehicleGroupInfo($groupId): array
    {
        try {
            $group = VehicleGroup::find($groupId);
            if (!$group) {
                return ['id' => $groupId, 'name' => 'Unknown Group'];
            }

            return [
                'id' => $group->id,
                'name' => $group->name,
                'description' => $group->description,
                'vehicle_type' => $group->vehicle_type ?? null,
                'capacity' => $group->capacity ?? null,
            ];
        } catch (\Exception $e) {
            Log::error('Failed to get vehicle group info', [
                'group_id' => $groupId,
                'error' => $e->getMessage(),
            ]);

            return ['id' => $groupId, 'name' => 'Unknown Group'];
        }
    }

    /**
     * Determine if approval is required for enhanced pricing
     */
    private function determineApprovalRequirement(array $params, array $basePricing, array $addonsPricing): bool
    {
        return !empty($this->resolveApprovalTriggers($params, $addonsPricing));
    }

    private function hasManualApprovalDiscounts(array $discounts): bool
    {
        foreach ($discounts as $discount) {
            if (!is_array($discount)) {
                continue;
            }

            if ($this->isManualApprovalDiscount($discount)) {
                return true;
            }
        }

        return false;
    }

    private function isManualApprovalDiscount(array $discount): bool
    {
        $type = strtolower((string) ($discount['type'] ?? $discount['discount_type'] ?? ''));
        $source = strtolower((string) ($discount['source'] ?? ''));
        $code = strtoupper((string) ($discount['code'] ?? ''));
        $name = strtolower((string) ($discount['name'] ?? $discount['discount_name'] ?? ''));
        $isManualFlag = filter_var(
            $discount['is_manual'] ?? $discount['manual'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        if ($type === 'loyalty' || $source === 'loyalty') {
            return false;
        }

        if ($isManualFlag || $type === 'manual' || $source === 'manual' || $code === 'MANUAL') {
            return true;
        }

        return $name !== '' && str_contains($name, 'manual');
    }

    public function getApprovalTriggersForBooking(Booking $booking, ?BookingItem $bookingItem = null): array
    {
        return $this->resolveApprovalTriggers([], null, $booking, $bookingItem);
    }

    public function formatApprovalTriggerLabels(array $triggers): array
    {
        $labels = [
            'manual_discount' => 'Manual discount applied',
            'has_overrides' => 'Override applied',
            'custom_addons' => 'Custom add-on pricing applied',
            'concurrent_assignments' => 'Concurrent assignment detected',
            'service_booking_approval' => 'This service requires manager approval',
            'resource_swap' => 'Vehicle, group or driver replacement pending approval',
        ];

        return array_values(array_unique(array_map(
            fn($trigger) => $labels[$trigger] ?? ucwords(str_replace('_', ' ', (string) $trigger)),
            array_values(array_unique($triggers))
        )));
    }

    private function resolveApprovalTriggers(
        array $params = [],
        ?array $addonsPricing = null,
        ?Booking $booking = null,
        ?BookingItem $bookingItem = null
    ): array
    {
        $settings = app(WebsiteSettingsService::class);
        if (!filter_var($settings->get('booking_approvals_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return [];
        }

        $triggers = [];
        $discounts = $this->collectApprovalDiscounts($params, $booking);

        if ($this->hasManualApprovalDiscounts($discounts)) {
            $triggers[] = 'manual_discount';
        }

        if ($this->hasApprovalOverrides($params, $booking)) {
            $triggers[] = 'has_overrides';
        }

        if ($this->hasCustomAddonPricingForApproval($params, $addonsPricing, $booking, $bookingItem)) {
            $triggers[] = 'custom_addons';
        }

        if ($this->hasConcurrentAssignmentsForApproval($params, $booking)) {
            $triggers[] = 'concurrent_assignments';
        }

        if ($this->serviceRequiresBookingApproval($params, $booking, $bookingItem)) {
            $triggers[] = 'service_booking_approval';
        }

        $triggerSettings = [
            'manual_discount' => 'approval_manual_discount_enabled',
            'has_overrides' => 'approval_pricing_override_enabled',
            'custom_addons' => 'approval_custom_addon_enabled',
            'concurrent_assignments' => 'approval_concurrent_assignment_enabled',
            'service_booking_approval' => 'approval_service_rule_enabled',
        ];

        return array_values(array_unique(array_filter($triggers, fn (string $trigger): bool =>
            filter_var($settings->get($triggerSettings[$trigger] ?? '', false), FILTER_VALIDATE_BOOLEAN)
        )));
    }

    private function serviceRequiresBookingApproval(array $params, ?Booking $booking, ?BookingItem $bookingItem): bool
    {
        if (!filter_var(app(WebsiteSettingsService::class)->get('booking_approvals_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        if ($booking && ($booking->confirmed || $booking->confirmed_at || $booking->status === 'confirmed')) {
            return false;
        }

        if ($bookingItem && data_get($bookingItem->workflow_config_snapshot, 'policy_version') === 1) {
            return (bool) data_get($bookingItem->workflow_config_snapshot, 'booking_approval_required', false);
        }

        if ($booking) {
            $items = $booking->relationLoaded('bookingItems')
                ? $booking->bookingItems
                : $booking->bookingItems()->get(['id', 'service_type_id', 'workflow_config_snapshot']);
            if ($items->isNotEmpty()) {
                return $items->contains(
                    fn(BookingItem $item): bool => data_get($item->workflow_config_snapshot, 'policy_version') === 1
                        && (bool) data_get($item->workflow_config_snapshot, 'booking_approval_required', false)
                );
            }
        }

        $serviceTypeIds = collect(array_merge(
            [
                $params['service_type_id'] ?? null,
                Str::isUuid((string) ($params['service_type'] ?? '')) ? $params['service_type'] : null,
            ],
            collect($params['booking_items'] ?? [])->pluck('service_type_id')->all()
        ))->filter(fn($id): bool => is_string($id) && Str::isUuid($id))->unique()->values();

        /** @var \Illuminate\Database\Eloquent\Collection<int, ServiceType> $serviceTypes */
        $serviceTypes = ServiceType::query()->whereIn('id', $serviceTypeIds)->get(['id', 'workflow_config']);

        return $serviceTypeIds->isNotEmpty()
            && $serviceTypes->contains(
                fn(ServiceType $serviceType): bool => (bool) data_get($serviceType->workflow_config, 'booking_approval_required', false)
            );
    }

    private function collectApprovalDiscounts(array $params = [], ?Booking $booking = null): array
    {
        $discounts = [];
        $hasDiscountPayload =
            array_key_exists('applied_discounts', $params)
            || array_key_exists('discounts', $params);

        if (isset($params['applied_discounts']) && is_array($params['applied_discounts'])) {
            $discounts = array_merge($discounts, $params['applied_discounts']);
        }

        if (isset($params['discounts']) && is_array($params['discounts'])) {
            $discounts = array_merge($discounts, $params['discounts']);
        }

        if (!empty($params) && !$hasDiscountPayload) {
            return $discounts;
        }

        if (!$hasDiscountPayload && $booking && is_array($booking->discounts ?? null)) {
            $discounts = array_merge($discounts, $booking->discounts);
        }

        return $discounts;
    }

    private function hasApprovalOverrides(array $params = [], ?Booking $booking = null): bool
    {
        $hasOverridePayload =
            array_key_exists('has_overrides', $params)
            || array_key_exists('override_reasons', $params);
        $hasOverridesFromParams = filter_var(
            $params['has_overrides'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );
        $overrideReasonsFromParams = array_values(array_filter(
            array_map(fn($reason) => trim((string) $reason), (array) ($params['override_reasons'] ?? []))
        ));

        if (!empty($params)) {
            return $hasOverridesFromParams || !empty($overrideReasonsFromParams);
        }

        if ($booking) {
            return (bool) ($booking->has_overrides ?? false);
        }

        return false;
    }

    private function hasCustomAddonPricingForApproval(
        array $params = [],
        ?array $addonsPricing = null,
        ?Booking $booking = null,
        ?BookingItem $bookingItem = null
    ): bool
    {
        $hasAddonPayload =
            array_key_exists('selected_addons', $params)
            || array_key_exists('booking_items', $params);

        if ($this->hasCustomAddonPricingInCollection((array) ($params['selected_addons'] ?? []))) {
            return true;
        }

        if (isset($params['booking_items']) && is_array($params['booking_items'])) {
            foreach ($params['booking_items'] as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $itemAddons = $item['addons'] ?? $item['selected_addons'] ?? [];
                if ($this->hasCustomAddonPricingInCollection((array) $itemAddons)) {
                    return true;
                }
            }
        }

        foreach ((array) ($addonsPricing['addons'] ?? []) as $addon) {
            if (!is_array($addon)) {
                continue;
            }

            $customFlag = filter_var(
                $addon['is_custom_price'] ?? $addon['is_custom'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );
            $customPriceProvided = array_key_exists('custom_price', $addon)
                && !is_null($addon['custom_price'])
                && $addon['custom_price'] !== '';

            if ($customFlag || $customPriceProvided) {
                return true;
            }
        }

        if ($hasAddonPayload || is_array($addonsPricing)) {
            return false;
        }

        if (!empty($params)) {
            return false;
        }

        if ($bookingItem && $this->hasCustomAddonPricingInCollection((array) ($bookingItem->addons ?? []))) {
            return true;
        }

        if ($booking) {
            if ($booking->relationLoaded('bookingItems')) {
                foreach ($booking->bookingItems as $item) {
                    if ($this->hasCustomAddonPricingInCollection((array) ($item->addons ?? []))) {
                        return true;
                    }
                }
            }

            if ($booking->relationLoaded('bookingAddons')) {
                foreach ($booking->bookingAddons as $bookingAddon) {
                    $baseAddonAmount = (float) ($bookingAddon->addon->amount ?? $bookingAddon->price ?? 0);
                    $rate = (float) ($bookingAddon->rate ?? $bookingAddon->price ?? $baseAddonAmount);
                    if (abs($rate - $baseAddonAmount) > 0.0001) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function hasCustomAddonPricingInCollection(array $addons): bool
    {
        foreach ($addons as $addon) {
            if (!is_array($addon)) {
                continue;
            }

            $customFlag = filter_var(
                $addon['is_custom_price'] ?? $addon['is_custom'] ?? $addon['custom'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );
            $customPriceProvided = array_key_exists('custom_price', $addon)
                && !is_null($addon['custom_price'])
                && $addon['custom_price'] !== '';
            $source = strtolower((string) ($addon['source'] ?? ''));

            if ($customFlag || $customPriceProvided || $source === 'custom') {
                return true;
            }
        }

        return false;
    }

    private function hasConcurrentAssignmentsForApproval(array $params = [], ?Booking $booking = null): bool
    {
        $hasConcurrentPayload =
            array_key_exists('concurrent_assignments', $params)
            || array_key_exists('assignment_type', $params)
            || array_key_exists('override_reasons', $params);

        if (!empty($params['concurrent_assignments']) && is_array($params['concurrent_assignments'])) {
            return true;
        }

        if (strtolower((string) ($params['assignment_type'] ?? '')) === 'concurrent') {
            return true;
        }

        foreach ((array) ($params['override_reasons'] ?? []) as $reason) {
            if (str_contains(strtolower((string) $reason), 'concurrent')) {
                return true;
            }
        }

        if (!empty($params) && !$hasConcurrentPayload) {
            return false;
        }

        if ($hasConcurrentPayload) {
            return false;
        }

        if (!$booking) {
            return false;
        }

        if (!empty((array) ($booking->concurrent_assignments ?? []))) {
            return true;
        }

        if ($booking->relationLoaded('vehicleAssignments')) {
            if ($booking->vehicleAssignments->contains(fn($assignment) => ($assignment->assignment_type ?? null) === 'concurrent')) {
                return true;
            }
        } else {
            $hasConcurrentVehicleAssignments = VehicleAssignment::query()
                ->where('booking_id', $booking->id)
                ->where('assignment_type', 'concurrent')
                ->exists();

            if ($hasConcurrentVehicleAssignments) {
                return true;
            }
        }

        if ($booking->relationLoaded('driverAssignments')) {
            return $booking->driverAssignments->contains(
                fn($assignment) => ($assignment->assignment_type ?? null) === 'concurrent'
            );
        }

        return DriverAssignment::query()
            ->where('booking_id', $booking->id)
            ->where('assignment_type', 'concurrent')
            ->exists();
    }

    private function mergeApprovalReasonValues(array $existingReasons, array $approvalTriggers): array
    {
        $normalizedExisting = array_values(array_filter(array_map(
            fn($reason) => trim((string) $reason),
            $existingReasons
        )));

        return array_values(array_unique(array_merge(
            $normalizedExisting,
            $this->formatApprovalTriggerLabels($approvalTriggers)
        )));
    }

    private function calculateDistance(array $from, array $to): ?array
    {
        $fromHasCoordinates = $this->isValidLocationArray($from);
        $toHasCoordinates = $this->isValidLocationArray($to);
        $fromHasAddress = trim((string) ($from['address'] ?? $from['formatted_address'] ?? $from['name'] ?? '')) !== '';
        $toHasAddress = trim((string) ($to['address'] ?? $to['formatted_address'] ?? $to['name'] ?? '')) !== '';

        // Google accepts either coordinates or a complete address. Supporting the
        // address fallback keeps legacy managed defaults equivalent to a Places
        // selection while new configuration records store coordinates as well.
        if ((!$fromHasCoordinates && !$fromHasAddress) || (!$toHasCoordinates && !$toHasAddress)) {

            // No usable coordinates or address: calculation is genuinely impossible.
            return null;
        }

        try {
            $result = app(GoogleMapsService::class)->distanceAndDuration($from, $to);

            return $result;
        } catch (\Exception $e) {
            // Location payloads can contain customer addresses. Keep route
            // diagnostics useful without copying those values into application logs.
            Log::warning('Route distance calculation failed', [
                'from_has_coordinates' => $fromHasCoordinates,
                'to_has_coordinates' => $toHasCoordinates,
                'from_has_address' => $fromHasAddress,
                'to_has_address' => $toHasAddress,
                'error' => $e->getMessage(),
            ]);

            // Return null instead of 0.0 to indicate calculation failure
            return null;
        }
    }

    private function calculateGarageLegs(array $pickup, array $dropoff): array
    {
        $garage = Company::query()->where('is_garage', true)->where('is_active', true)->first();
        if (!$garage) {
            return [null, null, 'No active default garage is configured. Mark an active company location as the default garage.'];
        }
        if ($garage->latitude === null || $garage->longitude === null) {
            return [null, null, 'The default garage has no map coordinates. Add its latitude and longitude in company locations.'];
        }
        $point = ['latitude' => (float) $garage->latitude, 'longitude' => (float) $garage->longitude];
        $key = 'garage:' . md5(json_encode([$point, $pickup, $dropoff]));
        $legs = $this->routeDistanceCache[$key] ??= [
            $this->calculateDistance($point, $pickup),
            $this->calculateDistance($dropoff, $point),
        ];
        return [...$legs, $legs[0] === null || $legs[1] === null
            ? 'Google Routes could not resolve the pickup or drop-off route. Select a more precise location from the suggestions and verify that the active garage has coordinates and Routes API access is enabled.'
            : null];
    }

    private function calculateRouteDistances(
        $pickupLocation,
        $dropoffLocation,
        ?string $serviceType = null,
        array $additionalPickupLocations = [],
        array $additionalDropoffLocations = [],
        array $orderedAdditionalStops = [],
        ?string $corporateId = null,
        ?string $corporateServiceTypeId = null,
        ?string $currency = null,
    ): array
    {
        $pickupLocation = $this->normalizeLocationInput($pickupLocation);
        $dropoffLocation = $this->normalizeLocationInput($dropoffLocation);
        $additionalPickupLocations = $this->normalizeLocationList($additionalPickupLocations);
        $additionalDropoffLocations = $this->normalizeLocationList($additionalDropoffLocations);
        $orderedAdditionalStops = $this->normalizeOrderedLocationList($orderedAdditionalStops);

        $routePoints = $this->buildJourneyRoutePoints(
            $pickupLocation,
            $dropoffLocation,
            $additionalPickupLocations,
            $additionalDropoffLocations,
            $orderedAdditionalStops
        );

        if ($corporateId && $corporateServiceTypeId) {
            $contractualDistances = app(CorporateContractualDistanceCalculator::class)->calculate(
                $corporateId,
                $corporateServiceTypeId,
                $routePoints,
                $currency,
            );
            if ($contractualDistances !== null) {
                return $contractualDistances + [
                    'additional_stops_count' => max(0, count($routePoints) - 2),
                    'service_type_used' => $serviceType,
                ];
            }
        }

        $includeGarageDistance = $this->includeGarageDistanceForPricing();

        $cacheKey = md5(json_encode([
            'service_type' => $serviceType,
            'include_garage_distance' => $includeGarageDistance,
            'route_points' => $routePoints,
        ]));

        if (isset($this->routeDistanceCache[$cacheKey])) {
            return $this->routeDistanceCache[$cacheKey];
        }

        $journeyData = $this->calculateRouteDistanceAndDuration($routePoints);

        // Handle case when journey distance cannot be calculated
        if ($journeyData === null) {
            $result = [
                'pickup_distance' => null,
                'delivery_distance' => null,
                'journey_distance' => null,
                'journey_duration_seconds' => null,
                'additional_stops_count' => max(0, count($routePoints) - 2),
                'calculation_possible' => false,
                'service_type_used' => $serviceType,
                'include_garage_distance' => $includeGarageDistance,
            ];
            $this->routeDistanceCache[$cacheKey] = $result;

            return $result;
        }

        $journeyDistance = $journeyData['distance_km'];
        $journeyDuration = $journeyData['duration_seconds'];
        [$pickupLeg, $deliveryLeg, $garageDistanceError] = $includeGarageDistance
            ? $this->calculateGarageLegs($routePoints[0], $routePoints[array_key_last($routePoints)])
            : [['distance_km' => 0.0, 'duration_seconds' => 0], ['distance_km' => 0.0, 'duration_seconds' => 0], null];
        $garageDistanceFailed = $pickupLeg === null || $deliveryLeg === null;
        $result = [
            'pickup_distance' => $pickupLeg === null ? null : round((float) $pickupLeg['distance_km'], 2),
            'delivery_distance' => $deliveryLeg === null ? null : round((float) $deliveryLeg['distance_km'], 2),
            'journey_distance' => round($journeyDistance, 2),
            'journey_duration_seconds' => $journeyDuration,
            'additional_stops_count' => max(0, count($routePoints) - 2),
            'total_distance' => $garageDistanceFailed ? null : round($journeyDistance + round((float) $pickupLeg['distance_km'], 2) + round((float) $deliveryLeg['distance_km'], 2), 2),
            'total_duration_seconds' => $garageDistanceFailed ? null : $journeyDuration + $pickupLeg['duration_seconds'] + $deliveryLeg['duration_seconds'],
            'calculation_possible' => true,
            'service_type_used' => $serviceType,
            'include_garage_distance' => $includeGarageDistance,
            'garage_distance_failed' => $garageDistanceFailed,
            'garage_distance_error' => $garageDistanceError,
        ];
        $this->routeDistanceCache[$cacheKey] = $result;

        return $result;
    }

    /**
     * Normalize location payload to array format used by distance calculations.
     */
    private function normalizeLocationInput($location): array
    {
        if (is_array($location)) {
            $normalized = $location;

            if (isset($normalized['address']) && is_array($normalized['address'])) {
                $nestedAddress = $normalized['address'];
                $normalized['address'] = $nestedAddress['address'] ?? ($nestedAddress['name'] ?? '');

                if (!isset($normalized['latitude']) && isset($nestedAddress['latitude'])) {
                    $normalized['latitude'] = $nestedAddress['latitude'];
                }
                if (!isset($normalized['longitude']) && isset($nestedAddress['longitude'])) {
                    $normalized['longitude'] = $nestedAddress['longitude'];
                }
            }

            return $normalized;
        }

        if (is_string($location)) {
            return [
                'address' => $location,
            ];
        }

        return [
            'address' => '',
        ];
    }

    /**
     * Normalize list payload to a clean list of valid location arrays.
     */
    private function normalizeLocationList($locations): array
    {
        if (!is_array($locations)) {
            return [];
        }

        $normalized = [];
        foreach ($locations as $location) {
            $item = $this->normalizeLocationInput($location);
            if ($this->isValidLocationArray($item)) {
                $normalized[] = $item;
            }
        }

        return $normalized;
    }

    /**
     * Normalize ordered route stops payload (type + location + route_order).
     */
    private function normalizeOrderedLocationList($stops): array
    {
        if (is_string($stops)) {
            $decoded = json_decode($stops, true);
            $stops = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($stops)) {
            return [];
        }

        $normalized = [];
        foreach ($stops as $index => $stop) {
            if (!is_array($stop)) {
                continue;
            }

            $typeRaw = strtolower((string) ($stop['type'] ?? $stop['stop_type'] ?? ''));
            if (!in_array($typeRaw, ['pickup', 'dropoff'], true)) {
                continue;
            }

            $rawLocation = $stop['location'] ?? $stop;
            $location = $this->normalizeLocationInput($rawLocation);
            if (!$this->isValidLocationArray($location)) {
                continue;
            }

            $routeOrder = $stop['route_order'] ?? $stop['routeOrder'] ?? ($index + 1);
            $routeOrder = is_numeric($routeOrder) ? (int) $routeOrder : ($index + 1);
            if ($routeOrder <= 0) {
                $routeOrder = $index + 1;
            }

            $normalized[] = [
                'type' => $typeRaw,
                'route_order' => $routeOrder,
                'stop_id' => $stop['stop_id']
                    ?? $stop['stopId']
                    ?? $location['stop_id']
                    ?? $location['stopId']
                    ?? null,
                'location' => $location,
            ];
        }

        usort($normalized, function ($left, $right) {
            return ($left['route_order'] ?? 0) <=> ($right['route_order'] ?? 0);
        });

        return $normalized;
    }

    /**
     * Extract additional pickup/dropoff locations from top-level params and metadata.
     */
    private function extractAdditionalLocationsFromParams(array $params, string $type): array
    {
        $directKey = $type === 'pickup'
            ? 'additional_pickup_locations'
            : 'additional_dropoff_locations';
        $legacyKey = $type === 'pickup'
            ? 'multi_pickup_locations'
            : 'multi_dropoff_locations';

        $metadata = is_array($params['metadata'] ?? null) ? $params['metadata'] : [];
        $rawLocations = $params[$directKey]
            ?? $params[$legacyKey]
            ?? $metadata[$legacyKey]
            ?? [];

        return $this->normalizeLocationList($rawLocations);
    }

    /**
     * Extract ordered additional route stops from top-level params and metadata.
     */
    private function extractOrderedAdditionalStopsFromParams(array $params): array
    {
        $metadata = is_array($params['metadata'] ?? null) ? $params['metadata'] : [];
        $rawStops = $params['ordered_additional_stops']
            ?? $params['additional_route_stops']
            ?? $metadata['multi_route_stop_order']
            ?? [];

        return $this->normalizeOrderedLocationList($rawStops);
    }

    /**
     * Build ordered route points.
     * If explicit ordered stops are provided, use:
     * primary pickup -> ordered stops (in route_order) -> primary dropoff.
     * Otherwise fallback to legacy order:
     * primary pickup -> additional pickups -> additional dropoffs -> primary dropoff.
     */
    private function buildJourneyRoutePoints(
        array $pickupLocation,
        array $dropoffLocation,
        array $additionalPickupLocations = [],
        array $additionalDropoffLocations = [],
        array $orderedAdditionalStops = []
    ): array
    {
        $points = [$pickupLocation];

        if (!empty($orderedAdditionalStops)) {
            foreach ($orderedAdditionalStops as $stop) {
                if (!empty($stop['location']) && is_array($stop['location'])) {
                    $points[] = $stop['location'];
                }
            }
        } else {
            foreach ($additionalPickupLocations as $location) {
                $points[] = $location;
            }

            foreach ($additionalDropoffLocations as $location) {
                $points[] = $location;
            }
        }

        $points[] = $dropoffLocation;

        return $points;
    }

    /**
     * Calculate cumulative distance/duration across all route segments.
     */
    private function calculateRouteDistanceAndDuration(array $routePoints): ?array
    {
        if (count($routePoints) < 2) {
            return null;
        }

        $totalDistance = 0.0;
        $totalDuration = 0;

        for ($i = 0; $i < count($routePoints) - 1; $i++) {
            $from = $routePoints[$i];
            $to = $routePoints[$i + 1];

            $segment = $this->calculateDistance($from, $to);
            if ($segment === null) {
                return null;
            }

            $totalDistance += (float) ($segment['distance_km'] ?? 0);
            $totalDuration += (int) ($segment['duration_seconds'] ?? 0);
        }

        return [
            'distance_km' => round($totalDistance, 2),
            'duration_seconds' => $totalDuration,
        ];
    }

    /**
     * Determine if a service type requires a driver
     */
    private function isWithDriverService(?string $serviceType): bool
    {
        $selfDrivenServices = [
            'self_driven',
            'corporate_self',
            'self_drive',
        ];

        return !($serviceType && in_array(strtolower($serviceType), $selfDrivenServices, true));
    }

    /**
     * Check the same configurable holiday calendar used by runtime audits.
     */
    private function isHoliday(Carbon $date): bool
    {
        return app(PricingHolidayCalendarService::class)->isHoliday($date);
    }

    /**
     * Check if a location is an airport
     * Used to apply airport-specific pricing rules
     */
    private function isAirportLocation($location): bool
    {
        if (!$location) {
            return false;
        }

        $address = '';
        if (is_array($location)) {
            $address = $location['address'] ?? '';
            // Handle nested array case (malformed data from session)
            if (is_array($address)) {
                $address = $address['address'] ?? '';
            }
        } elseif (is_string($location)) {
            $address = $location;
        }

        $hasCoordinates = is_array($location)
            && is_numeric($location['latitude'] ?? null)
            && is_numeric($location['longitude'] ?? null);
        if ((!is_string($address) || trim($address) === '') && !$hasCoordinates) {
            return false;
        }

        $address = mb_strtolower(trim((string) $address));
        if ($address !== '' && preg_match('/\b(?:airport|airfield|aerodrome)\b/u', $address)) {
            return true;
        }

        if (!$hasCoordinates) {
            return false;
        }

        $airportVersion = (int) Cache::get(InstallationCacheKey::make('ref.airports.v'), 0);
        $knownAirports = Cache::remember(InstallationCacheKey::make("ref.airports.v{$airportVersion}.booking-location-check"), 3600, fn () =>
            \App\Models\Airport::active()
                ->ordered()
                ->get(['name', 'code', 'description', 'latitude', 'longitude'])
                ->map(fn ($airport) => $airport->only(['name', 'code', 'description', 'latitude', 'longitude']))
                ->all()
        );

        foreach ($knownAirports as $airport) {
            $airportTerms = array_filter([
                $airport['name'] ?? null,
                $airport['code'] ?? null,
                $airport['description'] ?? null,
            ], static fn ($term) => is_string($term) && mb_strlen(trim($term)) >= 3);
            foreach ($airportTerms as $term) {
                if (str_contains($address, mb_strtolower(trim($term)))) {
                    return true;
                }
            }

            $distance = app(RouteService::class)->haversineDistance(
                (float) $location['latitude'],
                (float) $location['longitude'],
                (float) $airport['latitude'],
                (float) $airport['longitude']
            );

            if ($distance <= 2.0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get customizable variables for base pricing
     * Now supports multiple vehicle groups
     */
    public function getCustomizableVariables($serviceTypeId, $vehicleGroupIds, ?string $bookingId = null): array
    {
        $normalizedParams = app(PricingContextPolicyService::class)->normalizeCalculationParams([
            'service_type_id' => $serviceTypeId,
        ]);
        $serviceTypeId = $normalizedParams['service_type_id'] ?? $serviceTypeId;

        // Ensure we have an array of vehicle group IDs
        if (!is_array($vehicleGroupIds)) {
            $vehicleGroupIds = [$vehicleGroupIds];
        }

        $allVariables = [];

        foreach ($vehicleGroupIds as $vehicleGroupId) {
            $groupVariables = $this->pricingVariableService->getCustomizableVariables($serviceTypeId, $vehicleGroupId);

            foreach ($groupVariables as $variable) {
                $variableName = $variable['name'] ?? $variable['variable_name'] ?? null;
                if (!$variableName) {
                    continue;
                }

                // Create unique variable entry for each group
                $variableWithGroup = $variable;
                $variableWithGroup['vehicle_group_id'] = $vehicleGroupId;
                $variableWithGroup['unique_key'] = $variableName . '_' . $vehicleGroupId; // Unique identifier
                $variableWithGroup['applicable_groups'] = [$vehicleGroupId]; // Only applicable to this specific group

                $allVariables[] = $variableWithGroup;
            }
        }

        // If booking ID is provided, merge with existing customizations
        if ($bookingId) {
            // Get existing customizations with vehicle group context
            $existingCustomizations = BookingVariableCustomization::where('booking_id', $bookingId)
                ->orderBy('updated_at', 'desc')
                ->get()
                ->groupBy(function ($customization) {
                    // Group by variable_name + vehicle_group_id for unique identification
                    return $customization->variable_name . '_' . ($customization->vehicle_group_id ?? '');
                })
                ->map(function ($customizations) {
                    // Return the most recent customization for each variable+group combination
                    return $customizations->first();
                });

            foreach ($allVariables as &$variable) {
                $variableName = $variable['name'] ?? $variable['variable_name'] ?? null;
                $vehicleGroupId = $variable['vehicle_group_id'];
                $uniqueKey = $variableName . '_' . $vehicleGroupId;

                if (!$variableName || !$vehicleGroupId) {
                    continue;
                }

                $customization = $existingCustomizations->get($uniqueKey);
                if ($customization) {
                    $variable['original_value'] = $customization->original_value;
                    $variable['custom_value'] = $customization->custom_value;
                    $variable['current_value'] = $customization->custom_value;
                    $variable['is_customized'] = true;
                    $variable['customization_reason'] = $customization->customization_reason;
                } else {
                    $variable['is_customized'] = false;
                    $variable['custom_value'] = null;
                }
            }
        }

        return $allVariables;
    }

    /**
     * Store variable customizations
     */
    public function storeVariableCustomizations(array $customizations, ?string $bookingId = null, ?string $sessionId = null): array
    {
        return $this->pricingVariableService->storeVariableCustomizations($customizations, $bookingId, $sessionId);
    }

    /**
     * Get existing variable customizations
     */
    public function getVariableCustomizations(?string $bookingId = null, ?string $sessionId = null): array
    {
        return $this->pricingVariableService->getVariableCustomizations($bookingId, $sessionId);
    }

    /**
     * Apply discount using the new DiscountService
     */
    public function applyDiscount(array $discountData, ?string $bookingId = null): array
    {
        $discountService = app(DiscountService::class);

        return $discountService->applyDiscount($discountData, $bookingId);
    }

    /**
     * Apply gamify discount using the new loyalty system
     */
    public function applyGamifyDiscount(string $bookingId, int $pointsToRedeem, string $userId): array
    {
        $booking = Booking::findOrFail($bookingId);

        $discountData = [
            'type' => 'loyalty_points',
            'customer_id' => $booking->customer_id,
            'points_to_redeem' => $pointsToRedeem,
            'order_amount' => $booking->total_actual ?? $booking->total_estimated ?? 0,
        ];

        $discountService = app(DiscountService::class);

        return $discountService->applyDiscount($discountData, $bookingId);
    }

    /**
     * Get customer loyalty information for gamification
     */
    public function getCustomerLoyaltyInfo(string $customerId): array
    {
        $discountService = app(DiscountService::class);

        return $discountService->getCustomerLoyaltyInfo($customerId);
    }

    /**
     * Process loyalty points earning for completed booking
     */
    public function processLoyaltyPointsEarning(string $bookingId): array
    {
        $discountService = app(DiscountService::class);

        return $discountService->processLoyaltyPointsEarning($bookingId);
    }

    /**
     * Remove discount from booking
     */
    public function removeDiscount(string $discountId, ?string $reason = null): array
    {
        $discountService = app(DiscountService::class);

        return $discountService->removeDiscount($discountId, $reason);
    }

    /**
     * Get comprehensive discount summary for booking
     */
    public function getBookingDiscountSummary(string $bookingId): array
    {
        $discountService = app(DiscountService::class);

        return $discountService->getBookingDiscountSummary($bookingId);
    }

    /**
     * Get approval details for a booking
     */
    public function getApprovalDetails(string $bookingId): array
    {
        $booking = Booking::with(['customer', 'basePriceEditedBy', 'approvedBy'])->findOrFail($bookingId);
        $pendingApproval = BookingApproval::query()->where('booking_id', $bookingId)
            ->where('status', BookingApproval::STATUS_PENDING)->latest()->first();
        $approvalConditions = is_array($pendingApproval?->conditions) ? $pendingApproval->conditions : [];

        return [
            'booking' => $booking,
            'original_totals' => $booking->original_totals,
            'edited_totals' => $booking->edited_totals,
            'overrides' => [
                'base_price' => [
                    'amount' => $booking->base_price_override,
                    'reason' => $booking->base_price_override_reason,
                    'edited_by' => $booking->basePriceEditedBy?->name,
                    'edited_at' => $booking->base_price_edited_at,
                ],
                'addons' => $booking->addon_overrides,
                'discounts' => $booking->discounts,
            ],
            'approval_status' => $booking->approval_status,
            'approved_by' => $booking->approvedBy?->name,
            'approval_at' => $booking->approval_at,
            'approval_note' => $booking->approval_note,
            'approval_steps' => $pendingApproval ? [
                'current_step' => (int) $pendingApproval->approval_level,
                'total_steps' => max(1, (int) ($approvalConditions['required_steps'] ?? 1)),
                'decisions' => $approvalConditions['step_decisions'] ?? [],
            ] : null,
            'requires_approval' => $booking->requiresApproval(),
        ];
    }

    /**
     * Process booking approval or rejection
     */
    public function processApproval(string $bookingId, string $action, ?string $note, string $userId): array
    {
        return app(BookingHistoryService::class)->withReasonContext($note, fn () => DB::transaction(function () use ($bookingId, $action, $note, $userId): array {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $approval = BookingApproval::query()->where('booking_id', $bookingId)
                ->where('status', BookingApproval::STATUS_PENDING)->latest()->lockForUpdate()->first();
            $approval?->setAttribute('updated_user_id', $userId);
            if ($approval?->approval_type === 'resource_swap') {
                abort_if($approval->manager_id && (string) $approval->manager_id !== $userId, 403, 'This request is assigned to another approver.');
                $conditions = is_array($approval->conditions) ? $approval->conditions : [];
                $requiredSteps = max(1, min(3, (int) ($conditions['required_steps'] ?? app(WebsiteSettingsService::class)->get('booking_approval_steps', 1))));
                $decisions = is_array($conditions['step_decisions'] ?? null) ? $conditions['step_decisions'] : [];
                $decisionStep = count($decisions) + 1;
                if ($action === 'reject') {
                    $approval->reject($userId, $note ?? '');
                    $this->recordApprovalHistoryDecision($booking, $approval, $action, $note, $userId, $decisionStep);
                    return ['booking' => $booking, 'action' => 'reject', 'status' => 'rejected', 'approval_type' => 'resource_swap', 'message' => 'Resource swap rejected. Current assignments were left in place.'];
                }
                abort_if(collect($decisions)->contains(fn ($decision) => (string) ($decision['user_id'] ?? '') === $userId), 409, 'Each approval step requires a different approver.');
                $decisions[] = ['step' => count($decisions) + 1, 'user_id' => $userId, 'comments' => $note, 'decided_at' => now()->toISOString()];
                $approval->conditions = array_merge($conditions, ['required_steps' => $requiredSteps, 'step_decisions' => $decisions]);
                if (count($decisions) < $requiredSteps) {
                    $approval->approval_level = count($decisions) + 1;
                    $approval->save();
                    $this->recordApprovalHistoryDecision($booking, $approval, $action, $note, $userId, $decisionStep);
                    return ['booking' => $booking, 'action' => 'approve', 'status' => 'pending', 'approval_type' => 'resource_swap', 'current_step' => $approval->approval_level, 'total_steps' => $requiredSteps, 'message' => 'Approval recorded; another authorized approver must review this swap.'];
                }
                $approval->approve($userId, $note);
                $this->recordApprovalHistoryDecision($booking, $approval, $action, $note, $userId, $decisionStep);
                return ['booking' => $booking, 'action' => 'approve', 'status' => 'approved', 'approval_type' => 'resource_swap', 'message' => 'Resource swap approved and ready to apply.'];
            }
            if (!$booking->requiresApproval()) {
                throw new \RuntimeException('This booking does not require approval.');
            }

            if ($approval) {
                abort_if($approval->manager_id && (string) $approval->manager_id !== $userId, 403, 'This request is assigned to another approver.');
                $conditions = is_array($approval->conditions) ? $approval->conditions : [];
                $requiredSteps = max(1, min(3, (int) ($conditions['required_steps'] ?? app(WebsiteSettingsService::class)->get('booking_approval_steps', 1))));
                $decisions = is_array($conditions['step_decisions'] ?? null) ? $conditions['step_decisions'] : [];
                $decisionStep = count($decisions) + 1;
                if ($action === 'approve') {
                    abort_if(collect($decisions)->contains(fn ($decision) => (string) ($decision['user_id'] ?? '') === $userId), 409, 'Each approval step requires a different approver.');
                    $decisions[] = ['step' => count($decisions) + 1, 'user_id' => $userId, 'comments' => $note, 'decided_at' => now()->toISOString()];
                    if (count($decisions) < $requiredSteps) {
                        $approval->conditions = array_merge($conditions, ['required_steps' => $requiredSteps, 'step_decisions' => $decisions]);
                        $approval->approval_level = count($decisions) + 1;
                        $approval->save();
                        $this->recordApprovalHistoryDecision($booking, $approval, $action, $note, $userId, $decisionStep);
                        return ['booking' => $booking, 'action' => 'approve', 'status' => 'pending', 'current_step' => $approval->approval_level, 'total_steps' => $requiredSteps, 'message' => 'Approval recorded; another authorized approver must review this booking.'];
                    }
                    $approval->conditions = array_merge($conditions, ['required_steps' => $requiredSteps, 'step_decisions' => $decisions]);
                    $approval->approve($userId, $note);
                } else {
                    $approval->reject($userId, $note ?? '');
                }
            }

            $this->recordApprovalHistoryDecision($booking, $approval, $action, $note, $userId, $decisionStep ?? 1);

            $booking->approval_status = $action === 'approve' ? 'approved' : 'rejected';
            $booking->requires_approval = false;
            $booking->approval_by = $userId;
            $booking->approval_at = now();
            $booking->approval_note = $note;
            $booking->updated_user_id = $userId;
            $booking->status = $action === 'approve' ? 'confirmed' : 'cancelled';
            $booking->workflow_step = $action === 'approve' ? 'confirmed' : 'cancelled';

            if ($action === 'approve') {
                $booking->confirmed = true;
                $booking->confirmed_at = now();
            } else {
                $booking->base_price_override = null;
                $booking->base_price_override_reason = null;
                $booking->addon_overrides = null;
                $booking->discounts = null;
                if ($booking->original_totals) {
                    $booking->base_amount = $booking->original_totals['base_amount'] ?? $booking->base_amount;
                    $booking->total_estimated = $booking->original_totals['total_estimated'] ?? $booking->total_estimated;
                }
            }

            $booking->save();

            $booking->bookingItems()->lockForUpdate()->get()->each(function (BookingItem $item) use ($action, $userId): void {
                $updates = ['requires_approval' => false];
                if (in_array($item->status, ['pending', 'pending_approval'], true)) {
                    $updates['status'] = $action === 'approve' ? 'confirmed' : 'rejected';
                    $updates['approved_at'] = now();
                    $updates['approved_by'] = $userId;
                }
                $item->setAttribute('updated_user_id', $userId);
                $item->update($updates);
            });

            foreach ([
                VehicleAssignment::query()->where('booking_id', $booking->id),
                DriverAssignment::query()->where('booking_id', $booking->id),
            ] as $assignmentQuery) {
                $assignmentQuery->whereIn('status', ['pending', 'pending_approval'])->lockForUpdate()->get()
                    ->each(function ($assignment) use ($action, $userId): void {
                        /** @var VehicleAssignment|DriverAssignment $assignment */
                        if ($action === 'reject') {
                            $assignment->update(['status' => 'cancelled', 'requires_approval' => false, 'updated_user_id' => $userId]);
                        } elseif (!$assignment->requires_approval || (!$assignment->overlap_type && empty($assignment->overlap_details))) {
                            $assignment->update(['status' => 'active', 'requires_approval' => false, 'updated_user_id' => $userId]);
                        }
                    });
            }

            DB::table('notifications')
                ->where('data->type', 'booking_approval_requested')
                ->where('data->data->booking_id', (string) $booking->id)
                ->update(['read_at' => now(), 'data->resolved' => true, 'updated_at' => now()]);

            if ($action === 'approve') {
                $this->notifyApprovalCompleted($booking, $userId);
                if ($booking->is_corporate_booking || $booking->corporate_account_id) {
                    app(\App\Services\CorporateBookingNotificationService::class)
                        ->notifyPortalParticipants($booking, 'approved');
                }
            }

            $this->notifyBookingCustomer(
                $booking,
                $action === 'approve' ? 'Booking approved' : 'Booking rejected',
                $action === 'approve' ? 'Your booking request has been approved.' : 'Your booking request was not approved.',
                $action === 'approve' ? 'booking_approved' : 'booking_rejected'
            );

            return ['booking' => $booking, 'action' => $action, 'status' => $action === 'approve' ? 'approved' : 'rejected', 'message' => 'Booking ' . $action . 'd successfully'];
        }));
    }

    public function dismissApprovalNotification(string $notificationId, string $reason, string $userId): array
    {
        return DB::transaction(function () use ($notificationId, $reason, $userId): array {
            $notification = DB::table('notifications')
                ->where('id', $notificationId)
                ->where('notifiable_id', $userId)
                ->where('type', BookingApprovalRequested::class)
                ->lockForUpdate()
                ->first();
            abort_unless($notification !== null, 404, 'Pending booking approval notification not found.');

            $data = is_array($notification->data) ? $notification->data : json_decode((string) $notification->data, true);
            abort_unless(is_array($data) && empty($data['resolved']), 409, 'This booking approval has already been decided.');
            $bookingId = (string) data_get($data, 'data.booking_id', '');
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $approval = BookingApproval::query()->where('booking_id', $bookingId)
                ->where('status', BookingApproval::STATUS_PENDING)->latest()->lockForUpdate()->first();
            abort_unless($approval || $booking->requiresApproval() || $booking->status === 'pending_approval', 409, 'This booking is no longer awaiting approval.');

            $actor = User::query()->findOrFail($userId);
            app(BookingHistoryService::class)->recordBookingApprovalDecision(
                $bookingId,
                (string) ($approval?->id ?? $bookingId),
                'dismissed',
                $reason,
                $userId,
                $notificationId,
                'booking-approval-dismissal:' . $notificationId,
                'booking_approvals',
                'BookingApprovalDismissal',
                ['notification_id' => $notificationId],
            );

            $data['dismissed'] = true;
            $data['dismissed_by_id'] = $userId;
            $data['dismissed_by_name'] = trim((string) $actor->first_name . ' ' . (string) $actor->last_name);
            $data['dismissed_reason'] = trim($reason);
            DB::table('notifications')->where('id', $notificationId)->update([
                'read_at' => now(),
                'data' => json_encode($data, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

            return ['booking_id' => $bookingId, 'booking_number' => $booking->booking_number, 'dismissed_by' => $data['dismissed_by_name']];
        });
    }

    private function recordApprovalHistoryDecision(
        Booking $booking,
        ?BookingApproval $approval,
        string $action,
        ?string $note,
        string $userId,
        int $step,
    ): void {
        $approvalId = (string) ($approval?->id ?? $booking->id);
        $idempotencyKey = 'booking-approval-decision:' . $approvalId . ':' . $step . ':' . $userId;

        app(BookingHistoryService::class)->recordBookingApprovalDecision(
            (string) $booking->id,
            $approvalId,
            $action === 'approve' ? 'approved' : 'rejected',
            $note,
            $userId,
            (string) Str::uuid(),
            $idempotencyKey,
            'booking_approvals',
            'BookingApprovalDecision',
            ['approval_id' => $approval?->id, 'approval_type' => $approval?->approval_type, 'step' => $step],
        );
    }

    private function approvalStepSnapshot(): array
    {
        $steps = (int) app(WebsiteSettingsService::class)->get('booking_approval_steps', 1);
        return ['required_steps' => max(1, min(3, $steps)), 'step_decisions' => []];
    }

    private function notifyBookingCustomer(
        Booking $booking,
        string $title,
        string $message,
        string $eventType
    ): void
    {
        try {
            $booking->loadMissing('customer.user');
            $recipient = $booking->customer?->user;
            if ($recipient) {
                $recipient->notify(new BookingLifecycleNotification(
                    $booking,
                    $title,
                    $message,
                    $eventType,
                ));
            }
        } catch (\Throwable $exception) {
            Log::warning('Booking approval notification could not be queued', [
                'booking_id' => $booking->id,
                'event_type' => $eventType,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function bookingApprovalRecipients()
    {
        return User::permission('bookings.approve')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereHas('staff', fn ($query) => $query
                ->whereNull('deleted_at')
                ->where(fn ($employment) => $employment->whereNull('employment_ended_at')->orWhere('employment_ended_at', '>', now())));
    }

    private function notifyApprovalCompleted(Booking $booking, string $userId): void
    {
        try {
            $approver = User::query()->find($userId);
            $approverName = trim(($approver?->first_name ?? '').' '.($approver?->last_name ?? '')) ?: 'A staff member';
            foreach ($this->bookingApprovalRecipients()->get() as $recipient) {
                $recipient->notify(new BookingApprovalCompleted($booking, $approverName));
            }
        } catch (\Throwable $exception) {
            Log::warning('Booking approval completion notifications could not be queued', [
                'booking_id' => $booking->id,
                'approved_by' => $userId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Calculate overridden addons cost
     */
    private function calculateOverriddenAddonsCost(Booking $booking): float
    {
        $totalCost = 0;
        $overrides = $booking->addon_overrides ?? [];

        foreach ($overrides as $override) {
            $price = $override['override_price'] ?? 0;
            $quantity = $override['override_quantity'] ?? 1;
            $totalCost += $price * $quantity;
        }

        return $totalCost;
    }

    /**
     * Get saved locations for booking dropdowns
     */
    public function getSavedLocations(?string $customerId = null): array
    {
        // Only locations with valid address and coordinates can be selected.
        $companies = Company::where('is_active', true)
            ->whereNotNull('address')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->select('id', 'name', 'address', 'latitude', 'longitude')
            ->orderBy('name')
            ->get();

        $locations = [];

        foreach ($companies as $company) {
            $locations[] = [
                'id' => $company->id,
                'name' => $company->name,
                'address' => $company->address,
                'latitude' => (float) $company->latitude,
                'longitude' => (float) $company->longitude,
                'type' => 'saved_location',
            ];
        }

        if ($customerId) {
            $customerAddresses = DB::table('addresses')
                ->where('addressable_type', Customer::class)->where('addressable_id', $customerId)->whereNotNull('latitude')->whereNotNull('longitude')
                ->orderByDesc('is_default')->orderBy('created_at')
                ->get(['id', 'label', 'type', 'address', 'latitude', 'longitude']);
            foreach ($customerAddresses as $address) {
                $locations[] = [
                    'id' => 'customer-address:'.$address->id,
                    'name' => $address->label ?: ucfirst($address->type).' address',
                    'address' => $address->address,
                    'latitude' => (float) $address->latitude,
                    'longitude' => (float) $address->longitude,
                    'type' => 'saved_location',
                ];
            }
        }

        return $locations;
    }

    /**
     * Get comprehensive booking summary for review
     */
    public function getBookingSummary(array $data): array
    {
        try {
            $summary = [];

            // Get customer details
            if (isset($data['customer_id'])) {
                $customer = Customer::find($data['customer_id']);
                $summary['customer'] = $customer ? [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'nic' => $customer->nic,
                    'address' => $customer->defaultAddressRecord()?->address,
                ] : null;
            }

            // Get vehicle group details
            if (isset($data['vehicle_group_id'])) {
                $vehicleGroup = VehicleGroup::find($data['vehicle_group_id']);
                $summary['vehicle_group'] = $vehicleGroup ? [
                    'id' => $vehicleGroup->id,
                    'name' => $vehicleGroup->name,
                    'category' => $vehicleGroup->category,
                    'description' => $vehicleGroup->description,
                    'features' => $vehicleGroup->features,
                ] : null;
            }

            // Get specific vehicle details if selected
            if (isset($data['vehicle_id'])) {
                $vehicle = Vehicle::find($data['vehicle_id']);
                $summary['specific_vehicle'] = $vehicle ? [
                    'id' => $vehicle->id,
                    'name' => $vehicle->name,
                    'make' => $vehicle->make,
                    'model' => $vehicle->model,
                    'year' => $vehicle->year,
                    'license_plate' => $vehicle->license_plate,
                    'seating_capacity' => $vehicle->seating_capacity,
                    'availability_status' => $vehicle->availability_status,
                ] : null;
            }

            // Get driver details if selected
            if (isset($data['driver_id'])) {
                $driver = Driver::find($data['driver_id']);
                $summary['driver'] = $driver ? [
                    'id' => $driver->id,
                    'name' => $driver->name,
                    'license_number' => $driver->license_number,
                    'experience_years' => $driver->experience_years,
                    'availability_status' => $driver->availability_status,
                ] : null;
            }

            // Get service type details
            $summary['service_details'] = [
                'service_type' => $data['service_type'],
                'service_type_id' => $data['service_type_id'],
                'from_date' => $data['from_date'],
                'to_date' => $data['to_date'],
                'from_time' => $data['from_time'] ?? null,
                'to_time' => $data['to_time'] ?? null,
            ];

            // Get location details
            if (isset($data['pickup_location_id'])) {
                $pickupLocation = Company::find($data['pickup_location_id']);
                $summary['pickup_location'] = $pickupLocation ? [
                    'id' => $pickupLocation->id,
                    'name' => $pickupLocation->name,
                    'address' => $pickupLocation->address,
                ] : null;
            }

            if (isset($data['dropoff_location_id'])) {
                $dropoffLocation = Company::find($data['dropoff_location_id']);
                $summary['dropoff_location'] = $dropoffLocation ? [
                    'id' => $dropoffLocation->id,
                    'name' => $dropoffLocation->name,
                    'address' => $dropoffLocation->address,
                ] : null;
            }

            // Get selected addons
            if (isset($data['selected_addons']) && is_array($data['selected_addons'])) {
                $addonIds = array_column($data['selected_addons'], 'addon_id');
                $addons = VehicleAddon::whereIn('id', $addonIds)->get();

                $summary['selected_addons'] = [];
                foreach ($data['selected_addons'] as $selectedAddon) {
                    $addon = $addons->firstWhere('id', $selectedAddon['addon_id']);
                    if ($addon) {
                        $summary['selected_addons'][] = [
                            'id' => $addon->id,
                            'name' => $addon->name,
                            'description' => $addon->description,
                            'base_price' => $addon->base_price,
                            'quantity' => $selectedAddon['quantity'] ?? 1,
                            'custom_price' => $selectedAddon['custom_price'] ?? null,
                            'total_price' => ($selectedAddon['custom_price'] ?? $addon->base_price) * ($selectedAddon['quantity'] ?? 1),
                        ];
                    }
                }
            }

            return $summary;
        } catch (\Exception $e) {
            Log::error('Error getting booking summary: ' . $e->getMessage());
            throw $e;
        }
    }

    protected function syncBookingAddons(Booking $booking, array $selectedAddons): void
    {
        foreach ($selectedAddons as $row) {
            $addonId = $row['id'] ?? $row['addon_id'] ?? null;
            if (!$addonId) {
                continue;
            }

            $booking->bookingAddons()->create([
                'addon_id' => $addonId,
                'quantity' => isset($row['quantity']) ? (int) $row['quantity'] : 1,
                'custom_price' => $row['custom_price'] ?? null,
            ]);
        }
    }

    protected function extractTotalsFromPricing(array $pricing): array
    {
        $snapshot = $pricing;

        $baseAmount = (float) ($pricing['base_pricing']['total_amount'] ?? 0);
        $addonsCost = (float) ($pricing['addons_pricing']['addons_total'] ?? 0);
        $discountAmount = (float) ($pricing['discount_summary']['total_discount_amount'] ?? 0);

        // If final_breakdown exists, prefer it; otherwise derive
        $finalAmount = (float) ($pricing['final_breakdown']['final_amount']
            ?? (($pricing['summary']['total'] ?? 0) - $discountAmount));

        return [
            'pricing_snapshot' => $snapshot,
            'base_amount' => $baseAmount,
            'addons_cost' => $addonsCost,
            'discount_amount' => $discountAmount,
            'tax_amount' => (float) ($pricing['tax_amount'] ?? 0),
            'total_estimated' => $finalAmount,
            'duration_metrics' => $pricing['duration'] ?? null,
            'distance_metrics' => $pricing['km_calculations']
                ?? ($pricing['base_pricing']['km_calculations'] ?? null),
        ];
    }

    private function getPricingExchangeRate(array $pricing, string $targetCurrency): float
    {
        $calculationCurrency = strtoupper(trim((string) (
            data_get($pricing, 'base_pricing.original_currency')
            ?? data_get($pricing, 'base_pricing.currency')
            ?? data_get($pricing, 'calculations.base_currency')
            ?? data_get($pricing, 'base_currency')
            ?? $this->currencyService->getBookingBaseCurrency()
        )));
        $targetCurrency = strtoupper(trim($targetCurrency));

        return $this->currencyService->getExchangeRate(
            $calculationCurrency !== '' ? $calculationCurrency : $this->currencyService->getBookingBaseCurrency(),
            $targetCurrency !== '' ? $targetCurrency : $this->currencyService->getBookingBaseCurrency()
        );
    }

    /**
     * Transform frontend booking data to database format
     */
    private function transformBookingData(array $bookingData): array
    {
        $serviceDetails = $bookingData['service_details'] ?? [];
        $vehicleDriver = $bookingData['vehicle_driver'] ?? [];
        $customer = $bookingData['customer'] ?? [];
        $pricing = $bookingData['pricing'] ?? [];
        $addons = $bookingData['addons'] ?? [];

        // Base booking data
        $data = [
            'customer_id' => $customer['customer_id'] ?? null,
            'service_type_id' => $serviceDetails['service_type'] ?? null,
            'vehicle_group_id' => $vehicleDriver['vehicle_group_id'] ?? null,
            'vehicle_id' => $vehicleDriver['vehicle_id'] ?? $vehicleDriver['vehicle_id'] ?? null,
            'driver_id' => $vehicleDriver['driver_id'] ?? null,

            // Dates and times
            'booking_date' => now(),
            'from_date' => $serviceDetails['from_date'] ?? null,
            'to_date' => $serviceDetails['to_date'] ?? null,
            'from_time' => $serviceDetails['from_time'] ?? null,
            'to_time' => $serviceDetails['to_time'] ?? null,

            // Location data
            'pickup_location' => $serviceDetails['pickup_location'] ?? null,
            'dropoff_location' => $serviceDetails['dropoff_location'] ?? null,
            'pickup_latitude' => $serviceDetails['pickup_location']['latitude'] ?? null,
            'pickup_longitude' => $serviceDetails['pickup_location']['longitude'] ?? null,
            'dropoff_latitude' => $serviceDetails['dropoff_location']['latitude'] ?? null,
            'dropoff_longitude' => $serviceDetails['dropoff_location']['longitude'] ?? null,

            // Service details
            'is_self_driven' => $serviceDetails['is_self_driven'] ?? false,
            'passenger_count' => $serviceDetails['passenger_count'] ?? 1,
            'luggage_count' => $serviceDetails['luggage_count'] ?? null,
            'special_requirements' => $serviceDetails['special_requirements'] ?? null,
        ];

        // Calculate pricing amounts from breakdown or direct values
        $breakdown = $pricing['breakdown'] ?? null;

        $baseAmount = 0;
        if ($breakdown && isset($breakdown['subtotal'])) {
            $baseAmount = $breakdown['subtotal'];
        } elseif (isset($pricing['base_pricing_total'])) {
            $baseAmount = $pricing['base_pricing_total'];
        } elseif (isset($pricing['base_amount'])) {
            $baseAmount = $pricing['base_amount'];
        }

        // Addons cost from breakdown
        $addonsCost = 0;
        if ($breakdown && isset($breakdown['addons_total'])) {
            $addonsCost = $breakdown['addons_total'];
        } elseif (isset($pricing['addons_total'])) {
            $addonsCost = $pricing['addons_total'];
        }

        // Discount amount
        $discountAmount = 0;
        if ($breakdown && isset($breakdown['total_discount'])) {
            $discountAmount = $breakdown['total_discount'];
        } elseif (isset($pricing['discount_amount'])) {
            $discountAmount = $pricing['discount_amount'];
        }

        // Tax amount
        $taxAmount = $pricing['tax_amount'] ?? 0;
        if ($taxAmount > 100000) {
            $taxAmount = $taxAmount / 100;
        }

        // Total amount - try multiple sources
        $totalAmount = 0;
        if ($breakdown && isset($breakdown['total'])) {
            $totalAmount = $breakdown['total'];
        } elseif (isset($pricing['total'])) {
            $totalAmount = $pricing['total'];
        } elseif (isset($pricing['total_amount'])) {
            $totalAmount = $pricing['total_amount'];
        } else {
            // Calculate total from components
            $totalAmount = $baseAmount + $addonsCost + $taxAmount - $discountAmount;
        }

        // Add pricing data to the base data array
        $data['base_amount'] = (float) $baseAmount;
        $data['driver_cost'] = (float) ($pricing['driver_cost'] ?? 0);
        $data['distance_cost'] = (float) ($pricing['distance_cost'] ?? 0);
        $data['addons_cost'] = (float) $addonsCost;
        $data['discount_amount'] = (float) $discountAmount;
        $data['tax_amount'] = (float) $taxAmount;
        $data['total_estimated'] = (float) $totalAmount;
        $data['currency'] = $this->currencyService->getBookingBaseCurrency();

        // Add pricing overrides and base pricing details
        // $basePricingOverrides = $pricing['base_pricing_overrides'] ?? [];
        $extraPricingOverrides = $pricing['extra_pricing_overrides'] ?? [];

        $data['base_price_override'] = !empty($basePricingOverrides) ? $basePricingOverrides[0]['amount'] ?? null : null;
        $data['base_price_override_reason'] = !empty($basePricingOverrides) ? $basePricingOverrides[0]['reason'] ?? 'Custom pricing applied' : null;
        $data['base_price_edited_by'] = (!empty($basePricingOverrides) || !empty($extraPricingOverrides)) ? Auth::id() : null;
        $data['base_price_edited_at'] = (!empty($basePricingOverrides) || !empty($extraPricingOverrides)) ? now() : null;

        // Store override information in structured format
        $data['addon_overrides'] = $addons['addon_overrides'] ?? null;
        $data['discounts'] = $pricing['discounts'] ?? null;

        // Handle variable customizations for pricing
        $variableCustomizations = $pricing['variable_customizations'] ?? null;
        if ($variableCustomizations) {
            $data['variable_customizations'] = $variableCustomizations;
        }

        // Store original and edited totals for tracking changes
        $addonData = $addons['addon_data'] ?? [];
        $hasOverrides = !empty($basePricingOverrides) || !empty($extraPricingOverrides) || !empty($addonData) || !empty($variableCustomizations);

        if ($hasOverrides) {
            // Try to read original values from the incoming breakdown if available
            $rawBreakdown = $pricing['breakdown'] ?? null;

            $origBase = $baseAmount;
            $origAddons = $addonsCost;
            $origTotal = $totalAmount;

            // If breakdown supplies explicit original fields, prefer those
            if ($rawBreakdown) {
                // Sum original amounts from base_pricing if provided
                if (isset($rawBreakdown['base_pricing']) && is_array($rawBreakdown['base_pricing'])) {
                    $calced = 0;
                    foreach ($rawBreakdown['base_pricing'] as $bp) {
                        if (isset($bp['original_amount'])) {
                            $calced += (float) $bp['original_amount'];
                        } elseif (isset($bp['amount'])) {
                            $calced += (float) $bp['amount'];
                        }
                    }
                    $origBase = $calced;
                }

                // Use addons original_unit_price * qty when provided
                if (isset($rawBreakdown['addons']) && is_array($rawBreakdown['addons'])) {
                    $calcedAddons = 0;
                    foreach ($rawBreakdown['addons'] as $ad) {
                        $qty = isset($ad['quantity']) ? (int) $ad['quantity'] : 1;
                        if (isset($ad['original_unit_price'])) {
                            $calcedAddons += (float) $ad['original_unit_price'] * $qty;
                        } elseif (isset($ad['price'])) {
                            $calcedAddons += (float) $ad['price'] * $qty;
                        }
                    }
                    $origAddons = $calcedAddons;
                }

                // If breakdown provides an explicit original total, use it
                if (isset($rawBreakdown['original_total'])) {
                    $origTotal = (float) $rawBreakdown['original_total'];
                } elseif (isset($rawBreakdown['subtotal']) && isset($rawBreakdown['addons_total'])) {
                    $origTotal = (float) $rawBreakdown['subtotal'] + (float) $rawBreakdown['addons_total'] - (float) ($rawBreakdown['total_discount'] ?? 0);
                }
            }

            // Edited totals should reflect the values AFTER user's edits
            $editedBase = $baseAmount;
            $editedAddons = $addonsCost;
            $editedTotal = $totalAmount;

            if ($rawBreakdown) {
                // Sum edited amounts from base_pricing using `amount` fields
                if (isset($rawBreakdown['base_pricing']) && is_array($rawBreakdown['base_pricing'])) {
                    $calced = 0;
                    foreach ($rawBreakdown['base_pricing'] as $bp) {
                        $calced += (float) ($bp['amount'] ?? 0);
                    }
                    $editedBase = $calced;
                }

                if (isset($rawBreakdown['addons']) && is_array($rawBreakdown['addons'])) {
                    $calcedAddons = 0;
                    foreach ($rawBreakdown['addons'] as $ad) {
                        $qty = isset($ad['quantity']) ? (int) $ad['quantity'] : 1;
                        $unit = isset($ad['custom_price']) ? (float) $ad['custom_price'] : (float) ($ad['price'] ?? 0);
                        $calcedAddons += $unit * $qty;
                    }
                    $editedAddons = $calcedAddons;
                }

                if (isset($rawBreakdown['total'])) {
                    $editedTotal = (float) $rawBreakdown['total'];
                }
            }

            $data['original_totals'] = [
                'base_amount' => (float) $origBase,
                'addons_cost' => (float) $origAddons,
                'total' => (float) $origTotal,
                'timestamp' => now()->toISOString(),
            ];

            $data['edited_totals'] = [
                'base_amount' => (float) $editedBase,
                'addons_cost' => (float) $editedAddons,
                'total' => (float) $editedTotal,
                'timestamp' => now()->toISOString(),
            ];
        } else {
            // Even when no overrides, persist the current totals for analytics
            $data['original_totals'] = [
                'base_amount' => (float) $baseAmount,
                'addons_cost' => (float) $addonsCost,
                'total' => (float) $totalAmount,
                'timestamp' => now()->toISOString(),
            ];

            $data['edited_totals'] = [
                'base_amount' => (float) $baseAmount,
                'addons_cost' => (float) $addonsCost,
                'total' => (float) $totalAmount,
                'timestamp' => now()->toISOString(),
            ];
        }

        // Add source tracking
        $data['created_from'] = 'internal';
        $data['booking_source'] = 'internal';
        $data['created_by_user_id'] = Auth::id();
        $data['created_user_id'] = Auth::id();

        // Add payment details
        $paymentFields = $this->resolveBookingPaymentFields($bookingData);
        $data = array_merge($data, $paymentFields);

        // Add corporate booking fields
        $data['is_corporate_booking'] = $bookingData['is_corporate_booking'] ?? false;
        $data['corporate_account_id'] = $bookingData['corporate_account_id'] ?? null;
        $data['cost_center'] = $bookingData['cost_center'] ?? null;
        $data['project_code'] = $bookingData['project_code'] ?? null;
        $data['employee_id'] = $bookingData['employee_id'] ?? null;
        $data['corporate_department_id'] = $bookingData['corporate_department_id'] ?? null;
        $data['corporate_division_id'] = $bookingData['corporate_division_id'] ?? null;

        // Add emergency contact
        $data['emergency_contact_name'] = $bookingData['emergency_contact_name'] ?? null;
        $data['emergency_contact_phone'] = $bookingData['emergency_contact_phone'] ?? null;
        $data['emergency_contact_relationship'] = $bookingData['emergency_contact_relationship'] ?? null;

        // Add insurance and safety
        $data['insurance_type'] = $bookingData['insurance_type'] ?? null;
        $data['safety_features_required'] = $bookingData['safety_features_required'] ?? null;

        // Add notification preferences
        $data['notification_sms'] = $bookingData['notification_sms'] ?? true;
        $data['notification_email'] = $bookingData['notification_email'] ?? true;
        $data['notification_whatsapp'] = $bookingData['notification_whatsapp'] ?? false;
        $data['notification_push'] = $bookingData['notification_push'] ?? true;

        // Add timestamps
        $data['booked_at'] = now();

        return array_filter($data, function ($value) {
            return $value !== null;
        });
    }

    /**
     * Determine approval priority based on booking data
     */
    private function determineApprovalPriority(array $bookingData): string
    {
        $state = $bookingData['state'] ?? [];
        $pricing = $bookingData['pricing'] ?? [];

        // High priority conditions
        if (
            isset($pricing['base_price_override']) ||
            (!empty($state['concurrent_assignments'])) ||
            (isset($pricing['discount_value']) && $pricing['discount_value'] > 50) ||
            (!empty($state['overrideReasons']) && count($state['overrideReasons']) > 2)
        ) {
            return 'high';
        }

        // Urgent priority conditions (very specific overrides)
        if (
            (isset($pricing['discount_value']) && $pricing['discount_value'] > 80) ||
            (!empty($state['overrideReasons']) && count($state['overrideReasons']) > 5)
        ) {
            return 'urgent';
        }

        return 'normal';
    }

    /**
     * Create booking add-on records
     */
    private function createBookingAddons(Booking $booking, array $addonsData): void
    {
        if (empty($addonsData['selected_addons'])) {
            return;
        }

        $addonData = $addonsData['addon_data'] ?? [];

        // Add new addons
        foreach ($addonsData['selected_addons'] as $addonItem) {

            $addonId = $addonItem['addon_id'] ?? $addonItem['id'] ?? null;
            $quantity = $addonItem['quantity'] ?? 1;
            $customPrice = $addonItem['custom_price'] ?? null;

            if (!$addonId) {
                Log::warning('Invalid addon data when creating booking addons', ['addon_item' => $addonItem]);

                continue;
            }

            $addon = VehicleAddon::find($addonId);
            if (!$addon) {
                continue;
            }

            $quantity = $addonData[$addonId]['quantity'] ?? 1;
            $customPrice = $addonData[$addonId]['custom_price'] ?? null;
            $rate = $customPrice ?? (float) $addon->amount;

            BookingAddon::create([
                'id' => Str::uuid(),
                'booking_id' => $booking->id,
                'addon_id' => $addonId,
                'qty' => (int) $quantity,
                'rate' => $rate,
                'amount' => $rate * (int) $quantity,
                'label' => $addon->name,
                'created_user_id' => Auth::id(),
            ]);
        }
    }

    /**
     * Send approval request notifications
     */
    private function notifyApprovalRequested(Booking $booking, BookingApproval $approval): void
    {
        try {
            // Operational approval notifications belong to active staff accounts only.
            $approvers = $this->bookingApprovalRecipients()->get();
            $pendingCount = Booking::query()->where('status', 'pending_approval')->where('requires_approval', true)->count();

            $bookingNumber = $booking->booking_number ?? (string) $booking->id;
            $subject = "Booking #{$bookingNumber} Requires Approval";
            $message = "A booking requires your approval.\n\n"
                . "Booking Number: {$bookingNumber}\n"
                . 'Priority: ' . ($approval->priority ?? 'normal') . "\n"
                . 'Please log in to the portal to review and process this request.';

            // Send email to each approver
            foreach ($approvers as $approver) {
                if ($approver->email) {
                    try {
                        $this->mailDispatchService->sendToInternal(
                            $approver->email,
                            new GeneralMail([
                                'subject' => $subject,
                                'message' => $message,
                                'data' => [
                                    'booking_id' => (string) $booking->id,
                                    'booking_number' => $bookingNumber,
                                    'approval_id' => (string) $approval->id,
                                ],
                            ])
                        );
                    } catch (\Throwable $e) {
                        Log::warning('Failed to send approval request email', [
                            'approver_id' => $approver->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                try {
                    $approver->notify(new BookingApprovalRequested($booking, $approval, $pendingCount));
                } catch (\Throwable $e) {
                    Log::warning('Failed to send real-time approval notification', [
                        'approver_id' => $approver->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('notifyApprovalRequested failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('Booking approval requested', [
            'booking_id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'approval_id' => $approval->id,
            'priority' => $approval->priority,
            'requested_by' => $approval->requested_by,
        ]);
    }

    /**
     * Send booking confirmation notifications
     */
    private function sendBookingConfirmation(Booking $booking, bool $notifyInternalTeam = true): void
    {
        $bookingNumber = $booking->booking_number ?? (string) $booking->id;
        $confirmationNumber = $booking->confirmation_number ?? $bookingNumber;

        try {
            // Load customer relation if not already loaded
            $customer = $booking->customer ?? ($booking->customer_id ? Customer::find($booking->customer_id) : null);

            $checkoutContact = $booking->workflow_data['checkout_contact'] ?? null;
            $customerEmail = is_array($checkoutContact)
                ? ($checkoutContact['email'] ?? null)
                : ($customer?->email ?? $booking->notification_email ?? null);
            $customerName = is_array($checkoutContact)
                ? (trim((string) ($checkoutContact['first_name'] ?? '') . ' ' . (string) ($checkoutContact['last_name'] ?? '')) ?: 'Valued Customer')
                : ($customer ? trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) : 'Valued Customer');

            // Send confirmation email to customer
            if ($customerEmail) {
                try {
                    $creatorEmail = filter_var(
                        app(WebsiteSettingsService::class)->get('booking_confirmation_cc_creator', false),
                        FILTER_VALIDATE_BOOL
                    ) ? User::query()
                        ->whereKey($booking->created_user_id ?: $booking->created_by_user_id ?: Auth::id())
                        ->value('email') : null;
                    $this->mailDispatchService->sendToCustomer(
                        $customerEmail,
                        new GeneralMail([
                            'subject' => "Booking Confirmed — #{$bookingNumber}",
                            'message' => "Dear {$customerName},\n\n"
                                . "Your booking has been confirmed.\n\n"
                                . "Booking Number: {$bookingNumber}\n"
                                . "Confirmation Number: {$confirmationNumber}\n\n"
                                . 'Thank you for choosing our service.',
                            'data' => [
                                'booking_id' => (string) $booking->id,
                                'booking_number' => $bookingNumber,
                                'confirmation_number' => $confirmationNumber,
                            ],
                        ]),
                        $notifyInternalTeam,
                        $creatorEmail ? [$creatorEmail] : []
                    );
                } catch (\Throwable $e) {
                    Log::warning('Failed to send booking confirmation email', [
                        'booking_id' => $booking->id,
                        'customer_email' => $customerEmail,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

        } catch (\Throwable $e) {
            Log::warning('sendBookingConfirmation failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('Booking confirmed', [
            'booking_id' => $booking->id,
            'booking_number' => $booking->booking_number,
            'confirmation_number' => $booking->confirmation_number,
            'customer_id' => $booking->customer_id,
            'vehicle_id' => $booking->vehicle_id,
            'driver_id' => $booking->driver_id,
        ]);
    }

    /**
     * Get comprehensive booking data for editing
     */
    public function getComprehensiveBookingData(string $bookingId): array
    {
        $booking = Booking::with([
            'customer.user',
            'employee.user',
            'vehicle.vehicleGroup',
            'driver.user',
            'serviceType',
            'vehicleGroup',
            'bookingAddons.addon',
            'approvals.approver',
            'approvals.requester',
            'variableCustomizations',
            'bookingItems.vehicle',
            'bookingItems.driver.user',
            'bookingItems.vehicleGroup',
            'bookingItems.serviceType',
        ])->findOrFail($bookingId);
        $checkoutContact = is_array(data_get($booking->workflow_data, 'checkout_contact'))
            ? data_get($booking->workflow_data, 'checkout_contact')
            : [];

        // ---- helpers / safe getters from pricing_snapshot
        $pricingSnapshot = (array) ($booking->pricing_snapshot ?? []);
        $summary = (array) ($pricingSnapshot['summary'] ?? []);
        $addonsPricing = (array) ($pricingSnapshot['addons_pricing'] ?? []);
        $discountSummary = (array) ($pricingSnapshot['discount_summary'] ?? []);
        $detailed = (array) ($pricingSnapshot['detailed_breakdown'] ?? []);
        $duration = (array) ($pricingSnapshot['duration'] ?? []);
        $customizations = (array) ($pricingSnapshot['applied_customizations'] ?? []);

        // fallback currency
        $currency = $summary['currency'] ?? $this->currencyService->getBookingBaseCurrency();

        // Transform booking items for multi-trip support. Price-change metadata is internal-only.
        $canViewPriceAudit = Gate::allows('bookings.price_override');
        $bookingItems = $booking->bookingItems
            ->sortBy(function ($item) {
                return sprintf(
                    '%s|%s|%010d',
                    (string) ($item->from_date ?? ''),
                    (string) ($item->from_time ?? ''),
                    optional($item->created_at)->timestamp ?? 0,
                );
            })
            ->values()
            ->map(function ($item, $itemIndex) use ($canViewPriceAudit, $pricingSnapshot, $booking) {
                $metadata = is_array($item->metadata) ? $item->metadata : [];
                $servicePackageId = $metadata['service_package_id']
                    ?? $metadata['package_id']
                    ?? data_get($metadata, 'package_info.id')
                    ?? data_get($metadata, 'service_package_info.id')
                    ?? data_get($item->pricing_breakdown, 'package_info.id')
                    ?? data_get($item->pricing_breakdown, 'service_package_info.id')
                    ?? data_get($item->pricing_breakdown, 'base_pricing.package_info.id')
                    ?? data_get($item->pricing_breakdown, 'base_pricing.service_package_info.id')
                    ?? data_get($item->pricing_breakdown, 'calculation_metadata.runtime_context.package_id')
                    ?? data_get($pricingSnapshot, 'package_info.id')
                    ?? data_get($pricingSnapshot, 'service_package_info.id')
                    ?? data_get($pricingSnapshot, 'base_pricing.package_info.id')
                    ?? data_get($pricingSnapshot, 'base_pricing.service_package_info.id')
                    ?? data_get($pricingSnapshot, 'calculation_metadata.runtime_context.package_id')
                    ?? data_get($pricingSnapshot, 'pricing_scope.requested_service_package_id')
                    ?? data_get($pricingSnapshot, 'pricing_scope.pricing_service_package_id');
                if ($servicePackageId) {
                    $metadata['service_package_id'] = (string) $servicePackageId;
                }
                $serviceFormConfig = is_array($item->serviceType?->form_config)
                    ? $item->serviceType->form_config
                    : [];
                $metadata['service_package_required'] = (bool) (
                    data_get($serviceFormConfig, 'package_id.required')
                    ?? data_get($serviceFormConfig, 'fields.package_id.required')
                    ?? data_get($serviceFormConfig, 'service_package_id.required')
                    ?? data_get($serviceFormConfig, 'fields.service_package_id.required')
                    ?? false
                );

                $data = [
                    'id' => (string) $item->id,
                    'booking_id' => (string) $item->booking_id,
                    'item_code' => $item->item_code ?: sprintf(
                        '%s-I%02d',
                        $booking->booking_number ?: (string) $booking->id,
                        $itemIndex + 1,
                    ),
                    'service_type_id' => $item->service_type_id ? (string) $item->service_type_id : null,
                    'service_type' => $item->serviceType ? [
                        'id' => (string) $item->serviceType->id,
                        'name' => $item->serviceType->name,
                        'code' => $item->serviceType->code ?? null,
                    ] : null,
                    'vehicle_group_id' => $item->vehicle_group_id ? (string) $item->vehicle_group_id : null,
                    'vehicle_group' => $item->vehicleGroup ? [
                        'id' => (string) $item->vehicleGroup->id,
                        'name' => $item->vehicleGroup->name,
                        'category' => $item->vehicleGroup->category ?? null,
                    ] : null,
                    'vehicle_id' => $item->vehicle_id ? (string) $item->vehicle_id : null,
                    'vehicle' => $item->vehicle ? [
                        'id' => (string) $item->vehicle->id,
                        'name' => $item->vehicle->title ?? $item->vehicle->name,
                        'license_plate' => $item->vehicle->license_plate ?? $item->vehicle->plate_number ?? null,
                    ] : null,
                    'driver_id' => $item->driver_id ? (string) $item->driver_id : null,
                    'driver' => $item->driver ? [
                        'id' => (string) $item->driver->id,
                        'name' => trim(($item->driver->user?->first_name ?? '') . ' ' . ($item->driver->user?->last_name ?? '')),
                        'license_number' => $item->driver->license_number ?? null,
                    ] : null,
                    'quantity' => (int) ($item->quantity ?? 1),
                    'unit_price' => (float) ($item->unit_price ?? 0),
                    'total_price' => (float) ($item->total_price ?? 0),
                    'pricing_breakdown' => $canViewPriceAudit ? ($item->pricing_breakdown ?? null) : null,
                    'addons' => $item->addons ?? [],
                    'customizations' => $item->customizations ?? [],
                    'discounts' => $item->discounts ?? [],
                    'from_date' => $item->from_date ? (is_string($item->from_date) ? $item->from_date : $item->from_date->format('Y-m-d')) : null,
                    'from_time' => (string) ($item->from_time ?? ''),
                    'to_date' => $item->to_date ? (is_string($item->to_date) ? $item->to_date : $item->to_date->format('Y-m-d')) : null,
                    'to_time' => (string) ($item->to_time ?? ''),
                    'pickup_location' => [
                        'address' => $item->pickup_location['address'] ?? '',
                        'location_id' => $item->pickup_location['location_id'] ?? null,
                        'latitude' => $item->pickup_latitude ?? ($item->pickup_location['latitude'] ?? null),
                        'longitude' => $item->pickup_longitude ?? ($item->pickup_location['longitude'] ?? null),
                        'place_id' => $item->pickup_location['place_id'] ?? null,
                        'coordinates' => $item->pickup_location['coordinates'] ?? null,
                        'city' => $item->pickup_location['city'] ?? '',
                        'country' => $item->pickup_location['country'] ?? null,
                    ],
                    'dropoff_location' => $item->dropoff_location ? [
                        'address' => $item->dropoff_location['address'] ?? '',
                        'location_id' => $item->dropoff_location['location_id'] ?? null,
                        'latitude' => $item->dropoff_latitude ?? ($item->dropoff_location['latitude'] ?? null),
                        'longitude' => $item->dropoff_longitude ?? ($item->dropoff_location['longitude'] ?? null),
                        'place_id' => $item->dropoff_location['place_id'] ?? null,
                        'coordinates' => $item->dropoff_location['coordinates'] ?? null,
                        'city' => $item->dropoff_location['city'] ?? '',
                        'country' => $item->dropoff_location['country'] ?? null,
                    ] : null,
                    'is_self_driven' => (bool) ($item->is_self_driven ?? false),
                    'duration_days' => (int) ($item->duration_days ?? 0),
                    'duration_hours' => (int) ($item->duration_hours ?? 0),
                    'duration_minutes' => (int) ($item->duration_minutes ?? (($item->duration_hours ?? 0) * 60)),
                    'currency' => $item->currency ?? $this->currencyService->getBookingBaseCurrency(),
                    'exchange_rate' => (float) ($item->exchange_rate ?? 1),
                    'status' => $item->status ?? 'pending',
                    'requires_approval' => (bool) ($item->requires_approval ?? false),
                    'signed_agreement_required' => array_key_exists('signed_agreement_required', $item->workflow_config_snapshot ?? [])
                        ? (bool) $item->workflow_config_snapshot['signed_agreement_required']
                        : true,
                    'handover_checklist_required' => (bool) ($item->workflow_config_snapshot['handover_checklist_required'] ?? false),
                    'item_type' => $item->item_type ?? null,
                    'notes' => $item->notes ?? null,
                    'metadata' => $metadata,
                    'service_package_id' => $metadata['service_package_id'] ?? null,
                ];

                if ($canViewPriceAudit) {
                    $data['price_override_amount'] = $item->price_override_amount !== null
                        ? (float) $item->price_override_amount
                        : null;
                    $data['price_override_reason'] = $item->price_override_reason;
                    $data['calculated_price'] = (float) (BookingActivity::query()
                        ->where('booking_item_id', $item->id)
                        ->where('event_key', 'trip_price_changed')
                        ->latest('event_at')
                        ->value('meta->calculated_price') ?? $item->total_price ?? 0);
                }

                return $data;
            })->toArray();

        $priceAdjustmentAudit = [];

        // Normalize addons (prefer snapshot → fallback to relation)
        $addons = [];
        if (!empty($addonsPricing['addons'])) {
            foreach ($addonsPricing['addons'] as $a) {
                $addons[] = [
                    'id' => $a['id'] ?? null,
                    'name' => $a['name'] ?? 'Addon',
                    'unit_price' => (float) ($a['unit_price'] ?? 0),
                    'quantity' => (int) ($a['quantity'] ?? 1),
                    'billing_type' => $a['billing_type'] ?? null,
                    'multiplier' => $a['multiplier'] ?? null,
                    'duration_info' => $a['duration_info'] ?? null,
                    'total_price' => (float) ($a['total_price'] ?? 0),
                    'is_custom_price' => (bool) ($a['is_custom_price'] ?? false),
                    'original_price' => isset($a['original_price']) ? (float) $a['original_price'] : null,
                    'calculation_detail' => $a['calculation_detail'] ?? null,
                ];
            }
        } else {
            $addons = $booking->bookingAddons->map(function ($ba) {
                $orig = (float) ($ba->addon->amount ?? 0);
                $rate = (float) ($ba->rate ?? $orig);

                return [
                    'id' => $ba->addon_id,
                    'name' => $ba->addon->name ?? $ba->label ?? 'Addon',
                    'unit_price' => $rate,
                    'quantity' => (int) ($ba->qty ?? 1),
                    'billing_type' => $ba->billing_type ?? null,
                    'multiplier' => null,
                    'duration_info' => null,
                    'total_price' => (float) ($ba->amount ?? ($rate * max(1, (int) $ba->qty))),
                    'is_custom_price' => $ba->rate && $rate !== $orig,
                    'original_price' => $rate !== $orig ? $orig : null,
                    'calculation_detail' => null,
                ];
            })->values()->toArray();
        }

        // Variable customizations
        $variableCustomizations = BookingVariableCustomization::where('booking_id', $bookingId)
            ->orderBy('updated_at', 'desc')
            ->get()
            ->groupBy('variable_name')
            ->map(function ($customizations) {
                $latest = $customizations->first();

                return [
                    'id' => $latest->id,
                    'variable_name' => $latest->variable_name,
                    'variable_type' => $latest->variable_type,
                    'display_name' => $latest->variable_name,
                    'category' => 'base',
                    'unit' => $this->currencyService->getBookingBaseCurrency(),
                    'original_value' => $latest->original_value,
                    'custom_value' => $latest->custom_value,
                    'customization_reason' => $latest->customization_reason,
                    'context' => $latest->context,
                ];
            })
            ->values()
            ->toArray();

        return [
            'booking' => $booking,

            // Customer details for form population
            'customer_details' => [
                'customer_id' => (string) $booking->customer_id,
                'first_name' => $booking->customer?->user?->first_name ?? '',
                'last_name' => $booking->customer?->user?->last_name ?? '',
                'full_name' => trim(($booking->customer?->user?->first_name ?? '') . ' ' . ($booking->customer?->user?->last_name ?? '')),
                'phone' => $checkoutContact['phone'] ?? $booking->customer?->user?->phone ?? '',
                'email' => $checkoutContact['email'] ?? $booking->customer?->user?->email ?? '',
                'code' => $booking->customer?->code ?? null,
            ],
            'corporate_details' => [
                'is_corporate_booking' => (bool) $booking->is_corporate_booking,
                'corporate_account_id' => $booking->corporate_account_id ? (string) $booking->corporate_account_id : null,
                'corporate_name' => $booking->corporateAccount?->name ?? null,
                'employee_id' => $booking->employee_id ? (string) $booking->employee_id : null,
                'corporate_employee_id' => $booking->employee?->id ? (string) $booking->employee->id : null,
                'employee_name' => $booking->employee
                    ? trim(($booking->employee->user?->first_name ?? '') . ' ' . ($booking->employee->user?->last_name ?? ''))
                    : null,
                'corporate_department_id' => $booking->corporate_department_id ? (string) $booking->corporate_department_id : null,
                'department' => $booking->corporateDepartment?->name ?? null,
                'corporate_division_id' => $booking->corporate_division_id ? (string) $booking->corporate_division_id : null,
                'division' => $booking->corporateDivision?->name ?? null,
                'cost_center' => $booking->cost_center,
                'project_code' => $booking->project_code,
                'selection_mode' => $booking->employee_id ? 'employee' : 'general',
                'contact' => $this->extractCorporateContactFromWorkflowData($booking),
            ],
            'payment_details' => [
                'payment_responsibility' => $booking->payment_responsibility,
                'payment_collection_method' => $booking->payment_collection_method,
                'payment_collection_status' => $booking->payment_collection_status,
                'payment_method' => $booking->payment_method,
                'payment_status' => $booking->payment_status,
                'payment_reference' => $booking->payment_reference,
                'payment_collected_amount' => $booking->payment_collected_amount !== null ? (float) $booking->payment_collected_amount : null,
                'payment_collected_at' => $booking->payment_collected_at?->toISOString(),
                'payment_collected_by_driver_id' => $booking->payment_collected_by_driver_id,
                'payment_notes' => $booking->payment_notes,
            ],

            // Service details (legacy single-trip support)
            'service_details' => [
                'service_type' => $booking->serviceType?->id ?? $booking->service_type_id,
                'service_type_name' => $booking->serviceType?->name ?? null,
                'from_date' => $booking->from_date,
                'to_date' => $booking->to_date,
                'from_time' => $booking->from_time ?? null,
                'to_time' => $booking->to_time ?? null,
                'pickup_location' => [
                    'address' => $booking->pickup_location['address'] ?? '',
                    'location_id' => $booking->pickup_location['location_id'] ?? null,
                    'latitude' => $booking->pickup_latitude ?? ($booking->pickup_location['latitude'] ?? null),
                    'longitude' => $booking->pickup_longitude ?? ($booking->pickup_location['longitude'] ?? null),
                    'place_id' => $booking->pickup_location['place_id'] ?? null,
                    'coordinates' => $booking->pickup_location['coordinates'] ?? null,
                    'city' => $booking->pickup_location['city'] ?? '',
                    'country' => $booking->pickup_location['country'] ?? null,
                ],
                'dropoff_location' => $booking->dropoff_location ? [
                    'address' => $booking->dropoff_location['address'] ?? '',
                    'location_id' => $booking->dropoff_location['location_id'] ?? null,
                    'latitude' => $booking->dropoff_latitude ?? ($booking->dropoff_location['latitude'] ?? null),
                    'longitude' => $booking->dropoff_longitude ?? ($booking->dropoff_location['longitude'] ?? null),
                    'place_id' => $booking->dropoff_location['place_id'] ?? null,
                    'coordinates' => $booking->dropoff_location['coordinates'] ?? null,
                    'city' => $booking->dropoff_location['city'] ?? '',
                    'country' => $booking->dropoff_location['country'] ?? null,
                ] : null,
            ],

            // Vehicle/driver selection (legacy single-trip support)
            'vehicle_driver' => [
                'vehicle_group_id' => $booking->vehicle_group_id ? (string) $booking->vehicle_group_id : null,
                'vehicle_group_name' => $booking->vehicleGroup?->name ?? null,
                'vehicle_id' => $booking->vehicle_id ? (string) $booking->vehicle_id : null,
                'vehicle_name' => $booking->vehicle?->title ?? $booking->vehicle?->name ?? null,
                'driver_id' => $booking->driver_id ? (string) $booking->driver_id : null,
                'driver_name' => $booking->driver ? trim(($booking->driver->user?->first_name ?? '') . ' ' . ($booking->driver->user?->last_name ?? '')) : null,
                'is_self_driven' => (bool) ($booking->is_self_driven ?? false),
                'needs_specific_driver' => !is_null($booking->driver_id),
                'needs_specific_vehicle' => !is_null($booking->vehicle_id),
            ],

            // Multi-trip booking items (primary data source for edit form)
            'booking_items' => $bookingItems,
            'price_adjustment_audit' => $priceAdjustmentAudit,

            // Addons data
            'addons' => [
                'selected_addons' => $booking->bookingAddons->pluck('addon_id')->toArray(),
                'addon_list' => $canViewPriceAudit ? $addons : $this->withoutOriginalPriceFields($addons),
                'addon_data' => $booking->bookingAddons->mapWithKeys(function ($bookingAddon) use ($canViewPriceAudit) {
                    $orig = (float) ($bookingAddon->addon->amount ?? 0);
                    $rate = (float) ($bookingAddon->rate ?? $orig);

                    return [
                        $bookingAddon->addon_id => [
                            'quantity' => (int) ($bookingAddon->qty ?? 1),
                            'custom_price' => $rate !== $orig ? $rate : null,
                            'total_price' => (float) ($bookingAddon->amount ?? 0),
                            'original_price' => $canViewPriceAudit ? $orig : null,
                            'is_customized' => $rate !== $orig,
                        ],
                    ];
                })->toArray(),
            ],

            // Pricing data
            'pricing' => [
                'base_amount' => (float) ($summary['subtotal'] ?? $booking->base_amount ?? 0),
                'addon_total' => (float) ($summary['addons_total'] ?? $booking->addons_cost ?? 0),
                'discount_total' => (float) ($discountSummary['total_discount_amount'] ?? $booking->discount_amount ?? 0),
                'tax_amount' => (float) ($booking->tax_amount ?? 0),
                'total_amount' => (float) ($booking->total_estimated ?? 0),
                'currency' => $currency,
                'exchange_rate' => (float) ($summary['exchange_rate'] ?? 1),
                'base_price_override' => $canViewPriceAudit && $booking->base_price_override ? (float) $booking->base_price_override : null,
                'base_price_override_reason' => $canViewPriceAudit ? ($booking->base_price_override_reason ?? null) : null,
                'has_custom_base_price' => !is_null($booking->base_price_override),
                'is_pricing_locked' => !is_null($booking->base_price_override) || $booking->bookingAddons->whereNotNull('rate')->count() > 0,
                'breakdown' => [
                    'base_pricing' => $canViewPriceAudit ? (array) ($pricingSnapshot['base_pricing']['breakdown'] ?? []) : [],
                    'addons' => $canViewPriceAudit ? $addons : $this->withoutOriginalPriceFields($addons),
                    'subtotal' => (float) ($summary['subtotal'] ?? $booking->base_amount ?? 0),
                    'addons_total' => (float) ($summary['addons_total'] ?? $booking->addons_cost ?? 0),
                    'discount_total' => (float) ($discountSummary['total_discount_amount'] ?? $booking->discount_amount ?? 0),
                    'tax_amount' => (float) ($booking->tax_amount ?? 0),
                    'total' => (float) ($booking->total_estimated ?? 0),
                ],
                'detailed_breakdown' => $canViewPriceAudit ? $detailed : [],
                'discount_summary' => $discountSummary,
                'duration' => $duration,
                'calculation_params' => [
                    'vehicle_group_id' => $booking->vehicle_group_id,
                    'service_type' => $booking->service_type_id,
                    'from_date' => $booking->from_date,
                    'to_date' => $booking->to_date,
                    'pickup_location' => [
                        'latitude' => $booking->pickup_latitude,
                        'longitude' => $booking->pickup_longitude,
                    ],
                    'dropoff_location' => [
                        'latitude' => $booking->dropoff_latitude,
                        'longitude' => $booking->dropoff_longitude,
                    ],
                ],
                'variable_customizations' => $canViewPriceAudit
                    ? $variableCustomizations
                    : $this->withoutOriginalPriceFields($variableCustomizations),
            ],

            // State and status
            'state' => [
                'status' => $booking->status ?? 'pending',
                'workflow_step' => $booking->workflow_step ?? 'pending_approval',
                'override_reasons' => (array) ($booking->override_reasons ?? []),
                'concurrent_assignments' => (array) ($booking->concurrent_assignments ?? []),
                'approval_status' => $booking->approval_status ?? null,
                'requires_approval' => $booking->requiresApproval(),
            ],

            // Approval info
            'approval' => $booking->approvals->first() ? [
                'status' => $booking->approval_status ?? 'pending',
                'priority' => $booking->approval_priority ?? 'normal',
                'requested_by' => $booking->approvals->first()->requester?->name ?? null,
                'requested_at' => optional($booking->approvals->first()->created_at)->toISOString(),
                'reviewed_by' => $booking->approvals->first()->approver?->name ?? null,
                'reviewed_at' => optional($booking->approvals->first()->approved_at)->toISOString(),
                'justification' => $booking->approvals->first()->justification ?? null,
                'comments' => $booking->approvals->first()->comments ?? null,
            ] : null,

            // Meta info
            'meta' => [
                'booking_number' => $booking->booking_number ?? null,
                'created_at' => optional($booking->created_at)->toISOString(),
                'updated_at' => optional($booking->updated_at)->toISOString(),
                'base_currency' => $currency,
                'exchange_rate' => (float) ($summary['exchange_rate'] ?? 1),
            ],
        ];
    }

    /**
     * Track booking changes for analytics and approval requirements
     */
    public function trackBookingChanges(Booking $originalBooking, array $newData, string $userId): array
    {
        $changes = [
            'user_id' => $userId,
            'timestamp' => now(),
            'original_status' => $originalBooking->status,
            'changes' => [],
            'significant_changes' => [],
            'pricing_changed' => false,
            'vehicle_changed' => false,
            'driver_changed' => false,
            'dates_changed' => false,
            'approval_required' => false,
        ];

        // Check service details changes
        if (isset($newData['service_details'])) {
            $serviceDetails = $newData['service_details'];

            if (
                $originalBooking->from_date !== $serviceDetails['from_date'] ||
                $originalBooking->to_date !== $serviceDetails['to_date']
            ) {
                $changes['dates_changed'] = true;
                $changes['significant_changes'][] = 'booking_dates';
                $changes['changes']['dates'] = [
                    'from' => ['old' => $originalBooking->from_date, 'new' => $serviceDetails['from_date']],
                    'to' => ['old' => $originalBooking->to_date, 'new' => $serviceDetails['to_date']],
                ];
            }

            $newPickupAddress = $serviceDetails['pickup_location']['address'] ?? '';
            $oldPickupAddress = is_array($originalBooking->pickup_location)
                ? ($originalBooking->pickup_location['address'] ?? '')
                : (string) $originalBooking->pickup_location;

            if ($oldPickupAddress !== $newPickupAddress) {
                $changes['significant_changes'][] = 'pickup_location';
                $changes['changes']['pickup_location'] = [
                    'old' => $oldPickupAddress,
                    'new' => $newPickupAddress,
                ];
            }
        }

        // Check vehicle/driver changes
        if (isset($newData['vehicle_driver'])) {
            $vehicleDriver = $newData['vehicle_driver'];

            $newVehicleId = $vehicleDriver['vehicle_id'] ?? $vehicleDriver['vehicle_id'] ?? null;
            if ($originalBooking->vehicle_id !== $newVehicleId) {
                $changes['vehicle_changed'] = true;
                $changes['significant_changes'][] = 'vehicle_assignment';
                $changes['changes']['vehicle'] = [
                    'old' => $originalBooking->vehicle_id,
                    'new' => $newVehicleId,
                ];
            }

            if ($originalBooking->driver_id !== $vehicleDriver['driver_id']) {
                $changes['driver_changed'] = true;
                $changes['significant_changes'][] = 'driver_assignment';
                $changes['changes']['driver'] = [
                    'old' => $originalBooking->driver_id,
                    'new' => $vehicleDriver['driver_id'],
                ];
            }
        }

        // Determine if approval is required
        $changes['approval_required'] =
            $changes['pricing_changed'] ||
            $changes['vehicle_changed'] ||
            $changes['driver_changed'] ||
            count($changes['significant_changes']) > 2;

        return $changes;
    }

    /**
     * Check if booking update requires re-approval
     */
    public function checkReApprovalRequired(array $changeAnalytics): bool
    {
        return $changeAnalytics['approval_required'] ||
            $changeAnalytics['pricing_changed'] ||
            count($changeAnalytics['significant_changes']) > 1;
    }

    /**
     * Create approval record for booking changes
     */
    public function createApprovalRecord(Booking $booking, array $changeAnalytics): void
    {
        BookingApproval::create([
            'id' => Str::uuid(),
            'booking_id' => $booking->id,
            'status' => 'pending',
            'priority' => $this->determineEditApprovalPriority($changeAnalytics),
            'override_reasons' => json_encode($changeAnalytics['significant_changes']),
            'requested_by' => Auth::id(),
            'requested_at' => now(),
            'change_summary' => json_encode($changeAnalytics['changes']),
            'approval_type' => 'modification',
            'conditions' => $this->approvalStepSnapshot(),
        ]);
    }

    /**
     * Track analytics events
     */
    public function trackAnalytics(string $event, array $data): void
    {

        // Here you could also send to analytics service, database table, etc.
        // For now, just logging for comprehensive tracking
    }

    /**
     * Get booking edit history
     */
    public function getBookingEditHistory(string $bookingId): array
    {
        $booking = Booking::findOrFail($bookingId);

        // Get approval records
        $approvals = BookingApproval::where('booking_id', $bookingId)
            ->with('requester', 'approver')
            ->orderBy('created_at', 'desc')
            ->get();

        // Get activity logs if using Spatie Activity Log
        $activities = [];
        if (class_exists('\Spatie\Activitylog\Models\Activity')) {
            $activities = Activity::where('subject_type', Booking::class)
                ->where('subject_id', $bookingId)
                ->with('causer')
                ->orderBy('created_at', 'desc')
                ->get();
        }

        $history = app(BookingObservabilityService::class)->trace($booking, null, null, 100);
        return [
            'booking_id' => $bookingId,
            'current_status' => $booking->status,
            'approvals' => $approvals,
            'activities' => $activities,
            'events' => $history['events'] ?? [],
            'coverage_start' => $history['coverage_start'] ?? null,
            'last_modified' => [
                'by' => $booking->updated_user_id ?? $booking->created_user_id,
                'at' => $booking->updated_at,
            ],
        ];
    }

    /**
     * Clone booking for creating similar booking
     */
    public function cloneBooking(string $bookingId, string $userId): Booking
    {
        $originalBooking = Booking::with(['bookingAddons'])->findOrFail($bookingId);

        $clonedData = $originalBooking->toArray();

        // Remove unique fields and set as draft
        unset($clonedData['id'], $clonedData['booking_number'], $clonedData['confirmation_number']);
        $clonedData['status'] = 'draft';
        $clonedData['created_user_id'] = $userId;
        $clonedData['updated_user_id'] = $userId;
        $clonedData['created_at'] = now();
        $clonedData['booking_date'] = now();

        // Clear approval-related fields
        $clonedData['approval_status'] = null;
        $clonedData['approval_requested_at'] = null;
        $clonedData['approval_requested_by'] = null;
        $clonedData['approval_by'] = null;
        $clonedData['approval_at'] = null;
        $clonedData['approval_note'] = null;

        $clonedBooking = Booking::create($clonedData);

        // Clone addons
        foreach ($originalBooking->bookingAddons as $addon) {
            BookingAddon::create([
                'id' => Str::uuid(),
                'booking_id' => $clonedBooking->id,
                'addon_id' => $addon->addon_id,
                'quantity' => $addon->quantity,
                'price' => $addon->price,
                'total_price' => $addon->total_price,
            ]);
        }

        return $clonedBooking->fresh();
    }

    /**
     * Get booking analytics
     */
    public function getBookingAnalytics(Booking $booking): array
    {
        return [
            'booking_id' => (string) $booking->id,
            'created_at' => $booking->created_at,
            'status_history' => $this->getStatusHistory($booking),
            'edit_count' => $this->getEditCount($booking),
            'approval_cycle_time' => $this->getApprovalCycleTime($booking),
            'pricing_changes' => $this->getPricingChanges($booking),
            'vehicle_changes' => $this->getVehicleChanges($booking),
        ];
    }

    /**
     * Store change log for audit trail
     */
    private function storeChangeLog(Booking $booking, array $changeAnalytics): void
    {
        // Store in a dedicated change log table or use activity log
        Log::info('Booking Change Log', [
            'booking_id' => $booking->id,
            'changes' => $changeAnalytics,
            'user_id' => Auth::id(),
            'timestamp' => now(),
        ]);
    }

    /**
     * Determine approval priority based on changes for edits
     */
    private function determineEditApprovalPriority(array $changeAnalytics): string
    {
        if (
            isset($changeAnalytics['significant_changes']) &&
            is_array($changeAnalytics['significant_changes']) &&
            count($changeAnalytics['significant_changes']) > 0
        ) {
            return 'high';
        }

        return 'normal';
    }

    /**
     * Get booking status history
     */
    private function getStatusHistory(Booking $booking): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, BookingHistoryEvent> $historyEvents */
        $historyEvents = BookingHistoryEvent::query()->where('booking_id', $booking->id)
            ->whereIn('event_type', ['booking_created', 'booking_status_changed'])
            ->orderBy('occurred_at')->orderBy('id')->get();
        $changes = $historyEvents->map(fn (BookingHistoryEvent $event) => [
                'reason' => $event->reason,
                'changed_by' => $event->actor_display_snapshot,
                'changed_at' => $event->occurred_at?->toIso8601String(),
                'from' => data_get($event->changes, 'status.from'),
                'to' => data_get($event->changes, 'status.to'),
            ])->all();

        return [
            'current_status' => $booking->status,
            'status_changes' => $changes,
        ];
    }

    /**
     * Get edit count for booking
     */
    private function getEditCount(Booking $booking): int
    {
        return BookingHistoryEvent::query()->where('booking_id', $booking->id)
            ->where('entity_type', 'Booking')->count();
    }

    private function bookingUpdateChangedFieldLabels(Booking $original, array $originalItemAttributes, Booking $booking): array
    {
        $changed = [];
        $bookingFields = [
            'customer_id' => 'Customer',
            'passenger_count' => 'Passengers',
            'luggage_count' => 'Luggage',
            'special_requirements' => 'Special requirements',
            'status' => 'Booking status',
            'total_estimated' => 'Estimated fare',
            'total_actual' => 'Final fare',
            'payment_status' => 'Payment status',
            'payment_collection_status' => 'Collection status',
            'payment_method' => 'Payment method',
            'corporate_department_id' => 'Corporate details',
            'corporate_division_id' => 'Corporate details',
            'cost_center' => 'Corporate details',
            'project_code' => 'Corporate details',
        ];
        $originalAttributes = $original->getAttributes();
        $currentAttributes = $booking->getAttributes();
        foreach ($bookingFields as $field => $label) {
            if (($originalAttributes[$field] ?? null) !== ($currentAttributes[$field] ?? null)) {
                $changed[] = $label;
            }
        }

        $itemFields = [
            'service_type_id' => 'Service type',
            'from_date' => 'Pickup date or time',
            'from_time' => 'Pickup date or time',
            'to_date' => 'Drop-off date or time',
            'to_time' => 'Drop-off date or time',
            'pickup_location' => 'Pickup location',
            'dropoff_location' => 'Drop-off location',
            'vehicle_id' => 'Vehicle',
            'driver_id' => 'Driver',
            'total_price' => 'Trip fare',
            'status' => 'Trip status',
        ];
        $currentItems = BookingItem::withTrashed()->where('booking_id', $booking->id)->get()->keyBy('id');
        foreach ($currentItems as $id => $item) {
            $before = $originalItemAttributes[$id] ?? null;
            $after = $item->getAttributes();
            if ($before === null) {
                $changed[] = 'Trip added';

                continue;
            }
            if (empty($before['deleted_at']) && !empty($after['deleted_at'])) {
                $changed[] = 'Trip removed';

                continue;
            }
            if (!empty($before['deleted_at']) && empty($after['deleted_at'])) {
                $changed[] = 'Trip restored';

                continue;
            }
            foreach ($itemFields as $field => $label) {
                if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                    $changed[] = $label;
                }
            }
        }

        return array_values(array_unique($changed));
    }

    /**
     * Get approval cycle time
     */
    private function getApprovalCycleTime(Booking $booking): ?int
    {
        if ($booking->approval_requested_at && $booking->approved_at) {
            return $booking->approval_requested_at->diffInMinutes($booking->approved_at);
        }

        return null;
    }

    /**
     * Get pricing changes history
     */
    private function getPricingChanges(Booking $booking): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, BookingActivity> $activities */
        $activities = BookingActivity::query()->where('booking_id', $booking->id)
            ->where('event_key', 'trip_price_changed')->orderBy('event_at')->get();
        return $activities->map(fn(BookingActivity $activity) => [
                'booking_item_id' => (string) $activity->booking_item_id,
                'previous_price' => data_get($activity->meta, 'previous_price'),
                'calculated_price' => data_get($activity->meta, 'calculated_price'),
                'final_price' => data_get($activity->meta, 'final_price'),
                'currency' => data_get($activity->meta, 'currency'),
                'reason' => $activity->detail,
                'changed_by' => data_get($activity->meta, 'changed_by_name'),
                'changed_at' => $activity->event_at?->toIso8601String(),
            ])->all();
    }

    /**
     * Get vehicle changes history
     */
    private function getVehicleChanges(Booking $booking): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, VehicleAssignment> $assignments */
        $assignments = VehicleAssignment::query()
            ->with(['vehicle:id,title,license_plate', 'assignedBy:id,name'])
            ->where('booking_id', $booking->id)
            ->orderBy('created_at')
            ->get();
        return $assignments->map(fn(VehicleAssignment $assignment) => [
                'id' => (string) $assignment->id,
                'type' => 'vehicle_assignment',
                'vehicle_id' => (string) $assignment->vehicle_id,
                'vehicle_name' => $assignment->vehicle?->title,
                'license_plate' => $assignment->vehicle?->license_plate,
                'status' => $assignment->status,
                'assigned_from' => $assignment->assigned_from?->toIso8601String(),
                'assigned_to' => $assignment->assigned_to?->toIso8601String(),
                'actual_end' => $assignment->actual_end?->toIso8601String(),
                'assigned_by' => $assignment->assignedBy?->full_name ?? $assignment->assignedBy?->name,
                'created_at' => $assignment->created_at?->toIso8601String(),
            ])
            ->all();
    }

    // ========================
    // BOOKING LIST MANAGEMENT
    // ========================

    /**
     * Get filtered bookings with pagination
     */
    public function getFilteredBookings(array $filters, bool $includeSummary = true): array
    {
        $bookingStatuses = $this->normalizeFilterValues(
            $filters['status'] ?? null,
            ['draft', 'inquiry', 'inquiry_qualified', 'quotation_requested', 'pending_approval', 'approved', 'confirmed', 'allocated', 'in_progress', 'completed', 'cancelled']
        );
        $itemStatuses = $this->normalizeFilterValues(
            $filters['item_status'] ?? null,
            ['pending', 'confirmed', 'cancelled', 'completed']
        );
        $assignmentStatuses = $this->normalizeFilterValues(
            $filters['assignment_status'] ?? null,
            ['active', 'pending_approval', 'approved', 'completed', 'cancelled']
        );
        $assignmentTypes = $this->normalizeFilterValues(
            $filters['assignment_type'] ?? null,
            ['primary', 'concurrent', 'override']
        );

        $query = BookingItem::query()
            ->whereHas('booking')
            ->with([
                'booking.customer' => fn($q) => $q->withTrashed(),
                'booking.customer.user' => fn($q) => $q->withTrashed()
                    ->select(['id', 'first_name', 'last_name', 'email', 'phone']),
                'booking.employeeUser' => fn($q) => $q->withTrashed()
                    ->select(['id', 'first_name', 'last_name', 'email', 'phone']),
                'booking.createdBy:id,first_name,last_name',
                'booking.legacyCreator:id,first_name,last_name',
                'booking.responsibleUser:id,first_name,last_name',
                'booking.bookingChannel:id,name',
                'booking.vehicleAssignments' => function ($q) {
                    $q->select([
                        'id', 'booking_id', 'vehicle_id', 'status', 'assignment_type',
                        'overlap_type', 'requires_approval', 'manually_confirmed',
                        'assigned_from', 'assigned_to', 'created_at',
                    ])
                        ->where('status', '!=', 'cancelled')
                        ->orderBy('created_at', 'desc');
                },
                'booking.driverAssignments' => function ($q) {
                    $columns = [
                        'id', 'booking_id', 'driver_id', 'status', 'assignment_type',
                        'overlap_type', 'requires_approval', 'manually_confirmed',
                        'assigned_from', 'assigned_to', 'trip_started_at',
                        'trip_completed_at', 'actual_end', 'created_at',
                    ];
                    if (self::bookingListDriverAssignmentItemColumnExists()) {
                        $columns[] = 'booking_item_id';
                    }
                    $q->select($columns)
                        ->where('status', '!=', 'cancelled')
                        ->orderBy('created_at', 'desc');
                },
                'booking.dispatch:id,booking_id,dispatch_status',
                'booking.qc:id,booking_id,qc_status',
                'booking.dispatches',
                'booking.qcs',
                'booking.lifecycleDriverAssignments' => function ($q) {
                    $columns = ['id', 'booking_id', 'driver_id', 'updated_at', 'trip_phase'];
                    if (self::bookingListDriverAssignmentItemColumnExists()) {
                        $columns[] = 'booking_item_id';
                    }
                    $q->select($columns);
                },
                'booking.bookingItems' => function ($q) {
                    $q->select([
                        'id',
                        'booking_id',
                        'service_type_id',
                        'vehicle_id',
                        'driver_id',
                        'pickup_location',
                        'pickup_latitude',
                        'pickup_longitude',
                        'dropoff_location',
                        'dropoff_latitude',
                        'dropoff_longitude',
                        'from_date',
                        'from_time',
                        'to_date',
                        'to_time',
                        'is_self_driven',
                        'created_at',
                    ])
                        ->orderBy('from_date')
                        ->orderBy('from_time')
                        ->orderBy('created_at');
                },
                'booking.bookingItems.serviceType',
                'booking.bookingItems.vehicle',
                'booking.bookingItems.driver.user',
                'serviceType:id,name',
                'vehicleClass:id,name',
                'vehicle',
                'vehicle.vehicleGroup:id,name',
                'driver',
                'driver.user:id,first_name,last_name,email,phone',
                'vehicleGroup:id,name',
                'booking.corporateAccount:id,name',
                'booking.corporateDepartment:id,name',
                'booking.corporateDivision:id,name',
                'booking.approvals' => fn ($q) => $q->where('approval_type', 'resource_swap')->where('status', BookingApproval::STATUS_PENDING),
            ]);

        $viewer = Auth::user();
        if ($viewer && app(BookingOwnership::class)->requiresScope($viewer)) {
            $query->whereHas('booking', fn ($bookingQuery) => app(BookingOwnership::class)->scope($bookingQuery, $viewer));
        }

        if (!empty($filters['corporate_id'])) {
            $query->whereHas('booking', function ($bookingQuery) use ($filters) {
                $bookingQuery->where('corporate_account_id', $filters['corporate_id']);
            });
        }

        if (($filters['dashboard_scope'] ?? null) === 'standard') {
            $query->whereHas('booking', function ($bookingQuery) {
                $bookingQuery->whereNull('corporate_account_id');
            });
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);

            $query->where(function ($itemQuery) use ($search) {
                $itemQuery->whereHas('booking', function ($bookingQuery) use ($search) {
                    $bookingQuery->whereLikeInsensitive('booking_number', $search)
                        ->orWhereLikeInsensitive('invoice_number', $search)
                        ->orWhereLikeInsensitive('confirmation_number', $search)
                        ->orWhereHas('customer.user', function ($userQuery) use ($search) {
                            $userQuery->whereLikeInsensitive('first_name', $search)
                                ->orWhereLikeInsensitive('last_name', $search)
                                ->orWhereLikeInsensitive('email', $search)
                                ->orWhereLikeInsensitive('phone', $search);
                        })
                        ->orWhereHas('corporateAccount', function ($corporateQuery) use ($search) {
                            $corporateQuery->whereLikeInsensitive('name', $search);
                        })
                        ->orWhereExists(function ($employeeUserQuery) use ($search) {
                            $employeeUserQuery->selectRaw('1')
                                ->from('users')
                                // Support both the legacy varchar and current UUID employee columns.
                                ->whereRaw('users.id::text = bookings.employee_id::text')
                                ->whereNull('users.deleted_at')
                                ->where(function ($identityQuery) use ($search) {
                                    $identityQuery->whereLikeInsensitive('users.first_name', $search)
                                        ->orWhereLikeInsensitive('users.last_name', $search)
                                        ->orWhereLikeInsensitive('users.email', $search)
                                        ->orWhereLikeInsensitive('users.phone', $search);
                                });
                        });
                })
                    ->orWhereHas('serviceType', function ($serviceTypeQuery) use ($search) {
                        $serviceTypeQuery->whereLikeInsensitive('name', $search);
                    })
                    ->orWhereHas('vehicle', function ($vehicleQuery) use ($search) {
                        $vehicleQuery->whereLikeInsensitive('title', $search)
                            ->orWhereLikeInsensitive('license_plate', $search)
                            ->orWhereLikeInsensitive('registration_no', $search);
                    })
                    ->orWhereHas('driver.user', function ($driverUserQuery) use ($search) {
                        $driverUserQuery->whereLikeInsensitive('first_name', $search)
                            ->orWhereLikeInsensitive('last_name', $search)
                            ->orWhereLikeInsensitive('email', $search)
                            ->orWhereLikeInsensitive('phone', $search);
                    });
            });
        }

        if (!empty($bookingStatuses)) {
            $query->whereHas('booking', function ($bookingQuery) use ($bookingStatuses) {
                $bookingQuery->whereIn('status', $bookingStatuses);
            });
        } elseif (!empty($filters['exclude_quotation_requested'])) {
            $query->whereHas('booking', fn ($bookingQuery) => $bookingQuery
                ->where('status', '!=', 'quotation_requested')
                ->where('status', '!=', 'draft'));
        } else {
            // Drafts are only visible when the user explicitly selects the Draft status.
            $query->whereHas('booking', fn ($bookingQuery) => $bookingQuery->where('status', '!=', 'draft'));
        }

        if (!empty($itemStatuses)) {
            $query->whereIn('booking_items.status', $itemStatuses);
        }

        if (!empty($filters['service_type'])) {
            $query->where('booking_items.service_type_id', $filters['service_type']);
        }

        if (!empty($filters['customer_id'])) {
            $query->whereHas('booking', function ($bookingQuery) use ($filters) {
                $bookingQuery->where('customer_id', $filters['customer_id']);
            });
        }

        $paymentStatuses = $this->normalizeFilterValues(
            $filters['payment_status'] ?? null,
            ['pending', 'partially_paid', 'paid', 'overdue', 'disputed', 'not_required']
        );
        if ($paymentStatuses !== []) {
            $query->whereHas('booking', function ($bookingQuery) use ($paymentStatuses) {
                $bookingQuery->whereIn('payment_status', $paymentStatuses)
                    ->orWhereIn('payment_collection_status', $paymentStatuses);
            });
        }

        if (!empty($filters['booking_source'])) {
            $bookingSource = strtolower((string) $filters['booking_source']);
            $publicSources = ['public', 'website', 'web', 'online', 'customer', 'customer_portal', 'guest'];
            $corporateSources = ['corporate', 'corporate_portal', 'employee_portal'];

            $query->whereHas('booking', function ($bookingQuery) use ($bookingSource, $publicSources, $corporateSources) {
                if ($bookingSource === 'corporate') {
                    $bookingQuery->where(function ($sourceQuery) use ($corporateSources) {
                        $sourceQuery->where('is_corporate_booking', true)
                            ->orWhereIn('booking_source', $corporateSources)
                            ->orWhereIn('created_from', $corporateSources);
                    });

                    return;
                }

                $bookingQuery->where(function ($sourceQuery) {
                    $sourceQuery->whereNull('is_corporate_booking')
                        ->orWhere('is_corporate_booking', false);
                });

                if ($bookingSource === 'public') {
                    $bookingQuery->where(function ($sourceQuery) use ($publicSources) {
                        $sourceQuery->whereIn('booking_source', $publicSources)
                            ->orWhereNotNull('workflow_data->cart_items')
                            ->orWhere(function ($fallbackQuery) use ($publicSources) {
                                $fallbackQuery->where(function ($missingSourceQuery) {
                                    $missingSourceQuery->whereNull('booking_source')
                                        ->orWhere('booking_source', '');
                                })->whereIn('created_from', $publicSources);
                            });
                    });

                    return;
                }

                $excludedSources = array_values(array_unique(array_merge($publicSources, $corporateSources)));
                $bookingQuery
                    ->whereNull('workflow_data->cart_items')
                    ->where(function ($sourceQuery) use ($excludedSources) {
                        $sourceQuery->where(function ($explicitSourceQuery) use ($excludedSources) {
                            $explicitSourceQuery->whereNotNull('booking_source')
                                ->where('booking_source', '<>', '')
                                ->whereNotIn('booking_source', $excludedSources);
                        })->orWhere(function ($fallbackQuery) use ($excludedSources) {
                            $fallbackQuery->where(function ($missingSourceQuery) {
                                $missingSourceQuery->whereNull('booking_source')
                                    ->orWhere('booking_source', '');
                            })->where(function ($createdFromQuery) use ($excludedSources) {
                                $createdFromQuery->whereNull('created_from')
                                    ->orWhereNotIn('created_from', $excludedSources);
                            });
                        });
                    });
            });
        }

        if (!empty($filters['vehicle_group_id'])) {
            $query->where('booking_items.vehicle_group_id', $filters['vehicle_group_id']);
        }

        if (!empty($filters['vehicle_id'])) {
            $query->where('booking_items.vehicle_id', $filters['vehicle_id']);
        }

        if (!empty($filters['driver_id'])) {
            $query->where('booking_items.driver_id', $filters['driver_id']);
        }

        if (!empty($filters['date_from'])) {
            // Avoid casting the indexed from_date timestamp to a date on PostgreSQL.
            $dateFrom = Carbon::parse($filters['date_from'])->toDateString();
            $query->where('booking_items.from_date', '>=', $dateFrom);
        }

        if (!empty($filters['date_to'])) {
            $dateTo = Carbon::parse($filters['date_to'])->startOfDay()->addDay()->toDateString();
            $query->where('booking_items.to_date', '<', $dateTo);
        }

        $requiresApproval = $this->parseBooleanFilter($filters['requires_approval'] ?? null);
        if (!is_null($requiresApproval)) {
            if ($requiresApproval) {
                $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->where('requires_approval', true);
                });
            } else {
                $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->where('requires_approval', false);
                });
            }
        }

        $hasOverrides = $this->parseBooleanFilter($filters['has_overrides'] ?? null);
        if (!is_null($hasOverrides)) {
            $query->whereHas('booking', function ($bookingQuery) use ($hasOverrides) {
                if ($hasOverrides) {
                    $bookingQuery->where(function ($overrideQuery) {
                        $overrideQuery->where('has_overrides', true)
                            ->orWhereNotNull('base_price_override')
                            ->orWhereNotNull('addon_overrides');
                    });
                } else {
                    $bookingQuery->where(function ($overrideQuery) {
                        $overrideQuery->where('has_overrides', false)
                            ->whereNull('base_price_override')
                            ->whereNull('addon_overrides');
                    });
                }
            });
        }

        if (!empty($filters['priority'])) {
            $query->whereHas('booking', function ($bookingQuery) use ($filters) {
                $bookingQuery->where('approval_priority', $filters['priority']);
            });
        }

        if (!empty($filters['assigned_to'])) {
            $query->whereHas('booking', function ($bookingQuery) use ($filters) {
                $bookingQuery->where('responsible_user_id', $filters['assigned_to']);
            });
        }

        if (!empty($filters['created_by'])) {
            $query->whereHas('booking', function ($bookingQuery) use ($filters) {
                $bookingQuery->where(function ($creatorQuery) use ($filters) {
                    $creatorQuery->where('created_by', $filters['created_by'])
                        ->orWhere('created_user_id', $filters['created_by']);
                });
            });
        }

        if (!empty($filters['item_type'])) {
            $query->where('booking_items.item_type', $filters['item_type']);
        }

        $isSelfDriven = $this->parseBooleanFilter($filters['is_self_driven'] ?? null);
        if (!is_null($isSelfDriven)) {
            $query->where('booking_items.is_self_driven', $isSelfDriven);
        }

        if (!empty($assignmentStatuses)) {
            $query->whereHas('booking', function ($bookingQuery) use ($assignmentStatuses) {
                $bookingQuery->where(function ($assignmentQuery) use ($assignmentStatuses) {
                    $assignmentQuery->whereHas('vehicleAssignments', function ($vehicleAssignmentQuery) use ($assignmentStatuses) {
                        $vehicleAssignmentQuery->whereIn('status', $assignmentStatuses);
                    })->orWhereHas('driverAssignments', function ($driverAssignmentQuery) use ($assignmentStatuses) {
                        $driverAssignmentQuery->whereIn('status', $assignmentStatuses);
                    });
                });
            });
        }

        if (!empty($assignmentTypes)) {
            $query->whereHas('booking', function ($bookingQuery) use ($assignmentTypes) {
                $bookingQuery->where(function ($assignmentQuery) use ($assignmentTypes) {
                    $assignmentQuery->whereHas('vehicleAssignments', function ($vehicleAssignmentQuery) use ($assignmentTypes) {
                        $vehicleAssignmentQuery->whereIn('assignment_type', $assignmentTypes);
                    })->orWhereHas('driverAssignments', function ($driverAssignmentQuery) use ($assignmentTypes) {
                        $driverAssignmentQuery->whereIn('assignment_type', $assignmentTypes);
                    });
                });
            });
        }

        $queueBaseQuery = clone $query;
        $this->applyOperationsQueueFilter(
            $query,
            $filters['queue'] ?? $filters['operations_queue'] ?? null
        );

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = strtolower($filters['sort_direction'] ?? $filters['sort_order'] ?? 'desc');
        if (!in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        switch ($sortBy) {
            case 'booking_date':
                $query->orderBy(
                    Booking::select('booking_date')
                        ->whereColumn('bookings.id', 'booking_items.booking_id')
                        ->limit(1),
                    $sortDirection
                );
                break;

            case 'from_date':
                if ($sortDirection === 'asc') {
                    $now = Carbon::now();
                    $query->orderByRaw(
                        'CASE WHEN booking_items.from_date > ? OR (booking_items.from_date = ? AND booking_items.from_time >= ?) THEN 0 ELSE 1 END',
                        [$now->toDateString(), $now->toDateString(), $now->format('H:i:s')]
                    );
                }
                $query->orderBy('booking_items.from_date', $sortDirection)
                    ->orderBy('booking_items.from_time', $sortDirection);
                break;

            case 'pickup_datetime':
                $query->orderBy('booking_items.from_date', $sortDirection)
                    ->orderBy('booking_items.from_time', $sortDirection)
                    ->orderBy('booking_items.id', $sortDirection);
                break;

            case 'to_date':
                $query->orderBy('booking_items.to_date', $sortDirection)
                    ->orderBy('booking_items.to_time', $sortDirection);
                break;

            case 'total_amount':
            case 'total_actual':
                $query->orderBy('booking_items.total_price', $sortDirection);
                break;

            case 'status':
                $query->orderBy('booking_items.status', $sortDirection);
                break;

            case 'booking_status':
                $query->orderBy(
                    Booking::select('status')
                        ->whereColumn('bookings.id', 'booking_items.booking_id')
                        ->limit(1),
                    $sortDirection
                );
                break;

            case 'priority':
                $query->orderBy(
                    Booking::select('approval_priority')
                        ->whereColumn('bookings.id', 'booking_items.booking_id')
                        ->limit(1),
                    $sortDirection
                );
                break;

            case 'created_at':
            default:
                $query->orderBy(
                    Booking::select('created_at')
                        ->whereColumn('bookings.id', 'booking_items.booking_id')
                        ->limit(1),
                    $sortDirection
                );
                break;
        }

        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $summaryQuery = clone $query;
        $paginated = $query->paginate($perPage);
        $lifecycleService = app(BookingLifecycleService::class);

        $listItems = collect($paginated->items())
            ->map(fn(BookingItem $bookingItem) => $this->mapBookingListItem(
                $bookingItem,
                !empty($filters['driver_id']),
                $lifecycleService
            ))
            ->values()
            ->all();

        return [
            'bookings' => $listItems,
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
            ],
            'filters_applied' => $filters,
            'summary' => $includeSummary
                ? $this->getBookingsSummary(
                    $summaryQuery,
                    $queueBaseQuery,
                    $this->parseBooleanFilter($filters['include_queue_counts'] ?? null) !== false
                )
                : [],
        ];
    }

    public function getOperationsNotes(string $bookingId, string $bookingItemId): array
    {
        $item = BookingItem::query()
            ->where('booking_id', $bookingId)
            ->findOrFail($bookingItemId);

        return [
            'notes' => $item->notes,
            'history' => $this->operationsNoteHistory($bookingId, $bookingItemId),
        ];
    }

    public function updateOperationsNotes(string $bookingId, string $bookingItemId, ?string $notes, ?User $user, ?string $changeReason = null): array
    {
        return app(\App\Services\BookingHistoryService::class)->withReasonContext($changeReason, fn () => DB::transaction(function () use ($bookingId, $bookingItemId, $notes, $user): array {
            $item = BookingItem::query()
                ->where('booking_id', $bookingId)
                ->whereKey($bookingItemId)
                ->lockForUpdate()
                ->firstOrFail();
            $previous = $item->notes;

            if ($previous !== $notes) {
                $item->update(['notes' => $notes]);

                activity()
                    ->performedOn($item->booking)
                    ->causedBy($user)
                    ->event('operations_note_updated')
                    ->withProperties([
                        'booking_item_id' => (string) $item->id,
                        'previous_note' => $previous,
                        'note' => $notes,
                    ])
                    ->log('Operations note updated');
            }

            return [
                'notes' => $item->notes,
                'history' => $this->operationsNoteHistory($bookingId, $bookingItemId),
            ];
        }));
    }

    private function operationsNoteHistory(string $bookingId, string $bookingItemId): array
    {
        if (!class_exists(Activity::class)) {
            return [];
        }

        return Activity::query()
            ->with('causer')
            ->where('subject_type', Booking::class)
            ->where('subject_id', $bookingId)
            ->where('event', 'operations_note_updated')
            ->where('properties->booking_item_id', $bookingItemId)
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn($activity) => [
                'id' => (string) $activity->id,
                'note' => $activity->properties['note'] ?? null,
                'user_name' => $activity->causer?->full_name ?? 'System',
                'created_at' => optional($activity->created_at)->toISOString(),
            ])
            ->all();
    }

    private function applyOperationsQueueFilter($query, ?string $queue, ?array $eligibleOwnerIds = null): void
    {
        if (empty($queue)) {
            return;
        }

        match ($queue) {
            'needs_responsible_owner', 'needs_responsible_owner_past_target' => $query->whereHas('booking', function ($bookingQuery) use ($queue, $eligibleOwnerIds) {
                    $eligibleOwners = $eligibleOwnerIds ?? app(BookingResponsibilityService::class)->eligibleEmployees()->pluck('id')->map(fn($id) => (string) $id)->all();
                    $bookingQuery->whereIn('status', array_merge(['inquiry', 'inquiry_qualified'], BookingLifecycleStatus::activeOperationalValues()))
                    ->where(fn($ownerQuery) => $ownerQuery->whereNull('bookings.responsible_user_id')->orWhereNotIn('bookings.responsible_user_id', $eligibleOwners));
                    if ($queue === 'needs_responsible_owner_past_target') {
                        $targetMinutes = app(SalesPolicySettingsService::class)->bookingAssignmentTargetMinutes();
                        $targetMinutes === null
                        ? $bookingQuery->whereRaw('1 = 0')
                        : $bookingQuery->where('bookings.created_at', '<=', now()->subMinutes($targetMinutes));
                    }
                }),
            'needs_approval' => $query
                ->whereIn('booking_items.status', ['pending', 'pending_approval'])
                ->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->where('status', 'pending_approval')
                        ->where('requires_approval', true)
                        ->whereIn('approval_status', ['pending', 'required'])
                        ->where(function ($corporateApprovalQuery) {
                            $corporateApprovalQuery->whereNull('corporate_approval_status')
                                ->orWhere('corporate_approval_status', '!=', 'pending');
                        })
                        ->whereHas('approvals', fn ($approvalQuery) => $approvalQuery
                            ->where('status', BookingApproval::STATUS_PENDING)
                            ->where(function ($typeQuery) {
                                $typeQuery->whereNull('approval_type')->orWhere('approval_type', '!=', 'resource_swap');
                            }));
                }),
            'needs_assignment' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->whereIn('status', ['approved', 'confirmed', 'allocated'])
                    ->whereDoesntHave('dispatches', function ($dispatchQuery) {
                        $dispatchQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id')
                        ->whereIn('dispatch_status', ['dispatched', 'in_progress', 'returned']);
                    });
                })->where(function ($assignmentQuery) {
                        $assignmentQuery->whereNull('booking_items.vehicle_id')
                        ->orWhere(function ($driverQuery) {
                            $driverQuery->where(function ($selfDrivenQuery) {
                                $selfDrivenQuery->whereNull('booking_items.is_self_driven')
                                ->orWhere('booking_items.is_self_driven', false);
                            })->whereNull('booking_items.driver_id');
                        });
                    }),
            'ready_to_dispatch' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->whereIn('status', ['approved', 'confirmed', 'allocated'])
                    ->where(function ($dispatchQuery) {
                        $dispatchQuery->whereDoesntHave('dispatches', function ($itemDispatchQuery) {
                            $itemDispatchQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id');
                        })->orWhereHas('dispatches', function ($dispatchStatusQuery) {
                            $dispatchStatusQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id')
                            ->whereIn('dispatch_status', ['not_dispatched', 'ready_for_dispatch']);
                        });
                    });
                })->whereNotNull('booking_items.vehicle_id')
                ->whereNotIn('booking_items.status', ['completed', 'cancelled', 'rejected'])
                ->where(function ($driverQuery) {
                        $driverQuery->where('booking_items.is_self_driven', true)
                        ->orWhereNotNull('booking_items.driver_id');
                    }),
            'pickup_today' => (function () use ($query) {
                    [$dayStart, $nextDay] = $this->businessLocalDayUtcRange();

                    $query->where('booking_items.from_date', '>=', $dayStart)
                    ->where('booking_items.from_date', '<', $nextDay)
                    ->whereNull('booking_items.completed_at')
                    ->whereNotIn('booking_items.status', ['completed', 'cancelled', 'rejected'])
                    ->whereHas('booking', function ($bookingQuery) {
                        $bookingQuery->whereIn('status', ['approved', 'confirmed', 'allocated', 'in_progress']);
                    })
                    ->whereDoesntHave('booking.dispatches', function ($dispatchQuery) {
                        $dispatchQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id')
                        ->whereIn('dispatch_status', ['dispatched', 'in_progress', 'returned']);
                    })
                    ->whereDoesntHave('booking.driverAssignments', function ($assignmentQuery) {
                        $assignmentQuery->whereColumn('driver_assignments.booking_item_id', 'booking_items.id')
                        ->where(function ($started) {
                            $started->whereNotNull('trip_started_at')
                            ->orWhereIn('trip_phase', ['in_progress', 'completed']);
                        });
                    });
                })(),
            'dropoff_today' => (function () use ($query) {
                    [$dayStart, $nextDay] = $this->businessLocalDayUtcRange();

                    $query->whereNull('booking_items.completed_at')
                    ->whereNotIn('booking_items.status', ['completed', 'cancelled', 'rejected'])
                    ->whereHas('booking', function ($bookingQuery) {
                        $bookingQuery->whereIn('status', ['approved', 'confirmed', 'allocated', 'in_progress']);
                    })
                    ->whereHas('booking.dispatches', function ($dispatchQuery) use ($dayStart, $nextDay) {
                        $dispatchQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id')
                        ->whereIn('dispatch_status', ['dispatched', 'in_progress'])
                        ->whereNull('actual_return_at')
                        ->whereNotNull('expected_return_at')
                        ->where('expected_return_at', '>=', $dayStart)
                        ->where('expected_return_at', '<', $nextDay);
                    });
                })(),
            'active' => $query
                ->whereNull('booking_items.completed_at')
                ->whereNotIn('booking_items.status', ['completed', 'cancelled', 'rejected'])
                ->whereRaw("(booking_items.to_date + COALESCE(booking_items.to_time, '23:59:59')::time) >= ?", [now()])
                ->whereHas('booking', function ($bookingQuery) {
                        $bookingQuery->where(function ($paymentQuery) {
                            $paymentQuery->where('payment_status', 'paid')
                            ->orWhereIn('payment_collection_status', ['driver_collected', 'online_paid', 'paid']);
                        })->whereHas('driverAssignments', function ($assignmentQuery) {
                            $assignmentQuery->whereColumn('driver_assignments.booking_item_id', 'booking_items.id')
                            ->where('status', 'active')
                            ->where('trip_phase', 'in_progress');
                        });
                    }),
            'return_due' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->whereHas('dispatches', function ($dispatchQuery) {
                        $dispatchQuery->whereColumn('booking_dispatches.booking_item_id', 'booking_items.id')
                        ->whereIn('dispatch_status', ['dispatched', 'in_progress'])
                        ->whereNull('actual_return_at')
                        ->whereNotNull('expected_return_at')
                        ->where('expected_return_at', '<=', now());
                    });
                }),
            'qc_pending' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->whereHas('qcs', function ($qcQuery) {
                        $qcQuery->whereColumn('booking_qcs.booking_item_id', 'booking_items.id')
                        ->whereIn('qc_status', ['pending', 'in_progress']);
                    });
                }),
            'repair_pending' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->whereHas('qcs', function ($qcQuery) {
                        $qcQuery->whereColumn('booking_qcs.booking_item_id', 'booking_items.id')
                        ->where(function ($repairQuery) {
                            $repairQuery->whereIn('qc_status', ['issues_found', 'repair_required'])
                            ->orWhere('repair_required', true);
                        });
                    });
                }),
            'ready_to_complete' => $query->whereNull('booking_items.completed_at')
                ->whereNotIn('booking_items.status', ['completed', 'cancelled'])
                ->whereHas('booking', function ($bookingQuery) {
                        $bookingQuery->whereNotIn('status', ['completed', 'cancelled'])
                        ->whereHas('qcs', function ($qcQuery) {
                            $qcQuery->whereColumn('booking_qcs.booking_item_id', 'booking_items.id')
                            ->where('qc_status', 'completed');
                        });
                    }),
            'payment_pending', 'payment_attention' => $query->whereHas('booking', function ($bookingQuery) use ($queue) {
                    $bookingQuery->whereNotIn('status', ['cancelled', 'completed'])
                    ->where(function ($paymentQuery) use ($queue) {
                        $paymentQuery->whereIn('payment_collection_status', ['pending', 'payment_pending', 'billable'])
                        ->orWhere(function ($fallbackPaymentQuery) {
                            $fallbackPaymentQuery->whereNull('payment_collection_status')
                            ->whereNotIn('payment_status', ['paid', 'refunded']);
                        })
                        ->orWhere('payment_status', 'pending');
                        if ($queue === 'payment_attention') {
                            $paymentQuery->orWhere('workflow_data->hotel_transfer->needs_attention', true);
                        }
                    });
                }),
            'payment_confirmation_pending' => $query->whereHas('booking', function ($bookingQuery) {
                    $bookingQuery->where('booking_origin', 'website')
                    ->where('payment_method', 'online')
                    ->whereIn('payment_type', ['full', 'advance'])
                    ->where('payment_status', 'pending')
                    ->whereIn('status', ['pending', 'payment_processing']);
                }),
            default => null,
        };
    }

    private function normalizeFilterValues($value, array $allowedValues = []): array
    {
        if (is_null($value) || $value === '') {
            return [];
        }

        $values = is_array($value)
            ? $value
            : array_map('trim', explode(',', (string) $value));

        $values = array_values(array_filter($values, fn($item) => !is_null($item) && $item !== ''));

        if (!empty($allowedValues)) {
            $values = array_values(array_filter(
                $values,
                fn($item) => in_array($item, $allowedValues, true)
            ));
        }

        return array_values(array_unique($values));
    }

    private function parseBooleanFilter($value): ?bool
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }

        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return null;
    }

    private function mapBookingListLocation($locationData, $latitude = null, $longitude = null): ?array
    {
        $normalized = [];
        if (is_array($locationData)) {
            $normalized = $locationData;
        } elseif (is_string($locationData)) {
            $trimmed = trim($locationData);
            if ($trimmed !== '') {
                $decoded = json_decode($trimmed, true);

                // Handle double-encoded JSON strings.
                if (is_string($decoded)) {
                    $decoded = json_decode($decoded, true);
                }

                if (is_array($decoded)) {
                    $normalized = $decoded;
                } else {
                    $normalized = ['address' => $trimmed];
                }
            }
        }

        if (isset($normalized['location']) && is_array($normalized['location'])) {
            $normalized = array_merge($normalized, $normalized['location']);
        }

        $address = trim((string) ($normalized['address'] ?? ''));
        if ($address === '') {
            $address = trim((string) ($normalized['formatted_address'] ?? ''));
        }
        if ($address === '') {
            $address = trim((string) ($normalized['name'] ?? ''));
        }
        if ($address === '') {
            $parts = array_filter([
                trim((string) ($normalized['city'] ?? '')),
                trim((string) ($normalized['area'] ?? '')),
                trim((string) ($normalized['country'] ?? '')),
            ]);
            $address = !empty($parts) ? implode(', ', $parts) : '';
        }

        $lat = $latitude
            ?? ($normalized['latitude'] ?? null)
            ?? ($normalized['lat'] ?? null);
        $lng = $longitude
            ?? ($normalized['longitude'] ?? null)
            ?? ($normalized['lng'] ?? null);

        if ($address === '' && is_null($lat) && is_null($lng)) {
            return null;
        }

        return [
            'address' => $address,
            'latitude' => $lat,
            'longitude' => $lng,
        ];
    }

    private function mapBookingListItem(
        BookingItem $item,
        bool $includeMobileTripDistance,
        BookingLifecycleService $lifecycleService
    ): array
    {
        $booking = $item->booking;
        $customer = $booking?->customer;
        $customerUser = $customer?->user;
        $creator = $booking?->createdBy ?: $booking?->legacyCreator;
        $employeeUser = $booking?->employeeUser ?: $booking?->employee?->user;
        $bookingSource = $this->resolveBookingListSource($booking);
        $corporateContact = $bookingSource === 'corporate'
            ? $this->extractCorporateContactFromWorkflowData($booking)
            : null;

        $itemVehicle = $item->vehicle;
        $itemDriver = $item->driver;
        $itemDriverUser = $itemDriver?->user;
        $itemServiceType = $item->serviceType;
        $itemVehicleGroup = $item->vehicleGroup ?: $itemVehicle?->vehicleGroup;

        $vehicleAssignments = collect($booking?->vehicleAssignments ?? []);
        $driverAssignments = collect($booking?->driverAssignments ?? []);

        $matchingVehicleAssignments = $item->vehicle_id
            ? $vehicleAssignments->where('vehicle_id', $item->vehicle_id)
            : $vehicleAssignments;
        $matchingDriverAssignments = $item->driver_id
            ? $driverAssignments->where('driver_id', $item->driver_id)
            : $driverAssignments;

        if ($matchingVehicleAssignments->isEmpty()) {
            $matchingVehicleAssignments = $vehicleAssignments;
        }
        if ($matchingDriverAssignments->isEmpty()) {
            $matchingDriverAssignments = $driverAssignments;
        }

        $vehicleAssignmentRows = $matchingVehicleAssignments
            ->take(1)
            ->map(function ($assignment) {
                return [
                    'id' => (string) $assignment->id,
                    'status' => $assignment->status,
                    'assignment_type' => $assignment->assignment_type,
                    'overlap_type' => $assignment->overlap_type,
                    'requires_approval' => (bool) ($assignment->requires_approval ?? false),
                    'manually_confirmed' => (bool) ($assignment->manually_confirmed ?? false),
                    'assigned_from' => $assignment->assigned_from,
                    'assigned_to' => $assignment->assigned_to,
                ];
            })
            ->values()
            ->toArray();

        $driverAssignmentRows = $matchingDriverAssignments
            ->take(1)
            ->map(function ($assignment) {
                return [
                    'id' => (string) $assignment->id,
                    'status' => $assignment->status,
                    'assignment_type' => $assignment->assignment_type,
                    'overlap_type' => $assignment->overlap_type,
                    'requires_approval' => (bool) ($assignment->requires_approval ?? false),
                    'manually_confirmed' => (bool) ($assignment->manually_confirmed ?? false),
                    'assigned_from' => $assignment->assigned_from,
                    'assigned_to' => $assignment->assigned_to,
                ];
            })
            ->values()
            ->toArray();

        $customerName = trim(($customerUser?->first_name ?? '') . ' ' . ($customerUser?->last_name ?? ''));
        if ($customerName === '') {
            $customerName = $customer?->name ?? 'Unknown Customer';
        }
        if ($bookingSource === 'corporate') {
            $corporateName = trim((string) ($booking?->corporateAccount?->name ?? '')) ?: 'Corporate account';
            $employeeName = trim(($employeeUser?->first_name ?? '') . ' ' . ($employeeUser?->last_name ?? ''));
            $customerName = $employeeName !== '' ? "{$employeeName} ({$corporateName})" : $corporateName;
        }

        $driverName = trim(($itemDriverUser?->first_name ?? '') . ' ' . ($itemDriverUser?->last_name ?? ''));
        if ($driverName === '') {
            $driverName = $itemDriver?->name ?? null;
        }

        $hasConflicts = collect($vehicleAssignmentRows)->contains(fn($assignment) => !empty($assignment['overlap_type']))
            || collect($driverAssignmentRows)->contains(fn($assignment) => !empty($assignment['overlap_type']));
        $dispatchStatusRaw = $booking?->dispatch?->dispatch_status;
        $dispatchStatus = $dispatchStatusRaw instanceof \BackedEnum
            ? $dispatchStatusRaw->value
            : (is_string($dispatchStatusRaw) ? $dispatchStatusRaw : null);
        $approvalTriggers = $booking ? $this->getApprovalTriggersForBooking($booking, $item) : [];
        $pendingSwap = $booking?->approvals?->first();
        if ($pendingSwap) $approvalTriggers[] = 'resource_swap';
        $approvalTriggerLabels = $this->formatApprovalTriggerLabels($approvalTriggers);
        $requiresApproval = (bool) ($pendingSwap || (
            $booking
            && $booking->status === 'pending_approval'
            && ($booking->requires_approval || in_array($booking->approval_status, ['pending', 'required'], true))
        ));
        if ($requiresApproval && empty($approvalTriggerLabels)) {
            $approvalTriggerLabels = ['Manager approval required'];
        }
        $lifecycleContract = $booking
            ? $lifecycleService->getLifecycleContract($booking, (string) $item->id)
            : null;

        $bookingItems = $booking?->bookingItems ?? collect();

        $itemCount = max(1, $bookingItems->count());
        $itemSequenceIndex = $bookingItems->search(
            fn($bookingItem) => (string) $bookingItem->id === (string) $item->id
        );
        $itemSequence = $itemSequenceIndex !== false ? ((int) $itemSequenceIndex + 1) : 1;
        $bookingNumber = $booking?->booking_number ?: (string) $item->booking_id;
        $itemCode = $item->item_code ?: sprintf('%s-I%02d', $bookingNumber, $itemSequence);

        $tripCount = max(
            1,
            $bookingItems
                ->map(function ($bookingItem) {
                    $pickup = is_array($bookingItem->pickup_location) ? $bookingItem->pickup_location : [];
                    $dropoff = is_array($bookingItem->dropoff_location) ? $bookingItem->dropoff_location : [];

                    return md5(json_encode([
                        'service_type_id' => (string) ($bookingItem->service_type_id ?? ''),
                        'from_date' => (string) ($bookingItem->from_date ?? ''),
                        'from_time' => (string) ($bookingItem->from_time ?? ''),
                        'to_date' => (string) ($bookingItem->to_date ?? ''),
                        'to_time' => (string) ($bookingItem->to_time ?? ''),
                        'pickup_address' => (string) ($pickup['address'] ?? ''),
                        'pickup_lat' => (string) ($bookingItem->pickup_latitude ?? ($pickup['latitude'] ?? '')),
                        'pickup_lng' => (string) ($bookingItem->pickup_longitude ?? ($pickup['longitude'] ?? '')),
                        'dropoff_address' => (string) ($dropoff['address'] ?? ''),
                        'dropoff_lat' => (string) ($bookingItem->dropoff_latitude ?? ($dropoff['latitude'] ?? '')),
                        'dropoff_lng' => (string) ($bookingItem->dropoff_longitude ?? ($dropoff['longitude'] ?? '')),
                    ]));
                })
                ->unique()
                ->count()
        );

        $firstTrip = $bookingItems->first();
        $lastTrip = $bookingItems
            ->sortBy(function ($bookingItem) {
                $toDateKey = (string) ($bookingItem->to_date ?? $bookingItem->from_date ?? '');
                $toTimeKey = (string) ($bookingItem->to_time ?? $bookingItem->from_time ?? '');
                $createdKey = optional($bookingItem->created_at)->timestamp ?? 0;

                return sprintf('%s|%s|%010d', $toDateKey, $toTimeKey, $createdKey);
            })
            ->last();

        $listStartPoint = $this->mapBookingListLocation(
            $firstTrip?->pickup_location ?? ($item->pickup_location ?? ($booking?->pickup_location ?? null)),
            $firstTrip?->pickup_latitude ?? ($item->pickup_latitude ?? ($booking?->pickup_latitude ?? null)),
            $firstTrip?->pickup_longitude ?? ($item->pickup_longitude ?? ($booking?->pickup_longitude ?? null)),
        );

        $listEndPoint = $this->mapBookingListLocation(
            $lastTrip?->dropoff_location ?? ($item->dropoff_location ?? ($booking?->dropoff_location ?? null)),
            $lastTrip?->dropoff_latitude ?? ($item->dropoff_latitude ?? ($booking?->dropoff_latitude ?? null)),
            $lastTrip?->dropoff_longitude ?? ($item->dropoff_longitude ?? ($booking?->dropoff_longitude ?? null)),
        );
        $listFromDate = $firstTrip?->from_date ?? $item->from_date ?? null;
        $listFromTime = $firstTrip?->from_time ?? $item->from_time ?? null;
        $listToDate = $lastTrip?->to_date ?? $lastTrip?->from_date ?? $item->to_date ?? null;
        $listToTime = $lastTrip?->to_time ?? $lastTrip?->from_time ?? $item->to_time ?? null;

        $mobileTripEvidence = null;
        if ($includeMobileTripDistance && $item->driver_id) {
            $distanceAssignment = $matchingDriverAssignments
                ->where('booking_item_id', (string) $item->id)
                ->where('driver_id', (string) $item->driver_id)
                ->first();
            if ($distanceAssignment?->trip_started_at) {
                $tripStartedAt = $distanceAssignment->trip_started_at->copy()->utc();
                $tripEndedAt = $distanceAssignment->trip_completed_at ?? $distanceAssignment->actual_end;
                $tripCompletedAt = $tripEndedAt?->copy()->utc() ?? Carbon::now('UTC');
                $evidenceCacheKey = 'booking-list-route-evidence:v1:'.sha1(implode('|', [
                    (string) $distanceAssignment->id,
                    $tripStartedAt->toIso8601String(),
                    $tripEndedAt?->toIso8601String() ?? 'active',
                ]));
                /** @var \Illuminate\Cache\Repository $fileCache */
                $fileCache = Cache::store('file');
                $mobileTripEvidence = $fileCache->flexible($evidenceCacheKey, [3, 10], fn () =>
                    app(\App\Services\Driver\RouteEvidenceService::class)->calculate(
                        $distanceAssignment->routePoints()
                            ->orderBy('recorded_at')
                            ->orderBy('id')
                            ->cursor(['id', 'latitude', 'longitude', 'accuracy', 'recorded_at']),
                        $tripStartedAt,
                        $tripCompletedAt
                    ),
                    ['seconds' => 30]
                );
            }
        }

        return [
            'id' => (string) $item->id,
            'booking_id' => (string) $item->booking_id,
            'booking_number' => $booking?->booking_number,
            'reference_number' => $booking?->confirmation_number ?? $booking?->invoice_number ?? $booking?->booking_number,
            'item_code' => $itemCode,
            'code' => $itemCode,
            'status' => $item->status ?? 'pending',
            'booking_status' => $booking?->status,
            'can_cancel' => $booking?->canBeCancelled() ?? false,
            'cancellation_block_reason' => $booking?->cancellationBlockReason(),
            'lifecycle_contract' => $lifecycleContract,
            'allowed_actions' => $lifecycleContract['allowed_actions'] ?? [],
            'blocking_reasons' => $lifecycleContract['blocking_reasons'] ?? [],
            'dispatch_status' => $dispatchStatus,
            'booking_source' => $bookingSource,
            'booking_origin' => $booking?->booking_origin,
            'created_user_id' => $booking?->created_user_id,
            'responsible_user' => $booking?->responsibleUser ? [
                'id' => (string) $booking->responsibleUser->id,
                'name' => trim($booking->responsibleUser->first_name . ' ' . $booking->responsibleUser->last_name),
            ] : null,
            'created_by' => $creator ? [
                'id' => (string) $creator->id,
                'name' => trim($creator->first_name . ' ' . $creator->last_name),
            ] : null,
            'booking_origin_label' => match ($booking?->booking_origin) {
                'corporate_portal' => 'Corporate portal',
                'customer_portal' => 'Customer portal',
                'website' => 'Website',
                'staff' => 'Staff',
                default => null,
            },
            'booking_channel' => $booking?->bookingChannel ? [
                'id' => (string) $booking->bookingChannel->id,
                'name' => $booking->bookingChannel->name,
            ] : null,
            'service_type' => $itemServiceType ? [
                'id' => (string) $itemServiceType->id,
                'name' => $itemServiceType->name,
                'has_tour_itinerary' => filled(data_get($item->metadata, 'tour_itinerary_id')),
            ] : null,
            'pricing_basis' => $item->pricing_basis ?? 'vehicle_group',
            'vehicle_class_id' => $item->vehicle_class_id ? (string) $item->vehicle_class_id : null,
            'vehicle_class_name' => $item->vehicleClass?->name,
            'customer' => [
                'id' => (string) ($bookingSource === 'corporate' && !$employeeUser ? '' : ($customer?->id ?? '')),
                'code' => $customer?->code,
                'name' => $customerName,
                'email' => $bookingSource === 'corporate' ? ($employeeUser?->email ?? $corporateContact['email'] ?? null) : $customerUser?->email,
                'phone' => $bookingSource === 'corporate' ? ($employeeUser?->phone ?? $corporateContact['phone'] ?? null) : $customerUser?->phone,
                'user' => [
                    'first_name' => $bookingSource === 'corporate' ? null : $customerUser?->first_name,
                    'last_name' => $bookingSource === 'corporate' ? null : $customerUser?->last_name,
                    'email' => $bookingSource === 'corporate' ? ($employeeUser?->email ?? $corporateContact['email'] ?? null) : $customerUser?->email,
                    'phone' => $bookingSource === 'corporate' ? ($employeeUser?->phone ?? $corporateContact['phone'] ?? null) : $customerUser?->phone,
                ],
            ],
            'corporate' => $bookingSource === 'corporate' ? [
                'id' => (string) $booking->corporate_account_id,
                'name' => $booking->corporateAccount?->name ?? null,
                'department' => $booking->corporateDepartment?->name ?? null,
                'division' => $booking->corporateDivision?->name ?? null,
            ] : null,
            'employee' => $bookingSource === 'corporate' && $employeeUser ? [
                'id' => (string) $employeeUser->id,
                'employee_code' => null,
                'name' => trim(($employeeUser?->first_name ?? '') . ' ' . ($employeeUser?->last_name ?? '')) ?: null,
                'email' => $employeeUser?->email,
                'phone' => $employeeUser?->phone,
            ] : null,
            'corporate_contact' => $corporateContact,
            'vehicle' => $itemVehicle ? [
                'id' => (string) $itemVehicle->id,
                'name' => $itemVehicle->name ?? $itemVehicle->title,
                'title' => $itemVehicle->title ?? $itemVehicle->name,
                'registration_number' => $itemVehicle->registration_number ?? $itemVehicle->license_plate,
                'license_plate' => $itemVehicle->license_plate,
                'availability_status' => $itemVehicle->availability_status,
                'vehicle_group' => $itemVehicleGroup ? [
                    'id' => (string) $itemVehicleGroup->id,
                    'name' => $itemVehicleGroup->name,
                ] : null,
            ] : null,
            'vehicle_group' => $itemVehicleGroup ? [
                'id' => (string) $itemVehicleGroup->id,
                'name' => $itemVehicleGroup->name,
            ] : null,
            'driver' => $itemDriver ? [
                'id' => (string) $itemDriver->id,
                'code' => $itemDriver->code,
                'name' => $driverName,
                'license_number' => $itemDriver->license_number ?? $itemDriver->license_no,
                'user' => [
                    'first_name' => $itemDriverUser?->first_name,
                    'last_name' => $itemDriverUser?->last_name,
                    'email' => $itemDriverUser?->email,
                    'phone' => $itemDriverUser?->phone,
                ],
            ] : null,
            'vehicle_assignments' => $vehicleAssignmentRows,
            'driver_assignments' => $driverAssignmentRows,
            'mobile_trip_km' => $mobileTripEvidence['recorded_distance_km'] ?? null,
            'mobile_trip_gap_count' => $mobileTripEvidence['gap_count'] ?? null,
            'mobile_trip_gap_duration_seconds' => $mobileTripEvidence['gap_duration_seconds'] ?? null,
            'notes' => $item->notes,
            'pickup_location' => $this->mapBookingListLocation(
                $item->pickup_location ?? ($booking?->pickup_location ?? null),
                $item->pickup_latitude ?? ($booking?->pickup_latitude ?? null),
                $item->pickup_longitude ?? ($booking?->pickup_longitude ?? null),
            ),
            'dropoff_location' => $this->mapBookingListLocation(
                $item->dropoff_location ?? ($booking?->dropoff_location ?? null),
                $item->dropoff_latitude ?? ($booking?->dropoff_latitude ?? null),
                $item->dropoff_longitude ?? ($booking?->dropoff_longitude ?? null),
            ),
            'list_start_point' => $listStartPoint,
            'list_end_point' => $listEndPoint,
            'list_from_date' => $listFromDate,
            'list_to_date' => $listToDate,
            'list_from_time' => $listFromTime,
            'list_to_time' => $listToTime,
            'trip_count' => $tripCount,
            'item_count' => $itemCount,
            'item_sequence' => $itemSequence,
            'is_multi_trip' => $tripCount > 1,
            'from_date' => $item->from_date,
            'to_date' => $item->to_date,
            'from_time' => $item->from_time,
            'to_time' => $item->to_time,
            'total_amount' => (float) ($item->total_price ?? 0),
            'booking_total_amount' => (float) ($booking?->total_actual ?? $booking?->total_estimated ?? 0),
            'currency' => $item->currency ?? $this->currencyService->getBookingBaseCurrency(),
            'exchange_rate' => $item->exchange_rate !== null ? (float) $item->exchange_rate : null,
            'payment_status' => $booking?->payment_status,
            'payment_collection_status' => $booking?->payment_collection_status,
            'payment_method' => $booking?->payment_method,
            'payment_collected_amount' => $booking?->payment_collected_amount !== null
                ? (float) $booking->payment_collected_amount
                : null,
            'discount_amount' => $booking?->discount_amount !== null
                ? (float) $booking->discount_amount
                : 0.0,
            'created_at' => $item->created_at ?? $booking?->created_at,
            'updated_at' => $booking?->updated_at,
            'requires_approval' => $requiresApproval,
            'booking_requires_approval' => $requiresApproval,
            'approval_triggers' => $approvalTriggers,
            'approval_trigger_labels' => $approvalTriggerLabels,
            'priority' => $booking?->approval_priority ?? 'normal',
            'item_type' => $item->item_type,
            'is_self_driven' => (bool) ($item->is_self_driven ?? false),
            'has_conflicts' => $hasConflicts,
        ];
    }

    private function resolveBookingListSource(?Booking $booking): string
    {
        if (!$booking) {
            return 'internal';
        }

        if ((bool) ($booking->is_corporate_booking ?? false) || filled($booking->corporate_account_id)) {
            return 'corporate';
        }

        if (is_array($booking->workflow_data) && array_key_exists('cart_items', $booking->workflow_data)) {
            return 'public';
        }

        $source = strtolower(trim((string) ($booking->booking_source ?: $booking->created_from ?: '')));

        return match ($source) {
            'public', 'website', 'web', 'online', 'customer', 'customer_portal', 'guest' => 'public',
            'corporate', 'corporate_portal', 'employee_portal' => 'corporate',
            default => 'internal',
        };
    }

    /**
     * Get booking details for display
     */
    // app/Services/BookingFlowService.php

    public function getBookingDetails(string $bookingId): array
    {
        $booking = Booking::with([
            'customer.user',
            'vehicle.vehicleGroup',
            'driver',
            'serviceType',
            'vehicleGroup',
            'bookingAddons.addon',
            'approvals.approver',
            'approvals.requester',
            'approvals.manager',
            // NEW: Load booking items with all relationships
            'bookingItems.vehicleGroup',
            'bookingItems.serviceType',
            'bookingItems.vehicle',
            'bookingItems.driver',
            'bookingItems.approvedBy',
            'bookingItems.dispatch',
            'bookingItems.qc.inspector',
            // NEW: Load dispatch and QC records
            'dispatch.vehicle',
            'dispatch.driver',
            'qc.inspector',
            // Load assignment history
            'vehicleAssignments',
            'driverAssignments',
            // Corporate relationships
            'corporateAccount:id,name',
            'corporateDepartment:id,name',
            'corporateDivision:id,name',
            'employee.user:id,first_name,last_name',
        ])->findOrFail($bookingId);

        // ---- helpers / safe getters
        $pricingSnapshot = (array) ($booking->pricing_snapshot ?? []);
        $summary = (array) ($pricingSnapshot['summary'] ?? []);
        $addonsPricing = (array) ($pricingSnapshot['addons_pricing'] ?? []);
        $discountSummary = (array) ($pricingSnapshot['discount_summary'] ?? []);
        $detailed = (array) ($pricingSnapshot['detailed_breakdown'] ?? []);
        $duration = (array) ($pricingSnapshot['duration'] ?? []);
        $customizations = (array) ($pricingSnapshot['applied_customizations'] ?? []);
        $finalBreakdown = (array) ($pricingSnapshot['final_breakdown'] ?? []);

        // fallback currency
        $currency = $summary['currency'] ?? $this->currencyService->getBookingBaseCurrency();

        // -------- BEFORE/AFTER (Base, Addons, Totals)
        $beforeBase = (float) ($summary['subtotal_without_customizations']
            ?? ($pricingSnapshot['base_pricing']['total_amount_without_customizations'] ?? 0));
        $afterBase = (float) ($summary['subtotal']
            ?? ($pricingSnapshot['base_pricing']['total_amount'] ?? 0));

        $beforeAdd = (float) ($addonsPricing['addons_total_without_customizations'] ?? 0);
        $afterAdd = (float) ($addonsPricing['addons_total'] ?? ($summary['addons_total'] ?? 0));

        $beforeTot = (float) ($summary['total_without_customizations']
            ?? ($detailed['price_before_customizations']['subtotal'] ?? ($beforeBase + $beforeAdd)));
        $afterTot = (float) ($summary['total']
            ?? ($detailed['price_after_customizations']['subtotal'] ?? ($afterBase + $afterAdd)));

        $discountAmt = (float) ($discountSummary['total_discount_amount'] ?? 0);
        $finalAmt = (float) ($finalBreakdown['final_amount'] ?? max(0, $afterTot - $discountAmt));

        $pct = function (float $before, float $after): ?float {
            if ($before == 0.0) {
                return null;
            }

            return round((($after - $before) / $before) * 100, 2);
        };

        $customizationSummary = [
            'base' => [
                'before' => $beforeBase,
                'after' => $afterBase,
                'delta' => $afterBase - $beforeBase,
                'delta_percent' => $pct($beforeBase, $afterBase),
            ],
            'addons' => [
                'before' => $beforeAdd,
                'after' => $afterAdd,
                'delta' => $afterAdd - $beforeAdd,
                'delta_percent' => $pct($beforeAdd, $afterAdd),
            ],
            'totals' => [
                'before' => $beforeTot,
                'after' => $afterTot,
                'delta' => $afterTot - $beforeTot,
                'delta_percent' => $pct($beforeTot, $afterTot),
            ],
            'discounts' => [
                'total_discount_amount' => $discountAmt,
                'discount_count' => (int) ($discountSummary['discount_count'] ?? 0),
                'breakdown' => (array) ($discountSummary['breakdown'] ?? []),
            ],
            'final' => [
                'final_amount' => $finalAmt,
                'requires_approval' => (bool) ($booking->requires_approval ?? false),
            ],
            'signals' => [
                'base_overrides' => (bool) ($detailed['customizations_applied']['base_overrides'] ?? ($afterBase !== $beforeBase)),
                'addon_overrides' => (bool) ($detailed['customizations_applied']['addon_overrides'] ?? ($afterAdd !== $beforeAdd)),
                'discount_applied' => (bool) ($discountAmt > 0),
            ],
        ];

        // normalize addons (prefer snapshot → fallback to relation)
        $addons = [];
        if (!empty($addonsPricing['addons'])) {
            foreach ($addonsPricing['addons'] as $a) {
                $addons[] = [
                    'id' => $a['id'] ?? null,
                    'name' => $a['name'] ?? 'Addon',
                    'unit_price' => (float) ($a['unit_price'] ?? 0),
                    'quantity' => (int) ($a['quantity'] ?? 1),
                    'billing_type' => $a['billing_type'] ?? null,
                    'multiplier' => $a['multiplier'] ?? null,
                    'duration_info' => $a['duration_info'] ?? null,
                    'total_price' => (float) ($a['total_price'] ?? 0),
                    'is_custom_price' => (bool) ($a['is_custom_price'] ?? false),
                    'original_price' => isset($a['original_price']) ? (float) $a['original_price'] : null,
                    'calculation_detail' => $a['calculation_detail'] ?? null,
                ];
            }
        } else {
            $addons = $booking->bookingAddons->map(function ($ba) {
                $orig = (float) ($ba->addon->amount ?? 0);
                $rate = (float) ($ba->rate ?? $orig);

                return [
                    'id' => $ba->addon_id,
                    'name' => $ba->addon->name ?? 'Addon',
                    'unit_price' => $rate,
                    'quantity' => (int) ($ba->qty ?? 1),
                    'billing_type' => $ba->billing_type ?? null,
                    'multiplier' => null,
                    'duration_info' => null,
                    'total_price' => (float) ($ba->amount ?? ($rate * max(1, (int) $ba->qty))),
                    'is_custom_price' => $ba->rate && $rate !== $orig,
                    'original_price' => $rate !== $orig ? $orig : null,
                    'calculation_detail' => null,
                ];
            })->values()->toArray();
        }

        // discounts (DB column) + snapshot summary merged for the UI
        $dbDiscounts = (array) ($booking->discounts ?? []);
        $snapshotDiscounts = (array) ($discountSummary['breakdown'] ?? []);
        $discountsMerged = array_values(array_filter(array_merge(
            array_map(function ($d) {
                return [
                    'name' => $d['name'] ?? 'Discount',
                    'type' => $d['type'] ?? 'manual',
                    'method' => $d['method'] ?? null,
                    'value' => isset($d['value']) ? (float) $d['value'] : null,
                    'amount' => isset($d['amount']) ? (float) $d['amount'] : null,
                    'reason' => $d['reason'] ?? ($d['description'] ?? null),
                    'applied_by' => $d['applied_by'] ?? null,
                    'applied_at' => $d['applied_at'] ?? null,
                ];
            }, $dbDiscounts),
            array_map(function ($d) {
                return [
                    'name' => $d['name'] ?? 'Discount',
                    'type' => $d['type'] ?? 'manual',
                    'method' => $d['method'] ?? null,
                    'value' => isset($d['value']) ? (float) $d['value'] : null,
                    'amount' => isset($d['amount']) ? (float) $d['amount'] : null,
                    'reason' => $d['description'] ?? null,
                    'applied_by' => null,
                    'applied_at' => null,
                ];
            }, $snapshotDiscounts)
        ), fn($x) => $x !== null));

        // approval
        $firstApproval = $booking->approvals->first();
        $approval = $firstApproval ? [
            'status' => $booking->approval_status ?? 'pending',
            'priority' => $booking->approval_priority ?? 'normal',
            'requested_by' => $firstApproval->created_by_name ?? ($booking->approval_requested_by ?? 'N/A'),
            'requested_at' => optional($firstApproval->created_at)->toISOString() ?? optional($booking->approval_requested_at)->toISOString(),
            'reviewed_by' => $firstApproval->approved_by_name ?? null,
            'reviewed_at' => optional($firstApproval->approved_at)->toISOString(),
            'notes' => $firstApproval->notes ?? null,
            'justification' => $firstApproval->justification ?? ($booking->approval_justification ?? null),
            'requires_approval' => $booking->requiresApproval(),
            'approval_reason' => $booking->approval_reason ?? null,
        ] : (($booking->requires_approval ?? false) ? [
                'status' => $booking->approval_status ?? 'pending',
                'priority' => $booking->approval_priority ?? 'normal',
                'requested_by' => (string) ($booking->approval_requested_by ?? ''),
                'requested_at' => optional($booking->approval_requested_at)->toISOString(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'notes' => null,
                'justification' => $booking->approval_justification ?? null,
                'requires_approval' => true,
                'approval_reason' => $booking->approval_reason ?? null,
            ] : null);

        // activity log (Spatie\Activitylog) if available
        $activityLog = [];
        if (class_exists(Activity::class)) {
            $Activity = Activity::class;
            $activityLog = $Activity::query()
                ->where('subject_type', Booking::class)
                ->where('subject_id', $booking->id)
                ->orderByDesc('created_at')
                ->take(100)
                ->get()
                ->map(function ($a) {
                    return [
                        'id' => (string) $a->id,
                        'action' => (string) $a->event,
                        'description' => (string) ($a->description ?? ''),
                        'user_name' => optional($a->causer)->name ?? 'System',
                        'created_at' => optional($a->created_at)->toISOString(),
                        'metadata' => $a->properties ?? [],
                    ];
                })->toArray();
        }

        // edit history (example via activity log “updated”)
        $editHistory = array_values(array_filter(array_map(function ($item) {
            if (($item['action'] ?? '') !== 'updated') {
                return null;
            }

            return [
                'id' => $item['id'],
                'changes' => $item['metadata']['attributes'] ?? [],
                'reason' => $item['metadata']['reason'] ?? null,
                'edited_by' => $item['user_name'] ?? 'System',
                'edited_at' => $item['created_at'] ?? null,
            ];
        }, $activityLog)));

        // files/attachments (stub)
        $files = [];

        // pricing block
        $pricing = [
            'base_amount' => (float) ($summary['subtotal'] ?? $booking->base_amount ?? 0),
            'addons_cost' => (float) ($summary['addons_total'] ?? $booking->addons_cost ?? 0),
            'discount_amount' => (float) ($discountSummary['total_discount_amount'] ?? $booking->discount_amount ?? 0),
            'tax_amount' => (float) ($booking->tax_amount ?? 0),
            'total_amount' => (float) ($finalAmt ?: ($summary['total'] ?? $booking->total_estimated ?? 0)),
            'currency' => $currency,
            'exchange_rate' => (float) ($summary['exchange_rate'] ?? 1),
            'is_pricing_locked' => (bool) ($booking->has_overrides ?? false),
            'base_price_override' => isset($booking->base_price_override) ? (float) $booking->base_price_override : null,
            'base_price_override_reason' => $booking->base_price_override_reason ?? null,
            'breakdown' => [
                'base_pricing' => (array) ($pricingSnapshot['base_pricing']['breakdown'] ?? []),
                'extra_pricing' => [],
            ],
            'detailed_breakdown' => $detailed,
            'discount_summary' => $discountSummary,
            'duration' => $duration,
            'addons_totals' => [
                'with_custom' => (float) ($addonsPricing['addons_total'] ?? 0),
                'without_custom' => (float) ($addonsPricing['addons_total_without_customizations'] ?? 0),
            ],
            // 👇 NEW: easy-for-approver summary (base + addons + totals + discount + final)
            'customization_summary' => $customizationSummary,
        ];

        // service details
        $serviceDetails = [
            'service_type' => $booking->serviceType?->name ?? 'Unknown Service',
            'from_date' => $booking->from_date ? Carbon::parse($booking->from_date)->format('Y-m-d') : null,
            'to_date' => $booking->to_date ? Carbon::parse($booking->to_date)->format('Y-m-d') : null,
            'from_time' => property_exists($booking, 'from_time') ? (string) $booking->from_time : null,
            'to_time' => property_exists($booking, 'to_time') ? (string) $booking->to_time : null,
            'pickup_location' => [
                'address' => $booking->pickup_location['address'] ?? '',
                'location_id' => $booking->pickup_location['location_id'] ?? null,
                'latitude' => $booking->pickup_location['latitude'] ?? null,
                'longitude' => $booking->pickup_location['longitude'] ?? null,
                'place_id' => $booking->pickup_location['place_id'] ?? null,
            ],
            'dropoff_location' => $booking->dropoff_location ? [
                'address' => $booking->dropoff_location['address'] ?? '',
                'location_id' => $booking->dropoff_location['location_id'] ?? null,
                'latitude' => $booking->dropoff_location['latitude'] ?? null,
                'longitude' => $booking->dropoff_location['longitude'] ?? null,
                'place_id' => $booking->dropoff_location['place_id'] ?? null,
            ] : null,
        ];

        // vehicle / driver info
        $vehicleDriver = [
            'vehicle_group_name' => $booking->vehicleGroup?->name ?? 'Unknown Group',
            'vehicle_name' => $booking->vehicle?->name ?? null,
            'vehicle_plate' => $booking->vehicle?->plate_number ?? null,
            'driver_name' => $booking->driver ? ($booking->driver->first_name . ' ' . $booking->driver->last_name) : null,
            'driver_license' => $booking->driver?->license_number ?? null,
            'is_self_driven' => (bool) ($booking->is_self_driven ?? false),
        ];

        // customer
        $checkoutContact = is_array(data_get($booking->workflow_data, 'checkout_contact'))
            ? data_get($booking->workflow_data, 'checkout_contact')
            : [];
        $customer = [
            'id' => (string) $booking->customer_id,
            'name' => trim(($booking->customer?->user?->first_name ?? $checkoutContact['first_name'] ?? '') . ' ' . ($booking->customer?->user?->last_name ?? $checkoutContact['last_name'] ?? '')) ?: ($booking->customer?->user?->name ?? 'Customer'),
            'email' => $checkoutContact['email'] ?? $booking->customer?->user?->email ?? '',
            'phone' => $checkoutContact['phone'] ?? $booking->customer?->user?->phone ?? '',
            'code' => $booking->customer?->code ?? null,
        ];

        $overrideReasons = array_values((array) ($booking->override_reasons ?? []));
        $reviewNotes = (array) ($booking->review_notes ?? []);

        // NEW: Transform booking items for multi-vehicle bookings
        $bookingItems = $booking->bookingItems->map(function (BookingItem $item) use ($booking) {
            return [
                'id' => (string) $item->id,
                'booking_id' => (string) $item->booking_id,
                'vehicle_group_id' => (string) $item->vehicle_group_id,
                'vehicle_group' => $item->vehicleGroup ? [
                    'id' => (string) $item->vehicleGroup->id,
                    'name' => $item->vehicleGroup->name,
                    'category' => $item->vehicleGroup->category ?? null,
                ] : null,
                'service_type_id' => (string) $item->service_type_id,
                'service_type' => $item->serviceType ? [
                    'id' => (string) $item->serviceType->id,
                    'name' => $item->serviceType->name,
                ] : null,
                'vehicle_id' => $item->vehicle_id ? (string) $item->vehicle_id : null,
                'vehicle' => $item->vehicle ? [
                    'id' => (string) $item->vehicle->id,
                    'name' => $item->vehicle->name ?? $item->vehicle->title,
                    'license_plate' => $item->vehicle->plate_number ?? $item->vehicle->license_plate,
                ] : null,
                'driver_id' => $item->driver_id ? (string) $item->driver_id : null,
                'driver' => $item->driver ? [
                    'id' => (string) $item->driver->id,
                    'name' => trim(($item->driver->first_name ?? '') . ' ' . ($item->driver->last_name ?? '')),
                    'license_number' => $item->driver->license_number ?? null,
                ] : null,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'total_price' => (float) $item->total_price,
                'pricing_breakdown' => $item->pricing_breakdown ?? null,
                'addons' => $item->addons ?? [],
                'customizations' => $item->customizations ?? [],
                'discounts' => $item->discounts ?? [],
                'from_date' => $item->from_date ? Carbon::parse($item->from_date)->format('Y-m-d') : null,
                'from_time' => (string) ($item->from_time ?? ''),
                'to_date' => $item->to_date ? Carbon::parse($item->to_date)->format('Y-m-d') : null,
                'to_time' => (string) ($item->to_time ?? ''),
                'pickup_location' => $item->pickup_location ?? null,
                'dropoff_location' => $item->dropoff_location ?? null,
                'pickup_latitude' => $item->pickup_latitude,
                'pickup_longitude' => $item->pickup_longitude,
                'pickup_landmark' => $item->pickup_landmark,
                'dropoff_latitude' => $item->dropoff_latitude,
                'dropoff_longitude' => $item->dropoff_longitude,
                'dropoff_landmark' => $item->dropoff_landmark,
                'is_self_driven' => (bool) $item->is_self_driven,
                'duration_days' => (int) $item->duration_days,
                'duration_hours' => (int) $item->duration_hours,
                'duration_minutes' => (int) ($item->duration_minutes ?? ($item->duration_hours * 60)),
                'currency' => $item->currency ?? $this->currencyService->getBookingBaseCurrency(),
                'exchange_rate' => (float) ($item->exchange_rate ?? 1),
                'status' => $item->status ?? 'pending',
                'requires_approval' => $booking->requiresApproval() && (bool) $item->requires_approval,
                'signed_agreement_required' => array_key_exists('signed_agreement_required', $item->workflow_config_snapshot ?? [])
                    ? (bool) $item->workflow_config_snapshot['signed_agreement_required']
                    : true,
                'handover_checklist_required' => (bool) ($item->workflow_config_snapshot['handover_checklist_required'] ?? false),
                'approved_at' => optional($item->approved_at)->toISOString(),
                'approved_by' => $item->approved_by ? (string) $item->approved_by : null,
                'item_type' => $item->item_type,
                'notes' => $item->notes,
                'metadata' => $item->metadata ?? null,
                'dispatch' => $item->dispatch ? [
                    'id' => (string) $item->dispatch->id,
                    'booking_id' => (string) $item->dispatch->booking_id,
                    'booking_item_id' => $item->dispatch->booking_item_id
                        ? (string) $item->dispatch->booking_item_id
                        : null,
                    'vehicle_id' => $item->dispatch->vehicle_id
                        ? (string) $item->dispatch->vehicle_id
                        : null,
                    'driver_id' => $item->dispatch->driver_id
                        ? (string) $item->dispatch->driver_id
                        : null,
                    'dispatch_status' => $item->dispatch->dispatch_status,
                    'dispatched_at' => optional($item->dispatch->dispatched_at)->toISOString(),
                    'expected_return_at' => optional($item->dispatch->expected_return_at)->toISOString(),
                    'actual_return_at' => optional($item->dispatch->actual_return_at)->toISOString(),
                    'mileage_out' => $item->dispatch->mileage_out,
                    'mileage_in' => $item->dispatch->mileage_in,
                    'late_return_fee' => (float) ($item->dispatch->late_return_fee ?? 0),
                ] : null,
                'qc' => $item->qc ? [
                    'id' => (string) $item->qc->id,
                    'booking_id' => (string) $item->qc->booking_id,
                    'booking_item_id' => $item->qc->booking_item_id
                        ? (string) $item->qc->booking_item_id
                        : null,
                    'dispatch_id' => $item->qc->dispatch_id
                        ? (string) $item->qc->dispatch_id
                        : null,
                    'qc_status' => $item->qc->qc_status,
                    'inspector_id' => $item->qc->inspector_id
                        ? (string) $item->qc->inspector_id
                        : null,
                    'inspection_started_at' => optional($item->qc->inspection_started_at)->toISOString(),
                    'inspection_completed_at' => optional($item->qc->inspection_completed_at)->toISOString(),
                    'repair_required' => (bool) $item->qc->repair_required,
                    'passed_inspection' => (bool) $item->qc->passed_inspection,
                    'requires_maintenance' => (bool) $item->qc->requires_maintenance,
                ] : null,
            ];
        })->toArray();

        // NEW: Transform dispatch record if exists
        $dispatch = null;
        if ($booking->bookingItems->count() <= 1 && $booking->dispatch) {
            $dispatch = [
                'id' => (string) $booking->dispatch->id,
                'booking_id' => (string) $booking->dispatch->booking_id,
                'booking_item_id' => $booking->dispatch->booking_item_id
                    ? (string) $booking->dispatch->booking_item_id
                    : null,
                'vehicle_id' => (string) $booking->dispatch->vehicle_id,
                'driver_id' => $booking->dispatch->driver_id ? (string) $booking->dispatch->driver_id : null,
                'dispatch_status' => $booking->dispatch->dispatch_status,
                'dispatched_at' => optional($booking->dispatch->dispatched_at)->toISOString(),
                'dispatched_by' => $booking->dispatch->dispatched_by ? (string) $booking->dispatch->dispatched_by : null,
                'expected_return_at' => optional($booking->dispatch->expected_return_at)->toISOString(),
                'actual_return_at' => optional($booking->dispatch->actual_return_at)->toISOString(),
                'returned_by' => $booking->dispatch->returned_by ? (string) $booking->dispatch->returned_by : null,
                'dispatch_notes' => $booking->dispatch->dispatch_notes,
                'return_notes' => $booking->dispatch->return_notes,
                'fuel_level_out' => $booking->dispatch->fuel_level_out,
                'fuel_level_in' => $booking->dispatch->fuel_level_in,
                'mileage_out' => $booking->dispatch->mileage_out,
                'mileage_in' => $booking->dispatch->mileage_in,
                'vehicle_condition_out' => $booking->dispatch->vehicle_condition_out,
                'vehicle_condition_in' => $booking->dispatch->vehicle_condition_in,
                'damages_reported' => $booking->dispatch->damages_reported ?? [],
                'additional_charges' => $booking->dispatch->additional_charges ?? [],
                'late_return_fee' => $booking->dispatch->late_return_fee,
                'documents_generated' => $booking->dispatch->documents_generated ?? [],
                'agreements_signed' => (bool) $booking->dispatch->agreements_signed,
                'is_self_driven' => (bool) $booking->dispatch->is_self_driven,
            ];
        }

        // NEW: Transform QC record if exists
        $qc = null;
        if ($booking->bookingItems->count() <= 1 && $booking->qc) {
            $qc = [
                'id' => (string) $booking->qc->id,
                'booking_id' => (string) $booking->qc->booking_id,
                'booking_item_id' => $booking->qc->booking_item_id
                    ? (string) $booking->qc->booking_item_id
                    : null,
                'vehicle_id' => (string) $booking->qc->vehicle_id,
                'dispatch_id' => $booking->qc->dispatch_id ? (string) $booking->qc->dispatch_id : null,
                'qc_status' => $booking->qc->qc_status,
                'inspector_id' => $booking->qc->inspector_id ? (string) $booking->qc->inspector_id : null,
                'inspector' => $booking->qc->inspector ? [
                    'id' => (string) $booking->qc->inspector->id,
                    'name' => $booking->qc->inspector->name,
                ] : null,
                'inspection_started_at' => optional($booking->qc->inspection_started_at)->toISOString(),
                'inspection_completed_at' => optional($booking->qc->inspection_completed_at)->toISOString(),
                'interior_condition' => $booking->qc->interior_condition,
                'exterior_condition' => $booking->qc->exterior_condition,
                'mechanical_condition' => $booking->qc->mechanical_condition,
                'cleanliness_rating' => $booking->qc->cleanliness_rating,
                'fuel_level' => $booking->qc->fuel_level,
                'mileage' => $booking->qc->mileage,
                'damages_found' => $booking->qc->damages_found ?? [],
                'issues_reported' => $booking->qc->issues_reported ?? [],
                'repair_required' => (bool) $booking->qc->repair_required,
                'estimated_repair_cost' => $booking->qc->estimated_repair_cost,
                'repair_notes' => $booking->qc->repair_notes,
                'qc_notes' => $booking->qc->qc_notes,
                'photos' => $booking->qc->photos ?? [],
                'passed_inspection' => (bool) $booking->qc->passed_inspection,
                'requires_maintenance' => (bool) $booking->qc->requires_maintenance,
                'next_maintenance_due' => optional($booking->qc->next_maintenance_due)->toISOString(),
            ];
        }

        // NEW: Transform approval history
        $approvalHistory = $booking->approvals->map(function ($approval) {
            return [
                'id' => (string) $approval->id,
                'booking_id' => (string) $approval->booking_id,
                'requested_by' => (string) $approval->requested_by,
                'requester' => $approval->requester ? [
                    'id' => (string) $approval->requester->id,
                    'name' => $approval->requester->name,
                ] : null,
                'approver_id' => $approval->approver_id ? (string) $approval->approver_id : null,
                'approver' => $approval->approver ? [
                    'id' => (string) $approval->approver->id,
                    'name' => $approval->approver->name,
                ] : null,
                'manager_id' => $approval->manager_id ? (string) $approval->manager_id : null,
                'manager' => $approval->manager ? [
                    'id' => (string) $approval->manager->id,
                    'name' => $approval->manager->name,
                ] : null,
                'status' => $approval->status,
                'priority' => $approval->priority,
                'override_reasons' => $approval->override_reasons ?? [],
                'justification' => $approval->justification,
                'comments' => $approval->comments,
                'approved_at' => optional($approval->approved_at)->toISOString(),
                'rejected_at' => optional($approval->rejected_at)->toISOString(),
                'auto_approved' => (bool) $approval->auto_approved,
                'approval_level' => (int) $approval->approval_level,
                'created_at' => optional($approval->created_at)->toISOString(),
                'updated_at' => optional($approval->updated_at)->toISOString(),
            ];
        })->toArray();

        $lifecycleContract = app(BookingLifecycleService::class)->getLifecycleContract($booking);

        return [
            'id' => (string) $booking->id,
            'booking_number' => $booking->booking_number ?? Booking::generateBookingNumber(),
            'status' => (string) ($booking->status ?? 'pending'),
            'lifecycle_contract' => $lifecycleContract,
            'allowed_actions' => $lifecycleContract['allowed_actions'],
            'blocking_reasons' => $lifecycleContract['blocking_reasons'],
            'workflow_step' => (string) ($booking->workflow_step ?? 'pending_approval'),
            'requires_approval' => $booking->requiresApproval(),
            'is_recurring' => (bool) $booking->is_recurring,
            'recurrence_pattern' => $booking->recurrence_pattern,
            'recurrence_end_date' => optional($booking->recurrence_end_date)->format('Y-m-d'),
            'recurrence_days' => $booking->recurrence_days,
            'recurring_series_id' => $booking->recurring_series_id,
            'recurring_sequence' => $booking->recurring_sequence,
            'recurring_occurrence_date' => optional($booking->recurring_occurrence_date)->format('Y-m-d'),
            'created_at' => optional($booking->created_at)->toISOString(),
            'updated_at' => optional($booking->updated_at)->toISOString(),

            'customer' => $customer,
            'corporate' => $booking->is_corporate_booking ? [
                'id' => (string) $booking->corporate_account_id,
                'name' => $booking->corporateAccount?->name ?? null,
                'employee_id' => $booking->employee_id ? (string) $booking->employee_id : null,
                'corporate_employee_id' => $booking->employee?->id ? (string) $booking->employee->id : null,
                'department' => $booking->corporateDepartment?->name ?? null,
                'department_id' => $booking->corporate_department_id ? (string) $booking->corporate_department_id : null,
                'division' => $booking->corporateDivision?->name ?? null,
                'division_id' => $booking->corporate_division_id ? (string) $booking->corporate_division_id : null,
                'employee_name' => $booking->employee ? (trim(($booking->employee->user?->first_name ?? '') . ' ' . ($booking->employee->user?->last_name ?? ''))) : null,
                'selection_mode' => $booking->employee_id ? 'employee' : 'general',
                'contact' => $this->extractCorporateContactFromWorkflowData($booking),
                'is_corporate_booking' => true,
            ] : null,
            'payment' => [
                'payment_responsibility' => $booking->payment_responsibility,
                'payment_collection_method' => $booking->payment_collection_method,
                'payment_collection_status' => $booking->payment_collection_status,
                'payment_method' => $booking->payment_method,
                'payment_status' => $booking->payment_status,
                'payment_reference' => $booking->payment_reference,
                'payment_collected_amount' => $booking->payment_collected_amount !== null ? (float) $booking->payment_collected_amount : null,
                'payment_collected_at' => $booking->payment_collected_at?->toISOString(),
                'payment_collected_by_driver_id' => $booking->payment_collected_by_driver_id,
                'payment_notes' => $booking->payment_notes,
            ],
            'service_details' => $serviceDetails,
            'vehicle_driver' => $vehicleDriver,

            // NEW: Include booking items array
            'booking_items' => $bookingItems,
            'quotation_options' => collect(data_get($booking->workflow_data, 'quotation_options', []))
                ->map(fn (array $option): array => [
                    'id' => (string) ($option['id'] ?? ''),
                    'vehicle_group_names' => $option['vehicle_group_names'] ?? [],
                    'total_amount' => (float) data_get($option, 'totals.total_estimated', 0),
                    'currency' => (string) data_get($option, 'pricing.currency', $booking->currency),
                ])->values()->all(),
            'accepted_quotation_option' => data_get($booking->workflow_data, 'accepted_quotation_option'),

            'pricing' => $pricing,
            'addons' => $addons,
            'discounts' => $discountsMerged,
            'customizations' => $customizations,

            'approval' => $approval,
            // NEW: Include full approval history
            'approval_history' => $approvalHistory,

            // NEW: Include dispatch and QC records
            'dispatch' => $dispatch,
            'qc' => $qc,

            'override_reasons' => $overrideReasons,
            'review_notes' => $reviewNotes,

            'activity_log' => $activityLog,
            'edit_history' => $editHistory,
            'assignment_history' => $this->getAssignmentHistory($bookingId),
            'files' => $files,

            'meta' => [
                'base_currency' => $summary['currency'] ?? $this->currencyService->getBookingBaseCurrency(),
                'exchange_rate' => (float) ($summary['exchange_rate'] ?? 1),
            ],
        ];
    }

    private function applyRecurringBookingFields(Booking $booking, array $params, ?string $seriesId = null, int $sequence = 1, ?Carbon $occurrenceDate = null): void
    {
        $isRecurring = filter_var($params['is_recurring'] ?? false, FILTER_VALIDATE_BOOL);

        if (!$isRecurring) {
            $booking->is_recurring = false;

            return;
        }

        $baseOccurrenceDate = $occurrenceDate ?: $this->resolveRecurringBaseDate($params);

        $booking->is_recurring = true;
        $booking->recurrence_pattern = $params['recurrence_pattern'] ?? null;
        $booking->recurrence_end_date = !empty($params['recurrence_end_date'])
            ? Carbon::parse($params['recurrence_end_date'])->toDateString()
            : null;
        $booking->recurrence_days = $params['recurrence_days'] ?? null;
        $booking->recurring_series_id = $seriesId ?: ($params['recurring_series_id'] ?? (string) Str::uuid());
        $booking->recurring_sequence = $sequence;
        $booking->recurring_occurrence_date = $baseOccurrenceDate?->toDateString();
    }

    private function createFutureRecurringBookings(Booking $booking, array $params): void
    {
        if (!$booking->is_recurring || !$booking->recurring_series_id || empty($booking->recurrence_pattern) || empty($booking->recurrence_end_date)) {
            return;
        }

        if ((int) ($booking->recurring_sequence ?? 1) !== 1) {
            return;
        }

        $baseDate = $booking->recurring_occurrence_date
            ? Carbon::parse($booking->recurring_occurrence_date)
            : $this->resolveRecurringBaseDate($params);

        if (!$baseDate) {
            return;
        }

        $occurrenceDates = $this->buildRecurringOccurrenceDates(
            $baseDate,
            (string) $booking->recurrence_pattern,
            $booking->recurrence_end_date instanceof Carbon ? $booking->recurrence_end_date : Carbon::parse($booking->recurrence_end_date),
            $booking->recurrence_days ?: [],
        );

        $booking->loadMissing(['bookingItems', 'addons', 'variableCustomizations']);
        $sequence = 2;
        $baseDate = $baseDate->copy()->startOfDay();

        foreach ($occurrenceDates as $occurrenceDate) {
            $copy = $booking->replicate([
                'booking_number',
                'confirmation_number',
                'invoice_number',
                'log_code',
                'created_at',
                'updated_at',
                'deleted_at',
            ]);

            $this->applyRecurringBookingFields($copy, $params, $booking->recurring_series_id, $sequence, $occurrenceDate);
            $copy->booking_number = null;
            $copy->confirmation_number = null;
            $copy->workflow_data = array_merge($copy->workflow_data ?? [], [
                'recurring_generated_from_booking_id' => $booking->id,
                'recurring_generated_at' => now()->toISOString(),
            ]);
            $copy->save();

            $daysOffset = $baseDate->diffInDays($occurrenceDate->copy()->startOfDay(), false);

            foreach ($booking->bookingItems as $item) {
                $itemCopy = $item->replicate(['created_at', 'updated_at', 'deleted_at']);
                $itemCopy->booking_id = $copy->id;
                $itemCopy->from_date = $this->shiftRecurringDateValue($item->from_date, $daysOffset);
                $itemCopy->to_date = $this->shiftRecurringDateValue($item->to_date, $daysOffset);

                if ($copy->is_corporate_booking) {
                    $itemCopy->vehicle_id = null;
                    $itemCopy->driver_id = null;
                }

                $itemCopy->save();
            }

            foreach ($booking->addons as $addon) {
                $addonCopy = $addon->replicate(['created_at', 'updated_at', 'deleted_at']);
                $addonCopy->booking_id = $copy->id;
                $addonCopy->save();
            }

            foreach ($booking->variableCustomizations as $customization) {
                $customizationCopy = $customization->replicate(['created_at', 'updated_at', 'deleted_at']);
                $customizationCopy->booking_id = $copy->id;
                $customizationCopy->save();
            }

            if ($copy->requires_approval) {
                BookingApproval::create([
                    'booking_id' => $copy->id,
                    'requested_by' => $copy->approval_requested_by ?: Auth::id(),
                    'status' => BookingApproval::STATUS_PENDING,
                    'override_reasons' => $copy->override_reasons ?? [],
                    'justification' => $copy->approval_justification,
                    'priority' => $copy->approval_priority ?? 'normal',
                    'conditions' => $this->approvalStepSnapshot(),
                ]);
            }

            $sequence++;
        }
    }

    private function buildRecurringOccurrenceDates(Carbon $baseDate, string $pattern, Carbon $endDate, array $recurrenceDays): array
    {
        $dates = [];
        $baseDate = $baseDate->copy()->startOfDay();
        $endDate = $endDate->copy()->startOfDay();

        if ($endDate->lessThanOrEqualTo($baseDate)) {
            return [];
        }

        if ($pattern === 'daily') {
            $cursor = $baseDate->copy()->addDay();
            while ($cursor->lessThanOrEqualTo($endDate) && count($dates) < 365) {
                $dates[] = $cursor->copy();
                $cursor->addDay();
            }
        } elseif ($pattern === 'weekly') {
            $selectedDays = $this->normalizeRecurrenceWeekdays($recurrenceDays);
            if (empty($selectedDays)) {
                $selectedDays = [$baseDate->dayOfWeekIso];
            }

            $cursor = $baseDate->copy()->addDay();
            while ($cursor->lessThanOrEqualTo($endDate) && count($dates) < 365) {
                if (in_array($cursor->dayOfWeekIso, $selectedDays, true)) {
                    $dates[] = $cursor->copy();
                }
                $cursor->addDay();
            }
        } elseif ($pattern === 'monthly') {
            $targetDay = $baseDate->day;
            $cursor = $baseDate->copy()->addMonthNoOverflow();
            while ($cursor->lessThanOrEqualTo($endDate) && count($dates) < 365) {
                $lastDay = $cursor->copy()->endOfMonth()->day;
                $dates[] = $cursor->copy()->day(min($targetDay, $lastDay));
                $cursor->addMonthNoOverflow();
            }
        }

        return array_values(array_filter($dates, fn(Carbon $date) => $date->greaterThan($baseDate) && $date->lessThanOrEqualTo($endDate)));
    }

    private function normalizeRecurrenceWeekdays(array $days): array
    {
        $nameMap = [
            'monday' => 1,
            'mon' => 1,
            'tuesday' => 2,
            'tue' => 2,
            'wednesday' => 3,
            'wed' => 3,
            'thursday' => 4,
            'thu' => 4,
            'friday' => 5,
            'fri' => 5,
            'saturday' => 6,
            'sat' => 6,
            'sunday' => 7,
            'sun' => 7,
        ];

        return collect($days)
            ->map(function ($day) use ($nameMap) {
                if (is_numeric($day)) {
                    $number = (int) $day;

                    return $number === 0 ? 7 : $number;
                }

                return $nameMap[strtolower((string) $day)] ?? null;
            })
            ->filter(fn($day) => $day >= 1 && $day <= 7)
            ->unique()
            ->values()
            ->all();
    }

    private function resolveRecurringBaseDate(array $params): ?Carbon
    {
        $date = $params['from_date'] ?? ($params['pickup_date'] ?? null);

        if (!$date && !empty($params['booking_items'][0]['from_date'])) {
            $date = $params['booking_items'][0]['from_date'];
        }

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    private function shiftRecurringDateValue($value, int $daysOffset)
    {
        if (!$value) {
            return null;
        }

        return Carbon::parse($value)->addDays($daysOffset)->format('Y-m-d H:i:s');
    }

    public function cancelRecurringBooking(string $bookingId, string $scope, string $userId, ?string $reason = null): array
    {
        $booking = Booking::findOrFail($bookingId);

        if ($scope === 'single' || !$booking->recurring_series_id) {
            return [
                'scope' => 'single',
                'affected_booking_ids' => [$booking->id],
                'affected_count' => 1,
                'result' => $this->deleteBooking($booking->id, $userId, $reason),
            ];
        }

        if ($scope !== 'future') {
            abort(422, 'Invalid recurring cancellation scope.');
        }

        $fromDate = $booking->recurring_occurrence_date
            ? Carbon::parse($booking->recurring_occurrence_date)->toDateString()
            : optional($booking->bookingItems()->first())->from_date?->toDateString();

        $bookings = Booking::query()
            ->where('recurring_series_id', $booking->recurring_series_id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where(function ($query) use ($fromDate, $booking) {
                if ($fromDate) {
                    $query->whereDate('recurring_occurrence_date', '>=', $fromDate);
                }
                $query->orWhere(function ($fallback) use ($booking) {
                    $fallback->whereNull('recurring_occurrence_date')
                        ->where('recurring_sequence', '>=', $booking->recurring_sequence ?? 1);
                });
            })
            ->orderBy('recurring_sequence')
            ->get();

        $affectedIds = [];
        foreach ($bookings as $futureBooking) {
            $this->cancelBookingRecord($futureBooking, $userId, $reason);
            $affectedIds[] = $futureBooking->id;
        }

        return [
            'scope' => 'future',
            'affected_booking_ids' => $affectedIds,
            'affected_count' => count($affectedIds),
        ];
    }

    private function cancelBookingRecord(Booking $booking, string $userId, ?string $reason): void
    {
        app(BookingHistoryService::class)->withReasonContext($reason, fn () => DB::transaction(function () use ($booking, $userId, $reason): void {
            $workflowData = $booking->workflow_data ?? [];
            $workflowData['cancellation_actor_id'] = $userId;
            if ($reason !== null && trim($reason) !== '') {
                $workflowData['cancellation_reason'] = trim($reason);
            }
            $booking->workflow_data = $workflowData;
            $booking->status = 'cancelled';
            $booking->cancelled_at = now();
            $booking->updated_user_id = $userId;
            $booking->save();

            $booking->bookingItems()->get()->each(function (BookingItem $item) use ($userId): void {
                $item->status = 'cancelled';
                $item->setAttribute('updated_user_id', $userId);
                $item->save();
            });
            $booking->vehicleAssignments()->get()->each(function (VehicleAssignment $assignment) use ($userId): void {
                $assignment->status = 'cancelled';
                $assignment->setAttribute('updated_user_id', $userId);
                $assignment->save();
            });
            $booking->driverAssignments()->get()->each(function (DriverAssignment $assignment) use ($userId): void {
                $assignment->status = 'cancelled';
                $assignment->setAttribute('updated_user_id', $userId);
                $assignment->save();
            });
        }));

        // booking_dispatches currently has no cancelled database state; assignment release is handled above.
    }

    /**
     * Delete or cancel booking
     */
    public function deleteBooking(string $bookingId, string $userId, ?string $reason = null): array
    {
        $booking = Booking::findOrFail($bookingId);

        // Only an uncommitted draft can be deleted. Other lifecycles use explicit cancellation.
        $canDelete = $booking->status === 'draft';

        if ($canDelete) {
            $booking->setAttribute('updated_user_id', $userId);
            app(BookingHistoryService::class)->withReasonContext(
                $reason,
                fn () => DB::transaction(fn () => $booking->delete()),
            );

            return [
                'deleted' => true,
                'cancelled' => false,
                'message' => 'Booking deleted successfully',
            ];
        }

        if ($booking->canBeCancelled()) {
            $this->cancelBookingRecord($booking, $userId, $reason);

            return [
                'deleted' => false,
                'cancelled' => true,
                'message' => 'Booking cancelled successfully',
            ];
        }

        throw ValidationException::withMessages([
            'booking' => [$booking->cancellationBlockReason() ?: 'This booking cannot be cancelled.'],
        ]);
    }

    /**
     * Update booking status directly (cancellation, manual status overrides)
     */
    public function updateBookingStatus(string $bookingId, string $status, ?string $reason, string $userId): array
    {
        if (!in_array($status, ['draft', 'pending_approval', 'approved', 'confirmed', 'allocated', 'in_progress', 'completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => ['The requested booking status is invalid.']]);
        }
        $request = request();
        $previousReason = $request->attributes->get('booking_history_reason');
        $hadPreviousReason = $request->attributes->has('booking_history_reason');
        $request->attributes->set('booking_history_reason', $reason);
        try {
            [$booking, $previousStatus] = DB::transaction(function () use ($bookingId, $status, $reason, $userId): array {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $previousStatus = (string) $booking->status;

            if ($previousStatus === $status) {
                return [$booking, $previousStatus];
            }

            if ($status === 'cancelled') {
                if (!$booking->canBeCancelled()) {
                    throw ValidationException::withMessages([
                        'booking' => [$booking->cancellationBlockReason() ?: 'This booking cannot be cancelled.'],
                    ]);
                }
                $this->cancelBookingRecord($booking, $userId, $reason);
            } else {
                $changes = ['status' => $status, 'updated_user_id' => $userId];
                if ($status === 'confirmed' && $previousStatus !== 'confirmed') {
                    $changes['confirmed'] = true;
                    $changes['confirmed_at'] = now();
                    $changes['workflow_step'] = 'confirmed';
                    if (!$booking->confirmation_number && method_exists(Booking::class, 'generateConfirmationNumber')) {
                        $changes['confirmation_number'] = Booking::generateConfirmationNumber();
                    }
                }
                $booking->update($changes);
                if ($status === 'confirmed' && $previousStatus !== 'confirmed') {
                    $booking->bookingItems()->whereNotIn('status', ['cancelled', 'completed'])
                        ->get()->each(function (BookingItem $item): void {
                            $item->status = 'confirmed';
                            $item->save();
                        });
                }
            }

            return [$booking->fresh(), $previousStatus];
            });
        } finally {
            if ($hadPreviousReason) {
                $request->attributes->set('booking_history_reason', $previousReason);
            } else {
                $request->attributes->remove('booking_history_reason');
            }
        }

        if ($status === 'confirmed' && $previousStatus !== 'confirmed') {
            if (!$booking->skip_all_emails) {
                $this->sendBookingConfirmation($booking, false);
            }
            $this->smsAutomationService->queueBookingConfirmation($booking);
        }

        return [
            'booking_id' => $bookingId,
            'status' => $booking->status,
            'updated_by' => $userId,
        ];
    }

    /**
     * Perform bulk operations on bookings
     */
    public function bulkOperations(string $operation, array $bookingIds, array $data, string $userId, ?string $reason = null): array
    {
        $results = [
            'success' => [],
            'failed' => [],
            'operation' => $operation,
        ];

        foreach ($bookingIds as $bookingId) {
            try {
                switch ($operation) {
                    case 'delete':
                        $result = $this->deleteBooking($bookingId, $userId, $reason);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => $result,
                        ];
                        break;

                    case 'approve':
                        $result = $this->processApproval($bookingId, 'approve', $reason, $userId);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => $result['status'] ?? 'approved',
                        ];
                        break;

                    case 'reject':
                        $result = $this->processApproval($bookingId, 'reject', $reason, $userId);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => $result['status'] ?? 'rejected',
                        ];
                        break;

                    case 'assign_vehicle':
                        if (empty($data['vehicle_id'])) {
                            throw new \Exception('Vehicle ID required');
                        }
                        $this->assignVehicle($bookingId, $data['vehicle_id'], $userId);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => 'vehicle_assigned',
                        ];
                        break;

                    case 'assign_driver':
                        if (empty($data['driver_id'])) {
                            throw new \Exception('Driver ID required');
                        }
                        $this->assignDriver($bookingId, $data['driver_id'], $userId);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => 'driver_assigned',
                        ];
                        break;

                    case 'change_status':
                        if (empty($data['status'])) {
                            throw new \Exception('Status required');
                        }
                        $this->changeBookingStatus($bookingId, $data['status'], $userId, $reason);
                        $results['success'][] = [
                            'booking_id' => $bookingId,
                            'result' => 'status_changed',
                        ];
                        break;

                    default:
                        throw new \Exception("Unsupported operation: {$operation}");
                }
            } catch (\Exception $e) {
                $results['failed'][] = [
                    'booking_id' => $bookingId,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    // ========================
    // DASHBOARD & ANALYTICS
    // ========================

    /**
     * Get comprehensive dashboard statistics
     */
    public function getDashboardStats(array $params): array
    {
        $period = $params['period'] ?? 'month';
        $dateFrom = $params['date_from'] ?? null;
        $dateTo = $params['date_to'] ?? null;

        // Set date range based on period
        [$startDate, $endDate] = $this->getDateRange($period, $dateFrom, $dateTo);

        $query = Booking::whereBetween('created_at', [$startDate, $endDate]);

        if (($params['dashboard_scope'] ?? null) === 'standard') {
            $query->whereNull('corporate_account_id');
        }

        return [
            'overview' => [
                'total_bookings' => (clone $query)->count(),
                'confirmed_bookings' => (clone $query)->where('status', 'confirmed')->count(),
                'pending_approval' => (clone $query)->where('status', 'pending_approval')->count(),
                'in_progress' => (clone $query)->where('status', 'in_progress')->count(),
                'completed' => (clone $query)->where('status', 'completed')->count(),
                'cancelled' => (clone $query)->where('status', 'cancelled')->count(),
                'total_revenue' => (clone $query)->where('status', 'completed')->sum('total_actual'),
                'pending_revenue' => (clone $query)->whereIn('status', ['confirmed', 'in_progress'])->sum('total_estimated'),
            ],
            'trends' => $this->getDashboardTrends(clone $query, $startDate, $endDate),
            'top_customers' => $this->getTopCustomers(clone $query),
            'vehicle_utilization' => $this->getVehicleUtilization($startDate, $endDate),
            'service_type_breakdown' => $this->getServiceTypeBreakdown(clone $query),
            'recent_activities' => $this->getRecentActivities($params, $startDate, $endDate),
            'alerts' => $this->getDashboardAlerts($params),
            'period_info' => [
                'period' => $period,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
        ];
    }

    /**
     * Get booking trends
     */
    public function getBookingTrends(array $params): array
    {
        $period = $params['period'];
        $metric = $params['metric'];
        $dateFrom = Carbon::parse($params['date_from']);
        $dateTo = Carbon::parse($params['date_to']);
        $groupBy = $params['group_by'] ?? null;

        $query = Booking::whereBetween('created_at', [$dateFrom, $dateTo]);

        $trends = [];
        $current = $dateFrom->copy();

        while ($current <= $dateTo) {
            $nextPeriod = $this->getNextPeriod($current, $period);

            $periodQuery = clone $query;
            $periodQuery->whereBetween('created_at', [$current, $nextPeriod]);

            $periodData = [
                'period' => $current->format('Y-m-d'),
                'period_end' => $nextPeriod->format('Y-m-d'),
            ];

            switch ($metric) {
                case 'count':
                    $periodData['value'] = $periodQuery->count();
                    break;
                case 'revenue':
                    $periodData['value'] = $periodQuery->where('status', 'completed')->sum('total_actual');
                    break;
                case 'average_value':
                    $periodData['value'] = $periodQuery->where('status', 'completed')->avg('total_actual');
                    break;
                case 'completion_rate':
                    $total = $periodQuery->count();
                    $completed = $periodQuery->where('status', 'completed')->count();
                    $periodData['value'] = $total > 0 ? ($completed / $total) * 100 : 0;
                    break;
            }

            if ($groupBy) {
                $periodData['breakdown'] = $this->getTrendBreakdown($periodQuery, $groupBy, $metric);
            }

            $trends[] = $periodData;
            $current = $nextPeriod->addDay();
        }

        return [
            'trends' => $trends,
            'summary' => $this->getTrendsSummary($trends, $metric),
            'metadata' => [
                'period' => $period,
                'metric' => $metric,
                'group_by' => $groupBy,
                'date_range' => [
                    'from' => $dateFrom->toDateString(),
                    'to' => $dateTo->toDateString(),
                ],
            ],
        ];
    }

    /**
     * Get revenue analytics
     */
    public function getRevenueAnalytics(array $params): array
    {
        $period = $params['period'];
        $dateFrom = Carbon::parse($params['date_from']);
        $dateTo = Carbon::parse($params['date_to']);
        $breakdown = $params['breakdown'] ?? null;
        $includeProjections = $params['include_projections'] ?? false;

        $query = Booking::whereBetween('created_at', [$dateFrom, $dateTo])
            ->where('status', 'completed');

        $revenueStats = (clone $query)
            ->selectRaw('SUM(COALESCE(total_actual, total_estimated, 0)) as total_revenue')
            ->selectRaw('AVG(COALESCE(total_actual, total_estimated, 0)) as average_booking_value')
            ->first();

        $analytics = [
            'total_revenue' => $revenueStats->total_revenue ?? 0,
            'average_booking_value' => $revenueStats->average_booking_value ?? 0,
            'booking_count' => $query->count(),
            'revenue_by_period' => $this->getRevenueByPeriod($query, $period, $dateFrom, $dateTo),
        ];

        if ($breakdown) {
            $analytics['breakdown'] = $this->getRevenueBreakdown($query, $breakdown);
        }

        if ($includeProjections) {
            $analytics['projections'] = $this->getRevenueProjections($dateFrom, $dateTo);
        }

        return $analytics;
    }

    /**
     * Get utilization reports
     */
    public function getUtilizationReports(array $params): array
    {
        $type = $params['type'];
        $period = $params['period'];
        $dateFrom = Carbon::parse($params['date_from']);
        $dateTo = Carbon::parse($params['date_to']);

        switch ($type) {
            case 'vehicle':
                return $this->getVehicleUtilizationReport($dateFrom, $dateTo, $period, $params);
            case 'driver':
                return $this->getDriverUtilizationReport($dateFrom, $dateTo, $period, $params);
            case 'service_type':
                return $this->getServiceTypeUtilizationReport($dateFrom, $dateTo, $period, $params);
            case 'time_based':
                return $this->getTimeBasedUtilizationReport($dateFrom, $dateTo, $period, $params);
            default:
                throw new \Exception("Unsupported utilization report type: {$type}");
        }
    }

    /**
     * Get customer analytics
     */
    public function getCustomerAnalytics(array $params): array
    {
        $metric = $params['metric'];
        $period = $params['period'];
        $dateFrom = Carbon::parse($params['date_from']);
        $dateTo = Carbon::parse($params['date_to']);
        $customerSegment = $params['customer_segment'] ?? null;

        $baseQuery = Booking::with('customer')
            ->whereBetween('created_at', [$dateFrom, $dateTo]);

        if ($customerSegment) {
            $baseQuery->whereHas('customer', function ($q) use ($customerSegment) {
                $q->where('customer_type', $customerSegment);
            });
        }

        switch ($metric) {
            case 'acquisition':
                return $this->getCustomerAcquisitionAnalytics($baseQuery, $period, $dateFrom, $dateTo);
            case 'retention':
                return $this->getCustomerRetentionAnalytics($baseQuery, $period, $dateFrom, $dateTo);
            case 'lifetime_value':
                return $this->getCustomerLifetimeValueAnalytics($baseQuery, $period, $dateFrom, $dateTo);
            case 'booking_frequency':
                return $this->getCustomerBookingFrequencyAnalytics($baseQuery, $period, $dateFrom, $dateTo);
            default:
                throw new \Exception("Unsupported customer analytics metric: {$metric}");
        }
    }

    /**
     * Export bookings data
     */
    public function exportBookings(array $params): string
    {
        $timezone = new \DateTimeZone($params['timezone']);
        $columns = ['Booking number', 'Customer', 'Phone', 'Service', 'Booking status', 'Payment status', 'Payment collected', 'Total', 'Currency', 'Pickup date/time', 'Drop-off date/time'];
        $rows = [];
        $result = $this->getFilteredBookings($params, false);
        foreach ($result['bookings'] as $booking) {
            $pickupDate = $booking['list_from_date'] ?? $booking['from_date'] ?? '';
            $pickupTime = $booking['list_from_time'] ?? $booking['from_time'] ?? '';
            $dropoffDate = $booking['list_to_date'] ?? $booking['to_date'] ?? '';
            $dropoffTime = $booking['list_to_time'] ?? $booking['to_time'] ?? '';
            $pickupDate = $pickupDate ? Carbon::parse($pickupDate)->setTimezone($timezone)->format('Y-m-d') : '';
            $dropoffDate = $dropoffDate ? Carbon::parse($dropoffDate)->setTimezone($timezone)->format('Y-m-d') : '';
            $rows[] = [
                $booking['booking_number'] ?? '',
                $booking['customer']['name'] ?? '',
                (string) ($booking['customer']['phone'] ?? ''),
                $booking['service_type']['name'] ?? '',
                $booking['booking_status'] ?? '',
                $booking['payment_status'] ?? $booking['payment_collection_status'] ?? '',
                $booking['payment_collected_amount'] ?? '',
                $booking['booking_total_amount'] ?? $booking['total_amount'] ?? '',
                $booking['currency'] ?? '',
                $pickupDate ? $pickupDate . ($pickupTime ? ' ' . substr((string) $pickupTime, 0, 8) : '') : '',
                $dropoffDate ? $dropoffDate . ($dropoffTime ? ' ' . substr((string) $dropoffTime, 0, 8) : '') : '',
            ];
        }
        return ($params['format'] ?? 'xlsx') === 'csv'
            ? $this->bookingExportCsv($columns, $rows)
            : $this->bookingExportXlsx($columns, $rows);
    }

    private function bookingExportCsv(array $columns, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $columns);
        foreach ($rows as $row) {
            foreach ([0, 1, 3, 4, 5, 8, 9, 10] as $index) {
                $row[$index] = $this->bookingExportCsvText($row[$index] ?? '');
            }
            $phone = (string) ($row[2] ?? '');
            $row[2] = $phone === '' ? '' : '="' . str_replace('"', '""', $phone) . '"';
            fputcsv($stream, $row);
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);
        return $content;
    }

    private function bookingExportCsvText(mixed $value): string
    {
        $value = (string) ($value ?? '');
        return preg_match('/^[\s\x{FEFF}]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }

    private function bookingExportXlsx(array $columns, array $rows): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('The PHP ZIP extension is required for Excel export.');
        }

        $widths = [22, 30, 22, 24, 20, 22, 20, 18, 12, 24, 24];
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $xml .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';
        foreach (array_merge([$columns], $rows) as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $xml .= '<row r="'.$excelRow.'">';
            foreach (array_values($row) as $columnIndex => $value) {
                $column = chr(65 + $columnIndex);
                $cell = $column.$excelRow;
                if (in_array($columnIndex, [6, 7], true) && is_numeric($value)) {
                    $xml .= '<c r="'.$cell.'"><v>'.(string) $value.'</v></c>';
                } else {
                    $safeValue = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value) ?? '';
                    $xml .= '<c r="'.$cell.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($safeValue, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';

        $temporaryFile = tempnam(sys_get_temp_dir(), 'booking-export-');
        if ($temporaryFile === false) {
            throw new \RuntimeException('Could not allocate temporary Excel file.');
        }
        $archive = new \ZipArchive();
        $opened = false;
        try {
            if ($archive->open($temporaryFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create Excel workbook.');
            }
            $opened = true;
            $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $archive->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Bookings" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $archive->addFromString('xl/worksheets/sheet1.xml', $xml);
            $archive->close();
            $opened = false;
            $content = file_get_contents($temporaryFile);
            if ($content === false) {
                throw new \RuntimeException('Could not read generated Excel workbook.');
            }
            return $content;
        } finally {
            if ($opened) {
                $archive->close();
            }
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    // ========================
    // HELPER METHODS
    // ========================

    /**
     * Get bookings summary for filtered results
     */
    private function getBookingsSummary($query, $queueBaseQuery = null, bool $includeQueueCounts = true): array
    {
        $baseQuery = clone $query;
        $baseQuery->reorder();
        $queueBaseQuery ??= clone $baseQuery;
        $summarySql = $baseQuery->toBase();
        $queueSql = (clone $queueBaseQuery)->reorder()->toBase();
        $queueCounts = $includeQueueCounts
            ? $this->rememberBookingListSummary(
                'booking-list-queue-counts:v1:'.hash('sha256', $queueSql->toSql().'|'.serialize($queueSql->getBindings())),
                fn () => $this->getBookingQueueCounts($queueBaseQuery)
            )
            : [];
        $cacheKey = 'booking-list-summary:v1:'.hash('sha256', implode('|', [
            $summarySql->toSql(),
            serialize($summarySql->getBindings()),
            $queueSql->toSql(),
            serialize($queueSql->getBindings()),
            $includeQueueCounts ? 'with-queues' : 'without-queues',
        ]));

        return $this->rememberBookingListSummary($cacheKey, function () use ($baseQuery, $queueCounts): array {
            $amounts = (clone $baseQuery)
                ->toBase()
                ->selectRaw('SUM(booking_items.total_price) AS total_amount, AVG(booking_items.total_price) AS average_amount')
                ->first();

            $statusCounts = (clone $baseQuery)
                ->selectRaw('booking_items.status, count(*) as count')
                ->groupBy('booking_items.status')
                ->pluck('count', 'booking_items.status')
                ->toArray();

            $serviceTypeCounts = (clone $baseQuery)
                ->whereNotNull('booking_items.service_type_id')
                ->selectRaw('booking_items.service_type_id, count(*) as count')
                ->groupBy('booking_items.service_type_id')
                ->pluck('count', 'booking_items.service_type_id')
                ->toArray();

            $bookingStatusCounts = (clone $baseQuery)
                ->join('bookings', 'bookings.id', '=', 'booking_items.booking_id')
                ->selectRaw('bookings.status, count(*) as count')
                ->groupBy('bookings.status')
                ->pluck('count', 'bookings.status')
                ->toArray();

            return [
                'total_amount' => (float) ($amounts->total_amount ?? 0),
                'average_amount' => (float) ($amounts->average_amount ?? 0),
                'status_counts' => $statusCounts,
                'service_type_counts' => $serviceTypeCounts,
                'booking_status_counts' => $bookingStatusCounts,
                'queue_counts' => $queueCounts,
            ];
        });
    }

    private function getBookingQueueCounts($query): array
    {
        $counts = [];
        $eligibleOwnerIds = app(BookingResponsibilityService::class)
            ->eligibleEmployees()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        foreach ([
            'needs_responsible_owner',
            'needs_responsible_owner_past_target',
            'needs_approval',
            'needs_assignment',
            'ready_to_dispatch',
            'pickup_today',
            'dropoff_today',
            'active',
            'return_due',
            'qc_pending',
            'repair_pending',
            'ready_to_complete',
            'payment_attention',
            'payment_confirmation_pending',
        ] as $queue) {
            $queueQuery = clone $query;
            $queueQuery->reorder();
            $this->applyOperationsQueueFilter($queueQuery, $queue, $eligibleOwnerIds);
            $counts[$queue] = in_array($queue, ['needs_responsible_owner', 'needs_responsible_owner_past_target', 'payment_confirmation_pending'], true)
                ? $queueQuery->distinct()->count('booking_items.booking_id')
                : $queueQuery->count('booking_items.id');
        }

        return $counts;
    }

    private function rememberBookingListSummary(string $cacheKey, callable $calculate): array
    {
        // shortcut: summary counters can be 30 seconds stale; reduce only if operations needs faster counter refreshes.
        // shortcut: file cache is shared on this single host; use Redis if adding app hosts.
        /** @var \Illuminate\Cache\Repository $cache */
        $cache = Cache::store('file');
        $flexible = fn (): array => $cache->flexible($cacheKey, [5, 30], $calculate, ['seconds' => 30]);
        if (is_array($cache->get($cacheKey))) {
            return $flexible();
        }

        try {
            return $cache->lock($cacheKey.':lock', 30)->block(5, $flexible);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $flexible();
            }

            return $calculate();
        }
    }

    private function businessLocalDayUtcRange(): array
    {
        $settings = app(WebsiteSettingsService::class);
        $businessSettings = $settings->getMultiple(['site_timezone']);
        $timezone = trim((string) ($businessSettings['site_timezone'] ?: config('app.timezone', 'UTC')));
        if (!TimezoneService::isValidTimezone($timezone)) {
            $timezone = config('app.timezone', 'UTC');
        }

        $start = Carbon::now($timezone)->startOfDay();

        return [$start->copy()->utc(), $start->copy()->addDay()->utc()];
    }

    private static function bookingListDriverAssignmentItemColumnExists(): bool
    {
        // shortcut: cached per PHP worker; restart workers after migrations that change this column.
        return self::$bookingListDriverAssignmentItemColumnExists ??= Schema::hasColumn('driver_assignments', 'booking_item_id');
    }

    /**
     * Get date range based on period
     */
    private function getDateRange(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        $now = now();

        switch ($period) {
            case 'today':
                return [$now->startOfDay(), $now->endOfDay()];
            case 'week':
                return [$now->startOfWeek(), $now->endOfWeek()];
            case 'month':
                return [$now->startOfMonth(), $now->endOfMonth()];
            case 'quarter':
                return [$now->startOfQuarter(), $now->endOfQuarter()];
            case 'year':
                return [$now->startOfYear(), $now->endOfYear()];
            case 'custom':
                if (!$dateFrom || !$dateTo) {
                    throw new \Exception('Custom period requires date_from and date_to');
                }

                return [Carbon::parse($dateFrom), Carbon::parse($dateTo)];
            default:
                return [$now->startOfMonth(), $now->endOfMonth()];
        }
    }

    /**
     * Get next period for trends
     */
    private function getNextPeriod(Carbon $current, string $period): Carbon
    {
        switch ($period) {
            case 'daily':
                return $current->copy()->endOfDay();
            case 'weekly':
                return $current->copy()->endOfWeek();
            case 'monthly':
                return $current->copy()->endOfMonth();
            case 'quarterly':
                return $current->copy()->endOfQuarter();
            default:
                return $current->copy()->endOfDay();
        }
    }

    private function getDashboardTrends($query, $startDate, $endDate): array
    {
        $days = $startDate->diffInDays($endDate);
        $format = $days <= 31 ? 'Y-m-d' : 'Y-m';
        $unit = $days <= 31 ? 'day' : 'month';

        return $query->selectRaw("DATE_TRUNC('$unit', created_at) as period, COUNT(*) as value")
            ->groupBy('period')->orderBy('period')->get()
            ->map(fn($row) => ['period' => Carbon::parse($row->period)->format($format), 'value' => (int) $row->value])
            ->all();
    }

    private function getTopCustomers($query): array
    {
        return $query->select('customer_id')->selectRaw('COUNT(*) as bookings')
            ->whereNotNull('customer_id')->with('customer.user')->groupBy('customer_id')
            ->orderByDesc('bookings')->limit(6)->get()
            ->map(fn($booking) => ['name' => trim(($booking->customer?->user?->first_name ?? '') . ' ' . ($booking->customer?->user?->last_name ?? '')) ?: ($booking->customer?->user?->name ?? 'Customer'), 'bookings' => (int) $booking->bookings])
            ->all();
    }

    private function getVehicleUtilization($startDate, $endDate): array
    {
        return [];
    }

    private function getServiceTypeBreakdown($query): array
    {
        return DB::table('booking_items')
            ->join('bookings', 'bookings.id', '=', 'booking_items.booking_id')
            ->whereIn('bookings.id', (clone $query)->select('id'))
            ->join('service_types', 'service_types.id', '=', 'booking_items.service_type_id')
            ->select('service_types.name')->selectRaw('COUNT(DISTINCT bookings.id) as count')
            ->groupBy('service_types.name')->orderByDesc('count')->limit(6)->get()
            ->map(fn($row) => ['name' => $row->name, 'count' => (int) $row->count])->all();
    }

    private function getRecentActivities(array $params, $startDate, $endDate): array
    {
        $bookings = Booking::query()->select('id');
        if (($params['dashboard_scope'] ?? null) === 'standard') {
            $bookings->whereNull('corporate_account_id');
        }

        return BookingActivity::query()->whereIn('booking_id', $bookings)
            ->whereBetween('event_at', [$startDate, $endDate])
            ->orderByDesc('event_at')->limit(6)->get()
            ->map(fn($activity) => ['message' => $activity->title, 'created_at' => $activity->event_at, 'detail' => $activity->detail])
            ->all();
    }

    private function getDashboardAlerts(array $params): array
    {
        $eligibleOwners = app(BookingResponsibilityService::class)->eligibleEmployees()->pluck('id')->map(fn($id) => (string) $id)->all();
        $unassigned = Booking::query()
            ->whereIn('status', array_merge(['inquiry', 'inquiry_qualified'], BookingLifecycleStatus::activeOperationalValues()))
            ->where(fn($query) => $query->whereNull('responsible_user_id')->orWhereNotIn('responsible_user_id', $eligibleOwners));
        if (($params['dashboard_scope'] ?? null) === 'standard') {
            $unassigned->whereNull('corporate_account_id');
        }

        $count = $unassigned->count();

        return $count ? [
            [
                'key' => 'unassigned_booking_requests',
                'message' => $count . ' booking request' . ($count === 1 ? '' : 's') . ' need an employee assigned',
                'count' => $count,
                'route' => '/bookings/list',
                'query_params' => ['queue' => 'needs_responsible_owner'],
            ]
        ] : [];
    }

    private function getTrendBreakdown($query, $groupBy, $metric): array
    {
        return [];
    }

    private function getTrendsSummary($trends, $metric): array
    {
        return [];
    }

    private function getRevenueByPeriod($query, $period, $dateFrom, $dateTo): array
    {
        return [];
    }

    private function getRevenueBreakdown($query, $breakdown): array
    {
        return [];
    }

    private function getRevenueProjections($dateFrom, $dateTo): array
    {
        return [];
    }

    private function getVehicleUtilizationReport($dateFrom, $dateTo, $period, $params): array
    {
        return [];
    }

    private function getDriverUtilizationReport($dateFrom, $dateTo, $period, $params): array
    {
        return [];
    }

    private function getServiceTypeUtilizationReport($dateFrom, $dateTo, $period, $params): array
    {
        return [];
    }

    private function getTimeBasedUtilizationReport($dateFrom, $dateTo, $period, $params): array
    {
        return [];
    }

    private function getCustomerAcquisitionAnalytics($query, $period, $dateFrom, $dateTo): array
    {
        return [];
    }

    private function getCustomerRetentionAnalytics($query, $period, $dateFrom, $dateTo): array
    {
        return [];
    }

    private function getCustomerLifetimeValueAnalytics($query, $period, $dateFrom, $dateTo): array
    {
        return [];
    }

    private function getCustomerBookingFrequencyAnalytics($query, $period, $dateFrom, $dateTo): array
    {
        return [];
    }

    private function generateExportFile($data, $format): string
    {
        return 'export.csv';
    }

    private function getBookingTimeline($booking): array
    {
        return [];
    }

    private function getPricingBreakdown($booking): array
    {
        return [];
    }

    private function getBookingDocuments($booking): array
    {
        return [];
    }

    private function getBookingActivities($booking): array
    {
        return [];
    }

    private function getRelatedBookings($booking): array
    {
        return [];
    }

    private function assignVehicle($bookingId, $vehicleId, $userId): void
    {
        DB::transaction(function () use ($bookingId, $vehicleId, $userId): void {
            $booking = Booking::query()->with('customer')->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            /** @var \Illuminate\Database\Eloquent\Collection<int, BookingItem> $items */
            $items = BookingItem::query()->where('booking_id', $booking->id)->with('serviceType')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['booking' => 'A vehicle cannot be assigned until the booking has a trip.']);
            }
            foreach ($items as $item) {
                if (!$item->from_date || !$item->to_date || $this->bookingDateTime($item->from_date, $item->from_time)->gt($this->bookingDateTime($item->to_date, $item->to_time))) {
                    throw ValidationException::withMessages(['booking' => 'Every trip needs a valid start and end before vehicle assignment.']);
                }
            }
            Vehicle::query()->whereKey($vehicleId)->where('is_active', true)->where('status', 'active')->firstOrFail();
            /** @var \Illuminate\Database\Eloquent\Collection<int, VehicleAssignment> $activeVehicleAssignments */
            $activeVehicleAssignments = VehicleAssignment::query()->where('booking_id', $booking->id)->where('vehicle_id', $vehicleId)
                ->whereNull('actual_end')->whereNotIn('status', ['cancelled', 'completed'])->get();
            $itemsNeedingAssignment = $items->filter(function (BookingItem $item) use ($activeVehicleAssignments, $items, $vehicleId): bool {
                $from = $this->bookingDateTime($item->from_date, $item->from_time);
                $to = $this->bookingDateTime($item->to_date, $item->to_time);
                return (string) $item->vehicle_id !== (string) $vehicleId
                    || !$activeVehicleAssignments->contains(fn (VehicleAssignment $assignment): bool =>
                        ((string) $assignment->booking_item_id === (string) $item->id
                            || ($assignment->booking_item_id === null && $items->count() === 1))
                        && Carbon::parse($assignment->assigned_from)->lte($from)
                        && Carbon::parse($assignment->assigned_to)->gte($to));
            });
            if ($itemsNeedingAssignment->isEmpty()) return;

            foreach ($itemsNeedingAssignment as $item) {
                $availability = $this->assignmentService->getEnhancedVehicleAvailability(
                    (string) $vehicleId,
                    $this->bookingDateTime($item->from_date, $item->from_time),
                    $this->bookingDateTime($item->to_date, $item->to_time),
                    (string) $booking->id,
                );
                if (!($availability['enforcement']['available'] ?? false)) {
                    throw ValidationException::withMessages(['vehicle_id' => $availability['enforcement']['blocking_reasons'] ?? ['The vehicle is unavailable for this trip.']]);
                }
            }

            /** @var \Illuminate\Database\Eloquent\Collection<int, VehicleAssignment> $previousAssignments */
            $previousAssignments = VehicleAssignment::query()->where('booking_id', $booking->id)
                ->where('vehicle_id', '!=', $vehicleId)->whereNull('actual_end')
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->get();
            $previousAssignments->each(fn (VehicleAssignment $assignment) => $assignment->update([
                    'actual_end' => now(), 'status' => 'completed', 'updated_user_id' => $userId,
                    'assignment_notes' => request()->input('reason'),
                ]));

            $booking->update(['vehicle_id' => $vehicleId, 'updated_user_id' => $userId]);
            $customerName = (string) ($booking->customer?->name ?? $booking->customer?->customer_name ?? 'Unknown Customer');
            foreach ($itemsNeedingAssignment as $item) {
                $item->update(['vehicle_id' => $vehicleId, 'updated_user_id' => $userId]);
                $this->assignmentService->createVehicleAssignment([
                    'vehicle_id' => $vehicleId,
                    'booking_id' => $booking->id,
                    'booking_item_id' => $item->id,
                    'customer_name' => $customerName,
                    'service_type' => $item->serviceType?->name ?? 'Unknown Service',
                    'assigned_from' => $this->bookingDateTime($item->from_date, $item->from_time),
                    'assigned_to' => $this->bookingDateTime($item->to_date, $item->to_time),
                    'assigned_by' => $userId,
                    'created_user_id' => $userId,
                    'status' => $booking->status === 'confirmed' ? 'active' : 'pending_approval',
                    'requires_approval' => $booking->status !== 'confirmed' || (bool) $booking->requires_approval,
                ]);
            }
        });
    }

    private function assignDriver($bookingId, $driverId, $userId): void
    {
        DB::transaction(function () use ($bookingId, $driverId, $userId): void {
            $booking = Booking::query()->with('customer')->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            /** @var \Illuminate\Database\Eloquent\Collection<int, BookingItem> $items */
            $items = BookingItem::query()->where('booking_id', $booking->id)->with('serviceType')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['booking' => 'A driver cannot be assigned until the booking has a trip.']);
            }
            foreach ($items as $item) {
                if (!$item->from_date || !$item->to_date || $this->bookingDateTime($item->from_date, $item->from_time)->gt($this->bookingDateTime($item->to_date, $item->to_time))) {
                    throw ValidationException::withMessages(['booking' => 'Every trip needs a valid start and end before driver assignment.']);
                }
            }
            Driver::query()->whereKey($driverId)->where('status', 'active')->firstOrFail();
            $itemsNeedingAssignment = $items->filter(function (BookingItem $item) use ($booking, $driverId): bool {
                return (string) $item->driver_id !== (string) $driverId
                    || !DriverAssignment::query()->where('booking_id', $booking->id)->where('booking_item_id', $item->id)
                        ->where('driver_id', $driverId)->whereNull('actual_end')
                        ->whereNotIn('status', ['cancelled', 'completed'])->exists();
            });
            if ($itemsNeedingAssignment->isEmpty()) return;

            foreach ($itemsNeedingAssignment as $item) {
                if (ServiceType::isSelfDriveType($item->serviceType?->type)) {
                    throw ValidationException::withMessages(['driver_id' => 'A driver cannot be assigned to a self-drive trip.']);
                }
                $availability = $this->assignmentService->getEnhancedDriverAvailability(
                    (string) $driverId,
                    $this->bookingDateTime($item->from_date, $item->from_time),
                    $this->bookingDateTime($item->to_date, $item->to_time),
                    (string) $booking->id,
                );
                if (!($availability['enforcement']['available'] ?? false)) {
                    throw ValidationException::withMessages(['driver_id' => $availability['enforcement']['blocking_reasons'] ?? ['The driver is unavailable for this trip.']]);
                }
            }
            foreach ($itemsNeedingAssignment as $item) {
                /** @var \Illuminate\Database\Eloquent\Collection<int, DriverAssignment> $previousAssignments */
                $previousAssignments = DriverAssignment::query()->where('booking_id', $booking->id)->where('booking_item_id', $item->id)
                    ->where('driver_id', '!=', $driverId)->whereNull('actual_end')
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->get();
                $previousAssignments->each(fn (DriverAssignment $assignment) => $assignment->update([
                        'actual_end' => now(), 'status' => 'completed', 'updated_user_id' => $userId,
                        'assignment_notes' => request()->input('reason'),
                    ]));
            }

            $booking->update(['driver_id' => $driverId, 'updated_user_id' => $userId]);
            $customerName = (string) ($booking->customer?->name ?? $booking->customer?->customer_name ?? 'Unknown Customer');
            foreach ($itemsNeedingAssignment as $item) {
                $item->update(['driver_id' => $driverId, 'updated_user_id' => $userId]);
                $this->assignmentService->createDriverAssignment([
                    'driver_id' => $driverId,
                    'booking_id' => $booking->id,
                    'booking_item_id' => $item->id,
                    'customer_name' => $customerName,
                    'service_type' => $item->serviceType?->name ?? 'Unknown Service',
                    'assigned_from' => $this->bookingDateTime($item->from_date, $item->from_time),
                    'assigned_to' => $this->bookingDateTime($item->to_date, $item->to_time),
                    'assigned_by' => $userId,
                    'created_user_id' => $userId,
                    'status' => $booking->status === 'confirmed' ? 'active' : 'pending_approval',
                    'requires_approval' => $booking->status !== 'confirmed' || (bool) $booking->requires_approval,
                ]);
            }
        });
    }

    private function changeBookingStatus($bookingId, $status, $userId, $reason): void
    {
        if (!in_array($status, ['draft', 'pending_approval', 'approved', 'confirmed', 'allocated', 'in_progress', 'completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'The requested booking status is invalid.']);
        }
        $this->updateBookingStatus((string) $bookingId, (string) $status, $reason, (string) $userId);
    }

    /**
     * Analyze vehicle availability in a group with enhanced conflict detection
     */
    private function analyzeVehicleAvailability($vehicleGroup, Carbon $fromDate, Carbon $toDate, ?string $excludeBookingId = null, bool $isPublic = false): array
    {
        $allVehicles = $vehicleGroup->vehicles
            ->where('is_active', true)
            ->where('status', 'active');
        $totalCount = $allVehicles->count();
        $availableCount = 0;
        $bookedCount = 0;
        $conflictCount = 0;
        $concurrentPossible = false;
        $overrideAvailable = false;
        $vehicleDetails = [];
        $publicBlockedIds = $isPublic
            ? $this->getPublicBlockedVehicleIds($allVehicles->pluck('id')->all(), $fromDate, $toDate)
            : [];

        foreach ($allVehicles as $vehicle) {
            $enhancedAvailability = [];
            if ($isPublic) {
                $conflicts = $vehicle->assignments
                    ->filter(fn($assignment) => !in_array($assignment->status, ['cancelled', 'completed'], true)
                        && (!$excludeBookingId || (string) $assignment->booking_id !== (string) $excludeBookingId)
                        && $assignment->assigned_from <= $toDate
                        && $assignment->assigned_to >= $fromDate
                        && $assignment->booking
                        && !in_array($assignment->booking->status, ['cancelled', 'completed'], true))
                    ->values();

                $blocked = isset($publicBlockedIds[(string) $vehicle->id]);
                $availabilityStatus = $blocked
                    ? 'blocked'
                    : (empty($conflicts) ? 'available' : ($vehicle->allowsConcurrentAssignments() ? 'available_concurrent' : 'booked'));
                $publicConflictDetails = [];
            } else {
                $enhancedAvailability = $this->assignmentService->getEnhancedVehicleAvailability(
                    $vehicle->id,
                    $fromDate,
                    $toDate,
                    $excludeBookingId
                );
                $conflicts = $enhancedAvailability['conflicts'];
                $availabilityStatus = $enhancedAvailability['availability_status'];
                $publicConflictDetails = null;
            }

            if (in_array($availabilityStatus, ['available', 'available_concurrent'], true)) {
                $availableCount++;
            } elseif (in_array($availabilityStatus, ['assigned', 'pending_assignment', 'conflicted', 'booked'], true)) {
                $bookedCount++;
            }

            if (!empty($conflicts)) {
                $conflictCount++;
            }

            if ($this->isConcurrentAssignmentPossible($vehicle, $conflicts)) {
                $concurrentPossible = true;
            }

            if ($this->isVehicleOverrideAllowed($vehicle, $conflicts)) {
                $overrideAvailable = true;
            }

            if ($isPublic) {
                continue;
            }

            $vehicleDetails[] = [
                'id' => $vehicle->id,
                'name' => $vehicle->title,
                'license_plate' => $vehicle->license_plate,
                'status' => $availabilityStatus,
                'conflicts' => $enhancedAvailability['conflicts'],
                'blocking_reasons' => $enhancedAvailability['enforcement']['blocking_reasons'] ?? [],
                'availability_warnings' => $enhancedAvailability['enforcement']['warnings'] ?? [],
                'can_override' => $this->isVehicleOverrideAllowed($vehicle, $conflicts),
                'concurrent_possible' => $this->isConcurrentAssignmentPossible($vehicle, $conflicts),
            ];
        }

        $capacityHoldingStatuses = array_values(array_diff(BookingLifecycleStatus::activeOperationalValues(), ['quotation_requested']));
        $unassignedReservations = BookingItem::query()
            ->where('vehicle_group_id', $vehicleGroup->id)
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->where('from_date', '<=', $toDate)
            ->where('to_date', '>=', $fromDate)
            ->where(function ($query) use ($toDate, $fromDate): void {
                $query->whereNull('vehicle_id')->orWhereNotExists(function ($assignment) use ($toDate, $fromDate): void {
                    $assignment->selectRaw('1')->from('vehicle_assignments as capacity_assignment')
                        ->whereColumn('capacity_assignment.booking_id', 'booking_items.booking_id')
                        ->whereColumn('capacity_assignment.vehicle_id', 'booking_items.vehicle_id')
                        ->whereNull('capacity_assignment.deleted_at')
                        ->where('capacity_assignment.assigned_from', '<=', $toDate)
                        ->where('capacity_assignment.assigned_to', '>=', $fromDate)
                        ->whereNotIn('capacity_assignment.status', ['cancelled', 'completed']);
                });
            })
            ->whereHas('booking', fn($query) => $query
                ->whereIn('status', $capacityHoldingStatuses)
                ->whereNull('deleted_at')
                ->when($excludeBookingId, fn($booking) => $booking->where('id', '!=', $excludeBookingId)))
            ->count();
        $availableCount = max(0, $availableCount - $unassignedReservations);
        $bookedCount += $unassignedReservations;

        return [
            'total_count' => $totalCount,
            'available_count' => $availableCount,
            'booked_count' => $bookedCount,
            'conflict_count' => $conflictCount,
            'concurrent_possible' => $concurrentPossible,
            'override_available' => $overrideAvailable,
            'vehicle_details' => $vehicleDetails,
        ];
    }

    /** Apply public maintenance and insurance blockers in bulk for a vehicle group. */
    private function getPublicBlockedVehicleIds(array $vehicleIds, Carbon $fromDate, Carbon $toDate): array
    {
        if (empty($vehicleIds)) {
            return [];
        }

        static $schema = null;
        $schema ??= [
            'maintenance_completed' => Schema::hasColumn('vehicle_maintenance_records', 'completed_date'),
            'maintenance_scheduled' => Schema::hasColumn('vehicle_maintenance_schedules', 'scheduled_date')
                ? 'scheduled_date'
                : 'next_due_date',
            'maintenance_status' => Schema::hasColumn('vehicle_maintenance_schedules', 'status'),
            'maintenance_completion' => Schema::hasColumn('vehicle_maintenance_schedules', 'estimated_completion_date'),
            'insurance_expiry' => Schema::hasColumn('vehicle_insurances', 'expiry_date') ? 'expiry_date' : 'end_date',
            'insurance_active' => Schema::hasColumn('vehicle_insurances', 'is_active'),
        ];

        $blocked = [];
        DB::table('vehicle_maintenance_records')
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('status', 'in_progress')
            ->when($schema['maintenance_completed'], fn($query) => $query->whereNull('completed_date'))
            ->distinct()->pluck('vehicle_id')->each(fn($id) => $blocked[(string) $id] = true);

        $scheduleDate = $schema['maintenance_scheduled'];
        DB::table('vehicle_maintenance_schedules')
            ->whereIn('vehicle_id', $vehicleIds)
            ->where($scheduleDate, '<=', $toDate->toDateString())
            ->when($schema['maintenance_status'], fn($query) => $query->where('status', 'scheduled'))
            ->when($schema['maintenance_completion'], fn($query) => $query->where(function ($inner) use ($fromDate) {
                $inner->whereNull('estimated_completion_date')
                    ->orWhere('estimated_completion_date', '>=', $fromDate->toDateString());
            }), fn($query) => $query->where($scheduleDate, '>=', $fromDate->toDateString()))
            ->distinct()->pluck('vehicle_id')->each(fn($id) => $blocked[(string) $id] = true);

        $expiryColumn = $schema['insurance_expiry'];
        $latestInsurance = DB::table('vehicle_insurances')
            ->whereIn('vehicle_id', $vehicleIds)
            ->when($schema['insurance_active'], fn($query) => $query->where('is_active', true))
            ->orderBy('vehicle_id')->orderByDesc($expiryColumn)
            ->get(['vehicle_id', $expiryColumn])
            ->unique('vehicle_id');

        foreach ($latestInsurance as $insurance) {
            if (
                !empty($insurance->{$expiryColumn})
                && Carbon::parse($insurance->{$expiryColumn})->endOfDay()->lt($toDate)
            ) {
                $blocked[(string) $insurance->vehicle_id] = true;
            }
        }

        return $blocked;
    }

    /**
     * Check if a booking can be overridden
     */
    private function canOverrideBooking($booking): bool
    {
        // Logic for determining if booking can be overridden
        // This could be based on booking status, customer type, priority, etc.
        return in_array($booking->status, ['pending', 'draft']) ||
            $booking->customer?->priority_level === 'low' ||
            $booking->created_at->diffInHours(now()) < 24;
    }

    /**
     * Get booking priority level
     */
    private function getBookingPriority($booking): string
    {
        // Determine priority based on various factors
        if ($booking->status === 'confirmed') {
            return 'high';
        }
        if ($booking->customer?->priority_level === 'premium') {
            return 'high';
        }
        if ($booking->status === 'pending') {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Determine group availability status
     */
    private function determineGroupAvailabilityStatus(int $availableCount, int $totalCount, int $conflictCount): string
    {
        if ($availableCount === $totalCount) {
            return 'fully_available';
        } elseif ($availableCount > 0) {
            return 'partially_available';
        } elseif ($conflictCount > 0) {
            return 'conflict_available';
        } else {
            return 'unavailable';
        }
    }

    /**
     * Get detailed driver conflicts with booking information
     */
    private function getDriverConflictsDetailed($driver, Carbon $fromDate, Carbon $toDate, ?string $excludeBookingId = null): array
    {
        $conflicts = [];

        // Query driver assignments with correct column names
        $driverAssignments = DriverAssignment::where('driver_id', $driver->id)
            ->join('bookings', 'driver_assignments.booking_id', '=', 'bookings.id')
            ->whereNull('bookings.deleted_at')
            ->where('bookings.is_active', true)
            ->whereNotIn('bookings.status', ['cancelled', 'completed'])
            ->when($excludeBookingId, function ($q) use ($excludeBookingId) {
                $q->where('bookings.id', '!=', $excludeBookingId);
            })
            ->where(function ($q) use ($fromDate, $toDate) {
                $q->whereBetween('driver_assignments.assigned_from', [$fromDate, $toDate])
                    ->orWhereBetween('driver_assignments.assigned_to', [$fromDate, $toDate])
                    ->orWhere(function ($inner) use ($fromDate, $toDate) {
                        $inner->where('driver_assignments.assigned_from', '<=', $fromDate)
                            ->where('driver_assignments.assigned_to', '>=', $toDate);
                    });
            })
            ->whereIn('driver_assignments.status', ['active', 'pending_approval'])
            ->where(function ($q) {
                $q->whereNull('driver_assignments.trip_phase')
                    ->orWhereNotIn('driver_assignments.trip_phase', ['completed', 'declined']);
            })
            ->select('driver_assignments.*', 'bookings.id as booking_id', 'bookings.status', 'bookings.customer_id')
            ->with(['booking.customer'])
            ->get();

        foreach ($driverAssignments as $assignment) {
            $booking = $assignment->booking;
            $customerName = trim((string) ($booking->customer?->first_name ?? '') . ' ' . (string) ($booking->customer?->last_name ?? ''));
            $overlapType = $this->determineOverlapType($fromDate, $toDate, $assignment->assigned_from, $assignment->assigned_to);
            $canOverride = $this->canOverrideBooking($booking);

            $conflicts[] = [
                'booking_id' => $booking->id,
                'customer_name' => $customerName !== '' ? $customerName : 'Unknown',
                'from' => $assignment->assigned_from->format('Y-m-d H:i'),
                'to' => $assignment->assigned_to->format('Y-m-d H:i'),
                'status' => $booking->status,
                'type' => $assignment->service_type ?? 'N/A',
                'overlap_type' => $overlapType,
                'can_override' => $canOverride,
                'priority' => $this->getBookingPriority($booking),
                'reason' => $canOverride ? 'Override possible with approval' : 'Firm booking conflict',
            ];
        }

        return $conflicts;
    }

    /**
     * Determine driver availability status
     */
    private function determineDriverAvailabilityStatus($driver, array $conflicts, Carbon $fromDate, Carbon $toDate): string
    {
        if (empty($conflicts)) {
            return 'available';
        }

        // Check if all conflicts can be overridden
        $allCanOverride = true;
        foreach ($conflicts as $conflict) {
            if (!$conflict['can_override']) {
                $allCanOverride = false;
                break;
            }
        }

        if ($allCanOverride) {
            return 'available_with_override';
        }

        return 'booked';
    }

    /**
     * Check if driver booking can be overridden
     */
    private function isDriverOverrideAllowed($driver, array $conflicts): bool
    {
        if (empty($conflicts)) {
            return true;
        }

        // Check if all conflicts allow override
        foreach ($conflicts as $conflict) {
            if (!$conflict['can_override']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Apply variable customizations to pricing calculations
     */
    protected function applyVariableCustomizations(array $customizations, array $params): array
    {
        $appliedCustomizations = [];
        $sessionId = $params['session_id'] ?? session()->getId();
        $bookingId = $params['booking_id'] ?? null;
        $vehicleGroupId = $params['vehicle_group_id'] ?? null;

        foreach ($customizations as $customization) {
            try {
                // Get vehicle_group_id from customization data or params
                $customizationGroupId = $customization['vehicle_group_id'] ?? $vehicleGroupId;

                // Store or update variable customization in database
                $customizationRecord = BookingVariableCustomization::updateOrCreate([
                    'session_id' => $sessionId,
                    'booking_id' => $bookingId,
                    'vehicle_group_id' => $customizationGroupId,
                    'variable_name' => $customization['variable_name'],
                ], [
                    'variable_type' => $customization['variable_type'] ?? $this->determineVariableType($customization['variable_name']),
                    'original_value' => $customization['original_value'] ?? 0,
                    'custom_value' => $customization['custom_value'],
                    'customization_reason' => $customization['reason'] ?? 'User customization',
                    'context' => $customization['context'] ?? 'base_pricing',
                    'metadata' => [
                        'rate_type' => $customization['rate_type'] ?? null,
                        'billing_type' => $customization['billing_type'] ?? null,
                        'model_type' => $customization['model_type'] ?? null,
                        'model_id' => $customization['model_id'] ?? null,
                    ],
                    'created_user_id' => Auth::id(),
                    'updated_user_id' => Auth::id(),
                ]);

                $appliedCustomizations[] = [
                    'id' => $customizationRecord->id,
                    'variable_name' => $customization['variable_name'],
                    'variable_type' => $customizationRecord->variable_type,
                    'original_value' => $customizationRecord->original_value,
                    'custom_value' => $customizationRecord->custom_value,
                    'rate_type' => $customizationRecord->metadata['rate_type'] ?? null,
                    'billing_type' => $customizationRecord->metadata['billing_type'] ?? null,
                    'change_percentage' => $customizationRecord->original_value > 0
                        ? (($customizationRecord->custom_value - $customizationRecord->original_value) / $customizationRecord->original_value * 100)
                        : 0,
                    'applied_at' => $customizationRecord->updated_at,
                ];
            } catch (\Exception $e) {
                Log::error('Failed to apply variable customization: ' . $e->getMessage(), [
                    'customization' => $customization,
                ]);
            }
        }

        return $appliedCustomizations;
    }

    /**
     * Determine variable type based on variable name
     */
    protected function determineVariableType(string $variableName): string
    {
        if (str_contains($variableName, 'slab_rate') || str_contains($variableName, 'base_rate')) {
            return 'slab_rate';
        }

        if (str_contains($variableName, 'rate_per_km') || str_contains($variableName, 'allowance') || str_contains($variableName, 'charges')) {
            return 'common_rate';
        }

        if (str_contains($variableName, 'addon_')) {
            return 'addon_rate';
        }

        return 'fixed_value';
    }

    /**
     * Calculate dynamic pricing with customizations and duration awareness
     */
    protected function calculateDynamicPricingWithCustomizations(array $params): array
    {
        $baseCurrency = $this->currencyService->getBookingBaseCurrency();
        // Apply variable customizations to calculation inputs if available
        $originalParams = $params;
        if (!empty($params['applied_customizations'])) {
            $params = $this->pricingVariableService->applyVariableCustomizations(
                $params,
                $params['applied_customizations'],
                'base_pricing'
            );
        }

        // Get base pricing calculations
        $basePricing = $this->calculateDynamicPricing($params);

        // Calculate original pricing without customizations for comparison
        $originalBasePricing = null;
        if (!empty($originalParams['applied_customizations'])) {
            $originalBasePricing = $this->calculateDynamicPricing($originalParams);
            if (!empty($originalParams['duration'])) {
                // Apply same duration calculations to original pricing
                $duration = $originalParams['duration'];
                $canRecalculateOriginalTotal = false;
                if (isset($originalBasePricing['breakdown']) && is_array($originalBasePricing['breakdown'])) {
                    foreach ($originalBasePricing['breakdown'] as &$item) {
                        $rateType = strtolower($item['rate_type'] ?? '');
                        if ($rateType === '') {
                            // Pricing formulas already returned the duration-adjusted total.
                            // Do not collapse it back to the unit/slab rate when the
                            // breakdown row has no explicit rate type metadata.
                            continue;
                        }

                        $canRecalculateOriginalTotal = true;
                        $originalAmount = $item['unit_amount'] ?? $item['amount'] ?? 0;
                        if (!isset($item['unit_amount'])) {
                            $item['unit_amount'] = $originalAmount;
                        }
                        $multiplier = 1;
                        if (str_contains($rateType, 'per_day') || str_contains($rateType, 'daily')) {
                            $multiplier = $duration['days'];
                            $item['amount'] = $originalAmount * $multiplier;
                        } elseif (str_contains($rateType, 'per_minute')) {
                            $multiplier = $duration['minutes'];
                            $item['amount'] = $originalAmount * $multiplier;
                        } elseif (str_contains($rateType, 'per_hour') || str_contains($rateType, 'hourly')) {
                            $multiplier = $duration['hours'];
                            $item['amount'] = $originalAmount * $multiplier;
                        } else {
                            $item['amount'] = $originalAmount;
                        }
                    }
                }
                if ($canRecalculateOriginalTotal) {
                    $originalBasePricing['total_amount'] = array_sum(array_column($originalBasePricing['breakdown'] ?? [], 'amount'));
                }
            }
        }

        // Apply duration multipliers to base pricing items
        if (!empty($params['duration'])) {
            $duration = $params['duration'];
            $canRecalculateBaseTotal = false;

            if (isset($basePricing['breakdown']) && is_array($basePricing['breakdown'])) {
                foreach ($basePricing['breakdown'] as &$item) {
                    $rateType = strtolower($item['rate_type'] ?? '');
                    if ($rateType === '') {
                        // The dynamic pricing formula has already applied duration.
                        // Without an explicit rate_type, this row should be treated
                        // as an already-final amount.
                        continue;
                    }

                    $canRecalculateBaseTotal = true;
                    $originalAmount = $item['unit_amount'] ?? $item['amount'] ?? 0;

                    // Store original unit amount if not already present
                    if (!isset($item['unit_amount'])) {
                        $item['unit_amount'] = $originalAmount;
                    }

                    // Apply duration multipliers based on rate type
                    $multiplier = 1;
                    $durationInfo = 'One-time';

                    if (str_contains($rateType, 'per_day') || str_contains($rateType, 'daily')) {
                        $multiplier = $duration['days'];
                        $durationInfo = $duration['days'] . ' days';
                        $item['amount'] = $originalAmount * $multiplier;
                    } elseif (str_contains($rateType, 'per_minute')) {
                        $multiplier = $duration['minutes'];
                        $durationInfo = $duration['minutes'] . ' minutes';
                        $item['amount'] = $originalAmount * $multiplier;
                    } elseif (str_contains($rateType, 'per_hour') || str_contains($rateType, 'hourly')) {
                        $multiplier = $duration['hours'];
                        $durationInfo = $duration['hours'] . ' hours';
                        $item['amount'] = $originalAmount * $multiplier;
                    } elseif (str_contains($rateType, 'flat_rate') || str_contains($rateType, 'fixed')) {
                        // No multiplication for flat rates
                        $item['amount'] = $originalAmount;
                        $durationInfo = 'Fixed rate';
                    } else {
                        // Default: treat as flat rate
                        $item['amount'] = $originalAmount;
                        $durationInfo = 'Fixed rate';
                    }

                    $item['duration_applied'] = $durationInfo;
                    $item['multiplier'] = $multiplier;
                    $item['calculation_detail'] = $multiplier > 1
                        ? "{$baseCurrency} {$originalAmount} × {$multiplier} = {$baseCurrency} {$item['amount']}"
                        : "{$baseCurrency} {$originalAmount} (fixed)";
                }
            }

            if ($canRecalculateBaseTotal) {
                // Recalculate only when breakdown rows explicitly carry duration-aware metadata.
                $basePricing['total_amount'] = array_sum(array_column($basePricing['breakdown'] ?? [], 'amount'));
            }
        }

        // Add original pricing for comparison if customizations were applied
        if ($originalBasePricing) {
            $basePricing['total_amount_without_customizations'] = $originalBasePricing['total_amount'];
        }

        return $basePricing;
    }

    /**
     * Check if a pricing item matches a variable customization
     */
    protected function matchesPricingItem(array $item, string $variableName, array $customization): bool
    {
        $itemComponent = strtolower($item['component'] ?? '');
        $itemDescription = strtolower($item['description'] ?? '');
        $variableName = strtolower($variableName);

        // Direct matches
        if (str_contains($itemComponent, $variableName) || str_contains($itemDescription, $variableName)) {
            return true;
        }

        // Slab rate matches
        if (str_contains($variableName, 'slab_rate') && str_contains($itemComponent, 'base_rate')) {
            return true;
        }

        // Common rate matches (rate_per_km, allowances, etc.)
        if ($customization['variable_type'] === 'common_rate') {
            $rateKey = str_replace(['common_rate_', '_rate_per_km', '_allowance'], '', $variableName);
            if (str_contains($itemComponent, $rateKey) || str_contains($itemDescription, $rateKey)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Calculate addons pricing with duration awareness
     */
    protected function calculateAddonsPricingWithDuration(array $selectedAddons, string $vehicleGroupId, array $duration, array $params): array
    {
        if (empty($selectedAddons)) {
            return [
                'addons' => [],
                'addons_total' => 0,
            ];
        }

        $addons = [];
        $addonsTotal = 0;
        $addonsTotalWithoutCustomizations = 0;
        $baseCurrency = $this->currencyService->getBookingBaseCurrency();
        $addonRecords = VehicleAddon::whereIn(
            'id',
            collect($selectedAddons)->pluck('id')->filter()->unique()->all()
        )->get()->keyBy('id');

        foreach ($selectedAddons as $selectedAddon) {
            try {
                $addon = $addonRecords->get($selectedAddon['id'] ?? null);
                if (!$addon) {
                    continue;
                }

                $dynamicPricing = data_get($addon->integration_settings, 'dynamic_pricing');
                $formula = is_array($dynamicPricing) ? ($dynamicPricing['formula'] ?? null) : null;
                $dynamicUnitPrice = null;
                $isDynamicPriced = is_string($formula) && trim($formula) !== '';
                if ($isDynamicPriced) {
                    $serviceType = $this->resolveCalculationServiceType(
                        $params['service_type_id'] ?? $params['service_type'] ?? null,
                        $params
                    );
                    $requiredServiceType = $dynamicPricing['service_type'] ?? null;
                    if ($requiredServiceType && strtolower((string) $requiredServiceType) === 'self_drive'
                        && !ServiceType::isSelfDriveType($serviceType?->type)) {
                        throw new \DomainException("Dynamic add-on {$addon->name} is only valid for self-drive bookings.");
                    }

                    $formulaVariables = array_filter(
                        (array) ($params['addon_pricing_scope'] ?? []),
                        static fn ($value) => is_numeric($value)
                    );
                    if (($dynamicPricing['slab_scope'] ?? null) === 'first_day') {
                        $formulaVariables['slab_rate'] = $this->resolveFirstApplicableSelfDriveSlabRate($params);
                    }
                    $dynamicUnitPrice = (new VehiclePricingCalculationDefinition())
                        ->evaluateAddonFormula($formula, $formulaVariables);
                    if (!is_numeric($dynamicUnitPrice) || $dynamicUnitPrice < 0) {
                        throw new \DomainException("Dynamic add-on {$addon->name} produced an invalid price.");
                    }
                }

                $quantity = $selectedAddon['quantity'] ?? 1;
                $customPrice = $dynamicUnitPrice ?? ($selectedAddon['custom_price'] ?? null);
                $priceWithoutCustomizations = 0;
                if ($customPrice !== $addon->amount) {
                    $unitPrice = $addon->amount;

                    // Get billing type from addon (per_day, per_hour, per_package)
                    $billingType = $addon->billing_type ?: match ($addon->pricing_type) {
                        'per_day' => 'per_day',
                        'per_hour' => 'per_hour',
                        default => 'per_package',
                    };

                    // Initialize variables
                    $basePrice = $unitPrice * $quantity;
                    $totalPrice = $basePrice;
                    $durationInfo = 'One-time';
                    $multiplier = 1;
                    $customizationId = null;

                    // Calculate total price based on billing type and duration
                    switch ($billingType) {
                        case 'per_day':
                            $multiplier = $duration['days'];
                            $totalPrice = $basePrice * $multiplier;
                            $durationInfo = $duration['days'] . ' days';
                            break;
                        case 'per_hour':
                            $multiplier = $duration['hours'];
                            $totalPrice = $basePrice * $multiplier;
                            $durationInfo = $duration['hours'] . ' hours';
                            break;
                        case 'per_package':
                        default:
                            $totalPrice = $basePrice;
                            $durationInfo = 'One-time';
                            break;
                    }

                    $priceWithoutCustomizations = $totalPrice;
                }

                // Use the amount field from VehicleAddon model (this is the unit price)
                $unitPrice = $customPrice ?? $addon->amount;

                // Get billing type from addon (per_day, per_hour, per_package)
                $billingType = $addon->billing_type ?: match ($addon->pricing_type) {
                    'per_day' => 'per_day',
                    'per_hour' => 'per_hour',
                    default => 'per_package',
                };

                // Initialize variables
                $basePrice = $unitPrice * $quantity;
                $totalPrice = $basePrice;
                $durationInfo = 'One-time';
                $multiplier = 1;
                $customizationId = null;

                // Calculate total price based on billing type and duration
                switch ($billingType) {
                    case 'per_day':
                        $multiplier = $duration['days'];
                        $totalPrice = $basePrice * $multiplier;
                        $durationInfo = $duration['days'] . ' days';
                        break;
                    case 'per_hour':
                        $multiplier = $duration['hours'];
                        $totalPrice = $basePrice * $multiplier;
                        $durationInfo = $duration['hours'] . ' hours';
                        break;
                    case 'per_package':
                    default:
                        $totalPrice = $basePrice;
                        $durationInfo = 'One-time';
                        break;
                }

                if ($isDynamicPriced) {
                    $priceWithoutCustomizations = $totalPrice;
                }

                $addonData = [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'billing_type' => $billingType,
                    'duration_info' => $durationInfo,
                    'multiplier' => $multiplier,
                    'total_price' => $totalPrice,
                    'is_custom_price' => !$isDynamicPriced && (!is_null($customPrice) || !is_null($customizationId)),
                    'original_price' => $dynamicUnitPrice ?? $addon->amount,
                    'price_without_customizations' => $priceWithoutCustomizations,
                    'customization_id' => $customizationId,
                    'calculation_detail' => $multiplier > 1
                        ? "{$baseCurrency} {$unitPrice} × {$quantity} × {$multiplier} = {$baseCurrency} {$totalPrice}"
                        : "{$baseCurrency} {$unitPrice} × {$quantity} = {$baseCurrency} {$totalPrice}",
                ];

                $addons[] = $addonData;
                $addonsTotal += $totalPrice;
                $addonsTotalWithoutCustomizations += $priceWithoutCustomizations;
            } catch (\Exception $e) {
                throw $e;
                Log::error("Error processing addon {$selectedAddon['id']}: " . $e->getMessage());

                continue;
            }
        }

        return [
            'addons' => $addons,
            'addons_total' => $addonsTotal,
            'addons_total_without_customizations' => $addonsTotalWithoutCustomizations,
        ];
    }

    private function resolveFirstApplicableSelfDriveSlabRate(array $params): float
    {
        $serviceType = $this->resolveCalculationServiceType(
            $params['service_type_id'] ?? $params['service_type'] ?? null,
            $params
        );
        if (!ServiceType::isSelfDriveType($serviceType?->type)) {
            throw new \DomainException('The first-day slab rate is only available for self-drive services.');
        }

        $slabQuery = VehiclePricingSlabDefinition::query()
            ->where('service_type_id', $serviceType->id)
            ->where('is_active', true)
            ->whereNotNull('min_days')
            ->where('min_days', '<=', 1)
            ->where(function ($query) {
                $query->whereNull('max_days')->orWhere('max_days', '>=', 1);
            })
            ->orderBy('min_days')
            ->orderBy('sort_order');
        $packageId = $params['service_package_id'] ?? $params['package_id'] ?? null;
        $slabQuery->where('service_package_id', $packageId);
        $slab = $slabQuery->first();
        if (!$slab) {
            throw new \DomainException('No active first-day slab is configured for this self-drive service.');
        }

        $rateQuery = VehicleGroupPricing::query()
            ->where('vehicle_group_id', $params['vehicle_group_id'])
            ->where('slab_definition_id', $slab->id)
            ->where('is_active', true)
            ->forOwner($params['owner_type'] ?? null, $params['owner_id'] ?? null)
            ->orderByRaw('CASE WHEN owner_type IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('priority');
        $rate = $rateQuery->value('rate');
        if (!is_numeric($rate) || (float) $rate <= 0) {
            throw new \DomainException('No first-day slab rate is configured for this self-drive vehicle group and pricing scope.');
        }

        return (float) $rate;
    }

    /**
     * Create vehicle and driver assignments for booking
     */
    protected function createBookingAssignments(
        Booking $booking,
        array $params,
        string $status = 'pending_approval',
        ?BookingItem $onlyBookingItem = null
    ): void
    {
        // Load relationships if not already loaded
        if (!$booking->relationLoaded('customer')) {
            $booking->load('customer');
        }
        if (!$booking->relationLoaded('bookingItems')) {
            $booking->load('bookingItems');
        }

        // Each trip owns its assignments. Create records for every canonical
        // booking item so management/tracking cannot borrow the first trip's
        // vehicle or driver.
        if (!$onlyBookingItem) {
            $bookingItems = $booking->bookingItems()->with('serviceType')->get();
            if ($bookingItems->count() > 1) {
                foreach ($bookingItems as $bookingItem) {
                    $this->createBookingAssignments($booking, $params, $status, $bookingItem);
                }

                return;
            }
        }

        $bookingItem = $onlyBookingItem ?? $booking->bookingItems()->with('serviceType')->first();
        if (!$bookingItem) {
            Log::warning("No booking items found for booking {$booking->id}. Skipping assignments.");

            return;
        }

        $customer = $booking->customer;

        // Get customer name - handle different possible field names
        $customerName = 'Unknown Customer';
        if ($customer) {
            $customerName = $customer->name ??
                $customer->customer_name ??
                $customer->full_name ??
                ($customer->first_name && $customer->last_name ?
                    "{$customer->first_name} {$customer->last_name}" :
                    'Unknown Customer');
        }

        $assignmentParams = [
            'booking_id' => $booking->id,
            'booking_item_id' => $bookingItem->id,
            'customer_name' => $customerName,
            'service_type' => $bookingItem->serviceType ? $bookingItem->serviceType->name : ($params['service_type'] ?? 'Unknown Service'),
            'assigned_from' => $this->bookingDateTime($bookingItem->from_date, $bookingItem->from_time),
            'assigned_to' => $this->bookingDateTime($bookingItem->to_date, $bookingItem->to_time),
            'assignment_type' => $this->determineAssignmentType($params),
            'status' => $status,
            'requires_approval' => false,
            'override_reasons' => $params['override_reasons'] ?? [],
            'assigned_by' => Auth::id() ?? ($params['assigned_by'] ?? ($params['created_user_id'] ?? null)),
            'created_user_id' => Auth::id() ?? ($params['assigned_by'] ?? ($params['created_user_id'] ?? null)),
        ];

        // Create vehicle assignment if vehicle is selected
        if ($bookingItem->vehicle_id) {
            try {
                $vehicleAssignmentParams = array_merge($assignmentParams, [
                    'vehicle_id' => $bookingItem->vehicle_id,
                ]);

                // Check for overlaps and set overlap details
                $vehicle = Vehicle::find($bookingItem->vehicle_id);
                if ($vehicle) {
                    $conflicts = $vehicle->getAssignmentConflicts($bookingItem->from_date, $bookingItem->to_date, $booking->id);
                    if (!empty($conflicts)) {
                        $vehicleAssignmentParams['overlap_type'] = 'concurrent';
                        $vehicleAssignmentParams['overlap_details'] = $conflicts;
                    }
                }

                $vehicleAssignment = $this->assignmentService->createVehicleAssignment($vehicleAssignmentParams);

                // Track assignment activity
                $this->logAssignmentActivity($booking, 'vehicle_assigned', [
                    'vehicle_id' => $bookingItem->vehicle_id,
                    'vehicle_name' => $vehicle->name ?? $vehicle->title ?? 'Unknown Vehicle',
                    'license_plate' => $vehicle->license_plate ?? null,
                    'assignment_id' => $vehicleAssignment->id,
                    'assignment_type' => $assignmentParams['assignment_type'],
                    'status' => $vehicleAssignment->status,
                    'requires_approval' => (bool) $vehicleAssignment->requires_approval,
                ]);
            } catch (\Exception $e) {
                Log::error('Vehicle assignment creation failed', [
                    'booking_id' => $booking->id,
                    'booking_item_id' => $bookingItem->id ?? null,
                    'vehicle_id' => $vehicleAssignmentParams['vehicle_id'] ?? null,
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
                // Re-throw so we can see the issue
                throw $e;
            }
        }

        // Create driver assignment if driver is selected and not self-driven
        if ($bookingItem->driver_id && !ServiceType::isSelfDriveType($bookingItem->serviceType?->type)) {
            try {
                $driverAssignmentParams = array_merge($assignmentParams, [
                    'driver_id' => $bookingItem->driver_id,
                    'hourly_rate' => $params['driver_hourly_rate'] ?? null,
                    'overtime_applicable' => $params['overtime_applicable'] ?? false,
                ]);

                // Check for driver conflicts
                $driver = Driver::find($bookingItem->driver_id);
                if ($driver) {
                    $conflicts = $driver->getAssignmentConflicts($bookingItem->from_date, $bookingItem->to_date, $booking->id);
                    if (!empty($conflicts)) {
                        $driverAssignmentParams['overlap_type'] = 'override'; // Drivers don't typically support concurrent
                        $driverAssignmentParams['overlap_details'] = $conflicts;
                        $driverAssignmentParams['requires_approval'] = true;
                    }
                }

                $driverAssignment = $this->assignmentService->createDriverAssignment($driverAssignmentParams);

                // Track assignment activity
                $this->logAssignmentActivity($booking, 'driver_assigned', [
                    'driver_id' => $bookingItem->driver_id,
                    'driver_name' => $driver->name ?? 'Unknown Driver',
                    'license_number' => $driver->license_number ?? $driver->license_no ?? null,
                    'assignment_id' => $driverAssignment->id,
                    'assignment_type' => $assignmentParams['assignment_type'],
                    'status' => $driverAssignment->status,
                    'requires_approval' => (bool) $driverAssignment->requires_approval,
                ]);
            } catch (\Exception $e) {
                Log::error('Driver assignment creation failed', [
                    'booking_id' => $booking->id,
                    'booking_item_id' => $bookingItem->id ?? null,
                    'driver_id' => $driverAssignmentParams['driver_id'] ?? null,
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
                // Re-throw so we can see the issue
                throw $e;
            }
        }
    }

    /**
     * Determine assignment type based on booking parameters
     */
    protected function determineAssignmentType(array $params): string
    {
        // Check if this is an override scenario
        if (!empty($params['override_reasons'])) {
            return 'override';
        }

        // Check if concurrent assignments are being created
        if (!empty($params['concurrent_assignments'])) {
            return 'concurrent';
        }

        return 'primary';
    }

    /**
     * Update booking assignments when vehicle/driver or dates change
     */
    protected function updateBookingAssignments(Booking $booking, array $params, Booking $original): void
    {
        // Close/end existing assignments if vehicle or driver changed
        if ($original->vehicle_id !== $booking->vehicle_id) {
            // End previous vehicle assignment
            if ($original->vehicle_id) {
                $vehicle = Vehicle::find($original->vehicle_id);
                VehicleAssignment::where('booking_id', $booking->id)
                    ->where('vehicle_id', $original->vehicle_id)
                    ->whereNull('actual_end')
                    ->get()->each(function (VehicleAssignment $assignment): void {
                        $assignment->update([
                        'actual_end' => now(),
                        'status' => 'completed',
                        'ended_by' => Auth::id(),
                        'end_reason' => 'vehicle_changed',
                        ]);
                    });

                // Log vehicle change
                $this->logAssignmentActivity($booking, 'vehicle_unassigned', [
                    'vehicle_id' => $original->vehicle_id,
                    'vehicle_name' => $vehicle->name ?? $vehicle->title ?? 'Unknown Vehicle',
                    'reason' => 'vehicle_changed',
                    'new_vehicle_id' => $booking->vehicle_id,
                ]);
            }
        }

        if ($original->driver_id !== $booking->driver_id) {
            // End previous driver assignment
            if ($original->driver_id) {
                $driver = Driver::find($original->driver_id);
                /** @var \Illuminate\Database\Eloquent\Collection<int, DriverAssignment> $previousAssignments */
                $previousAssignments = DriverAssignment::where('booking_id', $booking->id)
                    ->where('driver_id', $original->driver_id)
                    ->whereNull('actual_end')
                    ->get();
                $previousAssignments->each(function (DriverAssignment $assignment): void {
                        $assignment->update([
                        'actual_end' => now(),
                        'status' => 'completed',
                        'ended_by' => Auth::id(),
                        'end_reason' => 'driver_changed',
                        ]);
                    });

                // Log driver change
                $this->logAssignmentActivity($booking, 'driver_unassigned', [
                    'driver_id' => $original->driver_id,
                    'driver_name' => $driver->name ?? 'Unknown Driver',
                    'reason' => 'driver_changed',
                    'new_driver_id' => $booking->driver_id,
                ]);
            }
        }

        // Create new assignments for updated booking
        $this->createBookingAssignments($booking, $params, $booking->status === 'confirmed' ? 'active' : 'pending_approval');
    }

    /**
     * Enhanced vehicle selection with assignment details
     */
    public function selectVehicleWithAssignmentDetails(string $vehicleId, array $params): array
    {
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date']);
        $serviceType = $params['service_type'];
        $excludeBookingId = $params['exclude_booking_id'] ?? null;

        return $this->assignmentService->handleVehicleSelection(
            $vehicleId,
            $fromDate,
            $toDate,
            $serviceType,
            $excludeBookingId
        );
    }

    /**
     * Get alternative assignments when vehicle/driver conflicts exist
     */
    public function getAlternativeAssignments(array $params): array
    {
        $vehicleGroupId = $params['vehicle_group_id'];
        $fromDate = Carbon::parse($params['from_date']);
        $toDate = Carbon::parse($params['to_date']);
        $serviceType = $params['service_type'];
        $excludeBookingId = $params['exclude_booking_id'] ?? null;

        return $this->assignmentService->getAlternativeAssignments(
            $vehicleGroupId,
            $fromDate,
            $toDate,
            $serviceType,
            $excludeBookingId
        );
    }

    /**
     * Log assignment activity for tracking changes
     */
    protected function logAssignmentActivity(Booking $booking, string $action, array $metadata = []): void
    {
        try {
            // Use Spatie Activity Log if available
            if (class_exists('\Spatie\Activitylog\Models\Activity')) {
                $description = $this->getAssignmentActivityDescription($action, $metadata);

                activity()
                    ->performedOn($booking)
                    ->causedBy(Auth::user())
                    ->withProperties($metadata)
                    ->log($description);
            }

            // Also log to Laravel log for debugging
            Log::info("Assignment Activity: {$action} for booking {$booking->id}", [
                'action' => $action,
                'booking_id' => $booking->id,
                'metadata' => $metadata,
                'user_id' => Auth::id(),
                'timestamp' => now()->toISOString(),
            ]);
        } catch (\Exception $e) {
            // Don't let logging errors break the main flow
            Log::error('Failed to log assignment activity: ' . $e->getMessage(), [
                'action' => $action,
                'booking_id' => $booking->id,
                'metadata' => $metadata,
            ]);
        }
    }

    /**
     * Generate human-readable description for assignment activities
     */
    protected function getAssignmentActivityDescription(string $action, array $metadata): string
    {
        $user = Auth::user();
        $userName = $user ? $user->name : 'System';

        switch ($action) {
            case 'vehicle_assigned':
                $vehicleName = $metadata['vehicle_name'] ?? 'Unknown Vehicle';
                $licensePlate = $metadata['license_plate'] ?? '';
                $plateInfo = $licensePlate ? " ({$licensePlate})" : '';

                return "{$userName} assigned vehicle {$vehicleName}{$plateInfo} to booking";

            case 'driver_assigned':
                $driverName = $metadata['driver_name'] ?? 'Unknown Driver';
                $licenseNumber = $metadata['license_number'] ?? '';
                $licenseInfo = $licenseNumber ? " (License: {$licenseNumber})" : '';

                return "{$userName} assigned driver {$driverName}{$licenseInfo} to booking";

            case 'vehicle_unassigned':
                $vehicleName = $metadata['vehicle_name'] ?? 'Unknown Vehicle';
                $reason = $metadata['reason'] ?? 'unknown reason';

                return "{$userName} unassigned vehicle {$vehicleName} from booking (Reason: {$reason})";

            case 'driver_unassigned':
                $driverName = $metadata['driver_name'] ?? 'Unknown Driver';
                $reason = $metadata['reason'] ?? 'unknown reason';

                return "{$userName} unassigned driver {$driverName} from booking (Reason: {$reason})";

            case 'assignment_swap':
                return "{$userName} performed assignment swap for booking";

            case 'assignment_breakdown':
                return "{$userName} recorded breakdown for booking assignment";

            case 'assignment_approved':
                return "{$userName} approved assignment for booking";

            case 'assignment_conflict_resolved':
                return "{$userName} resolved assignment conflict for booking";

            default:
                return "{$userName} performed assignment action: {$action}";
        }
    }

    /**
     * Get comprehensive assignment history for a booking
     */
    public function getAssignmentHistory(string $bookingId): array
    {
        $history = [];

        try {
            // Get assignment-related activities from activity log
            if (class_exists('\Spatie\Activitylog\Models\Activity')) {
                $Activity = Activity::class;
                $activities = $Activity::query()
                    ->where('subject_type', Booking::class)
                    ->where('subject_id', $bookingId)
                    ->where(function ($query) {
                        $query->whereIn('description', [
                            'vehicle_assigned',
                            'driver_assigned',
                            'vehicle_unassigned',
                            'driver_unassigned',
                            'assignment_swap',
                            'assignment_breakdown',
                            'assignment_approved',
                            'assignment_conflict_resolved',
                        ])
                            ->orWhere('description', 'like', '%assigned%')
                            ->orWhere('description', 'like', '%vehicle%')
                            ->orWhere('description', 'like', '%driver%');
                    })
                    ->orderByDesc('created_at')
                    ->get();

                foreach ($activities as $activity) {
                    $history[] = [
                        'id' => (string) $activity->id,
                        'type' => 'assignment_activity',
                        'action' => $activity->description,
                        'description' => $activity->description,
                        'user_name' => optional($activity->causer)->name ?? 'System',
                        'user_id' => $activity->causer_id,
                        'created_at' => $activity->created_at->toISOString(),
                        'metadata' => $activity->properties ?? [],
                    ];
                }
            }

            // Get assignment records
            $vehicleAssignments = VehicleAssignment::where('booking_id', $bookingId)
                ->with(['vehicle', 'assignedBy'])
                ->orderByDesc('created_at')
                ->get();

            foreach ($vehicleAssignments as $assignment) {
                $history[] = [
                    'id' => (string) $assignment->id,
                    'type' => 'vehicle_assignment',
                    'action' => $assignment->status,
                    'description' => "Vehicle assignment: {$assignment->status}",
                    'user_name' => optional($assignment->assignedBy)->name ?? 'System',
                    'user_id' => $assignment->assigned_by,
                    'created_at' => $assignment->created_at->toISOString(),
                    'metadata' => [
                        'vehicle_id' => $assignment->vehicle_id,
                        'vehicle_name' => optional($assignment->vehicle)->name ?? optional($assignment->vehicle)->title,
                        'license_plate' => optional($assignment->vehicle)->license_plate,
                        'assignment_type' => $assignment->assignment_type,
                        'overlap_type' => $assignment->overlap_type,
                        'requires_approval' => $assignment->requires_approval,
                        'actual_start' => $assignment->actual_start?->toISOString(),
                        'actual_end' => $assignment->actual_end?->toISOString(),
                    ],
                ];
            }

            $driverAssignments = DriverAssignment::where('booking_id', $bookingId)
                ->with(['driver', 'assignedBy'])
                ->orderByDesc('created_at')
                ->get();

            foreach ($driverAssignments as $assignment) {
                $history[] = [
                    'id' => (string) $assignment->id,
                    'type' => 'driver_assignment',
                    'action' => $assignment->status,
                    'description' => "Driver assignment: {$assignment->status}",
                    'user_name' => optional($assignment->assignedBy)->name ?? 'System',
                    'user_id' => $assignment->assigned_by,
                    'created_at' => $assignment->created_at->toISOString(),
                    'metadata' => [
                        'driver_id' => $assignment->driver_id,
                        'driver_name' => optional($assignment->driver)->name,
                        'license_number' => optional($assignment->driver)->license_number ?? optional($assignment->driver)->license_no,
                        'assignment_type' => $assignment->assignment_type,
                        'overlap_type' => $assignment->overlap_type,
                        'requires_approval' => $assignment->requires_approval,
                        'actual_start' => $assignment->actual_start?->toISOString(),
                        'actual_end' => $assignment->actual_end?->toISOString(),
                    ],
                ];
            }

            // Sort by created_at descending
            usort($history, function ($a, $b) {
                return strtotime($b['created_at']) - strtotime($a['created_at']);
            });
        } catch (\Exception $e) {
            Log::error("Failed to get assignment history for booking {$bookingId}: " . $e->getMessage());
        }

        return $history;
    }

    /**
     * Save booking as a draft for later completion
     */
    public function saveBookingDraft(array $params): Booking
    {
        $this->assertCanOverrideTripPrices($params);
        $params = $this->normalizeCorporateEmployeeReferences($params);

        return DB::transaction(function () use ($params) {
            $bookingId = $params['booking_id'] ?? null;

            if ($bookingId) {
                $booking = Booking::findOrFail($bookingId);
                if ($booking->status !== 'draft') {
                    abort(409, 'Only an existing draft can be saved through the draft endpoint.');
                }
            } else {
                $booking = new Booking;
                if (method_exists(Booking::class, 'generateConfirmationNumber')) {
                    $booking->confirmation_number = Booking::generateConfirmationNumber();
                }
            }

            $booking->customer_id = $this->resolveBookingCustomerId($params, $booking);
            $booking->booking_date = $booking->booking_date ?? now();
            $booking->status = 'draft';
            $this->applyCorporateBookingFields($booking, $params);
            $this->applyPortalBookingSource($booking, $params);
            $this->assignCreatingStaffAsResponsible($booking);
            $this->applyBookingPaymentFields($booking, $params);

            // An incomplete draft may be saved before any trip or vehicle
            // group is selected. That is valid and is not a pricing failure.
            $pricing = [];
            if ($this->hasDraftPricingInputs($params)) {
                try {
                    $pricing = $this->calculatePricing($params);
                    $totals = $this->extractTotalsFromPricing($pricing);

                    $booking->pricing_snapshot = $totals['pricing_snapshot'];
                    $booking->base_amount = $totals['base_amount'];
                    $booking->addons_cost = $totals['addons_cost'];
                    $booking->discount_amount = $totals['discount_amount'];
                    $booking->total_estimated = $totals['total_estimated'];
                    $booking->total_actual = $totals['total_estimated'];
                } catch (\Exception $e) {
                    Log::warning('Pricing calculation failed during draft save: ' . $e->getMessage());
                }
            }

            $booking->workflow_step = 'draft';

            $existingWorkflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
            $booking->workflow_data = array_merge($existingWorkflowData, [
                'last_draft_save' => now()->toISOString(),
                'frontend_data' => $params,
            ]);
            $booking->workflow_data = $this->attachCorporateContactToWorkflowData(
                $booking->workflow_data,
                $params
            );

            $booking->save();

            // Handle booking items (trips)
            if (isset($params['booking_items']) && is_array($params['booking_items'])) {
                $existingBookingItems = BookingItem::withTrashed()
                    ->where('booking_id', $booking->id)
                    ->get()
                    ->keyBy(fn(BookingItem $item) => (string) $item->id);
                $retainedBookingItemIds = [];

                foreach ($params['booking_items'] as $itemData) {
                    $itemPricing = $pricing['items'][$itemData['id'] ?? ''] ?? $pricing;
                    $submittedItemId = !empty($itemData['id']) ? (string) $itemData['id'] : null;
                    $bookingItem = $this->createSingleGroupBookingItem(
                        $booking,
                        $itemData,
                        $itemPricing,
                        $submittedItemId ? $existingBookingItems->get($submittedItemId) : null
                    );
                    $retainedBookingItemIds[] = (string) $bookingItem->id;
                }

                $booking->bookingItems()
                    ->when(
                        $retainedBookingItemIds !== [],
                        fn($query) => $query->whereNotIn('id', $retainedBookingItemIds)
                    )
                    ->get()->each(fn (BookingItem $item) => $item->delete());
                $booking->unsetRelation('bookingItems');
            }

            return $booking->load(['customer', 'bookingItems']);
        });
    }

    public function createCallBookingInquiry(array $params, string $phoneCallId, string $actorUserId): array
    {
        return $this->createBookingInquiryFromSource($params, 'phone_call', $phoneCallId, $actorUserId);
    }

    public function createRespondIoBookingInquiry(array $params, string $eventId, string $actorUserId): array
    {
        return $this->createBookingInquiryFromSource($params, 'respond_io', $eventId, $actorUserId);
    }

    public function createCustomerBookingInquiry(array $params, string $actorUserId): array
    {
        return $this->createBookingInquiryFromSource($params, 'customer_profile', null, $actorUserId);
    }

    private function createBookingInquiryFromSource(array $params, string $sourceType, ?string $sourceId, string $actorUserId): array
    {
        [$booking, $created] = DB::transaction(function () use ($params, $sourceType, $sourceId, $actorUserId): array {
            if ($sourceType === 'phone_call') {
                $source = PhoneCall::query()->lockForUpdate()->findOrFail($sourceId);
                if ($source->booking_id) {
                    $existing = Booking::query()->whereKey($source->booking_id)->firstOrFail();
                    abort_unless(
                        data_get($existing->workflow_data, 'request_origin.phone_call_id') === (string) $source->id,
                        409,
                        'This call is already linked to a different booking.'
                    );

                    return [$existing, false];
                }
            } elseif ($sourceType === 'respond_io') {
                $source = IntegrationWebhookEvent::query()->where('provider', 'respond_io')
                    ->incomingMessage()->lockForUpdate()->findOrFail($sourceId);
                if ($source->linked_booking_id) {
                    $existing = Booking::query()->whereKey($source->linked_booking_id)->firstOrFail();
                    abort_unless(
                        data_get($existing->workflow_data, 'request_origin.respond_io_event_id') === (string) $source->id,
                        409,
                        'This message is already linked to a different booking.'
                    );

                    return [$existing, false];
                }
                abort_unless($source->status === 'received' && !$source->linked_inquiry_id, 409, 'This message has already been reviewed.');
            }

            $sourceCustomerId = $sourceType === 'phone_call' ? $source->customer_id : null;
            $customerId = $params['customer_id'] ?? $sourceCustomerId;
            abort_unless(
                $customerId && (!$sourceCustomerId || (string) $sourceCustomerId === (string) $customerId),
                422,
                'Use the customer already linked to this call, or link a customer before creating the request.'
            );
            abort_unless(Customer::query()->whereKey($customerId)->exists(), 422, 'Select a customer in this installation.');

            $items = $params['booking_items'] ?? [];
            abort_unless(is_array($items) && count($items) > 0, 422, 'Add at least one requested trip.');
            foreach ($items as $index => &$item) {
                $serviceTypeId = $item['service_type_id'] ?? $item['service_type'] ?? null;
                abort_unless(
                    $serviceTypeId && ServiceType::query()->whereKey($serviceTypeId)
                        ->where('is_active', true)->whereNull('deleted_at')->exists(),
                    422,
                    'Trip ' . ($index + 1) . ' must use an active service from this installation.'
                );
                $item['service_type_id'] = $serviceTypeId;
                unset($item['vehicle_id'], $item['driver_id'], $item['employee_id'], $item['specific_driver_id']);
            }
            unset($item);

            $params['customer_id'] = (string) $customerId;
            $params['booking_items'] = $items;
            $params['booking_source'] = 'internal';
            unset($params['vehicle_id'], $params['driver_id'], $params['employee_id'], $params['corporate_employee_id'], $params['specific_driver_id']);
            $createdFrom = match ($sourceType) {
                'phone_call' => 'call_center',
                'respond_io' => 'respond_io',
                default => 'internal',
            };
            $params['created_from'] = $createdFrom;
            unset($params['source_phone_call_id'], $params['source_respond_io_event_id'], $params['send_confirmation_sms'], $params['send_confirmation_emails']);

            $booking = $this->saveBookingDraft($params);
            $originKey = match ($sourceType) {
                'phone_call' => 'phone_call_id',
                'respond_io' => 'respond_io_event_id',
                default => null,
            };
            $origin = ['kind' => $sourceType];
            if ($originKey) {
                $origin[$originKey] = (string) $source->id;
            }
            $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
            $booking->forceFill([
                'status' => 'inquiry',
                'workflow_step' => 'inquiry',
                'confirmed' => false,
                'confirmed_at' => null,
                'confirmation_number' => null,
                'created_from' => $createdFrom,
                'workflow_data' => array_merge($workflowData, ['request_origin' => $origin, 'inquiry_created_by' => $actorUserId]),
                'updated_user_id' => $actorUserId,
            ])->save();
            $booking->bookingItems()->get()->each(function (BookingItem $item): void {
                $item->status = 'inquiry';
                $item->vehicle_id = null;
                $item->driver_id = null;
                $item->save();
            });
            BookingStatus::query()->create([
                'booking_id' => $booking->id,
                'old_status' => null,
                'new_status' => 'inquiry',
                'created_user_id' => $actorUserId,
                'updated_user_id' => $actorUserId,
            ]);
            $activityChannel = match ($sourceType) {
                'phone_call' => 'phone', 'respond_io' => 'chat', default => 'internal'
            };
            $sourceLabel = $sourceType === 'customer_profile' ? 'staff' : $sourceType;
            $sourceTitle = match ($sourceType) {
                'phone_call' => 'A booking request was created from a phone call.',
                'respond_io' => 'A booking request was created from Respond.io.',
                default => 'A staff member created a booking request from the customer profile.',
            };
            BookingActivity::query()->create([
                'booking_id' => $booking->id,
                'event_key' => 'booking_inquiry_created',
                'channel' => $activityChannel,
                'result_status' => 'completed',
                'source' => $sourceLabel,
                'title' => 'Booking request received',
                'detail' => $sourceTitle,
                'idempotency_key' => 'booking-inquiry-created:' . $booking->id,
                'meta' => array_filter([$originKey => $sourceId, 'actor_user_id' => $actorUserId], fn($value) => $value !== null),
                'event_at' => now(),
            ]);
            if ($sourceType === 'phone_call') {
                $source->forceFill(['customer_id' => $customerId, 'booking_id' => $booking->id, 'updated_user_id' => $actorUserId])->save();
            } elseif ($sourceType === 'respond_io') {
                $source->forceFill([
                    'linked_booking_id' => $booking->id,
                    'processed_by_user_id' => $actorUserId,
                    'processed_at' => now(),
                    'status' => 'processed',
                    'resolution_code' => 'booking_request',
                    'resolution_note' => 'A booking request was created from this Respond.io conversation.',
                ])->save();
                if ($source->external_conversation_id) {
                    IntegrationWebhookEvent::query()->conversationMessage()
                        ->where('connection_id', $source->connection_id)->where('id', '!=', $source->id)
                        ->where('external_conversation_id', $source->external_conversation_id)
                        ->where('status', 'received')->whereNull('linked_inquiry_id')->whereNull('linked_booking_id')
                        ->orderBy('id')->chunkById(100, function ($events) use ($booking, $actorUserId): void {
                            /** @var \Illuminate\Database\Eloquent\Collection<int, IntegrationWebhookEvent> $events */
                            foreach ($events as $event) {
                                /** @var IntegrationWebhookEvent $event */
                                $event->update([
                                    'linked_booking_id' => $booking->id,
                                    'status' => 'processed',
                                    'resolution_code' => 'booking_request',
                                    'processed_by_user_id' => $actorUserId,
                                    'processed_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        });
                }
            }

            return [$booking->fresh(['customer', 'bookingItems', 'serviceType', 'vehicleGroup']), true];
        }, 3);

        if ($created) {
            app(BookingResponsibilityService::class)->notifyBookingCreated($booking);
        }

        return ['booking' => $booking, 'duplicate' => !$created];
    }

    private function hasDraftPricingInputs(array $params): bool
    {
        return !empty($params['vehicle_group_id'])
            || !empty($params['vehicle_groups'])
            || !empty($params['vehicles'])
            || !empty($params['booking_items']);
    }

    private function prepareDraftForTransition(array $params): ?Booking
    {
        $bookingId = $params['booking_id'] ?? null;
        if (!$bookingId) {
            return null;
        }

        $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
        if ($booking->status !== 'draft') {
            abort(409, 'Only a draft booking can be submitted through the draft transition flow.');
        }

        return $this->saveBookingDraft($params);
    }

    public function requestBookingQuotation(array $params): Booking
    {
        return DB::transaction(function () use ($params) {
            $quotationItems = $params['booking_items'] ?? [];
            if (isset($params['quotation_options'])) {
                foreach ($quotationItems as $index => &$item) {
                    $item['metadata'] = array_merge($item['metadata'] ?? [], ['_quotation_trip_index' => $index]);
                    unset($item['metadata']['_quotation_vehicle_group_ids']);
                }
                unset($item);
                $params['booking_items'] = $quotationItems;
            }
            $booking = $this->saveBookingDraft($params);
            if (!str_starts_with((string) $booking->booking_number, 'QT')) {
                $booking->booking_number = Booking::generateQuotationNumber();
            }
            $booking->payment_status = 'not_required';
            $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];

            if (isset($params['quotation_options'])) {
                $sourceItems = $quotationItems;
                $persistedItems = $booking->bookingItems()->with('serviceType')->get()->keyBy(fn (BookingItem $item) => (string) data_get($item->metadata, '_quotation_trip_index'));
                $options = [];
                $seen = [];
                foreach ($params['quotation_options'] as $optionIndex => $inputOption) {
                    $groupIds = array_values(array_map('strval', $inputOption['vehicle_group_ids'] ?? []));
                    if (count($groupIds) !== count($sourceItems) || count(array_unique($groupIds)) < 1) {
                        throw ValidationException::withMessages([
                            'quotation_options' => 'Each vehicle choice must include one vehicle group for every trip.',
                        ]);
                    }
                    $fingerprint = implode('|', $groupIds);
                    if (isset($seen[$fingerprint])) {
                        throw ValidationException::withMessages(['quotation_options' => 'Vehicle choices must be different.']);
                    }
                    $seen[$fingerprint] = true;

                    $optionItems = [];
                    foreach ($sourceItems as $itemIndex => $sourceItem) {
                        $optionItem = $sourceItem;
                        $persisted = !empty($optionItem['id'])
                            ? $persistedItems->first(fn (BookingItem $candidate) => (string) $candidate->id === (string) $optionItem['id'])
                            : $persistedItems->get((string) $itemIndex);
                        abort_unless($persisted, 422, 'A trip in the quotation could not be matched to its saved booking item.');
                        $optionItem['id'] = (string) $persisted->id;
                        unset($optionItem['metadata']['_quotation_trip_index']);
                        $optionItem['vehicle_group_id'] = $groupIds[$itemIndex];
                        unset($optionItem['vehicle_id'], $optionItem['driver_id'], $optionItem['final_price'], $optionItem['price_adjustment_reason']);
                        $optionItems[] = $optionItem;
                    }
                    $optionParams = array_merge($params, ['booking_items' => $optionItems]);
                    unset($optionParams['quotation_options'], $optionParams['send_quotation_sms'], $optionParams['send_quotation_email']);
                    $pricing = $this->calculatePricing($optionParams);
                    $totals = $this->extractTotalsFromPricing($pricing);
                    abort_unless($totals['total_estimated'] > 0, 422, 'Every quotation choice must have a valid price.');
                    $groups = VehicleGroup::query()->whereIn('id', $groupIds)->get(['id', 'name'])->keyBy(fn ($group) => (string) $group->id);
                    abort_unless($groups->count() === count(array_unique($groupIds)), 422, 'One or more selected vehicle groups are invalid.');
                    foreach ($optionItems as $itemIndex => &$optionItem) {
                        $source = !empty($sourceItems[$itemIndex]['id'])
                            ? $persistedItems->first(fn (BookingItem $candidate) => (string) $candidate->id === (string) $sourceItems[$itemIndex]['id'])
                            : $persistedItems->get((string) $itemIndex);
                        abort_unless($source, 422, 'A trip in the quotation could not be matched to its saved booking item.');
                        $optionItem['id'] = (string) $source->id;
                    }
                    unset($optionItem);
                    $tripChoices = [];
                    foreach ($optionItems as $itemIndex => $optionItem) {
                        $source = !empty($sourceItems[$itemIndex]['id'])
                            ? $persistedItems->first(fn (BookingItem $candidate) => (string) $candidate->id === (string) $sourceItems[$itemIndex]['id'])
                            : $persistedItems->get((string) $itemIndex);
                        $tripChoices[] = [
                            'trip_number' => $itemIndex + 1,
                            'service_name' => (string) ($source->serviceType?->name ?? 'Trip'),
                            'vehicle_group_name' => (string) $groups[$groupIds[$itemIndex]]->name,
                            'from_date' => (string) ($source->getRawOriginal('from_date') ?? ''),
                            'from_time' => (string) ($source->from_time ?? ''),
                            'to_date' => (string) ($source->getRawOriginal('to_date') ?? ''),
                            'to_time' => (string) ($source->to_time ?? ''),
                            'pickup_location' => $source->pickup_location ?? [],
                            'dropoff_location' => $source->dropoff_location ?? [],
                            'route' => implode(' → ', array_values(array_filter([
                                data_get($source->pickup_location, 'address'),
                                ...collect(data_get($source->metadata, 'multi_route_stop_order', []))
                                    ->sortBy('route_order')->pluck('address')->all(),
                                data_get($source->dropoff_location, 'address'),
                            ]))),
                        ];
                    }
                    $options[] = [
                        'id' => (string) Str::uuid(),
                        'format_version' => 2,
                        'option_number' => count($options) + 1,
                        'vehicle_group_ids' => $groupIds,
                        'vehicle_group_names' => array_map(fn ($id) => (string) $groups[$id]->name, $groupIds),
                        'trip_choices' => $tripChoices,
                        'booking_items' => $optionItems,
                        'pricing' => $pricing,
                        'totals' => $totals,
                    ];
                }
                if (count($options) < 2) {
                    throw ValidationException::withMessages(['quotation_options' => 'Add at least two different vehicle choices.']);
                }
                $workflowData['quotation_options'] = $options;
                foreach (($workflowData['frontend_data']['booking_items'] ?? []) as &$frontendItem) {
                    unset($frontendItem['metadata']['_quotation_trip_index']);
                }
                unset($frontendItem);
                $booking->workflow_data = $workflowData;
                $booking->save();
                $this->applyQuotationOption($booking, $options[0], false);
                $booking->refresh();
            }

            if (!isset($params['quotation_options'])) {
                $this->snapshotQuotationDeposits($booking);
            }

            $booking->status = 'quotation_requested';
            $booking->workflow_step = 'quotation_requested';
            $booking->workflow_data = array_merge($workflowData, [
                'quotation_requested_at' => now()->toISOString(),
                'quotation_requested_by' => Auth::id(),
            ]);
            $booking->save();

            return $booking->fresh(['customer', 'bookingItems']);
        });
    }

    public function applyQuotationOption(Booking $booking, array $option, bool $pruneAlternatives = true): void
    {
        DB::transaction(function () use ($booking, $option, $pruneAlternatives): void {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $items = $option['booking_items'] ?? [];
            $pricing = $option['pricing'] ?? [];
            $existing = $locked->bookingItems()->get()->keyBy(fn (BookingItem $item) => (string) $item->id);
            $selectedIds = collect($items)->map(fn ($item) => (string) ($item['id'] ?? ''))->all();
            abort_unless(count($items) > 0 && count($selectedIds) === count(array_unique($selectedIds)), 409, 'This vehicle choice no longer matches the trips in the quotation.');
            $isCombinationOption = (int) ($option['format_version'] ?? 0) >= 2;
            if ($isCombinationOption) {
                abort_unless(count($items) === $existing->count() && collect($selectedIds)->every(fn ($id) => $existing->has($id)), 409, 'This vehicle choice no longer matches the trips in the quotation.');
            } elseif ($pruneAlternatives) {
                foreach ($existing as $id => $item) {
                    if (!in_array((string) $id, $selectedIds, true)) {
                        $item->delete();
                    }
                }
            }
            foreach ($items as $itemData) {
                $itemId = (string) ($itemData['id'] ?? '');
                $item = $existing->get($itemId);
                abort_unless($item, 409, 'A trip in this quotation could not be found.');
                $itemPricing = $pricing['items'][$itemId] ?? $pricing;
                $item->price_override_amount = null;
                $item->price_override_reason = null;
                $item->price_overridden_by = null;
                $item->price_overridden_at = null;
                $item->save();
                $this->createSingleGroupBookingItem($locked, $itemData, $itemPricing, $item);
            }
            $this->snapshotQuotationDeposits($locked);
            $totals = $option['totals'] ?? $this->extractTotalsFromPricing($pricing);
            $locked->pricing_snapshot = $totals['pricing_snapshot'] ?? $pricing;
            $locked->base_amount = $totals['base_amount'] ?? 0;
            $locked->addons_cost = $totals['addons_cost'] ?? 0;
            $locked->discount_amount = $totals['discount_amount'] ?? 0;
            $locked->tax_amount = $totals['tax_amount'] ?? 0;
            $locked->total_estimated = $totals['total_estimated'] ?? 0;
            $locked->total_actual = $locked->total_estimated;
            $locked->amount_to_pay = max(0, (float) $locked->total_estimated - (float) ($locked->amount_paid ?? 0));
            $locked->save();
        }, 3);
    }

    private function snapshotQuotationDeposits(Booking $booking): void
    {
        $booking->load(['bookingItems.serviceType', 'bookingItems.vehicleGroup']);
        foreach ($booking->bookingItems as $item) {
            $requiresDeposit = (bool) ($item->workflow_config_snapshot['requires_refundable_deposit']
                ?? $item->serviceType?->requires_refundable_deposit);
            $item->metadata = array_merge($item->metadata ?? [], [
                'requires_refundable_deposit' => $requiresDeposit,
                'refundable_deposit_lkr' => $requiresDeposit
                    ? max(0, (float) $item->vehicleGroup?->refundable_deposit) * max(1, (int) $item->quantity)
                    : 0,
            ]);
            $item->save();
        }
    }

    private function resolveBookingCustomerId(array $params, ?Booking $booking = null): ?string
    {
        $isCorporateBooking = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);
        $employeeUserId = $params['employee_id'] ?? null;

        if ($isCorporateBooking && is_string($employeeUserId) && trim($employeeUserId) !== '') {
            return $this->ensureCustomerForUser($employeeUserId);
        }

        $candidate = $params['customer_id'] ?? null;

        if (is_array($candidate)) {
            $candidate = $candidate['id'] ?? null;
        }

        if (is_string($candidate) && trim($candidate) !== '') {
            $customer = Customer::query()->whereKey($candidate)->first();
            if ($customer) {
                return (string) $customer->id;
            }

            throw ValidationException::withMessages([
                'customer_id' => 'Select a customer in this installation.',
            ]);
        }

        // Corporate drafts can legitimately be saved before a passenger is
        // selected. Retain a valid customer owner using the authenticated
        // corporate booker; a selected primary employee replaces this fallback.
        if ($isCorporateBooking && Auth::id()) {
            return $this->ensureCustomerForUser((string) Auth::id());
        }

        return $booking?->customer_id;
    }

    private function ensureCustomerForUser(string $userId): ?string
    {
        $user = User::find($userId);
        if (!$user) {
            return null;
        }

        $customer = Customer::firstOrCreate(
            ['user_id' => $userId],
            [
                'user_id' => $userId,
                'type' => 'business',
                'sub_type' => 'local',
                'category' => 'regular',
                'created_user_id' => Auth::id(),
                'updated_user_id' => Auth::id(),
            ]
        );

        return (string) $customer->id;
    }

    private function applyCorporateBookingFields(Booking $booking, array $params): void
    {
        $isCorporateBooking = filter_var($params['is_corporate_booking'] ?? false, FILTER_VALIDATE_BOOL);

        $booking->is_corporate_booking = $isCorporateBooking;

        if (!$isCorporateBooking) {
            $booking->corporate_account_id = null;
            $booking->corporate_department_id = null;
            $booking->corporate_division_id = null;
            $booking->employee_id = null;
            $booking->cost_center = null;
            $booking->project_code = null;

            return;
        }

        $booking->corporate_account_id = $params['corporate_account_id']
            ?? $params['corporate_id']
            ?? $booking->corporate_account_id;
        $booking->corporate_department_id = array_key_exists('corporate_department_id', $params)
            ? ($params['corporate_department_id'] ?: null)
            : $booking->corporate_department_id;
        $booking->corporate_division_id = array_key_exists('corporate_division_id', $params)
            ? ($params['corporate_division_id'] ?: null)
            : $booking->corporate_division_id;
        $booking->employee_id = array_key_exists('employee_id', $params)
            ? ($params['employee_id'] ?: null)
            : $booking->employee_id;
        $booking->cost_center = $params['cost_center'] ?? $booking->cost_center;
        $booking->project_code = $params['project_code'] ?? $booking->project_code;
    }

    /**
     * Source fields describe where a booking was created, independently of the
     * pricing context used by its service type.
     */
    private function applyPortalBookingSource(Booking $booking, array $params): void
    {
        $existingSource = strtolower(trim((string) $booking->booking_source));
        $publicSources = ['public', 'website', 'web', 'online', 'customer', 'customer_portal', 'guest'];
        $route = (string) (request()->route()?->uri() ?? '');
        $websiteTourCheckout = request()->routeIs('tours.drafts.booking');
        if (!$booking->booking_origin) {
            $booking->booking_origin = $websiteTourCheckout
                ? 'website'
                : (str_contains($route, 'customer-portal/bookings')
                ? 'customer_portal'
                : (str_contains($route, 'corporate/bookings') && !str_contains($route, 'admin/corporates')
                    ? 'corporate_portal'
                    : (str_contains($route, 'public/booking-flow') ? 'website' : 'staff')));
        }

        // Editing a booking that originated on the website must retain its channel.
        if (!$booking->is_corporate_booking && in_array($existingSource, $publicSources, true)) {
            return;
        }

        $booking->booking_source = $booking->is_corporate_booking ? 'corporate' : (in_array($booking->booking_origin, ['website', 'customer_portal'], true) ? 'public' : 'internal');
        $booking->created_from = match ($booking->booking_origin) {
            'website' => 'web',
            'customer_portal' => 'customer_portal',
            'corporate_portal' => 'corporate_portal',
            default => 'internal',
        };
        $booking->created_by_user_id ??= Auth::id();
        $booking->created_user_id ??= Auth::id();

        if (array_key_exists('booking_channel_id', $params)) {
            $channel = BookingChannel::query()
                ->whereKey($params['booking_channel_id'])
                ->where('is_active', true)
                ->first();
            abort_unless($channel !== null, 422, 'Select an active booking channel.');
            $booking->booking_channel_id = $channel->id;
        } elseif (!$booking->booking_channel_id) {
            $booking->booking_channel_id = BookingChannel::query()
                ->where('is_active', true)->where('is_default', true)->value('id');
        }
    }

    private function assignCreatingStaffAsResponsible(Booking $booking): void
    {
        if ($booking->booking_origin === 'staff' && !$booking->responsible_user_id) {
            $booking->responsible_user_id = $booking->created_by_user_id ?? Auth::id();
        }
    }

    private function applyBookingPaymentFields(Booking $booking, array $params): void
    {
        $bookingCurrency = strtoupper(trim((string) (
            $params['currency']
            ?? data_get($params, 'pricing_snapshot.currency')
            ?? data_get($params, 'pricing_snapshot.summary.currency')
            ?? $booking->currency
            ?? $this->currencyService->getBookingBaseCurrency()
        )));
        if ($bookingCurrency !== '') {
            $booking->currency = $bookingCurrency;
        }

        foreach ($this->resolveBookingPaymentFields($params, $booking) as $field => $value) {
            $booking->{$field} = $value;
        }
    }

    private function resolveBookingPaymentFields(array $params, ?Booking $booking = null): array
    {
        $isCorporateBooking = filter_var(
            $params['is_corporate_booking'] ?? $booking?->is_corporate_booking ?? false,
            FILTER_VALIDATE_BOOL
        );

        $hasExplicitPaymentMethod = array_key_exists('payment_collection_method', $params)
            || array_key_exists('payment_method', $params)
            || array_key_exists('payment_type', $params);
        $hasExplicitResponsibility = array_key_exists('payment_responsibility', $params);
        $isExplicitlyNonCorporate = array_key_exists('is_corporate_booking', $params) && !$isCorporateBooking;

        $rawMethod = $params['payment_collection_method']
            ?? $params['payment_method']
            ?? $params['payment_type']
            ?? ($isExplicitlyNonCorporate && !$hasExplicitPaymentMethod ? null : $booking?->payment_collection_method)
            ?? null;
        if (!$hasExplicitPaymentMethod && !$rawMethod) {
            $corporateId = $params['corporate_account_id'] ?? $booking?->corporate_account_id;
            $customerId = $params['customer_id'] ?? $booking?->customer_id;
            $rawMethod = $isCorporateBooking && $corporateId && Schema::hasColumn('corporates', 'default_payment_arrangement')
                ? Corporate::query()->whereKey($corporateId)->value('default_payment_arrangement')
                : ($customerId && Schema::hasColumn('customers', 'default_payment_arrangement')
                    ? Customer::query()->whereKey($customerId)->value('default_payment_arrangement')
                    : null);
        }
        if (!$hasExplicitPaymentMethod && !$rawMethod) {
            $serviceTypeId = $params['service_type_id'] ?? data_get($params, 'booking_items.0.service_type_id');
            if ($serviceTypeId) {
                $service = ServiceType::find($serviceTypeId);
                $rawMethod = ($service?->deposit_mode && $service->deposit_mode !== 'none' && (float) $service->deposit_value > 0)
                    ? 'deposit_then_balance'
                    : $service?->default_payment_arrangement;
            }
        }
        $method = $this->normalizePaymentCollectionMethod($rawMethod);

        $responsibility = $params['payment_responsibility']
            ?? ($isExplicitlyNonCorporate && !$hasExplicitResponsibility ? null : $booking?->payment_responsibility)
            ?? null;

        if (!in_array($responsibility, ['customer', 'corporate', 'company'], true)) {
            $responsibility = $isCorporateBooking ? 'corporate' : 'customer';
        }

        if (!$method) {
            $method = ($isCorporateBooking || $responsibility === 'corporate' || $responsibility === 'company')
                ? 'monthly_invoice'
                : 'account_credit';
        }

        if ($method === 'monthly_invoice' && !$isCorporateBooking && $responsibility !== 'company') {
            abort(422, 'Monthly invoice payment is only available for corporate or company-billed bookings.');
        }

        if ($method === 'monthly_invoice' && $responsibility === 'customer') {
            $responsibility = $isCorporateBooking ? 'corporate' : 'company';
        }
        if ($method === 'complimentary') {
            $responsibility = 'company';
        }

        $status = $params['payment_collection_status']
            ?? $booking?->payment_collection_status
            ?? null;

        if (!in_array($status, ['pending', 'partially_collected', 'driver_collected', 'online_paid', 'billable', 'invoiced', 'paid', 'failed', 'refunded'], true)) {
            $status = $method === 'monthly_invoice' ? 'billable' : 'pending';
        }

        $legacyPaymentStatus = match ($status) {
            'driver_collected', 'online_paid', 'paid' => 'paid',
            'partially_collected' => 'partially_paid',
            'failed' => 'failed',
            'refunded' => 'refunded',
            default => match ($method) {
                    'monthly_invoice' => 'corporate_account',
                    'account_credit' => 'credit_terms',
                    'pay_at_end' => 'due_at_hire_end',
                    'advance_then_balance', 'deposit_then_balance' => 'advance_due',
                    'complimentary' => 'waived',
                    default => 'collection_due',
                },
        };

        return [
            'payment_responsibility' => $responsibility,
            'payment_collection_method' => $method,
            'payment_collection_status' => $status,
            'payment_method' => $method,
            'payment_type' => match ($method) {
                'cash_to_driver' => 'cash',
                'monthly_invoice' => 'corporate',
                'online' => 'online',
                default => $method,
            },
            'payment_status' => $legacyPaymentStatus,
            'payment_arrangement_status' => match ($method) {
                'monthly_invoice' => 'corporate_credit',
                'account_credit' => 'customer_credit',
                'pay_at_end' => 'due_at_hire_end',
                'advance_then_balance' => 'advance_then_balance',
                'deposit_then_balance' => 'deposit_then_balance',
                'online' => 'online_payment',
                'card' => 'card_payment',
                'bank_transfer' => 'bank_transfer',
                'other' => 'office_payment',
                'complimentary' => 'complimentary',
                default => 'driver_collection',
            },
            'customer_settlement_status' => !$isCorporateBooking && $method === 'account_credit' ? 'open' : 'not_applicable',
            'corporate_settlement_status' => $isCorporateBooking && $method === 'monthly_invoice' ? 'open' : 'not_applicable',
            'driver_collection_status' => in_array($method, ['cash_to_driver', 'pay_at_end', 'advance_then_balance', 'deposit_then_balance'], true) ? 'collection_due' : 'not_required',
            'invoice_status' => $method === 'monthly_invoice' ? 'pending_issue' : 'not_required',
            'amount_to_pay' => $params['amount_to_pay'] ?? $booking?->amount_to_pay ?? null,
        ];
    }

    private function normalizePaymentCollectionMethod(mixed $method): ?string
    {
        if (!is_string($method) || trim($method) === '') {
            return null;
        }

        return match (strtolower(trim($method))) {
            'cash', 'cash_to_driver', 'driver_cash', 'pay_to_driver' => 'cash_to_driver',
            'online', 'webxpay', 'credit_card', 'debit_card', 'card_online', 'stripe', 'paypal' => 'online',
            'corporate', 'credit', 'monthly_invoice', 'invoice', 'company_billing' => 'monthly_invoice',
            'advance_then_balance', 'advance' => 'advance_then_balance',
            'deposit_then_balance', 'deposit' => 'deposit_then_balance',
            'pay_at_end', 'end_of_hire' => 'pay_at_end',
            'account_credit', 'customer_credit', 'customer_account' => 'account_credit',
            'bank', 'bank_transfer' => 'bank_transfer',
            'card' => 'card',
            'complimentary', 'waived', 'free' => 'complimentary',
            'other' => 'other',
            default => null,
        };
    }

    private function extractCorporateContactPayload(array $params): ?array
    {
        $contact = $params['corporate_contact'] ?? null;

        if (is_string($contact)) {
            $decoded = json_decode($contact, true);
            $contact = is_array($decoded) ? $decoded : null;
        }

        if (!is_array($contact)) {
            return null;
        }

        $normalized = array_filter([
            'name' => trim((string) ($contact['name'] ?? '')) ?: null,
            'email' => trim((string) ($contact['email'] ?? '')) ?: null,
            'phone' => trim((string) ($contact['phone'] ?? '')) ?: null,
        ], fn($value) => $value !== null && $value !== '');

        return !empty($normalized) ? $normalized : null;
    }

    private function attachCorporateContactToWorkflowData(array $workflowData, array $params): array
    {
        $contact = $this->extractCorporateContactPayload($params);

        if ($contact !== null) {
            $workflowData['corporate_contact'] = $contact;

            return $workflowData;
        }

        if (array_key_exists('corporate_contact', $params)) {
            unset($workflowData['corporate_contact']);
        }

        return $workflowData;
    }

    private function extractCorporateContactFromWorkflowData(Booking $booking): ?array
    {
        $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
        $contact = $workflowData['corporate_contact'] ?? null;

        return is_array($contact) ? $contact : null;
    }

    /**
     * Load an existing booking draft
     */
    public function loadBookingDraft(string $draftId): Booking
    {
        return Booking::with(['customer', 'bookingItems', 'bookingItems.vehicle', 'bookingItems.driver', 'bookingItems.serviceType', 'bookingItems.vehicleGroup'])
            ->where('status', 'draft')
            ->findOrFail($draftId);
    }
}
