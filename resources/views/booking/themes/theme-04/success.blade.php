@php
    $bookingReference = $booking->booking_number ?? $booking->confirmation_number ?? null;
@endphp
<div class="t4-hub-shell booking-success-page {{ theme_class('booking-success') }}">
    <div class="container">
        <section class="t4-hub-hero-card t4-hub-hero-card--centered">
            <div class="t4-hub-hero-main">
                <span class="t4-pill t4-pill--success">Reservation Confirmed</span>
                <h1 class="t4-hub-title">Booking Confirmed!</h1>
                <p class="t4-hub-lead">Thank you for your booking. Your reservation has been successfully confirmed.</p>
            </div>
            <div class="t4-hub-hero-meta">
                <div class="t4-ref-chip">
                    <span class="t4-ref-chip__label">Booking Reference</span>
                    <span class="t4-ref-chip__value">{{ $bookingReference ?? 'N/A' }}</span>
                </div>
                <div class="t4-hub-hero-actions">
                    @if ($bookingReference)
                        <a href="{{ route('booking.status', ['booking_reference' => $bookingReference]) }}" class="btn btn-primary t4-btn-primary">
                            View Booking Status
                        </a>
                    @endif
                    <a href="{{ route('home') }}" class="btn btn-outline-primary t4-btn-secondary">
                        Return to Home
                    </a>
                </div>
            </div>
        </section>
    </div>
</div>
