<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Tours\TourItineraryController;
use App\Mail\InquiryConfirmationMail;
use App\Models\Customer;
use App\Models\Booking\Booking;
use App\Models\Inquiry;
use App\Models\Service\ServiceType;
use App\Models\Tours\TourItinerary;
use App\Models\Tours\TourActivity;
use App\Models\Tours\TourDestination;
use App\Models\Vehicle\VehicleClass;
use App\Models\User;
use App\Models\Website\FAQ;
use App\Models\Website\FAQCategory;
use App\Services\CustomerService;
use App\Services\CartService;
use App\Services\CurrencyService;
use App\Services\Tours\TourItineraryQuoteService;
use App\Services\MailDispatchService;
use App\Services\Sms\SmsAutomationService;
use App\Services\WebsiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TourController extends Controller
{
    public function index(CurrencyService $currency): View
    {
        $settings = app(WebsiteSettingsService::class);
        $tourService = $settings->getTourService(true);
        abort_unless($tourService, 404);
        $storedDefaultTourStartDestinationId = $settings->get('tour_default_start_destination_id');
        $defaultTourStartDestinationId = $storedDefaultTourStartDestinationId
            ? TourDestination::query()
                ->whereKey($storedDefaultTourStartDestinationId)
                ->where('service_type_id', $tourService->id)
                ->where('is_published', true)
                ->whereHas('location', fn ($query) => $query
                    ->where('type', 'tour')
                    ->where('is_active', true)
                    ->whereNotNull('google_place_id'))
                ->value('id')
            : null;

        $tourCountry = self::tourCountryName((string) $tourService->id);
        $tourPageTitle = $tourCountry
            ? "Private {$tourCountry} Tours | Plan Your Tour"
            : 'Plan a Private Tour | Build Your Itinerary';
        $tourMetaTitle = $tourCountry ? "Plan a Private {$tourCountry} Tour" : 'Plan a Private Tour';
        $tourMetaDescription = $tourCountry
            ? "Create a private {$tourCountry} tour itinerary. Choose your travel dates, destinations, activities and vehicle, then review pricing or send an enquiry."
            : 'Create a tour itinerary. Choose your travel dates, destinations, activities and vehicle, then review pricing or send an enquiry.';

        $siteTimezone = self::siteTimezone();

        $bookingSettings = $settings->getBookingSettings();
        $paymentSettings = $settings->getPaymentSettings();
        $onlinePaymentEnabled = filter_var(
            $paymentSettings['payment_online_enabled'] ?? config('booking.payment_methods.online.enabled', true),
            FILTER_VALIDATE_BOOLEAN
        ) && filter_var(
            $paymentSettings['webxpay_enabled'] ?? config('booking.webxpay.enabled', false),
            FILTER_VALIDATE_BOOLEAN
        );
        $advancePaymentEnabled = $onlinePaymentEnabled && filter_var(
            $paymentSettings['advance_payment_enabled'] ?? config('booking.advance_payment.enabled', true),
            FILTER_VALIDATE_BOOLEAN
        );
        $advancePercentage = (float) str_replace('%', '', (string) ($paymentSettings['advance_payment_percentage'] ?? config('booking.advance_payment.percentage', 50)));
        if ($advancePercentage > 0 && $advancePercentage <= 1) {
            $advancePercentage *= 100;
        }
        $advancePercentage = min(100, max(0, $advancePercentage));
        $advanceMinAmount = $currency->convertFromLKR(
            max(0, (float) ($paymentSettings['advance_payment_min_amount'] ?? config('booking.advance_payment.min_amount', 0))),
            $currency->getSelectedCurrency()
        );
        $tourFaqCategory = FAQCategory::active()->where('slug', 'tours')->first();
        $tourFaqs = collect();
        if ($tourFaqCategory) {
            $featuredTourFaqs = $tourFaqCategory->activeFaqs()->where('is_featured', true)->limit(5)->get();
            $tourFaqs = $featuredTourFaqs->isNotEmpty()
                ? $featuredTourFaqs
                : $tourFaqCategory->activeFaqs()->limit(5)->get();
        }
        $currencyFractionDigits = \App\Models\Currency::query()->pluck('code')->mapWithKeys(
            fn ($code) => [strtoupper((string) $code) => $currency->fractionDigits((string) $code)]
        )->all();

        return view('tours.index', [
            'guestBookingEnabled' => filter_var($bookingSettings['guest_booking_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'customerLookupEnabled' => filter_var($bookingSettings['checkout_returning_customer_lookup_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'tourFaqs' => $tourFaqs,
            'defaultTourStartDestinationId' => $defaultTourStartDestinationId,
            'tourPageTitle' => $tourPageTitle,
            'tourMetaTitle' => $tourMetaTitle,
            'tourMetaDescription' => $tourMetaDescription,
            'defaultTimezone' => $siteTimezone,
            'advancePaymentEnabled' => $advancePaymentEnabled,
            'advancePercentage' => $advancePercentage,
            'advanceMinAmount' => $advanceMinAmount,
            'currencyFractionDigits' => $currencyFractionDigits,
        ]);
    }

    public function faqs(Request $request): View
    {
        $category = FAQCategory::active()->where('slug', 'tours')->firstOrFail();
        $search = trim((string) $request->query('search', ''));
        $faqs = $category->activeFaqs();
        if ($search !== '') {
            $faqs->search($search);
        }

        return view('tours.faq', [
            'faqs' => $faqs->paginate(10)->withQueryString(),
            'search' => $search,
            'tourFaqCategory' => $category,
        ]);
    }

    public function confirmation(Request $request): RedirectResponse
    {
        $customer = $this->sessionCustomer();
        $bookingId = $request->session()->get('tour_checkout_booking_id');
        $inquiryId = $request->session()->get('tour_checkout_inquiry_id');
        abort_unless($customer && ($bookingId || $inquiryId), 404);
        $booking = $bookingId
            ? Booking::query()->with([
                'customer.user',
                'bookingAddons.addon',
                'bookingItems.vehicleGroup',
                'bookingItems.serviceType',
                'bookingItems.booking',
                'bookingItems.vehicleClass',
                'acceptedTerms.terms',
            ])->whereKey($bookingId)->where('customer_id', $customer->id)->firstOrFail()
            : null;
        $inquiry = $inquiryId
            ? Inquiry::query()->whereKey($inquiryId)->where('customer_id', $customer->id)->firstOrFail()
            : null;
        if ($booking) {
            $booking->setAttribute('public_reference', $booking->booking_number ?: (string) $booking->id);
        }

        $reference = $booking?->booking_number ?: $inquiry?->inquiry_number;

        return redirect()->route('checkout.success', [
            'type' => $booking ? 'payment' : 'quotation',
            'reference' => $reference,
        ]);
    }

    public function startCheckout(Request $request): JsonResponse
    {
        $plan = $request->input('plan', []);
        if (is_array($plan)) {
            $plan['days'] = self::normalizeTourDayTimezones($plan['days'] ?? []);
            $request->merge(['plan' => $plan]);
        }
        if (isset($plan['days']) && is_array($plan['days'])) {
            foreach ($plan['days'] as &$day) {
                if (!isset($day['stops']) || !is_array($day['stops'])) {
                    continue;
                }
                foreach ($day['stops'] as &$stop) {
                    $value = $stop['arrival_time'] ?? null;
                    if (is_string($value) && preg_match('/^(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/', trim($value), $matches)) {
                        $stop['arrival_time'] = $matches[1];
                    }
                }
                unset($stop);
            }
            unset($day);
        }
        $request->merge(['plan' => $plan]);

        $data = $request->validate([
            'intent' => 'required|in:booking,quotation',
            'route_choice' => 'nullable|in:original,suggested',
            'plan' => 'required|array',
            'adult_count' => 'required|integer|min:0|max:100',
            'child_count' => 'required|integer|min:0|max:100',
            'luggage_count' => 'required|integer|min:0|max:100',
            'plan.vehicle_class_id' => 'required|uuid',
            'plan.start_date' => 'required|date|after_or_equal:today',
            'plan.duration_days' => 'required|integer|min:1|max:60',
            'plan.days' => 'required|array|min:1|max:60',
            'plan.days.*.day_number' => 'required|integer|min:1|max:60|distinct',
            'plan.days.*.start_destination_id' => 'required_without:plan.days.*.start_location|nullable|uuid',
            'plan.days.*.start_location' => 'required_without:plan.days.*.start_destination_id|nullable|array:name,place_id,latitude,longitude',
            'plan.days.*.start_location.name' => 'required_with:plan.days.*.start_location|string|max:255',
            'plan.days.*.start_location.place_id' => 'nullable|string|max:255',
            'plan.days.*.start_location.latitude' => 'required_with:plan.days.*.start_location|numeric|between:-90,90',
            'plan.days.*.start_location.longitude' => 'required_with:plan.days.*.start_location|numeric|between:-180,180',
            'plan.days.*.end_destination_id' => 'required_without:plan.days.*.end_location|nullable|uuid',
            'plan.days.*.end_location' => 'required_without:plan.days.*.end_destination_id|nullable|array:name,place_id,latitude,longitude',
            'plan.days.*.end_location.name' => 'required_with:plan.days.*.end_location|string|max:255',
            'plan.days.*.end_location.place_id' => 'nullable|string|max:255',
            'plan.days.*.end_location.latitude' => 'required_with:plan.days.*.end_location|numeric|between:-90,90',
            'plan.days.*.end_location.longitude' => 'required_with:plan.days.*.end_location|numeric|between:-180,180',
            'plan.days.*.start_time' => 'required|date_format:H:i',
            'plan.days.*.stops' => 'present|array|max:38',
            'plan.days.*.stops.*.kind' => 'required|in:destination,activity',
            'plan.days.*.stops.*.catalogue_id' => 'required|uuid',
            'plan.days.*.stops.*.is_locked' => 'sometimes|boolean',
            'plan.days.*.stops.*.arrival_time' => 'nullable|date_format:H:i',
        ]);
        abort_unless(count($data['plan']['days']) === (int) $data['plan']['duration_days'], 422, 'Add a route plan for every trip day.');

        $plan = $data['plan'];
        $plan['adult_count'] = $data['adult_count'];
        $plan['child_count'] = $data['child_count'];
        $plan['luggage_count'] = $data['luggage_count'];
        $tourService = app(WebsiteSettingsService::class)->getTourService(true);
        abort_unless($tourService, 404);
        $destinationIds = collect($plan['days'])->flatMap(fn (array $day) => [
            $day['start_destination_id'] ?? null,
            $day['end_destination_id'] ?? null,
            ...collect($day['stops'])->where('kind', 'destination')->pluck('catalogue_id')->all(),
        ])->unique()->all();
        $activityIds = collect($plan['days'])->flatMap(fn (array $day) => collect($day['stops'])
            ->where('kind', 'activity')->pluck('catalogue_id'))->unique()->all();
        $destinationNames = TourDestination::query()->where('service_type_id', $tourService->id)
            ->where('is_published', true)->whereIn('id', $destinationIds)->pluck('name', 'id');
        $activityNames = TourActivity::query()->where('is_published', true)->where('is_selectable', true)
            ->whereHas('destination', fn ($query) => $query->where('service_type_id', $tourService->id)->where('is_published', true))
            ->whereIn('id', $activityIds)->pluck('name', 'id');
        $routeSummary = collect($plan['days'])->map(function (array $day) use ($destinationNames, $activityNames): array {
            $start = $destinationNames->get($day['start_destination_id'] ?? '', data_get($day, 'start_location.name', 'Start location'));
            $end = $destinationNames->get($day['end_destination_id'] ?? '', data_get($day, 'end_location.name', 'End location'));
            $stops = collect($day['stops'])->map(fn (array $stop) => $stop['kind'] === 'activity'
                ? $activityNames->get($stop['catalogue_id'], 'Activity')
                : $destinationNames->get($stop['catalogue_id'], 'Tour stop'))
                ->map(fn (string $name) => ['name' => $name])->all();

            return [
                'day_number' => (int) $day['day_number'],
                'start_time' => $day['start_time'],
                'route' => \App\Support\Tours\TourRouteFormatter::summary(['start' => $start, 'stops' => $stops, 'end' => $end]),
            ];
        })->all();
        $routeChoiceForCheckout = $data['route_choice'] ?? 'original';

        $routePrice = null;
        $routePricingRequest = Request::create('/api/public/tours/route-preview', 'POST', [
            'vehicle_class_id' => $plan['vehicle_class_id'],
            'service_package_id' => $plan['service_package_id'] ?? null,
            'start_date' => $plan['start_date'],
            'duration_days' => $plan['duration_days'],
            'adult_count' => $plan['adult_count'],
            'child_count' => $plan['child_count'],
            'luggage_count' => $plan['luggage_count'],
            'days' => array_map(static fn (array $day): array => [
                'day_number' => $day['day_number'],
                'start_destination_id' => $day['start_destination_id'] ?? null,
                'end_destination_id' => $day['end_destination_id'] ?? null,
                'start_location' => $day['start_location'] ?? null,
                'end_location' => $day['end_location'] ?? null,
                'start_time' => $day['start_time'],
                'stops' => array_map(static fn (array $stop, int $index): array => [
                    'visit_id' => 'day-'.$day['day_number'].'-stop-'.($index + 1),
                    'kind' => $stop['kind'],
                    'catalogue_id' => $stop['catalogue_id'],
                    'locked' => (bool) ($stop['is_locked'] ?? false),
                    'arrival_time' => self::normalizeTourArrivalTime($stop['arrival_time'] ?? null),
                ], $day['stops'], array_keys($day['stops'])),
            ], $plan['days']),
            ]);
        $routePricingRequest->headers->set('Accept', 'application/json');
        $routePricing = app(\App\Http\Controllers\Api\Tours\TourCatalogueController::class)
                ->previewRoute(
                    $routePricingRequest,
                    app(\App\Services\Tours\TourRoutePlanner::class),
                    app(TourItineraryQuoteService::class)
                )->getData(true)['data'] ?? [];
        $routeChoice = $data['route_choice'] ?? 'original';
        if ($routeChoice === 'suggested' && empty($routePricing['changed'])) {
            $routeChoice = 'original';
        }
        $routeChoiceForCheckout = $routeChoice;
        $routePrice = data_get($routePricing, $routeChoice.'.quote', $routePricing['quote'] ?? null);
        if ($data['intent'] === 'booking') {
                abort_unless(
                    is_array($routePrice) && ($routePrice['status'] ?? null) === 'priced'
                    && is_numeric($routePrice['total_amount'] ?? null)
                    && app(CurrencyService::class)->isValidCurrency((string) ($routePrice['currency'] ?? '')),
                    422,
                    'A direct Tour price is not available for this route yet. Please update your route and try again.'
                );
        }
        $routeDaysByNumber = collect($routePricing['days'] ?? [])->keyBy('day_number');
        $routeSummary = collect($routeSummary)->map(function (array $day) use ($routeDaysByNumber, $plan): array {
            $routeDay = $routeDaysByNumber->get($day['day_number'], []);
            $selectedRoute = $routeDay;
            $schedule = collect($selectedRoute['schedule'] ?? [])->keyBy('stop_id');
            $routeStops = array_values((array) ($selectedRoute['stops'] ?? []));
            $route = $day['route'];

            if (count($routeStops) >= 2) {
                $via = collect(array_slice($routeStops, 1, -1))->map(function (array $stop) use ($schedule): array {
                    $timing = $schedule->get($stop['id'] ?? '', []);

                    return [
                        'name' => $stop['name'] ?? 'Tour stop',
                        'kind' => $stop['kind'] ?? 'stop',
                        'estimated_arrival' => $timing['estimated_arrival'] ?? null,
                        'visit_duration_minutes' => $stop['visit_minutes'] ?? null,
                    ];
                })->all();
                $route = \App\Support\Tours\TourRouteFormatter::summary([
                    'start' => $routeStops[0]['name'] ?? $route['from'],
                    'stops' => $via,
                    'end' => $routeStops[array_key_last($routeStops)]['name'] ?? $route['to'],
                ]);
            }

            return array_merge($day, [
                'service_date' => \Illuminate\Support\Carbon::parse($plan['start_date'])->addDays((int) $day['day_number'] - 1)->toDateString(),
                'route' => $route,
                'distance_km' => $selectedRoute['distance_km'] ?? null,
                'drive_seconds' => $selectedRoute['duration_seconds'] ?? null,
            ]);
        })->all();
        $selectedRouteSummary = $routePricing;
        $dayDistances = collect($routeSummary)->pluck('distance_km');
        $totalDistanceKm = is_numeric($selectedRouteSummary['distance_km'] ?? null)
            ? (float) $selectedRouteSummary['distance_km']
            : ($dayDistances->isNotEmpty() && $dayDistances->every(fn ($distance): bool => is_numeric($distance)) ? (float) $dayDistances->sum() : null);

        $vehicleClass = VehicleClass::query()->find($plan['vehicle_class_id']);
        $request->session()->put('tour_checkout_pending', [
            'intent' => $data['intent'],
            'route_choice' => $routeChoiceForCheckout,
            'plan' => $plan,
            'route_summary' => [
                'distance_km' => $totalDistanceKm,
                'drive_seconds' => is_numeric($selectedRouteSummary['duration_seconds'] ?? null) ? (int) $selectedRouteSummary['duration_seconds'] : null,
                'vehicle_class' => $vehicleClass?->name,
                'days' => $routeSummary,
            ],
            'route_price' => is_array($routePrice) && ($routePrice['status'] ?? null) === 'priced' ? [
                'amount' => (float) $routePrice['total_amount'],
                'currency' => strtoupper((string) $routePrice['currency']),
            ] : null,
        ]);

        return response()->json(['success' => true, 'data' => ['checkout_url' => route('checkout')]]);
    }

    public function storeDraft(Request $request, CustomerService $customers, CurrencyService $currency): JsonResponse
    {
        $request->merge(['days' => self::normalizeTourDayTimezones($request->input('days', []))]);

        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'email' => 'required|email:rfc|max:255',
            'phone' => 'required|string|min:5|max:30',
            'service_package_id' => 'nullable|uuid',
            'vehicle_class_id' => 'required|uuid',
            'start_date' => 'required|date|after_or_equal:today',
            'duration_days' => 'required|integer|min:1|max:60',
            'adult_count' => 'required|integer|min:0|max:100',
            'child_count' => 'required|integer|min:0|max:100',
            'child_seat_count' => 'sometimes|integer|min:0|max:100',
            'luggage_count' => 'required|integer|min:0|max:100',
            'days' => 'required|array',
            'days.*.day_number' => 'required|integer|min:1|max:60|distinct:strict',
            'days.*.timezone' => 'required|timezone',
            'days.*.start_time' => 'sometimes|date_format:H:i',
            'days.*.start_destination_id' => 'required_without:days.*.start_location|nullable|uuid',
            'days.*.start_location' => 'required_without:days.*.start_destination_id|nullable|array:name,place_id,latitude,longitude',
            'days.*.start_location.name' => 'required_with:days.*.start_location|string|max:255',
            'days.*.start_location.place_id' => 'nullable|string|max:255',
            'days.*.start_location.latitude' => 'required_with:days.*.start_location|numeric|between:-90,90',
            'days.*.start_location.longitude' => 'required_with:days.*.start_location|numeric|between:-180,180',
            'days.*.end_destination_id' => 'required_without:days.*.end_location|nullable|uuid',
            'days.*.end_location' => 'required_without:days.*.end_destination_id|nullable|array:name,place_id,latitude,longitude',
            'days.*.end_location.name' => 'required_with:days.*.end_location|string|max:255',
            'days.*.end_location.place_id' => 'nullable|string|max:255',
            'days.*.end_location.latitude' => 'required_with:days.*.end_location|numeric|between:-90,90',
            'days.*.end_location.longitude' => 'required_with:days.*.end_location|numeric|between:-180,180',
            'days.*.overnight_destination_id' => 'nullable|uuid',
            'days.*.stops' => 'present|array|max:40',
            'days.*.stops.*.kind' => 'required|in:destination,activity',
            'days.*.stops.*.catalogue_id' => 'required|uuid',
        ]);
        if (count($data['days']) !== (int) $data['duration_days']) {
            throw ValidationException::withMessages(['days' => 'Add one route plan for every trip day.']);
        }
        if ((int) ($data['child_seat_count'] ?? 0) > (int) $data['child_count']) {
            throw ValidationException::withMessages(['child_seat_count' => 'Child seats cannot exceed the number of children travelling.']);
        }
        $request->merge(['child_seat_count' => (int) ($data['child_seat_count'] ?? 0)]);

        $request->merge([
            'currency' => $currency->getBookingBaseCurrency(),
            'custom_answers' => $request->input('custom_answers', []),
        ]);
        $bookingSettings = app(WebsiteSettingsService::class)->getBookingSettings();
        $guestBookingEnabled = filter_var($bookingSettings['guest_booking_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $customerLookupEnabled = filter_var($bookingSettings['checkout_returning_customer_lookup_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (!$customerLookupEnabled) {
            $request->session()->forget([
                'checkout_verified_email', 'checkout_verified_email_at',
                'checkout_verified_customer_id', 'checkout_verified_customer_mobile',
            ]);
        }
        $email = mb_strtolower(trim($data['email']));
        $verifiedCustomerId = (string) $request->session()->get('checkout_verified_customer_id', '');
        $verifiedEmail = mb_strtolower(trim((string) $request->session()->get('checkout_verified_email', '')));
        $verifiedAt = (int) $request->session()->get('checkout_verified_email_at', 0);
        $verifiedReturningCustomer = $customerLookupEnabled
            && $verifiedCustomerId !== ''
            && $verifiedEmail === $email
            && $verifiedAt > 0
            && now()->timestamp - $verifiedAt <= 1800;
        abort_unless(Auth::check() || $guestBookingEnabled || $verifiedReturningCustomer, 403, 'Please verify your email or sign in before booking this Tour.');

        $controller = app(TourItineraryController::class);
        [$customer, $user, $stored] = DB::transaction(function () use ($request, $data, $customers, $controller, $guestBookingEnabled, $verifiedReturningCustomer): array {
            $customer = $this->sessionCustomer();
            $user = $customer ? $this->sessionUser() : null;
            if (!$customer) {
                $contact = [
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? '',
                    'customer_name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
                    'customer_email' => mb_strtolower(trim($data['email'])),
                    'customer_phone' => trim($data['phone']),
                ];
                if (Auth::check()) {
                    $user = Auth::user();
                    $customer = $customers->createCustomerForUser($user, $contact);
                } else {
                    abort_unless($guestBookingEnabled || $verifiedReturningCustomer, 403, 'Please verify your email or sign in before booking this Tour.');
                    $customer = $customers->getOrCreateCustomer($contact);
                    $user = $customer->user;
                }
            } elseif (!$user || mb_strtolower(trim((string) $user->email)) !== mb_strtolower(trim($data['email']))) {
                throw ValidationException::withMessages(['email' => 'This tour checkout is already linked to another email. Start a new tour checkout to use different details.']);
            }

            $this->bindCustomerContext($request, $customer, 'customer', $user);
            $request->merge(['currency' => app(CurrencyService::class)->getSelectedCurrency()]);
            $existingId = $request->session()->get('tour_checkout_itinerary_id');
            if ($existingId) {
                $existing = \App\Models\Tours\TourItinerary::query()->where('user_id', $user->id)->findOrFail($existingId);
                if (in_array($existing->status, ['draft', 'quoted'], true)) {
                    if ($existing->review_inquiry_id) {
                        $existing->review_inquiry_id = null;
                        $existing->save();
                    }
                    $request->merge(['expected_revision' => $existing->revision]);
                    $stored = $controller->update($request, (string) $existing->id)->getData(true);
                } else {
                    $request->session()->forget(['tour_checkout_quote_id', 'tour_checkout_booking_id', 'tour_checkout_inquiry_id']);
                    $stored = $controller->store($request)->getData(true);
                }
            } else {
                $stored = $controller->store($request)->getData(true);
            }

            $itineraryId = data_get($stored, 'data.id');
            if ($itineraryId) {
                $itinerary = \App\Models\Tours\TourItinerary::query()->lockForUpdate()->findOrFail($itineraryId);
                $itinerary->contact_snapshot = [
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'] ?? '',
                    'email' => mb_strtolower(trim($data['email'])),
                    'phone' => trim($data['phone']),
                ];
                $itinerary->save();
            }

            return [$customer, $user, $stored];
        }, 3);
        $request->session()->put('tour_checkout_user_id', (string) $user->id);
        $request->session()->put('tour_checkout_customer_id', (string) $customer->id);
        $request->session()->forget(['tour_checkout_booking_id', 'tour_checkout_inquiry_id']);
        $itinerary = $stored['data'];
        $request->merge(['expected_revision' => $itinerary['revision']]);
        $routeOptions = app(TourItineraryQuoteService::class)->options(
            \App\Models\Tours\TourItinerary::query()->where('user_id', $user->id)->findOrFail($itinerary['id'])
        );
        $request->session()->put('tour_checkout_itinerary_id', $itinerary['id']);

        return response()->json(['success' => true, 'data' => [
            'itinerary' => $itinerary,
            'route_options' => $routeOptions,
        ]], 201);
    }

    public function quote(Request $request, string $id): JsonResponse
    {
        $this->authorizeSessionItinerary($request, $id, 'customer');
        $data = $request->validate(['expected_revision' => 'required|integer|min:1']);

        return app(TourItineraryController::class)->quote($request, $id, app(TourItineraryQuoteService::class));
    }

    public function applyRoute(Request $request, string $id): JsonResponse
    {
        $this->authorizeSessionItinerary($request, $id, 'customer');

        return app(TourItineraryController::class)->applyRoute($request, $id);
    }

    public function acceptQuote(Request $request, string $id, string $quoteId): JsonResponse
    {
        $this->authorizeSessionItinerary($request, $id, 'customer');
        $request->validate(['expected_revision' => 'required|integer|min:1', 'accept_terms' => 'required|accepted']);

        return app(TourItineraryController::class)->acceptQuote($request, $id, $quoteId, app(TourItineraryQuoteService::class));
    }

    public function submitBooking(Request $request, string $id, CartService $cart): JsonResponse
    {
        $this->authorizeSessionItinerary($request, $id, 'customer');
        $data = $request->validate(['quote_id' => 'required|uuid', 'expected_revision' => 'required|integer|min:1']);
        $user = $this->sessionUser();
        $itinerary = TourItinerary::query()->where('user_id', $user?->id)->findOrFail($id);
        $quote = $itinerary->quotes()->whereKey($data['quote_id'])->where('status', 'accepted')->firstOrFail();
        abort_unless($itinerary->status === 'accepted'
            && (int) $itinerary->revision === (int) $data['expected_revision']
            && (int) $quote->itinerary_revision === (int) $itinerary->revision
            && app(CurrencyService::class)->isValidCurrency($quote->currency),
            409,
            'This accepted Tour quote is no longer valid. Please request a current quote.');
        abort_if($itinerary->booking_id, 409, 'This Tour is already in a booking.');

        app(CurrencyService::class)->setSelectedCurrency($quote->currency);
        $cartModel = $cart->getOrCreateCart();
        $cart->addItem($cartModel, [
            'is_tour' => true,
            'tour_itinerary_id' => (string) $itinerary->id,
            'tour_quote_id' => (string) $quote->id,
        ], 'tour-'.$itinerary->id);
        $request->session()->put([
            'tour_checkout_itinerary_id' => (string) $itinerary->id,
            'tour_checkout_quote_id' => (string) $quote->id,
        ]);
        $request->session()->forget('tour_checkout_inquiry_id');
        $request->session()->forget('tour_checkout_pending');

        return response()->json(['success' => true, 'data' => ['checkout_url' => route('checkout')]]);
    }

    public function requestQuotation(Request $request, string $id): JsonResponse
    {
        $customer = $this->authorizeSessionItinerary($request, $id, 'customer');
        $user = $this->sessionUser();
        abort_unless($user, 403, 'Your Tour checkout session has expired. Start again to continue.');

        $inquiry = DB::transaction(function () use ($customer, $id, $user, $request): Inquiry {
            $itinerary = \App\Models\Tours\TourItinerary::query()
                ->where('user_id', $user->id)
                ->whereKey($id)
                ->lockForUpdate()
                ->with(['serviceType', 'package', 'vehicleClass', 'days.stops.activity', 'days.stops.destination'])
                ->firstOrFail();
            if ($itinerary->review_inquiry_id) {
                return Inquiry::query()->findOrFail($itinerary->review_inquiry_id);
            }

            $quote = $itinerary->quotes()->whereIn('status', ['current', 'accepted'])->latest()->first();
            $routeSnapshot = $quote?->route_snapshot;
            $routeSummary = (array) $request->session()->get('tour_checkout_pending.route_summary', []);
            $routeSummaryDays = collect($routeSummary['days'] ?? [])->keyBy('day_number');
            $days = $itinerary->days->map(function ($day) use ($routeSnapshot, $routeSummaryDays): array {
                $routeDay = collect(data_get($routeSnapshot, 'days', []))->firstWhere('day_number', (int) $day->day_number);
                $schedule = collect($routeDay['schedule'] ?? [])->keyBy('stop_id');
                $summaryDay = $routeSummaryDays->get((int) $day->day_number, []);
                $summaryStops = collect(data_get($summaryDay, 'route.via', []));

                return [
                    'day_number' => $day->day_number,
                    'date' => $day->service_date,
                    'timezone' => $day->timezone,
                    'start_time' => substr((string) $day->start_time, 0, 5),
                    'distance_km' => $summaryDay['distance_km'] ?? $routeDay['distance_km'] ?? null,
                    'drive_seconds' => $summaryDay['drive_seconds'] ?? $routeDay['duration_seconds'] ?? null,
                    'start' => $day->start_location_snapshot,
                    'end' => $day->end_location_snapshot,
                    'stops' => $day->stops->map(function ($stop, $index) use ($schedule, $summaryStops): array {
                        $timing = $schedule->get((string) $stop->id, []);
                        $summaryTiming = $summaryStops->firstWhere('name', $stop->activity?->name ?? $stop->destination?->name);

                        return [
                            'kind' => $stop->kind,
                            'name' => $stop->activity?->name ?? $stop->destination?->name,
                            'location' => $stop->location_snapshot,
                            'visit_duration_minutes' => $stop->visit_duration_minutes,
                            'arrival_time' => $stop->arrival_time ? substr((string) $stop->arrival_time, 0, 5) : null,
                            'estimated_arrival' => $timing['estimated_arrival'] ?? data_get($summaryTiming, 'stop.estimated_arrival'),
                            'opens_at' => $timing['opens_at'] ?? null,
                            'closes_at' => $timing['closes_at'] ?? null,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
            $name = trim((string) $user->first_name.' '.(string) $user->last_name);
            $inquiry = Inquiry::createWithUniqueNumber([
                'customer_id' => $customer->id,
                'name' => $name,
                'email' => $user->email,
                'phone' => $user->phone,
                'inquiry_type' => 'tour_quotation',
                'subject' => 'Tour quote request',
                'message' => 'The customer requested a price for the saved Tour plan. No vehicle has been booked or reserved.',
                'status' => 'open',
                'source' => 'web',
                'payload' => [
                    'tour_itinerary_id' => (string) $itinerary->id,
                    'revision' => (int) $itinerary->revision,
                    'service_type' => $itinerary->serviceType?->name,
                    'package' => $itinerary->package?->name,
                    'vehicle_class' => $itinerary->vehicleClass?->name,
                    'start_date' => $itinerary->start_date?->toDateString(),
                    'duration_days' => (int) $itinerary->duration_days,
                    'party' => [
                        'adults' => (int) $itinerary->adult_count,
                        'children' => (int) $itinerary->child_count,
                        'child_seats' => (int) $itinerary->child_seat_count,
                        'luggage' => (int) $itinerary->luggage_count,
                    ],
                    'quote' => $quote ? [
                        'status' => $quote->status,
                        'currency' => $quote->currency,
                        'total_amount' => (float) $quote->total_amount,
                        'distance_km' => (float) $quote->distance_km,
                        'expires_at' => $quote->expires_at?->toIso8601String(),
                    ] : null,
                    'route_price' => $this->sessionTourPrice($request),
                    'route_summary' => $routeSummary,
                    'requested_addons' => array_values((array) $request->session()->get('tour_checkout_requested_addons', [])),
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
                app(SmsAutomationService::class)->queueWebsiteInquiryReceived($inquiry);
            } catch (\Throwable $exception) {
                report($exception);
            }

            try {
                app(MailDispatchService::class)->sendToCustomer(
                    (string) $inquiry->email,
                    new InquiryConfirmationMail($inquiry, 'Tour quote request', 'We’ve received your trip plan. We’ll prepare a price for it and contact you.')
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $request->session()->forget('tour_checkout_requested_addons');

        $request->session()->put('tour_checkout_inquiry_id', (string) $inquiry->id);
        $request->session()->forget('tour_checkout_booking_id');
        $request->session()->forget('tour_checkout_pending');

        return response()->json([
            'success' => true,
            'data' => [
                'inquiry_number' => $inquiry->inquiry_number,
                'confirmation_url' => route('checkout.success', ['type' => 'quotation', 'reference' => $inquiry->inquiry_number]),
            ],
        ], 201);
    }

    private function authorizeSessionItinerary(Request $request, string $id, string $context): Customer
    {
        abort_unless((string) $request->session()->get('tour_checkout_itinerary_id') === $id, 404);
        $customer = $this->sessionCustomer();
        abort_unless($customer, 403, 'Your Tour checkout session has expired. Start again to continue.');
        $user = $this->sessionUser();
        $service = app(WebsiteSettingsService::class)->getTourService(true);
        $itinerary = $user ? TourItinerary::query()->where('user_id', $user->id)->findOrFail($id) : null;
        abort_unless($service && $itinerary && (string) $itinerary->service_type_id === (string) $service->id, 404);
        $this->bindCustomerContext($request, $customer, $context);

        return $customer;
    }

    private static function normalizeTourDayTimezones(mixed $days): array
    {
        if (!is_array($days)) {
            return [];
        }

        $destinationIds = collect($days)
            ->filter(fn ($day): bool => is_array($day))
            ->pluck('start_destination_id')
            ->filter(fn ($id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values();
        $destinationTimezones = $destinationIds->isEmpty()
            ? collect()
            : \App\Models\Tours\TourDestination::query()
                ->whereIn('id', $destinationIds)
                ->pluck('timezone', 'id');

        foreach ($days as &$day) {
            if (!is_array($day)) {
                continue;
            }
            $timezone = trim((string) ($day['timezone'] ?? ''));
            if ($timezone === '') {
                $day['timezone'] = $destinationTimezones->get((string) ($day['start_destination_id'] ?? '')) ?: self::siteTimezone();
            }
        }
        unset($day);

        return $days;
    }

    private static function siteTimezone(): string
    {
        $applicationTimezone = trim((string) config('app.timezone', 'UTC'));
        try {
            new \DateTimeZone($applicationTimezone);
        } catch (\Throwable) {
            $applicationTimezone = 'UTC';
        }

        $timezone = trim((string) app(WebsiteSettingsService::class)->get('site_timezone', $applicationTimezone));

        try {
            new \DateTimeZone($timezone);
        } catch (\Throwable) {
            return $applicationTimezone;
        }

        return $timezone;
    }

    private static function tourCountryName(string $serviceTypeId): ?string
    {
        $countries = TourDestination::query()
            ->with('location:id,country')
            ->where('service_type_id', $serviceTypeId)
            ->where('is_published', true)
            ->get()
            ->map(fn (TourDestination $destination): string => trim((string) $destination->location?->country))
            ->filter()
            ->unique(fn (string $country): string => mb_strtolower($country))
            ->values();

        return $countries->count() === 1 ? $countries->first() : null;
    }

    private static function normalizeTourArrivalTime(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/', $value, $matches)) {
            return $matches[1];
        }

        if (preg_match('/(?:^|[T ])(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    private function sessionTourPrice(Request $request): ?array
    {
        $routePrice = $request->session()->get('tour_checkout_pending.route_price');
        if (!is_array($routePrice) || !is_numeric($routePrice['amount'] ?? null)) {
            return null;
        }

        $currency = strtoupper((string) ($routePrice['currency'] ?? ''));
        if (!app(CurrencyService::class)->isValidCurrency($currency)) {
            return null;
        }

        return ['amount' => max(0, (float) $routePrice['amount']), 'currency' => $currency];
    }

    private function sessionCustomer(): ?Customer
    {
        $id = session('tour_checkout_customer_id');

        return $id ? Customer::query()->with('user')->find($id) : null;
    }

    private function sessionUser(): ?User
    {
        $id = session('tour_checkout_user_id');

        return $id ? User::query()->find($id) : null;
    }

    private function bindCustomerContext(Request $request, Customer $customer, string $bookingContext, ?User $asUser = null): void
    {
        $user = $asUser ?? $this->sessionUser() ?? $customer->user;
        abort_unless($user instanceof User, 403, 'Please sign in with a customer account to continue.');
        $context = $user->contexts()
            ->where('context_type', 'customer')
            ->where('context_id', $customer->id)
            ->where('is_active', true)
            ->firstOrFail();
        $ownsCustomer = (string) $customer->user_id === (string) $user->id
            || DB::table('customer_user_aliases')->where('user_id', $user->id)->where('customer_id', $customer->id)->exists();
        abort_unless($ownsCustomer, 403, 'Your account is not connected to this customer profile.');

        $request->setUserResolver(fn () => $user);
        $request->headers->set('X-Active-Context-Type', 'customer');
        $request->headers->set('X-Active-Context-Id', (string) $context->id);
        $request->headers->set('X-Active-Portal-Profile', 'customer');
        $request->route()->setParameter('tour_pricing_context', 'public');
        $request->route()->setParameter('tour_booking_context', $bookingContext);
    }
}
