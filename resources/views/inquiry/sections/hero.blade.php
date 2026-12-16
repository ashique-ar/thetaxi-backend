@php
    $data = $section['data'] ?? [];
    $bannerImage = $data['banner_image'] ?? null;
    $bannerUrl = $bannerImage
        ? (\Illuminate\Support\Str::startsWith($bannerImage, ['http://', 'https://'])
            ? $bannerImage
            : (\Illuminate\Support\Str::startsWith($bannerImage, 'assets/')
                ? asset($bannerImage)
                : s3_asset($bannerImage)))
        : null;
    $showForm = false;
    $hasFormBlock = $hasFormBlock ?? false;
    if (!empty($data['form_id']) && !empty($servicePage->form)) {
        $showForm = $servicePage->form->id === $data['form_id'];
    } elseif (!empty($data['show_form']) && !empty($servicePage->form)) {
        $showForm = (bool) $data['show_form'];
    }

    if ($hasFormBlock) {
        $showForm = false;
    }
@endphp

<!-- Hero Section (No form inside) -->
<div class="home4-banner-section">
    <div class="banner-video-area">
        @if ($bannerUrl)
            <img src="{{ $bannerUrl }}" alt="{{ $data['heading'] ?? 'Service' }}" width="1920" height="1080" fetchpriority="high">
        @else
            <div class="banner-media-placeholder" aria-hidden="true"></div>
        @endif
    </div>
    <div class="banner-content-wrap">
        <div class="container banner-content">
            <div class="">
                <h1>{{ $data['heading'] ?? $servicePage->name }}</h1>
                @if (!empty($data['subheading']))
                    <p>{{ $data['subheading'] }}</p>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Form Section (Separate, in normal flow) -->
@if ($showForm)
    <div class="inquiry-form-section mb-5 text-center">
        <div class="container">
            <div class="filter-wrapper">
                <div class="filter-input-wrap">
                    @include('inquiry.partials.form', [
                        'form' => $servicePage->form,
                        'servicePage' => $servicePage,
                        'showIntro' => false,
                    ])
                </div>
            </div>
        </div>
    </div>
@endif
