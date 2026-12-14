<?php
// app/Http/Controllers/Api/DriverController.php
namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\Driver\Driver;
use App\Models\Driver\DriverDevice;
use App\Jobs\SendCustomDriverPushNotificationJob;
use App\Models\Driver\DriverLog;
use App\Models\Driver\DriverMobileDiagnosticReport;
use App\Models\Driver\DriverTrackingIncident;
use App\Models\Driver\RoutePoint;
use App\Models\Driver\DriverSession;
use App\Http\Requests\Driver\Driver\CreateDriverRequest;
use App\Http\Requests\Driver\Driver\UpdateDriverRequest;
use App\Http\Resources\Driver\DriverResource;
use App\Http\Resources\Driver\DriverSessionResource;
use App\Http\Resources\Driver\RoutePointResource;
use App\Models\DriverAssignment;
use App\Models\BusinessSetting;
use App\Models\User;
use App\Services\Driver\NotificationTriggerService;
use App\Services\WebsiteSettingsService;
use App\Services\UserContextService;
use App\Services\PaymentMethodSyncService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Support\SriLankanNic;

class DriverController extends Controller
{
    private $contextService;
    private NotificationTriggerService $notificationService;
    private WebsiteSettingsService $websiteSettingsService;

    public function __construct(
        UserContextService $contextService,
        NotificationTriggerService $notificationService,
        WebsiteSettingsService $websiteSettingsService
    )
    {
        $this->contextService = $contextService;
        $this->notificationService = $notificationService;
        $this->websiteSettingsService = $websiteSettingsService;
        $this->middleware('permission:drivers.view')->only(['index', 'show', 'status', 'activity', 'sessions', 'sessionRoute', 'movementMap', 'locations', 'analytics', 'devices']);
        $this->middleware('permission:drivers.create')->only(['store']);
        $this->middleware('permission:drivers.edit')->only(['update', 'updateStatus', 'deactivateDevice', 'testNotification', 'sendCustomNotification', 'sendBulkCustomNotifications']);
        $this->middleware('permission:drivers.delete')->only(['destroy']);
        $this->middleware('permission:drivers.delete')->only(['removeDevice']);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = $this->driverListQuery($request)
            ->with([
                'user',
                'licenseType',
                'paymentMethod',
                'defaultVehicle',
                'profilePhotoDocument',
                'devices' => fn ($query) => $query->withInactive()->select([
                    'id', 'driver_id', 'device_uuid', 'device_name', 'device_model', 'device_manufacturer',
                    'platform', 'os_version', 'app_version', 'app_build', 'push_token', 'push_provider',
                    'is_active', 'last_active_at', 'registered_at', 'locale', 'timezone', 'created_at', 'updated_at',
                ]),
                'realtimeStatusAssignments' => fn ($query) => $this->currentAssignmentForResource($query),
            ])
            ->withCount(['assignments as total_trips' => function ($query) {
                $query->where('trip_phase', 'completed');
            }]);
        return DriverResource::collection($q->paginate($request->integer('per_page', 25)));
    }

    public function vehicleLookup(): JsonResponse
    {
        $drivers = Driver::query()->with('user:id,first_name,last_name')->orderBy('code')->get(['id', 'user_id', 'code']);
        return response()->json(['status' => 'success', 'data' => $drivers->map(fn ($driver) => [
            'id' => $driver->id,
            'code' => $driver->code,
            'user' => [
                'first_name' => $driver->user?->first_name,
                'last_name' => $driver->user?->last_name,
            ],
        ])]);
    }

    private function currentAssignmentForResource($query)
    {
        return $query
            ->select(['id', 'driver_id', 'booking_id'])
            ->with('booking:id,booking_number')
            ->whereIn('trip_phase', ['active', 'confirmed', 'accepted', 'pickup_arrived', 'in_progress'])
            ->where('status', '!=', 'cancelled')
            ->whereHas('booking', fn ($bookingQuery) => $bookingQuery
                ->whereNotIn('status', ['completed', 'cancelled', 'inquiry_cancelled']))
            ->latest('assigned_from')
            ->limit(1);
    }

    public function listSummary(Request $request): JsonResponse
    {
        $appEnabled = $this->websiteSettingsService->isDriverMobileAppEnabled();
        $query = $this->driverListQuery($request);
        $soon = now()->addDays(30)->toDateString();
        $summary = $query->selectRaw(
            'COUNT(*) as total,
            SUM(CASE WHEN availability_status = ? OR (availability_status IS NULL AND is_online = ?) THEN 1 ELSE 0 END) as available,
            SUM(CASE WHEN is_online = ? THEN 1 ELSE 0 END) as online,
            SUM(CASE WHEN EXISTS (SELECT 1 FROM users WHERE users.id = drivers.user_id AND users.is_active = ? AND users.deleted_at IS NULL) THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN license_no IS NULL OR license_expiry IS NULL OR DATE(license_expiry) <= ? THEN 1 ELSE 0 END) as license_attention',
            ['available', true, true, true, $soon]
        )->first();

        return response()->json(['status' => 'success', 'data' => [
            'total' => (int) $summary->total,
            'available' => $appEnabled ? (int) $summary->available : 0,
            'online' => $appEnabled ? (int) $summary->online : 0,
            'active' => (int) $summary->active,
            'license_attention' => (int) $summary->license_attention,
        ]]);
    }

