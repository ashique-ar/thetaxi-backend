@php
    $categories = collect($section['vehicles'])
        ->map(fn ($vehicle) => data_get($vehicle, 'category.name.name'))
        ->filter()->unique()->values();
    $searchStartDate = now()->addDay()->startOfDay();
    $searchEndDate = $searchStartDate->copy()->addDays(max(1, (int) $section['duration_days']) - 1);
    $vehicleSearchUrl = route('booking.search', array_filter([
        'service_type' => $section['service_type'],
        'package_id' => $section['package_id'] ?? null,
        'service_package_id' => $section['package_id'] ?? null,
        'duration_days' => $section['duration_days'],
        'date' => $searchStartDate->toDateString(),
        'pickup_date' => $searchStartDate->toDateString(),
        'from_date' => $searchStartDate->toDateString(),
        'dropoff_date' => $searchEndDate->toDateString(),
        'to_date' => $searchEndDate->toDateString(),
        'return_date' => $searchEndDate->toDateString(),
        'time' => '09:00',
        'pickup_time' => '09:00',
        'from_time' => '09:00',
        'dropoff_time' => '18:00',
        'to_time' => '18:00',
    ]));
    $style = in_array($section['style'] ?? null, ['light', 'dark'], true) ? $section['style'] : 'dark';
@endphp

<section
    class="home-vehicle-section home-vehicle-section--theme-04 home-vehicle-section--{{ $style }}"
    aria-labelledby="home-vehicle-title-{{ $sectionIndex }}"
    data-vehicle-section
    data-theme04-fleet
    data-service-type="{{ $section['service_type'] }}"
    data-duration-days="{{ $section['duration_days'] }}"
    data-package-id="{{ $section['package_id'] ?? '' }}"
    data-cart-add-url="{{ route('cart.add') }}"
    data-checkout-url="{{ route('checkout') }}"
    data-csrf-token="{{ csrf_token() }}"
>
    <div class="container">
        <header class="t4-home-fleet__header">
            <div class="t4-home-fleet__intro">
                @if ($section['eyebrow'])
                    <span class="t4-home-fleet__eyebrow">{{ $section['eyebrow'] }}</span>
                @endif
                <h2 id="home-vehicle-title-{{ $sectionIndex }}">{{ $section['title'] }}</h2>
                @if ($section['description'])
                    <p>{{ $section['description'] }}</p>
                @endif
            </div>

        </header>

        <div class="t4-home-fleet__toolbar">
            <div class="t4-home-fleet__categories" role="group" aria-label="Vehicle categories">
                <button type="button" class="is-active" aria-pressed="true" data-fleet-category="">All Vehicles</button>
                @foreach ($categories as $category)
                    <button type="button" aria-pressed="false" data-fleet-category="{{ $category }}">{{ $category === 'Luxury' ? 'Luxury & Vans' : $category }}</button>
                @endforeach
            </div>
            <div class="t4-home-fleet__search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.5"></circle><path d="m16 16 4.2 4.2"></path></svg>
                <input type="search" aria-label="Search vehicle models" placeholder="Search model (e.g. Axio, T2)" data-fleet-search>
            </div>
        </div>

        <div class="t4-home-fleet__grid">
            @foreach ($section['vehicles'] as $vehicle)
                @php
                    $thumbnail = data_get($vehicle, 'thumbnail.path') ?: data_get($vehicle, 'thumbnail.0') ?: data_get($vehicle, 'images.0.path') ?: data_get($vehicle, 'images.0');
                    $thumbnailUrl = $thumbnail && is_string($thumbnail) ? s3_asset($thumbnail) : asset('assets/img/vehicle-placeholder.svg');
                    $thumbnailSrcset = app(\App\Services\ResponsiveMediaVariantService::class)->srcset($thumbnailUrl);
                    $thumbnailDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($thumbnailUrl);
                    $defaultAmount = (float) data_get($vehicle, 'pricing_info.total_amount', 0);
                    $amount = $defaultAmount;
                    $vehicleCategory = data_get($vehicle, 'category.name.name', 'Vehicle');
                    $vehicleSpecs = collect([
                        data_get($vehicle, 'seating_capacity') ? $vehicle['seating_capacity'] . ' Seats' : null,
                        data_get($vehicle, 'transmission.name'),
                        data_get($vehicle, 'fuel_type.name'),
                    ])->filter()->values();
                @endphp
                <article
                    class="t4-home-fleet__card"
                    data-fleet-card
                    data-vehicle-group-id="{{ $vehicle['id'] }}"
                    data-vehicle-name="{{ $vehicle['name'] }}"
                    data-category="{{ $vehicleCategory }}"
                    data-search-name="{{ $vehicle['name'] }} {{ data_get($vehicle, 'make.name', '') }} {{ data_get($vehicle, 'model.name', '') }}"
                >
                    @if ($christmasEffectsEnabled ?? false)
                        @include('partials.seasonal-accent', ['type' => 't4-card'])
                    @endif
                    <div class="t4-home-fleet__image-wrap">
                        <img src="{{ $thumbnailUrl }}" @if ($thumbnailSrcset) srcset="{{ $thumbnailSrcset }}" sizes="(max-width: 767px) 50vw, 33vw" @endif @if ($thumbnailDimensions) width="{{ $thumbnailDimensions['width'] }}" height="{{ $thumbnailDimensions['height'] }}" @endif alt="{{ $vehicle['name'] }}" loading="lazy">
                        <span class="t4-home-fleet__badge">{{ $vehicleCategory }}</span>
                    </div>
                    <div class="t4-home-fleet__details">
                        <h3>{{ $vehicle['name'] }}</h3>
                        @if (filled($vehicle['description'] ?? null))
                            <p class="t4-home-fleet__description">{{ $vehicle['description'] }}</p>
                        @endif
                        @if ($vehicleSpecs->isNotEmpty())
                            <div class="t4-home-fleet__specs">
                                @foreach ($vehicleSpecs as $spec)
                                    <span>{{ $spec }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <footer class="t4-home-fleet__card-footer">
                        <div class="t4-home-fleet__price">
                            <span>From</span>
                            <strong>{{ $amount > 0 ? getCurrencySymbol() . ' ' . number_format(convertPrice($amount), 0) : 'Request a quote' }}</strong>
                            @if ($amount > 0)<small>/ {{ $section['duration_days'] }} {{ \Illuminate\Support\Str::plural('day', $section['duration_days']) }}</small>@endif
                        </div>
                        <a class="t4-home-fleet__book" href="{{ route('checkout') }}" data-fleet-book>
                            <span>Book Now</span>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
                        </a>
                    </footer>
                </article>
            @endforeach
        </div>

        <div class="t4-home-fleet__empty" data-fleet-empty role="status" hidden>
            <h3>No vehicles match your search</h3>
            <p>Try another model name or category.</p>
        </div>

        <footer class="t4-home-fleet__footer">
            <p><span aria-hidden="true"></span> Showing <strong data-fleet-count aria-live="polite">{{ count($section['vehicles']) }}</strong> featured {{ \Illuminate\Support\Str::plural('model', count($section['vehicles'])) }}</p>
            <a href="{{ $vehicleSearchUrl }}" data-fleet-explore>{{ filled($section['view_all_text'] ?? null) ? $section['view_all_text'] : 'View all vehicles' }} <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
        </footer>
    </div>
</section>
