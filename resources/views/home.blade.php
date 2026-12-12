@extends('layouts.app')
@push('meta')
@include('partials.seo')
@endpush
@push('styles')
<link rel="stylesheet" href="{{ assetVersion('assets/css/homepage-vehicle-sections.css') }}" media="print" data-async-stylesheet>
@if (is_theme('theme-04'))
<link rel="stylesheet" href="{{ assetVersion('assets/css/themes/theme-04/homepage-vehicle-section.css') }}" media="print" data-async-stylesheet>
@endif
<link rel="stylesheet" href="{{ assetVersion('assets/css/homepage-cms-sections.css') }}" media="print" data-async-stylesheet>
<noscript>
    <link rel="stylesheet" href="{{ assetVersion('assets/css/homepage-vehicle-sections.css') }}">
<link rel="stylesheet" href="{{ assetVersion('assets/css/homepage-vehicle-selector.css') }}">
    @if (is_theme('theme-04'))
        <link rel="stylesheet" href="{{ assetVersion('assets/css/themes/theme-04/homepage-vehicle-section.css') }}">
    @endif
    <link rel="stylesheet" href="{{ assetVersion('assets/css/homepage-cms-sections.css') }}">
</noscript>
@endpush

@section('content')
<!-- Popup Page Identifier for Popup Display Engine -->
<div data-popup-page="homepage"></div>

{{-- Theme-aware Hero Section --}}
@include(theme_partial('hero'))

@php
    $homepageOrder = $settings['homepage_section_order'] ?? [];
    $homepageOrder = is_string($homepageOrder) ? json_decode($homepageOrder, true) : $homepageOrder;
    $homepageOrder = is_array($homepageOrder) ? array_values(array_filter($homepageOrder, 'is_string')) : [];
@endphp
<div id="homepage-section-stack" data-homepage-section-order="{{ e(json_encode($homepageOrder)) }}">

<!-- Booking Form Section (Separate from Hero) -->
<div class="homepage-section-order-item" data-homepage-section="booking">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.booking-form')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.booking-form')
@else
    <div class="home-booking-form-section mb-5" id="home-booking">
        <div class="container">
            @include('components.booking-form')
        </div>
    </div>
@endif
<!-- End Booking Form Section -->
@if (false)
{{-- @if ($tourBookingEnabled ?? false) --}}
    <section class="homepage-tour-banner-section my-4" aria-labelledby="homepage-tour-title">
        <div class="container">
            <div class="homepage-tour-banner" id="homepage-tour-builder">
                <div class="homepage-tour-banner__main">
                    <p class="homepage-tour-banner__eyebrow"><i class="bi bi-signpost-split" aria-hidden="true"></i> Private multi-day tours</p>
                    <h2 id="homepage-tour-title">Explore at your own pace</h2>
                    <p class="homepage-tour-banner__description">Travel with one private, air-conditioned vehicle and an English-speaking driver. Choose the places you want to see; fuel, expressway tolls, parking and driver lodging are included.</p>
                    <div class="homepage-tour-preview" aria-label="Your tour planning steps">
                        <p class="homepage-tour-preview__title">A trip built around you</p>
                        <ol>
                            <li><span>1</span><strong>Choose a start</strong></li>
                            <li><span>2</span><strong>Pick your places</strong></li>
                            <li><span>3</span><strong>Review your route</strong></li>
                        </ol>
                        <p class="homepage-tour-preview__note">Your route distance and vehicle prices update in the planner.</p>
                    </div>
                    <ul class="homepage-tour-banner__benefits" aria-label="Tour benefits">
                        <li><i class="bi bi-check-circle" aria-hidden="true"></i> Flexible daily plans</li>
                        <li><i class="bi bi-check-circle" aria-hidden="true"></i> Fuel and tolls included</li>
                        <li><i class="bi bi-check-circle" aria-hidden="true"></i> Dedicated local driver</li>
                    </ul>
                </div>
                <form class="homepage-tour-builder" action="{{ route('tours.index') }}" method="get">
                    <div class="homepage-tour-builder__heading">
                        <div>
                            <p class="homepage-tour-builder__eyebrow">Start planning</p>
                            <h3>Build your trip in a few steps</h3>
                        </div>
                        <i class="bi bi-stars" aria-hidden="true"></i>
                    </div>
                    <fieldset class="homepage-tour-fieldset">
                        <legend>How many days?</legend>
                        <div class="homepage-tour-choices homepage-tour-choices--days">
                            @foreach ([3, 5, 7, 10] as $days)
                                <label><input type="radio" name="tour_days" value="{{ $days }}" @checked($days === 7)><span>{{ $days }} days</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="homepage-tour-fieldset">
                        <legend>What would you like to see?</legend>
                        <div class="homepage-tour-choices homepage-tour-choices--interests">
                            @foreach (['Culture & heritage', 'Hill country', 'Beaches', 'Wildlife'] as $interest)
                                <label><input type="checkbox" name="tour_interests[]" value="{{ $interest }}" @checked(in_array($interest, ['Culture & heritage', 'Hill country'], true))><span>{{ $interest }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="homepage-tour-fieldset">
                        <legend>Adults</legend>
                        <div class="homepage-tour-choices homepage-tour-choices--adults">
                            @foreach ([2, 4, 7] as $adults)
                                <label><input type="radio" name="tour_adults" value="{{ $adults }}" @checked($adults === 2)><span>{{ $adults }} adults</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <button class="homepage-tour-banner__button" type="submit"><span id="homepage-tour-cta-label">Plan my 7-day trip</span><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                    <p class="homepage-tour-builder__note">You can adjust children, luggage and vehicle in the planner.</p>
                    <a class="homepage-tour-banner__routes" href="{{ url('/#destinations-section') }}">Explore destinations <i class="bi bi-arrow-down" aria-hidden="true"></i></a>
                </form>
            </div>
        </div>
    </section>
    <script>
        (() => {
            const builder = document.getElementById('homepage-tour-builder');
            if (!builder) return;
            const ctaLabel = document.getElementById('homepage-tour-cta-label');
            builder.addEventListener('change', () => {
                const days = builder.querySelector('[name="tour_days"]:checked')?.value || '7';
                ctaLabel.textContent = `Plan my ${days}-day trip`;
            });
        })();
    </script>
@endif
@if (!empty($settings['hero_booking_note']))
    <p class="container shared-booking-note">{{ $settings['hero_booking_note'] }}</p>
@endif
</div>
@php
    $managedCmsLayouts = collect($cmsSections['sections'] ?? [])->pluck('layout');
@endphp

<div class="homepage-section-order-item" data-homepage-section="partners">
@if (isset($partners) && $partners->count() > 0 && !$managedCmsLayouts->contains('logos'))
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.partner-register')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.partner-register')
@else
<!-- home4 partner area Section Start-->
<div class="partner-section mb-100">
    <div class="container">
        <div class="partner-title wow animate fadeInDown" data-wow-delay="200ms" data-wow-duration="1500ms">
            <h5>{{ $settings['partner_section_title'] ?? 'Trusted by Our Partners' }}</h5>
        </div>
        <div class="partner-wrap">
            <div class="marquee">
                <div class="marquee__group">

                    @foreach ($partners as $partner)
                    <a href="{{ $partner->link ?? '#' }}">
                        @php
                            $partnerLogo = $partner->thumbnail
                                ?: ($partner->featured_image ?? null)
                                ?: ($settings['partner_logo_' . (($loop->index % 6) + 1)] ?? $settings['partner_logo_1'] ?? null);
                        @endphp
                        @if ($partnerLogo)<img src="{{ s3_asset($partnerLogo) }}"
                            alt="{{ $partner->title }}" loading="lazy">
                        @endif
                    </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endif
