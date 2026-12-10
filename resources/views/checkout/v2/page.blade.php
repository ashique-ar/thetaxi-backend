@extends('layouts.app')

@section('title', 'Checkout')
@section('seo_exact_title', 'true')
@push('meta')
    @include('partials.seo', ['seoOverride' => ['is_indexable' => false]])
@endpush
@section('content')
    @php
        // Cart data is passed from controller
        $cart = $cartData['items'] ?? [];
        $tourOnlyCheckout = count($cart) === 1 && !empty(collect($cart)->first()['is_tour']);
        $totals = $cartData['totals'] ?? [];
        $currencySymbol = $cartData['currency_symbol'] ?? getCurrencySymbol();
        $displayCurrency = $cartData['currency'] ?? getSelectedCurrency();
        $currencyService = app(\App\Services\CurrencyService::class);
        $currencyDigits = $currencyService->fractionDigits($displayCurrency);
        $formatCheckoutMoney = fn ($amount) => number_format($currencyService->roundAmount(max(0, (float) $amount), $displayCurrency), $currencyDigits);

        $subtotal = $totals['subtotal'] ?? 0;
        $serviceFee = $totals['service_fee'] ?? 0;
        $addonCharges = $totals['addon_charges'] ?? 0;
        $tax = $totals['tax'] ?? 0;
        $taxLabel = $totals['tax_label'] ?? 'Tax';
        $taxPercentageLabel = $totals['tax_percentage'] ?? (config('booking.tax.rate', 0.18) * 100);
        $vat = $totals['vat'] ?? 0;
        $vatLabel = $totals['vat_label'] ?? 'VAT';
        $vatPercentageLabel = $totals['vat_percentage'] ?? (config('booking.vat.rate', 0) * 100);
        $discount = $totals['coupon_discount'] ?? 0;
        $total = $totals['total'] ?? 0;

        $advancePercentage = $advancePercentage ?? 50;
        $advanceMinAmount = max(0, (float) ($advanceMinAmount ?? 0));
        $advancePaymentEnabled = $advancePaymentEnabled ?? true;

        // The minimum can make the advance more than the configured percentage.
        $advancePaymentAmount = $currencyService->roundAmount(min($total, max($total * ($advancePercentage / 100), $advanceMinAmount)), $displayCurrency);
        $advanceActualPercentage = $total > 0 ? round(($advancePaymentAmount / $total) * 100, 2) : 0;

        // Payment amount based on type
        $paymentAmount = match ($paymentType) {
            'advance' => $advancePaymentAmount,
            'quotation' => 0,
            default => $total,
        };
        $paymentAmount = $currencyService->roundAmount(max(0, $paymentAmount), $displayCurrency);
    @endphp
    @include('checkout.v2.' . (get_active_theme() === 'default' ? 'theme-01' : get_active_theme()))
@endsection
@push('styles')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ assetVersion('assets/vendor/intl-tel-input/17.0.21/build/css/intlTelInput.min.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/vendor/select2/4.1.0-rc.0/dist/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/checkout-v2.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/checkout-v2-tour.css') }}">
    <link rel="stylesheet" href="{{ assetVersion('assets/css/customer-transaction-pages.css') }}">
@endpush
@include('checkout.v2.behavior')
