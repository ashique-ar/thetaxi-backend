@php
    $t4SectionHead = "background-color: #f7f7f8; border-bottom: 1px solid #e3e4e7; border-left: 3px solid {$brandColor}; padding: 9px 14px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #17191d;";
    $t4Card = "width: 100%; border-collapse: collapse; border: 1px solid #e3e4e7; border-radius: 6px; margin-bottom: 16px; background-color: #ffffff;";
    $t4Label = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; background-color: #fafafa; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #656970; width: 36%; vertical-align: top;";
    $t4Value = "padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; font-weight: 500; vertical-align: top;";
    $supportPhone = $settings['company_phone'] ?? '';
    $supportPhoneTel = preg_replace('/[^0-9+]/', '', $supportPhone);
@endphp

<p style="font-size: 13.5px; color: #17191d; margin: 0 0 6px; line-height: 1.5;">
    Dear <strong style="color: {{ $brandColor }};">{{ $customerName }}</strong>,
</p>
<p style="font-size: 13.5px; color: #656970; margin: 0 0 16px; line-height: 1.55;">
    @if ($staffRequested)
        Your quotation from {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }} is ready. Review the details below and contact us if you need any changes.
    @else
        Thank you for submitting a quotation request to {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We have received your inquiry and our team will review it and contact you with an offer.
    @endif
</p>

<!-- 2-Column At-a-Glance Quote Summary -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 16px;">
    <tr>
        <td width="52%" style="width: 52%; vertical-align: top; background-color: #f7f7f8; border: 1px solid #e3e4e7; border-left: 4px solid {{ $brandColor }}; border-radius: 6px; padding: 12px 14px;">
            <div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; color: #656970; margin-bottom: 3px;">Quotation Reference</div>
            <div style="font-family: Consolas, Menlo, monospace; font-size: 16px; font-weight: 700; color: {{ $brandColor }}; letter-spacing: 0.8px; margin-bottom: 8px;">{{ $booking->booking_number }}</div>
            @if ($staffRequested && $checkoutLink)
                <a href="{{ $checkoutLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 7px 14px; border-radius: 4px; text-decoration: none; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    Review Quotation
                </a>
            @else
                <span style="display: inline-block; background-color: #ffffff; color: #17191d; border: 1px solid #e3e4e7; padding: 4px 10px; border-radius: 4px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px;">
                    {{ $staffRequested ? 'Quote Ready' : 'Request Received' }}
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

@if ($staffRequested && count($quotationOptions) > 1)
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Vehicle Choices for Each Trip</td></tr>
        <tr>
            <td style="padding: 14px 14px 6px; font-size: 13px; color: #656970;">
                <p style="margin: 0 0 12px;">Choose one vehicle for each trip on the quotation page. The total will update to match your selections.</p>
                @foreach ($tripOptionGroups as $tripNumber => $choices)
                    @php $trip = $quotationDisplaySnapshot['items'][$tripNumber - 1] ?? []; @endphp
                    <div style="border: 1px solid #e3e4e7; border-radius: 4px; padding: 12px; margin-bottom: 12px; background-color: #f7f7f8;">
                        <strong style="color: #17191d; font-size: 13.5px;">Trip {{ $tripNumber }} — {{ $trip['service_name'] ?? 'Trip' }}</strong>
                        @if (!empty($trip['from_date']))
                            <div style="font-size: 12.5px; color: #656970; margin-top: 2px;">{{ \Carbon\Carbon::parse($trip['from_date'])->format('M j, Y') }} {{ $trip['from_time'] ?? '' }} — {{ !empty($trip['to_date']) ? \Carbon\Carbon::parse($trip['to_date'])->format('M j, Y') : '' }} {{ $trip['to_time'] ?? '' }}</div>
                        @endif
                        @if (!empty($trip['route']))<div style="font-size: 12.5px; color: #17191d; margin-top: 2px;">{{ $trip['route'] }}</div>@endif
                        @foreach ($choices as $choice)
                            <table role="presentation" width="100%" style="margin-top: 8px; border-collapse: collapse; background-color: #ffffff; border: 1px solid #e3e4e7; border-radius: 4px;">
                                <tr>
                                    <td style="padding: 8px; width: 88px; vertical-align: middle;"><img src="{{ $choice['image'] }}" alt="{{ $choice['vehicle_group_name'] }}" width="80" height="54" style="display: block; width: 80px; height: 54px; object-fit: cover; border-radius: 4px;"></td>
                                    <td style="padding: 8px 10px 8px 0; vertical-align: middle; font-size: 12.5px; color: #17191d;">
                                        <strong>{{ $choice['vehicle_group_name'] }}</strong>
                                        <div style="color: {{ $brandColor }}; font-weight: 700;">Trip price: {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($choice['price'], $currencyCode), $currencyDigits) }} {{ $currencyCode }}</div>
                                        @if (!empty($choice['included_km_label']))<div style="color: #656970;">Included distance: {{ $choice['included_km_label'] }}</div>@endif
                                        @if (!empty($choice['extra_km_rate_label']))<div style="color: #656970;">Extra KM rate: {{ $choice['extra_km_rate_label'] }}</div>@endif
                                        @if ($choice['deposit'] > 0)
                                            <div style="color: #656970;">Refundable deposit due at vehicle collection: {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($choice['deposit'], $currencyCode), $currencyDigits) }} {{ $currencyCode }}</div>
                                            <strong>Total including deposit: {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($choice['price'] + $choice['deposit'], $currencyCode), $currencyDigits) }} {{ $currencyCode }}</strong>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        @endforeach
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

