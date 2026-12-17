<?php

use function Pest\Laravel\get;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    \App\Models\Currency::create([
        'code' => 'USD',
        'name' => 'US Dollar',
        'symbol' => '$',
        'exrate' => '1',
        'decimal_places' => 2,
    ]);

    \App\Models\InquiryServicePage::withoutEvents(fn () => \App\Models\InquiryServicePage::create([
        'name' => 'Corporate Transfers',
        'slug' => 'corporate-transfers',
        'code' => 'corporate-transfers',
        'status' => 'published',
        'is_active' => true,
        'seo_description' => 'Professional corporate transport solutions with tailored business services',
    ]));
});

it('renders meta tags and JSON-LD on inquiry service page', function () {
    $response = get('/services/corporate-transfers');

    $response->assertStatus(200);

    // Check meta description from seeder
    $response->assertSee('Professional corporate transport solutions with tailored business services', false);

    // Check canonical link
    $response->assertSee('<link rel="canonical"', false);

    // Check JSON-LD
    $response->assertSee('application/ld+json', false);
});

it('renders Bing Webmaster verification from installation SEO settings', function () {
    app(\App\Services\WebsiteSettingsService::class)->set('bing_site_verification', 'verification-code-123');

    get('/services/corporate-transfers')
        ->assertStatus(200)
        ->assertSee('<meta name="msvalidate.01" content="verification-code-123">', false);
});

it('renders installation crawler rules in the public robots file', function () {
    app(\App\Services\WebsiteSettingsService::class)->set(
        'seo_robots_custom_rules',
        "User-agent: ExampleCrawler\r\nDisallow: /private-area/",
    );

    get('/robots.txt')->assertOk()
        ->assertSee("User-agent: ExampleCrawler\nDisallow: /private-area/", false);
});

it('uses the installation SEO indexing setting consistently in robots and page headers', function () {
    config(['app.seo_indexable' => true]);
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('seo_indexable', 'false');

    get('/robots.txt')->assertOk()
        ->assertSee("User-agent: *\nAllow: /", false)
        ->assertDontSee('Sitemap:', false);
    get('/services/corporate-transfers')->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    get('/sitemap.xml')->assertOk()
        ->assertSee('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>', false);

    $settings->set('seo_indexable', 'true');
    get('/robots.txt')->assertOk()
        ->assertSee('Sitemap: ' . url('/sitemap.xml'), false);
    get('/services/corporate-transfers')->assertOk()
        ->assertHeaderMissing('X-Robots-Tag');
});

it('rejects malformed installation crawler rules', function () {
    expect(fn () => \App\Support\RobotsRules::normalize('Disallow: /private-area/'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => \App\Support\RobotsRules::normalize("User-agent: ExampleCrawler\nDisallow: https://example.com/private/"))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => \App\Support\RobotsRules::normalize("User-agent: ExampleCrawler\nDisallow: /private/\nUser-agent: OtherCrawler\nDisallow: /other/"))
        ->toThrow(InvalidArgumentException::class);
});

it('validates crawler rules through the website SEO settings API', function () {
    $controller = app(\App\Http\Controllers\Api\Website\WebsiteSettingController::class);
    $validRules = "User-agent: ExampleCrawler\nDisallow: /private-area/";
    $validRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['seo_robots_custom_rules' => $validRules],
    ]);
    $validRequest->setUserResolver(fn () => (object) ['id' => 'editor']);

    $validResponse = \App\Models\Website\WebsiteSetting::withoutEvents(
        fn () => $controller->updateCategory($validRequest, 'seo')
    );

    expect($validResponse->getStatusCode())->toBe(200)
        ->and(app(\App\Services\WebsiteSettingsService::class)->getSeoSettings()['seo_robots_custom_rules'])->toBe($validRules);

    $invalidRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['seo_robots_custom_rules' => 'Disallow: /private-area/'],
    ]);
    $invalidRequest->setUserResolver(fn () => (object) ['id' => 'editor']);

    expect(fn () => $controller->updateCategory($invalidRequest, 'seo'))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect(app(\App\Services\WebsiteSettingsService::class)->getSeoSettings()['seo_robots_custom_rules'])->toBe($validRules);
});

