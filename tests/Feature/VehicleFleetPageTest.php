<?php

namespace Tests\Feature;

use App\Models\Vehicle\VehicleGroup;
use App\Models\Website\WebsiteSetting;
use App\Services\WebsiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VehicleFleetPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_fleet_page_returns_404_when_disabled(): void
    {
        $response = $this->get('/fleet');

        $response->assertNotFound();
    }

    public function test_fleet_page_lists_only_active_opted_in_vehicle_groups_when_enabled(): void
    {
        WebsiteSetting::updateOrCreate(
            ['type' => 'fleet_page_enabled'],
            ['value' => '1']
        );
        app(WebsiteSettingsService::class)->clearCache('fleet_page_enabled');
        Cache::flush();

        $optedIn = VehicleGroup::create([
            'name' => 'Toyota Land Cruiser Prado',
            'is_active' => true,
            'show_on_fleet_page' => true,
            'passengers_count' => 7,
        ]);

        $notOptedIn = VehicleGroup::create([
            'name' => 'Hidden Sedan Group',
            'is_active' => true,
            'show_on_fleet_page' => false,
        ]);

        $inactiveOptedIn = VehicleGroup::create([
            'name' => 'Inactive Van Group',
            'is_active' => false,
            'show_on_fleet_page' => true,
        ]);

        $response = $this->get('/fleet');

        $response->assertOk();
        $response->assertSee($optedIn->name);
        $response->assertDontSee($notOptedIn->name);
        $response->assertDontSee($inactiveOptedIn->name);
    }

    public function test_fleet_page_renders_theme_04_showroom_layout_when_theme_04_active(): void
    {
        WebsiteSetting::updateOrCreate(['type' => 'fleet_page_enabled'], ['value' => '1']);
        WebsiteSetting::updateOrCreate(['type' => 'active_theme'], ['value' => 'theme-04']);
        app(WebsiteSettingsService::class)->clearCache();
        Cache::flush();

        VehicleGroup::create([
            'name' => 'Mercedes S-Class Executive',
            'is_active' => true,
            'show_on_fleet_page' => true,
            'is_featured' => true,
            'passengers_count' => 3,
        ]);

        $response = $this->get('/fleet');

        $response->assertOk();
        $response->assertSee('Executive Fleet Showroom');
        $response->assertSee('t4-spotlight');
        $response->assertSee('Mercedes S-Class Executive');
    }
}
