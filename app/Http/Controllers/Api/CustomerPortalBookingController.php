<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Booking\BookingFlowController;
use App\Models\Customer;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingActivity;
use App\Models\Invoice;
use App\Services\UserContextService;
use App\Services\WebsiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerPortalBookingController extends BookingFlowController
{
    public function claimChangeRequest(Request $request, string $activityId): JsonResponse
    {
        $activity = DB::transaction(function () use ($activityId, $request): BookingActivity {
            $activity = BookingActivity::query()->whereKey($activityId)
                ->where('event_key', 'customer_booking_change_requested')->lockForUpdate()->firstOrFail();
            abort_if($activity->result_status !== 'pending_review', 409, 'Only pending requests can be claimed.');
            $meta = (array) $activity->meta;
            $ownerId = $meta['assigned_user_id'] ?? null;
            abort_if($ownerId && $ownerId !== (string) $request->user()->id, 409, 'This request is already assigned to another staff member.');
            $meta['assigned_user_id'] = (string) $request->user()->id;
            $meta['assigned_at'] = now()->toIso8601String();
            $meta['due_at'] = now()->addHours(24)->toIso8601String();
            $activity->forceFill(['meta' => $meta])->save();
            return $activity;
        });
        return response()->json(['status' => 'success', 'data' => [
            'id' => (string) $activity->id,
            'assigned_user_id' => data_get($activity->meta, 'assigned_user_id'),
            'due_at' => data_get($activity->meta, 'due_at'),
        ]]);
    }

    public function customerInvoices(Request $request, string $id): JsonResponse
    {
        $customer = $this->activeCustomer($request);
        $booking = Booking::query()->whereKey($id)->where('customer_id', $customer->id)
            ->where('is_corporate_booking', false)->firstOrFail();
        $invoices = Invoice::query()->where('booking_id', $booking->id)->where('customer_id', $customer->id)
            ->latest('issue_date')->get(['id', 'invoice_number', 'currency', 'total_amount', 'status', 'issue_date', 'due_date', 'pdf_path']);
        return response()->json(['status' => 'success', 'data' => $invoices->map(fn (Invoice $invoice): array => [
            'id' => (string) $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'currency' => $invoice->currency,
            'total' => (float) $invoice->total_amount,
            'status' => $invoice->status,
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'download_available' => filled($invoice->pdf_path),
        ])->values()]);
    }

    public function downloadCustomerInvoice(Request $request, string $bookingId, string $invoiceId)
    {
        $customer = $this->activeCustomer($request);
        $booking = Booking::query()->whereKey($bookingId)->where('customer_id', $customer->id)
            ->where('is_corporate_booking', false)->firstOrFail();
        $invoice = Invoice::query()->whereKey($invoiceId)->where('booking_id', $booking->id)
            ->where('customer_id', $customer->id)->firstOrFail();
        abort_unless($invoice->pdf_path && \Illuminate\Support\Facades\Storage::disk($invoice->pdf_disk ?: config('filesystems.default'))->exists($invoice->pdf_path), 404, 'Invoice file is not available.');
        return \Illuminate\Support\Facades\Storage::disk($invoice->pdf_disk ?: config('filesystems.default'))->download($invoice->pdf_path, $invoice->invoice_number.'.pdf');
    }

    public function decideChangeRequest(Request $request, string $activityId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,declined'],
            'note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $activity = DB::transaction(function () use ($activityId, $data, $request): BookingActivity {
            $activity = BookingActivity::query()->whereKey($activityId)
                ->where('event_key', 'customer_booking_change_requested')->lockForUpdate()->firstOrFail();
            abort_if($activity->result_status !== 'pending_review', 409, 'This request has already been reviewed.');
            $meta = (array) $activity->meta;
            $meta['staff_decision'] = $data['decision'];
            $meta['staff_note'] = $data['note'];
            $meta['decided_by'] = (string) $request->user()->id;
            $meta['decided_at'] = now()->toIso8601String();
            $activity->forceFill([
                'result_status' => $data['decision'],
                'meta' => $meta,
            ])->save();
            return $activity;
        });
        return response()->json(['status' => 'success', 'data' => ['id' => (string) $activity->id, 'status' => $activity->result_status]]);
    }

    public function changeRequests(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $requests = BookingActivity::query()
            ->with('booking:id,booking_number')
            ->where('event_key', 'customer_booking_change_requested')
            ->latest('event_at')
            ->paginate($data['per_page'] ?? 50);

        return response()->json(['status' => 'success', 'data' => [
            'items' => $requests->getCollection()->map(fn (BookingActivity $activity): array => [
                'id' => (string) $activity->id,
                'booking_id' => (string) $activity->booking_id,
                'booking_number' => $activity->booking?->booking_number,
                'title' => $activity->title,
                'reason' => $activity->detail,
                'status' => $activity->result_status,
                'staff_note' => data_get($activity->meta, 'staff_note'),
                'assigned_user_id' => data_get($activity->meta, 'assigned_user_id'),
                'due_at' => data_get($activity->meta, 'due_at'),
                'request_type' => data_get($activity->meta, 'request_type'),
                'requested_date' => data_get($activity->meta, 'requested_date'),
                'requested_time' => data_get($activity->meta, 'requested_time'),
                'submitted_at' => $activity->event_at?->toIso8601String(),
            ])->values(),
            'total' => $requests->total(),
            'current_page' => $requests->currentPage(),
            'last_page' => $requests->lastPage(),
        ]]);
    }

    public function requestChange(Request $request, string $id): JsonResponse
    {
        $customer = $this->activeCustomer($request);
        $booking = Booking::query()->whereKey($id)->where('customer_id', $customer->id)
            ->where('is_corporate_booking', false)->firstOrFail();
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'requested_date' => ['nullable', 'date', 'after_or_equal:today'],
            'requested_time' => ['nullable', 'date_format:H:i'],
            'request_type' => ['required', 'in:change,cancel'],
        ]);
        abort_if(in_array(strtolower((string) $booking->status), ['completed', 'cancelled', 'canceled', 'rejected'], true), 422, 'This booking can no longer be changed.');
        $key = 'customer-change-request:'.$booking->id.':'.$request->user()->id.':'.hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $activity = BookingActivity::query()->where('idempotency_key', $key)->first();
        if (!$activity) {
            $activity = BookingActivity::create([
                'booking_id' => $booking->id,
                'event_key' => 'customer_booking_change_requested',
                'channel' => 'portal',
                'result_status' => 'pending_review',
                'source' => 'customer_portal',
                'title' => $data['request_type'] === 'cancel' ? 'Customer requested cancellation' : 'Customer requested booking change',
                'detail' => $data['reason'],
                'idempotency_key' => $key,
                'meta' => ['request_type' => $data['request_type'], 'requested_date' => $data['requested_date'] ?? null, 'requested_time' => $data['requested_time'] ?? null, 'customer_id' => (string) $customer->id],
                'event_at' => now(),
            ]);
        }
        return response()->json(['status' => 'success', 'message' => 'Your request was sent to our team for review.', 'data' => ['id' => (string) $activity->id, 'status' => $activity->result_status]], 202);
    }

    /** Read-only, owner-scoped request list. */
    public function index(Request $request): JsonResponse
    {
        $customer = $this->activeCustomer($request);
        $bookings = Booking::query()
            ->where('customer_id', $customer->id)
            ->where('is_corporate_booking', false)
            ->with([
                'bookingItems' => fn($query) => $query->select([
                    'id',
                    'booking_id',
                    'status',
                    'from_date',
                    'from_time',
                    'to_date',
                    'to_time',
                    'pickup_location',
                    'dropoff_location',
                    'currency',
                    'metadata',
                ]),
            ])
            ->select(['id', 'customer_id', 'booking_number', 'status', 'approval_status', 'created_at', 'currency', 'total_estimated', 'amount_to_pay', 'payment_collection_status', 'payment_status'])
            ->latest('created_at')
            ->paginate(min(25, max(1, (int) $request->integer('per_page', 10))));

        return response()->json([
            'status' => 'success',
            'data' => $bookings->getCollection()->map(fn(Booking $booking) => $this->requestSummary($booking))->values(),
            'pagination' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    /** Read-only detail; a foreign ID has the same 404 outcome as an unknown ID. */
    public function show(Request $request, string $id): JsonResponse
    {
        $customer = $this->activeCustomer($request);
        $booking = Booking::query()
            ->whereKey($id)
            ->where('customer_id', $customer->id)
            ->where('is_corporate_booking', false)
            ->with([
                'bookingItems' => fn($query) => $query->select([
                    'id',
                    'booking_id',
                    'status',
                    'from_date',
                    'from_time',
                    'to_date',
                    'to_time',
                    'pickup_location',
                    'dropoff_location',
                    'currency',
                    'metadata',
                ]),
                'paymentReceipts' => fn ($query) => $query->select(['id', 'booking_id', 'source_amount', 'source_currency', 'amount', 'payment_method', 'payment_purpose', 'reference', 'received_at', 'finality_status', 'refunded_amount'])->orderByDesc('received_at'),
            ])
            ->select(['id', 'customer_id', 'booking_number', 'status', 'approval_status', 'created_at', 'currency', 'total_estimated', 'amount_to_pay', 'payment_collection_status', 'payment_status'])
            ->firstOrFail();

        return response()->json(['status' => 'success', 'data' => $this->requestSummary($booking)]);
    }

    private function requestSummary(Booking $booking): array
    {
        $status = strtolower((string) $booking->status);
        $approval = strtolower((string) $booking->approval_status);
        $progress = match (true) {
            in_array($status, ['cancelled', 'canceled', 'booking_cancelled', 'inquiry_cancelled', 'inquiry_canceled'], true) => 'Cancelled',
            in_array($status, ['rejected', 'booking_rejected'], true) => 'Rejected',
            $status === 'completed' => 'Completed',
            $approval === 'rejected' => 'Rejected',
            in_array($status, ['confirmed', 'approved'], true) || $approval === 'approved' => 'Confirmed',
            $approval === 'pending' || in_array($status, ['pending_approval', 'under_review'], true) => 'Under review',
            default => 'Received',
        };

        $latestChangeRequest = BookingActivity::query()
            ->where('booking_id', $booking->id)
            ->where('event_key', 'customer_booking_change_requested')
            ->latest('event_at')
            ->first(['result_status', 'title', 'event_at']);
        $ledgerSummary = $booking->relationLoaded('paymentReceipts')
            ? app(\App\Services\BookingPaymentLedgerService::class)->summary($booking)
            : null;

        return [
            'id' => (string) $booking->id,
            'reference' => $booking->booking_number ?: (string) $booking->id,
            'submitted_at' => $booking->created_at?->toIso8601String(),
            'request_status' => $progress,
            'payment' => [
                'status' => $this->customerPaymentStatus((string) ($ledgerSummary['payment_status'] ?? $booking->payment_collection_status ?: $booking->payment_status ?: 'pending')),
                'currency' => $ledgerSummary['currency'] ?? $booking->currency,
                'total' => (float) ($ledgerSummary['total_amount'] ?? $ledgerSummary['total'] ?? $booking->total_actual ?? $booking->total_estimated ?? 0),
                'paid' => (float) ($ledgerSummary['paid_amount'] ?? 0),
                'balance_due' => (float) ($ledgerSummary['due_amount'] ?? $booking->amount_to_pay ?? 0),
            ],
            'latest_change_request' => $latestChangeRequest ? [
                'status' => (string) $latestChangeRequest->result_status,
                'title' => (string) $latestChangeRequest->title,
                'submitted_at' => $latestChangeRequest->event_at?->toIso8601String(),
            ] : null,
            'receipts' => $booking->relationLoaded('paymentReceipts')
                ? $booking->paymentReceipts->map(fn ($receipt): array => [
                    'id' => (string) $receipt->id,
                    'amount' => (float) ($receipt->source_amount ?? $receipt->amount ?? 0),
                    'currency' => $receipt->source_currency ?: $booking->currency,
                    'method' => (string) $receipt->payment_method,
                    'purpose' => (string) $receipt->payment_purpose,
                    'reference' => $receipt->reference,
                    'received_at' => $receipt->received_at?->toIso8601String(),
                    'status' => (string) $receipt->finality_status,
                    'refunded_amount' => (float) ($receipt->refunded_amount ?? 0),
                ])->values()->all()
                : [],
            'trips' => $booking->bookingItems->map(fn($item) => [
                'id' => (string) $item->id,
                'status' => $this->customerTripStatus($item->status),
                'pickup' => $this->locationLabel($item->pickup_location),
                'destination' => $this->locationLabel($item->dropoff_location),
                'from_date' => $item->from_date,
                'from_time' => $item->from_time,
                'to_date' => $item->to_date,
                'to_time' => $item->to_time,
                'tour_vehicle_class' => filled(data_get($item->metadata, 'tour_itinerary_id'))
                    ? data_get($item->metadata, 'pricing_snapshot.tour_pricing_lock.purchased_class.name') : null,
                'tour_quote_amount' => filled(data_get($item->metadata, 'tour_itinerary_id'))
                    ? data_get($item->metadata, 'pricing_snapshot.total_amount') : null,
                'tour_quote_currency' => filled(data_get($item->metadata, 'tour_itinerary_id'))
                    ? (data_get($item->metadata, 'pricing_snapshot.currency') ?: $item->currency) : null,
                'tour_child_seat_count' => filled(data_get($item->metadata, 'tour_itinerary_id'))
                    ? (int) data_get($item->metadata, 'tour_child_seat_count', 0) : null,
                'tour_days' => $this->tourDays($item->metadata),
                'tour_activity_note' => $this->tourActivityNote($item->metadata),
            ])->values()->all(),
            'support_hint' => 'Contact the support team and quote this reference for help with your request.',
        ];
    }

    private function tourDays(?array $metadata): ?array
    {
        $days = data_get($metadata, 'tour_days_snapshot');
        if (!is_array($days))
            return null;

        return collect($days)->map(fn($day) => [
            'day_number' => (int) ($day['day_number'] ?? 0),
            'service_date' => $day['service_date'] ?? null,
            'start_time' => isset($day['start_time']) ? substr((string) $day['start_time'], 0, 5) : null,
            'start' => $this->locationLabel($day['start_location'] ?? null),
            'end' => $this->locationLabel($day['end_location'] ?? null),
            'stops' => collect($day['stops'] ?? [])->map(fn($stop) => [
                'kind' => $stop['kind'] ?? null,
                'name' => $stop['name'] ?? null,
                'visit_duration_minutes' => isset($stop['visit_duration_minutes']) ? (int) $stop['visit_duration_minutes'] : null,
                'estimated_arrival' => $stop['estimated_arrival'] ?? null,
                'opens_at' => $stop['opens_at'] ?? null,
                'closes_at' => $stop['closes_at'] ?? null,
            ])->values()->all(),
        ])->values()->all();
    }

    private function tourActivityNote(?array $metadata): ?string
    {
        $hasActivityVisit = collect(data_get($metadata, 'tour_days_snapshot', []))
            ->contains(fn($day) => collect($day['stops'] ?? [])->contains(fn($stop) => ($stop['kind'] ?? null) === 'activity'));
        if (!$hasActivityVisit) {
            return null;
        }

        return data_get($metadata, 'activity_entry_note')
            ?: 'Activity visits are included in your route only. Tickets, entry fees and activity reservations are not included. Please arrange these separately. Activity booking will be introduced in a future release.';
    }

    private function customerTripStatus(?string $status): ?string
    {
        return match (strtolower(trim((string) $status))) {
            'cancelled', 'canceled', 'booking_cancelled', 'inquiry_cancelled' => 'Cancelled',
            'rejected', 'booking_rejected' => 'Rejected',
            'completed' => 'Completed',
            'confirmed', 'approved', 'booking_confirmed', 'booking_approved' => 'Confirmed',
            'pending_approval', 'booking_requires_approval' => 'Under review',
            'allocation_pending', 'allocation_conflicts' => 'Vehicle and driver being arranged',
            'allocation_assigned', 'allocation_approved' => 'Vehicle and driver assigned',
            'dispatch_ready' => 'Preparing trip',
            'dispatch_out', 'dispatched' => 'Vehicle dispatched',
            'ongoing_active', 'in_progress' => 'In progress',
            'ongoing_replacement_needed' => 'Replacement being arranged',
            'ongoing_breakdown' => 'Breakdown support in progress',
            'return_scheduled', 'return_overdue', 'return_late', 'ongoing_active' => 'In progress',
            'return_completed', 'returned', 'qc_pending', 'qc_in_progress', 'qc_issues_found',
            'qc_repair_needed', 'qc_completed', 'completion_pending' => 'Trip ended',
            default => null,
        };
    }

    private function customerPaymentStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'paid', 'completed', 'online_paid', 'driver_collected', 'collected' => 'Paid',
            'partially_paid', 'partial', 'partially_collected' => 'Partially paid',
            'failed', 'declined' => 'Payment failed',
            'refunded', 'partially_refunded' => 'Refund recorded',
            default => 'Pending',
        };
    }

    private function locationLabel(mixed $value): ?string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }
        if (is_array($value)) {
            foreach (['address', 'formatted_address', 'label', 'name', 'description'] as $key) {
                if (is_string($value[$key] ?? null) && trim($value[$key]) !== '')
                    return trim($value[$key]);
            }
            return null;
        }
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function activeCustomer(Request $request): Customer
    {
        $user = $request->user();
        abort_unless($user, 403, 'An active customer profile is required.');
        $activeContext = app(UserContextService::class)->resolveActiveContextFromRequest($user, $request);
        abort_unless(
            $activeContext && ($activeContext['portal_profile'] ?? null) === 'customer',
            403,
            'An active customer profile is required.'
        );
        abort_if(
            $request->header('X-Active-Context-Id') &&
            $request->header('X-Active-Context-Id') !== (string) $activeContext['id'],
            403,
            'The selected customer context is unavailable.'
        );
        abort_if(
            $request->header('X-Active-Context-Type') &&
            $request->header('X-Active-Context-Type') !== 'customer',
            403,
            'A customer context is required.'
        );
        abort_if(
            $request->header('X-Active-Portal-Profile') &&
            $request->header('X-Active-Portal-Profile') !== 'customer',
            403,
            'A customer profile is required.'
        );
        $context = $user->contexts()->whereKey($activeContext['id'])
            ->where('context_type', 'customer')->where('is_active', true)->first();
        $customer = $context?->context_id
            ? Customer::query()->whereKey($context->context_id)->first()
            : null;
        abort_unless($customer && $this->customerPortalOwns((string) $user->id, $customer), 403, 'An active customer profile is required.');
        return $customer;
    }

    /**
     * Create a customer-owned booking request for staff review.
     *
     * Customer identity and confirmation state are server-controlled. This
     * endpoint intentionally provides no customer payment, draft, or quote
     * actions while those capabilities remain undefined.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $activeContext = $user
            ? app(UserContextService::class)->resolveActiveContextFromRequest($user, $request)
            : null;
        $customerContext = $activeContext && ($activeContext['portal_profile'] ?? null) === 'customer'
            ? $user->contexts()
                ->whereKey($activeContext['id'])
                ->where('context_type', 'customer')
                ->where('is_active', true)
                ->first()
            : null;

        $customer = $customerContext && $customerContext->context_id
            ? Customer::query()
                ->whereKey($customerContext->context_id)
                ->first()
            : null;

        abort_unless($customer && $this->customerPortalOwns((string) $user->id, $customer), 403, 'An active customer profile is required.');

        $payload = $request->except([
            'customer_id',
            'corporate_account_id',
            'corporate_employee_id',
            'corporate_department_id',
            'corporate_division_id',
            'employee_id',
            'booking_party_mode',
            'corporate_contact',
            'payment_collection_method',
            'payment_responsibility',
            'booking_id',
            'session_id',
            'defer_confirmation',
            'send_confirmation_sms',
            'send_confirmation_emails',
            'notify_internal_team',
            'applied_discounts',
            'discounts',
            'override_reasons',
            'approval_reason',
            'preserve_custom_pricing',
            'preserve_custom_addon_prices',
            'force_recalculation',
            'vehicles',
            'drivers',
            'vehicle_driver_assignments',
            'vehicle_id',
            'driver_id',
            'specific_vehicle_id',
            'specific_driver_id',
        ]);

        $payload['customer_id'] = (string) $customer->id;
        $payload['is_corporate_booking'] = false;
        $payload['payment_responsibility'] = 'customer';
        $payload['defer_confirmation'] = true;
        $payload['send_confirmation_sms'] = false;
        $payload['send_confirmation_emails'] = false;
        $payload['notify_internal_team'] = false;

        $validator = Validator::make($payload, []);
        app(WebsiteSettingsService::class)->validatePortalBookingAdvance(
            $validator,
            $payload,
            'customer_portal_booking_advance_hours'
        );
        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'The selected pickup time is too soon.',
                'errors' => $validator->errors(),
            ], 422);
        }

        if (is_array($payload['booking_items'] ?? null)) {
            foreach ($payload['booking_items'] as &$item) {
                if (!is_array($item)) {
                    continue;
                }
                unset(
                    $item['id'],
                    $item['final_price'],
                    $item['total_price'],
                    $item['price_override_amount'],
                    $item['price_adjustment_reason'],
                    $item['vehicles'],
                    $item['drivers'],
                    $item['vehicle_driver_assignments'],
                    $item['vehicle_id'],
                    $item['driver_id']
                );
                if (is_array($item['selected_addons'] ?? null)) {
                    foreach ($item['selected_addons'] as &$addon) {
                        if (is_array($addon)) {
                            unset($addon['custom_price'], $addon['total_price']);
                        }
                    }
                    unset($addon);
                }
            }
            unset($item);
        }
        unset($payload['variable_customizations']);
        $payload = $this->stripPriceOverrideInputs($payload);

        $request->replace($payload);
        $response = parent::confirmBooking($request);
        $body = $response->getData(true);
        $body['message'] = 'Your booking request was received and is awaiting confirmation.';
        $body['requires_confirmation'] = true;
        $booking = $body['data'] ?? [];
        $body['data'] = [
            'id' => $booking['id'] ?? null,
            'booking_number' => $booking['booking_number'] ?? null,
            'status' => $booking['status'] ?? 'pending',
        ];

        return response()->json($body, $response->getStatusCode());
    }

    private function customerPortalOwns(string $userId, Customer $customer): bool
    {
        return (string) $customer->user_id === $userId || DB::table('customer_user_aliases')
            ->where('user_id', $userId)->where('customer_id', $customer->id)->exists();
    }

    private function stripPriceOverrideInputs(array $values): array
    {
        $blockedKeys = [
            'custom_price',
            'final_price',
            'total_price',
            'price_override_amount',
            'price_adjustment_reason',
            'custom_rate',
            'is_custom_price',
        ];

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), $blockedKeys, true)) {
                unset($values[$key]);
                continue;
            }

            if (is_array($value)) {
                $values[$key] = $this->stripPriceOverrideInputs($value);
            }
        }

        return $values;
    }
}
