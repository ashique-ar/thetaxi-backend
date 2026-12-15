<?php

namespace App\Models\Driver;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverTimeOff extends BaseModel
{
    protected $table = 'driver_time_off';

    protected $fillable = ['driver_id', 'starts_at', 'ends_at', 'status', 'reason', 'created_user_id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
