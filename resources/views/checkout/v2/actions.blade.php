<div id="checkout-payment-layout" @if ($hideCheckoutDetails) hidden @endif>
    @include('checkout.v2.payment-options')
    <div class="space-y-3 bg-white p-5">
        <div id="payment-contact-requirement" class="checkout-contact-requirement" role="status" hidden><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>Enter both a valid email address and mobile number to continue checkout.</span></div>
        <div id="payment-type-alert" class="checkout-payment-alert"><div id="alert-content" class="checkout-payment-alert-content">
            @switch($paymentType)
                @case('advance') <strong>Advance payment</strong><p class="mt-1">You are paying <span data-advance-percentage>{{ $advanceActualPercentage }}</span>% now. The balance is due later.</p> @break
                @case('checkin') <strong>{{ $tourOnlyCheckout ? 'Pay later' : 'Pay on Check-in' }}</strong><p class="mt-1">No payment is required now.</p> @break
                @case('quotation') <strong>{{ $tourPlanPending ? 'Request a Tour quotation' : 'Request a Quote' }}</strong><p class="mt-1">Send your details to receive pricing for your trip.</p> @break
                @case('full') <strong>Full Payment</strong><p>{{ $tourPlanPending ? 'Your selected Tour price and add-ons are included in the total below.' : 'You are making full payment for your booking.' }}</p> @break
                @default <strong>Full Payment</strong><p class="mt-1">You are making full payment for your booking.</p>
            @endswitch
        </div></div>
        <input type="hidden" name="payment_method" id="payment_method_field" value="" form="checkout-form">
        <button type="submit" id="checkout-submit-btn" form="checkout-form" class="flex w-full items-center justify-center rounded-xl bg-checkout-accent px-5 py-3.5 text-sm font-bold text-white shadow-sm hover:bg-checkout-accent-hover"><span>@if ($paymentType === 'quotation') {{ $tourPlanPending ? 'Request a Tour quotation' : 'Request a Quote' }} @elseif ($paymentType === 'checkin') Confirm Booking - {{ $tourOnlyCheckout ? 'Pay Later' : 'Pay on Check-in' }} @else Complete Booking - <small class="currency-symbol">{{ $currencySymbol }}</small> {{ number_format(floor(max(0, $paymentAmount)), 0) }} @endif</span></button>
    </div>
</div>
