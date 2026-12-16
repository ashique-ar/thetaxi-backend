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
    Thank you for your quotation request. Our team will review your requirements and get back to you within {{ $estimatedResponseTime }}.
</p>

<!-- 2-Column At-a-Glance Summary -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 16px;">
    <tr>
        <td width="52%" style="width: 52%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-left: 4px solid {{ $brandColor }}; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Quote Reference</div>
            <div style="font-family: Consolas, Menlo, monospace; font-size: 16px; font-weight: 700; color: {{ $brandColor }}; letter-spacing: 0.8px; margin-bottom: 8px;">{{ $quotationNumber }}</div>
            <span style="display: inline-block; background-color: #ffffff; color: #17191d; border: 1px solid #e3e4e7; padding: 4px 10px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                Request Received
            </span>
        </td>
        <td width="10" style="width: 10px;">&nbsp;</td>
        <td width="48%" style="width: 48%; vertical-align: top; background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Prepared For</div>
            <div style="font-size: 13.5px; font-weight: 700; color: #17191d; margin-bottom: 3px;">{{ $customerName }}</div>
            @if (!empty($requestData['customer_phone']))<div style="font-size: 12px; color: #656970;">{{ $requestData['customer_phone'] }}</div>@endif
            @if (!empty($requestData['customer_email']))<div style="font-size: 12px; color: #656970; word-break: break-all;">{{ $requestData['customer_email'] }}</div>@endif
        </td>
    </tr>
</table>

<!-- What's Next Card -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">What Happens Next</td></tr>
    <tr>
        <td style="padding: 14px 16px; font-size: 13px; color: #656970; line-height: 1.55;">
            <strong style="display: block; margin-bottom: 6px; color: #17191d;">Your Request Has Been Received</strong>
            <p style="margin: 0 0 4px;"><strong style="color: #17191d;">1. Contact:</strong> We'll contact you at <strong style="color: #17191d;">{{ $requestData['customer_phone'] ?? 'your provided number' }}</strong> within {{ $estimatedResponseTime }}.</p>
            <p style="margin: 0 0 4px;"><strong style="color: #17191d;">2. Options:</strong> You'll receive trip pricing and available vehicle options.</p>
            <p style="margin: 0;"><strong style="color: #17191d;">3. Confirm:</strong> When you’re ready, we’ll send the next steps to confirm your booking.</p>
        </td>
    </tr>
</table>

<!-- Vehicle & Trip Details Card -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td colspan="2" style="{{ $t4SectionHead }}">Vehicle &amp; Trip Details</td></tr>
    <tr>
        <td colspan="2" style="padding: 14px 14px 10px; border-bottom: 1px solid #eef0f2;">
            <table role="presentation" width="100%" style="border-collapse: collapse;">
                <tr>
                    <td style="vertical-align: middle;">
                        <div style="font-size: 15px; font-weight: 700; color: #17191d; margin-bottom: 4px;">Vehicle 1: {{ $vehicleGroup->name }}</div>
                        <span style="display: inline-block; background-color: #f7f7f8; color: #17191d; border: 1px solid #e3e4e7; border-left: 3px solid {{ $brandColor }}; padding: 3px 9px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                            Service: {{ $serviceType }}
                        </span>
                    </td>
                    @if ($imageUrl)
                        <td align="right" style="width: 120px; padding-left: 12px; vertical-align: middle; text-align: right;">
                            <img src="{{ $imageUrl }}" alt="{{ $vehicleGroup->name }}" style="width: 112px; height: 74px; object-fit: cover; border-radius: 4px; border: 1px solid #e3e4e7; display: block; margin-left: auto;">
                        </td>
                    @endif
                </tr>
            </table>
        </td>
    </tr>
    @if ($pickupDateTime && $pickupDateTime !== 'To be confirmed')
        <tr><td style="{{ $t4Label }}">Start Date &amp; Time</td><td style="{{ $t4Value }}"><strong style="color: {{ $brandColor }};">{{ $pickupDateTime }}</strong></td></tr>
    @endif
    @if ($pickupLocation)
        <tr><td style="{{ $t4Label }}">Pickup Location</td><td style="{{ $t4Value }}">{{ formatLocationName($pickupLocation) }}</td></tr>
    @elseif ($travelDate || $travelTime)
        <tr><td style="{{ $t4Label }}">Pickup Date &amp; Time</td><td style="{{ $t4Value }}">{{ $pickupDateTime }}</td></tr>
    @endif
    @if ($dropoffLocation)
        <tr><td style="{{ $t4Label }}">Dropoff Location</td><td style="{{ $t4Value }}">{{ formatLocationName($dropoffLocation) }}</td></tr>
    @endif
    @if ($returnDate || $returnTime)
        <tr><td style="{{ $t4Label }}">Return Date &amp; Time</td><td style="{{ $t4Value }}">{{ trim(($returnDate ?: 'To be confirmed') . ($returnTime ? ' ' . $returnTime : '')) }}</td></tr>
    @endif
    @if ($passengers)
        <tr><td style="{{ $t4Label }}">Passengers</td><td style="{{ $t4Value }}">{{ $passengers }}</td></tr>
    @endif
    @if (!empty($extraKmRateLabel))
        <tr><td style="{{ $t4Label }}">Extra KM Rate</td><td style="{{ $t4Value }}"><strong>{{ $extraKmRateLabel }}</strong></td></tr>
    @endif
