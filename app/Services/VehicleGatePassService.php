<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Vehicle\Vehicle;
use App\Models\Vehicle\VehicleGatePass;
use App\Models\Vehicle\VehicleGatePassEvent;
use App\Models\Booking\BookingItem;
use App\Models\Booking\BookingDispatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

class VehicleGatePassService
{
    public function createForBookingDispatch(BookingDispatch $dispatch, string $actorId): ?VehicleGatePass
    {
        if (!self::enabled('feature_gate_pass_enabled')) return null;

        $dispatch->loadMissing(['booking.customer', 'bookingItem', 'driver.user']);
        $booking = $dispatch->booking;
        $item = $dispatch->bookingItem;
        if (!$item && $booking) {
            $item = BookingItem::query()->where('booking_id', $booking->id)
                ->where('vehicle_id', $dispatch->vehicle_id)->first();
        }
        if (!$booking || !$item) {
            throw ValidationException::withMessages(['gate_pass' => 'Assign this vehicle to a booking trip before dispatching it.']);
        }

        $existing = VehicleGatePass::query()->where('vehicle_id', $dispatch->vehicle_id)
            ->where('booking_id', $booking->id)
            ->whereIn('status', VehicleGatePass::ACTIVE_STATUSES)
            ->where(function ($query) use ($item): void {
                $query->whereNull('booking_item_id')->orWhere('booking_item_id', $item->id);
            })->latest()->first();
        if ($existing) {
            if ($existing->status === 'exception_review') {
                throw ValidationException::withMessages(['gate_pass' => 'Resolve the open gate pass exception before dispatching this trip.']);
            }
            return $existing;
        }

        $now = now();
        $departure = $this->scheduledAt($item->from_date ?: $booking->from_date, $item->from_time ?: $booking->from_time, $now);
        if ($departure->lt($now)) $departure = $now->copy();
        $expectedReturn = $this->scheduledAt($item->to_date ?: $booking->to_date, $item->to_time ?: $booking->to_time, $departure->copy()->addDay());
        if ($expectedReturn->lte($departure)) $expectedReturn = $departure->copy()->addHour();

        $driver = $dispatch->driver;
        $driverName = trim((string) ($driver?->name ?: trim(($driver?->user?->first_name ?? '') . ' ' . ($driver?->user?->last_name ?? ''))));
        $driverName = $driverName ?: (string) ($booking->customer_name ?: 'Assigned driver');
        $dropoff = $item->dropoff_landmark ?: data_get($item->dropoff_location, 'name')
            ?: $booking->dropoff_landmark ?: data_get($booking->dropoff_location, 'name');
        if (!is_string($dropoff) || trim($dropoff) === '') $dropoff = 'Booking ' . ($booking->booking_number ?: $booking->id);
        $purpose = $item->notes ?: $booking->trip_notes ?: 'Vehicle dispatch for booking ' . ($booking->booking_number ?: $booking->id);

        return $this->create([
            'vehicle_id' => (string) $dispatch->vehicle_id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => (string) $item->id,
            'reason_type' => 'booking',
            'destination' => $dropoff,
            'purpose' => $purpose,
            'driver_name' => $driverName,
            'driver_contact' => $driver?->phone ?: $driver?->user?->phone ?: $booking->customer_phone,
            'expected_departure_at' => $departure,
            'expected_return_at' => $expectedReturn,
        ], $actorId);
    }

    private function scheduledAt(mixed $date, mixed $time, Carbon $fallback): Carbon
    {
        if (!$date) return $fallback->copy();
        try {
            return Carbon::parse(trim((string) $date . ' ' . (string) ($time ?: '00:00:00')));
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }

    public function create(array $data, string $actorId): VehicleGatePass
    {
        return DB::transaction(function () use ($data, $actorId): VehicleGatePass {
            Vehicle::query()->lockForUpdate()->findOrFail($data['vehicle_id']);
            if (!empty($data['booking_item_id'])) {
                $bookingItem = BookingItem::query()->findOrFail($data['booking_item_id']);
                if (empty($data['booking_id']) || (string) $bookingItem->booking_id !== (string) $data['booking_id'] || (string) $bookingItem->vehicle_id !== (string) $data['vehicle_id']) {
                    throw ValidationException::withMessages(['booking_item_id' => 'The selected booking item must belong to the booking and be assigned to this vehicle.']);
                }
            } elseif (!empty($data['booking_id'])) {
                $matches = BookingItem::query()->where('booking_id', $data['booking_id'])->where('vehicle_id', $data['vehicle_id'])->exists();
                if (!$matches) {
                    throw ValidationException::withMessages(['booking_id' => 'The selected booking must include this vehicle.']);
                }
            }
            if (VehicleGatePass::query()->where('vehicle_id', $data['vehicle_id'])->whereIn('status', VehicleGatePass::ACTIVE_STATUSES)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['vehicle_id' => 'This vehicle already has an open gate pass.']);
            }
            $approved = ! $this->enabled('gate_pass_approval_required', true);
            $pass = VehicleGatePass::query()->create($data + [
                'pass_number' => 'GP-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
                'requester_id' => $actorId,
                'status' => $approved ? 'approved' : 'pending_approval',
            ]);
            $this->event($pass, $actorId, 'requested', null, $pass->status);
            if ($approved) {
                $this->event($pass, $actorId, 'approval_not_required', 'pending_approval', 'approved');
            }
            return $pass->load(['vehicle', 'events']);
        });
    }

