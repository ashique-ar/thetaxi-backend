@props([
    'booking',
    'currency' => 'LKR',
    'source_currency' => null,
    'advance_percentage' => null,
    'amount_due' => null,
    'show_method' => true,
    'show_status' => true,
])

@php
    $isTheme04 = ($emailTheme ?? (function_exists('get_active_theme') ? get_active_theme() : 'default')) === 'theme-04';
    $t4Accent = $brandColor ?? '#d71920';
    $currencyService = app(\App\Services\CurrencyService::class);
    $currency = strtoupper(trim((string) $currency));
    $currencyDigits = $currencyService->fractionDigits($currency);
    $source_currency = $source_currency ? strtoupper(trim((string) $source_currency)) : null;
    if (!$currencyService->isValidCurrency($currency)
        || ($source_currency && !$currencyService->isValidCurrency($source_currency))) {
        throw new \InvalidArgumentException('Payment summaries require configured currency codes.');
    }
    $convertDisplayAmount = fn ($amount) => $source_currency && $source_currency !== $currency
        ? $currencyService->convert((float) $amount, $source_currency, $currency)
        : (float) $amount;

    $bookingAddons = collect($booking->bookingAddons ?? []);
    $normalAddonCharges = (float) $bookingAddons
        ->reject(fn ($addon) => (bool) ($addon->is_milage ?? false))
        ->sum('amount');
    $extraKmCharges = (float) $bookingAddons
        ->filter(fn ($addon) => (bool) ($addon->is_milage ?? false))
        ->sum('amount');

    if ($extraKmCharges <= 0) {
        foreach ($booking->bookingItems ?? [] as $bookingItem) {
            $metadata = is_array($bookingItem->metadata ?? null) ? $bookingItem->metadata : [];
            $extraKmCharges += (float) ($metadata['extra_km_total'] ?? 0);

            if (empty($metadata['extra_km_total'])) {
                $customizations = is_array($bookingItem->customizations ?? null) ? $bookingItem->customizations : [];
                foreach ($customizations as $customization) {
                    if (($customization['type'] ?? null) === 'extra_km') {
                        $extraKmCharges += (float) ($customization['total_cost'] ?? ($customization['total'] ?? 0));
                    }
                }
            }
        }
    }

    if ($extraKmCharges <= 0) {
        $workflow = is_string($booking->workflow_data ?? null)
            ? json_decode($booking->workflow_data, true)
            : $booking->workflow_data ?? [];
        $workflow = is_array($workflow) ? $workflow : [];
        foreach ($workflow['cart_items'] ?? [] as $cartItem) {
            $extraKmCharges += (float) ($cartItem['extra_km']['total_cost'] ?? 0);
        }
    }

    $taxRateSetting = \App\Models\Website\WebsiteSetting::getValue(
        'tax_rate',
        \App\Models\Website\WebsiteSetting::getValue('tax_percentage', config('booking.tax.rate', 2.5)),
    );
    $vatRateSetting = \App\Models\Website\WebsiteSetting::getValue(
        'vat_rate',
        \App\Models\Website\WebsiteSetting::getValue('vat_percentage', config('booking.vat.rate', 18)),
    );
    $taxRateDisplay = $taxRateSetting > 0 && $taxRateSetting <= 1 ? round($taxRateSetting * 100, 2) : $taxRateSetting;
    $vatRateDisplay = $vatRateSetting > 0 && $vatRateSetting <= 1 ? round($vatRateSetting * 100, 2) : $vatRateSetting;

    $normalAddonCharges = $convertDisplayAmount($normalAddonCharges);
    $extraKmCharges = $convertDisplayAmount($extraKmCharges);
    $totalEstimated = $convertDisplayAmount($booking->total_estimated ?? 0);
    $amountToPay = $convertDisplayAmount($booking->amount_to_pay ?? $booking->total_estimated ?? 0);
    $amountPaid = $convertDisplayAmount($booking->payment_collected_amount ?? $booking->amount_paid ?? 0);
    $amountDueNow = $amount_due !== null ? $convertDisplayAmount($amount_due) : null;
    $paymentStatus = $booking->payment_status ?? null;
    $paymentType = $booking->payment_type ?? null;
    $isQuotation = ($booking->status ?? null) === 'quotation_requested' || $paymentType === 'quotation';
    $effectiveAdvancePercentage = $advance_percentage;
    if ($effectiveAdvancePercentage === null && $paymentType === 'advance' && $totalEstimated > 0) {
        $effectiveAdvancePercentage = round(($amountToPay / $totalEstimated) * 100, 2);
    }

    $totalLabel = $isQuotation ? 'Estimated Quote Total' : 'Total Amount';
    $paymentMethodLabel = match ($booking->payment_method ?? null) {
        'webxpay', 'online' => 'Online Payment',
        'bank_transfer' => 'Bank Transfer',
        'online_banking' => 'Online Banking',
        null => $isQuotation ? 'Not needed for a quote' : 'N/A',
        default => ucwords(str_replace('_', ' ', (string) $booking->payment_method)),
    };
    $paymentStatusLabel = $isQuotation
        ? 'Quote requested'
        : ucwords(str_replace('_', ' ', (string) ($paymentStatus ?? 'pending')));

    $paymentRows = [];
    if (!$isQuotation) {
        if ($paymentType === 'advance') {
            $hasPayment = $amountDueNow === null && $amountPaid > 0;
            $advanceAmount = $hasPayment ? $amountPaid : ($amountDueNow ?? $amountToPay);
            $advancePercentageDisplay = $hasPayment && $totalEstimated > 0
                ? round(($amountPaid / $totalEstimated) * 100, 2)
                : ($amountDueNow !== null && $totalEstimated > 0
                    ? round(($amountDueNow / $totalEstimated) * 100, 2)
                    : $effectiveAdvancePercentage);
            $advanceLabel = $hasPayment ? 'Amount Paid' : 'Due Now';
            if ($advancePercentageDisplay) {
                $advanceLabel .= ' (' . $advancePercentageDisplay . '%)';
            }
            $paidNow = $currencyService->roundAmount(max(0, $advanceAmount), $currency);
            $balanceDue = $currencyService->roundAmount(max(0, $totalEstimated - $advanceAmount), $currency);
            $paymentRows[] = [
                'class' => 'booking-payment-due-row',
                'style' => 'background: #eff6ff;',
                'label' => $advanceLabel,
                'value' => $currency . ' ' . number_format($paidNow, $currencyDigits),
                'strong' => true,
            ];
            $paymentRows[] = [
                'class' => '',
                'style' => 'background: #eff6ff;',
                'label' => 'Balance Due at Pickup',
                'value' => $currency . ' ' . number_format($balanceDue, $currencyDigits),
                'strong' => false,
            ];
        }

        if ($paymentType === 'checkin') {
            $paymentRows[] = [
                'class' => 'booking-payment-due-row',
                'style' => 'background: #fff7ed;',
                'label' => 'Amount Due at Check-in',
                'value' => $currency . ' ' . number_format(max(0, $totalEstimated), $currencyDigits),
                'strong' => true,
            ];
        }

        if ($paymentType !== 'advance' && $paymentType !== 'checkin' && $amountDueNow !== null) {
            $paymentRows[] = [
                'class' => 'booking-payment-due-row',
                'style' => 'background: #fef3c7;',
                'label' => 'Amount Due Now',
                'value' => $currency . ' ' . number_format(max(0, $amountDueNow), $currencyDigits),
                'strong' => true,
            ];
        }

        if ($paymentType !== 'advance' && $paymentType !== 'checkin' && $amountDueNow === null && $paymentStatus === 'paid') {
            $paymentRows[] = [
                'class' => 'booking-payment-due-row',
                'style' => 'background: #f0fdf4;',
                'label' => 'Amount Paid',
                'value' => $currency . ' ' . number_format(max(0, $amountPaid > 0 ? $amountPaid : $amountToPay), $currencyDigits),
                'strong' => true,
            ];
        }
    }

    $paymentStatusBadgeClass = 'status-processing';
    $paymentStatusBadgeText = $paymentStatusLabel;
    if ($paymentStatus === 'paid') {
        $paymentStatusBadgeClass = 'status-paid';
        $paymentStatusBadgeText = 'Paid';
    } elseif ($isQuotation) {
        $paymentStatusBadgeClass = 'status-processing';
        $paymentStatusBadgeText = 'Quote requested';
    } elseif ($paymentStatus === 'pending') {
        $paymentStatusBadgeClass = 'status-pending';
        $paymentStatusBadgeText = 'Pending';
    }