@if (count($quotationOptions) < 2)
    @php $isTourQuote = $booking->bookingItems->contains(fn ($item) => filled(data_get($item->metadata, 'tour_itinerary_id'))); @endphp
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">{{ $isTourQuote ? 'Tour Itinerary & Booking Details' : 'Vehicle & Trip Details' }}</td></tr>
        <tr>
            <td style="padding: 14px 14px 4px;">
                @if ($booking->bookingItems->count() > 0)
                    @foreach ($booking->bookingItems as $index => $item)
                        <x-booking-item-email :item="$item" :index="$index" :currency="$currencyCode" :show_pricing="true" />
                    @endforeach
                @endif
            </td>
        </tr>
    </table>
@endif

<!-- Customer Information -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td colspan="2" style="{{ $t4SectionHead }}">Customer Information</td></tr>
    <tr><td style="{{ $t4Label }}">Name</td><td style="{{ $t4Value }}">{{ $customerName }}</td></tr>
    <tr><td style="{{ $t4Label }}">Email</td><td style="{{ $t4Value }}">{{ $customerEmail ?: 'N/A' }}</td></tr>
    <tr><td style="{{ $t4Label }}">Phone</td><td style="{{ $t4Value }}">{{ $customerPhone ?: 'N/A' }}</td></tr>
    @if ($booking->customer?->identification ?? null)
        <tr><td style="{{ $t4Label }}">Identification</td><td style="{{ $t4Value }}">{{ $booking->customer->identification }}</td></tr>
    @endif
    @if (!empty($booking->customer?->address))
        <tr><td style="{{ $t4Label }}">Address</td><td style="{{ $t4Value }}">{{ $booking->customer->address }}</td></tr>
    @endif
    @if (!empty($booking->customer?->city))
        <tr><td style="{{ $t4Label }}">City</td><td style="{{ $t4Value }}">{{ $booking->customer->city }}</td></tr>
    @endif
    @if (!empty($booking->customer?->country))
        <tr><td style="{{ $t4Label }}">Country</td><td style="{{ $t4Value }}">{{ $booking->customer->country }}</td></tr>
    @endif
    <tr><td style="{{ $t4Label }}">Preferred Contact Time</td><td style="{{ $t4Value }}">{{ $contactTime }}</td></tr>
</table>

@if ($booking->special_requirements)
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Special Requirements</td></tr>
        <tr><td style="padding: 12px 14px; font-size: 13px; color: #17191d; line-height: 1.55;">{{ $booking->special_requirements }}</td></tr>
    </table>
