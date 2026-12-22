@extends('emails.layouts.master')

@section('title', $typeLabel . ' - ' . config('app.name'))

@section('header_title', $typeLabel . ' Received')

@section('header_subtitle', 'We have received your inquiry')

@section('content')
    @php
        $payload = $inquiry->payload ?? [];
        $form = is_array($payload['form'] ?? null) ? $payload['form'] : [];
        $detailLabels = [
            'company_name' => 'Company', 'company_email' => 'Company E-mail', 'company_mobile' => 'Company Mobile No',
            'contact_person' => 'Contact Person', 'contact_person_email' => 'Contact Person E-mail',
            'contact_person_mobile' => 'Contact Person Mobile No', 'name' => 'Name',
            'email' => 'Email', 'phone' => 'Phone', 'service_type_select' => 'Service Type',
            'other_service_type' => 'Other Service Type', 'vehicle_class' => 'Vehicle Class',
            'employee_strength' => 'Employee Strength', 'city_name' => 'City', 'country' => 'Country',
            'pickup_location' => 'Pickup Location', 'dropoff_location' => 'Dropoff Location',
            'travel_date' => 'Travel Date', 'travel_time' => 'Travel Time', 'passengers' => 'Passengers',
            'requirements' => 'Requirements', 'message' => 'Message',
        ];
        $excludedDetailFields = [
            '_token', '_inquiry_form_token', '_inquiry_website', 'cf-turnstile-response',
            'inquiry_type', 'inquiry_service_page_id', 'service_slug', 'service_type',
            'vehicle_group_id', 'search_id', 'search_context_id', 'search_context',
            'customer_name', 'customer_email', 'customer_phone', 'phone_country_code',
            'phone_international', 'first_name', 'last_name',
        ];
        $displayedDetailFields = [
            'company_name', 'company_email', 'company_mobile', 'contact_person',
            'contact_person_email', 'contact_person_mobile', 'name', 'email', 'phone', 'country',
            'pickup_location', 'dropoff_location', 'travel_date', 'travel_time', 'passengers',
            'requirements', 'service_type_select', 'other_service_type', 'employee_strength',
            'city_name', 'message',
        ];
        $formatDetailValue = static function (string $key, $value) use ($form) {
            if ($key === 'service_type_select') {
                if ($value === 'other') {
                    return $form['other_service_type'] ?? 'Other';
                }
                return [
                    'airport_transfer' => 'Airport Transfer', 'corporate_event' => 'Corporate Event',
                    'employee_shuttle' => 'Employee Shuttle', 'client_meeting' => 'Client Meeting',
                    'general_inquiry' => 'General Inquiry', 'booking' => 'Booking',
                    'corporate' => 'Corporate Transport', 'complaint' => 'Complaint',
                    'feedback' => 'Feedback',
                ][$value] ?? str($value)->replace('_', ' ')->title();
            }
            if (is_array($value)) {
                return implode(', ', array_filter($value, fn ($item) => is_scalar($item)));
            }
            return $value;
        };
    @endphp

    <!-- Greeting -->
    <p class="greeting">
        Dear <strong>{{ $contactName }}</strong>,
    </p>

    <p class="intro-text">
        {{ $intro }}
    </p>

    <!-- Reference Box -->
    <div class="reference-box">
        <div class="reference-label">Reference Number</div>
        <div class="reference-number">{{ data_get($inquiry->payload, 'quotation_number', $inquiry->inquiry_number) }}</div>
    </div>

    @if ($inquiry->inquiry_type === 'hotel_transfer')
        @php($transferPayload = (array) ($inquiry->payload ?? []))
        <div class="section">
            <h2 class="section-title"><span class="icon">🚐</span> Hotel transfer leg</h2>
            <table class="info-table">
                <tr><td>Route</td><td>{{ data_get($transferPayload, 'pickup.name', 'Pickup') }} → {{ data_get($transferPayload, 'dropoff.name', 'Drop-off') }}</td></tr>
                <tr><td>Date and time</td><td>{{ !empty($transferPayload['date']) ? \Carbon\Carbon::parse($transferPayload['date'])->format('M d, Y') : 'N/A' }} · {{ $transferPayload['time'] ?? 'N/A' }}</td></tr>
                <tr><td>Vehicle group</td><td>{{ $transferPayload['vehicle_group_name'] ?? 'N/A' }}</td></tr>
                <tr><td>Travellers and luggage</td><td>{{ (int) ($transferPayload['passenger_count'] ?? 0) }} travellers · {{ (int) ($transferPayload['luggage_count'] ?? 0) }} bags</td></tr>
                <tr><td>Booking reference</td><td>{{ $inquiry->booking?->booking_number ?? 'N/A' }}</td></tr>
            </table>
            <p>This transfer leg is waiting for a vehicle-group price confirmation. Any directly priced legs remain in the associated booking.</p>
        </div>
    @endif

    @if (in_array($inquiry->inquiry_type, ['tour_review', 'tour_quotation'], true))
        @php
            $tourPayload = (array) ($inquiry->payload ?? []);
            $tourQuote = is_array($tourPayload['quote'] ?? null) ? $tourPayload['quote'] : [];
            $tourEstimate = is_array($tourPayload['estimate'] ?? null) ? $tourPayload['estimate'] : (is_array($tourPayload['route_price'] ?? null) ? $tourPayload['route_price'] : []);
            $hasTourQuotePrice = is_numeric($tourQuote['total_amount'] ?? null);
            $tourPriceAmount = $hasTourQuotePrice ? (float) $tourQuote['total_amount'] : (is_numeric($tourEstimate['amount'] ?? null) ? (float) $tourEstimate['amount'] : null);
            $tourPriceCurrency = strtoupper((string) ($hasTourQuotePrice ? ($tourQuote['currency'] ?? '') : ($tourEstimate['currency'] ?? '')));
        @endphp
        <div class="section">
            <h2 class="section-title"><span class="icon">{{ $inquiry->inquiry_type === 'quotation_request' ? '🚗' : 'Tour' }}</span> {{ $inquiry->inquiry_type === 'quotation_request' ? 'Vehicle quotation request' : 'Your Tour plan' }}</h2>
            <x-quotation-inquiry-item :inquiry="$inquiry" />
        </div>
        <div style="margin:16px 0;padding:14px 16px;border:1px solid #dbe3ec;border-radius:8px;background:#f8fafc;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td>
                <strong>{{ $hasTourQuotePrice ? 'Existing Tour quote' : ($tourPriceAmount !== null ? 'Estimated Tour price' : 'Tour price') }}</strong>
                @if ($tourPriceAmount !== null && !$hasTourQuotePrice)<br><span style="color:#64748b;font-size:12px;">Estimate only; the final price will be confirmed by our team.</span>
                @elseif ($tourPriceAmount === null)<br><span style="color:#64748b;font-size:12px;">We’ll review your itinerary and confirm the price with your quote.</span>@endif
            </td>
            @if ($tourPriceAmount !== null)<td align="right" style="font-size:18px;font-weight:bold;color:#c52228;white-space:nowrap;">{{ $tourPriceCurrency }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount($tourPriceAmount, $tourPriceCurrency), app(\App\Services\CurrencyService::class)->fractionDigits($tourPriceCurrency)) }}</td>@endif
            </tr></table>
        </div>
    @endif

    @if ($inquiry->inquiry_type === 'quotation_request')
        <div class="section">
            <h2 class="section-title"><span class="icon">🚗</span> Vehicle quotation request</h2>
            <x-quotation-inquiry-item :inquiry="$inquiry" :vehicle-name="$vehicleGroup->name ?? data_get($inquiry->payload, 'vehicle_group_name')" />
        </div>
    @endif

    @if ($inquiry->inquiry_type === 'quotation_request')
        <div class="section">
            <h2 class="section-title"><span class="icon">👤</span> Customer Contact</h2>
            <table class="info-table">
                <tr><td>Name</td><td>{{ $inquiry->name ?? $contactName }}</td></tr>
                <tr><td>Email</td><td>{{ $inquiry->email }}</td></tr>
                <tr><td>Phone</td><td>{{ $inquiry->phone ?? 'N/A' }}</td></tr>
                @if (!empty($form['company_name']))
                    <tr><td>Company</td><td>{{ $form['company_name'] }}</td></tr>
                @endif
            </table>
        </div>
    @else
    <!-- Inquiry Details Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">📋</span> Inquiry Details
        </h2>
        <table class="info-table">
            <tr>
                <td>Type</td>
                <td>{{ !empty($form['service_type_select'])
                    ? $formatDetailValue('service_type_select', $form['service_type_select'])
                    : $typeLabel }}</td>
            </tr>
            @if (!empty($form['company_name']))
                <tr>
                    <td>Company</td>
                    <td>{{ $form['company_name'] }}</td>
                </tr>
            @endif
            @if (!empty($form['company_mobile']) || (!empty($form['phone']) && empty($form['company_mobile'])))
                <tr>
                    <td>Company Mobile No</td>
                    <td>{{ $form['company_mobile'] ?? $form['phone'] }}</td>
                </tr>
            @endif
            @if (!empty($form['company_email']))
                <tr>
                    <td>Company E-mail</td>
                    <td>{{ $form['company_email'] }}</td>
                </tr>
            @endif
            @if (!empty($form['contact_person']))
                <tr>
                    <td>Contact Person</td>
                    <td>{{ $form['contact_person'] }}</td>
                </tr>
            @endif
            @if (!empty($form['name']))
                <tr>
                    <td>Name</td>
                    <td>{{ $form['name'] }}</td>
                </tr>
            @endif
            <tr>
                <td>{{ $inquiry->inquiry_type === 'corporate' ? 'Contact Person E-mail' : 'Email' }}</td>
                <td>{{ $inquiry->email }}</td>
            </tr>
            <tr>
                <td>{{ $inquiry->inquiry_type === 'corporate' ? 'Contact Person Mobile No' : 'Phone' }}</td>
                <td>{{ $inquiry->phone ?? 'N/A' }}</td>
            </tr>
            @if (!empty($form['country']))
                <tr>
                    <td>Country</td>
                    <td>{{ $form['country'] }}</td>
                </tr>
            @endif
            @if (!empty($form['pickup_location']))
                <tr>
                    <td>Pickup Location</td>
                    <td>{{ formatLocationName($form['pickup_location']) }}</td>
                </tr>
            @endif
            @if (!empty($form['dropoff_location']))
                <tr>
                    <td>Dropoff Location</td>
                    <td>{{ formatLocationName($form['dropoff_location']) }}</td>
                </tr>
            @endif
            @if (!empty($form['travel_date']))
                <tr>
                    <td>Travel Date</td>
                    <td>{{ $form['travel_date'] }}</td>
                </tr>
            @endif
            @if (!empty($form['travel_time']))
                <tr>
                    <td>Travel Time</td>
                    <td>{{ $form['travel_time'] }}</td>
                </tr>
            @endif
            @if (!empty($form['passengers']))
                <tr>
                    <td>Passengers</td>
                    <td>{{ $form['passengers'] }}</td>
                </tr>
            @endif
            @if (!empty($form['requirements']))
                <tr>
                    <td>{{ $inquiry->inquiry_type === 'corporate' ? 'Message' : 'Requirements' }}</td>
                    <td>{{ $form['requirements'] }}</td>
                </tr>
            @elseif ($inquiry->inquiry_type === 'corporate' && !empty($form['message']))
                <tr>
                    <td>Message</td>
                    <td>{{ $form['message'] }}</td>
                </tr>
            @endif
            @if ($inquiry->inquiry_type === 'corporate')
                @if (!empty($form['service_type_select']))
                    <tr>
                        <td>Service Type</td>
                        <td>
                            @php
                                $serviceType = $form['service_type_select'];
                                if ($serviceType === 'other') {
                                    echo $form['other_service_type'] ?? 'Other';
                                } else {
                                    echo match ($serviceType) {
                                        'airport_transfer' => 'Airport Transfer',
                                        'corporate_event' => 'Corporate Event',
                                        'employee_shuttle' => 'Employee Shuttle',
                                        'client_meeting' => 'Client Meeting',
                                        default => $serviceType,
                                    };
                                }
                            @endphp
                        </td>
                    </tr>
                @endif
                @if (!empty($form['employee_strength']))
                    <tr>
                        <td>Employee Strength</td>
                        <td>{{ $form['employee_strength'] }} Employees</td>
                    </tr>
                @endif
                @if (!empty($form['city_name']))
                    <tr>
                        <td>City</td>
                        <td>{{ $form['city_name'] }}</td>
                    </tr>
                @endif
            @endif
            @if (!empty($form['message']))
                <tr>
                    <td>Message</td>
                    <td>{{ $form['message'] }}</td>
                </tr>
            @endif
            @if (!empty($inquiry->message) && empty($form['message']) && empty($form['requirements']))
                <tr>
                    <td>Message</td>
                    <td>{{ $inquiry->message }}</td>
                </tr>
            @endif
            @foreach ($form as $key => $value)
                @continue(in_array($key, $excludedDetailFields, true) || in_array($key, $displayedDetailFields, true) || str_ends_with(strtolower($key), '_id') || str_contains(strtolower($key), 'context'))
                @continue($value === null || $value === '' || $key === 'other_service_type')
                @php
                    $label = $detailLabels[$key] ?? str($key)->replace('_', ' ')->title();
                @endphp
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ $formatDetailValue($key, $value) }}</td>
                </tr>
            @endforeach
            <tr>
                <td>Submitted</td>
                <td>{{ $inquiry->created_at?->format('F j, Y \a\t g:i A') }}</td>
            </tr>
        </table>
    </div>
    @endif

    <div class="divider"></div>

    <!-- What Happens Next Section -->
    <div class="section">
        <h2 class="section-title">
            <span class="icon">📌</span> What Happens Next
        </h2>
        <div class="highlight-box info">
            @if ($inquiry->inquiry_type === 'tour_quotation')
                <p style="margin: 0;">We’ve received your Tour quote request. We’ll prepare a price using the trip plan and vehicle you selected, then contact you. If you need to add more information, reply to this email or contact us directly.</p>
            @else
                <p style="margin: 0;">Our team will review your inquiry and contact you using the details provided. If you need to add more information, reply to this email or contact us directly.</p>
            @endif
        </div>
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
            <tr>
                <td>🌐 Website</td>
                <td><a href="{{ config('app.url') }}"
                        style="color: {{ $brandColor }}; text-decoration: none;">{{ config('app.url') }}</a></td>
            </tr>
        </table>
    </div>

    <!-- CTA Button -->
    <div class="btn-container">
        <a href="{{ route('home') }}" class="btn">Visit {{ ($settings['company_name'] ?? $settings['brand_name'] ?? $settings['site_name'] ?? 'Company') }}</a>
    </div>
@endsection
