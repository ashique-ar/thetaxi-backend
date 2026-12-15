<?php

it('keeps only themes with retained local assets available', function () {
    $themes = config('website_themes.themes');

    expect(array_keys($themes))->toBe(['default', 'theme-04']);

    foreach ($themes as $theme) {
        expect(file_exists(public_path($theme['stylesheet'])))->toBeTrue();
        if (!empty($theme['checkout_stylesheet'])) {
            expect(file_exists(public_path($theme['checkout_stylesheet'])))->toBeTrue();
        }
    }
});

it('falls back safely for installations that still request retired theme IDs', function () {
    expect(normalize_theme_identifier('theme-02'))->toBe('default')
        ->and(normalize_theme_identifier('theme-03'))->toBe('default')
        ->and(normalize_theme_identifier('theme-04'))->toBe('theme-04');
});

it('keeps accessibility and reduced-motion protections in the retained Theme 04 styles', function () {
    $root = dirname(__DIR__, 2);
    $theme = $root . '/public/assets/css/themes/theme-04';
    $combined = file_get_contents($theme . '/theme-04.css')
        . file_get_contents($theme . '/pages.css')
        . file_get_contents($theme . '/checkout.css');

    expect($combined)->toContain(':focus-visible')
        ->toContain('@media (prefers-reduced-motion: reduce)')
        ->toContain('overflow-wrap: anywhere')
        ->toContain('min-height: 44px');
});
