<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\Document;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleDisposition extends BaseModel
{
    protected $fillable = [
        'vehicle_id', 'disposition_type', 'reference', 'reason_code', 'reason', 'effective_at',
        'owner_id_at_disposition', 'owner_name_snapshot', 'vehicle_snapshot', 'agreement_status_at_disposition', 'agreement_start_date_at_disposition',
        'agreement_end_date_at_disposition', 'buyer_customer_id', 'buyer_name',
        'buyer_identity_number', 'buyer_phone', 'sale_amount', 'currency', 'settlement_direction',
        'settlement_amount', 'odometer', 'condition_status', 'condition_notes',
        'location', 'handover_recipient', 'notes', 'completed_at', 'performed_by', 'idempotency_key', 'request_checksum',
    ];

    protected $casts = [
        'effective_at' => 'datetime',
        'buyer_identity_number' => 'encrypted',
        'completed_at' => 'datetime',
        'agreement_start_date_at_disposition' => 'date',
        'agreement_end_date_at_disposition' => 'date',
        'sale_amount' => 'decimal:4',
        'settlement_amount' => 'decimal:4',
        'odometer' => 'integer',
        'vehicle_snapshot' => 'array',
    ];

    public function vehicle(): BelongsTo { return $this->belongsTo(Vehicle::class); }
    public function ownerAtDisposition(): BelongsTo { return $this->belongsTo(VehicleOwner::class, 'owner_id_at_disposition'); }
    public function buyer(): BelongsTo { return $this->belongsTo(Customer::class, 'buyer_customer_id'); }
    public function performer(): BelongsTo { return $this->belongsTo(User::class, 'performed_by'); }
    public function documents(): BelongsToMany { return $this->belongsToMany(Document::class, 'vehicle_disposition_documents')->withTimestamps(); }
    public function settlements(): HasMany { return $this->hasMany(VehicleDispositionSettlement::class)->orderBy('settlement_date')->orderBy('created_at'); }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Vehicle disposition records are immutable.'));
        static::deleting(fn () => throw new \LogicException('Vehicle disposition records cannot be deleted.'));
    }
}
