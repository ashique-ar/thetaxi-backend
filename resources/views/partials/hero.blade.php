@php($heroSlides = $heroSlides ?? get_hero_slides($settings))
<section class="home4-banner-section shared-hero-slider" aria-label="Homepage banner" aria-roledescription="carousel">
    @if (($christmasEffectsEnabled ?? false) && get_active_theme() === 'default')
        @include('partials.seasonal-accent', ['type' => 't1-hero'])
    @endif
    <div class="swiper shared-hero-swiper">
        <div class="swiper-wrapper">
            @foreach ($heroSlides as $index => $slide)
                <div class="swiper-slide banner-video-area" role="group" aria-roledescription="slide" aria-label="{{ ($index + 1) . ' of ' . count($heroSlides) }}">
                    @include('partials.hero-media', compact('slide', 'index'))
                    <div class="banner-content-wrap">
                        <div class="container banner-content">
                            <div>@include('partials.hero-copy', compact('slide', 'index'))</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @if (count($heroSlides) > 1)
            <div class="shared-hero-controls" role="group" aria-label="Banner controls">
                <div class="shared-hero-pagination" aria-label="Banner slides"></div>
                <button class="shared-hero-rotation-toggle" type="button" data-hero-toggle aria-label="Pause automatic slide rotation">
                    <i class="bi bi-pause-fill" aria-hidden="true"></i>
                </button>
            </div>
        @endif
    </div>
</section>
