@php
    $whyShowcaseFeatures = [
        [$settings['why_feature_1'] ?? '', $settings['why_feature_description_1'] ?? '', $settings['why_feature_icon_1'] ?? 'assets/img/home3/icon/destination-feature-icon1.svg'],
        [$settings['why_feature_2'] ?? '', $settings['why_feature_description_2'] ?? '', $settings['why_feature_icon_2'] ?? 'assets/img/home3/icon/destination-feature-icon2.svg'],
        [$settings['why_feature_3'] ?? '', $settings['why_feature_description_3'] ?? '', $settings['why_feature_icon_3'] ?? 'assets/img/home3/icon/destination-feature-icon3.svg'],
        [$settings['why_feature_4'] ?? '', $settings['why_feature_description_4'] ?? '', $settings['why_feature_icon_4'] ?? 'assets/img/home3/icon/destination-feature-icon4.svg'],
    ];
    $whyShowcaseFeatures = array_values(array_filter(
        $whyShowcaseFeatures,
        static fn (array $feature): bool => filled($feature[0]) || filled($feature[1]),
    ));
    $whyShowcaseImage = filled($settings['why_video_image'] ?? null)
        ? s3_asset($settings['why_video_image'])
        : asset('assets/img/home4/why-choose-video-img.jpg');
    $whyShowcasePhone = $settings['company_phone'] ?? '';
    $whyShowcaseMediaType = $settings['why_media_type'] ?? 'image';
    $whyShowcaseProvider = in_array($settings['review_provider'] ?? '', ['tripadvisor', 'google', 'trustpilot', 'facebook', 'custom'], true)
        ? $settings['review_provider']
        : null;
    $whyShowcaseProviderNames = ['tripadvisor' => 'Tripadvisor', 'google' => 'Google', 'trustpilot' => 'Trustpilot', 'facebook' => 'Facebook'];
    $whyShowcaseProviderName = $whyShowcaseProvider === 'custom'
        ? trim((string) ($settings['review_provider_name'] ?? ''))
        : ($whyShowcaseProvider ? $whyShowcaseProviderNames[$whyShowcaseProvider] : '');
    $whyShowcaseReviewRating = is_numeric($settings['tripadvisor_review'] ?? null) ? min(5, max(0, (float) $settings['tripadvisor_review'])) : null;
    $whyShowcaseReviewUrl = $settings['review_provider_url'] ?? '';
@endphp

