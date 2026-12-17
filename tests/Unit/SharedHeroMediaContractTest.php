<?php

require_once dirname(__DIR__, 2) . '/app/Helpers/theme_helpers.php';

beforeEach(function () {
    $themeSettings = Mockery::mock(App\Services\WebsiteSettingsService::class);
    $themeSettings->shouldReceive('get')
        ->with('active_theme', 'default')
        ->andReturn('default')
        ->byDefault();
    app()->instance(App\Services\WebsiteSettingsService::class, $themeSettings);
});

it('exposes existing public hero uploads in homepage settings', function (array $stored, array $expected) {
    $service = Mockery::mock(App\Services\WebsiteSettingsService::class)->makePartial();
    $service->shouldReceive('getMultiple')->once()->andReturn($stored);

    $settings = $service->getHomepageSettings();
    expect($settings['hero_slides'][0])->toMatchArray($expected)
        ->and(get_hero_slides($settings)[0])->toMatchArray($expected);
})->with([
    'legacy banner image' => [['hero_slides' => null, 'banner_image' => 'uploaded.jpg'], ['type' => 'image', 'desktop' => 'uploaded.jpg']],
    'legacy banner video' => [['banner_video' => 'uploaded.mp4', 'banner_image' => 'poster.jpg'], ['type' => 'video', 'video' => 'uploaded.mp4', 'poster' => 'poster.jpg']],
    'legacy slider takes precedence' => [[
        'theme_02_slider_images' => '[{"image":"desktop.jpg","mobile_image":"mobile.jpg"}]',
        'banner_video' => 'older.mp4', 'banner_image' => 'older.jpg',
    ], ['type' => 'image', 'desktop' => 'desktop.jpg', 'mobile' => 'mobile.jpg']],
    'invalid shared JSON uses legacy media' => [['hero_slides' => '{', 'banner_image' => 'uploaded.jpg'], ['type' => 'image', 'desktop' => 'uploaded.jpg']],
]);

it('keeps saved removals authoritative over legacy uploads', function ($saved) {
    $stored = [
        'hero_slides' => $saved,
        'theme_02_slider_images' => '[{"desktop":"old-slider.jpg"}]',
        'banner_video' => 'old.mp4', 'banner_image' => 'old.jpg',
    ];
    $service = Mockery::mock(App\Services\WebsiteSettingsService::class)->makePartial();
    $service->shouldReceive('getMultiple')->once()->andReturn($stored);

    $settings = $service->getHomepageSettings();
    expect($settings['hero_slides'])->toBe($saved)
        ->and(get_hero_slides($settings))->toBe([]);
})->with([
    'empty array' => [[]],
    'empty JSON array' => ['[]'],
    'cleared last image' => ['[{"type":"image","desktop":"","video":""}]'],
    'cleared last video' => ['[{"type":"video","video":null}]'],
]);

it('normalizes mixed image and video slides with backward-compatible fallbacks', function () {
    $slides = get_hero_slides([
        'banner_heading' => 'Journeys',
        'hero_slides' => json_encode([
            ['type' => 'image', 'desktop' => 'desktop.jpg', 'mobile' => 'mobile.jpg', 'heading' => 'Airport arrivals', 'subheading' => 'Meet and greet'],
            ['type' => 'video', 'video' => 'hero.mp4', 'poster' => 'poster.jpg'],
        ]),
    ]);

    expect($slides)->toHaveCount(2)
        ->and($slides[0]['type'])->toBe('image')
        ->and($slides[0]['mobile'])->toBe('mobile.jpg')
        ->and($slides[0]['heading'])->toBe('Airport arrivals')
        ->and($slides[0]['subheading'])->toBe('Meet and greet')
        ->and($slides[1]['type'])->toBe('video')
        ->and($slides[1]['poster'])->toBe('poster.jpg');

    expect(get_hero_slides(['banner_video' => 'legacy.mp4', 'banner_image' => 'legacy.jpg'])[0])
        ->toMatchArray(['type' => 'video', 'video' => 'legacy.mp4', 'poster' => 'legacy.jpg']);
    expect(get_hero_slides(['banner_image' => 'single.jpg'])[0])
        ->toMatchArray(['type' => 'image', 'desktop' => 'single.jpg']);
});

it('keeps theme 04 text attached to each managed slide', function () {
    $source = file_get_contents(dirname(__DIR__, 2) . '/resources/views/partials/hero-copy.blade.php');

    expect($source)->toContain("\$slide['heading']")
        ->toContain("\$slide['subheading']")
        ->toContain("\$slide['caption']")
        ->not->toContain('t4-hero-title');
});

it('carries theme 04 hero details from the slide editor to the public view', function () {
    $slide = get_hero_slides(['hero_slides' => [[
        'desktop' => 'hero.jpg',
        'eyebrow' => 'Explore Sri Lanka',
        'cta_text' => 'See our fleet',
        'cta_url' => '/vehicles',
        'location_label' => 'Sigiriya, Sri Lanka',
    ]] ])[0];

    expect($slide)->toMatchArray([
        'eyebrow' => 'Explore Sri Lanka',
        'ctaText' => 'See our fleet',
        'ctaUrl' => '/vehicles',
        'locationLabel' => 'Sigiriya, Sri Lanka',
    ]);
    expect(get_hero_slides(['hero_slides' => [[
        'desktop' => 'hero.jpg', 'cta_url' => 'javascript:alert(1)',
    ]] ])[0]['ctaUrl'])->toBe('/services');

    $root = dirname(__DIR__, 2);
    $view = file_get_contents($root . '/resources/views/partials/hero-copy.blade.php');
    $editor = file_get_contents(dirname($root) . '/portal-thetaxi/src/app/modules/admin/system/settings/sections/homepage-section.component.html');
    $editorForm = file_get_contents(dirname($root) . '/portal-thetaxi/src/app/modules/admin/system/settings/settings-form.factory.ts');
    foreach (['eyebrow', 'ctaText', 'ctaUrl', 'locationLabel'] as $field) {
        expect($view)->toContain("\$slide['{$field}']");
    }
    foreach (['eyebrow', 'cta_text', 'cta_url', 'location_label'] as $field) {
        expect($editor)->toContain('formControlName="' . $field . '"');
        expect($editorForm)->toContain($field . ': [');
    }
    expect($editor)->toContain('formControlName="hero_booking_note"')
        ->and($editorForm)->toContain("hero_booking_note: ['']")
        ->and(file_get_contents($root . '/app/Services/WebsiteSettingsService.php'))->toContain("'hero_booking_note'")
        ->and(file_get_contents($root . '/resources/views/home.blade.php'))->toContain("\$settings['hero_booking_note']");
});

