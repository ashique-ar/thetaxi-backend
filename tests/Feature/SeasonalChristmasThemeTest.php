<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class SeasonalChristmasThemeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['booking_form_tabs', 'footer_links', 'navigation_menus', 'cms_contents', 'cms_content_types', 'currencies', 'website_settings', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (['business_settings', 'website_settings'] as $table) {
            Schema::create($table, function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->text('value')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('currencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code')->nullable();
            $table->decimal('exrate', 12, 4)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('currencies')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'code' => 'USD',
            'exrate' => 1.0,
        ]);

        Schema::create('cms_content_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('cms_contents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('cms_content_type_id')->nullable();
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->integer('display_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('navigation_menus', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('title')->nullable();
            $table->string('url')->nullable();
            $table->boolean('show_in_header')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('footer_links', function (Blueprint $table): void {
            $table->id();
            $table->string('footer_section')->nullable();
            $table->string('title')->nullable();
            $table->string('url')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('booking_form_tabs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->boolean('enabled')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        View::share('errors', new ViewErrorBag());
    }

    protected function tearDown(): void
    {
        foreach (['booking_form_tabs', 'footer_links', 'navigation_menus', 'cms_contents', 'cms_content_types', 'currencies', 'website_settings', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_seasonal_effects_are_disabled_when_setting_is_off(): void
    {
        $heroDisabled = View::make('partials.themes.theme-04.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => false,
        ])->render();
        $this->assertStringNotContainsString('seasonal-t4-hero-emblem', $heroDisabled);

        $t1HeroDisabled = View::make('partials.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => false,
        ])->render();
        $this->assertStringNotContainsString('seasonal-t1-hero-ornament', $t1HeroDisabled);
    }

    public function test_theme_1_and_theme_4_christmas_accents_do_not_overlap_and_all_themes_render(): void
    {
        $t1Lights = View::make('partials.seasonal-accent', ['type' => 't1-lights'])->render();
        $t1Hero = View::make('partials.seasonal-accent', ['type' => 't1-hero'])->render();
        $t1Card = View::make('partials.seasonal-accent', ['type' => 't1-card'])->render();

        $t4Header = View::make('partials.themes.theme-04.header', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();
        $t4Hero = View::make('partials.themes.theme-04.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();
        $t4Footer = View::make('partials.themes.theme-04.footer', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();

        $this->assertStringContainsString('seasonal-t1-lights__bulb', $t1Lights);
        $this->assertStringContainsString('seasonal-t1-hero-ornament', $t1Hero);
        $this->assertStringContainsString('seasonal-t1-card-cap', $t1Card);

        $t4Booking = View::make('partials.themes.theme-04.booking-form', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();

        $this->assertStringContainsString('seasonal-t4-header-accent', $t4Header);
        $this->assertStringContainsString('seasonal-t4-hero-emblem', $t4Hero);
        $this->assertStringContainsString('seasonal-t4-cap--hero', $t4Hero);
        $this->assertStringContainsString('seasonal-t4-cap--booking', $t4Booking);
        $this->assertStringContainsString('seasonal-t4-footer-accent', $t4Footer);
        $this->assertStringContainsString('seasonal-t4-cap--footer', $t4Footer);

        foreach ([$t4Header, $t4Hero, $t4Booking, $t4Footer] as $t4Markup) {
            $this->assertStringNotContainsString('seasonal-hat', $t4Markup);
            $this->assertStringNotContainsString('seasonal-t1-', $t4Markup);
        }

        $t2Hero = View::make('partials.themes.theme-02.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();
        $t3Hero = View::make('partials.themes.theme-03.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => true,
        ])->render();
        $snowfall = View::make('partials.seasonal-snowfall')->render();

        $t4Card = View::make('partials.seasonal-accent', ['type' => 't4-card', 'variant' => 'card'])->render();

        $this->assertStringContainsString('seasonal-t4-cap--card', $t4Card);
        $this->assertStringContainsString('seasonal-t2-aurora', $t2Hero);
        $this->assertStringContainsString('seasonal-t3-lantern', $t3Hero);
        $this->assertStringContainsString('seasonal-t4-frost-glide', $snowfall);
        $this->assertStringContainsString('t4-booking-panel__card', $snowfall);
        $this->assertStringContainsString('t4-testimonial-card', $snowfall);
        $this->assertStringContainsString('seasonal-t1-snow-sway', $snowfall);
        $this->assertStringContainsString('seasonal-t2-drift', $snowfall);
        $this->assertStringContainsString('seasonal-t3-starlight', $snowfall);
    }
}
