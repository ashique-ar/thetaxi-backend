@extends('layouts.app')

@section('title', (($type ?? null) === 'quotation' ? 'Your Quotation Request Has Been Submitted' : 'Booking Confirmation') . ' - ' . ($settings['site_name'] ?? $settings['brand_name'] ?? 'Company'))
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', ['seoOverride' => ['is_indexable' => false]])
@endpush

@section('content')
    @php
        $quotationInquiry = $quotationInquiry ?? ($tourInquiry ?? null);
        $tourInquiry = $tourInquiry ?? null;
        $isTourInquiry = $tourInquiry !== null;
        $isQuotation = $type === 'quotation';
        $workflowData = is_string($booking?->workflow_data)
            ? json_decode($booking->workflow_data, true)
            : ($booking?->workflow_data ?? []);
        $checkoutContact = (array) ($workflowData['checkout_contact'] ?? []);
        $customerName = trim((string) ($checkoutContact['first_name'] ?? '') . ' ' . (string) ($checkoutContact['last_name'] ?? ''))
            ?: ($booking?->customer?->full_name ?: ($quotationInquiry?->name ?: 'Valued Customer'));
        $totalPaymentAmount = (float) ($booking?->total_actual ?? $booking?->total_estimated ?? 0);
        $recordedPaidAmount = $booking?->payment_collected_amount ?? $booking?->amount_paid;
        $amountPaid = $recordedPaidAmount !== null && (float) $recordedPaidAmount > 0
            ? (float) $recordedPaidAmount
            : ($booking?->payment_status === 'paid'
                ? $totalPaymentAmount
                : ($booking?->payment_status === 'partially_paid'
                    ? max(0, $totalPaymentAmount - (float) ($booking->amount_to_pay ?? $totalPaymentAmount))
                    : 0));
        $balanceDue = max(0, round($totalPaymentAmount - $amountPaid, 2));
        $isPartialPayment = $booking && ($booking->payment_status === 'partially_paid' || ($amountPaid > 0 && $balanceDue > 0.01));
        $isFullPayment = $booking && ($booking->payment_status === 'paid' || ($amountPaid > 0 && $balanceDue <= 0.01));
        $isAdvancePayment = $isPartialPayment && $booking->payment_type === 'advance';
        $paymentPercentage = $totalPaymentAmount > 0 ? round($amountPaid / $totalPaymentAmount * 100, 2) : 0;
        $isPaid = $isPartialPayment || $isFullPayment;
        $isPending = $booking && $booking->payment_status === 'pending';
        $isPayOnCheckin = $booking && $booking->payment_type === 'checkin';
        $tourOnlyBooking = $booking && $booking->bookingItems->count() === 1
            && filled(data_get($booking->bookingItems->first()->metadata, 'tour_itinerary_id'));
        $bookingCurrencyCode = $booking
            ? getBookingDisplayCurrency($booking)
            : app(\App\Services\CurrencyService::class)->getDefaultCurrency();
        $currencyCode = getSelectedCurrency();
        $displayAmount = fn ($amount) => app(\App\Services\CurrencyService::class)->convert(
            (float) $amount,
            $bookingCurrencyCode,
            $currencyCode,
        );
        $currencySymbol = getCurrencySymbol($currencyCode);
        $currencyDigits = app(\App\Services\CurrencyService::class)->fractionDigits($currencyCode);
        $advancePercentage = \App\Models\Website\WebsiteSetting::getValue(
            'advance_payment_percentage',
            config('booking.advance_payment.percentage', 50),
        );
        $taxRateSetting = \App\Models\Website\WebsiteSetting::getValue(
            'tax_rate',
            \App\Models\Website\WebsiteSetting::getValue('tax_percentage', config('booking.tax.rate', 2.5)),
        );
        $vatRateSetting = \App\Models\Website\WebsiteSetting::getValue(
            'vat_rate',
            \App\Models\Website\WebsiteSetting::getValue('vat_percentage', config('booking.vat.rate', 18)),
        );
        $taxRateDisplay =
            $taxRateSetting > 0 && $taxRateSetting <= 1 ? round($taxRateSetting * 100, 2) : $taxRateSetting;
        $vatRateDisplay =
            $vatRateSetting > 0 && $vatRateSetting <= 1 ? round($vatRateSetting * 100, 2) : $vatRateSetting;
        $supportPhone = $settings['company_phone'] ?? '';
        $supportPhoneTel = preg_replace('/[^0-9+]/', '', $supportPhone);
        $supportWhatsapp = $settings['company_whatsapp'] ?? $supportPhone;
        $supportWhatsappUrl = preg_replace('/[^0-9]/', '', $supportWhatsapp);
        $supportEmail = $settings['company_email'] ?? config('mail.from.address', 'bookings@example.com');
        $supportWebsite = $settings['company_website'] ?? config('app.url');
    @endphp

    @if (is_theme('theme-04') && !$quotationInquiry)
        @include('checkout.themes.theme-04.success')
    @else
    <!-- Breadcrumb section -->
    <div class="breadcrumb-section checkout-result-hero"
        style="background-image:linear-gradient(rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.3)), url({{ asset('assets/img/innerpages/breadcrumb-bg.jpg') }});">
        <div class="container banner-content">
            <div class="">
                @if ($isQuotation)
                    {{-- <div class="success-icon quotation">
                        <i class="bi bi-file-text-fill"></i>
                    </div> --}}
            <h1>Your Quotation Request Has Been Submitted</h1>
