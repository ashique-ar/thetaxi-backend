<?php

it('uses installation and section data instead of fixed brand or route details', function () {
    $template = file_get_contents(base_path('resources/views/partials/themes/shared/homepage-vehicle-section.blade.php'));
    $home = file_get_contents(base_path('resources/views/home.blade.php'));
    $styles = file_get_contents(base_path('public/assets/css/homepage-vehicle-selector.css'));

    expect($template)
        ->toContain("\$settings['site_name'] ?? \$settings['brand_name']")
        ->toContain("\$section['service_type']")
        ->toContain("\$section['duration_days']")
        ->toContain('Configured service and duration')
        ->toContain('Call:')
        ->not->toContain('TheTaxi.lk')
        ->not->toContain('CMB')
        ->not->toContain('Colombo')
        ->not->toContain('Kandy')
        ->not->toContain('24/7 Dispatch')
        ->not->toContain('data-fleet-route');

    expect($home)->not->toContain('data-fleet-route');

    expect($styles)
        ->toContain('.t1-fleet__routes span')
        ->not->toContain('.t1-fleet__routes button');
});

it('uses the installation SEO title or a neutral rate-chart heading', function () {
    $rateChart = file_get_contents(base_path('resources/views/rate-chart.blade.php'));

    expect($rateChart)
        ->toContain("\$settings['seo_rate_chart_title']")
        ->toContain("\$settings['site_name'] ?? \$settings['brand_name']")
        ->toContain('Vehicle rental rates')
        ->not->toContain('Sri Lanka Airport Taxi Rates');
});

it('keeps default SMS preview examples free of country-specific locations and prices', function () {
    $smsService = file_get_contents(base_path('app/Services/Sms/SmsAutomationService.php'));

    expect($smsService)
        ->toContain('Example pickup location')
        ->toContain('Example currency')
        ->toContain('Example total')
        ->not->toContain('Colombo Fort')
        ->not->toContain('Bandaranaike International Airport')
        ->not->toContain('8,500.00');
});
