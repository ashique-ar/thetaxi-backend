<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class SeasonalChristmasThemeTest extends TestCase
{
    use RefreshDatabase;
    public function test_seasonal_effects_are_disabled_when_setting_is_off(): void
    {
        $html = View::make('partials.seasonal-accent', ['type' => 't1-lights'])->render();
        $this->assertStringContainsString('seasonal-t1-lights', $html);

        $heroDisabled = View::make('partials.themes.theme-04.hero', [
            'settings' => [],
            'christmasEffectsEnabled' => false,
        ])->render();
        $this->assertStringNotContainsString('seasonal-t4-hero-emblem', $heroDisabled);
    }

    public function test_theme_1_and_theme_4_christmas_accents_do_not_overlap(): void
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

        $this->assertStringContainsString('seasonal-t2-aurora', $t2Hero);
        $this->assertStringContainsString('seasonal-t3-lantern', $t3Hero);
    }
}