<p class="lead">{{ $isTourInquiry ? 'Thank you. We’ve received your Tour plan and will contact you with an offer.' : 'Thank you. We’ve received your request and will contact you with an offer.' }}</p>
                @elseif($isAdvancePayment)
                    {{-- <div class="success-icon paid">
                        <i class="bi bi-check-circle-fill"></i>
                    </div> --}}
                    <h1>Advance Payment Successful!</h1>
                    <p class="lead">Your {{ $paymentPercentage }}% advance payment is confirmed. Your booking is confirmed, and the remaining balance is due {{ $tourOnlyBooking ? 'according to your Tour booking terms' : 'at vehicle pickup' }}. A confirmation email will follow.</p>
                @elseif($isPartialPayment)
                    <h1>Partial Payment Successful!</h1>
                    <p class="lead">Your payment of {{ $currencySymbol }} {{ number_format($displayAmount($amountPaid), $currencyDigits) }} was received. The remaining balance is {{ $currencySymbol }} {{ number_format($displayAmount($balanceDue), $currencyDigits) }}.</p>
                @elseif($isFullPayment)
                    {{-- <div class="success-icon paid">
                        <i class="bi bi-check-circle-fill"></i>
                    </div> --}}
                    <h1>Payment Successful!</h1>
                    <p class="lead">Your booking has been confirmed and fully paid. You will receive a confirmation email
                        shortly.</p>
                @elseif($isPayOnCheckin)
                    {{-- <div class="success-icon pending">
                        <i class="bi bi-clock-fill"></i>
                    </div> --}}
                    <h1>Booking Confirmed!</h1>
                    <p class="lead">{{ $tourOnlyBooking ? 'Your Tour booking is confirmed. Payment is due according to the booking terms.' : 'Payment will be collected when you check-in to collect the vehicle.' }}</p>
                @else
                    {{-- <div class="success-icon pending">
                        <i class="bi bi-clock-fill"></i>
                    </div> --}}
                    <h1>Booking Received!</h1>
                    <p class="lead">Your booking has been received. Please complete the payment to confirm your
                        reservation.</p>
                @endif
            </div>
        </div>
    </div>
    <!-- End Breadcrumb section -->


    <!-- Email-style Success Page -->
    <div class="checkout-success checkout-success--{{ $isQuotation ? 'quotation' : ($isPaid ? 'paid' : 'booking') }} {{ theme_class('checkout-success') }} py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10 card p-4">
                    <!-- Content -->
                    <div class="email-content">
                        <!-- Greeting -->
                        <p class="greeting">
                            Dear <strong>{{ $customerName }}</strong>,
                        </p>

                        <p class="intro-text">
                            @if ($isQuotation)
                                {{ $isTourInquiry ? 'Thank you for your Tour quote request. We’ve received your itinerary and will contact you with an offer.' : 'Thank you for your quote request. We’ve received your details and will contact you with an offer.' }}
                            @elseif($isAdvancePayment)
                                Thank you for your advance payment with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}!
                                Your {{ $paymentPercentage }}% advance payment is confirmed, and your booking is confirmed. The remaining balance is due {{ $tourOnlyBooking ? 'according to your Tour booking terms' : 'at vehicle pickup' }}.
                            @elseif($isPartialPayment)
                                Your partial payment of {{ $currencySymbol }} {{ number_format($displayAmount($amountPaid), $currencyDigits) }} is confirmed. The remaining balance is {{ $currencySymbol }} {{ number_format($displayAmount($balanceDue), $currencyDigits) }}.
                            @elseif($isFullPayment)
                                Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! Your
                                reservation has been confirmed and fully paid. We're excited to serve you.
                            @else
                                Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! We have
                                received
                                your reservation request and will process it shortly.
                            @endif
                        </p>

                        @if ($booking)
                            <!-- Reference Box -->
                            <div class="reference-box">
                                <div class="reference-label">Booking Reference</div>
                                <div class="reference-number">{{ $booking->booking_number }}</div>
                            </div>

                            <!-- Vehicle Wise Trip Details Section -->
                            <div class="section">
                                <h2 class="section-title">
                                    <span class="icon">{{ $tourOnlyBooking ? '🗺️' : '🚗' }}</span>
                                    {{ $tourOnlyBooking ? 'Tour itinerary and booking details' : 'Vehicle Wise Trip Details' }}
                                </h2>
                                @if ($booking->bookingItems->count() > 0)
                                    @foreach ($booking->bookingItems as $index => $item)
                                        <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" :source_currency="$bookingCurrencyCode" :show_pricing="true" />
                                    @endforeach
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
                                        <td>{{ $customerName }}</td>
                                    </tr>
                                    <tr>
                                        <td>Email</td>
                                        <td>{{ $checkoutContact['email'] ?? $booking->customer?->user?->email ?? 'N/A' }}</td>
                                    </tr>
                                    <tr>
                                        <td>Phone</td>
                                        <td>{{ $checkoutContact['phone'] ?? $booking->customer?->user?->phone ?? 'N/A' }}</td>
                                    </tr>
                                    @if ($booking->customer->identification ?? null)
                                        <tr>
                                            <td>ID Type</td>
                                            <td>{{ $booking->customer->identification }}</td>
                                        </tr>
                                    @endif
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

                            @unless ($isQuotation)
                            <!-- Payment Summary Section -->
                            <div class="section">
                                <h2 class="section-title">
                                    <span class="icon">💳</span> Payment Summary
                                </h2>
                                <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :source_currency="$bookingCurrencyCode" :advance_percentage="$advancePercentage" />
                            </div>
                            @endunless
                            @if ($booking->special_requirements)
                                <div class="section">
                                    <h2 class="section-title">
                                        <span class="icon">📋</span> Special Requirements
                                    </h2>
                                    <p style="color: #555; line-height: 1.6; margin: 0;">
                                        {{ $booking->special_requirements }}
                                    </p>
                                </div>
                            @endif

                            <div class="divider"></div>

                            @if ($booking->acceptedTerms && $booking->acceptedTerms->count())
                                <div class="section">
                                    <h2 class="section-title">
                                        <span class="icon">📜</span> Accepted Terms & Conditions
                                    </h2>
                                    @foreach ($booking->acceptedTerms as $bt)
                                        @php $tc = $bt->terms; @endphp
                                        <div class="term-item mb-3">
                                            <h6 style="margin:0; font-weight:700">{{ $tc->title ?? 'Terms' }}
                                                {{-- <small
                                                    style="font-weight:400; font-size:12px">v{{ $bt->terms_version ?? ($tc->version ?? '1') }}</small> --}}
                                            </h6>
                                            <div class="transaction-terms-content" style="margin-top:6px">{{ \App\Services\PendingPaymentManager::quotationTermText((string) ($tc->content ?? '')) }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <!-- What's Next Section -->
                            <div class="section">
                                <h2 class="section-title">
                                    <span class="icon">📌</span> What's Next?
                                </h2>

                                @if ($isQuotation)
                                    <div class="highlight-box info">
                                        <h3>Your Request Has Been Received</h3>
                                        <ol class="quotation-next-steps">
                                            <li>We’ll contact you at <strong>{{ $booking->customer->phone ?? 'your provided number' }}</strong> with an offer.</li>
                                            <li>Offer prices are valid for 7 days.</li>
                                            <li>The payment link sent by email expires after 7 days. Contact us if it has expired.</li>
                                        </ol>
                                    </div>
                                @elseif($isPartialPayment)
                                    <div class="highlight-box success">
                                        <h3>✓ Booking Confirmed — {{ $isAdvancePayment ? 'Advance' : 'Partial' }} Payment Received</h3>
                                        <p>Your booking is confirmed. You have paid {{ $paymentPercentage }}% of the total
                                            ({{ $currencySymbol }} {{ number_format($displayAmount($amountPaid), $currencyDigits) }}).</p>
                                        <p><strong>{{ $tourOnlyBooking ? 'Remaining balance due under your Tour terms:' : 'Remaining balance due at vehicle pickup:' }}</strong> {{ $currencySymbol }}
                                            {{ number_format($displayAmount($balanceDue), $currencyDigits) }}
                                        </p>
                                        @unless ($tourOnlyBooking)
                                            <p class="mb-0">Please bring your valid ID and driver's licence to pickup. Arrive 15 minutes before your scheduled pickup time.</p>
                                        @endunless
                                    </div>
                                @elseif($isPayOnCheckin)
                                    <div class="highlight-box success">
                                        <h3>✓ {{ $tourOnlyBooking ? 'Pay Later' : 'Pay on Check-in' }}</h3>
                                        <p>{{ $tourOnlyBooking ? 'Your booking is confirmed. Please pay the full amount according to the Tour booking terms.' : 'Your booking is confirmed. Please pay the full amount when you check-in to collect the vehicle.' }}</p>
                                        <p><strong>{{ $tourOnlyBooking ? 'Amount Due:' : 'Amount Due at Check-in:' }}</strong> {{ $currencySymbol }}
                                            {{ number_format(max(0, $displayAmount($booking->total_estimated)), $currencyDigits) }}</p>
                                        <p style="margin-bottom: 8px;"><strong>Important Reminders:</strong></p>
                                        <ul>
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
                                    <div class="highlight-box warning">
                                        <h3>⏳ Complete Your Payment</h3>
                                        <p>Click the button below to securely complete your payment online using WebXPay:
                                        </p>

                                        <!-- Payment Link CTA -->
                                        <div class="btn-container" style="margin: 20px 0;">
                                            @if (!$isFallbackPaymentLink)
                                                <a href="{{ $paymentLink }}" class="btn btn-new">
                                                    Pay {{ $currencySymbol }}
                                                    {{ number_format(max(0, $displayAmount($booking->amount_to_pay ?? $booking->total_estimated)), $currencyDigits) }}
                                                </a>
                                                <p
                                                    style="text-align: center; color: #717171; font-size: 13px; margin: 10px 0;">
                                                    <span style="color: #28a745;">✓ Secure SSL Encryption</span> •
                                                    <span style="color: #28a745;">✓ All Major Cards Accepted</span> •
                                                    <span style="color: #28a745;">✓ Instant Confirmation</span>
                                                </p>
                                            @else
                                                <div class="highlight-box warning" style="text-align:center;">
                                                    <p style="font-weight:600;">We couldn't generate a secure direct payment
                                                        link for this booking.</p>
                                                    <p>Please <a
                                                            href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}"
                                                            style="color:var(--primary-color1, #BF2629); text-decoration:none;">contact support</a>
                                                        or
                                                        visit our <a href="{{ route('checkout') }}"
                                                            style="color:var(--primary-color1, #BF2629); text-decoration:none;">checkout page</a>
                                                        to
                                                        complete your payment.</p>
                                                </div>
                                            @endif
                                        </div>

                                        <p style="margin-bottom: 0; font-style: italic; font-size: 13px;">Secure payment
                                            powered
                                            by WebXPay. Your booking will be confirmed immediately after successful payment.
                                        </p>
                                    </div>
                                @elseif($isFullPayment)
                                    <div class="highlight-box success">
                                        <h3>✓ Your Booking is Fully Paid!</h3>
                                        <p>Your payment has been successfully processed and your vehicle will be prepared
                                            and ready for pickup on
                                            <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.
                                        </p>
                                        {{-- <p style="margin-bottom: 8px;"><strong>Important Reminders:</strong></p>
                                        <ul>
                                            <li>Bring valid government-issued ID/Passport</li>
                                            <li>Bring a valid driver's license</li>
                                            <li>A credit card may be required for security deposit</li>
                                            <li>Arrive 15 minutes before scheduled pickup time</li>
                                        </ul> --}}
                                    </div>
                                @else
                                    <div class="highlight-box success">
                                        <h3>✓ Your Booking is Confirmed!</h3>
                                        <p>Your vehicle will be prepared and ready for pickup on
                                            <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.
                                        </p>
                                        {{-- <p style="margin-bottom: 8px;"><strong>Important Reminders:</strong></p>
                                        <ul>
                                            <li>Bring valid government-issued ID/Passport</li>
                                            <li>Bring a valid driver's license</li>
                                            <li>A credit card may be required for security deposit</li>
                                            <li>Arrive 15 minutes before scheduled pickup time</li>
                                        </ul> --}}
                                    </div>
                                @endif
                            </div>

                            <!-- Need Assistance Section -->
                            <div class="section">
                                <h2 class="section-title">
                                    <span class="icon">📞</span> Need Assistance?
                                </h2>
                                <p style="color: #555; margin-bottom: 15px;">If you have any questions about your booking,
                                    please contact us:</p>
                                <table class="info-table">
                                    <tr>
                                    @if($supportPhone)
                                        <tr>
                                            <td>Phone</td>
                                            <td><a href="tel:{{ $supportPhoneTel }}" style="color: var(--primary-color1, #BF2629); text-decoration: none;">{{ $supportPhone }}</a></td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td>Email</td>
                                        <td><a href="mailto:{{ $supportEmail }}"
                                                style="color: var(--primary-color1, #BF2629); text-decoration: none;">{{ $supportEmail }}</a>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Website</td>
                                        <td><a href="{{ $supportWebsite }}"
                                                style="color: var(--primary-color1, #BF2629); text-decoration: none;">{{ $supportWebsite }}</a>
                                        </td>
                                    </tr>
                                    @if($supportWhatsapp)
                                        <tr>
                                            <td>WhatsApp</td>
                                            <td><a href="https://wa.me/{{ $supportWhatsappUrl }}"
                                                    style="color: var(--primary-color1, #BF2629); text-decoration: none;">{{ $supportWhatsapp }}</a></td>
                                        </tr>
                                    @endif
                                </table>
                                <p style="text-align: center; color: #717171; margin-top: 15px; font-size: 13px;">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Our customer support team is available 24/7 to assist you.' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</p>
                                @if($supportPhone)
                                    <div style="text-align: center; margin-top: 15px;">
                                        <a href="tel:{{ $supportPhoneTel }}" class="btn btn-outline-danger" style="border-radius: 20px; font-weight: 600; padding: 10px 24px; display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                                            <i class="bi bi-telephone-fill"></i> {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}: {{ $supportPhone }}
                                        </a>
                                    </div>
                                @endif
                            </div>

                            <!-- CTA Button -->
                            <div class="btn-container">
                                @if ($isPending)
                                    @php
                                        $paymentLink = \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
                                        $isFallbackPaymentLink = $paymentLink === route('checkout');
                                    @endphp
                                    @if (!$isFallbackPaymentLink)
                                        <a href="{{ $paymentLink }}" class="btn btn-new">Complete Payment -
                                            {{ $currencySymbol }}
                                            {{ number_format(max(0, $displayAmount($booking->amount_to_pay ?? $booking->total_estimated - ($booking->amount_paid ?? 0))), $currencyDigits) }}</a>
                                    @else
                                        <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}"
                                            class="btn btn-new">Contact Support to Complete Payment</a>
                                    @endif
                                @elseif($isPaid)
                                    <a href="{{ route('home') }}" class="btn btn-new">Visit Our Website</a>
                                @else
                                    <a href="{{ route('home') }}" class="btn btn-new">Visit Our Website</a>
                                @endif
                            </div>

                            <p style="text-align: center; color: #555; font-size: 15px;">Thank you for choosing
                                {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We look forward to serving you!</p>
                        @elseif ($isTourInquiry)
                            @php
                                $tourPayload = (array) ($tourInquiry->payload ?? []);
                                $tourQuote = is_array($tourPayload['quote'] ?? null) ? $tourPayload['quote'] : [];
                                $tourEstimate = is_array($tourPayload['estimate'] ?? null) ? $tourPayload['estimate'] : (is_array($tourPayload['route_price'] ?? null) ? $tourPayload['route_price'] : []);
                                $hasTourQuotePrice = is_numeric($tourQuote['total_amount'] ?? null);
                                $tourPriceAmount = $hasTourQuotePrice ? (float) $tourQuote['total_amount'] : (is_numeric($tourEstimate['amount'] ?? null) ? (float) $tourEstimate['amount'] : null);
                                $tourPriceCurrency = strtoupper((string) ($hasTourQuotePrice ? ($tourQuote['currency'] ?? $currencyCode) : ($tourEstimate['currency'] ?? $currencyCode)));
                                $tourPriceDisplay = $tourPriceAmount !== null
                                    ? app(\App\Services\CurrencyService::class)->convert($tourPriceAmount, $tourPriceCurrency, $currencyCode)
                                    : null;
                                $tourDistanceKm = $tourQuote['distance_km'] ?? data_get($tourPayload, 'route_summary.distance_km');
                                $hasTourDistance = is_numeric($tourDistanceKm);
                            @endphp
                            <div class="reference-box">
                                <div class="reference-label">Quote Reference</div>
                                <div class="reference-number">{{ data_get($tourPayload, 'quotation_number', $tourInquiry->inquiry_number) }}</div>
                            </div>
                            <div class="section">
                                <h2 class="section-title"><span class="icon">🗺️</span> Tour plan received</h2>
                                <x-quotation-inquiry-item :inquiry="$tourInquiry" />
                            </div>
                            @if ($tourPriceDisplay !== null)
                                <div class="border rounded-3 p-3 my-3" style="background:#f8fafc; border-color:#dbe3ec !important;">
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <div><strong>{{ $hasTourQuotePrice ? 'Existing Tour quote' : 'Estimated Tour price' }}</strong>
                                            @if (!$hasTourQuotePrice)
                                                <div class="text-muted small">Estimate only; the final price will be confirmed by our team.</div>
                                            @endif
                                            @if ($hasTourDistance)
                                                <div class="text-muted small">Estimated distance: {{ number_format((float) $tourDistanceKm, 1) }} km</div>
                                            @endif
                                        </div>
                                        <strong class="text-danger fs-5">{{ getCurrencySymbol($currencyCode) }}{{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($tourPriceDisplay, $currencyCode), $currencyDigits) }} <small>{{ $currencyCode }}</small></strong>
                                    </div>
                                </div>
                            @else
                                <div class="border rounded-3 p-3 my-3" style="background:#f8fafc; border-color:#dbe3ec !important;"><strong>Tour price</strong><div class="text-muted small">We’ll review your itinerary and confirm the price with your quote.</div></div>
                            @endif
                            <div class="highlight-box info">
                                <p class="mb-0">This is a price request. No vehicle has been reserved and no payment has been taken.</p>
                            </div>
                            <div class="btn-container">
                                <a href="{{ route('tours.index') }}" class="btn btn-new">Plan another Tour</a>
                                <a href="{{ route('home') }}" class="btn btn-outline-primary">Visit our website</a>
                            </div>
                        @elseif ($quotationInquiry)
                            @php
                                $quotePayload = (array) ($quotationInquiry->payload ?? []);
                            @endphp
                            <div class="reference-box">
                                <div class="reference-label">Quote Reference</div>
                                <div class="reference-number">{{ data_get($quotePayload, 'quotation_number', $quotationInquiry->inquiry_number) }}</div>
                            </div>
                            <div class="section">
                                <h2 class="section-title"><span class="icon">🚗</span> Vehicle quotation request</h2>
                                <x-quotation-inquiry-item :inquiry="$quotationInquiry" />
                            </div>
                            <div class="highlight-box info"><p class="mb-0">This is a price request. No vehicle has been reserved and no payment has been taken.</p></div>
                            <div class="btn-container"><a href="{{ route('home') }}" class="btn btn-new">Visit our website</a></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif
