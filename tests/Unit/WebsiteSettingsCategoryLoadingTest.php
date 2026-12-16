<?php

use App\Services\WebsiteSettingsService;
use Mockery;

it('loads only the requested website settings categories', function () {
    $settings = Mockery::mock(WebsiteSettingsService::class)->makePartial();
    $settings->shouldReceive('getGeneralSettings')->once()->andReturn(['site_name' => 'Example']);

    foreach ([
        'getHomepageSettings', 'getHeaderSettings', 'getFooterSettings', 'getAboutPageSettings',
        'getFaqPageSettings', 'getCorporateSettings', 'getPointToPointSettings', 'getSeoSettings',
        'getSocialMediaSettings', 'getContactPageSettings', 'getPaymentSettings', 'getBookingSettings',
        'getDriverMobileSettings', 'getSecuritySettings', 'getEmailSettings', 'getSmsSettings',
        'getAppearanceSettings', 'getBrandingSettings',
    ] as $method) {
        $settings->shouldNotReceive($method);
    }

    expect($settings->getAllCategorizedSettings(['general']))
        ->toBe(['general' => ['site_name' => 'Example']]);
});
