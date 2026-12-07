<?php

namespace App\Http\Controllers\Api\Booking;

use App\Http\Controllers\Controller;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingActivity;
use App\Models\Booking\BookingItem;
use App\Models\UserMedia;
use App\Services\BookingLifecycleService;
use App\Services\Sms\SmsAutomationService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

class BookingLifecycleController extends Controller
{
    protected $lifecycleService;

    public function __construct(
        BookingLifecycleService $lifecycleService,
        private SmsAutomationService $smsAutomation,
    ) {
        $this->lifecycleService = $lifecycleService;
    }

    /**
     * Get booking lifecycle summary
     */
    public function getLifecycleSummary(Request $request, string $bookingId): JsonResponse
    {
        try {
            $summary = $this->lifecycleService->getLifecycleSummary(
                $bookingId,
                $request->query('booking_item_id')
            );

            return response()->json([
                'status' => 'success',
                'data' => $summary,
                'message' => 'Lifecycle summary retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting lifecycle summary', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve lifecycle summary'
            ], 500);
        }
    }

    /**
     * Dispatch vehicle for booking
     */
    public function dispatchVehicle(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            // Legacy payload support
            'vehicle_condition_notes' => 'nullable|string',
            'fuel_level' => 'nullable|numeric|min:0|max:100',
            'mileage' => 'nullable|integer|min:0',
            'dispatched_notes' => 'nullable|string',
            'handover_time' => 'nullable|date',
            'handover_location' => 'nullable|string',
            // Current frontend payload support
            'fuel_level_out' => 'nullable|numeric|min:0|max:100',
            'mileage_out' => 'nullable|integer|min:0',
            'vehicle_condition_out' => 'nullable|array',
            'vehicle_condition_out.notes' => 'nullable|string|max:2000',
            'dispatch_notes' => 'nullable|string',
            'change_reason' => 'nullable|string|max:1000',
            'agreements_signed' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'condition' => 'nullable|array',
            'condition.notes' => 'nullable|string|max:2000',
            'allow_repeat_dispatch_for_testing' => 'nullable|boolean',
        ]);

        try {
            DB::beginTransaction();

            $condition = $request->input('condition', $request->input('vehicle_condition_out'));
            if (!$condition && $request->filled('vehicle_condition_notes')) {
                $condition = ['notes' => $request->input('vehicle_condition_notes')];
            }

            $dispatch = $this->lifecycleService->dispatchVehicle(
                $request->booking_id,
                array_merge([
                    'notes' => $request->input('notes', $request->input('dispatch_notes', $request->input('dispatched_notes'))),
                    'fuel_level' => $request->input('fuel_level', $request->input('fuel_level_out')),
                    'mileage' => $request->input('mileage', $request->input('mileage_out')),
                    'condition' => $condition,
                    'agreements_signed' => (bool) $request->boolean('agreements_signed', false),
                    'handover_time' => $request->input('handover_time'),
                    'handover_location' => $request->input('handover_location'),
                    'booking_item_id' => $request->input('booking_item_id'),
                    'allow_repeat_dispatch_for_testing' => $request->boolean('allow_repeat_dispatch_for_testing'),
                ], [
                    'change_reason' => $request->input('change_reason'),
                    'dispatched_by' => Auth::id(),
                ])
            );

            DB::commit();

            $booking = Booking::find($request->input('booking_id'));
            if ($booking) {
                $this->smsAutomation->queueDriverDispatched($booking, $dispatch);
            }

            return response()->json([
                'status' => 'success',
                'data' => $dispatch,
                'message' => 'Vehicle dispatched successfully'
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => collect($e->errors())->flatten()->first() ?: 'Dispatch request is not valid for the current trip state.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error dispatching vehicle', [
                'booking_id' => $request->booking_id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to dispatch vehicle: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Process vehicle return
     */
    public function processReturn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            'return_evidence' => 'sometimes|array|max:10',
            'return_evidence.*.media_id' => ['required_with:return_evidence', 'uuid', 'distinct', Rule::exists('user_media', 'id')->where('user_id', Auth::id())],
            'return_evidence.*.caption' => 'nullable|string|max:255',
            'return_condition_notes' => 'nullable|string',
            'fuel_level' => 'nullable|numeric|min:0|max:100',
            'mileage' => 'nullable|integer|min:0',
            'return_notes' => 'nullable|string',
            'change_reason' => 'nullable|string|max:1000',
            'actual_return_time' => 'nullable|date',
            'actual_start_time' => 'nullable|date',
            'actual_distance' => 'nullable|numeric|min:0',
            'distance_km' => 'nullable|numeric|min:0',
            'waiting_minutes' => 'nullable|integer|min:0',
            'pickup_waiting_minutes' => 'nullable|integer|min:0',
            'hire_waiting_minutes' => 'nullable|integer|min:0',
            'activity_source' => 'nullable|string|in:customer_mobile,driver_mobile,system_return,system_completion',
            'change_reason' => 'nullable|string|max:1000',
            'damages' => 'nullable|array',
            'damages.*.type' => 'required_with:damages|string',
            'damages.*.description' => 'required_with:damages|string',
            'damages.*.severity' => 'required_with:damages|in:minor,moderate,major',
            'charges' => 'nullable|array',
            'charges.*.type' => 'required_with:charges|string',
            'charges.*.amount' => 'required_with:charges|numeric|min:0',
            'charges.*.description' => 'required_with:charges|string',
        ]);

        $returnEvidence = [];
        if (!empty($validated['return_evidence'])) {
            if (empty($validated['booking_item_id'])) {
                return response()->json(['status' => 'error', 'message' => 'Select the trip before attaching return evidence.'], 422);
            }
            $media = UserMedia::query()
                ->where('user_id', Auth::id())
                ->whereIn('id', collect($validated['return_evidence'])->pluck('media_id'))
                ->get()
                ->keyBy('id');
            $expectedPath = 'media/booking-evidence/' . $validated['booking_id'] . '/' . $validated['booking_item_id'];
            foreach ($validated['return_evidence'] as $evidence) {
                $file = $media->get($evidence['media_id']);
                if (!$file || (string) $file->file_path !== $expectedPath || !in_array((string) $file->mime_type, ['image/jpeg', 'image/png', 'image/gif'], true)) {
                    return response()->json(['status' => 'error', 'message' => 'Return evidence must be uploaded by you for this selected trip.'], 422);
                }
                $returnEvidence[] = [
                    'media_id' => (string) $file->id,
                    'name' => $file->original_name,
                    'path' => $file->full_path,
                    'url' => $file->url,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'caption' => $evidence['caption'] ?? null,
                ];
            }
        }

        try {
            DB::beginTransaction();

            $dispatch = $this->lifecycleService->processReturn(
                $request->booking_id,
                array_merge($request->only([
                    'return_condition_notes',
                    'fuel_level',
                    'mileage',
                    'return_notes',
                    'change_reason',
                    'actual_return_time',
                    'actual_start_time',
                    'actual_distance',
                    'distance_km',
                    'waiting_minutes',
                    'pickup_waiting_minutes',
                    'hire_waiting_minutes',
                    'activity_source',
                    'damages',
                    'charges'
                ]), [
                    'notes' => $request->input('return_notes'),
                    'condition' => ($request->filled('return_condition_notes') || $returnEvidence)
                        ? array_filter([
                            'notes' => $request->input('return_condition_notes'),
                            'evidence' => $returnEvidence ?: null,
                        ], static fn ($value) => $value !== null)
                        : null,
                    'booking_item_id' => $request->input('booking_item_id'),
                    'returned_by' => Auth::id()
                ])
            );

            DB::commit();

            return response()->json([
                'status' => 'success',
                'data' => $dispatch,
                'message' => 'Vehicle return processed successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error processing return', [
                'booking_id' => $request->booking_id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $statusCode = $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500;

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to process return: ' . $e->getMessage()
            ], $statusCode);
        }
    }

    public function recordReturnNoShow(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'uuid'],
            'booking_item_id' => ['required', 'uuid'],
            'reason' => ['required', 'in:customer_unreachable,address_incorrect,cancelled_without_notice,other'],
            'notes' => ['required', 'string', 'min:3', 'max:3000'],
        ]);
        $data['notes'] = trim($data['notes']);
        $activity = DB::transaction(function () use ($data, $request) {
            $bookingQuery = Booking::query()->whereKey($data['booking_id'])->whereNull('deleted_at');
            $booking = $bookingQuery->lockForUpdate()->firstOrFail();
            $item = BookingItem::query()->where('booking_id', $booking->id)->whereKey($data['booking_item_id'])->lockForUpdate()->firstOrFail();
            $contract = $this->lifecycleService->getLifecycleContract($booking, (string) $item->id);
            abort_unless(in_array('process_return', $contract['allowed_actions'] ?? [], true), 409, 'This trip is not waiting for a return.');
            abort_unless(!empty($item->to_date), 409, 'This trip has no scheduled return time.');
            $scheduledReturn = CarbonImmutable::parse($item->to_date, 'UTC');
            abort_unless($scheduledReturn->lessThanOrEqualTo(CarbonImmutable::now('UTC')), 409, 'This trip is not yet due for return.');

            return BookingActivity::firstOrCreate(
                ['idempotency_key' => 'return-no-show-'.$item->id.'-'.$scheduledReturn->format('YmdHis')],
                [
                    'booking_id' => $booking->id,
                    'booking_item_id' => $item->id,
                    'event_key' => 'rental_return_no_show',
                    'channel' => 'system',
                    'result_status' => 'follow_up_required',
                    'source' => 'portal',
                    'title' => 'Scheduled return missed',
                    'detail' => $data['notes'],
                    'meta' => ['reason' => $data['reason'], 'actor_user_id' => (string) $request->user()->id, 'scheduled_return_at' => $scheduledReturn->toIso8601String()],
                    'event_at' => now(),
                ]
            );
        });

        return response()->json(['status' => 'success', 'data' => $activity, 'message' => 'Missed return recorded for follow-up.']);
    }

    /**
     * Start QC inspection
     */
    public function startQCInspection(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            'inspector_id' => 'nullable|uuid',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();
            $inspectorId = $request->input('inspector_id') ?: Auth::id();
            if ($request->filled('inspector_id')) {
                $this->lifecycleService->assertAvailableInspector($request->user(), $inspectorId);
            }

            $qc = app(\App\Services\BookingHistoryService::class)->withReasonContext(
                $request->input('change_reason'),
                fn () => $this->lifecycleService->startQCInspection(
                    $request->booking_id,
                    $inspectorId,
                    $request->input('booking_item_id')
                )
            );

            DB::commit();

            return response()->json([
                'status' => 'success',
                'data' => $qc,
                'message' => 'QC inspection started successfully'
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error starting QC inspection', [
                'booking_id' => $request->booking_id,
                'inspector_id' => $request->input('inspector_id'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $statusCode = $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500;

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to start QC inspection: ' . $e->getMessage()
            ], $statusCode);
        }
    }

    /**
     * Complete QC inspection
     */
    public function completeQCInspection(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            'cleanliness_rating' => 'nullable|integer|min:1|max:5',
            'fuel_level' => 'nullable|numeric|min:0|max:100',
            'mileage' => 'nullable|integer|min:0',
            'interior_condition' => 'nullable|array',
            'interior_condition.cleanliness' => 'nullable|in:excellent,good,fair,poor',
            'interior_condition.wear_tear' => 'nullable|in:none,minor,moderate,major',
            'interior_condition.damages' => 'nullable|in:none,minor,moderate,major',
            'exterior_condition' => 'nullable|array',
            'exterior_condition.body_condition' => 'nullable|in:excellent,good,fair,poor',
            'exterior_condition.paint_condition' => 'nullable|in:excellent,good,fair,poor',
            'exterior_condition.tire_condition' => 'nullable|in:excellent,good,fair,poor',
            'mechanical_condition' => 'nullable|array',
            'mechanical_condition.engine' => 'nullable|in:excellent,good,fair,poor',
            'mechanical_condition.brakes' => 'nullable|in:excellent,good,fair,poor',
            'mechanical_condition.transmission' => 'nullable|in:excellent,good,fair,poor',
            'damages_found' => 'nullable|array',
            'damages_found.*.location' => 'required_with:damages_found|string|max:255',
            'damages_found.*.description' => 'required_with:damages_found|string',
            'damages_found.*.severity' => 'required_with:damages_found|in:minor,moderate,major',
            'issues_reported' => 'nullable|array',
            'issues_reported.*.category' => 'required_with:issues_reported|string|max:255',
            'issues_reported.*.description' => 'required_with:issues_reported|string',
            'issues_reported.*.severity' => 'required_with:issues_reported|in:low,medium,high',
            'issues_reported.*.action_required' => 'nullable|string',
            'repair_required' => 'nullable|boolean',
            'estimated_repair_cost' => 'nullable|numeric|min:0',
            'repair_notes' => 'nullable|string',
            'qc_notes' => 'nullable|string',
            'requires_maintenance' => 'nullable|boolean',
            'next_maintenance_due' => 'nullable|date',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $qc = app(\App\Services\BookingHistoryService::class)->withReasonContext(
                $request->input('change_reason'),
                fn () => $this->lifecycleService->completeQCInspection(
                    $request->booking_id,
                    array_merge($request->except(['booking_id', 'booking_item_id']), [
                        'completed_by' => Auth::id()
                    ]),
                    $request->input('booking_item_id')
                )
            );

            DB::commit();

            return response()->json([
                'status' => 'success',
                'data' => $qc,
                'message' => 'QC inspection completed successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error completing QC inspection', [
                'booking_id' => $request->booking_id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $statusCode = $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500;

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to complete QC inspection: ' . $e->getMessage()
            ], $statusCode);
        }
    }

    /**
     * Complete repairs
     */
    public function completeRepairs(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $qc = app(\App\Services\BookingHistoryService::class)->withReasonContext(
                $request->input('change_reason'),
                fn () => $this->lifecycleService->completeRepairs(
                    $request->booking_id,
                    ['completed_by' => Auth::id()],
                    $request->input('booking_item_id')
                )
            );

            DB::commit();

            return response()->json([
                'status' => 'success',
                'data' => $qc,
                'message' => 'Repairs completed successfully'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error completing repairs', [
                'booking_id' => $request->booking_id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $statusCode = $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500;

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to complete repairs: ' . $e->getMessage()
            ], $statusCode);
        }
    }

    public function requestReplacement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'uuid'],
            'booking_item_id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(['customer_request', 'vehicle_breakdown', 'customer_fault', 'accident', 'general'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $summary = $this->lifecycleService->requestReplacement(
                $data['booking_id'], $data['booking_item_id'], $data['reason'], $data['notes'] ?? null
            );
            return response()->json(['status' => 'success', 'data' => $summary, 'message' => 'Replacement request sent to the operations queue.']);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Booking or trip was not found.'], 404);
        }
    }

    public function closeReplacementRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'uuid'],
            'booking_item_id' => ['required', 'uuid'],
            'resolution_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        try {
            $summary = $this->lifecycleService->closeReplacementRequest(
                $data['booking_id'], $data['booking_item_id'], trim($data['resolution_reason'])
            );
            return response()->json(['status' => 'success', 'data' => $summary, 'message' => 'Replacement request closed with a reason.']);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Booking or trip was not found.'], 404);
        }
    }

    /**
     * Complete booking lifecycle
     */
    public function completeBooking(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
            'booking_item_id' => 'nullable|string',
            'actual_start_time' => 'nullable|date',
            'actual_return_time' => 'nullable|date',
            'actual_distance' => 'nullable|numeric|min:0',
            'distance_km' => 'nullable|numeric|min:0',
            'waiting_minutes' => 'nullable|integer|min:0',
            'pickup_waiting_minutes' => 'nullable|integer|min:0',
            'hire_waiting_minutes' => 'nullable|integer|min:0',
            'charges' => 'nullable|array',
            'charges.*.amount' => 'required_with:charges|numeric|min:0',
            'activity_source' => 'nullable|string|in:customer_mobile,driver_mobile,system_return,system_completion',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        try {
            DB::beginTransaction();

            $result = $this->lifecycleService->completeBooking(
                $request->booking_id,
                array_merge($request->only([
                    'actual_start_time',
                    'actual_return_time',
                    'actual_distance',
                    'distance_km',
                    'waiting_minutes',
                    'pickup_waiting_minutes',
                    'hire_waiting_minutes',
                    'charges',
                    'activity_source',
                    'change_reason',
                ]), ['completed_by' => Auth::id()]),
                $request->input('booking_item_id')
            );

            DB::commit();

            $booking = Booking::find($request->input('booking_id'));
            $aggregateCompleted = (string) ($booking?->status ?? '') === 'completed';
            if ($aggregateCompleted) {
                $this->smsAutomation->queueTripEnd($booking, $request->input('booking_item_id'));
            }

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'aggregate_completed' => $aggregateCompleted,
                'message' => $aggregateCompleted
                    ? 'Booking completed successfully'
                    : 'Booking item completed successfully; remaining items are still active'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error completing booking', [
                'booking_id' => $request->booking_id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $statusCode = $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500;

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to complete booking: ' . $e->getMessage()
            ], $statusCode);
        }
    }

    public function completePostTripMaintenance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'uuid'],
            'booking_item_id' => ['nullable', 'uuid'],
            'notes' => ['required', 'string', 'min:3', 'max:3000'],
            'change_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['notes'] = trim($data['notes']);
        if (mb_strlen($data['notes']) < 3) {
            throw ValidationException::withMessages(['notes' => 'Describe the completed work in at least 3 characters.']);
        }

        Booking::query()->whereKey($data['booking_id'])->whereNull('deleted_at')->firstOrFail();

        try {
            $activity = $this->lifecycleService->completePostTripMaintenance(
                $data['booking_id'],
                $data['booking_item_id'] ?? null,
                trim($data['notes']),
                (string) Auth::id(),
                $data['change_reason'] ?? null
            );

            return response()->json([
                'status' => 'success',
                'data' => $activity,
                'message' => 'Maintenance completion recorded.',
            ]);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Error completing post-trip maintenance', [
                'booking_id' => $data['booking_id'],
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);
            return response()->json(['status' => 'error', 'message' => 'Failed to record maintenance completion.'], 500);
        }
    }

    /**
     * Administratively end a hire when normal mobile/lifecycle completion is
     * unavailable. Every manual telemetry field is optional.
     */
    public function forceCompleteBooking(Request $request, string $bookingId): JsonResponse
    {
        $validated = $request->validate([
            'booking_item_id' => 'nullable|string',
            'actual_start_time' => 'nullable|date',
            'actual_return_time' => 'nullable|date',
            'actual_distance' => 'nullable|numeric|min:0',
            'distance_km' => 'nullable|numeric|min:0',
            'waiting_minutes' => 'nullable|integer|min:0',
            'pickup_waiting_minutes' => 'nullable|integer|min:0',
            'hire_waiting_minutes' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:2000',
            'send_customer_sms' => 'nullable|boolean',
            'send_customer_email' => 'nullable|boolean',
            'change_reason' => 'nullable|string|max:1000',
        ]);

        try {
            $sendCustomerSms = (bool) ($validated['send_customer_sms'] ?? false);
            $sendCustomerEmail = (bool) ($validated['send_customer_email'] ?? false);
            $completionData = $validated;
            unset($completionData['send_customer_sms'], $completionData['send_customer_email'], $completionData['booking_item_id']);
            $result = $this->lifecycleService->forceCompleteBooking(
                $bookingId,
                $completionData,
                $validated['booking_item_id'] ?? null
            );
            $aggregateCompleted = (string) $result->status === 'completed';
            if ($aggregateCompleted && $sendCustomerSms) {
                $this->smsAutomation->queueTripEnd($result, $validated['booking_item_id'] ?? null);
            }

            return response()->json([
                'status' => 'success',
                'data' => $result,
                'aggregate_completed' => $aggregateCompleted,
                'customer_sms_requested' => $sendCustomerSms,
                'customer_email_requested' => $sendCustomerEmail,
                'message' => $aggregateCompleted
                    ? 'Hire force ended successfully'
                    : 'Booking item force ended; remaining items are still active',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error force ending hire', [
                'booking_id' => $bookingId,
                'booking_item_id' => $validated['booking_item_id'] ?? null,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to force end hire: ' . $e->getMessage(),
            ], $e instanceof \DomainException || $e instanceof \InvalidArgumentException ? 422 : 500);
        }
    }

    /**
     * Get available inspectors
     */
    public function getAvailableInspectors(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'selected_id' => 'nullable|uuid',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);
        try {
            $inspectors = $this->lifecycleService->getAvailableInspectors($request->user(), $filters);

            return response()->json([
                'status' => 'success',
                'data' => $inspectors,
                'message' => 'Available inspectors retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting available inspectors', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve available inspectors'
            ], 500);
        }
    }

    /**
     * Get ongoing details for a booking
     */
    public function getOngoingDetails(Request $request, string $bookingId): JsonResponse
    {
        try {
            $details = $this->lifecycleService->getOngoingDetails(
                $bookingId,
                $request->query('booking_item_id')
            );

            return response()->json([
                'status' => 'success',
                'data' => $details,
                'message' => $details
                    ? 'Ongoing details retrieved successfully'
                    : 'No ongoing dispatch details are available for the selected booking item'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting ongoing details', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve ongoing details'
            ], 500);
        }
    }

    /**
     * Get dispatch details for a booking
     */
    public function getDispatchDetails(Request $request, string $bookingId): JsonResponse
    {
        try {
            $details = $this->lifecycleService->getDispatchDetails(
                $bookingId,
                $request->query('booking_item_id')
            );

            return response()->json([
                'status' => 'success',
                'data' => $details,
                'message' => $details
                    ? 'Dispatch details retrieved successfully'
                    : 'No dispatch details are available for the selected booking item'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting dispatch details', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve dispatch details'
            ], 500);
        }
    }

    /**
     * Get QC details for a booking
     */
    public function getQCDetails(Request $request, string $bookingId): JsonResponse
    {
        try {
            $details = $this->lifecycleService->getQCDetails(
                $bookingId,
                $request->query('booking_item_id')
            );

            return response()->json([
                'status' => 'success',
                'data' => $details,
                'message' => 'QC details retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting QC details', [
                'booking_id' => $bookingId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve QC details'
            ], 500);
        }
    }

    /**
     * Check vehicle availability with maintenance blocking
     */
    public function checkVehicleAvailability(Request $request): JsonResponse
    {
        $request->validate([
            'vehicle_id' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);

        try {
            $availability = $this->lifecycleService->checkVehicleAvailability(
                $request->vehicle_id,
                $request->start_date,
                $request->end_date
            );

            return response()->json([
                'status' => 'success',
                'data' => $availability,
                'message' => 'Availability checked successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error checking vehicle availability', [
                'vehicle_id' => $request->vehicle_id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to check availability'
            ], 500);
        }
    }

    /**
     * Get vehicles blocked by maintenance
     */
    public function getMaintenanceBlocks(): JsonResponse
    {
        try {
            $blocks = $this->lifecycleService->getMaintenanceBlocks();

            return response()->json([
                'status' => 'success',
                'data' => $blocks,
                'message' => 'Maintenance blocks retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error getting maintenance blocks', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to retrieve maintenance blocks'
            ], 500);
        }
    }

    /**
     * Trigger availability pool update after QC completion
     */
    public function updateAvailabilityPool(Request $request): JsonResponse
    {
        $request->validate([
            'booking_id' => 'required|string',
        ]);

        try {
            $poolUpdate = $this->lifecycleService->updateAvailabilityPool($request->booking_id);

            return response()->json([
                'status' => 'success',
                'data' => $poolUpdate,
                'message' => 'Availability pool updated successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating availability pool', [
                'booking_id' => $request->booking_id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update availability pool'
            ], 500);
        }
    }
}
