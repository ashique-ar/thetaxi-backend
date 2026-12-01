<div id="checkout-payment-layout" @if ($hideCheckoutDetails) hidden @endif>
    @if ($tourPlanPending)
        <input type="hidden" name="payment_type" value="{{ $paymentType }}" form="checkout-form">
    @else
        @include('checkout.v2.payment-options')
    @endif
    <div class="space-y-3 bg-white p-5">
        <div id="payment-contact-requirement" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800" role="status" hidden>Enter both a valid email address and mobile number to continue checkout.</div>
        <div id="payment-type-alert" class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600"><div id="alert-content">
            @switch($paymentType)
                @case('advance') <strong>Advance payment</strong><p class="mt-1">You are paying <span data-advance-percentage>{{ $advanceActualPercentage }}</span>% now. The balance is due later.</p> @break
                @case('checkin') <strong>{{ $tourOnlyCheckout ? 'Pay later' : 'Pay on Check-in' }}</strong><p class="mt-1">No payment is required now.</p> @break
                @case('quotation') <strong>{{ $tourPlanPending ? 'Request a Tour quotation' : 'Request a Quote' }}</strong><p class="mt-1">Send your details to receive pricing for your trip.</p> @break
                @case('full') @if ($tourPlanPending) <strong>Continue to secure checkout</strong><p class="mt-1">We’ll confirm the route price, then return you here to review payment.</p> @else <strong>Full Payment</strong><p class="mt-1">You are making full payment for your booking.</p> @endif @break
                @default <strong>Full Payment</strong><p class="mt-1">You are making full payment for your booking.</p>
            @endswitch
        </div></div>
        <input type="hidden" name="payment_method" id="payment_method_field" value="" form="checkout-form">
        <button type="submit" id="checkout-submit-btn" form="checkout-form" class="flex w-full items-center justify-center rounded-xl bg-checkout-accent px-5 py-3.5 text-sm font-bold text-white shadow-sm hover:bg-checkout-accent-hover"><span>@if ($tourPlanPending && $paymentType === 'quotation') Request a Tour quotation @elseif ($tourPlanPending) Continue to secure checkout → @elseif ($paymentType === 'quotation') Request a Quote @elseif ($paymentType === 'checkin') Confirm Booking - {{ $tourOnlyCheckout ? 'Pay Later' : 'Pay on Check-in' }} @else Complete Booking - <small class="currency-symbol">{{ $currencySymbol }}</small> {{ number_format(floor(max(0, $paymentAmount)), 0) }} @endif</span></button>
    </div>
</div>
