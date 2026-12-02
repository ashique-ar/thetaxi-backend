<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class SeasonalChristmasThemeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::dropIfExists('website_settings');
        Schema::create('website_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code')->nullable();
            $table->decimal('exrate', 12, 4)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        \Illuminate\Support\Facades\DB::table('currencies')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'code' => 'USD',
            'exrate' => 1.0,
        ]);

        Schema::dropIfExists('footer_links');
        Schema::create('footer_links', function (Blueprint $table): void {
            $table->id();
            $table->string('section')->nullable();
            $table->string('title')->nullable();
            $table->string('url')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code')->nullable();
            $table->decimal('exrate', 12, 4)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        \Illuminate\Support\Facades\DB::table('currencies')->insert([
            'id' => '00000000-0000-0000-0000-000000000001',
            'code' => 'USD',
            'exrate' => 1.0,
        ]);

        Schema::dropIfExists('footer_links');
        Schema::dropIfExists('website_settings');
        Schema::dropIfExists('business_settings');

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
        $this->assertStringContainsString('seasonal-t1-card-ribbon', $t1Card);

        $this->assertStringContainsString('seasonal-t4-header-accent', $t4Header);
        $this->assertStringContainsString('seasonal-t4-hero-emblem', $t4Hero);
        $this->assertStringContainsString('seasonal-t4-footer-accent', $t4Footer);

        foreach ([$t4Header, $t4Hero, $t4Footer] as $t4Markup) {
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

        $this->assertStringContainsString('seasonal-t2-aurora', $t2Hero);
        $this->assertStringContainsString('seasonal-t3-lantern', $t3Hero);
        $this->assertStringContainsString('seasonal-t4-frost-glide', $snowfall);
        $this->assertStringContainsString('seasonal-t1-snow-sway', $snowfall);
        $this->assertStringContainsString('seasonal-t2-drift', $snowfall);
        $this->assertStringContainsString('seasonal-t3-starlight', $snowfall);
    }
}
