@extends('layouts.app')

@section('title', 'Our Vehicle Fleet - ' . ($settings['site_name'] ?? $settings['brand_name'] ?? 'Company'))
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', [
        'pageTitle' => 'Our Vehicle Fleet',
        'metaDescription' => 'Explore our curated vehicle fleet across categories, passenger capacities, and specifications.',
        'canonicalUrl' => route('fleet'),
    ])
@endpush

@php
    $isTheme4 = function_exists('is_theme') && is_theme('theme-04');
    $isTheme3 = function_exists('is_theme') && is_theme('theme-03');
    $maxSeats = $vehicleGroups->max('passengers_count') ?: 0;
@endphp

@push('styles')
<style>
    /* =====================================================================
       Shared Fleet Controls & Interactive States
       ===================================================================== */
    .fleet-card.is-hidden,
    .t4-showroom-card.is-hidden,
    .t4-spotlight.is-hidden {
        display: none !important;
    }

    .fleet-filter-empty {
        display: none;
        text-align: center;
        padding: 56px 24px;
        border-radius: 16px;
        background: #ffffff;
        border: 1px dashed #d1d5db;
        margin-top: 24px;
    }

    .fleet-filter-empty.is-visible {
        display: block;
    }

    /* =====================================================================
       Themes 01, 02 & 03: Modern Editorial Fleet Catalogue
       ===================================================================== */
    .fleet-modern {
        --fl-accent: var(--primary-color1, var(--primary-color, #BF2629));
        --fl-surface: #ffffff;
        --fl-bg: #f6f7f9;
        --fl-ink: #111827;
        --fl-muted: #5b6472;
        --fl-line: #e5e7eb;
        --fl-radius: 18px;
        padding: 56px 0 88px;
        background: var(--fl-bg);
    }

    .fleet-toolbar {
        background: var(--fl-surface);
        border: 1px solid var(--fl-line);
        border-radius: var(--fl-radius);
        padding: 20px 22px;
        margin-bottom: 32px;
        box-shadow: 0 8px 24px rgba(17, 24, 39, 0.04);
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .fleet-toolbar__top {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
    }

    .fleet-search-box {
        position: relative;
        flex: 1 1 280px;
        max-width: 420px;
    }

    .fleet-search-box i {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--fl-muted);
        pointer-events: none;
    }

    .fleet-search-input {
        width: 100%;
        height: 44px;
        padding: 0 14px 0 40px;
        border: 1px solid var(--fl-line);
        border-radius: 10px;
        background: #f9fafb;
        color: var(--fl-ink);
        font-size: 0.94rem;
        transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
    }

    .fleet-search-input:focus {
        outline: none;
        background: #ffffff;
        border-color: var(--fl-accent);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--fl-accent) 14%, transparent);
    }

    .fleet-capacity-pills,
    .fleet-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    .fleet-filter-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: 1px solid var(--fl-line);
        background: var(--fl-surface);
        color: var(--fl-ink);
        border-radius: 999px;
        padding: 8px 16px;
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.18s ease;
    }

    .fleet-filter-btn:hover {
        border-color: var(--fl-accent);
        color: var(--fl-accent);
    }

    .fleet-filter-btn.is-active {
        background: var(--fl-accent);
        border-color: var(--fl-accent);
        color: #ffffff;
    }

    .fleet-count-meta {
        font-size: 0.88rem;
        color: var(--fl-muted);
        font-weight: 500;
    }

    .fleet-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(310px, 1fr));
        gap: 24px;
    }

    .fleet-card {
        position: relative;
        background: var(--fl-surface);
        border: 1px solid var(--fl-line);
        border-radius: var(--fl-radius);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
    }

    .fleet-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 18px 36px rgba(17, 24, 39, 0.08);
        border-color: color-mix(in srgb, var(--fl-accent) 35%, var(--fl-line));
    }

    .fleet-card__media {
        position: relative;
        aspect-ratio: 16 / 10;
        background: #eef1f5;
        overflow: hidden;
    }

    .fleet-card__media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
        transition: transform 0.4s ease;
    }

    .fleet-card:hover .fleet-card__media img {
        transform: scale(1.04);
    }

    .fleet-card__badges {
        position: absolute;
        top: 12px;
        left: 12px;
        right: 12px;
        display: flex;
        justify-content: space-between;
        gap: 8px;
        pointer-events: none;
    }

    .fleet-card__badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 5px 11px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 600;
        background: rgba(17, 24, 39, 0.76);
        color: #ffffff;
        backdrop-filter: blur(6px);
    }

    .fleet-card__badge--featured {
        background: var(--fl-accent);
    }

    .fleet-card__body {
        padding: 22px;
        display: flex;
        flex-direction: column;
        flex: 1;
        gap: 12px;
    }

    .fleet-card__plate {
        display: none;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.12em;
        color: var(--fl-accent);
    }

    .fleet-card__title {
        margin: 0;
        font-size: 1.22rem;
        font-weight: 700;
        color: var(--fl-ink);
        line-height: 1.3;
    }

    .fleet-card__subtitle {
        margin: 4px 0 0;
        font-size: 0.86rem;
        color: var(--fl-muted);
    }

    .fleet-card__desc {
        margin: 0;
        font-size: 0.92rem;
        color: var(--fl-muted);
        line-height: 1.55;
    }

    .fleet-card__specs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        margin-top: auto;
        padding-top: 8px;
    }

    .fleet-spec {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 10px;
        border-radius: 8px;
        background: #f3f4f6;
        color: #374151;
        font-size: 0.81rem;
        font-weight: 500;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .fleet-spec i {
        color: var(--fl-accent);
        font-size: 0.92rem;
        flex-shrink: 0;
    }

    .fleet-card__footer {
        padding-top: 14px;
        border-top: 1px solid var(--fl-line);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .fleet-card__cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 10px 18px;
        border-radius: 10px;
        background: var(--fl-accent);
        color: #ffffff;
        font-weight: 600;
        font-size: 0.88rem;
        text-decoration: none;
        transition: opacity 0.18s ease, transform 0.18s ease;
    }

    .fleet-card__cta:hover {
        opacity: 0.92;
        color: #ffffff;
        transform: translateX(2px);
    }

    /* Theme 03 (Ceylon Modernist) Overrides */
    body.theme-theme-03 .fleet-modern {
        --fl-accent: var(--t3-accent, #8c3f32);
        --fl-surface: #fffdf8;
        --fl-bg: var(--t3-paper, #f5f0e7);
        --fl-ink: var(--t3-ink, #1d211f);
        --fl-muted: var(--t3-text-muted, #66706a);
        --fl-line: var(--t3-line, rgb(29 33 31 / 16%));
        --fl-radius: 4px;
    }

    body.theme-theme-03 .fleet-toolbar,
    body.theme-theme-03 .fleet-card,
    body.theme-theme-03 .fleet-filter-empty {
        box-shadow: none;
    }

    body.theme-theme-03 .fleet-filter-btn,
    body.theme-theme-03 .fleet-search-input,
    body.theme-theme-03 .fleet-card__cta,
    body.theme-theme-03 .fleet-card__badge {
        border-radius: 2px;
    }

    body.theme-theme-03 .fleet-card__plate {
        display: block;
    }

    body.theme-theme-03 .fleet-card__title {
        font-family: var(--t3-font-display, Georgia, serif);
        font-weight: 500;
        font-size: 1.35rem;
    }

    body.theme-theme-03 .fleet-spec {
        background: var(--t3-stone, #e8e0d3);
        border-radius: 2px;
    }

    /* =====================================================================
       Theme 04 (Executive Redline): Completely Different Creative Showroom
       ===================================================================== */
    .t4-fleet-hero {
        position: relative;
        background: radial-gradient(circle at 82% 20%, rgba(227, 27, 35, 0.24), transparent 46%),
                    linear-gradient(135deg, #0d0f13 0%, #171b22 55%, #111318 100%);
        color: #ffffff;
        padding: 72px 0 112px;
        overflow: hidden;
    }

    .t4-fleet-hero::after {
        content: '';
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--t4-accent, #e31b23) 0%, rgba(227, 27, 35, 0.15) 65%, transparent 100%);
    }

    .t4-fleet-hero__grid {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(0, 0.9fr);
        gap: 32px;
        align-items: end;
    }

    .t4-fleet-hero__eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.18em;
        text-transform: uppercase;
        color: #ff6b71;
        margin-bottom: 14px;
    }

    .t4-fleet-hero__eyebrow::before {
        content: '';
        width: 24px;
        height: 2px;
        background: var(--t4-accent, #e31b23);
    }

    .t4-fleet-hero h1 {
        color: #ffffff !important;
        font-size: clamp(2.1rem, 4vw, 3.35rem);
        font-weight: 800;
        letter-spacing: -0.03em;
        line-height: 1.08;
        margin: 0 0 16px;
    }

    .t4-fleet-hero p {
        color: rgba(255, 255, 255, 0.74);
        font-size: 1.02rem;
        max-width: 580px;
        margin: 0;
        line-height: 1.6;
    }

    .t4-fleet-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .t4-fleet-stat {
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.11);
        border-radius: 12px;
        padding: 16px 14px;
        backdrop-filter: blur(8px);
    }

    .t4-fleet-stat strong {
        display: block;
        font-size: 1.55rem;
        font-weight: 800;
        color: #ffffff;
        line-height: 1.1;
    }

    .t4-fleet-stat span {
        display: block;
        margin-top: 4px;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(255, 255, 255, 0.62);
    }

    .t4-fleet-stage {
        background: #f5f6f8;
        padding: 0 0 92px;
    }

    .t4-command-bar {
        position: relative;
        z-index: 5;
        margin-top: -54px;
        margin-bottom: 36px;
        background: #ffffff;
        border: 1px solid #e3e4e7;
        border-radius: 16px;
        padding: 18px 22px;
        box-shadow: 0 22px 50px rgba(15, 20, 30, 0.1);
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .t4-command-bar__row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .t4-view-toggle {
        display: inline-flex;
        border: 1px solid #e3e4e7;
        border-radius: 10px;
        padding: 3px;
        background: #f7f7f8;
    }

    .t4-view-btn {
        border: 0;
        background: transparent;
        color: #656970;
        padding: 7px 12px;
        border-radius: 7px;
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .t4-view-btn.is-active {
        background: #17191d;
        color: #ffffff;
    }

    /* Flagship Spotlight Card */
    .t4-spotlight {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
        background: #ffffff;
        border: 1px solid #e3e4e7;
        border-radius: 18px;
        overflow: hidden;
        margin-bottom: 28px;
        box-shadow: 0 18px 44px rgba(17, 24, 39, 0.06);
    }

    .t4-spotlight__media {
        position: relative;
        min-height: 320px;
        background: #14171d;
        overflow: hidden;
    }

    .t4-spotlight__media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .t4-spotlight__tag {
        position: absolute;
        top: 18px;
        left: 18px;
        background: var(--t4-accent, #e31b23);
        color: #ffffff;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        text-transform: uppercase;
    }

    .t4-spotlight__body {
        padding: 32px 34px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 18px;
    }

    .t4-spotlight__index {
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: var(--t4-accent, #e31b23);
    }

    .t4-spotlight__body h2 {
        margin: 6px 0 8px;
        font-size: clamp(1.5rem, 2.2vw, 2rem);
        font-weight: 800;
        letter-spacing: -0.02em;
    }

    .t4-telemetry {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .t4-telemetry__item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 10px;
        background: #f7f7f8;
        border: 1px solid #eceef1;
        font-size: 0.84rem;
        font-weight: 600;
        color: #17191d;
    }

    .t4-telemetry__item i {
        color: var(--t4-accent, #e31b23);
        font-size: 1rem;
    }

    .t4-showroom-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 22px;
    }

    .t4-showroom-grid.is-list {
        grid-template-columns: 1fr;
    }

    .t4-showroom-card {
        position: relative;
        background: #ffffff;
        border: 1px solid #e3e4e7;
        border-radius: 16px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
    }

    .t4-showroom-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--t4-accent, #e31b23);
        transform: scaleX(0);
        transform-origin: left;
        transition: transform 0.25s ease;
        z-index: 2;
    }

    .t4-showroom-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 20px 42px rgba(20, 24, 31, 0.1);
        border-color: #d0d4dc;
    }

    .t4-showroom-card:hover::before {
        transform: scaleX(1);
    }

    .t4-showroom-grid.is-list .t4-showroom-card {
        flex-direction: row;
        align-items: stretch;
    }

    .t4-showroom-grid.is-list .t4-showroom-card__media {
        width: 300px;
        flex-shrink: 0;
        aspect-ratio: auto;
        min-height: 210px;
    }

    .t4-showroom-card__media {
        position: relative;
        aspect-ratio: 16 / 10;
        background: #14171d;
        overflow: hidden;
    }

    .t4-showroom-card__media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
        transition: transform 0.4s ease;
    }

    .t4-showroom-card:hover .t4-showroom-card__media img {
        transform: scale(1.05);
    }

    .t4-showroom-card__num {
        position: absolute;
        bottom: 10px;
        right: 12px;
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.12em;
        padding: 4px 8px;
        border-radius: 6px;
        background: rgba(17, 19, 24, 0.8);
        color: #ffffff;
    }

    .t4-showroom-card__body {
        padding: 22px;
        display: flex;
        flex-direction: column;
        flex: 1;
        gap: 12px;
    }

    @media (max-width: 991px) {
        .t4-fleet-hero__grid,
        .t4-spotlight {
            grid-template-columns: 1fr;
        }
        .t4-showroom-grid.is-list .t4-showroom-card {
            flex-direction: column;
        }
        .t4-showroom-grid.is-list .t4-showroom-card__media {
            width: 100%;
            aspect-ratio: 16 / 10;
        }
    }

    @media (max-width: 575px) {
        .t4-fleet-stats {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
    @if ($isTheme4)
        {{-- =================================================================
             THEME 4: EXECUTIVE REDLINE SHOWROOM
             ================================================================= --}}
        <section class="t4-fleet-hero" aria-labelledby="t4-fleet-heading">
            <div class="container">
                <div class="t4-fleet-hero__grid">
                    <div>
                        <span class="t4-fleet-hero__eyebrow">Executive Fleet Showroom</span>
                        <h1 id="t4-fleet-heading">Curated Vehicles for Every Journey</h1>
                        <p>Explore our active fleet models, compare seating and luggage capacities, and jump straight into tailored booking options.</p>
                    </div>
                    <div class="t4-fleet-stats" aria-label="Fleet summary">
                        <div class="t4-fleet-stat">
                            <strong>{{ str_pad((string) $vehicleGroups->count(), 2, '0', STR_PAD_LEFT) }}</strong>
                            <span>Vehicle Models</span>
                        </div>
                        <div class="t4-fleet-stat">
                            <strong>{{ str_pad((string) max(1, $categories->count()), 2, '0', STR_PAD_LEFT) }}</strong>
                            <span>Categories</span>
                        </div>
                        <div class="t4-fleet-stat">
                            <strong>{{ $maxSeats > 0 ? $maxSeats . '+' : '—' }}</strong>
                            <span>Max Seats</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="t4-fleet-stage" aria-label="Vehicle fleet catalogue">
            <div class="container">
                <div class="t4-command-bar">
                    <div class="t4-command-bar__row">
                        <div class="fleet-search-box">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input type="search" class="fleet-search-input" placeholder="Search model, make, or class..." data-fleet-search aria-label="Search vehicle fleet">
                        </div>

                        <div class="fleet-capacity-pills" role="group" aria-label="Filter by seating capacity">
                            <button type="button" class="fleet-filter-btn is-active" data-fleet-seats="all" aria-pressed="true">Any Seats</button>
                            <button type="button" class="fleet-filter-btn" data-fleet-seats="1-4" aria-pressed="false">1–4 Seats</button>
                            <button type="button" class="fleet-filter-btn" data-fleet-seats="5-7" aria-pressed="false">5–7 Seats</button>
                            <button type="button" class="fleet-filter-btn" data-fleet-seats="8+" aria-pressed="false">8+ Seats</button>
                        </div>

                        <div class="t4-view-toggle" role="group" aria-label="Layout view">
                            <button type="button" class="t4-view-btn is-active" data-t4-view="grid" aria-pressed="true">
                                <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i> Grid
                            </button>
                            <button type="button" class="t4-view-btn" data-t4-view="list" aria-pressed="false">
                                <i class="bi bi-list-ul" aria-hidden="true"></i> List
                            </button>
                        </div>
                    </div>

                    @if ($categories->isNotEmpty())
                        <div class="t4-command-bar__row">
                            <div class="fleet-filters" role="group" aria-label="Filter fleet by category">
                                <button type="button" class="fleet-filter-btn is-active" aria-pressed="true" data-fleet-category="">
                                    All Categories ({{ $vehicleGroups->count() }})
                                </button>
                                @foreach ($categories as $category)
                                    <button type="button" class="fleet-filter-btn" aria-pressed="false" data-fleet-category="{{ $category }}">
                                        {{ $category }}
                                    </button>
                                @endforeach
                            </div>
                            <span class="fleet-count-meta" data-fleet-count>Showing {{ $vehicleGroups->count() }} of {{ $vehicleGroups->count() }}</span>
                        </div>
                    @endif
                </div>

                @if ($vehicleGroups->isEmpty())
                    <div class="fleet-filter-empty is-visible">
                        <h3>No vehicles are currently listed in the fleet</h3>
                        <p>Check back soon or search directly from our booking form.</p>
                    </div>
                @else
                    @php
                        $spotlight = $vehicleGroups->first();
                        $remaining = $vehicleGroups->slice(1);
                        $buildCardMeta = function ($group) {
                            $thumbRaw = $group->thumbnail;
                            $thumb = is_array($thumbRaw)
                                ? ($thumbRaw['path'] ?? ($thumbRaw[0] ?? null))
                                : $thumbRaw;
                            if (! $thumb && is_array($group->images) && count($group->images) > 0) {
                                $firstImg = $group->images[0];
                                $thumb = is_array($firstImg) ? ($firstImg['path'] ?? null) : $firstImg;
                            }
                            $imageUrl = is_string($thumb) && $thumb !== ''
                                ? s3_asset($thumb)
                                : asset('assets/img/default-vehicle.jpg');
                            $vehicleSlug = trim((string) ($group->seo_slug ?: \Illuminate\Support\Str::slug($group->name))) ?: (string) $group->id;
                            $detailUrl = route('vehicle.details.seo', ['vehicleSlug' => $vehicleSlug, 'id' => $group->id]);
                            $searchBlob = strtolower(trim(implode(' ', array_filter([
                                $group->name,
                                $group->make?->name,
                                $group->model?->name,
                                $group->class?->name,
                                $group->category?->name,
                            ]))));
                            return [$imageUrl, $detailUrl, $searchBlob];
                        };
                    @endphp

                    @if ($spotlight)
                        @php
                            [$spotImg, $spotUrl, $spotSearch] = $buildCardMeta($spotlight);
                        @endphp
                        <article
                            class="t4-spotlight"
                            data-fleet-item
                            data-category="{{ $spotlight->category?->name ?? '' }}"
                            data-seats="{{ (int) ($spotlight->passengers_count ?? 0) }}"
                            data-search="{{ $spotSearch }}">
                            <div class="t4-spotlight__media">
                                <img src="{{ $spotImg }}" alt="{{ $spotlight->name }}">
                                <span class="t4-spotlight__tag">{{ $spotlight->is_featured ? 'Flagship Featured' : ($spotlight->category?->name ?? 'Spotlight') }}</span>
                            </div>
                            <div class="t4-spotlight__body">
                                <div>
                                    <span class="t4-spotlight__index">01 · {{ $spotlight->category?->name ?? 'Executive Model' }}</span>
                                    <h2>{{ $spotlight->name }}</h2>
                                    @if ($spotlight->make?->name || $spotlight->model?->name || $spotlight->class?->name)
                                        <p class="fleet-card__subtitle">{{ collect([$spotlight->make?->name, $spotlight->model?->name, $spotlight->class?->name])->filter()->implode(' · ') }}</p>
                                    @endif
                                    @if (!empty($spotlight->description))
                                        <p class="fleet-card__desc mt-3">{{ \Illuminate\Support\Str::limit(strip_tags($spotlight->description), 180) }}</p>
                                    @endif
                                </div>

                                <div class="t4-telemetry">
                                    @if (!empty($spotlight->passengers_count))
                                        <div class="t4-telemetry__item"><i class="bi bi-people"></i> {{ $spotlight->passengers_count }} Passengers</div>
                                    @endif
                                    @if ($spotlight->hand_luggages !== null && $spotlight->hand_luggages > 0)
                                        <div class="t4-telemetry__item"><i class="bi bi-briefcase"></i> {{ $spotlight->hand_luggages }} Hand Luggage</div>
                                    @endif
                                    @if ($spotlight->transmission?->name)
                                        <div class="t4-telemetry__item"><i class="bi bi-gear"></i> {{ $spotlight->transmission->name }}</div>
                                    @endif
                                    @if ($spotlight->fuelType?->name)
                                        <div class="t4-telemetry__item"><i class="bi bi-fuel-pump"></i> {{ $spotlight->fuelType->name }}</div>
                                    @endif
                                    @if ($spotlight->air_conditioning)
                                        <div class="t4-telemetry__item"><i class="bi bi-snow"></i> Climate Control A/C</div>
                                    @endif
                                </div>

                                <div class="fleet-card__footer">
                                    <span class="fleet-card__subtitle">
                                        @if (($spotlight->vehicles_count ?? 0) > 0)
                                            {{ $spotlight->vehicles_count }} {{ \Illuminate\Support\Str::plural('vehicle', $spotlight->vehicles_count) }} in fleet
                                        @endif
                                    </span>
                                    <a href="{{ $spotUrl }}" class="primary-btn1">Explore Model <i class="bi bi-arrow-right ms-1"></i></a>
                                </div>
                            </div>
                        </article>
                    @endif

                    @if ($remaining->isNotEmpty())
                        <div class="t4-showroom-grid" data-t4-grid>
                            @foreach ($remaining as $group)
                                @php
                                    [$imageUrl, $detailUrl, $searchBlob] = $buildCardMeta($group);
                                    $plateNo = str_pad((string) ($loop->iteration + 1), 2, '0', STR_PAD_LEFT);
                                @endphp
                                <article
                                    class="t4-showroom-card"
                                    data-fleet-item
                                    data-category="{{ $group->category?->name ?? '' }}"
                                    data-seats="{{ (int) ($group->passengers_count ?? 0) }}"
                                    data-search="{{ $searchBlob }}">
                                    <div class="t4-showroom-card__media">
                                        <img src="{{ $imageUrl }}" alt="{{ $group->name }}" loading="lazy">
                                        <div class="fleet-card__badges">
                                            @if ($group->category?->name)
                                                <span class="fleet-card__badge">{{ $group->category->name }}</span>
                                            @else
                                                <span></span>
                                            @endif
                                            @if ($group->is_featured)
                                                <span class="fleet-card__badge fleet-card__badge--featured">Featured</span>
                                            @endif
                                        </div>
                                        <span class="t4-showroom-card__num">{{ $plateNo }}</span>
                                    </div>

                                    <div class="t4-showroom-card__body">
                                        <div>
                                            <h3 class="fleet-card__title">{{ $group->name }}</h3>
                                            @if ($group->make?->name || $group->model?->name || $group->class?->name)
                                                <p class="fleet-card__subtitle">{{ collect([$group->make?->name, $group->model?->name, $group->class?->name])->filter()->implode(' · ') }}</p>
                                            @endif
                                        </div>

                                        @if (!empty($group->description))
                                            <p class="fleet-card__desc">{{ \Illuminate\Support\Str::limit(strip_tags($group->description), 110) }}</p>
                                        @endif

                                        <div class="fleet-card__specs">
                                            @if (!empty($group->passengers_count))
                                                <span class="fleet-spec"><i class="bi bi-people"></i> {{ $group->passengers_count }} Seats</span>
                                            @endif
                                            @if ($group->hand_luggages !== null && $group->hand_luggages > 0)
                                                <span class="fleet-spec"><i class="bi bi-briefcase"></i> {{ $group->hand_luggages }} Luggage</span>
                                            @endif
                                            @if ($group->transmission?->name)
                                                <span class="fleet-spec"><i class="bi bi-gear"></i> {{ $group->transmission->name }}</span>
                                            @endif
                                            @if ($group->fuelType?->name)
                                                <span class="fleet-spec"><i class="bi bi-fuel-pump"></i> {{ $group->fuelType->name }}</span>
                                            @endif
                                            @if ($group->air_conditioning)
                                                <span class="fleet-spec"><i class="bi bi-snow"></i> A/C</span>
                                            @endif
                                        </div>

                                        <div class="fleet-card__footer">
                                            <span class="fleet-card__subtitle">
                                                @if (($group->vehicles_count ?? 0) > 0)
                                                    {{ $group->vehicles_count }} {{ \Illuminate\Support\Str::plural('vehicle', $group->vehicles_count) }}
                                                @endif
                                            </span>
                                            <a href="{{ $detailUrl }}" class="fleet-card__cta">View Details <i class="bi bi-arrow-right"></i></a>
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif

                    <div class="fleet-filter-empty" data-fleet-empty>
                        <h3>No matching vehicles found</h3>
                        <p class="mb-3">Try clearing your search or switching category and seat filters.</p>
                        <button type="button" class="fleet-filter-btn is-active" data-fleet-reset>Reset Filters</button>
                    </div>
                @endif
            </div>
        </section>
    @else
        {{-- =================================================================
             THEMES 01, 02 & 03: MODERN THEME-ADAPTIVE FLEET PAGE
             ================================================================= --}}
        <div class="breadcrumb-section"
            style="background-image:linear-gradient(rgba(0, 0, 0, 0.42), rgba(0, 0, 0, 0.42)), url({{ s3_asset($settings['homepage_breadcrumb_image'] ?? 'assets/img/innerpages/breadcrumb-bg.jpg') }});">
            <div class="container banner-content">
                <div>
                    <h1>Our Vehicle Fleet</h1>
                    <ul class="breadcrumb-list">
                        <li><a href="{{ route('home') }}">Home</a></li>
                        <li>Vehicle Fleet</li>
                    </ul>
                </div>
            </div>
        </div>

        <section class="fleet-modern" aria-labelledby="fleet-page-heading">
            <div class="container">
                <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
                    <div>
                        @if ($isTheme3)
                            <span class="t3-kicker">Curated Fleet</span>
                        @endif
                        <h2 id="fleet-page-heading" class="mb-1">Explore Our Fleet</h2>
                        <p class="text-muted mb-0">Compare our active vehicle groups by category, seating capacity, and specifications.</p>
                    </div>
                    <span class="fleet-count-meta" data-fleet-count>Showing {{ $vehicleGroups->count() }} of {{ $vehicleGroups->count() }}</span>
                </div>

                @if ($vehicleGroups->isNotEmpty())
                    <div class="fleet-toolbar">
                        <div class="fleet-toolbar__top">
                            <div class="fleet-search-box">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <input type="search" class="fleet-search-input" placeholder="Search by vehicle name, make, or model..." data-fleet-search aria-label="Search vehicle fleet">
                            </div>
                            <div class="fleet-capacity-pills" role="group" aria-label="Filter by seating capacity">
                                <button type="button" class="fleet-filter-btn is-active" data-fleet-seats="all" aria-pressed="true">Any Seats</button>
                                <button type="button" class="fleet-filter-btn" data-fleet-seats="1-4" aria-pressed="false">1–4 Seats</button>
                                <button type="button" class="fleet-filter-btn" data-fleet-seats="5-7" aria-pressed="false">5–7 Seats</button>
                                <button type="button" class="fleet-filter-btn" data-fleet-seats="8+" aria-pressed="false">8+ Seats</button>
                            </div>
                        </div>

                        @if ($categories->isNotEmpty())
                            <div class="fleet-filters" role="group" aria-label="Filter fleet by category">
                                <button type="button" class="fleet-filter-btn is-active" aria-pressed="true" data-fleet-category="">
                                    All ({{ $vehicleGroups->count() }})
                                </button>
                                @foreach ($categories as $category)
                                    <button type="button" class="fleet-filter-btn" aria-pressed="false" data-fleet-category="{{ $category }}">
                                        {{ $category }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($vehicleGroups->isEmpty())
                    <div class="fleet-filter-empty is-visible">
                        <h3>No vehicles are currently listed in the fleet</h3>
                        <p>Check back soon or search directly from our booking form.</p>
                    </div>
                @else
                    <div class="fleet-grid" data-fleet-grid>
                        @foreach ($vehicleGroups as $group)
                            @php
                                $thumbRaw = $group->thumbnail;
                                $thumb = is_array($thumbRaw)
                                    ? ($thumbRaw['path'] ?? ($thumbRaw[0] ?? null))
                                    : $thumbRaw;
                                if (! $thumb && is_array($group->images) && count($group->images) > 0) {
                                    $firstImg = $group->images[0];
                                    $thumb = is_array($firstImg) ? ($firstImg['path'] ?? null) : $firstImg;
                                }
                                $imageUrl = is_string($thumb) && $thumb !== ''
                                    ? s3_asset($thumb)
                                    : asset('assets/img/default-vehicle.jpg');

                                $vehicleSlug = trim((string) ($group->seo_slug ?: \Illuminate\Support\Str::slug($group->name))) ?: (string) $group->id;
                                $detailUrl = route('vehicle.details.seo', [
                                    'vehicleSlug' => $vehicleSlug,
                                    'id' => $group->id,
                                ]);
                                $categoryName = $group->category?->name ?? '';
                                $className = $group->class?->name;
                                $searchBlob = strtolower(trim(implode(' ', array_filter([
                                    $group->name,
                                    $group->make?->name,
                                    $group->model?->name,
                                    $className,
                                    $categoryName,
                                ]))));
                            @endphp

                            <article
                                class="fleet-card"
                                data-fleet-item
                                data-category="{{ $categoryName }}"
                                data-seats="{{ (int) ($group->passengers_count ?? 0) }}"
                                data-search="{{ $searchBlob }}">
                                <div class="fleet-card__media">
                                    <img src="{{ $imageUrl }}" alt="{{ $group->name }}" loading="lazy">
                                    <div class="fleet-card__badges">
                                        @if ($categoryName !== '')
                                            <span class="fleet-card__badge">{{ $categoryName }}</span>
                                        @else
                                            <span></span>
                                        @endif
                                        @if ($group->is_featured)
                                            <span class="fleet-card__badge fleet-card__badge--featured">Featured</span>
                                        @endif
                                    </div>
                                </div>

                                <div class="fleet-card__body">
                                    <div>
                                        <span class="fleet-card__plate">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                        <h3 class="fleet-card__title">{{ $group->name }}</h3>
                                        @if ($className || $group->make?->name || $group->model?->name)
                                            <p class="fleet-card__subtitle">
                                                {{ collect([$group->make?->name, $group->model?->name, $className])->filter()->implode(' · ') }}
                                            </p>
                                        @endif
                                    </div>

                                    @if (!empty($group->description))
                                        <p class="fleet-card__desc">{{ \Illuminate\Support\Str::limit(strip_tags($group->description), 120) }}</p>
                                    @endif

                                    <div class="fleet-card__specs">
                                        @if (!empty($group->passengers_count))
                                            <span class="fleet-spec"><i class="bi bi-people"></i> {{ $group->passengers_count }} Seats</span>
                                        @endif
                                        @if ($group->hand_luggages !== null && $group->hand_luggages > 0)
                                            <span class="fleet-spec"><i class="bi bi-briefcase"></i> {{ $group->hand_luggages }} Luggage</span>
                                        @endif
                                        @if ($group->transmission?->name)
                                            <span class="fleet-spec"><i class="bi bi-gear"></i> {{ $group->transmission->name }}</span>
                                        @endif
                                        @if ($group->fuelType?->name)
                                            <span class="fleet-spec"><i class="bi bi-fuel-pump"></i> {{ $group->fuelType->name }}</span>
                                        @endif
                                        @if ($group->air_conditioning)
                                            <span class="fleet-spec"><i class="bi bi-snow"></i> A/C</span>
                                        @endif
                                    </div>

                                    <div class="fleet-card__footer">
                                        <span class="fleet-card__subtitle">
                                            @if (($group->vehicles_count ?? 0) > 0)
                                                {{ $group->vehicles_count }} {{ \Illuminate\Support\Str::plural('vehicle', $group->vehicles_count) }}
                                            @endif
                                        </span>
                                        <a href="{{ $detailUrl }}" class="fleet-card__cta">View Details <i class="bi bi-arrow-right"></i></a>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="fleet-filter-empty" data-fleet-empty>
                        <h3>No matching vehicles found</h3>
                        <p class="mb-3">Try clearing your search or switching category and seat filters.</p>
                        <button type="button" class="fleet-filter-btn is-active" data-fleet-reset>Reset Filters</button>
                    </div>
                @endif
            </div>
        </section>
    @endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const items = Array.from(document.querySelectorAll('[data-fleet-item]'));
    if (!items.length) return;

    const categoryButtons = Array.from(document.querySelectorAll('[data-fleet-category]'));
    const seatButtons = Array.from(document.querySelectorAll('[data-fleet-seats]'));
    const searchInput = document.querySelector('[data-fleet-search]');
    const countLabel = document.querySelector('[data-fleet-count]');
    const emptyBox = document.querySelector('[data-fleet-empty]');
    const resetBtn = document.querySelector('[data-fleet-reset]');

    let selectedCategory = '';
    let selectedSeats = 'all';
    let searchTerm = '';

    function matchesSeats(seats) {
        if (selectedSeats === 'all') return true;
        if (selectedSeats === '1-4') return seats >= 1 && seats <= 4;
        if (selectedSeats === '5-7') return seats >= 5 && seats <= 7;
        if (selectedSeats === '8+') return seats >= 8;
        return true;
    }

    function applyFilters() {
        let visibleCount = 0;
        items.forEach(function (item) {
            const cat = item.getAttribute('data-category') || '';
            const seats = parseInt(item.getAttribute('data-seats') || '0', 10);
            const text = item.getAttribute('data-search') || '';
            const visible = (selectedCategory === '' || cat === selectedCategory)
                && matchesSeats(seats)
                && (searchTerm === '' || text.indexOf(searchTerm) !== -1);
            item.classList.toggle('is-hidden', !visible);
            if (visible) visibleCount++;
        });

        if (countLabel) {
            countLabel.textContent = 'Showing ' + visibleCount + ' of ' + items.length;
        }
        if (emptyBox) {
            emptyBox.classList.toggle('is-visible', visibleCount === 0);
        }
    }

    categoryButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectedCategory = btn.getAttribute('data-fleet-category') || '';
            categoryButtons.forEach(function (b) {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            applyFilters();
        });
    });

    seatButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            selectedSeats = btn.getAttribute('data-fleet-seats') || 'all';
            seatButtons.forEach(function (b) {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            searchTerm = searchInput.value.trim().toLowerCase();
            applyFilters();
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            selectedCategory = '';
            selectedSeats = 'all';
            searchTerm = '';
            if (searchInput) searchInput.value = '';
            categoryButtons.forEach(function (b, idx) {
                b.classList.toggle('is-active', idx === 0);
                b.setAttribute('aria-pressed', idx === 0 ? 'true' : 'false');
            });
            seatButtons.forEach(function (b, idx) {
                b.classList.toggle('is-active', idx === 0);
                b.setAttribute('aria-pressed', idx === 0 ? 'true' : 'false');
            });
            applyFilters();
        });
    }

    const t4Grid = document.querySelector('[data-t4-grid]');
    const viewButtons = Array.from(document.querySelectorAll('[data-t4-view]'));
    if (t4Grid && viewButtons.length) {
        viewButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                const mode = btn.getAttribute('data-t4-view');
                t4Grid.classList.toggle('is-list', mode === 'list');
                viewButtons.forEach(function (b) {
                    const active = b === btn;
                    b.classList.toggle('is-active', active);
                    b.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            });
        });
    }
});
</script>
@endpush
