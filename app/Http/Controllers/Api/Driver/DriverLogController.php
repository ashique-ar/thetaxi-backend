<?php
// app/Http/Controllers/Api/DriverLogController.php
namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\Driver\DriverLog;
use App\Http\Requests\Driver\DriverLog\CreateDriverLogRequest;
use App\Http\Requests\Driver\DriverLog\UpdateDriverLogRequest;
use App\Http\Resources\Driver\DriverLogResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class DriverLogController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:driver-logs.view')->only(['index', 'show', 'stats']);
        $this->middleware('permission:driver-logs.create')->only(['store']);
        $this->middleware('permission:driver-logs.edit')->only(['update', 'assign', 'submit', 'verify', 'bulkReview']);
        $this->middleware('permission:driver-logs.delete')->only(['destroy']);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = DriverLog::with(['driver', 'booking', 'createdBy']);

        if ($request->filled('driver_id')) {
            $q->where('driver_id', $request->driver_id);
        }

        if ($request->filled('booking_id')) {
            $q->where('booking_id', $request->booking_id);
        }

        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = '%' . mb_strtolower(trim((string) $request->search)) . '%';
            $q->where(function ($query) use ($search): void {
                $query->whereRaw('LOWER(CAST(log_code AS TEXT)) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(particulars) LIKE ?', [$search]);
            });
        }

        $q->orderByDesc('created_at');

        return DriverLogResource::collection($q->paginate($request->per_page ?? 15));
    }

    public function store(CreateDriverLogRequest $request): JsonResponse
    {
        $data = $this->normalizeLogPayload($request->validated());
        $data['status'] = 'draft';
        $data['created_user_id'] = $request->user()->id;
        $data['assigned_by'] = $request->user()->id;
        $data['assigned_at'] = now();
        $log = DriverLog::create($data);
        return response()->json([
            'status' => 'success',
            'message' => 'Driver log created',
            'data' => new DriverLogResource($log)
        ], 201);
    }

    public function show(DriverLog $driverLog): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => new DriverLogResource($driverLog)
        ]);
    }

    public function update(UpdateDriverLogRequest $request, DriverLog $driverLog): JsonResponse
    {
        abort_unless(in_array($driverLog->status, ['draft', 'rejected'], true), 409, 'Submitted or approved log sheets are locked.');
        $data = $this->normalizeLogPayload($request->validated(), $driverLog);
        $data['updated_user_id'] = $request->user()->id;
        $driverLog->update($data);
        return response()->json([
            'status' => 'success',
            'message' => 'Driver log updated',
            'data' => new DriverLogResource($driverLog)
        ]);
    }

    public function destroy(DriverLog $driverLog): JsonResponse
    {
        abort_unless(in_array($driverLog->status, ['draft', 'rejected'], true), 409, 'Submitted or approved log sheets are locked.');
        $driverLog->delete();
        return response()->json([
            'status' => 'success',
            'message' => 'Driver log deleted'
        ]);
    }

    public function assign(Request $request, DriverLog $driverLog): JsonResponse
    {
        abort_unless(in_array($driverLog->status, ['draft', 'rejected'], true), 409, 'Submitted or approved log sheets are locked.');
        $data = $request->validate([
            'driver_id' => 'required|exists:drivers,id',
        ]);

        $driverLog->update([
            'driver_id' => $data['driver_id'],
            'assigned_by' => $request->user()?->id,
            'assigned_at' => now(),
            'updated_user_id' => $request->user()?->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Driver assigned to log sheet',
            'data' => new DriverLogResource($driverLog->fresh(['driver', 'booking', 'createdBy'])),
        ]);
    }

    public function submit(Request $request, DriverLog $driverLog): JsonResponse
    {
        abort_unless(in_array($driverLog->status, ['draft', 'rejected'], true), 409, 'Only draft or rejected log sheets can be submitted.');
        $data = $request->validate([
            'correction_notes' => $driverLog->status === 'rejected'
                ? 'required|string|min:10|max:1000'
                : 'nullable|string|max:1000',
        ]);

        $driverLog->update([
            'status' => 'pending',
            'submitted_by' => $request->user()?->id,
            'submitted_at' => now(),
            'correction_notes' => $data['correction_notes'] ?? null,
            'revision_number' => $driverLog->revision_number + 1,
            'verified_by' => null,
            'verified_at' => null,
            'updated_user_id' => $request->user()?->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Log sheet submitted for review',
            'data' => new DriverLogResource($driverLog->fresh(['driver', 'booking', 'createdBy'])),
        ]);
    }

    public function verify(Request $request, DriverLog $driverLog): JsonResponse
    {
        $data = $request->validate([
            'status' => 'nullable|in:approved,rejected',
            'verification_status' => 'nullable|in:approved,rejected',
            'verification_notes' => 'nullable|string|max:1000',
        ]);

        $status = $data['status'] ?? $data['verification_status'] ?? 'approved';
        if ($status === 'rejected') {
            validator($data, [
                'verification_notes' => 'required|string|min:10|max:1000',
            ])->validate();
        }

        $driverLog = DB::transaction(function () use ($driverLog, $status, $data, $request): DriverLog {
            $lockedLog = DriverLog::query()->lockForUpdate()->findOrFail($driverLog->id);
            abort_unless($lockedLog->status === 'pending', 409, 'Only pending log sheets can be reviewed.');
            $lockedLog->update([
                'status' => $status,
                'verification_notes' => $data['verification_notes'] ?? null,
                'verified_by' => $request->user()?->id,
                'verified_at' => now(),
                'updated_user_id' => $request->user()?->id,
            ]);

            return $lockedLog;
        });

        return response()->json([
            'status' => 'success',
            'message' => $driverLog->status === 'approved' ? 'Log sheet verified' : 'Log sheet rejected',
            'data' => new DriverLogResource($driverLog->fresh(['driver', 'booking', 'createdBy'])),
        ]);
    }

    public function bulkReview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'log_sheet_ids' => 'required|array|min:1|max:100',
            'log_sheet_ids.*' => 'required|uuid|distinct|exists:driver_logs,id',
            'action' => 'required|in:approve,reject',
            'notes' => $request->input('action') === 'reject'
                ? 'required|string|min:10|max:1000'
                : 'nullable|string|max:1000',
        ]);

        $status = $data['action'] === 'approve' ? 'approved' : 'rejected';
        $reviewedIds = DB::transaction(function () use ($data, $status, $request): array {
            $logs = DriverLog::query()
                ->whereIn('id', $data['log_sheet_ids'])
                ->lockForUpdate()
                ->get();

            abort_unless($logs->count() === count($data['log_sheet_ids']), 409, 'One or more selected log sheets no longer exist.');
            abort_if(
                $logs->contains(fn (DriverLog $log): bool => $log->status !== 'pending'),
                409,
                'Only pending log sheets can be reviewed. Refresh the list and try again.'
            );

            $now = now();
            foreach ($logs as $log) {
                $log->update([
                    'status' => $status,
                    'verification_notes' => $data['notes'] ?? null,
                    'verified_by' => $request->user()?->id,
                    'verified_at' => $now,
                    'updated_user_id' => $request->user()?->id,
                ]);
            }

            return $logs->pluck('id')->all();
        });

        return response()->json([
            'status' => 'success',
            'message' => count($reviewedIds) . ' log sheet(s) ' . ($status === 'approved' ? 'approved' : 'rejected'),
            'data' => DriverLogResource::collection(
                DriverLog::with(['driver', 'booking', 'createdBy'])->whereIn('id', $reviewedIds)->get()
            )->resolve($request),
        ]);
    }

    public function stats(): JsonResponse
    {
        $driverPerformance = DriverLog::query()
            ->join('drivers', 'drivers.id', '=', 'driver_logs.driver_id')
            ->join('users', 'users.id', '=', 'drivers.user_id')
            ->where('driver_logs.status', 'approved')
            ->selectRaw('drivers.id as driver_id, users.first_name, users.last_name')
            ->selectRaw('COUNT(driver_logs.id) as completed_trips, COALESCE(SUM(driver_logs.total_km), 0) as total_km')
            ->groupBy('drivers.id', 'users.first_name', 'users.last_name')
            ->orderByDesc('completed_trips')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'name' => trim((string) $row->first_name . ' ' . (string) $row->last_name),
                'completedTrips' => (int) $row->completed_trips,
                'totalKm' => (float) $row->total_km,
            ]);

        $vehicleActivity = [];
        $durationCount = 0;
        $durationTotalHours = 0.0;
        DriverLog::query()
            ->with(['booking.bookingItems.vehicle.group'])
            ->where('status', 'approved')
            ->chunkById(200, function ($logs) use (&$vehicleActivity, &$durationCount, &$durationTotalHours): void {
                foreach ($logs as $log) {
                    $hours = $this->getLogDurationHours($log->start_time, $log->end_time);
                    if ($hours !== null) {
                        $durationCount++;
                        $durationTotalHours += $hours;
                    }
                    $vehicles = $log->booking?->bookingItems
                        ?->map(fn ($item) => $item->vehicle)
                        ->filter()
                        ->unique('id')
                        ->values() ?? collect();
                    if ($vehicles->isEmpty()) continue;

                    foreach ($vehicles as $vehicle) {
                        $id = (string) $vehicle->id;
                        $vehicleActivity[$id] ??= [
                            'registrationNumber' => $vehicle->license_plate ?: $vehicle->registration_no ?: $vehicle->title,
                            'model' => $vehicle->group?->name ?: $vehicle->title ?: 'Vehicle',
                            'trips' => 0,
                            'totalHours' => 0,
                        ];
                        $vehicleActivity[$id]['trips']++;
                        if ($hours !== null) $vehicleActivity[$id]['totalHours'] += $hours;
                    }
                }
            });
        $vehicleActivity = collect($vehicleActivity)
            ->sortByDesc('totalHours')
            ->take(5)
            ->values()
            ->map(fn ($item) => array_merge($item, ['totalHours' => round($item['totalHours'], 1)]));
        $statusCounts = DriverLog::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
        $monthlyTrends = [];
        $trendStart = now()->startOfMonth()->subMonths(5);
        DriverLog::query()
            ->where('log_date', '>=', $trendStart->toDateString())
            ->select(['id', 'log_date', 'total_km'])
            ->chunkById(500, function ($logs) use (&$monthlyTrends): void {
                foreach ($logs as $log) {
                    if (!$log->log_date) continue;
                    $month = $log->log_date->format('Y-m');
                    $monthlyTrends[$month] ??= ['month' => $month, 'sheets' => 0, 'kilometers' => 0];
                    $monthlyTrends[$month]['sheets']++;
                    $monthlyTrends[$month]['kilometers'] += (float) ($log->total_km ?? 0);
                }
            });
        for ($offset = 5; $offset >= 0; $offset--) {
            $month = now()->startOfMonth()->subMonths($offset)->format('Y-m');
            $monthlyTrends[$month] ??= ['month' => $month, 'sheets' => 0, 'kilometers' => 0];
        }
        ksort($monthlyTrends);
        $monthlyTrends = array_values($monthlyTrends);

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_sheets' => DriverLog::count(),
                'approved_sheets' => DriverLog::where('status', 'approved')->count(),
                'pending_review' => DriverLog::where('status', 'pending')->count(),
                'approved_today' => DriverLog::where('status', 'approved')
                    ->whereDate('updated_at', now()->toDateString())
                    ->count(),
                'total_allowances_paid' => (float) DB::table('driver_hire_settlements')
                    ->where('status', 'paid')
                    ->sum('approved_batta_amount'),
                'total_kilometers' => (float) DriverLog::sum('total_km'),
                'average_km_per_trip' => round((float) DriverLog::whereNotNull('total_km')->avg('total_km'), 2),
                'average_hours_per_trip' => $durationCount > 0 ? round($durationTotalHours / $durationCount, 2) : 0,
                'top_drivers' => $driverPerformance,
                'vehicle_activity' => $vehicleActivity,
                'status_counts' => $statusCounts,
                'monthly_trends' => $monthlyTrends,
            ],
        ]);
    }

    private function getLogDurationHours(?string $startTime, ?string $endTime): ?float
    {
        if (!$startTime || !$endTime) return null;
        try {
            $start = \Carbon\Carbon::parse($startTime);
            $end = \Carbon\Carbon::parse($endTime);
            if ($end->lessThan($start)) $end->addDay();
            $minutes = $start->diffInMinutes($end);
            return $minutes > 0 && $minutes <= 1440 ? $minutes / 60 : null;
        } catch (\Throwable) {
        return null;
        }
    }

    private function normalizeLogPayload(array $data, ?DriverLog $existing = null): array
    {
        $startKm = $data['start_km'] ?? $existing?->start_km;
        $endKm = $data['end_km'] ?? $existing?->end_km;

        if (!array_key_exists('total_km', $data) && $startKm !== null && $endKm !== null) {
            $data['total_km'] = max((int) $endKm - (int) $startKm, 0);
        }

        $data['entry_source'] = $data['entry_source'] ?? $existing?->entry_source ?? 'paper_entry';

        return $data;
    }
}
