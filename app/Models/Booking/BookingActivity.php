<?php

namespace App\Models\Booking;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\RecordsBookingHistoryAtomically;
use App\Models\Sms\SmsMessage;

/**
 * @property string|null $booking_item_id
 * @property string|null $detail

 * @property mixed $event_at
 * @property mixed $meta
*/
class BookingActivity extends BaseModel
{
    use RecordsBookingHistoryAtomically;

    protected $fillable = [
        'booking_id', 'booking_item_id', 'driver_assignment_id', 'inquiry_id',
        'sms_message_id', 'event_key', 'channel', 'result_status', 'source',
        'recipient_masked', 'title', 'detail', 'idempotency_key', 'meta', 'event_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'event_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function smsMessage(): BelongsTo
    {
        return $this->belongsTo(SmsMessage::class, 'sms_message_id');
    }
}
