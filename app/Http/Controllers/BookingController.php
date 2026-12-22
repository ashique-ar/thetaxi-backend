<?php

namespace App\Http\Controllers;

use App\Services\BookingFlowService;
use App\Services\CurrencyService;
use App\Services\DiscountService;
use App\Services\MailDispatchService;
use App\Services\PublicInquirySpamProtection;
use App\Services\WebsiteSettingsService;
use App\Support\InstallationCacheKey;
use App\Models\Booking\BookingItem;
use App\Models\BookingSearch;
use App\Models\BookingFormTab;
use App\Models\PromoCode;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Service\ServiceType;
use App\Http\Requests\BookingSearchRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\Service\ServicePackage;

class BookingController extends Controller
{
    protected BookingFlowService $bookingFlowService;
    protected CurrencyService $currencyService;
    protected DiscountService $discountService;
    protected MailDispatchService $mailDispatchService;
    protected PublicInquirySpamProtection $spamProtection;
    protected WebsiteSettingsService $websiteSettingsService;

    public function __construct(
        BookingFlowService $bookingFlowService,
        CurrencyService $currencyService,
        DiscountService $discountService,
        MailDispatchService $mailDispatchService,
        PublicInquirySpamProtection $spamProtection,
        WebsiteSettingsService $websiteSettingsService
    ) {
        $this->bookingFlowService = $bookingFlowService;
        $this->currencyService = $currencyService;
        $this->discountService = $discountService;
        $this->mailDispatchService = $mailDispatchService;
        $this->spamProtection = $spamProtection;
        $this->websiteSettingsService = $websiteSettingsService;
    }

