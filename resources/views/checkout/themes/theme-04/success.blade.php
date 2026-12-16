@php
    $statusBadgeText = $isQuotation
        ? 'Quotation Requested'
        : ($isPartialPayment
            ? ($isAdvancePayment ? 'Advance Paid' : 'Partially Paid')
            : ($isFullPayment
                ? 'Fully Paid & Confirmed'
                : ($isPayOnCheckin ? 'Confirmed · Pay Later' : 'Booking Received')));

    $statusBadgeClass = $isQuotation
        ? 't4-pill--info'
        : ($isPending ? 't4-pill--warning' : 't4-pill--success');

    $headlineText = $isQuotation
        ? 'Your Quotation Request Has Been Submitted'
        : ($isAdvancePayment
            ? 'Advance Payment Successful!'
            : ($isPartialPayment
                ? 'Partial Payment Successful!'
            : ($isFullPayment
                ? 'Payment Successful!'
                : ($isPayOnCheckin ? 'Booking Confirmed!' : 'Booking Received!'))));

    $leadText = $isQuotation
        ? ($isTourInquiry
            ? 'Thank you. We’ve received your Tour plan and will contact you with an offer.'
            : 'Thank you. We’ve received your request and will contact you with an offer.')
        : ($isAdvancePayment
            ? "Your {$paymentPercentage}% advance payment is confirmed. The remaining balance is due " . ($tourOnlyBooking ? 'according to your Tour booking terms.' : 'at vehicle pickup.')
            : ($isPartialPayment
                ? 'Your partial payment of ' . $currencySymbol . ' ' . number_format($displayAmount($amountPaid), $currencyDigits) . ' was received. The remaining balance is ' . $currencySymbol . ' ' . number_format($displayAmount($balanceDue), $currencyDigits) . '.'
                : ($isFullPayment
                ? 'Your booking has been confirmed and fully paid. You will receive a confirmation email shortly.'
                : ($isPayOnCheckin
                    ? ($tourOnlyBooking ? 'Your Tour booking is confirmed. Payment is due according to the booking terms.' : 'Payment will be collected when you check-in to collect the vehicle.')
                    : 'Your booking has been received. Please complete the payment to confirm your reservation.'))));

    $referenceLabelText = ($isQuotation || $isTourInquiry) ? 'Quote Reference' : 'Booking Reference';
    $referenceValue = $booking?->booking_number ?? $tourInquiry?->inquiry_number;
@endphp

