<?php

return [
    'default' => 'default',

    'themes' => [
        'default' => [
            'label' => 'Default Theme',
            'description' => 'Classic travel booking presentation with the established public-site layout.',
            'released' => true,
            'preview' => '/assets/images/themes/default-preview.jpg',
            'stylesheet' => 'assets/css/theme-01.css',
            'checkout_stylesheet' => 'assets/css/checkout-theme-01.css',
            'required_partials' => [],
        ],

        'theme-04' => [
            'label' => 'Theme 04 - Executive Redline',
            'description' => 'Precision-led executive transport design derived from the approved red, black, and white reference.',
            'released' => true,
            'preview' => '/assets/images/themes/theme-04-preview.svg',
            'stylesheet' => 'assets/css/themes/theme-04/theme-04.css',
            'page_stylesheet' => 'assets/css/themes/theme-04/pages.css',
            'checkout_stylesheet' => 'assets/css/themes/theme-04/checkout.css',
            'script' => 'assets/js/themes/theme-04/shell.js',
            'required_partials' => ['header', 'hero', 'footer'],
        ],
    ],
];
