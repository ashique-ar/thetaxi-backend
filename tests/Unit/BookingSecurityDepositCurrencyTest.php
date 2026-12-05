<?php

use App\Services\BookingPaymentLedgerService;
use App\Services\CurrencyService;

it('converts LKR refundable security deposit to the booking currency', function () {
    $currencyService = Mockery::mock(CurrencyService::class);
    $currencyService->shouldReceive('convertFromLKR')
        ->once()
        ->with(50000.0, 'USD')
        ->andReturn(166.67);
    app()->instance(CurrencyService::class, $currencyService);

    $service = (new ReflectionClass(BookingPaymentLedgerService::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod($service, 'requiredSecurityDeposit');

    $item = (object) [
        'workflow_config_snapshot' => ['requires_refundable_deposit' => true],
        'metadata' => ['refundable_deposit_lkr' => 50000],
        'serviceType' => null,
        'vehicleGroup' => null,
    ];

    expect($method->invoke($service, [$item], 'USD'))->toBe(166.67);
});

it('keeps LKR refundable security deposit unchanged for LKR bookings', function () {
    $currencyService = Mockery::mock(CurrencyService::class);
    $currencyService->shouldReceive('convertFromLKR')
        ->once()
        ->with(50000.0, 'LKR')
        ->andReturn(50000.0);
    app()->instance(CurrencyService::class, $currencyService);

    $service = (new ReflectionClass(BookingPaymentLedgerService::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod($service, 'requiredSecurityDeposit');

    $item = (object) [
        'workflow_config_snapshot' => ['requires_refundable_deposit' => true],
        'metadata' => ['refundable_deposit_lkr' => 50000],
        'serviceType' => null,
        'vehicleGroup' => null,
    ];

    expect($method->invoke($service, [$item], 'LKR'))->toBe(50000.0);
});

it('falls back to persisted booking item exchange rate when live currency conversion is unavailable', function () {
    $currencyService = Mockery::mock(CurrencyService::class);
    $currencyService->shouldReceive('convertFromLKR')
        ->once()
        ->with(50000.0, 'GBP')
        ->andThrow(new RuntimeException('Exchange rate unavailable for LKR to GBP'));
    $currencyService->shouldReceive('roundAmount')
        ->once()
        ->with(130.0, 'GBP')
        ->andReturn(130.0);
    app()->instance(CurrencyService::class, $currencyService);

    $service = (new ReflectionClass(BookingPaymentLedgerService::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod($service, 'requiredSecurityDeposit');

    $item = (object) [
        'workflow_config_snapshot' => ['requires_refundable_deposit' => true],
        'metadata' => ['refundable_deposit_lkr' => 50000],
        'exchange_rate' => '0.002600',
        'serviceType' => null,
        'vehicleGroup' => null,
    ];

    expect($method->invoke($service, [$item], 'GBP'))->toBe(130.0);
});

it('throws when neither live currency conversion nor persisted item exchange rate is available', function () {
    $currencyService = Mockery::mock(CurrencyService::class);
    $currencyService->shouldReceive('convertFromLKR')
        ->once()
        ->with(50000.0, 'GBP')
        ->andThrow(new RuntimeException('Exchange rate unavailable for LKR to GBP'));
    app()->instance(CurrencyService::class, $currencyService);

    $service = (new ReflectionClass(BookingPaymentLedgerService::class))->newInstanceWithoutConstructor();
    $method = new ReflectionMethod($service, 'requiredSecurityDeposit');

    $item = (object) [
        'workflow_config_snapshot' => ['requires_refundable_deposit' => true],
        'metadata' => ['refundable_deposit_lkr' => 50000],
        'exchange_rate' => null,
        'serviceType' => null,
        'vehicleGroup' => null,
    ];

    expect(fn () => $method->invoke($service, [$item], 'GBP'))
        ->toThrow(RuntimeException::class, 'Exchange rate unavailable for LKR to GBP');
});
