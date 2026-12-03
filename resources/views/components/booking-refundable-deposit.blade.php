@props(['booking', 'currency' => null])
@php
    $isTheme04 = ($emailTheme ?? (function_exists('get_active_theme') ? get_active_theme() : 'default')) === 'theme-04';
    $t4Accent = $brandColor ?? '#d71920';
    $depositLkr = collect($booking->bookingItems ?? [])->sum(function ($item) {
        $metadata = is_array($item->metadata ?? null) ? $item->metadata : [];
        $snapshot = is_array($item->workflow_config_snapshot ?? null) ? $item->workflow_config_snapshot : [];
        $requiresDeposit = (bool) ($metadata['requires_refundable_deposit']
            ?? $snapshot['requires_refundable_deposit']
            ?? $item->serviceType?->requires_refundable_deposit);
        if (! $requiresDeposit) return 0;
        return max(0, (float) ($metadata['refundable_deposit_lkr'] ?? $item->vehicleGroup?->refundable_deposit ?? 0));
    });
    $currency = strtoupper((string) ($currency ?: getBookingDisplayCurrency($booking)));
    $currencyService = app(\App\Services\CurrencyService::class);
    $deposit = $currencyService->convertFromLKR($depositLkr, $currency);
    $bookingTotal = $currencyService->convert((float) ($booking->total_estimated ?? 0), strtoupper((string) ($booking->currency ?: 'LKR')), $currency);
@endphp
@if ($deposit > 0)
    <div class="mt-3 p-3" style="{{ $isTheme04 ? "background:#f7f7f8;border:1px solid #e3e4e7;border-left:3px solid {$t4Accent};border-radius:4px;font-size:13px;color:#17191d;" : 'background:#fff7ed;border:1px solid #fdba74;border-radius:8px;' }}">
        <div style="display:flex;justify-content:space-between;gap:12px;"><strong>Refundable deposit due when you collect the vehicle</strong><strong>{{ $currency }} {{ number_format($deposit, 2) }}</strong></div>
        <div style="display:flex;justify-content:space-between;gap:12px;margin-top:6px;"><strong>Booking total including refundable deposit</strong><strong>{{ $currency }} {{ number_format($bookingTotal + $deposit, 2) }}</strong></div>
        <small style="{{ $isTheme04 ? 'display:block;margin-top:6px;color:#656970;font-size:12px;' : '' }}">The deposit is refundable and is payable at vehicle collection. It is separate from the booking payment above.</small>
    </div>
@endif
