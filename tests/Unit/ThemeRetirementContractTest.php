<?php

it('excludes retired themes and safely falls back to the default theme', function () {
    $root = dirname(__DIR__, 2);

    expect(array_keys(config('website_themes.themes')))->toBe(['default', 'theme-04'])
        ->and(get_allowed_themes())->toBe(['default', 'theme-04'])
        ->and(normalize_theme_identifier('theme-02'))->toBe('default')
        ->and(normalize_theme_identifier('theme-03'))->toBe('default')
        ->and(theme_partial_for('theme-02', 'header'))->toBe('partials.header')
        ->and(theme_partial_for('theme-03', 'hero'))->toBe('partials.hero');

    foreach ([
        'public/assets/css/theme-02.css',
        'public/assets/css/theme-02-tw.css',
        'public/assets/css/checkout-theme-02.css',
        'public/assets/css/themes/theme-03/theme-03.css',
        'public/assets/css/themes/theme-03/pages.css',
        'public/assets/css/themes/theme-03/checkout.css',
        'public/assets/js/themes/theme-03/shell.js',
        'resources/views/partials/themes/theme-02/header.blade.php',
        'resources/views/partials/themes/theme-03/header.blade.php',
        'resources/views/partials/themes/theme-03/hero.blade.php',
    ] as $retiredAsset) {
        expect(file_exists($root . '/' . $retiredAsset))->toBeFalse();
    }

    foreach ([
        'resources/views/home.blade.php',
        'resources/views/fleet.blade.php',
        'resources/views/vehicle-details.blade.php',
        'resources/views/components/booking-form.blade.php',
        'resources/views/components/vehicle-card.blade.php',
        'resources/views/partials/seasonal-accent.blade.php',
        'resources/views/partials/seasonal-snowfall.blade.php',
        'resources/views/checkout/webxpay-redirect.blade.php',
        'resources/views/errors/404.blade.php',
        'resources/views/errors/maintenance.blade.php',
        'resources/views/vehicle-share/show.blade.php',
        'resources/views/components/cms-card.blade.php',
        'public/assets/css/booking-form.css',
        'public/assets/css/customer-transaction-pages.css',
        'public/assets/css/hero-shared.css',
        'public/assets/css/header-currency.css',
        'public/assets/css/style.css',
        'public/assets/js/custom.js',
        'resources/views/emails/layouts/master.blade.php',
    ] as $retainedSource) {
        expect(file_get_contents($root . '/' . $retainedSource))
            ->not->toMatch('/theme-02|theme-03|t2-filter-wrapper|t2-vehicle-card|t3-/i');
    }
});
