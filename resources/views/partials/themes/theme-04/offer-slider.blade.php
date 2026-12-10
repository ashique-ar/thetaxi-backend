<section class="t4-offers home4-offer-slider-section" aria-label="Current offers">
    <div class="container">
        <div class="swiper home4-offer-slider t4-offers__slider">
            <div class="swiper-wrapper">
                @foreach ($offerSlides as $slide)
                    <div class="swiper-slide">
                        <a href="{{ $slide['url'] }}" aria-label="View offer {{ $loop->iteration }}">
                            <img src="{{ s3_asset($slide['image']) }}" alt="Vehicle hire special offer" width="1600" height="620" loading="lazy">
                            <span aria-hidden="true"><i class="bi bi-arrow-right"></i></span>
                        </a>
                    </div>
                @endforeach
            </div>
            @if ($offerSlides->count() > 1)
                <div class="swiper-pagination2 paginations two" aria-label="Offer pages"></div>
            @endif
        </div>
    </div>
</section>
