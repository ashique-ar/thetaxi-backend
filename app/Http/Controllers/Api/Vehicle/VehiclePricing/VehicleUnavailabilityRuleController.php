<?php

namespace App\Http\Controllers\Api\Vehicle\VehiclePricing;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\VehiclePricing\VehicleUnavailabilityRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VehicleUnavailabilityRuleController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:price-adjustments.view')->only('index');
        $this->middleware('permission:price-adjustments.create')->only('store');
        $this->middleware('permission:price-adjustments.edit')->only('update', 'toggleStatus');
        $this->middleware('permission:price-adjustments.delete')->only('destroy');
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => VehicleUnavailabilityRule::withInactive()->latest()->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['created_user_id'] = auth()->id();
        return response()->json(['data' => VehicleUnavailabilityRule::create($data)], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $rule = VehicleUnavailabilityRule::withInactive()->findOrFail($id);
        $data = $this->validated($request);
        $data['updated_user_id'] = auth()->id();
        $rule->update($data);
        return response()->json(['data' => $rule->refresh()]);
    }

    public function toggleStatus(string $id): JsonResponse
    {
        $rule = VehicleUnavailabilityRule::withInactive()->findOrFail($id);
        $rule->update(['is_active' => !$rule->is_active, 'updated_user_id' => auth()->id()]);
        return response()->json(['data' => $rule->refresh()]);
    }

    public function destroy(string $id): JsonResponse
    {
        VehicleUnavailabilityRule::withInactive()->findOrFail($id)->delete();
        return response()->json(['message' => 'Availability rule deleted']);
    }

    private function validated(Request $request): array
    {
        return Validator::make($request->all(), [
            'service_type_ids' => 'nullable|array',
            'service_type_ids.*' => 'uuid|distinct|exists:service_types,id',
            'vehicle_group_ids' => 'nullable|array',
            'vehicle_group_ids.*' => 'uuid|distinct|exists:vehicle_groups,id',
            'applicable_contexts' => 'required|array|min:1',
            'applicable_contexts.*' => 'required|string|in:portal,public,corporate|distinct',
            'valid_from' => 'required|date_format:Y-m-d',
            'valid_to' => 'required|date_format:Y-m-d|after_or_equal:valid_from',
            'action' => 'required|in:hide,quotation',
            'is_active' => 'boolean',
        ])->validate();
    }
}