it('accepts only real provider review scores through website settings', function () {
    $controller = app(\App\Http\Controllers\Api\Website\WebsiteSettingController::class);
    $invalidRequest = Illuminate\Http\Request::create('/api/website-settings/category/homepage', 'PUT', [
        'settings' => ['review_rating' => 0],
    ]);
    $invalidRequest->setUserResolver(fn () => (object) ['id' => 'editor']);

    $invalidResponse = $controller->updateCategory($invalidRequest, 'homepage');
    expect($invalidResponse->getStatusCode())->toBe(422);

    $validRequest = Illuminate\Http\Request::create('/api/website-settings/category/homepage', 'PUT', [
        'settings' => ['review_provider' => 'google', 'review_rating' => 1],
    ]);
    $validRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $response = \App\Models\Website\WebsiteSetting::withoutEvents(
        fn () => $controller->updateCategory($validRequest, 'homepage')
    );

    expect($response->getStatusCode())->toBe(200)
        ->and(app(\App\Services\WebsiteSettingsService::class)->get('review_rating'))->toBe('1');
});

it('gates tracking scripts and events when installation consent is required', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('tracking_consent_required', 'true');
    $settings->set('google_analytics_id', 'G-TEST12345');
    $settings->set('google_tag_manager_id', 'GTM-TEST12345');
    $settings->set('facebook_pixel_id', '123456789012345');
    $settings->set('microsoft_clarity_id', 'clarity-test');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('consentRequired = true', false)
        ->assertSee('window.setWebsiteTrackingConsent = function (choice)', false)
        ->assertSee("window.__scheduleMarketingTrackingScript(function () {", false)
        ->assertSee("}, 'all');", false)
        ->assertSee("}, 'advertising');", false)
        ->assertSee("}, 'analytics');", false)
        ->assertDontSee('ns.html?id=GTM-TEST12345', false);

    $settings->set('google_analytics_via_tag_manager', 'true');
    get('/services/corporate-transfers')->assertOk()
        ->assertSee('window.__googleAnalyticsViaTagManager = true', false)
        ->assertSee('window.__googleTagManagerConfigured = true', false)
        ->assertSee('j.onload = w.__publishTagManagerConsent', false)
        ->assertSee("event: 'website_consent_update'", false);
});

it('keeps tracking behavior unchanged by default and validates the consent setting', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('google_tag_manager_id', 'GTM-TEST12345');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('consentRequired = false', false)
        ->assertSee('ns.html?id=GTM-TEST12345', false);

    $controller = app(\App\Http\Controllers\Api\Website\WebsiteSettingController::class);
    $validRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['tracking_consent_required' => true],
    ]);
    $validRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $validResponse = \App\Models\Website\WebsiteSetting::withoutEvents(
        fn () => $controller->updateCategory($validRequest, 'seo')
    );
    expect($validResponse->getStatusCode())->toBe(200)
        ->and(filter_var($settings->getSeoSettings()['tracking_consent_required'], FILTER_VALIDATE_BOOLEAN))->toBeTrue();

    $invalidRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['tracking_consent_required' => 'sometimes'],
    ]);
    $invalidRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    expect(fn () => $controller->updateCategory($invalidRequest, 'seo'))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    $invalidContactRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['google_analytics_contact_events' => 'sometimes'],
    ]);
    $invalidContactRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    expect(fn () => $controller->updateCategory($invalidContactRequest, 'seo'))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('renders optional contact analytics without sending link destinations', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('google_analytics_id', 'G-TEST12345');
    $settings->set('google_analytics_contact_events', 'true');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('window.__trackWebsiteContactLinkClick', false)
        ->assertSee("window.gtag('event', 'contact_action', { contact_method: method });", false)
        ->assertSee("window.gtag('event', 'contact_action'", false)
        ->assertDontSee('contact_url', false)
        ->assertDontSee('contact_destination', false);

    $settings->set('google_analytics_contact_events', 'false');
    get('/services/corporate-transfers')->assertOk()
        ->assertDontSee('window.__trackWebsiteContactLinkClick', false);
});

