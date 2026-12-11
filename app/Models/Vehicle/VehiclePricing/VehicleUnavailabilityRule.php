<?php

namespace App\Models\Vehicle\VehiclePricing;

use App\Models\BaseModel;

class VehicleUnavailabilityRule extends BaseModel
{
    protected $table = 'vehicle_unavailability_rules';

    protected $fillable = ['service_type_ids', 'vehicle_group_ids', 'applicable_contexts', 'valid_from', 'valid_to', 'action', 'is_active', 'created_user_id', 'updated_user_id'];

    protected $casts = [
        'service_type_ids' => 'array',
        'vehicle_group_ids' => 'array',
        'applicable_contexts' => 'array',
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];
}
