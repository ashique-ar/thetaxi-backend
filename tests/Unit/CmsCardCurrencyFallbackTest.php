<?php

use App\Services\ResponsiveMediaVariantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use App\Models\BusinessSetting;
use App\Models\Currency;
use App\Support\InstallationCacheKey;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::forget(InstallationCacheKey::make('global_settings_flattened_global'));
    Currency::create([
        'code' => 'GBP',
        'name' => 'Pound Sterling',
        'symbol' => '£',
        'exrate' => '1',
        'decimal_places' => 2,
    ]);
    $this->mock(ResponsiveMediaVariantService::class, function ($mock) {
        $mock->shouldReceive('srcset')->andReturnNull();
        $mock->shouldReceive('dimensions')->andReturnNull();
    });
});

it('uses the installation currency when a CMS card has no item currency', function () {
    BusinessSetting::create(['type' => 'default_currency', 'value' => 'gbp']);
    Cache::forget(InstallationCacheKey::make('global_settings_flattened_global'));

    $html = view('components.cms-card', [
        'item' => (object) [
            'title' => 'Sample transfer',
            'slug' => 'sample-transfer',
            'content_type_path' => 'services',
            'price' => 12345,
            'price_currency' => null,
        ],
        'showPrice' => true,
    ])->render();

    expect($html)->toContain('GBP 12,345')->not->toContain('USD 12,345');
});

it('does not display a CMS amount without an item or installation currency', function () {
    $html = view('components.cms-card', [
        'item' => (object) [
            'title' => 'Sample transfer',
            'slug' => 'sample-transfer',
            'content_type_path' => 'services',
            'price' => 12345,
            'price_currency' => null,
        ],
        'showPrice' => true,
    ])->render();

    expect($html)->not->toContain('12,345')->not->toContain('USD');
});

it('uses the configured currency for homepage CMS card prices', function () {
    $source = file_get_contents(resource_path('views/partials/homepage-cms-section.blade.php'));

    expect($source)
        ->toMatch('/price_currency[^\n]*default_currency/')
        ->not->toContain("?? 'USD'");
});
