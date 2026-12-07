<?php

namespace App\Http\Controllers\Api\Vehicle;

use App\Http\Controllers\Controller;
use App\Models\Vehicle\VehicleGatePass;
use App\Services\VehicleGatePassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VehicleGatePassController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(VehicleGatePassService::enabled('feature_gate_pass_enabled'), 404);
        $query = VehicleGatePass::query()->with(['vehicle:id,title,registration_no,license_plate', 'requester:id,first_name,last_name', 'events.actor:id,first_name,last_name', 'attachments'])->latest();
        foreach (['status', 'vehicle_id', 'booking_id', 'booking_item_id'] as $filter) {
            if ($request->filled($filter)) $query->where($filter, $request->input($filter));
        }
        if ($request->boolean('overdue')) $query->where('status', 'departed')->where('expected_return_at', '<', now());
        return response()->json(['status' => 'success', 'data' => $query->paginate(min(100, max(1, $request->integer('per_page', 25))))]);
    }

    public function store(Request $request, VehicleGatePassService $service): JsonResponse
    {
        abort_unless(VehicleGatePassService::enabled('feature_gate_pass_enabled'), 404);
        $data = $request->validate([
            'vehicle_id' => ['required', 'uuid', 'exists:vehicles,id'],
            'booking_id' => ['nullable', 'uuid', 'exists:bookings,id'],
            'booking_item_id' => ['nullable', 'uuid', 'exists:booking_items,id'],
            'reason_type' => ['required', Rule::in(['booking', 'maintenance', 'fuel', 'inspection', 'transfer', 'staff_use', 'emergency', 'other'])],
            'destination' => ['required', 'string', 'max:255'], 'purpose' => ['required', 'string', 'max:2000'],
            'driver_name' => ['required', 'string', 'max:255'], 'driver_contact' => ['nullable', 'string', 'max:100'],
            'expected_departure_at' => ['required', 'date', 'after_or_equal:now'], 'expected_return_at' => ['required', 'date', 'after:expected_departure_at'],
        ]);
        $pass = $service->create($data, (string) $request->user()->id);
        return response()->json(['status' => 'success', 'data' => $pass], 201);
    }

    public function show(VehicleGatePass $gatePass): JsonResponse
    {
        abort_unless(VehicleGatePassService::enabled('feature_gate_pass_enabled'), 404);
        return response()->json(['status' => 'success', 'data' => $gatePass->load(['vehicle', 'requester', 'events.actor:id,first_name,last_name', 'attachments'])]);
    }

    public function uploadAttachment(Request $request, VehicleGatePass $gatePass): JsonResponse
    {
        abort_unless(VehicleGatePassService::enabled('feature_gate_pass_enabled'), 404);
        abort_unless(in_array($gatePass->status, VehicleGatePass::ACTIVE_STATUSES, true), 409, 'Attachments can only be added to an open gate pass.');
        $data = $request->validate(['file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $file = $data['file'];
        $disk = config('filesystems.default');
        $path = $file->store("vehicle-gate-passes/{$gatePass->id}", $disk);
        try {
            $attachment = DB::transaction(function () use ($gatePass, $request, $disk, $path, $file) {
                $attachment = $gatePass->attachments()->create([
                    'disk' => $disk, 'path' => $path,
                    'file_name' => basename($file->getClientOriginalName()),
                    'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);
                $gatePass->events()->create(['actor_id' => $request->user()->id, 'event_type' => 'attachment_added', 'from_status' => $gatePass->status, 'to_status' => $gatePass->status, 'details' => ['file_name' => $attachment->file_name]]);
                return $attachment;
            });
        } catch (\Throwable $error) {
            Storage::disk($disk)->delete($path);
            throw $error;
        }
        return response()->json(['status' => 'success', 'data' => $attachment], 201);
    }

    public function action(Request $request, VehicleGatePass $gatePass, string $action, VehicleGatePassService $service): JsonResponse
    {
        abort_unless(VehicleGatePassService::enabled('feature_gate_pass_enabled'), 404);
        $rules = match ($action) {
            'approve' => ['note' => ['nullable', 'string', 'max:2000']],
            'reject' => ['note' => ['required', 'string', 'max:2000']],
            'depart', 'return' => ['odometer' => ['nullable', 'integer', 'min:0'], 'condition' => ['nullable', 'array'], 'condition.notes' => ['nullable', 'string', 'max:2000'], 'condition.damage' => ['nullable', 'boolean'], 'has_exception' => ['sometimes', 'boolean'], 'note' => ['required_if:has_exception,true', 'nullable', 'string', 'max:2000']],
            'exception', 'resolve' => ['note' => ['required', 'string', 'max:2000']],
            'cancel' => ['note' => ['nullable', 'string', 'max:2000']],
            default => abort(404),
        };
        $data = $request->validate($rules);
        $photoRequired = VehicleGatePassService::enabled('gate_pass_photo_required_for_exceptions');
        if ($photoRequired && (($action === 'exception') || ($action === 'return' && ($data['has_exception'] ?? false))) && !$gatePass->attachments()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['attachments' => 'Add at least one photo before reporting a return exception.']);
        }
        $pass = $service->transition($gatePass, $action, $data, (string) $request->user()->id);
        return response()->json(['status' => 'success', 'data' => $pass->load('attachments')]);
    }
}
