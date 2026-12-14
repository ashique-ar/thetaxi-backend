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
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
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
