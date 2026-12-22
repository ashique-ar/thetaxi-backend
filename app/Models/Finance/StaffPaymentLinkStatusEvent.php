<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class StaffPaymentLinkStatusEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'staff_payment_link_id', 'from_status', 'to_status', 'source',
        'gateway_transaction_id', 'metadata', 'occurred_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'occurred_at' => 'datetime',
    ];
}