@endif
<!-- home4 partner area Section End-->
</div>

@if ($cmsSections['managed'])
    @foreach ($cmsSections['sections'] as $section)
        @if ($section['placement'] === 'before_fleet')
            <div class="homepage-section-order-item" data-homepage-section="{{ $section['order_key'] }}">
            @include('partials.homepage-cms-section', ['section' => $section, 'sectionIndex' => 'before-' . $loop->index])
            </div>
        @endif
    @endforeach
@else
@if ($inspirations->count() > 0)
<div class="homepage-section-order-item" data-homepage-section="services">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.services')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.services')
@else
<x-cms-section :title="$settings['inspirations_section_title'] ?? 'Our Services'" :description="$settings['inspirations_section_description'] ??
            'Professional transportation and travel services designed to meet your unique needs'" :items="$inspirations" type="services" :showPrice="true"
    :showDuration="false" :showRating="false" :viewAllText="$settings['services_view_all_text'] ?? 'View All Services'" sectionId="services-section"
    :limit="6" customTemplate="blog-card2" />
@endif
</div>
@endif

@if ($destinations->count() > 0)
<div class="homepage-section-order-item" data-homepage-section="destinations">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.destinations')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.destinations')
@else
<x-cms-section :title="$settings['destinations_section_title'] ?? 'Top Destinations'" :description="$settings['destinations_section_description'] ??
            'Discover destinations and places worth exploring.'" :items="$destinations" type="taxi" :showPrice="false"
    :showDuration="false" :showRating="true" :viewAllText="$settings['destinations_view_all_text'] ?? 'View All Destinations'" sectionId="destinations-section"
    :limit="6" :fallbackImage="$settings['fallback_destination_image'] ?? null" />
@endif
</div>
@endif

@if ($packages->count() > 0)
<div class="homepage-section-order-item" data-homepage-section="packages">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.packages')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.packages')
@else
<x-cms-section :title="$settings['packages_section_title'] ?? 'Things to Do'" :description="$settings['packages_section_description'] ??
            'Discover activities and experiences available to you.'" :items="$packages" type="things-to-do" :showPrice="true"
    :showDuration="true" :showRating="true" :viewAllText="$settings['packages_view_all_text'] ?? 'View All Activities'" sectionId="things-to-do-section"
    :limit="6" :fallbackImage="$settings['fallback_package_image'] ?? null" />
@endif
</div>
@endif

@endif

@foreach ($vehicleSections as $section)
    <div class="homepage-section-order-item" data-homepage-section="{{ $section['order_key'] }}">
    @include('partials.homepage-vehicle-section', ['section' => $section, 'sectionIndex' => $loop->index])
    </div>
@endforeach
@if ($cmsSections['managed'])
    @foreach ($cmsSections['sections'] as $section)
        @if ($section['placement'] === 'after_fleet')
            <div class="homepage-section-order-item" data-homepage-section="{{ $section['order_key'] }}">
            @include('partials.homepage-cms-section', ['section' => $section, 'sectionIndex' => 'after-' . $loop->index])
            </div>
        @endif
    @endforeach
@endif
@if (count($vehicleSections))
@push('scripts')
<script>
const fleetSections = document.querySelectorAll('[data-theme04-fleet]');