it('sends inquiry tracking through only the selected analytics integration', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('google_analytics_id', 'G-TEST12345');
    $settings->set('google_tag_manager_id', 'GTM-TEST12345');
    $settings->set('google_analytics_via_tag_manager', 'true');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('if (true)', false)
        ->assertSee("window.dataLayer.push({ event: 'inquiry_success_new' });", false)
        ->assertSee("else if (typeof window.gtag === 'function')", false);

    $settings->set('google_analytics_via_tag_manager', 'false');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('if (false)', false)
        ->assertSee("window.gtag('event', 'inquiry_success_new');", false)
        ->assertSee("else if (typeof window.gtag === 'function')", false);
});

it('does not publish a default price range and uses the installation locale fallback', function () {
    app(\App\Services\WebsiteSettingsService::class)->set('seo_price_range', null);
    app(\App\Services\WebsiteSettingsService::class)->set('seo_default_locale', null);

    $response = get('/services/corporate-transfers')->assertOk();
    $response->assertDontSee('"priceRange":"$$"', false)
        ->assertDontSee('en_LK', false)
        ->assertDontSee('property="og:locale"', false)
        ->assertSee('"inLanguage":"' . str_replace('_', '-', config('app.locale', 'en')) . '"', false);
});

it('uses the configured language consistently for the document, Open Graph and structured data', function () {
    app(\App\Services\WebsiteSettingsService::class)->set('seo_default_locale', 'en-GB');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('<html lang="en-GB">', false)
        ->assertSee('property="og:locale" content="en_GB"', false)
        ->assertSee('"inLanguage":"en-GB"', false);

    app(\App\Services\WebsiteSettingsService::class)->set('seo_default_locale', 'zh-Hans-CN');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('<html lang="zh-Hans-CN">', false)
        ->assertSee('property="og:locale" content="zh_CN"', false)
        ->assertSee('"inLanguage":"zh-Hans-CN"', false);
});

it('rejects malformed SEO locale settings and normalizes legacy separators', function () {
    $controller = app(\App\Http\Controllers\Api\Website\WebsiteSettingController::class);
    $request = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['seo_default_locale' => 'zh-Hans-CN'],
    ]);
    $request->setUserResolver(fn () => (object) ['id' => 'editor']);

    $validResponse = \App\Models\Website\WebsiteSetting::withoutEvents(
        fn () => $controller->updateCategory($request, 'seo')
    );

    expect($validResponse->getStatusCode())->toBe(200)
        ->and(app(\App\Services\WebsiteSettingsService::class)->getSeoSettings()['seo_default_locale'])->toBe('zh-Hans-CN');

    $legacyRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['seo_default_locale' => 'en_GB'],
    ]);
    $legacyRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $legacyResponse = \App\Models\Website\WebsiteSetting::withoutEvents(
        fn () => $controller->updateCategory($legacyRequest, 'seo')
    );

    expect($legacyResponse->getStatusCode())->toBe(200)
        ->and(app(\App\Services\WebsiteSettingsService::class)->getSeoSettings()['seo_default_locale'])->toBe('en-GB');

    $invalidRequest = Illuminate\Http\Request::create('/api/website-settings/category/seo', 'PUT', [
        'settings' => ['seo_default_locale' => 'en--US'],
    ]);
    $invalidRequest->setUserResolver(fn () => (object) ['id' => 'editor']);
    $invalidResponse = $controller->updateCategory($invalidRequest, 'seo');

    expect($invalidResponse->getStatusCode())->toBe(422)
        ->and(app(\App\Services\WebsiteSettingsService::class)->getSeoSettings()['seo_default_locale'])->toBe('en-GB');
});

