@extends('layouts.app')

@section('title', 'Search Results')
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', [
        'pageTitle' => 'Available Vehicles',
        'seoOverride' => ['is_indexable' => false],
    ])
@endpush

@php
    $quotationCountries = $countries ?? \App\Models\Country::orderBy('name')->get(['id', 'name', 'code', 'callcode']);
    $defaultPhoneCountryCode = strtolower(trim((string) ($settings['default_country_code'] ?? '')));
    $defaultPhoneCountryCode = preg_match('/^[a-z]{2}$/', $defaultPhoneCountryCode) ? $defaultPhoneCountryCode : '';
@endphp

@section('content')

    <!-- Breadcrumb section Start-->
    <div class="breadcrumb-section three"
        style="background-image:linear-gradient(rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.3)), url({{ s3_asset($settings['search_hero_image'] ?? '') ?: asset('assets/img/innerpages/breadcrumb-bg.jpg') }});">
        <div class="container banner-content">
            <div class="">
                <h1>Available Vehicles</h1>
                <ul class="breadcrumb-list">
                    <li><a href="{{ route('home') }}">Home</a></li>
                    <li>Search Results</li>
                </ul>
            </div>
        </div>
    </div>

    @php
        $serviceType = $search->service_type ?? 'point_to_point';

        $durationDays = 1;
        if ($search->from_date && $search->to_date) {
            $fromDate = \Carbon\Carbon::parse($search->from_date);
            $toDate = \Carbon\Carbon::parse($search->to_date);
            $durationDays = max(1, $fromDate->diffInDays($toDate) + 1);
        } else {
            $durationDays = $search->duration_days ?? 1;
        }

        $packageHours = $search->package_hours ?? null;

        $getPrimaryLocationName = function ($location) {
            if (empty($location)) {
                return '';
            }
            if (is_array($location)) {
                $location = $location['address'] ?? '';
            }
            if (is_object($location)) {
                $location = $location->address ?? '';
            }
            $parts = explode(',', $location);
            return trim($parts[0]);
        };

        $pickupSummary = $getPrimaryLocationName($search->pickup_location ?? 'Pickup');
        $dropoffSummary = $getPrimaryLocationName($search->dropoff_location ?? '');

        if ($serviceType === 'wedding_hire' && $packageHours) {
            $durationText = $packageHours . ' Hour Package';
            $durationIcon = 'bi-clock';
        } elseif (in_array($serviceType, ['airport_transfers', 'ride_now'], true)) {
            $durationText = $pickupSummary . ($dropoffSummary && $dropoffSummary !== $pickupSummary ? ' → ' . $dropoffSummary : '');
            $durationIcon = $serviceType === 'airport_transfers' ? 'bi-airplane' : 'bi-lightning-charge';
        } else {
            $durationText = $pickupSummary . ($dropoffSummary && $dropoffSummary !== $pickupSummary ? ' → ' . $dropoffSummary : '');
            $durationText .= ' (' . $durationDays . ' Day' . ($durationDays !== 1 ? 's' : '') . ')';
            $durationIcon = 'bi-calendar-event';
        }

        $searchDateText = null;
        if ($search->from_date && $search->to_date) {
            $searchDateText = \Carbon\Carbon::parse($search->from_date)->format('M d') . ' - ' .
                \Carbon\Carbon::parse($search->to_date)->format('M d, Y');
        }
    @endphp

    <div class="search-page-layout {{ is_theme('theme-04') ? 'search-page-layout--sidebar' : 'search-page-layout--top-search' }}">
    <!-- Booking Form Section -->
    <div class="search-booking-section mb-5 {{ is_theme('theme-04') ? 't4-booking-panel' : '' }}" id="searchBookingSection">
        <div class="container">
            <div class="search-booking-panel {{ is_theme('theme-04') ? 't4-booking-panel__card' : '' }}" id="searchBookingFormPanel">
                @if (is_theme('theme-04'))
                    <header>
                        <span class="t4-kicker">Book Your Ride</span>
                        {{-- <strong>Book Your Ride</strong> --}}
                    </header>
                @endif
                @include('components.booking-form', ['search' => $search])
            </div>
        </div>
    </div>
    <!-- End Booking Form Section -->

    @if($distanceCalculationFailed ?? false)
        <div class="container mb-4" id="distanceCalculationAlert">
            <div class="alert alert-danger" role="alert">
                <strong>We could not calculate a verified journey distance.</strong>
                Fares are temporarily unavailable. Please try again later.
            </div>
        </div>
    @endif

    <!-- Vehicle Results Section -->
    <div class="package-standard-wrapper {{ theme_class('discovery-results') }}" id="vehicleResultsSection">
        <div class="{{!is_theme('theme-04') ? 'container' : ''}}">
            <!-- Search Summary & Duration Display -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="search-summary-card d-flex justify-content-between align-items-center flex-wrap">
                        @php
                            $serviceType = $search->service_type ?? 'point_to_point';

                            // Calculate duration correctly from dates if available
                            $durationDays = 1; // Default
                            if ($search->from_date && $search->to_date) {
                                $fromDate = \Carbon\Carbon::parse($search->from_date);
                                $toDate = \Carbon\Carbon::parse($search->to_date);
                                $durationDays = max(1, $fromDate->diffInDays($toDate) + 1); // +1 for calendar days
                            } else {
                                $durationDays = $search->duration_days ?? 1;
                            }

                            $packageHours = $search->package_hours ?? null;
                            // $isPackageService = in_array($serviceType, ['wedding_hire', 'airport_transfers', 'daily_rental',]);

                            // Helper function to extract primary location name (first part before comma)
                            $getPrimaryLocationName = function ($location) {
                                if (empty($location)) {
                                    return '';
                                }
                                // Handle array (new format from controller)
                                if (is_array($location)) {
                                    $location = $location['address'] ?? '';
                                }
                                // Handle object
                                if (is_object($location)) {
                                    $location = $location->address ?? '';
                                }
                                // Now location is a string - split by comma and take first part
                                $parts = explode(',', $location);
                                return trim($parts[0]);
                            };

                            // Format duration based on service type
                            if ($serviceType === 'wedding_hire' && $packageHours) {
                                $durationText = $packageHours . ' Hour Package';
                                $durationIcon = 'bi-clock';
                            } elseif ($serviceType === 'airport_transfers') {
                                // Show pickup → dropoff instead of generic "One-way Transfer"
                                $pickup = $getPrimaryLocationName($search->pickup_location ?? 'Pickup');
                                $dropoff = $getPrimaryLocationName($search->dropoff_location ?? '');
                                $durationText = $pickup . ($dropoff && $dropoff !== $pickup ? ' → ' . $dropoff : '');
                                $durationIcon = 'bi-airplane';
                            } elseif ($serviceType === 'ride_now') {
                                // Show pickup → dropoff for Ride Now as well
                                $pickup = $getPrimaryLocationName($search->pickup_location ?? 'Pickup');
                                $dropoff = $getPrimaryLocationName($search->dropoff_location ?? '');
                                $durationText = $pickup . ($dropoff && $dropoff !== $pickup ? ' → ' . $dropoff : '');
                                $durationIcon = 'bi-lightning-charge';
                            } else {
                                $pickup = $getPrimaryLocationName($search->pickup_location ?? 'Pickup');
                                $dropoff = $getPrimaryLocationName($search->dropoff_location ?? '');
                                $durationText = $pickup . ($dropoff && $dropoff !== $pickup ? ' → ' . $dropoff : '');
                                // For rentals and others show number of days
                                $durationText .= ' (' . $durationDays . ' Day' . ($durationDays !== 1 ? 's' : '') . ')';
                                $durationIcon = 'bi-calendar-event';
                            }
                        @endphp

                        <div class="search-summary-header">
                            <div class="d-flex flex-column">
                                <div class="duration-display">
                                    <i class="{{ $durationIcon }}"></i>
                                    <div class="duration-info"></div>
                                    <span class="duration-text">{{ $durationText }}</span>
                                </div>
                                @if ($search->from_date && $search->to_date)
                                    <span class="date-range"
                                        style="display: block; font-size: 16px; font-weight: 400; margin-top: 4px;">
                                        {{ \Carbon\Carbon::parse($search->from_date)->format('M d') }} -
                                        {{ \Carbon\Carbon::parse($search->to_date)->format('M d, Y') }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="search-details">
                            @php
                                // Check if minimum KM was applied to the search
                                $minimumKmApplied = $search->minimum_km_applied ?? false;
                                $minimumKm = $search->minimum_km ?? null;
                                $actualDistance = $search->actual_distance_km ?? ($search->total_distance_km ?? 0);
                                $displayDistance =
                                    $minimumKmApplied && $minimumKm ? $minimumKm : $search->total_distance_km ?? 0;

                                // Return trip data
                                $isReturnTrip = $search->is_return_trip ?? false;
                                $outboundKm = $search->outbound_distance_km ?? null;
                                $returnKm = $search->return_distance_km ?? null;
                                $hasReturnData = $isReturnTrip && $outboundKm && $returnKm;
                            @endphp
                            @if (!isServiceDurationBased($serviceType, data_get($search, 'pricing_mode')) && $minimumKmApplied && $minimumKm)
                                <span class="distance-info"
                                    style="background: rgba(251, 191, 36, 0.3); border: 1px solid rgba(251, 191, 36, 0.5);">
                                    <i class="bi bi-info-circle"></i>
                                    Minimum {{ number_format($minimumKm, 0) }} km
                                    {{-- <small class="text-white-50">(Actual: {{ number_format($actualDistance, 1) }}
                                        km)</small> --}}
                                </span>
                            @elseif ($hasReturnData)
                                <div class="d-flex gap-2">
                                    <span class="distance-info" title="Outbound Journey">
                                        <i class="bi bi-arrow-right-circle"></i>
                                        Outbound: {{ number_format($outboundKm, 1) }} km
                                    </span>
                                    <span class="distance-info"
                                        style="background: rgba(40, 167, 69, 0.2); border: 1px solid rgba(40, 167, 69, 0.3);"
                                        title="Return Journey">
                                        <i class="bi bi-arrow-left-circle"></i>
                                        Return: {{ number_format($returnKm, 1) }} km
                                    </span>
                                </div>
                                <span class="distance-info"
                                    style="background: rgba(59, 130, 246, 0.2); border: 1px solid rgba(59, 130, 246, 0.3); font-weight: 700;"
                                    title="Total Distance">
                                    <i class="bi bi-signpost-2-fill"></i>
                                    Total: {{ number_format($outboundKm + $returnKm, 1) }} km
                                </span>
                            @elseif (isset($search->total_distance_km) && $search->total_distance_km > 0)
                                <span class="distance-info">
                                    <i class="bi bi-signpost-2"></i>
                                    {{ number_format($search->total_distance_km, 2) }} km
                                </span>
                            @endif
                            @if (isset($search->total_duration_seconds) && $search->total_duration_seconds > 0)
                                <span class="duration-info">
                                    <i class="bi bi-clock"></i>
                                    {{ gmdate('H:i', $search->total_duration_seconds) }} estimated
                                </span>
                            @endif
                            {{-- @if ($search->max_km_per_day || $search->max_km_per_package)
                                <span class="package-info">
                                    <i class="bi bi-speedometer2"></i>
                                    Max KM:
                                    {{ $search->max_km_per_day ? $search->max_km_per_day . ' km/day' : '' }}{{ $search->max_km_per_day && $search->max_km_per_package ? ' / ' : '' }}{{ $search->max_km_per_package ? $search->max_km_per_package . ' km total' : '' }}
                                    <br><small class="text-white">Purchase extra km in cart after adding vehicle</small>
                                </span>
                            @endif --}}
                        </div>


                    </div>

                    <div class="search-summary-footer mt-3 pt-3" style="border-top: 1px solid rgba(255,255,255,0.2);">
                        <div class="vehicle-groups-info d-flex justify-content-end align-items-center gap-3 flex-wrap">

                            <div class="vehicle-search-box d-flex align-items-center gap-2 flex-wrap">
                                <button type="button"
                                    class="btn btn-light btn-sm text-nowrap mobile-summary-modify-btn d-lg-none"
                                    id="toggleSearchFormBtn" aria-expanded="false"
                                    aria-controls="searchBookingFormPanel">
                                    <i class="bi bi-pencil-square"></i>
                                    <span>Modify Search</span>
                                </button>
                                <div class="sort-dropdown">
                                    <select class="form-select form-select-sm" id="sortResults" style="min-width: 180px;">
                                        <option value="price_low" @selected(($search->search_params['sort_by'] ?? 'price_low') === 'price_low')>Price: Low to High</option>
                                        <option value="price_high" @selected(($search->search_params['sort_by'] ?? 'price_low') === 'price_high')>Price: High to Low</option>
                                        <option value="name_asc" @selected(($search->search_params['sort_by'] ?? 'price_low') === 'name_asc')>Name: A to Z</option>
                                        <option value="name_desc" @selected(($search->search_params['sort_by'] ?? 'price_low') === 'name_desc')>Name: Z to A</option>
                                    </select>
                                </div>
                                <a href="{{ route('home') }}" class="btn btn-success btn-sm text-nowrap">
                                    <i class="bi bi-search"></i> New Search
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Vehicle Search Results Section -->
            </div>

            <div class="row g-4 vehicle-search-skeleton d-none" id="vehicleSearchSkeleton" role="status" aria-label="Loading vehicles">
                @for ($skeleton = 0; $skeleton < min(8, max(1, ($pagination['total'] ?? 8) - count($results['data'] ?? []))); $skeleton++)
                    <div class="{{ !is_theme('theme-04') ? 'col-lg-3' : '' }} col-md-4 col-sm-6 col-6 vehicle-card-wrapper vehicle-load-more-skeleton">
                        <div class="vehicle-skeleton-card" aria-hidden="true">
                            <div class="vehicle-skeleton-block vehicle-skeleton-image"></div>
                            <div class="vehicle-skeleton-block vehicle-skeleton-line vehicle-skeleton-line--title"></div>
                            <div class="vehicle-skeleton-block vehicle-skeleton-line"></div>
                            <div class="vehicle-skeleton-block vehicle-skeleton-price"></div>
                            <div class="vehicle-skeleton-block vehicle-skeleton-button"></div>
                        </div>
                    </div>
                @endfor
            </div>

            @if (isset($results['data']) && count($results['data']) > 0)
                @php
                    // Results are globally sorted by the server before pagination.
                    $sortedResults = $results['data'];
                @endphp
                <!-- Vehicle Grid - 4 cols (lg), 3 cols (md), 1 col (sm) -->
                <div class="row g-4 vehicle-results-grid">
                    @foreach ($sortedResults as $result)
                        @include('components.search-vehicle-card', [
                            'result' => $result,
                            'pricing' => $result['pricing_info'] ?? ['base_amount' => 0, 'currency' => 'LKR'],
                            'availability' => [
                                'available' => $result['available_count'] ?? 0,
                                'total' => $result['total_count'] ?? 0,
                            ],
                            'searchId' => $search->id,
                            'searchContextId' => $search->result_search_context_id ?? null,
                        ])
                    @endforeach
                </div>
                @if (($pagination['last_page'] ?? 1) > 1)
                    <div id="vehicleLoadMoreStatus" class="py-4 text-center text-muted" role="status"
                        data-next-page="2" data-last-page="{{ $pagination['last_page'] }}"
                        data-total="{{ $pagination['total'] ?? '' }}" data-per-page="{{ $pagination['per_page'] ?? 8 }}"
                        data-search-context-id="{{ $search->result_search_context_id ?? '' }}"
                        data-url="{{ route('search.vehicles.page') }}">
                        <span class="vehicle-load-more-spinner spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                        <span class="vehicle-load-more-message">Showing {{ count($results['data']) }} of {{ $pagination['total'] }} vehicles. Scroll to load more.</span>
                    </div>
                @endif
            @else
                <!-- No Results Found -->
                <div class="no-results-card">
                    <div class="text-center py-5">
                        <svg width="100" height="100" viewBox="0 0 100 100" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M50 10C27.9 10 10 27.9 10 50C10 72.1 27.9 90 50 90C72.1 90 90 72.1 90 50C90 27.9 72.1 10 50 10ZM50 80C33.4 80 20 66.6 20 50C20 33.4 33.4 20 50 20C66.6 20 80 33.4 80 50C80 66.6 66.6 80 50 80Z"
                                fill="#ddd" />
                            <path d="M35 45H65M35 55H55" stroke="#ddd" stroke-width="4" stroke-linecap="round" />
                        </svg>
                        <h3 class="mt-4">No Vehicles Available</h3>
                        <p class="text-muted">Unfortunately, there are no vehicles available for your search
                            criteria.<br>Try modifying your search dates or service type.</p>
                        <a href="{{ route('home') }}" class="btn btn-primary mt-3">
                            <i class="bi bi-arrow-left"></i> Back to Home
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </div>
    </div>

    <!-- Cart Summary Float Component (Requirements: 3.1, 3.2) -->
    <x-cart-summary-float />

    <!-- Request Quotation Modal -->
    <div class="modal fade" id="requestQuotationModal" tabindex="-1" aria-labelledby="requestQuotationModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="requestQuotationModalLabel">
                        <i class="bi bi-calculator"></i> Request Quotation
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="quotationRequestForm" method="POST" action="{{ route('quotation.request') }}">
                    @csrf
                    @include('inquiry.partials.spam-protection', ['honeypotId' => 'search-quotation-company-website'])
                    <div class="modal-body">
                        <input type="hidden" name="vehicle_group_id" id="quotation_vehicle_group_id">
                        <input type="hidden" name="search_id" id="quotation_search_id"
                            value="{{ $search->id ?? '' }}">
                        <input type="hidden" name="search_context_id" id="quotation_search_context_id"
                            value="{{ $search->result_search_context_id ?? '' }}">
                        <input type="hidden" name="service_type" id="quotation_service_type"
                            value="{{ $search->service_type ?? 'day_rental' }}">
                        <input type="hidden" name="pickup_location" id="quotation_pickup_location"
                            value="">
                        <input type="hidden" name="dropoff_location" id="quotation_dropoff_location"
                            value="">
                        <input type="hidden" name="travel_date" id="quotation_travel_date"
                            value="{{ $search->from_date ?? '' }}">
                        <input type="hidden" name="travel_time" id="quotation_travel_time"
                            value="{{ $search->from_time ?? '' }}">
                        <input type="hidden" name="return_date" id="quotation_return_date"
                            value="{{ $search->to_date ?? '' }}">
                        <input type="hidden" name="return_time" id="quotation_return_time"
                            value="{{ $search->to_time ?? '' }}">

                        <div class="alert alert-info mb-4">
                            <i class="bi bi-info-circle"></i>
                            <strong>Vehicle:</strong> <span id="quotation_vehicle_name"></span>
                            <br>
                            <small class="text-muted">This vehicle requires a quotation request. Our team will contact you
                                with pricing details.</small>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="quotation-first-name">First Name *</label>
                                <input id="quotation-first-name" type="text" class="form-control" name="first_name" autocomplete="given-name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="quotation-last-name">Last Name</label>
                                <input id="quotation-last-name" type="text" class="form-control" name="last_name" autocomplete="family-name">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="quotation-email">Email *</label>
                                <input id="quotation-email" type="email" class="form-control" name="email" autocomplete="email" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="quotation-phone-country">Country *</label>
                                <select id="quotation-phone-country" class="form-select no-nice quotation-phone-country-select" name="phone_country" autocomplete="country" required>
                                    <option value="">Select Country</option>
                                    @foreach ($quotationCountries as $country)
                                        <option value="{{ strtolower($country->code ?? '') }}"
                                            {{ $defaultPhoneCountryCode !== '' && strtolower($country->code ?? '') === $defaultPhoneCountryCode ? 'selected' : '' }}>
                                            {{ $country->name }}
                                            @if ($country->callcode)
                                                (+{{ $country->callcode }})
                                            @endif
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="quotation-phone">Phone *</label>
                                <input id="quotation-phone" type="tel" class="form-control quotation-phone-input" name="phone" autocomplete="tel-national" required>
                                <input type="hidden" name="phone_country_code" class="quotation-phone-country-code">
                                <input type="hidden" name="phone_international" class="quotation-phone-international">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="quotation-requirements">Additional Requirements</label>
                                <textarea id="quotation-requirements" class="form-control" name="requirements" rows="3"
                                    placeholder="Please describe any special requirements, preferred dates, or questions..."></textarea>
                            </div>
                        </div>

                        <!-- Search Details Summary -->
                        <div class="mt-4 p-3 bg-light rounded">
                            <h6 class="mb-3"><i class="bi bi-calendar-event"></i> Booking Details</h6>
                            <div class="row">
                                <div class="col-md-6">
                                    <small class="text-muted">Pickup Date:</small>
                                    <p class="mb-1">
                                        {{ $search->from_date ? \Carbon\Carbon::parse($search->from_date)->format('M d, Y') : 'Not specified' }}
                                    </p>
                                </div>
                                <div class="col-md-6">
                                    <small class="text-muted">Return Date:</small>
                                    <p class="mb-1">
                                        {{ $search->to_date ? \Carbon\Carbon::parse($search->to_date)->format('M d, Y') : 'Not specified' }}
                                    </p>
                                </div>
                                <div class="col-md-6">
                                    <small class="text-muted">Pickup Location:</small>
                                    <p class="mb-1">
                                        {{ formatLocationName($search->pickup_location ?? null, 'Not specified') }}
                                    </p>
                                </div>
                                <div class="col-md-6">
                                    <small class="text-muted">Drop-off Location:</small>
                                    <p class="mb-1">
                                        {{ formatLocationName($search->dropoff_location ?? ($search->pickup_location ?? null), 'Not specified') }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">
                            <i class="bi bi-send"></i> Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection

@push('styles')
    <link rel="stylesheet" href="{{ assetVersion('assets/vendor/intl-tel-input/17.0.21/build/css/intlTelInput.min.css') }}">
    <link href="{{ assetVersion('assets/vendor/select2/4.1.0-rc.0/dist/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        .vehicle-skeleton-card { padding: 16px; border: 1px solid #e8e8e8; border-radius: 12px; background: #fff; }
        .vehicle-skeleton-block { background: linear-gradient(90deg, #eee 25%, #f7f7f7 50%, #eee 75%); background-size: 200% 100%; animation: vehicle-skeleton-shimmer 1.4s ease-in-out infinite; border-radius: 6px; }
        .vehicle-skeleton-image { height: 190px; margin-bottom: 18px; }
        .vehicle-skeleton-line { height: 14px; width: 62%; margin: 12px 0; }
        .vehicle-skeleton-line--title { height: 20px; width: 78%; }
        .vehicle-skeleton-price { height: 26px; width: 42%; margin-top: 20px; }
        .vehicle-skeleton-button { height: 42px; margin-top: 16px; }
        @keyframes vehicle-skeleton-shimmer { to { background-position: -200% 0; } }
        @media (prefers-reduced-motion: reduce) { .vehicle-skeleton-block { animation: none; } }
        #requestQuotationModal .iti {
            width: 100%;
        }

        /* ==================== THEME COLORS (From app.blade.php) ==================== */
        :root {
            --primary-color: #BF2629;
            --black-color: #717171;
            --white-color: #ffffff;
            --border-color: #e0e0e0;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.08);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.12);
            --shadow-lg: 0 8px 24px rgba(0, 0, 0, 0.15);
        }

        /* ==================== RESULTS HEADER ==================== */
        .results-title {
            font-size: 24px;
            font-weight: 700;
            color: #333;
            margin-bottom: 8px;
        }

        /* ==================== SEARCH SUMMARY CARD ==================== */
        .search-summary-card {
            background: linear-gradient(135deg, var(--primary-color) 0%, #A31E23 100%);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: var(--shadow-md);
            color: white;
        }

        .search-booking-section {
            position: relative;
        }

        .mobile-summary-modify-btn {
            border: 0;
            border-radius: 999px;
            padding: 10px 16px;
            font-weight: 600;
            color: var(--primary-color);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.12);
            white-space: nowrap;
        }

        .mobile-summary-modify-btn i {
            margin-right: 6px;
        }

        .search-booking-panel {
            transition: max-height 0.3s ease, opacity 0.25s ease, margin-top 0.25s ease;
        }

        @media (max-width: 991px) {
            .search-booking-section:not(.is-open) .search-booking-panel {
                max-height: 0;
                opacity: 0;
                overflow: hidden;
                margin-top: 0;
                pointer-events: none;
            }

            .search-booking-section.is-open .search-booking-panel {
                max-height: 5000px;
                opacity: 1;
                overflow: visible;
                pointer-events: auto;
            }
        }

        .search-summary-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .duration-display {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 24px;
            font-weight: 700;
        }

        .duration-display i {
            font-size: 28px;
            color: rgba(255, 255, 255, 0.9);
        }

        .duration-text {
            color: white;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .search-details {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 8px;
        }

        .date-range {
            font-size: 16px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.95);
        }

        .location-info {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .location-info i {
            font-size: 14px;
        }

        .distance-info {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.95);
            display: flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.2);
            padding: 0 10px;
            border-radius: 20px;
            font-weight: 600;
        }

        .distance-info i {
            font-size: 14px;
        }

        .package-info {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.95);
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            background: rgba(255, 255, 255, 0.2);
            padding: 8px 12px;
            border-radius: 20px;
            font-weight: 600;
        }

        .package-info i {
            font-size: 14px;
        }

        @media (max-width: 768px) {
            .search-booking-section:not(.is-open) .search-booking-panel {
                max-height: 0;
                opacity: 0;
                overflow: hidden;
                margin-top: 0;
                pointer-events: none;
            }

            .search-booking-section.is-open .search-booking-panel {
                max-height: 5000px;
                opacity: 1;
                overflow: visible;
                pointer-events: auto;
            }

            .search-summary-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .search-details {
                align-items: flex-start;
                width: 100%;
            }

            .duration-display {
                font-size: 20px;
            }

            .duration-display i {
                font-size: 24px;
            }
        }

        /* ==================== VEHICLE CARD ==================== */
        .vehicle-card {
            background: var(--white-color);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
        }

        .vehicle-card:hover {
            box-shadow: var(--shadow-lg);
            transform: translateY(-4px);
        }

        /* Vehicle Image */
        .vehicle-image-container {
            position: relative;
            height: 200px;
            overflow: hidden;
            background: #f5f5f5;
        }

        .vehicle-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .vehicle-card:hover .vehicle-img {
            transform: scale(1.05);
        }

        /* Badges */
        .availability-badge {
            position: absolute;
            top: 12px;
            right: 12px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 5px;
            backdrop-filter: blur(10px);
        }

        .availability-badge.available {
            background: rgba(40, 167, 69, 0.95);
            color: white;
        }

        .availability-badge.unavailable {
            background: rgba(220, 53, 69, 0.95);
            color: white;
        }

        .category-badge {
            position: absolute;
            top: 12px;
            left: 12px;
            padding: 0 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            background: rgba(191, 38, 41, 0.95);
            color: white;
            backdrop-filter: blur(10px);
        }

        /* Vehicle Content */
        .vehicle-card-content {
            padding: 10px 15px;
            display: flex;
            flex-direction: column;
            flex-grow: 1;
        }

        /* Search cards should size optional sections to their content. The shared
           card's fixed grid tracks leave large blank rows when those sections are empty. */
        .search-page-layout .vehicle-results-grid .vehicle-card-content {
            display: flex !important;
            gap: 0;
        }

        .search-page-layout .vehicle-results-grid .vehicle-name {
            min-height: 0;
            margin-bottom: 8px;
        }

        .search-page-layout .vehicle-results-grid .vehicle-actions {
            margin-top: auto !important;
            align-self: stretch;
            width: 100%;
        }

        .vehicle-name {
            font-size: 18px;
            font-weight: 700;
            color: #333;
            margin-bottom: 15px;
            line-height: 1;
            min-height: auto;
        }

        .spec-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--black-color);
        }

        .spec-item i {
            color: var(--primary-color);
            font-size: 12px;
            flex-shrink: 0;
        }

        /* Inclusions */
        .vehicle-inclusions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 16px;
        }

        .inclusion-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            background: #f0f9ff;
            color: #0369a1;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }

        /* Pricing */
        .vehicle-pricing {
            margin-top: auto;
            padding-top: 16px;
            border-top: 2px solid #f0f0f0;
        }

        .price-display {
            text-align: center;
        }

        .price-label {
            display: block;
            font-size: 12px;
            color: var(--black-color);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .price-amount {
            font-size: 28px;
            font-weight: 800;
            color: var(--primary-color);
            margin: 8px 0;
            line-height: 1;
        }

        /* Action Buttons */
        .vehicle-actions .btn {
            font-weight: 600;
            min-height: 40px;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 14px;
            line-height: 1.25;
            transition: all 0.3s ease;
        }

        .vehicle-actions .btn-primary {
            background: var(--primary-color);
            border-color: var(--primary-color);
        }

        .vehicle-actions .btn-primary:hover {
            background: #a01f22;
            border-color: #a01f22;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(191, 38, 41, 0.3);
        }

        .vehicle-actions .btn-outline-primary {
            color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .vehicle-actions .btn-outline-primary:hover {
            background: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }

        /* ==================== NO RESULTS ==================== */
        .no-results-card {
            background: white;
            border-radius: 16px;
            padding: 60px 40px;
            text-align: center;
            box-shadow: var(--shadow-sm);
        }

        .no-results-card h3 {
            color: #333;
            font-weight: 700;
        }

        /* Cart float styles are now in the cart-summary-float component (Requirement 3.3) */

        /* ==================== CURRENCY FORMATTING ==================== */
        .currency-symbol,
        .currency-code {
            font-size: 0.8em;
            font-weight: normal;
            opacity: 0.8;
            margin-right: 0.25rem;
        }

        /* ==================== RESPONSIVE ==================== */
        @media (max-width: 991px) {
            .vehicle-name {
                min-height: auto;
                font-size: 16px;
            }

            .price-amount {
                font-size: 24px;
            }
        }

        @media (max-width: 767px) {
            .vehicle-image-container {
                height: 180px;
            }
        }


        /* ==================== SERVICE-AWARE FEATURES ==================== */
        /* Recommended Vehicle Badge */
        .recommended-badge {
            position: absolute;
            top: 12px;
            left: 50%;
            transform: translateX(-50%);
            padding: 8px 16px;
            border-radius: 25px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            background: linear-gradient(135deg, #ffd700, #ffed4e);
            color: #333;
            border: 2px solid #ffd700;
            box-shadow: 0 4px 12px rgba(255, 215, 0, 0.3);
            animation: pulse 2s infinite;
            z-index: 5;
        }

        @keyframes pulse {
            0% {
                transform: translateX(-50%) scale(1);
            }

            50% {
                transform: translateX(-50%) scale(1.05);
            }

            100% {
                transform: translateX(-50%) scale(1);
            }
        }

        /* Recommended Vehicle Card Styling */
        .recommended-vehicle {
            border: 3px solid #ffd700;
            box-shadow: 0 8px 25px rgba(255, 215, 0, 0.2);
            position: relative;
        }

        .recommended-vehicle::before {
            content: '';
            position: absolute;
            top: -3px;
            left: -3px;
            right: -3px;
            bottom: -3px;
            background: linear-gradient(45deg, #ffd700, #ffed4e, #ffd700);
            border-radius: 19px;
            z-index: -1;
            animation: glow 3s ease-in-out infinite alternate;
        }

        @keyframes glow {
            from {
                opacity: 0.5;
            }

            to {
                opacity: 0.8;
            }
        }

        /* Enhanced Pricing Display */
        .savings-info {
            padding: 4px 8px;
            background: rgba(40, 167, 69, 0.1);
            border-radius: 8px;
            display: inline-block;
        }

        .savings-info small {
            font-weight: 600;
            letter-spacing: 0.3px;
        }

        /* Service-specific color coding */
        .vehicle-card[data-service="airport_transfers"] .category-badge {
            background: linear-gradient(135deg, #007bff, #0056b3);
        }

        .vehicle-card[data-service="point_to_point"] .category-badge {
            background: linear-gradient(135deg, #28a745, #1e7e34);
        }

        .vehicle-card[data-service="ride_now"] .category-badge {
            background: linear-gradient(135deg, #ffc107, #e0a800);
        }

        .vehicle-card[data-service="day_rental"] .category-badge {
            background: linear-gradient(135deg, #17a2b8, #138496);
        }

        .vehicle-card[data-service="custom_tour"] .category-badge {
            background: linear-gradient(135deg, #6f42c1, #5a32a3);
        }

        .vehicle-card[data-service="corporate_transport"] .category-badge {
            background: linear-gradient(135deg, #343a40, #212529);
        }

        /* Enhanced Hover Effects for Service-Aware Cards */
        .recommended-vehicle:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 35px rgba(255, 215, 0, 0.3);
        }

        /* Better mobile experience for service features */
        @media (max-width: 767px) {

            .recommended-badge {
                font-size: 10px;
                padding: 6px 12px;
            }

            .search-summary-footer .vehicle-groups-info {
                flex-direction: column !important;
                gap: 10px;
            }

            .vehicle-search-box .input-group {
                max-width: 100% !important;
            }
        }

        /* ==================== VEHICLE GROUPS SEARCH STYLES ==================== */
        .search-summary-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.2);
        }

        .vehicle-groups-label {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.7);
        }

        .vehicle-groups-count {
            font-size: 18px;
            font-weight: 600;
            color: #ffffff;
        }

        /* Sort Dropdown Styling */
        .sort-dropdown .form-select {
            background-color: rgba(255, 255, 255, 0.95);
            border: none;
            border-radius: 8px;
            color: #333;
            font-weight: 500;
            padding: 8px 32px 8px 12px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .sort-dropdown .form-select:hover {
            background-color: #ffffff;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .sort-dropdown .form-select:focus {
            background-color: #ffffff;
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.3);
            outline: none;
        }

        .vehicle-search-box .input-group-text {
            background: rgba(255, 255, 255, 0.9);
            border: none;
        }

        .vehicle-search-box .form-control {
            background: rgba(255, 255, 255, 0.95);
            border: none;
            color: #333;
        }

        .vehicle-search-box .form-control::placeholder {
            color: #999;
        }

        .vehicle-search-box .form-control:focus {
            background: #ffffff;
            box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.3);
        }

        .no-search-results {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            margin-top: 20px;
        }

        @media (max-width: 767px) {
            .search-page-layout .vehicle-results-grid {
                --bs-gutter-x: 10px;
                --bs-gutter-y: 12px;
            }

            .search-page-layout .vehicle-results-grid .vehicle-image-container {
                height: clamp(118px, 34vw, 154px) !important;
            }

            .search-page-layout .vehicle-results-grid .vehicle-card-content {
                gap: 5px !important;
                padding: 9px 10px 10px !important;
            }

            .search-page-layout .vehicle-results-grid .vehicle-name {
                margin: 0 !important;
                font-size: clamp(14px, 3.8vw, 17px) !important;
                line-height: 1.2 !important;
                overflow-wrap: anywhere;
            }

            .search-page-layout .vehicle-results-grid .spec-item {
                gap: 5px !important;
                font-size: 10px !important;
                line-height: 1.35 !important;
            }

            .search-page-layout .vehicle-results-grid .price-amount {
                font-size: clamp(20px, 5.2vw, 24px) !important;
                line-height: 1.1 !important;
            }

            .search-page-layout .vehicle-results-grid .vehicle-actions .btn {
                min-height: 35px !important;
                padding: 7px 8px !important;
                font-size: 12px !important;
                line-height: 1.2 !important;
            }
        }

        @media (max-width: 380px) {
            .search-page-layout .vehicle-results-grid .vehicle-image-container {
                height: 116px !important;
            }

            .search-page-layout .vehicle-results-grid .vehicle-card-content {
                padding: 8px !important;
            }

            .search-page-layout .vehicle-results-grid .vehicle-actions .btn {
                padding-right: 5px !important;
                padding-left: 5px !important;
                font-size: 11px !important;
            }
        }

        /* Sort dropdown mobile responsive */
        @media (max-width: 576px) {
            .vehicle-search-box {
                width: 100%;
                justify-content: center;
            }

            .sort-dropdown {
                width: 100%;
            }

            .sort-dropdown .form-select {
                width: 100%;
            }
        }
    </style>
@endpush

@push('scripts')
<script src="{{ assetVersion('assets/vendor/intl-tel-input/17.0.21/build/js/intlTelInput.min.js') }}"></script>
<script src="{{ assetVersion('assets/vendor/select2/4.1.0-rc.0/dist/js/select2.min.js') }}"></script>
    <script>
        document.addEventListener('submit', function(event) {
            if (!event.target.matches('.filter-input')) return;
            const skeleton = document.getElementById('vehicleSearchSkeleton');
            if (!skeleton) return;
            skeleton.classList.remove('d-none');
            document.querySelector('.vehicle-results-grid')?.classList.add('d-none');
            document.querySelector('.no-results-card')?.classList.add('d-none');
        }, true);

        // Search-specific JavaScript (Requirements: 3.4, 3.5)
        // Cart management functions are now in cart-summary-float and vehicle-card-scripts components

        // Expose search data globally for vehicle-card-scripts component to use
        window.bookingSearchData = {
            search_context_id: '{{ $search->result_search_context_id ?? '' }}',
            from_date: '{{ $search->from_date ?? '' }}',
            to_date: '{{ $search->to_date ?? '' }}',
            from_time: '{{ $search->from_time ?? '' }}',
            to_time: '{{ $search->to_time ?? '' }}',
            service_type: '{{ $search->service_type ?? '' }}',
            @php
                $pickupLocationStr = '';
                $dropoffLocationStr = '';
                if (isset($search->pickup_location)) {
                    if (is_array($search->pickup_location)) {
                        $pickupLocationStr = $search->pickup_location['address'] ?? '';
                    } elseif (is_object($search->pickup_location)) {
                        $pickupLocationStr = $search->pickup_location->address ?? '';
                    } else {
                        $pickupLocationStr = $search->pickup_location;
                    }
                }
                if (isset($search->dropoff_location)) {
                    if (is_array($search->dropoff_location)) {
                        $dropoffLocationStr = $search->dropoff_location['address'] ?? '';
                    } elseif (is_object($search->dropoff_location)) {
                        $dropoffLocationStr = $search->dropoff_location->address ?? '';
                    } else {
                        $dropoffLocationStr = $search->dropoff_location;
                    }
                }
            @endphp
            pickup_location: '{{ $pickupLocationStr }}',
            pickup_lat: {{ $search->pickup_latitude ?? 'null' }},
            pickup_lng: {{ $search->pickup_longitude ?? 'null' }},
            dropoff_location: '{{ $dropoffLocationStr }}',
            dropoff_lat: {{ $search->dropoff_latitude ?? 'null' }},
            dropoff_lng: {{ $search->dropoff_longitude ?? 'null' }},
            service_package_id: '{{ $search->service_package_id ?? ($search->package_id ?? '') }}',
            package_id: '{{ $search->service_package_id ?? ($search->package_id ?? '') }}',
            is_return_trip: {{ $search->is_return_trip ?? false ? 'true' : 'false' }},
            return_trip_date: '{{ $search->return_date ?? '' }}',
            return_trip_time: '{{ $search->return_time ?? '' }}'
        };

        $(document).ready(function() {
            const $searchBookingSection = $('#searchBookingSection');
            const $toggleSearchFormBtn = $('#toggleSearchFormBtn');
            function syncMobileSearchFormState(forceOpen) {
                if (!$searchBookingSection.length || !$toggleSearchFormBtn.length) {
                    return;
                }

                if (window.innerWidth >= 992) {
                    $searchBookingSection.addClass('is-open');
                    $toggleSearchFormBtn.attr('aria-expanded', 'true');
                    return;
                }

                if (typeof forceOpen === 'boolean') {
                    $searchBookingSection.toggleClass('is-open', forceOpen);
                }

                const isOpen = $searchBookingSection.hasClass('is-open');
                $toggleSearchFormBtn.attr('aria-expanded', isOpen ? 'true' : 'false');
                $toggleSearchFormBtn.find('span').text(isOpen ? 'Hide Search' : 'Modify Search');
            }

            // Keep results in view on first load; the summary button opens the form when needed.
            syncMobileSearchFormState(false);

            $toggleSearchFormBtn.on('click', function() {
                const willOpen = !$searchBookingSection.hasClass('is-open');
                $searchBookingSection.toggleClass('is-open', willOpen);
                syncMobileSearchFormState();

                if (willOpen) {
                    setTimeout(function() {
                        const bookingFormOffset = $('#searchBookingFormPanel').offset();
                        const bookingFormTop = bookingFormOffset ? bookingFormOffset.top : null;
                        if (typeof bookingFormTop === 'number') {
                            window.scrollTo({
                                top: Math.max(bookingFormTop - 12, 0),
                                behavior: 'smooth'
                            });
                        }
                    }, 50);
                }
            });

            $(window).on('resize', function() { syncMobileSearchFormState(); });

            // Sort functionality
            // Sorting changes the server query and restarts pagination at page 1.
            $(document).on('change', '#sortResults', function() {
                const url = new URL(window.location.href);
                url.searchParams.set('sort_by', $(this).val());
                window.location.assign(url.toString());
            });

            // Booking form date change - update prices
            $(document).on('change', 'input[name="from_date"], input[name="to_date"]', function() {
                updateAllPrices();
            });
        });

        function updateAllPrices() {
            // This function will be called when booking dates change
            // Re-calculate prices for all vehicles based on new dates
            console.log('Updating prices for new dates...');

            // You can make AJAX call here to recalculate prices
            // For now, we'll keep the base prices
        }

        // Vehicle Groups Search Functionality. AJAX searches replace this
        // section without reloading the page, so expose an initializer for the
        // replacement section as well as the initial server-rendered page.
        window.initializeVehicleSearchResults = function(root = document) {
            const $root = $(root);
            const $searchInput = $root.find('#vehicleGroupSearch');
            const $clearButton = $root.find('#clearSearch');
            // Always target the column wrappers so the grid classes (e.g., col-lg-3) are preserved
            const $vehicleCards = $root.find('.vehicle-results-grid').find('.vehicle-card-wrapper');
            const loadMoreStatus = $root.find('#vehicleLoadMoreStatus').get(0);
            let loadedVehicleCards = $vehicleCards;
            const applyVehicleFilter = () => $searchInput.trigger('input');

            window.vehicleLoadMoreObserver?.disconnect();
            window.vehicleLoadMoreAbortController?.abort();
            window.vehicleLoadMoreAbortController = null;
            if (loadMoreStatus) {
                let loading = false;
                let observer = null;
                const preloadDistance = 450;
                const spinner = loadMoreStatus.querySelector('.vehicle-load-more-spinner');
                const message = loadMoreStatus.querySelector('.vehicle-load-more-message');
                const grid = $root.find('.vehicle-results-grid').get(0);
                const loadNextPage = async () => {
                    if (loading) return;
                    const nextPage = Number(loadMoreStatus.dataset.nextPage);
                    const lastPage = Number(loadMoreStatus.dataset.lastPage);
                    if (nextPage > lastPage) {
                        window.vehicleLoadMoreObserver?.disconnect();
                        message.textContent = 'You’ve reached the end of the vehicles';
                        return;
                    }

                    loading = true;
                    spinner.classList.remove('d-none');
                    message.textContent = 'Loading more vehicles…';
                    const total = Number(loadMoreStatus.dataset.total);
                    const perPage = Number(loadMoreStatus.dataset.perPage) || 8;
                    const skeletonCount = Number.isFinite(total) && total > 0
                        ? Math.max(0, Math.min(perPage, total - ((nextPage - 1) * perPage)))
                        : perPage;
                    const cardColumnClasses = grid.querySelector('.vehicle-card-wrapper')?.className
                        .replace(/\bvehicle-card-wrapper\b/g, '').trim() || 'col-lg-3 col-md-4 col-sm-6 col-6';
                    const skeletons = Array.from({ length: skeletonCount }, () => {
                        const column = document.createElement('div');
                        column.className = `${cardColumnClasses} vehicle-card-wrapper vehicle-load-more-skeleton`;
                        column.setAttribute('aria-hidden', 'true');
                        column.innerHTML = '<div class="vehicle-skeleton-card"><div class="vehicle-skeleton-block vehicle-skeleton-image"></div><div class="vehicle-skeleton-block vehicle-skeleton-line vehicle-skeleton-line--title"></div><div class="vehicle-skeleton-block vehicle-skeleton-line"></div><div class="vehicle-skeleton-block vehicle-skeleton-price"></div><div class="vehicle-skeleton-block vehicle-skeleton-button"></div></div>';
                        grid.appendChild(column);
                        return column;
                    });
                    const requestController = new AbortController();
                    window.vehicleLoadMoreAbortController = requestController;
                    let shouldPrefetchNextPage = false;
                    try {
                        const sortBy = document.getElementById('sortResults')?.value || 'price_low';
                        const pageUrl = new URL(loadMoreStatus.dataset.url, window.location.origin);
                        pageUrl.searchParams.set('page', String(nextPage));
                        pageUrl.searchParams.set('sort_by', sortBy);
                        if (loadMoreStatus.dataset.searchContextId) {
                            pageUrl.searchParams.set('search_context_id', loadMoreStatus.dataset.searchContextId);
                        }
                        const response = await fetch(pageUrl.toString(), {
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            signal: requestController.signal
                        });
                        const payload = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            throw new Error(payload.message || 'Unable to load more vehicles');
                        }
                        const vehicles = Array.isArray(payload.data) ? payload.data : [];
                        if (!vehicles.length) {
                            window.vehicleLoadMoreObserver?.disconnect();
                            message.textContent = 'No more vehicles';
                            return;
                        }

                        vehicles.forEach(vehicle => {
                            const template = document.createElement('template');
                            template.innerHTML = vehicle.html.trim();
                            const card = template.content.firstElementChild;
                            if (!card) return;
                            grid.appendChild(card);
                            loadedVehicleCards = loadedVehicleCards.add(card);
                        });
                        applyVehicleFilter();
                        loadMoreStatus.dataset.nextPage = String(nextPage + 1);
                        loadMoreStatus.dataset.lastPage = String(payload.pagination?.last_page || lastPage);
                        loadMoreStatus.dataset.total = String(payload.pagination?.total ?? loadMoreStatus.dataset.total);
                        loadMoreStatus.dataset.perPage = String(payload.pagination?.per_page ?? perPage);
                        shouldPrefetchNextPage = nextPage < Number(loadMoreStatus.dataset.lastPage);
                        const loadedCount = grid.querySelectorAll('.vehicle-card-wrapper:not(.vehicle-load-more-skeleton)').length;
                        message.textContent = nextPage >= Number(loadMoreStatus.dataset.lastPage)
                            ? `Showing ${loadedCount} of ${loadMoreStatus.dataset.total} vehicles.`
                            : `Showing ${loadedCount} of ${loadMoreStatus.dataset.total} vehicles. Scroll to load more.`;
                        if (nextPage >= Number(loadMoreStatus.dataset.lastPage)) {
                            window.vehicleLoadMoreObserver?.disconnect();
                        }
                    } catch (error) {
                        if (error.name !== 'AbortError') {
                            message.textContent = error.message || 'Could not load vehicles. Scroll to try again.';
                        }
                    } finally {
                        skeletons.forEach(skeleton => skeleton.remove());
                        spinner.classList.add('d-none');
                        loading = false;
                        if (window.vehicleLoadMoreAbortController === requestController) {
                            window.vehicleLoadMoreAbortController = null;
                        }
                        if (shouldPrefetchNextPage) {
                            requestAnimationFrame(() => {
                                if (loadMoreStatus.isConnected &&
                                    loadMoreStatus.getBoundingClientRect().top <= window.innerHeight + preloadDistance) {
                                    loadNextPage();
                                }
                            });
                        }
                    }
                };
                if ('IntersectionObserver' in window) {
                    observer = new IntersectionObserver(entries => {
                        if (entries.some(entry => entry.isIntersecting)) loadNextPage();
                    }, { rootMargin: `${preloadDistance}px 0px` });
                    window.vehicleLoadMoreObserver = observer;
                    observer.observe(loadMoreStatus);
                } else {
                    loadMoreStatus.querySelector('.vehicle-load-more-message').innerHTML =
                        '<button type="button" class="btn btn-outline-primary">Load more vehicles</button>';
                    loadMoreStatus.addEventListener('click', loadNextPage);
                }
            }

            // Search functionality
            $searchInput.on('input', function() {
                const searchTerm = $(this).val().toLowerCase().trim();
                let visibleCount = 0;

                if (searchTerm === '') {
                    // Show all vehicles - remove Bootstrap d-none instead of jQuery show()
                    loadedVehicleCards.removeClass('d-none');
                    visibleCount = loadedVehicleCards.length;
                    $clearButton.hide();
                } else {
                    // Filter vehicles - toggle d-none on the column wrappers to keep grid classes intact
                    loadedVehicleCards.each(function() {
                        const vehicleName = $(this).data('name') ? $(this).data('name')
                            .toLowerCase() : '';
                        const vehicleCard = $(this).find('.vehicle-card');
                        const cardText = vehicleCard.text().toLowerCase();

                        if (vehicleName.includes(searchTerm) || cardText.includes(searchTerm)) {
                            $(this).removeClass('d-none');
                            visibleCount++;
                        } else {
                            $(this).addClass('d-none');
                        }
                    });
                    $clearButton.show();
                }

                // Show no results message if needed
                if (visibleCount === 0 && searchTerm !== '') {
                    if ($root.find('.no-search-results').length === 0) {
                        $root.find('.vehicle-results-grid').after(`
                                    <div class="no-search-results text-center py-5">
                                        <i class="bi bi-search text-muted" style="font-size: 3rem;"></i>
                                        <h5 class="mt-3 text-muted">No vehicles found</h5>
                                        <p class="text-muted">Try adjusting your search term or clear the search to see all vehicles.</p>
                                    </div>
                                `);
                    }
                } else {
                    $root.find('.no-search-results').remove();
                }
            });

            // Clear search
            $clearButton.on('click', function() {
                $searchInput.val('').trigger('input');
                $searchInput.focus();
            });

            // Clear search on escape key
            $searchInput.on('keydown', function(e) {
                if (e.key === 'Escape') {
                    $(this).val('').trigger('input');
                }
            });
        };

        document.addEventListener('booking:search-results-replaced', function(event) {
            window.initializeVehicleSearchResults(event.detail?.root || document);
        });
        window.initializeVehicleSearchResults(document);

        // New Search functionality
        $('#newSearchBtn').on('click', function() {
            // Create a new search modal/form
            showNewSearchModal();
        });

        function showNewSearchModal() {
            // Create a modal with search form
            const modal = $(`
                        <div class="modal fade" id="newSearchModal" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">
                                            <i class="bi bi-search"></i> Start New Search
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <form id="newSearchForm" action="{{ route('search') }}" method="GET">
                                            <div class="row g-3">
                                                <!-- Service Type -->
                                                <div class="col-md-12">
                                                    <label class="form-label" for="new-search-service-type">Service Type</label>
                                                    <select id="new-search-service-type" name="service_type" class="form-select" required>
                                                        <option value="point_to_point">Point to Point</option>
                                                        <option value="ride_now">Ride Now</option>
                                                        <option value="day_rental">Day Rental</option>
                                                        <option value="airport_transfers">Airport Transfer</option>
                                                        <option value="wedding_hire">Wedding Hire</option>
                                                        <option value="corporate">Corporate</option>
                                                    </select>
                                                </div>

                                                <!-- Pickup Location -->
                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-pickup-location">Pickup Location</label>
                                                    <input id="new-search-pickup-location" type="text" name="pickup_location" class="form-control" required autocomplete="street-address">
                                                </div>

                                                <!-- Dropoff Location -->
                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-dropoff-location">Dropoff Location</label>
                                                    <input id="new-search-dropoff-location" type="text" name="dropoff_location" class="form-control">
                                                </div>

                                                <!-- Pickup Date -->
                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-pickup-date">Pickup Date</label>
                                                    <input id="new-search-pickup-date" type="date" name="pickup_date" class="form-control"
                                                           min="{{ date('Y-m-d') }}" value="{{ date('Y-m-d') }}" required>
                                                </div>

                                                <!-- Return Date -->
                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-return-date">Return Date</label>
                                                    <input id="new-search-return-date" type="date" name="return_date" class="form-control"
                                                           min="{{ date('Y-m-d') }}" value="{{ date('Y-m-d', strtotime('+1 day')) }}">
                                                </div>

                                                <!-- Times -->
                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-pickup-time">Pickup Time</label>
                                                    <input id="new-search-pickup-time" type="time" name="pickup_time" class="form-control" value="10:00">
                                                </div>

                                                <div class="col-md-6">
                                                    <label class="form-label" for="new-search-return-time">Return Time</label>
                                                    <input id="new-search-return-time" type="time" name="return_time" class="form-control" value="18:00">
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" form="newSearchForm" class="btn btn-primary" id="submitNewSearch">
                                            <i class="bi bi-search"></i> Search Vehicles
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `);

            $('body').append(modal);
            $('#newSearchModal').modal('show');

            // Handle form submission after browser validation.
            $('#newSearchForm').on('submit', function(event) {
                event.preventDefault();
                const formData = new FormData(this);
                const searchParams = new URLSearchParams();

                for (const [key, value] of formData.entries()) {
                    if (value) {
                        searchParams.append(key, value);
                    }
                }

                // Redirect to search with new parameters
                window.location.href = '{{ route('search') }}?' + searchParams.toString();
            });

            // Clean up modal when hidden
            $('#newSearchModal').on('hidden.bs.modal', function() {
                $(this).remove();
            });
        }

        // Request Quotation Modal Handler
        $(document).on('click', '.request-quotation-btn', function() {
            const groupId = $(this).data('group-id');
            const groupName = $(this).data('group-name');
            const searchId = $(this).data('search-id');

            // Populate modal fields
            $('#quotation_vehicle_group_id').val(groupId);
            $('#quotation_search_id').val(searchId || '{{ $search->id ?? '' }}');
            $('#quotation_search_context_id').val(window.bookingSearchData.search_context_id || '');
            $('#quotation_vehicle_name').text(groupName);
            $('#quotation_service_type').val(window.bookingSearchData.service_type || 'day_rental');
            $('#quotation_pickup_location').val(window.bookingSearchData.pickup_location || '');
            $('#quotation_dropoff_location').val(window.bookingSearchData.dropoff_location || '');
            $('#quotation_travel_date').val(window.bookingSearchData.from_date || '');
            $('#quotation_travel_time').val(window.bookingSearchData.from_time || '');
            $('#quotation_return_date').val(window.bookingSearchData.to_date || window.bookingSearchData.return_trip_date || '');
            $('#quotation_return_time').val(window.bookingSearchData.to_time || window.bookingSearchData.return_trip_time || '');
        });

        const quotationPhoneInput = document.querySelector('#quotationRequestForm .quotation-phone-input');
        const quotationPhoneCountrySelect = document.querySelector('#quotationRequestForm .quotation-phone-country-select');
        let quotationPhoneIti = null;

        if (quotationPhoneCountrySelect && $.fn.select2) {
            $(quotationPhoneCountrySelect).next('.nice-select').remove();
            $(quotationPhoneCountrySelect).select2({
                placeholder: 'Select Country',
                allowClear: true,
                width: '100%',
                dropdownParent: $('#requestQuotationModal')
            });
        }

        if (quotationPhoneInput && typeof window.intlTelInput === 'function') {
            quotationPhoneIti = window.intlTelInput(quotationPhoneInput, {
                initialCountry: quotationPhoneCountrySelect?.value || window.SITE_PHONE_INITIAL_COUNTRY,
                preferredCountries: window.SITE_PHONE_INITIAL_COUNTRY ? [window.SITE_PHONE_INITIAL_COUNTRY] : [],
                separateDialCode: true,
                formatAsYouType: true,
                utilsScript: @json(assetVersion('assets/vendor/intl-tel-input/17.0.21/build/js/utils.js'))
            });

            quotationPhoneInput.addEventListener('countrychange', function() {
                const countryData = quotationPhoneIti.getSelectedCountryData();
                $('#quotationRequestForm .quotation-phone-country-code').val(countryData.dialCode || '');
                if (quotationPhoneCountrySelect && countryData.iso2) {
                    quotationPhoneCountrySelect.value = countryData.iso2;
                }
            });

            if (quotationPhoneCountrySelect) {
                $(quotationPhoneCountrySelect).on('change', function() {
                    quotationPhoneIti.setCountry(this.value);
                });
            }
        }

        // The reusable vehicle-card script owns quotation submission. This page
        // contributes only the phone normalization needed before serialization.
        window.prepareQuotationRequestForm = function(form) {
            const $form = $(form);
            if (quotationPhoneIti) {
                const countryData = quotationPhoneIti.getSelectedCountryData();
                $form.find('.quotation-phone-country-code').val(countryData.dialCode || '');
                $form.find('.quotation-phone-international').val(quotationPhoneIti.getNumber() || '');
            }
        };
    </script>
@endpush
