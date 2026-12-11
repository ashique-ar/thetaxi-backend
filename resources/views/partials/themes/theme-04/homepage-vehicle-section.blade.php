@php
    $categories = collect($section['vehicles'])
        ->map(fn ($vehicle) => data_get($vehicle, 'category.name.name'))
        ->filter()->unique()->values();
    $bookingUrlFor = static fn (string $serviceType, ?string $packageId = null) => route('home', array_filter([
        'service_type' => $serviceType,
        'duration_days' => $section['duration_days'],
        'package_id' => $packageId,
    ])) . '#home-booking';
    $bookingUrl = $bookingUrlFor($section['service_type'], $section['package_id'] ?? null);
    $vehicleStyles = $settings['homepage_vehicle_section_styles'] ?? [];
    $vehicleStyles = is_string($vehicleStyles) ? json_decode($vehicleStyles, true) : $vehicleStyles;
    $style = is_array($vehicleStyles) ? ($vehicleStyles['theme-04'] ?? 'dark') : 'dark';
    $style = in_array($style, ['light', 'dark'], true) ? $style : 'dark';
@endphp

<section
    class="home-vehicle-section home-vehicle-section--theme-04 home-vehicle-section--{{ $style }}"
    aria-labelledby="home-vehicle-title-{{ $sectionIndex }}"
    data-vehicle-section
    data-theme04-fleet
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
            <label class="t4-home-fleet__search">
                <span class="sr-only">Search vehicle models</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.5"></circle><path d="m16 16 4.2 4.2"></path></svg>
                <input type="search" placeholder="Search model (e.g. Axio, T2)" data-fleet-search>
            </label>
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
                        <a class="t4-home-fleet__book" href="{{ $bookingUrl }}" data-fleet-book>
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
            <a href="{{ $bookingUrl }}" data-fleet-explore>{{ $settings['vehicles_view_all_text'] ?? 'Explore All Vehicles' }} <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
        </footer>
    </div>
</section>
