<?php

it('offers only the default and Theme 04 themes', function () {
    expect(array_keys(config('website_themes.themes')))->toBe(['default', 'theme-04'])
        ->and(get_allowed_themes())->toBe(['default', 'theme-04'])
        ->and(normalize_theme_identifier('theme-02'))->toBe('default')
        ->and(normalize_theme_identifier('theme-03'))->toBe('default')
        ->and(normalize_theme_identifier('theme-04'))->toBe('theme-04')
        ->and(normalize_theme_identifier('not-a-theme'))->toBe('default');
});

it('uses default partials when a removed theme is requested', function () {
    expect(theme_partial_for('theme-02', 'header'))->toBe('partials.header')
        ->and(theme_partial_for('theme-03', 'hero'))->toBe('partials.hero')
        ->and(theme_partial_for('theme-04', 'header'))->toBe('partials.themes.theme-04.header');
});

it('registers Theme 04 asset entry points that exist locally', function () {
    $theme = config('website_themes.themes.theme-04');

    expect(file_exists(public_path($theme['stylesheet'])))->toBeTrue()
        ->and(file_exists(public_path($theme['page_stylesheet'])))->toBeTrue()
        ->and(file_exists(public_path($theme['checkout_stylesheet'])))->toBeTrue()
        ->and(file_exists(public_path($theme['script'])))->toBeTrue();
});
