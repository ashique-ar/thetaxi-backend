<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function () {
    \App\Models\Currency::create([
        'code' => 'USD',
        'name' => 'US Dollar',
        'symbol' => '$',
        'exrate' => '1',
        'decimal_places' => 2,
    ]);
});

it('returns an empty cart summary without creating a cart record', function () {
    get(route('cart.get'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('items', [])
        ->assertJsonPath('count', 0);

    $this->assertDatabaseCount('carts', 0);

    get(route('cart.summary'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('cart_count', 0)
        ->assertJsonPath('total', '0');

    $this->assertDatabaseCount('carts', 0);
});
