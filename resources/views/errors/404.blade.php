@extends('layouts.app')

@section('title', in_array(get_active_theme(), ['theme-03', 'theme-04'], true)
    ? 'Page Not Found - ' . ($settings['site_name'] ?? $settings['brand_name'] ?? 'Company')
    : 'Page Not Found - ' . ($settings['site_name'] ?? $settings['brand_name'] ?? 'Company') . '')
@section('seo_exact_title', 'true')

@push('meta')
    @include('partials.seo', ['seoOverride' => ['is_indexable' => false]])
@endpush

@section('content')

    @if (is_theme('theme-03'))
        <main class="t3-error-page">
            <div class="t3-error-page__frame">
                <div class="t3-error-page__code" aria-hidden="true">
                    <span>4</span><i></i><span>4</span>
                </div>
                <div class="t3-error-page__content">
                    <span class="t3-kicker">Route unavailable</span>
                    <h1>Looks like you have taken a wrong turn.</h1>
                    <p>The page you are looking for does not exist. Let us get your journey back on track.</p>
                    <a href="{{ route('home') }}" class="primary-btn1">Go to Homepage</a>
                </div>
            </div>
        </main>
    @elseif (is_theme('theme-04'))
        <main class="t4-error-page">
            <div class="t4-error-page__card">
                <strong aria-hidden="true">404</strong>
                <span class="t4-kicker">Route unavailable</span>
                <h1>Looks like you have taken a wrong turn.</h1>
                <p>The page you are looking for does not exist. Let us get your journey back on track.</p>
                <a href="{{ route('home') }}" class="primary-btn1">Go to Homepage</a>
            </div>
        </main>
    @else

    <!-- Error Page Start-->
    <div class="error-page">
        <div class="container">
            <div class="row gy-5 align-items-center justify-content-between">
                <div class="col-xl-4 col-lg-5">
                    <div class="error-content">
                        <svg width="216" height="130" viewBox="0 0 216 130" xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M206.582 87.3164V1.44519H184.871L148.688 87.3164V105.465H187.049V128.521H206.582V105.465H215.996V87.3164H206.582ZM187.049 87.3164H166.947L187.049 39.5579V87.3164Z" />
                            <path
                                d="M80.0781 98.2394C80.1116 108.322 82.6914 116.119 87.851 121.665C92.977 127.177 100.348 129.933 109.963 130C110.064 130 110.164 130 110.298 130C120.081 130 127.553 127.21 132.746 121.631C137.939 116.052 140.519 108.188 140.519 98.0378V31.9623C140.519 21.7787 137.939 13.9142 132.746 8.36867C127.553 2.78956 120.081 0 110.298 0C100.515 0 93.044 2.78956 87.851 8.36867C82.6579 13.9478 80.0781 21.8123 80.0781 31.9623V98.0378C80.0781 98.105 80.0781 98.1722 80.0781 98.2394ZM100.013 30.6851C100.013 22.3501 103.464 18.1489 110.332 18.1489C117.2 18.1489 120.651 22.3164 120.651 30.6851V99.3149C120.651 107.65 117.2 111.851 110.332 111.851C103.464 111.851 100.013 107.684 100.013 99.3149V30.6851Z" />
                            <path
                                d="M57.9277 128.555V105.499H67.3423V87.3501H57.9277V1.44519H36.1839L27.5065 22.0476L0 87.3164V105.465H38.3616V128.521H57.9277V128.555ZM18.293 87.3164L38.1941 39.9948L38.3616 40.2637V87.3164H18.293Z" />
                        </svg>
                        <h2>Oops! Looks like you’ve taken a wrong turn.</h2>
                        <p>The page you’re looking for doesn’t exist. Let’s get you back on track!</p>
                        <a href="{{ route('home') }}" class="primary-btn1 two black-bg">
                            <span>
                                Go to Homepage
                                <svg width="10" height="10" viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg">
                                    <path
                                        d="M9.73535 1.14746C9.57033 1.97255 9.32924 3.26406 9.24902 4.66797C9.16817 6.08312 9.25559 7.5453 9.70214 8.73633C9.84754 9.12406 9.65129 9.55659 9.26367 9.70215C8.9001 9.83849 8.4969 9.67455 8.32812 9.33398L8.29785 9.26367L8.19921 8.98438C7.73487 7.5758 7.67054 5.98959 7.75097 4.58203C7.77875 4.09598 7.82525 3.62422 7.87988 3.17969L1.53027 9.53027C1.23738 9.82317 0.762615 9.82317 0.469722 9.53027C0.176829 9.23738 0.176829 8.76262 0.469722 8.46973L6.83593 2.10254C6.3319 2.16472 5.79596 2.21841 5.25 2.24902C3.8302 2.32862 2.2474 2.26906 0.958003 1.79102L0.704097 1.68945L0.635738 1.65527C0.303274 1.47099 0.157578 1.06102 0.310542 0.704102C0.463655 0.347333 0.860941 0.170391 1.22363 0.28418L1.29589 0.310547L1.48828 0.387695C2.47399 0.751207 3.79966 0.827571 5.16601 0.750977C6.60111 0.670504 7.97842 0.428235 8.86132 0.262695L9.95312 0.0585938L9.73535 1.14746Z">
                                    </path>
                                </svg>
                            </span>
                            <span>
                                Go to Homepage
                                <svg width="10" height="10" viewBox="0 0 10 10" xmlns="http://www.w3.org/2000/svg">
                                    <path
                                        d="M9.73535 1.14746C9.57033 1.97255 9.32924 3.26406 9.24902 4.66797C9.16817 6.08312 9.25559 7.5453 9.70214 8.73633C9.84754 9.12406 9.65129 9.55659 9.26367 9.70215C8.9001 9.83849 8.4969 9.67455 8.32812 9.33398L8.29785 9.26367L8.19921 8.98438C7.73487 7.5758 7.67054 5.98959 7.75097 4.58203C7.77875 4.09598 7.82525 3.62422 7.87988 3.17969L1.53027 9.53027C1.23738 9.82317 0.762615 9.82317 0.469722 9.53027C0.176829 9.23738 0.176829 8.76262 0.469722 8.46973L6.83593 2.10254C6.3319 2.16472 5.79596 2.21841 5.25 2.24902C3.8302 2.32862 2.2474 2.26906 0.958003 1.79102L0.704097 1.68945L0.635738 1.65527C0.303274 1.47099 0.157578 1.06102 0.310542 0.704102C0.463655 0.347333 0.860941 0.170391 1.22363 0.28418L1.29589 0.310547L1.48828 0.387695C2.47399 0.751207 3.79966 0.827571 5.16601 0.750977C6.60111 0.670504 7.97842 0.428235 8.86132 0.262695L9.95312 0.0585938L9.73535 1.14746Z">
                                    </path>
                                </svg>
                            </span>
                        </a>
                    </div>
                </div>
                <div class="col-lg-6 d-md-block d-none">
                    <div class="error-img-wrap">
                        <div class="error-img">
                            <img src="assets/img/innerpages/error-page-img.png" alt="Page not found illustration">
                        </div>
                        <img src="assets/img/innerpages/error-page-img-vector.png" alt="" class="vector">
                    </div>
                </div>
            </div>
        </div>
        <img src="assets/img/innerpages/vector/error-page-vector1.svg" alt="" class="vector1">
        <img src="assets/img/innerpages/vector/error-page-vector2.svg" alt="" class="vector2">
    </div>
    <!--Error Page End-->
    @endif
@endsection
