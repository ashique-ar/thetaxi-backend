<?php

beforeEach(function () {
    $projectRoot = dirname(__DIR__, 2);

    $this->projectRoot = $projectRoot;
    $this->home = file_get_contents($projectRoot . '/resources/views/home.blade.php');
    $this->header = file_get_contents($projectRoot . '/resources/views/partials/themes/theme-04/header.blade.php');
    $this->header .= file_get_contents($projectRoot . '/resources/views/partials/header-navigation.blade.php');
    $this->header .= file_get_contents($projectRoot . '/resources/views/components/header-currency-switcher.blade.php');
    $this->hero = file_get_contents($projectRoot . '/resources/views/partials/themes/theme-04/hero.blade.php');
    $this->booking = file_get_contents($projectRoot . '/resources/views/partials/themes/theme-04/booking-form.blade.php');
    $this->footer = file_get_contents($projectRoot . '/resources/views/partials/themes/theme-04/footer.blade.php');
    $this->styles = file_get_contents($projectRoot . '/public/assets/css/themes/theme-04/theme-04.css');
    $this->pageStyles = file_get_contents($projectRoot . '/public/assets/css/themes/theme-04/pages.css');
    $this->script = file_get_contents($projectRoot . '/public/assets/js/themes/theme-04/shell.js');
    $this->cmsCard = file_get_contents($projectRoot . '/resources/views/components/cms-card.blade.php');
});

it('keeps Theme 04 styling self-contained and scoped to its theme root', function () {
    expect($this->styles)
        ->toContain('body.theme-theme-04 .t4-header')
        ->toContain('body.theme-theme-04 .t4-hero')
        ->toContain('body.theme-theme-04 .t4-booking-panel')
        ->not->toContain('body.theme-theme-03');
});

it('uses theme-specific presenters for homepage content and the shared configured vehicle-section presenter', function () {
    foreach (['booking-form', 'partner-register', 'services', 'destinations', 'packages', 'offer-slider', 'why-choose-us', 'testimonials', 'blog-editorial', 'faq'] as $partial) {
        expect($this->home)
            ->toContain("partials.themes.theme-04.{$partial}");
    }

    expect($this->home)->not->toContain('partials.themes.theme-03.');

    expect($this->home)
        ->toContain("@include('partials.homepage-vehicle-section'");

    $vehiclePresenter = file_get_contents($this->projectRoot . '/resources/views/partials/homepage-vehicle-section.blade.php');

    expect($vehiclePresenter)
        ->toContain("partials.themes.theme-04.homepage-vehicle-section")
        ->toContain("partials.themes.shared.homepage-vehicle-section");
});

it('keeps the Theme 04 hero on existing managed banner owners', function () {
    expect($this->hero)
        ->toContain('get_hero_slides($settings)')
        ->toContain("@include('partials.hero-copy'")
        ->toContain('shared-hero-swiper')
        ->toContain("@include('partials.hero-media'")
        ->not->toContain('<form')
        ->not->toContain('<script');
});

it('wraps rather than duplicates the shared booking behavior', function () {
    expect($this->booking)
        ->toContain("@include('components.booking-form',")
        ->toContain('data-t4-journey-desk')
        ->not->toContain('<form')
        ->and($this->script)
        ->toContain('.filter-item-list > .single-item')
        ->toContain('.filter-input-wrap > form.filter-input')
        ->toContain('tab.setAttribute(\'role\', \'tab\')')
        ->toContain('tabs[target].click()');
});

it('keeps the desktop booking desk overlapping the responsive hero', function () {
    expect($this->styles)
        ->toContain("body.theme-theme-04 {\n    --t4-hero-height:")
        ->toContain('min-height: var(--t4-hero-height)')
        ->toContain('margin-top: calc((var(--t4-hero-height) * -1) + 26px)');
});