function selectSharedFleetRide(section, row) {
    section.querySelectorAll('[data-fleet-ride]').forEach(function (ride) {
        const active = ride === row;
        ride.classList.toggle('is-selected', active);
        ride.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    const image = section.querySelector('[data-fleet-spot-image]');
    const tag = section.querySelector('[data-fleet-spot-tag]');
    const title = section.querySelector('[data-fleet-spot-title]');
    const description = section.querySelector('[data-fleet-spot-description]');
    const capacity = section.querySelector('[data-fleet-spot-capacity]');
    const specs = section.querySelector('[data-fleet-spot-specs]');
    const price = section.querySelector('[data-fleet-spot-price]');
    const book = section.querySelector('[data-fleet-book]');
    if (image) { image.src = row.dataset.image; image.alt = row.dataset.imageAlt || row.dataset.title; }
    if (tag) tag.textContent = row.dataset.tag;
    if (title) title.textContent = row.dataset.title;
    if (description) description.textContent = row.dataset.description;
    if (capacity) capacity.textContent = row.dataset.capacity || row.dataset.tag;
    if (specs) specs.textContent = row.dataset.specs || '';
    if (price) price.textContent = row.dataset.price;
    if (book) {
        book.href = row.dataset.bookingUrl;
        book.dataset.vehicleGroupId = row.dataset.vehicleGroupId || '';
        book.dataset.vehicleName = row.dataset.title || '';
    }
}

function renderTheme04Fleet(section) {
    const category = section.dataset.activeCategory || '';
    const query = (section.querySelector('[data-fleet-search]')?.value || '').trim().toLocaleLowerCase();
    let visibleCount = 0;

    section.querySelectorAll('[data-fleet-card]').forEach(function (card) {
        const matchesCategory = !category || card.dataset.category === category;
        const matchesSearch = !query || (card.dataset.searchName || '').toLocaleLowerCase().includes(query);
        const visible = matchesCategory && matchesSearch;
        card.hidden = !visible;
        if (visible) visibleCount += 1;
    });

    const count = section.querySelector('[data-fleet-count]');
    const empty = section.querySelector('[data-fleet-empty]');
    if (count) count.textContent = String(visibleCount);
    if (empty) empty.hidden = visibleCount > 0;
}

document.addEventListener('click', function (event) {
    const bookLink = event.target.closest('[data-fleet-book]');
    if (bookLink) {
        event.preventDefault();
        if (bookLink.dataset.bookingPending === 'true') return;

        const section = bookLink.closest('[data-theme04-fleet], [data-shared-fleet]');
        const vehicleGroupId = bookLink.dataset.vehicleGroupId
            || bookLink.closest('[data-fleet-card]')?.dataset.vehicleGroupId;
        if (!section || !vehicleGroupId) {
            window.location.assign(bookLink.href);
            return;
        }

        const durationDays = Math.max(1, Number.parseInt(section.dataset.durationDays || '1', 10) || 1);
        const pickup = new Date();
        pickup.setDate(pickup.getDate() + 1);
        const dropoff = new Date(pickup);
        dropoff.setDate(dropoff.getDate() + durationDays - 1);
        const formatDate = date => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
        const pickupDate = formatDate(pickup);
        const returnDate = formatDate(dropoff);
        const serviceType = section.dataset.serviceType || '';
        const packageId = section.dataset.packageId || '';
        const fromTime = '09:00';
        const toTime = '18:00';
        const form = new URLSearchParams({
            _token: section.dataset.csrfToken || '',
            vehicle_group_id: vehicleGroupId,
            name: bookLink.dataset.vehicleName || bookLink.closest('[data-fleet-card]')?.dataset.vehicleName || 'Vehicle',
            service_type: serviceType,
            service_package_id: packageId,
            pickup_date: pickupDate,
            return_date: returnDate,
            from_time: fromTime,
            to_time: toTime,
            'search_data[service_type]': serviceType,
            'search_data[service_package_id]': packageId,
            'search_data[package_id]': packageId,
            'search_data[duration_days]': String(durationDays),
            'search_data[from_date]': pickupDate,
            'search_data[to_date]': returnDate,
            'search_data[from_time]': fromTime,
            'search_data[to_time]': toTime,
            'search_data[pickup_location]': '',
            'search_data[dropoff_location]': ''
        });

        bookLink.dataset.bookingPending = 'true';
        bookLink.setAttribute('aria-busy', 'true');
        bookLink.style.pointerEvents = 'none';
        bookLink.style.opacity = '0.65';
        fetch(section.dataset.cartAddUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: form.toString(),
            credentials: 'same-origin'
        }).then(async function (response) {
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to add this vehicle to your booking. Please try again.');
            }
            window.location.assign(section.dataset.checkoutUrl);
        }).catch(function (error) {
            window.alert(error.message || 'Unable to continue to checkout. Please try again.');
        }).finally(function () {
            delete bookLink.dataset.bookingPending;
            bookLink.removeAttribute('aria-busy');
            bookLink.style.pointerEvents = '';
            bookLink.style.opacity = '';
        });
        return;
    }

    const routeButton = event.target.closest('[data-fleet-route]');
    if (routeButton) {
        const section = routeButton.closest('[data-shared-fleet]');
        section.dataset.activeRoute = routeButton.dataset.fleetRoute;
        section.querySelectorAll('[data-fleet-route]').forEach(function (button) {
            const active = button === routeButton;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        const routeLabel = section.querySelector('[data-fleet-spot-route]');
        if (routeLabel) routeLabel.textContent = routeButton.textContent.trim();
        return;
    }

    const rideRow = event.target.closest('[data-fleet-ride]');
    if (rideRow) {
        selectSharedFleetRide(rideRow.closest('[data-shared-fleet]'), rideRow);
        return;
    }

    const fleetCategoryButton = event.target.closest('[data-fleet-category]');
    if (fleetCategoryButton) {
        const section = fleetCategoryButton.closest('[data-theme04-fleet], [data-shared-fleet]');
        section.dataset.activeCategory = fleetCategoryButton.dataset.fleetCategory || '';
        section.querySelectorAll('[data-fleet-category]').forEach(function (button) {
            const active = button === fleetCategoryButton;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        if (section.matches('[data-theme04-fleet]')) {
            renderTheme04Fleet(section);
        } else {
            let firstVisible = null;
            section.querySelectorAll('[data-fleet-ride]').forEach(function (row) {
                const visible = !section.dataset.activeCategory || row.dataset.category === section.dataset.activeCategory;
                row.hidden = !visible;
                if (visible && !firstVisible) firstVisible = row;
            });
            if (firstVisible) selectSharedFleetRide(section, firstVisible);
        }
        return;
    }

    const sharedCategoryButton = event.target.closest('[data-vehicle-category]');
    if (!sharedCategoryButton) return;
    const section = sharedCategoryButton.closest('[data-vehicle-section]');
    section.querySelectorAll('[data-vehicle-category]').forEach(function (button) {
        const active = button === sharedCategoryButton;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    section.querySelectorAll('[data-category]').forEach(function (card) {
        card.hidden = !!sharedCategoryButton.dataset.vehicleCategory && card.dataset.category !== sharedCategoryButton.dataset.vehicleCategory;
    });
});

fleetSections.forEach(renderTheme04Fleet);
document.addEventListener('input', function (event) {
    if (!event.target.matches('[data-fleet-search]')) return;
    renderTheme04Fleet(event.target.closest('[data-theme04-fleet]'));
});
</script>
@endpush
@endif

@php
    $offerSlides = collect([1, 2])
        ->map(fn ($index) => [
            'image' => $settings["offer_slider_img_{$index}"] ?? null,
            'url' => filled($settings["offer_slider_link_{$index}"] ?? null) ? $settings["offer_slider_link_{$index}"] : route('booking.search'),
        ])
        ->filter(fn ($slide) => filled($slide['image']))
        ->values();
@endphp
@if ($offerSlides->isNotEmpty())
<div class="homepage-section-order-item" data-homepage-section="offers">
@if (filled($settings['promotional_section_description'] ?? null))
<div class="homepage-offer-copy container">
    <p>{{ $settings['promotional_section_description'] }}</p>
</div>
@endif
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.offer-slider')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.offer-slider')
@else
<div class="home4-offer-slider-section mb-100">
    <div class="container">
        <div class="row mb-40">
            <div class="col-lg-12">
                <div class="swiper home4-offer-slider">
                    <div class="swiper-wrapper">
                        @foreach ($offerSlides as $slide)
                            <div class="swiper-slide">
                                <a href="{{ $slide['url'] }}" aria-label="View offer {{ $loop->iteration }}">
                                    <img src="{{ s3_asset($slide['image']) }}" alt="" loading="lazy">
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-lg-12 d-flex justify-content-center">
                <div class="swiper-pagination2 paginations two"></div>
            </div>
        </div>
    </div>
</div>
@endif
@endif
<!-- home4 Offer Slider Section Start-->

<!-- home4 Offer Slider Section End-->
</div>

<div class="homepage-section-order-item" data-homepage-section="why">
@if (!$managedCmsLayouts->contains('features'))
    @if (is_theme('theme-03'))
        @include('partials.themes.theme-03.why-choose-us')
    @elseif (is_theme('theme-04'))
        @include('partials.themes.theme-04.why-choose-us')
    @else
        @include('partials.why-choose-us-showcase')
    @endif
@endif
</div>
<!-- home4 Testimonial Section Start-->
@if ($testimonials && $testimonials->count() > 0 && !$managedCmsLayouts->contains('testimonials'))
<div class="homepage-section-order-item" data-homepage-section="testimonials">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.testimonials')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.testimonials')
@else
<div class="home4-testimonial-section mb-100">
    <div class="container">
        <div class="testimonial-wrap">
            <div class="row justify-content-center mb-50 wow animate fadeInDown" data-wow-delay="200ms"
                data-wow-duration="1500ms">
                <div class="col-xl-6 col-lg-8">
                    <div class="section-title text-center">
                        <h2>{{ $settings['testimonials_section_title'] ?? 'Hear It from Travelers' }}</h2>
                        <p>{{ $settings['testimonials_section_description'] ?? 'We go beyond just booking trips—we create unforgettable travel experiences that match your dreams!' }}
                        </p>
                    </div>
                </div>
            </div>
            <div class="testimonial-slider-area mb-40">
                <div class="row justify-content-center">
                    <div class="col-lg-8">
                        <div class="swiper home4-testimonial-slider">
                            <div class="swiper-wrapper">

                                @foreach ($testimonials as $testimonial)
                                <div class="swiper-slide">
                                    <div class="testimonial-card five">
                                        <ul class="rating-area">
                                            @for ($i = 1; $i <= 5; $i++)
                                                @if ($i <=$testimonial->rating)
                                                <li><i class="bi bi-circle-fill"></i></li>
                                                @else
                                                <li><i class="bi bi-circle-half"></i></li>
                                                @endif
                                                @endfor
                                        </ul>
                                        <h5>{{ $testimonial->position ?? 'Customer Review' }}</h5>
                                        <p>{{ $testimonial->content }}</p>
                                        <div class="author-area">
                                            <div class="author-info">
                                                <h5>{{ $testimonial->name }}</h5>
                                                <span>{{ $testimonial->company ?? $testimonial->location }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @endforeach


                            </div>
                        </div>
                    </div>
                </div>
                <div class="slider-btn-grp">
                    <div class="slider-btn testimonial-slider-prev">
                        <svg width="14" height="14" viewBox="0 0 14 14"
                            xmlns="http://www.w3.org/2000/svg">
                            <g>
                                <path
                                    d="M11.002 13.0005C10.002 10.5005 5.00195 8.00049 2.00195 7.00049C5.00195 6.00049 9.50195 4.50049 11.002 1.00049"
                                    stroke-width="1.5" stroke-linecap="round" />
                            </g>
                        </svg>
                    </div>
                    <div class="slider-btn testimonial-slider-next">
                        <svg width="14" height="14" viewBox="0 0 14 14"
                            xmlns="http://www.w3.org/2000/svg">
                            <g>
                                <path
                                    d="M2.99805 13.0005C3.99805 10.5005 8.99805 8.00049 11.998 7.00049C8.99805 6.00049 4.49805 4.50049 2.99805 1.00049"
                                    stroke-width="1.5" stroke-linecap="round" />
                            </g>
                        </svg>
                    </div>
                </div>
            </div>

            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="swiper home4-testimonial-img-slider">
                        <div class="swiper-wrapper">
                            <div class="swiper-slide">
                                <div class="testimonial-author-img">
                                    <img src="{{ s3_asset($settings['testimonial_author_img_1'] ?? 'assets/img/home4/testimonial-author-img1.png') }}"
                                        alt="">
                                </div>
                            </div>
                            <div class="swiper-slide">
                                <div class="testimonial-author-img">
                                    <img src="{{ s3_asset($settings['testimonial_author_img_2'] ?? 'assets/img/home4/testimonial-author-img2.png') }}"
                                        alt="">
                                </div>
                            </div>
                            <div class="swiper-slide">
                                <div class="testimonial-author-img">
                                    <img src="{{ s3_asset($settings['testimonial_author_img_3'] ?? 'assets/img/home4/testimonial-author-img3.png') }}"
                                        alt="">
                                </div>
                            </div>
                            <div class="swiper-slide">
                                <div class="testimonial-author-img">
                                    <img src="{{ s3_asset($settings['testimonial_author_img_4'] ?? 'assets/img/home4/testimonial-author-img4.png') }}"
                                        alt="">
                                </div>
                            </div>
                            <div class="swiper-slide">
                                <div class="testimonial-author-img">
                                    <img src="{{ s3_asset($settings['testimonial_author_img_5'] ?? 'assets/img/home4/testimonial-author-img5.png') }}"
                                        alt="">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <img src="{{ s3_asset($settings['testimonial_vector'] ?? 'assets/img/home4/vector/home4-testimonial-vector.png') }}"
        alt="" class="vector" loading="lazy">
</div>
@endif
@endif
<!-- home4 Testimonial Section End-->
</div>
@if ($blogs->count() > 0)
<div class="homepage-section-order-item" data-homepage-section="stories">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.blog-editorial')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.blog-editorial')
@else
<x-cms-section :title="$settings['blog_section_title'] ?? 'Travel Stories & Inspiration'" :description="$settings['blog_section_description'] ??
            'Discover inspiring travel stories, destination guides, and insider tips for your next adventure'" :items="$blogs" type="blogs" :showPrice="false"
    :showDuration="false" :showRating="false" :viewAllText="$settings['blog_view_all_text'] ?? 'View All Stories'" sectionId="travel-blog-section"
    :limit="3" customTemplate="blog-card2" />
@endif
@endif
</div>

<!-- home4 faq Section Start-->
@if ($faqs->count() > 0)
<div class="homepage-section-order-item" data-homepage-section="faqs">
@if (is_theme('theme-03'))
    @include('partials.themes.theme-03.faq')
@elseif (is_theme('theme-04'))
    @include('partials.themes.theme-04.faq')
@else
<div class="home4-faq-section mb-100">
    <div class="container">
        <div class="row justify-content-center mb-50 wow animate fadeInDown" data-wow-delay="200ms"
            data-wow-duration="1500ms">
            <div class="col-xl-6 col-lg-8">
                <div class="section-title text-center">
                    <h2>{{ $settings['faq_section_title'] ?? 'Questions & Answer' }}</h2>
                <p>{{ $settings['faq_section_description'] ?? 'Find answers to common questions about our services and bookings.' }}
                    </p>
                </div>
            </div>
        </div>
        <div class="row justify-content-center">
            <div class="col-xl-8 col-lg-10">
                <div class="faq-wrap two">
                    <div class="accordion accordion-flush" id="accordionFlushExample">

                        @foreach ($faqs as $index => $faq)
                        <div class="accordion-item wow animate fadeInDown"
                            data-wow-delay="{{ ($index + 1) * 200 }}ms" data-wow-duration="1500ms">
                            <h5 class="accordion-header" id="flush-heading{{ \Str::camel($faq->id) }}">
                                <button class="accordion-button {{ $index === 0 ? '' : 'collapsed' }}"
                                    type="button" data-bs-toggle="collapse"
                                    data-bs-target="#flush-collapse{{ \Str::camel($faq->id) }}"
                                    aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                                    aria-controls="flush-collapse{{ \Str::camel($faq->id) }}">{{ $faq->question }}</button>
                            </h5>
                            <div id="flush-collapse{{ \Str::camel($faq->id) }}"
                                class="accordion-collapse collapse {{ $index === 0 ? 'show' : '' }}"
                                aria-labelledby="flush-heading{{ \Str::camel($faq->id) }}"
                                data-bs-parent="#accordionFlushExample">
                                <div class="accordion-body">
                                    {!! $faq->answer !!}
                                </div>
                            </div>
                        </div>
                        @endforeach




                    </div>
                </div>
            </div>
        </div>
    </div>
    <img src="{{ s3_asset($settings['faq_section_vector'] ?? 'assets/img/home4/vector/faq-section-vector.svg') }}"
        alt="" class="vector" loading="lazy">
</div>
@endif
@endif
<!-- home4 faq Section End-->
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const stack = document.getElementById('homepage-section-stack');
    if (!stack) return;
    let order = [];
    try { order = JSON.parse(stack.dataset.homepageSectionOrder || '[]'); } catch (_) { order = []; }
    if (!Array.isArray(order) || !order.length) return;
    const positions = new Map(order.map((key, index) => [key, index]));
    const sections = Array.from(stack.querySelectorAll(':scope > .homepage-section-order-item'));
    sections.sort((left, right) => {
        const leftPosition = positions.has(left.dataset.homepageSection) ? positions.get(left.dataset.homepageSection) : Number.MAX_SAFE_INTEGER;
        const rightPosition = positions.has(right.dataset.homepageSection) ? positions.get(right.dataset.homepageSection) : Number.MAX_SAFE_INTEGER;
        return leftPosition - rightPosition;
    });
    sections.forEach(section => stack.appendChild(section));
});
</script>
@endpush
</div>
@endsection

@push('styles')
@if (!is_theme('theme-03') && !is_theme('theme-04'))
<style>
    /* Home Booking Form Section - Separate from Hero */
    .home-booking-form-section {
        position: relative;
        z-index: 10;
    }

    @if (is_theme('theme-02'))
    .home-booking-form-section {
        margin-top: -240px;
    }

    @media (max-width: 991px) {
        .home-booking-form-section {
            margin-top: -240px;
        }
    }

    @media (max-width: 767px) {
        .home-booking-form-section {
            margin-top: -240px;
        }
    }
    @endif

    /* Update hero to have proper bottom padding */
    .home4-banner-section {
        padding-bottom: 0;
        margin-bottom: 0;
    }

    @media (max-width: 576px) {
        .home4-banner-section {
            padding-bottom: 0;
            margin-bottom: 0;
        }
    }

    @media (max-width: 1199px) {
        .home4-banner-section {
            padding-bottom: 0;
            margin-bottom: 0;
        }
    }

    @media (max-width: 1399px) {
        .home4-banner-section {
            padding-bottom: 0;
            margin-bottom: 0;
        }
    }

    @media (max-width: 1699px) {
        .home4-banner-section {
            padding-bottom: 0;
            margin-bottom: 0;
        }
    }

    /* Currency Formatting */
    .currency-symbol,
    .currency-code {
        font-size: 0.8em;
        font-weight: normal;
        opacity: 0.8;
        margin-right: 0.25rem;
    }

    .cart-summary-float .currency-symbol {
        font-size: 0.75em;
        margin-right: 0.2rem;
    }

    /* Featured Vehicles Section Styling */
    .featured-vehicles-section {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        padding: 60px 0;
        position: relative;
    }

    .featured-vehicles-section::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 2px;
        background: linear-gradient(90deg, transparent 0%, #BF2629 50%, transparent 100%);
    }

    /* Featured Vehicles Carousel */
    .featured-vehicles-slider {
        overflow: hidden;
        position: relative;
    }

    .featured-vehicles-slider .swiper-slide {
        height: auto;
        display: flex;
        align-items: stretch;
    }

    .featured-vehicles-slider .swiper-slide .row {
        width: 100%;
        margin: 0;
    }

    /* Pagination Styling */
    .featured-vehicles-pagination {
        position: static !important;
        display: flex;
        justify-content: center;
        gap: 8px;
        margin-top: 30px;
    }

    .featured-vehicles-pagination .swiper-pagination-bullet {
        width: 12px;
        height: 12px;
        background: rgba(191, 38, 41, 0.3);
        border-radius: 50%;
        opacity: 1;
        transition: all 0.3s ease;
    }

    .featured-vehicles-pagination .swiper-pagination-bullet-active {
        background: #BF2629;
        transform: scale(1.2);
    }

    /* Navigation Arrows (if needed) */
    .featured-vehicles-nav {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        background: rgba(255, 255, 255, 0.9);
        border: 1px solid rgba(191, 38, 41, 0.2);
        border-radius: 50%;
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
        z-index: 10;
    }

    .featured-vehicles-nav:hover {
        background: #BF2629;
        color: white;
        transform: translateY(-50%) scale(1.1);
    }

    .featured-vehicles-prev {
        left: -25px;
    }

    .featured-vehicles-next {
        right: -25px;
    }

    /* Vehicle Cards in Carousel - Maintain height */
    .featured-vehicles-slider .vehicle-card {
        height: 100%;
        min-height: 400px;
    }

    .featured-vehicles-btn {
        background: linear-gradient(135deg, #BF2629 0%, #d32f33 100%);
        border: none;
        padding: 15px 30px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-radius: 50px;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(191, 38, 41, 0.3);
    }

    .featured-vehicles-btn:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 25px rgba(191, 38, 41, 0.4);
        background: linear-gradient(135deg, #a01f22 0%, #BF2629 100%);
    }

    .featured-vehicles-btn svg {
        margin-left: 8px;
        transition: transform 0.3s ease;
    }

    .featured-vehicles-btn:hover svg {
        transform: translateX(3px);
    }

    /* Cart Summary Float (Reuse from search-results) */
    .cart-summary-float {
        position: fixed;
        bottom: 20px;
        right: 20px;
        width: 350px;
        background: var(--primary-color, #BF2629);
        border-radius: 16px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        z-index: 1050;
        animation: slideInUp 0.4s ease-out;
    }

    @keyframes slideInUp {
        from {
            transform: translateY(100px);
            opacity: 0;
        }

        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    .cart-float-header {
        padding: 16px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        display: flex;
        justify-content: space-between;
        align-items: center;
        color: white;
    }

    .cart-float-header h6 {
        margin: 0;
        font-size: 15px;
        font-weight: 700;
        color: white;
    }

    .cart-summary-float #clearCartFloat {
        padding: 5px 9px;
        font-size: 12px;
    }

    .cart-float-body {
        padding: 16px 20px;
        max-height: 300px;
        overflow-y: auto;
        color: white;
    }

    .cart-float-item {
        padding: 12px 0;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        font-size: 13px;
        line-height: 1.5;
    }

    .cart-float-item > div:first-child > div:first-child > strong {
        font-size: 14px;
        line-height: 1.35;
    }

    .cart-float-item .small {
        font-size: 12px;
    }

    .cart-float-item:last-child {
        border-bottom: none;
    }

    .cart-float-footer {
        padding: 16px 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.2);
        font-size: 13px;
    }

    .cart-float-footer > small {
        font-size: 12px;
    }

    .cart-total {
        display: flex;
        justify-content: space-between;
        align-items: center;
        color: white;
        font-size: 14px;
    }

    .cart-total strong {
        font-size: 17px;
        font-weight: 700;
    }

    .currency-symbol {
        font-weight: 400 !important;
        opacity: 0.9;
    }

    .cart-breakdown>div {
        display: flex;
        justify-content: space-between;
        align-items: center;
        color: white;
        font-size: 14px;
        margin-bottom: 4px;
    }

    .cart-breakdown>div span:first-child {
        opacity: 0.9;
    }

    /* Mobile responsiveness */
    @media (max-width: 1199px) {
        .featured-vehicles-prev {
            left: -15px;
        }

        .featured-vehicles-next {
            right: -15px;
        }
    }

    @media (max-width: 991px) {
        .featured-vehicles-nav {
            display: none;
            /* Hide navigation arrows on mobile */
        }

        .featured-vehicles-slider .vehicle-card {
            min-height: 350px;
        }
    }

    @media (max-width: 767px) {
        .cart-summary-float {
            width: calc(100% - 40px);
            right: 20px;
            left: 20px;
        }

        .featured-vehicles-section {
            padding: 40px 0;
        }

        /* Stack 2 cards per slide on mobile */
        .featured-vehicles-slider .swiper-slide .row .col-lg-3 {
            flex: 0 0 50%;
            max-width: 50%;
        }
    }

    @media (max-width: 575px) {

        /* Single card per slide on very small screens */
        .featured-vehicles-slider .swiper-slide .row .col-lg-3 {
            flex: 0 0 100%;
            max-width: 100%;
        }
    }

    /* Smooth slide transitions */
    .featured-vehicles-slider .swiper-slide-active {
        opacity: 1;
    }

    .featured-vehicles-slider .swiper-slide-next,
    .featured-vehicles-slider .swiper-slide-prev {
        opacity: 0.7;
    }
</style>
@endif
@endpush

@push('scripts')
<script>
    // Cart management for featured vehicles
    let cart = [];
    let cartCurrencySymbol = '{{ getCurrencySymbol() }}';

    $(document).ready(function() {
        // Load existing cart
        loadCart();

        // Add to cart functionality for featured vehicles
        $('.add-to-cart-btn').on('click', function() {
            const btn = $(this);
            const groupId = btn.data('group-id');
            const searchId = btn.data('search-id');
            const groupName = btn.data('group-name');
            const basePrice = parseFloat(btn.data('base-price'));
            const currency = btn.data('currency');

            // Default booking parameters for featured vehicles
            const searchData = {
                search_id: searchId,
                    from_date: '{{ date('Y-m-d') }}',
                    to_date: '{{ date('Y-m-d', strtotime('+1 day')) }}',
                from_time: '09:00',
                to_time: '18:00',
                service_type: 'ride_now',
                pickup_location: null,
                dropoff_location: null,
                duration_days: 1
            };

            addToCart({
                group_id: groupId,
                group_name: groupName,
                base_price: basePrice,
                currency: currency,
                quantity: 1,
                ...searchData
            });

            // Visual feedback
            btn.html('<i class="bi bi-check-circle-fill"></i> Added!');
            btn.prop('disabled', true);

            setTimeout(() => {
                btn.html('<i class="bi bi-cart-plus"></i> Add to Cart');
                btn.prop('disabled', false);
            }, 2000);
        });

        // Book now functionality
        $('.book-now-btn').on('click', function() {
            const btn = $(this);
            const groupId = btn.data('group-id');
            const searchId = btn.data('search-id');
            const groupName = btn.data('group-name');
            const basePrice = parseFloat(btn.data('base-price'));
            const currency = btn.data('currency');

            // Add to cart first
            const searchData = {
                search_id: searchId,
                    from_date: '{{ date('Y-m-d') }}',
                    to_date: '{{ date('Y-m-d', strtotime('+1 day')) }}',
                from_time: '09:00',
                to_time: '18:00',
                service_type: 'ride_now',
                pickup_location: null,
                dropoff_location: null,
                duration_days: 1
            };

            addToCart({
                group_id: groupId,
                group_name: groupName,
                base_price: basePrice,
                currency: currency,
                quantity: 1,
                ...searchData
            });

            // Redirect to checkout
            setTimeout(() => {
                    window.location.href = '{{ route('checkout') }}';
            }, 500);
        });

        // Close cart float
        $(document).on('click', '#closeCartFloat', function() {
            $('#cartSummaryFloat').fadeOut();
        });
        $(document).on('click', '#clearCartFloat', function() {
            if (!confirm('Clear all items from your cart?')) return;

            $.ajax({
                url: '{{ route('cart.clear') }}',
                method: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function(response) {
                    if (response.success) {
                        cart = [];
                        updateCartDisplay();
                        $('#cartSummaryFloat').fadeOut();
                        window.dispatchEvent(new CustomEvent('cartUpdated'));
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function(xhr) {
                    alert(xhr.responseJSON?.message || 'Error clearing cart. Please try again.');
                }
            });
        });

        // Initialize Featured Vehicles Slider
        if ($('.featured-vehicles-slider').length > 0) {
            var featuredVehiclesSwiper = new Swiper(".featured-vehicles-slider", {
                slidesPerView: 1,
                speed: 1200,
                spaceBetween: 24,
                autoplay: {
                    delay: 4000,
                    disableOnInteraction: false,
                },
                pagination: {
                    el: ".featured-vehicles-pagination",
                    clickable: true,
                },
                navigation: {
                    nextEl: ".featured-vehicles-next",
                    prevEl: ".featured-vehicles-prev",
                },
                breakpoints: {
                    320: {
                        slidesPerView: 1,
                        spaceBetween: 20,
                    },
                    768: {
                        slidesPerView: 1,
                        spaceBetween: 24,
                    },
                    1024: {
                        slidesPerView: 1,
                        spaceBetween: 24,
                    }
                },
                on: {
                    init: function() {
                        // Re-bind cart events after slider initialization
                        bindVehicleCardEvents();
                    },
                    slideChange: function() {
                        // Re-bind cart events after slide change
                        bindVehicleCardEvents();
                    }
                }
            });
        }

        function bindVehicleCardEvents() {
            // Re-bind add to cart events for vehicle cards in carousel
            $('.featured-vehicles-slider .add-to-cart-btn').off('click').on('click', function() {
                const btn = $(this);
                const groupId = btn.data('group-id');
                const searchId = btn.data('search-id');
                const groupName = btn.data('group-name');
                const basePrice = parseFloat(btn.data('base-price'));
                const currency = btn.data('currency');

                const searchData = {
                    search_id: searchId,
                        from_date: '{{ date('Y-m-d') }}',
                        to_date: '{{ date('Y-m-d', strtotime('+1 day')) }}',
                    from_time: '09:00',
                    to_time: '18:00',
                    service_type: 'ride_now',
                    pickup_location: null,
                    dropoff_location: null,
                    duration_days: 1
                };

                addToCart({
                    group_id: groupId,
                    group_name: groupName,
                    base_price: basePrice,
                    currency: currency,
                    quantity: 1,
                    ...searchData
                });

                btn.html('<i class="bi bi-check-circle-fill"></i> Added!');
                btn.prop('disabled', true);

                setTimeout(() => {
                    btn.html('<i class="bi bi-cart-plus"></i> Add to Cart');
                    btn.prop('disabled', false);
                }, 2000);
            });

            // Re-bind book now events
            $('.featured-vehicles-slider .book-now-btn').off('click').on('click', function() {
                const btn = $(this);
                const groupId = btn.data('group-id');
                const searchId = btn.data('search-id');
                const groupName = btn.data('group-name');
                const basePrice = parseFloat(btn.data('base-price'));
                const currency = btn.data('currency');

                const searchData = {
                    search_id: searchId,
                        from_date: '{{ date('Y-m-d') }}',
                        to_date: '{{ date('Y-m-d', strtotime('+1 day')) }}',
                    from_time: '09:00',
                    to_time: '18:00',
                    service_type: 'ride_now',
                    pickup_location: null,
                    dropoff_location: null,
                    duration_days: 1
                };

                addToCart({
                    group_id: groupId,
                    group_name: groupName,
                    base_price: basePrice,
                    currency: currency,
                    quantity: 1,
                    ...searchData
                });

                setTimeout(() => {
                        window.location.href = '{{ route('checkout') }}';
                }, 500);
            });
        }
    });

    function addToCart(item) {
        // Add to cart via AJAX to use database
        $.ajax({
                url: '{{ route('cart.add') }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                vehicle_id: item.group_id,
                name: item.group_name,
                price: item.base_price,
                days: item.duration_days || 1,
                search_data: item
            },
            success: function(response) {
                if (response.success) {
                    // Dispatch cart updated event
                    window.dispatchEvent(new CustomEvent('cartUpdated'));
                    // Share the refreshed cart request with the header badge.
                    loadCartFromServer();
                    showCartFloat();
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function(xhr) {
                console.error('Error adding to cart:', xhr);
                alert('Error adding item to cart. Please try again.');
            }
        });
    }

    function removeFromCart(cartKey) {
        $.ajax({
                url: '{{ route('cart.remove') }}',
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                cart_key: cartKey
            },
            success: function(response) {
                if (response.success) {
                    window.dispatchEvent(new CustomEvent('cartUpdated'));
                    loadCartFromServer();
                    if (cart.length === 0) {
                        $('#cartSummaryFloat').fadeOut();
                    }
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function(xhr) {
                console.error('Error removing from cart:', xhr);
                alert('Error removing item. Please try again.');
            }
        });
    }

    function loadCartFromServer() {
        window.fetchCartSummary()
            .then(function(response) {
                if (response.success) {
                    cart = response.items || [];
                    cartCurrencySymbol = response.currency_symbol || (response.totals && response.totals.currency_symbol) || '{{ getCurrencySymbol() }}';
                    updateCartDisplay();
                    if (cart.length > 0) {
                        showCartFloat();
                    }
                }
            })
            .catch(function(error) {
                if (error.name === 'AbortError') return;
                console.error('Error loading cart:', error);
            });
    }

    function loadCart() {
        // Load cart from server instead of localStorage
        loadCartFromServer();
    }

    function updateCartDisplay() {
        const $cartItems = $('#cartFloatItems');
        const $cartTotal = $('#cartTotalPrice');

        // Create cart float if it doesn't exist
        if ($('#cartSummaryFloat').length === 0) {
            $('body').append(`
                <div id="cartSummaryFloat" class="cart-summary-float" style="display: none;">
                    <div class="cart-float-content">
                        <div class="cart-float-header">
                            <h6><i class="bi bi-cart-fill"></i> Cart</h6>
                            <div class="d-flex align-items-center gap-3">
                                <button type="button" class="btn btn-sm btn-outline-light" id="clearCartFloat">Clear cart</button>
                                <button type="button" class="btn-close btn-close-white" id="closeCartFloat" aria-label="Close cart"></button>
                            </div>
                        </div>
                        <div class="cart-float-body" id="cartFloatItems">
                            <!-- Cart items will be dynamically added here -->
                        </div>
                        <div class="cart-float-footer">
                            <div class="cart-breakdown">
                                <div class="cart-subtotal mb-2">
                                    <span>Subtotal:</span>
                                    <span id="cartSubtotalPrice"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-addon-charges mb-1" style="display: none;">
                                    <span>Addon Charges:</span>
                                    <span id="cartAddonCharges"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-extra-km-charges mb-1" style="display: none;">
                                    <span>Extra KM Charges:</span>
                                    <span id="cartExtraKmCharges"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-service-fee mb-1" style="display: none;">
                                    <span>Service Fee:</span>
                                    <span id="cartServiceFee"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-tax mb-1" style="display: none;">
                                    <span>Tax:</span>
                                    <span id="cartTax"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-vat mb-1" style="display: none;">
                                    <span>VAT:</span>
                                    <span id="cartVat"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></span>
                                </div>
                                <div class="cart-total mb-2 mt-2" style="border-top: 1px solid rgba(255,255,255,0.2); padding-top: 8px;">
                                    <span><strong>Total:</strong></span>
                                    <strong id="cartTotalPrice"><span class="currency-symbol">{{ getCurrencySymbol() }}</span> <span class="amount">0</span></strong>
                                </div>
                            </div>
                            <a href="{{ route('checkout') }}" class="btn btn-light w-100">
                                <i class="bi bi-cart-check"></i> Review & Checkout
                            </a>
                        </div>
                    </div>
                </div>
            `);
        }

        $('#cartFloatItems').empty();
        $('#cartSummaryFloat .currency-symbol').text(cartCurrencySymbol);

        // Helper function to get pricing label based on service type
        function getPricingLabel(serviceType) {
            const labels = {
                'ride_now': 'Rate',
                'airport_transfers': 'Transfer Rate',
                'point_to_point': 'Trip Rate',
                'corporate': 'Per Day',
                'day_rental': 'Per Day'
            };
            return labels[serviceType] || 'Rate';
        }

        // Helper function to get duration label based on service type
        function getDurationLabel(serviceType, days) {
            const fixedRateServices = ['ride_now', 'airport_transfers', 'point_to_point'];
            if (fixedRateServices.includes(serviceType)) {
                if (serviceType === 'ride_now') return 'One-time trip';
                if (serviceType === 'airport_transfers') return 'Airport transfer';
                return 'Trip';
            }
            return days === 1 ? '1 day' : `${days} days`;
        }

        // Helper function to check if service is fixed-rate
        function isFixedRate(serviceType) {
            return ['ride_now', 'airport_transfers', 'point_to_point'].includes(serviceType);
        }

        let total = 0;
        Object.keys(cart).forEach((key, index) => {
            const item = cart[key];
            const days = item.days || item.duration_days || item.quantity || 1;
            const price = item.price || item.base_price || 0;
            const itemTotal = price * days;
            total += itemTotal;

            const serviceType = item.service_type || '';
            const pricingLabel = getPricingLabel(serviceType);
            const durationLabel = getDurationLabel(serviceType, days);
            const fixedRate = isFixedRate(serviceType);
            const currencySymbol = cartCurrencySymbol;

            // Build pricing display based on service type
            let pricingHtml = '';
            if (fixedRate) {
                pricingHtml =
                    `<span>${pricingLabel}: <small class="currency-symbol">${currencySymbol}</small> ${Math.floor(Math.max(0, itemTotal)).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0})}</span>`;
            } else {
                pricingHtml = `
                        <span>${pricingLabel}: <small class="currency-symbol">${currencySymbol}</small> ${Math.floor(Math.max(0, price)).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0})}</span>
                        <strong><small class="currency-symbol">${currencySymbol}</small> ${Math.floor(Math.max(0, itemTotal)).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 0})}</strong>
                    `;
            }

            console.log(item);

            $('#cartFloatItems').append(`
                <div class="cart-float-item">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div class="flex-grow-1">
                            <strong>${item.name || item.group_name || 'Vehicle Rental'}</strong>
                            <div class="small">${durationLabel}</div>
                            <div class="small">${item.pickup_date || item.from_date || ''} to ${item.return_date || item.to_date || ''}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-link text-white p-0 ms-2" onclick="removeFromCart('${key}')">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="d-flex justify-content-between">
                        ${pricingHtml}
                    </div>
                </div>
            `);
        });

        // For home page, we calculate from individual cart items
        $('#cartTotalPrice .amount').text(total.toLocaleString('en-US', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }));

        // Set subtotal to the calculated base total (before any server-side charges)
        $('#cartSubtotalPrice .amount').text(total.toLocaleString('en-US', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }));

        // Hide all breakdown items for now since we don't have the server data on home page
        $('.cart-addon-charges, .cart-extra-km-charges, .cart-service-fee, .cart-tax, .cart-vat').hide();
    }

    function showCartFloat() {
        $('#cartSummaryFloat').fadeIn();
    }
</script>
@endpush
