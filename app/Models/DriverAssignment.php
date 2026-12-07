<?php

namespace App\Models;

use App\Enums\TripPhase;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingItem;
use App\Models\Driver\Driver;
use App\Models\Driver\RoutePoint;
use App\Models\DriverAssignmentStop;
use App\Services\TimezoneService;
use App\Traits\RecordsBookingHistoryAtomically;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $status
 * @property mixed $requires_approval
 * @property string|null $booking_item_id
 * @property array|null $booking_device_snapshot
 * @property \App\Enums\TripPhase|string|null $trip_phase
 * @property \Illuminate\Support\Carbon|null $assigned_from
 * @property \Illuminate\Support\Carbon|null $assigned_to
 * @property \Illuminate\Support\Carbon|null $confirmed_at
 * @property \Illuminate\Support\Carbon|null $actual_start
 * @property \Illuminate\Support\Carbon|null $actual_end
 * @property \Illuminate\Support\Carbon|null $trip_started_at
 * @property \Illuminate\Support\Carbon|null $trip_completed_at
 * @property \Illuminate\Support\Carbon|null $pickup_arrived_at
 * @property float|null $accept_latitude
 * @property float|null $accept_longitude
 * @property float|null $trip_start_latitude
 * @property float|null $trip_start_longitude
 * @property float|null $pickup_arrival_latitude
 * @property float|null $pickup_arrival_longitude
 * @property float|null $final_latitude
 * @property float|null $final_longitude
 * @property float|null $total_distance_km
 * @property int|null $total_waiting_time_seconds
 * @property \Illuminate\Support\Carbon|null $created_at
*/
class DriverAssignment extends BaseModel
{
    use RecordsBookingHistoryAtomically;
    public const TERMINAL_BOOKING_STATUSES = ['completed', 'cancelled', 'canceled', 'booking_cancelled', 'inquiry_cancelled', 'inquiry_canceled', 'booking_rejected', 'rejected'];
    public const TERMINAL_ITEM_STATUSES = ['completed', 'returned', 'cancelled', 'canceled', 'booking_cancelled', 'rejected'];

    protected $fillable = [
        'driver_id',
        'driver_name_snapshot',
        'booking_id',
        'parent_assignment_id',
        'customer_name',
        'service_type',
        'assigned_from',
        'assigned_to',
        'assignment_type',
        'status',
        'overlap_type',
        'overlap_details',
        'requires_approval',
        'approved_by',
        'approved_at',
        'approval_notes',
        'override_reasons',
        'manually_confirmed',
        'confirmed_by',
        'confirmed_by_name_snapshot',
        'confirmed_at',
        'accept_latitude',
        'accept_longitude',
        'confirmation_method',
        'confirmation_notes',
        'assigned_by',
        'assigned_by_name_snapshot',
        'actual_start',
        'actual_end',
        'assignment_notes',
        'hourly_rate',
        'overtime_applicable',
        'special_requirements',
        'booking_item_id',
        'booking_device_snapshot',
        'trip_phase',
        'trip_started_at',
        'trip_start_latitude',
        'trip_start_longitude',
        'trip_completed_at',
        'pickup_arrived_at',
        'pickup_arrival_latitude',
        'pickup_arrival_longitude',
        'final_latitude',
        'final_longitude',
        'total_distance_km',
        'total_waiting_time_seconds',
        'pickup_waiting_time_seconds',
        'hire_waiting_time_seconds',
        'decline_reason',
        'created_user_id',
        'updated_user_id',
    ];

