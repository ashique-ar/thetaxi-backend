@extends('emails.layouts.master')

@section('title', 'Your Quotation Request Has Been Submitted - ' . config('app.name'))

@section('header_title', 'Your Quotation Request Has Been Submitted')

@section('header_subtitle', 'Your Premium Transport Experience Awaits')

@section('content')
    @php
        $serviceType = $requestData['service_type_name'] ?? $requestData['service_type'] ?? 'Quotation';
        $pickupLocation = $requestData['pickup_location'] ?? null;
        $dropoffLocation = $requestData['dropoff_location'] ?? null;
        $travelDate = $requestData['travel_date'] ?? null;
        $travelTime = $requestData['travel_time'] ?? null;
        $returnDate = $requestData['return_date'] ?? null;
        $returnTime = $requestData['return_time'] ?? null;
        $passengers = $requestData['passengers'] ?? null;
        $extraKmRateLabel = $requestData['extra_km_rate_label'] ?? null;
        $vehicleThumbnail = $vehicleGroup->thumbnail ?? null;
        $thumb = is_array($vehicleThumbnail) ? ($vehicleThumbnail['path'] ?? ($vehicleThumbnail[0] ?? null)) : $vehicleThumbnail;
        $imageUrl = $thumb ? app(\App\Services\EmailImageVariantService::class)->url($thumb, 'vehicle') : null;
        $pickupDateTime = trim(($travelDate ?: 'To be confirmed') . ($travelTime ? ' ' . $travelTime : ''));
    @endphp

    @if (($emailTheme ?? 'default') === 'theme-04')
        @include('emails.themes.theme-04.quotation-request-confirmation')
    @else
    <p class="greeting">
        Dear <strong>{{ $customerName }}</strong>,
    </p>

    <p class="intro-text">
        Thank you for your quotation request. Our team will review your requirements and get back to you within
        {{ $estimatedResponseTime }}.
    </p>

    <div class="reference-box">
            <div class="reference-label">Quote Reference</div>
        <div class="reference-number">{{ $quotationNumber }}</div>
    </div>

    <div class="section">
        <h2 class="section-title">
            <span class="icon">Vehicle</span> Vehicle Wise Trip Details
        </h2>

        @php $isT4Email = ($emailTheme ?? 'default') === 'theme-04'; @endphp
        <div class="{{ $isT4Email ? 't4-card-surface' : '' }}"
            style="{{ $isT4Email ? "background-color: #f8f9fb; border: 1px solid #cbd2dc; border-radius: 2px; padding: 15px; margin-bottom: 20px;" : 'background-color: #f8f9fa; border: 1px solid #eef0f2; border-radius: 8px; padding: 15px; margin-bottom: 20px;' }}">
            <div style="display: flex; align-items: flex-start; gap: 15px;">
                @if ($imageUrl)
                    <div style="flex-shrink: 0;">
                        <img src="{{ $imageUrl }}" alt="{{ $vehicleGroup->name }}"
                            style="width: 120px; height: 80px; object-fit: cover; border-radius: {{ $isT4Email ? '2px' : '6px' }}; border: 1px solid #ddd;">
                    </div>
                @endif
                <div style="flex: 1;">
                    <h3 style="margin-top: 0; margin-bottom: 5px; color: {{ $isT4Email ? '#17191d' : $brandColor }}; font-size: 16px;">
                        Vehicle 1: {{ $vehicleGroup->name }}
                    </h3>
                    <span
                        style="{{ $isT4Email ? "display: inline-block; background-color: #f7f7f8; color: #17191d; padding: 4px 10px; border-radius: 4px; border: 1px solid #e3e4e7; border-left: 3px solid {$brandColor}; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px; margin-bottom: 8px;" : 'display: inline-block; background-color: #fff3cd; color: #856404; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; border: 1px solid #ffc107; margin-bottom: 8px;' }}">
                        Service: {{ $serviceType }}
                    </span>
                </div>
            </div>

            <table class="info-table" style="width: 100%; border-collapse: collapse; margin-top: 15px;">
                @if ($pickupDateTime && $pickupDateTime !== 'To be confirmed')
                    <tr style="{{ $isT4Email ? 'background-color: #fff5f5;' : 'background-color: #fff9e6;' }}">
                        <td style="{{ $isT4Email ? 'padding: 8px 10px; border-bottom: 1px solid #fecaca; font-weight: 700; color: #17191d; width: 30%;' : 'padding: 8px 10px; border-bottom: 1px solid #ffeeba; font-weight: 700; color: #856404; width: 30%;' }}">
                            Start Date & Time
                        </td>
                        <td style="{{ $isT4Email ? 'padding: 8px 10px; border-bottom: 1px solid #fecaca; color: #17191d; font-weight: 700; font-size: 14px;' : 'padding: 8px 10px; border-bottom: 1px solid #ffeeba; color: #856404; font-weight: 700; font-size: 14px;' }}">
                            <span style="{{ $isT4Email ? "display: inline-block; background-color: #ffffff; color: #17191d; padding: 3px 10px; border-radius: 2px; border: 1px solid {$brandColor}; font-size: 13px; font-weight: 700;" : 'display: inline-block; background-color: #ffe8a1; color: #664d03; padding: 3px 10px; border-radius: 6px; border: 1px solid #f6d365; font-size: 13px;' }}">
                                @unless($isT4Email)📅 @endunless{{ $pickupDateTime }}
                            </span>
                        </td>
                    </tr>
                @endif
                @if ($pickupLocation)
                    <tr>
                        <td>Pickup Location</td>
                        <td>{{ formatLocationName($pickupLocation) }}</td>
                    </tr>
                @elseif ($travelDate || $travelTime)
                    <tr>
                        <td>Pickup Date & Time</td>
                        <td>{{ $pickupDateTime }}</td>
                    </tr>
                @endif
                @if ($dropoffLocation)
                    <tr>
                        <td>Dropoff Location</td>
                        <td>{{ formatLocationName($dropoffLocation) }}</td>
                    </tr>
                @endif
                @if ($returnDate || $returnTime)
                    <tr>
                        <td>Return Date & Time</td>
                        <td>{{ trim(($returnDate ?: 'To be confirmed') . ($returnTime ? ' ' . $returnTime : '')) }}</td>
                    </tr>
                @endif
                @if ($passengers)
                    <tr>
                        <td>Passengers</td>
                        <td>{{ $passengers }}</td>
                    </tr>
                @endif
                @if (!empty($extraKmRateLabel))
                    <tr>
                        <td>Extra KM Rate</td>
                        <td><strong>{{ $extraKmRateLabel }}</strong></td>
                    </tr>
                @endif
            </table>
        </div>
    </div>

    <div class="section">
        <h2 class="section-title">
            <span class="icon">Customer</span> Customer Information
        </h2>
        <table class="info-table">
            <tr>
                <td>Name</td>
                <td>{{ $customerName }}</td>
            </tr>
            <tr>
                <td>Email</td>
                <td>{{ $requestData['customer_email'] ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td>Phone</td>
                <td>{{ $requestData['customer_phone'] ?? 'N/A' }}</td>
            </tr>
            @if (!empty($requestData['phone_country']))
                <tr>
                    <td>Country</td>
                    <td>{{ strtoupper($requestData['phone_country']) }}</td>
                </tr>
            @endif
        </table>
    </div>

    @if (!empty($requestData['special_requirements']))
        <div class="section">
            <h2 class="section-title">
                <span class="icon">Notes</span> Special Requirements
            </h2>
            <p style="color: #555; line-height: 1.6; margin: 0;">{{ $requestData['special_requirements'] }}</p>
        </div>
    @endif

    <div class="divider"></div>

    <div class="section">
        <h2 class="section-title">
            <span class="icon">Next</span> What's Next?
        </h2>
        <div class="highlight-box info">
            <h3>Your Request Has Been Received</h3>
            <p><strong>Next:</strong> We'll contact you at
                <strong>{{ $requestData['customer_phone'] ?? 'your provided number' }}</strong> within
                {{ $estimatedResponseTime }}
            </p>
            <p><strong>Then:</strong> You'll receive trip pricing and available vehicle options</p>
            <p style="margin-bottom: 0;">When you’re ready, we’ll send the next steps to confirm your
                booking</p>
        </div>
    </div>

    <div class="section">
        <h2 class="section-title">
            <span class="icon">Help</span> Need Assistance?
        </h2>
        <p style="color: #555; margin-bottom: 15px;">If you have any questions about your quotation request, please contact
            us:</p>
        <table class="info-table">
            <tr>
                <td>Phone</td>
                <td><a href="tel:{{ $supportPhone }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportPhone }}</a></td>
            </tr>
            <tr>
                <td>Email</td>
                <td><a href="mailto:{{ $supportEmail }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ $supportEmail }}</a></td>
            </tr>
            <tr>
                <td>Website</td>
                <td><a href="{{ config('app.url') }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ config('app.url') }}</a></td>
            </tr>
        </table>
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
