@extends('layouts.app')

@section('title', 'Complete Payment - ' . ($settings['site_name'] ?? $settings['brand_name'] ?? 'Company') . '')
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', ['seoOverride' => ['is_indexable' => false]])
@endpush

@section('content')
    @php
        $booking = $paymentData['booking'];
        $context = $paymentData['context'];
        $amountDue = $paymentData['amount_due'];
        $quotedItems = $context['booking_items'] ?? [];
        $selectedItemIds = $paymentData['revision_item_ids'] ?? array_column($quotedItems, 'id');
        $hasTours = collect($quotedItems)->contains(fn($item) => !empty($item['is_tour']));
        $hasMultipleVehicles = count($quotedItems) > 1;
        $canEditVehicles = $hasMultipleVehicles
            && collect($quotedItems)->every(fn($item) => !empty($item['id']))
            && !$hasTours;
        $hasRevisedSelection = !empty($paymentData['revision_item_ids']) && count($paymentData['revision_item_ids']) < count($quotedItems);
        $currencySymbol = getCurrencySymbol($context['pricing']['currency'] ?? 'LKR');
        $currencyDigits = app(\App\Services\CurrencyService::class)->fractionDigits((string) ($context['pricing']['currency'] ?? 'LKR'));

        $paymentStatus = $booking?->payment_status ?? ($context['payment_status'] ?? 'pending');
        $paymentProcessing = $booking?->status === config('booking.status.payment_processing');
        if ($amountDue > 0 && $paymentStatus === 'not_required') {
            $paymentStatus = 'pending';
        }
        $paymentStatusLabel = $paymentStatus === 'pending'
            ? 'Payment pending'
            : ucwords(str_replace('_', ' ', $paymentStatus));
        $supportPhone = $settings['company_phone'] ?? '';
        $supportPhoneTel = preg_replace('/[^0-9+]/', '', $supportPhone);
        $supportWhatsapp = $settings['company_whatsapp'] ?? $supportPhone;
        $supportWhatsappUrl = preg_replace('/[^0-9]/', '', $supportWhatsapp);
        $supportEmail = $settings['company_email'] ?? config('mail.from.address', 'bookings@example.com');
        $supportWebsite = $settings['company_website'] ?? config('app.url');
    @endphp

    @if (is_theme('theme-04'))
        @include('checkout.themes.theme-04.payment-resume')
    @else
    <!-- Breadcrumb section -->
    <div class="breadcrumb-section payment-resume-hero"
        style="background-image:linear-gradient(rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.3)), url({{ asset('assets/img/innerpages/breadcrumb-bg.jpg') }});">
        <div class="container banner-content">
            <div class="">
                <h1>Complete Your Payment</h1>
                <p class="subtitle">Secure Payment Processing for Your Booking</p>
            </div>
        </div>
    </div>
    <!-- End Breadcrumb section -->
    <!-- Email-style Payment Resume Page -->
    <div class="checkout-success payment-resume-page {{ theme_class('payment-resume') }} pt-100 mb-100">
        <div class="container">
            @if (session('error') || $errors->any())
                <div class="alert alert-danger" role="alert">
                    @if (session('error'))<p class="mb-1">{{ session('error') }}</p>@endif
                    @foreach ($errors->all() as $error)<p class="mb-1">{{ $error }}</p>@endforeach
                </div>
            @endif
            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('info'))
                <div class="alert alert-info" role="status">{{ session('info') }}</div>
            @endif
            <div class="row justify-content-center">
                <!-- Content -->
                <div class="col-lg-10 card p-4">
                    <!-- Greeting -->
                    <p class="greeting">
                        Dear <strong>{{ $context['customer']['name'] ?? 'Valued Customer' }}</strong>,
                    </p>

                    <p class="intro-text">
                        Your booking has been received and we're ready to confirm it. Please complete your payment below
                        to
                        secure your reservation.
                    </p>

                    @if ($booking)
                        <!-- Reference Box -->
                        <div class="reference-box">
                            <div class="reference-label">Booking Reference</div>
                            <div class="reference-number">{{ $context['booking_number'] }}</div>
                        </div>

                        <!-- Vehicle Wise Trip Details Section -->
                        <div class="section">
                            <h2 class="section-title">
                                <span class="icon">{{ $hasTours ? '🗺️' : '🚗' }}</span>
                                {{ $hasTours ? 'Trip and Tour Details' : 'Vehicle and Trip Details' }}
                            </h2>
                            @if ($canEditVehicles)
                                <p class="vehicle-selection-hint">Choose the vehicles you want to keep. Your original offer will stay available.</p>
                                <form id="vehicle-selection-form" method="POST" action="{{ route('checkout.payment-resume.vehicles', ['token' => $token]) }}">
                                    @csrf
                            @endif
                                @if (!empty($context['booking_items']))
                                    @foreach ($context['booking_items'] as $index => $item)
                                        @php
                                            // Get vehicle group images if available from context
                                            $vehicleGroupImages = $item['vehicle_group_images'] ?? [];
                                            $defaultImage = null;
                                            if (!empty($vehicleGroupImages)) {
                                                $defaultImage = is_array($vehicleGroupImages[0])
                                                    ? $vehicleGroupImages[0]['url'] ??
                                                    ($vehicleGroupImages[0]['path'] ?? null)
                                                    : $vehicleGroupImages[0];
                                            }

                                            // Process addons data consistently
                                            $itemAddons = $item['addons'] ?? [];
                                            $addonsList = [];
                                            if (is_array($itemAddons)) {
                                                foreach ($itemAddons as $addon) {
                                                    $addonName =
                                                        $addon['name'] ??
                                                        ($addon['label'] ?? ($addon['addon_name'] ?? 'Unknown Add-on'));
                                                    $addonQty = max(1, (int) ($addon['quantity'] ?? ($addon['qty'] ?? 1)));
                                                    $addonRate =
                                                        (float) ($addon['rate'] ??
                                                            ($addon['unit_price'] ??
                                                                ($addon['price'] ?? ($addon['amount'] ?? 0))));
                                                    $addonTotal =
                                                        (float) ($addon['total_price'] ??
                                                            ($addon['total'] ??
                                                                ($addon['calculated_amount'] ??
                                                                    ($addon['amount'] ?? $addonRate * $addonQty))));

                                                    if ($addonName && ($addonTotal > 0 || $addonRate > 0)) {
                                                        $addonsList[] = [
                                                            'name' => $addonName,
                                                            'qty' => $addonQty,
                                                            'rate' => $addonRate,
                                                            'total' => $addonTotal,
                                                        ];
                                                    }
                                                }
                                            }

                                            // Check for extra kilometers
                                            $extraKilometers = $item['extra_kilometers'] ?? ($item['extra_km'] ?? 0);
                                            $extraKmRate = $item['extra_km_rate'] ?? ($item['km_rate'] ?? 0);
                                            $extraKmTotal = $item['extra_km_total'] ?? $extraKilometers * $extraKmRate;
                                            $addonsTotal = array_sum(array_map(
                                                fn($addon) => (float) ($addon['total'] ?? 0),
                                                $addonsList,
                                            ));
                                            $baseItemTotal = (float) ($item['total_price'] ?? 0);
                                            $itemGrandTotal = $baseItemTotal + (float) $addonsTotal + (float) $extraKmTotal;
                                            $baseTotalKm = $item['display_base_total_km'] ?? ($item['base_total_km'] ?? null);
                                            $totalKmWithExtra = $item['total_km_with_extra'] ?? (
                                                $baseTotalKm !== null ? (float) $baseTotalKm + (float) $extraKilometers : null
                                            );
                                        @endphp
                                        <div class="booking-item-email">
                                            @if ($canEditVehicles)<label class="vehicle-keep-toggle">
                                                <input type="checkbox" class="vehicle-keep-checkbox" name="item_ids[]" value="{{ $item['id'] ?? '' }}" {{ in_array((string) ($item['id'] ?? ''), array_map('strval', $selectedItemIds), true) ? 'checked' : '' }}>
                                                <span>Keep this vehicle</span>
                                            </label>@endif
                                            <div style="display: flex; align-items: flex-start; gap: 15px; margin-bottom: 5px;">
                                                @if ($defaultImage)
                                                    <div style="flex-shrink: 0;">
                                                        <img src="{{ asset($defaultImage) }}" alt="{{ $item['vehicle_group'] }}"
                                                            style="width: 120px; height: 80px; object-fit: cover; border-radius: 6px; border: 1px solid #ddd;">
                                                    </div>
                                                @endif
                                                <div style="flex: 1;">
                                                    <div class="vehicle-header">
                                                        <h3>{{ !empty($item['is_tour']) ? 'Tour itinerary' : 'Vehicle ' . ($index + 1) . ': ' . ($item['vehicle_group'] ?? 'N/A') }}
                                                        </h3>
                                                        <span class="service-type-badge">{{ $item['service_type'] }}</span>
                                                    </div>
                                                    @if (!empty($item['is_tour']) && !empty($item['vehicle_class_name']))
                                                        <p><strong>Purchased class:</strong> {{ $item['vehicle_class_name'] }}</p>
                                                    @endif
                                                </div>
                                            </div>

                                            @if (!empty($item['is_tour']) && !empty($item['tour_days']))
                                                <div class="tour-itinerary-summary"
                                                    style="margin:14px 0;padding:14px;border:1px solid #dbeafe;border-radius:8px;background:#eff6ff;">
                                                    @foreach ($item['tour_days'] as $tourDay)
                                                        <div style="margin-bottom:10px;">
                                                            <strong>Day {{ $tourDay['day_number'] ?? $loop->iteration }} ·
                                                                {{ $tourDay['service_date'] ?? '' }}</strong>
                                                            <ol style="margin:6px 0 0;padding-left:22px;">
                                                                @foreach (($tourDay['stops'] ?? []) as $tourStop)
                                                                    <li>{{ $tourStop['name'] ?? 'Tour stop' }}@if (!empty($tourStop['visit_duration_minutes']))
                                                                    · {{ $tourStop['visit_duration_minutes'] }} min @endif</li>
                                                                @endforeach
                                                            </ol>
                                                        </div>
                                                    @endforeach
                                                    @if (!empty($item['activity_entry_note']))
                                                        <p role="note" style="margin:8px 0 0;">{{ $item['activity_entry_note'] }}</p>
                                                    @endif
                                                </div>
                                            @endif

                                            <div class="trip-details">
                                                <div class="location-info">
                                                    <div class="pickup-info">
                                                        <span class="location-label">Pickup:</span>
                                                        <span class="location-details">
                                                            <strong
                                                                style="color: #BF2629; background: #fef2f2; padding: 2px 6px; border-radius: 4px; display: inline-block; margin-bottom: 3px;">
                                                                📅 {{ \Carbon\Carbon::parse($item['from_date'])->format('M d, Y') }} at
                                                                {{ $item['from_time'] ?? '00:00' }}
                                                            </strong>
                                                            <br>{{ formatLocationName($item['pickup_location'] ?? 'N/A') }}
                                                        </span>
                                                    </div>
                                                    <div class="dropoff-info">
                                                        <span class="location-label">Return:</span>
                                                        <span class="location-details">
                                                            {{ \Carbon\Carbon::parse($item['to_date'])->format('M d, Y') }}
                                                            at
                                                            {{ $item['to_time'] ?? '00:00' }}
                                                            <br>{{ formatLocationName($item['dropoff_location'] ?? 'N/A') }}
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="duration-info">
                                                    <span class="duration-badge">{{ $item['duration_days'] ?? 'N/A' }} {{ \Illuminate\Support\Str::plural('Day', (int) ($item['duration_days'] ?? 1)) }}@if (!empty($item['is_tour'])) / {{ max(0, (int) ($item['duration_days'] ?? 1) - 1) }} {{ \Illuminate\Support\Str::plural('Night', max(0, (int) ($item['duration_days'] ?? 1) - 1)) }}@endif</span>
                                                </div>
                                            </div>

                                            @php
                                                $oneWayPrice = $item['one_way_price'] ?? null;
                                                $returnPrice = $item['return_price'] ?? null;
                                                $returnDiscount = $item['return_discount_percentage'] ?? 0;
                                            @endphp

                                            @if (!empty($oneWayPrice) || !empty($returnPrice))
                                                <div class="return-pricing"
                                                    style="margin-top:12px; padding-top:10px; border-top:1px solid #eee;">
                                                    <div style="display:flex; justify-content:space-between; padding:4px 0;">
                                                        <div>Outbound Trip</div>
                                                        <div>{{ $currencySymbol }}
                                                            {{ number_format(max(0, (float) ($oneWayPrice ?? 0)), $currencyDigits) }}</div>
                                                    </div>
                                                    <div style="display:flex; justify-content:space-between; padding:4px 0;">
                                                        <div>Return Trip @if(!empty($returnDiscount) && $returnDiscount > 0) <small
                                                        class="text-success">({{ $returnDiscount }}% off)</small>@endif</div>
                                                        <div>{{ $currencySymbol }}
                                                            {{ number_format(max(0, (float) ($returnPrice ?? 0)), $currencyDigits) }}</div>
                                                    </div>
                                                    <div
                                                        style="display:flex; justify-content:space-between; font-weight:700; padding-top:6px; border-top:1px dashed #eee; margin-top:6px;">
                                                        <div>Combined</div>
                                                        <div>{{ $currencySymbol }}
                                                            {{ number_format(max(0, (float) (($oneWayPrice ?? 0) + ($returnPrice ?? 0))), $currencyDigits) }}
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif

                                            {{-- Selected Addons & Extra KM for context items (arrays) --}}
                                            @if (!empty($addonsList))
                                                <div class="addons-section"
                                                    style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                                                    <h4 style="margin: 0 0 10px 0; color: #333; font-size: 14px;">Selected
                                                        Add-ons:</h4>
                                                    @foreach ($addonsList as $addon)
                                                        <div
                                                            style="display: flex; justify-content: space-between; align-items: center; padding: 5px 0; border-bottom: 1px solid #f0f0f0;">
                                                            <span>
                                                                <strong>{{ $addon['name'] }}</strong>
                                                                <small style="color: #777; margin-left: 4px;">
                                                                    (Qty: {{ $addon['qty'] }}@if ($addon['rate'] > 0)
                                                                        ×
                                                                        {{ $currencySymbol }} {{ number_format(max(0, $addon['rate']), $currencyDigits) }}
                                                                    @elseif($addon['total'] > 0 && $addon['qty'] > 0)
                                                                        - Avg:
                                                                        {{ $currencySymbol }}
                                                                        {{ number_format(max(0, $addon['total'] / $addon['qty']), $currencyDigits) }}
                                                                    @endif)
                                                                </small>
                                                            </span>
                                                            <span style="color: #BF2629; font-weight: 600;">{{ $currencySymbol }}
                                                                {{ number_format(max(0, $addon['total']), $currencyDigits) }}</span>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif

                                            @if ($extraKilometers > 0)
                                                <div class="extra-km-section"
                                                    style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                                                    <h4 style="margin: 0 0 10px 0; color: #333; font-size: 14px;">Extra
                                                        Kilometers:</h4>
                                                    <div
                                                        style="display: flex; justify-content: space-between; align-items: center; padding: 5px 0;">
                                                        <span>
                                                            <strong>{{ number_format($extraKilometers) }} km</strong>
                                                            @if ($extraKmRate > 0)
                                                                <small style="color: #777;"> @
                                                                    {{ $currencySymbol }}
                                                                    {{ number_format(max(0, (float) $extraKmRate), $currencyDigits) }}/km</small>
                                                            @endif
                                                        </span>
                                                        @if ($extraKmTotal > 0)
                                                            <span style="color: #BF2629; font-weight: 600;">{{ $currencySymbol }}
                                                                {{ number_format(max(0, $extraKmTotal), $currencyDigits) }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endif
                                            @if (!empty($item['extra_km_rate_label']))
                                                <div class="extra-km-rate-section"
                                                    style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #eee;">
                                                    <div
                                                        style="display: flex; justify-content: space-between; align-items: center; padding: 5px 0;">
                                                        <span><strong>Extra KM Rate</strong></span>
                                                        <span>{{ $item['extra_km_rate_label'] }}</span>
                                                    </div>
                                                </div>
                                            @endif
                                            @if ($extraKilometers > 0 && $baseTotalKm !== null)
                                                <div class="total-km-section"
                                                    style="margin-top: 12px; padding-top: 12px; border-top: 1px solid #eee;">
                                                    <div
                                                        style="display: flex; justify-content: space-between; align-items: center; padding: 5px 0;">
                                                        <span><strong>Total KM</strong></span>
                                                        <span>
                                                            {{ number_format((float) $baseTotalKm, 1) }} km
                                                            @if ($extraKilometers > 0 && $totalKmWithExtra !== null)
                                                                <small style="color: #777;">+ {{ number_format((float) $extraKilometers, 0) }}
                                                                    km extra =
                                                                    {{ number_format((float) $totalKmWithExtra, 1) }} km</small>
                                                            @endif
                                                        </span>
                                                    </div>
                                                </div>
                                            @endif
                                            <div class="item-total-section"
                                                style="margin-top: 14px; padding: 12px; border: 1px solid #fecaca; border-radius: 8px; background: #fef2f2;">
                                                <div
                                                    style="display: flex; justify-content: space-between; align-items: center; padding: 5px 0;">
                                                    <span><strong>Base fare</strong></span>
                                                    <span>{{ $currencySymbol }}
                                                        {{ number_format(max(0, $baseItemTotal), $currencyDigits) }}</span>
                                                </div>
                                                <div
                                                    style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0 2px; margin-top: 6px; border-top: 1px solid #fecaca; color: #7f1d1d; font-size: 18px; font-weight: 800;">
                                                    <span>Booking item total</span>
                                                    <span>{{ $currencySymbol }}
                                                        {{ number_format(max(0, $itemGrandTotal), $currencyDigits) }}</span>
                                                </div>
                                                @if ($addonsTotal > 0 || $extraKmTotal > 0)
                                                    <small style="display:block; color:#7f1d1d; margin-top:4px;">Includes add-ons and extra
                                                        kilometers</small>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                @endif
                                @if ($canEditVehicles)
                                        <div class="vehicle-selection-actions">
                                            <div class="vehicle-selection-meta">
                                                <span id="vehicle-selection-count" class="vehicle-selection-count">
                                                    {{ count(array_intersect(array_map('strval', $selectedItemIds), array_map('strval', array_column($quotedItems, 'id')))) }} of {{ count($quotedItems) }} vehicles selected
                                                </span>
                                                <span id="vehicle-selection-note" class="vehicle-selection-note">At least 1 vehicle must stay in your booking.</span>
                                            </div>
                                            <button type="submit" id="vehicle-update-btn" class="vehicle-update-btn">Update vehicle selection</button>
                                        </div>
                                    </form>
                                @elseif ($hasMultipleVehicles && !$hasTours)
                                    <p style="color:#777;">To change this older offer, please contact us.</p>
                                @endif
                        </div>

                        <!-- Customer Information Section -->
                        <div class="section">
                            <h2 class="section-title">
                                <span class="icon">👤</span> Customer Information
                            </h2>
                            <table class="info-table">
                                <tr>
                                    <td>Name</td>
                                    <td>{{ $context['customer']['name'] }}</td>
                                </tr>
                                <tr>
                                    <td>Email</td>
                                    <td>{{ $context['customer']['email'] }}</td>
                                </tr>
                                <tr>
                                    <td>Phone</td>
                                    <td>{{ $context['customer']['phone'] }}</td>
                                </tr>
                                @if (!empty($booking->customer->address))
                                    <tr>
                                        <td>Address</td>
                                        <td>{{ $booking->customer->address }}</td>
                                    </tr>
                                @endif
                                @if (!empty($booking->customer->city))
                                    <tr>
                                        <td>City</td>
                                        <td>{{ $booking->customer->city }}</td>
                                    </tr>
                                @endif
                                @if (!empty($booking->customer->country))
                                    <tr>
                                        <td>Country</td>
                                        <td>{{ $booking->customer->country }}</td>
                                    </tr>
                                @endif
                            </table>
                        </div>

                        <!-- Payment Summary Section -->
                        <div class="section">
                            @if ($hasRevisedSelection)
                                <h2 class="section-title">Updated booking summary</h2>
                                <table class="info-table">
                                    <tr>
                                        <td>Original offer total</td>
                                        <td>{{ $currencySymbol }}
                                            {{ number_format((float) ($context['pricing']['total_estimated'] ?? 0), $currencyDigits) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Updated trip total</td>
                                        <td><strong>{{ $currencySymbol }}
                                                {{ number_format((float) ($paymentData['revision_total'] ?? 0), $currencyDigits) }}</strong></td>
                                    </tr>
                                    <tr style="background:#fef3c7">
                                        <td><strong>Amount due today</strong></td>
                                        <td><strong>{{ $currencySymbol }} {{ number_format((float) $amountDue, $currencyDigits) }}</strong></td>
                                    </tr>
                                </table>
                            @else
                                <h2 class="section-title">
                                    <span class="icon">💳</span> Payment Summary
                                </h2>
                                <table class="info-table">
                                    <tr>
                                        <td>Subtotal</td>
                                        <td>{{ $currencySymbol }}
                                            {{ number_format(max(0, $context['pricing']['base_amount']), $currencyDigits) }}
                                        </td>
                                    </tr>
                                    @if (($context['pricing']['addon_charges'] ?? 0) > 0)
                                        <tr>
                                            <td>Add-on Charges</td>
                                            <td>{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['addon_charges']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @if (($context['pricing']['extra_km_charges'] ?? 0) > 0)
                                        <tr>
                                            <td>Extra KM Charges</td>
                                            <td>{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['extra_km_charges']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @if ($context['pricing']['service_fee'] > 0)
                                        <tr>
                                            <td>Service Fee</td>
                                            <td>{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['service_fee']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @if ($context['pricing']['tax_amount'] > 0)
                                        <tr>
                                            <td>Tax</td>
                                            <td>{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['tax_amount']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @if (($context['pricing']['vat_amount'] ?? 0) > 0)
                                        <tr>
                                            <td>VAT</td>
                                            <td>{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['vat_amount']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @if ($context['pricing']['discount_amount'] > 0)
                                        <tr style="color: #16a34a;">
                                            <td>Discount</td>
                                            <td>-{{ $currencySymbol }}
                                                {{ number_format(max(0, $context['pricing']['discount_amount']), $currencyDigits) }}
                                            </td>
                                        </tr>
                                    @endif
                                    <tr class="price-total"
                                        style="border-top: 2px solid #BF2629; border-bottom: 2px solid #BF2629;">
                                        <td>Total Booking Amount</td>
                                        <td style="font-size: 22px; font-weight: 900;">{{ $currencySymbol }}
                                            {{ number_format(max(0, $context['pricing']['total_estimated']), $currencyDigits) }}
                                        </td>
                                    </tr>
                                    @if ($context['pricing']['amount_paid'] > 0)
                                        <tr style="background: #eff6ff;">
                                            <td><strong>Amount Already Paid</strong></td>
                                            <td><strong>{{ $currencySymbol }}
                                                    {{ number_format(max(0, $context['pricing']['amount_paid']), $currencyDigits) }}</strong>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr style="background: #fef3c7; border-top: 1px solid #f59e0b;">
                                        <td><strong>Amount Due Today</strong></td>
                                        <td><strong style="font-size: 18px;">{{ $currencySymbol }}
                                                {{ number_format(max(0, $amountDue), $currencyDigits) }}</strong></td>
                                    </tr>
                                    <tr>
                                        <td>Payment Status</td>
                                        <td>
                                            <span class="status-badge status-{{ $paymentStatus }}">
                                                {{ $paymentStatusLabel }}
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                                <x-booking-refundable-deposit :booking="$booking" :currency="($context['pricing']['currency'] ?? 'LKR')" />
                            @endif
                        </div>

                        <div class="divider"></div>

                        <!-- Payment Instructions Section -->
                        <div class="section">
                            <h2 class="section-title">
                                <span class="icon">🔒</span> Complete Your Payment
                            </h2>

                            <div class="highlight-box warning">
                                @if ($paymentProcessing)
                                    <h3>⌛ Payment confirmation in progress</h3>
                                    <p>Your payment request is being checked. Please do not submit another payment. Refresh this
                                        page after a few moments to check the result.</p>
                                @else
                                    <h3>⏳ Payment Required to Confirm Booking</h3>
                                    <p>Your booking is currently
                                        <strong>{{ strtolower($paymentStatusLabel) }}</strong>.
                                        Complete your payment now to secure your reservation.
                                    </p>

                                    <div class="payment-benefits">
                                        <p style="margin-bottom: 8px;"><strong>Why pay now?</strong></p>
                                        <ul>
                                            <li>Instant booking confirmation</li>
                                            <li>Vehicle and driver assignment</li>
                                            <li>{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? '24/7 customer support access' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</li>
                                            <li>Secure payment processing</li>
                                        </ul>
                                    </div>
                                @endif
                            </div>

                            <!-- Payment Form -->
                            <form id="payment-resume-form" method="POST"
                                action="{{ route('checkout.process-payment-resume') }}">
                                @csrf
                                <input type="hidden" name="payment_token" value="{{ $token }}">
                                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                                <input type="hidden" name="amount" value="{{ $amountDue }}">

                                <!-- Payment CTA -->
                                <div class="btn-container" style="margin: 30px 0;">
                                    @if ($paymentProcessing)
                                        <p role="status" style="text-align:center;color:#6b7280;font-weight:600;">Payment
                                            confirmation is in progress. Do not try to pay again.</p>
                                    @elseif ($amountDue > 0)
                                        <button type="submit" class="btn submit-btn">
                                            Pay {{ $currencySymbol }} {{ number_format(max(0, $amountDue), $currencyDigits) }}
                                        </button>
                                    @else
                                        <p style="text-align:center;color:#16803c;font-weight:600;">No payment is due for this
                                            booking.</p>
                                    @endif
                                    <p style="text-align: center; color: #717171; font-size: 13px; margin: 10px 0;">
                                        <span style="color: #28a745;">✓ Secure SSL Encryption</span> •
                                        <span style="color: #28a745;">✓ All Major Cards Accepted</span> •
                                        <span style="color: #28a745;">✓ Instant Confirmation</span>
                                    </p>
                                </div>
                            </form>
                        </div>

                        <!-- Need Assistance Section -->
                        <div class="section">
                            <h2 class="section-title">
                                <span class="icon">📞</span> Need Assistance?
                            </h2>
                            <p style="color: #555; margin-bottom: 15px;">If you have any questions about your payment or
                                booking, please contact us:</p>
                            <table class="info-table">
                                <tr>
                                    @if($supportPhone)
                                        <tr>
                                            <td>Phone</td>
                                            <td><a href="tel:{{ $supportPhoneTel }}"
                                                    style="color: #BF2629; text-decoration: none;">{{ $supportPhone }}</a></td>
                                        </tr>
                                    @endif
                                <tr>
                                    <td>Email</td>
                                    <td><a href="mailto:{{ $supportEmail }}"
                                            style="color: #BF2629; text-decoration: none;">{{ $supportEmail }}</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td>Website</td>
                                    <td><a href="{{ $supportWebsite }}"
                                            style="color: #BF2629; text-decoration: none;">{{ $supportWebsite }}</a>
                                    </td>
                                </tr>
                                @if($supportWhatsapp)
                                    <tr>
                                        <td>WhatsApp</td>
                                        <td><a href="https://wa.me/{{ $supportWhatsappUrl }}"
                                                style="color: #BF2629; text-decoration: none;">{{ $supportWhatsapp }}</a></td>
                                    </tr>
                                @endif
                            </table>
                            <p style="text-align: center; color: #717171; margin-top: 15px; font-size: 13px;">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Our customer support team is available 24/7 to assist you.' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</p>
                            @if($supportPhone)
                                <div style="text-align: center; margin-top: 15px;">
                                    <a href="tel:{{ $supportPhoneTel }}" class="btn"
                                        style="background-color: #BF2629; color: #ffffff; border-radius: 20px; font-weight: 600; padding: 10px 24px; display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                                        <i class="bi bi-telephone-fill"></i> {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}: {{ $supportPhone }}
                                    </a>
                                </div>
                            @endif
                        </div>

                        <!-- Alternative Actions -->
                        <div class="btn-container">
                            <a href="{{ route('home') }}" class="btn btn-secondary">Visit Our Website</a>
                        </div>

                        <p style="text-align: center; color: #555; font-size: 15px;">Thank you for choosing
                            {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}.
                            We look forward to serving you!
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif
@endsection

@push('styles')
    <style>
        /* Content */
        .email-content {
            padding: 40px 35px;
        }

        .greeting {
            font-size: 16px;
            color: #333333;
            margin-bottom: 10px;
            line-height: 1.6;
        }

        .greeting strong {
            color: #BF2629;
        }

        .intro-text {
            font-size: 15px;
            color: #555555;
            line-height: 1.7;
            margin-bottom: 0;
        }

        /* Reference Box */
        .reference-box {
            background: linear-gradient(135deg, #fef5f5 0%, #fff8f8 100%);
            border: 1px solid rgba(191, 38, 41, 0.15);
            border-left: 4px solid #BF2629;
            border-radius: 8px;
            padding: 20px 24px;
            margin: 25px 0;
        }

        .reference-label {
            font-size: 12px;
            color: #717171;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0;
        }

        .reference-number {
            font-size: 22px;
            font-weight: 700;
            color: #BF2629;
            letter-spacing: 1px;
        }

        /* Section */
        .section {
            margin-bottom: 10px;
        }

        .section-title {
            font-size: 17px;
            font-weight: 600;
            color: #BF2629;
            margin-bottom: 10px;
            padding-bottom: 8px;
            border-bottom: 2px solid #BF2629;
            display: flex;
            align-items: center;
        }

        .section-title .icon {
            margin-right: 10px;
        }

        /* Booking Item Email */
        .booking-item-email {
            background: #fff;
            border: 1px solid #dfe3e8;
            border-top: 4px solid #BF2629;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .05);
        }

        .vehicle-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0;
        }

        .vehicle-header h3 {
            margin: 0;
            color: #BF2629;
            font-size: 16px;
        }

        .service-type-badge {
            display: inline-block;
            background: #e3f2fd;
            color: #1976d2;
            padding: 4px 8px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 12px;
            vertical-align: middle;
        }

        .trip-details {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .location-info {
            flex: 1;
        }

        .pickup-info,
        .dropoff-info {
            margin-bottom: 6px;
        }

        .location-label {
            font-weight: 600;
            color: #717171;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            display: block;
            margin-bottom: 4px;
        }

        .location-details {
            color: #333333;
            font-size: 14px;
            line-height: 1.4;
        }

        .duration-info {
            text-align: right;
        }

        .duration-badge {
            background: #e5e7eb;
            color: #374151;
            padding: 6px 12px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 600;
        }

        /* Info Table */
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table tr {
            border-bottom: 1px solid #eef0f2;
        }

        .info-table tr:last-child {
            border-bottom: none;
        }

        .info-table td {
            padding: 3px 0;
            font-size: 14px;
            vertical-align: top;
        }

        .info-table td:first-child {
            font-weight: 600;
            color: #717171;
            width: 40%;
            padding-right: 12px;
        }

        .info-table td:last-child {
            color: #333333;
        }

        /* Highlight Box */
        .highlight-box {
            background-color: #f8f9fa;
            border-left: 4px solid #BF2629;
            border-radius: 0 8px 8px 0;
            padding: 14px 18px;
            margin: 14px 0;
        }

        .highlight-box.warning {
            background-color: #fffbeb;
            border-left-color: #f59e0b;
        }

        .highlight-box h3 {
            margin: 0 0 12px 0;
            font-size: 16px;
            font-weight: 600;
        }

        .highlight-box.warning h3 {
            color: #d97706;
        }

        .highlight-box p {
            margin: 8px 0;
            font-size: 14px;
            color: #555555;
            line-height: 1.6;
        }

        .payment-benefits ul {
            margin: 12px 0 0 0;
            padding-left: 20px;
        }

        .payment-benefits li {
            font-size: 14px;
            color: #555555;
            margin-bottom: 6px;
            line-height: 1.5;
        }

        /* Button */
        .btn-container {
            text-align: center;
            margin: 10px 0;
        }

        .submit-btn {
            display: inline-block;
            padding: 14px 32px;
            background: linear-gradient(135deg, #15803d 0%, #166534 100%);
            color: #ffffff !important;
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(21, 128, 61, 0.24);
            border: none;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: linear-gradient(135deg, #166534 0%, #14532d 100%);
        }

        .btn-secondary {
            background: #717171;
            box-shadow: 0 4px 12px rgba(113, 113, 113, 0.25);
        }

        /* Status Badge */
        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .status-pending {
            background-color: #fef3c7;
            color: #d97706;
        }

        .status-partial {
            background-color: #dbeafe;
            color: #2563eb;
        }

        /* Divider */
        .divider {
            height: 1px;
            background: linear-gradient(to right, transparent, #e5e7eb, transparent);
            margin: 5px 0;
        }

        /* Footer */
        .email-footer {
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f2f4 100%);
            padding: 30px 35px;
            text-align: center;
            border-top: 1px solid #eef0f2;
        }

        .footer-brand {
            margin-bottom: 20px;
        }

        .footer-brand img {
            max-height: 32px;
            opacity: 0.8;
        }

        .footer-text {
            font-size: 13px;
            color: #717171;
            margin: 0;
            line-height: 1.6;
        }

        .footer-text strong {
            color: #BF2629;
        }

        .footer-links {
            margin: 15px 0;
        }

        .footer-links a {
            color: #717171;
            text-decoration: none;
            font-size: 13px;
            margin: 0 10px;
        }

        .footer-links a:hover {
            color: #BF2629;
        }

        .copyright {
            font-size: 12px;
            color: #999999;
            margin-top: 15px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .email-wrapper {
                padding: 20px 10px;
            }

            .email-content {
                padding: 30px 20px;
            }

            .email-header {
                padding: 30px 20px;
            }

            .email-header h1 {
                font-size: 22px;
            }

            .reference-number {
                font-size: 18px;
            }

            .btn {
                padding: 12px 24px;
                font-size: 14px;
            }

            .trip-details {
                flex-direction: column;
            }

            .duration-info {
                text-align: left;
                margin-top: 15px;
            }
        }
    </style>
    <link rel="stylesheet"
        href="{{ assetVersion(theme_asset('checkout_stylesheet') ?? 'assets/css/checkout-theme-01.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/customer-transaction-pages.css') }}">
@endpush

@push('scripts')
    <script>
        $(document).ready(function () {
            // Copy booking reference to clipboard on click
            $('.reference-number').on('click', function () {
                const referenceNumber = $(this).text().trim();

                if (navigator.clipboard) {
                    navigator.clipboard.writeText(referenceNumber).then(function () {
                        // Show temporary tooltip
                        const $ref = $('.reference-number');
                        const originalText = $ref.text();
                        $ref.html('<i class="bi bi-check-circle-fill text-success"></i> Copied!');

                        setTimeout(function () {
                            $ref.text(originalText);
                        }, 2000);
                    }).catch(function (err) {
                        console.error('Failed to copy:', err);
                    });
                }
            });

            // Add cursor pointer and title to booking reference
            $('.reference-number').css('cursor', 'pointer').attr('title', 'Click to copy reference number');

            // Vehicle selection controls (when 2+ vehicles are editable)
            const $vehicleForm = $('#vehicle-selection-form');
            if ($vehicleForm.length) {
                const $checkboxes = $vehicleForm.find('.vehicle-keep-checkbox');
                const $countLabel = $('#vehicle-selection-count');
                const $noteLabel = $('#vehicle-selection-note');
                const $updateBtn = $('#vehicle-update-btn');
                const totalVehicles = $checkboxes.length;

                function syncVehicleSelectionState() {
                    const checkedCount = $checkboxes.filter(':checked').length;
                    $countLabel.text(`${checkedCount} of ${totalVehicles} vehicles selected`);
                    $updateBtn.prop('disabled', checkedCount < 1);
                    $noteLabel.toggleClass('is-warning', checkedCount <= 1);
                }

                $checkboxes.on('change', function () {
                    if ($checkboxes.filter(':checked').length === 0) {
                        $(this).prop('checked', true);
                    }
                    syncVehicleSelectionState();
                });

                $vehicleForm.on('submit', function () {
                    $updateBtn.prop('disabled', true).text('Updating selection...');
                });

                syncVehicleSelectionState();
            }

            // Form submission handler
            $('#payment-resume-form').on('submit', function (e) {
                const submitBtn = $(this).find('button[type="submit"]');
                const originalText = submitBtn.html();

                // Show loading state
                submitBtn.prop('disabled', true);
                submitBtn.html('<i class="bi bi-arrow-repeat spin"></i> Processing Payment...');

                // Re-enable after 10 seconds as fallback
                setTimeout(() => {
                    submitBtn.prop('disabled', false);
                    submitBtn.html(originalText);
                }, 10000);
            });
        });
    </script>
@endpush