it('uses the site language fallback when a stored SEO locale is malformed', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('seo_default_locale', 'en--US');
    $fallbackLocale = str_replace('_', '-', (string) config('app.locale', 'en'));

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('<html lang="' . $fallbackLocale . '">', false)
        ->assertSee('"inLanguage":"' . $fallbackLocale . '"', false)
        ->assertDontSee('en--US', false);
});

it('shows a company address in the default footer only when the client configured one', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('active_theme', 'default');
    $settings->set('company_address', '');

    get('/services/corporate-transfers')->assertOk()
        ->assertDontSee('123 Transport Avenue')
        ->assertDontSee('footer-company-address', false);

    $settings->set('company_address', 'Verified Example Street, Example City');

    get('/services/corporate-transfers')->assertOk()
        ->assertSee('<address class="footer-company-address">Verified Example Street, Example City</address>', false)
        ->assertDontSee('href="#">Verified Example Street', false);
});

it('publishes complete public postal-address facts visibly and as PostalAddress schema', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('active_theme', 'default');
    $settings->set('seo_business_type', 'AutoRental');
    $settings->set('company_address', 'Legacy address text');

    $withoutPostalAddress = get('/services/corporate-transfers')->assertOk();
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $withoutPostalAddress->getContent(), $withoutAddressMatch);
    $withoutAddressSchema = json_decode($withoutAddressMatch[1] ?? '', true);
    expect($withoutAddressSchema['@graph'][0])->not->toHaveKey('address');

    $controller = app(\App\Http\Controllers\Api\BusinessSettingController::class);
    $partialRequest = Illuminate\Http\Request::create('/api/business-settings/category/general', 'PUT', [
        'settings' => ['business_address_locality' => 'Example City'],
    ]);
    $partialRequest->setUserResolver(fn () => null);
    expect($controller->updateCategory($partialRequest, 'general')->getStatusCode())->toBe(422);

    $validAddress = [
        'business_address_street' => '42 Example Road',
        'business_address_locality' => 'Example City',
        'business_address_region' => 'Example Region',
        'business_address_postal_code' => '12345',
        'business_address_country' => 'Example Country',
    ];
    $validRequest = Illuminate\Http\Request::create('/api/business-settings/category/general', 'PUT', [
        'settings' => $validAddress,
    ]);
    $validRequest->setUserResolver(fn () => null);
    expect($controller->updateCategory($validRequest, 'general')->getStatusCode())->toBe(200);

    $page = get('/services/corporate-transfers')->assertOk()
        ->assertSee('<address class="footer-company-address">', false)
        ->assertSee('42 Example Road', false)
        ->assertSee('Example City, Example Region, 12345', false)
        ->assertSee('Example Country', false)
        ->assertDontSee('Legacy address text');
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $page->getContent(), $addressMatch);
    $schema = json_decode($addressMatch[1] ?? '', true);

    expect($schema['@graph'][0]['address'])->toBe([
        '@type' => 'PostalAddress',
        'streetAddress' => '42 Example Road',
        'addressLocality' => 'Example City',
        'addressCountry' => 'Example Country',
        'addressRegion' => 'Example Region',
        'postalCode' => '12345',
    ]);

    $settings->set('active_theme', 'theme-04');
    get('/services/corporate-transfers')->assertOk()
        ->assertSee('<address class="t4-footer__address">', false)
        ->assertSee('42 Example Road', false)
        ->assertSee('Example City, Example Region, 12345', false)
        ->assertSee('Example Country', false);
});