</table>

<!-- Customer Information -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td colspan="2" style="{{ $t4SectionHead }}">Customer Information</td></tr>
    <tr><td style="{{ $t4Label }}">Name</td><td style="{{ $t4Value }}">{{ $customerName }}</td></tr>
    <tr><td style="{{ $t4Label }}">Email</td><td style="{{ $t4Value }}">{{ $requestData['customer_email'] ?? 'N/A' }}</td></tr>
    <tr><td style="{{ $t4Label }}">Phone</td><td style="{{ $t4Value }}">{{ $requestData['customer_phone'] ?? 'N/A' }}</td></tr>
    @if (!empty($requestData['phone_country']))
        <tr><td style="{{ $t4Label }}">Country</td><td style="{{ $t4Value }}">{{ strtoupper($requestData['phone_country']) }}</td></tr>
    @endif
</table>

@if (!empty($requestData['special_requirements']))
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Special Requirements</td></tr>
        <tr><td style="padding: 12px 14px; font-size: 13px; color: #17191d; line-height: 1.55;">{{ $requestData['special_requirements'] }}</td></tr>
    </table>
@endif

<!-- Horizontal 3-Column Support Bar -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
            <tr><td colspan="3" style="{{ $t4SectionHead }}">{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Need Assistance? (24/7 Support)' : 'Need Assistance?' }}</td></tr>
    <tr>
        <td style="padding: 10px 12px; border-right: 1px solid #eef0f2; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Phone</div>
            <a href="tel:{{ $supportPhone }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600;">{{ $supportPhone }}</a>
        </td>
        <td style="padding: 10px 12px; border-right: 1px solid #eef0f2; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Email</div>
            <a href="mailto:{{ $supportEmail }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600; word-break: break-all;">{{ $supportEmail }}</a>
        </td>
        <td style="padding: 10px 12px; vertical-align: top;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #656970; margin-bottom: 2px;">Website</div>
            <a href="{{ config('app.url') }}" style="font-size: 12.5px; color: {{ $brandColor }}; text-decoration: none; font-weight: 600; word-break: break-all;">{{ config('app.url') }}</a>
        </td>
    </tr>
</table>

@if(!empty($supportPhoneTel))
    <div style="text-align: center; margin: 16px 0 6px;">
        <a href="tel:{{ $supportPhoneTel }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 10px 24px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: 0.6px;">
            {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}
        </a>
    </div>
@endif
