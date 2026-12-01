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
        <div class="reference-number">{{ $inquiry->inquiry_number }}</div>
    </div>

    @if (in_array($inquiry->inquiry_type, ['tour_review', 'tour_quotation'], true))
        @php
            $tourPayload = (array) ($inquiry->payload ?? []);
            $tourParty = (array) ($tourPayload['party'] ?? []);
            $tourDays = (array) ($tourPayload['days'] ?? []);
        @endphp
        <div class="section">
            <h2 class="section-title"><span class="icon">Tour</span> Your Tour plan</h2>
            <table class="info-table">
                @if (!empty($tourPayload['vehicle_class']))
                    <tr><td>Vehicle</td><td>{{ $tourPayload['vehicle_class'] }}</td></tr>
                @endif
                @if (!empty($tourPayload['start_date']))
                    <tr><td>Start date</td><td>{{ \Carbon\Carbon::parse($tourPayload['start_date'])->format('M d, Y') }}</td></tr>
                @endif
                @if (!empty($tourPayload['duration_days']))
                    <tr><td>Duration</td><td>{{ $tourPayload['duration_days'] }} {{ (int) $tourPayload['duration_days'] === 1 ? 'day' : 'days' }}</td></tr>
                @endif
                <tr>
                    <td>Travellers</td>
                    <td>{{ (int) ($tourParty['adults'] ?? 0) }} adults{{ !empty($tourParty['children']) ? ', ' . (int) $tourParty['children'] . ' children' : '' }}{{ !empty($tourParty['luggage']) ? ', ' . (int) $tourParty['luggage'] . ' bags' : '' }}</td>
                </tr>
            </table>
            @foreach ($tourDays as $day)
                <p style="margin:8px 0 0;"><strong>Day {{ $day['day_number'] ?? $loop->iteration }}:</strong>
                    {{ data_get($day, 'start.name', 'Start') }}@foreach (($day['stops'] ?? []) as $stop) → {{ $stop['name'] ?? 'Selected stop' }}@endforeach → {{ data_get($day, 'end.name', 'End') }}
                </p>
            @endforeach
        </div>
    @endif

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
                @continue(in_array($key, $excludedDetailFields, true) || in_array($key, $displayedDetailFields, true))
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
