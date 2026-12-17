<?php

use App\Http\Controllers\Api\BusinessSettingController;

it('accepts Tour settings in application booking settings', function () {
    $categories = (new ReflectionClass(BusinessSettingController::class))
        ->getReflectionConstant('CATEGORY_KEYS')
        ->getValue();

    expect($categories['booking'])->toContain('tour_ai_itinerary_enabled', 'tour_round_trip_default');
    expect($categories['general'])->toContain(
        'business_support_24_7',
        'business_support_offline_text',
        'business_address_street',
        'business_address_locality',
        'business_address_country',
    );
});

it('uses response wording without an unsupported time promise', function () {
    $controller = (new ReflectionClass(\App\Http\Controllers\InquiryController::class))
        ->newInstanceWithoutConstructor();
    $method = new ReflectionMethod(\App\Http\Controllers\InquiryController::class, 'buildInquiryMeta');
    $meta = $method->invoke($controller, 'corporate', ['contact_person' => 'Test', 'email' => 'test@example.test', 'phone' => '100']);

    expect($meta['success_message'])->toContain('review it and follow up')
        ->and($meta['success_message'])->not->toContain('24 hours');

    $checkoutSource = file_get_contents(app_path('Http/Controllers/CheckoutController.php'));
    expect($checkoutSource)->not->toContain('within 24 hours');
});

it('gates public round-the-clock support claims behind the business setting', function () {
    $checkedClaims = 0;

    foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views')) as $viewFile) {
        foreach (file($viewFile->getPathname()) as $line) {
            if (preg_match('/24\s*\/\s*7|round[-\s]the[-\s]clock|around[-\s]the[-\s]clock/i', $line)) {
                expect($line)->toContain('business_support_24_7');

                if (preg_match('/business_support_24_7.*\?.*:\s*(.*)$/', $line, $matches)) {
                    $checkedClaims++;
                    expect($matches[1])->not->toMatch('/24\s*\/\s*7|round[-\s]the[-\s]clock|around[-\s]the[-\s]clock/i');
                }
            }
        }
    }

    expect($checkedClaims)->toBeGreaterThan(0);
});

it('provides neutral wording when business availability is not round the clock', function () {
    $composerSource = file_get_contents(app_path('Http/ViewComposers/SettingsViewComposer.php'));
    $settingsSource = file_get_contents(app_path('Services/SettingsCategoryService.php'));

    expect($composerSource)->toContain('Contact the team to confirm availability.')
        ->and($settingsSource)->toContain('Show 24/7 support wording')
        ->and($settingsSource)->toContain('Alternate support message')
        ->and($settingsSource)->toContain('booking and contact actions remain available');
});
