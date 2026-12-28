<?php

use App\Http\Controllers\Api\FileUploadController;
use App\Http\Controllers\Api\Service\ServicePackageController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CustomerBookingFeedbackController;
use App\Http\Controllers\CustomerBookingStatusController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\FAQController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\ShortUrlController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\Website\TourController;
use App\Http\Controllers\Api\HotelTransferController;
use App\Http\Controllers\Website\CmsController;
use App\Http\Controllers\Website\FaviconController;
use App\Http\Controllers\Website\FleetController;
use App\Http\Controllers\Website\HomeController;
use App\Http\Controllers\Website\PageController;
use App\Http\Controllers\Website\InquiryServicePageController;
use App\Http\Controllers\Website\RateChartController;
use App\Http\Controllers\Website\SitemapController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\WebsiteSettingsService;
use App\Support\RobotsRules;

// Company Website Routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/hotel-transfers/review/{accessKey}', function (string $accessKey) {
    abort_unless(config('services.hotel_transfers_preview.enabled', false), 404);

    $allowedKeys = config('services.hotel_transfers_preview.access_keys', []);
    $authorized = is_array($allowedKeys) && collect($allowedKeys)->contains(
        fn ($allowedKey): bool => is_string($allowedKey)
            && $allowedKey !== ''
            && hash_equals($allowedKey, $accessKey),
    );
    abort_unless($authorized, 404);

    $prototypePath = resource_path('views/hotel-transfers/preview.html');
    abort_unless(is_file($prototypePath), 404);

    return response(file_get_contents($prototypePath), 200, [
        'Cache-Control' => 'private, no-store, max-age=0',
        'Content-Type' => 'text/html; charset=UTF-8',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
    ]);
})->where('accessKey', '[A-Za-z0-9_-]{32,128}')
    ->middleware('throttle:20,1')
    ->name('hotel-transfers.review');

Route::middleware('tours.schema')->group(function (): void {
    Route::get('/tours', [TourController::class, 'index'])->name('tours.index');
    Route::get('/tours/faqs', [TourController::class, 'faqs'])->name('tours.faqs');
    Route::get('/tours/confirmation', [TourController::class, 'confirmation'])->name('tours.confirmation');
    Route::post('/tours/checkout/start', [TourController::class, 'startCheckout'])->middleware('throttle:30,1')->name('tours.checkout.start');
    Route::post('/tours/drafts', [TourController::class, 'storeDraft'])
        ->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:30,1')->name('tours.drafts.store');
    Route::post('/tours/drafts/{id}/quote', [TourController::class, 'quote'])
        ->whereUuid('id')->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:10,1')->name('tours.drafts.quote');
    Route::post('/tours/drafts/{id}/route', [TourController::class, 'applyRoute'])
        ->whereUuid('id')->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:10,1')->name('tours.drafts.route');
    Route::post('/tours/drafts/{id}/quotes/{quoteId}/accept', [TourController::class, 'acceptQuote'])
        ->whereUuid('id')->whereUuid('quoteId')->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:10,1')->name('tours.drafts.accept');
    Route::post('/tours/drafts/{id}/booking', [TourController::class, 'submitBooking'])
        ->whereUuid('id')->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:5,1')->name('tours.drafts.booking');
    Route::post('/tours/drafts/{id}/request-quotation', [TourController::class, 'requestQuotation'])
        ->whereUuid('id')->defaults('tour_pricing_context', 'public')->defaults('tour_booking_context', 'customer')
        ->middleware('throttle:5,1')->name('tours.drafts.request-quotation');
});

Route::get('/hotel-transfers', function (WebsiteSettingsService $settingsService) {
    abort_unless($settingsService->getHotelTransferService(true), 404);

    return response()->view('hotel-transfers.index', [
        'hotelTransferService' => $settingsService->getHotelTransferService(true),
    ]);
})->middleware('throttle:60,1')->name('hotel-transfers.index');
Route::post('/hotel-transfers/checkout/start', [HotelTransferController::class, 'startCheckout'])
    ->middleware('throttle:10,1')->name('hotel-transfers.checkout.start');

