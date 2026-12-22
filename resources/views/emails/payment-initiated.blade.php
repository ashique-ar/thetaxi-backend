@extends('emails.layouts.master')

@section('title', (($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Refundable Deposit Payment' : 'Payment Initiated') . ' - ' . config('app.name'))

@section('header_title', ($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Refundable Deposit Payment' : 'Payment Initiated')

@section('header_subtitle', ($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Pay the refundable security deposit for your booking' : 'Complete your payment to confirm your booking')

@section('content')
    @php
        // Use the checkout snapshot currency for every amount in this email.
        // The ISO code is intentionally shown instead of an ambiguous symbol.
        $currencyCode = getBookingDisplayCurrency($booking);
        $currencyDigits = app(\App\Services\CurrencyService::class)->fractionDigits($currencyCode);
        $tourOnlyBooking = $booking->bookingItems->count() === 1
            && filled(data_get($booking->bookingItems->first()->metadata, 'tour_itinerary_id'));
        $workflowData = is_string($booking->workflow_data)
            ? json_decode($booking->workflow_data, true)
            : ($booking->workflow_data ?? []);
        $checkoutContact = (array) ($workflowData['checkout_contact'] ?? []);
        $customerName = trim((string) ($checkoutContact['first_name'] ?? '') . ' ' . (string) ($checkoutContact['last_name'] ?? ''))
            ?: ($booking->customer?->full_name ?: 'Valued Customer');
        $paymentLink = $paymentLink ?? \App\Helpers\BookingLinkHelper::getPaymentLink($booking);
        $isFallbackPaymentLink = $paymentLink === route('checkout');
    @endphp

    @if (($emailTheme ?? 'default') === 'theme-04')
        @include('emails.themes.theme-04.payment-initiated')
    @else
    <!-- Greeting -->
    <p class="greeting">
        Dear <strong>{{ $customerName }}</strong>,
    </p>

    <p class="intro-text">
        {{ ($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Please pay the refundable security deposit for your booking using the secure link below.' : 'Your payment request has been initiated. Please complete the payment process to confirm your booking.' }}
    </p>

    @if ((int) data_get($workflowData, 'hotel_transfer.inquiry_count', 0) > 0)
        <div role="status" style="margin:20px 0;padding:14px 16px;border:1px solid #f2d18b;border-radius:8px;background:#fff8e8;color:#563c08;line-height:1.5">
            <strong>Hotel transfer quote follow-up</strong><br>
            {{ (int) data_get($workflowData, 'hotel_transfer.inquiry_count') }} transfer leg(s) need a separate price confirmation from our team. The priced legs are included in this payment.
        </div>
    @endif

    <!-- Reference Box -->
    <div class="reference-box">
        <div class="reference-label">Booking Reference</div>
        <div class="reference-number">{{ $booking->booking_number }}</div>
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
                <td>{{ $booking->customer->email ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td>Phone</td>
                <td>{{ $booking->customer->phone ?? 'N/A' }}</td>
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

    <!-- Booking Details Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">{{ $tourOnlyBooking ? '🗺️' : '🚗' }}</span>
            {{ $tourOnlyBooking ? 'Tour itinerary and booking details' : 'Trip Details' }}
        </h2>
        @if ($booking->bookingItems->count() > 0)
            @foreach ($booking->bookingItems as $index => $item)
                <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" />
            @endforeach
        @endif
    </div>

    <!-- Payment Details Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">💳</span> Payment Summary
        </h2>
        <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :amount_due="$amount" />
    </div>
    @php
        $paymentType = $booking->payment_type ?? null;
        $serviceParams = collect();
        foreach ($booking->bookingItems as $bi) {
            $serviceParams->push($bi->service_type ?? ($bi->serviceType?->id ?? null));
        }
        if ($booking->serviceType?->id) {
            $serviceParams->push($booking->serviceType->id);
        }
        $serviceParams = $serviceParams->filter()->unique()->values();

        $applicableTerms = collect();
        if ($serviceParams->count()) {
            foreach ($serviceParams as $s) {
                $applicableTerms = $applicableTerms->merge(
                    \App\Models\TermsAndCondition::getForCheckout($s, $paymentType),
                );
            }
        } else {
            $applicableTerms = \App\Models\TermsAndCondition::getForCheckout(null, $paymentType);
        }
        $applicableTerms = $applicableTerms->unique('id')->values();
    @endphp

    @if ($applicableTerms->count())
        <div class="section">
            <h2 class="section-title"><span class="icon">📜</span> Terms & Conditions</h2>
            @foreach ($applicableTerms as $t)
                <h4 style="margin-top:8px;">{{ $t->title }} @if ($t->service_name)
                        <small class="text-muted">({{ $t->service_name }})</small>
                    @endif
                </h4>
                <div style="color:#555;text-align:left;line-height:1.55;">{!! nl2br(e(\App\Services\PendingPaymentManager::quotationTermText((string) $t->content))) !!}</div>
            @endforeach
        </div>
    @endif

    <div class="divider"></div>

    <!-- Action Required Section with Payment Button -->
    <div class="highlight-box warning">
        <h3>⏳ Action Required</h3>
        <p>Please complete your payment as soon as possible to secure your booking. Your reservation will be confirmed once
            the payment is successfully processed.</p>
    </div>

    <!-- WebXPay Payment CTA -->
    <div class="btn-container">
        @if (!$isFallbackPaymentLink)
            <a href="{{ $paymentLink }}" class="btn"
                style="display: inline-block; background-color: #15803d; background-image: linear-gradient(135deg, #15803d 0%, #166534 100%); box-shadow: 0 4px 12px rgba(21, 128, 61, 0.24); color: #FFFFFF; padding: 15px 40px; text-decoration: none; border-radius: 8px; font-weight: bold; margin: 0; font-size: 16px;">
                    {{ ($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Pay refundable deposit' : 'Pay' }} {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $amount), $currencyCode), $currencyDigits) }}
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
                <p style="font-weight:600;">We couldn't generate a secure direct payment link for this booking.</p>
                <p>Please <a href="mailto:{{ $supportEmail }}" style="color:{{ $brandColor }}; text-decoration:none;">contact
                        support</a> or visit our <a href="{{ route('checkout') }}"
                        style="color:{{ $brandColor }}; text-decoration:none;">checkout page</a> to complete your payment.</p>
            </div>
        @endif
    </div>

    <!-- Need Assistance Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">📞</span> Need Assistance?
        </h2>
        <table class="info-table">
            <tr>
                <td>📧 Email</td>
                <td><a href="mailto:{{ $supportEmail }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportEmail }}</a></td>
            </tr>
            <tr>
                <td>📞 Phone</td>
                <td><a href="tel:{{ $supportPhone }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportPhone }}</a></td>
            </tr>
        </table>
        <p style="text-align: center; color: #717171; margin-top: 15px; font-size: 13px;">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Our customer support team is available 24/7 to assist you.' : ($settings['business_support_offline_text'] ?? 'Contact the team to confirm availability.') }}</p>
        @php
            $supportPhoneTel = preg_replace('/[^0-9+]/', '', $supportPhone ?? '');
        @endphp
        @if(!empty($supportPhoneTel))
            <div style="text-align: center; margin: 20px 0 10px 0;">
                <a href="tel:{{ $supportPhoneTel }}"
                    style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 10px 22px; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 14px;">
                    📞 {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}
                </a>
            </div>
        @endif
    </div>
    @endif
@endsection
