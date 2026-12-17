@if ($slide['type'] === 'video')
    <video class="shared-hero-slide__media" muted loop playsinline preload="{{ $index === 0 ? 'metadata' : 'none' }}"
        @if (!empty($slide['poster'])) @if ($index === 0) poster="{{ s3_asset($slide['poster']) }}" @else data-hero-poster="{{ s3_asset($slide['poster']) }}" @endif @endif
        aria-label="{{ $slide['alt'] }}">
        <source @if ($index === 0) src="{{ s3_asset($slide['video']) }}" @else data-hero-src="{{ s3_asset($slide['video']) }}" @endif>
    </video>
@else
    @php
        $responsiveImages = app(\App\Services\ResponsiveMediaVariantService::class);
        $desktopSrcset = $responsiveImages->srcset($slide['desktop']);
        $mobileSrcset = !empty($slide['mobile']) ? $responsiveImages->srcset($slide['mobile']) : null;
        $desktopDimensions = $responsiveImages->dimensions($slide['desktop']);
    @endphp
    <picture>
        @if (!empty($slide['mobile']))
            <source media="(max-width: 767px)"
                @if ($index === 0) srcset="{{ $mobileSrcset ?: s3_asset($slide['mobile']) }}" sizes="100vw"
                @else data-hero-srcset="{{ $mobileSrcset ?: s3_asset($slide['mobile']) }}" data-hero-sizes="100vw" @endif>
        @endif
        <img class="shared-hero-slide__media"
            @if ($index === 0) src="{{ s3_asset($slide['desktop']) }}"
                @if ($desktopSrcset) srcset="{{ $desktopSrcset }}" sizes="100vw" @endif
            @else data-hero-src="{{ s3_asset($slide['desktop']) }}"
                @if ($desktopSrcset) data-hero-srcset="{{ $desktopSrcset }}" data-hero-sizes="100vw" @endif
            @endif
            alt="{{ $slide['alt'] }}"
            @if ($desktopDimensions) width="{{ $desktopDimensions['width'] }}" height="{{ $desktopDimensions['height'] }}" @endif
            loading="{{ $index === 0 ? 'eager' : 'lazy' }}"
            @if ($index === 0) fetchpriority="high" @endif>
    </picture>
@endif