@endsection

@push('styles')
    <style>
        .checkout-success { padding-top: 1.5rem !important; padding-bottom: 1.5rem !important; }
        .checkout-success > .container > .row > .card { padding: 1.25rem !important; }
        .checkout-success .email-content { font-size: 14px; line-height: 1.5; }
        .checkout-success .email-content :is(p, td, li) { font-size: 14px; line-height: 1.5; }
        .checkout-success .intro-text { margin-bottom: 16px; }
        .checkout-success .section { margin-bottom: 12px; }
        .checkout-success .section-title { margin-bottom: 7px; padding-bottom: 5px; font-size: 16px; }
        .checkout-success .reference-box { margin: 16px 0; }
        .checkout-success .highlight-box { padding: 11px 14px; margin: 10px 0; }
        .checkout-success .highlight-box h3 { margin-bottom: 7px; font-size: 15px; }
        .checkout-success .highlight-box p { margin: 5px 0; font-size: 13px; }
        .greeting {
            font-size: 15px;
            color: #333333;
            margin-bottom: 0;
            line-height: 1.6;
        }

        .greeting strong {
            color: var(--primary-color1, #BF2629);
        }

        .intro-text {
            font-size: 14px;
            color: #555555;
            line-height: 1.55;
            margin-bottom: 14px;
        }

        /* Reference Box */
        .reference-box {
            background: #f7f7f8;
            border: 1px solid #e5e7eb;
            border-left: 4px solid var(--primary-color1, #BF2629);
            border-radius: 8px;
            padding: 10px 15px;
            margin: 16px 0;
        }

        .reference-label {
            font-size: 12px;
            color: #717171;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 0;
        }

        .reference-number {
            font-size: 20px;
            font-weight: 700;
            color: var(--primary-color1, #BF2629);
            letter-spacing: 1px;
        }

        /* Section */
        .section {
            margin-bottom: 18px;
        }

        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-color1, #BF2629);
            margin-bottom: 7px;
            padding-bottom: 5px;
            border-bottom: 2px solid var(--primary-color1, #BF2629);
            display: flex;
            align-items: center;
        }

        .section-title .icon {
            margin-right: 10px;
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

        .booking-payment-summary .booking-payment-total-row td {
            padding-top: 8px;
            padding-bottom: 8px;
        }

        .booking-payment-summary .booking-payment-total-row td:last-child {
            font-size: 18px;
            font-weight: 800;
            color: var(--primary-color1, #BF2629);
        }

        .booking-payment-summary .booking-payment-due-row td {
            padding-top: 6px;
            padding-bottom: 6px;
        }

        /* Highlight Box */
        .highlight-box {
            background-color: #f8f9fa;
            border-left: 4px solid var(--primary-color1, #BF2629);
            border-radius: 0 8px 8px 0;
            padding: 14px 18px;
            margin: 14px 0;
        }

        .highlight-box.success {
            background-color: #f0fdf4;
            border-left-color: #22c55e;
        }

        .highlight-box.warning {
            background-color: #fffbeb;
            border-left-color: #f59e0b;
        }

        .highlight-box.info {
            background-color: #eff6ff;
            border-left-color: #3b82f6;
        }

        .highlight-box h3 {
            margin: 0 0 12px 0;
            font-size: 16px;
            font-weight: 600;
        }

        .highlight-box.success h3 {
            color: #16a34a;
        }

        .highlight-box.warning h3 {
            color: #d97706;
        }

        .highlight-box.info h3 {
            color: #2563eb;
        }

        .highlight-box p {
            margin: 8px 0;
            font-size: 14px;
            color: #555555;
            line-height: 1.6;
        }

        .highlight-box ul {
            margin: 12px 0 0 0;
            padding-left: 20px;
        }

        .highlight-box li {
            font-size: 14px;
            color: #555555;
            margin-bottom: 6px;
            line-height: 1.5;
        }

        /* Button */
        .btn-container {
            text-align: center;
            margin: 18px 0;
        }

        .btn-new {
            display: inline-block;
            padding: 10px 24px;
            background: linear-gradient(135deg, #15803d 0%, #166534 100%);
            color: #ffffff !important;
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(21, 128, 61, 0.24);
        }

        .btn-new:hover,
        .btn:hover {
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

        .status-paid {
            background-color: #dcfce7;
            color: #16a34a;
        }

        .status-pending {
            background-color: #fef3c7;
            color: #d97706;
        }

        .status-processing {
            background-color: #dbeafe;
            color: #2563eb;
        }

        /* Divider */
        .divider {
            height: 1px;
            background: linear-gradient(to right, transparent, #e5e7eb, transparent);
            margin: 16px 0;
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
            color: var(--primary-color1, #BF2629);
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
            color: var(--primary-color1, #BF2629);
        }

        .copyright {
            font-size: 12px;
            color: #999999;
            margin-top: 15px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .reference-number {
                font-size: 18px;
            }

            .btn-new {
                padding: 10px 20px;
                font-size: 14px;
            }
        }
    </style>
    <link rel="stylesheet"
        href="{{ assetVersion(theme_asset('checkout_stylesheet') ?? 'assets/css/checkout-theme-01.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/customer-transaction-pages.css') }}">
@endpush

@push('scripts')
    @if (
        filter_var($settings['google_analytics_booking_events'] ?? false, FILTER_VALIDATE_BOOLEAN) &&
            $booking &&
            ($isFullPayment || $isAdvancePayment))
        <script>
            (() => {
                const bookingEvent = {
                    transaction_id: @json((string) $booking->id),
                    value: {{ $amountPaid }},
                    currency: @json((string) $bookingCurrencyCode)
                };

                const bookingTrackingViaTagManager = @json(filter_var($settings['google_analytics_via_tag_manager'] ?? false, FILTER_VALIDATE_BOOLEAN) && !empty($settings['google_tag_manager_id']));
                window.__dispatchTrackingEvent(bookingTrackingViaTagManager ? 'all' : 'analytics', function () {
                    if (bookingTrackingViaTagManager) {
                        window.dataLayer = window.dataLayer || [];
                        window.dataLayer.push({ event: 'booking_confirmed', ...bookingEvent });
                    } else if (typeof window.gtag === 'function') {
                        window.gtag('event', 'booking_confirmed', bookingEvent);
                    }
                });
            })();
        </script>
    @endif
    <script>
        // Consume the one-time currency seed. Currency switching reloads this page,
        // so leaving it in the URL would reset the visitor to the booking currency.
        (() => {
            const url = new URL(window.location.href);
            if (url.searchParams.has('initial_currency')) {
                url.searchParams.delete('initial_currency');
                window.history.replaceState({}, document.title, url.pathname + url.search + url.hash);
            }
        })();
    </script>
    @if (
        !empty($settings['google_ads_conversion_id']) &&
            !empty($settings['google_ads_conversion_label']) &&
            $booking &&
            ($isFullPayment || $isAdvancePayment))
        @php
            // Determine if this is a new customer
            // Check if customer has any previous paid bookings
            $isNewCustomer = false;
            if ($booking->customer) {
                $previousPaidBookings = \App\Models\Booking\Booking::where('customer_id', $booking->customer_id)
                    ->where('id', '!=', $booking->id)
                    ->where('payment_status', 'paid')
                    ->count();
                $isNewCustomer = $previousPaidBookings === 0;
            }
        @endphp
        <!-- Google Ads Conversion Tracking -->
        <script>
            // Wait for gtag to be available before firing conversion
            (function() {
                var maxAttempts = 10;
                var attempts = 0;
                var checkInterval = 200; // Check every 200ms

                function fireConversion() {
                    if (typeof window.gtag === 'function') {
                        window.__dispatchTrackingEvent('advertising', function () {
                            window.gtag('event', 'conversion', {
                                'send_to': '{{ $settings['google_ads_conversion_id'] }}/{{ $settings['google_ads_conversion_label'] }}',
                                'value': {{ $isPartialPayment ? $amountPaid : $totalPaymentAmount }},
                                'currency': '{{ $currencyCode }}',
                                'transaction_id': @json((string) $booking->booking_number),
                                'new_customer': {{ $isNewCustomer ? 'true' : 'false' }}
                            });
                        });
                    } else {
                        attempts++;
                        if (attempts < maxAttempts && window.__trackingConsent.analytics && window.__trackingConsent.advertising) {
                            console.log('Waiting for gtag to load... (attempt ' + attempts + '/' + maxAttempts + ')');
                            setTimeout(fireConversion, checkInterval);
                        } else {
                            console.error('Google Ads Conversion Tracking - gtag not loaded after ' + maxAttempts +
                                ' attempts');
                            console.error('Conversion not tracked for booking: {{ $booking->booking_number }}');
                        }
                    }
                }

                // Start checking for gtag
                if (!window.__trackingConsentRequired || (window.__trackingConsent.analytics && window.__trackingConsent.advertising)) {
                    fireConversion();
                }
            })();
        </script>
    @endif

    <script>
        $(document).ready(function() {
            // Copy booking reference to clipboard on click
            $('.reference-number').on('click', function() {
                const referenceNumber = $(this).text().trim();

                if (navigator.clipboard) {
                    navigator.clipboard.writeText(referenceNumber).then(function() {
                        // Show temporary tooltip
                        const $ref = $('.reference-number');
                        const originalText = $ref.text();
                        $ref.html('<i class="bi bi-check-circle-fill text-success"></i> Copied!');

                        setTimeout(function() {
                            $ref.text(originalText);
                        }, 2000);
                    }).catch(function(err) {
                        console.error('Failed to copy:', err);
                    });
                }
            });

            // Add cursor pointer and title to booking reference
            $('.reference-number').css('cursor', 'pointer').attr('title', 'Click to copy reference number');
        });
    </script>
@endpush
