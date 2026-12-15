<?php

use App\Http\Controllers\Api\Website\WebsiteSettingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

it('covers every Phase 6 content service and inquiry view in the retained scoped page bundle', function () {
    $root = dirname(__DIR__, 2);
    $views = [
        'about.blade.php', 'contact.blade.php', 'faq.blade.php',
        'point-to-point.blade.php', 'corporate-transfers.blade.php', 'rate-chart.blade.php',
        'cms/index.blade.php', 'cms/show.blade.php', 'cms/search.blade.php', 'cms/featured.blade.php',
        'inquiry/service-page.blade.php',
    ];

    foreach ($views as $view) {
        expect(file_exists($root . '/resources/views/' . $view))->toBeTrue();
    }

    $css = file_get_contents($root . '/public/assets/css/themes/theme-04/pages.css');
    foreach (['about', 'contact', 'inquiry', 'faq', 'cms-index', 'cms-show', 'cms-search',
        'cms-featured', 'point-to-point', 'corporate-transfers', 'inquiry-services-show', 'rate-chart'] as $slug) {
        expect($css)->toContain(".theme-page-{$slug}");
    }
});

it('keeps every inquiry builder section and form owner intact', function () {
    $root = dirname(__DIR__, 2);
    $page = file_get_contents($root . '/resources/views/inquiry/service-page.blade.php');

    foreach (['hero', 'form_block', 'content_block', 'features', 'services', 'benefits', 'faq', 'contact_info'] as $section) {
        expect($page)->toContain("@case('{$section}')")
            ->and(file_exists($root . "/resources/views/inquiry/sections/{$section}.blade.php"))->toBeTrue();
    }

    expect($page)->toContain("@include('partials.seo'")
        ->and(file_get_contents($root . '/resources/views/inquiry/partials/form.blade.php'))
        ->toContain('method="POST"')->toContain('@csrf');
});

it('publishes complete manifest metadata while returning only released selector options', function () {
    $manifest = config('website_themes.themes');
    expect(array_keys($manifest))->toBe(['default', 'theme-04'])
        ->and($manifest['theme-04']['label'])->not->toBeEmpty()
        ->and($manifest['theme-04']['description'])->not->toBeEmpty()
        ->and($manifest['theme-04']['preview'])->toEndWith('theme-04-preview.svg')
        ->and($manifest['theme-04']['released'])->toBeTrue();

    $source = file_get_contents((new ReflectionClass(WebsiteSettingController::class))->getFileName());
    expect($source)->toContain("'theme_options' => \$this->releasedThemeOptions()")
        ->toContain('collect(get_allowed_themes())')
        ->toContain("The selected website theme is not available.");
});

it('invalidates the active theme cache and sanitizes stale stored identifiers', function () {
    Cache::put('active_theme_setting', 'theme-02', 3600);
    app(App\Services\WebsiteSettingsService::class)->clearCache('active_theme');
    expect(Cache::has('active_theme_setting'))->toBeFalse()
        ->and(normalize_theme_identifier('theme-02'))->toBe('default')
        ->and(normalize_theme_identifier('theme-03'))->toBe('default')
        ->and(normalize_theme_identifier('theme-04'))->toBe('theme-04');
});

it('keeps representative public routes available for the retained theme', function () {
    $routes = ['home', 'about', 'contact', 'inquiry', 'faq', 'point-to-point', 'corporate-transfers',
        'rate-chart', 'cms.index', 'cms.search', 'cms.featured', 'inquiry-services.show', 'booking.status', 'checkout'];

    Cache::put('active_theme_setting', 'theme-04', 60);
    $websiteSettings = Mockery::mock(App\Services\WebsiteSettingsService::class);
    $websiteSettings->shouldReceive('get')->with('active_theme', 'default')->andReturn('theme-04');
    app()->instance(App\Services\WebsiteSettingsService::class, $websiteSettings);
    expect(get_active_theme())->toBe('theme-04');

    foreach ($routes as $name) {
        expect(app('router')->getRoutes()->getByName($name))->not->toBeNull();
    }

    Cache::forget('active_theme_setting');
});

