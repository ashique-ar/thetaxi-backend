<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class VehicleDispositionSettlement extends BaseModel
{
    protected $fillable = [
        'vehicle_disposition_id', 'direction', 'amount', 'settlement_date', 'payment_method',
        'reference', 'idempotency_key', 'status', 'reversed_at', 'reversed_by',
        'reversal_reason', 'notes', 'recorded_by', 'request_checksum',
    ];

    protected $casts = ['amount' => 'decimal:4', 'settlement_date' => 'date', 'reversed_at' => 'datetime'];

    public function disposition(): BelongsTo { return $this->belongsTo(VehicleDisposition::class, 'vehicle_disposition_id'); }
    public function documents(): BelongsToMany { return $this->belongsToMany(\App\Models\Document::class, 'vehicle_disposition_settlement_documents')->withTimestamps(); }
}
