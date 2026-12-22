@php
    $t4SectionHead = "background-color: #f7f7f8; border-bottom: 1px solid #e3e4e7; border-left: 3px solid {$brandColor}; padding: 9px 14px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #17191d;";
    $t4Card = "width: 100%; border-collapse: collapse; border: 1px solid #e3e4e7; border-radius: 6px; margin-bottom: 16px; background-color: #ffffff;";
    $t4Label = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #656970; width: 36%; vertical-align: top;";
    $t4Value = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; font-weight: 500; vertical-align: top;";
    $paymentLink = $booking->payment_status === 'pending' ? \App\Helpers\BookingLinkHelper::getPaymentLink($booking) : null;
    $isFallbackPaymentLink = $paymentLink === route('checkout');
@endphp

<!-- Greeting & Intro -->
<p style="font-size: 13.5px; color: #17191d; margin: 0 0 6px; line-height: 1.5;">
    Dear <strong style="color: {{ $brandColor }};">{{ $customerName }}</strong>,
</p>
<p style="font-size: 13.5px; color: #656970; margin: 0 0 16px; line-height: 1.55;">
    @if ($isBookingFullyPaid || $isBookingPartialPayment)
        Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! Your reservation has been confirmed and we're excited to serve you.
    @elseif($booking->status === 'quotation_requested')
        Thank you for your quotation request. Our team will review your requirements and contact you using the details provided.
    @else
        Thank you for your booking with {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}! We have received your reservation request and will process it shortly.
    @endif
</p>

@if ((int) data_get($workflowData, 'hotel_transfer.inquiry_count', 0) > 0)
    <div style="margin:16px 0;padding:12px 14px;border:1px solid #f2d18b;border-radius:6px;background:#fff8e8;color:#563c08;font-size:12.5px;line-height:1.5">
        <strong>Hotel transfer quote follow-up</strong><br>
        {{ (int) data_get($workflowData, 'hotel_transfer.inquiry_count') }} transfer leg(s) need a price confirmation from our team. Directly priced legs are included in this booking. We will contact you about the pending legs.
    </div>
@endif

<!-- 2-Column At-a-Glance Summary -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 16px;">
    <tr>
        <td width="52%" style="width: 52%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-left: 4px solid {{ $brandColor }}; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Booking Reference</div>
            <div style="font-family: Consolas, Menlo, monospace; font-size: 16px; font-weight: 700; color: {{ $brandColor }}; letter-spacing: 0.8px; margin-bottom: 8px;">{{ $booking->booking_number }}</div>
            @if ($booking->payment_status === 'pending' && !$isFallbackPaymentLink)
                <a href="{{ $paymentLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 7px 14px; border-radius: 4px; text-decoration: none; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    Pay {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->amount_to_pay ?? ($booking->total_estimated - ($booking->amount_paid ?? 0))), $currencyCode), $currencyDigits) }}
                </a>
            @else
                <span style="display: inline-block; background-color: #ffffff; color: #17191d; border: 1px solid #e3e4e7; padding: 4px 10px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    {{ $booking->payment_status === 'paid' ? 'Confirmed' : ($booking->status === 'quotation_requested' ? 'Quote Requested' : 'Received') }}
                </span>
            @endif
        </td>
        <td width="10" style="width: 10px;">&nbsp;</td>
        <td width="48%" style="width: 48%; vertical-align: top; background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Prepared For</div>
            <div style="font-size: 13.5px; font-weight: 700; color: #17191d; margin-bottom: 3px;">{{ $customerName }}</div>
            @if ($customerPhone)<div style="font-size: 12px; color: #656970;">{{ $customerPhone }}</div>@endif
            @if ($customerEmail)<div style="font-size: 12px; color: #656970; word-break: break-all;">{{ $customerEmail }}</div>@endif
        </td>
    </tr>
</table>

