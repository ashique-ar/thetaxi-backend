<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\Driver\Driver;
use App\Models\Driver\DriverTimeOff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DriverTimeOffController extends Controller
{
    public function index(Driver $driver): JsonResponse
    {
        $items = DriverTimeOff::query()->where('driver_id', $driver->id)
            ->orderBy('starts_at')->get();
        return response()->json(['status' => 'success', 'data' => $items]);
    }

    public function store(Request $request, Driver $driver): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $overlap = DriverTimeOff::query()
            ->where('driver_id', $driver->id)
            ->where('status', 'approved')
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at'])
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_at' => 'This period overlaps approved time off already recorded for the driver.',
            ]);
        }

        $item = DriverTimeOff::create($data + [
            'driver_id' => $driver->id,
            'status' => 'approved',
            'created_user_id' => $request->user()?->id,
        ]);
        return response()->json(['status' => 'success', 'data' => $item], 201);
    }

    public function destroy(Driver $driver, DriverTimeOff $driverTimeOff): JsonResponse
    {
        abort_unless((string) $driverTimeOff->driver_id === (string) $driver->id, 404);
        $driverTimeOff->delete();
        return response()->json(['status' => 'success']);
    }
}
