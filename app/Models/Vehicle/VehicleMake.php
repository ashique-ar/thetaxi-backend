<?php
namespace App\Models\Vehicle;

use App\Models\BaseModel;
use App\Traits\UUID;

/**
 * App\Models\Vehicle\VehicleMake
 *
 * @property string $id Primary key (UUID)
 * @property string|null $name Vehicle make name (optional)
 * @property string|null $description Vehicle make description (optional)
 * @property string|null $created_user_id ID of user who created this record
 * @property string|null $updated_user_id ID of user who last updated this record
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 *
 * @property-read \App\Models\User|null $createdBy User who created this record
 * @property-read \App\Models\User|null $updatedBy User who last updated this record
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Vehicle\Vehicle[] $vehicles Vehicles of this make
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Vehicle\VehicleModel[] $models Models of this make
 */
class VehicleMake extends BaseModel
{
    

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'description',
        'is_active',
        'created_user_id',
        'updated_user_id'
    ];

    // Relations

    /**
     * Get the user who created this record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function createdBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_user_id');
    }

    /**
     * Get the user who last updated this record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'updated_user_id');
    }

    /**
     * Get all vehicles of this make.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function vehicles()
    {
        return $this->hasManyThrough(
            Vehicle::class,
            VehicleGroup::class,
            'make_id',
            'vehicle_group_id'
        );
    }

    /**
     * Get all models of this make.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function models()
    {
        return $this->hasMany(VehicleModel::class, 'make_id');
    }
}