<!-- What's Next Status Card (Prioritized at Top) -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">Status &amp; Next Steps</td></tr>
    <tr>
        <td style="padding: 14px 16px; font-size: 13px; color: #17191d; line-height: 1.55;">
            @if ($booking->status === 'quotation_requested')
                <strong style="display: block; margin-bottom: 6px; color: #17191d;">Your Request Has Been Received</strong>
                <p style="margin: 0 0 4px; color: #656970;"><strong style="color: #17191d;">1. Contact:</strong> We'll contact you at <strong style="color: #17191d;">{{ $customerPhone ?: 'your provided number' }}</strong> as soon as possible.</p>
                <p style="margin: 0 0 4px; color: #656970;"><strong style="color: #17191d;">2. Options:</strong> You'll receive trip pricing and available vehicle options.</p>
                <p style="margin: 0; color: #656970;"><strong style="color: #17191d;">3. Confirm:</strong> When you’re ready, we’ll send a payment link to confirm your booking.</p>
            @elseif($isBookingPartialPayment || $isBookingFullyPaid)
                @php
                    $actualAmountPaid = $bookingPaidAmount;
                    $actualPercentagePaid = $bookingPaidPercentage;
                @endphp
                <strong style="display: block; margin-bottom: 6px; color: #17191d;">Your Booking is Confirmed</strong>
                <p style="margin: 0 0 6px; color: #656970;">Your booking is confirmed{{ $tourOnlyBooking ? '.' : ', and your vehicle will be prepared and ready for pickup on' }} @unless ($tourOnlyBooking)<strong style="color: #17191d;">{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.@endunless</p>
                @if ($hasDriverService)<p style="margin: 0 0 6px; color: #656970;">Driver Details will be shared with you before 3 hours of pickup time.</p>@endif
                @if($isBookingFullyPaid)
                    <p style="margin: 0; color: #17191d;">You have successfully paid the <strong>full amount</strong> ({{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $actualAmountPaid), $currencyCode), $currencyDigits) }}).</p>
                @else
                    <p style="margin: 0 0 4px; color: #656970;">You have successfully paid {{ $actualPercentagePaid }}% {{ $booking->payment_type === 'advance' ? 'advance' : 'partial payment' }} ({{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $actualAmountPaid), $currencyCode), $currencyDigits) }}).</p>
                    <p style="margin: 0; color: #17191d;"><strong>{{ $tourOnlyBooking ? 'Remaining balance due according to your Tour booking terms:' : 'Remaining balance due at vehicle pickup:' }}</strong> {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $bookingBalanceDue), $currencyCode), $currencyDigits) }}</p>
                @endif
            @elseif($booking->payment_type === 'checkin')
                <strong style="display: block; margin-bottom: 6px; color: #17191d;">Pay on Check-in</strong>
                <p style="margin: 0 0 6px; color: #656970;">Your booking is confirmed. Please pay the full amount when you check-in to collect the vehicle.</p>
                <p style="margin: 0; color: #17191d;"><strong>Amount Due at Check-in:</strong> {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->total_estimated), $currencyCode), $currencyDigits) }}</p>
            @elseif($booking->payment_status === 'pending')
                <strong style="display: block; margin-bottom: 6px; color: #17191d;">Complete Your Payment</strong>
                @if (!$isFallbackPaymentLink)
                    <p style="margin: 0 0 12px; color: #656970;">Click below to securely complete your payment online using WebXPay:</p>
                    <div style="text-align: center; margin: 12px 0;">
                        <a href="{{ $paymentLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 11px 28px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 13px; text-transform: uppercase; letter-spacing: 0.6px;">
                            Pay {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $booking->amount_to_pay ?? $booking->total_estimated), $currencyCode), $currencyDigits) }}
                        </a>
                    </div>
                    <p style="text-align: center; color: #656970; font-size: 11.5px; margin: 8px 0;">Secure SSL Encryption · All Major Cards Accepted · Instant Confirmation</p>
                    <p style="text-align: center; color: #656970; font-size: 12px; margin: 10px 0 0;">If the button doesn't work, paste this link:<br><a href="{{ $paymentLink }}" style="color: {{ $brandColor }}; word-break: break-all;">{{ $paymentLink }}</a></p>
                @else
                    <p style="margin: 0; color: #656970;">We couldn't generate a secure direct payment link for this booking. Please <a href="mailto:{{ config('mail.from.address', 'bookings@example.com') }}" style="color: {{ $brandColor }};">contact support</a> or visit our <a href="{{ route('checkout') }}" style="color: {{ $brandColor }};">checkout page</a> to complete your payment.</p>
                @endif
            @else
                <strong style="display: block; margin-bottom: 6px; color: #17191d;">Your Booking is Confirmed</strong>
                <p style="margin: 0 0 4px; color: #656970;">{{ $isBookingFullyPaid ? 'Your payment has been successfully processed and your vehicle will be prepared and ready for pickup on' : 'Your vehicle will be prepared and ready for pickup on' }} <strong style="color: #17191d;">{{ \Carbon\Carbon::parse($booking->from_date)->format('F d, Y \a\t g:i A') }}</strong>.</p>
                @if ($hasDriverService)<p style="margin: 0; color: #656970;">Driver Details will be shared with you before 3 hours of pickup time.</p>@endif
            @endif
        </td>
    </tr>
</table>

<!-- Journey / Vehicle Details -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">{{ $tourOnlyBooking ? 'Tour Itinerary & Booking Details' : 'Vehicle & Trip Details' }}</td></tr>
    <tr>
        <td style="padding: 14px 14px 4px;">
            @if ($booking->bookingItems->count() > 0)
                @foreach ($booking->bookingItems as $index => $item)
                    <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" />
                @endforeach
            @endif
        </td>
    </tr>