@endif

@if (!empty($workflowData['flight_details']))
    @php $flight = $workflowData['flight_details'] ?? []; @endphp
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td colspan="2" style="{{ $t4SectionHead }}">Flight Information</td></tr>
        <tr><td style="{{ $t4Label }}">Airline</td><td style="{{ $t4Value }}">{{ $flight['airline'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Flight Number</td><td style="{{ $t4Value }}">{{ $flight['flight_number'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Arrival Date</td><td style="{{ $t4Value }}">{{ $flight['arrival_date'] ?? 'N/A' }}</td></tr>
        <tr><td style="{{ $t4Label }}">Arrival Time</td><td style="{{ $t4Value }}">{{ $flight['arrival_time'] ?? 'N/A' }}</td></tr>
    </table>
@endif

@if ($terms)
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
        <tr><td style="{{ $t4SectionHead }}">Terms &amp; Conditions</td></tr>
        <tr>
            <td style="padding: 12px 14px; font-size: 12.5px; color: #656970; line-height: 1.5;">
                @foreach ($terms as $term)
                    <div style="margin-bottom: 10px;">
                        <strong style="color: #17191d;">{{ $term['title'] }}</strong>
                        <div style="margin-top: 4px;">{!! nl2br(e(\App\Services\PendingPaymentManager::quotationTermText($term['content']))) !!}</div>
                    </div>
                @endforeach
            </td>
        </tr>
    </table>
@endif

<!-- Action / Next Steps Card -->
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="{{ $t4Card }}">
    <tr><td style="{{ $t4SectionHead }}">{{ $staffRequested ? 'Accept & Proceed to Payment' : 'What Happens Now?' }}</td></tr>
    <tr>
        <td style="padding: 14px 16px; font-size: 13px; color: #17191d; line-height: 1.55;">
            @if ($staffRequested && $checkoutLink)
                <p style="margin: 0 0 12px; color: #656970;">Open your quotation to review the booking details and terms before accepting and continuing to payment.</p>
                <div style="text-align: right; margin: 10px 0 12px;">
                    <a href="{{ $checkoutLink }}" style="display: inline-block; background-color: {{ $brandColor }}; color: #ffffff; padding: 11px 28px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: 0.7px;">
                        Review Your Quotation
                    </a>
                </div>
                <p style="margin: 0 0 10px; padding: 8px 12px; background-color: #f7f7f8; border-left: 3px solid {{ $brandColor }}; font-size: 12px; color: #656970;">
                    The prices in this quotation are valid for 7 days. This secure checkout link expires 7 days after it is issued.
                </p>
                <p style="text-align: center; color: #656970; font-size: 12px; margin: 0;">
                    If the button doesn't work, paste this link:<br>
                    <a href="{{ $checkoutLink }}" style="color: {{ $brandColor }}; word-break: break-all;">{{ $checkoutLink }}</a>
                </p>
            @elseif ($staffRequested)
                <p style="margin: 0; color: #656970;">Our team will contact you with an updated offer. This email does not contain an active checkout link.</p>
            @else
                <p style="margin: 0; color: #656970;">We’ve received your trip details and will contact you with pricing and available options.</p>
            @endif
        </td>
    </tr>
</table>

@if(!empty($supportPhoneTel))
    <div style="text-align: center; margin: 18px 0 8px;">
        <a href="tel:{{ $supportPhoneTel }}" style="display: inline-block; background-color: #ffffff; color: {{ $brandColor }}; border: 1px solid {{ $brandColor }}; padding: 9px 22px; text-decoration: none; border-radius: 4px; font-weight: 700; font-size: 12.5px; text-transform: uppercase; letter-spacing: 0.6px;">
            {{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 'Call 24/7 Support' : 'Call customer support' }}: {{ $supportPhone }}
        </a>
    </div>
@endif

<p style="text-align: center; color: #656970; font-size: 13px; margin: 14px 0 4px;">
    Thank you for choosing {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}. We look forward to serving you!
</p>
