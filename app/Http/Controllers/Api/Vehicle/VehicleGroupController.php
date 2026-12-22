<?php
// app/Http/Controllers/Api/Vehicle/VehicleGroupController.php

namespace App\Http\Controllers\Api\Vehicle;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\VehicleGroup;
use App\Models\Vehicle\Vehicle;
use App\Http\Requests\Vehicle\VehicleGroup\CreateVehicleGroupRequest;
use App\Http\Requests\Vehicle\VehicleGroup\UpdateVehicleGroupRequest;
use App\Http\Resources\Vehicle\VehicleGroupResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VehicleGroupController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:vehicle-groups.view')->only(['show']);
        $this->middleware('permission:vehicle-groups.create')->only(['store']);
        $this->middleware('permission:vehicle-groups.edit')->only(['update']);
        $this->middleware('permission:vehicle-groups.delete')->only(['destroy']);
        $this->middleware('permission:vehicles.edit')->only(['moveVehicles']);
    }

    public function index(Request $request)
    {
        $evaluator = app(\App\Services\PermissionEvaluator::class);
        $contextType = $request->attributes->get('resolved_active_context_type', $request->header('X-Active-Context-Type'));
        $contextId = $request->attributes->get('resolved_active_context_id', $request->header('X-Active-Context-Id'));

        if ($request->boolean('booking_lookup')) {
            abort_unless($evaluator->userHasAnyForRequest(
                $request->user(),
                ['bookings.create', 'bookings.view'],
                $contextType,
                $contextId
            ), 403);

            return response()->json([
                'status' => 'success',
                'data' => VehicleGroup::withInactive()
                    ->orderBy('name')
                    ->get(['id', 'name']),
            ]);
        }

        abort_unless($evaluator->userHasAnyForRequest($request->user(), ['vehicle-groups.view'], $contextType, $contextId), 403);

        $q = VehicleGroup::withInactive()->with([
            'grade' => fn ($query) => $query->withInactive(),
            'make' => fn ($query) => $query->withInactive(),
            'model' => fn ($query) => $query->withInactive(),
            'transmission' => fn ($query) => $query->withInactive(),
            'fuelType' => fn ($query) => $query->withInactive(),
            'category' => fn ($query) => $query->withInactive(),
            'class' => fn ($query) => $query->withInactive(),
        ]);

        // The admin table only needs the group fields it displays. Avoid sending
        // SEO metadata and gallery images for every row in every list response.
        if ($request->boolean('summary')) {
            $q->select([
                'id', 'grade_id', 'make_id', 'model_id', 'transmission_id',
                'fuel_type_id', 'category_id', 'class_id', 'name', 'description',
                'seo_slug', 'seo_title', 'seo_description', 'seo_target_terms',
                'seo_og_image', 'service_seo', 'specs', 'images', 'thumbnail',
                'is_active', 'is_featured', 'show_on_fleet_page', 'passengers_count', 'hand_luggages',
                'air_conditioning', 'no_of_doors', 'refundable_deposit',
                'created_at', 'updated_at',
            ]);
        }

        $q->withCount(['vehicles' => fn ($query) => $query->withInactive()]);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);

            $q->where(function ($query) use ($search) {
                $query->whereLikeInsensitive('name', $search)
                    ->orWhereLikeInsensitive('description', $search)
                    ->orWhereHas('grade', function ($gradeQuery) use ($search) {
                        $gradeQuery->withInactive()->whereLikeInsensitive('name', $search);
                    })
                    ->orWhereHas('make', function ($makeQuery) use ($search) {
                        $makeQuery->withInactive()->whereLikeInsensitive('name', $search);
                    })
                    ->orWhereHas('model', function ($modelQuery) use ($search) {
                        $modelQuery->withInactive()->whereLikeInsensitive('name', $search);
                    })
                    ->orWhereHas('category', function ($categoryQuery) use ($search) {
                        $categoryQuery->withInactive()->whereLikeInsensitive('name', $search);
                    })
                    ->orWhereHas('class', function ($classQuery) use ($search) {
                        $classQuery->withInactive()->whereLikeInsensitive('name', $search);
                    });
            });
        }

        $filters = [
            'grade_id',
            'make_id',
            'is_active',
            'class_id',
            'fuel_type_id',
            'transmission_id',
            'category_id',
            'model_id',
        ];

        foreach ($filters as $field) {
            if ($request->filled($field)) {
                $value = in_array($field, ['is_active'])
                    ? filter_var($request->get($field), FILTER_VALIDATE_BOOL)
                    : $request->get($field);

                $q->where($field, $value);
            }
        }

        if ($request->filled('sort') && $request->filled('direction')) {
            $allowedSorts = [
                'name',
                'created_at',
                'updated_at',
                'is_active',
                'make_id',
                'model_id',
                'grade_id',
                'category_id',
                'class_id',
            ];
            $direction = strtolower($request->direction) === 'desc' ? 'desc' : 'asc';
            $sort = in_array($request->sort, $allowedSorts, true) ? $request->sort : 'created_at';
            $q->orderBy($sort, $direction);
        } else {
            $q->orderBy('created_at', 'desc');
        }

        $perPage = (int) $request->get('per_page', 15);

        $results = $q->paginate($perPage);
        return VehicleGroupResource::collection($results)->additional([
            'meta' => [
                'fleet_page_enabled' => filter_var(
                    app(\App\Services\WebsiteSettingsService::class)->get('fleet_page_enabled', false),
                    FILTER_VALIDATE_BOOLEAN
                ),
            ],
        ]);
    }

    public function vehicleLookup(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => VehicleGroup::withInactive()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function moduleLookup(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => VehicleGroup::withInactive()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(CreateVehicleGroupRequest $request): JsonResponse
    {
        $vg = VehicleGroup::create($request->validated() + ['created_user_id' => $request->user()->id]);
        Cache::forget('sitemap:' . sha1((string) config('app.url')));
        return response()->json(['status' => 'success', 'message' => 'Group created', 'data' => ['group' => new VehicleGroupResource($vg)]], 201);
    }

    public function show(string $vehicleGroup): JsonResponse
    {
        $vehicleGroup = Str::isUuid($vehicleGroup)
            ? VehicleGroup::withInactive()->findOrFail($vehicleGroup)
            : VehicleGroup::where('seo_slug', $vehicleGroup)->firstOrFail();

        $relatedManagementData = [
            'grade' => fn ($query) => $query->withInactive(),
            'make' => fn ($query) => $query->withInactive(),
            'model' => fn ($query) => $query->withInactive(),
            'transmission' => fn ($query) => $query->withInactive(),
            'fuelType' => fn ($query) => $query->withInactive(),
            'category' => fn ($query) => $query->withInactive(),
            'class' => fn ($query) => $query->withInactive(),
        ];
        $vehicleGroup->load($relatedManagementData);

        return response()->json([
            'status' => 'success',
            'data' => [
                'group' => new VehicleGroupResource($vehicleGroup)
            ]
        ]);
    }

    public function seoServiceTypes(): JsonResponse
    {
        $serviceTypeQuery = \App\Models\Service\ServiceType::publicContext()
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('name');
        app(\App\Services\WebsiteSettingsService::class)->scopeVisibleServiceTypes($serviceTypeQuery);
        $serviceTypes = $serviceTypeQuery->get(['id', 'code', 'name', 'slug', 'description']);

        return response()->json(['status' => 'success', 'data' => $serviceTypes]);
    }

    public function update(UpdateVehicleGroupRequest $request, VehicleGroup $vehicleGroup): JsonResponse
    {
        $data = $request->validated();
        if (array_key_exists('service_seo', $data)) {
            $submittedPages = collect($data['service_seo'] ?? []);
            $submittedServiceIds = $submittedPages->pluck('service_type_id')->map(fn ($id) => (string) $id)->all();
            $existingPages = collect($vehicleGroup->service_seo ?? [])->keyBy(fn ($page) => (string) ($page['service_type_id'] ?? ''));
            $submittedPages = $submittedPages->map(function ($page) use ($existingPages) {
                $previous = $existingPages->get((string) ($page['service_type_id'] ?? ''));
                if ($previous) {
                    $previousSlugs = $previous['previous_slugs'] ?? [];
                    if (!empty($previous['slug']) && $previous['slug'] !== ($page['slug'] ?? null)) {
                        $previousSlugs[] = $previous['slug'];
                    }
                    $page['previous_slugs'] = array_values(array_unique(array_filter($previousSlugs)));
                }
                return $page;
            });
            $inactivePages = $existingPages
                ->reject(fn ($page) => in_array((string) ($page['service_type_id'] ?? ''), $submittedServiceIds, true));
            $data['service_seo'] = $submittedPages->concat($inactivePages)->values()->all();
        }

        $vehicleGroup->update($data);
        Cache::forget('sitemap:' . sha1((string) config('app.url')));
        return response()->json([
            'status' => 'success',
            'message' => 'Group updated',
            'data' => [
                'group' => new VehicleGroupResource($vehicleGroup->load([
                    'grade' => fn ($query) => $query->withInactive(),
                    'make' => fn ($query) => $query->withInactive(),
                    'model' => fn ($query) => $query->withInactive(),
                    'transmission' => fn ($query) => $query->withInactive(),
                    'fuelType' => fn ($query) => $query->withInactive(),
                    'category' => fn ($query) => $query->withInactive(),
                    'class' => fn ($query) => $query->withInactive(),
                ]))
            ]
        ]);
    }

    public function moveVehicles(Request $request, VehicleGroup $vehicleGroup): JsonResponse
    {
        $data = $request->validate([
            'vehicle_ids' => ['required', 'array', 'min:1'],
            'vehicle_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('vehicles', 'id')->where('vehicle_group_id', $vehicleGroup->id)],
            'target_vehicle_group_id' => ['required', 'uuid', Rule::notIn([$vehicleGroup->id]), Rule::exists('vehicle_groups', 'id')->where(fn ($query) => $query->whereNull('deleted_at')->where('is_active', true))],
        ]);

        $moved = DB::transaction(fn () => Vehicle::query()
            ->where('vehicle_group_id', $vehicleGroup->id)
            ->whereIn('id', $data['vehicle_ids'])
            ->update([
                'vehicle_group_id' => $data['target_vehicle_group_id'],
                'updated_user_id' => $request->user()->id,
                'updated_at' => now(),
            ]));
        Cache::forget('sitemap:' . sha1((string) config('app.url')));

        return response()->json([
            'status' => 'success',
            'message' => $moved . ' vehicle' . ($moved === 1 ? '' : 's') . ' moved',
            'data' => ['moved_count' => $moved],
        ]);
    }

    public function destroy(VehicleGroup $vehicleGroup): JsonResponse
    {
        $vehicleGroup->delete();
        Cache::forget('sitemap:' . sha1((string) config('app.url')));
        return response()->json(['status' => 'success', 'message' => 'Group deleted']);
    }
}
