<?php

beforeEach(function () {
    $root = dirname(__DIR__, 2);
    $this->root = $root;
    $this->checkout = implode('', array_map('file_get_contents', glob($root . '/resources/views/checkout/v2/*.blade.php')));
    $this->cartItem = file_get_contents($root . '/resources/views/checkout/v2/cart-item.blade.php');
    $this->itemAddons = file_get_contents($root . '/resources/views/checkout/v2/item-addons.blade.php');
    $this->cartSummary = file_get_contents($root . '/resources/views/checkout/v2/order-summary.blade.php');
    $this->success = file_get_contents($root . '/resources/views/checkout/success.blade.php');
    $this->resume = file_get_contents($root . '/resources/views/checkout/payment-resume.blade.php');
    $this->callback = file_get_contents($root . '/resources/views/checkout/callback-error.blade.php');
    $this->redirect = file_get_contents($root . '/resources/views/checkout/webxpay-redirect.blade.php');
    $this->status = file_get_contents($root . '/resources/views/booking/status.blade.php');
    $this->routes = file_get_contents($root . '/routes/web.php');
    $this->controller = file_get_contents($root . '/app/Http/Controllers/CheckoutController.php');
    $this->theme04Checkout = file_get_contents($root . '/public/assets/css/themes/theme-04/checkout.css');
    $this->theme04Pages = file_get_contents($root . '/public/assets/css/themes/theme-04/pages.css');
});

it('keeps checkout fields, submission and empty-cart behavior shared', function () {
    expect($this->checkout)
        ->toContain('id="checkout-v2"')
        ->toContain("route('checkout.process')")
        ->toContain('id="checkout-form"')
        ->toContain('name="phone_country_code"')
        ->toContain('name="phone_international"')
        ->toContain('name="country"')
        ->toContain('id="accept_all_terms"')
        ->toContain('name="save_info"')
        ->toContain('name="marketing_consent"')
        ->toContain('Browse Vehicles');
});

it('uses the retained Theme 04 checkout design', function () {
    expect(file_get_contents($this->root . '/resources/views/checkout/v2/theme-04.blade.php'))
        ->toContain("'checkoutDesign' => '04'");
    expect($this->checkout)->toContain('form="checkout-form"', "@include('checkout.v2.order-summary')");
});

it('preserves cart item, addon, extra-km, promotion and payment-selection hooks', function () {
    expect($this->cartItem)
        ->toContain('checkout-cart-item')
        ->toContain('checkout-remove-item-btn')
        ->toContain("@include('checkout.v2.item-addons'")
        ->toContain('checkout-item-extra-km')
        ->toContain('checkout-toggle-extra-km')
        ->toContain("\$item['return_price']");

    expect($this->itemAddons)->toContain('checkout-toggle-addons')
        ->toContain('checkout-selected-addons');

    expect($this->cartSummary)
        ->toContain('data-summary-field="subtotal"')
        ->toContain('data-summary-field="total"')
        ->toContain('id="checkout-promo-input"')
        ->toContain('id="apply-promo-checkout-btn"')
        ->not->toContain('price-adjustment-discount-row')
        ->toContain("data-summary-row=\"coupon_discount\"")
        ->toContain('coupon_discount');

    expect($this->checkout)
        ->toContain("const \$selectedPaymentType = $('input[name=\"payment_type\"]:checked');")
        ->toContain("\$selectedPaymentType.trigger('change');");

    foreach (['full', 'advance', 'checkin', 'quotation'] as $selection) {
        expect($this->checkout)->toContain('value="' . $selection . '"');
    }
});

it('covers every checkout-success and payment-resume branch without changing owners', function () {
    expect($this->success)
        ->toContain("theme_class('checkout-success')")
        ->toContain("\$type === 'quotation'")
        ->toContain("\$booking->payment_type === 'advance'")
        ->toContain("\$isFullPayment = \$booking && (\$booking->payment_status === 'paid'")
        ->toContain("\$booking->payment_type === 'checkin'")
        ->toContain("\$booking->payment_status === 'pending'")
        ->toContain('<x-booking-payment-summary');

    expect($this->resume)
        ->toContain("theme_class('payment-resume')")
        ->toContain('id="payment-resume-form"')
        ->toContain("route('checkout.process-payment-resume')")
        ->toContain('status-{{ $paymentStatus }}')
        ->toContain('booking-item-email')
        ->toContain('addons-section')
        ->toContain('extra-km-section');

    expect($this->controller)
        ->toContain('Payment link expired or invalid.')
        ->toContain("view('checkout.payment-resume'");
});

it('preserves callback, WebXPay and booking-status security contracts', function () {
    expect($this->callback)
        ->toContain("theme_class('payment-callback')")
        ->toContain("route('contact')")
        ->toContain('with your payment details');

    expect($this->redirect)
        ->toContain('<body class="theme-{{ get_active_theme() }}">')
        ->toContain('body.theme-theme-04')
        ->toContain('name="payment"')
        ->toContain('name="secret_key"')
        ->toContain('action="{{ $payment_url }}"')
        ->toContain('document.getElementById(\'webxpay-form\').submit()');

    expect($this->status)
        ->toContain("theme_class('booking-status')")
        ->toContain("route('booking.status.lookup')")
        ->toContain('name="booking_reference"')
        ->toContain('name="contact"')
        ->toContain('@isset($bookingStatus)')
        ->toContain('aria-live="polite"')
        ->toContain('role="progressbar"');
});

it('keeps checkout styles scoped while retaining transactional page themes', function () {
    $checkoutCss = file_get_contents($this->root . '/public/assets/css/checkout-v2.css');
    expect($checkoutCss)->toContain('#checkout-v2', '#checkout-v2-overlays');

    expect($this->theme04Pages)
        ->toContain('.checkout-success--theme-04')
        ->toContain('.payment-resume--theme-04')
        ->toContain('.payment-callback--theme-04')
        ->toContain('.booking-status--theme-04')
        ->toContain('.reference-box')
        ->toContain('.status-badge')
        ->toContain('.progress-bar');
});

it('keeps legacy cart and booking success aliases without a mock payment gateway', function () {
    expect($this->routes)
        ->toContain("Route::get('/cart', fn () => redirect()->route('checkout'))->name('cart')")
        ->not->toContain("view('cart'")
        ->not->toContain("view('booking.success'")
        ->not->toContain('mockGateway');

    expect($this->controller)->not->toContain("view('checkout.mock-gateway'")
        ->and(file_exists($this->root . '/resources/views/checkout/mock-gateway.blade.php'))->toBeFalse();
});

it('uses the theme manifest for theme availability', function () {
    $env = file_get_contents($this->root . '/.env.example');
    $phpunit = file_get_contents($this->root . '/phpunit.xml');

    expect($env)->not->toContain('WEBSITE_THEME_03_ENABLED', 'WEBSITE_THEME_04_ENABLED')
        ->and($phpunit)->not->toContain('WEBSITE_THEME_03_ENABLED', 'WEBSITE_THEME_04_ENABLED')
        ->and(array_keys(config('website_themes.themes')))->toBe(['default', 'theme-04']);
});
