<section class="t3-partner-register partner-section" aria-labelledby="t3-partner-title">
    <div class="container">
        <div class="t3-partner-register__heading">
            <span class="t3-kicker">Trusted connections</span>
            <h2 id="t3-partner-title">{{ $settings['partner_section_title'] ?? 'Trusted by Our Partners' }}</h2>
        </div>

        <div class="t3-partner-register__rail marquee">
            <div class="t3-partner-register__items marquee__group">
                @foreach ($partners as $partner)
                    <a href="{{ $partner->link ?? '#' }}" class="t3-partner-register__item">
                        <span aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        @php($partnerLogo = $partner->thumbnail ?: ($partner->featured_image ?? null) ?: ($settings['partner_logo_' . (($loop->index % 6) + 1)] ?? $settings['partner_logo_1'] ?? null))
                        @if ($partnerLogo)<img
                            src="{{ s3_asset($partnerLogo) }}"
                            alt="{{ $partner->title }}"
                            loading="lazy">
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</section>