    private function driverListQuery(Request $request)
    {
        $q = Driver::withInactive()->with(['addresses.country', 'addresses.state']);
        if ($request->filled('search')) {
            $search = trim((string) $request->get('search'));
            $q->where(function ($query) use ($search) {
                $query->whereLikeInsensitive('code', $search)
                    ->orWhereLikeInsensitive('nic', $search)
                    ->orWhereLikeInsensitive('license_no', $search)
                    ->orWhereLikeInsensitive('license_type', $search)
                    ->orWhereHas('addresses', fn ($addresses) => $addresses->whereLikeInsensitive('address', $search)->orWhereLikeInsensitive('label', $search))
                    ->orWhereHas('addresses', fn ($addresses) => $addresses->whereLikeInsensitive('city', $search)->orWhereLikeInsensitive('postal_code', $search))
                    ->orWhereLikeInsensitive('remarks', $search)
                    ->orWhereLikeInsensitive('blood_group', $search)
                    ->orWhereLikeInsensitive('medical_conditions', $search)
                    ->orWhereLikeInsensitive('emergency_contact_name', $search)
                    ->orWhereLikeInsensitive('emergency_contact_phone', $search)
                    ->orWhereLikeInsensitive('availability_status', $search)
                    ->orWhereLikeInsensitive('current_latitude', $search)
                    ->orWhereLikeInsensitive('current_longitude', $search)
                    ->orWhereHas('devices', function ($deviceQuery) use ($search) {
                        $deviceQuery->withInactive()->where(function ($query) use ($search) {
                            $query->whereLikeInsensitive('device_name', $search)
                            ->orWhereLikeInsensitive('device_model', $search)
                            ->orWhereLikeInsensitive('device_manufacturer', $search)
                            ->orWhereLikeInsensitive('platform', $search)
                            ->orWhereLikeInsensitive('os_version', $search)
                            ->orWhereLikeInsensitive('app_version', $search)
                            ->orWhereLikeInsensitive('app_build', $search);
                        });
                    })
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->whereLikeInsensitive('first_name', $search)
                            ->orWhereLikeInsensitive('last_name', $search)
                            ->orWhereLikeInsensitive('email', $search)
                            ->orWhereLikeInsensitive('phone', $search);
                    })
                    ->orWhereHas('licenseType', function ($licenseTypeQuery) use ($search) {
                        $licenseTypeQuery->whereLikeInsensitive('name', $search)
                            ->orWhereLikeInsensitive('description', $search);
                    })
                    ->orWhereHas('defaultVehicle', function ($vehicleQuery) use ($search) {
                        $vehicleQuery->whereLikeInsensitive('title', $search)
                            ->orWhereLikeInsensitive('license_plate', $search)
                            ->orWhereLikeInsensitive('registration_no', $search);
                    });
            });
        }
        if ($request->filled('availability_status') || $request->filled('status')) {
            $q->where('availability_status', $request->get('availability_status', $request->get('status')));
        }
        if ($request->filled('online')) $q->where('is_online', filter_var($request->online, FILTER_VALIDATE_BOOLEAN));
        if ($request->filled('active')) $q->whereHas('user', fn ($user) => $user->where('is_active', filter_var($request->active, FILTER_VALIDATE_BOOLEAN)));
        if ($request->filled('license_status')) {
            match ($request->license_status) {
                'missing' => $q->where(fn ($x) => $x->whereNull('license_no')->orWhereNull('license_expiry')),
                'expired' => $q->whereNotNull('license_expiry')->whereDate('license_expiry', '<', now()->toDateString()),
                'expiring' => $q->whereDate('license_expiry', '>=', now()->toDateString())->whereDate('license_expiry', '<=', now()->addDays(30)->toDateString()),
                'valid' => $q->whereDate('license_expiry', '>', now()->addDays(30)->toDateString()),
                default => null,
            };
        }
        if ($request->filled('license_type')) $q->where('license_type', $request->license_type);
        if ($request->filled('city')) $q->whereHas('addresses', fn ($addresses) => $addresses->whereLikeInsensitive('city', trim($request->city)));
        if ($request->filled('hire_date_from')) $q->whereDate('hire_date', '>=', $request->hire_date_from);
        if ($request->filled('hire_date_to')) $q->whereDate('hire_date', '<=', $request->hire_date_to);
        if ($request->filled('has_device')) {
            filter_var($request->has_device, FILTER_VALIDATE_BOOLEAN)
                ? $q->whereHas('devices', fn ($deviceQuery) => $deviceQuery->withInactive())
                : $q->whereDoesntHave('devices', fn ($deviceQuery) => $deviceQuery->withInactive());
        }
        if ($request->filled('device_active')) $q->whereHas('devices', fn ($device) => $device->withInactive()->where('is_active', filter_var($request->device_active, FILTER_VALIDATE_BOOLEAN)));
        if ($request->filled('device_platform')) $q->whereHas('devices', fn ($device) => $device->withInactive()->where('platform', $request->device_platform));
        if ($request->filled('app_version')) $q->whereHas('devices', fn ($device) => $device->withInactive()->whereLikeInsensitive('app_version', trim($request->app_version)));
        if ($request->input('app_version_status') === 'outdated') {
            $latestVersion = trim((string) $this->websiteSettingsService->get('driver_mobile_latest_version', ''));
            $outdatedVersions = DriverDevice::query()
                ->where('is_active', true)
                ->whereNotNull('app_version')
                ->distinct()
                ->pluck('app_version')
                ->filter(fn ($version) => $latestVersion !== ''
                    && version_compare(ltrim(trim((string) $version), 'vV'), ltrim($latestVersion, 'vV'), '<'))
                ->all();

            $q->whereHas('activeDevices', fn ($device) => $device->whereIn('app_version', $outdatedVersions));
        }
        if ($request->filled('device_model')) $q->whereHas('devices', fn ($device) => $device->whereLikeInsensitive('device_model', trim($request->device_model)));
        if ($request->filled('push_enabled')) {
            filter_var($request->push_enabled, FILTER_VALIDATE_BOOLEAN)
                ? $q->whereHas('devices', fn ($device) => $device->whereNotNull('push_token')->where('push_token', '!=', ''))
                : $q->whereDoesntHave('devices', fn ($device) => $device->whereNotNull('push_token')->where('push_token', '!=', ''));
        }
        return $q;
    }

    public function store(CreateDriverRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data = $this->normalizeDriverPayload($data);
        $addresses = $data['addresses'] ?? null;
        if ($addresses === null && ! empty($data['address'])) $addresses = [['type' => 'other', 'address' => $data['address'], 'city' => $data['city'] ?? null, 'state_id' => $data['state_id'] ?? null, 'country_id' => $data['country_id'] ?? null, 'postal_code' => $data['postal_code'] ?? null, 'is_default' => true]];
        unset($data['addresses']);
        unset($data['address'], $data['city'], $data['state_id'], $data['country_id'], $data['postal_code']);

        try {
            $existingUser = !empty($data['user_id'])
                ? User::findOrFail($data['user_id'])
                : (!empty($data['email']) ? User::whereRaw('LOWER(email) = ?', [strtolower(trim($data['email']))])->first() : null);

            if ($existingUser) {
                $existingContext = \App\Models\UserContext::where('user_id', $existingUser->id)
                    ->where('context_type', 'driver')
                    ->where('is_active', true)
                    ->first();

                $existingDriver = $existingContext
                    ? Driver::withTrashed()->find($existingContext->context_id)
                    : null;

                if ($existingDriver && !$existingDriver->trashed()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'This user is already registered as a driver.',
                        'errors' => [
                            'email' => ['This email is already registered as a driver.']
                        ]
                    ], 422);
                }

                $contextData = [
                    'code' => $data['code'] ?? null,
                    'nic' => $data['nic'] ?? null,
                    'license_no' => $data['license_no'] ?? null,
                    'license_type' => $data['license_type'] ?? null,
                    'license_expiry' => $data['license_expiry'] ?? null,
                    'license_issued_at' => $data['license_issued_at'] ?? null,
                    'license_reminder_days' => $data['license_reminder_days'] ?? 30,
                    'dob' => $data['dob'] ?? null,
                    'default_vehicle_id' => $data['default_vehicle_id'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                    'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                    'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                    'blood_group' => $data['blood_group'] ?? null,
                    'medical_conditions' => $data['medical_conditions'] ?? null,
                    'hire_date' => $data['hire_date'] ?? null,
                    'termination_date' => $data['termination_date'] ?? null,
                    'availability_status' => $data['availability_status'] ?? null,
                    'is_active' => $data['is_active'] ?? true,
                ];

                if ($existingDriver?->trashed()) {
                    $existingDriver->restore();
                    $existingDriver->update($contextData);
                    if ($addresses !== null) app(\App\Services\AddressSyncService::class)->sync($existingDriver, $addresses);
                    if (array_key_exists('payment_method', $data)) {
                        app(PaymentMethodSyncService::class)->syncOne(
                            $existingDriver,
                            $data['payment_method'],
                            request()->user()->id
                        );
                    }
                    $existingDriver->load(['user', 'licenseType', 'paymentMethod', 'addresses']);

                    return response()->json([
                        'status' => 'success',
                        'message' => 'Driver profile restored successfully',
                        'data' => ['driver' => new DriverResource($existingDriver)]
                    ], 201);
                }

                if ($existingContext) {
                    $existingContext->update(['is_active' => false]);
                }

                $context = $this->contextService->switchContext($existingUser, 'driver', $contextData);
                $driver = Driver::find($context->getAttribute('context_id'));
                if ($driver && $addresses !== null) app(\App\Services\AddressSyncService::class)->sync($driver, $addresses);
                if ($driver && array_key_exists('payment_method', $data)) {
                    app(PaymentMethodSyncService::class)->syncOne($driver, $data['payment_method'], request()->user()->id);
                }
                $driver?->load(['user', 'licenseType', 'paymentMethod', 'profilePhotoDocument', 'addresses']);

                return response()->json([
                    'status' => 'success',
                    'message' => 'Driver context created for existing user',
                    'data' => ['driver' => new DriverResource($driver)]
                ], 201);

            } else {
                $user = User::create([
                    'first_name' => $data['first_name'] ?? null,
                    'last_name' => $data['last_name'] ?? null,
                    'email' => $data['email'] ?? null,
                    'password' => bcrypt($data['password'] ?? Str::random(12)),
                    'phone' => $data['phone'] ?? null,
                    'email_verified_at' => !empty($data['email']) ? now() : null,
                    'is_active' => true,
                ]);

                $contextData = [
                    'code' => $data['code'] ?? null,
                    'nic' => $data['nic'] ?? null,
                    'license_no' => $data['license_no'] ?? null,
                    'license_type' => $data['license_type'] ?? null,
                    'license_expiry' => $data['license_expiry'] ?? null,
                    'license_issued_at' => $data['license_issued_at'] ?? null,
                    'license_reminder_days' => $data['license_reminder_days'] ?? 30,
                    'dob' => $data['dob'] ?? null,
                    'default_vehicle_id' => $data['default_vehicle_id'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                    'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                    'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                    'blood_group' => $data['blood_group'] ?? null,
                    'medical_conditions' => $data['medical_conditions'] ?? null,
                    'hire_date' => $data['hire_date'] ?? null,
                    'termination_date' => $data['termination_date'] ?? null,
                    'availability_status' => $data['availability_status'] ?? null,
                    'is_active' => $data['is_active'] ?? true,
                ];

                $context = $this->contextService->switchContext($user, 'driver', $contextData);
                $driver = Driver::find($context->getAttribute('context_id'));
                if ($driver && $addresses !== null) app(\App\Services\AddressSyncService::class)->sync($driver, $addresses);
                if ($driver && array_key_exists('payment_method', $data)) {
                    app(PaymentMethodSyncService::class)->syncOne($driver, $data['payment_method'], request()->user()->id);
                }
                $driver?->load(['user', 'licenseType', 'paymentMethod', 'addresses']);

                return response()->json([
                    'status' => 'success',
                    'message' => 'Driver created successfully',
                    'data' => ['driver' => new DriverResource($driver)]
                ], 201);
            }

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create driver',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Driver $driver): JsonResponse
    {
        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            $driver->setAttribute('current_latitude', null);
            $driver->setAttribute('current_longitude', null);
        }
        $driver->load(['user', 'licenseType', 'paymentMethod', 'addresses.country', 'addresses.state', 'licenseRenewals', 'devices', 'documents', 'profilePhotoDocument', 'defaultVehicle.documents', 'defaultVehicle.make', 'defaultVehicle.model', 'defaultVehicle.group']);
        return response()->json([
            'status' => 'success',
            'data' => new DriverResource($driver)
        ]);
    }

    public function update(UpdateDriverRequest $request, Driver $driver): JsonResponse
    {
        try {
            $previousLicense = $driver->only(['license_no', 'license_expiry']);
            $data = $this->normalizeDriverPayload($request->validated());
            $data['updated_user_id'] = $request->user()->id;
            $addresses = $data['addresses'] ?? null;
            if ($addresses === null && ! empty($data['address'])) $addresses = [['type' => 'other', 'address' => $data['address'], 'city' => $data['city'] ?? null, 'state_id' => $data['state_id'] ?? null, 'country_id' => $data['country_id'] ?? null, 'postal_code' => $data['postal_code'] ?? null, 'is_default' => true]];
            unset($data['addresses']);
            unset($data['address'], $data['city'], $data['state_id'], $data['country_id'], $data['postal_code']);

            // Separate user data from vehicle owner data
            $userData = array_intersect_key($data, array_flip([
                'first_name',
                'last_name',
                'email',
                'phone'
            ]));

            $driverData = array_diff_key($data, $userData);
            unset($driverData['address'], $driverData['city'], $driverData['state_id'], $driverData['country_id'], $driverData['postal_code']);

            // Update user data if provided
            if (!empty($userData)) {
                $driver->user->update($userData);
            }

            // Update driver data
            $paymentMethod = $driverData['payment_method'] ?? null;
            unset($driverData['payment_method']);
            $driver->update($driverData);
            if ($addresses !== null) app(\App\Services\AddressSyncService::class)->sync($driver, $addresses);

            if ($driver->license_no && $driver->license_expiry && (
                $previousLicense['license_no'] !== $driver->license_no
                || optional($previousLicense['license_expiry'])->toDateString() !== $driver->license_expiry->toDateString()
            )) {
                $previousDocuments = $driver->documents()->whereIn('document_type', ['driver_license', 'driver_license_front', 'driver_license_back'])
                    ->whereIn('status', ['pending', 'verified', 'active'])->latest()->get();
                $previous = $previousDocuments->first();
                $driver->documents()->create([
                    'document_type' => 'driver_license', 'document_number' => $driver->license_no,
                    'expiry_date' => $driver->license_expiry, 'disk' => 'public', 'path' => '', 'file_name' => '',
                    'status' => 'verified', 'verified_at' => now(), 'verified_by' => $request->user()->id,
                    'replaces_document_id' => $previous?->id, 'created_user_id' => $request->user()->id,
                    'metadata' => ['issued_date' => optional($driver->license_issued_at)->toDateString(),
                        'previous_license_no' => $previousLicense['license_no'],
                        'previous_expiry' => optional($previousLicense['license_expiry'])->toDateString()],
                ]);
                $previousDocuments->each->update(['status' => 'superseded']);
                $driver->update(['license_last_reminded_on' => null]);
                $this->notificationService->sendDriverLicenseNotification(
                    $driver->fresh(),
                    'driver_license_updated',
                    'Driving licence updated',
                    'Your driving licence details were updated. Open the app to refresh your licence information.',
                    [
                        'previous_license_expiry' => optional($previousLicense['license_expiry'])->toDateString() ?? '',
                        'license_status' => $driver->license_expiry->isPast() ? 'expired' : 'valid',
                    ]
                );
            }

            if ($paymentMethod !== null) {
                app(PaymentMethodSyncService::class)->syncOne($driver, $paymentMethod, $request->user()->id);
            }

            // Reload the relationship to get updated data
            $driver->load(['user', 'licenseType', 'paymentMethod', 'licenseRenewals', 'profilePhotoDocument']);

            return response()->json([
                'status' => 'success',
                'message' => 'Driver updated successfully',
                'data' => ['driver' => new DriverResource($driver)]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update driver',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updateStatus(Request $request, Driver $driver): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:available,busy,on_break,offline'],
        ]);
        $driver->update(['availability_status' => $data['status']]);

        return response()->json([
            'status' => 'success',
            'data' => ['driver' => new DriverResource($driver->fresh(['user', 'licenseType']))],
        ]);
    }

    public function destroy(Driver $driver): JsonResponse
    {
        DB::transaction(function () use ($driver) {
            \App\Models\Activity::create([
                'log_name' => 'Driver', 'description' => 'deleted', 'event' => 'deleted',
                'subject_type' => Driver::class, 'subject_id' => $driver->id,
                'causer_type' => User::class, 'causer_id' => request()->user()->id,
                'properties' => ['old' => $driver->getAttributes()],
            ]);
            $driver->disableLogging();
            $user = User::query()->whereKey($driver->user_id)->lockForUpdate()->first();
            if ($user) {
                $this->contextService->deactivateContext($user, 'driver', $driver->id, request()->user()?->id);
            }

            $driver->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Driver deleted'
        ]);
    }

    private function driverAssignmentBaseQuery()
    {
        return DriverAssignment::query()
            ->with([
                'driver.user',
                'booking:id,booking_number,status,total_estimated,total_actual,estimated_distance,estimated_duration',
                'bookingItem:id,booking_id,vehicle_id,pickup_location,dropoff_location,pickup_latitude,pickup_longitude,dropoff_latitude,dropoff_longitude,duration_hours',
                'bookingItem.vehicle:id,title,license_plate,registration_no',
            ]);
    }

    private function activeTripPhases(): array
    {
        return ['active', 'confirmed', 'accepted', 'pickup_arrived', 'in_progress'];
    }

    private function mapDashboardAssignment(DriverAssignment $assignment): array
    {
        $driver = $assignment->driver;
        $driverName = trim(($driver?->user?->first_name ?? '') . ' ' . ($driver?->user?->last_name ?? ''));
        $vehicle = $assignment->bookingItem?->vehicle;
        $distance = $assignment->total_distance_km ?? $assignment->booking?->estimated_distance ?? 0;
        $duration = $assignment->actual_end && $assignment->actual_start
            ? $assignment->actual_start->diffInMinutes($assignment->actual_end) / 60
            : ($assignment->booking?->estimated_duration ?? $assignment->bookingItem?->duration_hours ?? 0);

        return [
            'id' => $assignment->id,
            'booking_id' => $assignment->booking_id,
            'booking_number' => $assignment->booking?->booking_number,
            'driver_id' => $assignment->driver_id,
            'vehicle_id' => $assignment->bookingItem?->vehicle_id,
            'assigned_at' => $assignment->assigned_from?->toIso8601String() ?? $assignment->created_at?->toIso8601String(),
            'assigned_from' => $assignment->assigned_from?->toIso8601String(),
            'assigned_to' => $assignment->assigned_to?->toIso8601String(),
            'status' => $assignment->status,
            'trip_phase' => $assignment->trip_phase?->value ?? $assignment->trip_phase,
            'pickup_location' => $this->extractMappedLocation(
                $assignment->bookingItem?->pickup_location,
                $assignment->bookingItem?->pickup_latitude,
                $assignment->bookingItem?->pickup_longitude
            ),
            'dropoff_location' => $this->extractMappedLocation(
                $assignment->bookingItem?->dropoff_location,
                $assignment->bookingItem?->dropoff_latitude,
                $assignment->bookingItem?->dropoff_longitude
            ),
            'estimated_duration_hours' => round((float) $duration, 2),
            'estimated_distance_km' => round((float) $distance, 2),
            'driver' => $driver ? [
                'id' => $driver->id,
                'employee_id' => $driver->code,
                'full_name' => $driverName !== '' ? $driverName : ($driver->code ?? 'Driver'),
                'phone' => $driver->user?->phone,
                'availability_status' => $driver->availability_status,
            ] : null,
            'vehicle' => $vehicle ? [
                'id' => $vehicle->id,
                'plate_number' => $vehicle->license_plate ?? $vehicle->registration_no,
                'model' => $vehicle->title,
            ] : null,
        ];
    }

    private function normalizeDriverPayload(array $data): array
    {
        if (isset($data['status']) && !isset($data['availability_status'])) {
            $data['availability_status'] = $data['status'];
        }

        unset($data['status']);

        if ($dob = SriLankanNic::dateOfBirth($data['nic'] ?? null)) {
            $data['dob'] = $dob;
        }

        return $data;
    }

    /**
     * Get driver's current online status and location.
     * 
     * GET /api/drivers/{driver}/status
     * 
     * @see Requirements 9.2, 9.3
     */
    public function status(Driver $driver): JsonResponse
    {
        $appEnabled = $this->websiteSettingsService->isDriverMobileAppEnabled();
        $driver->load(['activeSession', 'devices']);
        $currentDevice = $driver->devices->firstWhere('device_uuid', $driver->current_device_uuid)
            ?? $driver->devices->sortByDesc('last_active_at')->first();
        
        return response()->json([
            'status' => 'success',
            'data' => [
                'driver_id' => $driver->id,
                'is_online' => $appEnabled && $driver->is_online,
                'last_active_at' => $appEnabled ? $driver->last_active_at?->toIso8601String() : null,
                'current_latitude' => $appEnabled && $driver->current_latitude ? (float) $driver->current_latitude : null,
                'current_longitude' => $appEnabled && $driver->current_longitude ? (float) $driver->current_longitude : null,
                'current_device_uuid' => $appEnabled ? $driver->current_device_uuid : null,
                'current_device' => $appEnabled && $currentDevice
                    ? new \App\Http\Resources\Driver\DriverDeviceResource($currentDevice)
                    : null,
                'current_session' => $appEnabled && $driver->activeSession
                    ? new DriverSessionResource($driver->activeSession) 
                    : null,
            ]
        ]);
    }

    /**
     * Send a test mobile notification to a specific driver.
     *
     * POST /api/drivers/{driver}/test-notification
     */
    public function testNotification(Request $request, Driver $driver): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:500',
        ]);

        try {
            $result = $this->notificationService->sendDriverTestNotification($driver, [
                'title' => $validated['title'] ?? null,
                'body' => $validated['body'] ?? null,
                'triggered_by' => $request->user()?->id,
            ]);

            if (empty($result['channels'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Test notification could not be delivered. Check push token and Firebase configuration.',
                    'data' => $result,
                ], 422);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Test notification sent successfully',
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send test notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /** Send an administrator-authored push notification to one driver. */
    public function sendCustomNotification(Request $request, Driver $driver): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $result = $this->notificationService->sendDriverPushNotification(
            $driver,
            'driver_custom_push',
            trim($validated['title']),
            trim($validated['body']),
            ['triggered_by' => (string) $request->user()?->id]
        );

        return response()->json([
            'status' => 'success',
            'message' => $result['delivered_devices'] > 0
                ? 'Custom notification delivered.'
                : 'Notification recorded, but no device confirmed delivery.',
            'data' => ['driver_id' => $driver->id, ...$result],
        ]);
    }

    /** Send a custom push to selected active drivers or all active drivers. */
    public function sendBulkCustomNotifications(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'all_drivers' => ['required_without:driver_ids', 'boolean'],
            'driver_ids' => ['required_without:all_drivers', 'array', 'min:1', 'max:500'],
            'driver_ids.*' => ['required', 'uuid', 'distinct', 'exists:drivers,id'],
        ]);
        $allDrivers = (bool) ($validated['all_drivers'] ?? false);
        if (!$allDrivers && empty($validated['driver_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'driver_ids' => ['Select at least one driver or choose all active drivers.'],
            ]);
        }
        $query = Driver::query()->where('is_active', true);
        if (!$allDrivers) {
            $query->whereIn('id', $validated['driver_ids']);
        }

        $summary = ['targeted_drivers' => 0, 'queued_drivers' => 0];
        $title = trim($validated['title']);
        $body = trim($validated['body']);
        $query->chunkById(100, function ($drivers) use (&$summary, $title, $body, $request): void {
            foreach ($drivers as $driver) {
                $summary['targeted_drivers']++;
                SendCustomDriverPushNotificationJob::dispatch(
                    (string) $driver->id,
                    $title,
                    $body,
                    (string) $request->user()?->id
                )->onQueue(config('services.firebase.queue', 'driver-notifications'));
                $summary['queued_drivers']++;
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Custom notification campaign queued for delivery.',
            'data' => $summary,
        ]);
    }

    /**
     * Get a unified driver activity timeline.
     *
     * Combines mobile session events, assignment lifecycle events, and manual
     * driver logbook entries into a single paginated feed for the admin portal.
     *
     * GET /api/drivers/{driver}/activity
     */
    public function activity(Request $request, Driver $driver): JsonResponse
    {
        $page = max((int) $request->input('page', 1), 1);
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $activity = collect();

        $sessions = $driver->sessions()
            ->orderBy('start_time', 'desc')
            ->limit(100)
            ->get();

        foreach ($sessions as $session) {
            $metadata = [
                'session_id' => $session->id,
                'start_time' => $session->start_time?->toIso8601String(),
                'end_time' => $session->end_time?->toIso8601String(),
                'total_distance_km' => $session->total_distance_km !== null ? (float) $session->total_distance_km : null,
            ];

            if ($session->start_time) {
                $activity->push([
                    'id' => 'session:' . $session->id . ':online',
                    'source' => 'session',
                    'event_type' => 'session_started',
                    'title' => 'Driver went online',
                    'message' => 'Online session started',
                    'status' => $session->status,
                    'reference' => $session->id,
                    'booking_id' => null,
                    'booking_number' => null,
                    'occurred_at' => $session->start_time->toIso8601String(),
                    'metadata' => $metadata,
                ]);
            }

            if ($session->end_time) {
                $autoClosed = $session->status === 'auto_closed';
                $activity->push([
                    'id' => 'session:' . $session->id . ':offline',
                    'source' => 'session',
                    'event_type' => $autoClosed ? 'session_auto_closed' : 'session_ended',
                    'title' => $autoClosed ? 'Session auto-closed' : 'Driver went offline',
                    'message' => $this->getSessionActivityMessage($session),
                    'status' => $session->status,
                    'reference' => $session->id,
                    'booking_id' => null,
                    'booking_number' => null,
                    'occurred_at' => $session->end_time->toIso8601String(),
                    'metadata' => $metadata,
                ]);
            }
        }

        $assignments = DriverAssignment::where('driver_id', $driver->id)
            ->with(['booking:id,booking_number'])
            ->orderBy('updated_at', 'desc')
            ->limit(100)
            ->get();

        foreach ($assignments as $assignment) {
            $activity = $activity->merge($this->mapAssignmentActivity($assignment));
        }

        $logbookEntries = DriverLog::where('driver_id', $driver->id)
            ->with(['booking:id,booking_number'])
            ->orderBy('created_at', 'desc')
            ->limit(100)
            ->get();

        foreach ($logbookEntries as $logEntry) {
            $occurredAt = $logEntry->created_at ?? $logEntry->log_date;
            if (!$occurredAt) {
                continue;
            }

            $activity->push([
                'id' => 'logbook:' . $logEntry->id,
                'source' => 'logbook',
                'event_type' => 'logbook_submitted',
                'title' => 'Logbook entry submitted',
                'message' => $this->getLogbookActivityMessage($logEntry),
                'status' => $logEntry->status,
                'reference' => $logEntry->log_code ?: $logEntry->id,
                'booking_id' => $logEntry->booking_id,
                'booking_number' => $logEntry->booking?->booking_number,
                'occurred_at' => $occurredAt->toIso8601String(),
                'metadata' => [
                    'log_id' => $logEntry->id,
                    'log_date' => $logEntry->log_date?->toDateString(),
                    'start_time' => $logEntry->start_time,
                    'end_time' => $logEntry->end_time,
                    'start_km' => $logEntry->start_km,
                    'end_km' => $logEntry->end_km,
                ],
            ]);
        }

        $mobileReports = DriverMobileDiagnosticReport::query()
            ->where('driver_id', $driver->id)
            ->orderByDesc('occurred_at')
            ->limit(100)
            ->get();

        foreach ($mobileReports as $report) {
            $activity->push([
                'id' => 'mobile-diagnostic:' . $report->report_id,
                'source' => 'mobile_diagnostic',
                'event_type' => 'mobile_diagnostic_report',
                'title' => 'Driver app diagnostic (' . ucfirst($report->severity) . ')',
                'message' => trim(($report->error_type ? $report->error_type . ': ' : '') . ($report->error_summary ?? 'Mobile app reported an issue')),
                'status' => $report->severity,
                'reference' => $report->report_id,
                'booking_id' => null,
                'booking_number' => null,
                'occurred_at' => $report->occurred_at->toIso8601String(),
                'metadata' => [
                    'category' => $report->category,
                    'source' => $report->source,
                    'fingerprint' => $report->fingerprint,
                    'context' => $report->context,
                    'events' => $report->events,
                ],
            ]);
        }

        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            $activity = $activity->reject(fn (array $item): bool => in_array($item['source'] ?? '', ['session', 'mobile_diagnostic'], true));
        }

        $sorted = $activity
            ->sortByDesc(fn(array $item) => $item['occurred_at'] ?? '')
            ->values();

        $total = $sorted->count();
        $paginated = $sorted->forPage($page, $perPage)->values();

        return response()->json([
            'status' => 'success',
            'data' => $paginated,
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    /**
     * Get driver's session history with pagination.
     * 
     * GET /api/drivers/{driver}/sessions
     * 
     * @see Requirements 9.4
     */
    public function sessions(Request $request, Driver $driver): JsonResponse
    {
        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => [], 'meta' => [
                'current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0,
            ]]);
        }

        $query = $driver->sessions()
            ->with(['device' => fn($deviceQuery) => $deviceQuery->where('driver_id', $driver->id)])
            ->orderBy('start_time', 'desc');
        
        // Optional status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        
        // Optional date range filter
        $fromDate = $request->input('from_date', $request->input('date_from'));
        $toDate = $request->input('to_date', $request->input('date_to'));

        if ($fromDate) {
            $query->where('start_time', '>=', Carbon::parse($fromDate)->startOfDay());
        }
        if ($toDate) {
            $query->where('start_time', '<=', Carbon::parse($toDate)->endOfDay());
        }
        
        $sessions = $query->paginate($request->per_page ?? 15);
        
        return response()->json([
            'status' => 'success',
            'data' => DriverSessionResource::collection($sessions),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'per_page' => $sessions->perPage(),
                'total' => $sessions->total(),
            ]
        ]);
    }

    /**
     * Get route points for a specific session.
     * 
     * GET /api/drivers/{driver}/sessions/{session}/route
     * 
     * @see Requirements 7.5
     */
    public function sessionRoute(Driver $driver, DriverSession $session): JsonResponse
    {
        // Verify the session belongs to this driver
        if ($session->driver_id !== $driver->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Session does not belong to this driver'
            ], 404);
        }

        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => [
                'session' => null, 'route_points' => [], 'point_count' => 0,
            ]]);
        }

        $session->loadMissing(['device' => fn($deviceQuery) => $deviceQuery->where('driver_id', $driver->id)]);
        
        $routePoints = $session->routePoints()
            ->orderBy('recorded_at', 'asc')
            ->get();
        
        return response()->json([
            'status' => 'success',
            'data' => [
                'session' => new DriverSessionResource($session),
                'route_points' => RoutePointResource::collection($routePoints),
                'point_count' => $routePoints->count(),
            ]
        ]);
    }

    public function session(Driver $driver, DriverSession $session): JsonResponse
    {
        abort_unless($session->driver_id === $driver->id, 404);

        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => null]);
        }

        $session->loadMissing(['device' => fn ($query) => $query->where('driver_id', $driver->id)]);

        return response()->json(['status' => 'success', 'data' => new DriverSessionResource($session)]);
    }

    /**
     * Get a driver day-view movement map with roaming and booking route overlays.
     *
     * GET /api/drivers/{driver}/movement-map?date=YYYY-MM-DD
     */
    public function movementMap(Request $request, Driver $driver): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'timezone' => ['nullable', 'timezone'],
        ]);

        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => [
                'tracking_enabled' => false, 'sessions' => [], 'assignments' => [],
                'segments' => [], 'markers' => [], 'location_gaps' => [], 'route_points' => [],
            ]]);
        }

        $timezone = $validated['timezone'] ?? config('app.timezone');
        $targetDate = isset($validated['date'])
            ? Carbon::parse($validated['date'], $timezone)
            : now($timezone);
        $dayStart = $targetDate->copy()->startOfDay()->utc();
        $dayEnd = $targetDate->copy()->endOfDay()->utc();
        $isToday = $targetDate->isSameDay(now($timezone));

        $sessions = DriverSession::query()
            ->where('driver_id', $driver->id)
            ->where(function ($query) use ($dayStart, $dayEnd) {
                $query->whereBetween('start_time', [$dayStart, $dayEnd])
                    ->orWhereBetween('end_time', [$dayStart, $dayEnd])
                    ->orWhere(function ($activeQuery) use ($dayStart, $dayEnd) {
                        $activeQuery->where('start_time', '<=', $dayEnd)
                            ->where(function ($openEndedQuery) use ($dayStart) {
                                $openEndedQuery->whereNull('end_time')
                                    ->orWhere('end_time', '>=', $dayStart);
                            });
                    });
            })
            ->orderBy('start_time')
            ->get();

        $sessionDevices = DriverDevice::query()
            ->where('driver_id', $driver->id)
            ->whereIn(
                'device_uuid',
                $sessions->pluck('device_uuid')->filter()->unique()->values()
            )
            ->get()
            ->keyBy('device_uuid');

        $assignments = DriverAssignment::query()
            ->where('driver_id', $driver->id)
            ->with([
                'booking:id,booking_number,status,trip_status,duration_metrics',
                'booking.bookingItems:id,booking_id,service_type_id,from_date,from_time,to_date,to_time,metadata,pickup_location,dropoff_location,pickup_latitude,pickup_longitude,dropoff_latitude,dropoff_longitude',
                'booking.bookingItems.serviceType:id,name',
                'bookingItem:id,booking_id,service_type_id,from_date,from_time,to_date,to_time,metadata,pickup_location,dropoff_location,pickup_latitude,pickup_longitude,dropoff_latitude,dropoff_longitude',
                'bookingItem.serviceType:id,name',
            ])
            ->where(function ($query) use ($dayStart, $dayEnd) {
                $query->whereBetween('assigned_from', [$dayStart, $dayEnd])
                    ->orWhereBetween('assigned_to', [$dayStart, $dayEnd])
                    ->orWhereBetween('trip_started_at', [$dayStart, $dayEnd])
                    ->orWhereBetween('trip_completed_at', [$dayStart, $dayEnd])
                    ->orWhereBetween('pickup_arrived_at', [$dayStart, $dayEnd])
                    ->orWhereBetween('created_at', [$dayStart, $dayEnd])
                    ->orWhere(function ($activeQuery) use ($dayStart, $dayEnd) {
                        $activeQuery->where('assigned_from', '<=', $dayEnd)
                            ->where(function ($openEndedQuery) use ($dayStart) {
                                $openEndedQuery->whereNull('assigned_to')
                                    ->orWhere('assigned_to', '>=', $dayStart);
                            });
                    });
            })
            ->orderBy('assigned_from')
            ->orderBy('created_at')
            ->get();

        $routePoints = RoutePoint::query()
            ->whereBetween('recorded_at', [$dayStart, $dayEnd])
            ->whereHas('session', function ($query) use ($driver) {
                $query->where('driver_id', $driver->id);
            })
            ->with([
                'assignment.booking:id,booking_number,status,trip_status,duration_metrics',
                'assignment.booking.bookingItems:id,booking_id,service_type_id,from_date,from_time,to_date,to_time,metadata,pickup_location,dropoff_location,pickup_latitude,pickup_longitude,dropoff_latitude,dropoff_longitude',
                'assignment.booking.bookingItems.serviceType:id,name',
                'assignment.bookingItem:id,booking_id,service_type_id,from_date,from_time,to_date,to_time,metadata,pickup_location,dropoff_location,pickup_latitude,pickup_longitude,dropoff_latitude,dropoff_longitude',
                'assignment.bookingItem.serviceType:id,name',
            ])
            ->orderBy('recorded_at')
            ->get();

        $assignmentPointCounts = $routePoints
            ->filter(fn(RoutePoint $point) => !empty($point->assignment_id))
            ->groupBy('assignment_id')
            ->map(fn($points) => $points->count());

        $trackingIncidents = DriverTrackingIncident::query()
            ->where('driver_id', $driver->id)
            ->where('started_at', '<=', $dayEnd)
            ->where(function ($query) use ($dayStart) {
                $query->whereNull('recovered_at')
                    ->orWhere('recovered_at', '>=', $dayStart);
            })
            ->orderBy('started_at')
            ->get();

        $segments = $this->buildMovementSegments($routePoints);
        $locationGaps = $this->buildMovementLocationGaps(
            $driver,
            $trackingIncidents,
            $routePoints,
            $sessions,
            $isToday
        );
        $markers = $this->buildMovementMarkers(
            $driver,
            $sessions,
            $assignments,
            $dayStart,
            $dayEnd,
            $isToday
        );

        $assignmentPayload = $assignments->map(function (DriverAssignment $assignment) use ($assignmentPointCounts) {
            $booking = $assignment->booking;
            $bookingItem = $this->resolveAssignmentBookingItem($assignment);
            $durationItems = is_array($booking?->duration_metrics['items'] ?? null)
                ? $booking->duration_metrics['items']
                : [];
            $itemDurationMetrics = is_array($durationItems[(string) ($bookingItem?->id ?? '')] ?? null)
                ? $durationItems[(string) ($bookingItem?->id ?? '')]
                : [];
            $pickupFreeWaitingMinutes = data_get(
                $bookingItem?->metadata,
                'final_pricing_audit.rates_and_variables.pickup_free_waiting_minutes'
            );
            $durationSeconds = $assignment->trip_started_at && $assignment->trip_completed_at
                ? (int) $assignment->trip_started_at->diffInSeconds($assignment->trip_completed_at)
                : null;
            $pickup = $this->extractMappedLocation(
                $bookingItem?->pickup_location,
                $bookingItem?->pickup_latitude,
                $bookingItem?->pickup_longitude
            );
            $dropoff = $this->extractMappedLocation(
                $bookingItem?->dropoff_location,
                $bookingItem?->dropoff_latitude,
                $bookingItem?->dropoff_longitude
            );

            return [
                'assignment_id' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $booking?->booking_number,
                'booking_status' => $booking?->status,
                'trip_status' => $booking?->trip_status,
                'assignment_status' => $assignment->status,
                'trip_phase' => $assignment->trip_phase?->value,
                'trip_phase_label' => $assignment->trip_phase?->getDisplayName(),
                'service_type_name' => $bookingItem?->serviceType?->name,
                'trip_mode' => data_get($bookingItem?->metadata, 'trip_mode'),
                'assigned_from' => $assignment->assigned_from?->toIso8601String(),
                'assigned_to' => $assignment->assigned_to?->toIso8601String(),
                'confirmed_at' => $assignment->confirmed_at?->toIso8601String(),
                'trip_started_at' => $assignment->trip_started_at?->toIso8601String(),
                'pickup_arrived_at' => $assignment->pickup_arrived_at?->toIso8601String(),
                'trip_completed_at' => $assignment->trip_completed_at?->toIso8601String(),
                'total_duration_seconds' => $durationSeconds,
                'total_duration_minutes' => $durationSeconds !== null
                    ? intdiv($durationSeconds + 59, 60)
                    : null,
                'pickup_location' => $pickup,
                'dropoff_location' => $dropoff,
                'pickup_arrived_location' => $this->buildCoordinatePayload(
                    $assignment->pickup_arrival_latitude,
                    $assignment->pickup_arrival_longitude
                ),
                'completed_location' => $this->buildCoordinatePayload(
                    $assignment->final_latitude,
                    $assignment->final_longitude
                ),
                'total_distance_km' => $assignment->total_distance_km !== null
                    ? (float) $assignment->total_distance_km
                    : null,
                'pickup_waiting_time_seconds' => (int) ($assignment->pickup_waiting_time_seconds ?? 0),
                'hire_waiting_time_seconds' => (int) ($assignment->hire_waiting_time_seconds ?? 0),
                'total_waiting_time_seconds' => (int) ($assignment->total_waiting_time_seconds ?? 0),
                'pickup_free_waiting_minutes' => is_numeric($pickupFreeWaitingMinutes)
                    ? (float) $pickupFreeWaitingMinutes
                    : null,
                'waiting_sources_seconds' => $itemDurationMetrics['waiting_sources_seconds'] ?? null,
                'route_point_count' => (int) ($assignmentPointCounts[$assignment->id] ?? 0),
            ];
        })->values();

        $summary = [
            'total_route_points' => $routePoints->count(),
            'booking_route_points' => $routePoints->whereNotNull('assignment_id')->count(),
            'roaming_route_points' => $routePoints->whereNull('assignment_id')->count(),
            'total_segments' => count($segments),
            'booking_segments' => count(array_filter($segments, fn(array $segment) => $segment['segment_type'] === 'booking')),
            'roaming_segments' => count(array_filter($segments, fn(array $segment) => $segment['segment_type'] === 'roaming')),
            'booking_count' => $assignments->count(),
            'active_booking_count' => $assignments->filter(function (DriverAssignment $assignment) {
                return in_array($assignment->trip_phase?->value, ['accepted', 'pickup_arrived', 'in_progress', 'active', 'confirmed'], true);
            })->count(),
            'completed_booking_count' => $assignments->filter(fn(DriverAssignment $assignment) => $assignment->trip_phase?->value === 'completed')->count(),
            'session_count' => $sessions->count(),
            'location_gap_count' => count($locationGaps),
            'location_off_gap_count' => count(array_filter($locationGaps, fn(array $gap) => $gap['location_enabled'] === false)),
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'date' => $targetDate->toDateString(),
                'timezone' => $timezone,
                'summary' => $summary,
                'current_location' => $isToday
                    ? $this->buildCoordinatePayload($driver->current_latitude, $driver->current_longitude, [
                        'recorded_at' => $driver->last_active_at?->toIso8601String(),
                        'label' => 'Current location',
                        'is_online' => (bool) $driver->is_online,
                        'location_enabled' => $driver->location_enabled !== null ? (bool) $driver->location_enabled : null,
                        'location_status_updated_at' => $driver->location_status_updated_at?->toIso8601String(),
                    ])
                    : null,
                'sessions' => $sessions->map(function (DriverSession $session) use ($sessionDevices) {
                    $device = $session->device_uuid
                        ? $sessionDevices->get($session->device_uuid)
                        : null;

                    return [
                        'session_id' => $session->id,
                        'device_uuid' => $session->device_uuid,
                        'status' => $session->status,
                        'start_time' => $session->start_time?->toIso8601String(),
                        'end_time' => $session->end_time?->toIso8601String(),
                        'start_location' => $this->buildCoordinatePayload(
                            $session->start_latitude,
                            $session->start_longitude
                        ),
                        'end_location' => $this->buildCoordinatePayload(
                            $session->end_latitude,
                            $session->end_longitude
                        ),
                        'total_distance_km' => $session->total_distance_km !== null
                            ? (float) $session->total_distance_km
                            : null,
                        'device' => $device ? [
                            'device_uuid' => $device->device_uuid,
                            'device_name' => $device->device_name,
                            'device_model' => $device->device_model,
                            'device_manufacturer' => $device->device_manufacturer,
                            'platform' => $device->platform,
                            'platform_display' => $device->platform_display,
                            'os_version' => $device->os_version,
                            'app_version' => $device->app_version,
                            'app_build' => $device->app_build,
                            'is_active' => (bool) $device->is_active,
                            'last_active_at' => $device->last_active_at?->toIso8601String(),
                            'locale' => $device->locale,
                            'timezone' => $device->timezone,
                        ] : null,
                    ];
                })->values(),
                'segments' => $segments,
                'markers' => $markers,
                'location_gaps' => $locationGaps,
                'assignments' => $assignmentPayload,
            ],
        ]);
    }

    public function realTimeStatus(Request $request): JsonResponse
    {
        $drivers = Driver::query()
            ->with([
                'user',
                'licenseType',
                'paymentMethod',
                'defaultVehicle',
                'realtimeStatusAssignments' => function ($query) {
                    $query->select(['id', 'driver_id', 'booking_id', 'trip_phase', 'assigned_from'])
                        ->with('booking:id,booking_number,status')
                        ->whereIn('trip_phase', ['active', 'confirmed', 'accepted', 'pickup_arrived', 'in_progress'])
                        ->where('status', '!=', 'cancelled')
                        ->whereHas('booking', fn ($bookingQuery) => $bookingQuery
                            ->whereNotIn('status', ['completed', 'cancelled', 'inquiry_cancelled']))
                        ->latest('assigned_from')
                        ->limit(1);
                },
            ])
            ->withCount(['assignments as total_trips' => function ($query) {
                $query->where('trip_phase', 'completed');
            }])
            ->when($request->filled('availability_status'), fn ($query) => $query->where('availability_status', $request->availability_status))
            ->orderByDesc('is_online')
            ->orderByDesc('last_active_at')
            ->limit((int) $request->get('limit', 100))
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => DriverResource::collection($drivers),
        ]);
    }

    public function activeDriverAssignments(): JsonResponse
    {
        $assignments = $this->driverAssignmentBaseQuery()
            ->whereIn('trip_phase', $this->activeTripPhases())
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('assigned_from')
            ->limit(50)
            ->get()
            ->map(fn (DriverAssignment $assignment) => $this->mapDashboardAssignment($assignment))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $assignments,
        ]);
    }

    public function recentDriverAssignments(Request $request): JsonResponse
    {
        $assignments = $this->driverAssignmentBaseQuery()
            ->orderByDesc('assigned_from')
            ->orderByDesc('created_at')
            ->limit(min(max((int) $request->get('per_page', 10), 1), 50))
            ->get()
            ->map(fn (DriverAssignment $assignment) => $this->mapDashboardAssignment($assignment))
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $assignments,
        ]);
    }

    public function driverAssignmentDashboardStats(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $from = isset($validated['date_from'])
            ? Carbon::parse($validated['date_from'])->startOfDay()
            : now()->startOfDay();
        $to = isset($validated['date_to'])
            ? Carbon::parse($validated['date_to'])->endOfDay()
            : now()->endOfDay();

        $totalDrivers = Driver::withInactive()->count();
        $activeDrivers = Driver::withInactive()->where('is_active', true)->count();
        $availableDrivers = $this->websiteSettingsService->isDriverMobileAppEnabled()
            ? Driver::where('availability_status', 'available')->count()
            : 0;
        $offDutyDrivers = Driver::whereIn('availability_status', ['off_duty', 'unavailable'])->count();
        $activeAssignments = DriverAssignment::whereIn('trip_phase', $this->activeTripPhases())
            ->where('status', '!=', 'cancelled')
            ->count();
        $completedToday = DriverAssignment::where('trip_phase', 'completed')
            ->whereBetween('trip_completed_at', [$from, $to])
            ->count();
        $pendingAssignments = DriverAssignment::whereIn('status', ['pending', 'pending_approval'])
            ->count();

        $recentAssignments = $this->driverAssignmentBaseQuery()
            ->orderByDesc('assigned_from')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (DriverAssignment $assignment) => $this->mapDashboardAssignment($assignment))
            ->values();

        $topPerformers = Driver::query()
            ->with([
                'user',
                'licenseType',
                'paymentMethod',
                'defaultVehicle',
                'realtimeStatusAssignments' => fn ($query) => $this->currentAssignmentForResource($query),
            ])
            ->withCount(['assignments as total_trips' => function ($query) use ($from, $to) {
                $query->where('trip_phase', 'completed')
                    ->whereBetween('trip_completed_at', [$from, $to]);
            }])
            ->orderByDesc('total_trips')
            ->limit(5)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_drivers' => $totalDrivers,
                'active_drivers' => $activeDrivers,
                'available_drivers' => $availableDrivers,
                'busy_drivers' => $activeAssignments,
                'off_duty_drivers' => $offDutyDrivers,
                'active_assignments' => $activeAssignments,
                'completed_assignments_today' => $completedToday,
                'pending_assignments' => $pendingAssignments,
                'average_response_time_minutes' => 0,
                'average_completion_rate' => $activeDrivers > 0 ? round(($completedToday / max($activeDrivers, 1)) * 100, 1) : 0,
                'top_performers' => DriverResource::collection($topPerformers),
                'recent_assignments' => $recentAssignments,
                'geographic_distribution' => [],
            ],
        ]);
    }

    /**
     * Get current locations of online drivers.
     * 
     * GET /api/drivers/locations
     * 
     * @see Requirements 9.5, 9.6
     */
    public function locations(Request $request): JsonResponse
    {
        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => [], 'meta' => [
                'total_online' => 0, 'timestamp' => now()->toIso8601String(),
            ]]);
        }

        $offlineTimeout = BusinessSetting::getSetting('driver_auto_offline_timeout');
        $activeSince = now()->subMinutes(is_numeric($offlineTimeout) ? max(1, (int) $offlineTimeout) : 10);

        $query = Driver::query()
            ->select([
                'id', 'user_id', 'code', 'current_latitude', 'current_longitude',
                'location_enabled', 'location_status_updated_at',
                'is_online', 'last_active_at', 'current_device_uuid',
            ])
            ->whereNotNull('current_latitude')
            ->whereNotNull('current_longitude');
        
        // Optional filter by specific driver IDs
        if ($request->filled('driver_ids')) {
            $driverIds = is_array($request->driver_ids) 
                ? $request->driver_ids 
                : explode(',', $request->driver_ids);
            $query->whereIn('id', $driverIds);
        }
        
        $drivers = $query->with([
            'user:id,first_name,last_name',
            'devices' => fn ($deviceQuery) => $deviceQuery
                ->select(['id', 'driver_id', 'device_uuid', 'platform', 'app_version', 'last_active_at'])
                ->where('is_active', true),
            'activeSession' => fn ($sessionQuery) => $sessionQuery
                ->select(['id', 'driver_id', 'status', 'start_time']),
            'realtimeStatusAssignments' => fn ($assignmentQuery) => $assignmentQuery
                ->select(['id', 'driver_id', 'booking_id', 'booking_item_id', 'trip_phase', 'updated_at'])
                ->with('booking:id,booking_number')
                ->where('status', 'active')
                ->where('trip_phase', \App\Enums\TripPhase::IN_PROGRESS->value)
                ->nonTerminalBooking()
                ->latest('updated_at')
                ->limit(1),
        ])->get();
        
        $locations = $drivers->map(function ($driver) use ($activeSince) {
            $assignment = $driver->realtimeStatusAssignments->first();
            $currentDevice = $driver->devices->firstWhere('device_uuid', $driver->current_device_uuid);
            $activeSession = $driver->activeSession;
            $isOnline = (bool) $driver->is_online && $driver->last_active_at?->gte($activeSince);
            return [
                'driver_id' => $driver->id,
                'driver_name' => $driver->user ? 
                    trim($driver->user->first_name . ' ' . $driver->user->last_name) : 
                    ($driver->code ?? 'Unknown'),
                'driver_code' => $driver->code,
                'latitude' => (float) $driver->current_latitude,
                'longitude' => (float) $driver->current_longitude,
                'is_online' => $isOnline,
                'location_enabled' => $driver->location_enabled !== null ? (bool) $driver->location_enabled : null,
                'location_status_updated_at' => $driver->location_status_updated_at?->toIso8601String(),
                'last_active_at' => $driver->last_active_at?->toIso8601String(),
                'mobile_app' => [
                    'session_active' => (bool) $activeSession && $isOnline,
                    'device_active' => (bool) $currentDevice && $currentDevice->last_active_at?->gte($activeSince),
                    'platform' => $currentDevice?->platform_display ?? $currentDevice?->platform,
                    'app_version' => $currentDevice?->app_version,
                    'last_active_at' => $currentDevice?->last_active_at?->toIso8601String(),
                ],
                'active_assignment' => $isOnline && $assignment ? [
                    'assignment_id' => (string) $assignment->id,
                    'booking_id' => (string) $assignment->booking_id,
                    'booking_item_id' => $assignment->booking_item_id
                        ? (string) $assignment->booking_item_id
                        : null,
                    'booking_number' => $assignment->booking?->booking_number,
                    'trip_phase' => $assignment->trip_phase?->value
                        ?? ($assignment->trip_phase ? (string) $assignment->trip_phase : null),
                ] : null,
            ];
        });
        
        return response()->json([
            'status' => 'success',
            'data' => $locations,
            'meta' => [
                'total_online' => $locations->count(),
                'timestamp' => now()->toIso8601String(),
            ]
        ]);
    }

    /**
     * Get devices registered for a driver.
     * 
     * GET /api/drivers/{driver}/devices
     * 
     * @see Requirement 3.1
     */
    public function devices(Request $request, Driver $driver): JsonResponse
    {
        if (!$this->websiteSettingsService->isDriverMobileAppEnabled()) {
            return response()->json(['status' => 'success', 'data' => [], 'meta' => [
                'total' => 0, 'active' => 0, 'inactive' => 0,
            ]]);
        }

        $query = $driver->devices()->withInactive()->orderBy('last_active_at', 'desc');
        
        // Optional filter by active status - only if explicitly set (not 'all')
        if ($request->filled('is_active') && $request->is_active !== 'all') {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }
        
        // Optional filter by platform
        if ($request->filled('platform')) {
            $query->where('platform', $request->platform);
        }
        
        $devices = $query->get();
        
        return response()->json([
            'status' => 'success',
            'data' => \App\Http\Resources\Driver\DriverDeviceResource::collection($devices),
            'meta' => [
                'total' => $devices->count(),
                'active' => $devices->where('is_active', true)->count(),
                'inactive' => $devices->where('is_active', false)->count(),
            ]
        ]);
    }

    /**
     * Deactivate a specific device for a driver.
     * 
     * POST /api/drivers/{driver}/devices/{deviceUuid}/deactivate
     */
    public function deactivateDevice(Driver $driver, string $deviceUuid): JsonResponse
    {
        $device = $driver->devices()->withInactive()->where('device_uuid', $deviceUuid)->first();
        
        if (!$device) {
            return response()->json([
                'status' => 'error',
                'message' => 'Device not found'
            ], 404);
        }
        
        $device->deactivate();
        
        return response()->json([
            'status' => 'success',
            'message' => 'Device deactivated successfully',
            'data' => new \App\Http\Resources\Driver\DriverDeviceResource($device)
        ]);
    }

    /**
     * Remove a specific device for a driver.
     * 
     * DELETE /api/drivers/{driver}/devices/{deviceUuid}
     */
    public function removeDevice(Driver $driver, string $deviceUuid): JsonResponse
    {
        $device = $driver->devices()->withInactive()->where('device_uuid', $deviceUuid)->first();
        
        if (!$device) {
            return response()->json([
                'status' => 'error',
                'message' => 'Device not found'
            ], 404);
        }
        
        $device->delete();
        
        return response()->json([
            'status' => 'success',
            'message' => 'Device removed successfully'
        ]);
    }

    /**
     * Get driver activity analytics.
     * 
     * GET /api/drivers/{driver}/analytics
     * 
     * @see Requirements 11.1, 11.3, 11.4
     */
    public function analytics(Request $request, Driver $driver): JsonResponse
    {
        // Default to last 30 days if no date range specified
        $fromDate = $request->filled('from_date') 
            ? Carbon::parse($request->from_date)->startOfDay()
            : now()->subDays(30)->startOfDay();
        $toDate = $request->filled('to_date')
            ? Carbon::parse($request->to_date)->endOfDay()
            : now()->endOfDay();
        
        // Get sessions within date range
        $sessions = $driver->sessions()
            ->where('start_time', '>=', $fromDate)
            ->where('start_time', '<=', $toDate)
            ->get();
        
        // Calculate analytics
        $completedSessions = $sessions->whereIn('status', ['completed', 'auto_closed']);
        
        $totalOnlineSeconds = $completedSessions->sum(function ($session) {
            if ($session->start_time && $session->end_time) {
                return $session->end_time->diffInSeconds($session->start_time);
            }
            return 0;
        });
        
        $sessionCount = $completedSessions->count();
        $averageDurationSeconds = $sessionCount > 0 
            ? $totalOnlineSeconds / $sessionCount 
            : 0;
        
        $totalDistanceKm = $completedSessions->sum('total_distance_km') ?? 0;
        
        // Calculate daily breakdown
        $dailyStats = $completedSessions->groupBy(function ($session) {
            return $session->start_time->format('Y-m-d');
        })->map(function ($daySessions) {
            $dayOnlineSeconds = $daySessions->sum(function ($session) {
                if ($session->start_time && $session->end_time) {
                    return $session->end_time->diffInSeconds($session->start_time);
                }
                return 0;
            });
            
            return [
                'session_count' => $daySessions->count(),
                'online_hours' => round($dayOnlineSeconds / 3600, 2),
                'total_distance_km' => round($daySessions->sum('total_distance_km') ?? 0, 2),
            ];
        });
        
        return response()->json([
            'status' => 'success',
            'data' => [
                'driver_id' => $driver->id,
                'period' => [
                    'from' => $fromDate->toIso8601String(),
                    'to' => $toDate->toIso8601String(),
                ],
                'summary' => [
                    'total_sessions' => $sessionCount,
                    'active_sessions' => $sessions->where('status', 'active')->count(),
                    'auto_closed_sessions' => $sessions->where('status', 'auto_closed')->count(),
                    'total_online_hours' => round($totalOnlineSeconds / 3600, 2),
                    'total_online_minutes' => round($totalOnlineSeconds / 60, 2),
                    'average_session_duration_minutes' => round($averageDurationSeconds / 60, 2),
                    'total_distance_km' => round($totalDistanceKm, 2),
                ],
                'daily_breakdown' => $dailyStats,
                'current_status' => [
                    'is_online' => $driver->is_online,
                    'last_active_at' => $driver->last_active_at?->toIso8601String(),
                ],
            ]
        ]);
    }

    private function getSessionActivityMessage(DriverSession $session): string
    {
        $parts = [];

        if ($session->start_time && $session->end_time) {
            $parts[] = 'Duration ' . $this->formatDuration($session->end_time->diffInSeconds($session->start_time));
        }

        if ($session->total_distance_km !== null) {
            $parts[] = 'Distance ' . number_format((float) $session->total_distance_km, 2) . ' km';
        }

        if (empty($parts)) {
            return 'Session status: ' . ucfirst(str_replace('_', ' ', $session->status));
        }

        return implode(' | ', $parts);
    }

    private function mapAssignmentActivity(DriverAssignment $assignment): array
    {
        $bookingNumber = $assignment->booking?->booking_number;
        $bookingReference = $bookingNumber ? 'Booking #' . $bookingNumber : 'Assignment ' . $assignment->id;
        $events = [];

        if ($assignment->created_at) {
            $events[] = [
                'id' => 'assignment:' . $assignment->id . ':assigned',
                'source' => 'assignment',
                'event_type' => 'assignment_assigned',
                'title' => 'Booking assigned',
                'message' => $bookingReference . ' assigned to driver',
                'status' => $assignment->status,
                'reference' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $bookingNumber,
                'occurred_at' => $assignment->created_at->toIso8601String(),
                'metadata' => [
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                ],
            ];
        }

        if ($assignment->confirmed_at) {
            $events[] = [
                'id' => 'assignment:' . $assignment->id . ':accepted',
                'source' => 'assignment',
                'event_type' => 'assignment_accepted',
                'title' => 'Assignment accepted',
                'message' => $bookingReference . ' accepted in driver app',
                'status' => $assignment->status,
                'reference' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $bookingNumber,
                'occurred_at' => $assignment->confirmed_at->toIso8601String(),
                'metadata' => [
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'latitude' => $assignment->accept_latitude,
                    'longitude' => $assignment->accept_longitude,
                ],
            ];
        }

        if ($assignment->status === 'declined' || ($assignment->trip_phase?->value === 'declined')) {
            $declinedAt = $assignment->updated_at ?? $assignment->created_at;
            if ($declinedAt) {
                $events[] = [
                    'id' => 'assignment:' . $assignment->id . ':declined',
                    'source' => 'assignment',
                    'event_type' => 'assignment_declined',
                    'title' => 'Assignment declined',
                    'message' => $bookingReference . ($assignment->decline_reason ? ' declined: ' . $assignment->decline_reason : ' declined in driver app'),
                    'status' => $assignment->status,
                    'reference' => $assignment->id,
                    'booking_id' => $assignment->booking_id,
                    'booking_number' => $bookingNumber,
                    'occurred_at' => $declinedAt->toIso8601String(),
                    'metadata' => [
                        'assignment_id' => $assignment->id,
                        'trip_phase' => $assignment->trip_phase?->value,
                    ],
                ];
            }
        }

        if ($assignment->trip_started_at) {
            $events[] = [
                'id' => 'assignment:' . $assignment->id . ':trip_started',
                'source' => 'assignment',
                'event_type' => 'trip_started',
                'title' => 'Trip started',
                'message' => $bookingReference . ' trip started',
                'status' => $assignment->status,
                'reference' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $bookingNumber,
                'occurred_at' => $assignment->trip_started_at->toIso8601String(),
                'metadata' => [
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'latitude' => $assignment->trip_start_latitude,
                    'longitude' => $assignment->trip_start_longitude,
                ],
            ];
        }

        if ($assignment->pickup_arrived_at) {
            $events[] = [
                'id' => 'assignment:' . $assignment->id . ':pickup_arrived',
                'source' => 'assignment',
                'event_type' => 'pickup_arrived',
                'title' => 'Pickup arrived',
                'message' => $bookingReference . ' driver marked pickup arrived',
                'status' => $assignment->status,
                'reference' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $bookingNumber,
                'occurred_at' => $assignment->pickup_arrived_at->toIso8601String(),
                'metadata' => [
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'latitude' => $assignment->pickup_arrival_latitude,
                    'longitude' => $assignment->pickup_arrival_longitude,
                ],
            ];
        }

        if ($assignment->trip_completed_at) {
            $distance = $assignment->total_distance_km !== null
                ? ' | Distance ' . number_format((float) $assignment->total_distance_km, 2) . ' km'
                : '';

            $events[] = [
                'id' => 'assignment:' . $assignment->id . ':trip_completed',
                'source' => 'assignment',
                'event_type' => 'trip_completed',
                'title' => 'Trip completed',
                'message' => $bookingReference . ' trip completed' . $distance,
                'status' => $assignment->status,
                'reference' => $assignment->id,
                'booking_id' => $assignment->booking_id,
                'booking_number' => $bookingNumber,
                'occurred_at' => $assignment->trip_completed_at->toIso8601String(),
                'metadata' => [
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'total_distance_km' => $assignment->total_distance_km !== null ? (float) $assignment->total_distance_km : null,
                    'latitude' => $assignment->final_latitude,
                    'longitude' => $assignment->final_longitude,
                ],
            ];
        }

        return $events;
    }

    private function getLogbookActivityMessage(DriverLog $logEntry): string
    {
        $parts = [];

        if ($logEntry->log_date) {
            $parts[] = 'Date ' . $logEntry->log_date->toDateString();
        }

        if ($logEntry->start_time || $logEntry->end_time) {
            $parts[] = 'Hours ' . ($logEntry->start_time ?? '--') . ' - ' . ($logEntry->end_time ?? '--');
        }

        if ($logEntry->start_km !== null || $logEntry->end_km !== null) {
            $parts[] = 'KM ' . ($logEntry->start_km ?? '--') . ' - ' . ($logEntry->end_km ?? '--');
        }

        if ($logEntry->booking?->booking_number) {
            $parts[] = 'Booking #' . $logEntry->booking->booking_number;
        }

        $parts[] = 'Status ' . ucfirst($logEntry->status ?? 'pending');

        return implode(' | ', $parts);
    }

    private function formatDuration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours > 0) {
            return sprintf('%dh %dm', $hours, $minutes);
        }

        return sprintf('%dm', $minutes);
    }

    private function buildMovementSegments(\Illuminate\Support\Collection $routePoints): array
    {
        $segments = [];
        $currentSegment = null;

        foreach ($routePoints as $point) {
            $assignment = $point->assignment;
            $bookingItem = $assignment ? $this->resolveAssignmentBookingItem($assignment) : null;
            $segmentType = $assignment ? 'booking' : 'roaming';
            $assignmentId = $assignment?->id;

            if (
                $currentSegment === null ||
                $currentSegment['segment_type'] !== $segmentType ||
                $currentSegment['assignment_id'] !== $assignmentId
            ) {
                if ($currentSegment !== null) {
                    $segments[] = $currentSegment;
                }

                $currentSegment = [
                    'segment_id' => $assignmentId ?: 'roaming:' . (count($segments) + 1),
                    'segment_type' => $segmentType,
                    'assignment_id' => $assignmentId,
                    'booking_id' => $assignment?->booking_id,
                    'booking_number' => $assignment?->booking?->booking_number,
                    'assignment_status' => $assignment?->status,
                    'trip_phase' => $assignment?->trip_phase?->value,
                    'trip_phase_label' => $assignment?->trip_phase?->getDisplayName(),
                    'service_type_name' => $bookingItem?->serviceType?->name,
                    'start_at' => $point->recorded_at?->toIso8601String(),
                    'end_at' => $point->recorded_at?->toIso8601String(),
                    'point_count' => 0,
                    'points' => [],
                ];
            }

            $currentSegment['points'][] = [
                'id' => $point->id,
                'session_id' => $point->session_id,
                'assignment_id' => $point->assignment_id,
                'booking_id' => $assignment?->booking_id,
                'booking_number' => $assignment?->booking?->booking_number,
                'tracking_phase' => $this->classifyMovementPointPhase($point, $assignment),
                'latitude' => (float) $point->latitude,
                'longitude' => (float) $point->longitude,
                'speed' => $point->speed !== null ? (float) $point->speed : null,
                'heading' => $point->heading !== null ? (float) $point->heading : null,
                'accuracy' => $point->accuracy !== null ? (float) $point->accuracy : null,
                'sensor_stationary' => $point->sensor_stationary,
                'recorded_at' => $point->recorded_at?->toIso8601String(),
            ];
            $currentSegment['point_count']++;
            $currentSegment['end_at'] = $point->recorded_at?->toIso8601String();
        }

        if ($currentSegment !== null) {
            $segments[] = $currentSegment;
        }

        return array_values($segments);
    }

    private function buildMovementLocationGaps(
        Driver $driver,
        \Illuminate\Support\Collection $trackingIncidents,
        \Illuminate\Support\Collection $routePoints,
        \Illuminate\Support\Collection $sessions,
        bool $isToday
    ): array {
        return $trackingIncidents->map(function (DriverTrackingIncident $incident) use ($driver, $routePoints, $sessions, $isToday) {
            $firstEvidence = is_array($incident->first_evidence) ? $incident->first_evidence : [];
            $lastEvidence = is_array($incident->last_evidence) ? $incident->last_evidence : [];

            $firstLoc = $firstEvidence['location_enabled'] ?? null;
            $lastLoc = $lastEvidence['location_enabled'] ?? null;
            $blockedReason = $lastEvidence['blocked_reason'] ?? ($firstEvidence['blocked_reason'] ?? null);

            if ($firstLoc === false || $lastLoc === false || in_array($blockedReason, ['location_service_disabled', 'location_permission_denied'], true)) {
                $locationEnabled = false;
            } elseif (is_bool($lastLoc)) {
                $locationEnabled = $lastLoc;
            } elseif (is_bool($firstLoc)) {
                $locationEnabled = $firstLoc;
            } else {
                $locationEnabled = null;
            }

            $startedAt = $incident->started_at;
            $recoveredAt = $incident->recovered_at;
            $endLookupTime = $recoveredAt ?? $startedAt;

            $pointBefore = $startedAt
                ? $routePoints->filter(fn (RoutePoint $point) => $point->recorded_at && $point->recorded_at->lte($startedAt))->last()
                : null;
            $pointAfter = $endLookupTime
                ? $routePoints->filter(fn (RoutePoint $point) => $point->recorded_at && $point->recorded_at->gte($endLookupTime))->first()
                : null;

            $startLocation = $pointBefore
                ? $this->buildCoordinatePayload($pointBefore->latitude, $pointBefore->longitude, [
                    'recorded_at' => $pointBefore->recorded_at?->toIso8601String(),
                ])
                : null;

            if (!$startLocation && $sessions->isNotEmpty()) {
                $session = $sessions->first();
                $startLocation = $this->buildCoordinatePayload($session->start_latitude, $session->start_longitude, [
                    'recorded_at' => $session->start_time?->toIso8601String(),
                ]);
            }

            $endLocation = $pointAfter
                ? $this->buildCoordinatePayload($pointAfter->latitude, $pointAfter->longitude, [
                    'recorded_at' => $pointAfter->recorded_at?->toIso8601String(),
                ])
                : null;

            if (!$endLocation && $isToday && $incident->state === 'open') {
                $endLocation = $this->buildCoordinatePayload($driver->current_latitude, $driver->current_longitude, [
                    'recorded_at' => $driver->last_active_at?->toIso8601String(),
                ]);
            }

            $durationEnd = $recoveredAt ?? ($isToday ? now() : null);
            $durationSeconds = $startedAt && $durationEnd
                ? max(0, (int) $startedAt->diffInSeconds($durationEnd))
                : null;

            return [
                'id' => $incident->id,
                'incident_id' => $incident->incident_id,
                'assignment_id' => $incident->assignment_id,
                'state' => $incident->state,
                'cause' => $incident->cause,
                'blocked_reason' => $blockedReason,
                'location_enabled' => $locationEnabled,
                'started_at' => $startedAt?->toIso8601String(),
                'recovered_at' => $recoveredAt?->toIso8601String(),
                'duration_seconds' => $durationSeconds,
                'start_location' => $startLocation,
                'end_location' => $endLocation,
            ];
        })->values()->all();
    }

    private function classifyMovementPointPhase(RoutePoint $point, ?DriverAssignment $assignment): string
    {
        if (!$assignment) {
            return 'roaming';
        }

        if ($assignment->confirmed_at && $point->recorded_at && $point->recorded_at->lt($assignment->confirmed_at)) {
            return 'before_accept';
        }

        if ($assignment->pickup_arrived_at && $point->recorded_at && $point->recorded_at->gte($assignment->pickup_arrived_at)) {
            return 'pickup_to_dropoff';
        }

        $phase = $assignment->trip_phase?->value ?? (string) $assignment->trip_phase;
        if (!$assignment->pickup_arrived_at && in_array($phase, ['pickup_arrived', 'in_progress', 'completed'], true)) {
            return 'pickup_to_dropoff';
        }

        return 'accepted_to_pickup';
    }

    private function buildMovementMarkers(
        Driver $driver,
        \Illuminate\Support\Collection $sessions,
        \Illuminate\Support\Collection $assignments,
        Carbon $dayStart,
        Carbon $dayEnd,
        bool $includeCurrentLocation
    ): array {
        $markers = [];

        foreach ($sessions as $session) {
            $startMarker = $this->buildCoordinatePayload(
                $session->start_latitude,
                $session->start_longitude,
                [
                    'marker_id' => 'session-start:' . $session->id,
                    'marker_type' => 'session_start',
                    'label' => 'Session started',
                    'recorded_at' => $session->start_time?->toIso8601String(),
                    'session_id' => $session->id,
                    'status' => $session->status,
                ]
            );
            if ($startMarker && $session->start_time && $session->start_time->between($dayStart, $dayEnd)) {
                $markers[] = $startMarker;
            }

            $endMarker = $this->buildCoordinatePayload(
                $session->end_latitude,
                $session->end_longitude,
                [
                    'marker_id' => 'session-end:' . $session->id,
                    'marker_type' => 'session_end',
                    'label' => 'Session ended',
                    'recorded_at' => $session->end_time?->toIso8601String(),
                    'session_id' => $session->id,
                    'status' => $session->status,
                ]
            );
            if ($endMarker && $session->end_time && $session->end_time->between($dayStart, $dayEnd)) {
                $markers[] = $endMarker;
            }
        }

        foreach ($assignments as $assignment) {
            $booking = $assignment->booking;
            $bookingItem = $this->resolveAssignmentBookingItem($assignment);

            $pickupMarker = $this->extractMappedLocation(
                $bookingItem?->pickup_location,
                $bookingItem?->pickup_latitude,
                $bookingItem?->pickup_longitude,
                [
                    'marker_id' => 'pickup:' . $assignment->id,
                    'marker_type' => 'pickup',
                    'label' => 'Planned pickup',
                    'booking_id' => $assignment->booking_id,
                    'booking_number' => $booking?->booking_number,
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'recorded_at' => $bookingItem?->from_date?->format('Y-m-d') && $bookingItem?->from_time
                        ? $bookingItem->from_date->format('Y-m-d') . 'T' . $bookingItem->from_time
                        : null,
                ]
            );
            if ($pickupMarker) {
                $markers[] = $pickupMarker;
            }

            $dropoffMarker = $this->extractMappedLocation(
                $bookingItem?->dropoff_location,
                $bookingItem?->dropoff_latitude,
                $bookingItem?->dropoff_longitude,
                [
                    'marker_id' => 'dropoff:' . $assignment->id,
                    'marker_type' => 'dropoff',
                    'label' => 'Planned drop-off',
                    'booking_id' => $assignment->booking_id,
                    'booking_number' => $booking?->booking_number,
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'recorded_at' => $bookingItem?->to_date?->format('Y-m-d') && $bookingItem?->to_time
                        ? $bookingItem->to_date->format('Y-m-d') . 'T' . $bookingItem->to_time
                        : null,
                ]
            );
            if ($dropoffMarker) {
                $markers[] = $dropoffMarker;
            }

            $pickupArrivedMarker = $this->buildCoordinatePayload(
                $assignment->pickup_arrival_latitude,
                $assignment->pickup_arrival_longitude,
                [
                    'marker_id' => 'pickup-arrived:' . $assignment->id,
                    'marker_type' => 'pickup_arrived',
                    'label' => 'Pickup arrived',
                    'booking_id' => $assignment->booking_id,
                    'booking_number' => $booking?->booking_number,
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'recorded_at' => $assignment->pickup_arrived_at?->toIso8601String(),
                ]
            );
            if ($pickupArrivedMarker) {
                $markers[] = $pickupArrivedMarker;
            }

            $completedMarker = $this->buildCoordinatePayload(
                $assignment->final_latitude,
                $assignment->final_longitude,
                [
                    'marker_id' => 'trip-completed:' . $assignment->id,
                    'marker_type' => 'trip_completed',
                    'label' => 'Trip completed',
                    'booking_id' => $assignment->booking_id,
                    'booking_number' => $booking?->booking_number,
                    'assignment_id' => $assignment->id,
                    'trip_phase' => $assignment->trip_phase?->value,
                    'recorded_at' => $assignment->trip_completed_at?->toIso8601String(),
                ]
            );
            if ($completedMarker) {
                $markers[] = $completedMarker;
            }
        }

        if ($includeCurrentLocation && $driver->current_latitude !== null && $driver->current_longitude !== null) {
            $markers[] = $this->buildCoordinatePayload(
                $driver->current_latitude,
                $driver->current_longitude,
                [
                    'marker_id' => 'current-location:' . $driver->id,
                    'marker_type' => 'current_location',
                    'label' => 'Current location',
                    'recorded_at' => $driver->last_active_at?->toIso8601String(),
                    'is_online' => (bool) $driver->is_online,
                ]
            );
        }

        return array_values(array_filter($markers));
    }

    private function resolveAssignmentBookingItem(DriverAssignment $assignment): mixed
    {
        if ($assignment->relationLoaded('bookingItem') && $assignment->bookingItem) {
            return $assignment->bookingItem;
        }

        if ($assignment->relationLoaded('booking') && $assignment->booking?->relationLoaded('bookingItems')) {
            return $assignment->booking->bookingItems
                ->sortBy(fn($item) => $item->from_date?->timestamp ?? PHP_INT_MAX)
                ->first();
        }

        return null;
    }

    private function extractMappedLocation(
        mixed $location,
        mixed $latitude = null,
        mixed $longitude = null,
        array $extra = []
    ): ?array {
        if (is_string($location)) {
            $decoded = json_decode($location, true);
            $location = is_array($decoded) ? $decoded : null;
        } elseif (!is_array($location)) {
            $location = null;
        }

        $resolvedLatitude = $this->normalizeNullableFloat($latitude ?? ($location['latitude'] ?? null));
        $resolvedLongitude = $this->normalizeNullableFloat($longitude ?? ($location['longitude'] ?? null));

        if ($resolvedLatitude === null || $resolvedLongitude === null) {
            return null;
        }

        $payload = [
            'latitude' => $resolvedLatitude,
            'longitude' => $resolvedLongitude,
            'address' => isset($location['address']) ? trim((string) $location['address']) : null,
        ];

        return array_merge($payload, $extra);
    }

    private function buildCoordinatePayload(
        mixed $latitude,
        mixed $longitude,
        array $extra = []
    ): ?array {
        $resolvedLatitude = $this->normalizeNullableFloat($latitude);
        $resolvedLongitude = $this->normalizeNullableFloat($longitude);

        if ($resolvedLatitude === null || $resolvedLongitude === null) {
            return null;
        }

        return array_merge([
            'latitude' => $resolvedLatitude,
            'longitude' => $resolvedLongitude,
        ], $extra);
    }

    private function normalizeNullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $numericValue = (float) $value;

        return is_finite($numericValue) ? $numericValue : null;
    }
}