@endphp

@if ($isTheme04)
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" class="booking-payment-summary" style="width: 100%; border-collapse: collapse; border: 1px solid #e3e4e7; border-radius: 4px; background-color: #ffffff;">
    <tr>
        <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Subtotal</td>
        <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->base_amount ?? 0)), 2) }}</td>
    </tr>
    @if ($normalAddonCharges > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Add-on Charges</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $normalAddonCharges), $currencyDigits) }}</td>
        </tr>
    @endif
    @if ($extraKmCharges > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Extra KM Charges</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $extraKmCharges), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->service_fee ?? 0) > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Service Fee</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->service_fee)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->tax_amount ?? 0) > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">{{ config('booking.tax.label', 'NBT') }} ({{ $taxRateDisplay }}%)</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->tax_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->vat_amount ?? 0) > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">{{ config('booking.vat.label', 'VAT') }} ({{ $vatRateDisplay }}%)</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->vat_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->discount_amount ?? 0) > 0)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Discount</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: {{ $t4Accent }}; text-align: right; font-weight: 600;">-{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->discount_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    <tr class="booking-payment-total-row" style="background-color: #f7f7f8; border-top: 2px solid {{ $t4Accent }}; border-bottom: 1px solid #e3e4e7;">
        <td style="padding: 10px 12px; font-size: 13.5px; font-weight: 700; color: #17191d;">{{ $totalLabel }}</td>
        <td style="padding: 10px 12px; font-size: 16px; font-weight: 700; color: {{ $t4Accent }}; text-align: right;">{{ $currency }} {{ number_format(max(0, $totalEstimated), $currencyDigits) }}</td>
    </tr>
    @foreach ($paymentRows as $paymentRow)
        <tr class="{{ $paymentRow['class'] }}" style="background-color: #fff5f5; border-bottom: 1px solid #eef0f2;">
            <td style="padding: 8px 12px; font-size: 13px; color: #17191d;">
                @if ($paymentRow['strong'])<strong>{{ $paymentRow['label'] }}</strong>@else{{ $paymentRow['label'] }}@endif
            </td>
            <td style="padding: 8px 12px; font-size: 13px; color: #17191d; text-align: right;">
                @if ($paymentRow['strong'])<strong>{{ $paymentRow['value'] }}</strong>@else{{ $paymentRow['value'] }}@endif
            </td>
        </tr>
    @endforeach
    @if ($show_method)
        <tr>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #656970;">Payment Method</td>
            <td style="padding: 8px 12px; border-bottom: 1px solid #eef0f2; font-size: 13px; color: #17191d; text-align: right; font-weight: 500;">{{ $paymentMethodLabel }}</td>
        </tr>
    @endif
    @if ($show_status)
        <tr>
            <td style="padding: 8px 12px; font-size: 13px; color: #656970;">Payment Status</td>
            <td style="padding: 8px 12px; text-align: right;">
                <span style="display: inline-block; padding: 3px 9px; border-radius: 4px; background-color: #f7f7f8; border: 1px solid #e3e4e7; color: #17191d; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">{{ $paymentStatusBadgeText }}</span>
            </td>
        </tr>
    @endif
