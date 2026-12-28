@php
    $hasTourItem = collect($cart)->contains(fn ($item) => !empty($item['is_tour']));
    $hasNonTourItem = collect($cart)->contains(fn ($item) => empty($item['is_tour']));
    $pickupDepositTotal = collect($cart)->sum(fn ($item) => (float) ($item['refundable_deposit'] ?? 0));
    $appliedPromoCode = $cartData['coupon_code'] ?? null;
    $summaryRows = [
        'addon_charges' => ['Add-on charges', $totals['addon_charges'] ?? 0],
        'extra_km_charges' => ['Extra distance', $totals['extra_km_charges'] ?? 0],
        'service_fee' => ['Service fee', $serviceFee],
        'tax' => ["{$taxLabel} ({$taxPercentageLabel}%)", $tax],
        'vat' => ["{$vatLabel} ({$vatPercentageLabel}%)", $vat],
    ];
@endphp
<section class="overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-sm" aria-labelledby="v2-summary-title" data-purpose="order-summary-sidebar">
    <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/70 p-5">
        <div><h2 id="v2-summary-title" class="text-base font-bold text-slate-900">Order Summary</h2><p class="text-xs text-slate-500">{{ count($cart) }} {{ $hasTourItem ? (count($cart) === 1 ? 'booking item' : 'booking items') : (count($cart) === 1 ? 'vehicle' : 'vehicles') }}</p></div>
        <button type="button" class="checkout-clear-cart-btn text-xs font-semibold text-slate-500 hover:text-checkout-accent" title="Clear cart"><i class="bi bi-trash" aria-hidden="true"></i> Clear Cart</button>
    </div>
    <ul class="m-0 list-none p-0">
        @foreach ($cart as $key => $item)
            @if ($tourPlanPending && !empty($item['is_tour_pending']))
                <li class="checkout-cart-item is-expanded border-b border-slate-100 p-5" data-purpose="tour-plan-item">
                    <div class="flex items-start gap-4">
                        <div class="v2-tour-thumb h-16 w-20 shrink-0 rounded-xl border border-slate-200 bg-slate-100">
                            <i class="bi bi-compass" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-900">Private Tour Plan</h3>
                                @if (is_array($tourPlanPendingPrice) && is_numeric($tourPlanPendingPrice['amount'] ?? null))
                                    <strong class="text-xs font-bold text-checkout-accent">{{ strtoupper((string) ($tourPlanPendingPrice['currency'] ?? $displayCurrency)) }} {{ $formatCheckoutMoney($tourPlanPendingPrice['amount']) }}</strong>
                                @else
                                    <strong class="text-xs font-bold text-checkout-accent">Quotation</strong>
                                @endif
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <span class="rounded-md bg-checkout-accent-soft px-2 py-0.5 text-[10px] font-semibold text-checkout-accent">Tour</span>
                                <span class="text-xs text-slate-500">{{ $item['days'] }} {{ \Illuminate\Support\Str::plural('Day', (int) $item['days']) }} / {{ max(0, (int) $item['days'] - 1) }} {{ \Illuminate\Support\Str::plural('Night', max(0, (int) $item['days'] - 1)) }} · {{ $tourPlanPendingRouteSummary['vehicle_class'] ?? 'Vehicle class' }}</span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ \Carbon\Carbon::parse($item['pickup_date'])->format('M d, Y') }} – {{ \Carbon\Carbon::parse($item['return_date'])->format('M d, Y') }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $item['adult_count'] }} adults · {{ $item['child_count'] }} children · {{ $item['luggage_count'] }} bags @if (!empty($item['child_seat_count'])) · {{ $item['child_seat_count'] }} child seats @endif</p>
                        </div>
                    </div>
                    <div class="checkout-item-toolbar mt-3 flex items-center justify-between gap-3">
                        <button type="button" class="checkout-item-toggle text-xs font-semibold text-slate-600" aria-expanded="true" title="Hide booking details"><span class="checkout-item-toggle-label">Less</span> <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                    <div class="v2-item-details checkout-item-route-summary v2-tour-plan-summary mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                        @if (is_numeric($tourPlanPendingRouteSummary['distance_km'] ?? null) || is_numeric($tourPlanPendingRouteSummary['drive_seconds'] ?? null))
                            <div class="v2-tour-metrics">
                                @if (is_numeric($tourPlanPendingRouteSummary['distance_km'] ?? null))<span><strong class="text-slate-900">Total distance:</strong> {{ number_format((float) $tourPlanPendingRouteSummary['distance_km'], 1) }} km</span>@endif
                                @if (is_numeric($tourPlanPendingRouteSummary['drive_seconds'] ?? null))<span><strong class="text-slate-900">Estimated driving:</strong> {{ intdiv((int) $tourPlanPendingRouteSummary['drive_seconds'], 3600) }}h {{ intdiv(((int) $tourPlanPendingRouteSummary['drive_seconds']) % 3600, 60) }}m</span>@endif
                            </div>
                        @endif
                        @if (!empty($tourPlanPendingRouteSummary['days']))
                            <div class="v2-tour-itinerary">
                                <p class="v2-tour-itinerary-title">Tour itinerary</p>
                                @foreach ($tourPlanPendingRouteSummary['days'] as $tourDay)
                                    <div class="v2-tour-day">
                                        <p class="v2-tour-day-route"><strong>Day {{ $tourDay['day_number'] }}@if (!empty($tourDay['service_date'])) · {{ \Carbon\Carbon::parse($tourDay['service_date'])->format('M j, Y') }}@endif · {{ $tourDay['start_time'] }}</strong> · {{ collect(array_merge([$tourDay['route']['from']], array_column($tourDay['route']['via'], 'name'), [$tourDay['route']['to']]))->implode(' → ') }}</p>
                                        <p class="v2-tour-day-meta">@if (is_numeric($tourDay['distance_km'] ?? null)){{ number_format((float) $tourDay['distance_km'], 1) }} km @else Distance unavailable @endif @if (is_numeric($tourDay['drive_seconds'] ?? null))· {{ intdiv((int) $tourDay['drive_seconds'], 3600) }}h {{ intdiv(((int) $tourDay['drive_seconds']) % 3600, 60) }}m drive @endif</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @include('checkout.v2.item-addons', ['key' => $key, 'item' => $item])
                </li>
            @else
                @include('checkout.v2.cart-item', ['key' => $key, 'item' => $item])
            @endif
        @endforeach
    </ul>
    <div class="space-y-3 border-t border-slate-100 p-5 text-xs text-slate-600">
        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Price details</h3>
        <div class="flex justify-between gap-3"><span>Subtotal</span><strong class="text-slate-900" data-summary-field="subtotal">{{ $currencySymbol }} {{ $formatCheckoutMoney($subtotal) }}</strong></div>
        @foreach ($summaryRows as $field => [$label, $amount])
            <div data-summary-row="{{ $field }}" @if ($amount <= 0) style="display:none" @endif class="v2-summary-row gap-3"><span>{{ $label }}</span><strong class="text-slate-900" data-summary-field="{{ $field }}">{{ $currencySymbol }} {{ $formatCheckoutMoney($amount) }}</strong></div>
        @endforeach
        <div data-summary-row="coupon_discount" @if ($discount <= 0) style="display:none" @endif class="v2-summary-row gap-3 text-emerald-700"><span>Discount</span><strong data-summary-field="coupon_discount">-{{ $currencySymbol }} {{ $formatCheckoutMoney($discount) }}</strong></div>
        <div class="border-t border-slate-100 pt-3">
            <label for="checkout-promo-input" class="mb-2 block text-xs font-bold text-slate-800">Promo code</label>
            <div id="checkout-promo-body">
                @if ($appliedPromoCode)
                    <div class="flex items-center justify-between gap-2 rounded-lg bg-emerald-50 p-3 text-emerald-700"><span class="promo-code-value">{{ $appliedPromoCode }}</span><button type="button" class="remove-promo-checkout-btn font-semibold" aria-label="Remove promo code">Remove</button></div>
                @else
                    <div class="flex gap-2"><input type="text" id="checkout-promo-input" placeholder="Enter code" autocomplete="off" class="min-w-0 flex-1 rounded-lg border-slate-200 px-3 py-2 text-xs"><button type="button" id="apply-promo-checkout-btn" class="rounded-lg bg-checkout-accent px-4 py-2 text-xs font-bold text-white"><span class="btn-text">Apply</span><span class="btn-loading" style="display:none">Applying…</span></button></div>
                @endif
            </div>
            <div id="checkout-promo-message" class="mt-2 text-xs" role="status" aria-live="polite"></div>
        </div>
        <div class="flex items-start justify-between gap-3 border-t border-slate-200 pt-4"><div><strong class="text-sm text-slate-900">{{ $tourPlanPendingIntent === 'quotation' && $tourPlanPending ? 'Tour price' : 'Total Amount' }}</strong><small class="mt-1 block text-slate-500">{{ $tourPlanPending ? ($tourPlanPendingIntent === 'quotation' ? 'Price will be provided with your requested tour quotation.' : 'Includes the direct route price, selected add-ons, and applicable charges.') : 'Includes selected add-ons' . ($hasNonTourItem ? ' and extra distance' : '') }}</small></div><strong class="whitespace-nowrap text-lg font-extrabold text-checkout-accent" data-summary-field="total">@if ($tourPlanPending && $tourPlanPendingIntent === 'quotation') Price on quotation @else {{ $currencySymbol }} {{ $formatCheckoutMoney($total) }} @endif</strong></div>
        @if ($pickupDepositTotal > 0)
            <div class="flex justify-between gap-3"><span>Refundable deposit at vehicle collection</span><strong class="text-slate-900">{{ $currencySymbol }} {{ $formatCheckoutMoney($pickupDepositTotal) }}</strong></div>
            <div class="flex justify-between gap-3"><span>Booking total including refundable deposit</span><strong class="text-slate-900" data-summary-field="pickup_total">{{ $currencySymbol }} {{ $formatCheckoutMoney($total + $pickupDepositTotal) }}</strong></div>
            <p class="text-slate-500">The refundable deposit is not charged in today’s checkout payment.</p>
        @endif
    </div>
    @if (!empty($canShowCheckout))
        @include('checkout.v2.actions')
    @endif
</section>
