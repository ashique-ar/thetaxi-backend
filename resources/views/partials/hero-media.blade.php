@if ($slide['type'] === 'video')
    <video class="shared-hero-slide__media" muted loop playsinline preload="{{ $index === 0 ? 'metadata' : 'none' }}"
        @if (!empty($slide['poster'])) poster="{{ s3_asset($slide['poster']) }}" @endif
        aria-label="{{ $slide['alt'] }}">
        <source src="{{ s3_asset($slide['video']) }}">
    </video>
@else
    @php
        $responsiveImages = app(\App\Services\ResponsiveMediaVariantService::class);
        $desktopSrcset = $responsiveImages->srcset($slide['desktop']);
        $mobileSrcset = !empty($slide['mobile']) ? $responsiveImages->srcset($slide['mobile']) : null;
    @endphp
    <picture>
        @if (!empty($slide['mobile']))
            <source media="(max-width: 767px)" srcset="{{ $mobileSrcset ?: s3_asset($slide['mobile']) }}" sizes="100vw">
        @endif
        <img class="shared-hero-slide__media" src="{{ s3_asset($slide['desktop']) }}"
            @if ($desktopSrcset) srcset="{{ $desktopSrcset }}" sizes="100vw" @endif
            alt="{{ $slide['alt'] }}" width="1920" height="1080"
            loading="{{ $index === 0 ? 'eager' : 'lazy' }}"
            @if ($index === 0) fetchpriority="high" @endif>
    </picture>
@endif
