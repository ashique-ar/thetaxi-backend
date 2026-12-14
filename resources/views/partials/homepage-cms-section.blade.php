<section class="home-cms-section home-cms-section--{{ $section['layout'] }}" aria-labelledby="home-cms-title-{{ $sectionIndex }}">
    <div class="container">
        @if ($section['layout'] !== 'banner')
            <div class="home-cms-section__head">
                <div>
                    @if ($section['eyebrow']) <span class="home-cms-section__eyebrow">{{ $section['eyebrow'] }}</span> @endif
                    <h2 id="home-cms-title-{{ $sectionIndex }}">{{ $section['title'] }}</h2>
                    @if ($section['description']) <p>{{ $section['description'] }}</p> @endif
                </div>
                <a href="{{ route('cms.index', ['contentType' => $section['type']->slug]) }}" class="home-cms-section__all">{{ $section['link_text'] }} <span aria-hidden="true">→</span></a>
            </div>
        @endif

        @if ($section['layout'] === 'features')
            <div class="home-cms-section__features">
                @foreach ($section['items'] as $item)
                    <a href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $item->slug]) }}" class="home-cms-section__feature">
                        @if ($item->thumbnail) <img src="{{ s3_asset($item->thumbnail) }}" @if ($imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($item->thumbnail))) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $item->title }}" loading="lazy"> @endif
                        <span><strong>{{ $item->title }}</strong>@if ($item->excerpt)<small>{{ $item->excerpt }}</small>@endif</span>
                    </a>
                @endforeach
            </div>
        @elseif ($section['layout'] === 'banner')
            @php($lead = $section['items']->first())
            <div class="home-cms-section__banner" @if ($lead->featured_image || $lead->thumbnail) style="--cms-banner-image: url('{{ s3_asset($lead->featured_image ?: $lead->thumbnail) }}')" @endif>
                <div class="home-cms-section__banner-content">
                    @if ($section['eyebrow']) <span class="home-cms-section__eyebrow">{{ $section['eyebrow'] }}</span> @endif
                    <h2 id="home-cms-title-{{ $sectionIndex }}">{{ $section['title'] }}</h2>
                    <p>{{ $section['description'] ?: ($lead->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($lead->body ?? ''), 180)) }}</p>
                    <a href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $lead->slug]) }}">{{ $section['link_text'] }} <span aria-hidden="true">→</span></a>
                </div>
                @if ($section['items']->count() > 1)
                    <ul class="home-cms-section__banner-points">
                        @foreach ($section['items']->skip(1) as $item)
                            <li>@if ($item->thumbnail)<img src="{{ s3_asset($item->thumbnail) }}" @if ($imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($item->thumbnail))) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $item->title }}" loading="lazy">@endif <a href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $item->slug]) }}">{{ $item->title }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @elseif ($section['layout'] === 'testimonials')
            <div class="home-cms-section__reviews">
                @foreach ($section['items'] as $item)
                    <article class="home-cms-section__review">
                        @if ($item->thumbnail)<img src="{{ s3_asset($item->thumbnail) }}" @if ($imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($item->thumbnail))) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $item->title }}" loading="lazy">@endif
                        <div>
                            @php
                            $itemRating = is_numeric($item->rating ?? null) ? (float) $item->rating : null;
                            $itemRating = $itemRating !== null && $itemRating >= 1 && $itemRating <= 5 ? $itemRating : null;
                            @endphp
                            @if ($itemRating !== null && $itemRating >= 1 && $itemRating <= 5)
                                <span class="home-cms-section__stars" aria-label="{{ number_format($itemRating, 1) }} out of 5 stars">@for ($star = 1; $star <= floor($itemRating); $star++)★@endfor</span>
                                <small>{{ number_format($itemRating, 1) }} / 5</small>
                            @endif
                            <p>{{ $item->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($item->body ?? ''), 180) }}</p>
                            <strong>{{ $item->author ?: $item->title }}</strong>@if ($item->location)<small> | {{ $item->location }}</small>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        @elseif ($section['layout'] === 'logos')
            <div class="home-cms-section__logos">
                @foreach ($section['items'] as $item)
                    @if ($item->thumbnail || $item->featured_image)
                        <a href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $item->slug]) }}"><img src="{{ s3_asset($item->thumbnail ?: $item->featured_image) }}" @if ($imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($item->thumbnail ?: $item->featured_image))) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif alt="{{ $item->title }}" loading="lazy"></a>
                    @endif
                @endforeach
            </div>
        @else
            <div class="home-cms-section__grid">
                @foreach ($section['items'] as $item)
                    <article class="home-cms-section__card">
                        <a class="home-cms-section__image" href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $item->slug]) }}">
                            <img src="{{ s3_asset($item->thumbnail ?: ($item->featured_image ?: ($settings['cms_content_placeholder_image'] ?? ''))) ?: asset('assets/img/default-blog.jpg') }}"
                                @if ($responsiveSrcset = app(\App\Services\ResponsiveMediaVariantService::class)->srcset(s3_asset($item->thumbnail ?: $item->featured_image)))
                                    srcset="{{ $responsiveSrcset }}" sizes="(max-width: 767px) 100vw, 520px"
                                @endif
                                @if ($imageDimensions = app(\App\Services\ResponsiveMediaVariantService::class)->dimensions(s3_asset($item->thumbnail ?: ($item->featured_image ?: ($settings['cms_content_placeholder_image'] ?? ''))))) width="{{ $imageDimensions['width'] }}" height="{{ $imageDimensions['height'] }}" @endif
                                alt="{{ $item->title }}" loading="lazy">
                            @if ($item->category)<span class="home-cms-section__badge">{{ $item->category }}</span>@endif
                            <span class="home-cms-section__image-title">{{ $item->title }}</span>
                        </a>
                        <div class="home-cms-section__body">
                            @if ($item->location)<span class="home-cms-section__route">{{ $item->location }}</span>@endif
                            @if ($item->excerpt || $item->body)<p>{{ \Illuminate\Support\Str::limit(trim(strip_tags(html_entity_decode($item->excerpt ?: $item->body, ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 110) }}</p>@endif
                            <div class="home-cms-section__card-footer">
                                <span>{{ $item->price ? (($item->price_currency ?? 'USD') . ' ' . number_format(floor(max(0, $item->price)), 0)) : '' }}</span>
                                <a class="home-cms-section__more" href="{{ route('cms.show', ['contentType' => $section['type']->slug, 'content' => $item->slug]) }}">View details <span aria-hidden="true">→</span></a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
