<?php

namespace App\Http\Controllers\Api\Tours;

use App\Http\Controllers\Controller;
use App\Models\PredefinedLocation;
use App\Models\Customer;
use App\Models\Service\ServicePackage;
use App\Models\Service\ServiceType;
use App\Models\Service\ServiceVehicleClassSetting;
use App\Models\Tours\TourActivity;
use App\Models\Tours\TourDestination;
use App\Models\User;
use App\Services\AIContentService;
use App\Services\BookingFlowService;
use App\Services\CurrencyService;
use App\Services\GoogleMapsService;
use App\Services\Tours\TourRoutePlanner;
use App\Services\Tours\TourFormConfiguration;
use App\Services\UserContextService;
use App\Services\WebsiteSettingsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class TourCatalogueController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:service-types.view')->only('manageIndex');
        $this->middleware('permission:service-types.edit')->only([
            'storeLocation',
            'updateLocation',
            'storeDestination',
            'updateDestination',
            'storeActivity',
            'updateActivity',
        ]);
    }

    public function publishedServices(Request $request, \App\Services\Tours\TourItineraryQuoteService $quotes): JsonResponse
    {
        $aiItineraryEnabled = filter_var(app(WebsiteSettingsService::class)->get('tour_ai_itinerary_enabled', true), FILTER_VALIDATE_BOOL);
        $roundTripRequired = filter_var(app(WebsiteSettingsService::class)->get('tour_round_trip_default', true), FILTER_VALIDATE_BOOL);
        $tourService = app(WebsiteSettingsService::class)->getTourService(true);
        $initialPricing = null;
        if ($request->filled('pricing_start_date') && $request->filled('pricing_duration_days')) {
            $initialPricing = $request->validate([
                'pricing_start_date' => 'required|date|after_or_equal:today',
                'pricing_duration_days' => 'required|integer|min:1|max:60',
                'pricing_adults' => 'required|integer|min:0|max:100',
                'pricing_children' => 'required|integer|min:0|max:100',
                'pricing_luggage' => 'required|integer|min:0|max:100',
                'pricing_package_id' => 'nullable|uuid',
            ]);
        }
        if ($initialPricing && !empty($initialPricing['pricing_package_id'])) {
            abort_unless(ServicePackage::query()
                ->whereKey($initialPricing['pricing_package_id'])
                ->where('service_type_id', $tourService?->id)
                ->where('is_active', true)
                ->exists(), 422, 'Choose an available Tour package.');
        }
        $services = collect($tourService ? [$tourService] : [])
            ->map(function (ServiceType $service) use ($aiItineraryEnabled, $roundTripRequired, $initialPricing, $quotes): array {
                $settings = ServiceVehicleClassSetting::query()
                    ->with('vehicleClass:id,name,description')
                    ->where('service_type_id', $service->id)
                    ->where('is_active', true)
                    ->where('is_hidden', false)
                    ->whereNotNull('eligible_vehicle_group_ids')
                    ->orderBy('sort_order')
                    ->get()
                    ->filter(function (ServiceVehicleClassSetting $setting): bool {
                        $ids = $setting->eligible_vehicle_group_ids ?? [];
                        return $ids !== [] && \App\Models\Vehicle\VehicleGroup::query()
                            ->whereIn('id', $ids)
                            ->where('is_active', true)->whereNull('deleted_at')
                            ->whereNotNull('passengers_count')->where('passengers_count', '>=', $setting->max_passengers)
                            ->whereNotNull('hand_luggages')->where('hand_luggages', '>=', $setting->max_luggage)->exists();
                    })
                    ->values();

                $classes = $settings->map(function (ServiceVehicleClassSetting $setting): array {
                    return [
                        'id' => $setting->vehicle_class_id,
                        'name' => $setting->vehicleClass?->name,
                        'display_name' => $setting->customer_display_name ?: $setting->vehicleClass?->name,
                        'description' => $setting->description ?: $setting->vehicleClass?->description,
                        'max_passengers' => $setting->max_passengers,
                        'max_luggage' => $setting->max_luggage,
                        'is_inquiry_only' => $setting->is_inquiry_only,
                    ];
                })->values();
                $packages = ServicePackage::query()
                    ->where('service_type_id', $service->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(['id', 'name', 'description', 'default_vehicle_class_id', 'allowed_upgrade_class_ids', 'tour_itinerary_template', 'tour_itinerary_template_version']);
                $classPrices = [];
                if ($initialPricing && $settings->isNotEmpty()) {
                    $package = !empty($initialPricing['pricing_package_id'])
                        ? $packages->firstWhere('id', $initialPricing['pricing_package_id'])
                        : ($packages->count() === 1 ? $packages->first() : null);
                    $initialItinerary = new \App\Models\Tours\TourItinerary([
                        'service_type_id' => (string) $service->id,
                        'vehicle_class_id' => (string) ($package?->default_vehicle_class_id ?: $settings->first()->vehicle_class_id),
                        'service_package_id' => $package?->id,
                        'start_date' => $initialPricing['pricing_start_date'],
                        'duration_days' => (int) $initialPricing['pricing_duration_days'],
                        'adult_count' => (int) $initialPricing['pricing_adults'],
                        'child_count' => (int) $initialPricing['pricing_children'],
                        'luggage_count' => (int) $initialPricing['pricing_luggage'],
                        'currency' => app(CurrencyService::class)->getSelectedCurrency(),
                        'pricing_context' => 'public',
                    ]);
                    $dailyRateRoute = [
                        'distance_km' => 0,
                        'quote' => ['status' => 'price_unavailable'],
                    ];
                    $initialOptions = $quotes->options($initialItinerary, [
                        'status' => 'ready',
                        'original' => $dailyRateRoute,
                        'suggested' => $dailyRateRoute,
                        'changed' => false,
                        'issues' => [],
                    ]);
                    $classPrices = $initialOptions['class_prices'] ?? [];
                }

                return [
                    'description' => $service->description,
                    'form_fields' => TourFormConfiguration::fields($service),
                    'ai_itinerary_helper_enabled' => $aiItineraryEnabled,
                    'ai_itinerary_helper_configured' => app(AIContentService::class)->isConfigured(),
                    'round_trip_required' => $roundTripRequired,
                    'classes' => $classes,
                    'class_prices' => $classPrices,
                    'packages' => $packages,
                ];
            });

        return response()->json(['success' => true, 'data' => ['services' => $services]]);
    }

    public function suggestPublicItinerary(Request $request, AIContentService $ai): JsonResponse
    {
        abort_unless(app(\App\Services\TurnstileVerification::class)->accepts($request, 'tour_ai_suggestion'), 422,
            'Complete the bot check before requesting trip suggestions.');

        return $this->makeItinerarySuggestion($request, $ai);
    }

    public function suggestItinerary(Request $request, AIContentService $ai): JsonResponse
    {
        $this->assertCustomerPortalUser($request);

        return $this->makeItinerarySuggestion($request, $ai);
    }

    private function makeItinerarySuggestion(Request $request, AIContentService $ai): JsonResponse
    {
        $data = $request->validate([
            'duration_days' => 'required|integer|min:1|max:14',
            'start_date' => 'nullable|date|after_or_equal:today',
            'interests' => 'nullable|string|max:500',
            'prompt' => 'nullable|string|max:2000',
            'preferences' => 'nullable|array|max:32',
            'preferences.*' => 'nullable|string|max:4000',
            'start_time' => 'nullable|date_format:H:i',
            'adults' => 'nullable|integer|min:0|max:100',
            'children' => 'nullable|integer|min:0|max:100',
            'luggage' => 'nullable|integer|min:0|max:100',
            'start_destination_id' => 'nullable|uuid',
            'round_trip' => 'nullable|boolean',
            'overnight_destination_ids' => 'nullable|array|max:14',
            'overnight_destination_ids.*' => 'nullable|uuid',
        ]);
        abort_unless(filter_var(app(WebsiteSettingsService::class)->get('tour_ai_itinerary_enabled', true), FILTER_VALIDATE_BOOL), 404);
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service, 404);
        $roundTripRequired = filter_var(app(WebsiteSettingsService::class)->get('tour_round_trip_default', true), FILTER_VALIDATE_BOOL);
        $destinations = TourDestination::query()->with([
            'location:id,name,city',
            'activities' => fn($query) => $query->where('is_published', true)->where('is_selectable', true)->orderBy('sort_order')->orderBy('name'),
        ])->where('service_type_id', $service->id)->where('is_published', true)
            ->orderBy('sort_order')->orderBy('name')->get();
        if ($destinations->isEmpty()) {
            throw ValidationException::withMessages(['tour' => 'No published tour places are available for suggestions.']);
        }

        $catalogue = $destinations->map(fn(TourDestination $destination): array => [
            'id' => (string) $destination->id,
            'name' => $destination->name,
            'description' => $destination->description,
            'city' => $destination->location?->city,
            'activities' => $destination->activities->map(fn(TourActivity $activity): array => [
                'id' => (string) $activity->id,
                'name' => $activity->name,
                'description' => $activity->description,
                'visit_duration_minutes' => (int) $activity->visit_duration_minutes,
            ])->values()->all(),
        ])->values()->all();

        $applicationTimezone = trim((string) config('app.timezone', 'UTC'));
        try {
            new \DateTimeZone($applicationTimezone);
        } catch (\Throwable) {
            $applicationTimezone = 'UTC';
        }
        $siteTimezone = trim((string) app(WebsiteSettingsService::class)->get('site_timezone', $applicationTimezone));
        try {
            new \DateTimeZone($siteTimezone);
        } catch (\Throwable) {
            $siteTimezone = $applicationTimezone;
        }
        $startDestination = $destinations->firstWhere('id', (string) ($data['start_destination_id'] ?? ''));
        $tripTimezone = trim((string) ($startDestination?->timezone ?: $siteTimezone));
        try {
            new \DateTimeZone($tripTimezone);
        } catch (\Throwable) {
            $tripTimezone = $siteTimezone;
        }

        try {
            $suggestion = $ai->suggestTourItinerary([
                'duration_days' => (int) $data['duration_days'],
                'today' => today($tripTimezone)->toDateString(),
                'timezone' => $tripTimezone,
                'start_date' => $data['start_date'] ?? null,
                'interests' => trim((string) ($data['interests'] ?? '')),
                'request' => trim((string) ($data['prompt'] ?? '')),
                'preferences' => $data['preferences'] ?? [],
                'start_time' => $data['start_time'] ?? '09:00',
                'adults' => (int) ($data['adults'] ?? 2),
                'children' => (int) ($data['children'] ?? 0),
                'luggage' => (int) ($data['luggage'] ?? 0),
                'start_destination_id' => $data['start_destination_id'] ?? null,
                'round_trip' => $roundTripRequired,
                'overnight_destination_ids' => $data['overnight_destination_ids'] ?? [],
            ], $catalogue);
            $duration = filter_var($suggestion['duration_days'] ?? $data['duration_days'], FILTER_VALIDATE_INT);
            if (!$duration || $duration < 1 || $duration > 14) {
                throw new \RuntimeException('The suggestion contains an invalid trip duration.');
            }
            $destinationIds = $destinations->pluck('id')->map(fn($id): string => (string) $id)->all();
            $startId = (string) ($suggestion['start_destination_id'] ?? $data['start_destination_id'] ?? '');
            if ($startId !== '' && !in_array($startId, $destinationIds, true)) {
                throw new \RuntimeException('The suggestion contains an unpublished start place.');
            }
            $startDate = $suggestion['start_date'] ?? ($data['start_date'] ?? null);
            if ($startDate !== null && (!is_string($startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || $startDate < today()->toDateString() || !checkdate((int) substr($startDate, 5, 2), (int) substr($startDate, 8, 2), (int) substr($startDate, 0, 4)))) {
                throw new \RuntimeException('The suggestion contains an invalid start date.');
            }
            $startTime = $suggestion['start_time'] ?? ($data['start_time'] ?? '09:00');
            if (!is_string($startTime) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTime)) throw new \RuntimeException('The suggestion contains an invalid start time.');
            $travellers = [];
            foreach (['adults' => 2, 'children' => 0, 'luggage' => 0] as $field => $default) {
                $value = filter_var($suggestion[$field] ?? $data[$field] ?? $default, FILTER_VALIDATE_INT);
                if ($value === false || $value < 0 || $value > 100) throw new \RuntimeException('The suggestion contains invalid passenger or luggage details.');
                $travellers[$field] = $value;
            }
            $roundTrip = $roundTripRequired;
            $overnights = $suggestion['overnight_destination_ids'] ?? [];
            if (!is_array($overnights)) throw new \RuntimeException('The suggestion contains invalid overnight locations.');
            if ($overnights && count($overnights) !== $duration) throw new \RuntimeException('The suggestion contains an incomplete set of overnight locations.');
            $currentOvernights = $data['overnight_destination_ids'] ?? [];
            $overnights = array_values(array_map(function (int $index) use ($overnights, $currentOvernights, $startId, $destinationIds): ?string {
                $id = (string) ($overnights[$index] ?? $currentOvernights[$index] ?? $startId);
                if ($id !== '' && !in_array($id, $destinationIds, true)) throw new \RuntimeException('The suggestion contains an unpublished overnight place.');
                return $id ?: null;
            }, range(0, $duration - 1)));
            if ($roundTrip && $startId) $overnights[$duration - 1] = $startId;
            $days = $this->validatedAiSuggestionDays($suggestion['days'], $duration, $destinations, $startId, $overnights);
        } catch (\Throwable $exception) {
            Log::warning('Tour itinerary suggestion unavailable.', ['service_type_id' => $service->id, 'error' => $exception->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Suggestions are temporarily unavailable. You can continue planning manually.',
            ], 503);
        }

        return response()->json(['success' => true, 'data' => [
            'duration_days' => $duration,
            'start_date' => $startDate,
            'start_destination_id' => $startId ?: null,
            'start_time' => $startTime,
            ...$travellers,
            'round_trip' => $roundTrip,
            'overnight_destination_ids' => $overnights,
            'days' => $days,
            'notice' => 'AI suggestions are an editable draft. Review locations and route; they do not confirm availability, price, tickets or reservations.',
        ]]);
    }

    private function validatedAiSuggestionDays(array $rawDays, int $duration, Collection $destinations, ?string $startId = null, array $overnights = []): array
    {
        $destinationIds = $destinations->pluck('id')->map(fn($id): string => (string) $id)->all();
        $activityParents = $destinations->flatMap(fn(TourDestination $destination) => $destination->activities->mapWithKeys(
            fn(TourActivity $activity): array => [(string) $activity->id => (string) $destination->id]
        ));
        if (count($rawDays) !== $duration) {
            throw new \RuntimeException('The suggestion did not include the requested trip days.');
        }

        $days = [];
        foreach ($rawDays as $day) {
            if (!is_array($day) || !is_numeric($day['day_number'] ?? null) || !is_array($day['stops'] ?? null)) {
                throw new \RuntimeException('The suggestion contains an invalid day.');
            }
            $number = (int) $day['day_number'];
            if ($number < 1 || $number > $duration || isset($days[$number]) || count($day['stops']) > 12) {
                throw new \RuntimeException('The suggestion contains an invalid day order.');
            }
            $stops = [];
            $seen = [];
            $endpointIds = array_filter([
                $number === 1 ? $startId : ($overnights[$number - 2] ?? null),
                $overnights[$number - 1] ?? null,
            ]);
            foreach ($day['stops'] as $stop) {
                if (!is_array($stop)) {
                    throw new \RuntimeException('The suggestion contains an invalid stop.');
                }
                $kind = $stop['kind'] ?? null;
                $id = (string) ($stop['catalogue_id'] ?? '');
                if (!in_array($kind, ['destination', 'activity'], true)
                    || ($kind === 'destination' && !in_array($id, $destinationIds, true))
                    || ($kind === 'activity' && !$activityParents->has($id))) {
                    throw new \RuntimeException('The suggestion included a place outside the published catalogue.');
                }
                if ($kind === 'destination' && in_array($id, $endpointIds, true)) continue;
                $key = $kind.':'.$id;
                if (!isset($seen[$key])) {
                    $stops[] = ['kind' => $kind, 'catalogue_id' => $id];
                    $seen[$key] = true;
                }
            }
            $days[$number] = ['day_number' => $number, 'stops' => $stops];
        }
        ksort($days);
        if (array_keys($days) !== range(1, $duration)) {
            throw new \RuntimeException('The suggestion did not include each trip day exactly once.');
        }

        return array_values($days);
    }

    private function assertCustomerPortalUser(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'An active customer profile is required.');
        $active = app(UserContextService::class)->resolveActiveContextFromRequest($user, $request);
        abort_unless($active && ($active['portal_profile'] ?? null) === 'customer', 403, 'An active customer profile is required.');
        abort_if($request->header('X-Active-Context-Id') && $request->header('X-Active-Context-Id') !== (string) $active['id'], 403);
        abort_if($request->header('X-Active-Context-Type') && $request->header('X-Active-Context-Type') !== 'customer', 403);
        abort_if($request->header('X-Active-Portal-Profile') && $request->header('X-Active-Portal-Profile') !== 'customer', 403);
        $context = $user->contexts()->whereKey($active['id'])->where('context_type', 'customer')->where('is_active', true)->first();
        $customer = $context?->context_id ? Customer::query()->find($context->context_id) : null;
        $owns = $customer && ((string) $customer->user_id === (string) $user->id
            || DB::table('customer_user_aliases')->where('user_id', $user->id)->where('customer_id', $customer->id)->exists());
        abort_unless($owns, 403, 'An active customer profile is required.');
    }

    public function published(): JsonResponse
    {
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service, 404);

        $destinations = TourDestination::query()
            ->with([
                'location:id,name,city,country,google_place_id,latitude,longitude,metadata',
                'activities' => fn($query) => $query
                    ->where('is_published', true)
                    ->with('location:id,name,city,country,google_place_id,latitude,longitude,metadata')
            ])
            ->where('service_type_id', $service->id)
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn(TourDestination $destination) => [
                'id' => $destination->id,
                'code' => $destination->code,
                'name' => $destination->name,
                'description' => $destination->description,
                'category' => $destination->category,
                'timezone' => $destination->timezone,
                'location' => $this->locationPayload($destination->location),
                'activities' => $destination->activities->map(fn(TourActivity $activity) => [
                    'id' => $activity->id,
                    'tour_destination_id' => $activity->tour_destination_id,
                    'code' => $activity->code,
                    'name' => $activity->name,
                    'description' => $activity->description,
                    'visit_duration_minutes' => $activity->visit_duration_minutes,
                    'is_selectable' => (bool) $activity->is_selectable,
                    'opens_at' => $activity->opens_at,
                    'closes_at' => $activity->closes_at,
                    'location' => $this->locationPayload($activity->location),
                ])->values(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'form_fields' => TourFormConfiguration::fields($service),
                'destinations' => $destinations,
            ],
            'activity_visit_note' => 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately. Activity booking will be introduced in a future release.',
        ]);
    }

    public function suggestRoute(Request $request, TourRoutePlanner $planner, BookingFlowService $bookingFlow, CurrencyService $currencyService): JsonResponse
    {
        $stops = $request->input('stops', []);
        foreach ($stops as &$stop) {
            $stop['arrival_time'] = $this->normalizeTourTime($stop['arrival_time'] ?? null);
        }
        unset($stop);
        $request->merge(['stops' => $stops]);

        $data = $request->validate([
            'vehicle_class_id' => 'required|uuid',
            'package_id' => 'nullable|uuid',
            'from_date' => 'required|date',
            'start_time' => 'sometimes|date_format:H:i',
            'duration_days' => 'required|integer|min:1|max:60',
            'adult_count' => 'required|integer|min:0|max:100',
            'child_count' => 'required|integer|min:0|max:100',
            'luggage_count' => 'required|integer|min:0|max:100',
            'currency' => 'nullable|string|size:3|exists:currencies,code',
            'stops' => 'required|array|min:2|max:40',
            'stops.*.visit_id' => 'required|string|max:100|distinct',
            'stops.*.kind' => ['required', Rule::in(['destination', 'activity'])],
            'stops.*.catalogue_id' => 'required|uuid',
            'stops.*.locked' => 'sometimes|boolean',
            'stops.*.arrival_time' => 'sometimes|nullable|date_format:H:i',
        ]);
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service, 404);
        $classSetting = ServiceVehicleClassSetting::query()
            ->where('service_type_id', $service->id)
            ->where('vehicle_class_id', $data['vehicle_class_id'])
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->firstOrFail();
        $partySize = $data['adult_count'] + $data['child_count'];
        if ($partySize < 1 || $partySize > $classSetting->max_passengers || $data['luggage_count'] > $classSetting->max_luggage) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'The selected class does not fit this party and luggage.']);
        }
        if (!empty($data['package_id'])) {
            $package = ServicePackage::query()
                ->where('service_type_id', $service->id)
                ->where('is_active', true)
                ->findOrFail($data['package_id']);
            $packageClasses = array_merge(
                [$package->default_vehicle_class_id],
                $package->allowed_upgrade_class_ids ?? []
            );
            if (!in_array($data['vehicle_class_id'], $packageClasses, true)) {
                throw ValidationException::withMessages(['vehicle_class_id' => 'Choose the package default class or one of its allowed upgrades.']);
            }
        }

        $visits = [];
        foreach ($data['stops'] as $stop) {
            if ($stop['kind'] === 'destination') {
                $destination = TourDestination::query()
                    ->where('service_type_id', $service->id)
                    ->where('is_published', true)
                    ->with('location:id,google_place_id')
                    ->findOrFail($stop['catalogue_id']);
                $location = $destination->location;
                $activity = null;
                $visitMinutes = 0;
                $name = $destination->name;
            } else {
                $activity = TourActivity::query()
                    ->where('is_published', true)
                    ->where('is_selectable', true)
                    ->whereHas('destination', fn($query) => $query
                        ->where('service_type_id', $service->id)
                        ->where('is_published', true))
                    ->with(['location:id,google_place_id', 'destination:id,name'])
                    ->findOrFail($stop['catalogue_id']);
                $location = $activity->location;
                $visitMinutes = $activity->visit_duration_minutes;
                $name = $activity->name;
            }
            if (!$location || !$location->google_place_id) {
                throw ValidationException::withMessages(['stops' => 'A selected Tour stop no longer has a Google Place ID.']);
            }

            $visits[] = [
                'id' => $stop['visit_id'],
                'catalogue_id' => $stop['catalogue_id'],
                'kind' => $stop['kind'],
                'name' => $name,
                'place_id' => $location->google_place_id,
                'visit_minutes' => $visitMinutes,
                'locked' => $stop['locked'] ?? false,
                ...($activity?->opens_at ? ['opens_at' => substr((string) $activity->opens_at, 0, 5)] : []),
                ...($activity?->closes_at ? ['closes_at' => substr((string) $activity->closes_at, 0, 5)] : []),
                ...(isset($stop['arrival_time']) ? ['arrival_time' => $stop['arrival_time']] : []),
            ];
        }

        $suggestion = $planner->suggest($visits, $data['start_time'] ?? '09:00');
        $baseCurrency = $currencyService->getBookingBaseCurrency();
        $targetCurrency = strtoupper($data['currency'] ?? $baseCurrency);
        $quote = function (?float $distance) use ($bookingFlow, $currencyService, $data, $service, $baseCurrency, $targetCurrency): ?array {
            if ($distance === null) {
                return null;
            }
            $pricing = $bookingFlow->calculateDynamicPricing([
                'service_type_id' => $service->id,
                'vehicle_class_id' => $data['vehicle_class_id'],
                'package_id' => $data['package_id'] ?? null,
                'from_date' => $data['from_date'],
                'to_date' => Carbon::parse($data['from_date'])->addDays($data['duration_days'] - 1)->toDateString(),
                'from_time' => '00:00',
                'to_time' => '23:59',
                'duration_days' => $data['duration_days'],
                'duration_minutes' => $data['duration_days'] * 1440,
                'number_of_days' => $data['duration_days'],
                'journey_distance' => $distance,
                'total_distance' => $distance,
                'pricing_context' => 'public',
                'mode' => 'full_calculation',
            ]);
            $pricing = $currencyService->convertPricingStructure($pricing, $baseCurrency, $targetCurrency);
            if (
                !isset($pricing['calculation_metadata']['definition_used'])
                || !is_numeric($pricing['total_amount'] ?? null)
                || !is_finite((float) $pricing['total_amount'])
                || (float) $pricing['total_amount'] < 0
            ) {
                Log::warning('Tour route price could not resolve a complete vehicle class rate.', [
                    'service_type_id' => $service->id,
                    'vehicle_class_id' => $data['vehicle_class_id'],
                    'distance_km' => $distance,
                    'reason_code' => data_get($pricing, 'calculation_metadata.reason_code'),
                    'candidate_failures' => data_get($pricing, 'calculation_metadata.candidate_failures', []),
                ]);

                return ['status' => 'quotation_required', 'reason' => 'Price on request. We’ll confirm the price with you before booking.'];
            }

            return [
                'status' => 'priced',
                'pricing_basis' => 'vehicle_class',
                'currency' => $targetCurrency,
                'total_amount' => (float) $pricing['total_amount'],
                'breakdown' => $pricing['breakdown'] ?? [],
            ];
        };
        $suggestion['original']['quote'] = $quote($suggestion['original']['distance_km']);
        $suggestion['suggested']['quote'] = $suggestion['original']['distance_km'] === $suggestion['suggested']['distance_km']
            ? $suggestion['original']['quote']
            : $quote($suggestion['suggested']['distance_km']);
        if (
            ($suggestion['original']['quote']['status'] ?? null) === 'priced'
            && ($suggestion['suggested']['quote']['status'] ?? null) === 'priced'
        ) {
            $suggestion['price_difference'] = round(
                $suggestion['suggested']['quote']['total_amount'] - $suggestion['original']['quote']['total_amount'],
                2
            );
        } else {
            $suggestion['price_difference'] = null;
        }

        return response()->json(['success' => true, 'data' => $suggestion]);
    }

    public function previewRoute(Request $request, TourRoutePlanner $planner, \App\Services\Tours\TourItineraryQuoteService $quotes): JsonResponse
    {
        $days = $request->input('days', []);
        foreach ($days as &$day) {
            if (!isset($day['stops']) || !is_array($day['stops'])) {
                continue;
            }
            foreach ($day['stops'] as &$stop) {
                $stop['arrival_time'] = $this->normalizeTourTime($stop['arrival_time'] ?? null);
            }
            unset($stop);
        }
        unset($day);
        $request->merge(['days' => $days]);

        $data = $request->validate([
            'vehicle_class_id' => 'required|uuid',
            'service_package_id' => 'nullable|uuid',
            'start_date' => 'required|date|after_or_equal:today',
            'duration_days' => 'required|integer|min:1|max:60',
            'adult_count' => 'required|integer|min:0|max:100',
            'child_count' => 'required|integer|min:0|max:100',
            'luggage_count' => 'required|integer|min:0|max:100',
            'days' => 'required|array|min:1|max:60',
            'days.*.day_number' => 'required|integer|min:1|max:60|distinct',
            'days.*.start_destination_id' => 'nullable|uuid',
            'days.*.end_destination_id' => 'nullable|uuid',
            'days.*.start_location' => 'nullable|array:name,place_id,latitude,longitude',
            'days.*.start_location.name' => 'required_with:days.*.start_location|string|max:255',
            'days.*.start_location.place_id' => 'nullable|string|max:255',
            'days.*.start_location.latitude' => 'required_with:days.*.start_location|numeric|between:-90,90',
            'days.*.start_location.longitude' => 'required_with:days.*.start_location|numeric|between:-180,180',
            'days.*.end_location' => 'nullable|array:name,place_id,latitude,longitude',
            'days.*.end_location.name' => 'required_with:days.*.end_location|string|max:255',
            'days.*.end_location.place_id' => 'nullable|string|max:255',
            'days.*.end_location.latitude' => 'required_with:days.*.end_location|numeric|between:-90,90',
            'days.*.end_location.longitude' => 'required_with:days.*.end_location|numeric|between:-180,180',
            'days.*.start_time' => 'required|date_format:H:i',
            'days.*.stops' => 'present|array|max:38',
            'days.*.stops.*.visit_id' => 'required|string|max:100|distinct',
            'days.*.stops.*.kind' => ['required', Rule::in(['destination', 'activity'])],
            'days.*.stops.*.catalogue_id' => 'required|uuid',
            'days.*.stops.*.locked' => 'sometimes|boolean',
            'days.*.stops.*.arrival_time' => 'sometimes|nullable|date_format:H:i',
        ]);
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service, 404);
        abort_unless((int) $data['duration_days'] === count($data['days']), 422, 'Add one route plan for every trip day.');
        foreach ($data['days'] as $day) {
            abort_unless(($day['start_destination_id'] ?? null) || ($day['start_location'] ?? null), 422, 'Choose a start location for each day.');
            abort_unless(($day['end_destination_id'] ?? null) || ($day['end_location'] ?? null), 422, 'Choose an end location for each day.');
        }
        if (filter_var(app(WebsiteSettingsService::class)->get('tour_round_trip_default', true), FILTER_VALIDATE_BOOL)) {
            $orderedDays = collect($data['days'])->sortBy('day_number')->values();
            $start = $orderedDays->first();
            $finish = $orderedDays->last();
            $sameEndpoint = !empty($start['start_destination_id']) && !empty($finish['end_destination_id'])
                ? (string) $start['start_destination_id'] === (string) $finish['end_destination_id']
                : !empty($start['start_location']) && !empty($finish['end_location'])
                    && ((!empty($start['start_location']['place_id']) && $start['start_location']['place_id'] === ($finish['end_location']['place_id'] ?? null))
                        || ((float) $start['start_location']['latitude'] === (float) $finish['end_location']['latitude']
                            && (float) $start['start_location']['longitude'] === (float) $finish['end_location']['longitude']));
            abort_unless(
                $sameEndpoint,
                422,
                'The final day must end where the tour starts.'
            );
        }
        abort_unless(ServiceVehicleClassSetting::query()
            ->where('service_type_id', $service->id)
            ->where('vehicle_class_id', $data['vehicle_class_id'])
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->exists(), 422, 'Choose an available Tour vehicle.');
        if (!empty($data['service_package_id'])) {
            abort_unless(ServicePackage::query()
                ->whereKey($data['service_package_id'])
                ->where('service_type_id', $service->id)
                ->where('is_active', true)
                ->exists(), 422, 'Choose an available Tour package.');
        }
        $totalStops = collect($data['days'])->sum(fn (array $day): int => count($day['stops']));
        if ($totalStops > 38) {
            throw ValidationException::withMessages(['days' => 'A live Tour route can include up to 38 selected stops.']);
        }

        $destinationStop = function (string $destinationId, string $visitId) use ($service): array {
            $destination = TourDestination::query()
                ->where('service_type_id', $service->id)
                ->where('is_published', true)
                ->with('location:id,google_place_id')
                ->findOrFail($destinationId);
            if (!$destination->location?->google_place_id) {
                throw ValidationException::withMessages(['days' => 'A selected Tour place is missing its route location.']);
            }

            return [
                'id' => $visitId, 'kind' => 'destination', 'catalogue_id' => (string) $destination->id,
                'name' => $destination->name, 'place_id' => $destination->location->google_place_id,
                'visit_minutes' => 0, 'locked' => true,
            ];
        };

        $routeEndpoint = function (array $day, string $prefix, string $visitId) use ($destinationStop): array {
            $id = $day[$prefix.'_destination_id'] ?? null;
            if ($id) return $destinationStop((string) $id, $visitId);
            $location = $day[$prefix.'_location'];
            return [
                'id' => $visitId,
                'kind' => 'endpoint',
                'name' => $location['name'],
                ...(!empty($location['place_id']) ? ['place_id' => $location['place_id']] : [
                    'latitude' => (float) $location['latitude'], 'longitude' => (float) $location['longitude'],
                ]),
                'locked' => true,
            ];
        };
        $routeDays = [];
        foreach ($data['days'] as $day) {
            $visits = [];
            foreach ($day['stops'] as $stop) {
                if ($stop['kind'] === 'destination') {
                    $destination = TourDestination::query()
                        ->where('service_type_id', $service->id)
                        ->where('is_published', true)
                        ->with('location:id,google_place_id')
                        ->findOrFail($stop['catalogue_id']);
                    $location = $destination->location;
                    $name = $destination->name;
                    $visitMinutes = 0;
                    $opensAt = $closesAt = null;
                } else {
                    $activity = TourActivity::query()
                        ->where('is_published', true)
                        ->where('is_selectable', true)
                        ->whereHas('destination', fn ($query) => $query->where('service_type_id', $service->id)->where('is_published', true))
                        ->with('location:id,google_place_id')
                        ->findOrFail($stop['catalogue_id']);
                    $location = $activity->location;
                    $name = $activity->name;
                    $visitMinutes = (int) $activity->visit_duration_minutes;
                    $opensAt = $activity->opens_at ? substr((string) $activity->opens_at, 0, 5) : null;
                    $closesAt = $activity->closes_at ? substr((string) $activity->closes_at, 0, 5) : null;
                }
                if (!$location?->google_place_id) {
                    throw ValidationException::withMessages(['days' => 'A selected Tour stop is missing its route location.']);
                }
                $visits[] = [
                    'id' => $stop['visit_id'], 'kind' => $stop['kind'], 'catalogue_id' => (string) $stop['catalogue_id'],
                    'name' => $name, 'place_id' => $location->google_place_id,
                    'visit_minutes' => $visitMinutes, 'locked' => (bool) ($stop['locked'] ?? false),
                    ...($opensAt ? ['opens_at' => $opensAt] : []),
                    ...($closesAt ? ['closes_at' => $closesAt] : []),
                    ...(isset($stop['arrival_time']) ? ['arrival_time' => $stop['arrival_time']] : []),
                ];
            }

            $routeDays[] = [
                'day_number' => (int) $day['day_number'],
                'start_time' => $day['start_time'],
                'locked' => false,
                'start' => $routeEndpoint($day, 'start', 'day-'.$day['day_number'].'-start'),
                'visits' => $visits,
                'end' => $routeEndpoint($day, 'end', 'day-'.$day['day_number'].'-end'),
            ];
        }

        try {
            $route = $planner->measureDays($routeDays);
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['success' => true, 'data' => [
                'status' => 'unavailable',
                'reason' => 'We could not refresh the road route right now. Your selected places are still saved in the plan.',
            ]]);
        }

        if (in_array($route['status'] ?? null, ['ready', 'review_required'], true)
            && is_numeric($route['distance_km'] ?? null)) {
            $itinerary = new \App\Models\Tours\TourItinerary([
                'service_type_id' => (string) $service->id,
                'vehicle_class_id' => (string) $data['vehicle_class_id'],
                'service_package_id' => $data['service_package_id'] ?? null,
                'start_date' => $data['start_date'],
                'duration_days' => (int) $data['duration_days'],
                'adult_count' => (int) $data['adult_count'],
                'child_count' => (int) $data['child_count'],
                'luggage_count' => (int) $data['luggage_count'],
                'currency' => app(\App\Services\CurrencyService::class)->getSelectedCurrency(),
                'pricing_context' => 'public',
            ]);
            $routeForQuote = $route + ['quote' => ['status' => 'price_unavailable']];
            $options = $quotes->options($itinerary, [
                'status' => $route['status'],
                'original' => $routeForQuote,
                'suggested' => $routeForQuote,
                'changed' => false,
                'issues' => $route['issues'] ?? [],
            ]);
            $route['quote'] = $options['original']['quote'];
            $route['class_prices'] = $options['class_prices'] ?? [];
        }

        return response()->json(['success' => true, 'data' => $route]);
    }

    public function manageIndex(): JsonResponse
    {
        $service = app(WebsiteSettingsService::class)->getTourService();
        $this->assertClassPriced($service);

        return response()->json([
            'success' => true,
            'data' => [
                'form_fields' => TourFormConfiguration::fields($service),
                'locations' => PredefinedLocation::withInactive()->where('type', 'tour')->orderBy('sort_order')->orderBy('name')
                    ->get(['id', 'name', 'code', 'type', 'city', 'country', 'is_active', 'sort_order', 'description', 'google_place_id']),
                'destinations' => TourDestination::withInactive()
                    ->with([
                        'location' => fn ($query) => $query->withInactive()->select(['id', 'name', 'code', 'city', 'country', 'is_active', 'description', 'google_place_id']),
                        'activities' => fn($query) => $query->withInactive()->with([
                            'location' => fn ($locationQuery) => $locationQuery->withInactive()->select(['id', 'name', 'code', 'city', 'country', 'is_active', 'description', 'google_place_id']),
                        ]),
                    ])
                    ->where('service_type_id', $service->id)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(),
            ],
        ]);
    }

    public function storeLocation(Request $request): JsonResponse
    {
        $location = PredefinedLocation::create($this->validateLocation($request));

        return response()->json(['success' => true, 'data' => $location], 201);
    }

    public function updateLocation(Request $request, PredefinedLocation $location): JsonResponse
    {
        abort_unless($location->type === 'tour', 404);
        $location->update($this->validateLocation($request, true));

        return response()->json(['success' => true, 'data' => PredefinedLocation::withInactive()->findOrFail($location->id)]);
    }

    public function storeDestination(Request $request): JsonResponse
    {
        $data = $this->validateDestination($request);
        $service = app(WebsiteSettingsService::class)->getTourService();
        $this->assertClassPriced($service);
        $this->assertMappedTourLocation($data['predefined_location_id']);
        $destination = TourDestination::create([...$data, 'service_type_id' => $service->id]);

        return response()->json(['success' => true, 'data' => $destination->load('location')], 201);
    }

    public function updateDestination(Request $request, TourDestination $destination): JsonResponse
    {
        $data = $this->validateDestination($request, true);
        $service = app(WebsiteSettingsService::class)->getTourService();
        $this->assertClassPriced($service);
        abort_unless((string) $destination->service_type_id === (string) $service->id, 404);
        $locationId = $data['predefined_location_id'] ?? $destination->predefined_location_id;
        $this->assertMappedTourLocation($locationId);
        $destination->update($data);

        return response()->json(['success' => true, 'data' => $destination->fresh()->load('location')]);
    }

    public function storeActivity(Request $request): JsonResponse
    {
        $data = $this->validateActivity($request);
        $destination = TourDestination::findOrFail($data['tour_destination_id']);
        $this->assertClassPriced($destination->serviceType);
        $this->assertMappedTourLocation($data['predefined_location_id']);
        $activity = $destination->activities()->create($data);

        return response()->json(['success' => true, 'data' => $activity->load('location')], 201);
    }

    public function updateActivity(Request $request, TourActivity $activity): JsonResponse
    {
        $data = $this->validateActivity($request, true);
        $destination = TourDestination::findOrFail($data['tour_destination_id'] ?? $activity->tour_destination_id);
        $this->assertClassPriced($destination->serviceType);
        $this->assertMappedTourLocation($data['predefined_location_id'] ?? $activity->predefined_location_id);
        $activity->update($data);

        return response()->json(['success' => true, 'data' => $activity->fresh()->load('location', 'destination')]);
    }

    private function validateLocation(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $data = $request->validate([
            'name' => [$required, 'string', 'max:255'],
            'code' => [$required, 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('predefined_locations', 'code')->ignore($request->route('location'))],
            'google_place_id' => [$required, 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $data['type'] = 'tour';
        if (!$partial) {
            $data['is_active'] = $data['is_active'] ?? true;
            $data['address'] = null;
            $data['latitude'] = 0;
            $data['longitude'] = 0;
        }

        return $data;
    }

    private function validateDestination(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $destination = $request->route('destination');
        $serviceTypeId = app(WebsiteSettingsService::class)->getTourService()?->id;
        abort_unless($serviceTypeId, 404);

        return $request->validate([
            'predefined_location_id' => [$required, 'uuid', 'exists:predefined_locations,id'],
            'code' => [$required, 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('tour_destinations', 'code')->where('service_type_id', $serviceTypeId)->ignore($destination)],
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'timezone' => [$required, 'string', 'timezone'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }

    private function validateActivity(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $activity = $request->route('activity');
        $destinationId = $request->input('tour_destination_id') ?? $activity?->tour_destination_id;

        $data = $request->validate([
            'tour_destination_id' => [$required, 'uuid', 'exists:tour_destinations,id'],
            'predefined_location_id' => [$required, 'uuid', 'exists:predefined_locations,id'],
            'code' => [$required, 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('tour_activities', 'code')->where('tour_destination_id', $destinationId)->ignore($activity)],
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'visit_duration_minutes' => [$required, 'integer', 'min:1', 'max:1440'],
            'opens_at' => ['nullable', 'date_format:H:i'],
            'closes_at' => ['nullable', 'date_format:H:i'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_published' => ['sometimes', 'boolean'],
            'is_selectable' => ['sometimes', 'boolean'],
        ]);
        if (!empty($data['opens_at']) && !empty($data['closes_at']) && $data['closes_at'] <= $data['opens_at']) {
            throw ValidationException::withMessages(['closes_at' => 'Closing time must be later than opening time.']);
        }

        return $data;
    }

    private function normalizeTourTime(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    private function assertClassPriced(?ServiceType $service): void
    {
        if (!$service || !app(WebsiteSettingsService::class)->isTourService($service)) {
            abort(404);
        }
    }

    private function assertMappedTourLocation(string $locationId): void
    {
        $location = PredefinedLocation::query()->findOrFail($locationId);
        if ($location->type !== 'tour' || !$location->is_active || !$location->google_place_id) {
            throw ValidationException::withMessages(['predefined_location_id' => 'Choose a Tours location mapped and verified with Google Places.']);
        }
    }

    private function locationPayload(?PredefinedLocation $location): ?array
    {
        if (!$location) {
            return null;
        }

        $metadata = $location->metadata ?? [];
        $googleCoordinatesTracked = ($metadata['coordinates_source'] ?? null) === 'google_places';
        $hasCoordinates = $location->latitude !== null && $location->longitude !== null
            && ((float) $location->latitude !== 0.0 || (float) $location->longitude !== 0.0);
        if ($googleCoordinatesTracked && $hasCoordinates) {
            $currentHash = hash('sha256', sprintf('%.6f,%.6f', (float) $location->latitude, (float) $location->longitude));
            if (!hash_equals((string) ($metadata['google_coordinates_hash'] ?? ''), $currentHash)) {
                unset($metadata['coordinates_source'], $metadata['google_coordinates_cached_at'], $metadata['google_coordinates_hash']);
                $location->metadata = $metadata;
                $location->save();
                $googleCoordinatesTracked = false;
            }
        }

        if (!$hasCoordinates && $location->google_place_id) {
            $coordinates = app(GoogleMapsService::class)->coordinatesForPlaceId($location->google_place_id);
            if ($coordinates) {
                $location->latitude = $coordinates['latitude'];
                $location->longitude = $coordinates['longitude'];
                $metadata = $location->metadata ?? [];
                $metadata['coordinates_source'] = 'google_places';
                $metadata['google_coordinates_cached_at'] = now()->toIso8601String();
                $metadata['google_coordinates_hash'] = hash('sha256', sprintf('%.6f,%.6f', $coordinates['latitude'], $coordinates['longitude']));
                $location->metadata = $metadata;
                $location->save();
                $hasCoordinates = true;
            }
        }

        return [
            'id' => $location->id,
            'name' => $location->name,
            'city' => $location->city,
            'country' => $location->country,
            'latitude' => $hasCoordinates ? (float) $location->latitude : null,
            'longitude' => $hasCoordinates ? (float) $location->longitude : null,
        ];
    }
}
