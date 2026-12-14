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
    .t4-showroom-card.is-hidden {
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

    .fleet-search-box {
        position: relative;
        flex: 1 1 260px;
        max-width: 360px;
    }

    .fleet-search-box i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #6b7280;
        font-size: 0.85rem;
        pointer-events: none;
    }

    .fleet-search-input {
        width: 100%;
        height: 38px;
        padding: 0 12px 0 36px;
        border: 1px solid #d7dbe2;
        border-radius: 8px;
        background: #f9fafb;
        color: #111827;
        font-size: 0.84rem;
        font-weight: 400;
        transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
    }

    .fleet-search-input:focus {
        outline: none;
        background: #ffffff;
        border-color: var(--primary-color1, var(--primary-color, #e31b23));
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-color1, #e31b23) 14%, transparent);
    }

    .fleet-capacity-pills,
    .fleet-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }

    body .fleet-filter-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        border: 1px solid #dde1e7;
        outline: none;
        background: #ffffff;
        color: #374151;
        border-radius: 999px;
        padding: 0 13px;
        font-size: 0.78rem;
        font-weight: 600;
        line-height: 1;
        cursor: pointer;
        transition: all 0.16s ease;
    }

    body .fleet-filter-btn:focus:not(:focus-visible),
    body.theme-theme-04 .t4-fleet-stage .fleet-filter-btn:focus:not(:focus-visible),
    body.theme-theme-04 .t4-fleet-stage .t4-view-btn:focus:not(:focus-visible) {
        outline: none !important;
        box-shadow: none !important;
    }

    body .fleet-filter-btn:hover {
        border-color: var(--primary-color1, var(--primary-color, #e31b23));
        color: var(--primary-color1, var(--primary-color, #e31b23));
        background: #fff8f8;
    }

    body .fleet-filter-btn.is-active {
        background: var(--primary-color1, var(--primary-color, #e31b23));
        border-color: var(--primary-color1, var(--primary-color, #e31b23));
        color: #ffffff;
    }

    .fleet-count-meta {
        font-size: 0.8rem;
        color: #6b7280;
        font-weight: 500;
        font-variant-numeric: tabular-nums;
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

    .fleet-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(275px, 1fr));
        gap: 18px;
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
        aspect-ratio: 16 / 9;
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
        padding: 4px 9px;
        border-radius: 6px;
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.03em;
        background: rgba(17, 24, 39, 0.74);
        color: #ffffff;
        backdrop-filter: blur(6px);
    }

    .fleet-card__badge--featured {
        background: var(--fl-accent, #e31b23);
    }

    .fleet-card__body {
        padding: 14px 16px 16px;
        display: flex;
        flex-direction: column;
        flex: 1;
        gap: 8px;
    }

    .fleet-card__plate {
        display: none;
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.1em;
        color: var(--fl-accent);
    }

    .fleet-card__title {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: var(--fl-ink, #111827);
        line-height: 1.3;
        letter-spacing: -0.01em;
    }

    .fleet-card__subtitle {
        margin: 2px 0 0;
        font-size: 0.78rem;
        font-weight: 400;
        color: var(--fl-muted, #6b7280);
    }

    .fleet-card__desc {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--fl-muted, #4b5563);
        line-height: 1.48;
    }

    .fleet-card__specs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 14px;
        margin-top: auto;
        padding-top: 6px;
    }

    .fleet-spec {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 0;
        background: transparent;
        border: 0;
        color: #4b5563;
        font-size: 0.77rem;
        font-weight: 500;
        white-space: nowrap;
    }

    .fleet-spec i {
        color: #6b7280;
        font-size: 0.85rem;
        flex-shrink: 0;
    }

    .fleet-card__footer {
        padding-top: 10px;
        margin-top: 2px;
        border-top: 1px solid var(--fl-line, #eef0f3);
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
    }

    .fleet-card__cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        width: 100%;
        height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        background: var(--fl-accent, #e31b23);
        color: #ffffff;
        font-weight: 600;
        font-size: 0.8125rem;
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

    body.theme-theme-03 .fleet-filter-btn.is-active {
        background: var(--t3-accent, #8c3f32);
        border-color: var(--t3-accent, #8c3f32);
        color: #ffffff;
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
        border-color: transparent;
        border-radius: 2px;
    }

    /* =====================================================================
       Theme 04 (Executive Redline): Creative Executive Showroom
       ===================================================================== */
    .t4-fleet-hero {
        position: relative;
        background: radial-gradient(circle at 82% 20%, rgba(227, 27, 35, 0.25), transparent 48%),
                    linear-gradient(135deg, #0d0f13 0%, #171b22 55%, #111318 100%);
        color: #ffffff;
        padding: 44px 0 76px;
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
        font-size: clamp(1.625rem, 2.5vw, 2.125rem);
        font-weight: 700;
        letter-spacing: -0.02em;
        line-height: 1.15;
        margin: 0 0 8px;
    }

    .t4-fleet-hero p {
        color: rgba(255, 255, 255, 0.74);
        font-size: 0.9rem;
        max-width: 520px;
        margin: 0;
        line-height: 1.5;
    }

    .t4-fleet-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
    }

    .t4-fleet-stat {
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.12);
        border-radius: 10px;
        padding: 11px 12px;
        backdrop-filter: blur(8px);
    }

    .t4-fleet-stat strong {
        display: block;
        font-size: 1.25rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: #ffffff;
        line-height: 1.1;
    }

    .t4-fleet-stat span {
        display: block;
        margin-top: 3px;
        font-size: 0.6875rem;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: rgba(255, 255, 255, 0.62);
    }

    .t4-fleet-stage {
        background: #f4f5f7;
        padding: 0 0 64px;
    }

    .t4-command-bar {
        position: relative;
        z-index: 5;
        margin-top: -36px;
        margin-bottom: 22px;
        background: #ffffff;
        border: 1px solid #e3e4e7;
        border-radius: 12px;
        padding: 12px 16px;
        box-shadow: 0 14px 32px rgba(15, 20, 30, 0.08);
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .t4-command-bar__row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .t4-command-bar__row + .t4-command-bar__row {
        padding-top: 10px;
        border-top: 1px solid #eef0f3;
    }

    .t4-segmented {
        display: inline-flex;
        align-items: center;
        border: 1px solid #dde1e7;
        border-radius: 8px;
        padding: 2px;
        background: #f5f6f8;
        gap: 2px;
    }

    body .t4-segmented .fleet-filter-btn {
        height: 30px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #4b5563;
        padding: 0 11px;
        font-size: 0.77rem;
        font-weight: 600;
    }

    body .t4-segmented .fleet-filter-btn:hover {
        background: rgba(255, 255, 255, 0.7);
        color: #17191d;
    }

    body .t4-fleet-stage .t4-segmented .fleet-filter-btn.is-active {
        background: #ffffff;
        color: #17191d;
        border-color: transparent;
        box-shadow: 0 1px 3px rgba(17, 24, 39, 0.1);
    }

    .t4-view-toggle {
        display: inline-flex;
        border: 1px solid #d7dae0;
        border-radius: 10px;
        padding: 3px;
        background: #f3f4f6;
    }

    body .t4-view-btn {
        border: 0;
        outline: none;
        background: transparent;
        color: #4b5563;
        padding: 7px 13px;
        border-radius: 7px;
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: background-color 0.16s ease, color 0.16s ease;
    }

    body .t4-view-btn:focus:not(:focus-visible) {
        outline: none;
        box-shadow: none;
    }

    body .t4-view-btn.is-active {
        background: #17191d;
        color: #ffffff;
    }

    body .t4-fleet-stage .fleet-filter-btn.is-active {
        background: var(--t4-accent, #e31b23);
        border-color: var(--t4-accent, #e31b23);
        color: #ffffff;
    }

    .t4-showroom-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(275px, 1fr));
        gap: 18px;
    }

    .t4-showroom-grid.is-list {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .t4-showroom-card {
        position: relative;
        background: #ffffff;
        border: 1px solid #e6e8ec;
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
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

    .t4-showroom-card__media {
        position: relative;
        aspect-ratio: 16 / 9;
        background: #ffffff;
        border-bottom: 1px solid #eef0f3;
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
        transform: scale(1.04);
    }

    .t4-showroom-card__num {
        position: absolute;
        bottom: 10px;
        right: 10px;
        font-size: 0.6875rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        letter-spacing: 0.08em;
        padding: 3px 8px;
        border-radius: 5px;
        background: rgba(17, 19, 24, 0.78);
        color: #ffffff;
        backdrop-filter: blur(4px);
    }

    .t4-showroom-card__body {
        padding: 14px 16px 16px;
        display: flex;
        flex-direction: column;
        flex: 1;
        gap: 8px;
    }

    .t4-showroom-card__title {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: #17191d;
        line-height: 1.3;
    }

    .t4-cta-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        width: 100%;
        height: 36px;
        padding: 0 14px;
        border-radius: 8px;
        background: var(--t4-accent, #e31b23);
        color: #ffffff !important;
        font-size: 0.8125rem;
        font-weight: 600;
        text-decoration: none;
        border: 0;
        transition: background-color 0.18s ease;
    }

    .t4-cta-btn:hover {
        background: var(--t4-accent-strong, #c81018);
        color: #ffffff !important;
    }

    .t4-showroom-grid.is-list .t4-cta-btn {
        width: auto;
        padding: 0 18px;
    }

    /* List View Layout */
    .t4-showroom-grid.is-list .t4-showroom-card {
        display: grid;
        grid-template-columns: 220px minmax(0, 1fr);
        align-items: stretch;
    }

    .t4-showroom-grid.is-list .t4-showroom-card__media {
        aspect-ratio: auto;
        min-height: 132px;
        height: 100%;
        border-bottom: 0;
        border-right: 1px solid #eef0f3;
    }

    .t4-showroom-grid.is-list .t4-showroom-card__body {
        padding: 16px 22px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        grid-template-rows: auto auto;
        align-items: center;
        column-gap: 24px;
        row-gap: 10px;
    }

    .t4-showroom-grid.is-list .t4-showroom-card__body > div:first-child {
        grid-column: 1;
    }

    .t4-showroom-grid.is-list .fleet-card__desc {
        grid-column: 1;
    }

    .t4-showroom-grid.is-list .fleet-card__specs {
        grid-column: 1;
        margin-top: 0;
        padding-top: 0;
    }

    .t4-showroom-grid.is-list .fleet-card__footer {
        grid-column: 2;
        grid-row: 1 / -1;
        border-top: 0;
        padding-top: 0;
        margin-top: 0;
        align-self: center;
    }

    @media (max-width: 991px) {
        .t4-fleet-hero__grid {
            grid-template-columns: 1fr;
        }
        .t4-showroom-grid.is-list .t4-showroom-card {
            grid-template-columns: 1fr;
        }
        .t4-showroom-grid.is-list .t4-showroom-card__media {
            aspect-ratio: 16 / 10;
            min-height: 0;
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

                        <div class="t4-segmented" role="group" aria-label="Filter by seating capacity">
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

                    <div class="t4-command-bar__row">
                        <div class="fleet-filters" role="group" aria-label="Filter fleet by category">
                            @if ($categories->isNotEmpty())
                                <button type="button" class="fleet-filter-btn is-active" aria-pressed="true" data-fleet-category="">
                                    All Categories ({{ $vehicleGroups->count() }})
                                </button>
                                @foreach ($categories as $category)
                                    <button type="button" class="fleet-filter-btn" aria-pressed="false" data-fleet-category="{{ $category }}">
                                        {{ $category }}
                                    </button>
                                @endforeach
                            @endif
                        </div>
                        <span class="fleet-count-meta" data-fleet-count>Showing {{ $vehicleGroups->count() }} of {{ $vehicleGroups->count() }}</span>
                    </div>
                </div>

                @if ($vehicleGroups->isEmpty())
                    <div class="fleet-filter-empty is-visible">
                        <h2 class="h3">No vehicles are currently listed in the fleet</h2>
                        <p>Check back soon or search directly from our booking form.</p>
                    </div>
                @else
                    <div class="t4-showroom-grid" data-t4-grid>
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
                                    : asset('assets/img/vehicle-placeholder.svg');
                                $imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($thumb);
                                $vehicleSlug = trim((string) ($group->seo_slug ?: \Illuminate\Support\Str::slug($group->name))) ?: (string) $group->id;
                                $detailUrl = route('vehicle.details.seo', ['vehicleSlug' => $vehicleSlug, 'id' => $group->id]);
                                $categoryName = $group->category?->name ?? '';
                                $plateNo = str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT);
                                $searchBlob = strtolower(trim(implode(' ', array_filter([
                                    $group->name,
                                    $group->make?->name,
                                    $group->model?->name,
                                    $group->class?->name,
                                    $categoryName,
                                ]))));
                            @endphp
                            <article
                                class="t4-showroom-card"
                                data-fleet-item
                                data-category="{{ $categoryName }}"
                                data-seats="{{ (int) ($group->passengers_count ?? 0) }}"
                                data-search="{{ $searchBlob }}">
                                <div class="t4-showroom-card__media">
                                    <img src="{{ $imageUrl }}" @if ($imageDimensions) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $group->name }}" loading="lazy">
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
                                    <span class="t4-showroom-card__num">{{ $plateNo }}</span>
                                </div>

                                <div class="t4-showroom-card__body">
                                    <div>
                                        <h2 class="t4-showroom-card__title">{{ $group->name }}</h2>
                                        @if ($group->make?->name || $group->model?->name || $group->class?->name)
                                            <p class="fleet-card__subtitle">{{ collect([$group->make?->name, $group->model?->name, $group->class?->name])->filter()->implode(' · ') }}</p>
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
                                        <a href="{{ $detailUrl }}" class="t4-cta-btn">Explore Model <i class="bi bi-arrow-right"></i></a>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="fleet-filter-empty" data-fleet-empty>
                        <h2 class="h3">No matching vehicles found</h2>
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
                                    : asset('assets/img/vehicle-placeholder.svg');
                                $imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($thumb);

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
                                    <img src="{{ $imageUrl }}" @if ($imageDimensions) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $group->name }}" loading="lazy">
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