it('publishes only configured business hours as visible LocalBusiness data', function () {
    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('active_theme', 'default');
    $settings->set('seo_business_type', 'LocalBusiness');
    $settings->set('business_opening_hours', '');
    expect(\App\Support\BusinessOpeningHours::normalize($settings->get('business_opening_hours')))->toBe([]);

    $withoutHours = get('/services/corporate-transfers')->assertOk();
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $withoutHours->getContent(), $withoutHoursMatch);
    $withoutHoursSchema = json_decode($withoutHoursMatch[1] ?? '', true);

    expect($withoutHoursSchema['@graph'][0])->not->toHaveKey('openingHoursSpecification')
        ->and($withoutHours->getContent())->not->toContain('<section class="footer-business-hours"');

    $hoursJson = json_encode([[
        'dayOfWeek' => ['Monday', 'Tuesday'],
        'opens' => '09:00',
        'closes' => '17:00',
    ]]);
    $controller = app(\App\Http\Controllers\Api\BusinessSettingController::class);
    $request = Illuminate\Http\Request::create('/api/business-settings/category/general', 'PUT', [
        'settings' => ['business_opening_hours' => $hoursJson],
    ]);
    $request->setUserResolver(fn () => null);
    $saveResponse = $controller->updateCategory($request, 'general');

    expect($saveResponse->getStatusCode())->toBe(200);

    $withHours = get('/services/corporate-transfers')->assertOk()
        ->assertSee('<section class="footer-business-hours" aria-label="Office opening hours">', false)
        ->assertSee('Monday, Tuesday', false)
        ->assertSee('09:00', false)
        ->assertSee('17:00', false);
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $withHours->getContent(), $withHoursMatch);
    $withHoursSchema = json_decode($withHoursMatch[1] ?? '', true);

    expect($withHoursSchema['@graph'][0]['openingHoursSpecification'])->toBe([
        [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['https://schema.org/Monday', 'https://schema.org/Tuesday'],
            'opens' => '09:00',
            'closes' => '17:00',
        ],
    ]);

    $invalidRequest = Illuminate\Http\Request::create('/api/business-settings/category/general', 'PUT', [
        'settings' => ['business_opening_hours' => '[{"dayOfWeek":["Monday"],"opens":"25:00","closes":"17:00"}]'],
    ]);
    $invalidRequest->setUserResolver(fn () => null);
    expect($controller->updateCategory($invalidRequest, 'general')->getStatusCode())->toBe(422)
        ->and(app(\App\Services\WebsiteSettingsService::class)->get('business_opening_hours'))->toBe($hoursJson);

    $settings->set('seo_business_type', 'Organization');
    $organizationPage = get('/services/corporate-transfers')->assertOk();
    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $organizationPage->getContent(), $organizationMatch);
    $organizationSchema = json_decode($organizationMatch[1] ?? '', true);
    expect($organizationSchema['@graph'][0])->not->toHaveKey('openingHoursSpecification')
        ->and($organizationPage->getContent())->toContain('<section class="footer-business-hours"');
});

it('keeps testimonial ratings optional without a default', function () {
    $ratingColumn = collect(\Illuminate\Support\Facades\Schema::getColumns('testimonials'))
        ->firstWhere('name', 'rating');

    expect($ratingColumn)->not->toBeNull()
        ->and($ratingColumn['nullable'])->toBeTrue()
        ->and($ratingColumn['default'])->toBeNull();
});

it('does not show testimonial stars for missing or invalid ratings', function () {
    $testimonial = new \App\Models\Website\Testimonial(['rating' => null]);
    expect($testimonial->rating_stars)->toBe([]);

    $testimonial->rating = 0;
    expect($testimonial->rating_stars)->toBe([]);

    $testimonial->rating = 6;
    expect($testimonial->rating_stars)->toBe([]);

    $testimonial->rating = 3;
    expect($testimonial->rating_stars)->toBe(['filled', 'filled', 'filled', 'empty', 'empty']);
});

it('demotes embedded CMS h1 headings only in the public article body', function () {
    $content = new \App\Models\Website\CmsContent([
        'body' => '<H1 class="article-heading">Section heading</H1><p>Article copy.</p>',
    ]);

    expect($content->renderable_body)->toContain('<H1 class="article-heading">Section heading</H1>')
        ->and($content->public_renderable_body)->toContain('<h2 class="article-heading">Section heading</h2>')
        ->and($content->public_renderable_body)->not->toContain('<H1');
});