Route::post('/newsletter/subscribe', function (Request $request, WebsiteSettingsService $settingsService) {
    $email = $request->validateWithBag('newsletter', ['email' => 'required|email:rfc|max:255'])['email'];
    $enabled = filter_var($settingsService->get('footer_newsletter_enabled', true), FILTER_VALIDATE_BOOLEAN)
        || filter_var($settingsService->get('theme02_footer_newsletter_enabled', false), FILTER_VALIDATE_BOOLEAN);
    if (!$enabled) {
        abort(404);
    }
    DB::table('newsletter_subscribers')->insertOrIgnore([
        'email' => mb_strtolower($email),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    return back()->with('newsletter_success', 'Thanks for subscribing!');
})->middleware('throttle:5,1')->name('newsletter.subscribe');

// Short URL redirects - must be early in routes to avoid conflicts
Route::get('/s/{code}', [ShortUrlController::class, 'redirect'])->name('short-url.redirect');

Route::get('/booking/feedback/{booking}', [CustomerBookingFeedbackController::class, 'show'])
    ->middleware('signed')->whereUuid('booking')->name('booking.feedback.show');
Route::post('/booking/feedback/{booking}', [CustomerBookingFeedbackController::class, 'store'])
    ->middleware(['signed', 'throttle:10,1'])->whereUuid('booking')->name('booking.feedback.store');

// Dynamic robots.txt with installation-specific crawler groups.
Route::get('/{indexNowKey}.txt', function (string $indexNowKey, WebsiteSettingsService $settingsService) {
    $configuredKey = (string) $settingsService->get('indexnow_key', config('services.indexnow.key'));
    abort_unless($configuredKey !== '' && hash_equals($configuredKey, $indexNowKey), 404);

    return response($indexNowKey, 200)->header('Content-Type', 'text/plain');
})->where('indexNowKey', '[A-Fa-f0-9-]{8,128}')->name('indexnow.key');

Route::get('/robots.txt', function (WebsiteSettingsService $settingsService) {
    $indexable = filter_var(
        $settingsService->get('seo_indexable', config('app.seo_indexable', true))
            ?? config('app.seo_indexable', true),
        FILTER_VALIDATE_BOOLEAN,
    );
    $customRules = RobotsRules::normalize($settingsService->get('seo_robots_custom_rules', ''));
    
    if ($indexable) {
        // Allow indexing for production sites
        $content = "User-agent: *\nDisallow: /v/\nDisallow: /shared-vehicles/\n\nSitemap: " . url('/sitemap.xml');
    } else {
        // Keep pages crawlable so search engines can read the noindex response header.
        $content = "User-agent: *\nAllow: /";
    }

    if ($customRules !== '') {
        $content .= "\n\n" . $customRules;
    }
    
    return response($content, 200)
        ->header('Content-Type', 'text/plain');
})->name('robots');

// Search routes
Route::get('/search/vehicles/page', [BookingController::class, 'loadMoreSearchResults'])->name('search.vehicles.page');
Route::get('/search/{id?}', [BookingController::class, 'showResults'])->name('search');



Route::get('/vehicles', [FleetController::class, 'index'])->name('vehicles');
Route::get('/fleet', [FleetController::class, 'index'])->name('fleet');

// Vehicle routes
Route::get('/vehicle/{vehicleSlug}/{id}/{serviceSlug?}', [VehicleController::class, 'showSeo'])
    ->whereUuid('id')
    ->name('vehicle.details.seo');
Route::get('/vehicle/{id}/{serviceSlug?}', [VehicleController::class, 'show'])->name('vehicle.details');
Route::post('/vehicle/{id}/update-pricing', [VehicleController::class, 'updatePricing'])->name('vehicle.updatePricing');

// Public customer vehicle preview (unranked, token-based, valid for 6 months)
Route::get('/v/{token}', [\App\Http\Controllers\VehicleShareController::class, 'show'])
    ->name('vehicle.share');
Route::get('/shared-vehicles/{token}', [\App\Http\Controllers\VehicleShareController::class, 'show'])
    ->name('vehicle.share.long');

Route::get('/about', [CmsController::class, 'index'])
    ->defaults('contentType', 'about')
    ->name('about');
Route::redirect('/about-us', '/about', 301);

Route::get('/contact', [\App\Http\Controllers\Website\ContactController::class, 'index'])->name('contact');
Route::get('/inquiry', [\App\Http\Controllers\Website\ContactController::class, 'index'])->name('inquiry');
Route::get('/driver-application', function (WebsiteSettingsService $settings) {
    abort_unless(filter_var($settings->get('feature_driver_management_enabled', true), FILTER_VALIDATE_BOOL)
        && filter_var($settings->get('driver_form_public_enabled', false), FILTER_VALIDATE_BOOL), 404);

    return view('driver-application');
})->middleware('throttle:30,1')->name('driver.application');

// Cart routes
Route::get('/cart', fn () => redirect()->route('checkout'))->name('cart');
Route::get('/cart/get', [CartController::class, 'get'])->name('cart.get')->middleware('throttle:60,1'); // 60 requests per minute
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/sync', [CartController::class, 'sync'])->name('cart.sync');
Route::get('/cart/count', [CartController::class, 'count'])->name('cart.count');
Route::patch('/cart/update/{itemKey}', [CartController::class, 'update'])->name('cart.update');
Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
Route::post('/cart/apply-coupon', [CartController::class, 'applyCoupon'])->name('cart.apply-coupon');
Route::post('/cart/remove-coupon', [CartController::class, 'removeCoupon'])->name('cart.remove-coupon');
Route::post('/cart/apply-promo-code', [CartController::class, 'applyPromoCode'])->name('cart.apply-promo-code');
Route::post('/cart/remove-promo-code', [CartController::class, 'removePromoCode'])->name('cart.remove-promo-code');
Route::get('/cart/summary', [CartController::class, 'getSummary'])->name('cart.summary');
Route::post('/cart/checkout', [CartController::class, 'checkout'])->name('cart.checkout');

// Cart Addon routes
Route::get('/cart/addons/available', [CartController::class, 'getAvailableAddons'])->name('cart.addons.available');
Route::get('/cart/addons/{cartKey}', [CartController::class, 'getItemAddons'])->name('cart.addons.get');
Route::post('/cart/addon/add', [CartController::class, 'addAddon'])->name('cart.addon.add');
Route::post('/cart/addon/remove', [CartController::class, 'removeAddon'])->name('cart.addon.remove');
Route::post('/cart/addon/update-qty', [CartController::class, 'updateAddonQty'])->name('cart.addon.update-qty');
// Bulk update all addon quantities (cart-level)
Route::post('/cart/addons/update-all', [CartController::class, 'updateAllAddons'])->name('cart.addons.update-all');

// Cart Extra KM routes
Route::get('/cart/extra-km/{cartKey}', [CartController::class, 'getExtraKmRate'])->name('cart.extra-km.get');
Route::post('/cart/extra-km/add', [CartController::class, 'addExtraKm'])->name('cart.extra-km.add');
Route::post('/cart/extra-km/remove', [CartController::class, 'removeExtraKm'])->name('cart.extra-km.remove');

// Checkout routes
Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout');
Route::post('/checkout/customer-email/send-code', [CheckoutController::class, 'sendCustomerEmailVerificationCode'])
    ->middleware('throttle:10,1')->name('checkout.customer-email.send-code');
Route::post('/checkout/customer-email/verify-code', [CheckoutController::class, 'verifyCustomerEmailCode'])
    ->middleware('throttle:10,1')->name('checkout.customer-email.verify-code');
Route::post('/checkout/customer-email/reset', [CheckoutController::class, 'resetVerifiedCheckoutCustomer'])
    ->middleware('throttle:10,1')->name('checkout.customer-email.reset');
Route::post('/checkout/process', [CheckoutController::class, 'process'])->name('checkout.process');
Route::get('/checkout/success', [CheckoutController::class, 'success'])->name('checkout.success');

// Email link routes for payment and quotation conversion
Route::get('/checkout/payment-resume/{token}', [CheckoutController::class, 'resumePayment'])->name('checkout.payment-resume');
Route::post('/checkout/payment-resume', [CheckoutController::class, 'processPaymentResume'])->name('checkout.process-payment-resume');
Route::post('/checkout/payment-resume/{token}/vehicles', [CheckoutController::class, 'updatePaymentResumeVehicles'])->name('checkout.payment-resume.vehicles');
Route::get('/checkout/quotation-convert/{token}', [CheckoutController::class, 'convertQuotationToBooking'])->name('checkout.quotation-convert');
Route::post('/checkout/quotation-convert/{token}/accept', [CheckoutController::class, 'acceptQuotation'])->name('checkout.quotation-accept');
Route::get('/checkout/quotation-payment/{token}', [CheckoutController::class, 'quotationToPayment'])->name('checkout.quotation-payment');

// WebXPay payment gateway routes
Route::get('/checkout/webxpay/redirect', [CheckoutController::class, 'webxpayRedirect'])->name('checkout.webxpay.redirect');
Route::get('/checkout/webxpay/callback', [CheckoutController::class, 'webxpayCallback'])->name('checkout.webxpay.callback');
Route::post('/checkout/webxpay/callback', [CheckoutController::class, 'webxpayCallback'])->name('checkout.webxpay.callback.post');
Route::post('/checkout/webxpay/notify', [CheckoutController::class, 'webxpayNotify'])->name('checkout.webxpay.notify');
Route::get('/checkout/webxpay/cancel', [CheckoutController::class, 'webxpayCancel'])->name('checkout.webxpay.cancel');
Route::get('/checkout/corporate-webxpay/{attempt}/redirect', [\App\Http\Controllers\CorporateWebXPayController::class, 'redirect'])
    ->middleware('signed')->whereUuid('attempt')->name('checkout.corporate-webxpay.redirect');
Route::get('/checkout/webxpay/corporate/cancel/{attempt}', [\App\Http\Controllers\CorporateWebXPayController::class, 'cancel'])
    ->middleware('signed')->whereUuid('attempt')->name('checkout.webxpay.corporate.cancel');
Route::match(['get', 'post'], '/checkout/webxpay/corporate/callback', [\App\Http\Controllers\CorporateWebXPayController::class, 'callback'])
    ->name('checkout.webxpay.corporate.callback');
Route::post('/checkout/webxpay/corporate/notify', [\App\Http\Controllers\CorporateWebXPayController::class, 'notify'])
    ->name('checkout.webxpay.corporate.notify');
Route::get('/checkout/staff-payment-links/{link}/redirect', [\App\Http\Controllers\StaffPaymentLinkController::class, 'redirect'])
    ->middleware('signed')->whereUuid('link')->name('checkout.staff-payment-link.redirect');
Route::post('/checkout/staff-payment-links/{link}/redirect', [\App\Http\Controllers\StaffPaymentLinkController::class, 'customerDetails'])
    ->middleware(['signed', 'throttle:20,1'])->whereUuid('link');
Route::get('/checkout/staff-payment-links/{link}/cancel', [\App\Http\Controllers\StaffPaymentLinkController::class, 'cancel'])
    ->middleware('signed')->whereUuid('link')->name('checkout.staff-payment-link.cancel');
Route::match(['get', 'post'], '/checkout/staff-payment-links/callback', [\App\Http\Controllers\StaffPaymentLinkController::class, 'callback'])
    ->name('checkout.staff-payment-link.callback');
Route::post('/checkout/staff-payment-links/notify', [\App\Http\Controllers\StaffPaymentLinkController::class, 'notify'])
    ->name('checkout.staff-payment-link.notify');

// Service-specific pages
Route::get('/point-to-point', [BookingController::class, 'pointToPoint'])->name('point-to-point');
Route::get('/corporate-transfers', [InquiryServicePageController::class, 'show'])
    ->defaults('slug', 'corporate-transfers')
    ->name('corporate-transfers');



// contact.store
Route::post('/contact', [InquiryController::class, 'store'])
    ->middleware('throttle:3,10')
    ->name('contact.store');

// Currency routes
Route::post('/currency/switch', [CurrencyController::class, 'switch'])->name('currency.switch');
Route::get('/currency/available', [CurrencyController::class, 'available'])->name('currency.available');

// Booking routes
// Support GET for search (so public search forms don't require CSRF tokens) while keeping POST for compatibility
Route::match(['get', 'post'], '/booking/search', [BookingController::class, 'search'])->name('booking.search');
Route::post('/booking/enquiry', [InquiryController::class, 'store'])
    ->middleware('throttle:5,10')
    ->name('booking.enquiry');
Route::post('/booking/request-quotation', [BookingController::class, 'requestQuotation'])
    ->middleware('throttle:3,10')->name('booking.request-quotation');
Route::get('/booking/status', [CustomerBookingStatusController::class, 'show'])->name('booking.status');
Route::post('/booking/status', [CustomerBookingStatusController::class, 'lookup'])
    ->middleware('throttle:10,1')
    ->name('booking.status.lookup');

// Quotation request route (alias for search page modal)
Route::post('/quotation/request', [BookingController::class, 'requestQuotation'])
    ->middleware('throttle:3,10')->name('quotation.request');

// Dynamic service configuration API routes
Route::get('/api/services/configuration', [BookingController::class, 'getServiceConfiguration'])->name('api.services.configuration');
Route::get('/api/services/{serviceCode}/form-config', [BookingController::class, 'getServiceFormConfig'])->name('api.services.form-config');
Route::get('/api/services/{serviceCode}/validation-rules', [BookingController::class, 'getServiceValidationRules'])->name('api.services.validation-rules');
Route::get('/api/services/{serviceCode}/packages', [ServicePackageController::class, 'getPackagesByService'])->name('api.services.packages');
// FAQ routes
Route::get('/faq', [FAQController::class, 'index'])->name('faq');
Route::get('/faq/category/{category}', [FAQController::class, 'category'])->name('faq.category');

// Rate Chart route (must be before dynamic CMS routes)
Route::get('/rate-chart', [RateChartController::class, 'index'])->name('rate-chart');

// Managed website pages live outside CMS content-type routes.
Route::get('/page/{slug}', [PageController::class, 'show'])->name('pages.show');
Route::get('/page-preview/{page}', [PageController::class, 'preview'])
    ->middleware('signed')->name('pages.preview');
Route::post('/page/{slug}/access', [PageController::class, 'access'])
    ->middleware('throttle:10,1')->name('pages.access');

// CMS Services own /services/{slug}; the controller retains legacy inquiry-page
// fallback so existing deployed service URLs continue to resolve during migration.
Route::get('/services/{slug}', [InquiryServicePageController::class, 'show'])
    ->name('inquiry-services.show');

// Named CMS discovery endpoints must precede the generic content catch-alls.
Route::get('/content/search', [CmsController::class, 'search'])->name('cms.search');
Route::get('/content/featured', [CmsController::class, 'featured'])->name('cms.featured');

// Public masked media route must precede the generic CMS catch-alls.
Route::get('/resources/{path}', [FileUploadController::class, 'assets'])
    ->where('path', '.*')
    // Public or signed media responses do not need browser session cookies.
    // Keep the remaining web security middleware while allowing the public
    // cache headers to work at the CDN edge.
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    ])
    ->name('resources.assets');

