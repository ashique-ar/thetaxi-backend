@props(['inquiry'])

@php
    $payload = (array) ($inquiry->payload ?? []);
    $form = (array) ($payload['form'] ?? []);
    $isTour = in_array($inquiry->inquiry_type, ['tour_review', 'tour_quotation'], true);
    $days = (array) ($payload['days'] ?? []);
    $party = (array) ($payload['party'] ?? []);
    $vehicleName = $payload['vehicle_group_name'] ?? $payload['vehicle_class'] ?? 'Vehicle to be confirmed';
    $serviceName = $payload['service_type_name'] ?? $payload['service_type'] ?? $inquiry->service_type ?? null;
@endphp

<div class="booking-item-email" style="background:#fff;border:1px solid #dfe3e8;border-top:4px solid #BF2629;border-radius:10px;padding:16px;margin:12px 0 18px;">
    <h3 style="margin:0 0 10px;color:#17191d;font-size:16px;font-weight:700;">{{ $isTour ? 'Tour' : 'Vehicle' }} 1: {{ $vehicleName }}</h3>
    @if ($serviceName)
        <div style="display:inline-block;margin-bottom:10px;padding:4px 10px;border:1px solid #e5e7eb;border-radius:12px;background:#f8fafc;color:#475569;font-size:12px;font-weight:600;">Service: {{ $serviceName }}</div>
    @endif

    @if ($isTour)
        <table class="info-table" style="width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;">
            @if (!empty($payload['start_date']))<tr><td style="padding:6px 0;color:#475569;">Start date</td><td style="padding:6px 0;">{{ \Carbon\Carbon::parse($payload['start_date'])->format('M d, Y') }}</td></tr>@endif
            @if (!empty($payload['duration_days']))<tr><td style="padding:6px 0;color:#475569;">Duration</td><td style="padding:6px 0;">{{ $payload['duration_days'] }} {{ (int) $payload['duration_days'] === 1 ? 'day' : 'days' }}</td></tr>@endif
            <tr><td style="padding:6px 0;color:#475569;">Travellers</td><td style="padding:6px 0;">{{ (int) ($party['adults'] ?? 0) }} adults{{ !empty($party['children']) ? ', ' . (int) $party['children'] . ' children' : '' }}{{ !empty($party['luggage']) ? ', ' . (int) $party['luggage'] . ' bags' : '' }}</td></tr>
        </table>
        @foreach ($days as $day)
            @php($route = \App\Support\Tours\TourRouteFormatter::summary((array) $day))
            <div style="margin-top:8px;padding:9px 10px;border:1px solid #e5e7eb;border-radius:6px;background:#f8fafc;font-size:13px;">
                <strong>Day {{ $day['day_number'] ?? $loop->iteration }}</strong> · From {{ $route['from'] }} → To {{ $route['to'] }}
                @if (!empty($route['via']))<div style="margin-top:3px;color:#64748b;">Via {{ implode(' → ', array_column($route['via'], 'name')) }}</div>@endif
            </div>
        @endforeach
    @else
        <table class="info-table" style="width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;">
            @foreach (['pickup_location' => 'Pickup', 'dropoff_location' => 'Drop-off', 'travel_date' => 'Travel date', 'travel_time' => 'Travel time', 'return_date' => 'Return date', 'return_time' => 'Return time', 'passengers' => 'Passengers', 'special_requirements' => 'Requirements'] as $key => $label)
                @if (!empty($form[$key]))<tr><td style="padding:6px 0;color:#475569;">{{ $label }}</td><td style="padding:6px 0;">{{ $form[$key] }}</td></tr>@endif
            @endforeach
        </table>
    @endif

    @if (!empty($payload['requested_addons']))
        <div style="margin-top:12px;padding-top:10px;border-top:1px solid #e5e7eb;"><strong>Requested add-ons</strong>
            @foreach ($payload['requested_addons'] as $addon)
                <div style="margin-top:4px;color:#475569;font-size:13px;">{{ $addon['name'] ?? 'Add-on' }} × {{ max(1, (int) ($addon['qty'] ?? 1)) }}@if (is_numeric($addon['amount'] ?? null)) — {{ strtoupper($addon['currency'] ?? 'LKR') }} {{ number_format(app(\App\Services\CurrencyService::class)->roundAmount((float) $addon['amount'], $addon['currency'] ?? 'LKR'), app(\App\Services\CurrencyService::class)->fractionDigits($addon['currency'] ?? 'LKR')) }}@endif</div>
            @endforeach
        </div>
    @endif
</div>
