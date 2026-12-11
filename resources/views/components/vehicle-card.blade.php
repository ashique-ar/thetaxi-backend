@props([
    'vehicle',
    'pricing' => [],
    'enhancedPricing' => [],
    'serviceFeatures' => [],
    'availability' => ['available' => 0, 'total' => 0],
    'searchId' => null,
    'searchContextId' => null,
    'isRecommended' => false,
    'showBookNow' => false,
    'showViewDetails' => true,
    'showImageGallery' => false,
])

@php
    $pricing = $pricing ?: ['base_amount' => 0, 'currency' => app(\App\Services\CurrencyService::class)->getBookingBaseCurrency()];
    // Normalize thumbnail which may be stored as an array or string in different places
    $thumb = null;
    if (isset($vehicle['thumbnail'])) {
        $thumbRaw = $vehicle['thumbnail'];
        if (is_array($thumbRaw)) {
            $thumb = $thumbRaw['path'] ?? ($thumbRaw[0] ?? null);
        } else {
            $thumb = $thumbRaw;
        }
    }
    $mainImage = $thumb ? s3_asset($thumb) : asset('assets/img/vehicle-placeholder.svg');
    $galleryImages = collect($vehicle['images'] ?? [])
        ->map(fn ($image) => is_array($image) ? ($image['path'] ?? null) : $image)
        ->filter(fn ($image) => is_string($image) && $image !== '')
        ->map(fn ($image) => s3_asset($image))
        ->unique()
        ->values();
    if (!$thumb && $galleryImages->isNotEmpty()) {
        $mainImage = $galleryImages->first();
    }
    $galleryImages = $galleryImages->prepend($mainImage)->unique()->values();

    // Determine if this vehicle is quotation-only
    $isQuotationOnly = $vehicle['quotation_only'] ?? false;
    $allowBooking = $vehicle['allow_booking'] ?? true;
    $quotationOnlyReasons = $vehicle['quotation_only_reasons'] ?? [];

    // Check specific conditions for quotation-only
    $hasPricing = isset($pricing['base_amount']) && $pricing['base_amount'] > 0;
    $isGroupActive = $vehicle['is_group_active'] ?? true;
    $availabilitySetting = app(\App\Services\WebsiteSettingsService::class)
        ->get('public_booking_enforce_vehicle_availability', true);
    $availabilityEnforced = $availabilitySetting === null || $availabilitySetting === ''
        ? true
        : (filter_var($availabilitySetting, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true);
    $hasAvailableVehicles = !$availabilityEnforced || ($availability['available'] ?? 0) > 0;
    $isInquiryOnly = $vehicle['is_inquiry_only'] ?? false;
    $serviceRequiresInquiry = $vehicle['service_requires_inquiry'] ?? false;

    // Final determination: show quotation button if any condition is met
    $showQuotationButton =
        $isQuotationOnly || !$hasPricing || !$isGroupActive || $isInquiryOnly || $serviceRequiresInquiry ||
        ($availabilityEnforced && !$hasAvailableVehicles);
    $showPublicPrice = $hasPricing && !$showQuotationButton;

    // Can add to cart/book only if all conditions are met
    $canAddToCart =
        $allowBooking &&
        $hasPricing &&
        $isGroupActive &&
        $hasAvailableVehicles &&
        !$isInquiryOnly &&
        !$serviceRequiresInquiry;
@endphp

@php
    // BookingFlowService returns amounts in the currency declared by pricing.currency.
    $totalAmountSource = $pricing['base_amount'] ?? 0;
    $pricingCurrency = strtoupper((string) ($pricing['currency'] ?? app(\App\Services\CurrencyService::class)->getBookingBaseCurrency()));
    // Keep existing card metadata bindings pointed at the amount's source currency.
    $totalAmountLKR = $totalAmountSource;
    $durationDays = $pricing['duration_info']['days'] ?? 1;
    $packageHours = $pricing['duration_info']['package_hours'] ?? null;
    $serviceType = $pricing['service_type'] ?? 'point_to_point';

    // Get discount/adjustment details
    $hasDiscount = $pricing['has_discount'] ?? false;
    $originalAmountSource = $pricing['original_amount'] ?? $totalAmountSource;
    $originalAmountLKR = $originalAmountSource;
    $discountAmountLKR = $pricing['discount_amount'] ?? 0;
    $discountPercentage = $pricing['discount_percentage'] ?? 0;
    $savingsDisplay = $pricing['savings_display'] ?? null;

    // Get return trip pricing details (for ride_now with return)
    $isReturnTrip = $pricing['is_return_trip'] ?? false;
    $returnTripDetails = $pricing['return_trip_details'] ?? null;
    $oneWayAmountLKR = $pricing['one_way_amount'] ?? null;
    $returnAmountLKR = $pricing['return_amount'] ?? null;
    $returnDiscountPercentage = $returnTripDetails['discount_percentage'] ?? 0;
    $returnDiscountAmountLKR = $returnTripDetails['discount_amount'] ?? 0;
    $returnRuleLabel = $returnTripDetails['rule_label'] ?? null;

    // Determine service type flags
    $isPackageService = in_array($serviceType, ['wedding_hire', 'airport_transfers']);
    $isWeddingPackage = $serviceType === 'wedding_hire' && $packageHours;
    $isOneDay = $durationDays === 1;
    $isRideNow = $serviceType === 'ride_now';

    // IMPORTANT: BookingFlowService returns TOTAL PACKAGE AMOUNT, not per-day rate
    // Only calculate per-day rate for display purposes in multi-day non-package services
    $perDayRateSource = !$isPackageService && $durationDays > 1 ? $totalAmountSource / $durationDays : $totalAmountSource;
    $originalPerDayRateSource = !$isPackageService && $durationDays > 1 ? $originalAmountSource / $durationDays : $originalAmountSource;
    $perDayRateLKR = $perDayRateSource;
    $originalPerDayRateLKR = $originalPerDayRateSource;

    // Convert only when the selected display currency differs from the price currency.
    $selectedCurrency = getSelectedCurrency();
    $convertPricingAmount = fn ($amount) => app(\App\Services\CurrencyService::class)
        ->convert((float) $amount, $pricingCurrency, $selectedCurrency);
    $totalAmountConverted = $convertPricingAmount($totalAmountSource);
    $originalAmountConverted = $convertPricingAmount($originalAmountSource);
    $perDayRateConverted = $convertPricingAmount($perDayRateSource);
    $originalPerDayConverted = $convertPricingAmount($originalPerDayRateSource);
    $discountAmountConverted = $convertPricingAmount($discountAmountLKR);
    $currencySymbol = getCurrencySymbol();
    $currencyDigits = app(\App\Services\CurrencyService::class)->fractionDigits(getSelectedCurrency());

    // Convert return trip amounts if applicable
    $oneWayAmountConverted = $oneWayAmountLKR ? $convertPricingAmount($oneWayAmountLKR) : null;
    $returnAmountConverted = $returnAmountLKR ? $convertPricingAmount($returnAmountLKR) : null;
    $returnDiscountAmountConverted = $returnDiscountAmountLKR ? $convertPricingAmount($returnDiscountAmountLKR) : null;
@endphp

<!-- Vehicle Card -->
<div class="vehicle-card modern-card h-100 {{ $showQuotationButton ? 'vehicle-card--quotation' : '' }} {{ $isRecommended ? 'recommended-vehicle' : '' }} {{ is_theme('theme-02') ? 't2-vehicle-card' : theme_class('vehicle-card') }}"
    data-vehicle-group="{{ $vehicle['id'] }}" data-price="{{ $hasPricing ? ($pricing['base_amount'] ?? 0) : '' }}"
    data-name="{{ $vehicle['name'] ?? 'Unknown Vehicle' }}">

    <!-- Vehicle Image -->
    <div class="vehicle-image-container">
        <img src="{{ $mainImage }}" alt="{{ $vehicle['name'] ?? 'Unknown Vehicle' }}" class="vehicle-img"
            loading="lazy">

        @if ($showImageGallery && $galleryImages->isNotEmpty())
            <button type="button" class="vehicle-gallery-trigger" data-images="{{ $galleryImages->toJson() }}"
                data-title="{{ $vehicle['name'] ?? 'Vehicle' }}" aria-label="View photos of {{ $vehicle['name'] ?? 'vehicle' }}">
                <i class="bi bi-images" aria-hidden="true"></i>
            </button>
            <div class="vehicle-gallery-hint" aria-hidden="true">Click to view images</div>
        @endif

        @if ($showPublicPrice && $hasDiscount && $discountPercentage > 0)
            <span class="discount-badge">
                {{ round($discountPercentage) }}% OFF
            </span>
        @endif
        <!-- Category Badge -->
        @if (isset($vehicle['category']['name']['name']))
            <span class="category-badge">{{ $vehicle['category']['name']['name'] }}</span>
        @endif

        <!-- Capacity details stay readable without consuming card-body space. -->
        @if (
                !empty($vehicle['passengers_count']) ||
                !empty($vehicle['seating_capacity']) ||
                !empty($vehicle['no_of_doors']) ||
                !empty($vehicle['transmission']['name']) ||
                !empty($vehicle['fuel_type']['name']) ||
                !empty($vehicle['hand_luggages'])
            )
            <div class="vehicle-specs">
                <div class="spec-item">

                    @if (!empty($vehicle['passengers_count']))
                        <i class="bi bi-people-fill"></i>
                        <span>{{ $vehicle['passengers_count'] }}</span>
                    @elseif (!empty($vehicle['seating_capacity']))
                        <i class="bi bi-people-fill"></i>
                        <span>{{ $vehicle['seating_capacity'] }} Seats</span>
                    @endif

                    @if (!empty($vehicle['no_of_doors']))
                        <i class="bi bi-door-open-fill"></i>
                        <span>{{ $vehicle['no_of_doors'] }} Doors</span>
                    @endif

                    @if (!empty($vehicle['transmission']['name']))
                        <i class="bi bi-gear-fill"></i>
                        <span>{{ $vehicle['transmission']['name'] }}</span>
                    @endif

                    @if (!empty($vehicle['fuel_type']['name']))
                        <i class="bi bi-fuel-pump-fill"></i>
                        <span>{{ $vehicle['fuel_type']['name'] }}</span>
                    @endif

                    @if (!empty($vehicle['hand_luggages']))
                        <i class="bi bi-suitcase-fill"></i>
                        <span>{{ $vehicle['hand_luggages'] }}</span>
                    @endif

                </div>
            </div>
        @endif
    </div>

    <!-- Vehicle Info -->
    <div class="vehicle-card-content">
        <!-- Vehicle Name -->
        <h5 class="vehicle-name">{{ $vehicle['name'] ?? 'Unknown Vehicle' }}</h5>

        <!-- Enhanced Pricing Section -->
        <div class="vehicle-card-price-slot">
            @if ($showPublicPrice)
                <div class="price-display">



                    @if ($isWeddingPackage)
                        <!-- Wedding Package Pricing - Use total amount directly -->
                        @if ($hasDiscount && $originalAmountLKR > $totalAmountLKR)
                            <div class="original-price-display">
                                <del class="original-price-strike">{{ $currencySymbol }}
                                    {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                            </div>
                        @endif
                        <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                            data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                            data-package-hours="{{ $packageHours }}" data-service-type="{{ $serviceType }}"
                            data-currency="{{ $selectedCurrency }}" data-is-package="true"
                            data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                            <small class="currency-code">{{ $currencySymbol }} </small>
                            <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                            <span class="price-unit">/ {{ $packageHours }}h package</span>
                        </h4>
                    @elseif($isPackageService)
                        <!-- Airport Transfer Package Pricing - Use total amount directly -->
                        @if ($hasDiscount && $originalAmountLKR > $totalAmountLKR)
                            <div class="original-price-display">
                                <del class="original-price-strike">{{ $currencySymbol }}
                                    {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                            </div>
                        @endif
                        <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                            data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                            data-service-type="{{ $serviceType }}" data-currency="{{ $selectedCurrency }}"
                            data-is-package="true" data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                            <small class="currency-code">{{ $currencySymbol }}</small>
                            <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                            <span class="price-unit">/ transfer</span>
                        </h4>
                    @elseif($isOneDay)
                        <!-- One Day Pricing - Use total amount directly -->
                        @if ($hasDiscount && $originalAmountLKR > $totalAmountLKR)
                            <div class="original-price-display">
                                <del class="original-price-strike">{{ $currencySymbol }}
                                    {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                            </div>
                        @endif
                        <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                            data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                            data-duration="{{ $durationDays }}" data-currency="{{ $selectedCurrency }}" data-is-package="false"
                            data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                            <small class="currency-code">{{ $currencySymbol }}</small>
                            <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                        </h4>
                        @if (!$isRideNow)
                            <div class="total-price-info mt-1 text-muted small">
                                <span class="duration-label">{{ getServiceDurationLabel($serviceType, 1) }}</span>
                            </div>
                        @endif
                    @else
                        <!-- Multi-day Pricing -->
                        @if ($isRideNow)
                            <!-- Ride Now: display total price with return trip breakdown if applicable -->
                            @if ($isReturnTrip && $returnTripDetails)
                                <!-- Return Trip Pricing Breakdown -->
                                <div class="return-trip-pricing">
                                    <div class="trip-breakdown">
                                        <div class="trip-item outbound">
                                            <span class="trip-label"><i class="bi bi-arrow-right-circle"></i>
                                                Outbound</span>
                                            <span class="trip-amount">{{ $currencySymbol }}
                                                {{ number_format(max(0, $oneWayAmountConverted), $currencyDigits) }}</span>
                                        </div>
                                        <div class="trip-item return">
                                            <span class="trip-label">
                                                <i class="bi bi-arrow-left-circle"></i> Return
                                                @if ($returnDiscountPercentage > 0)
                                                    <span class="text-success fw-semibold">{{ $returnDiscountPercentage }}%
                                                        off</span>
                                                @endif
                                            </span>
                                            <span class="trip-amount">{{ $currencySymbol }}
                                                {{ number_format(max(0, $returnAmountConverted), $currencyDigits) }}</span>
                                        </div>
                                    </div>
                                    <div class="total-combined-price">
                                        {{-- <span class="total-label">Total:</span> --}}
                                        <h4 class="price-amount discounted-price" data-base-price-lkr="{{ $totalAmountLKR }}"
                                            data-one-way-lkr="{{ $oneWayAmountLKR }}" data-return-lkr="{{ $returnAmountLKR }}"
                                            data-is-return-trip="true" data-return-discount="{{ $returnDiscountPercentage }}"
                                            data-currency="{{ $selectedCurrency }}">
                                            <small class="currency-code">{{ $currencySymbol }}</small>
                                            <span
                                                class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                                        </h4>
                                    </div>
                                    @if ($returnDiscountAmountLKR > 0)
                                        <small class="text-success fw-semibold return-savings">
                                            <i class="bi bi-tag-fill"></i> You save {{ $currencySymbol }}
                                            {{ number_format(max(0, $returnDiscountAmountConverted), $currencyDigits) }} on return!
                                        </small>
                                    @endif
                                </div>
                            @else
                                <!-- Standard Ride Now: display total price only -->
                                @if ($hasDiscount && $originalAmountLKR > $totalAmountLKR)
                                    <div class="original-price-display">
                                        <del class="original-price-strike">{{ $currencySymbol }}
                                            {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                                    </div>
                                @endif
                                <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                                    data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                                    data-duration="{{ $durationDays }}" data-currency="{{ $selectedCurrency }}" data-is-package="false"
                                    data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                                    <small class="currency-code">{{ $currencySymbol }}</small>
                                    <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                                </h4>
                            @endif
                        @else
                            @php
                                $isFixedRateService = isServiceFixedRate($serviceType);
                            @endphp
                            @if ($isFixedRateService)
                                <!-- Fixed-rate service (trip-based) - show total only -->
                                @if ($hasDiscount && $originalAmountLKR > $totalAmountLKR)
                                    <div class="original-price-display">
                                        <del class="original-price-strike">{{ $currencySymbol }}
                                            {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                                    </div>
                                @endif
                                <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                                    data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                                    data-duration="{{ $durationDays }}" data-currency="{{ $selectedCurrency }}" data-is-package="false"
                                    data-service-type="{{ $serviceType }}" data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                                    <small class="currency-code">{{ $currencySymbol }}</small>
                                    <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                                </h4>
                                <div class="total-price-info mt-1 text-muted small">
                                    <span class="duration-label">{{ getServiceDurationLabel($serviceType, $durationDays) }}</span>
                                </div>
                            @else
                                <!-- Show calculated per-day rate for multi-day rentals -->
                                @if ($hasDiscount && $originalPerDayRateLKR > $perDayRateLKR)
                                    <div class="original-price-display">
                                        <del class="original-total-strike me-1">{{ $currencySymbol }}
                                            {{ number_format(max(0, $originalAmountConverted), $currencyDigits) }}</del>
                                        {{-- <del class="original-price-strike">{{ $currencySymbol }} {{ number_format(floor(max(0,
                                            $originalPerDayConverted)), 0) }}/day</del> --}}
                                    </div>
                                @endif
                                <h4 class="price-amount{{ $hasDiscount ? ' discounted-price' : '' }}"
                                    data-base-price-lkr="{{ $totalAmountLKR }}" data-original-price-lkr="{{ $originalAmountLKR }}"
                                    data-per-day-lkr="{{ round($perDayRateLKR, 2) }}" data-duration="{{ $durationDays }}"
                                    data-currency="{{ $selectedCurrency }}" data-is-package="false"
                                    data-has-discount="{{ $hasDiscount ? 'true' : 'false' }}">
                                    <small class="currency-code">{{ $currencySymbol }}</small>
                                    <span class="price-value">{{ number_format(max(0, $totalAmountConverted), $currencyDigits) }}</span>
                                    <span class="price-unit">({{ getServiceDurationLabel($serviceType, $durationDays) }})</span>
                                </h4>
                            @endif
                        @endif
                    @endif

                    {{-- Show savings info only for actual discounts --}}
                    @if ($hasDiscount && $discountAmountLKR > 0)
                        <small class="text-success fw-semibold">
                            <i class="bi bi-tag-fill"></i> You save
                            {{ $currencySymbol }} {{ number_format(max(0, $discountAmountConverted), $currencyDigits) }}
                        </small>
                    @endif

                    @if (isset($enhancedPricing['savings']) && !empty($enhancedPricing['savings']) && !$hasDiscount)
                        <small class="text-success">
                            <i class="bi bi-tag-fill"></i> Save {{ $enhancedPricing['savings']['amount'] ?? '0' }}
                        </small>
                    @endif
                </div>
            @endif
        </div>

        <!-- Vehicle Amenities & Additional Info -->
        <div class="vehicle-card-amenities-slot">
            @if ($showPublicPrice && ($vehicle['show_vehicle_refundable_deposit'] ?? false) && isset($vehicle['refundable_deposit']))
                <div class="vehicle-amenities">
                    @if (isset($vehicle['refundable_deposit']) && $vehicle['refundable_deposit'] > 0)
                        <span class="amenity-badge">
                            <i class="bi bi-shield-check"></i> Refundable security deposit:
                            {{ formatPrice((float) $vehicle['refundable_deposit']) }}
                        </span>
                    @endif
                </div>
            @endif
        </div>

        <!-- Distance/KM Details Row -->
        @php
            $distanceDetails = $pricing['distance_details'] ?? [];
            $durationInfo = $pricing['duration_info'] ?? [];
            $durationDays = $durationInfo['days'] ?? 1;

            $hasFreeKmPerDay = isset($distanceDetails['free_km_per_day']) && $distanceDetails['free_km_per_day'] > 0;
            $hasFreeKmPerPackage =
                isset($distanceDetails['free_km_per_package']) && $distanceDetails['free_km_per_package'] > 0;
            $hasAllowedKm = isset($distanceDetails['allowed_total_km']) && $distanceDetails['allowed_total_km'] > 0;
            $hasExtraKmPrice = isset($distanceDetails['extra_km_price']) && (float) $distanceDetails['extra_km_price'] > 0;
            $hasExtraHourPrice =
                $serviceType === 'day_rental' &&
                isset($distanceDetails['extra_hour_price']) &&
                $distanceDetails['extra_hour_price'] > 0;
            $extraHourLabel = $distanceDetails['extra_hour_label'] ?? 'Extra Hour Rate';
            $showDistanceDetails =
                $showPublicPrice &&
                ($hasFreeKmPerDay || $hasFreeKmPerPackage || $hasAllowedKm || $hasExtraKmPrice || $hasExtraHourPrice);

            // Check if we have journey duration and the service supports time-based durations
            $journeyDurationSeconds = $distanceDetails['journey_duration_seconds'] ?? null;
            $servicePricingMode = $serviceType->pricing_mode ?? ($serviceType['pricing_mode'] ?? null);
            $showDurationDetails =
                $showPublicPrice && $journeyDurationSeconds && $journeyDurationSeconds > 0 && $servicePricingMode !== 'day';

            // Define perDayKm from distance details
            $perDayKm = $distanceDetails['free_km_per_day'] ?? null;

        @endphp

        <div class="vehicle-card-details-slot">
            @if ($showDistanceDetails || $showDurationDetails)
                <div class="pricing-details">
                    {{-- Show free KM per day for daily rentals --}}
                    @if ($perDayKm && !$hasFreeKmPerPackage)
                        <small class="pricing-detail-item">
                            <i class="bi bi-speedometer2"></i>
                            {{ number_format($perDayKm, 0) }} km/day
                            @if ($durationDays > 1 && $hasAllowedKm)
                                <span class="text-muted">({{ number_format($distanceDetails['allowed_total_km'], 0) }} km
                                    total)</span>
                            @endif
                        </small>
                    @elseif ($hasFreeKmPerPackage)
                        {{-- Show free KM per package for package-based services --}}
                        <small class="pricing-detail-item">
                            <i class="bi bi-speedometer2"></i>
                            {{ number_format($distanceDetails['free_km_per_package'], 0) }} km included
                        </small>
                    @endif

                    {{-- Explicit included/allowed total KM (show when available) --}}
                    @if ($hasAllowedKm && !$hasFreeKmPerDay && !$hasFreeKmPerPackage)
                        <small class="pricing-detail-item">
                            <i class="bi bi-check2-circle"></i>
                            <strong>Included:</strong> {{ number_format($distanceDetails['allowed_total_km'], 0) }} km
                        </small>
                    @endif

                    @if ($hasExtraKmPrice)
                        <small class="pricing-detail-item">
                            <i class="bi bi-lightning-fill"></i> Extra:
                            <small class="currency-code">{{ getCurrencySymbol() }}</small>
                            {{ number_format(max(0, (float) $distanceDetails['extra_km_price']), 2) }}/km
                        </small>
                    @endif

                    @if ($hasExtraHourPrice)
                        <small class="pricing-detail-item">
                            <i class="bi bi-clock-fill"></i> {{ $extraHourLabel }}:
                            <small class="currency-code">{{ getCurrencySymbol() }}</small>
                            {{ number_format(max(0, (float) $distanceDetails['extra_hour_price']), $currencyDigits) }}/hour
                        </small>
                    @endif

                    {{-- Show journey duration --}}
                    {{-- @if ($showDurationDetails)
                    <small class="pricing-detail-item">
                        <i class="bi bi-clock"></i>
                        {{ gmdate('H:i', $journeyDurationSeconds) }} estimated
                    </small>
                    @endif --}}
                </div>
            @endif
        </div>

        <!-- Service Features (if any) -->
        <div class="vehicle-card-features-slot">
            @if (!empty($serviceFeatures))
                <div class="service-features mb-2">
                    @foreach (array_slice($serviceFeatures, 0, 3) as $feature)
                        <span class="feature-badge">
                            <i class="bi bi-check-circle"></i> {{ $feature }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Action Buttons -->
        <div class="vehicle-actions mt-1">
            
            @if ($canAddToCart)
                @if ($showBookNow && $searchId)
                    <!-- Book Now Button (Primary in Search Results) -->
                    <button type="button" class="btn btn-primary w-100 mb-2 book-now-btn" data-group-id="{{ $vehicle['id'] }}"
                        data-search-id="{{ $searchId }}" data-search-context-id="{{ $searchContextId }}" data-group-name="{{ $vehicle['name'] ?? 'Vehicle' }}"
                        data-base-price="{{ $pricing['base_amount'] ?? 0 }}" data-currency="{{ $pricing['currency'] ?? $pricingCurrency }}"
                        data-service-type="{{ $pricing['service_type'] ?? 'point_to_point' }}">
                        <i class="bi bi-calendar-check"></i> Book Now
                    </button>

                    <!-- Add to Cart as Secondary Option -->
                    <button type="button" class="btn btn-outline-primary w-100 add-to-cart-btn"
                        data-group-id="{{ $vehicle['id'] }}" data-search-id="{{ $searchId }}" data-search-context-id="{{ $searchContextId }}"
                        data-group-name="{{ $vehicle['name'] ?? 'Vehicle' }}"
                        data-base-price="{{ $pricing['base_amount'] ?? 0 }}" data-currency="{{ $pricing['currency'] ?? $pricingCurrency }}"
                        data-service-type="{{ $pricing['service_type'] ?? 'point_to_point' }}">
                        <i class="bi bi-cart-plus"></i> Add to Cart
                    </button>
                @else
                    <!-- Add to Cart Primary (for landing/featured pages) -->
                    <button type="button" class="btn btn-primary w-100 mb-2 add-to-cart-btn"
                        data-group-id="{{ $vehicle['id'] }}" data-search-id="{{ $searchId }}" data-search-context-id="{{ $searchContextId }}"
                        data-group-name="{{ $vehicle['name'] ?? 'Vehicle' }}"
                        data-base-price="{{ $pricing['base_amount'] ?? 0 }}" data-currency="{{ $pricing['currency'] ?? $pricingCurrency }}"
                        data-service-type="{{ $pricing['service_type'] ?? 'point_to_point' }}">
                        <i class="bi bi-cart-plus"></i> Add to Cart
                    </button>
                @endif

                @if ($showViewDetails)
                    <a href="{{ route('vehicle.details.seo', array_filter(['vehicleSlug' => $vehicle['seo_slug'] ?? (\Illuminate\Support\Str::slug($vehicle['name'] ?? 'vehicle') ?: (string) $vehicle['id']), 'id' => $vehicle['id'], 'search' => $searchId ?: null])) }}"
                        class="btn btn-outline-secondary btn-sm w-100">
                        <i class="bi bi-eye"></i> View Details
                    </a>
                @endif
            @elseif($showQuotationButton)
                <!-- Request Quotation Button - when booking is not allowed -->
                <button type="button" class="btn btn-warning w-100 mb-2 request-quotation-btn"
                    data-group-id="{{ $vehicle['id'] }}" data-group-name="{{ $vehicle['name'] ?? 'Vehicle' }}"
                    data-search-id="{{ $searchId }}" data-search-context-id="{{ $searchContextId }}" data-bs-toggle="modal" data-bs-target="#requestQuotationModal">
 <i class="bi bi-calculator"></i> Request a Quote
                </button>
                <p class="text-muted small mb-0 text-center">
                    <i class="bi bi-info-circle"></i>
                    @if (!$hasPricing)
                        Price on request
                    @elseif (!$isGroupActive)
                        Currently unavailable
                    @elseif ($isInquiryOnly || $serviceRequiresInquiry)
                        Inquiry required
                    @elseif (!$hasAvailableVehicles)
                        All vehicles booked
                    @else
                        Contact us for booking
                    @endif
                </p>

                @if ($showViewDetails)
                    <a href="{{ route('vehicle.details.seo', array_filter(['vehicleSlug' => $vehicle['seo_slug'] ?? (\Illuminate\Support\Str::slug($vehicle['name'] ?? 'vehicle') ?: (string) $vehicle['id']), 'id' => $vehicle['id'], 'search' => $searchId ?: null])) }}"
                        class="btn btn-outline-secondary btn-sm w-100 mt-2">
                        <i class="bi bi-eye"></i> View Details
                    </a>
                @endif
            @else
                <button type="button" class="btn btn-secondary w-100" disabled>
                    <i class="bi bi-exclamation-circle"></i> Not Available
                </button>
            @endif
            @if ($searchId && filter_var($settings['enable_whatsapp_quote_requests'] ?? false, FILTER_VALIDATE_BOOLEAN) && preg_replace('/[^0-9]/', '', $settings['company_whatsapp'] ?? $settings['footer_whatsapp_number'] ?? $settings['company_phone'] ?? '') !== '')
                <a class="btn btn-success w-100 mb-2 whatsapp-quote-card-btn" href="#" target="_blank" rel="noopener" data-vehicle="{{ $vehicle['name'] ?? 'Vehicle' }}">
                    <i class="bi bi-whatsapp"></i> Request a Quote on WhatsApp
                </a>
            @endif
        </div>
    </div>
</div>

@if ($showImageGallery)
    @once('vehicle-gallery-modal')
        <div class="modal fade" id="vehicleGalleryModal" tabindex="-1" aria-labelledby="vehicleGalleryTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content vehicle-gallery-content">
                    <div class="modal-body p-0">
                        <div class="vehicle-gallery-stage">
                            <h5 class="vehicle-gallery-title" id="vehicleGalleryTitle"></h5>
                            <button type="button" class="vehicle-gallery-close" data-bs-dismiss="modal" aria-label="Close"><i class="bi bi-x-lg"></i></button>
                            <button type="button" class="vehicle-gallery-nav vehicle-gallery-prev" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
                            <img class="vehicle-gallery-image" alt="{{ $vehicle['name'] ?? $vehicle->name ?? 'Vehicle' }} photo">
                            <button type="button" class="vehicle-gallery-nav vehicle-gallery-next" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
                            <div class="vehicle-gallery-count" aria-live="polite"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @push('styles')
            <style>
                .vehicle-gallery-trigger{position:absolute;right:16px;bottom:14px;z-index:3;display:grid;place-items:center;width:28px;height:28px;padding:0;border:0;background:transparent;color:#fff;font-size:18px;filter:drop-shadow(0 1px 3px #000c);cursor:pointer}
                .vehicle-gallery-hint{position:absolute;inset:0;z-index:2;display:grid;place-items:center;background:#0008;color:#fff;font-size:14px;font-weight:700;opacity:0;pointer-events:none;transition:opacity .15s}
                .vehicle-image-container:hover .vehicle-gallery-hint,.vehicle-image-container:focus-within .vehicle-gallery-hint{opacity:1}
                .vehicle-gallery-content{width:100vw;height:100dvh;min-height:100dvh;background:transparent;border:0;box-shadow:none}
                body.vehicle-gallery-open .modal-backdrop.show{background:rgba(15,20,30,.34);backdrop-filter:blur(12px) saturate(120%);-webkit-backdrop-filter:blur(12px) saturate(120%);opacity:1}
                #vehicleGalleryModal .modal-dialog{width:100vw;height:100dvh;min-height:100dvh;max-width:none;margin:0}
                #vehicleGalleryModal .modal-body{display:grid;place-items:center;min-height:0;overflow:hidden}
                .vehicle-gallery-stage{position:relative;display:grid;place-items:center;width:100vw;height:100dvh;overflow:hidden;background:radial-gradient(ellipse at center,#ffffff18 0%,#dce6f018 38%,#11182766 100%);backdrop-filter:blur(22px) saturate(135%);-webkit-backdrop-filter:blur(22px) saturate(135%)}
                .vehicle-gallery-image{display:block;width:auto;height:auto;max-width:100vw;max-height:100dvh;object-fit:contain}
                .vehicle-gallery-title,.vehicle-gallery-count,.vehicle-gallery-close,.vehicle-gallery-nav{position:absolute;z-index:1;color:#fff;background:#171a1dcc;border:1px solid #ffffff55;backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);box-shadow:0 4px 18px #0004}
                body.theme-theme-04 #vehicleGalleryModal :is(.vehicle-gallery-title,.vehicle-gallery-count,.vehicle-gallery-close,.vehicle-gallery-nav){color:#fff}
                .vehicle-gallery-title{top:14px;right:58px;margin:0;padding:9px 14px;border-radius:18px;font-size:15px}
                .vehicle-gallery-close{top:14px;right:14px;display:grid;place-items:center;width:36px;height:36px;border-radius:50%}
                .vehicle-gallery-nav{top:50%;transform:translateY(-50%);display:grid;place-items:center;width:44px;height:44px;border-radius:50%;font-size:20px}
                .vehicle-gallery-prev{left:14px}.vehicle-gallery-next{right:14px}
                .vehicle-gallery-count{bottom:14px;padding:6px 12px;border-radius:18px;font-size:13px}
                @media(max-width:575px){.vehicle-gallery-nav{width:38px;height:38px}.vehicle-gallery-prev{left:6px}.vehicle-gallery-next{right:6px}}
            </style>
        @endpush
        @push('scripts')
            <script>
                (()=>{const modal=document.getElementById('vehicleGalleryModal'),img=modal.querySelector('.vehicle-gallery-image'),title=modal.querySelector('#vehicleGalleryTitle'),count=modal.querySelector('.vehicle-gallery-count');document.body.append(modal);modal.addEventListener('show.bs.modal',()=>document.body.classList.add('vehicle-gallery-open'));modal.addEventListener('hidden.bs.modal',()=>document.body.classList.remove('vehicle-gallery-open'));let images=[],index=0;const show=()=>{img.src=images[index];img.alt=`${title.textContent} photo ${index+1}`;count.textContent=`${index+1} / ${images.length}`};document.addEventListener('click',e=>{const trigger=e.target.closest('.vehicle-gallery-trigger')||e.target.closest('.vehicle-image-container')?.querySelector('.vehicle-gallery-trigger');if(trigger){images=JSON.parse(trigger.dataset.images);index=0;title.textContent=trigger.dataset.title;show();bootstrap.Modal.getOrCreateInstance(modal).show()}});modal.querySelector('.vehicle-gallery-prev').addEventListener('click',()=>{index=(index+images.length-1)%images.length;show()});modal.querySelector('.vehicle-gallery-next').addEventListener('click',()=>{index=(index+1)%images.length;show()})})();
            </script>
        @endpush
    @endonce
@endif

@once
    @push('styles')
        <style>
            :root {
                --primary-color: #BF2629;
                --black-color: #717171;
                --white-color: #ffffff;
                --border-color: #e0e0e0;
                --success-color: #28a745;
                --danger-color: #dc3545;
                --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.08);
                --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.12);
                --shadow-lg: 0 8px 24px rgba(0, 0, 0, 0.15);
            }

            /* ==================== VEHICLE CARD ==================== */
            .vehicle-card {
                background: var(--white-color);
                border-radius: 16px;
                overflow: hidden;
                box-shadow: var(--shadow-sm);
                transition: all 0.3s ease;
                display: flex;
                flex-direction: column;
            }

            .vehicle-card:hover {
                box-shadow: var(--shadow-lg);
                transform: translateY(-4px);
            }

            /* Vehicle Image */
            .vehicle-image-container {
                position: relative;
                height: 200px;
                overflow: hidden;
                background: #f5f5f5;
            }

            .vehicle-img {
                width: 100%;
                height: 100%;
                object-fit: cover;
                transition: transform 0.3s ease;
            }

            .vehicle-card:hover .vehicle-img {
                transform: scale(1.05);
            }

            /* Badges */
            .availability-badge {
                position: absolute;
                top: 12px;
                right: 12px;
                padding: 6px 12px;
                border-radius: 20px;
                font-size: 12px;
                font-weight: 600;
                display: flex;
                align-items: center;
                gap: 5px;
                backdrop-filter: blur(10px);
            }

            .availability-badge.available {
                background: rgba(40, 167, 69, 0.95);
                color: white;
            }

            .availability-badge.quotation {
                background: rgba(255, 193, 7, 0.95);
                color: #212529;
            }

            .availability-badge.unavailable {
                background: rgba(220, 53, 69, 0.95);
                color: white;
            }

            .category-badge {
                position: absolute;
                top: 12px;
                left: 12px;
                padding: 6px 14px;
                border-radius: 20px;
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                background: rgba(191, 38, 41, 0.95);
                color: white;
                backdrop-filter: blur(10px);
            }

            .discount-badge {
                position: absolute;
                top: 12px;
                right: 12px;
                padding: 0 10px;
                border-radius: 20px;
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
                background: #28a745;
                color: white;
                backdrop-filter: blur(10px);
            }

            /* Vehicle Content */
            .vehicle-card-content {
                padding: 20px;
                display: grid !important;
                grid-template-rows: 38px 92px 38px 34px 40px minmax(86px, auto);
                flex-grow: 1;
            }

            .vehicle-card-price-slot,
            .vehicle-card-amenities-slot,
            .vehicle-card-details-slot,
            .vehicle-card-features-slot {
                min-width: 0;
            }

            .vehicle-card-price-slot {
                display: flex;
                align-items: center;
                justify-content: center;
            }

            .vehicle-card-price-slot .price-display {
                width: 100%;
            }

            .vehicle-name {
                font-size: 18px;
                font-weight: 700;
                color: #333;
                margin-bottom: 16px;
                line-height: 1.3;
                min-height: 48px;
            }

            .spec-item {
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                color: var(--black-color);
            }

            .spec-item i {
                color: var(--primary-color);
                font-size: 12px;
                flex-shrink: 0;
            }

            .vehicle-card .vehicle-image-container>.vehicle-specs {
                position: absolute !important;
                z-index: 4;
                bottom: 12px;
                left: 12px;
                width: auto;
                max-width: calc(100% - 24px);
                margin: 0 !important;
                padding: 7px 10px !important;
                border: 1px solid rgba(255, 255, 255, 0.22) !important;
                border-radius: 20px;
                background: rgba(17, 24, 39, 0.74);
                backdrop-filter: blur(10px);
                -webkit-backdrop-filter: blur(10px);
            }

            .vehicle-card .vehicle-image-container>.vehicle-specs .spec-item,
            .vehicle-card .vehicle-image-container>.vehicle-specs .spec-item i,
            .vehicle-card .vehicle-image-container>.vehicle-specs .spec-item span {
                color: #fff !important;
            }

            /* Inclusions */
            .vehicle-inclusions {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
                margin-bottom: 16px;
            }

            .inclusion-badge {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                padding: 5px 10px;
                background: #f0f9ff;
                color: #0369a1;
                border-radius: 6px;
                font-size: 12px;
                font-weight: 600;
            }

            /* Pricing */
            .vehicle-pricing {
                margin-top: auto;
                padding-top: 5px;
                border-top: 2px solid #f0f0f0;
            }

            .price-display {
                text-align: center;
            }

            .price-label {
                display: block;
                font-size: 12px;
                color: var(--black-color);
                text-transform: uppercase;
                letter-spacing: 0.5px;
                margin-bottom: 4px;
            }

            .price-amount {
                font-size: 28px;
                font-weight: 800;
                color: var(--primary-color);
                margin: 0;
                line-height: 1;
            }

            /* Currency code styling - non-bold, neutral color */
            .currency-code {
                color: var(--black-color);
                font-weight: 500;
                display: inline-block;
                margin-right: 6px;
                font-size: 0.92em;
            }

            .price-unit {
                /* display: block; */
                font-size: 12px;
                color: var(--black-color);
                margin-bottom: 8px;
            }

            /* Total Price Info (Secondary Display) */
            .total-price-info {
                padding: 8px;
                background: #f9f9f9;
                border-radius: 6px;
                font-size: 13px;
                border: 1px solid #e0e0e0;
            }

            .total-label {
                color: var(--black-color);
                font-weight: 600;
            }

            .duration-label {
                color: var(--black-color);
                font-size: 12px;
                margin-left: 4px;
            }

            /* Action Buttons */
            .vehicle-actions {
                margin-top: auto !important;
                align-self: end;
            }

            .vehicle-actions .btn {
                font-weight: 600;
                padding: 10px 16px;
                border-radius: 8px;
                font-size: 14px;
                transition: all 0.3s ease;
            }

            .vehicle-actions .btn-primary {
                background: var(--primary-color);
                border-color: var(--primary-color);
            }

            .vehicle-actions .btn-primary:hover {
                background: #a01f22;
                border-color: #a01f22;
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(191, 38, 41, 0.3);
            }

            .vehicle-actions .btn-success {
                background: var(--success-color);
                border-color: var(--success-color);
            }

            .vehicle-actions .btn-success:hover {
                background: #218838;
                border-color: #1e7e34;
                transform: translateY(-2px);
                box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
            }

            .vehicle-actions .btn-outline-primary {
                color: var(--primary-color);
                border-color: var(--primary-color);
            }

            .vehicle-actions .btn-outline-primary:hover {
                background: var(--primary-color);
                border-color: var(--primary-color);
                color: white;
            }

            /* Recommended Vehicle Badge */
            .recommended-badge {
                position: absolute;
                top: 12px;
                left: 50%;
                transform: translateX(-50%);
                padding: 8px 16px;
                border-radius: 25px;
                font-size: 12px;
                font-weight: 700;
                text-transform: uppercase;
                background: linear-gradient(135deg, #ffd700, #ffed4e);
                color: #333;
                border: 2px solid #ffd700;
                box-shadow: 0 4px 12px rgba(255, 215, 0, 0.3);
                animation: pulse 2s infinite;
                z-index: 5;
            }

            @keyframes pulse {
                0% {
                    transform: translateX(-50%) scale(1);
                }

                50% {
                    transform: translateX(-50%) scale(1.05);
                }

                100% {
                    transform: translateX(-50%) scale(1);
                }
            }

            /* Recommended Vehicle Card Styling */
            .recommended-vehicle {
                border: 3px solid #ffd700;
                box-shadow: 0 8px 25px rgba(255, 215, 0, 0.2);
                position: relative;
            }

            .recommended-vehicle::before {
                content: '';
                position: absolute;
                top: -3px;
                left: -3px;
                right: -3px;
                bottom: -3px;
                background: linear-gradient(45deg, #ffd700, #ffed4e, #ffd700);
                border-radius: 19px;
                z-index: -1;
                animation: glow 3s ease-in-out infinite alternate;
            }

            @keyframes glow {
                from {
                    opacity: 0.5;
                }

                to {
                    opacity: 0.8;
                }
            }

            .service-features {
                display: flex;
                flex-wrap: wrap;
            }

            .feature-badge {
                display: inline-flex;
                align-items: center;
                padding: 0 8px;
                gap: 1px 4px;
                font-size: 11px;
                font-weight: 600;
            }

            .feature-badge i {
                font-size: 10px;
                color: #28a745;
            }

            /* Enhanced Pricing Display */
            .savings-info {
                padding: 4px 8px;
                background: rgba(40, 167, 69, 0.1);
                border-radius: 8px;
                display: inline-block;
            }

            .savings-info small {
                font-weight: 600;
                letter-spacing: 0.3px;
            }

            .original-price {
                text-align: center;
                font-size: 14px;
                margin-bottom: 4px;
            }

            .original-price s {
                color: #999;
                font-weight: 500;
            }

            /* Price with discount highlight */
            .price-amount[data-has-discount="true"] {
                color: var(--success-color);
            }

            .price-amount[data-has-discount="true"]::after {
                content: '';
                display: block;
                width: 100%;
                height: 3px;
                background: linear-gradient(90deg, transparent, var(--success-color), transparent);
                margin-top: 4px;
                border-radius: 2px;
            }

            /* Enhanced Hover Effects for Service-Aware Cards */
            .recommended-vehicle:hover {
                transform: translateY(-6px);
                box-shadow: 0 12px 35px rgba(255, 215, 0, 0.3);
            }

            /* Better mobile experience for service features */
            @media (max-width: 767px) {

                .vehicle-card-content {
                    grid-template-rows: 42px 100px 40px 38px 44px minmax(86px, auto);
                }

                .recommended-badge {
                    font-size: 10px;
                    padding: 6px 12px;
                }

                .vehicle-image-container {
                    height: 180px;
                }

                .vehicle-name {
                    min-height: auto;
                    font-size: 16px;
                }

                .price-amount {
                    font-size: 24px;
                }
            }

            /* Vehicle Amenities Section */
            .vehicle-amenities {
                display: flex;
                flex-wrap: wrap;
                gap: 6px;
                margin: 0;
                padding-top: 6px;
                border-top: 1px solid #f0f0f0;
            }

            .amenity-badge {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                padding: 4px 8px;
                background: #f5f5f5;
                color: #555;
                border-radius: 8px;
                font-size: 11px;
                font-weight: 600;
            }

            .amenity-badge i {
                font-size: 12px;
                color: var(--primary-color);
            }

            /* Pricing Details Row */
            .pricing-details {
                display: flex;
                flex-wrap: wrap;
                gap: 0;
                margin: 0;
                padding: 0 8px;
                background: #f9f9f9;
                border-radius: 10px;
            }

            .pricing-detail-item {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                color: #666;
                font-weight: 500;
            }

            .pricing-detail-item i {
                color: var(--primary-color);
                font-size: 12px;
            }

            /* Availability Indicator */
            .availability-indicator {
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 6px;
                margin: 8px 0;
                background: #f0f9f7;
                border-radius: 6px;
            }

            .availability-indicator i {
                color: var(--primary-color);
                margin-right: 4px;
            }

            /* Return Trip Pricing Styles */
            .return-trip-pricing {
                background: linear-gradient(135deg, #f8f9fa 0%, #e9f5f2 100%);
                border-radius: 12px;
                padding: 12px;
                margin-top: 8px;
            }

            .trip-breakdown {
                display: flex;
                flex-direction: column;
                gap: 8px;
                margin-bottom: 12px;
            }

            .trip-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 6px 8px;
                background: white;
                border-radius: 6px;
                font-size: 13px;
            }

            .trip-item.outbound {
                border-left: 3px solid var(--primary-color);
            }

            .trip-item.return {
                border-left: 3px solid #28a745;
            }

            .trip-label {
                display: flex;
                align-items: center;
                gap: 6px;
                color: #555;
                font-weight: 500;
            }

            .trip-label i {
                font-size: 14px;
            }

            .trip-item.outbound .trip-label i {
                color: var(--primary-color);
            }

            .trip-item.return .trip-label i {
                color: #28a745;
            }

            .trip-amount {
                font-weight: 600;
                color: #333;
            }

            .return-discount-badge {
                background: #28a745;
                color: white;
                font-size: 10px;
                padding: 2px 6px;
                border-radius: 10px;
                font-weight: 600;
            }

            .total-combined-price {
                display: flex;
                align-items: center;
                justify-content: center;
                padding-top: 10px;
                border-top: 1px dashed #ddd;
            }

            .total-combined-price .total-label {
                font-size: 13px;
                color: #666;
                font-weight: 500;
            }

            .total-combined-price .price-amount {
                margin: 0;
            }

            .return-savings {
                display: block;
                text-align: center;
                margin-top: 8px;
                font-size: 12px;
            }

            /* Theme 2 vehicle cards: distinct search/home presentation */
            .t2-vehicle-card.vehicle-card {
                border: 1px solid color-mix(in srgb, var(--black-color, #717171) 16%, transparent) !important;
                border-radius: 14px !important;
                background: #ffffff !important;
                box-shadow: 0 10px 28px rgba(15, 23, 42, 0.08) !important;
                padding: 10px !important;
                overflow: visible !important;
            }

            .t2-vehicle-card.vehicle-card:hover {
                transform: translateY(-6px) !important;
                border-color: color-mix(in srgb, var(--primary-color1, #BF2629) 35%, transparent) !important;
                box-shadow: 0 22px 54px rgba(15, 23, 42, 0.14) !important;
            }

            .t2-vehicle-card .vehicle-image-container {
                height: 168px !important;
                border-radius: 10px !important;
                background: color-mix(in srgb, var(--black-color, #717171) 10%, #ffffff) !important;
            }

            .t2-vehicle-card .vehicle-image-container::after {
                content: "";
                position: absolute;
                inset: auto 0 0;
                height: 52%;
                background: linear-gradient(180deg, transparent 0%, color-mix(in srgb, var(--black-color, #717171) 62%, transparent) 100%) !important;
                pointer-events: none;
            }

            .t2-vehicle-card .vehicle-card-content {
                padding: 14px 4px 2px !important;
            }

            .t2-vehicle-card .vehicle-name {
                min-height: 0 !important;
                margin-bottom: 10px !important;
                color: color-mix(in srgb, var(--black-color, #717171) 82%, #000000) !important;
                font-size: 17px !important;
                line-height: 1.25 !important;
            }

            .t2-vehicle-card .category-badge {
                left: 12px !important;
                right: auto !important;
                background: color-mix(in srgb, var(--black-color, #717171) 82%, transparent) !important;
                border-radius: 6px !important;
                padding: 4px 9px !important;
                letter-spacing: 0 !important;
            }

            .t2-vehicle-card .discount-badge {
                right: 12px !important;
                left: auto !important;
                background: var(--primary-color1, #BF2629) !important;
                border-radius: 6px !important;
            }

            .t2-vehicle-card .vehicle-specs {
                margin-bottom: 12px !important;
                padding: 0 !important;
                border-bottom: 0 !important;
            }

            .t2-vehicle-card .spec-item {
                gap: 8px !important;
                color: color-mix(in srgb, var(--black-color, #717171) 72%, #ffffff) !important;
            }

            .t2-vehicle-card .spec-item span {
                display: inline-flex !important;
                align-items: center !important;
                min-height: 24px !important;
                padding: 3px 8px !important;
                border-radius: 999px !important;
                background: color-mix(in srgb, var(--black-color, #717171) 8%, #ffffff) !important;
                color: color-mix(in srgb, var(--black-color, #717171) 72%, #111827) !important;
                font-size: 12px !important;
            }

            .t2-vehicle-card .spec-item i {
                color: var(--primary-color1, #BF2629) !important;
                font-size: 14px !important;
            }

            .t2-vehicle-card .vehicle-pricing {
                margin-top: 12px !important;
                padding: 12px !important;
                border: 1px solid color-mix(in srgb, var(--primary-color1, #BF2629) 16%, transparent) !important;
                border-radius: 10px !important;
                background: color-mix(in srgb, var(--primary-color1, #BF2629) 6%, #ffffff) !important;
            }

            .t2-vehicle-card .price-display {
                text-align: left !important;
            }

            .t2-vehicle-card .price-amount {
                color: var(--primary-color1, #BF2629) !important;
                font-size: 24px !important;
                line-height: 1.15 !important;
            }

            .t2-vehicle-card .currency-code,
            .t2-vehicle-card .price-unit {
                color: var(--black-color, #717171) !important;
            }

            .t2-vehicle-card .original-price-display del {
                color: color-mix(in srgb, var(--black-color, #717171) 62%, #ffffff) !important;
            }

            .t2-vehicle-card .pricing-details {
                gap: 6px !important;
            }

            .t2-vehicle-card .pricing-detail-item {
                background: color-mix(in srgb, var(--primary-color1, #BF2629) 8%, #ffffff) !important;
                color: var(--primary-color1, #BF2629) !important;
                border: 1px solid color-mix(in srgb, var(--primary-color1, #BF2629) 18%, transparent) !important;
            }

            .t2-vehicle-card .vehicle-actions {
                display: grid !important;
                grid-template-columns: 1fr !important;
                gap: 8px !important;
            }

            .t2-vehicle-card .vehicle-actions .btn {
                border-radius: 8px !important;
                font-size: 13px !important;
                padding: 10px 12px !important;
            }

            .t2-vehicle-card .vehicle-actions .btn-primary,
            .t2-vehicle-card .vehicle-actions .book-now-btn {
                background: var(--primary-color1, #BF2629) !important;
                border-color: var(--primary-color1, #BF2629) !important;
            }

            .t2-vehicle-card .vehicle-actions .btn-primary:hover,
            .t2-vehicle-card .vehicle-actions .book-now-btn:hover {
                background: var(--black-color, #717171) !important;
                border-color: var(--black-color, #717171) !important;
            }

            .t2-vehicle-card .vehicle-actions .btn-outline-primary,
            .t2-vehicle-card .vehicle-actions .add-to-cart-btn,
            .t2-vehicle-card .vehicle-actions .btn-outline-secondary {
                background: #ffffff !important;
                border-color: color-mix(in srgb, var(--black-color, #717171) 25%, transparent) !important;
                color: var(--black-color, #717171) !important;
            }

            .t2-vehicle-card .vehicle-actions .btn-outline-primary:hover,
            .t2-vehicle-card .vehicle-actions .add-to-cart-btn:hover,
            .t2-vehicle-card .vehicle-actions .btn-outline-secondary:hover {
                background: var(--black-color, #717171) !important;
                border-color: var(--black-color, #717171) !important;
                color: #ffffff !important;
            }

            .t2-vehicle-card .vehicle-actions .btn-warning {
                background: var(--black-color, #717171) !important;
                border-color: var(--black-color, #717171) !important;
                color: #ffffff !important;
            }

            @media (min-width: 768px) {
                .t2-vehicle-card .vehicle-actions:has(.btn:nth-child(2)) {
                    grid-template-columns: 1fr 1fr !important;
                }
            }

            /* Keep vehicle cards compact and readable on phones across every theme. */
            @media (max-width: 767px) {
                .vehicle-card .vehicle-image-container {
                    height: clamp(118px, 34vw, 154px) !important;
                    min-height: 0 !important;
                }

                .vehicle-card .vehicle-card-content {
                    display: flex !important;
                    min-height: 0 !important;
                    flex-direction: column !important;
                    gap: 6px !important;
                    padding: 9px 10px 10px !important;
                }

                .vehicle-card .vehicle-name {
                    min-height: 0 !important;
                    margin: 0 !important;
                    font-size: clamp(14px, 3.8vw, 17px) !important;
                    line-height: 1.2 !important;
                    overflow-wrap: anywhere;
                }

                .vehicle-card .vehicle-specs,
                .vehicle-card .vehicle-card-content .vehicle-specs,
                .vehicle-card .vehicle-card-content .spec-item {
                    gap: 5px !important;
                    font-size: 10px !important;
                    line-height: 1.35 !important;
                }

                .vehicle-card .vehicle-card-price-slot {
                    min-height: 0 !important;
                    padding: 3px 0 !important;
                }

                .vehicle-card .price-label,
                .vehicle-card .price-unit {
                    font-size: 10px !important;
                    line-height: 1.25 !important;
                }

                .vehicle-card .price-amount {
                    font-size: clamp(20px, 5.2vw, 24px) !important;
                    line-height: 1.1 !important;
                }

                .vehicle-card .vehicle-amenities,
                .vehicle-card .pricing-details {
                    gap: 4px !important;
                    padding: 4px 0 !important;
                    font-size: 10px !important;
                }

                .vehicle-card .amenity-badge,
                .vehicle-card .pricing-detail-item {
                    font-size: 10px !important;
                }

                .vehicle-card .vehicle-actions {
                    gap: 5px !important;
                    margin-top: 2px !important;
                }

                .vehicle-card .vehicle-actions .btn {
                    min-height: 35px !important;
                    padding: 7px 9px !important;
                    font-size: 12px !important;
                    line-height: 1.2 !important;
                }
            }

            @media (max-width: 380px) {
                .vehicle-card .vehicle-image-container {
                    height: 116px !important;
                }

                .vehicle-card .vehicle-card-content {
                    gap: 5px !important;
                    padding: 8px !important;
                }

                .vehicle-card .vehicle-name {
                    font-size: 14px !important;
                }

                .vehicle-card .vehicle-actions .btn {
                    padding-right: 6px !important;
                    padding-left: 6px !important;
                    font-size: 11px !important;
                }
            }
        </style>
    @endpush
@endonce

{{-- Include vehicle card scripts (Add to Cart, Book Now, Request Quotation handlers) --}}
{{-- Uses @once directive internally to ensure scripts are loaded only once even with multiple cards --}}
@include('components.vehicle-card-scripts')