it('renders the shared slider and media partial in the retained theme heroes', function () {
    $root = dirname(__DIR__, 2);
    foreach (['partials/hero.blade.php', 'partials/themes/theme-04/hero.blade.php'] as $view) {
        $source = file_get_contents($root . '/resources/views/' . $view);
        expect($source)->toContain('get_hero_slides($settings)')
            ->toContain('shared-hero-swiper')
            ->toContain("@include('partials.hero-copy'")
            ->toContain("@include('partials.hero-media'");
    }

    $media = file_get_contents($root . '/resources/views/partials/hero-media.blade.php');
    expect($media)->toContain("\$slide['type'] === 'video'")
        ->toContain('muted loop playsinline preload="{{ $index === 0 ? \'metadata\' : \'none\' }}"')
        ->toContain('<picture>')->toContain('<source media="(max-width: 767px)"')
        ->toContain('data-hero-srcset=')
        ->toContain('data-hero-src=')
        ->toContain('src="{{ s3_asset($slide[\'desktop\']) }}"')
        ->toContain('$desktopDimensions = $responsiveImages->dimensions($slide[\'desktop\'])')
        ->toContain('width="{{ $desktopDimensions[\'width\'] }}" height="{{ $desktopDimensions[\'height\'] }}"')
        ->not->toContain('width="1920" height="1080"');
});

it('provides accessible controls to stop and restart automatic hero rotation', function () {
    $root = dirname(__DIR__, 2);
    $defaultHero = file_get_contents($root . '/resources/views/partials/hero.blade.php');
    $themeFourHero = file_get_contents($root . '/resources/views/partials/themes/theme-04/hero.blade.php');
    $script = file_get_contents($root . '/public/assets/js/custom.js');
    $defaultCss = file_get_contents($root . '/public/assets/css/theme-01.css');

    expect($defaultHero)
        ->toContain('aria-roledescription="carousel"')
        ->toContain('aria-roledescription="slide"')
        ->toContain('data-hero-toggle')
        ->and($themeFourHero)->toContain('data-hero-toggle')
        ->and($script)->toContain('instance.autoplay.stop()')
        ->toContain('instance.autoplay.start()')
        ->toContain('document.addEventListener("keydown"')
        ->toContain('keyboardNavigation && instance.autoplay && instance.autoplay.running')
        ->toContain('Pause automatic slide rotation')
        ->toContain('Play automatic slide rotation')
        ->and($defaultCss)->toContain('.shared-hero-rotation-toggle:focus-visible');
});

it('uses the selected banner format without losing saved carousel cards', function () {
    $cards = [
        ['type' => 'image', 'desktop' => 'first.jpg', 'video' => 'first.mp4'],
        ['type' => 'image', 'desktop' => 'second.jpg'],
    ];
    expect(array_column(get_hero_slides(['hero_slides' => $cards, 'hero_display_mode' => 'image']), 'desktop'))->toBe(['first.jpg'])
        ->and(get_hero_slides(['hero_slides' => $cards, 'hero_display_mode' => 'video'])[0]['video'])->toBe('first.mp4')
        ->and(get_hero_slides(['hero_slides' => $cards, 'hero_display_mode' => 'carousel']))->toHaveCount(2)
        ->and(get_hero_slides(['hero_slides' => [['desktop' => '']], 'hero_display_mode' => 'image', 'banner_image' => 'old.jpg']))->toBe([]);
});

it('uses one idempotent reduced-motion-aware slider behavior', function () {
    $script = file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/custom.js');
    expect($script)->toContain('document.querySelectorAll(".shared-hero-swiper")')
        ->toContain('slider.dataset.heroReady')
        ->toContain('prefers-reduced-motion: reduce')
        ->toContain('syncHeroVideo')
        ->toContain('ensureHeroSlideMedia')
        ->toContain('preloadNextHeroImageWhenReady')
        ->toContain('media.setAttribute("loading", "eager")')
        ->toContain('video.play()')->toContain('video.pause()');
});

it('keeps the default theme hero pagination horizontal', function () {
    $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/theme-01.css');

    expect($css)
        ->toContain('body.theme-default .shared-hero-pagination .swiper-pagination-bullet')
        ->toContain('display: flex;')
        ->toContain('width: 10px;')
        ->toContain('height: 10px;')
        ->toContain('width: 28px;');
});

it('keeps theme 04 hero pagination horizontal and theme scoped', function () {
    $css = file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/themes/theme-04/theme-04.css');

    expect($css)
        ->toContain('body.theme-theme-04 .shared-hero-pagination .swiper-pagination-bullet')
        ->toContain('display: flex;')
        ->toContain('width: 10px;')
        ->toContain('height: 10px;')
        ->toContain('width: 28px;')
        ->toContain('background: var(--t4-accent);');
});