<section class="why-showcase" aria-labelledby="why-showcase-title">
    <div class="container">
        <div class="why-showcase__heading">
            <div class="why-showcase__intro">
                <span class="why-showcase__eyebrow">Why choose us</span>
                <h2 id="why-showcase-title">{{ $settings['why_section_title'] ?? 'Why Choose Us' }}</h2>
                @if (filled($settings['why_section_description'] ?? null))
                    <p>{{ $settings['why_section_description'] }}</p>
                @elseif (filled($settings['offer_section_description'] ?? null))
                    <p>{{ $settings['offer_section_description'] }}</p>
                @endif
            </div>

            @if ($whyShowcaseProvider && filled($whyShowcaseProviderName) && $whyShowcaseReviewRating !== null)
            @if (filled($whyShowcaseReviewUrl))
                <a class="why-showcase__rating" href="{{ $whyShowcaseReviewUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $whyShowcaseProviderName }} rating {{ $whyShowcaseReviewRating }} out of 5">
            @else
                <div class="why-showcase__rating" role="group" aria-label="{{ $whyShowcaseProviderName }} rating {{ $whyShowcaseReviewRating }} out of 5">
            @endif
                <strong>{{ $whyShowcaseReviewRating }}</strong>
                <span class="why-showcase__rating-divider" aria-hidden="true"></span>
                <span class="why-showcase__rating-copy">
                    <span class="why-showcase__rating-brand">
                        @include('partials.review-provider-mark', [
                            'provider' => $whyShowcaseProvider,
                            'providerName' => $whyShowcaseProviderName,
                            'customLogo' => $settings['review_provider_logo'] ?? '',
                            'legacyTripadvisorLogo' => $settings['tripadvisor_logo'] ?? '',
                            'rating' => $whyShowcaseReviewRating,
                        ])
                    </span>
                    <small>{{ $whyShowcaseProviderName }} reviews</small>
                </span>
            @if (filled($whyShowcaseReviewUrl))</a>@else</div>@endif
            @endif
        </div>

        <div class="why-showcase__banner {{ $whyShowcaseMediaType === 'video' ? 'why-showcase__banner--video' : '' }}">
            @include('partials.why-choose-us-media', [
                'mediaType' => $whyShowcaseMediaType,
                'videoUrl' => $settings['why_video_url'] ?? '',
                'imageUrl' => $whyShowcaseImage,
                'title' => $settings['why_video_heading'] ?? config('app.name'),
                'imageClass' => 'why-showcase__image',
                'videoClass' => 'why-showcase__video',
                'width' => 1600,
                'height' => 760,
            ])
            <div class="why-showcase__scrim" aria-hidden="true"></div>

            <div class="why-showcase__banner-content {{ $whyShowcaseMediaType === 'video' ? 'why-showcase__banner-content--video' : '' }}">
                <div class="why-showcase__banner-copy">
                    @if (filled($settings['why_banner_badge'] ?? null))
                        <div class="why-showcase__status">
                            <span aria-hidden="true"></span>
                            {{ $settings['why_banner_badge'] }}
                        </div>
                    @endif
                    @if (filled($settings['why_banner_heading'] ?? null))
                        <h3>{{ $settings['why_banner_heading'] }}</h3>
                    @endif
                    <div class="why-showcase__actions">
                        @if (filled($settings['why_banner_cta_primary_text'] ?? null) && filled($settings['why_banner_cta_primary_link'] ?? null))
                            <a class="why-showcase__primary" href="{{ $settings['why_banner_cta_primary_link'] }}">
                                {{ $settings['why_banner_cta_primary_text'] }}
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        @endif
                        @if (filled($settings['why_banner_cta_secondary_text'] ?? null) && filled($settings['why_banner_cta_secondary_link'] ?? null))
                            <a class="why-showcase__secondary" href="{{ $settings['why_banner_cta_secondary_link'] }}">
                                {{ $settings['why_banner_cta_secondary_text'] }}
                            </a>
                        @endif
                    </div>
                </div>

                @if (filled($whyShowcasePhone))
                    <a class="why-showcase__hotline" href="tel:{{ preg_replace('/[^0-9+]/', '', $whyShowcasePhone) }}">
                        <span class="why-showcase__hotline-icon" aria-hidden="true"><i class="bi bi-telephone-fill"></i></span>
                        <span class="why-showcase__hotline-copy">
                            @if (filled($settings['why_help_text'] ?? null))<small>{{ $settings['why_help_text'] }}</small>@endif
                            <strong>{{ $whyShowcasePhone }}</strong>
                        </span>
                        <i class="bi bi-arrow-up-right why-showcase__hotline-arrow" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        </div>

        @if (count($whyShowcaseFeatures) > 0)
            <ol class="why-showcase__features">
                @foreach ($whyShowcaseFeatures as [$title, $description, $icon])
                    @php($whyShowcaseIconUrl = s3_asset($icon))
                    @php($whyShowcaseIconDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($whyShowcaseIconUrl))
                    <li>
                        <span class="why-showcase__feature-icon"><img src="{{ $whyShowcaseIconUrl }}" @if ($whyShowcaseIconDimensions) width="{{ $whyShowcaseIconDimensions['width'] }}" height="{{ $whyShowcaseIconDimensions['height'] }}" @endif alt="" loading="lazy"></span>
                        <div>
                            @if (filled($title))<h3>{{ $title }}</h3>@endif
                            @if (filled($description))
                                <p>{{ $description }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>
