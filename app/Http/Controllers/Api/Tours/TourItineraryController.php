<?php

namespace App\Http\Controllers\Api\Tours;

use App\Http\Controllers\Controller;
use App\Models\Service\ServicePackage;
use App\Models\Service\ServiceType;
use App\Models\Service\ServiceVehicleClassSetting;
use App\Models\Tours\TourActivity;
use App\Models\Tours\TourDestination;
use App\Models\Tours\TourItinerary;
use App\Models\Tours\TourItineraryDay;
use App\Models\Tours\TourQuote;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\User;
use App\Mail\InquiryConfirmationMail;
use App\Services\UserContextService;
use App\Services\MailDispatchService;
use App\Services\Sms\SmsAutomationService;
use App\Services\Tours\TourBookingConversionService;
use App\Services\WebsiteSettingsService;
use Illuminate\Support\Facades\Validator;
use App\Services\Tours\TourItineraryQuoteService;
use App\Services\Tours\TourFormConfiguration;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TourItineraryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->customerPortalProfile($request);
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        $drafts = $service ? TourItinerary::query()
            ->where('user_id', $request->user()->id)
            ->where('service_type_id', $service->id)
            ->whereIn('status', ['draft', 'quoted', 'accepted'])
            ->with('serviceType:id,name')
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get(['id', 'start_date', 'duration_days', 'status', 'updated_at'])
            ->map(fn(TourItinerary $itinerary): array => [
                'id' => $itinerary->id,
                'service_name' => $itinerary->serviceType?->name,
                'start_date' => $itinerary->start_date?->toDateString(),
                'duration_days' => (int) $itinerary->duration_days,
                'status' => $itinerary->status,
                'updated_at' => $itinerary->updated_at?->toIso8601String(),
            ])->values() : collect();

        return response()->json(['success' => true, 'data' => $drafts]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateItinerary($request);
        $data['child_seat_count'] = (int) ($data['child_seat_count'] ?? 0);
        $this->customerPortalProfile($request);
        $service = $this->assertConfiguration($data);
        $data['custom_answers'] = TourFormConfiguration::validate($service, $request->input('custom_answers', []));
        $data['custom_fields_snapshot'] = TourFormConfiguration::fields($service);
        $package = !empty($data['service_package_id']) ? ServicePackage::findOrFail($data['service_package_id']) : null;
        $data['service_package_template_version'] = $data['service_package_template_version'] ?? ($package?->tour_itinerary_template ? $package->tour_itinerary_template_version : null);

        $itinerary = DB::transaction(function () use ($request, $data, $service): TourItinerary {
            $itinerary = TourItinerary::create([
                ...$this->itineraryFields($data),
                'user_id' => $request->user()->id,
                'service_type_id' => $service->id,
                'pricing_context' => $request->route('tour_pricing_context') === 'portal' ? 'portal' : 'public',
                'revision' => 1,
                'status' => 'draft',
            ]);
            $this->saveDays($itinerary, $data, $request->route('tour_pricing_context') !== 'portal');

            return $itinerary;
        });

        return response()->json(['success' => true, 'data' => $this->payload($itinerary)], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $itinerary = $this->ownedItinerary($request, $id);

        return response()->json(['success' => true, 'data' => $this->payload($itinerary)]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $this->validateItinerary($request, true);
        $itinerary = TourItinerary::query()->where('user_id', $request->user()->id)->findOrFail($id);
        $data['child_seat_count'] = array_key_exists('child_seat_count', $data)
            ? (int) $data['child_seat_count']
            : (int) $itinerary->child_seat_count;
        abort_unless(in_array($itinerary->status, ['draft', 'quoted'], true), 409, 'An accepted or converted itinerary cannot be edited here.');
        $service = $this->assertConfiguration($data);
        abort_unless((string) $service->id === (string) $itinerary->service_type_id, 404);
        $data['custom_answers'] = TourFormConfiguration::validate($service, $request->input('custom_answers', []));
        $data['custom_fields_snapshot'] = TourFormConfiguration::fields($service);
        if (!array_key_exists('service_package_template_version', $data)) {
            $samePackage = (string) ($data['service_package_id'] ?? '') === (string) ($itinerary->service_package_id ?? '');
            $package = !empty($data['service_package_id']) ? ServicePackage::findOrFail($data['service_package_id']) : null;
            $data['service_package_template_version'] = $samePackage
                ? $itinerary->service_package_template_version
                : ($package?->tour_itinerary_template ? $package->tour_itinerary_template_version : null);
        }

        $updated = DB::transaction(function () use ($request, $data, $itinerary): TourItinerary {
            $locked = TourItinerary::query()->where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($itinerary->id);
            if ($locked->revision !== (int) $data['expected_revision']) {
                abort(409, 'This itinerary changed since it was loaded. Reload it before saving.');
            }

            $locked->quotes()->whereIn('status', ['current', 'accepted'])->update(['status' => 'superseded']);
            $locked->days()->withTrashed()->get()->each(fn(TourItineraryDay $day) => $day->forceDelete());
            $locked->fill($this->itineraryFields($data));
            $locked->revision++;
            $locked->status = 'draft';
            $locked->review_inquiry_id = null;
            $locked->save();
            $this->saveDays($locked, $data, $request->route('tour_pricing_context') !== 'portal');

            return $locked;
        });

        return response()->json(['success' => true, 'data' => $this->payload($updated)]);
    }

    public function routeOptions(Request $request, string $id, TourItineraryQuoteService $quoteService): JsonResponse
    {
        $data = $request->validate(['expected_revision' => 'required|integer|min:1']);
        $itinerary = $this->ownedItinerary($request, $id)->load('days.stops');
        if ($itinerary->revision !== (int) $data['expected_revision']) {
            abort(409, 'This itinerary changed. Reload it before requesting route options.');
        }

        return response()->json(['success' => true, 'data' => $quoteService->options($itinerary)]);
    }

    public function applyRoute(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:1',
            'days' => 'required|array',
            'custom_answers' => 'sometimes|array|max:40',
            'days.*.day_number' => 'required|integer|min:1|max:60|distinct:strict',
            'days.*.stop_ids' => 'present|array|max:40',
            'days.*.stop_ids.*' => 'required|uuid|distinct:strict',
        ]);
        $updated = DB::transaction(function () use ($request, $id, $data): TourItinerary {
            $itinerary = TourItinerary::query()->where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($id);
            if ($itinerary->revision !== (int) $data['expected_revision']) {
                abort(409, 'This itinerary changed. Reload it before applying the route.');
            }
            abort_unless(in_array($itinerary->status, ['draft', 'quoted'], true), 409, 'An accepted or converted itinerary cannot be edited here.');
            if (count($data['days']) !== $itinerary->duration_days) {
                throw ValidationException::withMessages(['days' => 'Include the current stop order for every trip day.']);
            }
            $orders = collect($data['days'])->keyBy('day_number');
            if ($orders->count() !== $itinerary->duration_days) {
                throw ValidationException::withMessages(['days' => 'Each trip day must appear exactly once.']);
            }
            $existingStops = collect();
            $currentByDay = [];
            foreach ($itinerary->days as $day) {
                $requested = $orders->get($day->day_number);
                if (!$requested) {
                    throw ValidationException::withMessages(['days' => 'Each trip day must appear exactly once.']);
                }
                $stops = $day->stops()->with('activity')->orderBy('sequence')->get();
                $currentByDay[$day->day_number] = $stops->pluck('id')->map(fn($stopId) => (string) $stopId)->values()->all();
                foreach ($stops as $position => $stop) {
                    $groupDestinationId = $stop->tour_destination_id ?: $stop->activity?->tour_destination_id;
                    $existingStops->put((string) $stop->id, ['stop' => $stop, 'day' => (int) $day->day_number, 'position' => $position, 'group' => (string) ($groupDestinationId ?: $stop->id)]);
                }
            }
            $requestedIds = collect($data['days'])->flatMap(fn(array $day) => $day['stop_ids'])->map(fn($stopId) => (string) $stopId);
            if ($requestedIds->count() !== $existingStops->count()
                || $requestedIds->unique()->count() !== $existingStops->count()
                || $requestedIds->sort()->values()->all() !== $existingStops->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['days' => 'A route suggestion must keep every selected visit exactly once.']);
            }
            foreach ($itinerary->days as $day) {
                $requested = array_map('strval', $orders->get($day->day_number)['stop_ids']);
                if ($day->is_locked && $requested !== $currentByDay[$day->day_number]) {
                    throw ValidationException::withMessages(['days' => 'Visits on a locked day cannot be moved.']);
                }
                foreach ($requested as $position => $stopId) {
                    $entry = $existingStops->get($stopId);
                    if (($entry['stop']->is_locked || $entry['stop']->arrival_time)
                        && ($entry['day'] !== (int) $day->day_number || $entry['position'] !== $position)) {
                        throw ValidationException::withMessages(['days' => 'Keep locked or time-constrained visits in their saved position.']);
                    }
                }
            }
            $groupDays = [];
            foreach ($data['days'] as $requestedDay) {
                foreach ($requestedDay['stop_ids'] as $stopId) {
                    $group = $existingStops->get((string) $stopId)['group'];
                    if (isset($groupDays[$group]) && $groupDays[$group] !== (int) $requestedDay['day_number']) {
                        throw ValidationException::withMessages(['days' => 'Keep a place and its selected activities on the same day.']);
                    }
                    $groupDays[$group] = (int) $requestedDay['day_number'];
                }
            }
            foreach ($existingStops as $entry) {
                $entry['stop']->sequence += 100;
                $entry['stop']->save();
            }
            foreach ($itinerary->days as $day) {
                foreach ($orders->get($day->day_number)['stop_ids'] as $position => $stopId) {
                    $stop = $existingStops->get((string) $stopId)['stop'];
                    $stop->tour_itinerary_day_id = $day->id;
                    $stop->sequence = $position + 1;
                    $stop->save();
                }
            }
            $itinerary->quotes()->whereIn('status', ['current', 'accepted'])->update(['status' => 'superseded']);
            $itinerary->revision++;
            $itinerary->status = 'draft';
            $itinerary->review_inquiry_id = null;
            $itinerary->save();

            return $itinerary;
        });

        return response()->json(['success' => true, 'data' => $this->payload($updated)]);
    }

    public function quote(Request $request, string $id, TourItineraryQuoteService $quoteService): JsonResponse
    {
        $data = $request->validate(['expected_revision' => 'required|integer|min:1']);
        $itinerary = $this->ownedItinerary($request, $id)->load('days.stops');
        if ($itinerary->revision !== (int) $data['expected_revision']) {
            abort(409, 'This itinerary changed. Reload it before requesting a quote.');
        }
        $quote = $quoteService->createQuote($itinerary, (int) $data['expected_revision']);

        return response()->json(['success' => true, 'data' => $this->publicQuote($quote)]);
    }

    public function acceptQuote(Request $request, string $id, string $quoteId, TourItineraryQuoteService $quoteService): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:1',
            'accept_terms' => 'required|accepted',
        ]);
        $itinerary = $this->ownedItinerary($request, $id);
        $channel = $request->route('tour_booking_context') === 'internal' ? 'staff' : 'customer';
        $quote = $quoteService->accept($itinerary, $quoteId, (int) $data['expected_revision'], (string) $request->user()->id, $channel);

        return response()->json(['success' => true, 'data' => $this->publicQuote($quote)]);
    }

    public function requestQuotation(Request $request, string $id, SmsAutomationService $sms, MailDispatchService $mail): JsonResponse
    {
        $customer = $this->customerPortalProfile($request);
        $user = $request->user();
        $inquiry = DB::transaction(function () use ($id, $customer, $user): Inquiry {
            $itinerary = TourItinerary::query()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($itinerary->status, ['draft', 'quoted', 'accepted'], true) && !$itinerary->booking_id, 409, 'This trip can no longer accept a quote request.');
            if ($itinerary->review_inquiry_id) {
                return Inquiry::query()->findOrFail($itinerary->review_inquiry_id);
            }
            $itinerary->load(['serviceType', 'package', 'vehicleClass', 'days.stops.activity', 'days.stops.destination']);
            $quote = $itinerary->quotes()->whereIn('status', ['current', 'accepted'])->latest()->first();
            $routeSnapshot = $quote?->route_snapshot;
            $days = $itinerary->days->map(function ($day) use ($routeSnapshot): array {
                $routeDay = collect(data_get($routeSnapshot, 'days', []))->firstWhere('day_number', (int) $day->day_number);
                $schedule = collect($routeDay['schedule'] ?? [])->keyBy('stop_id');

                return [
                    'day_number' => $day->day_number,
                    'date' => $day->service_date,
                    'timezone' => $day->timezone,
                    'start_time' => substr((string) $day->start_time, 0, 5),
                    'start' => $day->start_location_snapshot,
                    'end' => $day->end_location_snapshot,
                    'stops' => $day->stops->map(function ($stop) use ($schedule): array {
                        $timing = $schedule->get((string) $stop->id, []);

                        return [
                            'kind' => $stop->kind,
                            'name' => $stop->activity?->name ?? $stop->destination?->name,
                            'location' => $stop->location_snapshot,
                            'visit_duration_minutes' => $stop->visit_duration_minutes,
                            'arrival_time' => $stop->arrival_time ? substr((string) $stop->arrival_time, 0, 5) : null,
                            'estimated_arrival' => $timing['estimated_arrival'] ?? null,
                            'opens_at' => $timing['opens_at'] ?? null,
                            'closes_at' => $timing['closes_at'] ?? null,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
            $inquiry = Inquiry::createWithUniqueNumber([
                'customer_id' => $customer->id,
                'name' => trim((string) $user->first_name.' '.(string) $user->last_name),
                'email' => $user->email,
                'phone' => $user->phone,
                'inquiry_type' => 'tour_quotation',
                'subject' => 'Tour quote request',
                'message' => 'The customer requested a price for the saved Tour plan. No vehicle has been booked or reserved.',
                'status' => 'open',
                'source' => 'customer_portal',
                'created_user_id' => $user->id,
                'payload' => [
                    'tour_itinerary_id' => (string) $itinerary->id,
                    'revision' => (int) $itinerary->revision,
                    'service_type' => $itinerary->serviceType?->name,
                    'package' => $itinerary->package?->name,
                    'vehicle_class' => $itinerary->vehicleClass?->name,
                    'start_date' => $itinerary->start_date?->toDateString(),
                    'duration_days' => (int) $itinerary->duration_days,
                    'party' => ['adults' => (int) $itinerary->adult_count, 'children' => (int) $itinerary->child_count, 'child_seats' => (int) $itinerary->child_seat_count, 'luggage' => (int) $itinerary->luggage_count],
                    'quote' => $quote ? [
                        'status' => $quote->status,
                        'currency' => $quote->currency,
                        'total_amount' => (float) $quote->total_amount,
                        'distance_km' => (float) $quote->distance_km,
                        'expires_at' => $quote->expires_at?->toIso8601String(),
                    ] : null,
                    'days' => $days,
                    'custom_answers' => $itinerary->custom_answers ?? [],
                    'custom_fields' => $itinerary->custom_fields_snapshot ?? [],
                ],
            ]);
            $itinerary->review_inquiry_id = $inquiry->id;
            $itinerary->save();

            return $inquiry;
        }, 3);

        if ($inquiry->wasRecentlyCreated) {
            try {
                $sms->queueWebsiteInquiryReceived($inquiry);
            } catch (\Throwable $exception) {
                report($exception);
            }

            try {
                $mail->sendToCustomer((string) $inquiry->email, new InquiryConfirmationMail($inquiry, 'Tour quote request', 'We’ve received your trip plan. We’ll prepare a price for it and contact you.'));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $request->session()->put('tour_checkout_inquiry_id', (string) $inquiry->id);
        $request->session()->forget('tour_checkout_booking_id');

        return response()->json(['success' => true, 'data' => [
            'inquiry_number' => $inquiry->inquiry_number,
            'status' => $inquiry->status,
            'confirmation_url' => route('checkout.success', ['type' => 'quotation', 'reference' => $inquiry->inquiry_number]),
        ]], 201);
    }

    public function convertToBooking(Request $request, string $id, TourBookingConversionService $conversion): JsonResponse
    {
        $data = $request->validate([
            'quote_id' => 'required|uuid',
            'expected_revision' => 'required|integer|min:1',
            'customer_id' => [$request->route('tour_booking_context') === 'internal' ? 'required' : 'prohibited', 'uuid', 'exists:customers,id'],
        ]);
        $itinerary = $this->ownedItinerary($request, $id);
        if ($itinerary->revision !== (int) $data['expected_revision']) {
            abort(409, 'This itinerary changed. Reload it before creating the booking.');
        }
        $customerPortal = $request->route('tour_booking_context') === 'customer';
        $publicWebsite = $request->route('tour_booking_context') === 'website';
        $activeCustomer = ($customerPortal || $publicWebsite) ? $this->customerPortalProfile($request) : null;
        $customerId = $data['customer_id'] ?? $activeCustomer?->id ?? Customer::query()->where('user_id', $request->user()->id)->value('id');
        if (!$customerId && DB::table('customer_user_aliases')->where('user_id', $request->user()->id)->exists()) {
            $customerId = DB::table('customer_user_aliases')
                ->where('user_id', $request->user()->id)
                ->value('customer_id');
        }
        if (!$customerId) {
            throw ValidationException::withMessages(['customer_id' => 'Your account is not connected to a customer profile yet.']);
        }

        if ($customerPortal) {
            $payload = ['from_date' => $itinerary->start_date->toDateString(), 'from_time' => '00:00'];
            $validator = Validator::make($payload, []);
            app(WebsiteSettingsService::class)->validatePortalBookingAdvance($validator, $payload, 'customer_portal_booking_advance_hours');
            if ($validator->fails()) {
                return response()->json(['status' => 'error', 'message' => 'The selected pickup time is too soon.', 'errors' => $validator->errors()], 422);
            }
        }
        $booking = $conversion->convert($itinerary, $data['quote_id'], (string) $customerId, $customerPortal, $publicWebsite);

        return response()->json([
            'success' => true,
            'data' => [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'status' => $booking->status,
                'total_estimated' => (float) $booking->total_estimated,
                'currency' => $booking->currency,
            ]
        ], 201);
    }

    private function validateItinerary(Request $request, bool $updating = false): array
    {
        $days = $request->input('days', []);
        if (is_array($days)) {
            foreach ($days as &$day) {
                if (!isset($day['stops']) || !is_array($day['stops'])) {
                    continue;
                }
                foreach ($day['stops'] as &$stop) {
                    $arrival = $stop['arrival_time'] ?? null;
                    if (is_string($arrival) && preg_match('/^(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/', trim($arrival), $matches)) {
                        $stop['arrival_time'] = $matches[1];
                    }
                }
                unset($stop);
            }
            unset($day);
            $request->merge(['days' => $days]);
        }

        $data = $request->validate([
            'service_package_id' => 'nullable|uuid',
            'service_package_template_version' => 'nullable|integer|min:1',
            'vehicle_class_id' => 'required|uuid',
            'start_date' => 'required|date|after_or_equal:today',
            'duration_days' => 'required|integer|min:1|max:60',
            'adult_count' => 'required|integer|min:0|max:100',
            'child_count' => 'required|integer|min:0|max:100',
            'child_seat_count' => 'sometimes|integer|min:0|max:100',
            'luggage_count' => 'required|integer|min:0|max:100',
            'currency' => 'required|string|size:3|exists:currencies,code',
            'expected_revision' => [$updating ? 'required' : 'prohibited', 'integer', 'min:1'],
            'days' => 'required|array',
            'days.*.day_number' => 'required|integer|min:1|max:60|distinct:strict',
            'days.*.timezone' => 'required|timezone',
            'days.*.start_time' => 'sometimes|date_format:H:i',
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
            'days.*.is_locked' => 'sometimes|boolean',
            'days.*.overnight_destination_id' => 'nullable|uuid',
            'days.*.stops' => 'sometimes|array|max:40',
            'days.*.stops.*.kind' => ['required', Rule::in(['destination', 'activity'])],
            'days.*.stops.*.catalogue_id' => 'required|uuid',
            'days.*.stops.*.is_locked' => 'sometimes|boolean',
            'days.*.stops.*.arrival_time' => 'nullable|date_format:H:i',
        ]);

        if (!collect($data['days'])->contains(fn (array $day): bool => !empty($day['stops']))) {
            throw ValidationException::withMessages(['days' => 'Select at least one destination or activity visit for the Tour.']);
        }

        return $data;
    }

    private function assertConfiguration(array &$data): ServiceType
    {
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service, 404);
        if (empty($data['service_package_id'])) {
            $packages = ServicePackage::query()
                ->where('service_type_id', $service->id)
                ->where('is_active', true)
                ->limit(2)
                ->get(['id', 'tour_itinerary_template_version']);
            if ($packages->count() === 1) {
                $data['service_package_id'] = $packages[0]->id;
                $data['service_package_template_version'] ??= $packages[0]->tour_itinerary_template_version;
            }
        }
        $classId = $data['vehicle_class_id'] ?? null;
        $classSetting = ServiceVehicleClassSetting::query()
            ->where('service_type_id', $service->id)
            ->where('vehicle_class_id', $classId)
            ->where('is_active', true)
            ->where('is_hidden', false)
            ->firstOrFail();
        $partySize = (int) ($data['adult_count'] ?? 0) + (int) ($data['child_count'] ?? 0);
        if ($partySize < 1 || $partySize > $classSetting->max_passengers || (int) ($data['luggage_count'] ?? 0) > $classSetting->max_luggage) {
            throw ValidationException::withMessages(['vehicle_class_id' => 'The selected class does not fit this party and luggage.']);
        }
        if ((int) ($data['child_seat_count'] ?? 0) > (int) ($data['child_count'] ?? 0)) {
            throw ValidationException::withMessages(['child_seat_count' => 'Child seats cannot exceed the number of children travelling.']);
        }

        $packageId = $data['service_package_id'] ?? null;
        if ($packageId) {
            $package = ServicePackage::query()
                ->where('service_type_id', $service->id)
                ->where('is_active', true)
                ->findOrFail($packageId);
            $defaultSetting = ServiceVehicleClassSetting::query()
                ->where('service_type_id', $service->id)
                ->where('vehicle_class_id', $package->default_vehicle_class_id)
                ->where('is_active', true)
                ->where('is_hidden', false)
                ->first();
            $allowedUpgrades = $package->allowed_upgrade_class_ids ?? [];
            if (!$defaultSetting || array_diff($allowedUpgrades, $defaultSetting->allowed_upgrade_class_ids ?? []) !== []) {
                throw ValidationException::withMessages(['service_package_id' => 'This package is no longer available with that vehicle. Choose another package or vehicle.']);
            }
            $templateVersion = $data['service_package_template_version'] ?? $package->tour_itinerary_template_version;
            if ($templateVersion && !$package->tourTemplateVersions()->where('version', $templateVersion)->exists()) {
                throw ValidationException::withMessages(['service_package_template_version' => 'Choose a published version of this package itinerary.']);
            }
            if (!in_array($classId, array_merge([$package->default_vehicle_class_id], $allowedUpgrades), true)) {
                throw ValidationException::withMessages(['vehicle_class_id' => 'Choose the package default class or one of its allowed upgrades.']);
            }
        }

        return $service;
    }

    private function itineraryFields(array $data): array
    {
        return collect($data)->only([
            'service_package_id',
            'service_package_template_version',
            'vehicle_class_id',
            'start_date',
            'duration_days',
            'adult_count',
            'child_count',
            'child_seat_count',
            'luggage_count',
            'currency',
            'custom_answers',
            'custom_fields_snapshot',
        ])->all();
    }

    private function saveDays(TourItinerary $itinerary, array $data, bool $publicSelection = true): void
    {
        if (!array_key_exists('days', $data)) {
            return;
        }
        if (count($data['days']) !== (int) $itinerary->duration_days) {
            throw ValidationException::withMessages(['days' => 'Add one itinerary day for each trip day.']);
        }
        foreach ($data['days'] as $day) {
            if (empty($day['start_destination_id']) && empty($day['start_location'])) {
                throw ValidationException::withMessages(['days' => 'Choose a start location for each day.']);
            }
            if (empty($day['end_destination_id']) && empty($day['end_location'])) {
                throw ValidationException::withMessages(['days' => 'Choose an end location for each day.']);
            }
        }
        $dayNumbers = collect($data['days'])->pluck('day_number')->map(fn($number) => (int) $number)->sort()->values()->all();
        if ($dayNumbers !== range(1, (int) $itinerary->duration_days)) {
            throw ValidationException::withMessages(['days' => 'Each trip day must appear exactly once.']);
        }
        $daysByNumber = collect($data['days'])->keyBy(fn(array $day) => (int) $day['day_number']);
        $endpointKey = static function (array $day, string $prefix): string {
            $id = $day[$prefix.'_destination_id'] ?? null;
            if ($id) return 'destination:'.$id;
            $location = $day[$prefix.'_location'] ?? [];
            return 'coordinates:'.sprintf('%.7F:%.7F', (float) ($location['latitude'] ?? 0), (float) ($location['longitude'] ?? 0));
        };
        for ($number = 1; $number < (int) $itinerary->duration_days; $number++) {
            if ($endpointKey($daysByNumber[$number], 'end') !== $endpointKey($daysByNumber[$number + 1], 'start')) {
                throw ValidationException::withMessages(['days' => 'Each day must continue from the previous day’s overnight destination.']);
            }
        }
        if (filter_var(app(WebsiteSettingsService::class)->get('tour_round_trip_default', true), FILTER_VALIDATE_BOOL)
            && $endpointKey($daysByNumber[1], 'start') !== $endpointKey($daysByNumber[(int) $itinerary->duration_days], 'end')) {
            throw ValidationException::withMessages(['days' => 'The final day must end where the tour starts.']);
        }

        foreach ($data['days'] as $dayData) {
            $start = $this->mappedDestination($dayData['start_destination_id'] ?? null, $itinerary->service_type_id);
            $end = $this->mappedDestination($dayData['end_destination_id'] ?? null, $itinerary->service_type_id);
            $startLocation = $start ? $this->locationSnapshot($start) : $this->customLocationSnapshot($dayData['start_location']);
            $endLocation = $end ? $this->locationSnapshot($end) : $this->customLocationSnapshot($dayData['end_location']);
            $overnight = null;
            if (!empty($dayData['overnight_destination_id'])) {
                $overnight = TourDestination::query()
                    ->where('service_type_id', $itinerary->service_type_id)
                    ->where('is_published', true)
                    ->with('location')
                    ->findOrFail($dayData['overnight_destination_id']);
            }
            if ($overnight && !empty($dayData['end_destination_id']) && $overnight->id !== $dayData['end_destination_id']) {
                throw ValidationException::withMessages(['days' => 'The overnight destination must be the end point for that day.']);
            }
            $day = $itinerary->days()->create([
                'day_number' => $dayData['day_number'],
                'service_date' => Carbon::parse($itinerary->start_date)->addDays($dayData['day_number'] - 1)->toDateString(),
                'timezone' => $dayData['timezone'],
                'start_time' => $dayData['start_time'] ?? '09:00',
                'start_destination_id' => $start?->id,
                'end_destination_id' => $end?->id,
                'start_location_snapshot' => $startLocation,
                'end_location_snapshot' => $endLocation,
                'overnight_destination_id' => $overnight?->id,
                'is_locked' => $dayData['is_locked'] ?? false,
            ]);
            foreach (($dayData['stops'] ?? []) as $index => $stopData) {
                if ($stopData['kind'] === 'destination') {
                    $destination = TourDestination::query()
                        ->where('service_type_id', $itinerary->service_type_id)
                        ->where('is_published', true)
                        ->with('location')
                        ->findOrFail($stopData['catalogue_id']);
                    $catalogue = $destination;
                    $activity = null;
                    $location = $destination->location;
                    $visitMinutes = 0;
                } else {
                    $activity = TourActivity::query()
                        ->where('is_published', true)
                        ->when($publicSelection, fn($query) => $query->where('is_selectable', true))
                        ->whereHas('destination', fn($query) => $query
                            ->where('service_type_id', $itinerary->service_type_id)
                            ->where('is_published', true))
                        ->with(['destination', 'location'])
                        ->findOrFail($stopData['catalogue_id']);
                    $catalogue = $activity->destination;
                    $location = $activity->location;
                    $visitMinutes = $activity->visit_duration_minutes;
                }
                if (!$location || !$location->google_place_id) {
                    throw ValidationException::withMessages(['days' => 'A selected Tours stop no longer has a mapped location.']);
                }
                $day->stops()->create([
                    'sequence' => $index + 1,
                    'kind' => $stopData['kind'],
                    'tour_destination_id' => $stopData['kind'] === 'destination' ? $catalogue->id : null,
                    'tour_activity_id' => $activity?->id,
                    'location_snapshot' => [
                        'name' => $location->name,
                        'google_place_id' => $location->google_place_id,
                    ],
                    'visit_duration_minutes' => $visitMinutes,
                    'is_locked' => $stopData['is_locked'] ?? false,
                    'arrival_time' => $stopData['arrival_time'] ?? null,
                ]);
            }
        }
    }

    private function mappedDestination(?string $id, string $serviceTypeId): ?TourDestination
    {
        if (!$id) {
            return null;
        }
        $destination = TourDestination::query()
            ->where('service_type_id', $serviceTypeId)
            ->where('is_published', true)
            ->with('location')
            ->findOrFail($id);
        if (!$destination->location || !$destination->location->google_place_id) {
            throw ValidationException::withMessages(['days' => 'A day endpoint no longer has a mapped location.']);
        }

        return $destination;
    }

    private function locationSnapshot(TourDestination $destination): array
    {
        return [
            'destination_id' => $destination->id,
            'name' => $destination->location->name,
            'google_place_id' => $destination->location->google_place_id,
        ];
    }

    private function customLocationSnapshot(array $location): array
    {
        return [
            'name' => trim($location['name']),
            ...(!empty($location['place_id']) ? ['google_place_id' => $location['place_id']] : []),
            'latitude' => (float) $location['latitude'],
            'longitude' => (float) $location['longitude'],
        ];
    }

    private function payload(TourItinerary $itinerary): array
    {
        $itinerary = $itinerary->fresh()->load(['days.stops', 'package', 'vehicleClass']);
        $quote = $itinerary->quotes()
            ->where(function ($query): void {
                $query->where('status', 'accepted')
                    ->orWhere(fn($current) => $current->where('status', 'current')->where('expires_at', '>', now()));
            })
            ->latest()
            ->first();

        return array_merge($itinerary->toArray(), ['latest_quote' => $quote ? $this->publicQuote($quote) : null]);
    }

    private function ownedItinerary(Request $request, string $id): TourItinerary
    {
        $this->customerPortalProfile($request);
        $itinerary = TourItinerary::query()->where('user_id', $request->user()->id)->findOrFail($id);
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($service && (string) $service->id === (string) $itinerary->service_type_id, 404);

        return $itinerary;
    }

    private function isCustomerPortalRequest(Request $request): bool
    {
        return $request->route('tour_booking_context') === 'customer'
            || $request->route('tour_pricing_context') === 'public';
    }

    private function customerPortalProfile(Request $request): ?Customer
    {
        if (!$this->isCustomerPortalRequest($request))
            return null;
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'Please sign in with a customer account to continue.');
        $active = app(UserContextService::class)->resolveActiveContextFromRequest($user, $request);
        abort_unless($active && ($active['portal_profile'] ?? null) === 'customer', 403, 'Please sign in with a customer account to continue.');
        abort_if($request->header('X-Active-Context-Id') && $request->header('X-Active-Context-Id') !== (string) $active['id'], 403, 'The selected customer context is unavailable.');
        abort_if($request->header('X-Active-Context-Type') && $request->header('X-Active-Context-Type') !== 'customer', 403, 'Please switch to your customer account to continue.');
        abort_if($request->header('X-Active-Portal-Profile') && $request->header('X-Active-Portal-Profile') !== 'customer', 403, 'Please switch to your customer account to continue.');
        $context = $user->contexts()->whereKey($active['id'])->where('context_type', 'customer')->where('is_active', true)->first();
        $customer = $context?->context_id ? Customer::query()->find($context->context_id) : null;
        $owns = $customer && ((string) $customer->user_id === (string) $user->id
            || DB::table('customer_user_aliases')->where('user_id', $user->id)->where('customer_id', $customer->id)->exists());
        abort_unless($owns, 403, 'Please sign in with a customer account to continue.');

        return $customer;
    }

    private function publicQuote(TourQuote $quote): array
    {
        return [
            'id' => $quote->id,
            'status' => $quote->status,
            'itinerary_revision' => $quote->itinerary_revision,
            'expires_at' => $quote->expires_at?->toIso8601String(),
            'currency' => $quote->currency,
            'total_amount' => (float) $quote->total_amount,
            'distance_km' => (float) $quote->distance_km,
            'route' => $quote->route_snapshot,
            'breakdown' => $quote->pricing_snapshot['breakdown'] ?? [],
            'terms_snapshot' => collect($quote->terms_snapshot ?? [])->map(function ($term) {
                if (is_array($term)) {
                    $term['content'] = \App\Services\PendingPaymentManager::quotationTermText((string) ($term['content'] ?? ''));
                }
                return $term;
            })->all(),
            'accepted_at' => $quote->accepted_at?->toIso8601String(),
        ];
    }
}
