<?php

namespace App\Services\Driver;

use App\Enums\TripPhase;
use App\Events\AssignmentStatusChanged;
use App\Models\Driver\Driver;
use App\Models\Driver\DriverAssignmentNotification;
use App\Models\Driver\DriverSession;
use App\Models\DriverAssignment;
use App\Models\Booking\BookingItem;
use App\Services\BookingPaymentPolicy;
use App\Services\WebsiteSettingsService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile Assignment Service
 *
 * Handles driver-facing assignment operations for the mobile API:
 * listing, accepting, declining, and creating assignments.
 *
 * @see Requirements 1.1, 1.2, 1.4, 1.5, 1.6, 2.1–2.5, 12.7
 */
class MobileAssignmentService
{
    private const MISSED_OFFER_RECOVERY_HOURS = 24;

    public function __construct(
        private NotificationTriggerService $notificationService,
        private TripTrackingService $tripTrackingService,
        private ?LocationService $locationService = null,
    )
    {
    }

    private function baseAssignmentQuery(Driver $driver): Builder
    {
        return DriverAssignment::where('driver_id', $driver->id)
            ->with([
                'booking',
                'booking.customer.user',
                'booking.employeeUser',
                'booking.corporateAccount',
                'bookingItem',
                'bookingItem.serviceType',
                'bookingItem.vehicle.group',
            ]);
    }

    /**
     * Get paginated assignments for a driver with optional status filter.
     */
    public function getDriverAssignments(Driver $driver, array $filters = []): LengthAwarePaginator
    {
        $this->reconcileCompletedBookingAssignments($driver);
        $query = $this->baseAssignmentQuery($driver);

        if (!empty($filters['status'])) {
            $statusFilter = strtolower((string) $filters['status']);

            // The mobile client may request both inbox aliases together.
            // Treat comma-separated inbox aliases like the pending view rather
            // than comparing the entire string to a database status value.
            $statusFilters = array_values(array_filter(array_map(
                static fn (string $status): string => trim($status),
                explode(',', $statusFilter),
            )));

            switch ($statusFilter) {
                // Mobile app friendly alias for upcoming/pending hires.
                case 'pending':
                case 'upcoming':
                    $query->whereIn('status', ['active', 'pending_approval', 'confirmed', 'approved'])
                        ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]));
                    $this->excludeTerminalBookings($query);
                    $this->excludeStaleOffers($query);
                    break;

                case 'in_progress':
                    $query->whereIn('trip_phase', [TripPhase::ACCEPTED, TripPhase::PICKUP_ARRIVED, TripPhase::IN_PROGRESS]);
                    $this->excludeTerminalBookings($query);
                    break;

