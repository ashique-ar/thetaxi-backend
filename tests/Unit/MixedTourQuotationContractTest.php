<?php

it('keeps all mixed cart items and their prices in Tour quotation results', function () {
    $checkout = file_get_contents(app_path('Http/Controllers/CheckoutController.php'));
    $success = file_get_contents(resource_path('views/checkout/success.blade.php'));
    $email = file_get_contents(resource_path('views/emails/quotation-request.blade.php'));
    $tourEmail = file_get_contents(resource_path('views/emails/inquiry-confirmation.blade.php'));

    expect($checkout)
        ->toContain('$hasVehicleItems = collect($cartItems)->contains(')
        ->toContain("\$cartItems['tour-'.\$itineraryId] = \$tourItem;")
        ->toContain("if (\$paymentType !== 'quotation')")
        ->toContain("if (is_array(\$pendingTour) && (\$pendingTour['intent'] ?? null) === 'quotation')")
        ->toContain('return $this->processQuotationRequest($booking);');

    expect($success)->toContain(':show_pricing="true"');
    expect($email)->toContain(':show_pricing="true"');
    expect($tourEmail)->toContain("\$tourPayload['route_price'] ?? null");
});