it('keeps light carousel copy on the right of the unchanged booking desk', function () {
    expect($this->styles)
        ->toContain('body.theme-theme-04 .t4-hero--light .t4-hero__copy')
        ->toContain('margin: 0 0 0 auto;')
        ->toContain('body.theme-theme-04 .t4-hero--light .t4-hero__frame')
        ->toContain('padding: 18px 22px 52px;')
        ->toContain('padding: 16px 18px 44px;')
        ->toContain('border-radius: 38% 62% 57% 43% / 47% 38% 62% 53%;')
        ->toContain('background: rgb(255 255 255 / 58%);')
        ->toContain('filter: blur(30px);')
        ->toContain('inset: 0 -48px;')
        ->toContain('inset-inline: -36px;')
        ->toContain('width: min(700px, 86%);')
        ->toContain('font-size: clamp(2rem, 5.2vw, 3rem);')
        ->toContain('background: transparent;')
        ->and($this->booking)
        ->toContain("@include('components.booking-form',");
});

it('preserves header routes, currency, contact and cart integration hooks', function () {
    expect($this->header)
        ->toContain("route('home')")
        ->toContain("@include('partials.header-navigation'")
        ->toContain('@foreach ($headerNavigation as $item)')
        ->toContain('$item->full_url')
        ->toContain('$item->route_name')
        ->toContain("route('checkout')")
        ->toContain('class="currency-option')
        ->toContain('data-currency=')
        ->toContain('id="cartBadge"')
        ->toContain('id="mobileCartBadge"')
        ->toContain('data-t4-menu-open')
        ->toContain('data-t4-menu-close');
});

it('retains all configurable footer families', function () {
    expect($this->footer)
        ->toContain("\$settings['footer_newsletter_enabled']")
        ->toContain("['services' => 'theme04ServicesLinks', 'routes' => 'theme04RoutesLinks', 'support' => 'theme04SupportLinks']")
        ->toContain('footer_{$group}_link_{$index}_text')
        ->toContain('footer_{$group}_link_{$index}_url')
        ->toContain("\$settings['company_address']")
        ->toContain("\$settings['company_phone']")
        ->toContain("\$settings['company_whatsapp']")
        ->toContain("\$settings['company_email']")
        ->toContain("\$settings['footer_payment_methods_enabled']")
        ->toContain("\$settings['footer_copyright_text']");
});

it('uses one normalized Theme 04 CMS card contract across managed content compositions', function () {
    expect($this->cmsCard)
        ->toContain("\$template === 'theme-04-media-card'")
        ->toContain('{{ $imageUrl }}')
        ->toContain('{{ $detailLink }}')
        ->toContain('{{ $categoryLink }}')
        ->toContain('{{ $title }}')
        ->toContain('{{ $excerpt }}')
        ->toContain('$showPrice && $price')
        ->toContain('$showDuration && $duration')
        ->toContain('$showRating && $rating > 0')
        ->toContain('$isSpecialOffer && $discount > 0');
});

it('implements the reference visual vocabulary only inside Theme 04', function () {
    expect($this->styles)
        ->toContain('--t4-accent')
        ->toContain('body.theme-theme-04 .t4-header')
        ->toContain('body.theme-theme-04 .t4-hero')
        ->toContain('body.theme-theme-04 .t4-booking-panel')
        ->toContain('body.theme-theme-04 .t4-fleet')
        ->toContain('body.theme-theme-04 .t4-services')
        ->toContain('body.theme-theme-04 .t4-proof')
        ->toContain('body.theme-theme-04 .t4-testimonials')
        ->toContain('body.theme-theme-04 .t4-faq')
        ->toContain('body.theme-theme-04 .t4-footer')
        ->toContain('@media (prefers-reduced-motion: reduce)')
        ->not->toContain('body.theme-theme-03');

    expect($this->pageStyles)
        ->toContain('body.theme-theme-04 .t4-site-main')
        ->toContain('body.theme-theme-04:not(.theme-page-home) .breadcrumb-section')
        ->not->toContain('body.theme-theme-03');
});