    public function transition(VehicleGatePass $pass, string $action, array $data, string $actorId): VehicleGatePass
    {
        return DB::transaction(function () use ($pass, $action, $data, $actorId): VehicleGatePass {
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($pass->vehicle_id);
            $pass = VehicleGatePass::query()->lockForUpdate()->findOrFail($pass->id);
            $from = $pass->status;
            $fields = [];
            if ($action === 'approve' || $action === 'reject') {
                $this->requireStatus($pass, 'pending_approval');
                if ((string) $pass->requester_id === $actorId) {
                    throw ValidationException::withMessages(['pass' => 'The requester cannot approve their own gate pass.']);
                }
                $fields = ['approver_id' => $actorId, 'decision_note' => $data['note'] ?? null, 'status' => $action === 'approve' ? 'approved' : 'rejected'];
            } elseif ($action === 'depart') {
                $this->requireStatus($pass, 'approved');
                if (trim((string) data_get($data, 'condition.notes', '')) === '') {
                    throw ValidationException::withMessages(['condition' => 'Record the vehicle condition before release.']);
                }
                if ($this->enabled('gate_pass_odometer_required', false) && ! isset($data['odometer'])) {
                    throw ValidationException::withMessages(['odometer' => 'An exit odometer reading is required.']);
                }
                $odometer = $data['odometer'] ?? null;
                if ($odometer !== null && $odometer < (int) ($vehicle->current_mileage ?? 0)) {
                    throw ValidationException::withMessages(['odometer' => 'The exit odometer cannot be lower than the vehicle mileage.']);
                }
                $fields = ['exit_officer_id' => $actorId, 'actual_departure_at' => now(), 'odometer_out' => $odometer, 'exit_condition' => $data['condition'] ?? null, 'status' => 'departed'];
            } elseif ($action === 'return') {
                $this->requireStatus($pass, 'departed');
                if ($this->enabled('gate_pass_odometer_required', false) && ! isset($data['odometer'])) {
                    throw ValidationException::withMessages(['odometer' => 'A return odometer reading is required.']);
                }
                if (isset($data['odometer']) && $pass->odometer_out !== null && $data['odometer'] < $pass->odometer_out) {
                    throw ValidationException::withMessages(['odometer' => 'The return odometer cannot be lower than the exit reading.']);
                }
                $hasException = (bool) ($data['has_exception'] ?? false);
                $fields = ['return_officer_id' => $actorId, 'actual_return_at' => now(), 'odometer_in' => $data['odometer'] ?? null, 'return_condition' => $data['condition'] ?? null, 'exception_note' => $hasException ? $data['note'] : null, 'status' => $hasException ? 'exception_review' : 'returned'];
                if (! $hasException && $this->enabled('gate_pass_return_inspection_required', true) && trim((string) data_get($data, 'condition.notes', '')) === '') {
                    throw ValidationException::withMessages(['condition' => 'Record the return condition before closing this gate pass.']);
                }
            } elseif ($action === 'exception') {
                if (!in_array($pass->status, ['approved', 'departed'], true)) {
                    throw ValidationException::withMessages(['status' => 'Only approved or departed passes can be held for an exception.']);
                }
                $fields = ['exception_note' => $data['note'], 'status' => 'exception_review'];
            } elseif ($action === 'resolve') {
                $this->requireStatus($pass, 'exception_review');
                $fields = ['resolver_id' => $actorId, 'resolution_note' => $data['note'], 'status' => 'resolved'];
            } elseif ($action === 'cancel') {
                if (! in_array($pass->status, ['pending_approval', 'approved'], true) || (string) $pass->requester_id !== $actorId) {
                    throw ValidationException::withMessages(['pass' => 'Only the requester may cancel a pass before departure.']);
                }
                $fields = ['status' => 'cancelled', 'decision_note' => $data['note'] ?? 'Cancelled by requester.'];
            }

            if ($fields === []) {
                throw ValidationException::withMessages(['action' => 'Unsupported gate pass action.']);
            }
            $pass->fill($fields)->save();
            if (isset($data['odometer'])) {
                $vehicle->current_mileage = max((int) ($vehicle->current_mileage ?? 0), (int) $data['odometer']);
                $vehicle->save();
            }
            $eventDetails = array_intersect_key($data, array_flip(['note', 'odometer', 'condition', 'has_exception']));
            $this->event($pass, $actorId, $action, $from, $pass->status, $eventDetails);
            return $pass->fresh(['vehicle', 'events']);
        });
    }

    public static function enabled(string $key, bool $default = false): bool
    {
        $value = BusinessSetting::getSetting($key);
        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function requireStatus(VehicleGatePass $pass, string $status): void
    {
        if ($pass->status !== $status) {
            throw ValidationException::withMessages(['status' => "This action requires a {$status} gate pass."]);
        }
    }

    private function event(VehicleGatePass $pass, string $actor, string $type, ?string $from, ?string $to, array $details = []): void
    {
        VehicleGatePassEvent::query()->create(['gate_pass_id' => $pass->id, 'actor_id' => $actor, 'event_type' => $type, 'from_status' => $from, 'to_status' => $to, 'details' => $details]);
    }
}