    protected $casts = [
        'trip_phase' => TripPhase::class,
        'accept_latitude' => 'decimal:8',
        'accept_longitude' => 'decimal:8',
        'trip_started_at' => 'datetime',
        'trip_start_latitude' => 'decimal:8',
        'trip_start_longitude' => 'decimal:8',
        'trip_completed_at' => 'datetime',
        'pickup_arrived_at' => 'datetime',
        'pickup_arrival_latitude' => 'decimal:8',
        'pickup_arrival_longitude' => 'decimal:8',
        'final_latitude' => 'decimal:8',
        'final_longitude' => 'decimal:8',
        'total_distance_km' => 'decimal:2',
        'total_waiting_time_seconds' => 'integer',
        'pickup_waiting_time_seconds' => 'integer',
        'hire_waiting_time_seconds' => 'integer',
        'assigned_from' => 'datetime',
        'assigned_to' => 'datetime',
        'approved_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'actual_start' => 'datetime',
        'actual_end' => 'datetime',
        'overlap_details' => 'array',
        'override_reasons' => 'array',
        'special_requirements' => 'array',
        'booking_device_snapshot' => 'array',
        'manually_confirmed' => 'boolean',
        'requires_approval' => 'boolean',
        'overtime_applicable' => 'boolean',
        'hourly_rate' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (DriverAssignment $assignment): void {
            $assignment->assigned_by_name_snapshot ??= self::userDisplaySnapshot($assignment->assigned_by);
            $assignment->confirmed_by_name_snapshot ??= self::userDisplaySnapshot($assignment->confirmed_by);
            $assignment->driver_name_snapshot ??= self::driverDisplaySnapshot($assignment->driver_id);
        });
        static::updating(function (DriverAssignment $assignment): void {
            if ($assignment->isDirty('confirmed_by')) {
                $assignment->confirmed_by_name_snapshot = self::userDisplaySnapshot($assignment->confirmed_by);
            }
            if ($assignment->isDirty('driver_id')) {
                $assignment->driver_name_snapshot = self::driverDisplaySnapshot($assignment->driver_id);
            }
        });
    }

    /**
     * Custom accessor for assigned_from to convert UTC to user's timezone
     */
    public function getAssignedFromAttribute($value)
    {
        if (!$value)
            return null;
        return TimezoneService::fromUtc($value);
    }

    /**
     * Custom accessor for assigned_to to convert UTC to user's timezone
     */
    public function getAssignedToAttribute($value)
    {
        if (!$value)
            return null;
        return TimezoneService::fromUtc($value);
    }

    /**
     * Custom mutator for assigned_from to convert from user timezone to UTC
     */
    public function setAssignedFromAttribute($value)
    {
        if (!$value) {
            $this->attributes['assigned_from'] = null;
            return;
        }
        $utcDate = TimezoneService::toUtc($value);
        $this->attributes['assigned_from'] = $utcDate->format('Y-m-d H:i:s');
    }

    /**
     * Custom mutator for assigned_to to convert from user timezone to UTC
     */
    public function setAssignedToAttribute($value)
    {
        if (!$value) {
            $this->attributes['assigned_to'] = null;
            return;
        }
        $utcDate = TimezoneService::toUtc($value);
        $this->attributes['assigned_to'] = $utcDate->format('Y-m-d H:i:s');
    }

    private static function userDisplaySnapshot(?string $userId): ?string
    {
        if (!$userId)
            return null;
        $user = User::query()->find($userId, ['id', 'first_name', 'last_name']);
        $name = $user ? trim((string) $user->first_name . ' ' . (string) $user->last_name) : '';
        return $name !== '' ? $name : null;
    }

    private static function driverDisplaySnapshot(?string $driverId): ?string
    {
        if (!$driverId)
            return null;
        $driver = Driver::query()->with('user:id,first_name,last_name')->find($driverId);
        $name = trim((string) (($driver?->user?->first_name ?? '') . ' ' . ($driver?->user?->last_name ?? '')));
        return $name !== '' ? $name : ($driver?->code ?: null);
    }

    /**
     * Driver this assignment belongs to
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * Booking this assignment is for
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Parent assignment (for concurrent assignments)
     */
    public function parentAssignment(): BelongsTo
    {
        return $this->belongsTo(DriverAssignment::class, 'parent_assignment_id');
    }

    /**
     * Child assignments (concurrent assignments)
     */
    public function childAssignments(): HasMany
    {
        return $this->hasMany(DriverAssignment::class, 'parent_assignment_id');
    }

    /**
     * User who approved this assignment
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * User who confirmed this assignment
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * User who assigned the driver
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /**
     * Booking item this assignment is linked to
     */
    public function bookingItem(): BelongsTo
    {
        return $this->belongsTo(BookingItem::class);
    }

    /**
     * Waiting time records for this assignment
     */
    public function waitingTimeRecords(): HasMany
    {
        return $this->hasMany(WaitingTimeRecord::class, 'assignment_id');
    }

    /**
     * Route points recorded during this assignment's trip
     */
    public function routePoints(): HasMany
    {
        return $this->hasMany(RoutePoint::class, 'assignment_id');
    }

    /**
     * Ordered pickup/dropoff progress stops for this assignment.
     */
    public function stops(): HasMany
    {
        return $this->hasMany(DriverAssignmentStop::class, 'assignment_id')
            ->orderBy('route_order');
    }

    /**
     * User who created this record
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_user_id');
    }

    /**
     * User who last updated this record
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_user_id');
    }

    /**
     * Scope for active assignments
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope: assignments currently in an active trip phase, excluding stale
     * rows whose parent booking has already reached a terminal status.
     *
     * This is the single source of truth for "which assignment is the
     * driver's current trip" and must be used everywhere that question is
     * asked (heartbeat, current-assignment, location tracking) so they never
     * disagree with each other.
     */
    public function scopeActiveTripPhase($query)
    {
        return $query
            ->whereIn('trip_phase', [
                TripPhase::ACCEPTED,
                TripPhase::PICKUP_ARRIVED,
                TripPhase::IN_PROGRESS,
            ])
            ->nonTerminalBooking();
    }

    public function scopeNonTerminalBooking($query)
    {
        return $query
            ->whereDoesntHave('booking', fn ($bookingQuery) => $bookingQuery
                ->whereIn('status', self::TERMINAL_BOOKING_STATUSES))
            ->whereDoesntHave('bookingItem', fn ($itemQuery) => $itemQuery
                ->whereIn('status', self::TERMINAL_ITEM_STATUSES));
    }

    /**
     * Scope for pending approval assignments
     */
    public function scopePendingApproval($query)
    {
        return $query->where('status', 'pending_approval');
    }

    /**
     * Scope for assignments requiring manual confirmation
     */
    public function scopeRequiringConfirmation($query)
    {
        return $query->where('manually_confirmed', false)
            ->whereIn('status', ['active', 'pending_approval']);
    }

    /**
     * Scope for concurrent assignments
     */
    public function scopeConcurrent($query)
    {
        return $query->where('assignment_type', 'concurrent');
    }

    /**
     * Scope for assignments within date range
     */
    public function scopeWithinDateRange($query, $from, $to)
    {
        return $query->where(function ($q) use ($from, $to) {
            $q->whereBetween('assigned_from', [$from, $to])
                ->orWhereBetween('assigned_to', [$from, $to])
                ->orWhere(function ($q2) use ($from, $to) {
                    $q2->where('assigned_from', '<=', $from)
                        ->where('assigned_to', '>=', $to);
                });
        });
    }

    /**
     * Check if assignment overlaps with given period
     */
    public function overlapsWithPeriod($from, $to): bool
    {
        return !($this->assigned_to < $from || $this->assigned_from > $to);
    }

    /**
     * Get duration in hours
     */
    public function getDurationInHours(): float
    {
        return $this->assigned_from->diffInHours($this->assigned_to);
    }

    /**
     * Check if assignment is currently active
     */
    public function isCurrentlyActive(): bool
    {
        $now = now();
        return $this->status === 'active' &&
            $this->assigned_from <= $now &&
            $this->assigned_to >= $now;
    }

    /**
     * Check if assignment requires approval
     */
    public function needsApproval(): bool
    {
        return $this->requires_approval && !$this->approved_at;
    }

    /**
     * Check if assignment needs manual confirmation
     */
    public function needsConfirmation(): bool
    {
        return !$this->manually_confirmed &&
            in_array($this->status, ['active', 'pending_approval']);
    }

    /**
     * Calculate total cost for this assignment
     */
    public function calculateCost(): float
    {
        if (!$this->hourly_rate) {
            return 0;
        }

        $hours = $this->getDurationInHours();
        $regularHours = min($hours, 8); // Assume 8 hours is regular
        $overtimeHours = max(0, $hours - 8);

        $cost = $regularHours * $this->hourly_rate;

        if ($this->overtime_applicable && $overtimeHours > 0) {
            $cost += $overtimeHours * ($this->hourly_rate * 1.5); // 1.5x for overtime
        }

        return $cost;
    }
}
