@php($embedded = $embedded ?? false)

<section class="t4-booking-panel home-booking-form-section {{ $embedded ? 't4-booking-panel--embedded' : '' }}" @if (!$embedded) id="home-booking" @endif aria-label="Book or enquire about a journey" data-t4-journey-desk>
    <div class="container t4-booking-panel__inner">
        <div class="t4-booking-panel__card">
            @if ($christmasEffectsEnabled ?? false)
                @include('partials.seasonal-accent', ['type' => 't4-card', 'variant' => 'booking'])
            @endif
            <header>
                <span class="t4-kicker">Book Your Ride</span>
            </header>
            @include('components.booking-form', ['search' => $search ?? null])
        </div>
    </div>
</section>