                default:
                    if (count($statusFilters) > 1 && count(array_diff($statusFilters, ['pending', 'assigned', 'upcoming'])) === 0) {
                        $query->whereIn('status', ['active', 'pending_approval', 'confirmed', 'approved'])
                            ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]));
                        $this->excludeTerminalBookings($query);
                        $this->excludeStaleOffers($query);
                        break;
                    }

                    $query->where('status', $filters['status']);
                    if (!in_array($statusFilter, ['completed', 'cancelled', 'declined'], true)) {
                        $this->excludeTerminalBookings($query);
                    }
                    break;
            }
        } else {
            // The assignments endpoint is the operational inbox. Completed
            // hires belong to the dedicated /hires history endpoint; returning
            // them here makes older mobile clients reopen the end-hire screen.
            $query->whereIn('status', ['active', 'pending_approval', 'confirmed', 'approved'])
                ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]));
            $this->excludeTerminalBookings($query);
            $this->excludeStaleOffers($query);
        }

        if (!empty($filters['date'])) {
            $date = Carbon::parse($filters['date'])->toDateString();
            $query->whereDate('assigned_from', '<=', $date)
                ->whereDate('assigned_to', '>=', $date);
        }

        if (!empty($filters['from'])) {
            $from = Carbon::parse($filters['from']);
            $query->where(function (Builder $q) use ($from) {
                $q->whereNull('assigned_to')
                    ->orWhere('assigned_to', '>=', $from);
            });
        }

        if (!empty($filters['to'])) {
            $to = Carbon::parse($filters['to']);
            $query->where('assigned_from', '<=', $to);
        }

        $this->orderAssignmentsByPickupProximity($query);

        $perPage = (int) ($filters['per_page'] ?? 15);
        if ($perPage <= 0) {
            $perPage = 15;
        }

        return $query->paginate($perPage);
    }

    /**
     * Get the current active assignment for a driver (time-bounded, status active).
     */
    public function getCurrentAssignment(Driver $driver): ?DriverAssignment
    {
        $this->reconcileCompletedBookingAssignments($driver);
        $now = Carbon::now();

        $query = $this->baseAssignmentQuery($driver)
            ->whereIn('status', ['active', 'confirmed', 'approved'])
            ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]));
        $this->excludeTerminalBookings($query);
        $this->excludeStaleOffers($query);

        $activeAssignment = $query
            ->where(function (Builder $query) use ($now) {
                $query->where(function (Builder $scheduled) use ($now) {
                    $scheduled->where('assigned_from', '<=', $now)
                        ->where(function (Builder $end) use ($now) {
                            $end->whereNull('assigned_to')
                                ->orWhere('assigned_to', '>=', $now);
                        });
                })->orWhereIn('trip_phase', [
                    TripPhase::ACCEPTED,
                    TripPhase::PICKUP_ARRIVED,
                    TripPhase::IN_PROGRESS,
                ]);
            })
            ->orderByDesc('assigned_from')
            ->first();
        if ($activeAssignment) return $activeAssignment;

        return null;
    }

    /** Resolve a notification's assignment by ID without relying on the inbox query. */
    public function getNotifiedAssignment(Driver $driver, string $assignmentId): ?DriverAssignment
    {
        $this->reconcileCompletedBookingAssignments($driver);

        $query = $this->baseAssignmentQuery($driver)
            ->useWritePdo()
            ->whereKey($assignmentId)
            ->whereIn('status', ['active', 'pending_approval', 'approved', 'confirmed'])
            ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]))
            ->nonTerminalBooking();
        $this->excludeStaleOffers($query);

        return $query->first();
    }

    /**
     * Return the driver's operational trip without allowing a completed parent
     * booking to leak back through heartbeat or status responses.
     * Keep this frequent read column-limited and read-only; assignment listing
     * and current-assignment sync handle stale-row repair separately.
     */
    public function getActiveTripAssignment(Driver $driver): ?DriverAssignment
    {
        return DriverAssignment::query()
            ->where('driver_id', $driver->id)
            ->activeTripPhase()
            ->orderByDesc('updated_at')
            ->first(['id', 'driver_id', 'trip_phase', 'updated_at']);
    }

    public function getPendingAssignments(Driver $driver): Collection
    {
        $this->reconcileCompletedBookingAssignments($driver);

        $query = $this->baseAssignmentQuery($driver)
            ->whereIn('status', ['active', 'pending_approval', 'confirmed', 'approved'])
            ->where(fn (Builder $phase) => $phase->whereNull('trip_phase')->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]));
        $this->excludeTerminalBookings($query);
        $this->excludeStaleOffers($query);

        $this->orderAssignmentsByPickupProximity($query);

        return $query->get();
    }

    /** Order upcoming pickups soonest-first, then the most recently missed pickup. */
    private function orderAssignmentsByPickupProximity(Builder $query): void
    {
        $now = Carbon::now('UTC');
        $query
            ->orderByRaw('CASE WHEN assigned_from >= ? THEN 0 ELSE 1 END ASC', [$now])
            ->orderByRaw('CASE WHEN assigned_from >= ? THEN assigned_from END ASC', [$now])
            ->orderByRaw('CASE WHEN assigned_from < ? THEN assigned_from END DESC', [$now])
            ->orderBy('assigned_from')
            ->orderBy('id');
    }

    /**
     * Repair stale assignment/session rows left behind when a booking was
     * completed administratively before the mobile assignment was closed.
     */
    public function reconcileCompletedBookingAssignments(Driver $driver): int
    {
        return DB::transaction(function () use ($driver) {
            $assignments = DriverAssignment::query()
                ->where('driver_id', $driver->id)
                ->where(function (Builder $query) {
                    $query->whereNull('trip_phase')
                        ->orWhereNotIn('trip_phase', [TripPhase::COMPLETED, TripPhase::DECLINED]);
                })
                ->whereHas('booking', fn(Builder $query) => $query->where('status', 'completed'))
                ->with('booking:id,completed_at')
                ->lockForUpdate()
                ->get();

            if ($assignments->isEmpty()) {
                return 0;
            }

            foreach ($assignments as $assignment) {
                $completedAt = $assignment->booking?->completed_at ?? Carbon::now('UTC');
                $assignment->update([
                    'status' => 'completed',
                    'trip_phase' => TripPhase::COMPLETED,
                    'trip_completed_at' => $assignment->trip_completed_at ?? $completedAt,
                    'actual_end' => $assignment->actual_end ?? $completedAt,
                ]);
            }

            DriverSession::query()
                ->whereIn('assignment_id', $assignments->pluck('id'))
                ->get()->each(fn (DriverSession $session) => $session->update(['assignment_id' => null]));
            $driver->unsetRelation('activeSession');

            Log::warning('Reconciled stale driver assignments for completed bookings', [
                'driver_id' => $driver->id,
                'assignment_ids' => $assignments->pluck('id')->all(),
            ]);

            return $assignments->count();
        });
    }

    /**
     * Prevent undispatched bookings and completed/cancelled hires
     * from surfacing in driver-facing active and upcoming views.
     * Only bookings/items that have been dispatched by portal dispatchers are shown to driver.
     */
    private function excludeTerminalBookings(Builder $query): void
    {
        $query->nonTerminalBooking()
            ->where(function (Builder $assignmentQuery) {
                $assignmentQuery->whereHas('booking.dispatches', function (Builder $dispatchQuery) {
                    $dispatchQuery->whereNotNull('dispatched_at')
                        ->whereIn('dispatch_status', ['dispatched', 'in_progress'])
                        ->where(function (Builder $dispatchQuery) {
                            $dispatchQuery->where(function (Builder $driverQuery) {
                                $driverQuery->whereNull('booking_dispatches.driver_id')
                                    ->orWhereColumn('booking_dispatches.driver_id', 'driver_assignments.driver_id');
                            })->where(function (Builder $itemQuery) {
                                    $itemQuery->where(function (Builder $legacyItemQuery) {
                                        $legacyItemQuery
                                            // A booking-level dispatch has no item
                                            // ID. It still authorizes the driver's
                                            // linked assignment for that booking.
                                            ->whereNull('booking_dispatches.booking_item_id');
                                    })->orWhereColumn('booking_dispatches.booking_item_id', 'driver_assignments.booking_item_id');
                                });
                        });
                })
                    ->orWhereIn('trip_phase', [
                        TripPhase::ACCEPTED,
                        TripPhase::PICKUP_ARRIVED,
                        TripPhase::IN_PROGRESS,
                    ]);
            });
    }

    /** Keep reassigned, terminal, and long-expired offers out of the driver's inbox. */
    private function excludeStaleOffers(Builder $query): void
    {
        $activeTripPhases = [
            TripPhase::ACCEPTED,
            TripPhase::PICKUP_ARRIVED,
            TripPhase::IN_PROGRESS,
        ];
        $now = Carbon::now('UTC');
        $recoveryCutoff = $now->copy()->subHours(self::MISSED_OFFER_RECOVERY_HOURS);
        $query->where(function (Builder $query) use ($activeTripPhases, $now, $recoveryCutoff) {
            $query->whereIn('trip_phase', $activeTripPhases)
                ->orWhere(function (Builder $offerQuery) use ($now, $recoveryCutoff) {
                    $offerQuery->where(function (Builder $itemQuery) {
                        $itemQuery->whereNull('driver_assignments.booking_item_id')
                            ->orWhereHas('bookingItem', function (Builder $relatedItemQuery) {
                                $relatedItemQuery
                                    ->where(function (Builder $driverQuery) {
                                        $driverQuery->whereNull('booking_items.driver_id')
                                            ->orWhereColumn('booking_items.driver_id', 'driver_assignments.driver_id');
                                    })
                                    ->where(function (Builder $statusQuery) {
                                        $statusQuery->whereNull('booking_items.status')
                                            ->orWhereNotIn('booking_items.status', DriverAssignment::TERMINAL_ITEM_STATUSES);
                                    });
                            });
                    })->where(function (Builder $dateQuery) use ($now, $recoveryCutoff) {
                        $dateQuery->where('assigned_to', '>=', $now)
                            ->orWhere(function (Builder $unboundedQuery) use ($recoveryCutoff) {
                                $unboundedQuery->whereNull('assigned_to')
                                    ->where('assigned_from', '>=', $recoveryCutoff);
                            })
                            ->orWhereExists(function ($dispatchQuery) use ($recoveryCutoff) {
                                $dispatchQuery->selectRaw('1')
                                    ->from('booking_dispatches')
                                    ->whereColumn('booking_dispatches.booking_id', 'driver_assignments.booking_id')
                                    ->whereColumn('booking_dispatches.driver_id', 'driver_assignments.driver_id')
                                    ->whereNotNull('booking_dispatches.dispatched_at')
                                    ->where('booking_dispatches.dispatched_at', '>=', $recoveryCutoff)
                                    ->whereIn('booking_dispatches.dispatch_status', ['dispatched', 'in_progress'])
                                    ->where(function ($itemQuery) {
                                        $itemQuery->whereNull('booking_dispatches.booking_item_id')
                                            ->orWhereColumn('booking_dispatches.booking_item_id', 'driver_assignments.booking_item_id');
                                    });
                            });
                    });
                });
        });
    }

    /**
     * Get completed hire history for a driver.
     */
    public function getDriverHires(Driver $driver, array $filters = []): LengthAwarePaginator
    {
        // Older deployments could mark the parent booking complete without
        // updating the driver's trip_phase. Repair those rows before history
        // is queried, matching the assignments/current endpoints.
        $this->reconcileCompletedBookingAssignments($driver);

        $query = $this->baseAssignmentQuery($driver)
            ->where(function (Builder $completion) {
                $completion->where('trip_phase', TripPhase::COMPLETED)
                    ->orWhere('status', 'completed')
                    ->orWhereNotNull('trip_completed_at')
                    ->orWhereNotNull('actual_end');
            });

        if (!empty($filters['date'])) {
            $query->whereRaw('DATE(COALESCE(trip_completed_at, actual_end)) = ?', [
                Carbon::parse($filters['date'])->toDateString(),
            ]);
        }

        if (!empty($filters['from'])) {
            $query->whereRaw('COALESCE(trip_completed_at, actual_end) >= ?', [
                Carbon::parse($filters['from'])->startOfDay(),
            ]);
        }

        if (!empty($filters['to'])) {
            $query->whereRaw('COALESCE(trip_completed_at, actual_end) <= ?', [
                Carbon::parse($filters['to'])->endOfDay(),
            ]);
        }

        $query->orderByRaw('COALESCE(trip_completed_at, actual_end) DESC')
            ->orderByDesc('id');

        $perPage = (int) ($filters['per_page'] ?? 15);
        if ($perPage <= 0) {
            $perPage = 15;
        }

        return $query->paginate($perPage);
    }

    /**
     * Accept a driver assignment.
     *
     * Validates state, transitions to confirmed, sets trip_phase to accepted,
     * and links the active DriverSession.
     *
     * @throws \InvalidArgumentException
     */
    public function acceptAssignment(Driver $driver, DriverAssignment $assignment, array $location = []): DriverAssignment
    {
        $mobileSettings = app(WebsiteSettingsService::class)->getDriverMobileSettings();
        $releaseValidated = filter_var($mobileSettings['driver_mobile_mandatory_release_validated'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $minimumBuilds = $releaseValidated ? [
            'android' => (int) ($mobileSettings['driver_mobile_android_minimum_build'] ?? 0),
            'ios' => (int) ($mobileSettings['driver_mobile_ios_minimum_build'] ?? 0),
        ] : ['android' => 0, 'ios' => 0];

        return DB::transaction(function () use ($driver, $assignment, $location, $minimumBuilds) {
            // Serialize accept decisions for this driver so two devices cannot
            // accept different queue positions at the same time.
            $driver = Driver::query()->lockForUpdate()->findOrFail($driver->id);
            $assignment = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->assertAssignmentOwnership($driver, $assignment);

            if ($assignment->status === 'confirmed') {
                throw new \InvalidArgumentException('ASSIGNMENT_ALREADY_CONFIRMED');
            }

            if (!in_array($assignment->status, ['active', 'pending_approval'], true)) {
                throw new \InvalidArgumentException('ASSIGNMENT_INVALID_STATE');
            }

            $device = \App\Models\Driver\DriverDevice::query()
                ->where('driver_id', $driver->id)
                ->when($driver->current_device_uuid, fn ($query) => $query->where('device_uuid', $driver->current_device_uuid))
                ->where('is_active', true)
                ->orderByDesc('last_active_at')
                ->lockForUpdate()
                ->first();
            $minimumBuild = $minimumBuilds[strtolower((string) $device?->platform)] ?? 0;
            $anyMinimumBuild = max($minimumBuilds) > 0;
            if ((!$device && $anyMinimumBuild) || ($device && $minimumBuild > 0 && (!is_numeric($device->app_build) || (int) $device->app_build < $minimumBuild))) {
                throw new \InvalidArgumentException('UPDATE_REQUIRED');
            }

            $this->assertAssignmentStillCurrent($assignment);
            $this->assertAssignmentIsNextForDriver($driver, $assignment);
            $now = Carbon::now('UTC');

            $assignment->update([
                'status' => 'confirmed',
                'confirmed_at' => $now,
                'confirmed_by' => $driver->user_id,
                'trip_phase' => TripPhase::ACCEPTED,
                'accept_latitude' => $location['latitude'] ?? null,
                'accept_longitude' => $location['longitude'] ?? null,
                'booking_device_snapshot' => $this->buildBookingDeviceSnapshot($location['device_snapshot'] ?? null, $now),
            ]);

            // Link active session to assignment
            $session = $driver->activeSession;
            if ($session) {
                $session->update(['assignment_id' => $assignment->id]);
            }

            if (isset($location['latitude'], $location['longitude'])) {
                ($this->locationService ?? app(LocationService::class))->updateLocation($driver, [
                    'latitude' => $location['latitude'],
                    'longitude' => $location['longitude'],
                    'recorded_at' => $now,
                ]);
            }

            $updated = $assignment->fresh([
                'booking',
                'bookingItem',
                'bookingItem.vehicle.owner',
                'bookingItem.vehicle.group',
            ]);

            $this->tripTrackingService->ensureAssignmentStops($updated);

            try {
                $this->notificationService->acknowledgeAssignment($updated, (string) $driver->id, 'accepted');
            } catch (\Throwable $exception) {
                Log::warning('Assignment accepted but notification acknowledgement could not be recorded', [
                    'assignment_id' => $updated->id,
                    'driver_id' => $driver->id,
                    'error' => $exception->getMessage(),
                ]);
            }

            // Broadcast status change to admin panel for real-time sync
            $this->broadcastStatusChange($updated, 'accepted', $driver);

            return $updated;
        });
    }

    private function assertAssignmentStillCurrent(DriverAssignment $assignment): void
    {
        if ($assignment->booking_id && DB::table('bookings')
            ->where('id', $assignment->booking_id)
            ->whereIn('status', DriverAssignment::TERMINAL_BOOKING_STATUSES)
            ->exists()) {
            throw new \InvalidArgumentException('ASSIGNMENT_SUPERSEDED');
        }

        if ($assignment->booking_item_id) {
            $item = BookingItem::query()
                ->whereKey($assignment->booking_item_id)
                ->where('booking_id', $assignment->booking_id)
                ->lockForUpdate()
                ->first();

            if (
                !$item
                || ($item->driver_id && (string) $item->driver_id !== (string) $assignment->driver_id)
                || in_array((string) $item?->status, DriverAssignment::TERMINAL_ITEM_STATUSES, true)
            ) {
                throw new \InvalidArgumentException('ASSIGNMENT_SUPERSEDED');
            }

            $dispatchIsCurrent = DB::table('booking_dispatches')
                ->where('booking_id', $assignment->booking_id)
                ->where('booking_item_id', $assignment->booking_item_id)
                ->where('driver_id', $assignment->driver_id)
                ->whereNotNull('dispatched_at')
                ->whereIn('dispatch_status', ['dispatched', 'in_progress'])
                ->exists();
            if (!$dispatchIsCurrent) {
                throw new \InvalidArgumentException('ASSIGNMENT_SUPERSEDED');
            }
        }

        if ($assignment->assigned_to && $assignment->assigned_to->isPast()
            && !$this->hasRecentCurrentDispatch($assignment)) {
            throw new \InvalidArgumentException('ASSIGNMENT_EXPIRED');
        }

    }

    private function hasRecentCurrentDispatch(DriverAssignment $assignment): bool
    {
        $dispatchQuery = DB::table('booking_dispatches')
            ->where('booking_id', $assignment->booking_id)
            ->where('driver_id', $assignment->driver_id)
            ->whereNotNull('dispatched_at')
            ->where('dispatched_at', '>=', Carbon::now('UTC')->subHours(self::MISSED_OFFER_RECOVERY_HOURS))
            ->whereIn('dispatch_status', ['dispatched', 'in_progress']);

        if ($assignment->booking_item_id) {
            $dispatchQuery->where('booking_item_id', $assignment->booking_item_id);
        } else {
            $dispatchQuery->whereNull('booking_item_id');
        }

        return $dispatchQuery->exists();
    }

    /** Keep offer ordering authoritative even when a driver's app has stale data. */
    private function assertAssignmentIsNextForDriver(Driver $driver, DriverAssignment $assignment): void
    {
        if ($this->getActiveTripAssignment($driver)) {
            throw new \InvalidArgumentException('ASSIGNMENT_WAITING_FOR_EARLIER_ASSIGNMENT');
        }

        $eligibleOffers = $this->baseAssignmentQuery($driver)
            ->whereIn('status', ['active', 'pending_approval'])
            ->where(function (Builder $query) {
                $query->whereNull('trip_phase')
                    ->orWhereNotIn('trip_phase', [
                        TripPhase::COMPLETED,
                        TripPhase::DECLINED,
                        TripPhase::ACCEPTED,
                        TripPhase::PICKUP_ARRIVED,
                        TripPhase::IN_PROGRESS,
                    ]);
            });

        $this->excludeTerminalBookings($eligibleOffers);
        $this->excludeStaleOffers($eligibleOffers);
        $this->orderAssignmentsByPickupProximity($eligibleOffers);

        if ((string) $eligibleOffers->value('id') !== (string) $assignment->id) {
            throw new \InvalidArgumentException('ASSIGNMENT_WAITING_FOR_EARLIER_ASSIGNMENT');
        }
    }

    private function buildBookingDeviceSnapshot(mixed $snapshot, Carbon $capturedAt): ?array
    {
        if (!is_array($snapshot)) {
            return null;
        }

        $allowed = [
            'device_uuid', 'device_name', 'device_model', 'device_manufacturer', 'platform',
            'os_version', 'app_version', 'app_build',
        ];
        $values = array_filter(
            array_intersect_key($snapshot, array_flip($allowed)),
            static fn ($value): bool => is_string($value) && trim($value) !== '',
        );

        if ($values === []) {
            return null;
        }

        return [
            ...$values,
            'captured_at' => $capturedAt->toIso8601String(),
            'source' => 'driver_assignment_acceptance',
        ];
    }

    /**
     * Decline a driver assignment.
     *
     * @throws \InvalidArgumentException
     */
    public function declineAssignment(Driver $driver, DriverAssignment $assignment, string $reason): DriverAssignment
    {
        $alreadyDeclined = false;
        $updated = DB::transaction(function () use ($driver, $assignment, $reason, &$alreadyDeclined): DriverAssignment {
            $locked = DriverAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $this->assertAssignmentOwnership($driver, $locked);

            if ($locked->status === 'declined') {
                $alreadyDeclined = true;

                return $locked->fresh(['booking', 'bookingItem', 'driver.user']);
            }

            if (!in_array($locked->status, ['active', 'pending_approval'], true)) {
                throw new \InvalidArgumentException('ASSIGNMENT_INVALID_STATE');
            }

            $locked->update([
                'status' => 'declined',
                'trip_phase' => TripPhase::DECLINED,
                'decline_reason' => trim($reason),
            ]);

            // The booking item owns the operational driver selection. Clear it
            // only when it still points at the declining driver so a concurrent
            // staff reassignment can never be overwritten by this response.
            if ($locked->booking_item_id) {
                $bookingItem = BookingItem::query()
                    ->whereKey($locked->booking_item_id)
                    ->where('driver_id', $driver->id)
                    ->lockForUpdate()->first();
                if ($bookingItem) $bookingItem->update(['driver_id' => null]);
            }

            return $locked->fresh(['booking', 'bookingItem', 'driver.user']);
        });

        if (!$alreadyDeclined) {
            // Broadcast only the transition, not an idempotent retry.
            $this->broadcastStatusChange($updated, 'declined', $driver);
        }

        return $updated;
    }

    private function assertAssignmentOwnership(Driver $driver, DriverAssignment $assignment): void
    {
        if ((string) $assignment->driver_id !== (string) $driver->id) {
            throw new \InvalidArgumentException('ASSIGNMENT_NOT_FOUND');
        }
    }

    /**
     * Get all drivers with computed Driver_Status (online/offline/on_hire).
     */
    public function getDriversWithStatus(): Collection
    {
        if (!app(\App\Services\WebsiteSettingsService::class)->isDriverMobileAppEnabled()) {
            return collect();
        }

        return Driver::with(['activeSession'])
            ->get()
            ->map(function (Driver $driver) {
                $status = 'offline';

                if ($driver->is_online && $driver->activeSession) {
                    // Check if driver has an in-progress trip
                    $hasActiveTrip = DriverAssignment::where('driver_id', $driver->id)
                        ->where('trip_phase', TripPhase::IN_PROGRESS)
                        ->exists();

                    $status = $hasActiveTrip ? 'on_hire' : 'online';
                }

                $driver->setAttribute('driver_status', $status);

                return $driver;
            });
    }

    /**
     * Create a new driver assignment and trigger notification.
     */
    public function createAssignment(array $data): DriverAssignment
    {
        return DB::transaction(function () use ($data) {
            if (!empty($data['booking_item_id'])) {
                BookingItem::query()->where('booking_id', $data['booking_id'])
                    ->whereKey($data['booking_item_id'])->firstOrFail();
            }
            $assignment = DriverAssignment::create(array_merge($data, [
                'trip_phase' => TripPhase::ACTIVE,
                'status' => $data['status'] ?? 'active',
            ]));

            DB::afterCommit(
                fn () => $this->notificationService->sendAssignmentNotification($assignment),
            );

            return $assignment;
        });
    }

    /**
     * Broadcast assignment status change to the admin panel channel.
     *
     * Fires an AssignmentStatusChanged event so the admin panel
     * receives real-time updates when a driver accepts or declines.
     *
     * @see Requirements 14.5, 14.6
     */
    private function broadcastStatusChange(DriverAssignment $assignment, string $action, Driver $driver): void
    {
        try {
            broadcast(new AssignmentStatusChanged([
                'assignment_id' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_item_id' => $assignment->booking_item_id,
                'driver_id' => $driver->id,
                'driver_name' => $driver->user
                    ? trim($driver->user->first_name . ' ' . $driver->user->last_name)
                    : ($driver->code ?? 'Unknown'),
                'action' => $action,
                'status' => $assignment->status,
                'trip_phase' => $assignment->trip_phase?->value,
                'decline_reason' => $assignment->decline_reason,
                'updated_at' => $assignment->updated_at?->toIso8601String(),
            ]));
        } catch (\Exception $e) {
            Log::warning('Failed to broadcast assignment status change to admin', [
                'assignment_id' => $assignment->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Convert assignment model to a consistent mobile payload.
     */
    public function buildAssignmentPayload(?DriverAssignment $assignment): ?array
    {
        if (!$assignment) {
            return null;
        }

        $assignment->loadMissing([
            'booking',
            'booking.customer.user',
            'bookingItem',
            'bookingItem.serviceType',
            'bookingItem.vehicle.group',
            'stops',
        ]);

        $booking = $assignment->booking;
        $bookingItem = $assignment->bookingItem;
        $customerUser = $booking?->customer?->user;
        $bookingParty = $this->resolveBookingParty($assignment);

        $paymentDetails = $this->resolvePaymentDetails($assignment);
        $pricingVisible = app(BookingPaymentPolicy::class)->driverCanViewPricing($booking);
        $fareAmount = $pricingVisible ? $this->resolveFareAmount($assignment) : null;
        $pricingMetrics = $this->buildPricingMetrics($bookingItem, $assignment);
        if ($assignment->relationLoaded('mobileDriverNotification')) {
            $notification = $assignment->getRelation('mobileDriverNotification');
        } else {
            $notification = Schema::hasTable('driver_assignment_notifications')
                ? DriverAssignmentNotification::query()
                ->where('assignment_id', $assignment->id)
                ->where('driver_id', $assignment->driver_id)
                ->first(['id', 'acknowledged_at', 'acknowledgement_source'])
                : null;
        }

        // Driver responses are an explicit projection. Never serialize loaded booking,
        // pricing, tracking, approval, or internal assignment relations implicitly.
        $payload = [
            'id' => $assignment->id,
            'driver_id' => $assignment->driver_id,
            'booking_id' => $assignment->booking_id,
            'booking_item_id' => $assignment->booking_item_id,
            'parent_assignment_id' => $assignment->parent_assignment_id,
            'status' => $assignment->status,
            'trip_phase' => $assignment->trip_phase?->value,
            'assignment_type' => $assignment->assignment_type,
            'assignment_notes' => $assignment->assignment_notes,
            'special_requirements' => $assignment->special_requirements,
            'pickup_arrived_at' => $assignment->pickup_arrived_at?->toIso8601String(),
            'trip_started_at' => $assignment->trip_started_at?->toIso8601String(),
            'created_at' => $assignment->created_at?->toIso8601String(),
            'updated_at' => $assignment->updated_at?->toIso8601String(),
            'notification_id' => $notification?->id,
            'notification' => $notification ? [
                'id' => $notification->id,
                'acknowledged_at' => $notification->acknowledged_at?->toIso8601String(),
                'acknowledgement_source' => $notification->acknowledgement_source,
                'acknowledgement_required' => $notification->acknowledged_at === null,
            ] : null,
        ];
        $payload['payment_type'] = $paymentDetails['payment_type'];
        $payload['payment_collection_method'] = $paymentDetails['payment_collection_method'];
        $payload['payment_collection_status'] = $paymentDetails['payment_collection_status'];
        $payload['payment_collection_required'] = $paymentDetails['payment_collection_required'];
        $payload['payment_instruction'] = $paymentDetails['payment_instruction'];
        $payload['pricing_visible'] = $pricingVisible;
        $payload['amount_to_collect'] = $paymentDetails['payment_collection_required']
            ? max(0, round($fareAmount - (float) ($booking?->payment_collected_amount ?? 0), 2))
            : null;
        $payload['payment'] = [
            'collection_required' => (bool) $paymentDetails['payment_collection_required'],
            'amount_to_collect' => $paymentDetails['payment_collection_required']
                ? max(0, round($fareAmount - (float) ($booking?->payment_collected_amount ?? 0), 2))
                : 0,
            'currency' => $bookingItem?->currency ?? $booking?->currency,
            'collection_message' => $paymentDetails['payment_instruction'],
            'collection_status' => $paymentDetails['payment_collection_status'],
        ];
        $payload['duration_days'] = $pricingMetrics['duration_days'];
        $payload['duration_hours'] = $pricingMetrics['duration_hours'];
        $payload['duration_minutes'] = $pricingMetrics['duration_minutes'];
        $payload['included_duration_days'] = $pricingMetrics['included_duration_days'];
        $payload['included_duration_hours'] = $pricingMetrics['included_duration_hours'];
        $payload['included_duration_minutes'] = $pricingMetrics['included_duration_minutes'];
        $payload['hire_km'] = $pricingMetrics['hire_km'];
        $payload['waiting_hours'] = $pricingMetrics['waiting_hours'];
        $payload['waiting_minutes'] = $pricingMetrics['waiting_minutes'];
        $payload['pickup_waiting_minutes'] = $pricingMetrics['pickup_waiting_minutes'];
        $payload['hire_waiting_minutes'] = $pricingMetrics['hire_waiting_minutes'];
        $payload['total_waiting_minutes'] = $pricingMetrics['total_waiting_minutes'];
        if ($pricingVisible) {
            $payload['fare_amount'] = $fareAmount;
            $payload['total_amount'] = $fareAmount;
            $payload['currency'] = $bookingItem?->currency ?? $booking?->currency;
            $payload['waiting_charge'] = $pricingMetrics['waiting_charge'];
            $payload['pricing_metrics'] = $this->driverPricingMetrics($pricingMetrics);
        }
        $payload['operational_metrics'] = [
            'distance_km' => $assignment->total_distance_km !== null
                ? round((float) $assignment->total_distance_km, 3)
                : null,
            'duration_minutes' => $assignment->trip_started_at && $assignment->trip_completed_at
                ? round($assignment->trip_started_at->diffInSeconds($assignment->trip_completed_at) / 60, 3)
                : null,
            'waiting_seconds' => $assignment->total_waiting_time_seconds !== null
                ? (int) $assignment->total_waiting_time_seconds
                : null,
            'pickup_waiting_seconds' => (int) ($assignment->pickup_waiting_time_seconds ?? 0),
            'hire_waiting_seconds' => (int) ($assignment->hire_waiting_time_seconds ?? 0),
        ];
        $payload['booking_number'] = $booking?->booking_number;
        $serviceType = $bookingItem?->serviceType;
        $payload['service_type_name'] = $serviceType?->name ?? $assignment->service_type;
        $payload['booking_party'] = $bookingParty;
        // Retain the legacy customer fields until all supported mobile releases
        // consume booking_party. They now follow the same traveler precedence.
        $payload['customer_name'] = $bookingParty['traveler_name'];
        $payload['customer_phone'] = $bookingParty['traveler_phone'];
        $payload['customer_email'] = $bookingParty['traveler_email'] ?? $customerUser?->email;
        $payload['pickup_location_label'] = $this->extractLocationLabel($bookingItem?->pickup_location);
        $payload['dropoff_location_label'] = $this->extractLocationLabel($bookingItem?->dropoff_location);
        $payload['pickup_location'] = $bookingItem?->pickup_location;
        $payload['dropoff_location'] = $bookingItem?->dropoff_location;
        $payload['pickup_latitude'] = $bookingItem?->pickup_latitude;
        $payload['pickup_longitude'] = $bookingItem?->pickup_longitude;
        $payload['dropoff_latitude'] = $bookingItem?->dropoff_latitude;
        $payload['dropoff_longitude'] = $bookingItem?->dropoff_longitude;
        $tourNotes = $this->tourDriverNotes($bookingItem);
        if ($tourNotes !== null) {
            $payload['notes'] = $tourNotes;
        }
        $itemMetadata = is_array($bookingItem?->metadata) ? $bookingItem->metadata : [];
        $isOpenPackage = ($itemMetadata['trip_mode'] ?? null) === 'open_package';
        $payload['trip_mode'] = $isOpenPackage ? 'open_package' : 'fixed_route';
        $payload['destination_known'] = !$isOpenPackage;
        $requiresDriver = ! \App\Models\Service\ServiceType::isSelfDriveType($serviceType?->type ?? 'with_driver');
        $payload['service'] = [
            'id' => $serviceType?->id,
            'code' => $serviceType?->code,
            'name' => $serviceType?->name ?? $assignment->service_type,
            'type' => $serviceType?->type ?? 'with_driver',
        ];
        $vehicle = $bookingItem?->vehicle;
        $payload['vehicle'] = $vehicle ? [
            'id' => $vehicle->id,
            'title' => $vehicle->title,
            'registration_no' => $vehicle->registration_no,
            'license_plate' => $vehicle->license_plate,
            'model_year' => $vehicle->model_year,
            'color' => $vehicle->color,
            'ac' => $vehicle->ac,
            'seats' => $vehicle->seats,
            'bags' => $vehicle->bags,
            'thumbnail' => $vehicle->thumbnail,
            'images' => $vehicle->actual_vehicle_images ?? [],
            'group' => $vehicle->group ? [
                'id' => $vehicle->group->id,
                'name' => $vehicle->group->name,
            ] : null,
        ] : null;
        $payload['execution_capabilities'] = [
            'requires_driver' => $requiresDriver,
            'route_mode' => $isOpenPackage ? 'open_package' : 'fixed_route',
            'requires_destination' => !$isOpenPackage,
            'supports_multiple_stops' => (bool) (
                $serviceType?->allow_multiple_pickup_locations
                || $serviceType?->allow_multiple_dropoff_locations
            ),
            'tracks_waiting' => $requiresDriver,
            'collects_payment' => (bool) $paymentDetails['payment_collection_required'],
            'shows_pricing' => $pricingVisible,
        ];
        $payload['driver_message'] = $isOpenPackage
            ? 'Open chauffeur package - destination decided during trip'
            : null;
        $payload['package'] = $this->mapPackageForMobile($itemMetadata, $bookingItem);
        $packageAllowance = $payload['package'] ?? [];
        $payload['booking_allowance'] = [
            'included_km_total' => $packageAllowance['included_km_total'] ?? $pricingMetrics['included_km'],
            'booked_days' => $packageAllowance['booked_days'] ?? $pricingMetrics['included_duration_days'],
            'booked_hours' => $packageAllowance['booked_hours'] ?? $pricingMetrics['included_duration_hours'],
            'booked_minutes' => $packageAllowance['booked_minutes'] ?? $pricingMetrics['included_duration_minutes'],
            'included_hours' => $packageAllowance['included_hours'] ?? $pricingMetrics['included_duration_hours'],
            'included_minutes' => $packageAllowance['included_minutes'] ?? $pricingMetrics['included_duration_minutes'],
        ];
        $stops = $this->tripTrackingService->ensureAssignmentStops($assignment);
        $payload['is_multi_stop'] = $stops->count() > 2;
        $payload['route_stops'] = $this->tripTrackingService->mapStopsForMobile($stops);
        $payload['allowed_actions'] = $this->tripTrackingService->getAssignmentAllowedActions($assignment, $stops);
        $payload['scheduled_from'] = $assignment->assigned_from?->toIso8601String();
        $payload['scheduled_to'] = $assignment->assigned_to?->toIso8601String();
        $payload['trip_completed_at'] = ($assignment->trip_completed_at ?? $assignment->actual_end)?->toIso8601String();

        return $payload;
    }

    public function mapAssignmentsForMobile(iterable $assignments): array
    {
        $models = new EloquentCollection(collect($assignments)->all());
        $models->loadMissing('stops');
        if ($models->isNotEmpty() && Schema::hasTable('driver_assignment_notifications')) {
            $notifications = DriverAssignmentNotification::query()
                ->where('driver_id', $models->first()->driver_id)
                ->whereIn('assignment_id', $models->modelKeys())
                ->get(['id', 'assignment_id', 'driver_id', 'acknowledged_at', 'acknowledgement_source'])
                ->keyBy('assignment_id');
            foreach ($models as $assignment) {
                $assignment->setRelation(
                    'mobileDriverNotification',
                    $notifications->get($assignment->id),
                );
            }
        }

        return $models->map(fn (DriverAssignment $assignment) =>
            $this->buildAssignmentPayload($assignment)
        )->all();
    }

    public function getEarningsSummary(Driver $driver): array
    {
        $today = Carbon::today();
        $weekStart = $today->copy()->startOfWeek();
        $weekEnd = $today->copy()->endOfWeek();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();

        $todayAssignments = $this->completedAssignmentsInRange($driver, $today, $today->copy()->endOfDay());
        $weekAssignments = $this->completedAssignmentsInRange($driver, $weekStart, $weekEnd);
        $monthAssignments = $this->completedAssignmentsInRange($driver, $monthStart, $monthEnd);

        return [
            'today' => [
                'date' => $today->toDateString(),
                'total' => $this->sumAssignmentEarnings($todayAssignments),
                'trip_count' => $todayAssignments->count(),
            ],
            'this_week' => [
                'from' => $weekStart->toDateString(),
                'to' => $weekEnd->toDateString(),
                'total' => $this->sumAssignmentEarnings($weekAssignments),
                'trip_count' => $weekAssignments->count(),
            ],
            'this_month' => [
                'from' => $monthStart->toDateString(),
                'to' => $monthEnd->toDateString(),
                'total' => $this->sumAssignmentEarnings($monthAssignments),
                'trip_count' => $monthAssignments->count(),
            ],
            'currency' => $driver->currency ?? 'LKR',
        ];
    }

    public function getDailyEarnings(Driver $driver, string $date): array
    {
        $targetDate = Carbon::parse($date);
        $assignments = $this->completedAssignmentsInRange($driver, $targetDate->copy()->startOfDay(), $targetDate->copy()->endOfDay());

        return [
            'date' => $targetDate->toDateString(),
            'total' => $this->sumAssignmentEarnings($assignments),
            'trip_count' => $assignments->count(),
            'items' => $this->mapAssignmentsForMobile($assignments),
        ];
    }

    public function getRangeEarnings(Driver $driver, string $from, string $to): array
    {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to)->endOfDay();
        $assignments = $this->completedAssignmentsInRange($driver, $fromDate, $toDate);

        return [
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'total' => $this->sumAssignmentEarnings($assignments),
            'trip_count' => $assignments->count(),
            'items' => $this->mapAssignmentsForMobile($assignments),
        ];
    }

    private function completedAssignmentsInRange(Driver $driver, Carbon $from, Carbon $to): Collection
    {
        return $this->baseAssignmentQuery($driver)
            ->where('trip_phase', TripPhase::COMPLETED)
            ->whereBetween('trip_completed_at', [$from, $to])
            ->orderByDesc('trip_completed_at')
            ->get();
    }

    private function sumAssignmentEarnings(Collection $assignments): float
    {
        return round($assignments->sum(function ($assignment) {
            return app(BookingPaymentPolicy::class)->driverCanViewPricing($assignment->booking)
                ? $this->resolveFareAmount($assignment)
                : 0;
        }), 2);
    }

    private function resolveCustomerName(DriverAssignment $assignment): ?string
    {
        if (!empty($assignment->customer_name)) {
            return $assignment->customer_name;
        }

        $customerUser = $assignment->booking?->customer?->user;
        if (!$customerUser) {
            return null;
        }

        $name = trim(($customerUser->first_name ?? '') . ' ' . ($customerUser->last_name ?? ''));
        return $name !== '' ? $name : null;
    }

    private function resolveBookingParty(DriverAssignment $assignment): array
    {
        $booking = $assignment->booking;
        $customerUser = $booking?->customer?->user;
        $employeeUser = $booking?->employeeUser;
        $workflowData = is_array($booking?->workflow_data) ? $booking->workflow_data : [];
        $corporateContact = is_array($workflowData['corporate_contact'] ?? null)
            ? $workflowData['corporate_contact']
            : [];
        $isCorporate = (bool) ($booking?->is_corporate_booking || $booking?->corporate_account_id);

        $employeeName = $employeeUser
            ? trim(($employeeUser->first_name ?? '') . ' ' . ($employeeUser->last_name ?? ''))
            : '';
        $generalName = trim((string) ($corporateContact['name'] ?? ''));
        $legacyName = $this->resolveCustomerName($assignment);

        $travelerType = 'customer';
        $travelerName = $legacyName;
        $travelerPhone = $customerUser?->phone;
        $travelerEmail = $customerUser?->email;

        if ($isCorporate && $employeeUser) {
            $travelerType = 'employee';
            $travelerName = $employeeName !== '' ? $employeeName : $legacyName;
            $travelerPhone = $employeeUser->phone ?: $customerUser?->phone;
            $travelerEmail = $employeeUser->email ?: $customerUser?->email;
        } elseif ($isCorporate && !empty($corporateContact)) {
            $travelerType = 'general_contact';
            $travelerName = $generalName !== '' ? $generalName : $legacyName;
            $travelerPhone = $corporateContact['phone'] ?? $customerUser?->phone;
            $travelerEmail = $corporateContact['email'] ?? $customerUser?->email;
        }

        return [
            'type' => $isCorporate ? 'corporate' : 'individual',
            'account_name' => $isCorporate ? $booking?->corporateAccount?->name : null,
            'traveler_type' => $travelerType,
            'traveler_name' => $travelerName,
            'traveler_phone' => $travelerPhone,
            'traveler_email' => $travelerEmail,
        ];
    }

    private function resolvePaymentType(DriverAssignment $assignment): string
    {
        return $this->resolvePaymentDetails($assignment)['payment_type'];
    }

    private function resolvePaymentDetails(DriverAssignment $assignment): array
    {
        $booking = $assignment->booking;
        $method = strtolower((string) ($booking?->payment_collection_method ?? $booking?->payment_method ?? $booking?->payment_type ?? ''));
        $status = strtolower((string) ($booking?->payment_collection_status ?? $booking?->payment_status ?? 'pending'));

        if (in_array($method, ['monthly_invoice', 'corporate', 'credit', 'company_billing'], true) || str_contains($method, 'corp')) {
            return [
                'payment_type' => 'corporate',
                'payment_collection_method' => 'monthly_invoice',
                'payment_collection_status' => $status ?: 'billable',
                'payment_collection_required' => false,
                'payment_instruction' => 'Corporate billing - do not collect cash',
            ];
        }

        if (in_array($method, ['account_credit', 'customer_credit', 'invoice', 'complimentary', 'waived'], true)) {
            return [
                'payment_type' => $method === 'account_credit' ? 'customer_credit' : $method,
                'payment_collection_method' => $method,
                'payment_collection_status' => $status,
                'payment_collection_required' => false,
                'payment_instruction' => in_array($method, ['complimentary', 'waived'], true)
                    ? 'No payment collection required'
                    : 'Account billing - do not collect cash',
            ];
        }

        if (in_array($method, ['online', 'webxpay', 'credit_card', 'debit_card', 'card', 'bank_transfer', 'cheque', 'stripe', 'paypal', 'other'], true)) {
            $paid = in_array($status, ['online_paid', 'paid', 'success'], true) || $booking?->payment_status === 'paid';
            return [
                'payment_type' => in_array($method, ['card', 'bank_transfer', 'cheque'], true) ? $method : 'online',
                'payment_collection_method' => $method ?: 'online',
                'payment_collection_status' => $status ?: 'pending',
                'payment_collection_required' => false,
                'payment_instruction' => $paid ? 'Payment settled' : 'Payment handled by office - do not collect cash',
            ];
        }

        $cashMethod = in_array($method, ['cash_to_driver', 'cash', 'driver_cash', 'pay_to_driver'], true)
            ? 'cash_to_driver'
            : $method;

        $collectionRequired = app(BookingPaymentPolicy::class)->requiresDriverCollection($booking);

        return [
            'payment_type' => 'cash',
            'payment_collection_method' => $cashMethod ?: 'cash_to_driver',
            'payment_collection_status' => $status ?: 'pending',
            'payment_collection_required' => $collectionRequired,
            'payment_instruction' => !$collectionRequired
                ? 'Payment already settled - do not collect cash'
                : (in_array($method, ['advance_then_balance', 'deposit_then_balance'], true)
                    ? 'Collect only the outstanding balance from the customer'
                    : 'Collect payment from customer'),
        ];
    }

    private function resolveFareAmount(DriverAssignment $assignment): float
    {
        $bookingItem = $assignment->bookingItem;
        if ($bookingItem) {
            $itemTotal = (float) ($bookingItem->total_price ?? 0);
            $addonsTotal = 0.0;

            if (is_array($bookingItem->addons)) {
                foreach ($bookingItem->addons as $addon) {
                    $addonsTotal += (float) ($addon['total_price'] ?? 0);
                }
            }

            $computed = $itemTotal + $addonsTotal;
            if ($computed > 0) {
                return round($computed, 2);
            }
        }

        $booking = $assignment->booking;
        $fallback = (float) ($booking?->total_actual ?? $booking?->total_estimated ?? 0);
        return round($fallback, 2);
    }

    private function buildPricingMetrics($bookingItem, ?DriverAssignment $assignment = null): array
    {
        $pricingBreakdown = is_array($bookingItem?->pricing_breakdown) ? $bookingItem->pricing_breakdown : [];
        $metadata = is_array($bookingItem?->metadata) ? $bookingItem->metadata : [];
        $distanceDetails = $metadata['distance_details']
            ?? $pricingBreakdown['distance_details']
            ?? $pricingBreakdown['base_pricing']['distance_details']
            ?? null;
        $distanceDetails = is_array($distanceDetails) ? $distanceDetails : [];
        $kmCalculations = $pricingBreakdown['km_calculations']
            ?? $pricingBreakdown['base_pricing']['km_calculations']
            ?? ($distanceDetails['km_calculations'] ?? null);
        $kmCalculations = is_array($kmCalculations) ? $kmCalculations : [];
        $summary = is_array($pricingBreakdown['summary'] ?? null) ? $pricingBreakdown['summary'] : [];
        $basePricing = is_array($pricingBreakdown['base_pricing'] ?? null) ? $pricingBreakdown['base_pricing'] : [];
        $finalPricing = is_array($pricingBreakdown['final_pricing'] ?? null)
            ? $pricingBreakdown['final_pricing']
            : [];
        $finalAuditInputs = is_array($finalPricing['audit']['inputs'] ?? null)
            ? $finalPricing['audit']['inputs']
            : [];
        $finalDistanceDetails = is_array($finalPricing['distance_details'] ?? null)
            ? $finalPricing['distance_details']
            : [];
        $finalKmCalculations = is_array($finalPricing['km_calculations'] ?? null)
            ? $finalPricing['km_calculations']
            : [];
        $variables = $finalPricing['calculation_metadata']['resolved_variables']
            ?? $pricingBreakdown['calculation_metadata']['resolved_variables']
            ?? $basePricing['calculation_metadata']['resolved_variables']
            ?? $pricingBreakdown['calculation_metadata']['variables_used']
            ?? $basePricing['calculation_metadata']['variables_used']
            ?? [];
        $variables = is_array($variables) ? $variables : [];

        $hireKm = $this->firstNumeric([
            $finalAuditInputs['distance_km'] ?? null,
            $finalDistanceDetails['journey_distance'] ?? null,
            $finalDistanceDetails['actual_journey_distance'] ?? null,
            $finalKmCalculations['journey_distance'] ?? null,
            $assignment?->total_distance_km,
            $distanceDetails['journey_distance'] ?? null,
            $distanceDetails['actual_journey_distance'] ?? null,
            $kmCalculations['journey_distance'] ?? null,
            $kmCalculations['actual_journey_distance'] ?? null,
            $pricingBreakdown['total_journey_distance_km'] ?? null,
            $metadata['total_journey_distance_km'] ?? null,
        ]);

        $waitingSeconds = $assignment?->total_waiting_time_seconds;
        $waitingHours = $this->firstNumeric([
            isset($finalAuditInputs['waiting_minutes'])
            ? ((float) $finalAuditInputs['waiting_minutes'] / 60)
            : null,
            $variables['waiting_hours'] ?? null,
            $pricingBreakdown['waiting_hours'] ?? null,
            $basePricing['waiting_hours'] ?? null,
            $waitingSeconds !== null ? ((int) $waitingSeconds / 3600) : null,
        ]);
        $waitingMinutes = $this->firstNumeric([
            $finalAuditInputs['waiting_minutes'] ?? null,
            $variables['waiting_minutes'] ?? null,
            $pricingBreakdown['waiting_minutes'] ?? null,
            $basePricing['waiting_minutes'] ?? null,
            $waitingSeconds !== null ? ((int) $waitingSeconds / 60) : null,
            $waitingHours !== null ? $waitingHours * 60 : null,
        ]);

        $waitingRate = $this->firstNumeric([
            $variables['waiting_charge_per_hour'] ?? null,
            $variables['waiting_rate_per_hour'] ?? null,
            $pricingBreakdown['waiting_charge_per_hour'] ?? null,
            $basePricing['waiting_charge_per_hour'] ?? null,
        ]);

        $waitingCharge = $this->firstNumeric([
            $pricingBreakdown['waiting_charge'] ?? null,
            $basePricing['waiting_charge'] ?? null,
            $waitingHours !== null && $waitingRate !== null ? $waitingHours * $waitingRate : null,
        ]);

        return [
            'currency' => $bookingItem?->currency,
            'base_amount' => $this->firstNumeric([
                $summary['base_total'] ?? null,
                $basePricing['base_amount'] ?? null,
                $basePricing['total_amount_without_customizations'] ?? null,
                $bookingItem?->unit_price,
            ]),
            'total_amount' => $this->firstNumeric([
                $finalPricing['audit']['final_base'] ?? null,
                $finalPricing['total_amount'] ?? null,
                $summary['grand_total'] ?? null,
                $summary['total'] ?? null,
                $basePricing['total_amount'] ?? null,
                $bookingItem?->total_price,
            ]),
            'duration_days' => isset($finalAuditInputs['duration_minutes'])
                ? (int) ceil((float) $finalAuditInputs['duration_minutes'] / 1440)
                : ($bookingItem?->duration_days !== null ? (int) $bookingItem->duration_days : null),
            'duration_hours' => isset($finalAuditInputs['duration_minutes'])
                ? round((float) $finalAuditInputs['duration_minutes'] / 60, 3)
                : ($bookingItem?->duration_hours !== null ? (int) $bookingItem->duration_hours : null),
            'duration_minutes' => $this->firstNumeric([
                $finalAuditInputs['duration_minutes'] ?? null,
                $assignment?->trip_started_at && $assignment?->trip_completed_at
                ? $assignment->trip_started_at->diffInSeconds($assignment->trip_completed_at) / 60
                : null,
                $bookingItem?->duration_minutes,
                $bookingItem?->duration_hours !== null ? (int) $bookingItem->duration_hours * 60 : null,
            ]),
            'journey_duration_seconds' => $this->firstNumeric([
                isset($finalAuditInputs['duration_minutes'])
                ? ((float) $finalAuditInputs['duration_minutes'] * 60)
                : null,
                $assignment?->trip_started_at && $assignment?->trip_completed_at
                ? $assignment->trip_started_at->diffInSeconds($assignment->trip_completed_at)
                : null,
                $metadata['journey_duration_seconds'] ?? null,
                $distanceDetails['journey_duration_seconds'] ?? null,
                $distanceDetails['duration_seconds'] ?? null,
            ]),
            'included_duration_days' => $bookingItem?->duration_days !== null ? (int) $bookingItem->duration_days : null,
            'included_duration_hours' => $bookingItem?->duration_hours !== null ? (int) $bookingItem->duration_hours : null,
            'included_duration_minutes' => $bookingItem?->duration_minutes !== null
                ? (int) $bookingItem->duration_minutes
                : ($bookingItem?->duration_hours !== null ? (int) $bookingItem->duration_hours * 60 : null),
            'hire_km' => $hireKm,
            'included_km' => $this->firstNumeric([
                $finalDistanceDetails['allowed_km'] ?? null,
                $finalKmCalculations['allowed_km'] ?? null,
                $distanceDetails['allowed_km'] ?? null,
                $kmCalculations['allowed_km'] ?? null,
                $distanceDetails['included_km'] ?? null,
            ]),
            'extra_km' => $this->firstNumeric([
                $finalDistanceDetails['extra_km'] ?? null,
                $finalKmCalculations['extra_km'] ?? null,
                $distanceDetails['extra_km'] ?? null,
                $kmCalculations['extra_km'] ?? null,
            ]),
            'waiting_hours' => $waitingHours,
            'waiting_minutes' => $waitingMinutes,
            'pickup_waiting_minutes' => $this->firstNumeric([
                $finalAuditInputs['pickup_waiting_minutes'] ?? null,
                $assignment?->pickup_waiting_time_seconds !== null ? (int) $assignment->pickup_waiting_time_seconds / 60 : null,
            ]),
            'hire_waiting_minutes' => $this->firstNumeric([
                $finalAuditInputs['hire_waiting_minutes'] ?? null,
                $assignment?->hire_waiting_time_seconds !== null ? (int) $assignment->hire_waiting_time_seconds / 60 : null,
            ]),
            'total_waiting_minutes' => $this->firstNumeric([
                $finalAuditInputs['total_waiting_minutes'] ?? null,
                $waitingMinutes,
            ]),
            'waiting_rate_per_hour' => $waitingRate,
            'waiting_charge' => $waitingCharge,
            'pricing_breakdown' => $pricingBreakdown,
            'distance_details' => $distanceDetails ?: null,
        ];
    }

    /**
     * Allowlist only execution-relevant usage metrics. Internal pricing graphs,
     * contractual route legs, rates, margins, and formula inputs stay server-side.
     */
    private function driverPricingMetrics(array $metrics): array
    {
        return collect($metrics)->only([
            'currency',
            'duration_days',
            'duration_hours',
            'duration_minutes',
            'included_duration_days',
            'included_duration_hours',
            'included_duration_minutes',
            'journey_duration_seconds',
            'hire_km',
            'included_km',
            'extra_km',
            'waiting_hours',
            'waiting_minutes',
            'pickup_waiting_minutes',
            'hire_waiting_minutes',
            'total_waiting_minutes',
            'waiting_charge',
        ])->all();
    }

    private function firstNumeric(array $values): ?float
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '' && is_numeric($value)) {
                return round((float) $value, 3);
            }
        }

        return null;
    }

    private function mapPackageForMobile(array $metadata, $bookingItem = null): ?array
    {
        $packageId = $metadata['service_package_id'] ?? $metadata['package_id'] ?? null;
        $meterPackage = is_array($metadata['taxi_meter_package'] ?? null)
            ? $metadata['taxi_meter_package']
            : null;
        if (!$packageId && !$meterPackage) {
            return null;
        }

        if ($meterPackage) {
            $includedKm = (float) ($meterPackage['included_km'] ?? 0);
            $includedHours = (float) ($meterPackage['included_hours'] ?? 0);
            return [
                'id' => null,
                'name' => match ($meterPackage['package_kind'] ?? null) {
                    'distance' => 'Kilometer Package',
                    'hourly' => 'Hourly Package',
                    'combined' => 'Hours + Kilometers',
                    default => 'Open Meter',
                },
                'code' => 'taxi_meter_' . ($meterPackage['package_kind'] ?? 'open_meter'),
                'description' => null,
                'included_km_per_day' => null,
                'included_km_per_package' => $includedKm > 0 ? $includedKm : null,
                'included_km_total' => $includedKm > 0 ? $includedKm : null,
                'included_hours' => $includedHours,
                'included_minutes' => (int) round($includedHours * 60),
                'rate_type' => 'meter',
                'charges_extra_hours' => (float) ($meterPackage['extra_per_hour'] ?? 0) > 0,
                'charges_extra_km' => (float) ($meterPackage['extra_per_km'] ?? 0) > 0,
                'fixed_price' => (float) ($meterPackage['fixed_price'] ?? 0),
                'extra_per_km' => (float) ($meterPackage['extra_per_km'] ?? 0),
                'extra_per_hour' => (float) ($meterPackage['extra_per_hour'] ?? 0),
                'meter_package_kind' => $meterPackage['package_kind'] ?? 'open_meter',
                'currency' => $bookingItem?->currency,
                'snapshot' => true,
            ];
        }

        $snapshot = is_array($metadata['package_info'] ?? null) ? $metadata['package_info'] : null;
        if ($snapshot && (string) ($snapshot['id'] ?? '') === (string) $packageId) {
            $package = [
                'id' => $packageId,
                'name' => $snapshot['name'] ?? null,
                'code' => $snapshot['code'] ?? null,
                'description' => $snapshot['description'] ?? null,
                'included_km_per_day' => $snapshot['max_km_per_day'] ?? null,
                'included_km_per_package' => $snapshot['max_km_per_package'] ?? null,
                'included_hours' => $snapshot['default_duration_hours'] ?? 0,
                'included_minutes' => ((int) ($snapshot['default_duration_hours'] ?? 0) * 60)
                    + (int) ($snapshot['default_duration_minutes'] ?? 0),
                'rate_type' => $snapshot['rate_type'] ?? null,
                'snapshot' => true,
            ];
            $package['charges_extra_hours'] = (bool) ($snapshot['charges_extra_hours'] ?? false);
            $package['charges_extra_km'] = (bool) ($snapshot['charges_extra_km'] ?? false);
        } else {
            $package = \App\Models\Service\ServicePackage::find($packageId);
            if (!$package) {
                return ['id' => $packageId];
            }

            $package = [
                'id' => $package->id,
                'name' => $package->name,
                'code' => $package->code,
                'description' => $package->description,
                'included_km_per_day' => $package->max_km_per_day !== null ? (float) $package->max_km_per_day : null,
                'included_km_per_package' => $package->max_km_per_package !== null ? (float) $package->max_km_per_package : null,
                'included_hours' => $package->default_duration_hours,
                'included_minutes' => ((int) $package->default_duration_hours * 60)
                    + (int) $package->default_duration_minutes,
                'charges_extra_hours' => (bool) $package->charges_extra_hours,
                'charges_extra_km' => (bool) $package->charges_extra_km,
                'rate_type' => $package->rate_type,
                'snapshot' => false,
            ];
        }

        $days = (int) ($bookingItem?->duration_days ?? 0) > 0 ? (int) $bookingItem->duration_days : null;
        $bookedMinutes = (int) ($bookingItem?->duration_minutes ?? 0) > 0
            ? (int) $bookingItem->duration_minutes
            : ((int) ($bookingItem?->duration_hours ?? 0) > 0
                ? (int) $bookingItem->duration_hours * 60
                : null);
        $pricing = is_array($bookingItem?->pricing_breakdown) ? $bookingItem->pricing_breakdown : [];
        $distance = $metadata['distance_details']
            ?? data_get($pricing, 'distance_details')
            ?? data_get($pricing, 'base_pricing.distance_details')
            ?? [];
        $totalKm = $this->firstNumeric([
            $package['included_km_per_package'] ?? null,
            is_array($distance) ? ($distance['allowed_total_km'] ?? null) : null,
            is_array($distance) ? ($distance['allowed_km'] ?? null) : null,
            isset($package['included_km_per_day'], $days) ? $package['included_km_per_day'] * $days : null,
        ]);

        $package['included_km_total'] = $totalKm;
        $package['booked_days'] = $days;
        $package['booked_hours'] = $bookedMinutes !== null ? intdiv($bookedMinutes, 60) : null;
        $package['booked_minutes'] = $bookedMinutes;

        return $package;
    }

    private function extractLocationLabel(mixed $location): ?string
    {
        if (is_array($location)) {
            return $location['address']
                ?? $location['display_name']
                ?? $location['name']
                ?? null;
        }

        if (!is_string($location) || trim($location) === '') {
            return null;
        }

        $decoded = json_decode($location, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded['address']
                ?? $decoded['display_name']
                ?? $decoded['name']
                ?? $location;
        }

        return $location;
    }

    private function tourDriverNotes(?BookingItem $bookingItem): ?string
    {
        $metadata = is_array($bookingItem?->metadata) ? $bookingItem->metadata : [];
        $days = $metadata['tour_days_snapshot'] ?? null;
        if (empty($metadata['tour_itinerary_id']) || !is_array($days) || $days === []) {
            return null;
        }

        $lines = ['TOUR ROUTE — follow the saved day-by-day order.'];
        foreach ($days as $day) {
            if (!is_array($day)) {
                continue;
            }

            $date = trim((string) ($day['service_date'] ?? ''));
            $startTime = trim((string) ($day['start_time'] ?? ''));
            $timezone = trim((string) ($day['timezone'] ?? ''));
            $lines[] = 'Day ' . (int) ($day['day_number'] ?? 0)
                . ($date !== '' ? ' (' . $date . ')' : '')
                . ($timezone !== '' ? ' ' . $timezone : '')
                . ($startTime !== '' ? ' — start ' . $startTime : '') . ':';
            $start = $this->extractLocationLabel($day['start_location'] ?? null);
            if ($start) {
                $startName = trim((string) data_get($day, 'start_location.name', ''));
                $lines[] = 'Start: ' . ($startName !== '' && $startName !== $start ? $startName . ' — ' . $start : $start);
            }

            foreach (is_array($day['stops'] ?? null) ? $day['stops'] : [] as $stop) {
                if (!is_array($stop)) {
                    continue;
                }
                $kind = ($stop['kind'] ?? null) === 'activity' ? 'Activity visit' : 'Destination';
                $name = trim((string) ($stop['name'] ?? ''));
                $location = $this->extractLocationLabel($stop['location'] ?? null);
                $line = '- ' . $kind . ': ' . ($name !== '' ? $name : ($location ?? 'Tour stop'));
                if ($location && $location !== $name) {
                    $line .= ' — ' . $location;
                }
                if (!empty($stop['estimated_arrival'])) {
                    $line .= '; ETA ' . $stop['estimated_arrival'];
                }
                if (!empty($stop['arrival_time'])) {
                    $line .= '; fixed arrival ' . $stop['arrival_time'];
                }
                if (isset($stop['visit_duration_minutes'])) {
                    $line .= '; visit ' . (int) $stop['visit_duration_minutes'] . ' min';
                }
                if (!empty($stop['opens_at']) || !empty($stop['closes_at'])) {
                    $line .= '; hours ' . ($stop['opens_at'] ?? '?') . '–' . ($stop['closes_at'] ?? '?');
                }
                $lines[] = $line;
            }

            $end = $this->extractLocationLabel($day['end_location'] ?? null);
            if ($end) {
                $endName = trim((string) data_get($day, 'end_location.name', ''));
                $lines[] = 'End: ' . ($endName !== '' && $endName !== $end ? $endName . ' — ' . $end : $end);
            }
        }

        if ((int) ($metadata['tour_child_seat_count'] ?? 0) > 0) {
            $lines[] = 'Child seats requested: ' . (int) $metadata['tour_child_seat_count'] . ' (confirm availability).';
        }
        if (!empty($metadata['activity_entry_note'])) {
            $lines[] = (string) $metadata['activity_entry_note'];
        }

        return count($lines) > 1 ? implode("\n", $lines) : null;
    }
}
