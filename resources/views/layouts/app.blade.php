<!doctype html>
@php
    $documentLocale = trim((string) ($settings['seo_default_locale'] ?? ''));
    $documentLocale = str_replace('_', '-', $documentLocale !== '' ? $documentLocale : (string) config('app.locale', 'en'));
@endphp
<html lang="{{ $documentLocale }}">

<head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.classList.add('site-loader-enabled');</script>
    <link rel="stylesheet" href="{{ assetVersion('assets/css/site-loader.css') }}">
    <script defer src="{{ assetVersion('assets/js/site-loader.js') }}"></script>
    @php
        $siteDefaultCountryCode = strtolower(trim((string) ($settings['default_country_code'] ?? '')));
        $siteDefaultCountryCode = preg_match('/^[a-z]{2}$/', $siteDefaultCountryCode) ? $siteDefaultCountryCode : '';
    @endphp
    <script>
        window.SITE_DEFAULT_COUNTRY_CODE = @json($siteDefaultCountryCode);
        window.SITE_PHONE_INITIAL_COUNTRY = window.SITE_DEFAULT_COUNTRY_CODE ||
            (typeof Intl.Locale === 'function' ? new Intl.Locale(navigator.language).region?.toLowerCase() : '') || '';
    </script>

    @if (request()->routeIs('home'))
        @php
            $heroSlides = get_hero_slides($settings);
            $firstHeroSlide = $heroSlides[0] ?? null;
            $heroPreload = $firstHeroSlide
                ? ($firstHeroSlide['type'] === 'video' ? ($firstHeroSlide['poster'] ?? null) : ($firstHeroSlide['desktop'] ?? null))
                : null;
            $mobileHeroPreload = $firstHeroSlide && $firstHeroSlide['type'] === 'image'
                ? ($firstHeroSlide['mobile'] ?? null)
                : null;
            $heroPreloadSrcset = $firstHeroSlide && $firstHeroSlide['type'] === 'image' && $heroPreload
                ? app(\App\Services\ResponsiveMediaVariantService::class)->srcset($heroPreload)
                : null;
            $mobileHeroPreloadSrcset = $mobileHeroPreload
                ? app(\App\Services\ResponsiveMediaVariantService::class)->srcset($mobileHeroPreload)
                : null;
        @endphp
        @if ($mobileHeroPreload)
            <link rel="preload" as="image" href="{{ s3_asset($mobileHeroPreload) }}" @if ($mobileHeroPreloadSrcset) imagesrcset="{{ $mobileHeroPreloadSrcset }}" imagesizes="100vw" @endif media="(max-width: 767px)" fetchpriority="high">
            <link rel="preload" as="image" href="{{ s3_asset($heroPreload) }}" @if ($heroPreloadSrcset) imagesrcset="{{ $heroPreloadSrcset }}" imagesizes="100vw" @endif media="(min-width: 768px)" fetchpriority="high">
        @elseif ($heroPreload)
            <link rel="preload" as="image" href="{{ s3_asset($heroPreload) }}" @if ($heroPreloadSrcset) imagesrcset="{{ $heroPreloadSrcset }}" imagesizes="100vw" @endif fetchpriority="high">
        @endif
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Courgette&amp;family=Poppins:wght@400;500;600;700;800&amp;family=Roboto:wght@400;500;600;700&amp;display=swap" media="print" data-async-stylesheet>
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Courgette&amp;family=Poppins:wght@400;500;600;700;800&amp;family=Roboto:wght@400;500;600;700&amp;display=swap">
    </noscript>
    <script defer src="{{ assetVersion('assets/js/async-stylesheet-loader.js') }}"></script>

    <!-- Bootstrap CSS -->
    <link href="{{ assetVersion('assets/css/bootstrap.min.css') }}" rel="stylesheet">
    @if (request()->routeIs('point-to-point'))
        <link href="{{ assetVersion('assets/css/jquery-ui.css') }}" rel="stylesheet">
    @endif
    <!-- Bootstrap Icon CSS -->
    <link href="{{ assetVersion('assets/css/bootstrap-icons.css') }}" rel="stylesheet">
    <!-- CSS -->
    <link href="{{ assetVersion('assets/css/animate.min.css') }}" rel="stylesheet">
    <!-- FancyBox CSS -->
    <link href="{{ assetVersion('assets/css/jquery.fancybox.min.css') }}" rel="stylesheet" media="print" data-async-stylesheet>

    <link href="{{ assetVersion('assets/css/nice-select.css') }}" rel="stylesheet">

    <!-- Swiper slider CSS -->
    <link rel="stylesheet" href="{{ assetVersion('assets/css/swiper-bundle.min.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/daterangepicker.css') }}">
    <!-- BoxIcon  CSS -->
    <link href="{{ assetVersion('assets/css/boxicons.min.css') }}" rel="stylesheet">
    <!-- AOS Animation CSS -->
    <link href="{{ assetVersion('assets/vendor/aos/2.3.1/aos.css') }}" rel="stylesheet">
    <!--  Style CSS  -->
    <link rel="stylesheet" href="{{ assetVersion('assets/css/style.css') }}">

    <!-- Shared booking behavior and component primitives -->
    <link rel="stylesheet" href="{{ assetVersion('assets/css/booking-form.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/package-buttons.css') }}">

    <!-- Active-theme presentation must follow shared booking primitives. -->
    @if (is_theme('theme-04'))
        <link data-theme-presentation="{{ get_active_theme() }}" rel="stylesheet"
            href="{{ assetVersion(theme_asset('stylesheet')) }}">
    @else
        <link data-theme-presentation="default" rel="stylesheet" href="{{ assetVersion('assets/css/theme-01.css') }}">
    @endif

    <!-- Popup Modal CSS -->
    <link rel="stylesheet" href="{{ assetVersion('assets/css/popup-modal.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/hero-shared.css') }}">

    @php
        $pageTitle = trim($__env->yieldContent('title'));
        $siteName = $settings['site_name'] ?? $settings['brand_name'] ?? 'Company';
        $titleTemplate = $settings['seo_title_template'] ?? '';
        $seoExactTitle = trim($__env->yieldContent('seo_exact_title')) === 'true';
        // Prefer explicit page title when available
        $computedTitle = $pageTitle !== '' ? $pageTitle : $siteName;
        // Support the same editable placeholders used by the shared SEO partial.
        if (!$seoExactTitle && $titleTemplate) {
            $computedTitle = strtr($titleTemplate, [
                '{page_title}' => $pageTitle !== '' ? $pageTitle : $siteName,
                '{site_name}' => $siteName,
                '{company_name}' => $settings['company_name'] ?? $siteName,
                '{tagline}' => $settings['site_tagline'] ?? ($settings['brand_tagline'] ?? ''),
                '{year}' => date('Y'),
            ]);
        }

        // Override with custom page title if set
        if (!$seoExactTitle && !empty($settings['seo_title_custom'])) {
            $computedTitle = strtr($settings['seo_title_custom'], [
                '{page_title}' => $pageTitle !== '' ? $pageTitle : $siteName,
                '{site_name}' => $siteName,
                '{company_name}' => $settings['company_name'] ?? $siteName,
                '{tagline}' => $settings['site_tagline'] ?? ($settings['brand_tagline'] ?? ''),
                '{year}' => date('Y'),
            ]);
        }
        $metaDescription = trim($settings['seo_meta_description'] ?? '');
        $metaKeywords = trim($settings['seo_keywords'] ?? '');
        $ogImage = $settings['seo_og_image'] ?? '';
        $ogImageUrl = '';
        if ($ogImage) {
            $ogImagePath = is_array($ogImage)
                ? $ogImage['path'] ?? ($ogImage['url'] ?? ($ogImage[0] ?? null))
                : (is_object($ogImage)
                    ? $ogImage->path ?? ($ogImage->url ?? null)
                    : $ogImage);

            if (is_string($ogImagePath) && $ogImagePath !== '') {
                $ogImageUrl = s3_asset($ogImagePath);
            }
        }
        $twitterCard = $settings['seo_twitter_card'] ?? 'summary';
        $metaStack = trim($__env->yieldPushContent('meta'));
        $seoRobotsOverride = trim((string) $__env->yieldContent('seo_robots_override'));
    @endphp

    <!-- Title -->
    <title>{{ $computedTitle }}</title>
    @if (trim($metaStack) === '')
        @include('partials.seo', [
            'pageTitle' => $pageTitle,
            'seoRobotsOverride' => trim((string) $__env->yieldContent('seo_robots_override')),
        ])
    @else
        {!! $metaStack !!}
        @if ($seoRobotsOverride !== '')
            <meta name="robots" content="{{ $seoRobotsOverride }}">
        @endif
    @endif
    @php
        $favicon = $settings['brand_favicon'] ?? $settings['favicon'] ?? null;
    @endphp
    @if ($favicon)
        <link rel="icon" href="{{ url('/favicon.ico') }}" sizes="any">
        <link rel="icon" href="{{ url('/favicon.png') }}" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="{{ url('/apple-touch-icon.png') }}" sizes="180x180">
    @endif

    @php
        $googleAnalyticsViaTagManager = filter_var($settings['google_analytics_via_tag_manager'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && !empty($settings['google_tag_manager_id']);
        $directGoogleAnalyticsId = $googleAnalyticsViaTagManager ? null : ($settings['google_analytics_id'] ?? null);
        $deferTrackingScripts = filter_var($settings['defer_tracking_scripts'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $trackingConsentRequired = filter_var($settings['tracking_consent_required'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $googleAdsId = $settings['google_ads_id'] ?? null;
    @endphp
    <script>
        (function (window, document) {
            var consentRequired = @json($trackingConsentRequired);
            var deferScripts = @json($deferTrackingScripts);
            var consent = { analytics: !consentRequired, advertising: !consentRequired };
            var waitingScripts = [];
            var waitingConsentCallbacks = [];

            function hasConsent(category) {
                if (!consentRequired) return true;
                if (category === 'all') return consent.analytics && consent.advertising;
                return category === 'advertising' ? consent.advertising : consent.analytics;
            }

            function scheduleWhenReady(task) {
                var runWhenIdle = function () {
                    var run = function () {
                        if (hasConsent(task.category)) task.load();
                        else waitingScripts.push(task);
                    };
                    if ('requestIdleCallback' in window) window.requestIdleCallback(run, { timeout: 2000 });
                    else window.setTimeout(run, 250);
                };
                if (!deferScripts) {
                    task.load();
                } else if (document.readyState === 'complete') {
                    runWhenIdle();
                } else {
                    window.addEventListener('load', runWhenIdle, { once: true });
                }
            }

            function publishTagManagerConsent() {
                if (!window.__googleTagManagerConfigured || !window.__googleTagManagerLoaded) return;
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    event: 'website_consent_update',
                    website_consent_analytics: consent.analytics,
                    website_consent_advertising: consent.advertising
                });
            }

            window.__trackingConsentRequired = consentRequired;
            window.__trackingConsent = consent;
            window.__googleAnalyticsViaTagManager = @json($googleAnalyticsViaTagManager);
            window.__googleTagManagerConfigured = @json(!empty($settings['google_tag_manager_id']));
            window.__publishTagManagerConsent = publishTagManagerConsent;
            window.__trackingConsentAllows = hasConsent;
            window.__runWhenTrackingConsent = function (category, callback) {
                if (hasConsent(category)) callback();
                else waitingConsentCallbacks.push({ category: category, callback: callback });
            };
            window.__scheduleMarketingTrackingScript = function (loadScript, category) {
                var task = { load: loadScript, category: category || 'analytics' };
                if (!hasConsent(task.category)) waitingScripts.push(task);
                else scheduleWhenReady(task);
            };
            window.__dispatchTrackingEvent = function (category, sendEvent) {
                if (!hasConsent(category) || typeof sendEvent !== 'function') return false;
                sendEvent();
                return true;
            };
            window.setWebsiteTrackingConsent = function (choice) {
                if (!consentRequired) return true;
                if (!choice || typeof choice.analytics !== 'boolean' || typeof choice.advertising !== 'boolean') return false;
                consent.analytics = choice.analytics;
                consent.advertising = choice.advertising;

                if (!window.__googleAnalyticsViaTagManager && typeof window.gtag === 'function') {
                    window.gtag('consent', 'update', {
                        analytics_storage: consent.analytics ? 'granted' : 'denied',
                        ad_storage: consent.advertising ? 'granted' : 'denied',
                        ad_user_data: consent.advertising ? 'granted' : 'denied',
                        ad_personalization: consent.advertising ? 'granted' : 'denied'
                    });
                }
                if (typeof window.clarity === 'function') {
                    window.clarity('consentv2', {
                        ad_Storage: consent.advertising ? 'granted' : 'denied',
                        analytics_Storage: consent.analytics ? 'granted' : 'denied'
                    });
                }
                if (typeof window.fbq === 'function') {
                    window.fbq('consent', consent.advertising ? 'grant' : 'revoke');
                }
                publishTagManagerConsent();

                var stillWaitingForConsent = [];
                waitingConsentCallbacks.forEach(function (task) {
                    if (hasConsent(task.category)) task.callback();
                    else stillWaitingForConsent.push(task);
                });
                waitingConsentCallbacks = stillWaitingForConsent;

                var stillWaiting = [];
                waitingScripts.forEach(function (task) {
                    if (hasConsent(task.category)) scheduleWhenReady(task);
                    else stillWaiting.push(task);
                });
                waitingScripts = stillWaiting;
                return true;
            };
        })(window, document);
    </script>
    @if ($googleAnalyticsViaTagManager ?? false)
        <script>
            window.dataLayer = window.dataLayer || [];
            window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
        </script>
    @endif
    @if (!empty($settings['google_tag_manager_id']))
        <!-- Google Tag Manager -->
        <script>
            (function (w, d, s, l, i) {
                w[l] = w[l] || [];
                w[l].push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
                w.__scheduleMarketingTrackingScript(function () {
                    if (w.__googleTagManagerLoaded) return;
                    w.__googleTagManagerLoaded = true;
                    var f = d.getElementsByTagName(s)[0],
                        j = d.createElement(s),
                        dl = l != 'dataLayer' ? '&l=' + l : '';
                    j.async = true;
                    j.src = 'https://www.googletagmanager.com/gtm.js?id=' + i + dl;
                    j.onload = w.__publishTagManagerConsent;
                    f.parentNode.insertBefore(j, f);
                }, 'all');
            })(window, document, 'script', 'dataLayer', @json($settings['google_tag_manager_id']));
        </script>
    @endif

    @if (!$googleAnalyticsViaTagManager && (!empty($directGoogleAnalyticsId) || !empty($googleAdsId)))
        <!-- Google Analytics and Ads -->
        <script>
            window.dataLayer = window.dataLayer || [];
            window.gtag = window.gtag || function () {
                window.dataLayer.push(arguments);
            };
            gtag('consent', 'default', {
                analytics_storage: @json($trackingConsentRequired ? 'denied' : 'granted'),
                ad_storage: @json($trackingConsentRequired ? 'denied' : 'granted'),
                ad_user_data: @json($trackingConsentRequired ? 'denied' : 'granted'),
                ad_personalization: @json($trackingConsentRequired ? 'denied' : 'granted')
            });
            window.__configureDirectGoogleTag = function (measurementId, category) {
                window.__runWhenTrackingConsent(category, function () {
                    if (!window.__googleTagInitialized) {
                        window.__googleTagInitialized = true;
                        window.gtag('js', new Date());
                    }
                    window.__configuredGoogleTags = window.__configuredGoogleTags || {};
                    if (!window.__configuredGoogleTags[measurementId]) {
                        window.__configuredGoogleTags[measurementId] = true;
                        window.gtag('config', measurementId);
                    }
                    window.__scheduleMarketingTrackingScript(function () {
                        if (!document.querySelector('script[src*="googletagmanager.com/gtag/js"]')) {
                            var script = document.createElement('script');
                            script.async = true;
                            script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(measurementId);
                            document.head.appendChild(script);
                        }
                    }, category);
                });
            };
            @if (!empty($directGoogleAnalyticsId))
                window.__configureDirectGoogleTag(@json($directGoogleAnalyticsId), 'analytics');
            @endif
            @if (!empty($googleAdsId))
                window.__configureDirectGoogleTag(@json($googleAdsId), 'advertising');
            @endif
        </script>
    @endif

    @if (!empty($settings['facebook_pixel_id']))
        <!-- Facebook Pixel -->
        <script>
            if (!window.fbq) {
                ! function (f, b, e, v, n, t, s) {
                    n = f.fbq = function () {
                        n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments);
                    };
                    if (!f._fbq) f._fbq = n;
                    n.push = n;
                    n.loaded = true;
                    n.version = '2.0';
                    n.queue = [];
                }(window, document, 'script');
            }
            fbq('consent', @json($trackingConsentRequired ? 'revoke' : 'grant'));
            window.__scheduleMarketingTrackingScript(function () {
                fbq('consent', 'grant');
                if (!window.__facebookPixelInitialized) {
                    window.__facebookPixelInitialized = true;
                    fbq('init', @json($settings['facebook_pixel_id']));
                    fbq('track', 'PageView');
                }
                if (!document.querySelector('script[src*="connect.facebook.net/en_US/fbevents.js"]')) {
                    var script = document.createElement('script');
                    script.async = true;
                    script.src = 'https://connect.facebook.net/en_US/fbevents.js';
                    document.head.appendChild(script);
                }
            }, 'advertising');
        </script>
    @endif

    @stack('styles')
    @if (theme_asset('page_stylesheet') && !request()->routeIs('home'))
        <link rel="stylesheet" href="{{ assetVersion(theme_asset('page_stylesheet')) }}">
    @endif
    <style>
        :root {
            --primary-color1:
                {{ $settings['primary_color'] ?? '#BF2629' }}
                !important;
            --black-color:
                {{ $settings['secondary_color'] ?? '#717171' }}
                !important;
            --tertiary-color:
                {{ $settings['tertiary_color'] ?? '#FFFFFF' }}
                !important;
        }

        /* Cart Icon Styles */
        .cart-icon-container {
            padding: 0 10px;
        }

        .cart-icon-link {
            color: #333;
            text-decoration: none;
            transition: color 0.3s ease;
            display: flex;
            align-items: center;
            position: relative;
        }

        .cart-icon-link:hover {
            color: var(--primary-color1);
        }

        .cart-badge {
            top: -8px;
            right: -8px;
            background: var(--primary-color1);
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 11px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
            animation: cartPulse 0.3s ease;
        }

        @keyframes cartPulse {
            0% {
                transform: scale(0.8);
            }

            50% {
                transform: scale(1.2);
            }

            100% {
                transform: scale(1);
            }
        }

        .cart-badge.updated {
            animation: cartPulse 0.5s ease;
        }

        /* Mobile Cart Styles */
        .mobile-cart-area .cart-icon-link {
            color: #333;
            padding: 10px 15px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }

        .mobile-cart-area .cart-icon-link:hover {
            background: rgba(255, 255, 255, 0.2);
            color: var(--primary-color1);
        }

        .mobile-cart-area .cart-badge {
            top: 2px;
            right: 10px;
        }

        @media (max-width: 767px) {
            .cart-icon-container {
                order: 1;
            }
        }
    </style>
    @if (is_theme('theme-04'))
        <link rel="stylesheet" href="{{ assetVersion('assets/css/ui-ux.css') }}">
    @endif
    <link rel="stylesheet" href="{{ assetVersion('assets/css/header-currency.css') }}">
</head>

<?php
$themeRouteName = request()->route()?->getName() ?? 'unrouted';
if (request()->routeIs('vehicle.details', 'vehicle.details.seo')) {
    $themeRouteName = 'vehicle.details';
}
$themePageSlug = \Illuminate\Support\Str::slug(str_replace('.', '-', $themeRouteName));
$themeContentType = request()->route('contentType');
?>

<body class="tt-magic-cursor theme-{{ get_active_theme() }} theme-page-{{ $themePageSlug }}" @if (is_theme('theme-04'))
    data-theme-page="{{ $themePageSlug }}" @if ($themeContentType) data-theme-content-type="{{ $themeContentType }}"
@endif @endif>
    @php
        $siteLoaderGif = trim((string) ($settings['site_loader_gif'] ?? ''));
        $siteLoaderGifUrl = $siteLoaderGif !== '' ? s3_asset($siteLoaderGif) : '';
        $siteLoaderColor = trim((string) ($settings['primary_color'] ?? '#bf2629'));
        $siteLoaderColor = preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $siteLoaderColor) ? $siteLoaderColor : '#bf2629';
        $siteLoaderBrand = trim((string) ($settings['brand_name'] ?? $settings['site_name'] ?? ''));
    @endphp
    <div class="site-loader" data-site-loader role="status" aria-live="polite" aria-label="Loading website" style="--site-loader-accent: {{ $siteLoaderColor }}">
        <div class="site-loader__card">
            <div class="site-loader__visual" aria-hidden="true">
                @if ($siteLoaderGifUrl !== '')
                    <img class="site-loader__gif" src="{{ $siteLoaderGifUrl }}" alt="" fetchpriority="high">
                @else
                    <div class="site-loader__mark">
                        <svg class="site-loader__car" viewBox="0 0 96 52" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M17 31.5 23.7 17c1.1-2.4 3.5-4 6.2-4h36.2c2.8 0 5.3 1.7 6.4 4.2L79 31.5" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M12.5 31.5h71a4 4 0 0 1 4 4v5a3 3 0 0 1-3 3H11.5a3 3 0 0 1-3-3v-5a4 4 0 0 1 4-4Z" fill="currentColor"/>
                            <path d="m27 18-5 11h52l-5-11a4 4 0 0 0-3.7-2.5H30.7A4 4 0 0 0 27 18Z" fill="currentColor" opacity=".17"/>
                            <path d="M34 7.5h28M39 3h18" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                            <circle cx="23" cy="43" r="5" fill="#fff" stroke="currentColor" stroke-width="3"/>
                            <circle cx="73" cy="43" r="5" fill="#fff" stroke="currentColor" stroke-width="3"/>
                            <path d="M28 23h40" stroke="currentColor" stroke-width="2" stroke-linecap="round" opacity=".45"/>
                        </svg>
                    </div>
                @endif
            </div>
            <div class="site-loader__brand">{{ $siteLoaderBrand !== '' ? $siteLoaderBrand : 'Your journey, made easy' }}</div>
            <div class="site-loader__caption">Preparing your journey</div>
            <div class="site-loader__track" aria-hidden="true"><span></span></div>
        </div>
    </div>
    <noscript><style>.site-loader{display:none!important}</style></noscript>
    @php($christmasEffectsEnabled = ($settings['active_season'] ?? 'none') === 'christmas' && filter_var($settings['seasonal_snowfall_enabled'] ?? false, FILTER_VALIDATE_BOOL))
    @if ($christmasEffectsEnabled)
        @if (get_active_theme() === 'default')
            @include('partials.seasonal-accent', ['type' => 't1-lights'])
        @endif
        @include('partials.seasonal-snowfall')
    @endif
    @if (!empty($settings['google_tag_manager_id']) && !$trackingConsentRequired)
        <!-- Google Tag Manager (noscript) -->
        <noscript>
            <iframe src="https://www.googletagmanager.com/ns.html?id={{ $settings['google_tag_manager_id'] }}" height="0"
                width="0" style="display:none;visibility:hidden"></iframe>
        </noscript>
    @endif

    <div id="magic-cursor">
        <div id="ball"></div>
    </div>

    <!-- Back To Top -->
    <div class="progress-wrap">
        <svg class="progress-circle svg-content" width="100%" height="100%" viewBox="-1 -1 102 102">
            <path d="M50,1 a49,49 0 0,1 0,98 a49,49 0 0,1 0,-98" />
        </svg>
        <svg class="arrow" width="22" height="25" viewBox="0 0 24 23" xmlns="http://www.w3.org/2000/svg">
            <path
                d="M0.556131 11.4439L11.8139 0.186067L13.9214 2.29352L13.9422 20.6852L9.70638 20.7061L9.76793 8.22168L3.6064 14.4941L0.556131 11.4439Z" />
            <path d="M23.1276 11.4999L16.0288 4.40105L15.9991 10.4203L20.1031 14.5243L23.1276 11.4999Z" />
        </svg>
    </div>

    @include(theme_partial('header'))

    @if (is_theme('theme-04'))
        <main id="main-content" class="t4-site-main t4-page--{{ $themePageSlug }}">
            @yield('content')
        </main>
    @else
        @yield('content')
    @endif

    @include(theme_partial('footer'))

    <script src="{{ assetVersion('assets/js/jquery-3.7.1.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/jquery-ui.js') }}"></script>
    <script src="{{ assetVersion('assets/js/moment.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/daterangepicker.min.js') }}"></script>

    <!-- Litepicker for better date picking with month/year selectors -->
    <link rel="stylesheet" href="{{ assetVersion('assets/vendor/litepicker/2.0.12/litepicker.css') }}">
    <script src="{{ assetVersion('assets/vendor/litepicker/2.0.12/litepicker.js') }}"></script>
    <link rel="stylesheet" href="{{ assetVersion('assets/css/flatpickr-custom.css') }}">
    <script src="{{ assetVersion('assets/js/bootstrap.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/popper.min.js') }}"></script>

    <script src="{{ assetVersion('assets/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/waypoints.min.js') }}"></script>

    <script src="{{ assetVersion('assets/js/jquery.counterup.min.js') }}"></script>

    <script src="{{ assetVersion('assets/js/wow.min.js') }}"></script>
    <!-- Nice Select JS -->
    <script src="{{ assetVersion('assets/js/jquery.nice-select.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/gsap.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/ScrollTrigger.min.js') }}"></script>
    <script src="{{ assetVersion('assets/js/jquery.fancybox.min.js') }}"></script>

    <script src="{{ assetVersion('assets/js/select-dropdown.js') }}"></script>
    <script src="{{ assetVersion('assets/js/custom.js') }}"></script>
    @if (theme_asset('script'))
        <script src="{{ assetVersion(theme_asset('script')) }}"></script>
    @endif
    <script>window.GOOGLE_MAPS_API_KEY = @json(config('services.google.maps_api_key') ?: config('services.google.places_api_key') ?: '');</script>
    <script src="{{ assetVersion('assets/js/booking-form.js') }}"></script>
    <script src="{{ assetVersion('assets/js/package-selector.js') }}"></script>

    <!-- Currency Switching JavaScript -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            let currencySwitchPending = false;
            const currencyControls = document.querySelectorAll('.header-currency');
            document.addEventListener('click', function (event) {
                currencyControls.forEach(control => {
                    if (!control.contains(event.target)) control.open = false;
                });
            });
            document.addEventListener('keydown', function (event) {
                if (event.key !== 'Escape') return;
                currencyControls.forEach(control => {
                    if (!control.open) return;
                    control.open = false;
                    control.querySelector('summary').focus();
                });
            });
            // Handle currency switching
            document.querySelectorAll('.currency-option').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    if (currencySwitchPending) return;

                    if (this.getAttribute('aria-current') === 'true') {
                        this.closest('details').open = false;
                        return;
                    }

                    const currencyCode = this.getAttribute('data-currency');
                    if (!currencyCode) return;
                    currencySwitchPending = true;
                    const summary = this.closest('details')?.querySelector('summary');
                    summary?.setAttribute('aria-busy', 'true');

                    // Show loading state
                    const originalText = this.innerHTML;
                    this.innerHTML =
                        '<span class="spinner-border spinner-border-sm me-2"></span>Loading...';

                    // Make AJAX request to switch currency
                    fetch('{{ route('currency.switch') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-CSRF-TOKEN': document.querySelector(
                                'meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        },
                        body: 'currency=' + encodeURIComponent(currencyCode)
                    })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                // Reload page to show new prices
                                window.location.reload();
                            } else {
                                console.error('Currency switch failed:', data.message);
                                this.innerHTML = originalText;
                                currencySwitchPending = false;
                                summary?.setAttribute('aria-busy', 'false');
                                alert('Failed to switch currency. Please try again.');
                            }
                        })
                        .catch(error => {
                            console.error('Error switching currency:', error);
                            this.innerHTML = originalText;
                            currencySwitchPending = false;
                            summary?.setAttribute('aria-busy', 'false');
                            alert(
                                'An error occurred while switching currency. Please try again.'
                            );
                        });
                });
            });

            // Cart Icon Update Functionality
            updateCartIcon();

            // Listen for cart update events instead of polling
            window.addEventListener('cartUpdated', function () {
                window.invalidateCartSummaryRequest();
                updateCartIcon();
            });

            // Update cart on page focus (in case cart was updated in another tab)
            window.addEventListener('focus', function () {
                window.invalidateCartSummaryRequest();
                updateCartIcon();
            });
        });

        let cartSummaryRequest = null;
        let cartSummaryController = null;
        let cartSummaryData = null;

        window.fetchCartSummary = function () {
            if (cartSummaryData) {
                return Promise.resolve(cartSummaryData);
            }

            if (!cartSummaryRequest) {
                const controller = new AbortController();
                cartSummaryController = controller;
                const request = fetch('{{ route('cart.get') }}', {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    signal: controller.signal
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            cartSummaryData = data;
                        }

                        return data;
                    });

                cartSummaryRequest = request;
                request.then(
                    () => {
                        if (cartSummaryRequest === request) {
                            cartSummaryRequest = null;
                            cartSummaryController = null;
                        }
                    },
                    () => {
                        if (cartSummaryRequest === request) {
                            cartSummaryRequest = null;
                            cartSummaryController = null;
                        }
                    }
                );
            }

            return cartSummaryRequest;
        };

        window.invalidateCartSummaryRequest = function () {
            cartSummaryController?.abort();
            cartSummaryController = null;
            cartSummaryRequest = null;
            cartSummaryData = null;
        };

        function updateCartIcon() {
            const cartBadge = document.getElementById('cartBadge');
            if (!cartBadge) return;

            window.fetchCartSummary()
                .then(data => {
                    if (data.success) {
                        const itemCount = data.count || 0;
                        updateCartBadge(itemCount);
                    }
                })
                .catch(error => {
                    if (error.name === 'AbortError') return;
                    console.warn('Failed to update cart icon:', error);
                });
        }

        function updateCartBadge(count) {
            const cartBadge = document.getElementById('cartBadge');
            const mobileCartBadge = document.getElementById('mobileCartBadge');

            // Update desktop cart badge
            if (cartBadge) {
                const currentCount = parseInt(cartBadge.textContent) || 0;

                if (count > 0) {
                    cartBadge.textContent = count;
                    cartBadge.style.display = 'flex';

                    // Add pulse animation if count changed
                    if (count !== currentCount) {
                        cartBadge.classList.add('updated');
                        setTimeout(() => {
                            cartBadge.classList.remove('updated');
                        }, 500);
                    }
                } else {
                    cartBadge.style.display = 'none';
                }
            }

            // Update mobile cart badge
            if (mobileCartBadge) {
                const currentMobileCount = parseInt(mobileCartBadge.textContent) || 0;

                if (count > 0) {
                    mobileCartBadge.textContent = count;
                    mobileCartBadge.style.display = 'flex';

                    // Add pulse animation if count changed
                    if (count !== currentMobileCount) {
                        mobileCartBadge.classList.add('updated');
                        setTimeout(() => {
                            mobileCartBadge.classList.remove('updated');
                        }, 500);
                    }
                } else {
                    mobileCartBadge.style.display = 'none';
                }
            }
        }

        // Global function to trigger cart icon update (kept for backward compatibility)
        window.refreshCartIcon = function () {
            window.invalidateCartSummaryRequest();
            updateCartIcon();
        };

        // Global notification function
        window.showSuccessNotification = function (message, duration = 3000) {
            // Create notification if it doesn't exist
            let notification = document.getElementById('cart-notification');
            if (!notification) {
                notification = document.createElement('div');
                notification.id = 'cart-notification';
                notification.setAttribute('role', 'status');
                notification.setAttribute('aria-live', 'polite');
                notification.style.cssText = `
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: #28a745;
                    color: white;
                    padding: 15px 20px;
                    border-radius: 5px;
                    z-index: 9999;
                    box-shadow: 0 2px 10px rgba(0,0,0,0.2);
                    transform: translateX(400px);
                    transition: transform 0.3s ease;
                `;
                document.body.appendChild(notification);
            }

            notification.textContent = message;
            notification.style.transform = 'translateX(0)';

            clearTimeout(notification.hideTimer);
            clearTimeout(notification.removeTimer);
            notification.hideTimer = setTimeout(() => {
                notification.style.transform = 'translateX(400px)';
                notification.removeTimer = setTimeout(() => notification.remove(), 300);
            }, duration);
        };

        @if (session('success'))
            window.showSuccessNotification(@json(session('success')), 5000);
        @endif
        @if (filter_var($settings['google_analytics_contact_events'] ?? false, FILTER_VALIDATE_BOOLEAN))
            window.__trackWebsiteContactLinkClick = function (event) {
                var target = event.target;
                if (target && target.nodeType !== 1) target = target.parentElement;
                var link = target && target.closest ? target.closest('a[href]') : null;
                if (!link) return;

                var href = link.getAttribute('href') || '';
                var method = null;
                if (/^tel:/i.test(href)) method = 'phone';
                else if (/^mailto:/i.test(href)) method = 'email';
                else {
                    try {
                        var host = new URL(href, window.location.href).hostname.toLowerCase();
                        if (host === 'wa.me' || host === 'whatsapp.com' || host.endsWith('.whatsapp.com')) method = 'messaging';
                    } catch (_) {}
                }
                if (!method) return;

                window.__dispatchTrackingEvent(@json($googleAnalyticsViaTagManager ? 'all' : 'analytics'), function () {
                    if (@json($googleAnalyticsViaTagManager)) {
                        window.dataLayer = window.dataLayer || [];
                        window.dataLayer.push({ event: 'contact_action', contact_method: method });
                    } else if (typeof window.gtag === 'function') {
                        window.gtag('event', 'contact_action', { contact_method: method });
                    }
                });
            };
            document.addEventListener('click', window.__trackWebsiteContactLinkClick);
        @endif
        window.trackInquirySuccess = function () {
            window.__dispatchTrackingEvent(@json($googleAnalyticsViaTagManager ? 'all' : 'analytics'), function () {
                if (@json($googleAnalyticsViaTagManager)) {
                    window.dataLayer = window.dataLayer || [];
                    window.dataLayer.push({ event: 'inquiry_success_new' });
                } else if (typeof window.gtag === 'function') {
                    window.gtag('event', 'inquiry_success_new');
                }
            });
        };
        @if (session('inquiry_saved'))
            window.trackInquirySuccess();
        @endif
    </script>

    <!-- AOS Animation JS -->
    <script src="{{ assetVersion('assets/vendor/aos/2.3.1/aos.js') }}"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 1000,
            once: true,
            offset: 100
        });
    </script>

    <!-- Popup Display Engine JS -->
    <script src="{{ assetVersion('assets/js/popup-display.js') }}"></script>
    @if (!empty($settings['microsoft_clarity_id']))
        <script>
            (function (c, l, a, r, i, t, y) {
                c[a] = c[a] || function () {
                    (c[a].q = c[a].q || []).push(arguments)
                };
                if (c.__trackingConsentRequired) {
                    c[a]('consentv2', {
                        ad_Storage: c.__trackingConsent.advertising ? 'granted' : 'denied',
                        analytics_Storage: c.__trackingConsent.analytics ? 'granted' : 'denied'
                    });
                }
                c.__scheduleMarketingTrackingScript(function () {
                    if (Array.from(l.scripts).some(function (script) {
                        return script.src.indexOf('clarity.ms/tag/') !== -1;
                    })) return;
                    t = l.createElement(r);
                    t.async = 1;
                    t.src = "https://www.clarity.ms/tag/" + i;
                    y = l.getElementsByTagName(r)[0];
                    y.parentNode.insertBefore(t, y);
                }, 'analytics');
            })(window, document, "clarity", "script", @json($settings['microsoft_clarity_id']));
        </script>
    @endif
    @stack('scripts')

    @php($floatingWhatsappNumber = preg_replace('/[^0-9]/', '', $settings['company_whatsapp'] ?? $settings['footer_whatsapp_number'] ?? $settings['company_phone'] ?? ''))
    @if (!empty($floatingWhatsappNumber))
        <!-- WhatsApp Floating Button -->
        <a href="https://wa.me/{{ $floatingWhatsappNumber }}" target="_blank" rel="noopener noreferrer"
            class="whatsapp-float" aria-label="Chat on WhatsApp">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="28" height="28">
                <path
                    d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" />
            </svg>
        </a>
        <style>
            .whatsapp-float {
                position: fixed;
                bottom: 30px;
                right: 30px;
                z-index: 9999;
                background: #25D366;
                color: #fff;
                width: 56px;
                height: 56px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 4px 16px rgba(37, 211, 102, 0.45);
                transition: transform 0.2s ease, box-shadow 0.2s ease;
                text-decoration: none;
            }

            .whatsapp-float:hover {
                transform: scale(1.1);
                box-shadow: 0 6px 20px rgba(37, 211, 102, 0.6);
                color: #fff;
            }

            @media (max-width: 767px) {
                .whatsapp-float {
                    bottom: 16px;
                    right: 12px;
                    width: 44px;
                    height: 44px;
                }
            }
        </style>
    @endif

    @php($floatingPhone = preg_replace('/[^0-9+]/', '', $settings['company_phone'] ?? ''))
    @if (!empty($floatingPhone))
        <a href="tel:{{ $floatingPhone }}" class="call-float"
            aria-label="{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? '24/7 Support Call' : 'Call customer support' }}"
            title="{{ filter_var($settings['business_support_24_7'] ?? true, FILTER_VALIDATE_BOOLEAN) ? '24/7 Support' : 'Call customer support' }}: {{ $settings['company_phone'] ?? '' }}">
            <i class="bi bi-telephone-fill" style="font-size: 24px;"></i>
        </a>
        <style>
            .call-float {
                position: fixed;
                bottom: 96px;
                right: 30px;
                z-index: 9999;
                background: #BF2629;
                color: #fff;
                width: 56px;
                height: 56px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 4px 16px rgba(191, 38, 41, 0.45);
                transition: transform 0.2s ease, box-shadow 0.2s ease;
                text-decoration: none;
            }

            .call-float:hover {
                transform: scale(1.1);
                box-shadow: 0 6px 20px rgba(191, 38, 41, 0.6);
                color: #fff;
            }

            @media (max-width: 767px) {
                .call-float {
                    bottom: 68px;
                    right: 12px;
                    width: 44px;
                    height: 44px;
                }

                .call-float i {
                    font-size: 18px !important;
                }
            }
        </style>
    @endif

</body>
</html>