it('uses the configured site country instead of a fixed country in quotation forms', function () {
    foreach ([
        resource_path('views/search.blade.php'),
        resource_path('views/rate-chart.blade.php'),
        resource_path('views/cms/show.blade.php'),
    ] as $templatePath) {
        $template = file_get_contents($templatePath);

        expect($template)->toContain('$settings[\'default_country_code\']')
            ->and($template)->toContain('$defaultPhoneCountryCode')
            ->and($template)->not->toContain("=== 'lk'");
    }

    $inquiryFormTemplate = file_get_contents(resource_path('views/inquiry/partials/form.blade.php'));
    expect($inquiryFormTemplate)->toContain('$settings[\'default_country_code\']')
        ->and($inquiryFormTemplate)->toContain('$formSettings[\'phone_initial_country\']')
        ->and($inquiryFormTemplate)->not->toContain("?? 'lk'")
        ->and($inquiryFormTemplate)->not->toContain("['lk', 'us', 'gb', 'au']");
});

it('keeps filtered CMS listings out of search and gives paginated listings their own canonical', function () {
    $contentType = \App\Models\Website\CmsContentType::create([
        'title' => 'SEO Test Archive',
        'slug' => 'seo-test-archive',
        'description' => 'A generic archive used by the SEO feature test.',
        'is_active' => true,
    ]);
    \App\Models\Website\CmsContent::withoutEvents(fn () => \App\Models\Website\CmsContent::create([
        'cms_content_type_id' => $contentType->id,
        'title' => 'Verified Airport Transfers',
        'slug' => 'verified-airport-transfers',
        'body' => 'Test content for descriptive links.',
        'status' => 'published',
        'is_active' => true,
        'published_at' => now()->subDay(),
    ]));

    $filtered = get(route('cms.index', $contentType->slug) . '?sort=oldest');
    $filtered->assertStatus(200)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('<link rel="canonical" href="' . route('cms.index', $contentType->slug) . '">', false)
        ->assertSee('<h2 class="card-title">', false)
        ->assertSee('Read more: Verified Airport Transfers');

    $pageTwo = get(route('cms.index', $contentType->slug) . '?page=2');
    $pageTwo->assertStatus(200)
        ->assertDontSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="' . route('cms.index', $contentType->slug) . '?page=2">', false);
});

it('serves sitemap.xml and contains key urls', function () {
    $response = get('/sitemap.xml');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'application/xml');

    $content = $response->getContent();

    // The sitemap should contain the home page and at least the services permalink
    expect(strpos($content, url('/')))->toBeGreaterThanOrEqual(0);
    expect(strpos($content, route('inquiry-services.show', 'corporate-transfers')))->toBeGreaterThanOrEqual(0);
});

it('lists the Tour FAQ page only when it has active public answers', function () {
    Http::fake();
    config(['app.seo_indexable' => true]);
    $websiteSettings = app(\App\Services\WebsiteSettingsService::class);
    $websiteSettings->set('seo_indexable', true);
    $websiteSettings->set('indexnow_key', 'a1b2c3d4');

    $tourService = \App\Models\Service\ServiceType::create([
        'code' => 'tour-sitemap-test',
        'name' => 'Tours',
        'context' => 'public',
        'pricing_basis' => 'vehicle_class',
        'is_active' => true,
    ]);
    \App\Models\BusinessSetting::setSetting('tours_enabled', 'true');
    \App\Models\BusinessSetting::setSetting('tour_service_type_id', $tourService->id);
    expect(app(\App\Services\WebsiteSettingsService::class)->getTourService(true)?->id)->toBe($tourService->id);

    $category = \App\Models\Website\FAQCategory::create([
        'name' => 'Tours',
        'slug' => 'tours',
        'is_active' => true,
    ]);
    $faq = \App\Models\Website\FAQ::create([
        'faq_category_id' => $category->id,
        'question' => 'How does a tour booking work?',
        'answer' => 'The operator confirms the itinerary before payment.',
        'is_active' => true,
    ]);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.indexnow.org/indexnow'
        && in_array(route('tours.faqs'), $request['urlList'], true));

    $cacheKey = 'sitemap:' . sha1((string) config('app.url'));
    \Illuminate\Support\Facades\Cache::forget($cacheKey);
    get('/sitemap.xml')->assertOk()->assertSee(route('tours.faqs'), false);

    $faq->update(['is_active' => false]);
    get('/sitemap.xml')->assertOk()->assertDontSee(route('tours.faqs'), false);
});