</table>

<!-- Payment Summary -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">Payment Summary</td></tr>
    <tr>
        <td style="padding: 12px 14px;">
            <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :advance_percentage="$advancePercentage" />
        </td>
    </tr>
</table>

<!-- Customer Information -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td colspan="2" style="{{ $t4SectionHead }}">Customer Information</td></tr>
    <tr><td style="{{ $t4Label }}">Name</td><td style="{{ $t4Value }}">{{ $customerName }}</td></tr>
    <tr><td style="{{ $t4Label }}">Email</td><td style="{{ $t4Value }}">{{ $customerEmail ?: 'N/A' }}</td></tr>
    <tr><td style="{{ $t4Label }}">Phone</td><td style="{{ $t4Value }}">{{ $customerPhone ?: 'N/A' }}</td></tr>
    @if ($booking->customer->identification ?? null)
        <tr><td style="{{ $t4Label }}">Identification</td><td style="{{ $t4Value }}">{{ $booking->customer->identification }}</td></tr>
    @endif
    @if (!empty($customerAddress))
        <tr><td style="{{ $t4Label }}">Address</td><td style="{{ $t4Value }}">{{ $customerAddress }}</td></tr>
    @endif
    @if (!empty($customerCity))
        <tr><td style="{{ $t4Label }}">City</td><td style="{{ $t4Value }}">{{ $customerCity }}</td></tr>
    @endif
    @if (!empty($customerCountry))
        <tr><td style="{{ $t4Label }}">Country</td><td style="{{ $t4Value }}">{{ $customerCountry }}</td></tr>
    @endif
</table>

@if ($booking->special_requirements)
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Special Requirements</td></tr>
        <tr><td style="padding: 12px 14px; font-size: 13px; color: #17191d; line-height: 1.55;">{{ $booking->special_requirements }}</td></tr>
    </table>
@endif

@if (!empty($workflowData['flight_details']))
    @php $flight = $workflowData['flight_details']; @endphp
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td colspan="2" style="{{ $t4SectionHead }}">Flight Information</td></tr>
        <tr><td style="{{ $t4Label }}">Airline</td><td style="{{ $t4Value }}">{{ $flight['airline'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Flight Number</td><td style="{{ $t4Value }}">{{ $flight['flight_number'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Arrival Date</td><td style="{{ $t4Value }}">{{ $flight['arrival_date'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Arrival Time</td><td style="{{ $t4Value }}">{{ $flight['arrival_time'] ?? 'N/A' }}</td></tr>
    </table>
@endif

@if ($booking->acceptedTerms && $booking->acceptedTerms->count())
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Terms &amp; Conditions</td></tr>
        <tr>
            <td style="padding: 12px 14px; font-size: 12.5px; color: #656970; line-height: 1.5;">
                @foreach ($booking->acceptedTerms as $bt)
                    @php $tc = $bt->terms; @endphp
                    <div style="margin-bottom: 10px;">
                        <strong style="color: #17191d;">{{ $tc->title ?? 'Terms' }}</strong>
                        <div style="margin-top: 4px;">{!! nl2br(e(\App\Services\PendingPaymentManager::quotationTermText((string) ($tc->content ?? '')))) !!}</div>
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

<!-- Horizontal 3-Column Support Bar -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
            <tr><td colspan="3" style="{{ $t4SectionHead }}">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Need Assistance? (24/7 Support)' : 'Need Assistance?' }}</td></tr>
    <tr>
        @if($supportPhone)
            <td style="padding: 10px 12px; border-right: 1px solid #eef0f2; vertical-align: top;">
                <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Phone</div>
                <a href="tel:{{ $supportPhoneTel }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600;">{{ $supportPhone }}</a>
            </td>
        @endif
        <td style="padding: 10px 12px; border-right: 1px solid #eef0f2; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Email</div>
            <a href="mailto:{{ $supportEmail }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600; word-break: break-all;">{{ $supportEmail }}</a>
        </td>
        <td style="padding: 10px 12px; vertical-align: top;">
            @if($supportWhatsapp)
                <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">WhatsApp</div>
                <a href="https://wa.me/{{ $supportWhatsappUrl }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600;">{{ $supportWhatsapp }}</a>
            @else
                <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Website</div>
                <a href="{{ $supportWebsite }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600; word-break: break-all;">{{ $supportWebsite }}</a>
            @endif
        </td>
    </tr>
</table>

<p style="text-align: center; color: #656970; font-size: 13px; margin: 16px 0 4px;">
    Thank you for choosing {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We look forward to serving you!
</p>
