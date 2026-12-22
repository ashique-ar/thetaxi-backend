<?php

use App\Services\WebXPayService;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Request;

it('accepts both WebXPay response field orders used by the guide and team sample', function () {
    $opensslConfig = getenv('OPENSSL_CONF') ?: 'C:\\Program Files\\Herd\\resources\\app.asar.unpacked\\resources\\bin\\openssl.cnf';
    $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    if (is_file($opensslConfig)) {
        $options['config'] = $opensslConfig;
    }
    $key = openssl_pkey_new($options);
    expect($key)->not->toBeFalse();
    $publicKey = openssl_pkey_get_details($key)['key'];

    $service = (new ReflectionClass(WebXPayService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(WebXPayService::class, 'publicKey'))->setValue($service, $publicKey);

    $verify = function (string $payment) use ($service, $key) {
        openssl_private_encrypt($payment, $signature, $key);
        return $service->verifyPayment([
            'payment' => base64_encode($payment),
            'signature' => base64_encode($signature),
            'custom_fields' => base64_encode('booking-id|full|BK123|customer-id'),
        ]);
    };

    $documented = $verify('BK123-1790742818|TX123|2026-10-07 12:00:00|0|Transaction Approved|1');
    $teamSample = $verify('BK123-1790742818|TX123|2026-10-07 12:00:00|1|00|Transaction Approved');

    expect($documented['success'])->toBeTrue()
        ->and($documented['verified'])->toBeTrue()
        ->and($documented['status_code'])->toBe('0')
        ->and($documented['payment_gateway'])->toBe('1')
        ->and($documented['booking_number'])->toBe('BK123')
        ->and($teamSample['success'])->toBeTrue()
        ->and($teamSample['verified'])->toBeTrue()
        ->and($teamSample['status_code'])->toBe('00')
        ->and($teamSample['payment_gateway'])->toBe('1');
});

it('retrieves a provider transaction with Merchant API credentials', function (): void {
    Http::preventStrayRequests();
    Http::fake(['*' => Http::sequence()
        ->push(['token' => 'merchant-token'])
        ->push(['status' => 'completed', 'merchant_ref' => 'PL-123', 'transaction_details' => ['transaction_id' => 'TX-123']])]);

    $service = (new ReflectionClass(WebXPayService::class))->newInstanceWithoutConstructor();
    foreach ([
        'merchantApiUrl' => 'https://webxpay.example/index.php?route=api/merchant_api',
        'merchantNumber' => 'MID-123',
        'apiUsername' => 'api-user',
        'apiPassword' => 'api-password',
    ] as $property => $value) {
        (new ReflectionProperty(WebXPayService::class, $property))->setValue($service, $value);
    }

    expect($service->retrieveTransactionByMerchantReference('PL-123')['status'])->toBe('completed');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'apiLogin')
        && $request['merchant_number'] === 'MID-123');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'getTransactionByMerchantReference')
        && $request['merchant_ref'] === 'PL-123');
});

it('records each verified WebXPay callback through one canonical receipt write', function () {
    $controller = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/CheckoutController.php');
    $callback = substr($controller, strpos($controller, 'public function webxpayCallback'), strpos($controller, 'public function webxpayNotify') - strpos($controller, 'public function webxpayCallback'));
    $notify = substr($controller, strpos($controller, 'public function webxpayNotify'), strpos($controller, 'public function webxpayRedirect') - strpos($controller, 'public function webxpayNotify'));

    expect($callback)->toContain('$this->recordVerifiedWebXPayReceipt($lockedBooking, $verificationResult)')
        ->and($controller)->toContain("'idempotency_key' => 'webxpay:'")
        ->and($controller)->not->toContain('mock_callback_processing', 'webxpay_mock', 'public function mockGateway')
        ->and(substr_count($callback, '$this->recordGatewayReceipt('))->toBe(0)
        ->and($notify)->toContain('$this->recordVerifiedWebXPayReceipt(')
        ->and($notify)->not->toContain('$this->recordGatewayReceipt(');
});