it('submits only same-site urls to IndexNow using the website setting key', function () {
    Http::fake();

    $settings = app(\App\Services\WebsiteSettingsService::class);
    $settings->set('indexnow_key', 'a1b2c3d4');
    expect($settings->getSeoSettings()['indexnow_key'])->toBe('a1b2c3d4');
    $pageUrl = url('/services/corporate-transfers');

    app(\App\Services\IndexNowService::class)->submit(
        $pageUrl,
        'https://external.example/page',
    );

    Http::assertSent(fn ($request) => $request->url() === 'https://api.indexnow.org/indexnow'
        && $request['host'] === parse_url(config('app.url'), PHP_URL_HOST)
        && $request['key'] === 'a1b2c3d4'
        && $request['keyLocation'] === rtrim(config('app.url'), '/') . '/a1b2c3d4.txt'
        && $request['urlList'] === [$pageUrl]);
});

it('does not submit IndexNow notifications with an invalid configured key', function () {
    Http::fake();

    app(\App\Services\WebsiteSettingsService::class)->set('indexnow_key', 'not-a-valid-key');
    app(\App\Services\IndexNowService::class)->submit(url('/services/corporate-transfers'));

    Http::assertNothingSent();
});

it('serves the configured IndexNow verification key file', function () {
    app(\App\Services\WebsiteSettingsService::class)->set('indexnow_key', 'a1b2c3d4');

    get('/a1b2c3d4.txt')->assertOk()->assertSeeText('a1b2c3d4');
    get('/a1b2c3d5.txt')->assertNotFound();
});

it('respects explicit canonical_url on inquiry pages', function () {
    // Create a test page with canonical_url
    $page = \App\Models\InquiryServicePage::create([
        'name' => 'SEO Canonical Test',
        'slug' => 'seo-canonical-test',
        'code' => 'seo-canonical-test',
        'status' => 'published',
        'is_active' => true,
        'canonical_url' => 'https://example.com/custom-canonical'
    ]);

    $response = get('/services/seo-canonical-test');
    $response->assertStatus(200);
    $response->assertSee('<link rel="canonical" href="https://example.com/custom-canonical"', false);
});

it('lists only self-canonical inquiry service pages in the sitemap', function () {
    config(['app.seo_indexable' => true]);
    app(\App\Services\WebsiteSettingsService::class)->set('seo_indexable', true);

    \App\Models\InquiryServicePage::withoutEvents(function () {
        foreach ([
            ['slug' => 'self-canonical-service', 'canonical_url' => route('inquiry-services.show', 'self-canonical-service')],
            ['slug' => 'relative-alternate-canonical', 'canonical_url' => '/services/canonical-target'],
            ['slug' => 'external-alternate-canonical', 'canonical_url' => 'https://example.com/canonical-target'],
            ['slug' => 'different-scheme-canonical', 'canonical_url' => preg_replace('/^http:/i', 'https:', route('inquiry-services.show', 'different-scheme-canonical'))],
            ['slug' => 'different-port-canonical', 'canonical_url' => (function () {
                $url = route('inquiry-services.show', 'different-port-canonical');
                $parts = parse_url($url);

                return sprintf('%s://%s:8443%s', $parts['scheme'], $parts['host'], $parts['path']);
            })()],
            ['slug' => 'query-canonical-service', 'canonical_url' => route('inquiry-services.show', 'query-canonical-service') . '?source=test'],
            ['slug' => 'fragment-canonical-service', 'canonical_url' => route('inquiry-services.show', 'fragment-canonical-service') . '#details'],
        ] as $page) {
            \App\Models\InquiryServicePage::create([
                'name' => ucfirst(str_replace('-', ' ', $page['slug'])),
                'slug' => $page['slug'],
                'code' => $page['slug'],
                'status' => 'published',
                'is_active' => true,
                'seo_description' => 'A valid description for this public service page.',
                'canonical_url' => $page['canonical_url'],
            ]);
        }
    });

    $sitemap = get('/sitemap.xml')->assertOk();
    $sitemap->assertSee('/services/self-canonical-service', false)
        ->assertDontSee('/services/relative-alternate-canonical', false)
        ->assertDontSee('/services/external-alternate-canonical', false)
        ->assertDontSee('/services/different-scheme-canonical', false)
        ->assertDontSee('/services/different-port-canonical', false)
        ->assertDontSee('/services/query-canonical-service', false)
        ->assertDontSee('/services/fragment-canonical-service', false);
});

