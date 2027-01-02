<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Mail\CheckoutConfirmationMail;
use App\Mail\PaymentInitiatedMail;
use App\Mail\QuotationRequestMail;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingAddon;
use App\Models\Booking\BookingItem;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\Service\ServiceType;
use App\Models\Tours\TourItinerary;
use App\Models\TermsAndCondition;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Vehicle\VehicleAddon;
use App\Models\User;
use App\Models\Website\WebsiteSetting;
use App\Models\Website\PendingPaymentLink;
use App\Services\BookingFlowService;
use App\Services\CustomerService;
use App\Services\MailDispatchService;
use App\Services\WebXPayService;
use App\Services\CurrencyService;
use App\Services\PromoCodeService;
use App\Services\WebsiteSettingsService;
use App\Support\InstallationCacheKey;
use App\Services\Sms\SmsAutomationService;
use App\Services\PaymentEventService;
use App\Services\BookingPaymentLedgerService;
use App\Services\Sms\SmsService;
use App\Support\PhoneNumberMatch;
use App\Helpers\BookingLinkHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    protected $bookingFlowService;
    protected $customerService;
    protected $cartService;
    protected $webxPayService;
    protected $currencyService;
    protected $paymentEventService;
    protected MailDispatchService $mailDispatchService;
    protected PromoCodeService $promoCodeService;
    protected WebsiteSettingsService $websiteSettingsService;

    public function __construct(
        BookingFlowService $bookingFlowService,
        CustomerService $customerService,
        \App\Services\CartService $cartService,
        WebXPayService $webxPayService,
        CurrencyService $currencyService,
        MailDispatchService $mailDispatchService,
        PromoCodeService $promoCodeService,
        WebsiteSettingsService $websiteSettingsService,
        PaymentEventService $paymentEventService,
        protected BookingPaymentLedgerService $paymentLedger,
        protected SmsAutomationService $smsAutomationService
    ) {
        $this->bookingFlowService = $bookingFlowService;
        $this->customerService = $customerService;
        $this->cartService = $cartService;
        $this->webxPayService = $webxPayService;
        $this->currencyService = $currencyService;
        $this->mailDispatchService = $mailDispatchService;
        $this->promoCodeService = $promoCodeService;
        $this->websiteSettingsService = $websiteSettingsService;
        $this->paymentEventService = $paymentEventService;
    }

    private function syncTourCartItem(Cart $cart): void
    {
        $items = $cart->items ?? [];
        $tourKeys = collect($items)->filter(fn ($item) => is_array($item) && !empty($item['is_tour']) && empty($item['is_tour_pending']))->keys();
        if ($tourKeys->isEmpty()) {
            return;
        }

        $userId = (string) session('tour_checkout_user_id', '');
        abort_unless($userId, 409, 'This Tour checkout session is no longer valid. Return to Tours and try again.');

        foreach ($tourKeys as $key) {
            $keyItineraryId = str_starts_with((string) $key, 'tour-') ? substr((string) $key, 5) : '';
            $itineraryId = (string) ($items[$key]['tour_itinerary_id'] ?? ($keyItineraryId ?: session('tour_checkout_itinerary_id', '')));
            $quoteId = (string) ($items[$key]['tour_quote_id'] ?? '');
            if ($quoteId === '' && (string) session('tour_checkout_itinerary_id', '') === $itineraryId) {
                $quoteId = (string) session('tour_checkout_quote_id', '');
            }
            abort_unless($itineraryId, 409, 'This Tour checkout session is no longer valid. Return to Tours and try again.');

            $itinerary = TourItinerary::query()
                ->where('user_id', $userId)
                ->with(['package', 'vehicleClass', 'days.stops.activity', 'days.stops.destination'])
                ->findOrFail($itineraryId);
            $quoteId = $quoteId ?: (string) $itinerary->quotes()->where('status', 'accepted')->latest('created_at')->value('id');
            abort_unless($quoteId, 409, 'This Tour checkout session is no longer valid. Return to Tours and try again.');
            $serviceType = ServiceType::publicContext()->whereKey($itinerary->service_type_id)->firstOrFail();
            $quote = $itinerary->quotes()->whereKey($quoteId)->where('status', 'accepted')->firstOrFail();
            abort_unless(
                $itinerary->status === 'accepted'
                && !$itinerary->booking_id
                && (int) $quote->itinerary_revision === (int) $itinerary->revision
                && $this->currencyService->isValidCurrency($quote->currency)
                && is_numeric($quote->total_amount)
                && abs((float) $quote->total_amount - (float) data_get($quote->pricing_snapshot, 'total_amount')) < 0.01,
                409,
                'This accepted Tour quote is no longer available in the selected currency. Return to Tours and request a current quote.'
            );
            abort_unless($this->websiteSettingsService->isTourService($serviceType, true), 409, 'This Tour is no longer accepting bookings.');

            $days = $itinerary->days->map(function ($day) use ($quote): array {
                $routeDay = collect(data_get($quote->route_snapshot, 'days', []))->firstWhere('day_number', (int) $day->day_number);
                $schedule = collect($routeDay['schedule'] ?? [])->keyBy('stop_id');

                return [
                    'day_number' => $day->day_number,
                    'service_date' => $day->service_date?->toDateString(),
                    'timezone' => $day->timezone,
                    'start_time' => substr((string) $day->start_time, 0, 5),
                    'start_location' => $day->start_location_snapshot,
                    'end_location' => $day->end_location_snapshot,
                    'overnight_location' => $day->overnight_destination_id,
                    'stops' => $day->stops->map(function ($stop) use ($schedule): array {
                        $timing = $schedule->get((string) $stop->id, []);

                        return [
                            'id' => (string) $stop->id,
                            'kind' => $stop->kind,
                            'name' => $stop->activity?->name ?? $stop->destination?->name ?? data_get($stop->location_snapshot, 'name'),
                            'location' => $stop->location_snapshot,
                            'visit_duration_minutes' => $stop->visit_duration_minutes,
                            'arrival_time' => $stop->arrival_time ? substr((string) $stop->arrival_time, 0, 5) : null,
                            'estimated_arrival' => $timing['estimated_arrival'] ?? null,
                            'opens_at' => $timing['opens_at'] ?? null,
                            'closes_at' => $timing['closes_at'] ?? null,
                            'is_locked' => (bool) $stop->is_locked,
                            'activity_id' => $stop->tour_activity_id,
                            'destination_id' => $stop->tour_destination_id,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
            $lastDay = $itinerary->start_date->copy()->addDays($itinerary->duration_days - 1)->toDateString();
            $amountLkr = $this->currencyService->convertToLKR((float) $quote->total_amount, $quote->currency);
            abort_unless((string) $key === 'tour-'.$itinerary->id, 409, 'This Tour cart item does not match its itinerary.');
            $existingAddons = is_array($items[$key]['addons'] ?? null) ? $items[$key]['addons'] : [];
            $items[$key] = [
                'is_tour' => true,
                'tour_itinerary_id' => (string) $itinerary->id,
                'tour_quote_id' => (string) $quote->id,
                'tour_distance_km' => (float) $quote->distance_km,
                'tour_itinerary_revision' => (int) $itinerary->revision,
                'tour_route_snapshot' => $quote->route_snapshot,
                'tour_days_snapshot' => $days,
                'tour_quote_snapshot' => $quote->pricing_snapshot,
                'tour_custom_answers' => $itinerary->custom_answers ?? [],
                'tour_custom_fields_snapshot' => $itinerary->custom_fields_snapshot ?? [],
                'activity_entry_note' => 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately. Activity booking will be introduced in a future release.',
                'vehicle_class_id' => (string) $itinerary->vehicle_class_id,
                'pricing_basis' => 'vehicle_class',
                'service_type' => $serviceType->code,
                'service_type_data' => ['id' => (string) $itinerary->service_type_id, 'name' => $serviceType->name],
                'service_package_id' => $itinerary->service_package_id,
                'service_package_info' => $itinerary->package ? [
                    'id' => (string) $itinerary->package->id,
                    'name' => $itinerary->package->name,
                    'max_km_per_day' => $itinerary->package->max_km_per_day,
                    'max_km_per_package' => $itinerary->package->max_km_per_package,
                ] : null,
                'name' => trim(($serviceType->name ?: 'Tour').' · '.(data_get($quote->pricing_snapshot, 'tour_pricing_lock.purchased_class.name') ?: $itinerary->vehicleClass->name)),
                'pickup_date' => $itinerary->start_date->toDateString(),
                'return_date' => $lastDay,
                'from_date' => $itinerary->start_date->toDateString(),
                'to_date' => $lastDay,
                'from_time' => '00:00',
                'to_time' => '23:59',
                'days' => (int) $itinerary->duration_days,
                'passenger_count' => (int) $itinerary->adult_count + (int) $itinerary->child_count,
                'luggage_count' => (int) $itinerary->luggage_count,
                'child_seat_count' => (int) $itinerary->child_seat_count,
                'pickup_location' => data_get($days, '0.start_location.name', ''),
                'dropoff_location' => data_get($days, (string) (count($days) - 1).'.end_location.name', ''),
                'price_lkr' => $amountLkr,
                'total_price_lkr' => $amountLkr,
                'tour_quote_total' => (float) $quote->total_amount,
                'tour_quote_currency' => $quote->currency,
                'price' => $amountLkr,
                'total_price' => $amountLkr,
                'is_package' => true,
                'currency' => $quote->currency,
            ];
            $this->currencyService->setSelectedCurrency($quote->currency);
            $cart->items = $items;
            $cart->save();
            foreach ($existingAddons as $addonId => $addon) {
                $quantity = is_array($addon) ? filter_var($addon['qty'] ?? null, FILTER_VALIDATE_INT) : false;
                if (!is_array($addon) || $quantity === false || $quantity < 1
                    || !$this->cartService->addAddon($cart, $key, (string) ($addon['id'] ?? $addonId), $quantity)) {
                    throw ValidationException::withMessages([
                        'addons' => ['A selected add-on is no longer available. It has been removed; review the updated total before continuing.'],
                    ]);
                }
            }
            $requiredSeats = (int) $itinerary->child_seat_count;
            if ($requiredSeats > 0) {
                $selectedSeatAddons = VehicleAddon::query()
                    ->available()
                    ->whereIn('id', collect($existingAddons)->map(fn ($addon, $id) => is_array($addon) ? ($addon['id'] ?? $id) : $id)->all())
                    ->get(['id', 'tags'])
                    ->filter(fn (VehicleAddon $addon): bool => collect($addon->tags ?? [])
                        ->contains(fn ($tag): bool => is_string($tag) && mb_strtolower(trim($tag)) === 'child-seat'))
                    ->keyBy('id');
                $selectedSeatCount = collect($existingAddons)->sum(function ($addon, $id) use ($selectedSeatAddons): int {
                    if (!is_array($addon) || !$selectedSeatAddons->has($addon['id'] ?? $id)) {
                        return 0;
                    }

                    return max(0, (int) ($addon['qty'] ?? 0));
                });
                if ($selectedSeatCount < $requiredSeats) {
                    throw ValidationException::withMessages([
                        'addons' => ["Select at least {$requiredSeats} child-seat add-on(s) here to match the seats requested for your Tour."],
                    ]);
                }
            }
            $items = $cart->items;
        }
        $this->cartService->updateTotals($cart);
    }

    private function pendingTourCheckoutItem(array $pending, ServiceType $serviceType): array
    {
        $plan = $pending['plan'] ?? [];
        $routePrice = is_array($pending['route_price'] ?? null) ? $pending['route_price'] : [];
        $startDate = (string) ($plan['start_date'] ?? '');
        $days = max(1, (int) ($plan['duration_days'] ?? 1));
        $amount = is_numeric($routePrice['amount'] ?? null) ? max(0, (float) $routePrice['amount']) : 0;
        $priceCurrency = strtoupper((string) ($routePrice['currency'] ?? $this->currencyService->getSelectedCurrency()));
        if (!$this->currencyService->isValidCurrency($priceCurrency)) {
            $priceCurrency = $this->currencyService->getSelectedCurrency();
        }
        $amountLkr = $this->currencyService->convertToLKR($amount, $priceCurrency);

        return [
            'name' => 'Private Tour Plan',
            'is_tour_pending' => true,
            'is_tour' => true,
            'service_type' => $serviceType->code,
            'service_type_data' => ['id' => (string) $serviceType->id, 'code' => $serviceType->code, 'name' => $serviceType->name],
            'vehicle_class_id' => (string) ($plan['vehicle_class_id'] ?? ''),
            'pricing_basis' => 'vehicle_class',
            'service_package_id' => $plan['service_package_id'] ?? null,
            'pickup_date' => $startDate,
            'return_date' => $startDate ? \Illuminate\Support\Carbon::parse($startDate)->addDays($days - 1)->toDateString() : null,
            'days' => $days,
            'adult_count' => (int) ($plan['adult_count'] ?? 0),
            'child_count' => (int) ($plan['child_count'] ?? 0),
            'passenger_count' => (int) ($plan['adult_count'] ?? 0) + (int) ($plan['child_count'] ?? 0),
            'luggage_count' => (int) ($plan['luggage_count'] ?? 0),
            'child_seat_count' => (int) ($plan['child_seat_count'] ?? 0),
            'price' => $amount,
            'price_lkr' => $amountLkr,
            'total_price' => $amount,
            'total_price_lkr' => $amountLkr,
            'is_package' => true,
            'tour_distance_km' => 0,
            'tour_days_snapshot' => [],
        ];
    }

    private function removePendingTourCartItem(Cart $cart, bool $moveAddonsToTour = false, ?string $targetTourKey = null): void
    {
        $items = $cart->items ?? [];
        if (!isset($items['tour-pending'])) {
            return;
        }

        $pendingAddons = is_array($items['tour-pending']['addons'] ?? null)
            ? $items['tour-pending']['addons']
            : [];
        unset($items['tour-pending']);

        if ($moveAddonsToTour && $pendingAddons) {
            $tourKey = $targetTourKey !== null && isset($items[$targetTourKey])
                ? $targetTourKey
                : collect($items)
                ->filter(fn ($item) => is_array($item) && !empty($item['is_tour']) && empty($item['is_tour_pending']))
                ->keys()
                ->first();
            if ($tourKey) {
                $items[$tourKey]['addons'] = array_replace($items[$tourKey]['addons'] ?? [], $pendingAddons);
            }
        }

        $cart->items = $items;
        $cart->save();
        $this->cartService->updateTotals($cart);
    }

    private function sessionTourCustomer(array $cart): ?Customer
    {
        $tourItems = collect($cart)->filter(fn ($item) => is_array($item) && !empty($item['is_tour']) && filled($item['tour_itinerary_id'] ?? null));
        $userId = (string) session('tour_checkout_user_id', '');
        $customerId = (string) session('tour_checkout_customer_id', '');
        $itineraryIds = $tourItems->pluck('tour_itinerary_id')->filter()->map(fn ($id) => (string) $id)->unique();
        if ($tourItems->isEmpty() || $itineraryIds->count() !== $tourItems->count() || !$userId || !$customerId
            || TourItinerary::query()->where('user_id', $userId)->whereIn('id', $itineraryIds)->count() !== $tourItems->count()) {
            return null;
        }

        $customer = Customer::query()->with(['user', 'addresses.country', 'addresses.state'])->find($customerId);
        if (!$customer?->user || $customer->user->trashed() || !$customer->user->is_active) {
            return null;
        }
        $ownsCustomer = (string) $customer->user_id === $userId
            || DB::table('customer_user_aliases')->where('user_id', $userId)->where('customer_id', $customerId)->exists();

        return $ownsCustomer ? $customer : null;
    }

    public function sendCustomerEmailVerificationCode(Request $request, SmsService $sms)
    {
        abort_unless($this->isCheckoutCustomerLookupEnabled(), 404);
        $data = $request->validate([
            'channel' => ['required', 'in:email,mobile'],
            'value' => ['required', 'string', 'max:255'],
        ]);
        $channel = $data['channel'];
        $value = $channel === 'email' ? mb_strtolower(trim($data['value'])) : $this->normalizeCheckoutMobile($data['value']);
        $resendAfter = (int) $this->websiteSettingsService->getBookingSettings()['checkout_customer_verification_resend_seconds'];
        if ($channel === 'email') validator(['email' => $value], ['email' => ['required', 'email:rfc', 'max:255']])->validate();
        abort_if($channel === 'mobile' && ! preg_match('/^\+[1-9]\d{7,14}$/', $value), 422, 'Enter a valid mobile number with its country code.');

        $limitKey = 'checkout-customer-code:'.sha1($channel.'|'.$value.'|'.$request->ip());
        $cooldownKey = $limitKey.':resend';
        $retryAfter = RateLimiter::availableIn($cooldownKey);
        if ($retryAfter > 0) {
            return response()->json(['message' => 'Please wait before requesting another code.', 'retry_after' => $retryAfter], 429)
                ->header('Retry-After', (string) $retryAfter);
        }
        if (RateLimiter::tooManyAttempts($limitKey, 5)) {
            $retryAfter = RateLimiter::availableIn($limitKey);
            return response()->json(['message' => 'Too many code requests. Please try again later.', 'retry_after' => $retryAfter], 429)
                ->header('Retry-After', (string) $retryAfter);
        }
        RateLimiter::hit($limitKey, 600);
        RateLimiter::hit($cooldownKey, $resendAfter);

        $customer = $this->findCheckoutCustomer($channel, $value);
        if ($this->isEligibleCheckoutCustomer($customer)) {
            $code = (string) random_int(100000, 999999);
            $expiresAt = now()->addMinutes(10);
            Cache::put($this->checkoutCustomerCodeKey($request, $channel, $value), [
                'hash' => Hash::make($code),
                'attempts' => 0,
                'customer_id' => (string) $customer->id,
                'expires_at' => $expiresAt->timestamp,
            ], $expiresAt);
            try {
                if ($channel === 'email') {
                    Notification::route('mail', $value)->notify(new \App\Notifications\CheckoutEmailVerificationCodeNotification($code));
                } else {
                    $smsMessage = $sms->queueSingleMessage([
                        'recipient' => $value,
                        'message' => "Your booking details code is {$code}. It expires in 10 minutes.",
                        'source' => 'manual',
                        'context_type' => 'customer_verification',
                        'event_key' => 'checkout_customer_verification_code',
                    ]);
                    if ($smsMessage->status === 'failed') {
                        throw new \RuntimeException('The SMS provider could not send the verification code.');
                    }
                }
            } catch (\Throwable $exception) {
                Cache::forget($this->checkoutCustomerCodeKey($request, $channel, $value));
                Log::warning('Checkout customer verification code could not be queued.', [
                    'channel' => $channel,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json(['status' => 'success', 'resend_after' => $resendAfter, 'message' => 'If these details match a previous booking, check your email or mobile for a code. The code expires in 10 minutes.']);
    }

    public function verifyCustomerEmailCode(Request $request)
    {
        abort_unless($this->isCheckoutCustomerLookupEnabled(), 404);
        $data = $request->validate([
            'channel' => ['required', 'in:email,mobile'],
            'value' => ['required', 'string', 'max:255'],
            'code' => ['required', 'digits:6'],
        ]);
        $channel = $data['channel'];
        $value = $channel === 'email' ? mb_strtolower(trim($data['value'])) : $this->normalizeCheckoutMobile($data['value']);
        $key = $this->checkoutCustomerCodeKey($request, $channel, $value);
        $challenge = Cache::get($key);

        $expired = ! $challenge || (int) ($challenge['expires_at'] ?? 0) <= now()->timestamp;
        $attemptsExceeded = $challenge && (int) ($challenge['attempts'] ?? 0) >= 5;
        $codeMatches = $challenge && Hash::check($data['code'], $challenge['hash']);
        if ($expired || $attemptsExceeded || ! $codeMatches) {
            if ($challenge && ($expired || $attemptsExceeded || (int) ($challenge['attempts'] ?? 0) >= 4)) {
                Cache::forget($key);
            } elseif ($challenge) {
                $challenge['attempts']++;
                Cache::put($key, $challenge, now()->addSeconds(max(1, (int) $challenge['expires_at'] - now()->timestamp)));
            }
            throw ValidationException::withMessages(['code' => ['The code is invalid or expired. Request a new code and try again.']]);
        }

        $customer = $this->findCheckoutCustomer($channel, $value);
        if (! $customer || (string) $customer->id !== (string) $challenge['customer_id'] || ! $this->isEligibleCheckoutCustomer($customer)) {
            Cache::forget($key);
            abort(422, 'We could not confirm those details. Please try again or enter your details below.');
        }
        $customer->load(['user', 'addresses.country', 'addresses.state']);
        Cache::forget($key);
        $email = mb_strtolower(trim((string) $customer->user->email));
        $mobile = $this->normalizeCheckoutMobile((string) $customer->user->phone, $customer->defaultAddressRecord()?->country?->callcode);
        session()->put('checkout_verified_email', $email);
        session()->put('checkout_verified_email_at', now()->timestamp);
        session()->put('checkout_verified_customer_id', (string) $customer->id);
        session()->put('checkout_verified_customer_mobile', $mobile);

        return response()->json(['status' => 'success', 'message' => 'Your previous booking details are ready. Check them and update anything that has changed.', 'data' => [
            'first_name' => $customer->user->first_name,
            'last_name' => $customer->user->last_name,
            'email' => $customer->user->email,
            'phone' => $mobile,
            'address' => $customer->defaultAddressRecord()?->address,
            'city' => $customer->defaultAddressRecord()?->city,
            'country' => $customer->defaultAddressRecord()?->country?->name ?? $customer->defaultAddressRecord()?->country_name,
            'identification' => $customer->nic,
        ]]);
    }

    public function resetVerifiedCheckoutCustomer(Request $request)
    {
        $request->session()->forget([
            'checkout_verified_email', 'checkout_verified_email_at',
            'checkout_verified_customer_id', 'checkout_verified_customer_mobile',
        ]);

        return response()->json(['status' => 'success']);
    }

    private function hasRecentCheckoutVerification(): bool
    {
        $customerId = session('checkout_verified_customer_id');
        if (! $customerId || now()->timestamp - (int) session('checkout_verified_email_at', 0) > 1800) {
            return false;
        }

        return $this->isEligibleCheckoutCustomer(Customer::query()->with('user')->find($customerId));
    }

    private function isCheckoutCustomerLookupEnabled(): bool
    {
        return $this->normalizeBoolean(
            $this->websiteSettingsService->getBookingSettings()['checkout_returning_customer_lookup_enabled'] ?? null,
            true
        );
    }

    private function checkoutCustomerCodeKey(Request $request, string $channel, string $value): string
    {
        return 'checkout-customer-code:'.hash('sha256', $request->session()->getId().'|'.$channel.'|'.$value);
    }

    private function normalizeCheckoutMobile(string $mobile, ?string $callingCode = null): string
    {
        $digits = PhoneNumberMatch::normalized(trim($mobile), $callingCode);
        return $digits === '' ? '' : '+'.$digits;
    }

    private function checkoutCallingCode(string $internationalMobile): ?string
    {
        $digits = ltrim($internationalMobile, '+');
        $callingCodes = Cache::remember(InstallationCacheKey::make('checkout-phone-calling-codes'), now()->addDay(), fn () => DB::table('countries')
            ->whereNotNull('callcode')->whereNull('deleted_at')->pluck('callcode')
            ->map(fn ($code) => preg_replace('/\D+/', '', (string) $code))
            ->filter(fn ($code) => preg_match('/^[1-9]\d{0,2}$/', $code))
            ->unique()->sortByDesc(fn ($code) => strlen($code))->values());

        return $callingCodes->first(fn ($code) => str_starts_with($digits, $code));
    }

    private function findCheckoutCustomer(string $channel, string $value): ?Customer
    {
        $userQuery = User::query()->whereNull('deleted_at');
        if ($channel === 'email') {
            $userQuery->whereRaw('LOWER(email) = ?', [$value]);
        } else {
            $digits = ltrim($value, '+');
            $callingCode = $this->checkoutCallingCode($value);
            $nationalNumber = $callingCode && str_starts_with($digits, $callingCode) ? substr($digits, strlen($callingCode)) : '';
            $phoneCandidates = array_values(array_filter(array_unique([$digits, $nationalNumber])));
            $placeholders = implode(',', array_fill(0, count($phoneCandidates), '?'));
            $userQuery->whereRaw(PhoneNumberMatch::sqlExpression('users.phone', $callingCode)." IN ({$placeholders})", $phoneCandidates);
        }

        $users = $userQuery->limit(2)->get(['users.*']);
        if ($users->count() !== 1) return null;
        $user = $users->first();

        $customer = $this->customerService->customerForUser($user);
        if ($customer) return $customer->load('user');

        $customerId = DB::table('customer_user_aliases')->where('user_id', $user->id)->value('customer_id');
        return $customerId ? Customer::query()->with('user')->find($customerId) : null;
    }

    private function isEligibleCheckoutCustomer(?Customer $customer): bool
    {
        return (bool) ($customer?->user
            && $customer->user->is_active
            && ! $customer->user->trashed());
    }

    /**
     * Reload booking with eager loaded relations for email sending
     */
    protected function reloadBookingForEmail(Booking $booking): Booking
    {
        return Booking::with([
            'customer',
            'customer.user',
            'bookingAddons.addon',
            'bookingItems.vehicleGroup',
            'bookingItems.vehicleClass',
            'bookingItems.serviceType',
            'bookingItems.booking',
            'acceptedTerms.terms'
        ])->findOrFail($booking->id);
    }

    /**
     * Normalize checkout-selected extra kilometers into a stable shape for
     * booking items, emails, success pages, and downstream booking views.
     */
    protected function normalizeCartExtraKm(array $item): ?array
    {
        $extraKm = $item['extra_km'] ?? null;
        if (!is_array($extraKm)) {
            return null;
        }

        $kilometers = (float) ($extraKm['km'] ?? ($extraKm['quantity'] ?? 0));
        $rate = (float) ($extraKm['rate_per_km'] ?? ($extraKm['rate'] ?? ($extraKm['price_per_km'] ?? 0)));
        $total = (float) ($extraKm['total_cost'] ?? ($extraKm['total'] ?? ($kilometers * $rate)));

        if ($kilometers <= 0 || $total <= 0) {
            return null;
        }

        return [
            'type' => 'extra_km',
            'code' => 'extra_km',
            'label' => 'Extra Kilometers',
            'quantity' => $kilometers,
            'km' => $kilometers,
            'rate' => $rate,
            'rate_per_km' => $rate,
            'total' => $total,
            'total_cost' => $total,
            'currency' => $extraKm['currency'] ?? $this->currencyService->getBookingBaseCurrency(),
            'added_at' => $extraKm['added_at'] ?? null,
        ];
    }

    /**
     * Display checkout page
     */
    public function index(Request $request)
    {
        $bookingSettings = $this->websiteSettingsService->getBookingSettings();
        $guestBookingEnabled = $this->normalizeBoolean($bookingSettings['guest_booking_enabled'] ?? null, true);
        $customerLookupEnabled = $this->normalizeBoolean($bookingSettings['checkout_returning_customer_lookup_enabled'] ?? null, true);
        $verificationResendAfter = (int) ($bookingSettings['checkout_customer_verification_resend_seconds'] ?? 60);
        $bookingBaseCurrency = $this->resolveBookingBaseCurrency($bookingSettings);
        try {
            $cartModel = $this->cartService->getOrCreateCart();
            $this->syncTourCartItem($cartModel);
            $pending = $request->session()->get('tour_checkout_pending');
            $hasPendingTour = is_array($pending) && is_array($pending['plan'] ?? null);
            $items = $cartModel->items ?? [];
            if ($hasPendingTour) {
                $tourService = $this->websiteSettingsService->getTourService(true);
                if (!$tourService) {
                    return redirect()->route('tours.index')->with('error', 'Tours are unavailable right now. Please try again later.');
                }
                $pendingItem = $this->pendingTourCheckoutItem($pending, $tourService);
                $pendingAddons = data_get($items, 'tour-pending.addons', []);
                if (is_array($pendingAddons) && $pendingAddons) {
                    $pendingItem['addons'] = $pendingAddons;
                }
                $items['tour-pending'] = $pendingItem;
                $cartModel->items = $items;
                $cartModel->save();
                $this->cartService->updateTotals($cartModel);
            } elseif (isset($items['tour-pending'])) {
                unset($items['tour-pending']);
                $cartModel->items = $items;
                $cartModel->save();
                $this->cartService->updateTotals($cartModel);
            }

            $cartData = $this->cartService->toArray($cartModel);
            $cart = $this->attachVehicleDepositDetails($cartData['items'] ?? []);
            $cartData['items'] = $cart;
            if (! $this->hotelTransferCartIsEnabled($cart)) {
                return redirect()->route('home')->with('error', 'Hotel Transfers are no longer available. Please remove those items and try again.');
            }
            if (empty($cart)) {
                return redirect()->route('home')->with('error', 'Your cart is empty.');
            }
        } catch (\Exception $e) {
            if ($e instanceof ValidationException) {
                return redirect()->route('checkout')->withErrors($e->errors());
            }
            Log::error('Error loading cart for checkout: ' . $e->getMessage());
            return redirect()->route('home')->with('error', 'Error loading your cart.');
        }

        $verifiedCheckoutCustomer = null;
        $tourCheckoutCustomer = $this->sessionTourCustomer($cart);
        if ($customerLookupEnabled && session('checkout_verified_customer_id')
            && now()->timestamp - (int) session('checkout_verified_email_at', 0) <= 1800) {
            $customer = Customer::query()->with(['user', 'addresses.country', 'addresses.state'])->find(session('checkout_verified_customer_id'));
            if ($this->isEligibleCheckoutCustomer($customer)) {
                $verifiedCheckoutCustomer = [
                    'first_name' => $customer->user->first_name,
                    'last_name' => $customer->user->last_name,
                    'email' => $customer->user->email,
                    'phone' => $this->normalizeCheckoutMobile((string) $customer->user->phone, $customer->defaultAddressRecord()?->country?->callcode),
                    'address' => $customer->defaultAddressRecord()?->address,
                    'city' => $customer->defaultAddressRecord()?->city,
                    'country' => $customer->defaultAddressRecord()?->country?->name ?? $customer->defaultAddressRecord()?->country_name,
                    'identification' => $customer->nic,
                ];
            }
        }

        // Resolve airport-transfer behavior from service configuration so every
        // public website theme uses the same service metadata.
        $serviceTypeIds = collect($cart)->map(fn ($item) => data_get($item, 'service_type_data.id'))->filter()->unique()->values();
        $serviceTypeCodes = collect($cart)->map(fn ($item) => data_get($item, 'service_type'))->filter()->unique()->values();
        $airportServiceTypes = ServiceType::publicContext()
            ->where('category', 'airport')
            ->where(function ($query) use ($serviceTypeIds, $serviceTypeCodes) {
                if ($serviceTypeIds->isNotEmpty()) {
                    $query->whereIn('id', $serviceTypeIds);
                }
                if ($serviceTypeCodes->isNotEmpty()) {
                    $method = $serviceTypeIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('code', $serviceTypeCodes);
                }
            })
            ->get(['id', 'code']);
        $airportServiceTypeIds = $airportServiceTypes->pluck('id')->map(fn ($id) => (string) $id)->all();
        $airportServiceTypeCodes = $airportServiceTypes->pluck('code')->all();
        $hasAirportTransfer = collect($cart)->contains(fn ($item) =>
            in_array((string) data_get($item, 'service_type_data.id', ''), $airportServiceTypeIds, true)
            || in_array((string) data_get($item, 'service_type', ''), $airportServiceTypeCodes, true)
        );

        $paymentSettings = $this->resolvePaymentSettings();
        $paymentMethods = $this->getAvailablePaymentMethods(
            $paymentSettings['webxpay_enabled'],
            $paymentSettings['payment_online_enabled'],
            $paymentSettings['payment_offline_enabled']
        );
        $onlinePaymentEnabled = $paymentMethods->has('online');
        $offlinePaymentEnabled = $paymentMethods->has('offline');
        $advancePaymentEnabled = $onlinePaymentEnabled && $paymentSettings['advance_payment_enabled'];
        $allowedPaymentTypes = ['quotation'];
        if ($onlinePaymentEnabled) {
            $allowedPaymentTypes[] = 'full';
            if ($advancePaymentEnabled) $allowedPaymentTypes[] = 'advance';
        }
        if ($offlinePaymentEnabled) $allowedPaymentTypes[] = 'checkin';

        $pendingTourCheckout = $request->session()->get('tour_checkout_pending');
        $tourPlanPending = is_array($pendingTourCheckout) && is_array($pendingTourCheckout['plan'] ?? null);
        $tourPlanPendingRouteSummary = is_array($pendingTourCheckout['route_summary'] ?? null) ? $pendingTourCheckout['route_summary'] : [];
        $tourPlanPendingIntent = data_get($pendingTourCheckout, 'intent', 'booking');
        $tourPlanPendingPrice = data_get($pendingTourCheckout, 'route_price');
        $paymentType = $request->old('payment_type', $request->query('type', data_get($pendingTourCheckout, 'intent') === 'quotation' ? 'quotation' : 'full'));
        if ($tourPlanPending && $tourPlanPendingIntent === 'quotation') {
            $paymentType = 'quotation';
        }
        $hotelTransferCheckout = $request->session()->get('hotel_transfer_checkout');
        $hotelTransfersInquiryOnly = is_array($hotelTransferCheckout)
            && (int) ($hotelTransferCheckout['payable_count'] ?? 0) === 0
            && (int) ($hotelTransferCheckout['inquiry_count'] ?? 0) > 0;
        if ($hotelTransfersInquiryOnly) {
            $paymentType = 'quotation';
        }
        if (! in_array($paymentType, $allowedPaymentTypes, true)) {
            $paymentType = $onlinePaymentEnabled ? 'full' : ($offlinePaymentEnabled ? 'checkin' : 'quotation');
        }

        // Get dynamic T&C grouped by service type and payment type based on cart items
        $termsByService = $this->getCheckoutServiceTerms($cart);
        $termsByPaymentType = [];

        foreach ($allowedPaymentTypes as $type) {
            $paymentTerms = TermsAndCondition::getPaymentTermsForCheckout($type);
            if ($paymentTerms && $paymentTerms->count()) {
                $termsByPaymentType[$type] = $paymentTerms;
            }
        }

        $advancePercentage = $paymentSettings['advance_payment_percentage'];
        $advanceMinAmount = $this->currencyService->convertFromLKR(
            $paymentSettings['advance_payment_min_amount'],
            $cartData['currency'] ?? $this->currencyService->getSelectedCurrency()
        );

        // Load countries for dynamic dropdown
        $countries = \App\Models\Country::orderBy('name')->get(['id', 'name', 'code', 'callcode']);
        $checkoutDefaultCountry = strtolower((string) $this->websiteSettingsService->get('default_country_code', ''));
        if (! preg_match('/^[a-z]{2}$/', $checkoutDefaultCountry)
            || ! $countries->contains(fn ($country) => strtolower((string) $country->code) === $checkoutDefaultCountry)) {
            $checkoutDefaultCountry = '';
        }
        $checkoutDefaultCountryName = $checkoutDefaultCountry !== ''
            ? $countries->first(fn ($country) => strtolower((string) $country->code) === $checkoutDefaultCountry)?->name
            : null;

        return view('checkout.v2.page', compact(
            'cart',
            'cartData',
            'paymentType',
            'termsByService',
            'termsByPaymentType',
            'paymentMethods',
            'advancePaymentEnabled',
            'advancePercentage',
            'advanceMinAmount',
            'offlinePaymentEnabled',
            'countries',
            'checkoutDefaultCountry',
            'checkoutDefaultCountryName',
            'hasAirportTransfer',
            'guestBookingEnabled',
            'customerLookupEnabled',
            'verificationResendAfter',
            'verifiedCheckoutCustomer',
            'tourCheckoutCustomer',
            'tourPlanPending',
            'tourPlanPendingIntent',
            'tourPlanPendingPrice',
            'tourPlanPendingRouteSummary'
        ));
    }

    protected function getCheckoutServiceTerms(array $cart): array
    {
        $termsByService = [];
        $tourOnlyCart = count($cart) > 0 && collect($cart)->every(fn ($item) => is_array($item) && !empty($item['is_tour']));

        foreach ($cart as $item) {
            $serviceTypeId = data_get($item, 'service_type_data.id');
            $code = $item['service_type'] ?? null;
            if (!$serviceTypeId && !$code) {
                continue;
            }

            $serviceType = ServiceType::publicContext()
                ->when($serviceTypeId, fn ($query) => $query->whereKey($serviceTypeId),
                    fn ($query) => $query->where('code', $code))
                ->first();
            $terms = collect();
            if ($serviceType) {
                $terms = $terms->merge(TermsAndCondition::getServiceTerms($serviceType->id));
                $code = $serviceType->code;
            }
            if ($code) {
                $terms = $terms->merge(TermsAndCondition::getServiceTerms($code));
            }
            if ($terms->isNotEmpty()) {
                $label = $serviceType?->name ?? $code;
                $termsByService[$label] = collect($termsByService[$label] ?? [])
                    ->merge($terms)->unique('id')->values();
            }
        }

        $general = $tourOnlyCart ? collect() : TermsAndCondition::getGeneralServiceTerms();
        if ($general->isNotEmpty()) {
            $termsByService['general'] = $general;
        }

        return $termsByService;
    }

    /**
     * Process checkout form submission
     */
    public function process(Request $request)
    {
        $bookingSettings = $this->websiteSettingsService->getBookingSettings();
        $bookingBaseCurrency = $this->resolveBookingBaseCurrency($bookingSettings);
        $guestBookingEnabled = $this->normalizeBoolean($bookingSettings['guest_booking_enabled'] ?? null, true);
        $customerLookupEnabled = $this->normalizeBoolean($bookingSettings['checkout_returning_customer_lookup_enabled'] ?? null, true);
        if (! $customerLookupEnabled) {
            $request->session()->forget([
                'checkout_verified_email', 'checkout_verified_email_at',
                'checkout_verified_customer_id', 'checkout_verified_customer_mobile',
            ]);
        }
        if (!$guestBookingEnabled && !Auth::check() && ! ($customerLookupEnabled && $this->hasRecentCheckoutVerification())) {
            return redirect()->route('home')
                ->with('error', 'New customer booking is currently unavailable. Sign in or verify an existing customer account to continue.');
        }

        $paymentSettings = $this->resolvePaymentSettings();
        $webxpayEnabled = $paymentSettings['webxpay_enabled'];
        $advancePercentage = $paymentSettings['advance_payment_percentage'];
        $allowedPaymentMethodKeys = $this->getAvailablePaymentMethods(
            $webxpayEnabled,
            $paymentSettings['payment_online_enabled'],
            $paymentSettings['payment_offline_enabled']
        )->keys()->all();
        if (empty($allowedPaymentMethodKeys) && $request->input('payment_type') !== 'quotation') {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Online and pay-on-check-in options are unavailable. You can still request a quotation.');
        }
        $advancePaymentEnabled = in_array('online', $allowedPaymentMethodKeys, true) && $paymentSettings['advance_payment_enabled'];
        $allowedPaymentTypes = ['quotation'];
        if (in_array('online', $allowedPaymentMethodKeys, true)) {
            $allowedPaymentTypes[] = 'full';
            if ($advancePaymentEnabled) $allowedPaymentTypes[] = 'advance';
        }
        if (in_array('offline', $allowedPaymentMethodKeys, true)) $allowedPaymentTypes[] = 'checkin';

        foreach ([
            'first_name', 'last_name', 'phone', 'phone_country_code',
            'phone_international', 'email', 'address', 'city', 'country',
            'identification', 'flight_airline', 'flight_number',
            'special_notes', 'additional_notes',
            'flight_arrival_date', 'flight_arrival_time', 'contact_time', 'budget_range',
        ] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                $request->merge([$field => $trimmed === '' ? null : $trimmed]);
            }
        }
        foreach ([
            'identification', 'flight_airline', 'flight_number',
            'special_notes', 'additional_notes', 'flight_arrival_date',
            'flight_arrival_time', 'contact_time', 'budget_range',
        ] as $field) {
            $value = $request->input($field);
            if (!is_string($value) || $value === '') {
                continue;
            }

            $meaningfulCharacters = preg_match_all('/[\p{L}\p{N}]/u', $value);
            if (Str::length($value) <= 1 || $meaningfulCharacters < 2) {
                $request->merge([$field => null]);
            }
        }
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $request->merge([
            'identification' => filled($request->input('identification'))
                ? strtoupper(trim((string) $request->input('identification')))
                : null,
        ]);
        $existingCustomerId = filled($request->input('email')) ? Customer::query()
            ->whereHas('user', fn ($query) => $query->whereRaw(
                'LOWER(email) = ?',
                [strtolower(trim((string) $request->input('email')))]
            ))
            ->value('id') : null;
        if (!$existingCustomerId && Auth::check()) {
            $existingCustomerId = $this->customerService->customerForUser(Auth::user())?->id;
        }
        $uniqueIdentification = Rule::unique('customers', 'nic');
        if ($existingCustomerId) {
            $uniqueIdentification->ignore($existingCustomerId);
        }

        // Define validation rules
        $rules = [
            'payment_type' => 'required|in:' . implode(',', $allowedPaymentTypes),
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:5', 'max:20', 'regex:/^(?=(?:.*\d){5,})[+\d\s().-]+$/'],
            'phone_country_code' => 'required|string|max:5',
            'phone_international' => ['required', 'string', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'email' => 'required|email|max:255',
            'identification' => [
                'nullable', 'string', 'max:50',
                function ($attribute, $value, $fail): void {
                    if (preg_match_all('/[\p{L}\p{N}]/u', (string) $value) < 2) {
                        $fail('Enter at least two letters or numbers. ID and passport formats from any country are accepted.');
                    }
                },
                $uniqueIdentification,
            ],
            'address' => ['nullable', 'string', 'max:500', 'regex:/^(?=(?:.*[\p{L}\p{N}]){2})[\p{L}\p{M}\p{N}\s.,#\x27’()\/-]+$/u'],
            'city' => ['nullable', 'string', 'max:100', 'regex:/^(?=.*\p{L})[\p{L}\p{M} .\x27’-]+$/u'],
            'country' => ['required', 'string', 'max:100', 'regex:/^(?=.*\p{L})[\p{L}\p{M} .\x27’-]+$/u'],
            'special_notes' => 'nullable|string|max:1000',
            'flight_airline' => 'nullable|string|max:100',
            'flight_number' => 'nullable|string|max:20',
            'flight_arrival_date' => 'nullable|date',
            'flight_arrival_time' => 'nullable|date_format:H:i',
            'additional_notes' => 'nullable|string|max:1000',
            'contact_time' => 'nullable|string|in:morning,afternoon,evening,anytime',
            'budget_range' => 'nullable|string|in:under-500,500-1000,1000-2000,over-2000',
            'save_info' => 'boolean',
            'marketing_consent' => 'boolean',
        ];

        // Custom validation messages
        $messages = [
            'payment_type.required' => 'Choose one of the payment options shown.',
            'payment_type.in' => 'This payment option is no longer available. Choose one of the options shown.',
            'first_name.required' => 'Please enter your first name.',
            'phone.required' => 'Please enter your phone number.',
            'phone.required_if' => 'Please enter your mobile number.',
            'phone.min' => 'Phone number is too short.',
            'phone.regex' => 'Enter a valid phone number with at least five digits.',
            'phone_country_code.required' => 'Please select a valid country for your phone number.',
            'phone_country_code.required_if' => 'Please select the country for your mobile number.',
            'phone_international.required' => 'Please enter a valid international phone number.',
            'phone_international.required_if' => 'Please enter a valid mobile number.',
            'phone_international.regex' => 'Please enter a valid international phone number format with country code.',
            'email.required' => 'Please enter your email address.',
            'email.required_if' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'identification.required' => 'Please enter your identification number.',
            'identification.unique' => 'This identification number is already linked to another customer. Please check the number or use the email address on that customer account.',
            'address.regex' => 'Enter an address with at least two letters or numbers.',
            'city.regex' => 'Enter a city name containing at least one letter.',
            'country.regex' => 'Enter a country name containing at least one letter.',
            'country.required' => 'Please enter your country.',
            'terms_accepted.*.accepted' => 'You must accept all applicable terms and conditions to proceed.',
        ];

        $validated = $request->validate($rules, $messages);

        $verifiedCustomerId = $customerLookupEnabled ? session('checkout_verified_customer_id') : null;
        if ($verifiedCustomerId && now()->timestamp - (int) session('checkout_verified_email_at', 0) <= 1800) {
            $verifiedCustomer = Customer::query()->with('user')->find($verifiedCustomerId);
            $phoneCallingCode = $validated['phone_country_code'] ?? null;
            $submittedMobile = $this->normalizeCheckoutMobile((string) ($validated['phone_international'] ?? ''));
            $submittedEmail = mb_strtolower(trim((string) ($validated['email'] ?? '')));
            if (! ($verifiedCustomer?->user
                && (! filled($verifiedCustomer->user->email)
                    || mb_strtolower(trim((string) $verifiedCustomer->user->email)) === $submittedEmail)
                && (! filled($verifiedCustomer->user->phone)
                    || $this->normalizeCheckoutMobile((string) $verifiedCustomer->user->phone, $phoneCallingCode) === $submittedMobile))) {
                throw ValidationException::withMessages(['email' => ['For a returning customer, keep the saved email and mobile number. You can update the other details below.']]);
            }
        }

        // Automatically set payment method based on payment type
        $paymentType = $validated['payment_type'] ?? 'full';
        switch ($paymentType) {
            case 'checkin':
                if (!in_array('offline', $allowedPaymentMethodKeys, true)) {
                    return redirect()->back()
                        ->withInput()
                        ->with('error', 'Pay on check-in is currently unavailable. Please choose another payment option.');
                }
                $validated['payment_method'] = 'offline';
                break;
            case 'quotation':
                $validated['payment_method'] = null; // No payment method for quotation
                break;
            case 'advance':
            case 'full':
            default:
                // Default to online (WebXPay) for full and advance payments
                if (!in_array('online', $allowedPaymentMethodKeys, true)) {
                    return redirect()->back()
                        ->withInput()
                        ->with('error', 'Online payment is currently unavailable. Please try again later.');
                }
                $validated['payment_method'] = 'online';
                break;
        }

        $pendingTour = $request->session()->get('tour_checkout_pending');
        if (is_array($pendingTour) && ($pendingTour['intent'] ?? null) === 'quotation') {
            $paymentType = $validated['payment_type'] = 'quotation';
            $validated['payment_method'] = null;
        }
        $pendingHotelTransfer = $request->session()->get('hotel_transfer_checkout');
        if (is_array($pendingHotelTransfer)
            && (int) ($pendingHotelTransfer['payable_count'] ?? 0) === 0
            && (int) ($pendingHotelTransfer['inquiry_count'] ?? 0) > 0) {
            $paymentType = $validated['payment_type'] = 'quotation';
            $validated['payment_method'] = null;
        }
        if (is_array($pendingTour) && is_array($pendingTour['plan'] ?? null)) {
            $tourService = $this->websiteSettingsService->getTourService(true);
            if (!$tourService) {
                return redirect()->route('tours.index')->with('error', 'Tours are unavailable right now. Please try again later.');
            }

            $pendingCart = [$this->pendingTourCheckoutItem($pendingTour, $tourService)];
            $requiredTerms = collect($this->getCheckoutServiceTerms($pendingCart))->flatMap(fn ($terms) => $terms)
                ->merge(TermsAndCondition::getPaymentTermsForCheckout($paymentType))
                ->unique('id');
            $acceptedTerms = $request->input('terms_accepted', []);
            foreach ($requiredTerms->pluck('id')->unique()->all() as $termId) {
                if (empty($acceptedTerms[$termId])) {
                    return redirect()->back()->withInput()->withErrors(['terms_accepted' => 'You must accept all applicable terms and conditions to proceed.']);
                }
            }

            $plan = $pendingTour['plan'];
            $customAnswers = is_array($plan['custom_answers'] ?? null) ? $plan['custom_answers'] : [];
            if (filled($validated['special_notes'] ?? null)) {
                $customAnswers['special_requests'] = trim((string) $validated['special_notes']);
            }
            $request->merge($plan);
            $request->merge([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone_international'] ?? $validated['phone'],
                'custom_answers' => $customAnswers,
            ]);

            $tourController = app(\App\Http\Controllers\Website\TourController::class);
            $created = $tourController->storeDraft($request, $this->customerService, $this->currencyService)->getData(true)['data'] ?? [];
            $itinerary = $created['itinerary'] ?? null;
            $routeOptions = $created['route_options'] ?? [];
            if (!$itinerary || empty($itinerary['id'])) {
                return redirect()->back()->withInput()->with('error', 'We could not save your Tour plan. Please try again.');
            }
            $itineraryId = (string) $itinerary['id'];

            if (($pendingTour['intent'] ?? 'booking') === 'quotation' || $paymentType === 'quotation') {
                $tourCart = $this->cartService->getOrCreateCart();
                $cartItems = $tourCart->items ?? [];
                $tourItem = $cartItems['tour-pending'] ?? $this->pendingTourCheckoutItem($pendingTour, $tourService);
                $routeDays = (array) data_get($pendingTour, 'route_summary.days', []);
                $tourItem['name'] = 'Tour · '.(data_get($pendingTour, 'route_summary.vehicle_class') ?: 'Vehicle class');
                $tourItem['tour_itinerary_id'] = $itineraryId;
                $tourItem['tour_quote_id'] = null;
                $tourItem['tour_itinerary_revision'] = (int) ($itinerary['revision'] ?? 1);
                $tourItem['tour_distance_km'] = is_numeric(data_get($pendingTour, 'route_summary.distance_km'))
                    ? (float) data_get($pendingTour, 'route_summary.distance_km')
                    : null;
                $tourItem['tour_route_snapshot'] = $pendingTour['route_summary'] ?? [];
                $tourItem['pickup_location'] = data_get(collect($routeDays)->first(), 'route.from', '');
                $tourItem['dropoff_location'] = data_get(collect($routeDays)->last(), 'route.to', '');
                $tourItem['tour_days_snapshot'] = collect($routeDays)->map(fn ($day) => [
                    'day_number' => $day['day_number'] ?? null,
                    'service_date' => Carbon::parse($plan['start_date'])->addDays(max(0, (int) ($day['day_number'] ?? 1) - 1))->toDateString(),
                    'start_time' => $day['start_time'] ?? null,
                    'distance_km' => $day['distance_km'] ?? null,
                    'drive_seconds' => $day['drive_seconds'] ?? null,
                    'start_location' => ['name' => data_get($day, 'route.from', 'Start location')],
                    'end_location' => ['name' => data_get($day, 'route.to', 'End location')],
                    'stops' => collect(data_get($day, 'route.via', []))->map(fn ($stop) => [
                        'name' => $stop['name'] ?? 'Tour stop',
                        'visit_duration_minutes' => data_get($stop, 'stop.visit_duration_minutes'),
                        'estimated_arrival' => data_get($stop, 'stop.estimated_arrival'),
                    ])->all(),
                ])->all();
                $tourItem['tour_quote_snapshot'] = [
                    'total_amount' => $tourItem['total_price'] ?? 0,
                    'currency' => $tourItem['currency'] ?? $this->currencyService->getSelectedCurrency(),
                    'tour_pricing_lock' => ['purchased_class' => ['name' => data_get($pendingTour, 'route_summary.vehicle_class', 'Vehicle class')]],
                ];
                $tourItem['tour_custom_answers'] = $plan['custom_answers'] ?? [];
                $tourItem['tour_custom_fields_snapshot'] = $itinerary['custom_fields_snapshot'] ?? [];
                $tourItem['activity_entry_note'] = 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately.';

                unset($cartItems['tour-pending']);
                $tourItem['is_tour_pending'] = true;
                $cartItems['tour-'.$itineraryId] = $tourItem;
                $tourCart->items = $cartItems;
                $tourCart->save();
                $this->cartService->updateTotals($tourCart);
                $request->session()->forget('tour_checkout_pending');
            }

            if ($paymentType !== 'quotation') {
                $routeChoice = data_get($pendingTour, 'route_choice', 'original');
                if (data_get($routeOptions, $routeChoice.'.quote.status') !== 'priced') {
                    $pendingTour['route_price'] = null;
                    $request->session()->put('tour_checkout_pending', $pendingTour);
                    return redirect()->route('checkout')->withInput()->with('error', 'We could not confirm the price for this route. Return to Tours, update the route or vehicle, and try checkout again.');
                }

                $revision = (int) $itinerary['revision'];
                if ($routeChoice === 'suggested' && !empty($routeOptions['changed'])) {
                    $request->merge([
                        'expected_revision' => $revision,
                        'days' => array_map(fn (array $day): array => [
                            'day_number' => (int) ($day['day_number'] ?? 0),
                            'stop_ids' => $day['suggested_stop_ids'] ?? [],
                        ], $routeOptions['days'] ?? []),
                    ]);
                    $itinerary = $tourController->applyRoute($request, $itineraryId)->getData(true)['data'] ?? $itinerary;
                    $revision = (int) ($itinerary['revision'] ?? $revision);
                }

                try {
                    $request->merge(['expected_revision' => $revision]);
                    $quote = $tourController->quote($request, $itineraryId)->getData(true)['data'] ?? [];
                } catch (\Throwable $exception) {
                    report($exception);
                    $pendingTour['route_price'] = null;
                    $request->session()->put('tour_checkout_pending', $pendingTour);
                    return redirect()->route('checkout')->withInput()->with('error', 'We could not confirm the price for this route. Return to Tours, update the route or vehicle, and try checkout again.');
                }

                $quoteId = (string) ($quote['id'] ?? '');
                if (!$quoteId || !is_numeric($quote['total_amount'] ?? null)) {
                    $pendingTour['route_price'] = null;
                    $request->session()->put('tour_checkout_pending', $pendingTour);
                    return redirect()->route('checkout')->withInput()->with('error', 'We could not confirm the price for this route. Return to Tours, update the route or vehicle, and try checkout again.');
                }

                $shownTourPrice = data_get($pendingTour, 'route_price');
                $currentTourAmount = (float) $quote['total_amount'];
                $currentTourCurrency = strtoupper((string) ($quote['currency'] ?? ''));
                if (!is_array($shownTourPrice)
                    || !is_numeric($shownTourPrice['amount'] ?? null)
                    || strtoupper((string) ($shownTourPrice['currency'] ?? '')) !== $currentTourCurrency
                    || abs((float) $shownTourPrice['amount'] - $currentTourAmount) >= 0.01) {
                    $pendingTour['route_price'] = [
                        'amount' => $currentTourAmount,
                        'currency' => $currentTourCurrency,
                    ];
                    $request->session()->put('tour_checkout_pending', $pendingTour);
                    return redirect()->route('checkout')->withInput()->with('error', 'Your direct Tour price has been updated from the current route and rates. Review the new price to continue.');
                }

                $request->merge(['expected_revision' => $revision, 'accept_terms' => true]);
                $tourController->acceptQuote($request, $itineraryId, $quoteId);
                $request->merge(['quote_id' => $quoteId, 'expected_revision' => $revision]);
                $tourController->submitBooking($request, $itineraryId, $this->cartService);
                }
        }

        // Get cart from database
        $cartModel = $this->cartService->getOrCreateCart();
        $this->removePendingTourCartItem($cartModel, true, isset($itineraryId) ? 'tour-'.$itineraryId : null);
        $this->syncTourCartItem($cartModel);
        $cart = $cartModel->items ?? [];

        if (empty($cart)) {
            return redirect()->route('home')->with('error', 'Your cart is empty.');
        }

        $hasTourItem = collect($cart)->contains(fn ($item) => is_array($item) && !empty($item['is_tour']));
        $tourSessionCustomer = $hasTourItem ? $this->sessionTourCustomer($cart) : null;
        if ($hasTourItem && ! $tourSessionCustomer) {
            throw ValidationException::withMessages(['email' => ['Your trip details have expired. Please start again from Tours.']]);
        }
        if ($tourSessionCustomer
            && mb_strtolower(trim((string) $tourSessionCustomer->user?->email)) !== mb_strtolower(trim((string) ($validated['email'] ?? '')))) {
            throw ValidationException::withMessages(['email' => ['Use the email address saved with this Tour itinerary, or start a new Tour plan.']]);
        }

        $availabilityState = $this->bookingFlowService->validatePublicCartAvailability($cart);
        if ($paymentType !== 'quotation' && !($availabilityState['available'] ?? false)) {
            return redirect()->back()
                ->withInput()
                ->with(
                    'error',
                    'One or more selected vehicle options are no longer available for these dates. '
                    . 'Choose Request Quotation to send these dates to our team, or return to the results.'
                );
        }

        // Recalculate totals and revalidate any applied portal-owned promo code
        // against the current cart and existing customer before creating a booking.
        $checkoutEmail = mb_strtolower(trim((string) ($validated['email'] ?? '')));
        $emailIdentityConfirmed = filled($checkoutEmail) && ((Auth::check()
                && mb_strtolower(trim((string) Auth::user()->email)) === $checkoutEmail)
            || ($customerLookupEnabled
                && mb_strtolower(trim((string) session('checkout_verified_email'))) === $checkoutEmail
                && now()->timestamp - (int) session('checkout_verified_email_at', 0) <= 1800));
        $existingCustomer = Auth::check()
            ? $this->customerService->customerForUser(Auth::user())
            : ($emailIdentityConfirmed ? $this->customerService->getCustomerByEmail($validated['email']) : null);
        $existingCustomer ??= $tourSessionCustomer;
        if (! $existingCustomer && $customerLookupEnabled && $this->hasRecentCheckoutVerification()) {
            $existingCustomer = Customer::query()->find(session('checkout_verified_customer_id'));
        }
        $promoState = $this->cartService->updateTotals($cartModel, $existingCustomer?->id);
        $cartModel->refresh();

        if (!($promoState['valid'] ?? true)) {
            return redirect()->back()
                ->withInput()
                ->with(
                    'error',
                    ($promoState['message'] ?? 'The applied promo code is no longer valid.')
                        . ' It has been removed; please review the updated total.'
                );
        }

        // Persist the exact currency snapshot shown to the customer. The cart is
        // stored in LKR, while toArray() converts every customer-facing amount.
        $cartData = $this->cartService->toArray($cartModel);
        $cart = $this->attachVehicleDepositDetails($cartData['items'] ?? []);
        if (! $this->hotelTransferCartIsEnabled($cart)) {
            return redirect()->route('home')->with('error', 'Hotel Transfers are no longer available. Please remove those items and try again.');
        }
        $bookingCurrency = $cartData['currency'] ?? $this->currencyService->getSelectedCurrency();

        // Re-check dynamic Terms & Conditions acceptance based on cart service types
        $requiredTerms = collect($this->getCheckoutServiceTerms($cart))->flatMap(fn ($terms) => $terms);
        $requiredTerms = $requiredTerms->merge(
            TermsAndCondition::getPaymentTermsForCheckout($validated['payment_type'] ?? 'full')
        );
        $requiredTerms = $requiredTerms->unique('id');

        // Validate that all required terms are accepted
        $accepted = $request->input('terms_accepted', []);
        foreach ($requiredTerms->pluck('id')->unique()->toArray() as $tcId) {
            if (empty($accepted[$tcId])) {
                // Throw validation error
                return redirect()->back()->withInput()->withErrors(['terms_accepted' => 'You must accept all applicable terms and conditions to proceed.']);
            }
        }
        try {
            DB::beginTransaction();

            if ($paymentType !== 'quotation') {
                $bookableCart = collect($cart)
                    ->reject(fn ($item) => is_array($item) && !empty($item['is_hotel_transfer_inquiry_only']))
                    ->all();
                $vehicleGroupIds = collect($bookableCart)
                    ->pluck('vehicle_group_id')
                    ->filter()
                    ->unique()
                    ->all();
                $this->bookingFlowService->lockVehicleGroupCapacity($vehicleGroupIds);
                foreach (collect($cart)->filter(fn ($item) => is_array($item) && !empty($item['is_tour'])) as $item) {
                    $this->bookingFlowService->lockTourClassInventoryForCheckout(
                        (string) $item['tour_itinerary_id'],
                        (string) $item['tour_quote_id']
                    );
                }
                if ($bookableCart !== []) {
                    $lockedAvailability = $this->bookingFlowService->validatePublicCartAvailability($bookableCart);
                    if (!($lockedAvailability['available'] ?? false)) {
                        throw ValidationException::withMessages([
                            'availability' => ['One or more selected vehicle options are no longer available. Choose another option or request a quotation.'],
                        ]);
                    }
                }
            }

            // Prepare customer data
            $validated['customer_name'] = trim($validated['first_name'] . ' ' . $validated['last_name']);
            $validated['customer_email'] = $validated['email'] ?? null;
            // Use international format phone number for payment gateway
            $validated['customer_phone'] = $validated['phone_international'] ?? $validated['phone'] ?? Auth::user()?->phone;
            $validated['customer_address'] = $validated['address'];
            $validated['customer_city'] = $validated['city'];
            $validated['customer_country'] = $validated['country'];
            $validated['customer_identification'] = $validated['identification'];

            // Step 1: Create or get customer
            $customer = $this->customerService->getOrCreateCustomer(
                $validated,
                $guestBookingEnabled && ! $customerLookupEnabled,
                $tourSessionCustomer,
                true
            );

            // Use the converted snapshot shown on checkout, not the raw LKR cart.
            $totals = $cartData['totals'] ?? [];
            $subtotal = $totals['subtotal'] ?? 0;
            $serviceFee = $totals['service_fee'] ?? 0;
            $tax = $totals['tax'] ?? 0;
            $vat = $totals['vat'] ?? 0;
            $discount = $totals['coupon_discount'] ?? 0;
            $total = $totals['total'] ?? 0;

            $subtotal = max(0, $this->currencyService->roundAmount($subtotal, $bookingCurrency));
            $serviceFee = max(0, $this->currencyService->roundAmount($serviceFee, $bookingCurrency));
            $tax = max(0, $this->currencyService->roundAmount($tax, $bookingCurrency));
            $vat = max(0, $this->currencyService->roundAmount($vat, $bookingCurrency));
            $discount = max(0, $this->currencyService->roundAmount($discount, $bookingCurrency));
            $total = max(0, $this->currencyService->roundAmount($total, $bookingCurrency));


            // Calculate payment amount based on type
            // Fetch advance percentage from database
            $advanceMinAmount = $this->currencyService->convertFromLKR(
                $paymentSettings['advance_payment_min_amount'],
                $bookingCurrency
            );
            $paymentAmount = match ($validated['payment_type']) {
                'advance' => $total * ($advancePercentage / 100),
                'quotation' => 0,
                'checkin' => $total,
                default => $total
            };
            if ($validated['payment_type'] === 'advance' && $advanceMinAmount > 0) {
                $paymentAmount = max($paymentAmount, $advanceMinAmount);
                $paymentAmount = min($paymentAmount, $total);
            }
            $paymentAmount = max(0, $this->currencyService->roundAmount($paymentAmount, $bookingCurrency));

            // Prepare flight details
            $flightDetails = null;
            // Parenthesize each optional field: without grouping, PHP can
            // evaluate the second array access outside its null-coalescing
            // fallback when the airline field is absent.
            if (($validated['flight_airline'] ?? null) || ($validated['flight_number'] ?? null)) {
                $flightDetails = [
                    'airline' => $validated['flight_airline'] ?? null,
                    'flight_number' => $validated['flight_number'] ?? null,
                    'arrival_date' => $validated['flight_arrival_date'] ?? null,
                    'arrival_time' => $validated['flight_arrival_time'] ?? null,
                ];
            }

            // Get first cart item to extract booking dates (or use default)
            $firstItem = collect($cart)->first();
            $fromDate = $firstItem['pickup_date'] ?? now();
            $toDate = $firstItem['return_date'] ?? now()->addDays(1);

            $serviceTypeId = ServiceType::publicContext()
                ->where('code', $firstItem['service_type'] ?? null)
                ->value('id');
            // return $firstItem;
            // Step 2: Create booking record linked to customer

            switch ($validated['payment_type']) {
                case 'quotation':
                    $number = Booking::generateQuotationNumber();
                    break;
                case 'advance':
                case 'checkin':
                case 'online':
                case 'full':
                    $number = Booking::generateBookingNumber();
                    break;
                default:
                    $number = Booking::generateQuotationNumber();
            }

            $booking = Booking::create([
                'customer_id' => $customer->id,
                'booking_number' => $number,
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'from_time' => $firstItem['from_time'] ?? null,
                'to_time' => $firstItem['to_time'] ?? null,
                'base_amount' => $subtotal,
                'service_fee' => $serviceFee,
                'tax_amount' => $tax,
                'vat_amount' => $vat,
                'discount_amount' => $discount,
                'total_estimated' => $total,
                'currency' => $bookingCurrency,
                'payment_method' => $validated['payment_method'] ?? null,
                'payment_status' => 'pending',
                'payment_type' => $validated['payment_type'],
                'amount_to_pay' => $paymentAmount,
                'special_requirements' => $validated['additional_notes'] ?? $validated['special_notes'] ?? null,
                'contact_time' => $validated['contact_time'] ?? null,
                'status' => config('booking.status.draft'),
                'booking_source' => 'public',
                'booking_origin' => 'website',
                'responsible_user_id' => null,
                'created_from' => 'web',
                'created_user_id' => Auth::id(),
            ]);

            // Store additional data in workflow_data
            $workflowData = [
                'additional_notes' => $validated['additional_notes'] ?? $validated['special_notes'] ?? null,
                'budget_range' => $validated['budget_range'] ?? null,
                'checkout_contact' => [
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'] ?? null,
                    'email' => $validated['customer_email'],
                    'phone' => $validated['customer_phone'],
                    'address' => $validated['customer_address'],
                    'city' => $validated['customer_city'],
                    'country' => $validated['customer_country'],
                ],
                'cart_items' => $cart,
                'display_currency' => $bookingCurrency,
                'base_currency' => 'LKR',
                'configured_booking_base_currency' => $bookingBaseCurrency,
                'exchange_rate' => $this->currencyService->getExchangeRate(
                    'LKR',
                    $bookingCurrency
                ),
                'service_packages' => collect($cart)->map(function ($item) {
                    return [
                        'vehicle_group_id' => $item['vehicle_group_id'] ?? null,
                        'service_package_id' => $item['service_package_id'] ?? null,
                        'service_package_info' => $item['service_package_info'] ?? null,
                    ];
                })->toArray(),
            ];

            // Persist accepted Terms & Conditions for this booking if provided
            $acceptedTerms = $request->input('terms_accepted', []);
            if (is_array($acceptedTerms) && !empty($acceptedTerms)) {
                foreach ($acceptedTerms as $termId => $version) {
                    $tc = TermsAndCondition::find($termId);
                    if ($tc) {
                        \App\Models\Booking\BookingTerm::updateOrCreate(
                            ['booking_id' => $booking->id, 'terms_and_condition_id' => $termId],
                            ['terms_version' => $version, 'accepted_at' => now()]
                        );
                    }
                }
            }

            if ($flightDetails) {
                $workflowData['flight_details'] = $flightDetails;
            }

            $hotelTransferCartItems = collect($cart)->filter(fn ($item) => is_array($item) && !empty($item['is_hotel_transfer']))->values();
            if ($hotelTransferCartItems->isNotEmpty()) {
                $hotelTransferInquiryItems = $hotelTransferCartItems->filter(fn (array $item): bool => !empty($item['is_hotel_transfer_inquiry_only']));
                $workflowData['hotel_transfer'] = [
                    'itinerary_id' => data_get($hotelTransferCartItems->first(), 'hotel_transfer_itinerary_id'),
                    'service_type_id' => data_get($hotelTransferCartItems->first(), 'service_type_data.id'),
                    'passenger_count' => (int) data_get($hotelTransferCartItems->first(), 'passenger_count', 0),
                    'luggage_count' => (int) data_get($hotelTransferCartItems->first(), 'luggage_count', 0),
                    'leg_count' => $hotelTransferCartItems->count(),
                    'inquiry_count' => $hotelTransferInquiryItems->count(),
                    'needs_attention' => $hotelTransferInquiryItems->isNotEmpty(),
                    'inquiry_legs' => $hotelTransferInquiryItems->map(fn (array $item): array => [
                        'leg_index' => (int) ($item['hotel_transfer_leg_index'] ?? 0),
                        'vehicle_group_id' => (string) ($item['vehicle_group_id'] ?? ''),
                        'pickup' => data_get($item, 'hotel_transfer_snapshot.pickup'),
                        'dropoff' => data_get($item, 'hotel_transfer_snapshot.dropoff'),
                        'date' => $item['from_date'] ?? null,
                        'time' => $item['from_time'] ?? null,
                    ])->values()->all(),
                ];
            }

            // Store promo code information if applied
            if (!empty($cartModel->coupon_code)) {
                $workflowData['promo_code'] = [
                    'code' => $cartModel->coupon_code,
                    'discount_amount' => $cartModel->coupon_discount ?? 0,
                    'order_amount' => $subtotal,
                ];
            }

            $booking->workflow_data = $workflowData;
            $booking->save();
            app(\App\Services\BookingResponsibilityService::class)->notifyBookingCreated($booking);

            // Create booking items for each cart item
            $hotelTransferInquiries = [];
            foreach ($cart as $cartKey => $item) {
                $extraKmCharge = $this->normalizeCartExtraKm($item);
                $itemFromDate = isset($item['from_date']) ? Carbon::parse($item['from_date']) : $fromDate;
                $itemToDate = isset($item['to_date']) ? Carbon::parse($item['to_date']) : $toDate;
                $itemFromTime = $item['from_time'] ?? $booking->from_time ?? '00:00';
                $itemToTime = $item['to_time'] ?? $booking->to_time ?? '00:00';

                // Ensure dates are Carbon instances
                if (is_string($itemFromDate)) {
                    $itemFromDate = Carbon::parse($itemFromDate);
                }
                if (is_string($itemToDate)) {
                    $itemToDate = Carbon::parse($itemToDate);
                }

                // Calculate duration in days (use from cart if available, otherwise calculate)
                $durationDays = isset($item['days']) ? intval($item['days']) : $itemFromDate->diffInDays($itemToDate);
                if ($durationDays <= 0) {
                    $durationDays = 1;
                }

                // Extract pricing from cart item - cart stores pre-calculated prices
                $unitPrice = 0;
                $totalPrice = 0;

                // Cart items have 'price' (unit price) and 'total_price' (total price)
                if (isset($item['price'])) {
                    $unitPrice = max(0, $this->currencyService->roundAmount($item['price'], $bookingCurrency));
                }

                if (isset($item['total_price'])) {
                    $totalPrice = max(0, $this->currencyService->roundAmount($item['total_price'], $bookingCurrency));
                } elseif (isset($item['total'])) {
                    $totalPrice = max(0, $this->currencyService->roundAmount($item['total'], $bookingCurrency));
                } elseif (isset($item['amount'])) {
                    $totalPrice = max(0, $this->currencyService->roundAmount($item['amount'], $bookingCurrency));
                } elseif ($unitPrice > 0 && $durationDays > 0) {
                    // Fallback: calculate total from unit price and duration
                    $totalPrice = max(0, $this->currencyService->roundAmount($unitPrice * $durationDays, $bookingCurrency));
                }

                // Normalize service_type_id: extract from service_type_data['id'] or ensure it's a valid UUID or null
                $serviceTypeId = null;
                if (isset($item['service_type_data']['id']) && !empty($item['service_type_data']['id'])) {
                    $serviceTypeIdStr = strval($item['service_type_data']['id']);
                    // UUID validation pattern (8-4-4-4-12 hex digits)
                    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $serviceTypeIdStr)) {
                        $serviceTypeId = $serviceTypeIdStr;
                    }
                }

                // In booking_items, 'quantity' field stores duration in days for vehicle rentals
                $durationQuantity = !empty($item['is_tour']) ? 1 : $durationDays;
                $itemAddons = is_array($item['addons'] ?? null) ? $item['addons'] : [];
                $itemCustomizations = is_array($item['customizations'] ?? null) ? $item['customizations'] : [];
                $itemMetadata = [
                    'cart_key' => $cartKey,
                    'item_index' => array_search($cartKey, array_keys($cart)),
                    'service_package_id' => $item['service_package_id'] ?? null,
                    'service_package_info' => $item['service_package_info'] ?? null,
                    // Persist distance and duration details for later communication
                    'distance_details' => $item['distance_details'] ?? null,
                    'calculation_type' => $item['distance_details']['calculation_type'] ?? null,
                    'effective_days' => $item['distance_details']['effective_days'] ?? null,
                    'journey_duration_seconds' => $item['distance_details']['journey_duration_seconds'] ?? null,
                    'is_return_trip' => $item['is_return_trip'] ?? false,
                    'return_trip_date' => $item['return_trip_date'] ?? null,
                    'return_trip_time' => $item['return_trip_time'] ?? null,
                    'return_trip_pricing' => $item['return_trip_pricing'] ?? null,
                    'one_way_price' => $item['one_way_price'] ?? null,
                    'return_price' => $item['return_price'] ?? null,
                    'return_discount_percentage' => $item['return_discount_percentage'] ?? null,
                    'return_pickup_location' => $item['return_pickup_location'] ?? ($item['dropoff_location'] ?? null),
                    'return_dropoff_location' => $item['return_dropoff_location'] ?? ($item['pickup_location'] ?? null),
                    'refundable_deposit_lkr' => (float) ($item['refundable_deposit_lkr'] ?? 0),
                    'requires_refundable_deposit' => (bool) ($item['requires_refundable_deposit'] ?? false),
                ];

                if (!empty($item['is_hotel_transfer'])) {
                    $itemMetadata['hotel_transfer'] = [
                        'itinerary_id' => (string) ($item['hotel_transfer_itinerary_id'] ?? ''),
                        'leg_index' => (int) ($item['hotel_transfer_leg_index'] ?? 0),
                        'is_return' => (bool) ($item['hotel_transfer_is_return'] ?? false),
                        'inquiry_only' => (bool) ($item['is_hotel_transfer_inquiry_only'] ?? false),
                        'snapshot' => $item['hotel_transfer_snapshot'] ?? [],
                    ];
                }

                if (!empty($item['is_tour'])) {
                    $itemMetadata = array_merge($itemMetadata, [
                        'tour_itinerary_id' => $item['tour_itinerary_id'],
                        'tour_quote_id' => $item['tour_quote_id'],
                        'tour_itinerary_revision' => $item['tour_itinerary_revision'],
                        'tour_child_seat_count' => (int) ($item['child_seat_count'] ?? 0),
                        'tour_route_snapshot' => $item['tour_route_snapshot'],
                        'tour_days_snapshot' => $item['tour_days_snapshot'],
                        'tour_quote_snapshot' => $item['tour_quote_snapshot'],
                        'pricing_snapshot' => $item['tour_quote_snapshot'],
                        'tour_custom_answers' => $item['tour_custom_answers'],
                        'tour_custom_fields_snapshot' => $item['tour_custom_fields_snapshot'],
                        'activity_entry_note' => $item['activity_entry_note'],
                    ]);
                }

                if ($extraKmCharge) {
                    $itemCustomizations[] = $extraKmCharge;
                    $itemMetadata['extra_km'] = $extraKmCharge['km'];
                    $itemMetadata['extra_km_rate'] = $extraKmCharge['rate_per_km'];
                    $itemMetadata['extra_km_total'] = $extraKmCharge['total_cost'];
                    $itemMetadata['extra_km_currency'] = $extraKmCharge['currency'];
                    $itemMetadata['extra_km_details'] = $extraKmCharge;
                }

                // Create booking item
                $bookingItem = BookingItem::create([
                    'booking_id' => $booking->id,
                    'vehicle_group_id' => $item['vehicle_group_id'] ?? null,
                    'vehicle_class_id' => ($item['pricing_basis'] ?? null) === 'vehicle_class' ? ($item['vehicle_class_id'] ?? null) : null,
                    'pricing_basis' => ($item['pricing_basis'] ?? null) === 'vehicle_class' ? 'vehicle_class' : 'vehicle_group',
                    'vehicle_id' => $item['vehicle_id'] ?? null,
                    'driver_id' => $item['driver_id'] ?? null,
                    'from_date' => $itemFromDate,
                    'to_date' => $itemToDate,
                    'from_time' => $itemFromTime,
                    'to_time' => $itemToTime,
                    'pickup_location' => json_encode([
                        'address' => $item['pickup_location'] ?? '',
                        'city' => $validated['city'] ?? '',
                        'country' => $validated['country'] ?? '',
                        'lat' => $item['pickup_lat'] ?? null,
                        'lng' => $item['pickup_lng'] ?? null,
                    ]),
                    'dropoff_location' => json_encode([
                    'address' => $item['dropoff_location'] ?? '',
                        'city' => $validated['city'] ?? '',
                        'country' => $validated['country'] ?? '',
                        'lat' => $item['dropoff_lat'] ?? $item['pickup_lat'] ?? null,
                        'lng' => $item['dropoff_lng'] ?? $item['pickup_lng'] ?? null,
                    ]),
                    'duration_days' => $durationDays,
                    'duration_hours' => 0,
                    'service_type_id' => $serviceTypeId,
                    'is_self_driven' => (bool) ($item['is_self_driven'] ?? false),
                    'unit_price' => $unitPrice,
                    'total_price' => $totalPrice,
                    'quantity' => $durationQuantity,  // Stores duration in days for vehicle rentals
                    'currency' => $bookingCurrency,
                    'exchange_rate' => $this->currencyService->getExchangeRate(
                        'LKR',
                        $bookingCurrency
                    ),
                    'status' => !empty($item['is_hotel_transfer_inquiry_only']) ? 'inquiry' : 'confirmed',
                    'item_type' => ($item['pricing_basis'] ?? null) === 'vehicle_class' ? 'vehicle_class' : 'vehicle_group',
                    'pricing_breakdown' => [
                        'base_price' => $unitPrice,
                        'quantity' => $durationQuantity,  // Duration days
                        'total' => $totalPrice,
                        'addon_charges' => array_sum(array_map(
                            fn ($addon) => is_array($addon) ? (float) ($addon['calculated_amount'] ?? 0) : 0,
                            $itemAddons
                        )),
                        'extra_km_charges' => $extraKmCharge['total_cost'] ?? 0,
                    ],
                    'addons' => $itemAddons,
                    'customizations' => $itemCustomizations,
                    'metadata' => $itemMetadata
                ]);

                if (!empty($item['is_hotel_transfer_inquiry_only'])) {
                    $transferSnapshot = (array) ($item['hotel_transfer_snapshot'] ?? []);
                    $inquiry = Inquiry::createWithUniqueNumber([
                        'customer_id' => $customer->id,
                        'booking_id' => $booking->id,
                        'name' => $validated['customer_name'],
                        'email' => $validated['customer_email'],
                        'phone' => $validated['customer_phone'],
                        'subject' => 'Hotel transfer quote request',
                        'message' => 'This inquiry-only transfer leg is part of a Hotel Transfers booking. Please confirm the vehicle group price with the customer.',
                        'status' => 'open',
                        'source' => 'website',
                        'inquiry_type' => 'hotel_transfer',
                        'vehicle_group_id' => $item['vehicle_group_id'] ?? null,
                        'service_type' => $item['service_type'] ?? null,
                        'created_user_id' => Auth::id(),
                        'payload' => [
                            'hotel_transfer_itinerary_id' => $item['hotel_transfer_itinerary_id'] ?? null,
                            'hotel_transfer_leg_index' => (int) ($item['hotel_transfer_leg_index'] ?? 0),
                            'hotel_transfer_is_return' => (bool) ($item['hotel_transfer_is_return'] ?? false),
                            'vehicle_group_name' => (string) ($item['name'] ?? 'Vehicle group'),
                            'passenger_count' => (int) ($item['passenger_count'] ?? 0),
                            'luggage_count' => (int) ($item['luggage_count'] ?? 0),
                            'pickup' => $transferSnapshot['pickup'] ?? null,
                            'dropoff' => $transferSnapshot['dropoff'] ?? null,
                            'date' => $item['from_date'] ?? null,
                            'time' => $item['from_time'] ?? null,
                            'booking_item_id' => (string) $bookingItem->id,
                        ],
                    ]);
                    $itemMetadata['hotel_transfer']['inquiry_id'] = (string) $inquiry->id;
                    $bookingItem->metadata = $itemMetadata;
                    $bookingItem->save();
                    $hotelTransferInquiries[] = $inquiry;
                }

                // Save BookingAddons from this cart item
                if (!empty($item['addons']) && is_array($item['addons'])) {
                    foreach ($item['addons'] as $addonId => $addon) {
                        if (is_array($addon)) {
                            BookingAddon::create([
                                'booking_id' => $booking->id,
                                'addon_id' => $addonId,
                                'qty' => $addon['qty'] ?? 1,
                                'rate' => $addon['amount'] ?? 0,
                                'amount' => $addon['calculated_amount'] ?? 0,
                                'label' => $addon['name'] ?? 'Addon'
                            ]);
                        }
                    }
                }
            }

            if (!empty($hotelTransferInquiries)) {
                $bookingWorkflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
                $bookingWorkflowData['hotel_transfer']['inquiry_ids'] = collect($hotelTransferInquiries)->map(fn (Inquiry $inquiry): string => (string) $inquiry->id)->values()->all();
                $booking->workflow_data = $bookingWorkflowData;
                $booking->save();
            }

            foreach (collect($cart)->filter(fn ($item) => is_array($item) && !empty($item['is_tour'])) as $item) {
                $itinerary = TourItinerary::query()
                    ->whereKey($item['tour_itinerary_id'])
                    ->whereNull('booking_id')
                    ->lockForUpdate()
                    ->firstOrFail();
                $itinerary->booking_id = $booking->id;
                $itinerary->status = 'converted';
                $itinerary->save();
            }

            // Store cart items for reference
            session()->put('pending_booking_id', $booking->id);
            session()->put('pending_booking_cart', $cart);
            // Handle different payment types

            switch ($validated['payment_type']) {
                case 'quotation':
                    $response = $this->processQuotationRequest($booking);
                    $this->notifyHotelTransferInquiries($hotelTransferInquiries);
                    return $response;

                case 'advance':
                    $response = $this->processPayment($booking, $validated, $paymentAmount);
                    $this->notifyHotelTransferInquiries($hotelTransferInquiries);
                    return $response;

                case 'full':
                    $response = $this->processPayment($booking, $validated, $paymentAmount);
                    $this->notifyHotelTransferInquiries($hotelTransferInquiries);
                    return $response;

                case 'checkin':
                    $response = $this->processOfflinePayment($booking, 'offline');
                    $this->notifyHotelTransferInquiries($hotelTransferInquiries);
                    return $response;

                default:
                    throw new \Exception('Invalid payment type');
            }
        } catch (ValidationException $e) {
            DB::rollBack();
            return redirect()->back()
                ->withInput()
                ->withErrors($e->errors());
        } catch (\Exception $e) {
            DB::rollback();
            if ($e instanceof QueryException) {
                $databaseMessage = strtolower($e->getMessage());
                if (str_contains($databaseMessage, 'customers_nic') || str_contains($databaseMessage, 'customers.nic')) {
                    return redirect()->back()->withInput()->withErrors([
                        'identification' => 'This identification number is already linked to another customer. Please check the number or use the email address on that customer account.',
                    ]);
                }
                if (str_contains($databaseMessage, 'users_email') || str_contains($databaseMessage, 'users.email')) {
                    return redirect()->back()->withInput()->withErrors([
                        'email' => 'This email address is already registered. Please use the email address on your existing customer account.',
                    ]);
                }
            }
            Log::error('Checkout processing error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'An error occurred while processing your booking. Please try again.');
        }
    }

    /**
     * Process quotation request
     */
    protected function processQuotationRequest(Booking $booking)
    {
        try {
            // Update booking status
            $booking->update([
                'status' => config('booking.status.quotation_requested'),
                'payment_status' => 'not_required',
            ]);


            // Ensure booking number uses 'QT' prefix for quotations (6-digit sequence)
            if (strpos($booking->booking_number ?? '', 'QT') !== 0) {
                $booking->booking_number = Booking::generateQuotationNumber();
                $booking->save();
            }

            // Mark cart as checked out
            $dbCart = $this->cartService->getOrCreateCart();
            $this->cartService->markAsCheckedOut($dbCart);
            session()->forget('hotel_transfer_checkout');

            // Reload booking with eager loaded relations for email
            $booking = $this->reloadBookingForEmail($booking);

            try {
                $this->smsAutomationService->queueWebsiteQuotationRequested($booking);
            } catch (\Throwable $e) {
                report($e);
            }

            // Send quotation request email to customer
            try {
                $this->sendBookingEmail($booking, new QuotationRequestMail($booking));
            } catch (\Exception $e) {
                Log::error('Quotation Request: Failed to send quotation email', [
                    'booking_id' => $booking->id,
                    'customer_email' => $booking->customer?->user?->email,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }

            DB::commit();

            Log::info('Checkout quotation completed', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'status' => $booking->status,
            ]);


            return redirect()->route('checkout.success', [
                'type' => 'quotation',
                'reference' => $booking->booking_number,
                'initial_currency' => getBookingDisplayCurrency($booking),
            ])->with('success', 'Your quotation request has been submitted successfully. Our team will review it and follow up.');
        } catch (\Exception $e) {
            Log::error('Quotation Request: Process failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw new \Exception('Failed to process quotation request: ' . $e->getMessage());
        }
    }

    /**
     * Process payment
     */
    protected function processPayment(Booking $booking, array $validated, float $paymentAmount)
    {
        try {
            $paymentMethod = $validated['payment_method'];


            // Process payment based on method
            switch ($paymentMethod) {
                case 'online':
                    return $this->processOnlinePayment($booking, $paymentAmount);

                case 'offline':
                    return $this->processOfflinePayment($booking, $paymentMethod);

                default:
                    throw new \Exception('Invalid payment method');
            }
        } catch (\Exception $e) {
            Log::error('Payment Processing: Process failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw new \Exception('Payment processing failed: ' . $e->getMessage());
        }
    }

    /**
     * Process online payment via WebXPay
     */
    protected function processOnlinePayment(Booking $booking, float $amount)
    {
        if (!$this->webxPayService->isEnabled()) {
            Log::warning('Online Payment: WebXPay is not enabled; rejecting online checkout', [
                'booking_id' => $booking->id,
            ]);
            throw new \RuntimeException('Online payment is not available. Please select another payment method or try again later.');
        }

        try {
            // Create payment request with WebXPay
            $paymentType = $booking->payment_type === 'advance' ? 'advance' : 'full';

            $result = $this->webxPayService->createPayment($booking, $amount, $paymentType);

            if ($result['success']) {
                $this->storeGatewayPaymentSnapshot($booking, $result);
                // Update booking with payment details
                $booking->update([
                    'status' => config('booking.status.payment_processing'),
                    'payment_gateway_order_id' => $result['order_id'] ?? null,
                ]);


                // Store booking ID and RSA encrypted payment data in session
                session()->put('pending_booking_id', $booking->id);
                session()->put('webxpay_payment_data', [
                    'payment_url' => $result['payment_url'],
                    'order_id' => $result['order_id'],
                    'encrypted_payment' => $result['encrypted_payment'],
                    'secret_key' => $result['secret_key'],
                    'custom_fields' => $result['custom_fields'],
                    'enc_method' => $result['enc_method'],
                    'customer_data' => $result['customer_data'],
                    'return_url' => $result['return_url'] ?? null,
                    'cancel_url' => $result['cancel_url'] ?? null,
                    'notify_url' => $result['notify_url'] ?? null,
                ]);

                // Send payment initiated email
                $this->sendPaymentInitiatedEmail($booking, $amount);

                DB::commit();

                Log::info('Checkout payment initiated', [
                    'booking_id' => $booking->id,
                    'payment_type' => $paymentType,
                    'gateway_order_id' => $result['order_id'] ?? null,
                    'status' => $booking->status,
                ]);

                // Check if WebXPay uses RSA form redirect
                if (isset($result['method']) && $result['method'] === 'rsa_redirect') {
                    // Redirect to our payment redirect page that will auto-submit RSA form to WebXPay
                    return redirect()->route('checkout.webxpay.redirect');
                }

                // Direct URL redirect (if needed for other methods)
                return redirect($result['payment_url']);
            } else {
                $errorMessage = $result['message'] ?? $result['error'] ?? 'Payment gateway error';

                Log::warning('Online Payment: Payment gateway error, falling back to offline', [
                    'booking_id' => $booking->id,
                    'error' => $errorMessage
                ]);

                throw new \RuntimeException('Online payment could not be initiated. Please try again.');
            }
        } catch (\Exception $e) {
            Log::error('Online Payment: Exception occurred; checkout will not change the payment method', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw new \RuntimeException('Online payment could not be initiated. Please try again.');
        }
    }

    /**
     * Process offline payment (pay on check-in)
     */
    protected function processOfflinePayment(Booking $booking, string $method)
    {

        // For offline payments (pay on check-in), booking is confirmed but payment pending
        $booking->update([
            'status' => config('booking.status.confirmed'),
            'payment_status' => 'pending',
        ]);


        return $this->completeBooking($booking, $method, false);
    }

    /** Notify the customer and configured internal inquiry recipients for mixed Hotel Transfer carts. */
    protected function notifyHotelTransferInquiries(array $inquiries): void
    {
        foreach ($inquiries as $inquiry) {
            if (! $inquiry instanceof Inquiry) {
                continue;
            }
            try {
                $this->smsAutomationService->queueWebsiteInquiryReceived($inquiry);
            } catch (\Throwable $exception) {
                Log::warning('Hotel Transfer inquiry SMS could not be queued.', [
                    'inquiry_id' => $inquiry->id,
                    'error' => $exception->getMessage(),
                ]);
            }
            $this->mailDispatchService->sendToCustomer(
                (string) $inquiry->email,
                new \App\Mail\InquiryConfirmationMail(
                    $inquiry,
                    'Hotel transfer quote request',
                    'We have received your inquiry-only transfer leg and will confirm its price with you. Any directly priced transfer legs continue through the existing checkout.'
                )
            );
        }
    }

    /**
     * Complete booking and send confirmation
     */
    protected function completeBooking(Booking $booking, string $paymentMethod, bool $paymentProcessed = false, array $paymentDetails = [])
    {
        try {
            // Update booking status based on payment status
            $status = $paymentProcessed
                ? config('booking.status.confirmed')
                : config('booking.status.pending_payment');

            $hasPendingHotelTransferInquiries = (int) data_get($booking->workflow_data, 'hotel_transfer.inquiry_count', 0) > 0;
            $booking->update([
                'payment_status' => $paymentProcessed
                    ? ($hasPendingHotelTransferInquiries ? 'partially_paid' : 'paid')
                    : 'pending',
                'status' => $status,
                'confirmed_at' => $paymentProcessed ? now() : null,
            ]);


            // Mark cart as checked out and record promo code usage
            $dbCart = $this->cartService->getOrCreateCart();

            // Record promo code usage if a promo code was applied
            $this->recordPromoCodeUsageFromCart($dbCart, $booking);

            $this->cartService->markAsCheckedOut($dbCart);

            // Reload booking with eager loaded relations for email
            $booking = $this->reloadBookingForEmail($booking);

            // Website bookings send automatically. The staff-only confirmation
            // checkbox is intentionally not used in this public checkout path.
            $this->smsAutomationService->queueBookingConfirmation($booking, true);

            // Send confirmation email to customer
            try {
                $this->sendBookingEmail($booking, new CheckoutConfirmationMail($booking));
            } catch (\Exception $e) {
                Log::error('Complete Booking: Failed to send confirmation email', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                // Don't fail the booking if email fails
            }

            DB::commit();

            Log::info('Checkout booking completed', [
                'booking_id' => $booking->id,
                'booking_number' => $booking->booking_number,
                'payment_method' => $paymentMethod,
                'payment_status' => $booking->payment_status,
                'status' => $booking->status,
            ]);

            // Prepare success message based on payment status and method
            if ($paymentProcessed) {
                $message = 'Your booking has been confirmed and payment received successfully!';
            } elseif ($paymentMethod === 'online') {
                $message = 'Your booking has been confirmed! Payment gateway is temporarily unavailable. You can pay on check-in or contact us to arrange payment.';
            } else {
                $message = 'Your booking has been received. Payment will be collected when you check-in to collect the vehicle.';
            }


            return redirect()->route('checkout.success', [
                'type' => 'payment',
                'reference' => $booking->booking_number,
                'method' => $paymentMethod,
                'status' => $booking->status,
                'initial_currency' => getBookingDisplayCurrency($booking),
            ])->with('success', $message);
        } catch (\Exception $e) {
            Log::error('Complete Booking: Process failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw new \Exception('Failed to complete booking: ' . $e->getMessage());
        }
    }

    /**
     * Success page
     */
    public function success(Request $request)
    {
        $type = $request->get('type'); // quotation, payment
        $reference = $request->get('reference');
        $method = $request->get('method');
        $status = $request->get('status');

        if (!$reference) {
            return redirect()->route('home')->with('error', 'Invalid booking reference.');
        }

        // Fetch booking for display with eager loaded relationships (include terms & customer user)
        $booking = Booking::with([
            'customer.user',
            'bookingAddons.addon',
            'bookingItems.vehicleGroup',
            'bookingItems.serviceType',
            'bookingItems.booking',
            'acceptedTerms.terms'
        ])->where('booking_number', $reference)->first();

        if (!$booking && $type === 'quotation') {
            $quotationInquiry = Inquiry::query()
                ->where('inquiry_number', $reference)
                ->whereIn('inquiry_type', ['tour_review', 'tour_quotation', 'quotation_request'])
                ->first();

            if ($quotationInquiry?->inquiry_type === 'quotation_request'
                && (string) $request->session()->get('quotation_success_inquiry_id') !== (string) $quotationInquiry->id) {
                $quotationInquiry = null;
            }

            if ($quotationInquiry) {
                return view('checkout.success', [
                    'type' => 'quotation',
                    'reference' => $reference,
                    'method' => $method,
                    'status' => $status ?: $quotationInquiry->status,
                    'booking' => null,
                    'quotationInquiry' => $quotationInquiry,
                    'tourInquiry' => in_array($quotationInquiry->inquiry_type, ['tour_review', 'tour_quotation'], true)
                        ? $quotationInquiry
                        : null,
                ]);
            }
        }

        if (!$booking) {
            return redirect()->route('home')->with('error', 'Booking not found.');
        }

        // The payment return carries a one-time currency seed so a lost session is
        // initialized from the booking. Do not reapply it on later page reloads:
        // the visitor may have explicitly switched currencies from the selector.
        $bookingCurrency = getBookingDisplayCurrency($booking);
        $initialCurrency = strtoupper((string) $request->query('initial_currency', ''));
        if ($initialCurrency === $bookingCurrency) {
            $this->currencyService->setSelectedCurrency($bookingCurrency);
        }

        return view('checkout.success', compact('type', 'reference', 'method', 'status', 'booking'));
    }

    /**
     * WebXPay callback handler (return from payment)
     */
    public function webxpayCallback(Request $request)
    {
        // The gateway may return to the shared callback URL for a staff link.
        // The dedicated handler still verifies the signed response before updating it.
        if (str_starts_with((string) $request->input('order_id'), 'PL')) {
            return app(StaffPaymentLinkController::class)->callback($request);
        }
        $initialTransactionLevel = DB::transactionLevel();
        try {
            // record callback received
            $this->paymentEventService->recordEvent('callback_received', [
                'payload' => $request->all(),
                'source' => 'webxpay',
                'message' => 'Callback received from WebXPay'
            ]);

            // Try to determine booking from session first
            $bookingId = session()->get('pending_booking_id');
            $booking = $bookingId ? Booking::find($bookingId) : null;

            // If booking not found in session, try to extract from custom_fields or verification
            if (!$booking) {
                // Attempt to extract from incoming custom_fields (base64 encoded)
                $customFieldsRaw = $request->input('custom_fields');
                if ($customFieldsRaw) {
                    try {
                        $decoded = base64_decode($customFieldsRaw);

                        $parts = explode('|', $decoded);
                        $possibleBookingId = $parts[0] ?? null;
                        $possibleBookingNumber = $parts[2] ?? null;

                        // record custom fields with extracted values
                        $this->paymentEventService->recordEvent('callback_custom_fields_decoded', [
                            'payload' => ['decoded' => $decoded],
                            'source' => 'webxpay',
                            'booking_id' => null, // Don't use possibleBookingId as it might not be UUID
                            'booking_number' => $possibleBookingNumber ?? null,
                        ]);

                        // Try booking_number FIRST since it's more reliable
                        // (booking_id might be non-UUID in old/test data)
                        if ($possibleBookingNumber) {
                            $booking = Booking::where('booking_number', $possibleBookingNumber)->first();
                        }

                        // Fallback to booking_id only if it looks like a UUID
                        if (!$booking && $possibleBookingId && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $possibleBookingId)) {
                            $booking = Booking::find($possibleBookingId);
                        }
                    } catch (\Exception $e) {
                        Log::warning('Failed to parse custom_fields from callback', ['error' => $e->getMessage()]);
                    }
                }
            }

            // If still not found, attempt full verification to get booking id (handles signed responses)
            $verificationResult = null;
            if (!$booking && $this->webxPayService->isEnabled()) {
                $callbackData = $request->all();
                $verificationResult = $this->webxPayService->verifyPayment($callbackData);

                // Try to find booking before recording event (prioritize booking_number)
                $verifiedBooking = null;
                if (!empty($verificationResult['booking_number'])) {
                    $verifiedBooking = Booking::where('booking_number', $verificationResult['booking_number'])->first();
                }
                // Only use booking_id if it looks like a valid UUID
                if (
                    !$verifiedBooking && !empty($verificationResult['booking_id']) &&
                    preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $verificationResult['booking_id'])
                ) {
                    $verifiedBooking = Booking::find($verificationResult['booking_id']);
                }

                // Store verification result to DB for audit (use actual booking UUID if found)
                $this->paymentEventService->recordEvent('verification_result', [
                    'payload' => $verificationResult,
                    'source' => 'webxpay',
                    'booking_id' => $verifiedBooking?->id ?? null, // Use actual UUID from found booking
                    'booking_number' => $verificationResult['booking_number'] ?? null,
                    'transaction_id' => $verificationResult['transaction_id'] ?? null,
                    'status' => $verificationResult['status'] ?? null,
                ]);

                if ($verifiedBooking) {
                    $booking = $verifiedBooking;
                }
            }

            if (!$booking) {
                Log::error('WebXPay callback: Booking not found after attempts', ['request' => $request->all(), 'verification' => $verificationResult ?? null]);
                // Record unmatched callback for operations to investigate
                $this->paymentEventService->recordEvent('unmatched_callback', [
                    'payload' => $request->all(),
                    'source' => 'webxpay',
                    'message' => 'Callback received but booking could not be resolved'
                ]);

                // Show a friendly callback page so we don't lose context in redirect to cart
                return view('checkout.callback-error', ['message' => 'Booking not found. If you have been charged, contact support with your transaction details.']);
            }

            // Real WebXPay verification (if not already performed)
            if ($verificationResult === null) {
                $callbackData = $request->all();
                $verificationResult = $this->webxPayService->verifyPayment($callbackData);

                // Store verification result for auditing
                $this->paymentEventService->recordEvent('verification_result', [
                    'payload' => $verificationResult,
                    'source' => 'webxpay',
                    'booking_id' => $verificationResult['booking_id'] ?? null,
                    'booking_number' => $verificationResult['booking_number'] ?? null,
                    'transaction_id' => $verificationResult['transaction_id'] ?? null,
                    'status' => $verificationResult['status'] ?? null,
                ]);
            }

            if (!$this->matchesBookingGatewayOrder($booking, $verificationResult)) {
                $this->paymentEventService->recordEvent('payment_callback_rejected', [
                    'booking_id' => $booking->id,
                    'booking_number' => $booking->booking_number,
                    'transaction_id' => $verificationResult['transaction_id'] ?? null,
                    'payload' => [
                        'reason' => 'gateway_order_mismatch',
                        'order_id' => $verificationResult['order_id'] ?? null,
                        'verification_status' => $verificationResult['status'] ?? null,
                        'verification_success' => $verificationResult['success'] ?? false,
                    ],
                    'source' => 'webxpay',
                    'status' => 'rejected',
                ]);
                Log::warning('WebXPay callback rejected: order does not match booking', [
                    'booking_id' => $booking->id,
                    'booking_number' => $booking->booking_number,
                    'order_id' => $verificationResult['order_id'] ?? null,
                ]);
                return view('checkout.callback-error', ['message' => 'We could not match this payment to your booking. If you have been charged, contact support with your transaction details.']);
            }

            // verifyPayment returns success only after the signed gateway response
            // has been validated. Do not reject an approved payment because a
            // gateway adapter labels its successful status with another string.
            if (!empty($verificationResult['success'])) {
                $this->paymentEventService->recordEvent('payment_success', ['booking_id' => $booking->id, 'booking_number' => $booking->booking_number, 'transaction_id' => $verificationResult['transaction_id'] ?? null, 'payload' => $verificationResult, 'source' => 'webxpay', 'status' => 'success']);

                $wasPaid = false;
                DB::beginTransaction();

                // Re-fetch with a pessimistic lock to guard against concurrent callback/notify
                $lockedBooking = Booking::where('id', $booking->id)->lockForUpdate()->first();

                if ($lockedBooking && ($lockedBooking->payment_status !== 'paid' || $this->isSecurityDepositPaymentAttempt($lockedBooking, $verificationResult))) {
                    $workflowData = is_array($lockedBooking->workflow_data) ? $lockedBooking->workflow_data : [];
                    $verifiedOrderId = (string) ($verificationResult['order_id'] ?? '');
                    $gatewayPayment = collect((array) data_get($workflowData, 'gateway_payment_attempts', []))
                        ->first(fn ($attempt) => (string) ($attempt['order_id'] ?? '') === $verifiedOrderId);
                    if (!$gatewayPayment) {
                        $currentAttempt = (array) data_get($workflowData, 'gateway_payment', []);
                        $gatewayPayment = (string) ($currentAttempt['order_id'] ?? '') === $verifiedOrderId
                            ? $currentAttempt
                            : [];
                    }
                    $gatewayPayment = (array) $gatewayPayment;
                    $bookingAmount = (float) ($gatewayPayment['booking_amount'] ?? 0);
                    $gatewayOrderId = (string) ($verificationResult['order_id'] ?? $gatewayPayment['order_id'] ?? '');
                    $transactionId = (string) ($verificationResult['transaction_id'] ?? '');

                    if ($bookingAmount <= 0 || $gatewayOrderId !== $verifiedOrderId) {
                        DB::rollBack();
                        Log::critical('Verified WebXPay callback has no matching payment amount snapshot', [
                            'booking_id' => $lockedBooking->id,
                            'order_id' => $verifiedOrderId,
                            'transaction_id' => $transactionId,
                        ]);
                        $this->paymentEventService->recordEvent('payment_callback_rejected', [
                            'booking_id' => $lockedBooking->id,
                            'booking_number' => $lockedBooking->booking_number,
                            'transaction_id' => $transactionId,
                            'payload' => ['reason' => 'verified_order_amount_snapshot_missing', 'order_id' => $verifiedOrderId],
                            'source' => 'webxpay',
                            'status' => 'reconciliation_required',
                        ]);
                        return view('checkout.callback-error', ['message' => 'Your payment was approved, but we could not match it to the amount requested. Please contact support with your transaction details so we can confirm your booking.']);
                    }

                    $this->recordVerifiedWebXPayReceipt($lockedBooking, $verificationResult);
                    $this->markHotelTransferBookingPartiallyPaid($lockedBooking);

                    $lockedBooking->update([
                        'status' => config('booking.status.confirmed'),
                        'payment_gateway_transaction_id' => $verificationResult['transaction_id'] ?? null,
                        ...(($this->isSecurityDepositPaymentAttempt($lockedBooking, $verificationResult)) ? [] : ['paid_at' => $verificationResult['paid_at'] ?? now()]),
                        'confirmed_at' => now(),
                    ]);
                    $booking = $lockedBooking;


                    // Mark cart as checked out and record promo code usage
                    $dbCart = $this->cartService->getOrCreateCart();
                    $this->recordPromoCodeUsageFromCart($dbCart, $booking);
                    $this->cartService->markAsCheckedOut($dbCart);

                    $wasPaid = false; // just set to paid — send the email
                } else {
                    // Already paid by concurrent webhook — still commit (nothing to roll back)
                    $wasPaid = true;
                }

                // Send confirmation email
                try {
                    if (!$wasPaid) {
                        // Reload booking with eager loaded relations for email
                        $bookingForEmail = $this->reloadBookingForEmail($booking);
                        $this->sendBookingEmail($bookingForEmail, new CheckoutConfirmationMail($bookingForEmail));
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to send confirmation email', [
                        'booking_id' => $booking->id,
                        'error' => $e->getMessage()
                    ]);
                }

                DB::commit();

                \App\Services\PendingPaymentManager::invalidateLinksForBooking(
                    (string) $booking->id,
                    $this->isSecurityDepositPaymentAttempt($booking, $verificationResult) ? 'security_deposit' : null
                );

                // Clear session
                session()->forget('pending_booking_id');

                return redirect()->route('checkout.success', [
                    'type' => 'payment',
                    'reference' => $booking->booking_number,
                    'method' => 'online',
                    'status' => 'confirmed',
                    'initial_currency' => getBookingDisplayCurrency($booking),
                ])->with('success', 'Payment successful! Your booking is confirmed.');
            } else {
                $verifiedDecline = (string) ($verificationResult['status_code'] ?? '') === '15';
                Log::warning($verifiedDecline ? 'WebXPay: verified payment decline' : 'WebXPay: payment result could not be verified', [
                    'verification' => $verificationResult,
                    'booking_id' => $booking->id,
                ]);
                $this->paymentEventService->recordEvent(
                    $verifiedDecline ? 'payment_failed' : 'payment_callback_rejected',
                    ['booking_id' => $booking->id, 'booking_number' => $booking->booking_number, 'payload' => $verificationResult,
                        'source' => 'webxpay', 'status' => $verifiedDecline ? 'declined' : 'reconciliation_required']
                );
                $retryAllowed = DB::transaction(function () use ($booking, $verificationResult, $verifiedDecline): bool {
                    $lockedBooking = Booking::where('id', $booking->id)->lockForUpdate()->first();
                    if (!$lockedBooking || $lockedBooking->payment_status === 'paid') return false;

                    $workflowData = is_array($lockedBooking->workflow_data) ? $lockedBooking->workflow_data : [];
                    $orderId = (string) ($verificationResult['order_id'] ?? '');
                    $attempts = array_values((array) ($workflowData['gateway_payment_attempts'] ?? []));
                    $matchedAttempt = false;
                    foreach ($attempts as &$attempt) {
                        if ((string) ($attempt['order_id'] ?? '') !== $orderId || !$verifiedDecline) continue;
                        $attempt['status_code'] = '15';
                        $attempt['status'] = 'declined';
                        $matchedAttempt = true;
                    }
                    unset($attempt);

                    $currentAttempt = (array) ($workflowData['gateway_payment'] ?? []);
                    if ($verifiedDecline && (string) ($currentAttempt['order_id'] ?? '') === $orderId) {
                        $workflowData['gateway_payment'] = array_merge($currentAttempt, ['status_code' => '15', 'status' => 'declined']);
                        $matchedAttempt = true;
                    }

                    if ($attempts !== []) $workflowData['gateway_payment_attempts'] = $attempts;
                    $allAttemptsDeclined = $verifiedDecline && $matchedAttempt && $attempts !== []
                        && collect($attempts)->every(fn ($attempt) => (string) ($attempt['status_code'] ?? '') === '15');
                    $lockedBooking->workflow_data = $workflowData;
                    $lockedBooking->status = $allAttemptsDeclined
                        ? config('booking.status.draft', 'draft')
                        : config('booking.status.payment_processing');
                    $lockedBooking->payment_status = $allAttemptsDeclined ? 'failed' : 'pending';
                    $lockedBooking->save();
                    return $allAttemptsDeclined;
                });

                if ($this->isTourBooking($booking) || $this->hasActivePaymentResumeLink($booking)) {
                    if ($retryAllowed) {
                        return $this->redirectTourPaymentResume($booking, 'The payment was declined. You can retry securely below.');
                    }

                    return redirect()->route('checkout')->with('error', 'We couldn’t confirm your payment. Your booking is on hold while we verify it.');
                }

                return redirect()->route('checkout')->with('error', $verifiedDecline
                    ? 'The payment was declined. Please try again or choose another payment method.'
                    : 'We couldn’t confirm your payment. Your booking is on hold while we verify it.');
            }
        } catch (\Exception $e) {
            while (DB::transactionLevel() > $initialTransactionLevel) {
                DB::rollBack();
            }
            Log::error('WebXPay callback error', [
                'error' => $e->getMessage(),
                'request' => $request->all()
            ]);

            return redirect()->route('checkout')->with('error', 'We couldn’t complete your payment. Please contact us for help.');
        }
    }

    /**
     * WebXPay notification handler (server-to-server webhook).
     * Uses a pessimistic lock to ensure only one concurrent delivery marks the booking paid.
     */
    public function webxpayNotify(Request $request)
    {
        Log::info('WebXPay booking notification received', [
            'order_id' => $request->input('order_id'),
            'has_payment' => $request->filled('payment'),
            'has_signature' => $request->filled('signature'),
        ]);
        if (str_starts_with((string) $request->input('order_id'), 'PL')) {
            return app(StaffPaymentLinkController::class)->notify($request);
        }
        try {
            $callbackData = $request->all();


            $verificationResult = $this->webxPayService->verifyPayment($callbackData);

            if (($verificationResult['verified'] ?? false) && ($verificationResult['success'] ?? false)) {
                $orderId = $verificationResult['order_id'];

                // Extract booking number from the signed order ID (format: BK12345678-timestamp)
                $bookingNumber = explode('-', $orderId)[0] ?? null;

                if ($bookingNumber && in_array($verificationResult['status'] ?? null, ['completed', 'success'], true)) {
                    $matchedBooking = Booking::where('booking_number', $bookingNumber)->first();
                    if (!$matchedBooking || !$this->matchesBookingGatewayOrder($matchedBooking, $verificationResult)
                        || (!empty($verificationResult['booking_number']) && $verificationResult['booking_number'] !== $matchedBooking->booking_number)) {
                        Log::warning('WebXPay notify rejected: order does not match booking', [
                            'booking_number' => $bookingNumber,
                            'order_id' => $orderId,
                        ]);
                        return response('Payment order mismatch', 422);
                    }
                    $emailBooking = null;
                    DB::transaction(function () use ($bookingNumber, $verificationResult, $matchedBooking, &$emailBooking) {
                        // Lock the row — prevents duplicate delivery race conditions
                        $booking = Booking::where('booking_number', $bookingNumber)
                            ->lockForUpdate()
                            ->first();

                        if (!$booking) return;
                        // Idempotency: if already paid, nothing to do
                        if ($booking->payment_status === 'paid' && !$this->isSecurityDepositPaymentAttempt($booking, $verificationResult)) return;

                        $this->recordVerifiedWebXPayReceipt($booking, $verificationResult);
                        $this->markHotelTransferBookingPartiallyPaid($booking);

                        $booking->update([
                            'status'                           => config('booking.status.confirmed'),
                            'payment_gateway_transaction_id'   => $verificationResult['transaction_id'],
                            ...($this->isSecurityDepositPaymentAttempt($booking, $verificationResult) ? [] : ['paid_at' => $verificationResult['paid_at'] ?? now()]),
                            'confirmed_at'                     => now(),
                        ]);
                        $emailBooking = $booking;
                    });

                    $paidBookingId = Booking::where('booking_number', $bookingNumber)->value('id');
                    if ($paidBookingId) {
                        \App\Services\PendingPaymentManager::invalidateLinksForBooking(
                            (string) $paidBookingId,
                            $this->isSecurityDepositPaymentAttempt($matchedBooking, $verificationResult) ? 'security_deposit' : null
                        );
                    }

                    if ($emailBooking) {
                        try {
                            $bookingForEmail = $this->reloadBookingForEmail($emailBooking);
                            $this->sendBookingEmail($bookingForEmail, new CheckoutConfirmationMail($bookingForEmail));
                        } catch (\Exception $e) {
                            Log::error('WebXPay notify: failed to send confirmation email', [
                                'booking_id' => $emailBooking->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    Log::info('WebXPay booking notification processed successfully', ['order_id' => $orderId, 'booking_number' => $bookingNumber, 'transaction_id' => $verificationResult['transaction_id'] ?? null]);
                    return response()->json(['status' => 'success']);
                }
            }

            Log::warning('WebXPay booking notification was verified as unsuccessful or could not be matched', [
                'order_id' => $verificationResult['order_id'] ?? $request->input('order_id'),
                'verified' => $verificationResult['verified'] ?? false,
                'payment_success' => $verificationResult['success'] ?? false,
                'status_code' => $verificationResult['status_code'] ?? null,
            ]);
            return response()->json(['status' => 'error', 'message' => 'Verification failed'], 400);
        } catch (\Exception $e) {
            Log::error('WebXPay notification error', [
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'order_id' => $request->input('order_id'),
            ]);

            return response()->json(['status' => 'error', 'message' => 'Processing error'], 500);
        }
    }

    /**
     * WebXPay redirect page - displays form that auto-submits to WebXPay (RSA Method)
     */
    public function webxpayRedirect(Request $request)
    {
        // Get payment data from session
        $paymentData = session()->get('webxpay_payment_data');

        if (!$paymentData) {
            Log::error('WebXPay redirect attempted without payment data in session');
            return redirect()->route('checkout')
                ->with('error', 'This payment link has expired. Please try again.');
        }

        // Pass RSA encrypted data to view for form submission
        return view('checkout.webxpay-redirect', [
            'payment_url' => $paymentData['payment_url'],
            'order_id' => $paymentData['order_id'],
            'encrypted_payment' => $paymentData['encrypted_payment'],
            'secret_key' => $paymentData['secret_key'],
            'custom_fields' => $paymentData['custom_fields'],
            'enc_method' => $paymentData['enc_method'],
            'customer_data' => $paymentData['customer_data'],
            'return_url' => $paymentData['return_url'] ?? null,
            'cancel_url' => $paymentData['cancel_url'] ?? null,
            'notify_url' => $paymentData['notify_url'] ?? null,
        ]);
    }

    /**
     * WebXPay cancel handler
     */
    public function webxpayCancel(Request $request)
    {
        $bookingId = session()->get('pending_booking_id');

        if ($bookingId) {
            $booking = Booking::find($bookingId);
            if ($booking) {
                if ($booking->payment_status === 'paid') {
                    return redirect()->route('checkout.success', [
                        'type' => 'payment',
                        'reference' => $booking->booking_number,
                        'method' => 'online',
                        'status' => 'confirmed',
                        'initial_currency' => getBookingDisplayCurrency($booking),
                    ])->with('success', 'Payment successful! Your booking is confirmed.');
                }

                $booking->update([
                    'status' => config('booking.status.draft'),
                    'payment_status' => 'cancelled',
                ]);
                if ($this->isTourBooking($booking) || $this->hasActivePaymentResumeLink($booking)) {
                    $message = $this->isTourBooking($booking)
                        ? 'Payment was cancelled. Your Tour is saved; retry payment below when you are ready.'
                        : 'Payment was cancelled. Retry payment below when you are ready.';
                    return $this->redirectTourPaymentResume($booking, $message);
                }
            }
        }

        return redirect()->route('checkout')
            ->with('error', 'Payment was cancelled. Please try again or choose a different payment method.');
    }

    private function hasActivePaymentResumeLink(Booking $booking): bool
    {
        $token = (string) session('payment_link_token', '');
        if ($token === '') {
            return false;
        }

        return PendingPaymentLink::query()
            ->where('token', $token)
            ->where('booking_id', $booking->id)
            ->whereNull('invalidated_at')
            ->where('expires_at', '>', now())
            ->exists();
    }

    private function isTourBooking(Booking $booking): bool
    {
        return $booking->bookingItems()->get()->contains(
            fn (BookingItem $item) => !empty(data_get($item->metadata, 'tour_itinerary_id'))
        );
    }

    private function redirectTourPaymentResume(Booking $booking, string $message)
    {
        $token = (string) session('payment_link_token', '');
        $link = $token !== ''
            ? \App\Models\Website\PendingPaymentLink::query()
                ->where('token', $token)
                ->where('booking_id', $booking->id)
                ->whereNull('invalidated_at')
                ->where('expires_at', '>', now())
                ->first()
            : null;
        $link ??= \App\Services\PendingPaymentManager::createPaymentRetryLink($booking);

        return redirect()->route('checkout.payment-resume', ['token' => $link->token])->with('error', $message);
    }

    /**
     * Resolve the customer email address for booking notifications.
     */
    protected function getBookingCustomerEmail(Booking $booking): ?string
    {
        $contact = $booking->workflow_data['checkout_contact'] ?? null;
        if (is_array($contact)) {
            return filled($contact['email'] ?? null) ? (string) $contact['email'] : null;
        }

        return $booking->customer?->user?->email;
    }

    /**
     * Send a booking-related email to the customer with required CC/BCC rules.
     */
    protected function sendBookingEmail(Booking $booking, \Illuminate\Mail\Mailable $mailable): void
    {
        $email = $this->getBookingCustomerEmail($booking);
        if (!$email) {
            Log::warning('Skipping booking email send; missing recipient.', [
                'booking_id' => $booking->id,
                'mailable' => $mailable::class,
            ]);
            return;
        }

        $this->mailDispatchService->sendToCustomer($email, $mailable);
    }

    /**
     * Notify customer and internal addresses when payment is initiated.
     */
    protected function sendPaymentInitiatedEmail(Booking $booking, float $amount): void
    {
        try {
            // Reload booking with eager loaded relations for email
            $booking = $this->reloadBookingForEmail($booking);
            $this->sendBookingEmail($booking, new PaymentInitiatedMail($booking, $amount));
        } catch (\Exception $e) {
            Log::error('Payment Initiated Email: Failed to send', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Record promo code usage from cart when booking is completed.
     * 
     * Creates a PromoCodeUsage record and increments the usage count
     * if a promo code was applied to the cart.
     *
     * @param \App\Models\Cart $cart The cart with potential promo code
     * @param Booking $booking The completed booking
     * @return void
     */
    protected function recordPromoCodeUsageFromCart(\App\Models\Cart $cart, Booking $booking): void
    {
        // Check if a promo code was applied to the cart
        if (empty($cart->coupon_code)) {
            return;
        }

        try {
            // Get the promo code
            $promoCode = $this->promoCodeService->getByCode($cart->coupon_code);

            if (!$promoCode) {
                Log::warning('Promo code not found when recording usage', [
                    'coupon_code' => $cart->coupon_code,
                    'booking_id' => $booking->id,
                ]);
                return;
            }

            // Get order amount from cart totals (subtotal before discount)
            $totals = $cart->totals ?? [];
            $orderAmount = (float) ($totals['subtotal'] ?? 0);
            $discountAmount = (float) ($cart->coupon_discount ?? 0);

            // Get customer ID from booking
            $customerId = $booking->customer_id;

            // Record the usage
            $this->promoCodeService->recordUsage(
                $promoCode,
                $customerId,
                $booking->id,
                $discountAmount,
                $orderAmount
            );

        } catch (\Exception $e) {
            // Log error but don't fail the booking
            Log::error('Failed to record promo code usage', [
                'coupon_code' => $cart->coupon_code,
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Resolve payment-related settings with defaults.
     */
    protected function resolvePaymentSettings(): array
    {
        $settings = $this->websiteSettingsService->getPaymentSettings();

        return [
            'webxpay_enabled' => $this->normalizeBoolean(
                $settings['webxpay_enabled'] ?? null,
                (bool) config('booking.webxpay.enabled', false)
            ),
            'payment_online_enabled' => $this->normalizeBoolean(
                $settings['payment_online_enabled'] ?? null,
                (bool) config('booking.payment_methods.online.enabled', true)
            ),
            'payment_offline_enabled' => $this->normalizeBoolean(
                $settings['payment_offline_enabled'] ?? null,
                (bool) config('booking.payment_methods.offline.enabled', true)
            ),
            'advance_payment_enabled' => $this->normalizeBoolean(
                $settings['advance_payment_enabled'] ?? null,
                (bool) config('booking.advance_payment.enabled', true)
            ),
            'advance_payment_percentage' => $this->normalizeDisplayPercentage(
                $settings['advance_payment_percentage'] ?? config('booking.advance_payment.percentage', 50),
                50
            ),
            'advance_payment_min_amount' => $this->normalizeAmount(
                $settings['advance_payment_min_amount'] ?? config('booking.advance_payment.min_amount', 0),
                0
            ),
        ];
    }

    /**
     * Return payment methods filtered by current settings.
     */
    protected function getAvailablePaymentMethods(bool $webxpayEnabled, bool $onlineEnabled, bool $offlineEnabled)
    {
        $methodOverrides = [
            'online' => $onlineEnabled,
            'offline' => $offlineEnabled,
        ];

        return collect(config('booking.payment_methods', []))
            ->filter(function ($method, $key) use ($webxpayEnabled, $methodOverrides) {
                $enabled = $methodOverrides[$key] ?? (bool) ($method['enabled'] ?? false);

                if ($key === 'online') {
                    return $enabled && $webxpayEnabled;
                }

                return $enabled;
            });
    }

    /**
     * Normalize a boolean value coming from settings.
     */
    protected function normalizeBoolean($value, bool $default = false): bool
    {
        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return $default;
        }

        return in_array($normalized, ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    /**
     * Normalize percentage values to 0-100 for display and calculations.
     */
    protected function normalizeDisplayPercentage($value, float $default = 0): float
    {
        if ($value === null || $value === '') {
            return $default;
        }

        $normalized = is_string($value) ? str_replace('%', '', $value) : $value;
        $amount = (float) $normalized;
        if ($amount > 0 && $amount <= 1) {
            $amount *= 100;
        }

        if ($amount < 0) {
            $amount = 0;
        }
        if ($amount > 100) {
            $amount = 100;
        }

        return $amount;
    }

    protected function normalizeAmount($value, float $default = 0): float
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return (float) $value;
    }

    protected function resolveBookingBaseCurrency(array $bookingSettings): string
    {
        $currency = $bookingSettings['booking_base_currency'] ?? null;
        $currency = strtoupper(trim((string) $currency));
        if ($currency !== '' && $this->currencyService->isValidCurrency($currency)) {
            return $currency;
        }

        return $this->currencyService->getBookingBaseCurrency();
    }

    /**
     * Resume payment for a pending booking from email link
     * Uses PendingPaymentManager to retrieve full booking context
     * Allows customers to complete payment for bookings with pending payment status
     * 
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function resumePayment(Request $request)
    {
        try {
            // Prefer route parameter token for path-based links (e.g., /payment-resume/{token})
            $token = $request->route('token') ?? $request->get('token');


            if (!$token) {
                Log::warning('CheckoutController: resumePayment called without token', [
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                    'ip' => $request->ip(),
                ]);

                return redirect()->route('home')->with('error', 'Invalid payment link.');
            }

            // Retrieve payment link with full booking context using PendingPaymentManager
            $paymentLinkData = \App\Services\PendingPaymentManager::retrievePaymentLink($token);
            if (!$paymentLinkData) {
                Log::warning('CheckoutController: retrievePaymentLink returned null', [
                    'token' => $token,
                    'url' => $request->fullUrl(),
                ]);

                return redirect()->route('home')->with('error', 'Payment link expired or invalid.');
            }

            $booking = $paymentLinkData['booking'];
            if (!$booking) {
                return redirect()->route('home')->with('error', 'Booking not found.');
            }
            $booking->loadMissing(['bookingItems.serviceType', 'bookingItems.vehicleGroup']);
            if ($booking->payment_status === 'paid' && ($paymentLinkData['payment_purpose'] ?? 'booking_payment') !== 'security_deposit') {
                return redirect()->route('checkout.success', [
                    'type' => 'payment',
                    'reference' => $booking->booking_number,
                    'method' => 'online',
                    'status' => 'confirmed',
                    'initial_currency' => getBookingDisplayCurrency($booking),
                ])->with('success', 'Payment successful! Your booking is confirmed.');
            }

            // Extract necessary data
            $context = $paymentLinkData['context'];
            $amountDue = $paymentLinkData['amount_due'];

            // Log the payment resume attempt
            logger('Payment resume accessed', [
                'token' => $token,
                'booking_id' => $booking->id,
                'customer_email' => $context['customer']['email'] ?? 'unknown',
                'amount_due' => $amountDue,
                'user_agent' => $request->userAgent(),
                'ip_address' => $request->ip(),
            ]);

            // Show dedicated payment resume page with all booking details
            return view('checkout.payment-resume', [
                'paymentData' => $paymentLinkData,
                'booking' => $booking,
                'context' => $context,
                'amountDue' => $amountDue,
                'token' => $token,
            ]);

        } catch (\Exception $e) {
            Log::error('Error resuming payment from email link', [
                'error' => $e->getMessage(),
                'token' => $request->get('token'),
                'exception' => $e
            ]);

            return redirect()->route('home')->with('error', 'Unable to load payment details. Please contact support for assistance.');
        }
    }

    /** Save a customer's vehicle selection as a revision while retaining the original quote snapshot. */
    public function updatePaymentResumeVehicles(Request $request, string $token)
    {
        $link = \App\Models\Website\PendingPaymentLink::where('token', $token)
            ->where('expires_at', '>', now())->whereNull('invalidated_at')->first();
        if (!$link) {
            return redirect()->route('home')->with('error', 'This payment link has expired or is invalid.');
        }
        $linkedBooking = $link->booking;
        if (!$linkedBooking || $linkedBooking->payment_status === 'paid'
            || $linkedBooking->status === config('booking.status.payment_processing')) {
            return back()->with('error', 'This booking can no longer be changed through this payment link.');
        }
        if ($linkedBooking->bookingItems()->get()->contains(
            fn ($item) => !empty(data_get($item->metadata, 'tour_itinerary_id'))
        )) {
            return back()->with('error', 'A Tour itinerary cannot be changed from payment recovery. Contact our booking team if your plans need updating.');
        }

        $context = $link->decodedBookingContext();
        $items = $context['booking_items'] ?? [];
        $validIds = collect($items)->pluck('id')->filter()->map(fn ($id) => (string) $id)->all();
        $selected = collect($request->input('item_ids', []))->map(fn ($id) => (string) $id)->unique()->values()->all();
        if (!$selected || array_diff($selected, $validIds)) {
            return back()->with('error', 'Keep at least one quoted vehicle in your booking.');
        }

        // BookingFlowService stores each vehicle's final calculated price in total_price.
        // Summing those saved prices avoids accepting or inventing client-side prices.
        $allLineTotal = collect($items)->sum(fn ($item) => (float) ($item['total_price'] ?? 0));
        $selectedLineTotal = collect($items)->filter(fn ($item) => in_array((string) ($item['id'] ?? ''), $selected, true))
            ->sum(fn ($item) => (float) ($item['total_price'] ?? 0));
        if ($allLineTotal <= 0 || $selectedLineTotal <= 0) {
            return back()->with('error', 'We could not recalculate this quotation. Please contact our team.');
        }

        $history = $link->revision_history ?? [];
        $history[] = [
            'updated_at' => now()->toIso8601String(),
            'item_ids' => $selected,
            'total' => round($selectedLineTotal, 2),
            'amount_due' => max(0, round($selectedLineTotal - (float) ($context['pricing']['amount_paid'] ?? 0), 2)),
            'booking_totals_before_edit' => [
                'base_amount' => (float) ($linkedBooking->base_amount ?? 0),
                'addons_cost' => (float) ($linkedBooking->addons_cost ?? 0),
                'discount_amount' => (float) ($linkedBooking->discount_amount ?? 0),
                'tax_amount' => (float) ($linkedBooking->tax_amount ?? 0),
                'total_estimated' => (float) ($linkedBooking->total_estimated ?? 0),
                'amount_to_pay' => (float) ($linkedBooking->amount_to_pay ?? 0),
                'pricing_snapshot' => $linkedBooking->pricing_snapshot ?? [],
            ],
        ];
        $isOriginalSelection = count($selected) === count($validIds);
        $link->revision_item_ids = $selected;
        $link->revision_total = $isOriginalSelection
            ? (float) ($context['pricing']['total_estimated'] ?? $selectedLineTotal)
            : round($selectedLineTotal, 2);
        $link->revision_amount_due = $isOriginalSelection
            ? (float) $link->amount_due
            : max(0, round((float) $link->revision_total - (float) ($context['pricing']['amount_paid'] ?? 0), 2));
        $link->revision_history = $history;
        $link->save();
        return redirect()->route('checkout.payment-resume', ['token' => $token])->with('success', $isOriginalSelection
            ? 'Your original vehicle selection is restored.'
            : 'Your revised vehicle selection has been saved.');
    }

    /**
     * Process payment from the dedicated payment resume page
     */
    public function processPaymentResume(Request $request)
    {
        try {
            $token = $request->input('payment_token');
            $bookingId = $request->input('booking_id');
            $paymentMethod = $request->input('payment_method', 'webxpay');

            // Validate the payment link
            $paymentLinkData = \App\Services\PendingPaymentManager::retrievePaymentLink($token);
            if (!$paymentLinkData) {
                return back()->with('error', 'This payment link has expired. Please try again.');
            }

            $booking = $paymentLinkData['booking'];
            // Validate booking ID matches
            if ($booking->id !== $bookingId) {
                return back()->with('error', 'Invalid payment request.');
            }
            if ($booking->payment_status === 'paid' && ($paymentLinkData['payment_purpose'] ?? 'booking_payment') !== 'security_deposit') {
                return redirect()->route('checkout.success', [
                    'type' => 'payment',
                    'reference' => $booking->booking_number,
                    'method' => 'online',
                    'status' => 'confirmed',
                    'initial_currency' => getBookingDisplayCurrency($booking),
                ])->with('success', 'Payment successful! Your booking is confirmed.');
            }
            $amount = (float) $paymentLinkData['amount_due'];
            if ($amount <= 0) {
                return back()->with('success', 'No payment is due for this booking.');
            }
            if ($booking->status === config('booking.status.payment_processing')) {
                return back()->with('error', 'A payment for this booking is already being processed. Please wait for confirmation before trying again.');
            }
            $isTour = $this->isTourBooking($booking);
            if ($isTour && $paymentMethod !== 'webxpay') {
                return back()->with('error', 'This Tour payment method is not available. Please use the secure payment button.');
            }

            // Apply the saved selection only when the customer commits to payment.
            $link = \App\Models\Website\PendingPaymentLink::where('token', $token)->firstOrFail();
            if ($link->revision_item_ids) {
                $allIds = collect($paymentLinkData['context']['booking_items'] ?? [])->pluck('id')->filter()->all();
                $keepIds = array_values(array_intersect($allIds, $link->revision_item_ids));
                if (!$keepIds) {
                    return back()->with('error', 'Keep at least one vehicle before continuing to payment.');
                }
                \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $keepIds, $allIds, $amount, $link, $paymentLinkData) {
                    $booking->bookingItems()->withTrashed()->whereIn('id', $keepIds)->get()
                        ->each(fn ($item) => $item->restore());
                    $booking->bookingItems()->whereNotIn('id', $keepIds)->get()
                        ->each(fn ($item) => $item->delete());
                    $isOriginalSelection = count($keepIds) === count($allIds);
                    if ($isOriginalSelection) {
                        $pricing = $paymentLinkData['context']['pricing'] ?? [];
                        $originalTotals = data_get($link->revision_history, '0.booking_totals_before_edit', []);
                        $booking->update([
                            'base_amount' => (float) ($originalTotals['base_amount'] ?? $pricing['base_amount'] ?? $booking->base_amount),
                            'addons_cost' => (float) ($originalTotals['addons_cost'] ?? $pricing['addon_charges'] ?? $booking->addons_cost),
                            'discount_amount' => (float) ($originalTotals['discount_amount'] ?? $pricing['discount_amount'] ?? $booking->discount_amount),
                            'tax_amount' => (float) ($originalTotals['tax_amount'] ?? $pricing['tax_amount'] ?? $booking->tax_amount),
                            'total_estimated' => (float) ($originalTotals['total_estimated'] ?? $pricing['total_estimated'] ?? $link->revision_total),
                            'amount_to_pay' => $amount,
                            'pricing_snapshot' => $originalTotals['pricing_snapshot'] ?? $paymentLinkData['context']['pricing_snapshot'] ?? $booking->pricing_snapshot,
                        ]);
                        return;
                    }
                    $items = $booking->bookingItems()->whereIn('id', $keepIds)->get();
                    $pricingBreakdowns = $items->map(fn ($item) => is_array($item->pricing_breakdown) ? $item->pricing_breakdown : []);
                    $total = round((float) $items->sum('total_price'), 2);
                    if (abs($total - (float) ($link->revision_total ?? 0)) > 0.02) {
                        throw new \RuntimeException('Saved vehicle prices no longer match this quotation revision.');
                    }
                    $booking->update([
                        'base_amount' => round((float) $items->sum('unit_price'), 2),
                        'addons_cost' => round((float) $pricingBreakdowns->sum(fn ($p) => (float) data_get($p, 'addons_pricing.addons_total', 0)), 2),
                        'discount_amount' => round((float) $pricingBreakdowns->sum(fn ($p) => (float) data_get($p, 'discount_summary.total_discount_amount', 0)), 2),
                        'tax_amount' => round((float) $pricingBreakdowns->sum(fn ($p) => (float) (data_get($p, 'tax_amount') ?? data_get($p, 'taxes.total') ?? 0)), 2),
                        'total_estimated' => $total,
                        'amount_to_pay' => $amount,
                        'pricing_snapshot' => [
                            'items_count' => $items->count(),
                            'total_base' => round((float) $items->sum('unit_price'), 2),
                            'total_addons' => round((float) $pricingBreakdowns->sum(fn ($p) => (float) data_get($p, 'addons_pricing.addons_total', 0)), 2),
                            'total_discount' => round((float) $pricingBreakdowns->sum(fn ($p) => (float) data_get($p, 'discount_summary.total_discount_amount', 0)), 2),
                            'total' => $total,
                            'revision_source' => 'payment_resume',
                            'original_quote_total' => (float) data_get($paymentLinkData['context'] ?? [], 'pricing.total_estimated', $link->amount_due),
                            'removed_item_ids' => array_values(array_diff($allIds, $keepIds)),
                            'revision_history' => $link->revision_history ?? [],
                        ],
                    ]);
                });
            }

            if ($paymentMethod === 'webxpay' && $isTour) {
                if (!$this->webxPayService->isEnabled()) {
                    return back()->with('error', 'Online payments are not available.');
                }

                $claimed = DB::transaction(function () use ($booking): bool {
                    $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();
                    if (!$lockedBooking || $lockedBooking->payment_status === 'paid'
                        || $lockedBooking->status === config('booking.status.payment_processing')) {
                        return false;
                    }

                    $lockedBooking->status = config('booking.status.payment_processing');
                    $lockedBooking->save();

                    return true;
                }, 3);

                if (!$claimed) {
                    return back()->with('error', 'A payment for this booking is already being processed. Please wait for confirmation before trying again.');
                }
            }

            // Store necessary data in session for payment processing
            session([
                'resume_booking_id' => $booking->id,
                'resume_payment_amount' => $amount,
                'resume_payment_purpose' => $paymentLinkData['payment_purpose'] ?? 'booking_payment',
                'resume_booking_context' => $paymentLinkData['context'],
                'payment_link_token' => $token,
            ]);

            // Redirect to appropriate payment method
            if ($paymentMethod === 'webxpay') {
                return $this->processWebXPayPayment($booking, $amount);
            }

            // Default to regular checkout flow if other payment methods
            return redirect()->route('checkout.process');

        } catch (\Exception $e) {
            Log::error('Error processing payment resume', [
                'error' => $e->getMessage(),
                'token' => $request->input('payment_token'),
                'booking_id' => $request->input('booking_id'),
                'exception' => $e
            ]);

            return back()->with('error', 'An error occurred processing your payment. Please try again.');
        }
    }

    /**
     * Process WebXPay payment for resume flow
     */
    private function processWebXPayPayment($booking, $amount)
    {
        try {
            if (!$this->webxPayService->isEnabled()) {
                Log::warning('WebXPay is not enabled; cannot process resume payment', ['booking_id' => $booking->id]);
                return back()->with('error', 'Online payments are not available.');
            }

            $paymentType = $booking->payment_type === 'advance' ? 'advance' : 'full';
            $result = $this->webxPayService->createPayment($booking, $amount, $paymentType);

            if (!($result['success'] ?? false)) {
                Log::error('WebXPay resume payment creation failed', ['booking_id' => $booking->id, 'error' => $result['message'] ?? 'Unknown']);
                if ($this->isTourBooking($booking)) {
                    DB::transaction(function () use ($booking): void {
                        $processingBooking = Booking::query()->whereKey($booking->id)
                            ->where('status', config('booking.status.payment_processing'))
                            ->lockForUpdate()->first();
                        $processingBooking?->forceFill([
                            'status' => config('booking.status.draft', 'draft'),
                            'payment_status' => 'failed',
                        ])->save();
                    });
                }
                return back()->with('error', 'Unable to initiate payment. Please try again.');
            }

            $this->storeGatewayPaymentSnapshot($booking, $result);

            // Update booking to payment_processing
            $booking->update(['status' => config('booking.status.payment_processing'), 'payment_gateway_order_id' => $result['order_id'] ?? null]);

            // Store booking ID and RSA encrypted payment data in session (same as regular flow)
            session()->put('pending_booking_id', $booking->id);
            session()->put('webxpay_payment_data', [
                'payment_url' => $result['payment_url'],
                'order_id' => $result['order_id'],
                'encrypted_payment' => $result['encrypted_payment'],
                'secret_key' => $result['secret_key'],
                'custom_fields' => $result['custom_fields'],
                'enc_method' => $result['enc_method'],
                'customer_data' => $result['customer_data'],
                'return_url' => $result['return_url'] ?? null,
                'cancel_url' => $result['cancel_url'] ?? null,
                'notify_url' => $result['notify_url'] ?? null,
            ]);

            // Send payment initiated email
            $this->sendPaymentInitiatedEmail($booking, $amount);

            // Redirect to our RSA auto-submit page if required
            if (isset($result['method']) && $result['method'] === 'rsa_redirect') {
                return redirect()->route('checkout.webxpay.redirect');
            }

            // Otherwise redirect directly to the payment URL
            return redirect($result['payment_url']);

        } catch (\Exception $e) {
            Log::error('Error initiating WebXPay payment for resume', [
                'booking_id' => $booking->id,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);

            return back()->with('error', 'Unable to initiate payment. Please try again.');
        }
    }

    /** Persist both the checkout amount and the amount/currency sent to WebXPay. */
    private function storeGatewayPaymentSnapshot(Booking $booking, array $gatewayResult): void
    {
        $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
        $snapshot = [
            'amount' => (float) ($gatewayResult['amount'] ?? 0),
            'currency' => strtoupper((string) ($gatewayResult['currency'] ?? '')),
            'booking_amount' => (float) ($gatewayResult['booking_amount'] ?? $booking->amount_to_pay ?? 0),
            'booking_currency' => strtoupper((string) ($gatewayResult['booking_currency'] ?? $booking->currency ?? $this->currencyService->getDefaultCurrency())),
            'order_id' => $gatewayResult['order_id'] ?? null,
            'fx_rate_to_lkr' => $gatewayResult['fx_rate_to_lkr'] ?? null,
            'gateway_fx_rate_to_lkr' => $gatewayResult['gateway_fx_rate_to_lkr'] ?? null,
            'fx_rate_at' => $gatewayResult['fx_rate_at'] ?? null,
            'payment_purpose' => session('resume_payment_purpose', 'booking_payment'),
        ];
        $workflowData['gateway_payment'] = $snapshot;
        $attempts = (array) ($workflowData['gateway_payment_attempts'] ?? []);
        $attempts = array_values(array_filter($attempts, fn ($attempt) => (string) ($attempt['order_id'] ?? '') !== (string) $snapshot['order_id']));
        $attempts[] = $snapshot;
        $workflowData['gateway_payment_attempts'] = array_slice($attempts, -20);
        $booking->workflow_data = $workflowData;
        $booking->save();
        $linkToken = (string) session('payment_link_token', '');
        if ($linkToken !== '') {
            \App\Models\Website\PendingPaymentLink::query()->where('token', $linkToken)->where('booking_id', $booking->id)
                ->update(['gateway_order_id' => $snapshot['order_id'], 'payment_purpose' => $snapshot['payment_purpose']]);
        }
    }

    /** Record the booking-currency amount and retain the exact gateway charge evidence. */
    private function recordVerifiedWebXPayReceipt(Booking $booking, array $verification): void
    {
        $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
        $orderId = (string) ($verification['order_id'] ?? '');
        $snapshot = collect((array) data_get($workflowData, 'gateway_payment_attempts', []))
            ->first(fn ($attempt) => (string) ($attempt['order_id'] ?? '') === $orderId);
        if (!$snapshot) {
            $current = (array) data_get($workflowData, 'gateway_payment', []);
            $snapshot = (string) ($current['order_id'] ?? '') === $orderId ? $current : null;
        }

        $snapshot = (array) $snapshot;
        $bookingAmount = (float) ($snapshot['booking_amount'] ?? 0);
        if ($orderId === '' || $bookingAmount <= 0 || (string) ($snapshot['order_id'] ?? '') !== $orderId) {
            throw new \RuntimeException('Verified WebXPay order has no matching saved amount snapshot.');
        }

        $transactionId = (string) ($verification['transaction_id'] ?? '');
        $gatewayCurrency = strtoupper((string) ($snapshot['currency'] ?? ''));
        $bookingCurrency = strtoupper((string) ($snapshot['booking_currency'] ?? $booking->currency ?? $this->currencyService->getDefaultCurrency()));
        app(\App\Services\BookingPaymentLedgerService::class)->receive($booking, [
            'amount' => $bookingAmount,
            ...$this->gatewayReceiptCurrencyFacts($snapshot),
            'payment_method' => 'online',
            'payment_stage' => ($snapshot['payment_purpose'] ?? 'booking_payment') === 'security_deposit'
                ? 'deposit'
                : ((($verification['payment_type'] ?? $booking->payment_type) === 'advance') ? 'advance' : 'full'),
            'payment_purpose' => $snapshot['payment_purpose'] ?? 'booking_payment',
            'reference' => $transactionId !== '' ? $transactionId : $orderId,
            'idempotency_key' => 'webxpay:' . ($transactionId !== '' ? $transactionId : $orderId),
            'received_at' => $verification['paid_at'] ?? $verification['transaction_date'] ?? now(),
            'received_via' => 'company',
            'notes' => 'Verified WebXPay payment.',
            'metadata' => [
                'gateway' => 'webxpay',
                'gateway_order_id' => $orderId,
                'gateway_transaction_id' => $transactionId !== '' ? $transactionId : null,
                'gateway_amount' => (float) ($snapshot['amount'] ?? 0),
                'gateway_currency' => $gatewayCurrency,
                'gateway_fx_rate_to_lkr' => $snapshot['gateway_fx_rate_to_lkr'] ?? ($gatewayCurrency === 'LKR' ? 1.0 : null),
                'booking_amount' => $bookingAmount,
                'booking_currency' => $bookingCurrency,
                'verification_status' => $verification['status'] ?? null,
            ],
        ], null);
        \App\Models\Website\PendingPaymentLink::query()->where('booking_id', $booking->id)
            ->where('gateway_order_id', $orderId)->update([
                'paid_at' => $verification['paid_at'] ?? now(),
                'payment_transaction_id' => $transactionId !== '' ? $transactionId : $orderId,
            ]);
    }

    private function isSecurityDepositPaymentAttempt(Booking $booking, array $verification): bool
    {
        $orderId = (string) ($verification['order_id'] ?? '');
        if ($orderId === '') return false;
        $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
        $attempt = collect((array) data_get($workflowData, 'gateway_payment_attempts', []))
            ->first(fn ($item) => (string) ($item['order_id'] ?? '') === $orderId);
        $attempt ??= (array) data_get($workflowData, 'gateway_payment', []);
        return (string) ($attempt['order_id'] ?? '') === $orderId
            && (string) ($attempt['payment_purpose'] ?? 'booking_payment') === 'security_deposit';
    }

    /** Preserve the outstanding inquiry legs after a priced Hotel Transfer payment clears. */
    private function markHotelTransferBookingPartiallyPaid(Booking $booking): void
    {
        if ((int) data_get($booking->workflow_data, 'hotel_transfer.inquiry_count', 0) < 1) {
            return;
        }

        $booking->payment_status = 'partially_paid';
        $booking->save();
    }

    /** Reject Hotel Transfer cart items if their configured service has been disabled or reassigned. */
    private function hotelTransferCartIsEnabled(array $cart): bool
    {
        $configuredId = (string) $this->websiteSettingsService->get('hotel_transfer_service_type_id', '');
        $configuredService = $configuredId !== '' ? ServiceType::withInactive()->find($configuredId) : null;
        $activeService = $this->websiteSettingsService->getHotelTransferService(true);

        foreach ($cart as $item) {
            if (! is_array($item)) {
                continue;
            }
            $serviceTypeId = (string) data_get($item, 'service_type_data.id', '');
            $serviceTypeCode = strtolower((string) ($item['service_type'] ?? data_get($item, 'service_type_data.code', '')));
            $isHotelTransfer = ! empty($item['is_hotel_transfer'])
                || ($configuredId !== '' && $serviceTypeId === $configuredId)
                || ($configuredService && $serviceTypeCode === strtolower((string) $configuredService->code));

            if ($isHotelTransfer && (! $activeService || ($serviceTypeId !== '' && $serviceTypeId !== (string) $activeService->id))) {
                return false;
            }
        }

        return true;
    }

    private function gatewayReceiptCurrencyFacts(array $snapshot): array
    {
        $bookingAmount = (float) ($snapshot['booking_amount'] ?? 0);
        $gatewayAmount = (float) ($snapshot['amount'] ?? 0);
        $bookingCurrency = strtoupper(trim((string) ($snapshot['booking_currency'] ?? '')));
        $gatewayCurrency = strtoupper(trim((string) ($snapshot['currency'] ?? '')));
        if (!is_finite($bookingAmount) || $bookingAmount <= 0 || !is_finite($gatewayAmount) || $gatewayAmount <= 0
            || !preg_match('/^[A-Z]{3}$/', $bookingCurrency) || !preg_match('/^[A-Z]{3}$/', $gatewayCurrency)) {
            throw new \RuntimeException('The saved WebXPay charge has invalid currency or amount evidence.');
        }

        // Recover older LKR charge snapshots using the exact amount sent to the gateway.
        $rate = $bookingCurrency === 'LKR' ? 1.0 : ($gatewayCurrency === 'LKR'
            ? $gatewayAmount / $bookingAmount
            : (float) ($snapshot['fx_rate_to_lkr'] ?? 0));
        if (!is_finite($rate) || $rate <= 0) {
            throw new \RuntimeException('The saved WebXPay charge has no approved LKR conversion rate.');
        }

        return [
            'source_amount' => $bookingAmount,
            'source_currency' => $bookingCurrency,
            'fx_rate_to_lkr' => $rate,
            'fx_rate_at' => $snapshot['fx_rate_at'] ?? null,
            'fx_source' => $gatewayCurrency === 'LKR' ? 'webxpay_charge_snapshot' : 'configured_currency_rate_at_payment',
        ];
    }

    /** Bind a verified WebXPay response to the booking, including legacy rows without an order snapshot. */
    private function matchesBookingGatewayOrder(Booking $booking, array $verification): bool
    {
        $expectedOrderId = (string) ($booking->payment_gateway_order_id ?? '');
        $receivedOrderId = (string) ($verification['order_id'] ?? '');
        $verifiedBookingNumber = (string) ($verification['booking_number'] ?? '');
        $bookingNumber = (string) ($booking->booking_number ?? '');

        if ($receivedOrderId === '' || $bookingNumber === '' || ($verifiedBookingNumber !== '' && !hash_equals($bookingNumber, $verifiedBookingNumber))) {
            return false;
        }

        if ($expectedOrderId === '') {
            $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
            $expectedOrderId = (string) data_get($workflowData, 'gateway_payment.order_id', '');
        }

        if ($expectedOrderId !== '' && hash_equals($expectedOrderId, $receivedOrderId)) {
            return true;
        }

        // A booking can have several payment attempts, while the booking stores only the latest order ID.
        // WebXPay signs the response containing this order ID; bind its known format to this booking.
        return preg_match('/^' . preg_quote($bookingNumber, '/') . '-\d{10,}$/D', $receivedOrderId) === 1;
    }

    /**
     * Convert quotation booking to actual booking
     * Called when customer accepts quotation and clicks checkout link from email
     * Pre-fills the checkout form with quotation details
     * 
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function convertQuotationToBooking(Request $request)
    {
        try {
            $token = (string) $request->route('token', '');
            if ($token === '') {
                return redirect()->route('home')->with('error', 'Invalid quotation link.');
            }

            $quote = PendingPaymentLink::query()->where('token', $token)->where('type', 'quotation_conversion')->first();
            if ($quote) {
                if (! $quote->isValid()) {
                    return redirect()->route('home')->with('error', 'This quotation has expired or is no longer valid. Please contact our team.');
                }
                $booking = Booking::query()->with(['customer.user', 'bookingItems.serviceType', 'bookingItems.vehicleGroup'])->find($quote->booking_id);
                $quotation = data_get($quote->booking_context, 'quotation', []);
                if (! $booking) {
                    return redirect()->route('home')->with('error', 'This quotation is no longer awaiting acceptance. Please contact our team.');
                }
                if ($booking->payment_status === 'paid') {
                    return redirect()->route('checkout.success', [
                        'type' => 'payment',
                        'reference' => $booking->booking_number,
                        'method' => 'online',
                        'status' => 'confirmed',
                        'initial_currency' => getBookingDisplayCurrency($booking),
                    ])->with('success', 'Payment successful! Your booking is confirmed.');
                }
                $alreadyAccepted = (bool) (data_get($quote->acceptance_evidence, 'accepted_terms_hash')
                    || data_get($quote->acceptance_evidence, 'selected_quotation_option_id'));
                if ($alreadyAccepted && (string) $booking->status !== (string) config('booking.status.cancelled')) {
                    $paymentLink = PendingPaymentLink::query()->where('booking_id', $booking->id)
                        ->where('type', 'payment_reminder')->whereNull('invalidated_at')
                        ->where('expires_at', '>', now())->first();
                    if ($paymentLink) {
                        return redirect()->route('checkout.payment-resume', ['token' => $paymentLink->token]);
                    }
                }
                if ((string) $booking->status !== (string) config('booking.status.quotation_requested')) {
                    return redirect()->route('home')->with('error', 'This quotation is no longer awaiting acceptance. Please contact our team.');
                }
                $snapshotHash = (string) data_get($quotation, 'snapshot_hash', '');
                if ($snapshotHash === '' || ! BookingLinkHelper::matchesQuotationSnapshot($booking, $snapshotHash)) {
                    return redirect()->route('home')->with('error', 'This quotation has changed. Please contact our team for an updated offer.');
                }
                if (! is_numeric($booking->total_estimated) || (float) $booking->total_estimated <= 0) {
                    return redirect()->route('home')->with('error', 'This quotation has no valid saved total. Please contact our team to review it.');
                }
                $terms = is_array($quotation['terms'] ?? null)
                    ? $quotation['terms']
                    : \App\Services\PendingPaymentManager::quotationTermsSnapshot($booking);
                $termsHash = (string) ($quotation['terms_hash'] ?? hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms)));
                if (! hash_equals($termsHash, hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms)))) {
                    return redirect()->route('home')->with('error', 'The quotation terms could not be verified. Please contact our team.');
                }

                $quotation['display_snapshot'] = BookingLinkHelper::quotationDisplaySnapshot($booking);
                return $this->quotationAcceptanceView($booking, $token, $quotation, $terms, $termsHash,
                    $quote->expires_at, (int) ($quote->revision_number ?: 1));
            }

            $quotationData = BookingLinkHelper::decryptBookingData($token);

            if (!$quotationData || ($quotationData['type'] ?? null) !== 'quotation_conversion') {
                return redirect()->route('home')->with('error', 'Invalid quotation link.');
            }

            $quotationBooking = Booking::find($quotationData['booking_id'] ?? null);

            if (!$quotationBooking) {
                return redirect()->route('home')->with('error', 'Quotation not found.');
            }

            if (empty($quotationData['snapshot_hash'])) {
                return redirect()->route('home')->with('error', 'This older quotation cannot be verified. Please contact our team for an updated offer.');
            }

            if (empty($quotationData['expires_at']) || Carbon::parse($quotationData['expires_at'])->isPast()) {
                return redirect()->route('home')->with('error', 'This quotation link has expired. Please contact our team for an updated quote.');
            }

            if ((string) $quotationBooking->status !== (string) config('booking.status.quotation_requested')) {
                return redirect()->route('home')->with('error', 'This quotation is no longer awaiting acceptance. Please contact our team.');
            }

            if (!BookingLinkHelper::matchesQuotationSnapshot($quotationBooking, (string) $quotationData['snapshot_hash'])) {
                return redirect()->route('home')->with('error', 'This quotation has changed. Please contact our team for an updated offer.');
            }

            if (!is_numeric($quotationBooking->total_estimated) || (float) $quotationBooking->total_estimated <= 0) {
                Log::warning('Quotation conversion blocked because the saved total is missing or invalid', [
                    'booking_id' => $quotationBooking->id,
                    'total_estimated' => $quotationBooking->total_estimated,
                ]);

                return redirect()->route('home')->with('error', 'This quotation has no valid saved total. Please contact our team to review it.');
            }

            $quotationBooking->loadMissing(['customer.user', 'bookingItems.serviceType', 'bookingItems.vehicleGroup']);
            $snapshot = BookingLinkHelper::quotationSnapshot($quotationBooking);
            $terms = \App\Services\PendingPaymentManager::quotationTermsSnapshot($quotationBooking);
            $termsHash = hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms));
            return $this->quotationAcceptanceView($quotationBooking, $token, [
                'snapshot_hash' => $quotationData['snapshot_hash'],
                'snapshot' => $snapshot,
                'display_snapshot' => BookingLinkHelper::quotationDisplaySnapshot($quotationBooking),
                'terms' => $terms,
                'terms_hash' => $termsHash,
            ], $terms, $termsHash, $quotationData['expires_at'], 1);

        } catch (\Exception $e) {
            Log::error('Error converting quotation to booking from email link', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'token' => $request->route('token')
            ]);

            return redirect()->route('home')->with('error', 'An error occurred. Please try again.');
        }
    }

    private function quotationAcceptanceView(Booking $booking, string $token, array $quotation, array $terms,
        string $termsHash, mixed $expiresAt, int $revisionNumber): \Illuminate\Contracts\View\View
    {
        return view('checkout.quotation-acceptance', compact('booking', 'token', 'quotation', 'terms', 'termsHash', 'expiresAt', 'revisionNumber'));
    }

    public function acceptQuotation(Request $request, string $token)
    {
        $data = $request->validate([
            'accept_terms' => ['required', 'accepted'],
            'terms_hash' => ['required', 'string', 'size:64'],
            'quotation_option_id' => ['nullable', 'string', 'max:64'],
        ]);
        $issuedQuote = PendingPaymentLink::query()->where('token', $token)->where('type', 'quotation_conversion')->exists();

        [$paymentLink, $acceptedBooking, $error] = DB::transaction(function () use ($request, $token, $data, $issuedQuote): array {
            $quote = null;
            if ($issuedQuote) {
                $quote = PendingPaymentLink::query()->where('token', $token)->where('type', 'quotation_conversion')
                    ->lockForUpdate()->first();
                if (! $quote || ! $quote->isValid()) return [null, null, 'This quotation has expired or is no longer valid. Please contact our team.'];
                $booking = Booking::query()->lockForUpdate()->find($quote->booking_id);
            } else {
                $legacy = BookingLinkHelper::decryptBookingData($token);
                if (! $legacy || ($legacy['type'] ?? null) !== 'quotation_conversion') return [null, null, 'Invalid quotation link.'];
                if (empty($legacy['snapshot_hash'])) return [null, null, 'This older quotation cannot be verified. Please contact our team for an updated offer.'];
                if (empty($legacy['expires_at']) || Carbon::parse($legacy['expires_at'])->isPast()) return [null, null, 'This quotation has expired. Please contact our team for an updated offer.'];
                $booking = Booking::query()->lockForUpdate()->find($legacy['booking_id'] ?? null);
                if ($booking && ! empty($legacy['snapshot_hash'])
                    && ! BookingLinkHelper::matchesQuotationSnapshot($booking, (string) $legacy['snapshot_hash'])) {
                    return [null, null, 'This quotation has changed. Please contact our team for an updated offer.'];
                }
            }
            if (! $booking) return [null, null, 'Quotation not found.'];
            if ($booking->payment_status === 'paid') return [null, null, 'This booking has already been paid.'];
            if ((string) $booking->status !== (string) config('booking.status.quotation_requested')) {
                return [null, null, 'This quotation is no longer awaiting acceptance. Please contact our team.'];
            }
            if (! is_numeric($booking->total_estimated) || (float) $booking->total_estimated <= 0) {
                return [null, null, 'This quotation has no valid saved total. Please contact our team.'];
            }

            $selectedOption = null;
            if ($quote) {
                $quotation = data_get($quote->booking_context, 'quotation', []);
                $snapshotHash = (string) ($quotation['snapshot_hash'] ?? '');
                $alreadySelected = data_get($quote->acceptance_evidence, 'selected_quotation_option_id');
                if ($alreadySelected && (string) $alreadySelected !== (string) ($data['quotation_option_id'] ?? '')) {
                    return [null, null, 'This quotation option has already been accepted. Contact our team if you need to change it.'];
                }
                if (! $alreadySelected && ($snapshotHash === '' || ! BookingLinkHelper::matchesQuotationSnapshot($booking, $snapshotHash))) {
                    return [null, null, 'This quotation has changed. Please contact our team for an updated offer.'];
                }
                $terms = is_array($quotation['terms'] ?? null)
                    ? $quotation['terms']
                    : \App\Services\PendingPaymentManager::quotationTermsSnapshot($booking);
                $termsHash = (string) ($quotation['terms_hash'] ?? hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms)));
                if (! hash_equals($termsHash, hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms)))) {
                    return [null, null, 'The quotation terms could not be verified. Please contact our team.'];
                }
                if (! hash_equals($termsHash, $data['terms_hash'])) return [null, null, 'The terms changed. Review the current offer and accept again.'];
                $options = is_array($quotation['options'] ?? null) ? $quotation['options'] : [];
                $selectedOption = null;
                if ($options !== []) {
                    $selectedOption = collect($options)->first(fn ($option) => (string) ($option['id'] ?? '') === (string) ($data['quotation_option_id'] ?? ''));
                    if (! $selectedOption || ! is_array($selectedOption['booking_items'] ?? null) || ! is_array($selectedOption['pricing'] ?? null)) {
                        return [null, null, 'Choose one vehicle option before accepting this quotation.'];
                    }
                }
            } else {
                $terms = \App\Services\PendingPaymentManager::quotationTermsSnapshot($booking);
                $termsHash = hash('sha256', \App\Support\Foundation\CanonicalJson::encode($terms));
                if (! hash_equals($termsHash, $data['terms_hash'])) return [null, null, 'The terms changed. Review the current offer and accept again.'];
                $legacyHash = hash('sha256', $token);
                $quote = PendingPaymentLink::query()->where('booking_id', $booking->id)->where('type', 'quotation_conversion')
                    ->orderByDesc('revision_number')->get()->first(fn (PendingPaymentLink $candidate): bool =>
                        data_get($candidate->acceptance_evidence, 'legacy_token_hash') === $legacyHash);
                if (! $quote) {
                    $quote = \App\Services\PendingPaymentManager::createQuotationLink($booking);
                    $quotation = $quote->booking_context['quotation'] ?? [];
                    if (! hash_equals((string) ($quotation['terms_hash'] ?? ''), $termsHash)) {
                        throw new \RuntimeException('Quotation terms changed during acceptance.');
                    }
                }
            }

            if ($selectedOption !== null && ! data_get($quote->acceptance_evidence, 'selected_quotation_option_id')) {
                app(\App\Services\BookingFlowService::class)->applyQuotationOption($booking, $selectedOption);
                $workflowData = is_array($booking->workflow_data) ? $booking->workflow_data : [];
                $workflowData['accepted_quotation_option'] = [
                    'id' => (string) $selectedOption['id'],
                    'vehicle_group_ids' => $selectedOption['vehicle_group_ids'] ?? [],
                    'vehicle_group_names' => $selectedOption['vehicle_group_names'] ?? [],
                    'accepted_at' => now()->utc()->toIso8601String(),
                ];
                $booking->workflow_data = $workflowData;
                $booking->save();
                $booking->refresh();
            }

            $paymentLink = \App\Services\PendingPaymentManager::createPaymentLink($booking);
            if (! is_numeric($paymentLink->amount_due) || (float) $paymentLink->amount_due <= 0) {
                return [null, null, 'Quotation amount is invalid. Please contact our team.'];
            }

            if (empty(data_get($quote->acceptance_evidence, 'accepted_terms_hash'))) {
                $now = now();
                $evidence = [
                    'confirmed_at' => $now->copy()->utc()->toIso8601String(),
                    'accepted_at' => ($quote->accepted_at ?: $now)->copy()->utc()->toIso8601String(),
                    'accepted_terms' => $terms,
                    'accepted_terms_hash' => $termsHash,
                    ...($selectedOption !== null ? ['selected_quotation_option_id' => (string) $selectedOption['id']] : []),
                    'accepted_quote_snapshot_hash' => $snapshotHash ?? data_get($quote->booking_context, 'quotation.snapshot_hash'),
                    'revision_number' => (int) ($quote->revision_number ?: 1),
                    'user_id' => Auth::id() ? (string) Auth::id() : null,
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
                ];
                if (! $issuedQuote) $evidence['legacy_token_hash'] = hash('sha256', $token);
                $quoteContext = $quote->booking_context ?? [];
                if (! is_array(data_get($quoteContext, 'quotation.terms'))) {
                    data_set($quoteContext, 'quotation.terms', $terms);
                    data_set($quoteContext, 'quotation.terms_hash', $termsHash);
                }
                $quote->forceFill([
                    'accepted_at' => $quote->accepted_at ?: $now,
                    'accessed_at' => $quote->accessed_at ?: $now,
                    'access_count' => (int) $quote->access_count + 1,
                    'booking_context' => $quoteContext,
                    'acceptance_evidence' => $evidence,
                ])->save();
                PendingPaymentLink::query()->where('booking_id', $booking->id)->where('type', 'quotation_conversion')
                    ->where('id', '!=', $quote->id)->whereNull('accepted_at')->whereNull('invalidated_at')
                    ->get()->each(fn (PendingPaymentLink $otherQuote) => $otherQuote->update(['invalidated_at' => $now]));
            }

            return [$paymentLink, $booking, null];
        });

        if ($error) return back()->withInput()->with('error', $error);

        $amount = (float) $paymentLink->amount_due;
        session([
            'resume_booking_id' => $acceptedBooking->id,
            'resume_payment_amount' => $amount,
            'resume_booking_context' => $paymentLink->decodedBookingContext(),
            'payment_link_token' => $paymentLink->token,
        ]);

        $paymentResponse = $this->processWebXPayPayment($acceptedBooking, $amount);
        if ($paymentResponse->getSession()?->has('error')) {
            return redirect()->route('checkout.payment-resume', ['token' => $paymentLink->token])
                ->with('error', $paymentResponse->getSession()->get('error'));
        }

        return $paymentResponse;
    }

    /**
     * Route legacy direct-payment quotation links through the current offer review.
     */
    public function quotationToPayment(Request $request)
    {
        try {
            $quotationData = BookingLinkHelper::decryptBookingData((string) $request->route('token', ''));
            if (! $quotationData || ($quotationData['type'] ?? null) !== 'quotation_payment') {
                return redirect()->route('checkout')->with('error', 'Invalid quotation link.');
            }

            $booking = Booking::query()->with(['bookingItems.serviceType'])->find($quotationData['booking_id'] ?? null);
            if (! $booking) return redirect()->route('checkout')->with('error', 'Quotation not found.');
            if ((string) $booking->status !== (string) config('booking.status.quotation_requested')
                || ! is_numeric($booking->total_estimated) || (float) $booking->total_estimated <= 0) {
                return redirect()->route('checkout')->with('error', 'This quotation is no longer available. Please contact our team for a current offer.');
            }

            $snapshot = BookingLinkHelper::quotationSnapshot($booking);
            $snapshotHash = hash('sha256', \App\Support\Foundation\CanonicalJson::encode($snapshot));
            $acceptedQuote = PendingPaymentLink::query()->where('booking_id', $booking->id)
                ->where('type', 'quotation_conversion')->whereNotNull('accepted_at')
                ->orderByDesc('revision_number')->first();
            if (hash_equals($snapshotHash, (string) data_get($acceptedQuote?->acceptance_evidence, 'accepted_quote_snapshot_hash', ''))
                && data_get($acceptedQuote?->acceptance_evidence, 'accepted_terms_hash')) {
                $paymentLink = PendingPaymentLink::query()->where('booking_id', $booking->id)
                    ->where('type', 'payment_reminder')->whereNull('invalidated_at')
                    ->where('expires_at', '>', now())->first();
                if ($paymentLink) return redirect()->route('checkout.payment-resume', ['token' => $paymentLink->token]);
            }

            $quote = PendingPaymentLink::query()->where('booking_id', $booking->id)
                ->where('type', 'quotation_conversion')->whereNull('accepted_at')->whereNull('invalidated_at')
                ->where('expires_at', '>', now())->orderByDesc('revision_number')->first();
            if (! $quote || ! hash_equals($snapshotHash, (string) data_get($quote->booking_context, 'quotation.snapshot_hash', ''))) {
                $quote = \App\Services\PendingPaymentManager::createQuotationLink($booking);
            }

            return redirect()->route('checkout.quotation-convert', ['token' => $quote->token]);
        } catch (\Throwable $exception) {
            Log::warning('Legacy quotation link could not be routed to offer review', ['error' => $exception->getMessage()]);
            return redirect()->route('checkout')->with('error', 'We could not open this quotation. Please contact our team for help.');
        }
    }

    private function recordGatewayReceipt(Booking $booking, array $gateway): void
    {
        $payload = $gateway['payload'] ?? $gateway;
        $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $transactionId = (string) ($gateway['transaction_id'] ?? $gateway['payment_id'] ?? $booking->payment_gateway_transaction_id ?? hash('sha256', $payloadJson));
        $amount = (float) ($gateway['amount'] ?? $gateway['paid_amount'] ?? $booking->amount_to_pay ?? $booking->total_actual ?? $booking->total_estimated ?? 0);

        $this->paymentLedger->receive($booking, [
            'amount' => $amount,
            'source_amount' => $amount,
            'source_currency' => strtoupper((string) ($gateway['currency'] ?? $booking->currency ?? 'LKR')),
            'payment_method' => 'webxpay',
            'payment_stage' => 'gateway_settlement',
            'payment_purpose' => 'booking_payment',
            'reference' => $transactionId,
            'idempotency_key' => "webxpay:{$transactionId}",
            'provider_event_id' => $transactionId,
            'provider_payload_checksum' => hash('sha256', $payloadJson),
            'received_at' => $gateway['paid_at'] ?? now(),
            'finalized_at' => $gateway['paid_at'] ?? now(),
            'received_via' => 'company',
            'notes' => 'Canonically recorded from verified WebXPay settlement.',
        ], Auth::id());
    }

    private function attachVehicleDepositDetails(array $cart): array
    {
        $groupIds = collect($cart)->pluck('vehicle_group_id')->filter()->unique();
        $deposits = VehicleGroup::query()->whereIn('id', $groupIds)->pluck('refundable_deposit', 'id');
        $currency = $this->currencyService->getSelectedCurrency();

        foreach ($cart as &$item) {
            $item['is_self_driven'] = ServiceType::isSelfDriveType(data_get($item, 'service_type_data.type'))
                || ServiceType::isSelfDriveType($item['service_type'] ?? null);
            $item['requires_refundable_deposit'] = (bool) data_get($item, 'service_type_data.requires_refundable_deposit', false);
            $deposit = $item['requires_refundable_deposit'] ? (float) ($deposits[$item['vehicle_group_id'] ?? ''] ?? 0) : 0;
            $item['refundable_deposit_lkr'] = max(0, $deposit);
            $item['refundable_deposit'] = $this->currencyService->convertFromLKR($item['refundable_deposit_lkr'], $currency);
        }
        unset($item);

        return $cart;
    }

    /**
     * Invalidate payment link after successful payment
     * Called when payment is completed to prevent reuse of payment link
     * 
     * @param Request $request
     * @return void
     */
    public function invalidatePaymentLink(Request $request): void
    {
        try {
            $token = session()->get('payment_link_token');
            if ($token) {
                \App\Services\PendingPaymentManager::invalidatePaymentLink($token);
                session()->forget('payment_link_token');
            }
        } catch (\Exception $e) {
            Log::warning('Error invalidating payment link', [
                'error' => $e->getMessage(),
                'token' => $token ?? null
            ]);
        }
    }
}
