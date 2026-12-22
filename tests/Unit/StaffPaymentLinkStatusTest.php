<?php

use App\Enums\StaffPaymentLinkStatus;

it('allows only valid staff payment link status transitions', function (string $from, string $to, bool $allowed): void {
    expect(StaffPaymentLinkStatus::from($from)->canTransitionTo(StaffPaymentLinkStatus::from($to)))->toBe($allowed);
})->with([
    'initiated can become paid' => ['initiated', 'paid', true],
    'initiated can become failed' => ['initiated', 'failed', true],
    'initiated can become cancelled' => ['initiated', 'cancelled', true],
    'initiated can become expired' => ['initiated', 'expired', true],
    'paid cannot become failed' => ['paid', 'failed', false],
    'cancelled cannot become failed' => ['cancelled', 'failed', false],
    'failed cannot become cancelled' => ['failed', 'cancelled', false],
    'late verified payment can reconcile cancelled link' => ['cancelled', 'paid', true],
    'late verified payment can reconcile expired link' => ['expired', 'paid', true],
    'late verified payment can reconcile failed link' => ['failed', 'paid', true],
    'paid stays terminal' => ['paid', 'paid', false],
]);
