<?php

use App\Http\Controllers\Api\InquiryController;
use App\Http\Controllers\CheckoutController;
use App\Models\Booking\Booking;
use App\Models\Inquiry;
use App\Services\MailDispatchService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    activity()->disableLogging();
    Schema::dropIfExists('inquiries');
    Schema::dropIfExists('bookings');

    Schema::create('bookings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('booking_number')->nullable();
        $table->string('status')->nullable();
        $table->string('payment_status')->nullable();
        $table->json('workflow_data')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    Schema::create('inquiries', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('booking_id')->nullable();
        $table->uuid('vehicle_group_id')->nullable();
        $table->string('inquiry_type')->nullable();
        $table->string('status')->nullable();
        $table->json('payload')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
});

afterEach(function (): void {
    activity()->enableLogging();
});

it('keeps booking attention active until every hotel transfer inquiry is resolved', function (): void {
    $booking = Booking::withoutEvents(fn (): Booking => Booking::create([
        'booking_number' => 'HT-INQUIRY-001',
        'status' => 'confirmed',
        'payment_status' => 'partially_paid',
        'workflow_data' => [
            'hotel_transfer' => [
                'needs_attention' => true,
                'inquiry_count' => 2,
            ],
        ],
    ]));

    $first = Inquiry::withoutEvents(fn (): Inquiry => Inquiry::create([
        'booking_id' => $booking->id,
        'inquiry_type' => 'hotel_transfer',
        'status' => 'open',
        'payload' => ['hotel_transfer_leg_index' => 1, 'date' => '2026-12-23', 'time' => '09:00'],
    ]));
    $second = Inquiry::withoutEvents(fn (): Inquiry => Inquiry::create([
        'booking_id' => $booking->id,
        'inquiry_type' => 'hotel_transfer',
        'status' => 'open',
        'payload' => ['hotel_transfer_leg_index' => 2, 'date' => '2026-12-24', 'time' => '10:00'],
    ]));

    $controller = (new ReflectionClass(InquiryController::class))->newInstanceWithoutConstructor();
    $sync = new ReflectionMethod(InquiryController::class, 'syncHotelTransferAttention');
    Booking::withoutEvents(fn () => $sync->invoke($controller, (string) $booking->id));

    $booking->refresh();
    expect(data_get($booking->workflow_data, 'hotel_transfer.needs_attention'))->toBeTrue()
        ->and(data_get($booking->workflow_data, 'hotel_transfer.inquiry_count'))->toBe(2)
        ->and(data_get($booking->workflow_data, 'hotel_transfer.inquiry_ids'))->toContain((string) $first->id, (string) $second->id);

    Inquiry::withoutEvents(fn () => $first->update(['status' => 'closed']));
    Booking::withoutEvents(fn () => $sync->invoke($controller, (string) $booking->id));
    $booking->refresh();
    expect(data_get($booking->workflow_data, 'hotel_transfer.needs_attention'))->toBeTrue()
        ->and(data_get($booking->workflow_data, 'hotel_transfer.inquiry_count'))->toBe(1);

    Inquiry::withoutEvents(fn () => $second->update(['status' => 'resolved']));
    Booking::withoutEvents(fn () => $sync->invoke($controller, (string) $booking->id));
    $booking->refresh();
    expect(data_get($booking->workflow_data, 'hotel_transfer.needs_attention'))->toBeFalse()
        ->and(data_get($booking->workflow_data, 'hotel_transfer.inquiry_count'))->toBe(0)
        ->and($booking->payment_status)->toBe('partially_paid');
});

it('routes hotel transfer inquiry confirmations to configured internal recipients', function (): void {
    config([
        'mail.customer_cc' => [],
        'mail.bcc_all' => [],
        'mail.inquiry_routing.default' => [
            'cc' => ['reservations@example.com'],
            'bcc' => ['audit@example.com'],
            'include_default_cc' => true,
            'include_default_bcc' => true,
        ],
        'mail.inquiry_routing.hotel_transfer' => [
            'cc' => ['transfers@example.com'],
            'bcc' => [],
            'include_default_cc' => true,
            'include_default_bcc' => true,
        ],
    ]);

    $inquiry = new Inquiry(['inquiry_type' => 'hotel_transfer']);
    $service = new MailDispatchService;
    $resolve = new ReflectionMethod(MailDispatchService::class, 'resolveInquiryRecipients');
    $recipients = $resolve->invoke($service, $inquiry);

    expect($recipients['cc'])->toContain('reservations@example.com', 'transfers@example.com')
        ->and($recipients['bcc'])->toContain('audit@example.com');
});

it('marks a paid mixed booking partially paid while inquiry legs remain', function (): void {
    $booking = Booking::withoutEvents(fn (): Booking => Booking::create([
        'booking_number' => 'HT-PARTIAL-001',
        'status' => 'payment_processing',
        'payment_status' => 'pending',
        'workflow_data' => [
            'hotel_transfer' => [
                'needs_attention' => true,
                'inquiry_count' => 1,
            ],
        ],
    ]));

    $controller = (new ReflectionClass(CheckoutController::class))->newInstanceWithoutConstructor();
    $markPartial = new ReflectionMethod(CheckoutController::class, 'markHotelTransferBookingPartiallyPaid');
    Booking::withoutEvents(fn () => $markPartial->invoke($controller, $booking));

    expect($booking->fresh()->payment_status)->toBe('partially_paid');
});
