@php
    $heroSlides = $heroSlides ?? get_hero_slides($settings);
    $slideCount = count($heroSlides);
    $firstSlide = $heroSlides[0] ?? null;
    $firstHighlight = $firstSlide ? $firstSlide['caption'] : '';
    $firstMeta = $firstSlide ? $firstSlide['locationLabel'] : '';
    $heroStyles = $settings['hero_display_styles'] ?? [];
    $heroStyles = is_string($heroStyles) ? json_decode($heroStyles, true) : $heroStyles;
    $heroAppearance = is_array($heroStyles) ? ($heroStyles['theme-04'] ?? 'overlay') : 'overlay';
@endphp

<section class="t4-hero{{ $heroAppearance === 'light' ? ' t4-hero--light' : '' }}" aria-label="Homepage highlights" aria-roledescription="carousel">
    @if ($christmasEffectsEnabled ?? false)
        @include('partials.seasonal-accent', ['type' => 't4-hero'])
    @endif
    <div class="t4-hero__media shared-hero-slider">
        <div class="swiper shared-hero-swiper">
            @if ($slideCount > 1)
                <button class="t4-hero__prev" type="button" aria-label="Previous slide"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                <button class="t4-hero__next" type="button" aria-label="Next slide"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            @endif
            <div class="swiper-wrapper">
                @foreach ($heroSlides as $index => $slide)
                    <div class="swiper-slide"
                         role="group"
                         aria-roledescription="slide"
                         aria-label="{{ ($index + 1) . ' of ' . $slideCount }}"
                         data-slide-highlight="{{ $slide['caption'] }}"
                         data-slide-meta="{{ $slide['locationLabel'] }}">
                        @include('partials.hero-media', compact('slide', 'index'))
                        <div class="container t4-hero__frame">
                            <div class="t4-hero__copy">
                                @include('partials.hero-copy', ['slide' => $slide, 'index' => $index, 'hideBarMeta' => $slideCount > 1])
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="visually-hidden" role="status" aria-live="polite" data-hero-status></p>
            @if ($slideCount > 1)
                <div class="shared-hero-bar">
                    <div class="shared-hero-bar__inner">
                        <div class="shared-hero-bar__highlight" data-hero-highlight-wrap @if ($firstHighlight === '') hidden @endif>
                            <span class="shared-hero-bar__dot" aria-hidden="true"></span>
                            <span class="shared-hero-bar__label">Slide Highlight:</span>
                            <span class="shared-hero-bar__text" data-hero-highlight>{{ $firstHighlight }}</span>
                        </div>
                        <div class="shared-hero-bar__meta" data-hero-meta-wrap @if ($firstMeta === '') hidden @endif>
                            <i class="bi bi-check2" aria-hidden="true"></i>
                            <span data-hero-meta>{{ $firstMeta }}</span>
                        </div>
                        <div class="shared-hero-bar__controls">
                            <button class="shared-hero-bar__arrow" type="button" data-hero-prev aria-label="Previous slide">
                                <i class="bi bi-chevron-left" aria-hidden="true"></i>
                            </button>
                            <div class="shared-hero-pagination" aria-label="Banner slides"></div>
                            <button class="shared-hero-bar__arrow" type="button" data-hero-next aria-label="Next slide">
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                            <button class="shared-hero-bar__arrow" type="button" data-hero-toggle aria-label="Pause automatic slide rotation">
                                <i class="bi bi-pause-fill" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</section>