<div class="checkout-success checkout-success--{{ $isQuotation ? 'quotation' : ($isPaid ? 'paid' : 'booking') }} {{ theme_class('checkout-success') }} t4-hub-shell">
    <div class="container">
        {{-- Top Confirmation Hub Header --}}
        <section class="t4-hub-hero-card">
            <div class="t4-hub-hero-main">
                <span class="t4-pill {{ $statusBadgeClass }}">{{ $statusBadgeText }}</span>
                <h1 class="t4-hub-title">{{ $headlineText }}</h1>
                <p class="t4-hub-lead">
                    Dear <strong>{{ $customerName }}</strong> — {{ $leadText }}
                </p>
            </div>
            <div class="t4-hub-hero-meta">
                @if ($referenceValue)
                    <div class="t4-ref-chip">
                        <span class="t4-ref-chip__label">{{ $referenceLabelText }}</span>
                        <span class="reference-number t4-ref-chip__value" title="Click to copy reference number">{{ $referenceValue }}</span>
                        <span class="t4-ref-chip__hint">Click reference to copy</span>
                    </div>
                @endif

                <div class="t4-hub-hero-actions">
                    @if ($booking && $isPending)
                        @php
                            $paymentLink = \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
                            $isFallbackPaymentLink = $paymentLink === route('checkout');
                        @endphp
                        @if (!$isFallbackPaymentLink)
                            <a href="{{ $paymentLink }}" class="btn btn-new t4-btn-primary">
                                Complete Payment · {{ $currencySymbol }} {{ number_format(max(0, $displayAmount($booking->amount_to_pay ?? $booking->total_estimated - ($booking->amount_paid ?? 0))), $currencyDigits) }}
                            </a>
                        @else
                            <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}" class="btn btn-new t4-btn-primary">
                                Contact Support to Pay
                            </a>
                        @endif
                    @elseif ($isTourInquiry)
                        <a href="{{ route('tours.index') }}" class="btn btn-new t4-btn-primary">Plan Another Tour</a>
                        <a href="{{ route('home') }}" class="btn btn-outline-primary t4-btn-secondary">Visit Website</a>
                    @else
                        <a href="{{ route('home') }}" class="btn btn-new t4-btn-primary">Visit Our Website</a>
                    @endif
                </div>
            </div>
        </section>

        @if ($booking)
            <div class="t4-hub-grid">
                {{-- Left Primary Column --}}
                <div class="t4-hub-main">
                    {{-- Journey / Vehicle Details --}}
                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>{{ $tourOnlyBooking ? 'Tour Itinerary & Booking Details' : 'Vehicle & Trip Details' }}</h2>
                            <span class="t4-hub-count">{{ $booking->bookingItems->count() }} {{ $booking->bookingItems->count() === 1 ? 'item' : 'items' }}</span>
                        </div>
                        <div class="t4-hub-card__body">
                            @if ($booking->bookingItems->count() > 0)
                                @foreach ($booking->bookingItems as $index => $item)
                                    <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" :source_currency="$bookingCurrencyCode" :show_pricing="true" />
                                @endforeach
                            @endif
                        </div>
                    </section>

                    {{-- What's Next Timeline --}}
                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>What Happens Next</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            @if ($isQuotation)
                                <div class="highlight-box info t4-callout">
                                    <h3>Your Request Has Been Received</h3>
                                    <ol class="t4-step-list quotation-next-steps">
                                        <li><span class="t4-step-num">1</span><span>We’ll contact you at <strong>{{ $booking->customer->phone ?? 'your provided number' }}</strong> with an offer.</span></li>
                                        <li><span class="t4-step-num">2</span><span>Offer prices are valid for 7 days.</span></li>
                                        <li><span class="t4-step-num">3</span><span>The payment link sent by email expires after 7 days. Contact us if it has expired.</span></li>
                                    </ol>
                                </div>
                            @elseif($isPartialPayment)
                                <div class="highlight-box success t4-callout">
                                    <h3>Booking Confirmed — {{ $isAdvancePayment ? 'Advance' : 'Partial' }} Payment Received</h3>
                                    <p>Your booking is confirmed. You have paid {{ $paymentPercentage }}% of the total ({{ $currencySymbol }} {{ number_format($displayAmount($amountPaid), $currencyDigits) }}).</p>
                                    <p><strong>{{ $tourOnlyBooking ? 'Remaining balance due under your Tour terms:' : 'Remaining balance due at vehicle pickup:' }}</strong> {{ $currencySymbol }} {{ number_format($displayAmount($balanceDue), $currencyDigits) }}</p>
                                    @unless ($tourOnlyBooking)
                                        <p class="mb-0">Please bring your valid ID and driver's licence to pickup. Arrive 15 minutes before your scheduled pickup time.</p>
                                    @endunless
                                </div>
                            @elseif($isPayOnCheckin)
                                <div class="highlight-box success t4-callout">
                                    <h3>{{ $tourOnlyBooking ? 'Pay Later' : 'Pay on Check-in' }}</h3>
                                    <p>{{ $tourOnlyBooking ? 'Your booking is confirmed. Please pay the full amount according to the Tour booking terms.' : 'Your booking is confirmed. Please pay the full amount when you check-in to collect the vehicle.' }}</p>
                                    <p><strong>{{ $tourOnlyBooking ? 'Amount Due:' : 'Amount Due at Check-in:' }}</strong> {{ $currencySymbol }} {{ number_format(max(0, $displayAmount($booking->total_estimated)), $currencyDigits) }}</p>
                                    <p class="mb-2"><strong>Important Reminders:</strong></p>
                                    <ul class="t4-check-list">
                                        <li>Bring valid government-issued ID/Passport</li>
                                        <li>Bring a valid driver's license</li>
                                        <li>A credit card may be required for security deposit</li>
                                        <li>Arrive 15 minutes before scheduled pickup time</li>
                                    </ul>
                                </div>
                            @elseif($isPending)
                                @php
                                    $paymentLink = \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
                                    $isFallbackPaymentLink = $paymentLink === route('checkout');
                                @endphp
                                <div class="highlight-box warning t4-callout">
                                    <h3>Complete Your Payment</h3>
                                    <p>Click below to securely complete your payment online using WebXPay:</p>
                                    <div class="t4-callout-cta">
                                        @if (!$isFallbackPaymentLink)
                                            <a href="{{ $paymentLink }}" class="btn btn-new t4-btn-primary">
                                                Pay {{ $currencySymbol }} {{ number_format(max(0, $displayAmount($booking->amount_to_pay ?? $booking->total_estimated)), $currencyDigits) }}
                                            </a>
                                            <p class="t4-trust-row">Secure SSL Encryption · All Major Cards Accepted · Instant Confirmation</p>
                                        @else
                                            <p>We couldn't generate a secure direct payment link for this booking. Please <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}">contact support</a> or visit our <a href="{{ route('checkout') }}">checkout page</a> to complete your payment.</p>
                                        @endif
                                    </div>
                                    <p class="t4-callout-note">Secure payment powered by WebXPay. Your booking will be confirmed immediately after successful payment.</p>
                                </div>
                            @elseif($isFullPayment)
                                <div class="highlight-box success t4-callout">
                                    <h3>Your Booking is Fully Paid!</h3>
                                    <p class="mb-0">Your payment has been successfully processed and your vehicle will be prepared and ready for pickup on <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.</p>
                                </div>
                            @else
                                <div class="highlight-box success t4-callout">
                                    <h3>Your Booking is Confirmed!</h3>
                                    <p class="mb-0">Your vehicle will be prepared and ready for pickup on <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.</p>
                                </div>
                            @endif
                        </div>
                    </section>

                    @if ($booking->special_requirements)
                        <section class="t4-hub-card">
                            <div class="t4-hub-card__head">
                                <h2>Special Requirements</h2>
                            </div>
                            <div class="t4-hub-card__body">
                                <p class="mb-0 t4-prose">{{ $booking->special_requirements }}</p>
                            </div>
                        </section>
                    @endif

                    @if ($booking->acceptedTerms && $booking->acceptedTerms->count())
                        <section class="t4-hub-card">
                            <details class="t4-terms-accordion">
                                <summary class="t4-hub-card__head t4-terms-accordion__summary">
                                    <h2>Accepted Terms &amp; Conditions</h2>
                                    <span class="t4-hub-count">{{ $booking->acceptedTerms->count() }} {{ $booking->acceptedTerms->count() === 1 ? 'document' : 'documents' }}</span>
                                </summary>
                                <div class="t4-hub-card__body">
                                    @foreach ($booking->acceptedTerms as $bt)
                                        @php $tc = $bt->terms; @endphp
                                        <div class="term-item mb-3">
                                            <h6 class="t4-term-title">{{ $tc->title ?? 'Terms' }}</h6>
                                            <div class="transaction-terms-content">{{ \App\Services\PendingPaymentManager::quotationTermText((string) ($tc->content ?? '')) }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        </section>
                    @endif
                </div>

                {{-- Right Sticky Sidebar --}}
                <aside class="t4-hub-aside">
                    @unless ($isQuotation)
                        <section class="t4-hub-card t4-hub-card--accent">
                            <div class="t4-hub-card__head">
                                <h2>Payment Summary</h2>
                            </div>
                            <div class="t4-hub-card__body">
                                <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :source_currency="$bookingCurrencyCode" :advance_percentage="$advancePercentage" />
                            </div>
                        </section>
                    @endunless

                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>Customer Details</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            <dl class="t4-kv-list">
                                <div><dt>Name</dt><dd>{{ $customerName }}</dd></div>
                                <div><dt>Email</dt><dd>{{ $checkoutContact['email'] ?? $booking->customer?->user?->email ?? 'N/A' }}</dd></div>
                                <div><dt>Phone</dt><dd>{{ $checkoutContact['phone'] ?? $booking->customer?->user?->phone ?? 'N/A' }}</dd></div>
                                @if ($booking->customer->identification ?? null)
                                    <div><dt>ID Type</dt><dd>{{ $booking->customer->identification }}</dd></div>
                                @endif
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

            <p class="t4-hub-closing">Thank you for choosing {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We look forward to serving you!</p>
        @elseif ($isTourInquiry)
            @php
                $tourPayload = (array) ($tourInquiry->payload ?? []);
                $tourParty = (array) ($tourPayload['party'] ?? []);
                $tourDays = (array) ($tourPayload['days'] ?? []);
                $tourRequestedAddons = (array) ($tourPayload['requested_addons'] ?? []);
                $tourQuote = is_array($tourPayload['quote'] ?? null) ? $tourPayload['quote'] : [];
                $tourEstimate = is_array($tourPayload['estimate'] ?? null) ? $tourPayload['estimate'] : [];
                $hasTourQuotePrice = is_numeric($tourQuote['total_amount'] ?? null);
                $tourPriceAmount = $hasTourQuotePrice ? (float) $tourQuote['total_amount'] : (is_numeric($tourEstimate['amount'] ?? null) ? (float) $tourEstimate['amount'] : null);
                $tourPriceCurrency = strtoupper((string) ($hasTourQuotePrice ? ($tourQuote['currency'] ?? $currencyCode) : ($tourEstimate['currency'] ?? $currencyCode)));
                $tourPriceDisplay = $tourPriceAmount !== null
                    ? app(\App\Services\CurrencyService::class)->convert($tourPriceAmount, $tourPriceCurrency, $currencyCode)
                    : null;
                $tourDistanceKm = $tourQuote['distance_km'] ?? null;
                $hasTourDistance = is_numeric($tourDistanceKm);
            @endphp

            <div class="t4-hub-grid">
                <div class="t4-hub-main">
                    <section class="t4-hub-card">
                        <div class="t4-hub-card__head">
                            <h2>Tour Plan Received</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            <dl class="t4-kv-list mb-3">
                                @if (!empty($tourPayload['vehicle_class']))
                                    <div><dt>Vehicle</dt><dd>{{ $tourPayload['vehicle_class'] }}</dd></div>
                                @endif
                                @if (!empty($tourPayload['start_date']))
                                    <div><dt>Start date</dt><dd>{{ \Carbon\Carbon::parse($tourPayload['start_date'])->format('M d, Y') }}</dd></div>
                                @endif
                                @if (!empty($tourPayload['duration_days']))
                                    <div><dt>Duration</dt><dd>{{ $tourPayload['duration_days'] }} {{ \Illuminate\Support\Str::plural('Day', (int) $tourPayload['duration_days']) }} / {{ max(0, (int) $tourPayload['duration_days'] - 1) }} {{ \Illuminate\Support\Str::plural('Night', max(0, (int) $tourPayload['duration_days'] - 1)) }}</dd></div>
                                @endif
                                <div>
                                    <dt>Travellers</dt>
                                    <dd>{{ (int) ($tourParty['adults'] ?? 0) }} adults{{ !empty($tourParty['children']) ? ', ' . (int) $tourParty['children'] . ' children' : '' }}{{ !empty($tourParty['luggage']) ? ', ' . (int) $tourParty['luggage'] . ' bags' : '' }}</dd>
                                </div>
                            </dl>

                            @if ($tourDays)
                                <div class="tour-confirmation-days">
                                    @foreach ($tourDays as $day)
                                        @php
                                            $tourRoute = \App\Support\Tours\TourRouteFormatter::summary((array) $day);
                                            $tourViaNames = array_column($tourRoute['via'], 'name');
                                        @endphp
                                        <div class="tour-confirmation-day">
                                            <strong>Day {{ $day['day_number'] ?? $loop->iteration }}@if (!empty($day['service_date'] ?? $day['date'] ?? null)) · {{ \Carbon\Carbon::parse($day['service_date'] ?? $day['date'])->format('M j, Y') }}@endif</strong>
                                            <span>From {{ $tourRoute['from'] }} → To {{ $tourRoute['to'] }}</span>
                                            @if ($tourViaNames)
                                                <small class="d-block">Via {{ implode(' → ', $tourViaNames) }}</small>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </section>

                    @if ($tourRequestedAddons)
                        <section class="t4-hub-card">
                            <div class="t4-hub-card__head">
                                <h2>Requested Add-ons</h2>
                            </div>
                            <div class="t4-hub-card__body">
                                <ul class="t4-check-list mb-2">
                                    @foreach ($tourRequestedAddons as $addon)
                                        <li>{{ $addon['name'] ?? 'Add-on' }} × {{ max(1, (int) ($addon['qty'] ?? 1)) }} — {{ strtoupper($addon['currency'] ?? 'LKR') }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount((float) ($addon['amount'] ?? 0), $addon['currency'] ?? 'LKR'), app(\App\Services\CurrencyService::class)->fractionDigits($addon['currency'] ?? 'LKR')) }}</li>
                                    @endforeach
                                </ul>
                                <small class="text-muted">These extras are included in your price request and will be confirmed with the final quote.</small>
                            </div>
                        </section>
                    @endif
                </div>

                <aside class="t4-hub-aside">
                    <section class="t4-hub-card t4-hub-card--accent">
                        <div class="t4-hub-card__head">
                            <h2>{{ $hasTourQuotePrice ? 'Existing Tour Quote' : 'Estimated Tour Price' }}</h2>
                        </div>
                        <div class="t4-hub-card__body">
                            @if ($tourPriceDisplay !== null)
                                <div class="t4-amount-highlight">
                                    <strong>{{ getCurrencySymbol($currencyCode) }}{{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($tourPriceDisplay, $currencyCode), $currencyDigits) }} <small>{{ $currencyCode }}</small></strong>
                                    @if (!$hasTourQuotePrice)
                                        <p class="text-muted small mb-1">Estimate only; the final price will be confirmed by our team.</p>
                                    @endif
                                    @if ($hasTourDistance)
                                        <p class="text-muted small mb-0">Estimated distance: {{ number_format((float) $tourDistanceKm, 1) }} km</p>
                                    @endif
                                </div>
                            @else
                                <p class="text-muted small mb-0">We’ll review your itinerary and confirm the price with your quote.</p>
                            @endif
                            <hr class="my-3">
                            <p class="small text-muted mb-0">This is a price request. No vehicle has been reserved and no payment has been taken.</p>
                        </div>
                    </section>
                </aside>
            </div>
        @endif
    </div>
</div>
