@extends('layouts.app')

@section('title', $tourPageTitle)

@push('meta')
    @include('partials.seo', [
        'pageTitle' => $tourMetaTitle,
        'metaDescription' => $tourMetaDescription,
        'canonicalUrl' => route('tours.index'),
        'faqItems' => $tourFaqs,
    ])
@endpush

@push('styles')
    <link href="{{ assetVersion('assets/vendor/select2/4.1.0-rc.0/dist/css/select2.min.css') }}" rel="stylesheet">
    <link href="{{ assetVersion('assets/vendor/intl-tel-input/17.0.21/build/css/intlTelInput.min.css') }}" rel="stylesheet">
    <style>
        .tour-page {
            --tour-primary: var(--primary-color1, #BF2629);
            --tour-primary-dark: color-mix(in srgb, var(--tour-primary) 72%, #09111a);
            --tour-primary-darker: color-mix(in srgb, var(--tour-primary) 52%, #050a10);
            --tour-primary-soft: color-mix(in srgb, var(--tour-primary) 8%, #ffffff);
            --tour-primary-tint: color-mix(in srgb, var(--tour-primary) 14%, #ffffff);
            --tour-primary-border: color-mix(in srgb, var(--tour-primary) 26%, transparent);
            --tour-primary-ring: color-mix(in srgb, var(--tour-primary) 18%, transparent);
            --tour-ink: #0f172a;
            --tour-ink-soft: #334155;
            --tour-muted: #64748b;
            --tour-canvas: #f8fafc;
            --tour-surface: #ffffff;
            --tour-border: #e2e8f0;
            --tour-emerald: #059669;
            --tour-emerald-soft: #ecfdf5;
            --tour-emerald-border: #a7f3d0;
            color: var(--tour-ink);
            background-color: var(--tour-canvas);
        }

        /* Hero Banner */
        .tour-hero {
            background: linear-gradient(135deg, var(--tour-primary) 0%, var(--tour-primary-dark) 58%, var(--tour-primary-darker) 100%);
            color: #ffffff;
            padding: 1.75rem 0;
            position: relative;
            overflow: hidden;
        }

        .tour-hero::after {
            content: "";
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 85% 20%, rgba(255, 255, 255, 0.12) 0%, transparent 55%);
            pointer-events: none;
        }

        .tour-hero-inner {
            position: relative;
            z-index: 1;
            max-width: 72rem;
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(17rem, 0.65fr);
            align-items: center;
            gap: 2.5rem;
        }

        .tour-hero-copy {
            max-width: 44rem;
        }

        .tour-hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.3rem 0.7rem;
            border-radius: 9999px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: #ffffff;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 0.625rem;
        }

        .tour-hero h1 {
            color: #ffffff;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1.12;
            font-size: clamp(1.8rem, 3.2vw, 2.5rem);
            margin-bottom: 0.625rem;
        }

        .tour-hero-lead {
            color: rgba(255, 255, 255, 0.88);
            max-width: 42rem;
            font-size: 1rem;
            line-height: 1.5;
            margin-bottom: 0;
        }

        .tour-trust-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem 1rem;
            padding-left: 1.5rem;
            border-left: 1px solid rgba(255, 255, 255, 0.24);
        }

        .tour-trust-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.75rem;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.92);
        }

        .tour-trust-icon {
            width: 1rem;
            height: 1rem;
            color: rgba(255, 255, 255, 0.95);
            flex-shrink: 0;
        }

        .tour-page #tour-step-1,
        .tour-page #tour-step-2 { scroll-margin-top: 5.5rem; }

        /* Tours planner refresh: keep planning, route and price together on one screen. */
        .tour-page { --tour-canvas: #f5f7fa; }
        .tour-page .tour-hero { padding: 1.4rem 0; }
        .tour-page .tour-hero > .container { max-width: 80rem; }
        .tour-page .tour-hero-inner { max-width: 80rem; grid-template-columns: minmax(0, 1.5fr) minmax(17rem, 0.8fr); gap: 1.5rem; }
        .tour-page .tour-hero h1 { font-size: clamp(1.55rem, 2.7vw, 2.15rem); }
        .tour-page .tour-hero-lead { font-size: 0.95rem; }
        .tour-page .tour-trust-grid { display: flex; flex-wrap: wrap; gap: 0.55rem 1.25rem; padding: 0; border: 0; }
        .tour-page .tour-trust-item { font-size: 0.73rem; }
        .tour-page main.container { max-width: 80rem; padding-top: 1.25rem !important; }
        .tour-page #tour-form { --bs-gutter-x: 1rem; --bs-gutter-y: 1rem; }
        .tour-page #tour-form > .col-lg-8 { flex: 0 0 auto; width: 66.666667%; gap: 1rem !important; }
        .tour-page #tour-form > .tour-summary-aside { flex: 0 0 auto; width: 33.333333%; position: sticky; top: 1rem; }
        .tour-page .tour-card,
        .tour-page .tour-sidebar-card { border-color: #e1e6ed; border-radius: 0.85rem; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.035); }
        .tour-page #tour-step-1 { padding: 1.1rem !important; }
        .tour-page #tour-step-1 .tour-card-header { margin: 0 0 1rem; padding: 0 0 0.8rem; }
        .tour-page .tour-card-title { font-size: 1.08rem; }
        .tour-page .tour-card-subtitle { font-size: 0.78rem; }
        .tour-page #tour-step-1 .tour-subpanel { padding: 0.75rem; }
        .tour-page #tour-step-1 .form-label { margin-bottom: 0.35rem; font-size: 0.68rem; }
        .tour-page #tour-step-1 .form-control,
        .tour-page #tour-step-1 .form-select { min-height: 43px; padding: 0.55rem 0.7rem; font-size: 0.9rem !important; }
        .tour-page .tour-planner-controls { padding: 1rem; background: #fff; border: 1px solid #e1e6ed; border-radius: 0.85rem; }
        .tour-page .tour-summary-route { padding: 0; border: 0; }
        .tour-page #tour-summary-route-title { color: var(--tour-ink); font-size: 1rem; letter-spacing: 0; text-transform: none; }
        .tour-page #tour-summary-route-stops { gap: 0.55rem; margin-top: 0.8rem; }
        .tour-page #tour-summary-route-stops > li { align-items: flex-start; gap: 0.65rem; padding: 0.7rem; border: 1px solid #edf0f4; border-radius: 0.7rem; background: #fbfcfd; }
        .tour-page .tour-add-day { margin-top: 0.65rem; border: 1px dashed #cbd5e1; border-radius: 0.65rem; padding: 0.55rem 0.75rem; color: #475569; background: #fff; font-size: 0.78rem; font-weight: 650; }
        .tour-page .tour-add-day:hover { border-color: var(--tour-primary); color: var(--tour-primary); background: var(--tour-primary-soft); }
        .tour-page .tour-add-day:disabled { cursor: not-allowed; opacity: 0.5; }
        .tour-page .tour-summary-day-num { width: 1.6rem; height: 1.6rem; font-size: 0.73rem; }
        .tour-page .tour-summary-route-day-text { font-size: 0.82rem; }
        .tour-page .tour-summary-route-locations { margin-top: 0.3rem; font-size: 0.72rem; }
        .tour-page .tour-summary-head { padding: 1rem 1.1rem; background: #111827; }
        .tour-page .tour-summary-head h2 { font-size: 1.08rem; }
        .tour-page .tour-summary-body { padding: 1rem 1.1rem; }
        .tour-page .tour-sidebar-vehicle legend { color: var(--tour-ink); font-size: 0.85rem; font-weight: 750; letter-spacing: 0; text-transform: none; }
        .tour-page .tour-summary-fact-card { padding: 0.6rem 0.7rem; }
        .tour-page .tour-summary-fact-card dt { font-size: 0.6rem; }
        .tour-page .tour-summary-fact-card dd { font-size: 0.77rem; }
        .tour-page .tour-summary-map { padding: 0.75rem; background: #f8fafc; }
        .tour-page #tour-route-map { min-height: 210px; }
        .tour-page .tour-summary-total-amount { font-size: 1.65rem; }
        .tour-page .tour-summary-cta-primary { min-height: 48px; }
        .tour-page .tour-guarantee-box { margin: 0; padding: 0.9rem 1rem; border-radius: 0.75rem; }
        .tour-page .tour-guarantee-title { font-size: 0.82rem; }
        .tour-page .tour-guarantee-copy { font-size: 0.76rem; }
        .tour-page .tour-start-bar { margin-top: 1.15rem; padding: 0.9rem 1rem; background: #fff; border: 1px solid rgba(226, 232, 240, 0.9); border-radius: 0.85rem; color: var(--tour-ink); box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12); }
        .tour-page .tour-ai-prompt-row { align-items: stretch; }
        .tour-page .tour-ai-prompt-row textarea { min-height: 44px; max-height: 100px; resize: vertical; background: #f8fafc; }
        .tour-page #tour-ai-helper { padding: 0; border: 0; border-radius: 0; background: transparent; box-shadow: none; }
        .tour-page #tour-quick-start { margin-top: 0.7rem; padding-top: 0.7rem; border-top: 1px solid #edf0f4; }
        .tour-page #tour-quick-start strong { display: block; margin: 0; color: #475569; font-size: 0.72rem; font-weight: 650; }
        .tour-page .tour-start-fresh { border: 0; padding: 0.25rem 0; color: #64748b; background: transparent; font-size: 0.72rem; font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
        .tour-page .tour-start-fresh:hover { color: var(--tour-primary); }
        .tour-page #tour-quick-templates .tour-quick-start-list { gap: 0.5rem !important; }
        .tour-page #tour-quick-templates [data-quick-package],
        .tour-page #tour-quick-templates [data-quick-preset] { min-height: 38px; padding: 0.4rem 0.7rem; border-radius: 0.6rem !important; font-size: 0.75rem; }
        .tour-page .tour-summary-advice-card { padding: 0.75rem 0.9rem; }
        @media (max-width: 991.98px) {
            .tour-page .tour-hero-inner { grid-template-columns: minmax(0, 1fr); gap: 0.9rem; }
            .tour-page #tour-form > .col-lg-8,
            .tour-page #tour-form > .tour-summary-aside { width: 100%; }
            .tour-page #tour-form > .tour-summary-aside { position: static; }
        }

        @media (max-width: 767.98px) {
            .tour-page .tour-hero { padding: 1.05rem 0 1.2rem; }
            .tour-hero-inner { grid-template-columns: minmax(0, 1fr); gap: 1rem; }
            .tour-page .tour-trust-grid { padding: 0.25rem 0 0; border: 0; }
            .tour-page .tour-trust-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.5rem 0.7rem; }
            .tour-page .tour-trust-item { font-size: 0.66rem; }
            .tour-page .tour-start-bar { margin-top: 0.9rem; padding: 0.75rem; }
            .tour-page .tour-ai-prompt-row { flex-wrap: wrap; }
            .tour-page .tour-ai-prompt-row textarea { flex: 1 1 100%; }
            .tour-page #tour-ai-suggest { width: 100%; }
            .tour-page #tour-quick-templates .tour-quick-start-list { flex-wrap: nowrap !important; overflow-x: auto; padding-bottom: 0.2rem; }
            .tour-page #tour-quick-templates [data-quick-package],
            .tour-page #tour-quick-templates [data-quick-preset] { flex: 0 0 auto; }
            .tour-page main.container { padding-top: 0.8rem !important; }
            .tour-page #tour-form > .col-lg-8 { gap: 0.8rem !important; }
            .tour-page #tour-step-1 { padding: 0.85rem !important; }
            .tour-page #tour-step-1 .row { --bs-gutter-x: 0.65rem; --bs-gutter-y: 0.65rem; }
            .tour-page .tour-planner-controls { padding: 0.85rem; }
            .tour-page .tour-summary-aside { gap: 0.75rem !important; }
            .tour-page .tour-summary-body { padding: 0.85rem; }
            .tour-page .tour-summary-facts { gap: 0.35rem; }
            .tour-page #tour-route-map { min-height: 175px; }
            .tour-page .tour-mobile-summary { padding: 0.55rem 0.4rem !important; }
            .tour-page .tour-mobile-summary .container { padding-right: 0.25rem; padding-left: 0.25rem; }
        }

        @media (max-width: 479.98px) {
            .tour-trust-grid { grid-template-columns: minmax(0, 1fr); gap: 0.55rem; }
        }

        /* Cards & Step Headers */
        .tour-card {
            background: var(--tour-surface);
            border: 1px solid var(--tour-border);
            border-radius: 0.9rem;
            box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.04);
        }

        .tour-card-header {
            display: flex;
            align-items: center;
            gap: 0.875rem;
            padding-bottom: 1rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid #f1f5f9;
        }

        #tour-step-1 { padding: 0.65rem 0.75rem !important; }
        #tour-step-1 .tour-card-header { padding-bottom: 0.35rem; margin-bottom: 0.45rem; }
        #tour-step-2 .tour-card-header { padding-bottom: 0.65rem; margin-bottom: 0.85rem; }
        #tour-step-1 .tour-subpanel { padding: 0.35rem 0.55rem; }
        #tour-step-1 .tour-subpanel-title { margin-bottom: 0.4rem; }
        #tour-step-1 .form-label { margin-bottom: 0.15rem; }
        #tour-step-1 .form-control { min-height: 40px; padding: 0.35rem 0.65rem; font-size: 0.95rem !important; line-height: 1.35; }
        #tour-custom-fields:empty { display: none; }

        .tour-step-badge {
            width: 2.125rem;
            height: 2.125rem;
            border-radius: 9999px;
            background: var(--tour-primary);
            color: #ffffff;
            font-size: 0.875rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .tour-card-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--tour-ink);
            margin: 0;
        }

        .tour-card-subtitle {
            font-size: 0.8125rem;
            color: var(--tour-muted);
            margin: 0.15rem 0 0;
        }

        /* Forms & Controls (Modern Web Guidance) */
        .tour-page .form-label,
        .tour-page .tour-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--tour-ink-soft);
            margin-bottom: 0.375rem;
        }

        .tour-page .form-control,
        .tour-page .form-select {
            font-size: max(1rem, 0.9375rem);
            min-height: 44px;
            border-radius: 0.5rem;
            border-color: #cbd5e1;
            color: var(--tour-ink);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .tour-page .form-select-sm,
        .tour-page .form-control-sm {
            min-height: 38px;
            font-size: max(0.875rem, 14px);
        }

        .tour-page .select2-container { width: 100% !important; font-size: 1rem; }
        .tour-page .select2-container--default .select2-selection--single,
        .tour-page .select2-container--default .select2-selection--multiple {
            min-height: 44px;
            border: 1px solid #cbd5e1;
            border-radius: 0.5rem;
            background: #fff;
        }
        .tour-page .tour-day-card .select2-container--default .select2-selection--single { min-height: 38px; }
        .tour-page .select2-container--default .select2-selection--single .select2-selection__rendered { padding: 0.45rem 2rem 0.45rem 0.75rem; line-height: 1.5; color: var(--tour-ink); }
        .tour-page .tour-day-card .select2-container--default .select2-selection--single .select2-selection__rendered { padding-top: 0.35rem; padding-bottom: 0.35rem; }
        .tour-page .select2-container--default .select2-selection--single .select2-selection__arrow { height: 42px; }
        .tour-page .tour-day-card .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
        .tour-page .select2-container--default .select2-selection--multiple .select2-selection__rendered { display: flex; flex-wrap: wrap; gap: 0.25rem; padding: 0.25rem 0.5rem; }
        .tour-page .select2-container--default .select2-selection--multiple .select2-search--inline .select2-search__field { min-height: 28px; margin-top: 0.25rem; }
        .tour-page .select2-dropdown { border-color: #cbd5e1; }
        .tour-page .select2-container--default .select2-results__option--highlighted[aria-selected] { background: var(--tour-primary); }
        .tour-page .select2-container--focus .select2-selection { border-color: var(--tour-primary); box-shadow: 0 0 0 3px var(--tour-primary-ring); }

        .tour-page .form-control:focus,
        .tour-page .form-select:focus {
            border-color: var(--tour-primary);
            box-shadow: 0 0 0 3px var(--tour-primary-ring);
        }

        .tour-page .form-control:focus-visible,
        .tour-page .form-select:focus-visible,
        .tour-page button:focus-visible,
        .tour-page a:focus-visible,
        .tour-page summary:focus-visible {
            outline: 2px solid var(--tour-primary);
            outline-offset: 2px;
        }

        .tour-page :is(input, select, textarea):user-invalid {
            border-color: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12);
        }

        .tour-subpanel {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            padding: 1rem 1.125rem;
            clear: both;
            width: 100%;
        }

        #tour-day-settings,
        #tour-destinations {
            clear: both;
        }

        #tour-route-map {
            height: 260px;
            min-height: 220px;
            border: 1px solid #d7e0ea;
            border-radius: 12px;
            background: #f3f6f8;
            z-index: 0;
        }

        @media (max-width: 991.98px) {
            #tour-route-map {
                height: 260px;
            }
        }

        /* Stepper +/- Controls for Mobile-Friendly Counters */
        .tour-stepper {
            display: flex;
            align-items: stretch;
            border: 1px solid #cbd5e1;
            border-radius: 0.5rem;
            background: #ffffff;
            overflow: hidden;
            min-height: 40px;
        }

        .tour-stepper-btn {
            width: 38px;
            min-height: 40px;
            border: 0;
            background: #f8fafc;
            color: var(--tour-ink);
            font-size: 1.125rem;
            font-weight: 700;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 0.12s ease, color 0.12s ease;
            flex-shrink: 0;
        }

        .tour-stepper-btn:hover {
            background: var(--tour-primary-soft);
            color: var(--tour-primary);
        }

        .tour-stepper .form-control {
            border: 0 !important;
            border-radius: 0 !important;
            text-align: center;
            font-weight: 700;
            padding: 0.45rem 0.25rem !important;
            min-width: 0;
            box-shadow: none !important;
            -moz-appearance: textfield;
        }

        .tour-stepper .form-control::-webkit-outer-spin-button,
        .tour-stepper .form-control::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        .tour-subpanel-title {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--tour-muted);
            margin-bottom: 0.75rem;
        }

        /* Selectable Option Cards (Vehicle Tiers & Destinations) */
        .tour-option {
            border: 1px solid #dbe3ec;
            border-radius: 0.85rem;
            padding: 1rem;
            height: 100%;
            background: var(--tour-surface);
            transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
        }

        .tour-class-option { padding: 0.5rem 0.65rem; border-radius: 0.7rem; min-height: 4.25rem; }
        .tour-class-rates { display: flex; flex-wrap: wrap; gap: 0.25rem 0.6rem; margin-top: 0.45rem; padding: 0.3rem 0.45rem; border-radius: 0.4rem; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 0.68rem; color: var(--tour-ink-soft); }
        .tour-class-rates strong { color: var(--tour-ink); font-weight: 700; }
        .tour-class-option .tour-class-meta { padding-top: 0.2rem; gap: 0.85rem !important; }
        .tour-sidebar-vehicle { border-bottom: 1px solid #f1f5f9 !important; }
        .tour-sidebar-vehicle #tour-class-cards > .col-md-6 { flex: 0 0 100%; width: 100%; }
        .tour-sidebar-vehicle .tour-class-option { min-height: 0; padding: 0.35rem 0.5rem; border-radius: 0.6rem; gap: 0.1rem; }
        .tour-sidebar-vehicle .tour-class-option strong { font-size: 0.78rem; line-height: 1.2; }
        .tour-sidebar-vehicle .tour-class-choice { margin: 0.3rem !important; }
        .tour-sidebar-vehicle .tour-class-option .tour-class-meta { padding-top: 0.1rem; gap: 0.65rem !important; font-size: 0.68rem !important; }
        .tour-sidebar-vehicle .tour-class-capacity i { font-size: 0.72rem; }
        .tour-sidebar-vehicle .tour-class-price { max-width: 48%; }
        .tour-sidebar-vehicle .tour-class-price strong { font-size: 0.76rem; }
        .tour-sidebar-vehicle .tour-class-price small { font-size: 0.58rem; }
        .tour-class-capacity { display: inline-flex; align-items: center; gap: 0.3rem; }
        .tour-class-capacity i { color: var(--tour-muted); font-size: 0.85rem; }
        .tour-class-price { max-width: 48%; text-align: right; line-height: 1.2; }
        .tour-class-price strong { display: block; color: var(--tour-primary); font-size: 0.95rem; }
        .tour-class-price small { display: block; font-size: 0.65rem; }
        .tour-page .iti { width: 100%; }
        .tour-itinerary-day { border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.85rem 0.95rem; background: #fff; transition: border-color 0.15s ease; }
        .tour-itinerary-day:hover { border-color: #cbd5e1; }
        .tour-itinerary-day + .tour-itinerary-day { margin-top: 0.65rem; }
        .tour-itinerary-route { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 0.2rem; width: fit-content; font-size: 0.85rem; line-height: 1.2; color: #14213d; }
        .tour-itinerary-route-label { color: var(--tour-muted); font-weight: 600; }
        .tour-itinerary-route-place { color: #14213d; font-weight: 700; }
        .tour-itinerary-end-note { color: var(--tour-muted); font-size: 0.72rem; font-weight: 500; white-space: nowrap; }
        .tour-location-trigger { display: inline-flex; align-items: center; gap: 0.25rem; max-width: 100%; padding: 0; border: 0; border-bottom: 1px dashed #94a3b8; background: transparent; color: var(--tour-primary); font: inherit; font-weight: 700; text-align: left; cursor: pointer; }
        .tour-location-trigger:hover:not(:disabled) { border-bottom-color: var(--tour-primary); color: var(--tour-primary-dark); }
        .tour-location-trigger:focus-visible { outline: 3px solid var(--tour-primary-ring); outline-offset: 3px; border-radius: 2px; }
        .tour-location-trigger:disabled { border-bottom-color: transparent; color: #14213d; cursor: default; }
        .tour-location-picker { position: fixed; z-index: 1100; width: max-content; min-width: min(14rem, calc(100vw - 1.5rem)); max-width: min(21rem, calc(100vw - 1.5rem)); padding: 0.45rem; border: 1px solid #dbe3ed; border-radius: 0.75rem; background: #fff; box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16); }
        .tour-location-picker[data-inline-search="true"] > div:first-child,
        .tour-location-picker[data-inline-search="true"] #tour-location-search { display: none; }
        .tour-location-picker > div:first-child { margin-bottom: 0.35rem !important; }
        .tour-location-picker > div:first-child strong { font-size: 0.76rem; }
        .tour-location-picker > div:first-child .btn-close { width: 0.6rem; height: 0.6rem; padding: 0.2rem; }
        .tour-location-picker .form-control-sm { min-height: 32px; padding: 0.3rem 0.5rem; font-size: 0.76rem; }
        .tour-location-picker-options { max-height: min(14rem, 40vh); overflow-y: auto; margin-top: 0.3rem; }
        .tour-location-option { display: flex; width: 100%; align-items: baseline; gap: 0.35rem; padding: 0.34rem 0.45rem; border: 0; border-radius: 0.45rem; background: transparent; color: var(--tour-ink); text-align: left; }
        .tour-location-option span { min-width: 0; overflow: hidden; font-size: 0.8rem; text-overflow: ellipsis; white-space: nowrap; }
        .tour-location-option:hover, .tour-location-option[aria-selected="true"] { background: #eff6ff; color: var(--tour-primary-dark); }
        .tour-location-option small { min-width: 0; overflow: hidden; color: var(--tour-muted); font-size: 0.66rem; text-overflow: ellipsis; white-space: nowrap; }
        .tour-itinerary-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; margin-top: 0.1rem !important; font-size: 0.72rem; line-height: 1.15; color: var(--tour-muted); }
        .tour-itinerary-warning { display: flex; width: fit-content; align-items: center; gap: 0.35rem; font-size: 0.72rem; font-weight: 600; color: #92400e; background: #fef3c7; border: 1px solid #fde68a; border-radius: 0.4rem; padding: 0.25rem 0.55rem; margin-top: 0.4rem; }
        .tour-text-action { background: none; border: 0; padding: 0; color: var(--tour-primary); font-size: 0.8rem; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 0.25rem; cursor: pointer; }
        .tour-text-action:hover { text-decoration: underline; color: var(--tour-primary-dark); }
        .tour-itinerary-actions { color: var(--tour-primary); font-size: 0.78rem; font-weight: 600; background: none; border: 0; padding: 0.15rem 0; display: inline-flex; align-items: center; gap: 0.3rem; cursor: pointer; }
        .tour-itinerary-actions:hover { text-decoration: underline; color: var(--tour-primary-dark); }

        /* Edit Day Modal Redesign */
        #tour-day-editor .modal-dialog { max-height: calc(100dvh - 2rem); }
        #tour-day-editor .modal-content { border: 0; border-radius: 0.95rem; overflow: hidden; max-height: calc(100dvh - 2rem); display: flex; flex-direction: column; }
        #tour-day-editor .modal-header { padding: 0.65rem 1rem; border-bottom: 1px solid var(--tour-border); background: #fff; flex-shrink: 0; }
        #tour-day-editor .modal-body { padding: 0.75rem 1rem; background: #f8fafc; overflow-y: auto !important; -webkit-overflow-scrolling: touch; flex: 1 1 auto; min-height: 0; }
        #tour-day-editor .modal-footer { padding: 0.75rem 1.25rem; padding-bottom: calc(0.75rem + env(safe-area-inset-bottom)); border-top: 1px solid var(--tour-border); background: #fff; flex-shrink: 0; }
        @media (max-width: 767.98px) {
            #tour-day-editor .modal-dialog { margin: 0; max-width: 100%; height: 100dvh; max-height: 100dvh; }
            #tour-day-editor .modal-content { height: 100dvh; max-height: 100dvh; border-radius: 0; }
            #tour-day-editor .modal-header { padding: 0.75rem 1rem; }
            #tour-day-editor .modal-body { padding: 0.75rem 1rem; }
            #tour-day-editor .modal-footer { padding: 0.75rem 1rem calc(0.75rem + env(safe-area-inset-bottom)); }
        }
        .tour-editor-top-panel { background: #fff; border: 1px solid var(--tour-border); border-radius: 0.75rem; padding: 0.55rem 0.7rem; }
        .tour-category-scroll { display: flex; flex-wrap: nowrap; overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none; gap: 0.35rem; padding-bottom: 0.1rem; }
        .tour-category-scroll::-webkit-scrollbar { display: none; }
        .tour-stop-chip { border: 0; border-radius: 999px; padding: 0 0.6rem; background: #eef8f4; color: #155f4b; font-size: 0.72rem; font-weight: 600; display: inline-flex; align-items: center; gap: 0.3rem; }
        .tour-stop-chip:hover { background: #dcfce7; }
        .tour-category-chip { display: inline-flex; align-items: center; justify-content: center; border-radius: 999px; white-space: nowrap; flex-shrink: 0; min-height: 34px; padding: 0.25rem 0.6rem; line-height: 1.2; font-size: 0.78rem; font-weight: 600; }
        .tour-category-chip.active { background: #14213d; border-color: #14213d; color: #fff; }
        .tour-highlight-category { display: inline-block; font-size: 0.62rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: var(--tour-primary); }
        .tour-card-day-status .tour-stop-chip,
        .tour-other-day-badge { display: inline-block; border: 0; border-radius: 0; padding: 0; background: transparent; font-size: 0.65rem; font-weight: 700; }
        .tour-card-day-status .tour-stop-chip { color: #155f4b; }
        .tour-other-day-badge { color: #0369a1; }
        .tour-place-desc { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        #tour-day-editor .tour-highlight-item .form-check-label { line-height: 1.25; }
        #tour-day-editor .tour-highlight-item > .tour-option { height: auto; padding: 0.6rem 0.7rem; }

        label.tour-option {
            cursor: pointer;
        }

        .tour-option:hover {
            border-color: var(--tour-primary-border);
        }

        .tour-option:has(input.tour-class-choice:checked),
        .tour-option:has(input.tour-destination:checked),
        .tour-option:has(input.tour-activity:checked) {
            border: 2px solid var(--tour-primary);
            background: var(--tour-primary-soft);
            box-shadow: 0 4px 14px -2px var(--tour-primary-ring);
        }


        .tour-page .form-check-input:checked {
            background-color: var(--tour-primary);
            border-color: var(--tour-primary);
        }

        .tour-page .form-check-input:focus {
            border-color: var(--tour-primary);
            box-shadow: 0 0 0 3px var(--tour-primary-ring);
        }

        /* Day Cards */
        .tour-day-card {
            border: 1px solid var(--tour-border);
            border-radius: 0.75rem;
            padding: 1rem;
            background: #f8fafc;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .tour-day-card:hover {
            background: var(--tour-surface);
            border-color: #cbd5e1;
        }

        .tour-day-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.625rem;
            border-radius: 0.375rem;
            background: var(--tour-primary);
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        /* AI Helper Box */
        .tour-ai-box {
            background: var(--tour-primary-soft);
            border: 1px solid var(--tour-primary-border);
            border-radius: 0.85rem;
            padding: 0.75rem 0.875rem;
        }
        .tour-ai-prompt-row { display: flex; align-items: center; gap: 0.4rem; padding: 0.3rem 0.4rem 0.3rem 0.75rem; border: 1px solid var(--tour-primary-border); border-radius: 0.75rem; background: #fff; }
        .tour-ai-prompt-row > i { flex: 0 0 auto; color: var(--tour-primary); }
        #tour-prompt { flex: 1 1 auto; width: 0; min-width: 0; min-height: 42px; padding: 0.55rem 0.15rem; border: 0; background: transparent; box-shadow: none; resize: none; overflow-y: hidden; }
        #tour-prompt:focus { outline: 0; box-shadow: none; }
        #tour-ai-suggest { flex: 0 0 auto; min-height: 38px; padding: 0.35rem 0.75rem; font-size: 0.9rem; }
        @media (max-width: 575.98px) { .tour-ai-box { padding: 0.55rem; } .tour-ai-prompt-row { gap: 0.3rem; padding-left: 0.55rem; } #tour-ai-suggest { padding-inline: 0.55rem; font-size: 0.82rem; } }

        #tour-form { position: relative; }
        .tour-ai-overlay {
            position: fixed;
            inset: auto 0 1rem;
            z-index: 1080;
            display: flex;
            justify-content: center;
            padding: 0 1rem;
            pointer-events: none;
        }
        .tour-ai-overlay[hidden] { display: none; }
        .tour-ai-overlay-card {
            display: flex;
            align-items: center;
            gap: 1rem;
            max-width: min(25rem, calc(100% - 2rem));
            padding: 1.1rem 1.4rem;
            border: 1px solid var(--tour-primary-border);
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.14);
        }
        .tour-ai-overlay .spinner-border { width: 2rem; height: 2rem; color: var(--tour-primary); flex: 0 0 auto; }

        /* Theme Buttons */
        .tour-btn-primary {
            background-color: var(--tour-primary);
            border-color: var(--tour-primary);
            color: #ffffff;
            font-weight: 700;
            border-radius: 0.55rem;
            min-height: 44px;
            padding: 0.65rem 1.35rem;
            transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
        }

        .tour-btn-primary:hover,
        .tour-btn-primary:focus-visible {
            background-color: var(--tour-primary-dark);
            border-color: var(--tour-primary-dark);
            color: #ffffff;
            box-shadow: 0 8px 18px -4px var(--tour-primary-ring);
        }

        .tour-btn-primary:disabled {
            background-color: var(--tour-primary);
            border-color: var(--tour-primary);
            opacity: 0.65;
        }

        .tour-btn-outline {
            background-color: transparent;
            border: 1.5px solid var(--tour-primary);
            color: var(--tour-primary);
            font-weight: 600;
            border-radius: 0.55rem;
            min-height: 42px;
            padding: 0.5rem 1.1rem;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .tour-btn-outline:hover,
        .tour-btn-outline:focus-visible {
            background-color: var(--tour-primary-soft);
            color: var(--tour-primary-dark);
        }

        /* Route Timeline */
        .tour-route-stop {
            border-left: 2px solid #cbd5e1;
            margin-left: 0.55rem;
            padding: 0 0 1.1rem 1.25rem;
            position: relative;
        }

        .tour-route-stop::before {
            content: "";
            position: absolute;
            left: -0.42rem;
            top: 0.25rem;
            width: 0.7rem;
            height: 0.7rem;
            border-radius: 50%;
            background: var(--tour-primary);
        }

        .tour-route-stop:last-child {
            border: 0;
            padding-bottom: 0;
        }
        .tour-route-feedback { border: 1px solid var(--tour-border); border-radius: 0.65rem; background: #f8fafc; color: var(--tour-ink-soft); padding: 0.7rem 0.8rem; font-size: 0.8rem; line-height: 1.5; }
        .tour-route-review-card { height: 100%; padding: 0.85rem; border: 1px solid var(--tour-border); border-radius: 0.75rem; background: var(--tour-surface); color: var(--tour-ink); }
        .tour-route-review-card h3 { margin: 0 0 0.35rem; color: var(--tour-ink); font-size: 0.88rem; font-weight: 700; }
        .tour-route-review-distance { margin: 0 0 0.65rem; color: var(--tour-ink-soft); font-size: 0.78rem; }
        .tour-route-review-price { margin: 0 0 0.65rem; color: var(--tour-primary); font-size: 1rem; font-weight: 700; }
        .tour-route-review-request { margin: 0 0 0.65rem; color: var(--tour-ink-soft); font-size: 0.78rem; }
        .tour-route-selected { display: block; padding: 0.55rem 0.7rem; border: 1px solid var(--tour-border); border-radius: 0.55rem; color: var(--tour-ink-soft); font-size: 0.78rem; font-weight: 600; text-align: center; }
        .tour-route-review-card .tour-route-stop { font-size: 0.78rem; line-height: 1.55; }
        .tour-route-review-card .tour-btn-primary,
        .tour-route-review-card .tour-btn-outline { width: 100%; font-size: 0.8rem; }
        .tour-route-review-issues { margin: 0.75rem 0 0; color: var(--tour-ink-soft); font-size: 0.75rem; }

        /* Guarantee / Advisory Callout */
        .tour-guarantee-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 0.85rem;
            padding: 0.9rem 1rem;
            color: #1e293b;
        }

        .tour-guarantee-copy { font-size: 0.875rem; line-height: 1.5; }

        .tour-guarantee-title {
            color: #78350f;
            font-weight: 700;
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }

        /* Sidebar Cards */
        .tour-sidebar-card {
            background: var(--tour-surface);
            border: 1px solid var(--tour-border);
            border-radius: 1rem;
            box-shadow: 0 12px 30px -6px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .tour-planner-controls { margin-bottom: 0.9rem; }
        .tour-summary-head { background: #0f172a; color: #fff; padding: 0.9rem 1rem; }
        .tour-summary-head h2 { color: #fff; font-size: 1.05rem; font-weight: 800; margin: 0.4rem 0 0.1rem; letter-spacing: -0.015em; }
        .tour-summary-head .tour-summary-vehicle-sub { color: #cbd5e1; font-size: 0.78rem; display: block; }
        .tour-summary-duration { border-radius: 999px; background: var(--tour-primary); color: #fff; padding: 0.22rem 0.65rem; font-size: 0.66rem; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; white-space: nowrap; }
        .tour-summary-lock { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.75rem; font-weight: 700; color: #34d399; white-space: nowrap; }
        .tour-summary-lock-dot { width: 0.45rem; height: 0.45rem; border-radius: 999px; background: #10b981; }
        .tour-summary-body { padding: 0.85rem 1rem; }
        .tour-summary-facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.45rem; margin-bottom: 0.8rem; }
        .tour-summary-fact-card { background: #f8fafc; border: 1px solid #f1f5f9; border-radius: 0.65rem; padding: 0.45rem 0.6rem; min-width: 0; }
        .tour-summary-fact-card dt { color: #64748b; font-size: 0.62rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.18rem; }
        .tour-summary-fact-card dd { margin: 0; color: #0f172a; font-size: 0.8rem; font-weight: 700; line-height: 1.3; word-break: break-word; }
        .tour-summary-route { padding-bottom: 0.7rem; border-bottom: 1px solid #f1f5f9; }
        .tour-summary-route-label { font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: #94a3b8; margin-bottom: 0.4rem; }
        .tour-summary-route ol { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.35rem; font-size: 0.78rem; }
        .tour-summary-route li { display: flex; align-items: center; gap: 0.4rem; color: #334155; line-height: 1.35; }
        .tour-summary-route-day-text { flex: 1 1 auto; min-width: 0; }
        .tour-summary-route-locations { color: #64748b; font-size: 0.68rem; line-height: 1.25; }
        .tour-summary-route-locations .tour-location-trigger { font-size: inherit; }
        .tour-summary-route-edit { border: 0; padding: 0; background: transparent; color: var(--tour-primary); font-size: 0.7rem; font-weight: 700; cursor: pointer; }
        .tour-summary-route-edit:hover { text-decoration: underline; }
        .tour-summary-route-delete { flex: 0 0 auto; border: 0; padding: 0.1rem; background: transparent; color: var(--tour-primary); font-size: 0.72rem; }
        .tour-quick-start summary { color: #64748b; font-size: 0.73rem; font-weight: 700; cursor: pointer; }
        .tour-quick-start .btn { padding: 0.2rem 0.45rem; font-size: 0.68rem; }
        .tour-results .col-md-6 { width: 100%; }
        .tour-map-toggle { border: 0; padding: 0; background: transparent; color: var(--tour-primary); font-size: 0.78rem; font-weight: 700; line-height: 1.3; cursor: pointer; text-decoration: none; }
        .tour-map-toggle:hover { text-decoration: underline; }
        .tour-map-toggle:focus-visible { outline: 2px solid var(--tour-primary); outline-offset: 3px; border-radius: 2px; }
        .tour-map-stop-details { font-family: inherit; }
        .tour-map-stop-card { min-width: 190px; max-width: 260px; padding: 0.05rem; color: var(--tour-ink); }
        .tour-map-stop-card h4 { margin: 0 0 0.15rem; font-size: 0.85rem; line-height: 1.2; font-weight: 700; }
        .tour-map-stop-card p { margin: 0; color: var(--tour-muted); font-size: 0.72rem; line-height: 1.25; }
        .tour-map-stop-card + .tour-map-stop-card { border-top: 1px solid #e2e8f0; margin-top: 0.3rem; padding-top: 0.3rem; }
        .tour-summary-day-num { width: 1.25rem; height: 1.25rem; border-radius: 999px; background: #fef2f2; color: var(--tour-primary); font-size: 0.68rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; margin-top: 0.05rem; }
        .tour-summary-price { padding: 0.95rem 0; }
        .tour-summary-price-class { font-size: 0.78rem; color: #475569; font-weight: 500; }
        .tour-summary-breakdown { display: flex; flex-direction: column; gap: 0.3rem; padding-bottom: 0.75rem; border-bottom: 1px solid #f1f5f9; }
        .tour-summary-breakdown-line { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; font-size: 0.76rem; color: #475569; }
        .tour-summary-breakdown-line.is-included span:last-child { color: #059669; font-weight: 700; }
        .tour-summary-total { padding-top: 0.85rem; }
        .tour-summary-total-amount { color: var(--tour-primary); font-size: 1.55rem; font-weight: 800; line-height: 1; letter-spacing: -0.02em; }
        .tour-advance-note { margin: 0 0 0.85rem; padding: 0.55rem 0.7rem; border: 1px solid #fde68a; border-radius: 0.5rem; background: #fffbeb; color: #8b4b06; font-size: 0.68rem; line-height: 1.4; }
        .tour-summary-total-amount.is-pending { color: #64748b; font-size: 0.9rem; font-weight: 700; line-height: 1.2; letter-spacing: 0; }
        .tour-summary-cta-primary { border-radius: 0.7rem; min-height: 46px; font-size: 0.9rem; font-weight: 700; box-shadow: 0 6px 16px -4px var(--tour-primary-ring); }
        .tour-summary-cta-wa { border-radius: 0.7rem; min-height: 44px; font-size: 0.84rem; font-weight: 700; border: 1.5px solid #86efac; background: #f0fdf4; color: #15803d; display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; text-decoration: none; }
        .tour-summary-cta-wa:hover { background: #dcfce7; color: #166534; }
        .tour-summary-trust-list { display: flex; flex-direction: column; gap: 0.45rem; margin-top: 0.9rem; font-size: 0.73rem; color: #64748b; }
        .tour-summary-trust-list div { display: flex; align-items: center; gap: 0.5rem; }
        .tour-summary-trust-list i { color: var(--tour-primary); font-size: 0.82rem; flex-shrink: 0; }
        .tour-summary-advice-card { background: var(--tour-surface); border: 1px solid var(--tour-border); border-radius: 0.95rem; padding: 0.9rem 1.1rem; box-shadow: 0 4px 16px -2px rgba(15, 23, 42, 0.05); display: flex; align-items: center; gap: 0.85rem; text-decoration: none; color: inherit; transition: border-color 0.15s ease; }
        .tour-summary-advice-card:hover { border-color: var(--tour-primary-border); }
        .tour-summary-advice-avatar { width: 2.35rem; height: 2.35rem; border-radius: 999px; background: #fef2f2; color: var(--tour-primary); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 1rem; }
        .tour-summary-term { font-size: 0.76rem; }
        .tour-summary-term + .tour-summary-term { margin-top: 0.65rem; }
        .tour-summary-pay { width: 100%; }
        .tour-summary-request { width: 100%; }

        .tour-badge-guaranteed {
            display: inline-flex;
            align-items: center;
            padding: 0.2rem 0.55rem;
            border-radius: 0.375rem;
            background: var(--tour-emerald-soft);
            color: #065f46;
            border: 1px solid var(--tour-emerald-border);
            font-size: 0.7rem;
            font-weight: 700;
        }

        .tour-assistance-card {
            background: var(--tour-primary-soft);
            border: 1px solid var(--tour-primary-border);
            border-radius: 0.85rem;
            padding: 1rem 1.125rem;
        }

        .tour-assistance-link {
            color: var(--tour-primary);
            font-weight: 700;
            text-decoration: none;
        }

        .tour-assistance-link:hover {
            text-decoration: underline;
            color: var(--tour-primary-dark);
        }

        /* Modern Accordion (FAQ) */
        .tour-faq-section {
            background: var(--tour-surface);
            border-top: 1px solid var(--tour-border);
        }

        .tour-faq-item {
            background: #f8fafc;
            border: 1px solid var(--tour-border);
            border-radius: 0.65rem;
            overflow: hidden;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }

        .tour-faq-item[open] {
            background: var(--tour-surface);
            border-color: var(--tour-primary-border);
        }

        .tour-faq-item > summary {
            list-style: none;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.125rem;
            font-size: 0.9375rem;
            font-weight: 700;
            color: var(--tour-ink);
            cursor: pointer;
        }

        .tour-faq-item > summary::-webkit-details-marker {
            display: none;
        }

        .tour-faq-item > summary::before {
            content: "";
            inline-size: 0.65rem;
            block-size: 0.65rem;
            flex-shrink: 0;
            border-right: 2px solid var(--tour-primary);
            border-bottom: 2px solid var(--tour-primary);
            transform: rotate(-45deg);
            margin-inline-end: 0.25rem;
        }

        .tour-faq-item[open] > summary::before {
            transform: rotate(45deg);
        }

        @media (prefers-reduced-motion: no-preference) {
            .tour-faq-item > summary::before {
                transition: transform 0.2s ease;
            }

            .tour-faq-item::details-content {
                transition: block-size 0.25s ease-in-out, content-visibility 0.25s ease-in-out;
                transition-behavior: allow-discrete;
            }
        }

        .tour-faq-item::details-content {
            interpolate-size: allow-keywords;
            overflow: clip;
            contain: layout;
        }

        .tour-faq-item:not([open])::details-content {
            block-size: 0;
        }

        .tour-faq-body {
            padding: 0 1.125rem 1rem 2.25rem;
            font-size: 0.875rem;
            line-height: 1.6;
            color: var(--tour-muted);
        }

        .tour-muted {
            color: var(--tour-muted);
        }

        .tour-mobile-summary {
            z-index: 1030;
            padding-bottom: calc(0.5rem + env(safe-area-inset-bottom)) !important;
        }

        @media (max-width: 991.98px) {
            .tour-page {
                padding-bottom: 6rem;
            }
            body:has(.tour-mobile-summary) .whatsapp-float,
            body:has(.tour-mobile-summary) .call-float {
                bottom: 5.25rem !important;
            }
        }

        [hidden] {
            display: none !important;
        }
    </style>
@endpush

@section('content')
    @php
        $supportPhone = $settings['company_phone'] ?? '';
        $supportPhoneHref = preg_replace('/[^0-9+]/', '', $supportPhone);
        $supportWhatsapp = preg_replace('/[^0-9]/', '', $settings['company_whatsapp'] ?? $supportPhone);
    @endphp

    <div class="tour-page">
        <!-- Hero Banner -->
        <section class="tour-hero">
            <div class="container">
                <div class="tour-hero-inner">
                    <div class="tour-hero-copy">
                        <div class="tour-hero-eyebrow">
                            <span>Private Tours with a Driver</span>
                        </div>
                        <h1>Private Tours, Planned Around You</h1>
                        <p class="tour-hero-lead">
                            Choose a ready-made itinerary or build your own. Pick your dates, places, and activities—we’ll suggest a practical route and show pricing when available.
                        </p>
                    </div>
                    <div class="tour-trust-grid">
                        <div class="tour-trust-item">
                            <svg class="tour-trust-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"></path>
                            </svg>
                            <span>Experienced Tour Drivers</span>
                        </div>
                        <div class="tour-trust-item">
                            <svg class="tour-trust-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"></path>
                            </svg>
                            <span>Transparent Pricing</span>
                        </div>
                        <div class="tour-trust-item">
                            <svg class="tour-trust-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"></path>
                            </svg>
                            <span>Help Finding a Better Route</span>
                        </div>
                        <div class="tour-trust-item">
                            <svg class="tour-trust-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"></path>
                            </svg>
                            <span>Shared Secure Checkout</span>
                        </div>
                    </div>
                </div>
                    <section class="tour-start-bar" aria-label="Start planning your tour">
                        <div id="tour-ai-helper" class="tour-ai-box">
                            <label for="tour-prompt" class="visually-hidden">Describe your trip</label>
                            <div class="tour-ai-prompt-row">
                                <i class="bi bi-stars" aria-hidden="true"></i>
                                <textarea id="tour-prompt" class="form-control" rows="1" maxlength="2000"
                                    placeholder="Describe your trip in a few words, such as wildlife and quiet beaches"></textarea>
                                <button id="tour-ai-suggest" class="btn tour-btn-primary" type="button"><span id="tour-ai-button-label">Plan my trip</span></button>
                            </div>
                            @if (config('services.turnstile.enabled'))
                                <div id="tour-ai-turnstile" class="mt-2">
                                    <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-action="tour_ai_suggestion" data-theme="auto" data-appearance="interaction-only"></div>
                                </div>
                                @once
                                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                                @endonce
                            @endif
                            <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                <span id="tour-ai-status" class="small tour-muted" role="status" aria-live="polite"></span>
                            </div>
                        </div>
                        <section id="tour-quick-start" aria-label="Suggested tours" hidden>
                            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                <strong>Or start with a suggested route</strong>
                                <button type="button" id="tour-start-fresh" class="tour-start-fresh">Start from scratch</button>
                            </div>
                            <div id="tour-quick-templates" hidden></div>
                        </section>
                    </section>
            </div>
        </section>

        <main class="container py-4">
            <div id="tour-error" class="alert alert-danger mb-4" role="alert" hidden></div>
            <div id="tour-restore-banner" class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 shadow-sm" hidden>
                <div class="small">
                    <strong class="text-dark"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Previous trip plan found</strong>
                    <span class="tour-muted ms-1" id="tour-restore-meta"></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" id="tour-restore-apply" class="btn btn-sm tour-btn-primary">Restore draft</button>
                    <button type="button" id="tour-restore-dismiss" class="btn btn-sm btn-outline-secondary">Dismiss</button>
                </div>
            </div>

            <div id="tour-loading" class="tour-card p-5 text-center">
                <div class="spinner-border text-secondary mb-3" role="status" aria-hidden="true"></div>
                <p class="mb-0 fw-semibold">Loading available tours and places…</p>
            </div>

            <form id="tour-form" class="row g-4 align-items-start" hidden>
                <button id="tour-plan" type="submit" hidden aria-hidden="true" tabindex="-1"></button>
                <span id="tour-working" hidden aria-hidden="true"></span>
                <div id="tour-ai-overlay" class="tour-ai-overlay" role="status" aria-live="polite" hidden>
                    <div class="tour-ai-overlay-card">
                        <span class="spinner-border" aria-hidden="true"></span>
                        <span><strong class="d-block">Crafting your trip plan</strong><span class="small tour-muted">Reviewing your details and shaping a route…</span></span>
                    </div>
                </div>
                <!-- Trip planning workspace -->
                <div class="col-lg-8 d-flex flex-column gap-4">
                    <!-- STEP 1: Trip Essentials & Vehicle Tier -->
                    <section id="tour-step-1" class="tour-card p-3 p-md-3">
                        <div class="tour-card-header">
                            <span class="tour-step-badge">1</span>
                            <div>
                                <h2 class="tour-card-title">Trip Details</h2>
                                <p class="tour-card-subtitle">Set your pickup, drop-off, dates and group size.</p>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label for="tour-start-location" class="form-label">Pickup location *</label>
                                <input id="tour-start-location" class="form-control tour-endpoint-input" type="text" autocomplete="off" placeholder="Type a town, airport or address" data-location-target="start" role="combobox" aria-autocomplete="list" aria-haspopup="dialog" aria-controls="tour-location-picker" aria-expanded="false" required>
                            </div>
                            <div class="col-md-6">
                                <label for="tour-end-location" class="form-label">Drop-off location *</label>
                                <input id="tour-end-location" class="form-control tour-endpoint-input" type="text" autocomplete="off" placeholder="Type a town, airport or address" data-location-target="finish" role="combobox" aria-autocomplete="list" aria-haspopup="dialog" aria-controls="tour-location-picker" aria-expanded="false" required>
                            </div>
                        </div>

                        <div class="row g-2 mb-1">
                            <div class="col-md-6" id="tour-package-field">
                                <label for="tour-package" class="form-label">Ready-made tour <span class="text-lowercase fw-normal tour-muted">(optional)</span></label>
                                <select id="tour-package" class="form-select no-nice">
                                    <option value="">Choose later</option>
                                </select>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label for="tour-date" class="form-label">Start date *</label>
                                <input id="tour-date" type="date" class="form-control" required>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label for="tour-days" class="form-label">Number of days *</label>
                                <input id="tour-days" type="number" class="form-control" min="1" max="60" value="3" required>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <label for="tour-time" class="form-label">Daily start time *</label>
                                <input id="tour-time" type="time" class="form-control" value="09:00" required>
                            </div>
                        </div>

                        <!-- Party Size & Baggage Sub-panel -->
                        <fieldset class="tour-subpanel mb-1">
                            <div class="row">
                                <div class="col-6 col-md-4">
                                    <label for="tour-adults" class="form-label">Adults *</label>
                                    <div class="tour-stepper">
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-adults" data-step-delta="-1" aria-label="Decrease adults">−</button>
                                        <input id="tour-adults" type="number" class="form-control" min="0" max="100" value="2" required>
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-adults" data-step-delta="1" aria-label="Increase adults">+</button>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4">
                                    <label for="tour-children" class="form-label">Children *</label>
                                    <div class="tour-stepper">
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-children" data-step-delta="-1" aria-label="Decrease children">−</button>
                                        <input id="tour-children" type="number" class="form-control" min="0" max="100" value="0" required>
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-children" data-step-delta="1" aria-label="Increase children">+</button>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4">
                                    <label for="tour-luggage" class="form-label">Luggage *</label>
                                    <div class="tour-stepper">
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-luggage" data-step-delta="-1" aria-label="Decrease luggage">−</button>
                                        <input id="tour-luggage" type="number" class="form-control" min="0" max="100" value="0" required>
                                        <button type="button" class="tour-stepper-btn" data-step-target="tour-luggage" data-step-delta="1" aria-label="Increase luggage">+</button>
                                    </div>
                                </div>
                            </div>
                            <div id="tour-capacity-warning" class="alert alert-warning py-2 px-3 small mt-2 mb-0" hidden></div>
                        </fieldset>

                        <div id="tour-custom-fields" class="row g-3 mb-4"></div>

                    </section>

                    <!-- Transparency & Planning Guarantee Callout -->
                    <div class="tour-guarantee-box">
                        <div class="d-flex align-items-start gap-3">
                            <svg width="22" height="22" class="flex-shrink-0 mt-1" style="color: #b45309;" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                            </svg>
                            <div class="tour-guarantee-copy">
                                <h3 class="tour-guarantee-title">Before You Book</h3>
                                <p class="mb-0">
                                    <strong>Activity tickets:</strong> The price covers travel between places. Entry tickets and activity bookings are not included.
                                </p>
                            </div>
                        </div>
                    </div>

                    <section id="tour-step-2" class="tour-planner-controls" aria-labelledby="tour-summary-route-title">
                        <div id="tour-day-settings" hidden></div>
                        <select id="tour-start" class="d-none no-nice" aria-hidden="true" tabindex="-1"><option value="">Choose a place</option></select>
                        <section class="tour-summary-route" aria-labelledby="tour-summary-route-title">
                            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="tour-step-badge" aria-hidden="true">2</span>
                                    <div>
                                        <h2 id="tour-summary-route-title" class="tour-summary-route-label mb-1">Day-by-day route builder</h2>
                                        <p class="small tour-muted mb-0">Add places or activities for each day. You can adjust the route at any time.</p>
                                    </div>
                                </div>
                                <span id="tour-stop-count" class="small tour-muted">0 stops added</span>
                            </div>
                            <div id="tour-optimize-actions" class="d-flex flex-wrap align-items-center gap-2 mt-2 mb-2" hidden>
                                <button type="button" id="tour-optimize-route" class="tour-text-action"><i class="bi bi-arrow-down-up" aria-hidden="true"></i> Optimize stop order</button>
                                <button type="button" id="tour-optimize-plan" class="tour-text-action"><i class="bi bi-stars" aria-hidden="true"></i> Optimize entire plan</button>
                                <button type="button" id="tour-undo-optimize" class="tour-text-action text-secondary" hidden><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Revert</button>
                            </div>
                            <ol id="tour-summary-route-stops" aria-live="polite">
                                <li><span class="tour-summary-day-num">1</span><span class="tour-summary-route-day-text">Choose places to build your route</span></li>
                            </ol>
                            <button id="tour-add-day" type="button" class="tour-add-day"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add a day</button>
                            <div id="tour-location-picker" class="tour-location-picker" role="dialog" aria-label="Choose a tour location" hidden>
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2"><strong class="small">Search for a location</strong><button id="tour-location-picker-close" class="btn-close" type="button" aria-label="Close place selector"></button></div>
                                <label for="tour-location-search" class="visually-hidden">Search locations</label>
                                <input id="tour-location-search" class="form-control form-control-sm" type="search" placeholder="Search locations…" autocomplete="off">
                                <div id="tour-location-google-options" class="tour-location-picker-options" role="listbox" aria-label="Google locations"></div>
                            </div>
                            <div id="tour-results" class="tour-results mt-3" hidden></div>
                        </section>
                    </section>
                </div>

                <!-- RIGHT COLUMN: Tour Summary -->
                <aside class="col-lg-4 tour-summary-aside d-flex flex-column gap-3">
                    <div class="tour-sidebar-card">
                        <header class="tour-summary-head">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span id="tour-summary-duration" class="tour-summary-duration">3 Days / 2 Nights</span>
                            </div>
                            <h2>Private Island Tour Summary</h2>
                            <span id="tour-summary-vehicle" class="tour-summary-vehicle-sub">Choose your vehicle</span>
                        </header>

                        <div class="tour-summary-body">
                            <dl class="tour-summary-facts" aria-live="polite">
                                <div class="tour-summary-fact-card">
                                    <dt>Trip Dates</dt>
                                    <dd id="tour-summary-dates">Choose your travel dates</dd>
                                </div>
                                <div class="tour-summary-fact-card">
                                    <dt>Party Size</dt>
                                    <dd id="tour-summary-travellers">2 Adults</dd>
                                </div>
                                <div class="tour-summary-fact-card">
                                    <dt>Start Location</dt>
                                    <dd id="tour-summary-pickup">Choose a place</dd>
                                </div>
                                <div class="tour-summary-fact-card">
                                    <dt>Driver Language</dt>
                                    <dd>Fluent English</dd>
                                </div>
                            </dl>

                            <fieldset class="tour-sidebar-vehicle border-0 p-0 mb-3 pb-3">
                                <legend class="tour-summary-route-label mb-2">Choose your private vehicle *</legend>
                                <div id="tour-class-cards" class="tour-sidebar-vehicles row g-2" role="radiogroup" aria-label="Choose a vehicle type"></div>
                                <select id="tour-class" class="d-none no-nice" tabindex="-1" aria-hidden="true"></select>
                            </fieldset>

                            <section class="tour-subpanel tour-summary-map mt-3" aria-labelledby="tour-map-title">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between align-items-center gap-2">
                                            <h3 id="tour-map-title" class="h6 fw-bold mb-0">Route map</h3>
                                            <button type="button" id="tour-map-toggle" class="tour-map-toggle flex-shrink-0" aria-expanded="true" aria-controls="tour-map-container">Hide Map</button>
                                        </div>
                                        <p class="small tour-muted mb-0 mt-1">A route overview of your selected places.</p>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <div id="tour-map-route-options" class="btn-group btn-group-sm" role="group" aria-label="Choose route to show" hidden>
                                            <button type="button" class="btn tour-btn-outline" data-map-route="original">Your selected order</button>
                                            <button type="button" class="btn tour-btn-outline" data-map-route="suggested">Suggested route</button>
                                        </div>
                                    </div>
                                </div>
                                <div id="tour-map-container">
                                    <div id="tour-route-map" role="img" aria-label="Map showing selected tour locations and route order"></div>
                                    <p id="tour-map-help" class="small tour-muted mt-2 mb-0" aria-live="polite">Choose a start place and locations to see them on the map.</p>
                                </div>
                            </section>

                            <section id="tour-total-summary" class="tour-summary-price" aria-live="polite">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span id="tour-summary-price-label" class="tour-summary-price-class">Trip price</span>
                                    <span id="tour-total-distance" class="small tour-muted"></span>
                                </div>
                                <div class="tour-summary-breakdown-line mb-1">
                                    <span id="tour-summary-price-class" class="tour-summary-price-class">Choose a vehicle</span>
                                </div>
                                <div id="tour-summary-breakdown" class="tour-summary-breakdown" hidden aria-hidden="true"></div>
                                <div class="tour-summary-total d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <strong id="tour-summary-total-label" class="d-block text-dark" style="font-size: 0.95rem; font-weight: 800;">Trip price</strong>
                                        <span class="tour-muted" style="font-size: 0.7rem;" id="tour-summary-price-status">Complete your trip details to see your route price.</span>
                                    </div>
                                    <div class="text-end text-nowrap">
                                        <span id="tour-total-amount" class="tour-summary-total-amount">—</span>
                                        <span class="small fw-semibold tour-muted ms-1" id="tour-summary-currency"></span>
                                    </div>
                                </div>
                            </section>

                            <div id="tour-summary-advance-note" class="tour-advance-note" data-enabled="{{ $advancePaymentEnabled ? 'true' : 'false' }}" data-percentage="{{ number_format($advancePercentage, 4, '.', '') }}" data-minimum="{{ number_format($advanceMinAmount, 2, '.', '') }}" hidden></div>
                            <div id="tour-summary-terms" class="pb-3" hidden></div>

                            <div class="d-grid gap-2">
                                <button id="tour-summary-checkout" type="button" class="btn tour-btn-primary tour-summary-pay tour-summary-cta-primary" hidden disabled>Confirm &amp; Reserve Driver <span aria-hidden="true">→</span></button>
                                <button id="tour-summary-request-quote" type="button" class="btn tour-btn-outline tour-summary-request" hidden>Request a quote</button>
                                <button id="tour-summary-goto-contact" type="button" class="btn tour-btn-primary tour-summary-cta-primary">Book now <span aria-hidden="true">→</span></button>
                                @if (!empty($supportWhatsapp))
                                    <a id="tour-whatsapp-share" href="https://wa.me/{{ $supportWhatsapp }}" target="_blank" rel="noopener noreferrer" class="tour-summary-cta-wa">
                                        <i class="bi bi-whatsapp" aria-hidden="true"></i> Talk with Route Planner on WhatsApp
                                    </a>
                                @endif
                                <button id="tour-copy-link" type="button" class="btn btn-link btn-sm text-decoration-none text-secondary fw-semibold py-1">
                                    <i class="bi bi-link-45deg me-1" aria-hidden="true"></i> Copy shareable link
                                </button>
                            </div>

                            <div class="tour-summary-trust-list">
                                <div><i class="bi bi-shield-fill-check" aria-hidden="true"></i><span>No credit card needed to request a quote</span></div>
                                <div><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Free itinerary modifications anytime</span></div>
                            </div>
                        </div>
                    </div>

                    @if (!empty($supportPhone) || !empty($supportWhatsapp))
                        <a class="tour-summary-advice-card" href="{{ !empty($supportWhatsapp) ? 'https://wa.me/' . $supportWhatsapp : 'tel:' . $supportPhoneHref }}" target="{{ !empty($supportWhatsapp) ? '_blank' : '_self' }}" rel="{{ !empty($supportWhatsapp) ? 'noopener noreferrer' : '' }}">
                            <span class="tour-summary-advice-avatar"><i class="bi bi-person-fill" aria-hidden="true"></i></span>
                            <div class="min-w-0">
                                <strong class="d-block text-dark" style="font-size: 0.84rem;">Need a custom route suggestion?</strong>
                                <span class="d-block tour-muted" style="font-size: 0.74rem;">Our destination specialists reply in ~15 mins</span>
                            </div>
                        </a>
                    @endif
                </aside>
                        <div class="modal fade" id="tour-day-editor" tabindex="-1" aria-labelledby="tour-day-editor-title" aria-hidden="true">
                            <div class="modal-dialog modal-xl modal-fullscreen-md-down modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <div>
                                            <h2 class="modal-title fs-5 fw-bold" id="tour-day-editor-title">Edit Day 1</h2>
                                            <p class="small tour-muted mb-0">Add places and activities to visit on this day.</p>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="tour-editor-top-panel mb-2">
                                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-1">
                                                <div class="input-group flex-grow-1">
                                                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted" aria-hidden="true"></i></span>
                                                    <input id="tour-stop-text-search" type="search" class="form-control border-start-0" placeholder="Search places or activities (e.g. Ella, Safari, Sigiriya)..." aria-label="Search places or activities">
                                                </div>
                                                <span id="tour-highlight-count" class="small tour-muted text-nowrap"></span>
                                            </div>
                                            <div id="tour-day-selected-strip" class="d-flex flex-wrap align-items-center gap-2 mb-1" hidden></div>
                                            <div id="tour-category-filters" class="tour-category-scroll" role="group" aria-label="Filter highlights by category"></div>
                                            <select id="tour-destination-search" class="d-none" multiple aria-hidden="true" tabindex="-1"></select>
                                        </div>

                                        <div id="tour-destinations" class="row g-2"></div>
                                        <p id="tour-destination-empty" class="small tour-muted mt-1 mb-0" hidden></p>
                                    </div>
                                    <div class="modal-footer d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <div class="small">
                                            <strong id="tour-day-editor-summary" class="d-block text-dark">Day 1: 0 places</strong>
                                            <span class="tour-muted" style="font-size: 0.72rem;">Entry tickets &amp; activity reservations are not included.</span>
                                        </div>
                                        <button type="button" id="tour-day-editor-done" class="btn tour-btn-primary" data-bs-dismiss="modal">Save Day 1</button>
                                    </div>
                                </div>
                            </div>
                        </div>
            </form>
        </main>

        <section class="tour-faq-section py-5" aria-labelledby="tour-faq-heading">
            <div class="container" style="max-width: 54rem;">
                <div class="text-center mb-4">
                    <h2 id="tour-faq-heading" class="h3 fw-bold mb-1">Frequently Asked Questions</h2>
                    <p class="small tour-muted mb-0">Search quick answers or browse every tour question.</p>
                </div>
                <form class="d-flex gap-2 mb-4" method="GET" action="{{ route('tours.faqs') }}" role="search">
                    <label class="visually-hidden" for="tour-faq-index-search">Search tour FAQs</label>
                    <input id="tour-faq-index-search" class="form-control" type="search" name="search" placeholder="Search tour FAQs…" autocomplete="off" aria-controls="tour-faq-preview-list">
                    <button class="btn tour-btn-primary flex-shrink-0" type="submit">Search all</button>
                </form>
                <div id="tour-faq-preview-list" class="d-flex flex-column gap-3">
                    @forelse ($tourFaqs as $faq)
                        <details class="tour-faq-item" data-tour-faq-preview data-search-text="{{ e(mb_strtolower($faq->question.' '.$faq->answer)) }}">
                            <summary>{{ $faq->question }}</summary>
                            <div class="tour-faq-body">{{ $faq->answer }}</div>
                        </details>
                    @empty
                        <p class="tour-muted text-center">Tour FAQs will appear here when they are published.</p>
                    @endforelse
                </div>
                <p id="tour-faq-preview-empty" class="tour-muted text-center mt-3" hidden>No featured questions match that search. Search all Tour FAQs to see more.</p>
                <div class="text-center mt-4"><a href="{{ route('tours.faqs') }}">View all Tour FAQs</a></div>
            </div>
        </section>
        <script>
            (() => {
                const input = document.getElementById('tour-faq-index-search');
                const items = [...document.querySelectorAll('[data-tour-faq-preview]')];
                const empty = document.getElementById('tour-faq-preview-empty');
                input?.addEventListener('input', () => {
                    const query = input.value.trim().toLocaleLowerCase();
                    let visible = 0;
                    items.forEach(item => {
                        const matches = !query || item.dataset.searchText.includes(query);
                        item.hidden = !matches;
                        if (matches) visible++;
                    });
                    if (empty) empty.hidden = !query || visible > 0;
                });
            })();
        </script>

        <!-- Mobile Sticky Quote Summary -->
        <div id="tour-mobile-summary"
            class="tour-mobile-summary d-lg-none position-fixed bottom-0 start-0 end-0 bg-white border-top shadow-lg p-2">
            <div class="container d-flex align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <span class="d-block text-truncate tour-muted" style="font-size: 0.72rem;" id="tour-mobile-meta">3 Days / 2 Nights • Choose vehicle</span>
                    <strong id="tour-mobile-total" class="d-block text-dark" style="font-size: 0.95rem;">Plan route for price</strong>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <button id="tour-mobile-drawer-btn" class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#tour-mobile-drawer" aria-controls="tour-mobile-drawer">Summary</button>
                    <button id="tour-mobile-review" class="btn tour-btn-primary btn-sm" type="button">Get Price</button>
                </div>
            </div>
        </div>

        <!-- Mobile Tour Summary Drawer -->
        <div class="offcanvas offcanvas-bottom d-lg-none" tabindex="-1" id="tour-mobile-drawer" aria-labelledby="tour-mobile-drawer-label" style="height: auto; max-height: 85dvh; border-radius: 1rem 1rem 0 0;">
            <div class="offcanvas-header border-bottom">
                <h2 class="offcanvas-title fs-6 fw-bold" id="tour-mobile-drawer-label">Tour Summary</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body" id="tour-mobile-drawer-body"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ assetVersion('assets/vendor/select2/4.1.0-rc.0/dist/js/select2.min.js') }}"></script>
    <script>
        (() => {
            const form = document.getElementById('tour-form');
            const loading = document.getElementById('tour-loading');
            const error = document.getElementById('tour-error');
            const classSelect = document.getElementById('tour-class');
            const packageSelect = document.getElementById('tour-package');
            const startSelect = document.getElementById('tour-start');
            const startLocationInput = document.getElementById('tour-start-location');
            const endLocationInput = document.getElementById('tour-end-location');
            const daySettings = document.getElementById('tour-day-settings');
            const destinationList = document.getElementById('tour-destinations');
            const itineraryDaysSummary = document.getElementById('tour-summary-route-stops');
            const categoryFilters = document.getElementById('tour-category-filters');
            const highlightCount = document.getElementById('tour-highlight-count');
            const results = document.getElementById('tour-results');
            const stopSearchSelect = document.getElementById('tour-destination-search');
            const stopTextSearch = document.getElementById('tour-stop-text-search');
            const dayEditor = document.getElementById('tour-day-editor');
            const locationPicker = document.getElementById('tour-location-picker');
            const locationSearch = document.getElementById('tour-location-search');
            const googleLocationOptions = document.getElementById('tour-location-google-options');
            const homeTourParams = new URLSearchParams(window.location.search);
            const requestedTourDays = Number(homeTourParams.get('tour_days'));
            const requestedTourAdults = Number(homeTourParams.get('tour_adults'));
            if (Number.isInteger(requestedTourDays) && requestedTourDays >= 1 && requestedTourDays <= 60) document.getElementById('tour-days').value = requestedTourDays;
            if (Number.isInteger(requestedTourAdults) && requestedTourAdults >= 1 && requestedTourAdults <= 100) document.getElementById('tour-adults').value = requestedTourAdults;
            const whatsappSupportNumber = @json($supportWhatsapp);
            const tourCurrencyFractionDigits = @json($currencyFractionDigits);
            const defaultTimezone = @json($defaultTimezone);
            const formatTourMoney = (amount, currency) => Number(amount).toLocaleString(undefined, { minimumFractionDigits: tourCurrencyFractionDigits[String(currency || 'LKR').toUpperCase()] ?? 2, maximumFractionDigits: tourCurrencyFractionDigits[String(currency || 'LKR').toUpperCase()] ?? 2 });
            const formatTourDuration = days => {
                const count = Math.max(1, Number(days) || 1);
                const nights = count - 1;
                return `${count} ${count === 1 ? 'Day' : 'Days'} / ${nights} ${nights === 1 ? 'Night' : 'Nights'}`;
            };
            const api = '/api/public/tours';
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            let services = [];
            let selectedService = null;
            let catalogue = null;
            let classRoutePrices = new Map();
            let classPriceRouteLabel = null;
            let classPricesLoading = true;
            let tourMap = null;
            let tourMapOverlays = [];
            let tourMapInfoWindow = null;
            let tourMapRoutes = [];
            let tourMapHelpText = '';
            let tourMapApiPromise = null;
            let routeMapOptions = null;
            let mapRouteSelection = 'suggested';
            let savedItinerary = null;
            let selectedTemplateDays = [];
            let activeDestinationCategory = 'route';
            let preferredRouteChoice = 'suggested';
            let currentTourQuote = null;
            let currentRouteOptions = null;
            let currentLiveRouteOptions = null;
            let currentLiveRouteChoice = 'original';
            let liveRoutePreviewTimer = null;
            let liveRoutePreviewRequest = 0;
            let autoPriceRefreshTimer = null;
            let activeEditDay = null;
            let knownStopSelection = new Set();
            let focusStopSearchOnModalOpen = false;
            let lastTourStart = '';
            let roundTripRequired = true;
            let activeLocationTarget = null;
            let activeLocationTrigger = null;
            const customTourLocations = new Map();
            let googleLocationSearchSequence = 0;
            let googleLocationSearchTimer = null;
            const tourEventsViaTagManager = @json(
                filter_var($settings['google_analytics_via_tag_manager'] ?? false, FILTER_VALIDATE_BOOLEAN)
                    && !empty($settings['google_tag_manager_id'])
            );

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
            function trackTourEvent(eventName, params = {}) {
                try {
                    window.__dispatchTrackingEvent(tourEventsViaTagManager ? 'all' : 'analytics', function () {
                        if (tourEventsViaTagManager) {
                            window.dataLayer = window.dataLayer || [];
                            window.dataLayer.push({ event: eventName, ...params });
                        } else if (typeof window.gtag === 'function') {
                            window.gtag('event', eventName, params);
                        }
                    });
                } catch (_) {}
            }
            function destroyTourSearch(select) {
                const $ = window.jQuery;
                if ($?.fn?.select2 && $(select).hasClass('select2-hidden-accessible')) $(select).select2('destroy');
            }
            function enhanceTourSearch(select, placeholder, multiple = false) {
                const $ = window.jQuery;
                if (!$?.fn?.select2) return;
                $(select).select2({
                    width: '100%',
                    minimumResultsForSearch: 0,
                    placeholder,
                    allowClear: select === startSelect,
                    closeOnSelect: !multiple,
                    dropdownParent: $(select).closest('.modal').length ? $(select).closest('.modal') : $(select).closest('.tour-card'),
                });
            }
            const showError = (message) => { error.textContent = message; error.hidden = false; error.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); };
            const clearError = () => { error.textContent = ''; error.hidden = true; };
            function invalidateDisplayedQuote() {
                results.hidden = true;
                currentTourQuote = null;
                document.getElementById('tour-summary-terms').hidden = true;
                document.getElementById('tour-summary-checkout').hidden = true;
                const gotoBtn = document.getElementById('tour-summary-goto-contact');
                if (gotoBtn) gotoBtn.hidden = false;
                if (classRoutePrices.size) {
                    classRoutePrices.clear();
                    classPriceRouteLabel = null;
                }
                renderClassCards();
                renderTourSummaryDetails();
                updateTourBookingActions();
            }
            function updateMobileSummaryBar(priceText = null) {
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const selectedClass = classSelect.selectedOptions[0]?.textContent?.split('—')[0]?.trim() || 'Choose vehicle';
                const metaEl = document.getElementById('tour-mobile-meta');
                const totalEl = document.getElementById('tour-mobile-total');
                if (metaEl) metaEl.textContent = `${formatTourDuration(days)} • ${selectedClass}`;
                if (totalEl && priceText !== null) totalEl.textContent = priceText;
            }
            function showQuoteSummary(quote) {
                if (quote.total_amount === null || quote.total_amount === undefined || !Number.isFinite(Number(quote.total_amount))) return;
                currentTourQuote = quote;
                const formatted = `${quote.currency} ${formatTourMoney(quote.total_amount, quote.currency)}`;
                document.getElementById('tour-summary-total-label').textContent = 'Total payable';
                document.getElementById('tour-total-amount').textContent = formatTourMoney(quote.total_amount, quote.currency);
                document.getElementById('tour-total-amount').classList.remove('is-pending');
                document.getElementById('tour-summary-currency').textContent = quote.currency;
                document.getElementById('tour-summary-price-label').textContent = 'Trip price';
                document.getElementById('tour-summary-price-class').textContent = `${classSelect.selectedOptions[0]?.textContent?.trim() || 'Selected vehicle'} (${formatTourDuration(document.getElementById('tour-days').value)})`;
                document.getElementById('tour-total-distance').textContent = quote.distance_km == null ? '' : `${Number(quote.distance_km).toLocaleString(undefined, { maximumFractionDigits: 1 })} km total`;
                document.getElementById('tour-summary-price-status').textContent = 'Price held for 30 minutes.';
                renderAdvanceNote(Number(quote.total_amount), quote.currency);
                updateMobileSummaryBar(formatted);
                const terms = quote.terms_snapshot || [];
                const termsContainer = document.getElementById('tour-summary-terms');
                termsContainer.innerHTML = terms.map((term, index) => `<div class="form-check tour-summary-term"><input class="form-check-input tour-term" type="checkbox" value="${escapeHtml(term.id)}" id="tour-summary-term-${escapeHtml(term.id || index)}"><label class="form-check-label" for="tour-summary-term-${escapeHtml(term.id || index)}"><strong>${escapeHtml(term.title || 'Booking terms')}</strong> (${escapeHtml(term.version || 'current')}) — I agree</label><div class="small tour-muted ms-4 mt-1" style="white-space:pre-wrap;line-height:1.5">${escapeHtml(term.content)}</div></div>`).join('');
                termsContainer.hidden = terms.length === 0;
                const checkoutButton = document.getElementById('tour-summary-checkout');
                checkoutButton.hidden = false;
                checkoutButton.disabled = terms.length > 0;
                const gotoBtn = document.getElementById('tour-summary-goto-contact');
                if (gotoBtn) gotoBtn.hidden = true;
                document.getElementById('tour-summary-request-quote').hidden = false;
            }
            function renderPricingBreakdown(breakdown, currency = '') {
                const element = document.getElementById('tour-summary-breakdown');
                element.innerHTML = '';
                element.hidden = true;
            }
            function renderAdvanceNote(total, currency) {
                const note = document.getElementById('tour-summary-advance-note');
                const percentage = Number(note.dataset.percentage);
                if (note.dataset.enabled !== 'true' || !Number.isFinite(percentage) || percentage <= 0 || total <= 0) {
                    note.hidden = true;
                    return;
                }
                const amount = Math.min(total, Math.max(total * percentage / 100, Number(note.dataset.minimum) || 0));
                const effectivePercentage = Math.round((amount / total) * 10000) / 100;
                note.textContent = `Pay ${effectivePercentage}% (${currency} ${formatTourMoney(amount, currency)}) at checkout to confirm your Tour. The remaining balance is payable according to the booking terms.`;
                note.hidden = false;
            }
            function renderTourSummaryDetails(routeOptions = null, routeChoice = preferredRouteChoice) {
                const date = document.getElementById('tour-date').value;
                const dayCount = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const adults = Number(document.getElementById('tour-adults').value || 0);
                const children = Number(document.getElementById('tour-children').value || 0);
                const luggage = Number(document.getElementById('tour-luggage').value || 0);
                const start = endpointLocation(startSelect);
                const selectedClass = classSelect.selectedOptions[0]?.textContent?.trim() || 'Choose your vehicle';
                const classDetails = (currentService()?.classes || []).find(item => String(item.id) === String(classSelect.value));
                document.getElementById('tour-summary-duration').textContent = formatTourDuration(dayCount);
                document.getElementById('tour-summary-vehicle').textContent = classDetails?.display_name || selectedClass;
                document.getElementById('tour-summary-travellers').textContent = `${adults} ${adults === 1 ? 'Adult' : 'Adults'}${children ? `, ${children} ${children === 1 ? 'Child' : 'Children'}` : ''}, ${luggage} ${luggage === 1 ? 'Bag' : 'Bags'}`;
                document.getElementById('tour-summary-pickup').textContent = start?.name || 'Choose a place';
                if (date) {
                    const startDate = new Date(`${date}T00:00:00`);
                    const endDate = new Date(startDate);
                    endDate.setDate(endDate.getDate() + dayCount - 1);
                    const formatDate = value => value.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
                    document.getElementById('tour-summary-dates').textContent = dayCount > 1 ? `${formatDate(startDate)} – ${formatDate(endDate)}` : formatDate(startDate);
                } else {
                    document.getElementById('tour-summary-dates').textContent = 'Choose your travel dates';
                }

                const selectedRoute = routeOptions?.[routeChoice];
                renderTourItinerarySummary();
                const routeReviewIsVisible = !results.hidden;
                document.getElementById('tour-summary-route-title').hidden = routeReviewIsVisible;
                document.getElementById('tour-summary-route-stops').hidden = routeReviewIsVisible;
                document.getElementById('tour-add-day').hidden = routeReviewIsVisible;
                if (!currentTourQuote && !selectedRoute?.quote) {
                    const routeKm = selectedRoute?.distance_km == null ? 0 : Number(selectedRoute.distance_km);
                document.getElementById('tour-summary-price-class').textContent = `${classDetails?.display_name || selectedClass} (${formatTourDuration(dayCount)})`;
                    document.getElementById('tour-total-distance').textContent = routeKm > 0
                        ? `${routeKm.toLocaleString(undefined, { maximumFractionDigits: 1 })} km total`
                        : '';
                    document.getElementById('tour-summary-price-label').textContent = 'Trip price';
                    document.getElementById('tour-summary-total-label').textContent = 'Trip price';
                    document.getElementById('tour-total-amount').textContent = 'Pending';
                    document.getElementById('tour-total-amount').classList.add('is-pending');
                    document.getElementById('tour-summary-currency').textContent = '';
                    document.getElementById('tour-summary-breakdown').hidden = true;
                    document.getElementById('tour-summary-advance-note').hidden = true;
                    document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || 'A price is not available yet. Request a quote if you need one now.';
                    updateMobileSummaryBar('Pending');
                } else {
                    updateMobileSummaryBar();
                }
                updateWhatsappShareLink(dayCount, start?.name || 'TBD', selectedClass);
            }
            function updateWhatsappShareLink(dayCount, startName, vehicleName) {
                const link = document.getElementById('tour-whatsapp-share');
                if (!link || !whatsappSupportNumber) return;
                const date = document.getElementById('tour-date').value || 'Flexible';
                const adults = Number(document.getElementById('tour-adults').value || 0);
                const children = Number(document.getElementById('tour-children').value || 0);
                const luggage = Number(document.getElementById('tour-luggage').value || 0);
                const dayLines = [...document.querySelectorAll('#tour-summary-route-stops li')].map(li => `• ${li.textContent.trim()}`);
                const text = [
                    `Hi The Taxi team! I'd like a quote for a ${dayCount}-day private tour:`,
                    `Start Date: ${date}${roundTripRequired ? ' (round trip; final location locked to start)' : ''}`,
                    `Pick-up: ${startName}`,
                    `Vehicle: ${vehicleName}`,
                    `Group: ${adults} Adults${children ? `, ${children} Children` : ''}, ${luggage} Bags`,
                    dayLines.length ? `\nItinerary:\n${dayLines.join('\n')}` : '',
                ].filter(Boolean).join('\n');
                link.href = `https://wa.me/${whatsappSupportNumber}?text=${encodeURIComponent(text)}`;
            }
            function missingTourPriceRequirements() {
                const missing = [];
                if (!startSelect.value) missing.push('a starting location');
                else if (buildSelectedTourDayPlans().some(day => !day.start || !day.end)) missing.push('an end location for each day');
                if (!classSelect.value) missing.push('a vehicle');
                if (!missing.length) return '';
                const requirements = missing.length === 1 ? missing[0] : `${missing.slice(0, -1).join(', ')} and ${missing[missing.length - 1]}`;
                return `Choose ${requirements} to see your trip price.`;
            }
            function showRoutePriceSummary(routes, routeChoice = preferredRouteChoice) {
                renderTourSummaryDetails(routes, routeChoice);
                const route = routes?.[routeChoice];
                const routePrice = classSelect.value ? (classRoutePrices.get(String(classSelect.value)) || route?.quote) : null;
                    document.getElementById('tour-summary-price-class').textContent = `${classSelect.selectedOptions[0]?.textContent?.trim() || 'Choose a vehicle'} (${formatTourDuration(document.getElementById('tour-days').value)})`;
                document.getElementById('tour-summary-price-label').textContent = 'Trip price';
                if (routePrice?.status === 'priced' && Number.isFinite(Number(routePrice.total_amount))) {
                    const formatted = `${routePrice.currency} ${formatTourMoney(routePrice.total_amount, routePrice.currency)}`;
                    document.getElementById('tour-summary-total-label').textContent = 'Transport price';
                    document.getElementById('tour-total-amount').textContent = formatTourMoney(routePrice.total_amount, routePrice.currency);
                    document.getElementById('tour-total-amount').classList.remove('is-pending');
                    document.getElementById('tour-summary-currency').textContent = routePrice.currency;
                    document.getElementById('tour-total-distance').textContent = route?.distance_km == null ? '' : `${Number(route.distance_km).toLocaleString(undefined, { maximumFractionDigits: 1 })} km total`;
                    document.getElementById('tour-summary-price-status').textContent = 'Price updates when your route changes.';
                    renderAdvanceNote(Number(routePrice.total_amount), routePrice.currency);
                    updateMobileSummaryBar(formatted);
                } else {
                    document.getElementById('tour-summary-total-label').textContent = 'Trip price';
                    document.getElementById('tour-total-amount').textContent = 'Pending';
                    document.getElementById('tour-total-amount').classList.add('is-pending');
                    document.getElementById('tour-summary-currency').textContent = '';
                    document.getElementById('tour-summary-breakdown').hidden = true;
                    document.getElementById('tour-summary-advance-note').hidden = true;
                    document.getElementById('tour-total-distance').textContent = route?.distance_km == null ? '' : `${Number(route.distance_km).toLocaleString(undefined, { maximumFractionDigits: 1 })} km total`;
                    document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || routePrice?.reason || 'Update your route or vehicle to get a direct price.';
                    updateMobileSummaryBar('Pending');
                }
                document.getElementById('tour-summary-request-quote').hidden = !savedItinerary;
                document.getElementById('tour-summary-checkout').hidden = true;
            }
            function scheduleAutomaticPriceRefresh() {
                if (!savedItinerary?.id) return;
                clearTimeout(autoPriceRefreshTimer);
                document.getElementById('tour-summary-price-status').textContent = 'Updating your route and price…';
                autoPriceRefreshTimer = setTimeout(() => {
                    if (!form.checkValidity()) {
                        document.getElementById('tour-summary-price-status').textContent = 'Complete the required trip details to refresh your price.';
                        return;
                    }
                    form.requestSubmit();
                }, 900);
            }
            function tourArrivalTime(value) {
                const match = String(value ?? '').trim().match(/^(\d{2}:\d{2})(?::\d{2}(?:\.\d+)?)?$/);
                return match ? match[1] : null;
            }
            function tourLocationPoint(location) {
                const latitude = Number(location?.latitude);
                const longitude = Number(location?.longitude);
                return Number.isFinite(latitude) && Number.isFinite(longitude) && (latitude !== 0 || longitude !== 0) && Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180
                    ? [latitude, longitude]
                    : null;
            }
            function endpointLocation(select) {
                const custom = customTourLocations.get(String(select?.value || ''));
                if (custom) return { id: null, location: custom, name: custom.name };
                const destination = (catalogue?.destinations || []).find(item => String(item.id) === String(select?.value || ''));
                return destination ? { id: String(destination.id), location: destination.location, name: destination.name, destination } : null;
            }
            function syncTourEndpointInputs() {
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const endSelect = daySettings.querySelector(`.tour-day-end[data-day="${days}"]`);
                const startName = endpointLocation(startSelect)?.name || '';
                const endName = endpointLocation(roundTripRequired ? startSelect : endSelect)?.name || '';
                if (document.activeElement !== startLocationInput) startLocationInput.value = startName;
                if (document.activeElement !== endLocationInput) endLocationInput.value = endName;
                startLocationInput.setCustomValidity(startName && startLocationInput.value === startName ? '' : 'Choose a pickup location from the suggestions.');
                endLocationInput.disabled = roundTripRequired;
                endLocationInput.placeholder = roundTripRequired ? 'Returns to the pickup location' : 'Type a town, airport or address';
                endLocationInput.setCustomValidity(roundTripRequired || (endName && endLocationInput.value === endName) ? '' : 'Choose a drop-off location from the suggestions.');
            }
            function setCustomEndpoint(select, location) {
                const key = `google:${location.place_id || ++googleLocationSearchSequence}`;
                const custom = { name: location.name, latitude: Number(location.latitude), longitude: Number(location.longitude), place_id: location.place_id || null };
                customTourLocations.set(key, custom);
                let option = [...select.options].find(candidate => candidate.value === key);
                if (!option) {
                    option = new Option(custom.name, key);
                    select.add(option);
                } else option.textContent = custom.name;
                select.value = key;
                window.jQuery(select).trigger('change');
            }
            function endpointRequestFields(endpoint, prefix) {
                return endpoint?.id
                    ? { [`${prefix}_destination_id`]: endpoint.id }
                    : endpoint?.location ? { [`${prefix}_location`]: endpoint.location } : {};
            }
            function customEndpointOptions(excludeId = '') {
                return [...customTourLocations.entries()].filter(([id]) => id !== String(excludeId)).map(([id, item]) => `<option value="${escapeHtml(id)}">${escapeHtml(item.name)}</option>`).join('');
            }
            function buildSelectedTourDayPlans() {
                if (!catalogue) return [];
                const destinations = new Map((catalogue.destinations || []).map(item => [String(item.id), item]));
                const activities = new Map((catalogue.destinations || []).flatMap(item => (item.activities || []).map(activity => [String(activity.id), activity])));
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                return Array.from({ length: days }, (_, index) => {
                    const day = index + 1;
                    const templateDay = selectedTemplateDays.find(item => Number(item.day_number) === day);
                    const templateStop = (kind, id) => templateDay?.stops?.find(item => item.kind === kind && String(item.catalogue_id) === String(id)) || {};
                    const stops = [];
                    [...destinationList.querySelectorAll('.tour-highlight-item')].forEach(card => {
                        const destinationInput = card.querySelector('.tour-destination');
                        if (!destinationInput) return;
                        const destination = destinations.get(String(destinationInput.value));
                        const placeDay = Number(document.getElementById(`tour-place-day-${destinationInput.id.replace('tour-destination-', '')}`)?.value);
                        if (destinationInput.checked && placeDay === day && destination) {
                            const preset = templateStop('destination', destination.id);
                            stops.push({ kind: 'destination', id: String(destination.id), name: destination.name, item: destination, point: tourLocationPoint(destination.location), locked: !!preset.is_locked, arrivalTime: tourArrivalTime(preset.arrival_time) });
                        }
                        card.querySelectorAll('.tour-activity:checked').forEach(activityInput => {
                            const activityDay = Number(document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(activityInput.value)}"]`)?.value);
                            const activity = activities.get(String(activityInput.value));
                            if (activityDay === day && activity) {
                                const preset = templateStop('activity', activity.id);
                                stops.push({ kind: 'activity', id: String(activity.id), name: activity.name, item: activity, point: tourLocationPoint(activity.location), locked: !!preset.is_locked, arrivalTime: tourArrivalTime(preset.arrival_time) });
                            }
                        });
                    });
                    const startSelectForDay = day === 1 ? startSelect : document.querySelector(`.tour-day-end[data-day="${day - 1}"]`);
                    const endSelectForDay = document.querySelector(`.tour-day-end[data-day="${day}"]`);
                    const start = endpointLocation(startSelectForDay);
                    const end = endpointLocation(endSelectForDay);
                    return {
                        day, startId: String(start?.id || ''), endId: String(end?.id || ''), start, end, stops,
                        startTime: templateDay?.start_time || document.getElementById('tour-time').value || '09:00',
                        startPoint: tourLocationPoint(start?.location), endPoint: tourLocationPoint(end?.location),
                    };
                });
            }
            function selectedTourPlanKey() {
                return JSON.stringify(buildSelectedTourDayPlans().map(day => [day.day, day.startId, day.start?.location, day.endId, day.end?.location, day.startTime, day.stops.map(stop => `${stop.kind}:${stop.id}`)]));
            }
            function selectedTourPricingKey() {
                return JSON.stringify([
                    selectedTourPlanKey(), packageSelect.value,
                    document.getElementById('tour-date').value,
                    document.getElementById('tour-days').value,
                    document.getElementById('tour-adults').value,
                    document.getElementById('tour-children').value,
                    document.getElementById('tour-luggage').value,
                ]);
            }
            function tourPricingVehicleClassId() {
                if (classSelect.value) return classSelect.value;
                const packageData = (currentService()?.packages || []).find(item => String(item.id) === String(packageSelect.value));
                const allowed = packageData
                    ? new Set([packageData.default_vehicle_class_id, ...(packageData.allowed_upgrade_class_ids || [])].filter(Boolean).map(String))
                    : null;
                const passengers = Number(document.getElementById('tour-adults').value || 0) + Number(document.getElementById('tour-children').value || 0);
                const luggage = Number(document.getElementById('tour-luggage').value || 0);
                return (currentService()?.classes || []).find(item => (!allowed || allowed.has(String(item.id)))
                    && passengers > 0 && passengers <= Number(item.max_passengers)
                    && luggage <= Number(item.max_luggage))?.id || '';
            }
            function selectedTourMapStops() {
                return buildSelectedTourDayPlans().map(plan => ({
                    day: plan.day,
                    planKey: selectedTourPlanKey(),
                    points: [
                        ...(plan.start ? [{ name: plan.start.name, role: 'Start', kind: 'Starting location', point: plan.startPoint }] : []),
                        ...plan.stops.map(stop => ({ name: stop.name, role: 'Stop', kind: stop.kind === 'activity' ? 'Activity' : 'Destination', point: stop.point })),
                        ...(plan.end ? [{ name: plan.end.name, role: plan.day === Number(document.getElementById('tour-days').value) ? 'Finish' : 'Overnight', kind: 'Route endpoint', point: plan.endPoint }] : []),
                    ].filter(item => item.point),
                })).filter(day => day.points.length);
            }
            function loadTourGoogleMaps() {
                if (window.google?.maps) return Promise.resolve(window.google.maps);
                if (tourMapApiPromise) return tourMapApiPromise;

                tourMapApiPromise = (async () => {
                    let apiKey = '';
                    try {
                        const response = await fetch('/api/places/config', { headers: { Accept: 'application/json' } });
                        if (response.ok) {
                            const config = await response.json();
                            apiKey = String(config.api_key || config.data?.api_key || config.data?.maps_api_key || '').trim();
                        }
                    }
                    catch (_) {}
                    apiKey ||= String(window.GOOGLE_MAPS_API_KEY || '').trim();
                    if (!apiKey) throw new Error('A Google Maps browser key is not configured.');

                    await new Promise((resolve, reject) => {
                        const callbackName = 'initializeTourGoogleMaps';
                        let timeoutId;
                        window[callbackName] = () => {
                            clearTimeout(timeoutId);
                            if (!window.google?.maps) {
                                reject(new Error('Google Maps did not finish initializing.'));
                                return;
                            }
                            resolve();
                        };
                        const script = document.createElement('script');
                        script.async = true;
                        script.defer = true;
                        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&loading=async&callback=${callbackName}`;
                        script.onerror = () => {
                            clearTimeout(timeoutId);
                            reject(new Error('Google Maps could not be downloaded.'));
                        };
                        timeoutId = setTimeout(() => reject(new Error('Google Maps took too long to load.')), 15000);
                        document.head.appendChild(script);
                    });

                    return window.google.maps;
                })().then(maps => {
                    if (routeMapOptions) drawComparedTourMap(mapRouteSelection);
                    else renderSelectedTourMap();
                    return maps;
                }).catch(exception => {
                    tourMapApiPromise = null;
                    console.warn('Tour map could not be initialized.', exception);
                    const help = document.getElementById('tour-map-help');
                    if (help) help.textContent = 'The route map is unavailable right now. You can still plan and request your tour.';
                    return null;
                });

                return tourMapApiPromise;
            }
            function drawTourMap(dayRoutes, helpText, fitMap = true) {
                const help = document.getElementById('tour-map-help');
                const mapElement = document.getElementById('tour-route-map');
                const validRoutes = (dayRoutes || []).map(day => ({ ...day, points: (day.points || []).filter(item => item.point) })).filter(day => day.points.length);
                tourMapRoutes = validRoutes;
                tourMapHelpText = helpText || 'Stops are grouped when they are close together. Select a marker to see its day and place.';
                tourMapOverlays.forEach(overlay => overlay.setMap(null));
                tourMapOverlays = [];
                if (!window.google?.maps) { help.textContent = 'Loading Google Maps…'; loadTourGoogleMaps(); return; }
                if (!tourMap) {
                    tourMap = new google.maps.Map(mapElement, {
                        center: { lat: 7.8731, lng: 80.7718 },
                        zoom: 7,
                        mapTypeControl: false,
                        streetViewControl: false,
                        fullscreenControl: true,
                        gestureHandling: 'cooperative',
                    });
                    tourMapInfoWindow = new google.maps.InfoWindow();
                    tourMap.addListener('zoom_changed', () => {
                        if (tourMapRoutes.length) drawTourMap(tourMapRoutes, tourMapHelpText, false);
                    });
                }
                if (!validRoutes.length) {
                    help.textContent = 'Choose places with a mapped location to see them here.';
                    tourMap.setCenter({ lat: 7.8731, lng: 80.7718 });
                    tourMap.setZoom(7);
                    return;
                }
                const bounds = [];
                const colors = ['#bf2629', '#126b9a', '#23835b', '#7650a0', '#c27616'];
                validRoutes.forEach((day, dayIndex) => {
                    const color = colors[dayIndex % colors.length];
                    const points = day.points.map(item => ({ lat: item.point[0], lng: item.point[1] }));
                    points.forEach(point => bounds.push(point));
                    const roadPaths = (day.roadPaths || []).filter(path => path.length > 1);
                    if (roadPaths.length) {
                        roadPaths.forEach(path => {
                            path.forEach(point => bounds.push(point));
                            tourMapOverlays.push(new google.maps.Polyline({ map: tourMap, path, strokeColor: color, strokeOpacity: 0.88, strokeWeight: 4 }));
                        });
                    } else if (points.length > 1) {
                        tourMapOverlays.push(new google.maps.Polyline({ map: tourMap, path: points, strokeColor: color, strokeOpacity: 0.55, strokeWeight: 3, geodesic: true }));
                    }
                });
                if (fitMap && bounds.length > 1) {
                    const extent = new google.maps.LatLngBounds();
                    bounds.forEach(point => extent.extend(point));
                    tourMap.fitBounds(extent, 48);
                }
                else if (fitMap && bounds.length === 1) { tourMap.setCenter(bounds[0]); tourMap.setZoom(9); }

                const markerPoints = validRoutes.flatMap((day, dayIndex) => day.points.map((item, index) => ({
                    point: { lat: item.point[0], lng: item.point[1] },
                    day: day.day,
                    index: index + 1,
                    name: item.name,
                    role: item.role || 'Stop',
                    kind: item.kind || 'Tour stop',
                    color: colors[dayIndex % colors.length],
                })));
                const zoom = tourMap.getZoom() || 7;
                const latitude = tourMap.getCenter()?.lat() || 7.8;
                const clusterRadiusMeters = 48 * 156543.03392 * Math.cos(latitude * Math.PI / 180) / Math.pow(2, zoom);
                const clusters = [];
                markerPoints.forEach(marker => {
                    const cluster = clusters.find(candidate => {
                        const latDelta = (candidate.center.lat - marker.point.lat) * 111320;
                        const lngDelta = (candidate.center.lng - marker.point.lng) * 111320 * Math.cos(latitude * Math.PI / 180);
                        return Math.hypot(latDelta, lngDelta) <= clusterRadiusMeters;
                    });
                    if (cluster) cluster.markers.push(marker);
                    else clusters.push({ center: marker.point, markers: [marker] });
                });
                clusters.forEach(cluster => {
                    const grouped = cluster.markers.length > 1;
                    const first = cluster.markers[0];
                    const marker = new google.maps.Marker({
                        map: tourMap,
                        position: cluster.center,
                        title: grouped ? `${cluster.markers.length} nearby tour stops` : `Day ${first.day}, stop ${first.index}: ${itemName(first.name)}`,
                        label: { text: grouped ? String(cluster.markers.length) : String(first.index), color: '#fff', fontWeight: '700' },
                        icon: { path: google.maps.SymbolPath.CIRCLE, scale: grouped ? 16 : 13, fillColor: first.color, fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2 },
                        zIndex: grouped ? 1000 : first.index,
                    });
                    marker.addListener('click', () => {
                        const details = cluster.markers.map(stop => `<div class="tour-map-stop-card"><h4>${escapeHtml(stop.name)}</h4><p>Day ${escapeHtml(stop.day)} · Point ${escapeHtml(stop.index)} · ${escapeHtml(stop.role)} · ${escapeHtml(stop.kind)}</p></div>`).join('');
                        tourMapInfoWindow.setContent(`<div class="tour-map-stop-details">${details}</div>`);
                        tourMapInfoWindow.open({ map: tourMap, anchor: marker });
                    });
                    tourMapOverlays.push(marker);
                });
                help.textContent = tourMapHelpText;
            }
            function itemName(value) { return String(value ?? 'Tour stop'); }
            function decodeRoutePolyline(encoded) {
                if (!encoded) return [];
                const points = [];
                let index = 0;
                let lat = 0;
                let lng = 0;
                while (index < encoded.length) {
                    let result = 0;
                    let shift = 0;
                    let byte;
                    do { byte = encoded.charCodeAt(index++) - 63; result |= (byte & 0x1f) << shift; shift += 5; } while (byte >= 0x20 && index < encoded.length);
                    lat += result & 1 ? ~(result >> 1) : result >> 1;
                    result = 0;
                    shift = 0;
                    do { byte = encoded.charCodeAt(index++) - 63; result |= (byte & 0x1f) << shift; shift += 5; } while (byte >= 0x20 && index < encoded.length);
                    lng += result & 1 ? ~(result >> 1) : result >> 1;
                    points.push({ lat: lat / 1e5, lng: lng / 1e5 });
                }
                return points;
            }
            function renderSelectedTourMap() {
                routeMapOptions = null;
                document.getElementById('tour-map-route-options').hidden = true;
                drawTourMap(selectedTourMapStops());
                scheduleLiveRoutePreview();
            }
            function renderComparedTourMap(routeOptions) {
                routeMapOptions = routeOptions;
                const hasSuggestion = routeOptions?.changed === true;
                mapRouteSelection = hasSuggestion && routeOptions?.[preferredRouteChoice] ? preferredRouteChoice : 'original';
                currentLiveRouteChoice = mapRouteSelection;
                document.getElementById('tour-map-route-options').hidden = !hasSuggestion;
                drawComparedTourMap(mapRouteSelection);
            }
            function setClassRoutePrices(routeOptions, routeChoice) {
                classRoutePrices.clear();
                classPriceRouteLabel = routeChoice === 'original' ? 'YOUR ORDER' : 'SUGGESTED ROUTE';
                (routeOptions?.class_prices || []).forEach(item => {
                    if (item[routeChoice]) classRoutePrices.set(String(item.vehicle_class_id), item[routeChoice]);
                });
                renderClassCards();
                updateTourBookingActions();
            }
            function updateTourBookingActions() {
                const bookButton = document.getElementById('tour-summary-goto-contact');
                const quoteButton = document.getElementById('tour-summary-request-quote');
                if (!bookButton || !quoteButton) return;
                let planReady = false;
                try {
                    const days = itineraryDays();
                    planReady = !!classSelect.value && days.length > 0;
                } catch (_) {}
                const routePrice = classRoutePrices.get(String(classSelect.value));
                const priced = routePrice?.status === 'priced' && Number.isFinite(Number(routePrice.total_amount));

                bookButton.hidden = !planReady;
                bookButton.disabled = !planReady || classPricesLoading;
                bookButton.innerHTML = classPricesLoading && planReady
                    ? '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Checking trip price…'
                    : 'Book now <span aria-hidden="true">→</span>';
                quoteButton.hidden = !planReady || classPricesLoading || priced;
                quoteButton.disabled = !planReady || classPricesLoading;
            }
            function drawComparedTourMap(which) {
                const route = routeMapOptions?.[which];
                if (!route) return renderSelectedTourMap();
                mapRouteSelection = which;
                currentLiveRouteChoice = which;
                const destinations = new Map((catalogue?.destinations || []).map(item => [String(item.id), item]));
                const activities = new Map((catalogue?.destinations || []).flatMap(item => (item.activities || []).map(activity => [String(activity.id), activity])));
                const days = Number(document.getElementById('tour-days').value) || 1;
                const endpoints = [];
                for (let day = 1; day <= days; day++) {
                    const startSelectForDay = day === 1 ? startSelect : document.querySelector(`.tour-day-end[data-day="${day - 1}"]`);
                    const endSelectForDay = document.querySelector(`.tour-day-end[data-day="${day}"]`);
                    endpoints.push({ day, start: endpointLocation(startSelectForDay), end: endpointLocation(endSelectForDay) });
                }
                const routeDays = Array.from({ length: days }, (_, index) => ({ day: index + 1, points: [], roadPaths: [] }));
                (route.stops || []).forEach(stop => {
                    const day = Number(stop.day_number) || 1;
                    const plan = routeDays[day - 1];
                    if (!plan) return;
                    let location = stop.kind === 'activity' ? activities.get(String(stop.catalogue_id))?.location
                        : stop.kind === 'destination' ? destinations.get(String(stop.catalogue_id))?.location : null;
                    if (!location) {
                        const endpoint = endpoints[day - 1];
                        location = String(stop.id || '').startsWith('start-') ? endpoint?.start?.location : endpoint?.end?.location;
                    }
                    const role = String(stop.id || '').startsWith('start-') ? 'Start'
                        : String(stop.id || '').startsWith('end-') ? (day === days ? 'Finish' : 'Overnight') : 'Stop';
                    plan.points.push({
                        name: stop.name,
                        role,
                        kind: stop.kind === 'activity' ? 'Activity' : role === 'Stop' ? 'Destination' : 'Route endpoint',
                        point: tourLocationPoint(location) || tourLocationPoint(stop),
                    });
                });
                (route.legs || []).forEach(leg => {
                    const plan = routeDays[(Number(leg.day_number) || 1) - 1];
                    const path = decodeRoutePolyline(leg.polyline);
                    if (plan && path.length > 1) plan.roadPaths.push(path);
                });
                drawTourMap(routeDays, `${which === 'suggested' ? 'Suggested trip plan' : 'Your selected stops'} shown on the map.`);
                document.querySelectorAll('[data-map-route]').forEach(button => button.classList.toggle('active', button.dataset.mapRoute === which));
            }
            const initializeGoogleMaps = window.initializeGoogleMaps;
            window.initializeGoogleMaps = function () {
                if (typeof initializeGoogleMaps === 'function') initializeGoogleMaps();
                if (routeMapOptions) drawComparedTourMap(mapRouteSelection);
                else renderSelectedTourMap();
            };
            stopTextSearch?.addEventListener('input', () => {
                applyDestinationCategoryFilter();
            });
            document.getElementById('tour-day-selected-strip')?.addEventListener('click', event => {
                const remove = event.target.closest('[data-remove-day-stop]');
                if (!remove) return;
                const selector = remove.dataset.removeDayStop === 'destination' ? '.tour-destination' : '.tour-activity';
                const input = [...destinationList.querySelectorAll(selector)].find(item => item.value === remove.dataset.stopId);
                if (!input) return;
                input.checked = false;
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                applyDestinationCategoryFilter();
                renderSelectedTourMap();
                invalidateDisplayedQuote();
                renderTourSummaryDetails();
                scheduleAutomaticPriceRefresh();
            });
            destinationList.addEventListener('click', event => {
                const moveBtn = event.target.closest('[data-move-to-active-day]');
                if (!moveBtn || !activeEditDay) return;
                const placeId = moveBtn.dataset.moveToActiveDay;
                assignStopToDay(`destination:${placeId}`, activeEditDay);
                syncStopDaySelectors();
                applyDestinationCategoryFilter();
                renderSelectedTourMap();
                invalidateDisplayedQuote();
                renderTourSummaryDetails();
                scheduleAutomaticPriceRefresh();
            });
            destinationList.addEventListener('change', event => {
                if (!event.target.matches('.tour-destination, .tour-activity')) return;
                if (activeEditDay && event.target.checked) assignStopToDay(`${event.target.matches('.tour-destination') ? 'destination' : 'activity'}:${event.target.value}`, activeEditDay);
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                applyDestinationCategoryFilter();
                renderSelectedTourMap();
                renderTourItinerarySummary();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                scheduleAutomaticPriceRefresh();
            });
            function syncStopSearchSelection() {
                const selected = [
                    ...[...destinationList.querySelectorAll('.tour-destination:checked')].map(input => `destination:${input.value}`),
                    ...[...destinationList.querySelectorAll('.tour-activity:checked')].map(input => `activity:${input.value}`),
                ];
                knownStopSelection = new Set(selected);
            }
            function assignStopToDay(stopId, day) {
                const separator = stopId.indexOf(':');
                const kind = stopId.slice(0, separator);
                const id = stopId.slice(separator + 1);
                if (kind === 'destination') {
                    const input = [...destinationList.querySelectorAll('.tour-destination')].find(item => item.value === id);
                    const select = input && document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                    if (select) select.value = String(day);
                } else if (kind === 'activity') {
                    const input = [...destinationList.querySelectorAll('.tour-activity')].find(item => item.value === id);
                    const parent = input?.closest('.tour-highlight-item')?.querySelector('.tour-destination');
                    const select = parent && document.getElementById(`tour-place-day-${parent.id.replace('tour-destination-', '')}`);
                    if (select) select.value = String(day);
                }
                syncActivityDaysFromDestinations();
            }
            function renderDestinationCategoryFilters(destinations) {
                const counts = new Map();
                destinations.forEach(item => {
                    const category = item.category || 'Other';
                    counts.set(category, (counts.get(category) || 0) + 1);
                });
                if (!['route', 'selected', 'all'].includes(activeDestinationCategory) && !counts.has(activeDestinationCategory)) activeDestinationCategory = 'route';
                categoryFilters.innerHTML = `<button type="button" class="btn btn-sm btn-outline-secondary tour-category-chip ${activeDestinationCategory === 'route' ? 'active' : ''}" data-category-filter="route">Near your route</button><button type="button" class="btn btn-sm btn-outline-secondary tour-category-chip ${activeDestinationCategory === 'selected' ? 'active' : ''}" data-category-filter="selected">Selected (0)</button><button type="button" class="btn btn-sm btn-outline-secondary tour-category-chip ${activeDestinationCategory === 'all' ? 'active' : ''}" data-category-filter="all">All places (${destinations.length})</button>${[...counts].map(([category, count]) => `<button type="button" class="btn btn-sm btn-outline-secondary tour-category-chip ${activeDestinationCategory === category ? 'active' : ''}" data-category-filter="${escapeHtml(category)}">${escapeHtml(category)} (${count})</button>`).join('')}`;
                categoryFilters.querySelectorAll('[data-category-filter]').forEach(button => button.addEventListener('click', () => {
                    activeDestinationCategory = button.dataset.categoryFilter;
                    categoryFilters.querySelectorAll('[data-category-filter]').forEach(option => option.classList.toggle('active', option === button));
                    applyDestinationCategoryFilter();
                }));
                applyDestinationCategoryFilter();
            }
            function destinationsNearSelectedRoute() {
                const destinations = catalogue?.destinations || [];
                const byId = new Map(destinations.map(item => [String(item.id), item]));
                const endpointSelects = [startSelect, ...daySettings.querySelectorAll('.tour-day-end')];
                const routeIds = endpointSelects.map(select => endpointLocation(select)?.id).filter(Boolean).map(String);
                const anchors = endpointSelects.map(select => tourLocationPoint(endpointLocation(select)?.location)).filter(Boolean);
                const nearby = new Set(routeIds);
                const corridorKm = 55;
                const distanceToSegmentKm = (point, start, end) => {
                    const radians = Math.PI / 180;
                    const scaleX = 111.32 * Math.cos(point[0] * radians);
                    const ax = (start[1] - point[1]) * scaleX;
                    const ay = (start[0] - point[0]) * 110.574;
                    const bx = (end[1] - point[1]) * scaleX;
                    const by = (end[0] - point[0]) * 110.574;
                    const dx = bx - ax;
                    const dy = by - ay;
                    const lengthSquared = dx * dx + dy * dy;
                    const progress = lengthSquared ? Math.max(0, Math.min(1, -((ax * dx) + (ay * dy)) / lengthSquared)) : 0;
                    return Math.hypot(ax + progress * dx, ay + progress * dy);
                };
                destinations.forEach(destination => {
                    if (nearby.has(String(destination.id))) return;
                    const points = [destination.location, ...(destination.activities || []).map(activity => activity.location)]
                        .map(tourLocationPoint).filter(Boolean);
                    const closeToRoute = points.some(point => anchors.length === 1
                        ? distanceToSegmentKm(point, anchors[0], anchors[0]) <= corridorKm
                        : anchors.slice(1).some((anchor, index) => distanceToSegmentKm(point, anchors[index], anchor) <= corridorKm));
                    if (closeToRoute) nearby.add(String(destination.id));
                });
                return nearby;
            }
            function haversineKm(a, b) {
                if (!a || !b) return 0;
                const rad = Math.PI / 180;
                const dLat = (b[0] - a[0]) * rad;
                const dLon = (b[1] - a[1]) * rad;
                const s1 = Math.sin(dLat / 2);
                const s2 = Math.sin(dLon / 2);
                const h = s1 * s1 + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * s2 * s2;
                return 6371 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
            }
            function formatDurationHours(hours) {
                if (!hours || hours <= 0) return '';
                const totalMins = Math.round(hours * 60);
                const h = Math.floor(totalMins / 60);
                const m = totalMins % 60;
                return h ? (m ? `${h}h ${m}m` : `${h}h`) : `${m}m`;
            }
            function updateDayEditorStripAndBadges() {
                const strip = document.getElementById('tour-day-selected-strip');
                const summaryEl = document.getElementById('tour-day-editor-summary');
                if (!catalogue) return;
                const destinations = new Map((catalogue.destinations || []).map(item => [String(item.id), item]));
                const activities = new Map((catalogue.destinations || []).flatMap(item => (item.activities || []).map(activity => [String(activity.id), activity])));
                const day = activeEditDay || 1;
                const dayDest = [...destinationList.querySelectorAll('.tour-destination:checked')]
                    .filter(input => Number(document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`)?.value) === day)
                    .map(input => ({ kind: 'destination', id: input.value, name: destinations.get(String(input.value))?.name }));
                const dayAct = [...destinationList.querySelectorAll('.tour-activity:checked')]
                    .filter(input => Number(document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(input.value)}"]`)?.value) === day)
                    .map(input => {
                        const act = activities.get(String(input.value));
                        return { kind: 'activity', id: input.value, name: act?.name, mins: Number(act?.visit_duration_minutes || 0) };
                    });
                const items = [...dayDest, ...dayAct].filter(item => item.name);
                if (strip) {
                    strip.innerHTML = items.length
                        ? `<span class="small fw-semibold tour-muted">Day ${day}:</span>` + items.map(item => `<button type="button" class="tour-stop-chip" data-remove-day-stop="${item.kind}" data-stop-id="${escapeHtml(item.id)}">${escapeHtml(item.name)} ×</button>`).join('')
                        : '';
                    strip.hidden = items.length === 0;
                }
                const totalMins = dayAct.reduce((sum, a) => sum + a.mins, 0);
                if (summaryEl) {
                    const parts = [`${dayDest.length} ${dayDest.length === 1 ? 'place' : 'places'}`];
                    if (dayAct.length) parts.push(`${dayAct.length} ${dayAct.length === 1 ? 'activity' : 'activities'}`);
                    if (totalMins > 0) parts.push(`~${formatDurationHours(totalMins / 60)} sightseeing`);
                    summaryEl.textContent = `Day ${day}: ${parts.join(' • ')}`;
                }
                destinationList.querySelectorAll('.tour-highlight-item').forEach(card => {
                    const input = card.querySelector('.tour-destination');
                    if (!input) return;
                    const idx = input.id.replace('tour-destination-', '');
                    const daySelect = document.getElementById(`tour-place-day-${idx}`);
                    const assignedDay = Number(daySelect?.value || 0);
                    const hasActivity = [...card.querySelectorAll('.tour-activity')].some(a => a.checked);
                    const isSelected = input.checked || hasActivity;
                    const badgeWrap = card.querySelector('.tour-card-day-status');
                    if (!badgeWrap) return;
                    if (!isSelected || !assignedDay) {
                        badgeWrap.innerHTML = '';
                    } else if (activeEditDay && assignedDay === activeEditDay) {
                        badgeWrap.innerHTML = `<span class="tour-stop-chip">✓ On Day ${activeEditDay}</span>`;
                    } else if (activeEditDay) {
                        badgeWrap.innerHTML = `<span class="tour-other-day-badge">On Day ${assignedDay}</span> <button type="button" class="btn btn-link btn-sm p-0 ms-1 fw-semibold text-decoration-none" data-move-to-active-day="${escapeHtml(input.value)}">Move to Day ${activeEditDay}</button>`;
                    } else {
                        badgeWrap.innerHTML = `<span class="tour-other-day-badge">Day ${assignedDay}</span>`;
                    }
                });
            }
            function applyDestinationCategoryFilter() {
                const cards = [...destinationList.querySelectorAll('.tour-highlight-item')];
                const selectedIds = new Set([...destinationList.querySelectorAll('.tour-destination:checked')].map(input => input.value));
                destinationList.querySelectorAll('.tour-activity:checked').forEach(input => {
                    const parent = input.closest('.tour-highlight-item')?.querySelector('.tour-destination');
                    if (parent) selectedIds.add(parent.value);
                });
                const selectedButton = categoryFilters.querySelector('[data-category-filter="selected"]');
                if (selectedButton) selectedButton.textContent = `Selected (${selectedIds.size})`;
                const routeIds = destinationsNearSelectedRoute();
                const query = (stopTextSearch?.value || '').trim().toLowerCase();
                let visible = 0;
                cards.forEach(card => {
                    const placeId = card.querySelector('.tour-destination')?.value;
                    const matchesCategory = activeDestinationCategory === 'all'
                        || (activeDestinationCategory === 'route' && routeIds.has(String(placeId)))
                        || (activeDestinationCategory === 'selected' && selectedIds.has(placeId))
                        || (activeDestinationCategory !== 'route' && activeDestinationCategory !== 'selected' && activeDestinationCategory !== 'all' && card.dataset.category === activeDestinationCategory);
                    const matchesQuery = !query || (card.dataset.searchText || '').includes(query);
                    const show = matchesCategory && matchesQuery;
                    card.hidden = !show;
                    if (show) visible++;
                });
                categoryFilters.querySelectorAll('[data-category-filter]').forEach(button => button.classList.toggle('active', button.dataset.categoryFilter === activeDestinationCategory));
                const empty = document.getElementById('tour-destination-empty');
                if (query && visible === 0) {
                    highlightCount.textContent = '0 matches';
                    empty.textContent = `No places or activities match "${stopTextSearch.value.trim()}". Try clearing the search or switching to "All places".`;
                    empty.hidden = false;
                } else if (activeDestinationCategory === 'route') {
                    highlightCount.textContent = `${visible} ${visible === 1 ? 'place' : 'places'} near your trip`;
                    empty.textContent = 'No mapped places are near this trip yet. Choose All places to browse every destination.';
                    empty.hidden = visible > 0;
                } else if (activeDestinationCategory === 'selected') {
                    highlightCount.textContent = `${visible} selected ${visible === 1 ? 'place' : 'places'}`;
                    empty.textContent = 'No places selected yet. Search or browse places below to add them.';
                    empty.hidden = visible > 0;
                } else {
                    highlightCount.textContent = `${visible} ${visible === 1 ? 'place' : 'places'}`;
                    empty.hidden = visible > 0;
                    empty.textContent = 'No places in this category.';
                }
                updateDayEditorStripAndBadges();
            }
            function renderTourItinerarySummary() {
                if (!catalogue || !itineraryDaysSummary) return;
                syncTourEndpointInputs();
                const totalDays = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const addDayButton = document.getElementById('tour-add-day');
                if (addDayButton) addDayButton.disabled = totalDays >= (Number(document.getElementById('tour-days').max) || 60);
                const selectedPlans = buildSelectedTourDayPlans();
                const stopCount = destinationList.querySelectorAll('.tour-destination:checked, .tour-activity:checked').length;
                document.getElementById('tour-stop-count').textContent = `${stopCount} ${stopCount === 1 ? 'stop' : 'stops'} added`;
                const optActions = document.getElementById('tour-optimize-actions');
                const selectedDestinationCount = destinationList.querySelectorAll('.tour-destination:checked').length;
                const movableOvernights = [...daySettings.querySelectorAll('.tour-day-end')].slice(0, -1)
                    .map(select => select.value).filter((id, index, ids) => id && id !== startSelect.value && ids.indexOf(id) === index);
                const optimizeRouteButton = document.getElementById('tour-optimize-route');
                const optimizePlanButton = document.getElementById('tour-optimize-plan');
                if (optimizeRouteButton) optimizeRouteButton.hidden = selectedDestinationCount < 2;
                if (optimizePlanButton) optimizePlanButton.hidden = selectedDestinationCount < 2 && movableOvernights.length < 2;
                if (optActions) optActions.hidden = optimizeRouteButton?.hidden && optimizePlanButton?.hidden;
                itineraryDaysSummary.innerHTML = Array.from({ length: totalDays }, (_, index) => {
                    const day = index + 1;
                    const startSelectForDay = day === 1 ? startSelect : document.querySelector(`.tour-day-end[data-day="${day - 1}"]`);
                    const endSelect = document.querySelector(`.tour-day-end[data-day="${day}"]`);
                    const endControl = daySettings.querySelector(`.tour-day-end[data-day="${day}"]`);
                    const startName = endpointLocation(startSelectForDay)?.name || 'Choose a start place';
                    const endName = endpointLocation(endSelect)?.name || (day === totalDays ? 'Choose a finish place' : 'Choose an overnight place');
                    const stops = selectedPlans[index]?.stops || [];
                    const stopNames = stops.map(stop => stop.name).filter(Boolean);
                    const endTrigger = `<button type="button" class="tour-location-trigger tour-itinerary-route-place" data-location-trigger data-location-target="day" data-day="${day}" aria-haspopup="dialog" aria-expanded="false" aria-label="Choose ${day === totalDays ? 'finish' : 'overnight'} location" ${endControl?.disabled ? 'disabled title="Locked by tour settings"' : ''}>${escapeHtml(endName)} <i class="bi ${endControl?.disabled ? 'bi-lock-fill' : 'bi-chevron-down'} small" aria-hidden="true"></i></button>`;
                    const startDisplay = day === 1
                        ? `<button type="button" class="tour-location-trigger tour-itinerary-route-place" data-location-trigger data-location-target="start" aria-haspopup="dialog" aria-expanded="false" aria-label="Change pickup location">${escapeHtml(startName)} <i class="bi bi-chevron-down small" aria-hidden="true"></i></button>`
                        : escapeHtml(startName);
                    return `<li><span class="tour-summary-day-num">${day}</span><span class="tour-summary-route-day-text"><strong>Day ${day}:</strong> ${escapeHtml(stopNames.join(' → ') || 'Choose places or activities')}<small class="tour-summary-route-locations d-block">From ${startDisplay} → ${endTrigger}</small></span><button type="button" class="tour-summary-route-edit" data-edit-day="${day}">${stopNames.length ? 'Edit' : 'Add places'}</button><button type="button" class="tour-summary-route-delete" data-delete-day="${day}" aria-label="Delete day ${day}" title="Delete day ${day}" ${totalDays <= 1 ? 'disabled hidden' : ''}><i class="bi bi-trash3" aria-hidden="true"></i></button></li>`;
                }).join('');
            }
            function searchGoogleTourLocations() {
                const query = (activeLocationTrigger?.matches('.tour-endpoint-input') ? activeLocationTrigger.value : locationSearch.value).trim();
                const sequence = ++googleLocationSearchSequence;
                clearTimeout(googleLocationSearchTimer);
                googleLocationOptions.innerHTML = '';
                if (query.length < 2) return;
                googleLocationSearchTimer = setTimeout(async () => {
                    try {
                        const response = await fetch(`/api/places/search?query=${encodeURIComponent(query)}&limit=5`);
                        const data = await response.json();
                        if (sequence !== googleLocationSearchSequence) return;
                        const matches = data.status === 'success' && Array.isArray(data.data) ? data.data : [];
                        googleLocationOptions.innerHTML = matches.length
                            ? matches.map(item => `<button type="button" class="tour-location-option" role="option" data-google-place-id="${escapeHtml(item.place_id)}"><span class="fw-semibold">${escapeHtml(item.main_text || item.description)}</span><small>${escapeHtml(item.secondary_text || item.description || 'Google location')}</small></button>`).join('')
                            : '<p class="small tour-muted text-center my-2">No Google locations found. Try another search.</p>';
                    } catch (_) {
                        if (sequence === googleLocationSearchSequence) googleLocationOptions.innerHTML = '<p class="small tour-muted text-center my-2">Google location search is unavailable. Try again later.</p>';
                    }
                }, 250);
            }
            async function selectGoogleTourLocation(placeId) {
                const target = activeLocationTarget;
                if (!target) return;
                const response = await fetch(`/api/places/details?place_id=${encodeURIComponent(placeId)}`);
                const result = await response.json();
                const place = result.data;
                if (result.status !== 'success' || !place?.name || !Number.isFinite(Number(place.latitude)) || !Number.isFinite(Number(place.longitude))) {
                    showError('We could not load that Google location. Search again and choose another result.');
                    return;
                }
                const select = target.kind === 'start'
                    ? startSelect
                    : target.kind === 'finish'
                        ? daySettings.querySelector(`.tour-day-end[data-day="${document.getElementById('tour-days').value}"]`)
                        : daySettings.querySelector(`.tour-day-end[data-day="${target.day}"]`);
                if (!select) return;
                setCustomEndpoint(select, place);
                if (target.kind === 'start') syncRoundTripEnd();
                closeTourLocationPicker();
                invalidateDisplayedQuote();
                renderSelectedTourMap();
                renderTourItinerarySummary();
                renderTourSummaryDetails();
                saveLocalDraft();
                scheduleLiveRoutePreview(true);
                scheduleAutomaticPriceRefresh();
            }
            function openTourLocationPicker(trigger) {
                if (trigger.disabled) return;
                activeLocationTrigger?.setAttribute('aria-expanded', 'false');
                activeLocationTrigger = trigger;
                activeLocationTarget = { kind: trigger.dataset.locationTarget, day: Number(trigger.dataset.day) || null };
                const isInlineSearch = trigger.matches('.tour-endpoint-input');
                locationPicker.dataset.inlineSearch = String(isInlineSearch);
                locationSearch.hidden = isInlineSearch;
                locationSearch.value = isInlineSearch ? trigger.value : '';
                googleLocationOptions.innerHTML = '';
                locationPicker.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                const rect = trigger.getBoundingClientRect();
                const contentWidth = 300;
                const width = Math.min(Math.max(rect.width, contentWidth), window.innerWidth - 24);
                const left = Math.min(Math.max(12, rect.left), window.innerWidth - width - 12);
                const estimatedHeight = 230;
                const top = rect.bottom + estimatedHeight + 12 > window.innerHeight ? Math.max(12, rect.top - estimatedHeight - 8) : rect.bottom + 8;
                locationPicker.style.width = `${width}px`;
                locationPicker.style.left = `${left}px`;
                locationPicker.style.top = `${top}px`;
                if (isInlineSearch) searchGoogleTourLocations();
                else locationSearch.focus();
            }
            function closeTourLocationPicker() {
                locationPicker.hidden = true;
                activeLocationTrigger?.setAttribute('aria-expanded', 'false');
                activeLocationTrigger = null;
                activeLocationTarget = null;
                delete locationPicker.dataset.inlineSearch;
                locationSearch.hidden = false;
                locationSearch.value = '';
            }
            [startLocationInput, endLocationInput].forEach(input => {
                input.addEventListener('focus', () => { if (!input.disabled) openTourLocationPicker(input); });
                input.addEventListener('input', () => {
                    input.setCustomValidity('Choose a location from the suggestions.');
                    if (activeLocationTrigger !== input || locationPicker.hidden) openTourLocationPicker(input);
                    else searchGoogleTourLocations();
                });
                input.addEventListener('keydown', event => {
                    if (event.key === 'Enter') { event.preventDefault(); googleLocationOptions.querySelector('[data-google-place-id]')?.click(); }
                    if (event.key === 'Escape' && !locationPicker.hidden) { closeTourLocationPicker(); input.focus(); }
                });
            });
            document.getElementById('tour-step-2').addEventListener('click', event => {
                const trigger = event.target.closest('[data-location-trigger]');
                if (trigger) {
                    event.preventDefault();
                    if (activeLocationTrigger === trigger && !locationPicker.hidden) closeTourLocationPicker();
                    else openTourLocationPicker(trigger);
                    return;
                }
                if (event.target.closest('#tour-location-picker-close')) { closeTourLocationPicker(); return; }
                const googlePlace = event.target.closest('[data-google-place-id]');
                if (googlePlace) { selectGoogleTourLocation(googlePlace.dataset.googlePlaceId).catch(() => showError('We could not load that Google location. Search again and choose another result.')); return; }
            });
            locationSearch.addEventListener('input', searchGoogleTourLocations);
            document.addEventListener('click', event => {
                if (!locationPicker.hidden && !locationPicker.contains(event.target) && !event.target.closest('[data-location-trigger], .tour-endpoint-input')) closeTourLocationPicker();
            });
            document.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || locationPicker.hidden) return;
                const trigger = activeLocationTrigger;
                closeTourLocationPicker();
                trigger?.focus();
            });
            itineraryDaysSummary.addEventListener('click', event => {
                const deleteDay = event.target.closest('[data-delete-day]');
                if (deleteDay) { deleteTourDay(Number(deleteDay.dataset.deleteDay)); return; }
                const addStop = event.target.closest('[data-add-stop-day]');
                if (addStop) { openTourDayEditor(Number(addStop.dataset.addStopDay), true); return; }
                const editDay = event.target.closest('[data-edit-day]');
                if (editDay) { openTourDayEditor(Number(editDay.dataset.editDay)); return; }
                const remove = event.target.closest('[data-remove-stop]');
                if (!remove) return;
                const selector = remove.dataset.removeStop === 'destination' ? '.tour-destination' : '.tour-activity';
                const input = [...destinationList.querySelectorAll(selector)].find(item => item.value === remove.dataset.stopId);
                if (!input) return;
                input.checked = false;
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                renderSelectedTourMap();
                invalidateDisplayedQuote();
                renderTourSummaryDetails();
                scheduleAutomaticPriceRefresh();
            });
            function minimumVisitDay(destinationId, locationId) {
                const destinations = new Map((catalogue?.destinations || []).map(item => [String(item.id), item]));
                const assignedDays = [...daySettings.querySelectorAll('.tour-day-end')]
                    .filter(select => {
                        const endpoint = destinations.get(String(select.value));
                        return String(select.value) === String(destinationId)
                            || (locationId && String(endpoint?.location?.id) === String(locationId));
                    })
                    .map(select => Number(select.dataset.day))
                    .filter(Number.isFinite);
                return assignedDays.length ? Math.max(1, Math.min(...assignedDays)) : 1;
            }
            function refreshVisitDayOptions() {
                const tripDays = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const update = (select, minimumDay, checked) => {
                    const current = Number(select.value);
                    const nextDay = current >= minimumDay && current <= tripDays ? current : (checked ? minimumDay : 0);
                    select.innerHTML = `<option value="">Choose a day</option>${Array.from({ length: Math.max(0, tripDays - minimumDay + 1) }, (_, index) => {
                        const day = minimumDay + index;
                        return `<option value="${day}" ${nextDay === day ? 'selected' : ''}>Day ${day}</option>`;
                    }).join('')}`;
                    select.value = nextDay ? String(nextDay) : '';
                };
                destinationList.querySelectorAll('.tour-destination').forEach(input => {
                    const select = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                    const destination = catalogue?.destinations?.find(item => String(item.id) === String(input.value));
                    const hasSelectedActivity = [...input.closest('.tour-highlight-item').querySelectorAll('.tour-activity')].some(activity => activity.checked);
                    if (select && destination) update(select, minimumVisitDay(destination.id, destination.location?.id), input.checked || hasSelectedActivity);
                });
                syncActivityDaysFromDestinations();
            }
            function syncActivityDaysFromDestinations() {
                destinationList.querySelectorAll('.tour-activity-day').forEach(input => {
                    input.value = document.getElementById(`tour-place-day-${input.dataset.destinationIndex}`)?.value || '';
                });
            }
            function syncStopDaySelectors() {
                refreshVisitDayOptions();
                destinationList.querySelectorAll('.tour-destination').forEach(input => {
                    const daySelect = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                    if (!daySelect) return;
                    const hasSelectedActivity = [...input.closest('.tour-highlight-item').querySelectorAll('.tour-activity')].some(activity => activity.checked);
                    const selectedForDay = input.checked || hasSelectedActivity;
                    daySelect.disabled = !selectedForDay;
                    if (!selectedForDay) daySelect.value = '';
                });
                syncActivityDaysFromDestinations();
                renderTourItinerarySummary();
            }
            async function request(url, options = {}) {
                const controller = new AbortController();
                const timeout = setTimeout(() => controller.abort(), 30000);
                let response;
                let body;
                try {
                    response = await fetch(url, { credentials: 'same-origin', ...options, signal: options.signal || controller.signal, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.headers || {}) } });
                    body = await response.json().catch(() => ({}));
                } catch (error) {
                    if (error?.name === 'AbortError') {
                        throw new Error('This is taking longer than expected. Please try again.');
                    }
                    throw error;
                } finally {
                    clearTimeout(timeout);
                }
                if (!response.ok || body.success === false) {
                    const messages = body.errors ? Object.values(body.errors).flat().join(' ') : body.message;
                    throw new Error(messages || 'We could not load tour information. Please try again.');
                }
                return body.data;
            }
            function tourPlanForCheckout() {
                const customAnswers = Object.fromEntries([...document.querySelectorAll('[data-custom-name]')].reduce((entries, input) => {
                    if (input.type === 'radio') {
                        if (input.checked) entries.push([input.dataset.customName, input.value]);
                    } else {
                        entries.push([input.dataset.customName, input.type === 'checkbox' ? input.checked : input.value]);
                    }
                    return entries;
                }, []));
                return {
                    vehicle_class_id: classSelect.value,
                    service_package_id: packageSelect.value || null,
                    start_date: document.getElementById('tour-date').value,
                    duration_days: Number(document.getElementById('tour-days').value),
                    adult_count: Number(document.getElementById('tour-adults').value),
                    child_count: Number(document.getElementById('tour-children').value),
                    luggage_count: Number(document.getElementById('tour-luggage').value),
                    days: itineraryDays(),
                    custom_answers: customAnswers,
                };
            }
            async function startTourCheckout(intent = 'booking', button = null, routeChoice = preferredRouteChoice) {
                const action = button || document.getElementById('tour-summary-goto-contact');
                if (!startLocationInput.reportValidity() || (!endLocationInput.disabled && !endLocationInput.reportValidity())) return;
                if (!classSelect.value) {
                    showError('Choose a vehicle before continuing.');
                    return;
                }
                if (action) {
                    action.disabled = true;
                    action.dataset.originalText ||= action.textContent.trim();
                    action.textContent = intent === 'quotation' ? 'Opening quotation…' : 'Opening checkout…';
                }
                try {
                    const started = await request('/tours/checkout/start', {
                        method: 'POST',
                        body: JSON.stringify({
                            intent,
                            route_choice: routeChoice,
                            adult_count: Number(document.getElementById('tour-adults').value),
                            child_count: Number(document.getElementById('tour-children').value),
                            luggage_count: Number(document.getElementById('tour-luggage').value),
                            plan: tourPlanForCheckout(),
                        }),
                    });
                    window.location.assign(started.checkout_url);
                } catch (exception) {
                    showError(exception.message || 'We could not continue to checkout. Check your trip plan and try again.');
                    if (action) {
                        action.disabled = false;
                        action.textContent = action.dataset.originalText || 'Book now →';
                    }
                }
            }
            async function loadDayRateFallback(sequence, reason) {
                classPricesLoading = true;
                classRoutePrices.clear();
                classPriceRouteLabel = null;
                renderClassCards();
                updateTourBookingActions();
                const pricingParams = new URLSearchParams({
                    pricing_start_date: document.getElementById('tour-date').value,
                    pricing_duration_days: document.getElementById('tour-days').value,
                    pricing_adults: document.getElementById('tour-adults').value,
                    pricing_children: document.getElementById('tour-children').value,
                    pricing_luggage: document.getElementById('tour-luggage').value,
                    pricing_package_id: packageSelect.value || '',
                });
                try {
                    const data = await request(`${api}/services?${pricingParams.toString()}`);
                    if (sequence !== liveRoutePreviewRequest) return;
                    const classPrices = data.services?.[0]?.class_prices || [];
                    classPrices.forEach(item => {
                        if (item.original) classRoutePrices.set(String(item.vehicle_class_id), item.original);
                    });
                    classPriceRouteLabel = 'DAY RATE PRICE';
                    classPricesLoading = false;
                    renderClassCards();
                    updateTourBookingActions();
                    const routePrice = classRoutePrices.get(String(classSelect.value));
                    if (routePrice?.status === 'priced' && Number.isFinite(Number(routePrice.total_amount))) {
                        const formatted = `${routePrice.currency} ${formatTourMoney(routePrice.total_amount, routePrice.currency)}`;
                        document.getElementById('tour-total-amount').textContent = formatTourMoney(routePrice.total_amount, routePrice.currency);
                        document.getElementById('tour-total-amount').classList.remove('is-pending');
                        document.getElementById('tour-summary-currency').textContent = routePrice.currency;
                        document.getElementById('tour-summary-total-label').textContent = 'Day rate';
                        document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || `${reason} Complete the route to get the full-trip price.`;
                        updateMobileSummaryBar(formatted);
                    } else {
                        document.getElementById('tour-total-amount').textContent = 'Pending';
                        document.getElementById('tour-total-amount').classList.add('is-pending');
                        document.getElementById('tour-summary-currency').textContent = '';
                        document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || 'A price is not available for this trip. Request a quotation to continue.';
                    }
                } catch (_) {
                    if (sequence !== liveRoutePreviewRequest) return;
                    classRoutePrices.clear();
                    classPriceRouteLabel = null;
                    classPricesLoading = false;
                    renderClassCards();
                    updateTourBookingActions();
                    document.getElementById('tour-total-amount').textContent = 'Pending';
                    document.getElementById('tour-total-amount').classList.add('is-pending');
                    document.getElementById('tour-summary-currency').textContent = '';
                    document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || 'A price is not available for this trip. Request a quotation to continue.';
                }
            }
            function scheduleLiveRoutePreview(forceRefresh = false) {
                clearTimeout(liveRoutePreviewTimer);
                const sequence = ++liveRoutePreviewRequest;
                const plans = buildSelectedTourDayPlans();
                const planKey = selectedTourPlanKey();
                const pricingKey = selectedTourPricingKey();
                const pricingClassId = tourPricingVehicleClassId();
                if (!startSelect.value || !pricingClassId || !plans.length || plans.some(day => !day.start || !day.end)) {
                    currentLiveRouteOptions = null;
                    classPricesLoading = true;
                    classRoutePrices.clear();
                    classPriceRouteLabel = null;
                    renderClassCards();
                    updateTourBookingActions();
                    document.getElementById('tour-total-amount').textContent = 'Pending';
                    document.getElementById('tour-total-amount').classList.add('is-pending');
                    document.getElementById('tour-summary-currency').textContent = '';
                    liveRoutePreviewTimer = setTimeout(async () => {
                        const pricingParams = new URLSearchParams({
                            pricing_start_date: document.getElementById('tour-date').value,
                            pricing_duration_days: document.getElementById('tour-days').value,
                            pricing_adults: document.getElementById('tour-adults').value,
                            pricing_children: document.getElementById('tour-children').value,
                            pricing_luggage: document.getElementById('tour-luggage').value,
                            pricing_package_id: packageSelect.value || '',
                        });
                        try {
                            const data = await request(`${api}/services?${pricingParams.toString()}`);
                            if (sequence !== liveRoutePreviewRequest) return;
                            const classPrices = data.services?.[0]?.class_prices || [];
                            classRoutePrices.clear();
                            classPrices.forEach(item => {
                                if (item.original) classRoutePrices.set(String(item.vehicle_class_id), item.original);
                            });
                            classPriceRouteLabel = 'DAY RATE PRICE';
                            classPricesLoading = false;
                            renderClassCards();
                            updateTourBookingActions();
                            const routePrice = classRoutePrices.get(String(classSelect.value));
                            if (routePrice?.status === 'priced') {
                                const formatted = `${routePrice.currency} ${formatTourMoney(routePrice.total_amount, routePrice.currency)}`;
                                document.getElementById('tour-total-amount').textContent = formatTourMoney(routePrice.total_amount, routePrice.currency);
                                document.getElementById('tour-summary-currency').textContent = routePrice.currency;
                                document.getElementById('tour-summary-total-label').textContent = 'Transport price';
                                document.getElementById('tour-total-amount').classList.remove('is-pending');
                                document.getElementById('tour-summary-price-status').textContent = 'Price is refreshed when you change your route.';
                                updateMobileSummaryBar(formatted);
                            }
                        } catch (_) {
                            if (sequence === liveRoutePreviewRequest) {
                                classRoutePrices.clear();
                                classPriceRouteLabel = null;
                                classPricesLoading = false;
                                renderClassCards();
                                updateTourBookingActions();
                                document.getElementById('tour-total-amount').textContent = 'Pending';
                                document.getElementById('tour-total-amount').classList.add('is-pending');
                                document.getElementById('tour-summary-currency').textContent = '';
                                document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || 'A price is not available yet. Request a quote if you need one now.';
                            }
                        }
                    }, 650);
                    return;
                }
                if (!forceRefresh && currentLiveRouteOptions?.pricingKey === pricingKey) {
                    classPricesLoading = false;
                    renderClassCards();
                    renderComparedTourMap(currentLiveRouteOptions);
                    updateTourBookingActions();
                    return;
                }
                classPricesLoading = true;
                classRoutePrices.clear();
                classPriceRouteLabel = null;
                renderClassCards();
                document.getElementById('tour-total-amount').textContent = 'Pending';
                document.getElementById('tour-total-amount').classList.add('is-pending');
                document.getElementById('tour-summary-currency').textContent = '';
                currentLiveRouteOptions = null;
                currentLiveRouteChoice = 'original';
                document.getElementById('tour-summary-price-status').textContent = missingTourPriceRequirements() || 'Getting your trip price…';
                liveRoutePreviewTimer = setTimeout(async () => {
                    try {
                        const route = await request(`${api}/route-preview`, {
                            method: 'POST',
                            body: JSON.stringify({
                                vehicle_class_id: pricingClassId,
                                service_package_id: packageSelect.value || null,
                                start_date: document.getElementById('tour-date').value,
                                duration_days: Number(document.getElementById('tour-days').value) || 1,
                                adult_count: Number(document.getElementById('tour-adults').value) || 0,
                                child_count: Number(document.getElementById('tour-children').value) || 0,
                                luggage_count: Number(document.getElementById('tour-luggage').value) || 0,
                                days: plans.map(day => ({
                                    day_number: day.day,
                                    ...endpointRequestFields(day.start, 'start'),
                                    ...endpointRequestFields(day.end, 'end'),
                                    start_time: day.startTime,
                                    stops: day.stops.map((stop, index) => ({
                                        visit_id: `day-${day.day}-stop-${index + 1}`,
                                        kind: stop.kind,
                                        catalogue_id: stop.id,
                                        locked: stop.locked,
                                        ...(stop.arrivalTime ? { arrival_time: stop.arrivalTime } : {}),
                                    })),
                                })),
                            }),
                        });
                        if (sequence !== liveRoutePreviewRequest) return;
                        if (route.status === 'unavailable' || !Number.isFinite(Number(route.distance_km))) {
                            await loadDayRateFallback(sequence, 'We could not confirm the route.');
                            const help = document.getElementById('tour-map-help');
                            if (help) help.textContent = 'We could not map the drive between all your stops. Your selected places are still saved.';
                            return;
                        }
                        currentLiveRouteOptions = { ...route, original: route, suggested: route, changed: false, planKey, pricingKey, vehicle_class_id: String(pricingClassId), service_package_id: String(packageSelect.value || '') };
                        setClassRoutePrices(currentLiveRouteOptions, 'original');
                        classPricesLoading = false;
                        renderClassCards();
                        updateTourBookingActions();
                        renderComparedTourMap(currentLiveRouteOptions);
                        renderTourItinerarySummary();
                        renderTourSummaryDetails();
                        showRoutePriceSummary(currentLiveRouteOptions, 'original');
                    } catch (_) {
                        if (sequence !== liveRoutePreviewRequest) return;
                        await loadDayRateFallback(sequence, 'We could not confirm the full route price.');
                        const help = document.getElementById('tour-map-help');
                        if (help) help.textContent = 'We could not map the drive between all your stops. Your selected places are still saved.';
                    }
                }, 650);
            }
            function currentService() { return selectedService; }
            function renderTourActivity(activity, destinationIndex, destinationId, selected, visitDay) {
                const name = `<strong>${escapeHtml(activity.name)}</strong>${activity.visit_duration_minutes ? ` <span class="tour-muted">(${escapeHtml(activity.visit_duration_minutes)} min)</span>` : ''}${activity.description ? `<div class="small tour-muted ms-4">${escapeHtml(activity.description)}</div>` : ''}`;
                if (!activity.is_selectable) return `<div class="mb-0 pb-1 border-bottom border-light small">${name}</div>`;
                return `<div class="mb-0 pb-1 border-bottom border-light"><label class="form-check small mb-0" style="cursor: pointer;"><input class="form-check-input tour-activity" type="checkbox" value="${escapeHtml(activity.id)}" id="tour-activity-${destinationIndex}-${escapeHtml(activity.id)}" ${selected ? 'checked' : ''}><span class="form-check-label">${name}</span></label><input type="hidden" class="tour-activity-day" data-activity="${escapeHtml(activity.id)}" data-destination-id="${escapeHtml(destinationId)}" data-destination-index="${destinationIndex}" value="${escapeHtml(visitDay || '')}"></div>`;
            }
            function fillOptions() {
                const service = currentService();
                const packages = service?.packages || [];
                classSelect.innerHTML = '<option value="">Choose a vehicle type</option>' + (service?.classes || []).map(item => `<option value="${escapeHtml(item.id)}">${escapeHtml(item.display_name || item.name)}${item.max_passengers ? ` — up to ${escapeHtml(item.max_passengers)} passengers` : ''}</option>`).join('');
                packageSelect.innerHTML = '<option value="">Choose later</option>' + packages.map(item => `<option value="${escapeHtml(item.id)}">${escapeHtml(item.name)}</option>`).join('');
                if (packages.length === 1) packageSelect.value = packages[0].id;
                const packageField = document.getElementById('tour-package-field');
                packageField.hidden = packages.length <= 1;
                packageField.classList.toggle('col-md-12', packages.length > 1);
                packageField.classList.toggle('col-md-6', packages.length <= 1);
                const aiAvailable = Boolean(service?.ai_itinerary_helper_enabled && service?.ai_itinerary_helper_configured);
                document.getElementById('tour-prompt').disabled = !aiAvailable;
                document.getElementById('tour-ai-suggest').disabled = !aiAvailable;
                document.getElementById('tour-ai-status').textContent = !service?.ai_itinerary_helper_enabled
                    ? 'AI trip planning is turned off in booking settings. You can still build your route below.'
                    : !service?.ai_itinerary_helper_configured
                        ? 'AI trip planning is not configured yet. You can still build your route below.'
                        : '';
                roundTripRequired = service?.round_trip_required !== false;
                syncTourEndpointInputs();
                limitPackageClasses();
                renderCustomFields();
            }
            function renderCustomFields() {
                const fields = (currentService()?.form_fields || []).filter(field => !['contact_whatsapp', 'special_requests'].includes(field.name));
                document.getElementById('tour-custom-fields').innerHTML = fields.map(field => {
                    const id = `tour-custom-${field.name}`; const required = field.required ? 'required' : ''; const label = escapeHtml(field.label);
                    let control = '';
                    if (field.type === 'textarea') control = `<textarea class="form-control" id="${escapeHtml(id)}" data-custom-name="${escapeHtml(field.name)}" ${required} placeholder="${escapeHtml(field.placeholder || '')}"></textarea>`;
                    else if (field.type === 'select') control = `<select class="form-select no-nice" id="${escapeHtml(id)}" data-custom-name="${escapeHtml(field.name)}" ${required}><option value="">Choose</option>${(field.options || []).map(option => `<option value="${escapeHtml(option.value)}">${escapeHtml(option.label)}</option>`).join('')}</select>`;
                    else if (field.type === 'radio') control = `<div>${(field.options || []).map((option, index) => `<label class="form-check me-3"><input class="form-check-input" type="radio" id="${escapeHtml(id)}-${index}" name="${escapeHtml(id)}" data-custom-name="${escapeHtml(field.name)}" value="${escapeHtml(option.value)}" ${required && index === 0 ? 'required' : ''}><span class="form-check-label">${escapeHtml(option.label)}</span></label>`).join('')}</div>`;
                    else if (field.type === 'checkbox') control = `<label class="form-check mt-2"><input class="form-check-input" type="checkbox" id="${escapeHtml(id)}" data-custom-name="${escapeHtml(field.name)}" ${required}><span class="form-check-label">${label}</span></label>`;
                    else control = `<input class="form-control" type="${['number', 'date', 'time'].includes(field.type) ? field.type : 'text'}" id="${escapeHtml(id)}" data-custom-name="${escapeHtml(field.name)}" ${required} placeholder="${escapeHtml(field.placeholder || '')}" ${field.type === 'number' && field.validation?.min != null ? `min="${escapeHtml(field.validation.min)}"` : ''} ${field.type === 'number' && field.validation?.max != null ? `max="${escapeHtml(field.validation.max)}"` : ''}>`;
                    const caption = field.type === 'radio' ? `<div class="form-label">${label}${field.required ? ' *' : ''}</div>` : `<label class="form-label" for="${escapeHtml(id)}">${label}${field.required ? ' *' : ''}</label>`;
                    return `<div class="col-md-6">${caption}${control}${field.hint ? `<div class="form-text">${escapeHtml(field.hint)}</div>` : ''}</div>`;
                }).join('');
            }
            function limitPackageClasses() {
                const chosen = (currentService()?.packages || []).find(item => String(item.id) === String(packageSelect.value));
                const allowed = chosen ? new Set([chosen.default_vehicle_class_id, ...(chosen.allowed_upgrade_class_ids || [])].filter(Boolean).map(String)) : null;
                [...classSelect.options].forEach(option => { option.disabled = !!allowed && option.value !== '' && !allowed.has(option.value); });
                if (allowed && !allowed.has(String(classSelect.value))) classSelect.value = chosen.default_vehicle_class_id || '';
                renderClassCards();
            }
            function renderClassCards() {
                const chosen = (currentService()?.packages || []).find(item => String(item.id) === String(packageSelect.value));
                const allowed = chosen ? new Set([chosen.default_vehicle_class_id, ...(chosen.allowed_upgrade_class_ids || [])].filter(Boolean).map(String)) : null;
                const partySize = Number(document.getElementById('tour-adults').value || 0) + Number(document.getElementById('tour-children').value || 0);
                const luggage = Number(document.getElementById('tour-luggage').value || 0);
                const cards = document.getElementById('tour-class-cards');
                const vehicleClasses = [...(currentService()?.classes || [])].sort((a, b) => {
                    const price = item => {
                        const value = classRoutePrices.get(String(item.id));
                        return value?.status === 'priced' && Number.isFinite(Number(value.total_amount)) ? Number(value.total_amount) : null;
                    };
                    const aPrice = price(a);
                    const bPrice = price(b);
                    return aPrice === null ? (bPrice === null ? 0 : 1) : bPrice === null ? -1 : aPrice - bPrice;
                });
                let fittingCount = 0;
                cards.innerHTML = vehicleClasses.map((item, index) => {
                    const classId = String(item.id);
                    const packageAllowed = !allowed || allowed.has(classId);
                    const capacityFits = partySize > 0 && partySize <= Number(item.max_passengers) && luggage <= Number(item.max_luggage);
                    if (packageAllowed && capacityFits) fittingCount++;
                    const disabled = !packageAllowed || !capacityFits;
                    if (String(classSelect.value) === classId && disabled) classSelect.value = '';
                    const selected = String(classSelect.value) === classId;
                    const reason = !packageAllowed ? 'Not offered with this package' : !capacityFits ? 'Does not fit the selected travellers or luggage' : '';
                    const routePrice = classRoutePrices.get(String(item.id));
                    const routePriceMarkup = disabled ? '' : routePrice?.status === 'priced' && Number.isFinite(Number(routePrice.total_amount))
                        ? `<span class="tour-class-price"><small>ROUTE PRICE</small><strong>${escapeHtml(routePrice.currency || 'LKR')} ${formatTourMoney(routePrice.total_amount, routePrice.currency || 'LKR')}</strong></span>`
                        : routePrice?.status === 'quotation_required'
                            ? `<span class="tour-class-price"><small>PRICE</small><strong>Price on request</strong></span>`
                             : classPricesLoading
                                ? `<span class="tour-class-price" aria-live="polite"><small>ROUTE PRICE</small><strong><span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Getting price…</strong></span>`
                        : `<span class="tour-class-price"><small>ROUTE PRICE</small><strong>${item.is_inquiry_only ? 'Price on request' : 'See price at checkout'}</strong></span>`;
                    return `<div class="col-md-6"><label class="tour-option tour-class-option d-flex flex-column position-relative ${disabled ? 'opacity-50' : ''}" for="tour-class-choice-${index}"><input class="form-check-input position-absolute top-0 end-0 m-2 tour-class-choice" type="radio" name="tour_class_choice" id="tour-class-choice-${index}" value="${escapeHtml(item.id)}" ${selected ? 'checked' : ''} ${disabled ? 'disabled' : ''} required><div class="d-flex align-items-center justify-content-between gap-2 pe-4"><strong class="d-block text-dark">${escapeHtml(item.display_name || item.name)}</strong>${routePriceMarkup}</div><div class="tour-class-meta small tour-muted d-flex flex-wrap"><span class="tour-class-capacity" title="Up to ${escapeHtml(item.max_passengers)} travellers" aria-label="Up to ${escapeHtml(item.max_passengers)} travellers"><i class="bi bi-people-fill" aria-hidden="true"></i><span>${escapeHtml(item.max_passengers)}</span></span><span class="tour-class-capacity" title="${escapeHtml(item.max_luggage)} luggage items" aria-label="${escapeHtml(item.max_luggage)} luggage items"><i class="bi bi-briefcase-fill" aria-hidden="true"></i><span>${escapeHtml(item.max_luggage)}</span></span></div>${reason ? `<span class="d-block small text-danger mt-2">${escapeHtml(reason)}</span>` : ''}</label></div>`;
                }).join('');
                const capWarn = document.getElementById('tour-capacity-warning');
                if (capWarn) {
                    if (partySize <= 0) {
                        capWarn.textContent = 'Add at least 1 traveller to see matching vehicles.';
                        capWarn.hidden = false;
                    } else if (fittingCount === 0 && (currentService()?.classes || []).length > 0) {
                        capWarn.textContent = `No single vehicle fits ${partySize} travellers and ${luggage} luggage items. Reduce luggage or contact us on WhatsApp for a multi-vehicle quote.`;
                        capWarn.hidden = false;
                    } else {
                        capWarn.hidden = true;
                    }
                }
            }
            function applyPackageTemplate() {
                const packageData = (currentService()?.packages || []).find(item => item.id === packageSelect.value);
                const days = packageData?.tour_itinerary_template?.days;
                selectedTemplateDays = Array.isArray(days) ? days : [];
                if (!selectedTemplateDays.length) return;
                document.getElementById('tour-days').value = days.length;
                const count = days.length;
                document.querySelectorAll('.tour-place-day').forEach(select => {
                    const current = Number(select.value);
                    select.innerHTML = `<option value="">Choose a day</option>${Array.from({ length: count }, (_, day) => `<option value="${day + 1}" ${current === day + 1 ? 'selected' : ''}>Day ${day + 1}</option>`).join('')}`;
                });
                const firstDay = [...days].sort((a, b) => a.day_number - b.day_number)[0];
                startSelect.value = firstDay.start_destination_id;
                renderDaySettings();
                for (const day of days) {
                    const end = document.getElementById(`tour-day-end-${day.day_number}`);
                    if (end) end.value = day.end_destination_id;
                }
                document.querySelectorAll('.tour-destination,.tour-activity').forEach(input => { input.checked = false; });
                for (const day of days) {
                    for (const stop of day.stops || []) {
                        const selector = stop.kind === 'destination' ? '.tour-destination' : '.tour-activity';
                        const input = [...document.querySelectorAll(selector)].find(item => item.value === stop.catalogue_id);
                        if (input) {
                            input.checked = true;
                            if (stop.kind === 'destination') {
                                const daySelect = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                                if (daySelect) daySelect.value = String(day.day_number);
                            }
                            if (stop.kind === 'activity') {
                                const activityDay = document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(stop.catalogue_id)}"]`);
                                const placeDay = activityDay && document.getElementById(`tour-place-day-${activityDay.dataset.destinationIndex}`);
                                if (placeDay) placeDay.value = String(day.day_number);
                            }
                        }
                    }
                }
                syncRoundTripEnd();
                syncStopSearchSelection();
                limitPackageClasses();
                results.hidden = true;
            }
            function syncRoundTripEnd() {
                if (!roundTripRequired || !startSelect.value) return;
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const finalEnd = document.getElementById(`tour-day-end-${days}`);
                if (finalEnd) window.jQuery(finalEnd).val(startSelect.value).trigger('change.select2');
            }
            function renderDaySettings(endOverrides = null) {
                if (!catalogue) return;
                const destinations = catalogue.destinations || [];
                const days = Number(document.getElementById('tour-days').value) || 1;
                const priorEnds = endOverrides || new Map([...daySettings.querySelectorAll('.tour-day-end')].map(select => [Number(select.dataset.day), select.value]));
                const settingsMarkup = Array.from({ length: Math.max(1, Math.min(days, 60)) }, (_, index) => {
                    const day = index + 1;
                    const final = day === days;
                    const label = final ? (roundTripRequired ? 'Finish location (returns to start)' : 'Finish location') : `Day ${day} overnight location`;
                    const disabled = final && roundTripRequired;
                    const startEndpoint = endpointLocation(startSelect);
                    return `<div class="col-md-6"><label for="tour-day-end-${day}" class="form-label mb-1">${label}${!final ? ' *' : ''}</label><select id="tour-day-end-${day}" class="form-select no-nice tour-day-end tour-location-select" data-day="${day}" ${!final ? 'required' : ''} ${disabled ? 'disabled' : ''}><option value="${escapeHtml(startSelect.value)}">${escapeHtml(startEndpoint?.name || 'Return to start')}</option>${customEndpointOptions(startSelect.value)}${destinations.map(item => `<option value="${escapeHtml(item.id)}">${escapeHtml(item.name)}</option>`).join('')}</select></div>`;
                }).join('');
                daySettings.querySelectorAll('.tour-day-end').forEach(destroyTourSearch);
                daySettings.innerHTML = settingsMarkup;
                daySettings.querySelectorAll('.tour-day-end').forEach(select => { select.value = selectedEndForDay(priorEnds, Number(select.dataset.day), startSelect.value); });
                syncRoundTripEnd();
                daySettings.querySelectorAll('.tour-day-end:not(:disabled)').forEach(select => enhanceTourSearch(select, 'Search a listed place'));
                applyDestinationCategoryFilter();
                refreshVisitDayOptions();
                renderTourItinerarySummary();
            }
            function deleteTourDay(day) {
                const totalDays = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                if (!Number.isInteger(day) || day < 1 || day > totalDays || totalDays <= 1) return;

                const oldEnds = new Map([...daySettings.querySelectorAll('.tour-day-end')].map(select => [Number(select.dataset.day), select.value]));
                const nextDays = totalDays - 1;
                const nextEnds = new Map();
                for (let nextDay = 1; nextDay <= nextDays; nextDay++) {
                    const oldDay = nextDay < day ? nextDay : nextDay + 1;
                    nextEnds.set(nextDay, nextDay === day - 1 && day === totalDays && roundTripRequired
                        ? startSelect.value
                        : oldEnds.get(oldDay) || startSelect.value);
                }

                destinationList.querySelectorAll('.tour-place-day').forEach(select => {
                    const assignedDay = Number(select.value);
                    if (!assignedDay) return;
                    select.value = String(assignedDay === day ? Math.max(1, day - 1) : assignedDay > day ? assignedDay - 1 : assignedDay);
                });
                selectedTemplateDays = selectedTemplateDays
                    .filter(templateDay => Number(templateDay.day_number) !== day)
                    .map(templateDay => ({ ...templateDay, day_number: Number(templateDay.day_number) > day ? Number(templateDay.day_number) - 1 : Number(templateDay.day_number) }));
                document.getElementById('tour-days').value = String(nextDays);
                renderDaySettings(nextEnds);
                syncStopDaySelectors();
                renderSelectedTourMap();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                currentLiveRouteOptions = null;
                currentRouteOptions = null;
                saveLocalDraft();
                scheduleLiveRoutePreview();
                scheduleAutomaticPriceRefresh();
            }
            function selectedEndForDay(priorEnds, day, startId) {
                const selected = priorEnds.get(day);
                return [...daySettings.querySelectorAll(`#tour-day-end-${day} option`)].some(option => option.value === selected) ? selected : startId;
            }
            function openTourDayEditor(day, focusSearch = false) {
                activeEditDay = day;
                focusStopSearchOnModalOpen = focusSearch;
                if (!daySettings.querySelector(`.tour-day-end[data-day="${day}"]`)) return;
                document.getElementById('tour-day-editor-title').textContent = `Edit Day ${day}`;
                const doneBtn = document.getElementById('tour-day-editor-done');
                if (doneBtn) doneBtn.textContent = `Save Day ${day}`;
                if (stopTextSearch) stopTextSearch.value = '';
                applyDestinationCategoryFilter();
                trackTourEvent('tour_day_editor_open', { day });
                bootstrap.Modal.getOrCreateInstance(dayEditor).show();
            }
            dayEditor.addEventListener('shown.bs.modal', () => {
                applyDestinationCategoryFilter();
                if (!focusStopSearchOnModalOpen) return;
                focusStopSearchOnModalOpen = false;
                stopTextSearch?.focus();
            });
            dayEditor.addEventListener('hidden.bs.modal', () => {
                activeEditDay = null;
                if (stopTextSearch) stopTextSearch.value = '';
                applyDestinationCategoryFilter();
            });
            async function loadCatalogue() {
                const sameService = Boolean(catalogue);
                const previousStart = sameService ? startSelect.value : '';
                const previousDestinations = new Set(sameService ? [...document.querySelectorAll('.tour-destination:checked')].map(box => box.value) : []);
                const previousActivities = new Set(sameService ? [...document.querySelectorAll('.tour-activity:checked')].map(box => box.value) : []);
                const previousDays = new Map(sameService ? [...document.querySelectorAll('.tour-place-day')].map(select => [select.id.replace('tour-place-day-', ''), select.value]) : []);
                destroyTourSearch(startSelect);
                daySettings.querySelectorAll('.tour-day-end').forEach(destroyTourSearch);
                clearError(); results.hidden = true; destinationList.innerHTML = ''; daySettings.innerHTML = ''; startSelect.innerHTML = '<option value="">Choose a listed place</option>'; stopSearchSelect.innerHTML = '';
                const data = await request(`${api}/catalogue`);
                catalogue = data;
                const destinations = data.destinations || [];
                startSelect.innerHTML += destinations.map(item => `<option value="${escapeHtml(item.id)}">${escapeHtml(item.name)}</option>`).join('');
                const validPreviousStart = destinations.some(item => String(item.id) === String(previousStart));
                const configuredDefaultStart = @json((string) ($defaultTourStartDestinationId ?? ''));
                const defaultStart = configuredDefaultStart
                    ? destinations.find(item => String(item.id) === configuredDefaultStart)
                    : null;
                startSelect.value = validPreviousStart ? previousStart : (defaultStart?.id || '');
                lastTourStart = startSelect.value;
                if (destinations.length === 0) {
                    showError('Tour pickup locations are not configured yet. Ask an administrator to add an active, Google-mapped location and publish a Tour destination in the Angular portal under Tours catalogue.');
                }
                destinationList.innerHTML = destinations.map((item, index) => {
                    const searchBlob = [item.name, item.category, item.description, item.location?.city, ...(item.activities || []).map(a => a.name)].filter(Boolean).join(' ').toLowerCase();
                    return `<div class="col-xl-4 col-md-6 tour-highlight-item" data-category="${escapeHtml(item.category || 'Other')}" data-search-text="${escapeHtml(searchBlob)}"><div class="tour-option d-flex flex-column">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1"><div class="d-flex flex-wrap align-items-center gap-2"><span class="tour-highlight-category">${escapeHtml(item.category || 'Explore')}</span></div><span class="tour-card-day-status"></span></div>
                        <label class="form-check-label d-flex gap-2 align-items-start" style="cursor: pointer;"><input class="form-check-input mt-1 tour-destination" type="checkbox" value="${escapeHtml(item.id)}" id="tour-destination-${index}" ${previousDestinations.has(item.id) ? 'checked' : ''}><span><strong>Visit ${escapeHtml(item.name)}</strong><br><span class="small tour-muted tour-place-desc">${escapeHtml(item.description || item.location?.city || item.location?.address || '')}</span></span></label>
                        <select class="tour-place-day no-nice" id="tour-place-day-${index}" required disabled hidden><option value="">Choose a day</option>${Array.from({ length: Number(document.getElementById('tour-days').value) || 1 }, (_, day) => `<option value="${day + 1}" ${Number(previousDays.get(String(index))) === day + 1 ? 'selected' : ''}>Day ${day + 1}</option>`).join('')}</select>
                        ${(item.activities || []).length ? `<div class="border-top mt-1 pt-1 tour-destination-activities"><p class="small fw-bold text-uppercase tour-muted mb-0" style="letter-spacing: 0.04em; font-size: 0.68rem;">Activities at this place</p>${item.activities.map(activity => renderTourActivity(activity, index, item.id, previousActivities.has(activity.id), previousDays.get(String(index)))).join('')}</div>` : ''}
                    </div></div>`;
                }).join('');
                renderDestinationCategoryFilters(destinations);
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                renderDaySettings();
                renderQuickTemplates();
            }
            function applyAiSuggestion(suggestion) {
                const customStartLocation = customTourLocations.get(String(startSelect.value || '')) || null;
                const customOvernightLocations = [...daySettings.querySelectorAll('.tour-day-end')].map(select => customTourLocations.get(String(select.value || '')) || null);
                document.getElementById('tour-days').value = String(suggestion.duration_days);
                document.getElementById('tour-date').value = suggestion.start_date || '';
                document.getElementById('tour-time').value = suggestion.start_time;
                document.getElementById('tour-adults').value = String(suggestion.adults);
                document.getElementById('tour-children').value = String(suggestion.children);
                document.getElementById('tour-luggage').value = String(suggestion.luggage);
                document.getElementById('tour-days').dispatchEvent(new Event('change', { bubbles: true }));
                if (customStartLocation) {
                    setCustomEndpoint(startSelect, customStartLocation);
                } else if (suggestion.start_destination_id) {
                    lastTourStart = suggestion.start_destination_id;
                    window.jQuery(startSelect).val(suggestion.start_destination_id).trigger('change');
                }
                renderDaySettings(new Map(suggestion.overnight_destination_ids.map((id, index) => [index + 1, id])));
                customOvernightLocations.forEach((location, index) => {
                    const day = index + 1;
                    if (!location || (roundTripRequired && day === suggestion.duration_days)) return;
                    const select = document.getElementById(`tour-day-end-${day}`);
                    if (select) setCustomEndpoint(select, location);
                });
                document.querySelectorAll('.tour-destination,.tour-activity').forEach(input => { input.checked = false; });
                for (const day of suggestion.days) {
                    for (const stop of day.stops) {
                        const activity = stop.kind === 'activity'
                            ? [...document.querySelectorAll('.tour-activity')].find(input => input.value === stop.catalogue_id)
                            : null;
                        const destinationId = stop.kind === 'destination' ? stop.catalogue_id : null;
                        const destination = destinationId
                            ? [...document.querySelectorAll('.tour-destination')].find(input => input.value === destinationId)
                            : null;
                        if (destination) {
                            destination.checked = true;
                            const index = destination.id.replace('tour-destination-', '');
                            const daySelect = document.getElementById(`tour-place-day-${index}`);
                            if (daySelect) daySelect.value = String(day.day_number);
                        }
                        if (activity) {
                            activity.checked = true;
                            const activityDay = document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(activity.value)}"]`);
                            const placeDay = activityDay && document.getElementById(`tour-place-day-${activityDay.dataset.destinationIndex}`);
                            if (placeDay) placeDay.value = String(day.day_number);
                        }
                    }
                }
                selectedTemplateDays = [];
                syncStopDaySelectors();
                syncStopSearchSelection();
                renderClassCards();
                invalidateDisplayedQuote();
                currentLiveRouteOptions = null;
                currentRouteOptions = null;
                applyDestinationCategoryFilter();
                renderSelectedTourMap();
                renderTourItinerarySummary();
                renderTourSummaryDetails();
                saveLocalDraft();
                scheduleLiveRoutePreview(true);
                scheduleAutomaticPriceRefresh();
            }
            function itineraryDays() {
                const start = endpointLocation(startSelect);
                if (!start) throw new Error('Choose a start and finish location.');
                const count = Number(document.getElementById('tour-days').value);
                if (!Number.isInteger(count) || count < 1 || count > 60) throw new Error('Choose between 1 and 60 trip days.');
                const selected = [...document.querySelectorAll('.tour-destination:checked')];
                const selectedActivities = [...document.querySelectorAll('.tour-activity:checked')];
                if (selected.some(input => !Number(document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`).value))
                    || selectedActivities.some(input => !Number(document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(input.value)}"]`)?.value))) {
                    throw new Error('Choose a day for every selected place and activity.');
                }
                return Array.from({ length: count }, (_, index) => {
                    const day = index + 1;
                    const templateDay = selectedTemplateDays.find(item => Number(item.day_number) === day);
                    const startSelectForDay = day === 1 ? startSelect : document.querySelector(`.tour-day-end[data-day="${day - 1}"]`);
                    const endSelectForDay = document.querySelector(`.tour-day-end[data-day="${day}"]`);
                    const startEndpoint = endpointLocation(startSelectForDay);
                    const endEndpoint = endpointLocation(endSelectForDay);
                    if (!startEndpoint || !endEndpoint) throw new Error('Choose an overnight location for each day.');
                    const stops = [];
                    const templateStop = (kind, id) => templateDay?.stops?.find(item => item.kind === kind && item.catalogue_id === id) || {};
                    buildSelectedTourDayPlans()[index].stops.forEach(stop => {
                        const preset = templateStop(stop.kind, stop.id);
                        stops.push({ kind: stop.kind, catalogue_id: stop.id, is_locked: !!preset.is_locked, arrival_time: tourArrivalTime(preset.arrival_time) });
                    });
                    return { day_number: day, timezone: templateDay?.timezone || startEndpoint.destination?.timezone || defaultTimezone, start_time: templateDay?.start_time || document.getElementById('tour-time').value, ...endpointRequestFields(startEndpoint, 'start'), ...endpointRequestFields(endEndpoint, 'end'), overnight_destination_id: day < count ? endEndpoint.id : null, is_locked: !!templateDay?.is_locked, stops };
                });
            }
            function renderRoute(data) {
                const unavailable = data.status === 'unavailable';
                const routeMessage = unavailable
                    ? 'We could not confirm the drive between all stops, so online checkout is unavailable. Request a quote instead.'
                    : data.changed
                        ? 'Compare the trip plans. If a price is shown, continue to checkout or request a quote.'
                        : data.status === 'review_required'
                            ? 'Some stops may make the day too long. Check the notes below. If a price is shown, you can still continue to checkout.'
                            : 'Your trip plan and price are ready. Continue to checkout or request a quote.';
                const issueMessage = issue => ({
                    late_arrival: 'A planned arrival does not match its set time. Review the stop time or visit order.',
                    arrival_before_open: 'A stop is scheduled before it opens. Change its time or visit order.',
                    outside_opening_hours: 'A visit may finish after closing time. Adjust its time or visit order.',
                    day_duration_exceeded: 'Travel and visits may be too long for one day. Move a stop to another day.',
                    route_unavailable: 'We could not confirm the drive between these stops.',
                }[issue.code] || 'Review the stops and timing for this day.');
                const formatRouteStops = schedule => schedule.filter((stop, index, stops) => {
                    const normalized = String(stop.stop_name || '').trim().toLocaleLowerCase();
                    return normalized && (index === 0 || normalized !== String(stops[index - 1].stop_name || '').trim().toLocaleLowerCase());
                }).map(stop => {
                    const endpoint = stop.stop_id?.startsWith('start-') ? 'Start: '
                        : stop.stop_id?.startsWith('end-') ? 'Finish: ' : '';
                    return `${endpoint}${escapeHtml(stop.stop_name)}`;
                }).join(' → ');
                const renderAggregate = (route, label) => {
                    const canCheckout = !unavailable;
                    const routeKey = label === 'Suggested route' ? 'suggested' : 'original';
                    const checkoutLabel = routeKey === 'suggested' ? 'Use route & continue to checkout' : 'Continue to checkout';
                    const action = '<div class="d-grid gap-2 mt-auto">' + (canCheckout ? '<button type="button" class="btn tour-btn-primary tour-use-route" data-route="' + routeKey + '">' + checkoutLabel + '</button>' : '') + '<button type="button" class="btn tour-btn-outline tour-result-quotation" data-route="' + routeKey + '">Request a quote</button></div>';
                    const price = route.quote?.status === 'priced'
                        ? `<p class="tour-route-review-price"><small class="d-block tour-muted">Transport price</small>${escapeHtml(route.quote.currency)} ${formatTourMoney(route.quote.total_amount, route.quote.currency)}</p>`
                        : `<p class="tour-route-review-request"><strong>Direct price at checkout.</strong> We’ll calculate it from the selected route and vehicle class.</p>`;
                    return `<div class="col-md-6"><section class="tour-route-review-card d-flex flex-column"><h3>${escapeHtml(label)}</h3><p class="tour-route-review-distance"><strong>${route.distance_km == null ? 'Distance unavailable' : `${escapeHtml(route.distance_km)} km total`}</strong>${route.duration_seconds != null ? ` · ${Math.round(route.duration_seconds / 3600 * 10) / 10} hr driving` : ''}</p>${price}<div class="mb-3">${(route.days || []).map(day => `<div class="tour-route-stop"><span class="fw-bold">Day ${day.day_number}:</span> ${formatRouteStops(day.schedule || [])}</div>`).join('')}</div>${action}</section></div>`;
                };
                const issues = (data.issues || []).map(issue => `<li><strong>Day ${escapeHtml(issue.day_number)}:</strong> ${escapeHtml(issueMessage(issue))}</li>`).join('');
                return `<div class="tour-route-feedback mb-3" role="status">${routeMessage}</div><div class="row g-3">${renderAggregate(data.original, data.changed ? 'Your selected order' : 'Your route')}${data.changed ? renderAggregate(data.suggested, 'Suggested route') : ''}</div>${issues ? `<ul class="tour-route-review-issues">${issues}</ul>` : ''}`;
            }
            form.addEventListener('submit', event => {
                event.preventDefault();
                clearError();
                scheduleLiveRoutePreview();
                document.getElementById('tour-summary-price-status').textContent = 'Updating your route and price…';
            });
            results.addEventListener('click', event => {
                const bookingButton = event.target.closest('.tour-use-route');
                const quotationButton = event.target.closest('.tour-result-quotation');
                const button = bookingButton || quotationButton;
                if (!button) return;
                const routeChoice = button.dataset.route === 'suggested' ? 'suggested' : 'original';
                preferredRouteChoice = routeChoice;
                startTourCheckout(bookingButton ? 'booking' : 'quotation', button, routeChoice);
            });
            packageSelect.addEventListener('change', () => {
                limitPackageClasses();
                applyPackageTemplate();
                renderSelectedTourMap();
                renderTourItinerarySummary();
                renderTourSummaryDetails();
                currentLiveRouteOptions = null;
                currentRouteOptions = null;
                invalidateDisplayedQuote();
                scheduleLiveRoutePreview();
                scheduleAutomaticPriceRefresh();
            });
            function isPricingField(input) {
                return input.matches('#tour-date,#tour-days,#tour-time,#tour-adults,#tour-children,#tour-luggage,#tour-package,#tour-class,#tour-start,.tour-class-choice,.tour-day-end,.tour-place-day,.tour-destination,.tour-activity,.tour-activity-day')
                    || (input.matches('[data-custom-name]') && !!input.closest('#tour-custom-fields'));
            }
            function handleTripFormChange(event) {
                const input = event.target;
                if (input.matches('.tour-endpoint-input')) return;
                if (event.type === 'change') saveLocalDraft();
                if (input.matches('.tour-class-choice') && event.type === 'input') return;
                if (results.contains(input) || input.closest('#tour-ai-helper') || input.type === 'search') return;
                if (event.type === 'input' && !isPricingField(input)) return;
                if (input.matches('.tour-class-choice')) {
                    if (!input.checked) return;
                    classSelect.value = input.value;
                    currentTourQuote = null;
                    results.hidden = true;
                    document.getElementById('tour-summary-terms').hidden = true;
                    document.getElementById('tour-summary-checkout').hidden = true;
                    document.getElementById('tour-summary-goto-contact').hidden = false;
                    const selectedPrice = classRoutePrices.get(String(input.value));
                    const routeOptionsForPrice = currentLiveRouteOptions || currentRouteOptions;
                    if (routeOptionsForPrice) {
                        showRoutePriceSummary(routeOptionsForPrice, preferredRouteChoice);
                    } else if (selectedPrice?.status === 'priced') {
                        renderTourSummaryDetails();
                        const formatted = `${selectedPrice.currency} ${formatTourMoney(selectedPrice.total_amount, selectedPrice.currency)}`;
                        document.getElementById('tour-total-amount').textContent = formatTourMoney(selectedPrice.total_amount, selectedPrice.currency);
                        document.getElementById('tour-summary-currency').textContent = selectedPrice.currency;
                        document.getElementById('tour-summary-total-label').textContent = 'Transport price';
                        document.getElementById('tour-total-amount').classList.remove('is-pending');
                        document.getElementById('tour-summary-price-class').textContent = `${classSelect.selectedOptions[0]?.textContent?.trim() || 'Selected vehicle'} (${formatTourDuration(document.getElementById('tour-days').value)})`;
                        document.getElementById('tour-summary-price-status').textContent = 'Price is refreshed when you change your route.';
                        renderAdvanceNote(Number(selectedPrice.total_amount), selectedPrice.currency);
                        updateMobileSummaryBar(formatted);
                    } else {
                        renderTourSummaryDetails();
                    }
                    updateTourBookingActions();
                    scheduleLiveRoutePreview();
                    scheduleAutomaticPriceRefresh();
                    trackTourEvent('tour_vehicle_selected', { vehicle_class_id: input.value });
                    return;
                }
                if (event.type === 'change' && input.matches('.tour-day-end')) refreshVisitDayOptions();
                if (input.matches('.tour-place-day')) syncActivityDaysFromDestinations();
                if (input.closest('#tour-step-2')) {
                    applyDestinationCategoryFilter();
                    renderSelectedTourMap();
                    renderTourItinerarySummary();
                }
                renderTourSummaryDetails();
                if (isPricingField(input)) {
                    invalidateDisplayedQuote();
                    scheduleAutomaticPriceRefresh();
                    if (!input.matches('.tour-class-choice')) {
                        currentLiveRouteOptions = null;
                        currentRouteOptions = null;
                        scheduleLiveRoutePreview();
                    }
                }
                updateTourBookingActions();
            }
            form.addEventListener('input', handleTripFormChange);
            form.addEventListener('change', handleTripFormChange);
            document.getElementById('tour-map-route-options').addEventListener('click', event => {
                const button = event.target.closest('[data-map-route]');
                if (button) drawComparedTourMap(button.dataset.mapRoute);
            });
            ['tour-adults', 'tour-children', 'tour-luggage'].forEach(id => document.getElementById(id).addEventListener('input', () => { renderClassCards(); renderTourSummaryDetails(); results.hidden = true; }));
            document.getElementById('tour-days').addEventListener('change', () => {
                const count = Math.max(1, Math.min(60, Number(document.getElementById('tour-days').value) || 1));
                document.querySelectorAll('.tour-place-day').forEach(select => {
                    const selected = Number(select.value);
                    select.innerHTML = `<option value="">Choose a day</option>${Array.from({ length: count }, (_, day) => `<option value="${day + 1}" ${selected === day + 1 ? 'selected' : ''}>Day ${day + 1}</option>`).join('')}`;
                });
                syncStopDaySelectors();
                renderDaySettings(); invalidateDisplayedQuote(); renderSelectedTourMap(); scheduleAutomaticPriceRefresh();
            });
            window.jQuery(startSelect).off('.tourStart').on('change.tourStart', () => {
                const previousStart = lastTourStart;
                lastTourStart = startSelect.value;
                if (previousStart) daySettings.querySelectorAll('.tour-day-end').forEach(select => {
                    if (select.value === previousStart) select.value = lastTourStart;
                });
                renderDaySettings();
                applyDestinationCategoryFilter();
                renderSelectedTourMap();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                scheduleAutomaticPriceRefresh();
            });
            const promptField = document.getElementById('tour-prompt');
            const homeTourInterests = homeTourParams.getAll('tour_interests[]')
                .filter(interest => ['Culture & heritage', 'Hill country', 'Beaches', 'Wildlife'].includes(interest));
            if (homeTourInterests.length && !window.location.hash.startsWith('#plan=')) {
                promptField.value = `Please plan around these interests: ${homeTourInterests.join(', ')}.`;
            }
            const resizePromptField = () => {
                promptField.style.height = 'auto';
                promptField.style.height = `${promptField.scrollHeight}px`;
            };
            promptField.addEventListener('input', resizePromptField);
            resizePromptField();
            document.getElementById('tour-ai-suggest').addEventListener('click', async event => {
                const button = event.currentTarget;
                const status = document.getElementById('tour-ai-status');
                const prompt = document.getElementById('tour-prompt').value.trim();
                const requestData = {
                    duration_days: Number(document.getElementById('tour-days').value),
                    start_date: document.getElementById('tour-date').value || null,
                    prompt,
                    start_time: document.getElementById('tour-time').value,
                    adults: Number(document.getElementById('tour-adults').value) || 0,
                    children: Number(document.getElementById('tour-children').value) || 0,
                    luggage: Number(document.getElementById('tour-luggage').value) || 0,
                    start_destination_id: endpointLocation(startSelect)?.id || null,
                    round_trip: roundTripRequired,
                    overnight_destination_ids: [...daySettings.querySelectorAll('.tour-day-end')].map(select => endpointLocation(select)?.id || null),
                    preferences: [...document.querySelectorAll('#tour-custom-fields [data-custom-name]')].reduce((values, input) => {
                        if (input.type === 'radio' && !input.checked) return values;
                        const value = input.type === 'checkbox' ? (input.checked ? 'Yes' : 'No') : input.value.trim();
                        if (value) values[input.dataset.customName] = value;
                        return values;
                    }, {}),
                };
                if (document.getElementById('tour-ai-turnstile')) {
                    requestData['cf-turnstile-response'] = document.querySelector('#tour-ai-turnstile [name="cf-turnstile-response"]')?.value || '';
                }
                requestData.preferences.current_plan = JSON.stringify([
                    ...[...destinationList.querySelectorAll('.tour-destination:checked')].map(input => ({ kind: 'destination', catalogue_id: input.value, day: document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`)?.value || null })),
                    ...[...destinationList.querySelectorAll('.tour-activity:checked')].map(input => ({ kind: 'activity', catalogue_id: input.value, day: document.querySelector(`.tour-activity-day[data-activity="${CSS.escape(input.value)}"]`)?.value || null })),
                ]);
                if (classSelect.value) requestData.preferences.vehicle = classSelect.selectedOptions[0]?.textContent?.trim() || '';
                if (packageSelect.value) requestData.preferences.ready_made_tour = packageSelect.selectedOptions[0]?.textContent?.trim() || '';
                if (requestData.duration_days > 14) {
                    status.textContent = 'Trip ideas are available for trips up to 14 days. You can still plan longer trips manually.';
                    return;
                }
                const requestKey = JSON.stringify([...form.querySelectorAll('input,select,textarea')].map(input => [input.id || input.name, input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value]));
                button.disabled = true;
                document.getElementById('tour-ai-overlay').hidden = false;
                form.setAttribute('aria-busy', 'true');
                status.textContent = 'Building your plan around the trip details…';
                try {
                    const response = await request('/api/public/tours/suggestions', { method: 'POST', body: JSON.stringify(requestData) });
                    if (JSON.stringify([...form.querySelectorAll('input,select,textarea')].map(input => [input.id || input.name, input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value])) !== requestKey) {
                        status.textContent = 'Trip details changed while the plan was building. Submit the updated details to continue.';
                        return;
                    }
                    applyAiSuggestion(response);
                    status.textContent = response.notice || 'Your trip settings and places have been updated. Review the route and locations before continuing.';
                } catch (exception) {
                    status.textContent = exception.message || 'Suggestions are unavailable. You can continue planning manually.';
                } finally {
                    if (window.turnstile && document.querySelector('#tour-ai-turnstile .cf-turnstile')) {
                        window.turnstile.reset();
                    }
                    button.disabled = false;
                    document.getElementById('tour-ai-overlay').hidden = true;
                    form.removeAttribute('aria-busy');
                }
            });
            document.getElementById('tour-summary-terms').addEventListener('change', () => {
                const terms = [...document.querySelectorAll('#tour-summary-terms .tour-term')];
                document.getElementById('tour-summary-checkout').disabled = terms.some(term => !term.checked);
            });
            document.getElementById('tour-summary-checkout').addEventListener('click', async event => {
                const button = event.currentTarget;
                if (!currentTourQuote || !savedItinerary) return;
                const terms = [...document.querySelectorAll('#tour-summary-terms .tour-term')];
                if (terms.some(term => !term.checked)) { showError('Please accept each booking term before continuing.'); return; }
                button.disabled = true;
                try {
                    await request(`/tours/drafts/${savedItinerary.id}/quotes/${currentTourQuote.id}/accept`, { method: 'POST', body: JSON.stringify({ expected_revision: savedItinerary.revision, accept_terms: true }) });
                    const checkout = await request(`/tours/drafts/${savedItinerary.id}/booking`, { method: 'POST', body: JSON.stringify({ quote_id: currentTourQuote.id, expected_revision: savedItinerary.revision }) });
                    window.location.assign(checkout.checkout_url);
                } catch (exception) {
                    showError(exception.message || 'We could not submit the Tour booking. Please request an updated price and try again.');
                    button.disabled = false;
                }
            });
            async function sendTourQuotationRequest(button, routeKey = preferredRouteChoice) {
                if (!savedItinerary) return;
                button.disabled = true;
                try {
                    if (routeKey === 'suggested' && currentRouteOptions?.changed && currentRouteOptions.status !== 'unavailable') {
                        const routeDays = (currentRouteOptions.days || []).map(day => ({ day_number: day.day_number, stop_ids: day.suggested_stop_ids || [] }));
                        savedItinerary = await request(`/tours/drafts/${savedItinerary.id}/route`, { method: 'POST', body: JSON.stringify({ expected_revision: savedItinerary.revision, days: routeDays }) });
                        currentRouteOptions = { ...currentRouteOptions, changed: false };
                    }
                    const quotation = await request(`/tours/drafts/${savedItinerary.id}/request-quotation`, { method: 'POST', body: JSON.stringify({}) });
                    window.location.assign(quotation.confirmation_url);
                } catch (exception) {
                    showError(exception.message || 'We could not send your quote request. Please try again.');
                    button.disabled = false;
                }
            }
            document.getElementById('tour-summary-request-quote').addEventListener('click', event => startTourCheckout('quotation', event.currentTarget));
            document.getElementById('tour-mobile-review').addEventListener('click', () => {
                if (!document.getElementById('tour-summary-checkout').hidden) {
                    document.getElementById('tour-summary-checkout').scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else if (!results.hidden) {
                    results.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    document.getElementById('tour-summary-route-title').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
            document.getElementById('tour-summary-goto-contact')?.addEventListener('click', () => {
                startTourCheckout('booking');
            });
            document.querySelectorAll('.tour-stepper-btn').forEach(button => button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.stepTarget);
                if (!input) return;
                const min = Number(input.min || 0);
                const max = Number(input.max || 100);
                const current = Number(input.value || 0);
                const next = Math.max(min, Math.min(max, current + Number(button.dataset.stepDelta || 0)));
                if (next !== current) {
                    input.value = next;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }));
            document.getElementById('tour-map-toggle')?.addEventListener('click', event => {
                const container = document.getElementById('tour-map-container');
                const btn = event.currentTarget;
                if (!container) return;
                const isHidden = container.hidden;
                container.hidden = !isHidden;
                btn.textContent = isHidden ? 'Hide Map' : 'Show Map';
                btn.setAttribute('aria-expanded', String(isHidden));
                if (isHidden && window.google?.maps && tourMap) {
                    google.maps.event.trigger(tourMap, 'resize');
                }
            });
            document.getElementById('tour-mobile-drawer')?.addEventListener('show.bs.offcanvas', () => {
                const body = document.getElementById('tour-mobile-drawer-body');
                const sidebar = document.querySelector('.tour-sidebar-card');
                if (!body || !sidebar) return;
                body.innerHTML = sidebar.innerHTML;
                body.querySelectorAll('[id]').forEach(el => el.removeAttribute('id'));
            });

            const today = new Date();
            const todayValue = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
            document.getElementById('tour-date').min = todayValue;
            document.getElementById('tour-date').value = todayValue;
            const DRAFT_STORAGE_KEY = 'thetaxi_tour_draft_v1';
            function serializeTourPlan() {
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const ends = Array.from({ length: days }, (_, i) => document.querySelector(`.tour-day-end[data-day="${i + 1}"]`)?.value || '');
                const destinations = [...destinationList.querySelectorAll('.tour-destination:checked')].map(input => ({
                    id: input.value,
                    day: Number(document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`)?.value || 1),
                }));
                const activities = [...destinationList.querySelectorAll('.tour-activity:checked')].map(input => input.value);
                return {
                    date: document.getElementById('tour-date').value,
                    days,
                    time: document.getElementById('tour-time').value,
                    adults: Number(document.getElementById('tour-adults').value || 2),
                    children: Number(document.getElementById('tour-children').value || 0),
                    luggage: Number(document.getElementById('tour-luggage').value || 0),
                    vehicleClass: classSelect.value,
                    roundTrip: roundTripRequired,
                    start: endpointLocation(startSelect)?.id || '',
                    startLocation: customTourLocations.get(String(startSelect.value || '')) || null,
                    ends: ends.map((id, index) => customTourLocations.has(String(id)) ? '' : id),
                    endLocations: ends.map(id => customTourLocations.get(String(id)) || null),
                    destinations,
                    activities,
                    savedAt: Date.now(),
                };
            }
            function applySerializedPlan(plan) {
                if (!plan || typeof plan !== 'object') return;
                if (plan.date && plan.date >= document.getElementById('tour-date').min) document.getElementById('tour-date').value = plan.date;
                if (plan.days) document.getElementById('tour-days').value = Math.max(1, Math.min(60, Number(plan.days)));
                if (plan.time) document.getElementById('tour-time').value = plan.time;
                if (plan.adults != null) document.getElementById('tour-adults').value = plan.adults;
                if (plan.children != null) document.getElementById('tour-children').value = plan.children;
                if (plan.luggage != null) document.getElementById('tour-luggage').value = plan.luggage;
                if (plan.startLocation) setCustomEndpoint(startSelect, plan.startLocation);
                else if (plan.start) window.jQuery(startSelect).val(plan.start).trigger('change');
                renderDaySettings();
                (plan.ends || []).forEach((endId, idx) => {
                    const sel = document.getElementById(`tour-day-end-${idx + 1}`);
                    if (sel && plan.endLocations?.[idx]) setCustomEndpoint(sel, plan.endLocations[idx]);
                    else if (sel && endId) sel.value = endId;
                });
                syncRoundTripEnd();
                destinationList.querySelectorAll('.tour-destination, .tour-activity').forEach(i => { i.checked = false; });
                (plan.destinations || []).forEach(entry => {
                    const input = [...destinationList.querySelectorAll('.tour-destination')].find(i => i.value === String(entry.id));
                    if (input) {
                        input.checked = true;
                        const daySel = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                        if (daySel && entry.day) daySel.value = String(entry.day);
                    }
                });
                (plan.activities || []).forEach(actId => {
                    const input = [...destinationList.querySelectorAll('.tour-activity')].find(i => i.value === String(actId));
                    if (input) input.checked = true;
                });
                if (plan.vehicleClass) classSelect.value = plan.vehicleClass;
                renderClassCards();
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                renderSelectedTourMap();
                renderTourSummaryDetails();
            }
            function saveLocalDraft() {
                try {
                    const plan = serializeTourPlan();
                    if (plan.destinations.length || plan.activities.length) {
                        localStorage.setItem(DRAFT_STORAGE_KEY, JSON.stringify(plan));
                    }
                } catch (_) {}
            }
            function initDraftAndShareRestore() {
                const hash = window.location.hash || '';
                if (hash.startsWith('#plan=')) {
                    try {
                        const decoded = JSON.parse(decodeURIComponent(escape(atob(hash.slice(6)))));
                        applySerializedPlan(decoded);
                        return;
                    } catch (_) {}
                }
                try {
                    const raw = localStorage.getItem(DRAFT_STORAGE_KEY);
                    if (!raw) return;
                    const draft = JSON.parse(raw);
                    if (!draft?.destinations?.length && !draft?.activities?.length) return;
                    const banner = document.getElementById('tour-restore-banner');
                    const meta = document.getElementById('tour-restore-meta');
                    if (meta) meta.textContent = `(${formatTourDuration(draft.days || 3)} • ${draft.destinations?.length || 0} places)`;
                    if (banner) banner.hidden = false;
                    document.getElementById('tour-restore-apply')?.addEventListener('click', () => {
                        applySerializedPlan(draft);
                        banner.hidden = true;
                    });
                    document.getElementById('tour-restore-dismiss')?.addEventListener('click', () => {
                        localStorage.removeItem(DRAFT_STORAGE_KEY);
                        banner.hidden = true;
                    });
                } catch (_) {}
            }
            function renderQuickTemplates() {
                const container = document.getElementById('tour-quick-templates');
                const quickStart = document.getElementById('tour-quick-start');
                const packageField = document.getElementById('tour-package-field');
                if (!container || !catalogue) return;
                const packages = (currentService()?.packages || []).filter(p => p.tour_itinerary_template?.days?.length);
                if (packages.length) {
                    container.innerHTML = `<div class="tour-quick-start-list d-flex flex-wrap align-items-center">${packages.map(p => `<button type="button" class="btn btn-sm btn-outline-secondary" data-quick-package="${escapeHtml(p.id)}">${escapeHtml(p.name)} · ${p.tour_itinerary_template.days.length} days</button>`).join('')}</div>`;
                    container.hidden = false;
                    if (quickStart) quickStart.hidden = false;
                    if (packageField) packageField.hidden = true;
                    return;
                }
                if (packageField) packageField.hidden = false;
                const byName = name => (catalogue.destinations || []).find(d => d.name.toLowerCase().includes(name.toLowerCase()));
                const presets = [
                    { label: 'Cultural & Tea (4D)', days: 4, names: ['Sigiriya', 'Kandy', 'Nuwara Eliya', 'Ella'] },
                    { label: 'East Coast Beaches (3D)', days: 3, names: ['Kalkudah', 'Batticaloa', 'Arugam Bay'] },
                    { label: 'South Coast & Safari (3D)', days: 3, names: ['Galle', 'Mirissa', 'Yala'] },
                ].map(p => ({ ...p, items: p.names.map(byName).filter(Boolean) })).filter(p => p.items.length >= 2);
                if (!presets.length) { container.hidden = true; if (quickStart) quickStart.hidden = true; return; }
                container.innerHTML = `<div class="tour-quick-start-list d-flex flex-wrap align-items-center">${presets.map((p, i) => `<button type="button" class="btn btn-sm btn-outline-secondary" data-quick-preset="${i}">${escapeHtml(p.label)}</button>`).join('')}</div>`;
                container.hidden = false;
                if (quickStart) quickStart.hidden = false;
                container._presets = presets;
            }
            document.getElementById('tour-quick-templates')?.addEventListener('click', event => {
                const pkgBtn = event.target.closest('[data-quick-package]');
                if (pkgBtn) {
                    packageSelect.value = pkgBtn.dataset.quickPackage;
                    packageSelect.dispatchEvent(new Event('change'));
                    return;
                }
                const presetBtn = event.target.closest('[data-quick-preset]');
                if (!presetBtn) return;
                const preset = document.getElementById('tour-quick-templates')._presets?.[Number(presetBtn.dataset.quickPreset)];
                if (!preset) return;
                document.getElementById('tour-days').value = preset.days;
                renderDaySettings();
                destinationList.querySelectorAll('.tour-destination, .tour-activity').forEach(i => { i.checked = false; });
                preset.items.forEach((dest, idx) => {
                    const day = Math.min(preset.days, idx + 1);
                    const endSel = document.getElementById(`tour-day-end-${day}`);
                    if (endSel) endSel.value = dest.id;
                    const input = [...destinationList.querySelectorAll('.tour-destination')].find(i => i.value === String(dest.id));
                    if (input) {
                        input.checked = true;
                        const daySel = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                        if (daySel) daySel.value = String(day);
                    }
                });
                syncRoundTripEnd();
                syncStopSearchSelection();
                syncStopDaySelectors();
                renderSelectedTourMap();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                saveLocalDraft();
            });
            document.getElementById('tour-start-fresh')?.addEventListener('click', () => {
                packageSelect.value = '';
                selectedTemplateDays = [];
                currentLiveRouteOptions = null;
                currentRouteOptions = null;
                preferredRouteChoice = 'original';
                limitPackageClasses();
                destinationList.querySelectorAll('.tour-destination, .tour-activity').forEach(input => { input.checked = false; });
                destinationList.querySelectorAll('.tour-place-day, .tour-activity-day').forEach(select => { select.value = ''; });
                daySettings.querySelectorAll('.tour-day-end').forEach(select => { select.value = startSelect.value; });
                syncStopSearchSelection();
                syncStopDaySelectors();
                renderDaySettings();
                renderSelectedTourMap();
                renderTourItinerarySummary();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                saveLocalDraft();
            });
            document.getElementById('tour-add-day')?.addEventListener('click', () => {
                const daysInput = document.getElementById('tour-days');
                const currentDays = Math.max(1, Number(daysInput.value) || 1);
                const maxDays = Number(daysInput.max) || 60;
                if (currentDays >= maxDays) return;
                daysInput.value = String(currentDays + 1);
                daysInput.dispatchEvent(new Event('change', { bubbles: true }));
            });
            function orderDestinationsNearest(startPt, items) {
                const remaining = [...items];
                const ordered = [];
                let currentPt = startPt;
                while (remaining.length) {
                    let bestIdx = 0;
                    let bestDist = Infinity;
                    remaining.forEach((entry, idx) => {
                        if (!currentPt || !entry.pt) return;
                        const d = haversineKm(currentPt, entry.pt);
                        if (d < bestDist) { bestDist = d; bestIdx = idx; }
                    });
                    const [picked] = remaining.splice(bestIdx, 1);
                    ordered.push(picked);
                    if (picked.pt) currentPt = picked.pt;
                }
                return ordered;
            }
            function reorderDomStopsForDay(day, startPt) {
                const checked = [...destinationList.querySelectorAll('.tour-destination:checked')]
                    .filter(input => Number(document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`)?.value) === day);
                if (checked.length < 2) return;
                const destinations = new Map((catalogue?.destinations || []).map(item => [String(item.id), item]));
                const ordered = orderDestinationsNearest(startPt, checked.map(input => ({
                    input,
                    card: input.closest('.tour-highlight-item'),
                    pt: tourLocationPoint(destinations.get(String(input.value))?.location),
                })));
                ordered.forEach(entry => { if (entry.card) destinationList.appendChild(entry.card); });
            }
            let preOptimizePlanSnapshot = null;
            function savePreOptimizeSnapshot() {
                preOptimizePlanSnapshot = serializeTourPlan();
                const undoBtn = document.getElementById('tour-undo-optimize');
                if (undoBtn) undoBtn.hidden = false;
            }
            document.getElementById('tour-undo-optimize')?.addEventListener('click', () => {
                if (!preOptimizePlanSnapshot) return;
                applySerializedPlan(preOptimizePlanSnapshot);
                preOptimizePlanSnapshot = null;
                document.getElementById('tour-undo-optimize').hidden = true;
                invalidateDisplayedQuote();
                saveLocalDraft();
                trackTourEvent('tour_optimize_reverted');
            });
            document.getElementById('tour-optimize-route')?.addEventListener('click', () => {
                if (!catalogue) return;
                const selectedStops = destinationList.querySelectorAll('.tour-destination:checked').length;
                if (selectedStops < 2) {
                    showError('Add at least two destinations before optimizing the stop order.');
                    return;
                }
                clearError();
                savePreOptimizeSnapshot();
                const destinations = new Map((catalogue.destinations || []).map(item => [String(item.id), item]));
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const dayAnchors = Array.from({ length: days }, (_, idx) => {
                    const day = idx + 1;
                    const startEndpoint = endpointLocation(day === 1 ? startSelect : document.querySelector(`.tour-day-end[data-day="${day - 1}"]`));
                    const endEndpoint = endpointLocation(document.querySelector(`.tour-day-end[data-day="${day}"]`));
                    return {
                        day,
                        startPt: tourLocationPoint(startEndpoint?.location),
                        endPt: tourLocationPoint(endEndpoint?.location),
                    };
                });
                destinationList.querySelectorAll('.tour-destination:checked').forEach(input => {
                    const dest = destinations.get(String(input.value));
                    const pt = tourLocationPoint(dest?.location);
                    if (!pt) return;
                    let bestDay = 1;
                    let bestCost = Infinity;
                    dayAnchors.forEach(a => {
                        const direct = (a.startPt && a.endPt) ? haversineKm(a.startPt, a.endPt) : 0;
                        const via = (a.startPt ? haversineKm(a.startPt, pt) : 0) + (a.endPt ? haversineKm(pt, a.endPt) : 0);
                        const detour = Math.max(0, via - direct);
                        if (detour < bestCost) { bestCost = detour; bestDay = a.day; }
                    });
                    const daySel = document.getElementById(`tour-place-day-${input.id.replace('tour-destination-', '')}`);
                    if (daySel) daySel.value = String(bestDay);
                });
                dayAnchors.forEach(a => reorderDomStopsForDay(a.day, a.startPt));
                syncActivityDaysFromDestinations();
                syncStopDaySelectors();
                renderSelectedTourMap();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                saveLocalDraft();
                trackTourEvent('tour_route_optimized', { days, mode: 'stop_order' });
                scheduleLiveRoutePreview();
            });
            document.getElementById('tour-optimize-plan')?.addEventListener('click', () => {
                if (!catalogue) return;
                const destinations = new Map((catalogue.destinations || []).map(item => [String(item.id), item]));
                const days = Math.max(1, Number(document.getElementById('tour-days').value) || 1);
                const startPt = tourLocationPoint(endpointLocation(startSelect)?.location);
                const checked = [...destinationList.querySelectorAll('.tour-destination:checked')];
                const overnightIds = [...daySettings.querySelectorAll('.tour-day-end')].slice(0, -1)
                    .map(select => select.value).filter((id, index, ids) => id && id !== startSelect.value && ids.indexOf(id) === index);
                const ordered = checked.length >= 2
                    ? orderDestinationsNearest(startPt, checked.map(input => ({
                        input,
                        card: input.closest('.tour-highlight-item'),
                        id: input.value,
                        pt: tourLocationPoint(destinations.get(String(input.value))?.location),
                    })))
                    : orderDestinationsNearest(startPt, overnightIds.map(id => ({ id, pt: tourLocationPoint(destinations.get(String(id))?.location) })));
                if (ordered.length < 2) return;
                const perDay = Math.ceil(ordered.length / days);
                const currentEnds = [...daySettings.querySelectorAll('.tour-day-end')].map(select => select.value);
                const plannedEnds = [...currentEnds];
                for (let day = 1; day <= days; day++) {
                    const last = ordered.slice((day - 1) * perDay, day * perDay).at(-1);
                    if (day === days && roundTripRequired && startSelect.value) plannedEnds[day - 1] = startSelect.value;
                    else if (last) plannedEnds[day - 1] = last.id;
                }
                const orderChanged = checked.length >= 2 && ordered.some((entry, index) => entry.id !== checked[index]?.value);
                const stopDaysChanged = checked.length >= 2 && ordered.some((entry, index) => {
                    const selector = document.getElementById(`tour-place-day-${entry.input.id.replace('tour-destination-', '')}`);
                    return selector && Number(selector.value) !== Math.floor(index / perDay) + 1;
                });
                const routeChanged = orderChanged || stopDaysChanged || plannedEnds.some((id, index) => id !== currentEnds[index]);
                if (!routeChanged) {
                    document.getElementById('tour-ai-status').textContent = 'Your itinerary is already in this order.';
                    return;
                }
                clearError();
                savePreOptimizeSnapshot();
                // Reorder cards in DOM so itineraryDays(), map, and chips follow the optimal order
                ordered.forEach(entry => { if (entry.card) destinationList.appendChild(entry.card); });
                // Distribute evenly across days and update overnight locations to each day's last stop
                const isRoundTrip = roundTripRequired;
                for (let d = 1; d <= days; d++) {
                    const slice = ordered.slice((d - 1) * perDay, d * perDay);
                    slice.forEach(entry => {
                        const daySel = entry.input && document.getElementById(`tour-place-day-${entry.input.id.replace('tour-destination-', '')}`);
                        if (daySel) daySel.value = String(d);
                    });
                    const endSel = document.getElementById(`tour-day-end-${d}`);
                    if (endSel) {
                        if (d === days && isRoundTrip && startSelect.value) {
                            endSel.value = startSelect.value;
                        } else if (slice.length) {
                            endSel.value = slice[slice.length - 1].id;
                        }
                    }
                }
                syncRoundTripEnd();
                syncActivityDaysFromDestinations();
                syncStopDaySelectors();
                renderTourItinerarySummary();
                renderSelectedTourMap();
                renderTourSummaryDetails();
                invalidateDisplayedQuote();
                saveLocalDraft();
                trackTourEvent('tour_route_optimized', { days, mode: 'entire_plan' });
                scheduleLiveRoutePreview();
            });
            document.getElementById('tour-whatsapp-share')?.addEventListener('click', () => {
                trackTourEvent('tour_whatsapp_share');
            });
            document.getElementById('tour-copy-link')?.addEventListener('click', async event => {
                trackTourEvent('tour_link_copied');
                const btn = event.currentTarget;
                const encoded = btoa(unescape(encodeURIComponent(JSON.stringify(serializeTourPlan()))));
                const url = `${window.location.origin}${window.location.pathname}#plan=${encoded}`;
                try {
                    await navigator.clipboard.writeText(url);
                    const original = btn.innerHTML;
                    btn.innerHTML = '<i class="bi bi-check2 me-1" aria-hidden="true"></i> Link copied!';
                    setTimeout(() => { btn.innerHTML = original; }, 2200);
                } catch (_) {
                    window.location.hash = `plan=${encoded}`;
                }
            });
            const initialPricingParams = new URLSearchParams({
                pricing_start_date: document.getElementById('tour-date').value,
                pricing_duration_days: document.getElementById('tour-days').value,
                pricing_adults: document.getElementById('tour-adults').value,
                pricing_children: document.getElementById('tour-children').value,
                pricing_luggage: document.getElementById('tour-luggage').value,
                pricing_package_id: packageSelect.value || '',
            });
            request(`${api}/services?${initialPricingParams.toString()}`).then(data => {
                services = data.services || [];
                if (!services.length) throw new Error('Tours are not available at the moment.');
                selectedService = services[0];
                classRoutePrices.clear();
                (selectedService.class_prices || []).forEach(item => {
                    if (item.original) classRoutePrices.set(String(item.vehicle_class_id), item.original);
                });
                classPriceRouteLabel = 'DAY RATE PRICE';
                fillOptions();
                const initialPrice = classRoutePrices.get(String(classSelect.value));
                if (initialPrice?.status === 'priced') {
                    const formatted = `${initialPrice.currency} ${formatTourMoney(initialPrice.total_amount, initialPrice.currency)}`;
                    document.getElementById('tour-total-amount').textContent = formatTourMoney(initialPrice.total_amount, initialPrice.currency);
                    document.getElementById('tour-summary-currency').textContent = initialPrice.currency;
                    document.getElementById('tour-summary-total-label').textContent = 'Transport price';
                    document.getElementById('tour-total-amount').classList.remove('is-pending');
                    document.getElementById('tour-summary-price-status').textContent = 'Price is refreshed when you change your route.';
                    updateMobileSummaryBar(formatted);
                }
                return loadCatalogue();
            }).then(() => { if (packageSelect.value) applyPackageTemplate(); initDraftAndShareRestore(); renderTourItinerarySummary(); renderTourSummaryDetails(); renderSelectedTourMap(); loadTourGoogleMaps(); loading.hidden = true; form.hidden = false; scheduleLiveRoutePreview(); }).catch(exception => { loading.hidden = true; showError(exception.message); });
        })();
    </script>
@endpush
