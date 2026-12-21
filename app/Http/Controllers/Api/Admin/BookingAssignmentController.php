<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Driver\Driver;
use App\Models\Vehicle\Vehicle;
use App\Models\DriverAssignment;
use App\Models\Vehicle\VehicleAssignment;
use App\Models\Booking\BookingItem;
use App\Models\Service\ServiceVehicleClassSetting;
use App\Enums\TripPhase;
use App\Services\AssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingAssignmentController extends Controller
{
    protected AssignmentService $assignmentService;

    public function __construct(
        AssignmentService $assignmentService
    ) {
        $this->assignmentService = $assignmentService;

        $this->middleware('permission:vehicles.view|vehicles.edit')->only(['getVehicleDefaultDriver']);
        $this->middleware('permission:vehicles.edit')->only(['updateVehicleDefaultDriver']);
        $this->middleware('permission:drivers.view|drivers.edit')->only(['getDriverDefaultVehicle']);
        $this->middleware('permission:drivers.edit')->only(['updateDriverDefaultVehicle']);
        $this->middleware('permission:drivers.view')->only(['driversWithStatus']);
        $this->middleware('permission:bookings.create')->only(['createBookingAssignment']);
    }

    // ---------------------------------------------------------------
    // 7.1 — Default Driver-Vehicle Management
    // ---------------------------------------------------------------

    /**
     * Get the default driver for a vehicle.
     *
     * GET /api/vehicles/{vehicle}/default-driver
     */
    public function getVehicleDefaultDriver(Vehicle $vehicle): JsonResponse
    {
        $vehicle->load('defaultDriver.user');

        return response()->json([
            'status' => 'success',
            'data' => [
                'vehicle_id' => $vehicle->id,
                'default_driver_id' => $vehicle->default_driver_id,
                'default_driver' => $vehicle->defaultDriver ? [
                    'id' => $vehicle->defaultDriver->id,
                    'name' => $vehicle->defaultDriver->user
                        ? trim($vehicle->defaultDriver->user->first_name . ' ' . $vehicle->defaultDriver->user->last_name)
                        : null,
                    'code' => $vehicle->defaultDriver->code,
                    'license_no' => $vehicle->defaultDriver->license_no,
                ] : null,
            ],
        ]);
    }

    /**
     * Update the default driver for a vehicle.
     *
     * PUT /api/vehicles/{vehicle}/default-driver
     */
    public function updateVehicleDefaultDriver(Request $request, Vehicle $vehicle): JsonResponse
    {
        $request->validate([
            'default_driver_id' => 'nullable|uuid|exists:drivers,id',
        ]);

        $vehicle->update([
            'default_driver_id' => $request->default_driver_id,
            'updated_user_id' => $request->user()->id,
        ]);

        $vehicle->load('defaultDriver.user');

        return response()->json([
            'status' => 'success',
            'message' => 'Default driver updated',
            'data' => [
                'vehicle_id' => $vehicle->id,
                'default_driver_id' => $vehicle->default_driver_id,
                'default_driver' => $vehicle->defaultDriver ? [
                    'id' => $vehicle->defaultDriver->id,
                    'name' => $vehicle->defaultDriver->user
                        ? trim($vehicle->defaultDriver->user->first_name . ' ' . $vehicle->defaultDriver->user->last_name)
                        : null,
                ] : null,
            ],
        ]);
    }

    /**
     * Get the default vehicle for a driver.
     *
     * GET /api/drivers/{driver}/default-vehicle
     */
    public function getDriverDefaultVehicle(Driver $driver): JsonResponse
    {
        $driver->load('defaultVehicle');

        return response()->json([
            'status' => 'success',
            'data' => [
                'driver_id' => $driver->id,
                'default_vehicle_id' => $driver->default_vehicle_id,
                'default_vehicle' => $driver->defaultVehicle ? [
                    'id' => $driver->defaultVehicle->id,
                    'title' => $driver->defaultVehicle->title,
                    'license_plate' => $driver->defaultVehicle->license_plate,
                    'registration_no' => $driver->defaultVehicle->registration_no,
                ] : null,
            ],
        ]);
    }

    /**
     * Update the default vehicle for a driver.
     *
     * PUT /api/drivers/{driver}/default-vehicle
     */
    public function updateDriverDefaultVehicle(Request $request, Driver $driver): JsonResponse
    {
        $request->validate([
            'default_vehicle_id' => 'nullable|uuid|exists:vehicles,id',
        ]);

        $driver->update([
            'default_vehicle_id' => $request->default_vehicle_id,
            'updated_user_id' => $request->user()->id,
        ]);

        $driver->load('defaultVehicle');

        return response()->json([
            'status' => 'success',
            'message' => 'Default vehicle updated',
            'data' => [
                'driver_id' => $driver->id,
                'default_vehicle_id' => $driver->default_vehicle_id,
                'default_vehicle' => $driver->defaultVehicle ? [
                    'id' => $driver->defaultVehicle->id,
                    'title' => $driver->defaultVehicle->title,
                    'license_plate' => $driver->defaultVehicle->license_plate,
                ] : null,
            ],
        ]);
    }

    // ---------------------------------------------------------------
    // 7.2 — Drivers with Status
    // ---------------------------------------------------------------

    /**
     * Get all drivers with computed Driver_Status (online, offline, on_hire).
     *
     * GET /api/drivers/with-status
     *
     * Includes default_vehicle_id in each driver response.
     */
    public function driversWithStatus(Request $request): JsonResponse
    {
        $query = Driver::query()
            ->select(['id', 'user_id', 'code', 'license_no', 'is_online', 'last_active_at', 'default_vehicle_id'])
            ->with([
                'user:id,first_name,last_name',
                'defaultVehicle:id,title,license_plate',
            ]);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLikeInsensitive('code', $search)
                  ->orWhereHas('user', function ($uq) use ($search) {
                      $uq->whereLikeInsensitive('first_name', $search)
                          ->orWhereLikeInsensitive('last_name', $search);
                  });
            });
        }

        $drivers = $query->get();

        // Batch-load in-progress assignment IDs for on_hire detection
        $onHireDriverIds = DriverAssignment::query()
            ->whereIn('driver_id', $drivers->modelKeys())
            ->whereIn('trip_phase', [
                TripPhase::ACCEPTED,
                TripPhase::PICKUP_ARRIVED,
                TripPhase::IN_PROGRESS,
            ])
            ->whereIn('status', ['active', 'confirmed'])
            ->distinct()
            ->pluck('driver_id')
            ->mapWithKeys(static fn ($driverId) => [(string) $driverId => true]);

        $data = $drivers->map(function (Driver $driver) use ($onHireDriverIds) {
            $isOnline = (bool) $driver->is_online;
            $isOnHire = $onHireDriverIds->has((string) $driver->id);

            if ($isOnHire) {
                $status = 'on_hire';
            } elseif ($isOnline) {
                $status = 'online';
            } else {
                $status = 'offline';
            }

            return [
                'id' => $driver->id,
                'name' => $driver->user
                    ? trim($driver->user->first_name . ' ' . $driver->user->last_name)
                    : ($driver->code ?? 'Unknown'),
                'code' => $driver->code,
                'license_no' => $driver->license_no,
                'driver_status' => $status,
                'is_online' => $isOnline,
                'last_active_at' => $driver->last_active_at?->toIso8601String(),
                'default_vehicle_id' => $driver->default_vehicle_id,
                'default_vehicle' => $driver->defaultVehicle ? [
                    'id' => $driver->defaultVehicle->id,
                    'title' => $driver->defaultVehicle->title,
                    'license_plate' => $driver->defaultVehicle->license_plate,
                ] : null,
            ];
        });

        // Group counts
        $grouped = $data->groupBy('driver_status');

        return response()->json([
            'status' => 'success',
            'data' => $data->values(),
            'meta' => [
                'total' => $data->count(),
                'online' => $grouped->get('online', collect())->count(),
                'offline' => $grouped->get('offline', collect())->count(),
                'on_hire' => $grouped->get('on_hire', collect())->count(),
            ],
        ]);
    }

    // ---------------------------------------------------------------
    // 7.3 — Booking Assignment Creation
    // ---------------------------------------------------------------

    /**
     * Create or update Vehicle_Assignment and/or Driver_Assignment for a booking item.
     *
     * POST /api/booking-items/{bookingItem}/assign
     *
     * Driver mobile notification is intentionally not sent here; dispatch sends it.
     */
    public function createBookingAssignment(Request $request, BookingItem $bookingItem): JsonResponse
    {
        $bookingItem->loadMissing('serviceType');
        $request->validate([
            'vehicle_id' => 'nullable|uuid|exists:vehicles,id',
            'driver_id' => 'nullable|uuid|exists:drivers,id',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        if (!$request->vehicle_id && !$request->driver_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'At least one of vehicle_id or driver_id is required',
            ], 422);
        }

        if ($request->driver_id && \App\Models\Service\ServiceType::isSelfDriveType($bookingItem->serviceType?->type)) {
            return response()->json([
                'status' => 'error',
                'message' => 'A driver cannot be assigned to a self-drive service.',
            ], 422);
        }

        try {
            return DB::transaction(function () use ($request, $bookingItem) {
                $bookingItem = BookingItem::query()->with('serviceType')->whereKey($bookingItem->id)->lockForUpdate()->firstOrFail();
                $booking = $bookingItem->booking;
                $results = [];

                // --- Vehicle Assignment ---
                if ($request->vehicle_id) {
                    $vehicle = Vehicle::query()->with('group')->whereKey($request->vehicle_id)->lockForUpdate()->firstOrFail();
                    if ($bookingItem->pricing_basis === 'vehicle_class') {
                        $purchasedSetting = ServiceVehicleClassSetting::query()
                            ->where('service_type_id', $bookingItem->service_type_id)
                            ->where('vehicle_class_id', $bookingItem->vehicle_class_id)
                            ->where('is_active', true)
                            ->first();
                        $actualClassId = $vehicle->group?->class_id ?? $vehicle->class_id;
                        $actualSetting = $actualClassId ? ServiceVehicleClassSetting::query()
                            ->where('service_type_id', $bookingItem->service_type_id)
                            ->where('vehicle_class_id', $actualClassId)
                            ->where('is_active', true)
                            ->first() : null;
                        $partySize = (int) ($booking->passenger_count ?? 0);
                        $luggageCount = (int) ($booking->luggage_count ?? 0);
                        $groupCapacity = $vehicle->group?->passengers_count;
                        $groupLuggageCapacity = $vehicle->group?->hand_luggages;
                        if (! $vehicle->vehicle_group_id || ! $purchasedSetting || ! $actualSetting || ! $purchasedSetting->allowsOperationalClass((string) $actualClassId)
                            || $partySize > $actualSetting->max_passengers || $luggageCount > $actualSetting->max_luggage
                            || ($groupCapacity !== null && $partySize > $groupCapacity)
                            || ($groupLuggageCapacity !== null && $luggageCount > $groupLuggageCapacity)) {
                            throw ValidationException::withMessages(['vehicle_id' => 'This vehicle does not match the purchased class or an allowed, suitable substitute.']);
                        }
                    }
                    $existingVA = VehicleAssignment::where('booking_id', $booking->id)
                        ->where('booking_item_id', $bookingItem->id)
                        ->where('vehicle_id', $request->vehicle_id)
                        ->whereIn('status', ['active', 'pending_approval'])
                        ->first();

                    if (!$existingVA) {
                        $va = $this->assignmentService->createVehicleAssignment([
                            'vehicle_id' => $request->vehicle_id,
                            'booking_id' => $booking->id,
                            'booking_item_id' => $bookingItem->id,
                            'customer_name' => $booking->customer->name ?? 'Unknown',
                            'service_type' => $bookingItem->serviceType?->name ?? $booking->service_type ?? null,
                            'assigned_from' => $bookingItem->from_date ?? $booking->from_date,
                            'assigned_to' => $bookingItem->to_date ?? $booking->to_date,
                            'assignment_type' => 'primary',
                            'status' => 'active',
                            'requires_approval' => false,
                        ]);
                        $results['vehicle_assignment'] = $va;
                    } else {
                        $results['vehicle_assignment'] = $existingVA;
                    }

                    // Update booking item vehicle reference
                    $bookingItem->update([
                        'vehicle_id' => $request->vehicle_id,
                        ...($bookingItem->pricing_basis === 'vehicle_class' ? ['vehicle_group_id' => $vehicle->vehicle_group_id] : []),
                    ]);
                }

                // --- Driver Assignment ---
                if ($request->driver_id) {
                    $existingDA = DriverAssignment::where('booking_id', $booking->id)
                        ->where('booking_item_id', $bookingItem->id)
                        ->where('driver_id', $request->driver_id)
                        ->whereIn('status', ['active', 'pending_approval'])
                        ->first();

                    if (!$existingDA) {
                        $da = $this->assignmentService->createDriverAssignment([
                            'driver_id' => $request->driver_id,
                            'booking_id' => $booking->id,
                            'booking_item_id' => $bookingItem->id,
                            'customer_name' => $booking->customer->name ?? 'Unknown',
                            'service_type' => $bookingItem->serviceType?->name ?? $booking->service_type ?? null,
                            'assigned_from' => $bookingItem->from_date ?? $booking->from_date,
                            'assigned_to' => $bookingItem->to_date ?? $booking->to_date,
                            'assignment_type' => 'primary',
                            'status' => 'active',
                            'requires_approval' => false,
                        ]);

                        $results['driver_assignment'] = $da;
                    } else {
                        $results['driver_assignment'] = $existingDA;
                    }

                    // Update booking item driver reference
                    $bookingItem->update(['driver_id' => $request->driver_id]);
                }

                return response()->json([
                    'status' => 'success',
                    'message' => collect($results)->contains(fn ($assignment) => (bool) $assignment->requires_approval)
                        ? 'Assignment saved for manager review because a schedule conflict was found.'
                        : 'Assignment created successfully',
                    'data' => $results,
                ], 201);
            });
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'The selected assignment is not valid for this booking item.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Failed to create booking assignment', [
                'booking_item_id' => $bookingItem->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create assignment',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