</table>
@else
<table class="info-table booking-payment-summary" style="width: 100%; border-collapse: collapse; table-layout: fixed;">
    <tr>
        <td>Subtotal</td>
        <td>{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->base_amount ?? 0)), 2) }}</td>
    </tr>
    @if ($normalAddonCharges > 0)
        <tr>
            <td>Add-on Charges</td>
            <td>{{ $currency }} {{ number_format(max(0, $normalAddonCharges), $currencyDigits) }}</td>
        </tr>
    @endif
    @if ($extraKmCharges > 0)
        <tr>
            <td>Extra KM Charges</td>
            <td>{{ $currency }} {{ number_format(max(0, $extraKmCharges), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->service_fee ?? 0) > 0)
        <tr>
            <td>Service Fee</td>
            <td>{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->service_fee)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->tax_amount ?? 0) > 0)
        <tr>
            <td>{{ config('booking.tax.label', 'NBT') }} ({{ $taxRateDisplay }}%)</td>
            <td>{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->tax_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->vat_amount ?? 0) > 0)
        <tr>
            <td>{{ config('booking.vat.label', 'VAT') }} ({{ $vatRateDisplay }}%)</td>
            <td>{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->vat_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    @if (($booking->discount_amount ?? 0) > 0)
        <tr style="color: #16a34a;">
            <td>Discount</td>
            <td>-{{ $currency }} {{ number_format(max(0, $convertDisplayAmount($booking->discount_amount)), $currencyDigits) }}</td>
        </tr>
    @endif
    <tr class="price-total booking-payment-total-row" style="background-color: #fff7f7; border-top: 2px solid #BF2629; border-bottom: 2px solid #BF2629;">
        <td style="font-size: 16px; font-weight: 800; padding: 12px 0;">{{ $totalLabel }}</td>
        <td style="font-size: 22px; font-weight: 900; color: #BF2629; padding: 12px 0; text-align: right;">
            {{ $currency }} {{ number_format(max(0, $totalEstimated), $currencyDigits) }}
        </td>
    </tr>

    @foreach ($paymentRows as $paymentRow)
        <tr class="{{ $paymentRow['class'] }}" style="{{ $paymentRow['style'] }}">
            <td>
                @if ($paymentRow['strong'])
                    <strong>{{ $paymentRow['label'] }}</strong>
                @else
                    {{ $paymentRow['label'] }}
                @endif
            </td>
            <td>
                @if ($paymentRow['strong'])
                    <strong>{{ $paymentRow['value'] }}</strong>
                @else
                    {{ $paymentRow['value'] }}
                @endif
            </td>
        </tr>
    @endforeach

    @if ($show_method)
        <tr>
            <td>Payment Method</td>
            <td>{{ $paymentMethodLabel }}</td>
        </tr>
    @endif
    @if ($show_status)
        <tr>
            <td>Payment Status</td>
            <td>
                <span class="status-badge {{ $paymentStatusBadgeClass }}">{{ $paymentStatusBadgeText }}</span>
            </td>
        </tr>
    @endif
</table>
@endif
<x-booking-refundable-deposit :booking="$booking" :currency="$currency" />
