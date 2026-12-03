<?php

it('keeps all mixed cart items and their prices in Tour quotation results', function () {
    $checkout = file_get_contents(app_path('Http/Controllers/CheckoutController.php'));
    $success = file_get_contents(resource_path('views/checkout/success.blade.php'));
    $email = file_get_contents(resource_path('views/emails/quotation-request.blade.php'));
    $tourEmail = file_get_contents(resource_path('views/emails/inquiry-confirmation.blade.php'));
    $tourController = file_get_contents(app_path('Http/Controllers/Website/TourController.php'));
    $checkoutController = file_get_contents(app_path('Http/Controllers/CheckoutController.php'));
    $quoteItem = file_get_contents(resource_path('views/components/quotation-inquiry-item.blade.php'));
    $bookingItem = file_get_contents(resource_path('views/components/booking-item-email.blade.php'));

    expect($checkout)
        ->toContain("\$cartItems['tour-'.\$itineraryId] = \$tourItem;")
        ->toContain("if (\$paymentType !== 'quotation')")
        ->toContain("if (is_array(\$pendingTour) && (\$pendingTour['intent'] ?? null) === 'quotation')")
        ->toContain("\$tourItem['pickup_location'] = data_get(collect(\$routeDays)->first(), 'route.from', '');")
        ->toContain("\$tourItem['dropoff_location'] = data_get(collect(\$routeDays)->last(), 'route.to', '');")
        ->toContain("\$tourItem['tour_distance_km'] = is_numeric(data_get(\$pendingTour, 'route_summary.distance_km'))")
        ->toContain('return $this->processQuotationRequest($booking);');

    expect($success)->toContain(':show_pricing="true"');
    expect($email)->toContain(':show_pricing="true"');
    expect($tourEmail)->toContain("\$tourPayload['route_price'] ?? null");
    expect($quoteItem)->toContain("\$routeSummary['distance_km']")
        ->toContain("\$day['drive_seconds']")
        ->toContain("estimated_arrival");
    expect($bookingItem)->toContain("\$tourRouteSnapshot['distance_km']")
        ->toContain("\$tourDay['drive_seconds']")
        ->toContain("estimated_arrival");
    expect($success)->toContain("data_get(\$tourPayload, 'route_summary.distance_km')");
    expect($tourController)->toContain('$selectedRoute = $routeDay;')
        ->toContain('$selectedRouteSummary = $routePricing;')
        ->toContain('$dayDistances->sum()')
        ->toContain("'tour_itinerary_id' => (string) \$itinerary->id")
        ->toContain("'tour_quote_id' => (string) \$quote->id")
        ->not->toContain('Your accepted Tour is already in checkout');
    expect($checkoutController)->toContain('foreach ($tourKeys as $key)')
        ->toContain("str_starts_with((string) \$key, 'tour-')")
        ->toContain("where('status', 'accepted')->latest('created_at')->value('id')")
        ->toContain("filled(\$item['tour_itinerary_id'] ?? null)")
        ->toContain("empty(\$item['is_tour_pending'])")
        ->toContain('$itineraryIds->count() !== $tourItems->count()')
        ->toContain("\$tourItem['is_tour_pending'] = true;")
        ->not->toContain("\$tourController->requestQuotation(");
});
