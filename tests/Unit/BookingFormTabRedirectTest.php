<?php

it('uses the rendered tour tab destination when handling booking tab clicks', function () {
    $bookingForm = file_get_contents(resource_path('views/components/booking-form.blade.php'));

    expect($bookingForm)
        ->toContain('data-redirect-url="{{ $tabTourUrl }}"')
        ->toContain("this.getAttribute('data-redirect') || this.getAttribute('data-redirect-url')")
        ->toContain('window.location.href = redirectUrl;');
});
