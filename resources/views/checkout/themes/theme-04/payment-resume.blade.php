<div class="checkout-success payment-resume-page {{ theme_class('payment-resume') }} t4-hub-shell">
    <div class="container">
        @if (session('error') || $errors->any())
            <div class="alert alert-danger mb-3" role="alert">
                @if (session('error'))<p class="mb-1">{{ session('error') }}</p>@endif
                @foreach ($errors->all() as $error)<p class="mb-1">{{ $error }}</p>@endforeach
            </div>
        @endif
        @if (session('success'))
            <div class="alert alert-success mb-3" role="status">{{ session('success') }}</div>
        @endif
        @if (session('info'))
            <div class="alert alert-info mb-3" role="status">{{ session('info') }}</div>
        @endif

        {{-- Top Progress & Reference Hub Header --}}
        <section class="t4-hub-hero-card">
            <div class="t4-hub-hero-main">
                <div class="t4-stepper" aria-label="Payment progress">
                    <span class="t4-stepper__step is-done">1. Booking Received</span>
                    <span class="t4-stepper__sep" aria-hidden="true">→</span>
                    <span class="t4-stepper__step is-active">2. Complete Payment</span>
                    <span class="t4-stepper__sep" aria-hidden="true">→</span>
                    <span class="t4-stepper__step">3. Confirmed</span>
                </div>
                <h1 class="t4-hub-title">Complete Your Payment</h1>
                <p class="t4-hub-lead">
                    Dear <strong>{{ $context['customer']['name'] ?? 'Valued Customer' }}</strong> — your booking has been received. Complete your payment to secure your reservation.
                </p>
            </div>
            <div class="t4-hub-hero-meta">
                @if ($booking)
                    <div class="t4-ref-chip">
                        <span class="t4-ref-chip__label">Booking Reference</span>
                        <span class="reference-number t4-ref-chip__value" title="Click to copy reference number">{{ $context['booking_number'] }}</span>
                        <span class="t4-ref-chip__hint">Click reference to copy</span>
                    </div>
                @endif
                <div>
                    <span class="status-badge status-{{ $paymentStatus }}">{{ $paymentStatusLabel }}</span>
                </div>
            </div>
        </section>

        @if ($booking)
            <div class="t4-hub-grid">
                {{-- Left Column: Trips & Customer --}}
                <div class="t4-hub-main">
                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>{{ $hasTours ? 'Trip & Tour Details' : 'Vehicle & Trip Details' }}</h2>
                            <span class="t4-hub-count">{{ count($context['booking_items'] ?? []) }} {{ count($context['booking_items'] ?? []) === 1 ? 'item' : 'items' }}</span>
                        </div>
                        <div class="t4-hub-card__body">
                            @if ($canEditVehicles)
                                <p class="vehicle-selection-hint mb-3">Choose the vehicles you want to keep. Your original offer will stay available.</p>
                                <form id="vehicle-selection-form" method="POST" action="{{ route('checkout.payment-resume.vehicles', ['token' => $token]) }}">
                                    @csrf
                            @endif

                            @if (!empty($context['booking_items']))
                                @foreach ($context['booking_items'] as $index => $item)
                                    @php
                                        $vehicleGroupImages = $item['vehicle_group_images'] ?? [];
                                        $defaultImage = null;
                                        if (!empty($vehicleGroupImages)) {
                                            $defaultImage = is_array($vehicleGroupImages[0])
                                                ? ($vehicleGroupImages[0]['url'] ?? ($vehicleGroupImages[0]['path'] ?? null))
                                                : $vehicleGroupImages[0];
                                        }
                                        $itemAddons = $item['addons'] ?? [];
                                        $addonsList = [];
                                        if (is_array($itemAddons)) {
                                            foreach ($itemAddons as $addon) {
                                                $addonName = $addon['name'] ?? ($addon['label'] ?? ($addon['addon_name'] ?? 'Unknown Add-on'));
                                                $addonQty = max(1, (int) ($addon['quantity'] ?? ($addon['qty'] ?? 1)));
                                                $addonRate = (float) ($addon['rate'] ?? ($addon['unit_price'] ?? ($addon['price'] ?? ($addon['amount'] ?? 0))));
                                                $addonTotal = (float) ($addon['total_price'] ?? ($addon['total'] ?? ($addon['calculated_amount'] ?? ($addon['amount'] ?? $addonRate * $addonQty))));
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
                                        $extraKilometers = $item['extra_kilometers'] ?? ($item['extra_km'] ?? 0);
                                        $extraKmRate = $item['extra_km_rate'] ?? ($item['km_rate'] ?? 0);
                                        $extraKmTotal = $item['extra_km_total'] ?? $extraKilometers * $extraKmRate;
                                        $addonsTotal = array_sum(array_map(fn ($addon) => (float) ($addon['total'] ?? 0), $addonsList));
                                        $baseItemTotal = (float) ($item['total_price'] ?? 0);
                                        $itemGrandTotal = $baseItemTotal + (float) $addonsTotal + (float) $extraKmTotal;
                                        $baseTotalKm = $item['display_base_total_km'] ?? ($item['base_total_km'] ?? null);
                                        $totalKmWithExtra = $item['total_km_with_extra'] ?? ($baseTotalKm !== null ? (float) $baseTotalKm + (float) $extraKilometers : null);
                                        $oneWayPrice = $item['one_way_price'] ?? null;
                                        $returnPrice = $item['return_price'] ?? null;
                                        $returnDiscount = $item['return_discount_percentage'] ?? 0;
                                    @endphp

                                    <div class="booking-item-email t4-resume-item">
                                        @if ($canEditVehicles)
                                            <label class="vehicle-keep-toggle mb-3">
                                                <input type="checkbox" class="vehicle-keep-checkbox" name="item_ids[]" value="{{ $item['id'] ?? '' }}" {{ in_array((string) ($item['id'] ?? ''), array_map('strval', $selectedItemIds), true) ? 'checked' : '' }}>
                                                <span>Keep this vehicle</span>
                                            </label>
                                        @endif

                                        <div class="t4-resume-item__head">
                                            <div class="t4-resume-item__title-wrap">
                                                <h3>{{ !empty($item['is_tour']) ? 'Tour itinerary' : 'Vehicle ' . ($index + 1) . ': ' . ($item['vehicle_group'] ?? 'N/A') }}</h3>
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="service-type-badge">{{ $item['service_type'] }}</span>
                                                    <span class="duration-badge">{{ $item['duration_days'] ?? 'N/A' }} {{ \Illuminate\Support\Str::plural('Day', (int) ($item['duration_days'] ?? 1)) }}@if (!empty($item['is_tour'])) / {{ max(0, (int) ($item['duration_days'] ?? 1) - 1) }} {{ \Illuminate\Support\Str::plural('Night', max(0, (int) ($item['duration_days'] ?? 1) - 1)) }}@endif</span>
                                                </div>
                                                @if (!empty($item['is_tour']) && !empty($item['vehicle_class_name']))
                                                    <p class="mb-0 mt-1 small text-muted"><strong>Purchased class:</strong> {{ $item['vehicle_class_name'] }}</p>
                                                @endif
                                            </div>
                                            @if ($defaultImage)
                                                <img src="{{ asset($defaultImage) }}" alt="{{ $item['vehicle_group'] }}" class="t4-resume-item__img">
                                            @endif
                                        </div>

                                        @if (!empty($item['is_tour']) && !empty($item['tour_days']))
                                            <div class="tour-itinerary-summary t4-tour-box">
                                                @foreach ($item['tour_days'] as $tourDay)
                                                    <div class="mb-2">
                                                        <strong>Day {{ $tourDay['day_number'] ?? $loop->iteration }} · {{ $tourDay['service_date'] ?? '' }}</strong>
                                                        <ol class="mb-0 mt-1 ps-3">
                                                            @foreach (($tourDay['stops'] ?? []) as $tourStop)
                                                                <li>{{ $tourStop['name'] ?? 'Tour stop' }}@if (!empty($tourStop['visit_duration_minutes'])) · {{ $tourStop['visit_duration_minutes'] }} min @endif</li>
                                                            @endforeach
                                                        </ol>
                                                    </div>
                                                @endforeach
                                                @if (!empty($item['activity_entry_note']))
                                                    <p role="note" class="mb-0 small text-muted">{{ $item['activity_entry_note'] }}</p>
                                                @endif
                                            </div>
                                        @endif

                                        <div class="t4-route-grid">
                                            <div class="t4-route-stop t4-route-stop--pickup">
                                                <span class="t4-route-stop__label">Pickup</span>
                                                <strong>{{ \Carbon\Carbon::parse($item['from_date'])->format('M d, Y') }} at {{ $item['from_time'] ?? '00:00' }}</strong>
                                                <span>{{ formatLocationName($item['pickup_location'] ?? 'N/A') }}</span>
                                            </div>
                                            <div class="t4-route-stop">
                                                <span class="t4-route-stop__label">Return</span>
                                                <strong>{{ \Carbon\Carbon::parse($item['to_date'])->format('M d, Y') }} at {{ $item['to_time'] ?? '00:00' }}</strong>
                                                <span>{{ formatLocationName($item['dropoff_location'] ?? 'N/A') }}</span>
                                            </div>
                                        </div>

                                        @if (!empty($oneWayPrice) || !empty($returnPrice))
                                            <div class="t4-sub-ledger">
                                                <div><span>Outbound Trip</span><span>{{ $currencySymbol }} {{ number_format(max(0, (float) ($oneWayPrice ?? 0)), $currencyDigits) }}</span></div>
                                                <div><span>Return Trip @if(!empty($returnDiscount) && $returnDiscount > 0)<small class="text-success">({{ $returnDiscount }}% off)</small>@endif</span><span>{{ $currencySymbol }} {{ number_format(max(0, (float) ($returnPrice ?? 0)), $currencyDigits) }}</span></div>
                                                <div class="t4-sub-ledger__total"><span>Combined</span><span>{{ $currencySymbol }} {{ number_format(max(0, (float) (($oneWayPrice ?? 0) + ($returnPrice ?? 0))), $currencyDigits) }}</span></div>
                                            </div>
                                        @endif

                                        @if (!empty($addonsList))
                                            <div class="addons-section t4-sub-ledger">
                                                <h4 class="t4-sub-ledger__title">Selected Add-ons</h4>
                                                @foreach ($addonsList as $addon)
                                                    <div>
                                                        <span><strong>{{ $addon['name'] }}</strong> <small class="text-muted">(Qty: {{ $addon['qty'] }}@if ($addon['rate'] > 0) × {{ $currencySymbol }} {{ number_format(max(0, $addon['rate']), $currencyDigits) }}@elseif($addon['total'] > 0 && $addon['qty'] > 0) - Avg: {{ $currencySymbol }} {{ number_format(max(0, $addon['total'] / $addon['qty']), $currencyDigits) }}@endif)</small></span>
                                                        <strong class="t4-accent-text">{{ $currencySymbol }} {{ number_format(max(0, $addon['total']), $currencyDigits) }}</strong>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if ($extraKilometers > 0)
                                            <div class="extra-km-section t4-sub-ledger">
                                                <h4 class="t4-sub-ledger__title">Extra Kilometers</h4>
                                                <div>
                                                    <span><strong>{{ number_format($extraKilometers) }} km</strong> @if ($extraKmRate > 0)<small class="text-muted">@ {{ $currencySymbol }} {{ number_format(max(0, (float) $extraKmRate), $currencyDigits) }}/km</small>@endif</span>
                                                    @if ($extraKmTotal > 0)<strong class="t4-accent-text">{{ $currencySymbol }} {{ number_format(max(0, $extraKmTotal), $currencyDigits) }}</strong>@endif
                                                </div>
                                            </div>
                                        @endif

                                        @if (!empty($item['extra_km_rate_label']))
                                            <div class="extra-km-rate-section t4-sub-ledger">
                                                <div><span><strong>Extra KM Rate</strong></span><span>{{ $item['extra_km_rate_label'] }}</span></div>
                                            </div>
                                        @endif

                                        @if ($extraKilometers > 0 && $baseTotalKm !== null)
                                            <div class="total-km-section t4-sub-ledger">
                                                <div>
                                                    <span><strong>Total KM</strong></span>
                                                    <span>{{ number_format((float) $baseTotalKm, 1) }} km @if ($extraKilometers > 0 && $totalKmWithExtra !== null)<small class="text-muted">+ {{ number_format((float) $extraKilometers, 0) }} km extra = {{ number_format((float) $totalKmWithExtra, 1) }} km</small>@endif</span>
                                                </div>
                                            </div>
                                        @endif

                                        <div class="item-total-section t4-item-total-bar">
                                            <div class="t4-item-total-bar__row">
                                                <span>Base fare</span>
                                                <span>{{ $currencySymbol }} {{ number_format(max(0, $baseItemTotal), $currencyDigits) }}</span>
                                            </div>
                                            <div class="t4-item-total-bar__grand">
                                                <span>Booking item total</span>
                                                <strong>{{ $currencySymbol }} {{ number_format(max(0, $itemGrandTotal), $currencyDigits) }}</strong>
                                            </div>
                                            @if ($addonsTotal > 0 || $extraKmTotal > 0)
                                                <small class="text-muted">Includes add-ons and extra kilometers</small>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endif

                            @if ($canEditVehicles)
                                    <div class="vehicle-selection-actions mt-3">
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
                                <p class="text-muted small mb-0">To change this older offer, please contact us.</p>
                            @endif
                        </div>
                    </section>

                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>Customer Information</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            <dl class="t4-kv-list">
                                <div><dt>Name</dt><dd>{{ $context['customer']['name'] }}</dd></div>
                                <div><dt>Email</dt><dd>{{ $context['customer']['email'] }}</dd></div>
                                <div><dt>Phone</dt><dd>{{ $context['customer']['phone'] }}</dd></div>
                                @if (!empty($booking->customer->address))
                                    <div><dt>Address</dt><dd>{{ $booking->customer->address }}</dd></div>
                                @endif
                                @if (!empty($booking->customer->city))
                                    <div><dt>City</dt><dd>{{ $booking->customer->city }}</dd></div>
                                @endif
                                @if (!empty($booking->customer->country))
                                    <div><dt>Country</dt><dd>{{ $booking->customer->country }}</dd></div>
                                @endif
                            </dl>
                        </div>
                    </section>
                </div>

                {{-- Right Sticky Sidebar: Payment Action & Summary --}}
                <aside class="t4-hub-aside">
                    <section class="t4-hub-card t4-hub-card--accent">
                        <div class="t4-hub-card__head">
                            <h2>{{ $hasRevisedSelection ? 'Updated Booking Summary' : 'Payment Summary' }}</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            <div class="t4-due-hero">
                                <span>Amount Due Today</span>
                                <strong>{{ $currencySymbol }} {{ number_format(max(0, (float) $amountDue), $currencyDigits) }}</strong>
                            </div>

                            @if ($hasRevisedSelection)
                                <dl class="t4-kv-list mb-3">
                                    <div><dt>Original offer total</dt><dd>{{ $currencySymbol }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount((float) ($context['pricing']['total_estimated'] ?? 0), $context['pricing']['currency'] ?? 'LKR'), $currencyDigits) }}</dd></div>
                                    <div><dt>Updated trip total</dt><dd><strong>{{ $currencySymbol }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount((float) ($paymentData['revision_total'] ?? 0), $context['pricing']['currency'] ?? 'LKR'), $currencyDigits) }}</strong></dd></div>
                                </dl>
                            @else
                                <dl class="t4-kv-list mb-3">
                                    <div><dt>Subtotal</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['base_amount']), $currencyDigits) }}</dd></div>
                                    @if (($context['pricing']['addon_charges'] ?? 0) > 0)
                                        <div><dt>Add-on Charges</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['addon_charges']), $currencyDigits) }}</dd></div>
                                    @endif
                                    @if (($context['pricing']['extra_km_charges'] ?? 0) > 0)
                                        <div><dt>Extra KM Charges</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['extra_km_charges']), $currencyDigits) }}</dd></div>
                                    @endif
                                    @if ($context['pricing']['service_fee'] > 0)
                                        <div><dt>Service Fee</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['service_fee']), $currencyDigits) }}</dd></div>
                                    @endif
                                    @if ($context['pricing']['tax_amount'] > 0)
                                        <div><dt>Tax</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['tax_amount']), $currencyDigits) }}</dd></div>
                                    @endif
                                    @if (($context['pricing']['vat_amount'] ?? 0) > 0)
                                        <div><dt>VAT</dt><dd>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['vat_amount']), $currencyDigits) }}</dd></div>
                                    @endif
                                    @if ($context['pricing']['discount_amount'] > 0)
                                        <div><dt>Discount</dt><dd class="text-success">-{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['discount_amount']), $currencyDigits) }}</dd></div>
                                    @endif
                                    <div><dt>Total Booking Amount</dt><dd><strong>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['total_estimated']), $currencyDigits) }}</strong></dd></div>
                                    @if ($context['pricing']['amount_paid'] > 0)
                                        <div><dt>Amount Already Paid</dt><dd><strong>{{ $currencySymbol }} {{ number_format(max(0, $context['pricing']['amount_paid']), $currencyDigits) }}</strong></dd></div>
                                    @endif
                                </dl>
                                <div class="t4-deposit-wrap mb-3">
                                    <x-booking-refundable-deposit :booking="$booking" :currency="($context['pricing']['currency'] ?? 'LKR')" />
                                </div>
                            @endif

                            <div class="highlight-box warning t4-callout mb-3">
                                @if ($paymentProcessing)
                                    <h3>Payment confirmation in progress</h3>
                                    <p class="mb-0">Your payment request is being checked. Please do not submit another payment. Refresh this page after a few moments to check the result.</p>
                                @else
                                    <h3>Payment Required to Confirm</h3>
                                    <p class="mb-2">Your booking is currently <strong>{{ strtolower($paymentStatusLabel) }}</strong>.</p>
                                    <ul class="t4-check-list mb-0">
                                        <li>Instant booking confirmation</li>
                                        <li>Vehicle and driver assignment</li>
                                        <li>{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? '24/7 customer support access' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</li>
                                    </ul>
                                @endif
                            </div>

                            <form id="payment-resume-form" method="POST" action="{{ route('checkout.process-payment-resume') }}">
                                @csrf
                                <input type="hidden" name="payment_token" value="{{ $token }}">
                                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                                <input type="hidden" name="amount" value="{{ $amountDue }}">

                                @if ($paymentProcessing)
                                    <p role="status" class="text-center text-muted fw-semibold mb-2">Payment confirmation is in progress. Do not try to pay again.</p>
                                    <a href="{{ url()->current() }}" class="btn t4-btn-primary w-100 mb-2">
                                        Refresh Payment Status
                                    </a>
                                @elseif ($amountDue > 0)
                                    <button type="submit" class="btn submit-btn w-100 mb-2">
                                        Pay {{ $currencySymbol }} {{ number_format(max(0, $amountDue), $currencyDigits) }}
                                    </button>
                                @else
                                    <p class="text-center text-success fw-semibold mb-2">No payment is due for this booking.</p>
                                @endif
                                <a href="{{ route('home') }}" class="btn t4-btn-secondary w-100 mb-2">Visit Our Website</a>
                                <p class="t4-trust-row text-center mt-2 mb-0">Secure SSL Encryption · All Major Cards · Instant Confirmation</p>
                            </form>
                        </div>
                    </section>

                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>Need Assistance?</h2>
                            <span class="t4-hub-count">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? '24/7' : 'Help' }}</span>
                        </div>
                        <div class="t4-hub-card__body">
                            <div class="t4-support-tiles">
                                @if ($supportPhone)
                                    <a href="tel:{{ $supportPhoneTel }}" class="t4-support-tile">
                                        <span class="t4-support-tile__label">Phone</span>
                                        <strong>{{ $supportPhone }}</strong>
                                    </a>
                                @endif
                                @if ($supportWhatsapp)
                                    <a href="https://wa.me/{{ $supportWhatsappUrl }}" class="t4-support-tile">
                                        <span class="t4-support-tile__label">WhatsApp</span>
                                        <strong>{{ $supportWhatsapp }}</strong>
                                    </a>
                                @endif
                                <a href="mailto:{{ $supportEmail }}" class="t4-support-tile">
                                    <span class="t4-support-tile__label">Email</span>
                                    <strong>{{ $supportEmail }}</strong>
                                </a>
                                <a href="{{ $supportWebsite }}" class="t4-support-tile">
                                    <span class="t4-support-tile__label">Website</span>
                                    <strong>{{ $supportWebsite }}</strong>
                                </a>
                            </div>
                        </div>
                    </section>
                </aside>
            </div>
        @endif
    </div>
</div>
