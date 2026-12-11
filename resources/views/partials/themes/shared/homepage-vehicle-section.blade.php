@php
    $categories = collect($section['vehicles'])
        ->map(fn ($vehicle) => data_get($vehicle, 'category.name.name'))
        ->filter()->unique()->values();
    $bookingUrl = route('home', array_filter([
        'service_type' => $section['service_type'],
        'duration_days' => $section['duration_days'],
        'package_id' => $section['package_id'] ?? null,
    ])) . '#home-booking';
    $style = in_array($section['style'] ?? null, ['light', 'dark'], true) ? $section['style'] : 'dark';
    $categoryLabel = static function ($category): string {
        return match (strtolower((string) $category)) {
            'compact', 'mini', 'hatchback' => 'Budget & Mini',
            'sedan' => 'Executive Sedan',
            'suv' => 'SUV & 4WD',
            'van', 'vans', 'luxury' => 'Vans & Accessible',
            default => (string) $category,
        };
    };
    $routeOptions = [
        'cmb_colombo' => 'CMB → Colombo',
        'cmb_kandy' => 'CMB → Kandy',
        'full_day' => 'Full-Day Hire',
    ];
    $phone = trim((string) ($settings['company_phone'] ?? $settings['footer_whatsapp_number'] ?? ''));
    $phoneHref = preg_replace('/[^0-9+]/', '', $phone);
@endphp

<section
    class="home-vehicle-section home-vehicle-section--fleet home-vehicle-section--{{ $style }}"
    aria-labelledby="home-vehicle-title-{{ $sectionIndex }}"
    data-vehicle-section
    data-shared-fleet
    data-service-type="{{ $section['service_type'] }}"
    data-duration-days="{{ $section['duration_days'] }}"
    data-package-id="{{ $section['package_id'] ?? '' }}"
    data-cart-add-url="{{ route('cart.add') }}"
    data-checkout-url="{{ route('checkout') }}"
    data-csrf-token="{{ csrf_token() }}"
    data-active-category=""
    data-active-route="cmb_colombo"
