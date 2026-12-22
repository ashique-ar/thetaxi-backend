@extends('emails.layouts.master')

@section('title', ($booking->status === 'quotation_requested' ? 'Your Quotation Request Has Been Submitted' : 'Booking Confirmation') . ' - ' . config('app.name'))

@section('header_title')
    @if (in_array($booking->payment_status, ['paid', 'partially_paid'], true))
        Booking Confirmed!
    @elseif($booking->status === 'quotation_requested')
        Your Quotation Request Has Been Submitted
    @else
        Booking Received
    @endif
@endsection

@section('header_subtitle', 'Your Premium Transport Experience Awaits')

@section('content')
    @php
        // Keep all persisted checkout amounts paired with their snapshot currency.
        $currencyCode = getBookingDisplayCurrency($booking);
        $currencyDigits = app(\App\Services\CurrencyService::class)->fractionDigits($currencyCode);
        $tourOnlyBooking = $booking->bookingItems->count() === 1
            && filled(data_get($booking->bookingItems->first()->metadata, 'tour_itinerary_id'));
        $hasDriverService = $booking->bookingItems->contains(fn ($item) => !(bool) $item->is_self_driven);
        $workflowData = is_string($booking->workflow_data)
            ? json_decode($booking->workflow_data, true)
            : $booking->workflow_data ?? [];
        $checkoutContact = (array) ($workflowData['checkout_contact'] ?? []);
        $customerName = trim((string) ($checkoutContact['first_name'] ?? '').' '.(string) ($checkoutContact['last_name'] ?? ''))
            ?: ($booking->customer->full_name ?? 'Valued Customer');
        $customerEmail = array_key_exists('email', $checkoutContact) ? $checkoutContact['email'] : ($booking->customer->email ?? null);
        $customerPhone = array_key_exists('phone', $checkoutContact) ? $checkoutContact['phone'] : ($booking->customer->phone ?? null);
        $customerAddress = array_key_exists('address', $checkoutContact) ? $checkoutContact['address'] : ($booking->customer->address ?? null);
        $customerCity = array_key_exists('city', $checkoutContact) ? $checkoutContact['city'] : ($booking->customer->city ?? null);
        $customerCountry = array_key_exists('country', $checkoutContact) ? $checkoutContact['country'] : ($booking->customer->country ?? null);
        $bookingTotalAmount = (float) ($booking->total_actual ?? $booking->total_estimated ?? 0);
        $recordedPaidAmount = $booking->payment_collected_amount ?? $booking->amount_paid;
        $bookingPaidAmount = $recordedPaidAmount !== null && (float) $recordedPaidAmount > 0
            ? (float) $recordedPaidAmount
            : ($booking->payment_status === 'paid'
                ? $bookingTotalAmount
                : ($booking->payment_status === 'partially_paid'
                    ? max(0, $bookingTotalAmount - (float) ($booking->amount_to_pay ?? $bookingTotalAmount))
                    : 0));
        $bookingBalanceDue = max(0, round($bookingTotalAmount - $bookingPaidAmount, 2));
        $isBookingPartialPayment = $booking->payment_status === 'partially_paid'
            || ($bookingPaidAmount > 0 && $bookingBalanceDue > 0.01);
        $isBookingFullyPaid = $booking->payment_status === 'paid'
            || ($bookingPaidAmount > 0 && $bookingBalanceDue <= 0.01);
        $bookingPaidPercentage = $bookingTotalAmount > 0 ? round($bookingPaidAmount / $bookingTotalAmount * 100, 2) : 0;
        $cartItems = $workflowData['cart_items'] ?? [];
        $pickupLocation = is_string($booking->pickup_location)
            ? json_decode($booking->pickup_location, true)
            : $booking->pickup_location;
        $dropoffLocation = is_string($booking->dropoff_location)
            ? json_decode($booking->dropoff_location, true)
            : $booking->dropoff_location;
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

    @if (($emailTheme ?? 'default') === 'theme-04')
        @include('emails.themes.theme-04.checkout-confirmation')
    @else
    <!-- Greeting -->
    <p class="greeting">
        Dear <strong>{{ $customerName }}</strong>,
    </p>

    <p class="intro-text">
        @if ($isBookingPartialPayment)
            Thank you for your payment. {{ $bookingPaidPercentage }}% of your booking total has been received; the remaining balance is {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($bookingBalanceDue, $currencyCode), $currencyDigits) }}.
        @elseif ($isBookingFullyPaid)
            Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! Your reservation has been
            confirmed and we're excited to serve you.
        @elseif($booking->status === 'quotation_requested')
            Thank you for your quotation request. Our team will review your requirements and get back to you within 24
            hours.
        @else
            Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! We have received your
            reservation request and will process it shortly.
        @endif
    </p>

    @if ((int) data_get($workflowData, 'hotel_transfer.inquiry_count', 0) > 0)
        <div role="status" style="margin:20px 0;padding:14px 16px;border:1px solid #f2d18b;border-radius:8px;background:#fff8e8;color:#563c08;line-height:1.5">
            <strong>Hotel transfer quote follow-up</strong><br>
            {{ (int) data_get($workflowData, 'hotel_transfer.inquiry_count') }} transfer leg(s) need a price confirmation from our team. Any directly priced legs are included in this booking. We will contact you about the pending legs.
        </div>
    @endif

    <!-- Reference Box -->
    <div class="reference-box">
        <div class="reference-label">Booking Reference</div>
        <div class="reference-number">{{ $booking->booking_number }}</div>
    </div>

    <!-- Booking item details -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">{{ $tourOnlyBooking ? '🗺️' : '🚗' }}</span>
            {{ $tourOnlyBooking ? 'Tour itinerary and booking details' : 'Vehicle Wise Trip Details' }}
        </h2>
        @if ($booking->bookingItems->count() > 0)
            @foreach ($booking->bookingItems as $index => $item)
                <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" />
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
                <td>{{ $customerEmail ?: 'N/A' }}</td>
            </tr>
            <tr>
                <td>Phone</td>
                <td>{{ $customerPhone ?: 'N/A' }}</td>
            </tr>
            @if ($booking->customer->identification ?? null)
                <tr>
                    <td>Identification</td>
                    <td>{{ $booking->customer->identification }}</td>
                </tr>
            @endif
            @if (!empty($customerAddress))
                <tr>
                    <td>Address</td>
                    <td>{{ $customerAddress }}</td>
                </tr>
            @endif
            @if (!empty($customerCity))
                <tr>
                    <td>City</td>
                    <td>{{ $customerCity }}</td>
                </tr>
            @endif
            @if (!empty($customerCountry))
                <tr>
                    <td>Country</td>
                    <td>{{ $customerCountry }}</td>
                </tr>
            @endif
        </table>
    </div>

    <!-- Payment Summary Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">💳</span> Payment Summary
        </h2>
        <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :advance_percentage="$advancePercentage" />
    </div>

    @if ($booking->special_requirements)
        <div class="section">
            <h2 class="section-title">
                <span class="icon">📋</span> Special Requirements
            </h2>
            <p style="color: #555; line-height: 1.6; margin: 0;">{{ $booking->special_requirements }}</p>
        </div>
    @endif

    @if (!empty($workflowData['flight_details']))
        <div class="section">
            <h2 class="section-title">
                <span class="icon">✈️</span> Flight Information
            </h2>
            @php $flight = $workflowData['flight_details']; @endphp
            <table class="info-table">
                <tr>
                    <td>Airline</td>
                    <td>{{ $flight['airline'] ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td>Flight Number</td>
                    <td>{{ $flight['flight_number'] ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td>Arrival Date</td>
                    <td>{{ $flight['arrival_date'] ?? 'N/A' }}</td>
                </tr>
                <tr>
                    <td>Arrival Time</td>
                    <td>{{ $flight['arrival_time'] ?? 'N/A' }}</td>
                </tr>
            </table>
        </div>
    @endif

    <div class="divider"></div>

    @if ($booking->acceptedTerms && $booking->acceptedTerms->count())
        <div class="section">
            <h2 class="section-title">
                <span class="icon">📜</span> Terms & Conditions
            </h2>
            @foreach ($booking->acceptedTerms as $bt)
                @php $tc = $bt->terms; @endphp
                <div class="term-item mb-3">
                    <h6 style="margin:0; font-weight:700">{{ $tc->title ?? 'Terms' }}
                    </h6>
                    <div style="color:#555;margin-top:6px;line-height:1.55">{!! nl2br(e(\App\Services\PendingPaymentManager::quotationTermText((string) ($tc->content ?? '')))) !!}</div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- What's Next Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">📌</span> What's Next?
        </h2>

        @if ($booking->status === 'quotation_requested')
            <div class="highlight-box info">
                <h3>Your Request Has Been Received</h3>
                <p><strong>Next:</strong> We'll contact you at
                    <strong>{{ $customerPhone ?: 'your provided number' }}</strong>  as soon as possible
                </p>
                <p><strong>Then:</strong> You'll receive trip pricing and available vehicle options</p>
                <p style="margin-bottom: 0;">When you’re ready, we’ll send a payment link to
                    confirm your booking</p>
            </div>
        @elseif($isBookingPartialPayment || $isBookingFullyPaid)
            @php
                $actualAmountPaid = $bookingPaidAmount;
                $actualPercentagePaid = $bookingPaidPercentage;
            @endphp
            <div class="highlight-box success">
                <h3>✓ Your Booking is Confirmed!</h3>
                   <p>Your booking is confirmed{{ $tourOnlyBooking ? '.' : ', and your vehicle will be prepared and ready for pickup on' }}
                    @unless ($tourOnlyBooking)
                    <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.
                    @endunless
                </p>
                @if ($hasDriverService)
                    <p>Driver Details will be shared with you before 3 hours of pickup time.</p>
                @endif
                @if($isBookingFullyPaid)
                    <p>You have successfully paid the <strong>full amount</strong>
                        ({{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $actualAmountPaid), $currencyCode), $currencyDigits) }}).</p>
                @else
                    <p>You have successfully paid {{ $actualPercentagePaid }}% {{ $booking->payment_type === 'advance' ? 'advance' : 'partial payment' }}
                        ({{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $actualAmountPaid), $currencyCode), $currencyDigits) }}).</p>
                    <p><strong>{{ $tourOnlyBooking ? 'Remaining balance due according to your Tour booking terms:' : 'Remaining balance due at vehicle pickup:' }}</strong>
                        {{ $currencyCode }}
                        {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $bookingBalanceDue), $currencyCode), $currencyDigits) }}
                    </p>
                @endif
            </div>
        @elseif($booking->payment_type === 'checkin')
            <div class="highlight-box success">
                <h3>✓ Pay on Check-in</h3>
                <p>Your booking is confirmed. Please pay the full amount when you check-in to collect the vehicle.</p>
                <p><strong>Amount Due at Check-in:</strong> {{ $currencyCode }}
                    {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->total_estimated), $currencyCode), $currencyDigits) }}</p>
            </div>
        @elseif($booking->payment_status === 'pending')
            @php
                $paymentLink = \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
                $isFallbackPaymentLink = $paymentLink === route('checkout');
            @endphp
            <div class="highlight-box warning">
                <h3>⏳ Complete Your Payment</h3>
                <p>Click the button below to securely complete your payment online using WebXPay:</p>

                <!-- Payment Link CTA -->
                <div class="btn-container" style="margin: 20px 0;">
                    @if (!$isFallbackPaymentLink)
                        <a href="{{ $paymentLink }}" class="btn"
                            style="display: inline-block; background-color: #15803d; background-image: linear-gradient(135deg, #15803d 0%, #166534 100%); box-shadow: 0 4px 12px rgba(21, 128, 61, 0.24); color: #FFFFFF; padding: 15px 40px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 16px;">
                            🔒 Pay
                            {{ $currencyCode }}
                            {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->amount_to_pay ?? $booking->total_estimated), $currencyCode), $currencyDigits) }}
                        </a>
                        <p style="text-align: center; color: #717171; font-size: 13px; margin: 10px 0;">
                            <span style="color: #28a745;">✓ Secure SSL Encryption</span> •
                            <span style="color: #28a745;">✓ All Major Cards Accepted</span> •
                            <span style="color: #28a745;">✓ Instant Confirmation</span>
                        </p>

                        <p style="text-align: center; color: #717171; font-size: 13px; margin: 15px 0;">
                            If the button above doesn't work, copy and paste this link in your browser:<br>
                            <a href="{{ $paymentLink }}"
                                style="color: {{ $brandColor }}; text-decoration: underline; word-break: break-all;">{{ $paymentLink }}</a>
                        </p>
                    @else
                        <div class="highlight-box warning" style="text-align:center;">
                            <p style="font-weight:600;">We couldn't generate a secure direct payment link for this booking.
                            </p>
                            <p>Please <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}"
                                    style="color:{{ $brandColor }}; text-decoration:none;">contact support</a> or visit our <a
                                    href="{{ route('checkout') }}" style="color:{{ $brandColor }}; text-decoration:none;">checkout
                                    page</a> to complete your payment.</p>
                        </div>
                    @endif
                </div>

                <p style="margin-bottom: 0; font-style: italic; font-size: 13px;">Secure payment powered by WebXPay. Your
                    booking will be confirmed immediately after successful payment.</p>
            </div>
        @elseif($booking->payment_type === 'full' && $booking->payment_status === 'paid')
            <div class="highlight-box success">
                <h3>✓ Your Booking is Confirmed!</h3>
                <p>Your payment has been successfully processed and your vehicle will be prepared and ready for pickup on
                    <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.
                </p>
                @if ($hasDriverService)
                    <p>Driver Details will be shared with you before 3 hours of pickup time.</p>
                @endif
            </div>
        @else
            <div class="highlight-box success">
                <h3>✓ Your Booking is Confirmed!</h3>
                <p>Your vehicle will be prepared and ready for pickup on
                    <strong>{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.
                </p>
                @if ($hasDriverService)
                    <p>Driver Details will be shared with you before 3 hours of pickup time.</p>
                @endif
            </div>
        @endif
    </div>

    <!-- Need Assistance Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">📞</span> Need Assistance?
        </h2>
        <p style="color: #555; margin-bottom: 15px;">If you have any questions about your booking, please contact us:</p>
        <table class="info-table">
            <tr>
            @if($supportPhone)
                <tr>
                    <td>Phone</td>
                    <td><a href="tel:{{ $supportPhoneTel }}" style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportPhone }}</a></td>
                </tr>
            @endif
            <tr>
                <td>Email</td>
                <td><a href="mailto:{{ $supportEmail }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportEmail }}</a>
                </td>
            </tr>
            <tr>
                <td>Website</td>
                <td><a href="{{ $supportWebsite }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportWebsite }}</a></td>
            </tr>
            @if($supportWhatsapp)
                <tr>
                    <td>WhatsApp</td>
                    <td><a href="https://wa.me/{{ $supportWhatsappUrl }}" style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportWhatsapp }}</a></td>
                </tr>
            @endif
        </table>
        <p style="text-align: center; color: #717171; margin-top: 15px; font-size: 13px;">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Our customer support team is available 24/7 to assist you.' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</p>
        @if($supportPhone)
            <div style="text-align: center; margin: 20px 0 10px 0;">
                <a href="tel:{{ $supportPhoneTel }}"
                    style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 10px 22px; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 14px;">
                    📞 {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}
                </a>
            </div>
        @endif
    </div>

    <!-- CTA Button -->
    <div class="btn-container">
        @if ($booking->payment_status === 'pending')
            @php
                $paymentLink = \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
                $isFallbackPaymentLink = $paymentLink === route('checkout');
            @endphp
            @if (!$isFallbackPaymentLink)
                <a href="{{ $paymentLink }}" class="btn">Complete Payment -
                    {{ $currencyCode }}
                    {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->amount_to_pay ?? ($booking->total_estimated - ($booking->amount_paid ?? 0))), $currencyCode), $currencyDigits) }}</a>
            @else
                <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}" class="btn">Contact
                    Support to Complete Payment</a>
            @endif
        @elseif($booking->payment_status === 'paid')
            <a href="{{ route('home') }}" class="btn">Visit Our Website</a>
        @else
            <a href="{{ route('home') }}" class="btn">Visit Our Website</a>
        @endif
    </div>

    <p style="text-align: center; color: #555; font-size: 15px;">Thank you for choosing
        {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We look forward to serving you!</p>
    @endif
@endsection
