<?php

it('does not apply a Colombo district pricing fallback to shared booking flows', function () {
    $source = file_get_contents(app_path('Services/BookingFlowService.php'));

    expect($source)
        ->not->toContain('Colombo', 'resolveDistrictPricing')
        ->toContain('$districtInfo = null;');
});
