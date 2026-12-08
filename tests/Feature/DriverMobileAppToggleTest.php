<?php

use App\Services\WebsiteSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('driver version-check stays accessible and reports driver_mobile_app_enabled when disabled', function () {
    app(WebsiteSettingsService::class)->set('driver_mobile_app_enabled', false);

    $response = $this->getJson('/api/driver/version-check?version=1.0.0&platform=android');

    $response->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.driver_mobile_app_enabled', false);
});

test('driver mobile operational routes return 403 when driver_mobile_app_enabled is false', function () {
    app(WebsiteSettingsService::class)->set('driver_mobile_app_enabled', false);

    $this->postJson('/api/driver/auth/login', [])
        ->assertStatus(403)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'Driver mobile app is disabled by an administrator.');

    $this->getJson('/api/driver/onboarding/makes')
        ->assertStatus(403)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'Driver mobile app is disabled by an administrator.');
});
