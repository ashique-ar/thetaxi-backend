@php
    $t4SectionHead = "background-color: #f7f7f8; border-bottom: 1px solid #e3e4e7; border-left: 3px solid {$brandColor}; padding: 9px 14px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #17191d;";
    $t4Card = "width: 100%; border-collapse: collapse; border: 1px solid #e3e4e7; border-radius: 6px; margin-bottom: 16px; background-color: #ffffff;";
    $t4Label = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #656970; width: 36%; vertical-align: top;";
    $t4Value = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; font-weight: 500; vertical-align: top;";
    $supportPhoneTel = preg_replace('/[^0-9+]/', '', $supportPhone ?? '');
@endphp

<p style="font-size: 13.5px; color: #17191d; margin: 0 0 6px; line-height: 1.5;">
    Dear <strong style="color: {{ $brandColor }};">{{ $customerName }}</strong>,
</p>
<p style="font-size: 13.5px; color: #656970; margin: 0 0 16px; line-height: 1.55;">
    @if (($paymentPurpose ?? 'booking_payment') === 'security_deposit')
        Please pay the refundable security deposit for your booking using the secure link below.
    @else
        Your payment request has been initiated. Please complete the payment process to confirm your booking.
    @endif
</p>
@if ((int) data_get($workflowData, 'hotel_transfer.inquiry_count', 0) > 0)
    <div style="margin:16px 0;padding:12px 14px;border:1px solid #f2d18b;border-radius:6px;background:#fff8e8;color:#563c08;font-size:12.5px;line-height:1.5">
        <strong>Hotel transfer quote follow-up</strong><br>
        {{ (int) data_get($workflowData, 'hotel_transfer.inquiry_count') }} transfer leg(s) need separate price confirmation from our team. The priced legs are included in this payment.
    </div>
@endif

<!-- 2-Column At-a-Glance Summary -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 16px;">
    <tr>
        <td width="52%" style="width: 52%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-left: 4px solid {{ $brandColor }}; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Booking Reference</div>
            <div style="font-family: Consolas, Menlo, monospace; font-size: 16px; font-weight: 700; color: {{ $brandColor }}; letter-spacing: 0.8px; margin-bottom: 8px;">{{ $booking->booking_number }}</div>
            @if (!$isFallbackPaymentLink)
                <a href="{{ $paymentLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 7px 14px; border-radius: 4px; text-decoration: none; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    {{ ($paymentPurpose ?? 'booking_payment') === 'security_deposit' ? 'Pay refundable deposit' : 'Pay' }} {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $amount), $currencyCode), $currencyDigits) }}
                </a>
            @else
                <span style="display: inline-block; background-color: #ffffff; color: #17191d; border: 1px solid #e3e4e7; padding: 4px 10px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    Action Required
                </span>
            @endif
        </td>
        <td width="10" style="width: 10px;">&nbsp;</td>
        <td width="48%" style="width: 48%; vertical-align: top; background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Prepared For</div>
            <div style="font-size: 13.5px; font-weight: 700; color: #17191d; margin-bottom: 3px;">{{ $customerName }}</div>
            @if (!empty($booking->customer->phone))<div style="font-size: 12px; color: #656970;">{{ $booking->customer->phone }}</div>@endif
            @if (!empty($booking->customer->email))<div style="font-size: 12px; color: #656970; word-break: break-all;">{{ $booking->customer->email }}</div>@endif
        </td>
    </tr>
</table>

<!-- Action Required Card -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">Action Required</td></tr>
    <tr>
        <td style="padding: 14px 16px; font-size: 13px; color: #656970; line-height: 1.55;">
            <p style="margin: 0 0 12px;">Please complete your payment as soon as possible to secure your booking. Your reservation will be confirmed once the payment is successfully processed.</p>
            @if (!$isFallbackPaymentLink)
                <div style="text-align: center; margin: 10px 0 12px;">
                    <a href="{{ $paymentLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 11px 28px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: 0.7px;">
                        Pay {{ $currencyCode }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount(max(0, $amount), $currencyCode), $currencyDigits) }}
                    </a>
                </div>
                <p style="text-align: center; color: #656970; font-size: 11.5px; margin: 8px 0;">Secure SSL Encryption · All Major Cards Accepted · Instant Confirmation</p>
                <p style="text-align: center; color: #656970; font-size: 12px; margin: 8px 0 0;">If the button doesn't work, paste this link:<br><a href="{{ $paymentLink }}" style="color: {{ $brandColor }}; word-break: break-all;">{{ $paymentLink }}</a></p>
            @else
                <p style="margin: 0; color: #17191d;">We couldn't generate a secure direct payment link for this booking. Please <a href="mailto:{{ $supportEmail }}" style="color: {{ $brandColor }};">contact support</a> or visit our <a href="{{ route('checkout') }}" style="color: {{ $brandColor }};">checkout page</a> to complete your payment.</p>
            @endif
        </td>
    </tr>
