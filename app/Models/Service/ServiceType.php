<?php
namespace App\Models\Service;

use App\Models\BaseModel;
use App\Models\User;
use App\Models\Vehicle\VehiclePricing\VehiclePricingSlabDefinition;
use App\Traits\UUID;

/**
 * App\Models\Service\ServiceType
 *
 * @property string $id Primary key (UUID)
 * @property string $code Service type unique code
 * @property string $name Service type name
 * @property string|null $description Service type description (optional)
 * @property string|null $slug Service type URL slug (optional)
 * @property string|null $thumbnail Service type thumbnail image (optional)
 * @property string|null $category Service category (airport, corporate, transport, etc.)
 * @property int|null $priority Service type priority (optional)
 * @property bool|null $is_internal Whether service is internal only (optional)
 * @property bool|null $is_inquiry Whether service requires inquiry form instead of direct booking
 * @property string|null $terms Service terms and conditions (optional)
 * @property string|null $created_user_id ID of user who created this record
 * @property string|null $updated_user_id ID of user who last updated this record
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 *
 * @property-read \App\Models\User|null $createdBy User who created this record
 * @property-read \App\Models\User|null $updatedBy User who last updated this record
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Vehicle\VehiclePricing\VehiclePricingSlabDefinition[] $pricingSlabs Service pricing slabs
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Booking\Booking[] $bookings Bookings for this service type
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Analytics\DemandForecast[] $demandForecasts Demand forecasts
 * @property float|null $minimum_km
 * @property string|null $pricing_basis
 * @property array|null $workflow_config
 */
class ServiceType extends BaseModel
{
    public function assertPricingBasisCanChange(string $basis): void
    {
        if ($basis !== ($this->pricing_basis ?? 'vehicle_group')
            && \Illuminate\Support\Facades\DB::table('booking_items')->where('service_type_id', $this->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'pricing_basis' => 'This service already has bookings. Create a separate service to use a different pricing basis.',
            ]);
        }
    }

    public static function isSelfDriveType(mixed $type): bool
    {
        return is_string($type) && in_array(strtolower(trim($type)), ['self_drive', 'self_driven'], true);
    }


    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'code',
        'name',
        'context',
        'parent_service_type_id',
        'description',
        'type', // self_driven/self_drive or with_driver
        'slug',
        'thumbnail',
        'pricing_mode',
        'pricing_basis',
        'uses_dropoff_time',
        'allow_return_trip',
        'allow_multiple_pickup_locations',
        'allow_multiple_dropoff_locations',
        'form_config',
        'workflow_config',
        'frontend_category',
        'category',
        'priority',
        'is_default',
        'is_portal_hidden',
        'minimum_km',
        'default_payment_arrangement','deposit_mode','deposit_value','settlement_due_days','requires_refundable_deposit',
        'is_internal',
        'is_inquiry',
        'terms',
        'created_user_id',
        'updated_user_id'
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_internal' => 'boolean',
        'is_inquiry' => 'boolean',
        'requires_refundable_deposit' => 'boolean',
        'priority' => 'integer',
        'is_default' => 'boolean',
        'is_portal_hidden' => 'boolean',
        'minimum_km' => 'decimal:2',
        'deposit_value'=>'decimal:2','settlement_due_days'=>'integer',
        'uses_dropoff_time' => 'boolean',
        'allow_return_trip' => 'boolean',
        'allow_multiple_pickup_locations' => 'boolean',
        'allow_multiple_dropoff_locations' => 'boolean',
        'pricing_mode' => 'string',
        'frontend_category' => 'string',
        'category' => 'string',
        'context' => 'string',
        'form_config' => 'array',
        'workflow_config' => 'array',
    ];

    // Relations

    /**
     * Get the user who created this record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_user_id');
    }

    /**
     * Get the user who last updated this record.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_user_id');
    }

    public function workflowRevisions()
    {
        return $this->hasMany(ServiceTypeWorkflowRevision::class)->orderByDesc('revision');
    }

    /**
     * Get all pricing slabs for this service type.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function pricingSlabs()
    {
        return $this->hasMany(VehiclePricingSlabDefinition::class);
    }

    public function packages()
    {
        return $this->hasMany(ServicePackage::class);
    }

    public function parentServiceType()
    {
        return $this->belongsTo(self::class, 'parent_service_type_id');
    }

    public function clonedServiceTypes()
    {
        return $this->hasMany(self::class, 'parent_service_type_id');
    }

    /**
     * Get all bookings for this service type.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function bookings()
    {
        return $this->hasMany(\App\Models\Booking\Booking::class);
    }

    public function addons()
    {
        return $this->hasMany(\App\Models\Vehicle\VehicleAddon::class);
    }

    /**
     * Get all demand forecasts for this service type.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function demandForecasts()
    {
        return $this->hasMany(\App\Models\Analytics\DemandForecast::class);
    }

    public function corporateDistancePolicies()
    {
        return $this->hasMany(\App\Models\Corporate\CorporateServiceDistancePolicy::class);
    }

    /**
     * Scope a query to only include active service types.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->whereNull('deleted_at');
    }

    public function scopeForContext($query, string $context)
    {
        return $query->where('context', $context);
    }

    public function scopePublicContext($query)
    {
        return $query->forContext('public');
    }

    public function scopePortalContext($query)
    {
        return $query->forContext('portal');
    }

    public function scopeCorporateContext($query)
    {
        return $query->forContext('corporate');
    }
}