>
    <div class="container t1-fleet__panel">
        <header class="t1-fleet__header">
            <div class="t1-fleet__intro">
                <span class="t1-fleet__eyebrow"><i aria-hidden="true"></i>TheTaxi.lk · Instant Cab &amp; Transfer Fleet</span>
                <h2 id="home-vehicle-title-{{ $sectionIndex }}">{{ $section['title'] ?: 'Pick your cab. Lock your fare.' }}</h2>
                @if ($section['description'])
                    <p>{{ $section['description'] }}</p>
                @else
                    <p>Compare available vehicles and starting prices for your selected service.</p>
                @endif
            </div>
            <div class="t1-fleet__routes" role="group" aria-label="Trip type preview">
                @foreach ($routeOptions as $routeKey => $routeLabel)
                    <button type="button" data-fleet-route="{{ $routeKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="{{ $loop->first ? 'is-active' : '' }}">{{ $routeLabel }}</button>
                @endforeach
            </div>
        </header>

        <div class="t1-fleet__filterbar">
            <div class="t1-fleet__categories" role="group" aria-label="Filter vehicle classes">
                <button type="button" class="is-active" aria-pressed="true" data-fleet-category="">All Classes</button>
                @foreach ($categories as $category)
                    <button type="button" aria-pressed="false" data-fleet-category="{{ $category }}">{{ $categoryLabel($category) }}</button>
                @endforeach
            </div>
            <span class="t1-fleet__fare-note">Rates are indicative and confirmed during booking</span>
        </div>

        <div class="t1-fleet__workspace">
            <div class="t1-fleet__list" role="list" aria-label="Available vehicles">
                @foreach ($section['vehicles'] as $vehicle)
                    @php
                        $thumbnail = data_get($vehicle, 'thumbnail.path') ?: data_get($vehicle, 'thumbnail.0') ?: data_get($vehicle, 'images.0.path') ?: data_get($vehicle, 'images.0');
                        $thumbnailUrl = $thumbnail && is_string($thumbnail) ? s3_asset($thumbnail) : asset('assets/img/vehicle-placeholder.svg');
                        $thumbnailSrcset = app(\App\Services\ResponsiveMediaVariantService::class)->srcset($thumbnailUrl);
                        $thumbnailDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($thumbnailUrl);
                        $amount = (float) data_get($vehicle, 'pricing_info.total_amount', 0);
                        $priceText = $amount > 0 ? getCurrencySymbol() . ' ' . number_format(convertPrice($amount), 0) : 'Request a quote';
                        $category = data_get($vehicle, 'category.name.name', 'Vehicle');
                        $capacity = data_get($vehicle, 'seating_capacity') ? $vehicle['seating_capacity'] . ' passengers' : '';
                        $specs = collect([
                            $capacity,
                            data_get($vehicle, 'transmission.name'),
                            data_get($vehicle, 'fuel_type.name'),
                        ])->filter()->values();
                        $description = trim((string) ($vehicle['description'] ?? ''));
                    @endphp
                    <button
                        type="button"
                        class="t1-fleet__ride-row{{ $loop->first ? ' is-selected' : '' }}"
                        role="listitem"
                        aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                        data-fleet-ride
                        data-vehicle-group-id="{{ $vehicle['id'] }}"
                        data-category="{{ $category }}"
                        data-title="{{ $vehicle['name'] }}"
                        data-description="{{ $description }}"
                        data-image="{{ $thumbnailUrl }}"
                        data-image-alt="{{ $vehicle['name'] }}"
                        data-tag="{{ $categoryLabel($category) }}"
                        data-capacity="{{ $capacity }}"
                        data-specs="{{ $specs->implode(' · ') }}"
                        data-price="{{ $priceText }}"
                        data-booking-url="{{ $bookingUrl }}"
                    >
                        <span class="t1-fleet__ride-image">
                            <img src="{{ $thumbnailUrl }}" @if ($thumbnailSrcset) srcset="{{ $thumbnailSrcset }}" sizes="100px" @endif @if ($thumbnailDimensions) width="{{ $thumbnailDimensions['width'] }}" height="{{ $thumbnailDimensions['height'] }}" @endif alt="{{ $vehicle['name'] }}" loading="lazy">
                        </span>
                        <span class="t1-fleet__ride-info">
                            <span class="t1-fleet__ride-name">{{ $vehicle['name'] }}</span>
                            <span class="t1-fleet__ride-meta">{{ $specs->implode(' · ') ?: $categoryLabel($category) }}</span>
                        </span>
                        <span class="t1-fleet__ride-fare">
                            <strong>{{ $priceText }}</strong>
                            <small>{{ $amount > 0 ? 'Starting rate' : 'Check price' }}</small>
                        </span>
                        <svg class="t1-fleet__ride-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                    </button>
                @endforeach
            </div>

            <aside class="t1-fleet__spotlight" aria-live="polite">
                @php
                    $firstVehicle = $section['vehicles'][0] ?? [];
                    $firstThumbnail = data_get($firstVehicle, 'thumbnail.path') ?: data_get($firstVehicle, 'thumbnail.0') ?: data_get($firstVehicle, 'images.0.path') ?: data_get($firstVehicle, 'images.0');
                    $firstImageUrl = $firstThumbnail && is_string($firstThumbnail) ? s3_asset($firstThumbnail) : asset('assets/img/vehicle-placeholder.svg');
                    $firstAmount = (float) data_get($firstVehicle, 'pricing_info.total_amount', 0);
                    $firstCapacity = data_get($firstVehicle, 'seating_capacity') ? $firstVehicle['seating_capacity'] . ' passengers' : '';
                    $firstCategory = data_get($firstVehicle, 'category.name.name', 'Vehicle');
                    $firstSpecs = collect([$firstCapacity, data_get($firstVehicle, 'transmission.name'), data_get($firstVehicle, 'fuel_type.name')])->filter()->values();
                @endphp
                <div class="t1-fleet__spotlight-image">
                    <img src="{{ $firstImageUrl }}" alt="{{ $firstVehicle['name'] ?? 'Featured vehicle' }}" data-fleet-spot-image>
                    <span data-fleet-spot-tag>{{ $categoryLabel($firstCategory) }}</span>
                </div>
                <div class="t1-fleet__spotlight-body">
                    <div>
                        <h3 data-fleet-spot-title>{{ $firstVehicle['name'] ?? 'Featured vehicle' }}</h3>
                        <p data-fleet-spot-description>{{ $firstVehicle['description'] ?? '' }}</p>
                    </div>
                    <div class="t1-fleet__spot-summary">
                        <div>
                            <span class="t1-fleet__summary-label">Capacity</span>
                            <strong data-fleet-spot-capacity>{{ $firstCapacity ?: 'See vehicle details' }}</strong>
                            @if ($firstSpecs->count() > 1)<small data-fleet-spot-specs>{{ $firstSpecs->slice(1)->implode(' · ') }}</small>@else<small data-fleet-spot-specs></small>@endif
                        </div>
                        <div>
                            <span class="t1-fleet__summary-label" data-fleet-spot-route>CMB → Colombo</span>
                            <strong data-fleet-spot-price>{{ $firstAmount > 0 ? getCurrencySymbol() . ' ' . number_format(convertPrice($firstAmount), 0) : 'Request a quote' }}</strong>
                            <small>Indicative service rate</small>
                        </div>
                    </div>
                    <p class="t1-fleet__pricing-note">The selected trip option is a preview. Confirm pickup, destination, and final fare in booking.</p>
                    <a class="t1-fleet__book" href="{{ route('checkout') }}" data-fleet-book data-vehicle-group-id="{{ $firstVehicle['id'] ?? '' }}">Book This Ride Now <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
                    @if ($phone !== '')
                        <a class="t1-fleet__dispatch" href="tel:{{ $phoneHref }}">24/7 Dispatch: <strong>{{ $phone }}</strong></a>
                    @endif
                </div>
            </aside>
        </div>
    </div>
</section>