</table>

<!-- Trip Details -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">{{ $tourOnlyBooking ? 'Tour Itinerary & Booking Details' : 'Trip Details' }}</td></tr>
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
            <x-booking-payment-summary :booking="$booking" :currency="$currencyCode" :amount_due="$amount" />
        </td>
    </tr>
</table>

<!-- Customer Information -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td colspan="2" style="{{ $t4SectionHead }}">Customer Information</td></tr>
    <tr><td style="{{ $t4Label }}">Name</td><td style="{{ $t4Value }}">{{ $customerName }}</td></tr>
    <tr><td style="{{ $t4Label }}">Email</td><td style="{{ $t4Value }}">{{ $booking->customer->email ?? 'N/A' }}</td></tr>
    <tr><td style="{{ $t4Label }}">Phone</td><td style="{{ $t4Value }}">{{ $booking->customer->phone ?? 'N/A' }}</td></tr>
    @if (!empty($booking->customer->address))
        <tr><td style="{{ $t4Label }}">Address</td><td style="{{ $t4Value }}">{{ $booking->customer->address }}</td></tr>
    @endif
    @if (!empty($booking->customer->city))
        <tr><td style="{{ $t4Label }}">City</td><td style="{{ $t4Value }}">{{ $booking->customer->city }}</td></tr>
    @endif
    @if (!empty($booking->customer->country))
        <tr><td style="{{ $t4Label }}">Country</td><td style="{{ $t4Value }}">{{ $booking->customer->country }}</td></tr>
    @endif
</table>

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
            $applicableTerms = $applicableTerms->merge(\App\Models\TermsAndCondition::getForCheckout($s, $paymentType));
        }
    } else {
        $applicableTerms = \App\Models\TermsAndCondition::getForCheckout(null, $paymentType);
    }
    $applicableTerms = $applicableTerms->unique('id')->values();
@endphp

@if ($applicableTerms->count())
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Terms &amp; Conditions</td></tr>
        <tr>
            <td style="padding: 12px 14px; font-size: 12.5px; color: #656970; line-height: 1.5;">
                @foreach ($applicableTerms as $t)
                    <div style="margin-bottom: 10px;">
                        <strong style="color: #17191d;">{{ $t->title }}@if ($t->service_name) ({{ $t->service_name }})@endif</strong>
                        <div style="margin-top: 4px;">{!! nl2br(e(\App\Services\PendingPaymentManager::quotationTermText((string) $t->content))) !!}</div>
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

<!-- Horizontal Support Bar -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
            <tr><td colspan="2" style="{{ $t4SectionHead }}">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Need Assistance? (24/7 Support)' : 'Need Assistance?' }}</td></tr>
    <tr>
        <td width="50%" style="width: 50%; padding: 10px 12px; border-right: 1px solid #eef0f2; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Email</div>
            <a href="mailto:{{ $supportEmail }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600; word-break: break-all;">{{ $supportEmail }}</a>
        </td>
        <td width="50%" style="width: 50%; padding: 10px 12px; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Phone</div>
            <a href="tel:{{ $supportPhone }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600;">{{ $supportPhone }}</a>
        </td>
    </tr>
</table>

@if(!empty($supportPhoneTel))
    <div style="text-align: center; margin: 16px 0 6px;">
        <a href="tel:{{ $supportPhoneTel }}" style="display: inline-block; background-color: #ffffff; color: {{ $brandColor }}; border: 1px solid {{ $brandColor }}; padding: 9px 22px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: 0.6px;">
            {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}
        </a>
    </div>
@endif
