@php
    $theme04Proofs = [
        [$settings['why_feature_1'] ?? '', $settings['why_feature_icon_1'] ?? 'assets/img/home3/icon/destination-feature-icon1.svg', $settings['why_feature_description_1'] ?? ''],
        [$settings['why_feature_2'] ?? '', $settings['why_feature_icon_2'] ?? 'assets/img/home3/icon/destination-feature-icon2.svg', $settings['why_feature_description_2'] ?? ''],
        [$settings['why_feature_3'] ?? '', $settings['why_feature_icon_3'] ?? 'assets/img/home3/icon/destination-feature-icon3.svg', $settings['why_feature_description_3'] ?? ''],
        [$settings['why_feature_4'] ?? '', $settings['why_feature_icon_4'] ?? 'assets/img/home3/icon/destination-feature-icon4.svg', $settings['why_feature_description_4'] ?? ''],
    ];
    $theme04Proofs = array_values(array_filter($theme04Proofs, static fn (array $proof): bool => filled($proof[0]) || filled($proof[2])));
    $theme04VideoImage = filled($settings['why_video_image'] ?? null)
        ? s3_asset($settings['why_video_image'])
        : asset('assets/img/home4/why-choose-video-img.jpg');
    $theme04Phone = $settings['company_phone'] ?? '';
    $theme04MediaType = $settings['why_media_type'] ?? 'image';
    $theme04Provider = in_array($settings['review_provider'] ?? '', ['tripadvisor', 'google', 'trustpilot', 'facebook', 'custom'], true)
        ? $settings['review_provider']
        : null;
    $theme04ProviderNames = ['tripadvisor' => 'Tripadvisor', 'google' => 'Google', 'trustpilot' => 'Trustpilot', 'facebook' => 'Facebook'];
    $theme04ProviderName = $theme04Provider === 'custom'
        ? trim((string) ($settings['review_provider_name'] ?? ''))
        : ($theme04Provider ? $theme04ProviderNames[$theme04Provider] : '');
    $theme04ReviewRating = is_numeric($settings['tripadvisor_review'] ?? null) ? min(5, max(0, (float) $settings['tripadvisor_review'])) : null;
    $theme04ReviewUrl = $settings['review_provider_url'] ?? '';
@endphp

<section class="t4-proof" aria-labelledby="t4-proof-title">
    <div class="container">
        <div class="t4-proof__shell">
            <div class="t4-proof__panel">
                <div class="t4-proof__intro">
                    <div class="t4-proof__copy">
                        <span class="t4-kicker">Why choose us</span>
                        <h2 id="t4-proof-title">{{ $settings['why_section_title'] ?? 'Why Choose Us' }}</h2>
                        @if (filled($settings['why_section_description'] ?? null))<p>{{ $settings['why_section_description'] }}</p>@elseif (filled($settings['offer_section_description'] ?? null))<p>{{ $settings['offer_section_description'] }}</p>@endif
                    </div>

                    <div class="t4-proof__actions">
                        @if ($theme04Provider && filled($theme04ProviderName) && $theme04ReviewRating !== null)
                        <div class="t4-proof__review">
                            @if (filled($theme04ReviewUrl))
                                <a href="{{ $theme04ReviewUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $theme04ProviderName }} rating {{ $theme04ReviewRating }} out of 5">
                            @else
                                <div role="group" aria-label="{{ $theme04ProviderName }} rating {{ $theme04ReviewRating }} out of 5">
                            @endif
                                <strong>{{ $theme04ReviewRating }}</strong>
                                <span class="t4-proof__review-details">
                                    <span class="t4-proof__review-provider">
                                        @include('partials.review-provider-mark', [
                                            'provider' => $theme04Provider,
                                            'providerName' => $theme04ProviderName,
                                            'customLogo' => $settings['review_provider_logo'] ?? '',
                                            'legacyTripadvisorLogo' => $settings['tripadvisor_logo'] ?? '',
                                            'rating' => $theme04ReviewRating,
                                        ])
                                    </span>
                                    <small class="t4-proof__review-caption">Reviews</small>
                                </span>
                                @if (filled($theme04ReviewUrl))
                                    <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                                @endif
                            @if (filled($theme04ReviewUrl))</a>@else</div>@endif
                        </div>
                        @endif

                        <div class="t4-proof__cta">
                            @if (filled($settings['why_banner_cta_primary_text'] ?? null) && filled($settings['why_banner_cta_primary_link'] ?? null))
                                <a class="t4-proof__button" href="{{ $settings['why_banner_cta_primary_link'] }}">
                                    <span>{{ $settings['why_banner_cta_primary_text'] }}</span>
                                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            @endif
                            @if (filled($settings['why_banner_cta_secondary_text'] ?? null) && filled($settings['why_banner_cta_secondary_link'] ?? null))
                                <a class="t4-proof__text-link" href="{{ $settings['why_banner_cta_secondary_link'] }}">
                                    {{ $settings['why_banner_cta_secondary_text'] }}
                                </a>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="t4-proof__media">
                    @include('partials.why-choose-us-media', [
                        'mediaType' => $theme04MediaType,
                        'videoUrl' => $settings['why_video_url'] ?? '',
                        'imageUrl' => $theme04VideoImage,
                        'title' => $settings['why_video_heading'] ?? config('app.name'),
                        'imageClass' => 't4-proof__image',
                        'videoClass' => 't4-proof__video',
                        'width' => 1600,
                        'height' => 1080,
                    ])
                    @if ($theme04MediaType !== 'video')
                        <div class="t4-proof__scrim" aria-hidden="true"></div>
                        <div class="t4-proof__badge">
                            <span class="t4-proof__badge-dot" aria-hidden="true"></span>
                            <strong>{{ $settings['company_name'] ?? config('app.name') }}</strong>
                            @if (filled($settings['why_video_heading'] ?? null))<span>{{ $settings['why_video_heading'] }}</span>@endif
                        </div>
                    @endif
                </div>
            </div>

            @if (count($theme04Proofs) > 0)<ol class="t4-proof__features">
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
            </ol>@endif

            <div class="t4-proof__help">
                <div class="t4-proof__help-copy">
                    <span class="t4-proof__help-icon" aria-hidden="true"><i class="bi bi-headset"></i></span>
                    <div>
                        @if (filled($settings['why_help_text'] ?? null))<strong>{{ $settings['why_help_text'] }}</strong>@endif
                    </div>
                </div>
                <div class="t4-proof__help-actions">
                    @if (filled($theme04Phone))
                        <a class="t4-proof__phone" href="tel:{{ preg_replace('/[^0-9+]/', '', $theme04Phone) }}">
                            <i class="bi bi-telephone" aria-hidden="true"></i>
                            {{ $theme04Phone }}
                        </a>
                    @endif
                    @if (filled($settings['why_help_cta_text'] ?? null) && filled($settings['why_help_cta_link'] ?? null))
                        <a class="t4-proof__contact" href="{{ $settings['why_help_cta_link'] }}">{{ $settings['why_help_cta_text'] }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