    /**
     * Handle booking search request
     * Maps frontend service type code to ServiceType and calls BookingFlowService
     */
    public function search(BookingSearchRequest $request)
    {
        if (
            in_array($request->input('service_type'), ['point_to_point', 'point-to-point'], true)
            && !filter_var($this->websiteSettingsService->get('point_to_point_enabled', true), FILTER_VALIDATE_BOOL)
        ) {
            abort(404);
        }

        try {
            // Get or create session ID for this search
            $sessionId = $this->getOrCreateSessionId();

            // Map frontend service type code to backend ServiceType
            $frontendService = $request->input('service_type');
            $serviceType = $this->resolveServiceType($frontendService);

            if (!$serviceType) {
                Log::warning('Service type not found for frontend service', [
                    'frontend_service' => $frontendService,
                    'request_data' => $request->all()
                ]);

                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Service type not configured. Please contact support.');
            }

            // Transform frontend request data to BookingFlowService format
            $searchParams = $this->transformSearchParams($request->all(), $serviceType, $frontendService);

            // if (in_array($frontendService, ['self_drive', 'with_driver'], true) && empty($searchParams['rental_mode'])) {
            //     $searchParams['rental_mode'] = $frontendService;
            // }

            // Get package - either from request or default to first active package for service type
            $packageId = $request->input('package_id') ?? $request->input('service_package_id');
            if ($packageId) {
                $selectedPackage = $serviceType->packages()->find($packageId);

                if (!$selectedPackage) {
                    $selectedPackage = ServicePackage::query()
                        ->where('id', $packageId)
                        ->where('is_active', true)
                        ->whereHas('serviceType', function ($query) use ($serviceType) {
                            $query->where('code', $serviceType->code);
                        })
                        ->first();
                }

                $searchParams['package_type'] = $selectedPackage?->toArray();
            } else {
                $packages = $serviceType->packages()->where('is_active', true)->limit(2)->get();
                if ($packages->isEmpty()) {
                    $pricingServiceType = ServiceType::publicContext()->where('code', $serviceType->code)->first();
                    $packages = $pricingServiceType?->packages()->where('is_active', true)->limit(2)->get() ?? collect();
                }
                if ($packages->count() === 1) {
                    $searchParams['package_type'] = $packages->first()->toArray();
                    $searchParams['package_id'] = $packages->first()->id;
                }
            }
            if ($packageId && empty($searchParams['package_id'])) {
                $searchParams['package_id'] = $packageId;
            }
            $searchParams['service_package_id'] = data_get($searchParams, 'package_type.id');

            $searchContextId = Str::uuid()->toString();
            $searchContexts = session('public_search_contexts', []);
            $searchContexts[$searchContextId] = [
                'search_params' => $searchParams,
                'search_timestamp' => now(),
                'pricing_context' => session('pricing_context'),
                'frontend_service' => $frontendService,
                'backend_service_type_id' => $serviceType->id,
            ];
            session()->put('public_search_contexts', $searchContexts);

            // Store search params and context in session for results page
            session()->put('current_search_params', $searchParams);
            session()->forget('public_vehicle_search_pricing');
            session()->put('search_timestamp', now());
            session()->put('session_id', $sessionId);
            session()->put('backend_service_type_id', $serviceType->id);
            session()->put('frontend_service', $frontendService);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'results_url' => route('search', ['id' => $searchContextId]),
                    'message' => 'Search details validated successfully.',
                ]);
            }

            // Redirect to search results page
            return redirect()->route('search', ['id' => $searchContextId])
                ->with('success', 'Search completed! Here are the available vehicles for your journey.');

        } catch (\Exception $e) {
            Log::error('Error in booking search', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all()
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'An error occurred while processing your search. Please try again.');
        }
    }

    /**
     * Resolve frontend service type code to ServiceType model
     * Maps frontend codes: airport_transfers, point_to_point, ride_now, wedding_hire, corporate
     */
    protected function resolveServiceType(string $code): ?ServiceType
    {
        $identifierColumn = Str::isUuid($code) ? 'id' : 'code';
        $serviceTypeQuery = ServiceType::publicContext()
            ->where($identifierColumn, $code)
            ->where('is_active', true);
        app(\App\Services\WebsiteSettingsService::class)->scopeVisibleServiceTypes($serviceTypeQuery);
        $serviceType = $serviceTypeQuery->first();

        if ($serviceType) {
            return $serviceType;
        }

        $candidateCodes = [];

        $tab = BookingFormTab::query()
            ->where('code', $code)
            ->where('enabled', true)
            ->first();

        if ($tab?->service_type_code) {
            $candidateCodes[] = $tab->service_type_code;
        }

        $fallbackMap = [
            'wedding' => ['wedding_hire', 'day_rental'],
            'wedding_hire' => ['wedding_hire', 'day_rental'],
            'corporate_transport' => ['corporate'],
        ];

        if (isset($fallbackMap[$code])) {
            $candidateCodes = array_merge($candidateCodes, $fallbackMap[$code]);
        }

        $candidateCodes = array_values(array_unique(array_filter($candidateCodes)));
        if (empty($candidateCodes)) {
            return null;
        }

        $candidateServiceTypeQuery = ServiceType::publicContext()
            ->whereIn('code', $candidateCodes)
            ->where('is_active', true);
        app(\App\Services\WebsiteSettingsService::class)->scopeVisibleServiceTypes($candidateServiceTypeQuery);
        $candidateServiceTypes = $candidateServiceTypeQuery->get()
            ->keyBy('code');

        foreach ($candidateCodes as $candidateCode) {
            if ($candidateServiceTypes->has($candidateCode)) {
                return $candidateServiceTypes->get($candidateCode);
            }
        }

        return null;
    }


    /**
     * Transform frontend search parameters to BookingFlowService format
     * Handles field mapping for different service types
     */
    protected function transformSearchParams(
        array $requestData,
        ServiceType $serviceType,
        ?string $frontendServiceCode = null
    ): array
    {
        $params = [
            'service_type' => $serviceType->id,
            'service_type_id' => $serviceType->id,
            'service_type_code' => $serviceType->code,
            'service_type_context' => 'public',
            'page' => 1,
            'per_page' => 50,
        ];

        // Handle different frontend service types by code
        $code = $frontendServiceCode ?: $serviceType->code;

        switch ($code) {
            case 'airport_transfers':
                $params['from_date'] = Carbon::parse($requestData['date'])->format('Y-m-d');
                $params['to_date'] = Carbon::parse($requestData['date'])->format('Y-m-d');
                $params['from_time'] = $requestData['time'] ?? '00:00';
                $params['to_time'] = $requestData['time'] ?? '00:00';
                $params['pickup_location'] = $this->formatLocation($requestData, 'pickup');
                $params['dropoff_location'] = $this->formatLocation($requestData, 'dropoff');
                $params['transfer_type'] = $requestData['transfer_type'] ?? 'from-airport';

                // Append (Airport) label based on transfer direction
                if ($params['transfer_type'] === 'from-airport' && !empty($params['pickup_location']['address'])) {
                    $params['pickup_location']['address'] .= ' (Airport)';
                } elseif ($params['transfer_type'] === 'to-airport' && !empty($params['dropoff_location']['address'])) {
                    $params['dropoff_location']['address'] .= ' (Airport)';
                }


                break;

            case 'point_to_point':
                $fromDate = Carbon::parse($requestData['date']);
                // Default to same date if no return date provided (1 day booking)
                $toDate = isset($requestData['return_date'])
                    ? Carbon::parse($requestData['return_date'])
                    : $fromDate->copy();

                $params['from_date'] = $fromDate->format('Y-m-d');
                $params['to_date'] = $toDate->format('Y-m-d');
                $params['from_time'] = $requestData['time'] ?? '00:00';
                $params['to_time'] = $requestData['return_time'] ?? $requestData['time'] ?? '00:00';
                $params['pickup_location'] = $this->formatLocation($requestData, 'pickup');
                $params['dropoff_location'] = $this->formatLocation($requestData, 'dropoff');
                break;

            case 'ride_now':
                $formConfig = $this->resolveServiceFormConfiguration($serviceType);
                $fieldMappings = $formConfig['field_mappings'] ?? [];
                $usesDropoffTime = $formConfig['uses_dropoff_time'] ?? true;

                $pickupDateRaw = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_date'),
                    ['pickup_date', 'date', 'from_date']
                );
                $pickupTime = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_time'),
                    ['pickup_time', 'time', 'from_time'],
                    '00:00'
                );

                $pickupDate = $this->parseDateValue($pickupDateRaw, now());
                $params['from_date'] = $pickupDate->format('Y-m-d');
                $params['from_time'] = $pickupTime;

                if ($usesDropoffTime) {
                    $dropoffDateRaw = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_date'),
                        ['dropoff_date', 'to_date', 'pickup_date', 'date', 'from_date']
                    );
                    $dropoffTime = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_time'),
                        ['dropoff_time', 'to_time', 'pickup_time', 'time', 'from_time'],
                        $pickupTime ?: '00:00'
                    );
                    $dropoffDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
                    $params['to_date'] = $dropoffDate->format('Y-m-d');
                    $params['to_time'] = $dropoffTime ?: ($pickupTime ?: '00:00');
                } else {
                    $params['to_date'] = $pickupDate->format('Y-m-d');
                    $params['to_time'] = $pickupTime ?: '00:00';
                }

                $params['pickup_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.pickup_location'),
                    'pickup'
                );
                $params['dropoff_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.dropoff_location'),
                    'dropoff'
                );
                $this->applyConfiguredRouteMode($params, $requestData, $formConfig);

                $params['package_type'] = $requestData['package_type'] ?? 'multi-day';

                // Handle return trip data
                if (!empty($requestData['is_return_trip'])) {
                    $params['is_return_trip'] = true;
                    // Parse return date (handle both DD/MM/YYYY and Y-m-d formats)
                    $returnDateStr = $requestData['return_date'] ?? null;
                    if ($returnDateStr) {
                        if (preg_match('/^\\d{2}\\/\\d{2}\\/\\d{4}$/', $returnDateStr)) {
                            $params['return_date'] = Carbon::createFromFormat('d/m/Y', $returnDateStr)->format('Y-m-d');
                        } else {
                            $params['return_date'] = Carbon::parse($returnDateStr)->format('Y-m-d');
                        }
                    } else {
                        $params['return_date'] = $pickupDate->format('Y-m-d');
                    }
                    $params['return_time'] = $requestData['return_time'] ?? '12:00';
                }
                break;
            case 'day_rental':
                                $formConfig = $this->resolveServiceFormConfiguration($serviceType);
                $fieldMappings = $formConfig['field_mappings'] ?? [];
                $usesDropoffTime = $formConfig['uses_dropoff_time'] ?? true;

                $pickupDateRaw = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_date'),
                    ['pickup_date', 'date', 'from_date']
                );
                $pickupTime = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_time'),
                    ['pickup_time', 'time', 'from_time'],
                    '00:00'
                );
                $pickupDate = $this->parseDateValue($pickupDateRaw, now());

                $params['from_date'] = $pickupDate->format('Y-m-d');
                $params['from_time'] = $pickupTime;

                if ($usesDropoffTime) {
                    $dropoffDateRaw = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_date'),
                        ['dropoff_date', 'to_date', 'pickup_date', 'date', 'from_date']
                    );
                    $dropoffTime = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_time'),
                        ['dropoff_time', 'to_time', 'pickup_time', 'time', 'from_time'],
                        $pickupTime ?: '00:00'
                    );
                    $dropoffDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
                    $params['to_date'] = $dropoffDate->format('Y-m-d');
                    $params['to_time'] = $dropoffTime ?: ($pickupTime ?: '00:00');
                } else {
                    $params['to_date'] = $pickupDate->format('Y-m-d');
                    $params['to_time'] = $pickupTime ?: '00:00';
                }

                $params['pickup_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.pickup_location'),
                    'pickup'
                );
                $params['dropoff_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.dropoff_location'),
                    'dropoff'
                );
                $this->applyConfiguredRouteMode($params, $requestData, $formConfig);

                $params['package_type'] = $requestData['package_type'] ?? 'multi-day';
                break;
            case 'self_drive':
                                $formConfig = $this->resolveServiceFormConfiguration($serviceType);
                $fieldMappings = $formConfig['field_mappings'] ?? [];
                $usesDropoffTime = $formConfig['uses_dropoff_time'] ?? true;

                $pickupDateRaw = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_date'),
                    ['pickup_date', 'date', 'from_date']
                );
                $pickupTime = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_time'),
                    ['pickup_time', 'time', 'from_time'],
                    '00:00'
                );
                $pickupDate = $this->parseDateValue($pickupDateRaw, now());

                $params['from_date'] = $pickupDate->format('Y-m-d');
                $params['from_time'] = $pickupTime;

                if ($usesDropoffTime) {
                    $dropoffDateRaw = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_date'),
                        ['dropoff_date', 'to_date', 'pickup_date', 'date', 'from_date']
                    );
                    $dropoffTime = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_time'),
                        ['dropoff_time', 'to_time', 'pickup_time', 'time', 'from_time'],
                        $pickupTime ?: '00:00'
                    );
                    $dropoffDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
                    $params['to_date'] = $dropoffDate->format('Y-m-d');
                    $params['to_time'] = $dropoffTime ?: ($pickupTime ?: '00:00');
                } else {
                    $params['to_date'] = $pickupDate->format('Y-m-d');
                    $params['to_time'] = $pickupTime ?: '00:00';
                }

                $params['pickup_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.pickup_location'),
                    'pickup'
                );
                $params['dropoff_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.dropoff_location'),
                    'dropoff'
                );
                $this->applyConfiguredRouteMode($params, $requestData, $formConfig);

                $params['package_type'] = $requestData['package_type'] ?? 'multi-day';
                break;
            case 'with_driver':
                $formConfig = $this->resolveServiceFormConfiguration($serviceType);
                $fieldMappings = $formConfig['field_mappings'] ?? [];
                $usesDropoffTime = $formConfig['uses_dropoff_time'] ?? true;

                $pickupDateRaw = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_date'),
                    ['pickup_date', 'date', 'from_date']
                );
                $pickupTime = $this->getMappedFieldValue(
                    $requestData,
                    data_get($fieldMappings, 'dates.from_time'),
                    ['pickup_time', 'time', 'from_time'],
                    '00:00'
                );
                $pickupDate = $this->parseDateValue($pickupDateRaw, now());

                $params['from_date'] = $pickupDate->format('Y-m-d');
                $params['from_time'] = $pickupTime;

                if ($usesDropoffTime) {
                    $dropoffDateRaw = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_date'),
                        ['dropoff_date', 'to_date', 'pickup_date', 'date', 'from_date']
                    );
                    $dropoffTime = $this->getMappedFieldValue(
                        $requestData,
                        data_get($fieldMappings, 'dates.to_time'),
                        ['dropoff_time', 'to_time', 'pickup_time', 'time', 'from_time'],
                        $pickupTime ?: '00:00'
                    );
                    $dropoffDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
                    $params['to_date'] = $dropoffDate->format('Y-m-d');
                    $params['to_time'] = $dropoffTime ?: ($pickupTime ?: '00:00');
                } else {
                    $params['to_date'] = $pickupDate->format('Y-m-d');
                    $params['to_time'] = $pickupTime ?: '00:00';
                }

                $params['pickup_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.pickup_location'),
                    'pickup'
                );
                $params['dropoff_location'] = $this->formatLocationFromMapping(
                    $requestData,
                    data_get($fieldMappings, 'locations.dropoff_location'),
                    'dropoff'
                );
                $this->applyConfiguredRouteMode($params, $requestData, $formConfig);

                $params['package_type'] = $requestData['package_type'] ?? 'multi-day';
                break;

            case 'wedding_hire':
                $selectedWeddingPackage = $requestData['package_id'] ?? $requestData['service_package_id'] ?? null;
                $weddingPackage = $serviceType->packages()
                    ->where('is_active', true)
                    ->find($selectedWeddingPackage);
                if (!$weddingPackage) {
                    $pricingServiceType = ServiceType::publicContext()
                        ->where('code', $serviceType->code)
                        ->where('is_active', true)
                        ->first();
                    $weddingPackage = $pricingServiceType?->packages()
                        ->where('is_active', true)
                        ->find($selectedWeddingPackage);
                }
                $weddingHours = $weddingPackage?->default_duration_hours;
                abort_if(!$weddingHours, 422, 'Select an active Wedding package with a configured duration.');
                $weddingStart = Carbon::parse($requestData['date'] . ' ' . ($requestData['time'] ?? '09:00'));
                $weddingEnd = $weddingStart->copy()->addHours((int) $weddingHours);
                $params['from_date'] = $weddingStart->format('Y-m-d');
                $params['to_date'] = $weddingEnd->format('Y-m-d');
                $params['from_time'] = $weddingStart->format('H:i');
                $params['to_time'] = $weddingEnd->format('H:i');
                $params['pickup_location'] = $this->formatLocation($requestData, 'pickup');
                $params['dropoff_location'] = $this->formatLocation($requestData, 'dropoff');
                $params['package_hours'] = (int) $weddingHours;
                break;

            case 'corporate':
                $params['from_date'] = Carbon::parse($requestData['date'])->format('Y-m-d');
                $params['to_date'] = Carbon::parse($requestData['date'])->format('Y-m-d');
                $params['from_time'] = $requestData['time'] ?? '00:00';
                $params['to_time'] = $requestData['time'] ?? '23:59';
                $params['pickup_location'] = $this->formatLocation($requestData, 'pickup');
                $params['contract_type'] = $requestData['contract_type'] ?? 'weekly';
                break;

            default:
                // Dynamic handler: read form_config fields and map to internal format
                $params = $this->transformDynamicSearchParams($requestData, $serviceType, $params, $frontendServiceCode);
                break;
        }

        // Add common parameters
        $params['passengers'] = (int) ($requestData['passengers'] ?? 1);

        // Add ServicePackage support if provided
        $selectedPackageId = $requestData['package_id'] ?? $requestData['service_package_id'] ?? null;
        if (!empty($selectedPackageId)) {
            $params['package_id'] = $selectedPackageId;
            $params['service_package_id'] = $selectedPackageId;

        }

        return $params;
    }


    /**
     * Transform search params dynamically for service types not handled by hardcoded cases.
     * Reads form_config fields and maps date/time/location to the internal format.
     */
    protected function transformDynamicSearchParams(
        array $requestData,
        ServiceType $serviceType,
        array $params,
        ?string $frontendServiceCode = null
    ): array {
        $formConfig = $this->resolveServiceFormConfiguration($serviceType);
        $fields = $formConfig['fields'] ?? [];
        $fieldMappings = $formConfig['field_mappings'] ?? [];
        $usesDropoffTime = $formConfig['uses_dropoff_time'] ?? true;
        $allowReturnTrip = $formConfig['allow_return_trip'] ?? false;

        // If no config at all, use DefaultFormConfigService
        if (empty($fields)) {
            $fields = \App\Services\DefaultFormConfigService::getDefaults($serviceType->code);
        }

        // Categorize fields by type and role (pickup vs dropoff)
        $dateFields = [];
        $timeFields = [];
        $locationFields = [];

        foreach ($fields as $fieldName => $config) {
            $type = $config['type'] ?? 'text';
            $submitAs = $config['submit_as'] ?? $fieldName;
            $isDropoff = str_contains($fieldName, 'dropoff') || str_contains($fieldName, 'return')
                || str_contains($submitAs, 'dropoff') || str_contains($submitAs, 'return')
                || str_contains($submitAs, 'to_');

            if ($type === 'date') {
                $dateFields[] = ['name' => $fieldName, 'submit_as' => $submitAs, 'is_dropoff' => $isDropoff];
            } elseif ($type === 'time') {
                $timeFields[] = ['name' => $fieldName, 'submit_as' => $submitAs, 'is_dropoff' => $isDropoff];
            } elseif ($type === 'datetime') {
                $dateFields[] = ['name' => $fieldName, 'submit_as' => $submitAs, 'is_dropoff' => $isDropoff];
                $timeFields[] = ['name' => $fieldName, 'submit_as' => $submitAs, 'is_dropoff' => $isDropoff];
            } elseif ($type === 'location') {
                $locationFields[] = ['name' => $fieldName, 'submit_as' => $submitAs, 'is_dropoff' => $isDropoff, 'config' => $config];
            }
        }
        // --- Resolve dates ---
        $pickupDateRaw = null;
        $dropoffDateRaw = null;
        $pickupDateKeys = array_map(fn($f) => $f['submit_as'], array_filter($dateFields, fn($f) => !$f['is_dropoff']));
        $dropoffDateKeys = array_map(fn($f) => $f['submit_as'], array_filter($dateFields, fn($f) => $f['is_dropoff']));

        $pickupDateKeys = array_unique(array_merge($pickupDateKeys, ['pickup_date', 'date', 'from_date']));
        $dropoffDateKeys = array_unique(array_merge($dropoffDateKeys, ['dropoff_date', 'to_date', 'return_date']));

        // Try field_mappings first, then scan config fields
        if (!empty($fieldMappings)) {
            $pickupDateRaw = $this->getMappedFieldValue(
                $requestData,
                data_get($fieldMappings, 'dates.from_date'),
                $pickupDateKeys
            );
            $dropoffDateRaw = $this->getMappedFieldValue(
                $requestData,
                data_get($fieldMappings, 'dates.to_date'),
                $dropoffDateKeys
            );
        } else {
            $pickupDateRaw = $this->getMappedFieldValue($requestData, null, $pickupDateKeys);
            $dropoffDateRaw = $this->getMappedFieldValue($requestData, null, $dropoffDateKeys);
        }

        $pickupDate = $this->parseDateValue($pickupDateRaw, now());
        $params['from_date'] = $pickupDate->format('Y-m-d');

        if ($usesDropoffTime && $dropoffDateRaw) {
            $dropoffDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
            $params['to_date'] = $dropoffDate->format('Y-m-d');
        } else {
            $params['to_date'] = $pickupDate->format('Y-m-d');
        }

        // --- Resolve times ---
        $pickupTime = null;
        $dropoffTime = null;
        $pickupTimeKeys = array_map(fn($f) => $f['submit_as'], array_filter($timeFields, fn($f) => !$f['is_dropoff']));
        $dropoffTimeKeys = array_map(fn($f) => $f['submit_as'], array_filter($timeFields, fn($f) => $f['is_dropoff']));

        $pickupTimeKeys = array_unique(array_merge($pickupTimeKeys, ['pickup_time', 'time', 'from_time']));
        $dropoffTimeKeys = array_unique(array_merge($dropoffTimeKeys, ['dropoff_time', 'to_time', 'return_time']));

        if (!empty($fieldMappings)) {
            $pickupTime = $this->getMappedFieldValue(
                $requestData,
                data_get($fieldMappings, 'dates.from_time'),
                $pickupTimeKeys,
                '00:00'
            );
            $dropoffTime = $this->getMappedFieldValue(
                $requestData,
                data_get($fieldMappings, 'dates.to_time'),
                $dropoffTimeKeys,
                $pickupTime ?: '00:00'
            );
        } else {
            $pickupTime = $this->getMappedFieldValue($requestData, null, $pickupTimeKeys, '00:00');
            $dropoffTime = $this->getMappedFieldValue($requestData, null, $dropoffTimeKeys, $pickupTime ?: '00:00');
        }

        $pickupTime = $this->normalizeTimeValue($pickupTime, '00:00');
        $dropoffTime = $this->normalizeTimeValue($dropoffTime, $pickupTime);

        $params['from_time'] = $pickupTime;
        $params['to_time'] = ($usesDropoffTime && $dropoffTime) ? $dropoffTime : $pickupTime;

        // --- Resolve locations ---
        if (!empty($fieldMappings)) {
            $params['pickup_location'] = $this->formatLocationFromMapping(
                $requestData,
                data_get($fieldMappings, 'locations.pickup_location'),
                'pickup'
            );
            $params['dropoff_location'] = $this->formatLocationFromMapping(
                $requestData,
                data_get($fieldMappings, 'locations.dropoff_location'),
                'dropoff'
            );
        } else {
            // Find pickup and dropoff location fields from config
            $pickupLocField = null;
            $dropoffLocField = null;
            foreach ($locationFields as $lf) {
                if (!$lf['is_dropoff'] && !$pickupLocField) {
                    $pickupLocField = $lf;
                } elseif ($lf['is_dropoff'] && !$dropoffLocField) {
                    $dropoffLocField = $lf;
                }
            }

            // Use the submit_as as the prefix for formatLocation
            if ($pickupLocField) {
                $params['pickup_location'] = $this->formatLocation($requestData, $pickupLocField['submit_as']);
            } else {
                $params['pickup_location'] = $this->formatLocation($requestData, 'pickup');
            }

            if ($dropoffLocField) {
                $params['dropoff_location'] = $this->formatLocation($requestData, $dropoffLocField['submit_as']);
            } else {
                $params['dropoff_location'] = $this->formatLocation($requestData, 'dropoff');
            }
        }

        $this->applyConfiguredRouteMode($params, $requestData, $formConfig);

        // Pass through any extra fields that don't map to standard params
        // (e.g., transfer_type, contract_type, package_hours, etc.)
        foreach ($fields as $fieldName => $config) {
            $type = $config['type'] ?? 'text';
            $submitAs = $config['submit_as'] ?? $fieldName;

            // Skip types already handled above
            if (in_array($type, ['date', 'time', 'datetime', 'location'], true)) continue;

            if (isset($requestData[$submitAs]) && $requestData[$submitAs] !== '') {
                $params[$submitAs] = $requestData[$submitAs];
            }
        }

        if ($allowReturnTrip) {
            $isReturnTrip = filter_var(
                $requestData['is_return_trip'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );
            $params['is_return_trip'] = $isReturnTrip;

            if ($isReturnTrip) {
                $returnDate = $this->parseDateValue($dropoffDateRaw, $pickupDate);
                $params['return_date'] = $returnDate->format('Y-m-d');
                $params['return_time'] = $dropoffTime ?: ($pickupTime ?: '00:00');
            } else {
                unset($params['return_date'], $params['return_time']);
            }
        } else {
            unset($params['is_return_trip'], $params['return_date'], $params['return_time']);
        }

        $params['package_type'] = $requestData['package_type'] ?? 'multi-day';
        
        // Set is_self_driven based on service type
        // self_drive service type = customer drives themselves (is_self_driven = true)
        // with_driver service type = driver provided (is_self_driven = false)
        // day_rental service type = driver provided (is_self_driven = false)
        $frontendCode = $frontendServiceCode ?: $serviceType->code;
        if ($frontendCode === 'self_drive') {
            $params['is_self_driven'] = true;
        } elseif (in_array($frontendCode, ['with_driver', 'day_rental'], true)) {
            $params['is_self_driven'] = false;
        } else {
            // For other service types, default to false (driver provided)
            $params['is_self_driven'] = $requestData['is_self_driven'] ?? false;
        }

        return $params;
    }

    private function applyConfiguredRouteMode(array &$params, array $requestData, array $formConfig): void
    {
        $fields = $formConfig['fields'] ?? [];
        $selectedRouteOption = $this->selectedRouteLocationOption($fields, $requestData);
        if (!$selectedRouteOption) {
            return;
        }

        $mappedDropoff = data_get($formConfig, 'field_mappings.locations.dropoff_location');
        $hasDistinctDropoffField = $mappedDropoff
            && $mappedDropoff !== $selectedRouteOption['field_name'];
        $routeMode = $selectedRouteOption['option']['route_mode'] ?? 'shared';

        if ($routeMode === 'shared' && (!$hasDistinctDropoffField || empty($params['dropoff_location']['address']))) {
            $params['dropoff_location'] = $params['pickup_location'];
        } elseif ($routeMode === 'separate' && !$hasDistinctDropoffField) {
            $params['dropoff_location'] = $this->formatLocation($requestData, 'dropoff');
        }
    }

    /**
     * Resolve dynamic form fields + mappings from service type configuration.
     */
    protected function resolveServiceFormConfiguration(ServiceType $serviceType): array
    {
        $fields = [];
        $fieldMappings = [];

        if (is_array($serviceType->form_config)) {
            $storedConfig = $serviceType->form_config;
            $fieldMappings = (array) ($storedConfig['field_mappings'] ?? []);

            $fieldConfig = isset($storedConfig['fields']) && is_array($storedConfig['fields'])
                ? $storedConfig['fields']
                : $storedConfig;

            unset($fieldConfig['field_mappings']);

            $fields = array_filter($fieldConfig, function ($config) {
                return is_array($config)
                    && isset($config['type'])
                    && isset($config['label']);
            });
        }

        $locationFields = array_keys(array_filter(
            $fields,
            static fn ($config) => is_array($config) && ($config['type'] ?? null) === 'location'
        ));
        $hasSeparateRouteOption = collect($fields)->contains(static fn ($field) =>
            is_array($field)
            && ($field['type'] ?? null) === 'location'
            && collect($field['options'] ?? [])->contains(static fn ($option) =>
                is_array($option) && ($option['route_mode'] ?? 'shared') === 'separate'
            )
        );
        if (count($locationFields) === 1) {
            $fieldMappings['locations']['pickup_location'] ??= $locationFields[0];
            if (!$hasSeparateRouteOption) {
                $fieldMappings['locations']['dropoff_location'] ??= $locationFields[0];
            }
        }

        return [
            'fields' => $fields,
            'field_mappings' => $fieldMappings,
            'uses_dropoff_time' => (bool) ($serviceType->uses_dropoff_time ?? true),
            'allow_return_trip' => (bool) ($serviceType->allow_return_trip ?? false),
        ];
    }

    private function selectedRouteLocationOption(array $fields, array $data): ?array
    {
        foreach ($fields as $fieldName => $field) {
            if (($field['type'] ?? null) !== 'location') continue;
            $submitAs = (string) ($field['submit_as'] ?? $fieldName);
            $selectedValue = $data[$submitAs . '_type'] ?? $data[$submitAs . '_predefined'] ?? null;
            foreach ($field['options'] ?? [] as $option) {
                if (is_array($option) && (string) ($option['value'] ?? '') === (string) $selectedValue) {
                    return ['field_name' => $fieldName, 'option' => $option];
                }
            }
        }

        return null;
    }

    /**
     * Resolve mapped request value with fallbacks.
     */
    protected function getMappedFieldValue(
        array $requestData,
        ?string $mappedField,
        array $fallbacks = [],
        ?string $default = null
    ): ?string {
        $keys = [];
        if ($mappedField) {
            $keys[] = $mappedField;
        }
        foreach ($fallbacks as $fallback) {
            if (!in_array($fallback, $keys, true)) {
                $keys[] = $fallback;
            }
        }

        foreach ($keys as $key) {
            if (array_key_exists($key, $requestData) && $requestData[$key] !== null && $requestData[$key] !== '') {
                return (string) $requestData[$key];
            }
        }

        return $default;
    }

    /**
     * Parse date strings from request data, including DD/MM/YYYY fallback.
     */
    protected function parseDateValue(?string $dateValue, Carbon $fallback): Carbon
    {
        if (empty($dateValue)) {
            return $fallback->copy();
        }

        try {
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $dateValue)) {
                return Carbon::createFromFormat('d/m/Y', $dateValue);
            }

            return Carbon::parse($dateValue);
        } catch (\Throwable $e) {
            return $fallback->copy();
        }
    }

    /**
     * Extract the canonical time from either a time or datetime-local value.
     */
    protected function normalizeTimeValue(?string $timeValue, string $fallback): string
    {
        if (empty($timeValue)) {
            return $fallback;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $timeValue)) {
            return $timeValue;
        }

        try {
            return Carbon::parse($timeValue)->format('H:i');
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Build location payload by mapped field name while preserving existing fallback logic.
     */
    protected function formatLocationFromMapping(array $data, ?string $mappedField, string $fallbackPrefix): array
    {
        $location = $this->formatLocation($data, $fallbackPrefix);

        if (!$mappedField) {
            return $location;
        }

        $mappedValue = $data[$mappedField] ?? null;
        if (is_array($mappedValue)) {
            $location['address'] = $mappedValue['address'] ?? ($mappedValue['name'] ?? $location['address']);
            $location['latitude'] = $mappedValue['latitude'] ?? ($mappedValue['lat'] ?? $location['latitude']);
            $location['longitude'] = $mappedValue['longitude'] ?? ($mappedValue['lng'] ?? $location['longitude']);
        } elseif (is_object($mappedValue)) {
            $location['address'] = $mappedValue->address ?? ($mappedValue->name ?? $location['address']);
            $location['latitude'] = $mappedValue->latitude ?? ($mappedValue->lat ?? $location['latitude']);
            $location['longitude'] = $mappedValue->longitude ?? ($mappedValue->lng ?? $location['longitude']);
        } elseif (is_string($mappedValue) && trim($mappedValue) !== '') {
            $location['address'] = trim($mappedValue);
        }

        $mappedLat = $this->getMappedFieldValue($data, null, ["{$mappedField}_lat", "{$mappedField}_latitude"]);
        $mappedLng = $this->getMappedFieldValue($data, null, ["{$mappedField}_lng", "{$mappedField}_longitude"]);

        if ($mappedLat !== null && $mappedLat !== '') {
            $location['latitude'] = (float) $mappedLat;
        }
        if ($mappedLng !== null && $mappedLng !== '') {
            $location['longitude'] = (float) $mappedLng;
        }

        return $location;
    }

    /**
     * Format location data for BookingFlowService
     */
    protected function formatLocation(array $data, string $prefix): array
    {
        $locationId = $data["{$prefix}_location_id"] ?? null;
        if ($locationId) {
            $location = \App\Models\Company::query()
                ->where('is_active', true)
                ->find($locationId);
            if ($location && $location->latitude !== null && $location->longitude !== null) {
                return [
                    'address' => $location->address ?? $location->name,
                    'latitude' => (float) $location->latitude,
                    'longitude' => (float) $location->longitude,
                    'location_id' => $location->id,
                ];
            }
        }

        // Check if this is a predefined location code
        $predefinedCode = $data["{$prefix}_predefined"] ?? null;
        if ($predefinedCode) {
            try {
                $predefinedLocation = \App\Models\PredefinedLocation::where('code', $predefinedCode)
                    ->where('is_active', true)
                    ->where('type', '!=', 'tour')
                    ->first();
                
                if ($predefinedLocation) {
                    return [
                        'address' => $predefinedLocation->address ?? $predefinedLocation->name,
                        'latitude' => (float) $predefinedLocation->latitude,
                        'longitude' => (float) $predefinedLocation->longitude,
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('Failed to load predefined location', [
                    'code' => $predefinedCode,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Support multiple possible field names coming from various frontend forms
        // Primary keys: prefix (pickup/dropoff)
        $addressKeys = [
            $prefix,
            "{$prefix}_location",
            "{$prefix}_address",
            "{$prefix}_custom", // Custom location input
        ];

        // Alternative keys used by airport transfers form: 'from' and 'to'
        $alt = null;
        if ($prefix === 'pickup') {
            $alt = 'from';
        } elseif ($prefix === 'dropoff') {
            $alt = 'to';
        }

        if ($alt) {
            $addressKeys[] = $alt;
            $addressKeys[] = "{$alt}_location";
            $addressKeys[] = "{$alt}_address";
        }

        $address = '';
        foreach ($addressKeys as $k) {
            if (isset($data[$k]) && $data[$k] !== '') {
                $address = $data[$k];
                break;
            }
        }

        // Support multiple latitude/longitude field name conventions
        $latKeys = ["{$prefix}_lat", "{$prefix}_latitude", "{$prefix}_location_lat", "{$prefix}_location_latitude"];
        $lngKeys = ["{$prefix}_lng", "{$prefix}_longitude", "{$prefix}_location_lng", "{$prefix}_location_longitude"];
        if ($alt) {
            $latKeys[] = "{$alt}_lat";
            $latKeys[] = "{$alt}_latitude";
            $lngKeys[] = "{$alt}_lng";
            $lngKeys[] = "{$alt}_longitude";
        }

        $latitude = null;
        $longitude = null;
        foreach ($latKeys as $k) {
            if (isset($data[$k]) && $data[$k] !== '') {
                $latitude = $data[$k];
                break;
            }
        }
        foreach ($lngKeys as $k) {
            if (isset($data[$k]) && $data[$k] !== '') {
                $longitude = $data[$k];
                break;
            }
        }

        $location = [
            'address' => $address,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];

        // Ensure numeric values and validate coordinates
        if ($location['latitude']) {
            $latitude = (float) $location['latitude'];
            // Validate latitude range (-90 to 90)
            if ($latitude >= -90 && $latitude <= 90) {
                $location['latitude'] = $latitude;
            } else {
                Log::warning("Invalid latitude value", ['latitude' => $latitude, 'prefix' => $prefix]);
                $location['latitude'] = null;
            }
        }

        if ($location['longitude']) {
            $longitude = (float) $location['longitude'];
            // Validate longitude range (-180 to 180)
            if ($longitude >= -180 && $longitude <= 180) {
                $location['longitude'] = $longitude;
            } else {
                Log::warning("Invalid longitude value", ['longitude' => $longitude, 'prefix' => $prefix]);
                $location['longitude'] = null;
            }
        }

        // Do not synthesize or guess an address from coordinates here; prefer the raw address from the request or initial data.
        // If address is missing, leave it null/empty so the client can display exactly what was provided.

        return $location;
    }

    /**
     * Show search results page using BookingFlowService
     * Now calls the same service as the API for consistency
     */
    public function showResults(Request $request, ?string $id = null)
    {
        try {
            // Keep each results tab bound to its own search instead of the last session-wide search.
            $searchContext = $id !== null
                ? session('public_search_contexts.' . $id)
                : null;
            if ($id !== null && !is_array($searchContext)) {
                return redirect()->route('home')
                    ->with('warning', 'Your search has expired. Please start a new search.');
            }

            $searchParams = $searchContext['search_params'] ?? session()->get('current_search_params');
            $searchTimestamp = $searchContext['search_timestamp'] ?? session()->get('search_timestamp');
            $pricingContext = $searchContext['pricing_context'] ?? session()->get('pricing_context');
            $frontendService = $searchContext['frontend_service'] ?? session()->get('frontend_service');
            $serviceType = $frontendService ? $this->resolveServiceType($frontendService) : null;

            if (!$searchParams) {
                return redirect()->route('home')
                    ->with('error', 'No search data found. Please start a new search.');
            }

            // Check if search is expired (configurable in hours; 0 = disabled)
            $expiryHours = $this->websiteSettingsService->getBookingSettings()['booking_search_expiry_hours'];
            if ($expiryHours > 0 && $searchTimestamp && Carbon::parse($searchTimestamp)->diffInHours(now()) > $expiryHours) {
                return redirect()->route('home')
                    ->with('warning', 'Your search has expired. Please start a new search for updated prices.');
            }

            $perPage = 8;
            $searchParams['page'] = 1;
            $searchParams['per_page'] = $perPage;
            $requestedSort = (string) $request->query('sort_by', 'price_low');
            $searchParams['sort_by'] = in_array($requestedSort, ['price_low', 'price_high', 'name_asc', 'name_desc'], true)
                ? $requestedSort
                : 'price_low';
            $availabilityData = $this->bookingFlowService->getAvailableVehicleGroups($searchParams, true);

            // Extract data and pagination
            $vehicleGroups = $availabilityData['data'] ?? $availabilityData;
            $pagination = $availabilityData['pagination'] ?? null;
            $totalJourneyDistance = $availabilityData['total_journey_distance_km'] ?? null;
            $totalJourneyDuration = $availabilityData['total_journey_duration_seconds'] ?? null;
            $distanceCalculationFailed = (bool) ($availabilityData['distance_calculation_failed'] ?? false);

            // Ensure vehicleGroups is always an array
            $vehicleGroups = $vehicleGroups ?? [];

            // Transform results for view (add public-specific enhancements)
            $transformedData = $this->transformResultsForPublicView($vehicleGroups, $searchParams, $pricingContext);
            $this->rememberPublicVehicleSearchPricing((string) session('session_id'), $searchParams, $transformedData);


            // Wrap results in expected structure for blade template
            $results = [
                'data' => $transformedData,
                'total' => $pagination['total'] ?? count($transformedData),
                'pagination' => $pagination
            ];

            // Prepare search object for view compatibility (include ID for blade template)
            // Map all search params to individual properties for form binding
            $search = (object) array_merge(
                [
                    'id' => session('session_id'), // Add ID for blade compatibility
                    'result_search_context_id' => $id,
                    'search_params' => $searchParams,
                    'pricing_context' => $pricingContext,
                    'frontend_service' => $frontendService,
                    'service_type' => $frontendService, // Form needs this
                    'pricing_mode' => $serviceType?->pricing_mode,
                    'created_at' => $searchTimestamp,
                    'total_distance_km' => $totalJourneyDistance, // Add distance information
                    'total_duration_seconds' => $totalJourneyDuration, // Add duration information
                ],
                // Flatten search_params so form fields can access properties
                [
                    'from_date' => $searchParams['from_date'] ?? null,
                    'to_date' => $searchParams['to_date'] ?? null,
                    'from_time' => $searchParams['from_time'] ?? null,
                    'to_time' => $searchParams['to_time'] ?? null,
                    // Keep pickup_location as full object for Blade template
                    'pickup_location' => $searchParams['pickup_location'] ?? null,
                    // Also provide flattened versions for backward compatibility
                    'pickup_latitude' => is_array($searchParams['pickup_location'] ?? null)
                        ? $searchParams['pickup_location']['latitude'] ?? null
                        : null,
                    'pickup_longitude' => is_array($searchParams['pickup_location'] ?? null)
                        ? $searchParams['pickup_location']['longitude'] ?? null
                        : null,
                    // Keep dropoff_location as full object for Blade template
                    'dropoff_location' => $searchParams['dropoff_location'] ?? null,
                    // Also provide flattened versions for backward compatibility
                    'dropoff_latitude' => is_array($searchParams['dropoff_location'] ?? null)
                        ? $searchParams['dropoff_location']['latitude'] ?? null
                        : null,
                    'dropoff_longitude' => is_array($searchParams['dropoff_location'] ?? null)
                        ? $searchParams['dropoff_location']['longitude'] ?? null
                        : null,
                    'duration_days' => isset($searchParams['to_date'], $searchParams['from_date'])
                        ? max(1, Carbon::parse($searchParams['to_date'])->diffInDays(Carbon::parse($searchParams['from_date'])) + 1)
                        : 1,
                    'passengers' => $searchParams['passengers'] ?? 1,
                    'package_type' => $searchParams['package_type'] ?? null,
                    'package_hours' => $searchParams['package_hours'] ?? null,
                    'contract_type' => $searchParams['contract_type'] ?? null,
                    'service_package_id' => $searchParams['service_package_id'] ?? $searchParams['package_id'] ?? null,
                    'transfer_type' => $searchParams['transfer_type'] ?? null,
                    // Return trip data
                    'is_return_trip' => $searchParams['is_return_trip'] ?? false,
                    'return_date' => $searchParams['return_date'] ?? null,
                    'return_time' => $searchParams['return_time'] ?? null,
                    // Return trip distance breakdown
                    'outbound_distance_km' => $availabilityData['outbound_distance_km'] ?? null,
                    'return_distance_km' => $availabilityData['return_distance_km'] ?? null,
                    'outbound_duration_seconds' => $availabilityData['outbound_duration_seconds'] ?? null,
                    'return_duration_seconds' => $availabilityData['return_duration_seconds'] ?? null,

                ]
            );

            // Attach service package KM limits if package_type present
            $search->max_km_per_day = null;
            $search->max_km_per_package = null;
            if (!empty($searchParams['package_type'])) {
                // Normalize max_km_per_day: remove trailing .0 when fractional part is zero
                $maxKmPerDay = $searchParams['package_type']['max_km_per_day'] ?? null;
                if (is_numeric($maxKmPerDay)) {
                    $maxKmPerDay = (float) $maxKmPerDay;
                    $search->max_km_per_day = ($maxKmPerDay == (int) $maxKmPerDay) ? (int) $maxKmPerDay : $maxKmPerDay;
                } else {
                    $search->max_km_per_day = $maxKmPerDay;
                }

                // Normalize max_km_per_package: remove trailing .0 when fractional part is zero
                $maxKmPerPackage = $searchParams['package_type']['max_km_per_package'] ?? null;
                if (is_numeric($maxKmPerPackage)) {
                    $maxKmPerPackage = (float) $maxKmPerPackage;
                    $search->max_km_per_package = ($maxKmPerPackage == (int) $maxKmPerPackage) ? (int) $maxKmPerPackage : $maxKmPerPackage;
                } else {
                    $search->max_km_per_package = $maxKmPerPackage;
                }
            }

            // Check for minimum KM applied from availability data
            $search->minimum_km_applied = $availabilityData['minimum_km_applied'] ?? false;
            $search->minimum_km = $availabilityData['minimum_km'] ?? null;
            $search->actual_distance_km = $availabilityData['actual_distance_km'] ?? $totalJourneyDistance;

            // Get additional data for enhanced UI
            $additionalData = [
                'popular_destinations' => $this->getPopularDestinations(),
                'active_promotions' => $this->getActivePromotionalOffers($search),
                'pagination' => $pagination,
                'distanceCalculationFailed' => $distanceCalculationFailed,
            ];

            return view('search', array_merge(compact('search', 'results'), $additionalData));

        } catch (\Exception $e) {
            Log::error('Error displaying search results', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->route('home')
                ->with('error', 'An error occurred while loading search results. Please try again.');
        }
    }

    /** Return the next batch of cards for the public search infinite scroll. */
    public function loadMoreSearchResults(Request $request)
    {
        $validated = $request->validate([
            'page' => 'required|integer|min:2|max:1000',
            'sort_by' => 'sometimes|in:price_low,price_high,name_asc,name_desc',
            'search_context_id' => 'sometimes|required|uuid',
        ]);

        $searchContext = isset($validated['search_context_id'])
            ? session('public_search_contexts.' . $validated['search_context_id'])
            : null;
        if (isset($validated['search_context_id']) && !is_array($searchContext)) {
            return response()->json(['message' => 'Search expired. Please search again.'], 410);
        }

        $searchParams = $searchContext['search_params'] ?? session()->get('current_search_params');
        $searchTimestamp = $searchContext['search_timestamp'] ?? session()->get('search_timestamp');
        $pricingContext = $searchContext['pricing_context'] ?? session()->get('pricing_context');
        $expiryHours = $this->websiteSettingsService->getBookingSettings()['booking_search_expiry_hours'];

        if (!$searchParams || ($expiryHours > 0 && $searchTimestamp
            && Carbon::parse($searchTimestamp)->diffInHours(now()) > $expiryHours)) {
            return response()->json(['message' => 'Search expired. Please search again.'], 410);
        }

        $searchParams['page'] = (int) $validated['page'];
        $searchParams['per_page'] = 8;
        $searchParams['sort_by'] = $validated['sort_by'] ?? 'price_low';
        $availabilityData = $this->bookingFlowService->getAvailableVehicleGroups($searchParams, true);
        $groups = $availabilityData['data'] ?? $availabilityData;
        $vehicles = $this->transformResultsForPublicView($groups ?? [], $searchParams, $pricingContext);
        $this->rememberPublicVehicleSearchPricing((string) session('session_id'), $searchParams, $vehicles);
        $cards = collect($vehicles)->map(function ($vehicle) {
            $pricing = $vehicle['pricing_info'] ?? ['base_amount' => 0, 'currency' => $this->currencyService->getBookingBaseCurrency()];
            $availability = [
                'available' => $vehicle['available_count'] ?? 0,
                'total' => $vehicle['total_count'] ?? 0,
            ];

            return [
                'id' => $vehicle['id'],
                'name' => $vehicle['name'] ?? 'Unknown Vehicle',
                'price' => $pricing['base_amount'] ?? 0,
                'html' => view('components.search-vehicle-card', [
                    'result' => $vehicle,
                    'pricing' => $pricing,
                    'availability' => $availability,
                    'searchId' => session('session_id'),
                    'searchContextId' => $validated['search_context_id'] ?? null,
                ])->render(),
            ];
        });

        return response()->json([
            'data' => $cards,
            'pagination' => $availabilityData['pagination'] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Transform BookingFlowService results for public view
     * Adds customer-facing enhancements and formatting
     */
    protected function transformResultsForPublicView(array $vehicleGroups, array $searchParams, $pricingContext): array
    {
        $results = [];

        // Ensure vehicleGroups is an array
        $vehicleGroups = $vehicleGroups ?? [];

        // Check if this is a return trip search
        $isReturnTrip = !empty($searchParams['is_return_trip']);
        $returnDate = $searchParams['return_date'] ?? null;
        $outboundDate = $searchParams['from_date'] ?? null;
        $packageId = $searchParams['service_package_id'] ?? $searchParams['package_id'] ?? null;
        $returnDayOffset = ($isReturnTrip && $outboundDate && $returnDate)
            ? Carbon::parse($outboundDate)->startOfDay()->diffInDays(Carbon::parse($returnDate)->startOfDay())
            : null;
        $returnRulesByGroup = collect();
        if ($returnDayOffset !== null && $packageId) {
            $returnRulesByGroup = \App\Models\Service\ServicePackageReturnRule::query()
                ->where('service_package_id', $packageId)
                ->active()
                ->effectiveOn()
                ->matchesDayOffset($returnDayOffset)
                ->whereNull('vehicle_group_id')
                ->orderByDesc('priority')
                ->get()
                ->values();
        }

        // Resolve once per result page. Looking up the same service type for
        // every vehicle can trigger unnecessary queries and makes later pages
        // fail if the service type is configured outside the public context.
        $serviceType = null;
        $serviceFeatures = [];
        $showVehicleRefundableDeposit = false;
        $serviceTypeValue = $searchParams['service_type_id'] ?? ($searchParams['service_type'] ?? null);
        if ($serviceTypeValue !== null) {
            $serviceModel = $this->resolveServiceType((string) $serviceTypeValue);
            if (!$serviceModel && !empty($searchParams['service_type_code'])) {
                $serviceModel = $this->resolveServiceType((string) $searchParams['service_type_code']);
            }
            $serviceType = $serviceModel?->code ?? ($searchParams['service_type_code'] ?? 'point_to_point');
            $showVehicleRefundableDeposit = (bool) $serviceModel?->requires_refundable_deposit;
            $serviceFeatures = $serviceModel?->form_config['service_features'] ?? [];
            $serviceFeatures = is_array($serviceFeatures)
                ? array_values(array_filter($serviceFeatures, static fn ($feature) => is_string($feature) && trim($feature) !== ''))
                : [];
        }


        foreach ($vehicleGroups as $index => $groupData) {
            // Check if we have minimum required data
            if (!isset($groupData['id']) || !isset($groupData['name'])) {
                Log::warning("Skipping vehicle group {$index} - missing required data");
                continue;
            }

            // Format pricing from the structure returned by BookingFlowService
            $pricingInfo = $groupData['pricing_info'] ?? [];
            $oneWayFare = $pricingInfo['base_amount'] ?? 0;

            // Convert distance_details pricing to selected currency
            $distanceDetails = $pricingInfo['distance_details'] ?? null;
            if ($distanceDetails && isset($distanceDetails['extra_km_price'])) {
                $selectedCurrency = $this->currencyService->getSelectedCurrency();
                $distanceDetails['extra_km_price'] = $this->currencyService->convertFromLKR(
                    (float) $distanceDetails['extra_km_price'],
                    $selectedCurrency
                );
            }
            if ($distanceDetails && isset($distanceDetails['extra_hour_price'])) {
                $selectedCurrency = $selectedCurrency ?? $this->currencyService->getSelectedCurrency();
                $distanceDetails['extra_hour_price'] = $this->currencyService->convertFromLKR(
                    (float) $distanceDetails['extra_hour_price'],
                    $selectedCurrency
                );
            }

            $formattedPricing = !empty($pricingInfo) ? [
                'base_amount' => $pricingInfo['base_amount'] ?? 0,
                'total_amount' => $pricingInfo['total_amount'] ?? $pricingInfo['base_amount'] ?? 0,
                'currency' => $pricingInfo['currency'] ?? $this->currencyService->getBookingBaseCurrency(),
                'breakdown' => $pricingInfo['breakdown'] ?? [],
                'distance_details' => $distanceDetails,
                'duration_info' => array_merge($pricingInfo['duration_info'] ?? [], [
                    'package_hours' => $searchParams['package_hours'] ?? null
                ]),
                'service_type' => $serviceType,
                // Include discount/adjustment details for frontend display
                'has_discount' => $pricingInfo['has_discount'] ?? false,
                'original_amount' => $pricingInfo['original_amount'] ?? ($pricingInfo['base_amount'] ?? 0),
                'discount_amount' => $pricingInfo['discount_amount'] ?? 0,
                'discount_percentage' => $pricingInfo['discount_percentage'] ?? 0,
                'savings_display' => $pricingInfo['savings_display'] ?? null,
                'adjustment_details' => $pricingInfo['adjustment_details'] ?? null,
            ] : [];

            // Calculate return trip pricing if this is a return trip search
            $returnTripPricing = null;
            if ($isReturnTrip && $oneWayFare > 0 && $outboundDate && $returnDate) {
                try {
                    // Extract journey distance for KM-based return rules
                    $journeyDistance = null;
                    if ($distanceDetails && isset($distanceDetails['journey_distance'])) {
                        $journeyDistance = (float) $distanceDetails['journey_distance'];
                    }
                    
                    $returnTripPricing = $this->bookingFlowService->calculateReturnTripPricingFromRules(
                        $returnRulesByGroup,
                        $returnDayOffset,
                        $groupData['id'],
                        $oneWayFare,
                        $journeyDistance
                    );

                    // Update total amount to include return trip
                    if ($returnTripPricing && isset($returnTripPricing['total_fare'])) {
                        $formattedPricing['one_way_amount'] = $oneWayFare;
                        $formattedPricing['return_amount'] = $returnTripPricing['return_fare'];
                        $formattedPricing['total_amount'] = $returnTripPricing['total_fare'];
                        $formattedPricing['base_amount'] = $returnTripPricing['total_fare']; // Show combined price
                        $formattedPricing['is_return_trip'] = true;
                        $formattedPricing['return_trip_details'] = $returnTripPricing;

                        // Add to breakdown
                        $formattedPricing['breakdown']['outbound_trip'] = $oneWayFare;
                        $formattedPricing['breakdown']['return_trip'] = $returnTripPricing['return_fare'];
                        if ($returnTripPricing['discount_amount'] > 0) {
                            $formattedPricing['breakdown']['return_discount'] = -$returnTripPricing['discount_amount'];
                        }
                    }

                } catch (\Exception $e) {
                    Log::warning('Failed to calculate return trip pricing', [
                        'vehicle_group_id' => $groupData['id'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }



            // Build result using the ACTUAL structure from BookingFlowService
            $results[] = [
                // Direct mapping from BookingFlowService response
                'id' => $groupData['id'],
                'name' => $groupData['name'],
                'description' => $groupData['description'] ?? '',
                'seating_capacity' => $groupData['seating_capacity'] ?? null,
                'passengers_count' => $groupData['passengers_count'] ?? null,
                'no_of_doors' => $groupData['no_of_doors'] ?? null,
                'air_conditioning' => $groupData['air_conditioning'] ?? null,
                'refundable_deposit' => $groupData['refundable_deposit'] ?? null,
                'show_vehicle_refundable_deposit' => $showVehicleRefundableDeposit,
                'hand_luggages' => $groupData['hand_luggages'] ?? null,
                'category' => [
                    'name' => $groupData['category'] ?? null,
                ],
                'transmission' => [
                    'name' => $groupData['features']['transmission'] ?? null,
                ],
                'fuel_type' => [
                    'name' => $groupData['features']['fuel_type'] ?? null,
                ],
                // Pricing and availability
                'pricing_info' => $formattedPricing,
                'enhanced_pricing' => [],
                'available_count' => $groupData['available_count'] ?? 0,
                'total_count' => $groupData['total_count'] ?? 0,
                'thumbnail' => $groupData['thumbnail'] ?? null,
                'recommended' => false,
                'service_features' => $serviceFeatures,
                'savings_info' => [],
                'payment_options' => $this->getAvailablePaymentOptions($formattedPricing),
                // Quotation / booking flags from BookingFlowService
                'quotation_only' => $groupData['quotation_only'] ?? false,
                'allow_booking' => $groupData['allow_booking'] ?? true,
                'quotation_only_reasons' => $groupData['quotation_only_reasons'] ?? [],
                'is_group_active' => $groupData['is_group_active'] ?? true,
                'is_inquiry_only' => $groupData['is_inquiry_only'] ?? false,
                'service_requires_inquiry' => $groupData['service_requires_inquiry'] ?? false,
            ];
        }
        return $results;
    }

    private function rememberPublicVehicleSearchPricing(string $searchId, array $searchParams, array $vehicleGroups): void
    {
        if ($searchId === '') {
            return;
        }

        $searches = session('public_vehicle_search_pricing', []);
        $existing = $searches[$searchId] ?? [];
        $prices = $existing['prices'] ?? [];
        foreach ($vehicleGroups as $vehicleGroup) {
            if (!empty($vehicleGroup['id']) && isset($vehicleGroup['pricing_info'])) {
                $prices[(string) $vehicleGroup['id']] = $vehicleGroup['pricing_info'];
            }
        }

        $searches[$searchId] = [
            'params' => $searchParams,
            'prices' => $prices,
        ];
        session()->put('public_vehicle_search_pricing', $searches);
    }

    /**
     * Format pricing data for public display
     */
    protected function formatPricingForPublic(array $pricing): array
    {
        if (empty($pricing)) {
            return [];
        }

        return [
            'base_amount' => $pricing['base_pricing']['total_amount'] ?? 0,
            'total_amount' => $pricing['summary']['total_amount'] ?? 0,
            'currency' => $pricing['currency'] ?? $this->currencyService->getBookingBaseCurrency(),
            'duration' => $pricing['duration'] ?? [],
            'breakdown' => $this->getPublicPriceBreakdown($pricing),
            'includes' => $pricing['base_pricing']['includes'] ?? [],
        ];
    }

    // Removed getEnhancedSearchResults, calculateEnhancedPricing, and getAdditionalSearchData
    // Now using BookingFlowService directly which handles all pricing logic

    /**
     * Add vehicle to cart with pricing validation
     */
    public function addToCart(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'search_id' => 'required|string|exists:booking_searches,id',
                'search_context_id' => 'nullable|uuid',
                'vehicle_group_id' => 'required|string|exists:vehicle_groups,id',
                'quantity' => 'nullable|integer|min:1|max:10',
                'selected_addons' => 'nullable|array',
                'special_requirements' => 'nullable|string|max:500'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid data provided',
                    'errors' => $validator->errors()
                ], 422);
            }

            $searchContextId = $request->input('search_context_id');
            $searchContext = $searchContextId
                ? session('public_search_contexts.' . $searchContextId)
                : null;
            if ($searchContextId && !is_array($searchContext)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Search session expired. Please search again.',
                ], 410);
            }

            // A results tab must continue using the search that produced its cards.
            $searchParams = $searchContext['search_params'] ?? session()->get('current_search_params');
            if (!$searchParams) {
                return response()->json([
                    'success' => false,
                    'message' => 'Search session expired. Please search again.'
                ], 404);
            }

            // Add to cart with pricing calculation
            $cartItem = $this->addVehicleToCart($searchParams, $request->all());

            return response()->json([
                'success' => true,
                'message' => 'Vehicle added to cart successfully',
                'cart_item' => $cartItem,
                'cart_total' => $this->getCartTotal()
            ]);

        } catch (\Exception $e) {
            Log::error('Error adding vehicle to cart', [
                'error' => $e->getMessage(),
                'request_data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while adding to cart'
            ], 500);
        }
    }

    /**
     * Get current cart contents
     */
    public function getCart()
    {
        try {
            $cart = session()->get('booking_cart', []);
            $cartDetails = [];
            $total = 0;

            foreach ($cart as $item) {
                $itemDetails = $this->getCartItemDetails($item);
                $cartDetails[] = $itemDetails;
                $total += $itemDetails['total_amount'];
            }

            return response()->json([
                'success' => true,
                'cart_items' => $cartDetails,
                'total_amount' => $total,
                'currency' => $this->currencyService->getSelectedCurrency(),
                'item_count' => count($cartDetails)
            ]);

        } catch (\Exception $e) {
            Log::error('Error retrieving cart', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Error retrieving cart contents'
            ], 500);
        }
    }

    /**
     * Update cart item
     */
    public function updateCartItem(Request $request, string $itemId)
    {
        try {
            $validator = Validator::make($request->all(), [
                'quantity' => 'required|integer|min:1|max:10',
                'selected_addons' => 'nullable|array'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }

            $updated = $this->updateCartItemData($itemId, $request->all());

            if (!$updated) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cart item not found'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Cart updated successfully',
                'cart_total' => $this->getCartTotal()
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating cart item', [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error updating cart item'
            ], 500);
        }
    }

    /**
     * Remove item from cart
     */
    public function removeFromCart(string $itemId)
    {
        try {
            $cart = session()->get('booking_cart', []);

            if (isset($cart[$itemId])) {
                unset($cart[$itemId]);
                session()->put('booking_cart', $cart);

                return response()->json([
                    'success' => true,
                    'message' => 'Item removed from cart',
                    'cart_total' => $this->getCartTotal()
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Item not found in cart'
            ], 404);

        } catch (\Exception $e) {
            Log::error('Error removing cart item', [
                'item_id' => $itemId,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error removing item from cart'
            ], 500);
        }
    }

    /**
     * Get available addons for a vehicle group
     */
    public function getAvailableAddons(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'vehicle_group_id' => 'required|string|exists:vehicle_groups,id',
                'service_type' => 'required|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }

            // Use BookingFlowService to get available addons
            $addons = $this->bookingFlowService->getAvailableAddons($request->all());

            return response()->json([
                'success' => true,
                'addons' => $addons['data']
            ]);

        } catch (\Exception $e) {
            Log::error('Error getting available addons', [
                'vehicle_group_id' => $request->vehicle_group_id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error retrieving available addons'
            ], 500);
        }
    }

    // ========================
    // HELPER METHODS
    // ========================

    /**
     * Get or create session ID for tracking
     */
    private function getOrCreateSessionId(): string
    {
        $sessionId = session()->get('booking_session_id');
        if (!$sessionId) {
            $sessionId = Str::uuid()->toString();
            session()->put('booking_session_id', $sessionId);
        }
        return $sessionId;
    }

    /**
     * Get public-friendly price breakdown
     */
    private function getPublicPriceBreakdown($pricing): array
    {
        $basePricing = $pricing['base_pricing'] ?? [];
        $summary = $pricing['summary'] ?? [];

        return [
            'base_fare' => [
                'amount' => $basePricing['base_amount'] ?? 0,
                'description' => 'Base transportation cost'
            ],
            'distance_charges' => [
                'amount' => $basePricing['distance_charges'] ?? 0,
                'description' => 'Distance-based charges'
            ],
            'time_charges' => [
                'amount' => $basePricing['time_charges'] ?? 0,
                'description' => 'Time-based charges'
            ],
            'addon_charges' => [
                'amount' => $summary['addons_total'] ?? 0,
                'description' => 'Additional services'
            ],
            'taxes' => [
                'amount' => $basePricing['tax_amount'] ?? 0,
                'description' => 'Taxes and fees'
            ],
            'total' => [
                'amount' => $summary['total'] ?? 0,
                'description' => 'Total amount'
            ]
        ];
    }

    /**
     * Get available payment options
     */
    private function getAvailablePaymentOptions($pricing): array
    {
        $totalAmount = $pricing['summary']['total'] ?? 0;

        return [
            'cash' => [
                'available' => true,
                'description' => 'Pay cash to driver'
            ],
            'card' => [
                'available' => true,
                'description' => 'Credit/Debit card',
                'processing_fee' => $totalAmount * 0.03 // 3% processing fee
            ],
            'wallet' => [
                'available' => true,
                'description' => 'Digital wallet payment'
            ],
            'installments' => [
                'available' => $totalAmount > 1000,
                'description' => 'Pay in installments',
                'min_amount' => 1000
            ]
        ];
    }

    /**
     * Get popular destinations
     */
    private function getPopularDestinations(): array
    {
        return Cache::remember(InstallationCacheKey::make('popular_destinations'), 3600, function () {
            return BookingItem::whereNotNull('pickup_landmark')
                ->where('pickup_landmark', '!=', '')
                ->selectRaw('pickup_landmark as name, COUNT(*) as bookings')
                ->groupBy('pickup_landmark')
                ->orderByDesc('bookings')
                ->limit(5)
                ->get()
                ->map(fn($row) => ['name' => $row->name, 'bookings' => $row->bookings])
                ->toArray();
        });
    }


    /**
     * Get active promotional offers
     */
    private function getActivePromotionalOffers($search): array
    {
        return Cache::remember(InstallationCacheKey::make('active_promotions'), 3600, function () {
            return PromoCode::active()
                ->select('name', 'description', 'discount_type', 'discount_value', 'code', 'end_date')
                ->limit(5)
                ->get()
                ->map(fn($promo) => [
                    'title'               => $promo->name,
                    'description'         => $promo->description,
                    'discount_percentage' => $promo->discount_type === 'percentage' ? (float) $promo->discount_value : null,
                    'code'                => $promo->code,
                    'valid_until'         => $promo->end_date?->format('Y-m-d'),
                ])
                ->toArray();
        });
    }

    /**
     * Add vehicle to cart with enhanced data
     */
    private function addVehicleToCart(BookingSearch $search, array $data): array
    {
        $cart = session()->get('booking_cart', []);
        $itemId = Str::uuid()->toString();

        $cartItem = [
            'id' => $itemId,
            'search_id' => $search->id,
            'vehicle_group_id' => $data['vehicle_group_id'],
            'quantity' => $data['quantity'] ?? 1,
            'selected_addons' => $data['selected_addons'] ?? [],
            'special_requirements' => $data['special_requirements'] ?? '',
            'added_at' => now(),
            'pricing_snapshot' => $this->getCartItemPricing($search, $data)
        ];

        $cart[$itemId] = $cartItem;
        session()->put('booking_cart', $cart);

        return $cartItem;
    }

    /**
     * Get cart item pricing
     */
    private function getCartItemPricing(BookingSearch $search, array $data): array
    {
        // Calculate pricing for this specific cart item
        $params = [
            'vehicle_group_id' => $data['vehicle_group_id'],
            'service_type' => $search->service_type,
            'from_date' => $search->from_date?->format('Y-m-d'),
            'to_date' => $search->to_date?->format('Y-m-d'),
            'quantity' => $data['quantity'] ?? 1,
            'selected_addons' => $data['selected_addons'] ?? [],
            'transfer_type' => $search->search_params['transfer_type'] ?? null,
            'is_return_trip' => $search->search_params['is_return_trip'] ?? false,
            'return_date' => $search->search_params['return_date'] ?? null,
            'return_time' => $search->search_params['return_time'] ?? null,
            'return_pickup_location' => $search->search_params['dropoff_location'] ?? null, // Implicit swap for return
            'return_dropoff_location' => $search->search_params['pickup_location'] ?? null, // Implicit swap for return
        ];

        $pricing = $this->bookingFlowService->calculatePricing($params);
        return $pricing['data'] ?? [];
    }

    /**
     * Get cart item details
     */
    private function getCartItemDetails(array $item): array
    {
        $vehicleGroupId = (string) ($item['vehicle_group_id'] ?? '');
        $vehicleGroup = Str::isUuid($vehicleGroupId)
            ? VehicleGroup::find($vehicleGroupId)
            : VehicleGroup::where('seo_slug', $vehicleGroupId)->first();

        return [
            'id' => $item['id'],
            'vehicle_group' => $vehicleGroup ? $vehicleGroup->toArray() : null,
            'quantity' => $item['quantity'],
            'selected_addons' => $item['selected_addons'],
            'special_requirements' => $item['special_requirements'],
            'pricing' => $item['pricing_snapshot'],
            'total_amount' => ($item['pricing_snapshot']['total_amount'] ?? 0) * $item['quantity'],
            'added_at' => $item['added_at']
        ];
    }

    /**
     * Update cart item data
     */
    private function updateCartItemData(string $itemId, array $data): bool
    {
        $cart = session()->get('booking_cart', []);

        if (!isset($cart[$itemId])) {
            return false;
        }

        $cart[$itemId]['quantity'] = $data['quantity'];
        $cart[$itemId]['selected_addons'] = $data['selected_addons'] ?? [];
        $cart[$itemId]['updated_at'] = now();

        // Recalculate pricing using current search params
        $searchParams = session()->get('current_search_params');
        if ($searchParams) {
            $cart[$itemId]['pricing_snapshot'] = $this->getCartItemPricing($searchParams, $cart[$itemId]);
        }

        session()->put('booking_cart', $cart);
        return true;
    }

    /**
     * Get total cart value
     */
    private function getCartTotal(): float
    {
        $cart = session()->get('booking_cart', []);
        $total = 0;

        foreach ($cart as $item) {
            $total += ($item['pricing_snapshot']['total_amount'] ?? 0) * $item['quantity'];
        }

        return $total;
    }

    /**
     * Check if it's peak time
     */
    private function isPeakTime(?string $date, ?string $time): bool
    {
        // Handle null values with defaults
        $date = $date ?? now()->format('Y-m-d');
        $time = $time ?? '09:00';

        try {
            $dateTime = Carbon::parse($date . ' ' . $time);
            $hour = $dateTime->hour;
            $dayOfWeek = $dateTime->dayOfWeek;

            // Weekend or rush hours (7-9 AM, 5-7 PM on weekdays)
            return $dayOfWeek >= 5 || ($dayOfWeek < 5 && (($hour >= 7 && $hour <= 9) || ($hour >= 17 && $hour <= 19)));
        } catch (\Exception $e) {
            // Return false if date parsing fails
            return false;
        }
    }

    /**
     * Get advance booking discount percentage
     */
    private function getAdvanceBookingDiscount(?string $date): float
    {
        // Handle null date with default (today)
        $date = $date ?? now()->format('Y-m-d');

        try {
            $daysAhead = Carbon::parse($date)->diffInDays(now());

            if ($daysAhead >= 30)
                return 0.15; // 15% for 30+ days
            if ($daysAhead >= 14)
                return 0.10; // 10% for 14+ days
            if ($daysAhead >= 7)
                return 0.05;  // 5% for 7+ days

            return 0;
        } catch (\Exception $e) {
            // Return 0 discount if date parsing fails
            return 0;
        }
    }

    /**
     * Get availability status
     */
    private function getAvailabilityStatus($group): string
    {
        $available = $group['available_vehicles'] ?? 0;
        $total = $group['total_vehicles'] ?? 1;
        $percentage = $available / $total;

        if ($percentage >= 0.7)
            return 'excellent';
        if ($percentage >= 0.4)
            return 'good';
        if ($percentage >= 0.2)
            return 'limited';

        return 'low';
    }

    /**
     * Check if a string is a valid UUID
     */
    private function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    /**
     * Get dynamic service configuration for frontend
     */
    public function getServiceConfiguration()
    {
        try {
            // Get all active service types from database
            $serviceTypeQuery = ServiceType::publicContext()
                ->where('is_active', true)
                ->select(['id', 'name', 'slug', 'description', 'code']);
            app(\App\Services\WebsiteSettingsService::class)->scopeVisibleServiceTypes($serviceTypeQuery);
            $serviceTypes = $serviceTypeQuery->get()
                ->groupBy('code')
                ->toArray();

            return response()->json([
                'success' => true,
                'data' => [
                    'service_types' => $serviceTypes,
                    'categories' => array_keys($serviceTypes)
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching service configuration', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load service configuration'
            ], 500);
        }
    }

    /**
     * Get form configuration for a specific service type
     */
    public function getServiceFormConfig(Request $request, string $serviceCode)
    {
        try {
            $serviceType = $this->resolveServiceType($serviceCode);

            if (!$serviceType) {
                return response()->json([
                    'success' => false,
                    'message' => 'Service type not found'
                ], 404);
            }

            // Keep this endpoint on the same installation-wide configuration path as the public form.
            $formConfig = app(\App\Services\DynamicServiceConfigurationService::class)
                ->getServiceFormConfiguration($serviceType->code);
            $fields = $formConfig['fields'] ?? [];

            if (empty($fields)) {
                $fields = \App\Services\DefaultFormConfigService::getDefaults($serviceCode);
            }

            $config = [
                'service_id' => $serviceType->id,
                'service_name' => $serviceType->name,
                'service_slug' => $serviceType->slug,
                'service_code' => $serviceType->code,
                'description' => $serviceType->description,
                'uses_dropoff_time' => (bool) ($serviceType->uses_dropoff_time ?? true),
                'allow_return_trip' => (bool) ($serviceType->allow_return_trip ?? false),
                'is_inquiry' => (bool) ($serviceType->is_inquiry ?? false),
                'fields' => $fields,
                'field_mappings' => $formConfig['field_mappings'] ?? [],
            ];

            return response()->json([
                'success' => true,
                'data' => $config
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching service form configuration', [
                'service_code' => $serviceCode,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load form configuration'
            ], 500);
        }
    }

    /**
     * Get validation rules for a specific service type
     */
    public function getServiceValidationRules(string $serviceCode)
    {
        try {
            $rules = $this->buildValidationRules($serviceCode);

            return response()->json([
                'success' => true,
                'data' => [
                    'rules' => $rules,
                    'service_code' => $serviceCode
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching validation rules', [
                'service_code' => $serviceCode,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load validation rules'
            ], 500);
        }
    }

    /**
     * Get form type for service type
     */
    private function getFormType(string $code): string
    {
        return match ($code) {
            'airport_transfers', 'point_to_point' => 'transfer',
            'ride_now' => 'rental',
            'day_rental' => 'rental',
            'wedding_hire' => 'special_occasion',
            'corporate' => 'inquiry',
            default => 'generic'
        };
    }

    /**
     * Get form fields for service type
     */
    private function getFormFields(string $code): array
    {
        return match ($code) {
            'airport_transfers' => [
                ['name' => 'from', 'label' => 'From Location', 'type' => 'text', 'required' => true],
                ['name' => 'to', 'label' => 'To Location', 'type' => 'text', 'required' => true],
                ['name' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true],
                ['name' => 'time', 'label' => 'Time', 'type' => 'time', 'required' => true],
                // ['name' => 'passengers', 'label' => 'Passengers', 'type' => 'number', 'required' => true],
            ],
            'point_to_point' => [
                ['name' => 'from', 'label' => 'From Location', 'type' => 'text', 'required' => true],
                ['name' => 'to', 'label' => 'To Location', 'type' => 'text', 'required' => true],
                ['name' => 'date', 'label' => 'Date', 'type' => 'date', 'required' => true],
                ['name' => 'time', 'label' => 'Time', 'type' => 'time', 'required' => true],
                // ['name' => 'passengers', 'label' => 'Passengers', 'type' => 'number', 'required' => true],
            ],
            'ride_now' => [
                ['name' => 'pickup_date', 'label' => 'Pickup Date', 'type' => 'date', 'required' => true],
                ['name' => 'dropoff_date', 'label' => 'Dropoff Date', 'type' => 'date', 'required' => true],
                ['name' => 'pickup_time', 'label' => 'Pickup Time', 'type' => 'time', 'required' => true],
                ['name' => 'dropoff_time', 'label' => 'Dropoff Time', 'type' => 'time', 'required' => true],
                // ['name' => 'passengers', 'label' => 'Passengers', 'type' => 'number', 'required' => true],
                ['name' => 'package_type', 'label' => 'Package Type', 'type' => 'select', 'required' => true],
            ],
            'wedding_hire' => [
                ['name' => 'date', 'label' => 'Event Date', 'type' => 'date', 'required' => true],
                ['name' => 'time', 'label' => 'Start Time', 'type' => 'time', 'required' => true],
                ['name' => 'package_hours', 'label' => 'Package Hours', 'type' => 'number', 'required' => true],
                // ['name' => 'passengers', 'label' => 'Passengers', 'type' => 'number', 'required' => true],
            ],
            'corporate' => [
                ['name' => 'company_name', 'label' => 'Company Name', 'type' => 'text', 'required' => true],
                ['name' => 'contact_person', 'label' => 'Contact Person', 'type' => 'text', 'required' => true],
                ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true],
                ['name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true],
                ['name' => 'contract_type', 'label' => 'Contract Type', 'type' => 'select', 'required' => true],
            ],
            default => []
        };
    }

    /**
     * Build validation rules for service type
     */
    private function buildValidationRules(string $code): array
    {
        $request = new BookingSearchRequest();
        $rules = $request->rulesForService($code);

        return array_map(function ($fieldRules) {
            if (!is_array($fieldRules)) {
                return $fieldRules;
            }

            return implode('|', array_map(
                fn($rule) => (string) $rule,
                $fieldRules
            ));
        }, $rules);
    }

    /**
     * Show the Point-to-Point (Drop & Pickup) service page
     */
    public function pointToPoint()
    {
        if (!filter_var($this->websiteSettingsService->get('point_to_point_enabled', true), FILTER_VALIDATE_BOOL)) {
            return redirect()->route('home');
        }

        try {
            return view('point-to-point');
        } catch (\Exception $e) {
            Log::error('Error loading point-to-point page', [
                'error' => $e->getMessage()
            ]);
            return redirect()->route('home')->with('error', 'Unable to load the Point-to-Point service page.');
        }
    }

    /**
     * Create an inquiry for Request Quotation
     */
    public function requestQuotation(Request $request)
    {
        try {
            if ($this->spamProtection->rejectsAutomatedSubmission($request)) {
                return $request->expectsJson() || $request->ajax()
                    ? response()->json(['success' => true, 'message' => 'Your quotation request has been submitted successfully!'])
                    : back()->with('success', 'Your quotation request has been submitted successfully!');
            }

            if (!$request->filled('customer_name') && ($request->filled('first_name') || $request->filled('last_name'))) {
                $request->merge([
                    'customer_name' => trim(($request->input('first_name', '') . ' ' . $request->input('last_name', ''))),
                ]);
            }

            if (!$request->filled('customer_email') && $request->filled('email')) {
                $request->merge(['customer_email' => $request->input('email')]);
            }

            if (!$request->filled('customer_phone') && ($request->filled('phone_international') || $request->filled('phone'))) {
                $request->merge(['customer_phone' => $request->input('phone_international') ?: $request->input('phone')]);
            }

            if (!$request->filled('special_requirements') && $request->filled('requirements')) {
                $request->merge(['special_requirements' => $request->input('requirements')]);
            }

            if (!$request->filled('service_type')) {
                $request->merge(['service_type' => 'day_rental']);
            }

            $searchContextId = $request->input('search_context_id');
            $searchState = $searchContextId
                ? session('public_search_contexts.' . $searchContextId)
                : null;
            if ($searchContextId && !is_array($searchState)) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Search session expired. Please search again.',
                    ], 410);
                }

                return redirect()->route('home')->with('warning', 'Your search has expired. Please start a new search.');
            }

            $searchContext = $searchState['search_params'] ?? session()->get('current_search_params', []);
            if (empty($searchContext) && $request->filled('search_id')) {
                $bookingSearch = BookingSearch::find($request->input('search_id'));
                if ($bookingSearch) {
                    $searchContext = $bookingSearch->toArray();
                }
            }

            $locationToString = function ($location): ?string {
                if (is_array($location)) {
                    return $location['address'] ?? null;
                }
                if (is_object($location)) {
                    return $location->address ?? null;
                }
                return $location ?: null;
            };

            $request->merge([
                'pickup_location' => $request->input('pickup_location') ?: $locationToString($searchContext['pickup_location'] ?? null),
                'dropoff_location' => $request->input('dropoff_location') ?: $locationToString($searchContext['dropoff_location'] ?? null),
                'travel_date' => $request->input('travel_date') ?: ($searchContext['from_date'] ?? null),
                'travel_time' => $request->input('travel_time') ?: ($searchContext['from_time'] ?? null),
                'return_date' => $request->input('return_date') ?: ($searchContext['to_date'] ?? ($searchContext['return_date'] ?? null)),
                'return_time' => $request->input('return_time') ?: ($searchContext['to_time'] ?? ($searchContext['return_time'] ?? null)),
            ]);

            $validator = Validator::make($request->all(), [
                'search_context_id' => 'nullable|uuid',
                'vehicle_group_id' => 'required|string|exists:vehicle_groups,id',
                'customer_name' => 'required|string|max:255',
                'customer_email' => 'required|email|max:255',
                'customer_phone' => 'required|string|max:20',
                'phone_country' => 'nullable|string|max:10',
                'phone_country_code' => 'nullable|string|max:10',
                'phone_international' => 'nullable|string|max:20',
                'service_type' => 'required|string',
                'pickup_location' => 'nullable|string|max:500',
                'dropoff_location' => 'nullable|string|max:500',
                'travel_date' => 'nullable|date',
                'travel_time' => 'nullable|string',
                'return_date' => 'nullable|date',
                'return_time' => 'nullable|string',
                'passengers' => 'nullable|integer|min:1|max:50',
                'special_requirements' => 'nullable|string|max:1000',
                'company_name' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Please check your information and try again.',
                        'errors' => $validator->errors(),
                    ], 422);
                }

                return back()->withErrors($validator)->withInput()
                    ->with('error', 'Please check your information and try again.');
            }

            if ($this->spamProtection->rejectsSpamOrDuplicate($request, [
                'name' => $request->input('customer_name'),
                'email' => $request->input('customer_email'),
                'phone' => $request->input('customer_phone'),
            ])) {
                return $request->expectsJson() || $request->ajax()
                    ? response()->json(['success' => true, 'message' => 'Your quotation request has been submitted successfully!'])
                    : back()->with('success', 'Your quotation request has been submitted successfully!');
            }

            // Get search parameters from session for context
            $searchParams = $searchContext;
            $vehicleGroup = VehicleGroup::findOrFail($request->vehicle_group_id);
            $serviceTypeModel = $this->resolveServiceType($request->service_type);
            $serviceTypeName = $serviceTypeModel?->name
                ?? ServiceType::publicContext()
                    ->where('code', $request->service_type)
                    ->value('name')
                ?? ucwords(str_replace(['_', '-'], ' ', $request->service_type));
            $selectedCurrency = $this->currencyService->getSelectedCurrency();
            $extraKmRateLabel = \App\Helpers\BookingLinkHelper::quotationExtraKmRateLabel(
                [],
                $selectedCurrency,
                (string) $vehicleGroup->id,
                $serviceTypeModel?->id ? (string) $serviceTypeModel->id : null
            );
            $requestData = array_merge($request->except([
                '_token', '_inquiry_form_token', '_inquiry_website', 'cf-turnstile-response',
            ]), [
                'service_type_name' => $serviceTypeName,
                'extra_km_rate_label' => $extraKmRateLabel,
            ]);

            // Create inquiry with enhanced context
            $baseInquiryData = [
                'name' => $request->customer_name,
                'email' => $request->customer_email,
                'phone' => $request->customer_phone,
                'subject' => "Request Quotation - {$vehicleGroup->name}",
                'message' => $this->buildQuotationMessage($requestData, $searchParams, $vehicleGroup),
                'status' => 'open',
                'customer_id' => null, // Will be created if needed
                'inquiry_type' => 'quotation_request',
                'service_type' => $request->service_type,
                'payload' => [
                    'type' => 'quotation_request',
                    'vehicle_group_id' => $request->vehicle_group_id,
                    'vehicle_group_name' => $vehicleGroup->name,
                    'form' => $request->except([
                        '_token', '_inquiry_form_token', '_inquiry_website', 'cf-turnstile-response',
                    ]),
                    'service_type_name' => $serviceTypeName,
                    'search_context' => $searchParams,
                ],
            ];

            $inquiryData = $baseInquiryData;

            $optionalInquiryData = [
                'vehicle_group_id' => $request->vehicle_group_id,
                'company_name' => $request->company_name,
                'search_context' => $searchParams,
                'form_data' => $requestData,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ];

            foreach ($optionalInquiryData as $column => $value) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('inquiries', $column)) {
                    $inquiryData[$column] = $value;
                }
            }

            // Create the inquiry. Some deployed databases may not have the optional
            // quotation columns yet, so fall back to the stable base columns.
            try {
                $inquiry = $this->createQuotationInquiryWithRetry($inquiryData);
            } catch (\Throwable $createException) {
                Log::warning('Quotation inquiry create failed with optional columns; retrying base payload', [
                    'error' => $createException->getMessage(),
                    'columns' => array_keys($inquiryData),
                ]);

                $inquiry = $this->createQuotationInquiryWithRetry($baseInquiryData);
            }

            // Keep the INQ number for the inquiry record and give the quotation its own QT reference.
            $quotationNumber = \App\Models\Booking\Booking::generateQuotationNumber();
            $inquiry->payload = array_merge((array) $inquiry->payload, [
                'quotation_number' => $quotationNumber,
            ]);
            $inquiry->save();
            $request->session()->put('quotation_success_inquiry_id', (string) $inquiry->id);

            // Trigger email notifications
            $this->sendQuotationRequestEmails($inquiry, $requestData, $vehicleGroup, $quotationNumber);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Your quotation request has been submitted successfully! Our team will contact you shortly.',
                    'confirmation_url' => route('checkout.success', [
                        'type' => 'quotation',
                        'reference' => $inquiry->inquiry_number,
                    ]),
                ]);
            }

            return redirect()->route('checkout.success', [
                'type' => 'quotation',
                'reference' => $inquiry->inquiry_number,
            ]);

        } catch (\Exception $e) {
            Log::error('Error processing quotation request', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->except([
                    '_token', '_inquiry_form_token', '_inquiry_website', 'cf-turnstile-response',
                ])
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'An error occurred while submitting your request. Please try again or contact us directly.',
                ], 500);
            }

            return back()->withInput()
                ->with('error', 'An error occurred while submitting your request. Please try again or contact us directly.');
        }
    }

    /**
     * Build the inquiry message with all relevant details
     */
    private function buildQuotationMessage(array $requestData, array $searchParams, VehicleGroup $vehicleGroup): string
    {
        $message = "QUOTATION REQUEST\n\n";
        $message .= "Vehicle Group: {$vehicleGroup->name}\n";
        $message .= "Customer: {$requestData['customer_name']}\n";
        $message .= "Email: {$requestData['customer_email']}\n";
        $message .= "Phone: {$requestData['customer_phone']}\n";

        if (!empty($requestData['company_name'])) {
            $message .= "Company: {$requestData['company_name']}\n";
        }

        $message .= "\nSERVICE DETAILS:\n";
        $message .= "Service Type: " . ($requestData['service_type_name'] ?? $requestData['service_type']) . "\n";
        if (!empty($requestData['extra_km_rate_label'])) {
            $message .= "Extra KM Rate: {$requestData['extra_km_rate_label']}\n";
        }

        if (!empty($requestData['pickup_location'])) {
            $message .= "Pickup: {$requestData['pickup_location']}\n";
        }
        if (!empty($requestData['dropoff_location'])) {
            $message .= "Dropoff: {$requestData['dropoff_location']}\n";
        }
        if (!empty($requestData['travel_date'])) {
            $message .= "Date: {$requestData['travel_date']}\n";
        }
        if (!empty($requestData['travel_time'])) {
            $message .= "Time: {$requestData['travel_time']}\n";
        }
        if (!empty($requestData['return_date'])) {
            $message .= "Return Date: {$requestData['return_date']}\n";
        }
        if (!empty($requestData['return_time'])) {
            $message .= "Return Time: {$requestData['return_time']}\n";
        }
        if (!empty($requestData['passengers'])) {
            $message .= "Passengers: {$requestData['passengers']}\n";
        }

        if (!empty($searchParams)) {
            $message .= "\nORIGINAL SEARCH CONTEXT:\n";
            if (isset($searchParams['pickup_location']['address'])) {
                $message .= "From: {$searchParams['pickup_location']['address']}\n";
            }
            if (isset($searchParams['dropoff_location']['address'])) {
                $message .= "To: {$searchParams['dropoff_location']['address']}\n";
            }
            if (isset($searchParams['from_date'])) {
                $message .= "Travel Date: {$searchParams['from_date']}\n";
            }
            if (isset($searchParams['from_time'])) {
                $message .= "Travel Time: {$searchParams['from_time']}\n";
            }
        }

        if (!empty($requestData['special_requirements'])) {
            $message .= "\nSPECIAL REQUIREMENTS:\n";
            $message .= $requestData['special_requirements'] . "\n";
        }

        $message .= "\nREASON FOR QUOTATION REQUEST:\n";
        $message .= "- Coordinates missing or pricing not available in automated system\n";
        $message .= "- Requires manual calculation and custom pricing\n";

        $message .= "\nSubmitted: " . now()->format('Y-m-d H:i:s') . "\n";

        return $message;
    }

    /**
     * Create a quotation inquiry and recover from rare inquiry_number collisions.
     */
    private function createQuotationInquiryWithRetry(array $inquiryData): \App\Models\Inquiry
    {
        return \App\Models\Inquiry::createWithUniqueNumber($inquiryData);
    }

    /**
     * Send email notifications for quotation requests
     */
    private function sendQuotationRequestEmails(\App\Models\Inquiry $inquiry, array $requestData, VehicleGroup $vehicleGroup, string $quotationNumber): void
    {
        try {
            // Send notification to corporate transport admin
            $adminEmail = config('mail.corporate_transport_admin', '');
            $this->mailDispatchService->sendToInternal(
                $adminEmail,
                new \App\Mail\QuotationRequestNotification($inquiry, $requestData, $vehicleGroup, $quotationNumber)
            );
        } catch (\Throwable $e) {
            Log::error('Error sending internal quotation request notification', [
                'inquiry_id' => $inquiry->id,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $this->mailDispatchService->sendToCustomer(
                $requestData['customer_email'],
                new \App\Mail\QuotationRequestConfirmation($inquiry, $requestData, $vehicleGroup, $quotationNumber)
            );
        } catch (\Throwable $e) {
            Log::error('Error sending quotation request emails', [
                'inquiry_id' => $inquiry->id,
                'inquiry_number' => $inquiry->inquiry_number ?? null,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Show the Corporate Transfers service page
     */
    public function corporateTransfers()
    {
        try {
            return view('corporate-transfers');
        } catch (\Exception $e) {
            Log::error('Error loading corporate-transfers page', [
                'error' => $e->getMessage()
            ]);
            return redirect()->route('home')->with('error', 'Unable to load the Corporate Transfers service page.');
        }
    }
}
