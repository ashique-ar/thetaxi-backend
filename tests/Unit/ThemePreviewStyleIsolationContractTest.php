<?php

it('loads shared booking primitives before the retained Theme 04 presentation', function () {
    $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
    $bookingPosition = strpos($layout, "assetVersion('assets/css/booking-form.css')");
    $themeBranchPosition = strpos($layout, '<!-- Active-theme presentation must follow shared booking primitives. -->');

    expect($bookingPosition)->toBeLessThan($themeBranchPosition)
        ->and($layout)->toContain('data-theme-presentation')
        ->and($layout)->not->toContain('cdn.tailwindcss.com')
        ->not->toContain('theme-02-tw.css')
        ->not->toContain('theme-03');
});

it('loads Theme 04 page styles after page-level styles and wraps its page shell', function () {
    $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

    expect($layout)
        ->toContain("theme_asset('page_stylesheet')")
        ->toContain('class="t4-site-main t4-page--{{ $themePageSlug }}"')
        ->toContain("@if (is_theme('theme-04'))");

    expect(strpos($layout, "theme_asset('page_stylesheet')"))
        ->toBeGreaterThan(strpos($layout, "@stack('styles')"));
});

it('keeps Theme 04 page and checkout styles scoped and accessible', function () {
    $root = dirname(__DIR__, 2) . '/public/assets/css/themes/theme-04';
    $foundation = file_get_contents($root . '/theme-04.css');
    $pages = file_get_contents($root . '/pages.css');
    $checkout = file_get_contents($root . '/checkout.css');

    $combined = $foundation . $pages . $checkout;

    expect($combined)->toContain('body.theme-theme-04')
        ->toContain(':focus-visible')
        ->toContain('@media (prefers-reduced-motion: reduce)')
        ->not->toContain('body.theme-theme-03');
});

it('exposes only themes whose styles remain in the repository', function () {
    $manifest = config('website_themes.themes');

    expect(array_keys($manifest))->toBe(['default', 'theme-04']);
    foreach ($manifest as $theme) {
        expect(file_exists(public_path($theme['stylesheet'])))->toBeTrue();
        if (!empty($theme['page_stylesheet'])) {
            expect(file_exists(public_path($theme['page_stylesheet'])))->toBeTrue();
        }
    }
});
