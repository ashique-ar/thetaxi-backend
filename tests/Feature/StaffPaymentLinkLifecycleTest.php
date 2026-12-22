<?php

use App\Models\Finance\StaffPaymentLink;
use App\Services\StaffPaymentLinkService;
use App\Services\WebXPayService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createLifecyclePaymentLink(array $overrides = []): StaffPaymentLink
{
    return StaffPaymentLink::query()->create(array_merge([
        'created_user_id' => null,
        'order_id' => 'PL'.strtoupper(Str::random(24)),
        'amount' => 2500,
        'currency' => 'LKR',
        'gateway_amount' => 2500,
        'gateway_currency' => 'LKR',
        'fx_rate_to_lkr' => 1,
        'gateway_fx_rate_to_lkr' => 1,
        'fx_rate_at' => now(),
        'gateway_payload' => 'encrypted-payload',
        'status' => 'initiated',
        'expires_at' => now()->addDay(),
    ], $overrides));
}

function staffPaymentLinkLifecycleService(): StaffPaymentLinkService
{
    return new StaffPaymentLinkService(Mockery::mock(WebXPayService::class));
}

it('records a verified successful payment and treats duplicate success callbacks idempotently', function (): void {
    $link = createLifecyclePaymentLink();
    $service = staffPaymentLinkLifecycleService();
    $verification = ['verified' => true, 'success' => true, 'order_id' => $link->order_id, 'transaction_id' => 'TX-100', 'status_code' => '00'];

    expect($service->complete($verification, 'server_notification'))->toBeTrue()
        ->and($service->complete($verification, 'browser_callback'))->toBeTrue();

    $link->refresh();
    expect($link->status)->toBe('paid')
        ->and($link->paid_at)->not->toBeNull()
        ->and($link->gateway_transaction_id)->toBe('TX-100')
        ->and($link->gateway_payload)->toBeNull()
        ->and($link->statusEvents()->count())->toBe(1)
        ->and($link->statusEvents()->first()->source)->toBe('server_notification');
});

it('does not change payment status when callback verification has not succeeded', function (): void {
    $link = createLifecyclePaymentLink();

    expect(staffPaymentLinkLifecycleService()->complete([
        'verified' => false,
        'success' => false,
        'order_id' => $link->order_id,
    ]))->toBeNull();

    expect($link->fresh()->status)->toBe('initiated')
        ->and($link->statusEvents()->count())->toBe(0);
});

it('records a failed response and reconciles a later verified paid response', function (): void {
    $link = createLifecyclePaymentLink();
    $service = staffPaymentLinkLifecycleService();

    expect($service->complete(['verified' => true, 'success' => false, 'order_id' => $link->order_id, 'status_code' => '15'], 'browser_callback'))->toBeFalse();
    expect($service->complete(['verified' => true, 'success' => true, 'order_id' => $link->order_id, 'transaction_id' => 'TX-101'], 'server_notification'))->toBeTrue();

    expect($link->fresh()->status)->toBe('paid')
        ->and($link->statusEvents()->pluck('to_status')->all())->toBe(['failed', 'paid']);
});

it('expires initiated links and records the expiry transition', function (): void {
    $link = createLifecyclePaymentLink(['expires_at' => now()->subSecond()]);

    expect(staffPaymentLinkLifecycleService()->expireDue())->toBe(1)
        ->and($link->fresh()->status)->toBe('expired')
        ->and($link->fresh()->gateway_payload)->toBeNull()
        ->and($link->statusEvents()->pluck('to_status')->all())->toBe(['expired']);
});

it('cancels an initiated link and ignores later verified failure notifications', function (): void {
    $link = createLifecyclePaymentLink();
    $service = staffPaymentLinkLifecycleService();

    expect($service->cancel((string) $link->id))->toBe('cancelled')
        ->and($service->complete(['verified' => true, 'success' => false, 'order_id' => $link->order_id], 'server_notification'))->toBeFalse()
        ->and($link->fresh()->status)->toBe('cancelled')
        ->and($link->fresh()->gateway_payload)->toBeNull()
        ->and($link->statusEvents()->pluck('to_status')->all())->toBe(['cancelled']);
});

it('does not downgrade paid links when a later failed callback arrives', function (): void {
    $link = createLifecyclePaymentLink(['status' => 'paid', 'gateway_transaction_id' => 'TX-102', 'paid_at' => now()]);

    expect(staffPaymentLinkLifecycleService()->complete([
        'verified' => true,
        'success' => false,
        'order_id' => $link->order_id,
        'status_code' => '15',
    ]))->toBeTrue();

    expect($link->fresh()->status)->toBe('paid')
        ->and($link->statusEvents()->count())->toBe(0);
});

it('reconciles a missed WebXPay success into the link and its status history', function (): void {
    $link = createLifecyclePaymentLink(['status' => 'expired', 'expires_at' => now()->subDay()]);
    $gateway = Mockery::mock(WebXPayService::class);
    $gateway->shouldReceive('canRetrieveTransactions')->once()->andReturnTrue();
    $gateway->shouldReceive('retrieveTransactionByMerchantReference')->once()->with($link->order_id)->andReturn([
        'status' => 'completed',
        'merchant_ref' => $link->order_id,
        'transaction_details' => ['amount' => '2500.00', 'currency' => 'LKR', 'transaction_id' => 'TX-200'],
    ]);

    $result = (new StaffPaymentLinkService($gateway))->reconcileDue();

    expect($result)->toBe(['checked' => 1, 'updated' => 1, 'configured' => true])
        ->and($link->fresh()->status)->toBe('paid')
        ->and($link->fresh()->gateway_transaction_id)->toBe('TX-200')
        ->and($link->statusEvents()->latest('occurred_at')->first()->source)->toBe('provider_reconciliation');
});
