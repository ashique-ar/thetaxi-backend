<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Vehicle\VehiclePricing\VehicleGroupServicePricingSetting;
use App\Services\BookingFlowService;
use App\Services\CartService;
use App\Services\CurrencyService;
use App\Services\GoogleMapsService;
use App\Services\WebsiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HotelTransferController extends Controller
{
    public function options(WebsiteSettingsService $settings): JsonResponse
    {
        $service = $settings->getHotelTransferService(true);
        abort_unless($service, 404);

        $groupSettings = VehicleGroupServicePricingSetting::withTrashed()
            ->where('service_type_id', $service->id)
            ->get()
            ->keyBy('vehicle_group_id');

        $groups = VehicleGroup::query()
            ->where('is_active', true)
            ->whereHas('vehicles', fn ($query) => $query->where('is_active', true))
            ->with(['vehicles' => fn ($query) => $query->where('is_active', true)->select(['id', 'vehicle_group_id', 'seats', 'bags'])])
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'specs', 'images', 'thumbnail', 'passengers_count', 'hand_luggages'])
            ->map(function (VehicleGroup $group) use ($groupSettings): ?array {
                $setting = $groupSettings->get((string) $group->id);
                if ($setting && ($setting->trashed() || ! $setting->is_active || $setting->is_hidden)) {
                    return null;
                }

                return [
                    'id' => (string) $group->id,
                    'name' => $group->name,
                    'description' => $group->description,
                    'specs' => $group->specs,
                    'images' => $group->images,
                    'thumbnail' => $group->thumbnail,
                    'thumbnail_url' => s3_asset($group->thumbnail),
                    'is_inquiry_only' => (bool) ($setting?->is_inquiry_only ?? $group->is_inquiry_only),
                    'max_passengers' => $this->capacityForGroup($group, 'passengers_count', 'seats'),
                    'max_luggage' => $this->capacityForGroup($group, 'hand_luggages', 'bags'),
                ];
            })
            ->filter()
            ->values();

        return response()->json(['success' => true, 'data' => [
            'service_type_id' => (string) $service->id,
            'service_name' => $service->name,
            'vehicle_groups' => $groups,
        ]]);
    }

    public function quote(Request $request, WebsiteSettingsService $settings, GoogleMapsService $maps, BookingFlowService $bookingFlow, CurrencyService $currencyService): JsonResponse
    {
        $service = $settings->getHotelTransferService(true);
        abort_unless($service, 404);

        $data = $request->validate([
            'vehicle_group_id' => ['required', 'uuid', 'exists:vehicle_groups,id'],
            'pickup' => ['required', 'array'],
            'pickup.place_id' => ['required', 'string', 'max:255'],
            'pickup.name' => ['required', 'string', 'max:255'],
            'pickup.address' => ['nullable', 'string', 'max:1000'],
            'pickup.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff' => ['required', 'array'],
            'dropoff.place_id' => ['required', 'string', 'max:255'],
            'dropoff.name' => ['required', 'string', 'max:255'],
            'dropoff.address' => ['nullable', 'string', 'max:1000'],
            'dropoff.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'passengers' => ['required', 'integer', 'min:1', 'max:100'],
            'luggage' => ['required', 'integer', 'min:0', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $group = VehicleGroup::query()->where('is_active', true)->findOrFail($data['vehicle_group_id']);
        $activeVehicles = $group->vehicles()->where('is_active', true)->get(['id', 'vehicle_group_id', 'seats', 'bags']);
        $fitsParty = $activeVehicles->isNotEmpty();
        $passengerCapacity = $this->capacityForGroup($group, 'passengers_count', 'seats', $activeVehicles);
        $luggageCapacity = $this->capacityForGroup($group, 'hand_luggages', 'bags', $activeVehicles);
        if ($fitsParty && $passengerCapacity > 0) {
            $fitsParty = $passengerCapacity >= (int) $data['passengers'];
        }
        if ($fitsParty && $luggageCapacity > 0) {
            $fitsParty = $luggageCapacity >= (int) $data['luggage'];
        }
        abort_unless($fitsParty, 422, 'This vehicle group does not have a vehicle that fits the selected passengers and luggage.');
        $groupSetting = VehicleGroupServicePricingSetting::withTrashed()
            ->where('service_type_id', $service->id)
            ->where('vehicle_group_id', $group->id)
            ->first();
        abort_if($groupSetting && ($groupSetting->trashed() || ! $groupSetting->is_active || $groupSetting->is_hidden), 422, 'This vehicle group is not available for Hotel Transfers.');

        $pickup = $this->googleLocation($data['pickup']);
        $dropoff = $this->googleLocation($data['dropoff']);
        try {
            $route = $maps->distanceAndDuration($pickup['route_location'], $dropoff['route_location']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['route' => [$exception->getMessage()]]);
        }

        $inquiryOnly = (bool) ($groupSetting?->is_inquiry_only ?? $group->is_inquiry_only);
        $baseCurrency = $currencyService->getBookingBaseCurrency();
        $currency = strtoupper((string) ($data['currency'] ?? $baseCurrency));
        $price = null;
        if (! $inquiryOnly) {
            $price = $bookingFlow->calculateHotelTransferPricing((string) $service->id, [
                'vehicle_group_id' => $group->id,
                'from_date' => $data['date'],
                'to_date' => $data['date'],
                'from_time' => $data['time'],
                'to_time' => $data['time'],
                'duration_days' => 1,
                'duration_minutes' => max(1, (int) ceil(((int) $route['duration_seconds']) / 60)),
                'journey_distance' => $route['distance_km'],
                'total_distance' => $route['distance_km'],
                'passenger_count' => $data['passengers'],
                'luggage_count' => $data['luggage'],
                'mode' => 'full_calculation',
            ]);

            $price = $currencyService->convertPricingStructure($price, $baseCurrency, $currency);
            if (! isset($price['calculation_metadata']['definition_used'])
                || ! is_numeric($price['total_amount'] ?? null)
                || ! is_finite((float) $price['total_amount'])
                || (float) $price['total_amount'] < 0) {
                return response()->json(['success' => false, 'message' => 'A direct price is not available for this vehicle group.', 'data' => [
                    'status' => 'inquiry_only',
                    'reason' => 'pricing_unavailable',
                ]], 200);
            }
        }

        return response()->json(['success' => true, 'data' => [
            'status' => $inquiryOnly ? 'inquiry_only' : 'priced',
            'service_type_id' => (string) $service->id,
            'vehicle_group_id' => (string) $group->id,
            'distance_km' => (float) $route['distance_km'],
            'duration_seconds' => (int) $route['duration_seconds'],
            'currency' => $currency,
            'total_amount' => $inquiryOnly ? null : (float) $price['total_amount'],
            'breakdown' => $inquiryOnly ? [] : ($price['breakdown'] ?? []),
            'pricing_snapshot' => $inquiryOnly ? null : $price,
            'pickup' => $data['pickup'],
            'dropoff' => $data['dropoff'],
            'date' => $data['date'],
            'time' => $data['time'],
            'passengers' => (int) $data['passengers'],
            'luggage' => (int) $data['luggage'],
        ]]);
    }

    public function quoteOptions(Request $request, WebsiteSettingsService $settings, GoogleMapsService $maps, BookingFlowService $bookingFlow, CurrencyService $currencyService): JsonResponse
    {
        $service = $settings->getHotelTransferService(true);
        abort_unless($service, 404);

        $data = $request->validate([
            'vehicle_group_ids' => ['required', 'array', 'min:1', 'max:100'],
            'vehicle_group_ids.*' => ['required', 'uuid', 'distinct', 'exists:vehicle_groups,id'],
            'pickup' => ['required', 'array'],
            'pickup.place_id' => ['required', 'string', 'max:255'],
            'pickup.name' => ['required', 'string', 'max:255'],
            'dropoff' => ['required', 'array'],
            'dropoff.place_id' => ['required', 'string', 'max:255'],
            'dropoff.name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'passengers' => ['required', 'integer', 'min:1', 'max:100'],
            'luggage' => ['required', 'integer', 'min:0', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $groupIds = array_map('strval', $data['vehicle_group_ids']);
        $groups = VehicleGroup::query()
            ->whereIn('id', $groupIds)
            ->where('is_active', true)
            ->with(['vehicles' => fn ($query) => $query->where('is_active', true)->select(['id', 'vehicle_group_id', 'seats', 'bags'])])
            ->get(['id', 'name', 'is_active', 'is_inquiry_only', 'passengers_count', 'hand_luggages'])
            ->keyBy(fn (VehicleGroup $group): string => (string) $group->id);
        $groupSettings = VehicleGroupServicePricingSetting::withTrashed()
            ->where('service_type_id', $service->id)
            ->whereIn('vehicle_group_id', $groupIds)
            ->get()
            ->keyBy('vehicle_group_id');

        $pickup = $this->googleLocation($data['pickup']);
        $dropoff = $this->googleLocation($data['dropoff']);
        try {
            $route = $maps->distanceAndDuration($pickup['route_location'], $dropoff['route_location']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['route' => [$exception->getMessage()]]);
        }

        $baseCurrency = $currencyService->getBookingBaseCurrency();
        $currency = strtoupper((string) ($data['currency'] ?? $baseCurrency));
        $quotes = [];
        foreach ($groupIds as $groupId) {
            $group = $groups->get($groupId);
            if (! $group) {
                $quotes[$groupId] = ['status' => 'unavailable', 'reason' => 'Vehicle group is unavailable.'];
                continue;
            }

            $activeVehicles = $group->vehicles;
            $passengerCapacity = $this->capacityForGroup($group, 'passengers_count', 'seats', $activeVehicles);
            $luggageCapacity = $this->capacityForGroup($group, 'hand_luggages', 'bags', $activeVehicles);
            if ($activeVehicles->isEmpty()
                || ($passengerCapacity > 0 && $passengerCapacity < (int) $data['passengers'])
                || ($luggageCapacity > 0 && $luggageCapacity < (int) $data['luggage'])) {
                $quotes[$groupId] = ['status' => 'unavailable', 'reason' => 'Does not fit the selected travellers and luggage.'];
                continue;
            }

            $setting = $groupSettings->get($groupId);
            if ($setting && ($setting->trashed() || ! $setting->is_active || $setting->is_hidden)) {
                $quotes[$groupId] = ['status' => 'unavailable', 'reason' => 'Vehicle group is unavailable for Hotel Transfers.'];
                continue;
            }

            $inquiryOnly = (bool) ($setting?->is_inquiry_only ?? $group->is_inquiry_only);
            if ($inquiryOnly) {
                $quotes[$groupId] = [
                    'status' => 'inquiry_only',
                    'vehicle_group_id' => $groupId,
                    'distance_km' => (float) $route['distance_km'],
                    'duration_seconds' => (int) $route['duration_seconds'],
                    'currency' => $currency,
                    'total_amount' => null,
                ];
                continue;
            }

            $price = $bookingFlow->calculateHotelTransferPricing((string) $service->id, [
                'vehicle_group_id' => $group->id,
                'from_date' => $data['date'],
                'to_date' => $data['date'],
                'from_time' => $data['time'],
                'to_time' => $data['time'],
                'duration_days' => 1,
                'duration_minutes' => max(1, (int) ceil(((int) $route['duration_seconds']) / 60)),
                'journey_distance' => $route['distance_km'],
                'total_distance' => $route['distance_km'],
                'passenger_count' => $data['passengers'],
                'luggage_count' => $data['luggage'],
                'mode' => 'full_calculation',
            ]);
            $price = $currencyService->convertPricingStructure($price, $baseCurrency, $currency);
            if (! isset($price['calculation_metadata']['definition_used'])
                || ! is_numeric($price['total_amount'] ?? null)
                || ! is_finite((float) $price['total_amount'])
                || (float) $price['total_amount'] < 0) {
                $quotes[$groupId] = [
                    'status' => 'inquiry_only',
                    'reason' => 'pricing_unavailable',
                    'vehicle_group_id' => $groupId,
                    'distance_km' => (float) $route['distance_km'],
                    'duration_seconds' => (int) $route['duration_seconds'],
                    'currency' => $currency,
                    'total_amount' => null,
                ];
                continue;
            }

            $quotes[$groupId] = [
                'status' => 'priced',
                'vehicle_group_id' => $groupId,
                'distance_km' => (float) $route['distance_km'],
                'duration_seconds' => (int) $route['duration_seconds'],
                'currency' => $currency,
                'total_amount' => (float) $price['total_amount'],
                'breakdown' => $price['breakdown'] ?? [],
                'pricing_snapshot' => $price,
            ];
        }

        return response()->json(['success' => true, 'data' => [
            'currency' => $currency,
            'distance_km' => (float) $route['distance_km'],
            'duration_seconds' => (int) $route['duration_seconds'],
            'polyline' => (string) ($route['polyline'] ?? ''),
            'quotes' => $quotes,
        ]]);
    }

    public function startCheckout(Request $request, WebsiteSettingsService $settings, GoogleMapsService $maps, BookingFlowService $bookingFlow, CurrencyService $currencyService, CartService $cartService): JsonResponse
    {
        $service = $settings->getHotelTransferService(true);
        abort_unless($service, 404);
        $data = $request->validate([
            'adults' => ['required', 'integer', 'min:1', 'max:100'],
            'children' => ['required', 'integer', 'min:0', 'max:100'],
            'luggage' => ['required', 'integer', 'min:0', 'max:100'],
            'legs' => ['required', 'array', 'min:1'],
            'legs.*.is_return' => ['sometimes', 'boolean'],
            'legs.*.vehicle_group_id' => ['required', 'uuid', 'exists:vehicle_groups,id'],
            'legs.*.pickup' => ['required', 'array'],
            'legs.*.pickup.place_id' => ['required', 'string', 'max:255'],
            'legs.*.pickup.name' => ['required', 'string', 'max:255'],
            'legs.*.dropoff' => ['required', 'array'],
            'legs.*.dropoff.place_id' => ['required', 'string', 'max:255'],
            'legs.*.dropoff.name' => ['required', 'string', 'max:255'],
            'legs.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'legs.*.time' => ['required', 'date_format:H:i'],
        ]);

        $returnIndexes = collect($data['legs'])->keys()->filter(fn ($index) => (bool) ($data['legs'][$index]['is_return'] ?? false))->values();
        if ($returnIndexes->count() > 1 || ($returnIndexes->isNotEmpty() && (int) $returnIndexes->first() !== count($data['legs']) - 1)) {
            throw ValidationException::withMessages(['legs' => ['The return transfer must be the final transfer.']]);
        }
        foreach ($data['legs'] as $index => $leg) {
            if ($index > 0
                && (string) $data['legs'][$index - 1]['dropoff']['place_id'] !== (string) $leg['pickup']['place_id']) {
                throw ValidationException::withMessages(["legs.$index.pickup" => ['Each transfer must start where the previous transfer ended.']]);
            }
        }

        $itineraryId = (string) Str::uuid();
        $cart = $cartService->getOrCreateCart();
        DB::beginTransaction();
        try {
            $previousItineraryId = (string) $request->session()->get('hotel_transfer_checkout.itinerary_id', '');
            if ($previousItineraryId !== '') {
                foreach ((array) ($cart->items ?? []) as $key => $item) {
                    if (is_array($item) && (string) ($item['hotel_transfer_itinerary_id'] ?? '') === $previousItineraryId) {
                        $cart->removeItem((string) $key);
                    }
                }
                $cart->save();
            }
            $payableCount = 0;
            $inquiryCount = 0;
            $legSnapshots = [];
            foreach ($data['legs'] as $index => $leg) {
                $pickupDetails = $maps->detailsForPlaceId((string) $leg['pickup']['place_id']);
                $dropoffDetails = $maps->detailsForPlaceId((string) $leg['dropoff']['place_id']);
                if (! $pickupDetails || ! $dropoffDetails) {
                    throw ValidationException::withMessages(["legs.$index.location" => ['Choose a valid location from Google Places.']]);
                }
                if ($index > 0 && ! $this->isHotel($pickupDetails['types'] ?? [])) {
                    throw ValidationException::withMessages(["legs.$index.pickup" => ['Intermediate transfer pickups must be hotels.']]);
                }
                if ($index < count($data['legs']) - 1 && ! $this->isHotel($dropoffDetails['types'] ?? [])) {
                    throw ValidationException::withMessages(["legs.$index.dropoff" => ['Intermediate transfer drop-offs must be hotels.']]);
                }

                $quoteRequest = Request::create('/api/public/hotel-transfers/quote', 'POST', [
                    'vehicle_group_id' => $leg['vehicle_group_id'],
                    'pickup' => $leg['pickup'],
                    'dropoff' => $leg['dropoff'],
                    'date' => $leg['date'],
                    'time' => $leg['time'],
                    'passengers' => (int) $data['adults'] + (int) $data['children'],
                    'luggage' => (int) $data['luggage'],
                ]);
                $quoteResponse = $this->quote($quoteRequest, $settings, $maps, $bookingFlow, $currencyService)->getData(true);
                $quote = $quoteResponse['data'] ?? null;
                if (! is_array($quote)) {
                    throw ValidationException::withMessages(["legs.$index" => ['Could not validate the transfer price.']]);
                }
                $isInquiry = ($quote['status'] ?? null) !== 'priced';
                $group = VehicleGroup::query()->findOrFail($leg['vehicle_group_id']);
                $from = $pickupDetails['name'] ?: $leg['pickup']['name'];
                $to = $dropoffDetails['name'] ?: $leg['dropoff']['name'];
                $totalPriceLkr = $isInquiry
                    ? 0.0
                    : $currencyService->roundAmount($currencyService->convert((float) $quote['total_amount'], (string) $quote['currency'], 'LKR'), 'LKR');
                $cartKey = 'hotel-transfer-'.$itineraryId.'-'.($index + 1);
                $cartService->addItem($cart, [
                    'is_hotel_transfer' => true,
                    'is_hotel_transfer_inquiry_only' => $isInquiry,
                    'hotel_transfer_itinerary_id' => $itineraryId,
                    'hotel_transfer_leg_index' => $index,
                    'hotel_transfer_is_return' => (bool) ($leg['is_return'] ?? false),
                    'vehicle_group_id' => (string) $group->id,
                    'name' => $group->name,
                    'image' => $group->thumbnail['path'] ?? null,
                    'vehicle_type' => 'with_driver',
                    'service_type' => $service->code,
                    'service_type_data' => $service->toArray(),
                    'pricing_basis' => 'vehicle_group',
                    'is_self_driven' => false,
                    'price' => $totalPriceLkr,
                    'price_lkr' => $totalPriceLkr,
                    'total_price' => $totalPriceLkr,
                    'total_price_lkr' => $totalPriceLkr,
                    'days' => 1,
                    'from_date' => $leg['date'],
                    'to_date' => $leg['date'],
                    'pickup_date' => $leg['date'],
                    'return_date' => $leg['date'],
                    'from_time' => $leg['time'],
                    'to_time' => $leg['time'],
                    'pickup_time' => $leg['time'],
                    'is_return_trip' => (bool) ($leg['is_return'] ?? false),
                    'pickup_location' => $from,
                    'pickup_lat' => (float) $pickupDetails['latitude'],
                    'pickup_lng' => (float) $pickupDetails['longitude'],
                    'pickup_latitude' => (float) $pickupDetails['latitude'],
                    'pickup_longitude' => (float) $pickupDetails['longitude'],
                    'dropoff_location' => $to,
                    'dropoff_lat' => (float) $dropoffDetails['latitude'],
                    'dropoff_lng' => (float) $dropoffDetails['longitude'],
                    'dropoff_latitude' => (float) $dropoffDetails['latitude'],
                    'dropoff_longitude' => (float) $dropoffDetails['longitude'],
                    'passenger_count' => (int) $data['adults'] + (int) $data['children'],
                    'luggage_count' => (int) $data['luggage'],
                    'hotel_transfer_snapshot' => [
                        'pickup' => $pickupDetails,
                        'dropoff' => $dropoffDetails,
                        'pricing' => $quote['pricing_snapshot'] ?? null,
                        'quote_status' => $quote['status'],
                    ],
                    'base_currency' => 'LKR',
                    'added_at' => now()->toIso8601String(),
                ], $cartKey);

                $isInquiry ? $inquiryCount++ : $payableCount++;
                $legSnapshots[] = [
                    'sequence' => $index + 1,
                    'is_return' => (bool) ($leg['is_return'] ?? false),
                    'quote_status' => $quote['status'],
                    'vehicle_group_id' => (string) $group->id,
                    'pickup' => $pickupDetails,
                    'dropoff' => $dropoffDetails,
                    'date' => $leg['date'],
                    'time' => $leg['time'],
                    'total_amount' => $isInquiry ? null : (float) $quote['total_amount'],
                    'currency' => $quote['currency'] ?? null,
                ];
            }
            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        $request->session()->put('hotel_transfer_checkout', [
            'itinerary_id' => $itineraryId,
            'service_type_id' => (string) $service->id,
            'adults' => (int) $data['adults'],
            'children' => (int) $data['children'],
            'luggage' => (int) $data['luggage'],
            'legs' => $legSnapshots,
            'payable_count' => $payableCount,
            'inquiry_count' => $inquiryCount,
        ]);

        return response()->json(['success' => true, 'data' => [
            'itinerary_id' => $itineraryId,
            'payable_legs' => $payableCount,
            'inquiry_legs' => $inquiryCount,
            'checkout_url' => route('checkout'),
        ]], 201);
    }

    private function googleLocation(array $location): array
    {
        $placeId = trim((string) ($location['place_id'] ?? ''));
        if ($placeId !== '') {
            return ['route_location' => 'place_id:'.str_replace('places/', '', $placeId)];
        }

        throw ValidationException::withMessages(['location' => ['Select a location from Google Places.']]);
    }

    private function isHotel(array $types): bool
    {
        return count(array_intersect([
            'lodging',
            'hotel',
            'resort_hotel',
            'motel',
            'hostel',
            'guest_house',
            'bed_and_breakfast',
            'inn',
            'extended_stay_hotel',
        ], $types)) > 0;
    }

    private function capacityForGroup(VehicleGroup $group, string $groupField, string $vehicleField, ?Collection $vehicles = null): int
    {
        $groupCapacity = (int) ($group->{$groupField} ?? 0);
        if ($groupCapacity > 0) {
            return $groupCapacity;
        }

        $vehicles ??= $group->vehicles;

        return (int) $vehicles->map(fn ($vehicle): int => max(0, (int) ($vehicle->{$vehicleField} ?? 0)))->max();
    }
}