// Dynamic CMS content routes - these handle all content types dynamically
Route::get('/{parentType}/{childType}/{content}', [CmsController::class, 'nestedShow'])
    ->name('cms.nested-show')
    // Reserve /api for Laravel's API route collection. If an API route is
    // missing or stale in the route cache, the website CMS must not interpret
    // its segments as content types and throw a misleading CMS 404.
    ->where(['parentType' => '(?!api(?:/|$))[a-zA-Z0-9-_]+', 'childType' => '[a-zA-Z0-9-_]+', 'content' => '[a-zA-Z0-9-_]+']);
Route::get('/{parentType}/{childType}', [CmsController::class, 'nestedIndex'])
    ->name('cms.nested-index')
    ->where(['parentType' => '(?!api(?:/|$))[a-zA-Z0-9-_]+', 'childType' => '[a-zA-Z0-9-_]+']);

Route::get('/{contentType}', [PageController::class, 'showOrCmsIndex'])
    ->name('cms.index')
    ->where('contentType', '(?!api(?:/|$))[a-zA-Z0-9-_]+'); // Keep the /api namespace out of website content routing.

Route::get('/{contentType}/{content}', [CmsController::class, 'show'])
    ->name('cms.show')
    ->where('contentType', '(?!api(?:/|$))[a-zA-Z0-9-_]+') // Keep the /api namespace out of website content routing.
    ->where('content', '[a-zA-Z0-9-_]+'); // Simple pattern for content slugs

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

// Dynamic company favicons (normalized to valid ICO/PNG for Google Search & browsers)
Route::get('/favicon.ico', [FaviconController::class, 'ico'])->name('favicon.ico');
Route::get('/favicon.png', [FaviconController::class, 'png'])->name('favicon.png');
Route::get('/apple-touch-icon.png', [FaviconController::class, 'appleTouchIcon'])->name('apple-touch-icon');
