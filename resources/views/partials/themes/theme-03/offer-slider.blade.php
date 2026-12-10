<section class="t3-campaigns home4-offer-slider-section" aria-label="Current offers">
    <div class="container">
        <div class="t3-campaigns__frame">
            <div class="swiper home4-offer-slider">
                <div class="swiper-wrapper">
                    @foreach ($offerSlides as $slide)
                        <div class="swiper-slide">
                            <a href="{{ $slide['url'] }}" aria-label="View offer {{ $loop->iteration }}">
                                <img src="{{ s3_asset($slide['image']) }}" alt="" width="1600" height="620" loading="lazy">
                                <span class="t3-campaigns__action" aria-hidden="true"><i class="bi bi-arrow-up-right"></i></span>
                            </a>
                        </div>
                    @endforeach
                </div>
                @if ($offerSlides->count() > 1)
                    <div class="t3-campaigns__pagination swiper-pagination2 paginations two" aria-label="Offer pages"></div>
                @endif
            </div>
        </div>
    </div>
</section>
