@php
    $theme04Proofs = [
        [$settings['why_feature_1'] ?? 'Local expertise and curated trips', $settings['why_feature_icon_1'] ?? 'assets/img/home3/icon/destination-feature-icon1.svg', $settings['why_feature_description_1'] ?? ''],
        [$settings['why_feature_2'] ?? '24/7 booking support', $settings['why_feature_icon_2'] ?? 'assets/img/home3/icon/destination-feature-icon2.svg', $settings['why_feature_description_2'] ?? ''],
        [$settings['why_feature_3'] ?? 'Licensed, professional drivers', $settings['why_feature_icon_3'] ?? 'assets/img/home3/icon/destination-feature-icon3.svg', $settings['why_feature_description_3'] ?? ''],
        [$settings['why_feature_4'] ?? 'Comfortable, reliable journeys', $settings['why_feature_icon_4'] ?? 'assets/img/home3/icon/destination-feature-icon4.svg', $settings['why_feature_description_4'] ?? ''],
    ];
    $theme04VideoImage = filled($settings['why_video_image'] ?? null)
        ? s3_asset($settings['why_video_image'])
        : asset('assets/img/home4/why-choose-video-img.jpg');
    $theme04Phone = $settings['company_phone'] ?? '';
    $theme04MediaType = $settings['why_media_type'] ?? 'image';
    $theme04RatingLogoUrl = s3_asset($settings['tripadvisor_logo'] ?? 'assets/img/home1/icon/tripadvisor-logo.svg');
    $theme04RatingStarsUrl = s3_asset($settings['tripadvisor_stars'] ?? 'assets/img/home1/icon/tripadvisor-start.svg');
    $theme04RatingLogoDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($theme04RatingLogoUrl);
    $theme04RatingStarsDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($theme04RatingStarsUrl);
@endphp

<section class="t4-proof" aria-labelledby="t4-proof-title">
    <div class="container">
        <div class="t4-proof__shell">
            <div class="t4-proof__panel">
                <div class="t4-proof__intro">
                    <div class="t4-proof__copy">
                        <span class="t4-kicker">Why choose us</span>
                        <h2 id="t4-proof-title">{{ $settings['why_section_title'] ?? 'Why Choose Us' }}</h2>
                        <p>{{ $settings['why_section_description'] ?? $settings['offer_section_description'] ?? 'Reliable rides, professional drivers, and flexible service to help you travel with confidence.' }}</p>
                    </div>

                    <div class="t4-proof__actions">
                        <div class="t4-proof__review">
                            <a href="https://www.tripadvisor.com/" aria-label="Tripadvisor rating {{ $settings['tripadvisor_review'] ?? '4.5' }} out of 5">
                                <strong>{{ $settings['tripadvisor_review'] ?? '4.5' }}</strong>
                                <span class="t4-proof__review-details">
                                    <span class="t4-proof__review-brand">
                                        <img src="{{ $theme04RatingLogoUrl }}" @if ($theme04RatingLogoDimensions) width="{{ $theme04RatingLogoDimensions['width'] }}" height="{{ $theme04RatingLogoDimensions['height'] }}" @endif alt="Tripadvisor">
                                        <small>Traveler reviews</small>
                                    </span>
                                    <img class="t4-proof__review-stars" src="{{ $theme04RatingStarsUrl }}" @if ($theme04RatingStarsDimensions) width="{{ $theme04RatingStarsDimensions['width'] }}" height="{{ $theme04RatingStarsDimensions['height'] }}" @endif alt="">
                                </span>
                                <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                            </a>
                        </div>

                        <div class="t4-proof__cta">
                            <a class="t4-proof__button" href="{{ route('cms.index', ['contentType' => 'ride_now']) }}">
                                <span>{{ $settings['vehicles_view_all_text'] ?? 'Browse our vehicles' }}</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                            <a class="t4-proof__text-link" href="{{ route('cms.index', ['contentType' => 'services']) }}">
                                {{ $settings['services_view_all_text'] ?? 'Explore our services' }}
                            </a>
                        </div>
                    </div>
                </div>

                <div class="t4-proof__media">
                    @include('partials.why-choose-us-media', [
                        'mediaType' => $theme04MediaType,
                        'videoUrl' => $settings['why_video_url'] ?? '',
                        'imageUrl' => $theme04VideoImage,
                        'title' => $settings['why_video_heading'] ?? 'Casons vehicle hire and chauffeur services',
                        'imageClass' => 't4-proof__image',
                        'videoClass' => 't4-proof__video',
                        'width' => 1600,
                        'height' => 1080,
                    ])
                    @if ($theme04MediaType !== 'video')
                        <div class="t4-proof__scrim" aria-hidden="true"></div>
                        <div class="t4-proof__badge">
                            <span class="t4-proof__badge-dot" aria-hidden="true"></span>
                            <strong>{{ $settings['company_name'] ?? 'Casons Rent A Car' }}</strong>
                            <span>{{ $settings['why_video_heading'] ?? 'Vehicle hire and chauffeur services' }}</span>
                        </div>
                    @endif
                </div>
            </div>

            <ol class="t4-proof__features">
                @foreach ($theme04Proofs as [$label, $icon, $description])
                    @php($theme04IconUrl = s3_asset($icon))
                    @php($theme04IconDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions($theme04IconUrl))
                    <li>
                        <span class="t4-proof__feature-icon"><img src="{{ $theme04IconUrl }}" @if ($theme04IconDimensions) width="{{ $theme04IconDimensions['width'] }}" height="{{ $theme04IconDimensions['height'] }}" @endif alt="" loading="lazy"></span>
                        <div>
                            <h3>{{ $label }}</h3>
                            @if (filled($description))
                                <p>{{ $description }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>

            <div class="t4-proof__help">
                <div class="t4-proof__help-copy">
                    <span class="t4-proof__help-icon" aria-hidden="true"><i class="bi bi-headset"></i></span>
                    <div>
                        <strong>{{ $settings['why_help_text'] ?? 'Need help? Our transport team is ready to assist.' }}</strong>
                    </div>
                </div>
                <div class="t4-proof__help-actions">
                    @if (filled($theme04Phone))
                        <a class="t4-proof__phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $theme04Phone) }}">
                            <i class="bi bi-telephone" aria-hidden="true"></i>
                            {{ $theme04Phone }}
                        </a>
                    @endif
                    <a class="t4-proof__contact" href="{{ route('contact') }}">Request a callback <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>
