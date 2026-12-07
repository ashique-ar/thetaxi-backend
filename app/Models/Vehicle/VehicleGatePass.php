<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleGatePass extends BaseModel
{
    public const ACTIVE_STATUSES = ['pending_approval', 'approved', 'departed', 'exception_review'];

    protected $table = 'vehicle_gate_passes';

    protected $fillable = [
        'pass_number', 'vehicle_id', 'booking_id', 'booking_item_id', 'requester_id', 'approver_id',
        'exit_officer_id', 'return_officer_id', 'resolver_id', 'reason_type', 'destination', 'purpose',
        'driver_name', 'driver_contact', 'expected_departure_at', 'expected_return_at', 'actual_departure_at',
        'actual_return_at', 'odometer_out', 'odometer_in', 'exit_condition', 'return_condition',
        'decision_note', 'exception_note', 'resolution_note', 'status', 'created_user_id', 'updated_user_id',
    ];

    protected $casts = [
        'expected_departure_at' => 'datetime', 'expected_return_at' => 'datetime',
        'actual_departure_at' => 'datetime', 'actual_return_at' => 'datetime',
        'exit_condition' => 'array', 'return_condition' => 'array',
    ];

    public function vehicle(): BelongsTo { return $this->belongsTo(Vehicle::class); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requester_id'); }
    public function events(): HasMany { return $this->hasMany(VehicleGatePassEvent::class, 'gate_pass_id')->orderBy('created_at'); }
    public function attachments(): HasMany { return $this->hasMany(VehicleGatePassAttachment::class, 'gate_pass_id')->orderBy('created_at'); }
}
