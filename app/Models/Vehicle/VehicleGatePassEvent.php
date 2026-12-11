<?php

namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;

class VehicleGatePassEvent extends BaseModel
{
    protected $table = 'vehicle_gate_pass_events';
    protected $useUserTracking = false;
    protected $fillable = ['gate_pass_id', 'actor_id', 'event_type', 'from_status', 'to_status', 'details'];
    protected $casts = ['details' => 'array'];

    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->dontSubmitEmptyLogs();
    }
}