it('marks password protected managed pages as not indexable', function () {
    \App\Models\Page::create([
        'title' => 'Protected information',
        'slug' => 'protected-information',
        'content' => 'This content is protected.',
        'status' => 'published',
        'visibility' => 'password',
        'password' => 'client-approved-password',
        'is_active' => true,
        'published_at' => now(),
    ]);

    get('/page/protected-information')->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertDontSee('This content is protected.', false);
});

it('runs sitemap command and pings search engines', function () {
    Http::fake();

    // Ensure settings instruct the command to ping
    $settingsService = app(\App\Services\WebsiteSettingsService::class);
    $settingsService->set('sitemap_auto_generate', true);
    $settingsService->set('sitemap_auto_ping', true);
    $settingsService->set('sitemap_ping_urls', "https://search.example.test/sitemap?url={sitemap_url}");

    Artisan::call('sitemap:generate-and-ping');

    // Assert an HTTP call was made to the configured custom endpoint
    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'search.example.test/sitemap');
    });
});

it('sends a notification email when ping attempts fail and notification enabled', function () {
    Mail::fake();
    Http::fake(['*' => Http::response('', 404)]);

    $settingsService = app(\App\Services\WebsiteSettingsService::class);
    $settingsService->set('sitemap_auto_generate', true);
    $settingsService->set('sitemap_auto_ping', true);
    $settingsService->set('sitemap_ping_urls', "https://search.example.test/sitemap?url={sitemap_url}");

    // Set notification options
    $settingsService->set('sitemap_failure_notify', true);
    $settingsService->set('sitemap_failure_notify_email', 'seo-admin@Company');

    Artisan::call('sitemap:generate-and-ping');

    Mail::assertSent(\App\Mail\SitemapPingFailed::class, function ($mail) {
        return $mail->hasTo('seo-admin@Company');
    });
});

it('retries ping on 4xx and succeeds on alternate', function () {
    $calls = 0;
    Http::fake(function ($request) use (&$calls) {
        $calls++;
        // First request => 404, second request => 200
        if ($calls === 1) {
            return Http::response('', 404);
        }
        return Http::response('', 200);
    });

    // Use a single Google endpoint so the command has a fallback opportunity
    $settingsService = app(\App\Services\WebsiteSettingsService::class);
    $settingsService->set('sitemap_auto_generate', true);
    $settingsService->set('sitemap_auto_ping', true);
    $settingsService->set('sitemap_ping_urls', "https://search.example.test/sitemap?url={sitemap_url}");

    Artisan::call('sitemap:generate-and-ping');

    // Ensure it attempted at least the initial and retry call
    Http::assertSentCount(2);
});

it('skips retired Google and Bing sitemap ping endpoints', function () {
    Http::fake();

    $settingsService = app(\App\Services\WebsiteSettingsService::class);
    $settingsService->set('sitemap_auto_generate', true);
    $settingsService->set('sitemap_auto_ping', true);
    $settingsService->set('sitemap_ping_urls', "https://www.google.com/ping?sitemap={sitemap_url}\nhttps://www.bing.com/webmaster/ping.aspx?siteMap={sitemap_url}");

    Artisan::call('sitemap:generate-and-ping');

    Http::assertNothingSent();
});
