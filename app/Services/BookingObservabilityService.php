<?php

namespace App\Services;

use App\Models\Activity as ActivityLog;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingDispatch;
use App\Models\Booking\BookingPaymentReceipt;
use App\Models\Booking\BookingActivity;
use App\Models\Booking\BookingHistoryEvent;
use App\Models\Booking\BookingStatus;
use App\Models\Vehicle\VehicleAssignment;
use App\Models\User;
use App\Models\Sms\SmsMessage;
use App\Models\AuditLog;
use App\Models\Driver\RoutePoint;
use App\Models\Driver\DriverSession;
use App\Models\Driver\DriverTrackingIncident;
use App\Models\DriverAssignment;
use App\Models\Finance\FinancialAuditEvent;
use App\Models\Invoice;
use App\Services\Driver\RouteEvidenceService;
use App\Services\PermissionEvaluator;
use App\Services\Sales\SalesAccessScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class BookingObservabilityService
{
    public function __construct(
        private readonly RouteEvidenceService $routeEvidence,
        private readonly SalesAccessScope $salesAccessScope,
    ) {}

    private function historyEntityIdComparison(string $historyId, string $sourceId): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return $historyId . ' = ' . $sourceId . '::text';
        }

        return "CAST($historyId AS CHAR(100)) = CAST($sourceId AS CHAR(100))";
    }

    public function trace(Booking $booking, ?string $bookingItemId, ?string $cursor = null, int $limit = 50, string $filter = 'all', array $filters = []): array
    {
        $decodedCursor = $cursor ? $this->decodeCursor($cursor) : null;
        $query = AuditLog::query()
            ->with('user:id,first_name,last_name')
            ->where(function ($scope) use ($booking, $bookingItemId) {
                $scope->where(function ($bookingEvents) use ($booking, $bookingItemId) {
                    $bookingEvents->where('entity', 'Booking')
                        ->where('entity_id', $booking->id);
                    if ($bookingItemId) {
                        $bookingEvents->where(function ($itemScope) use ($bookingItemId) {
                            $itemScope->whereNull('details->booking_item_id')
                                ->orWhere('details->booking_item_id', $bookingItemId);
                        });
                    }
                });
                if ($bookingItemId) {
                    $scope->orWhere(function ($itemEvents) use ($bookingItemId) {
                        $itemEvents->where('entity', 'BookingItem')
                            ->where('entity_id', $bookingItemId);
                    });
                }
            });

        $query->when($filters['actor_id'] ?? null, fn ($scope, $value) => $scope->where('user_id', $value))
            ->when($filters['entity_type'] ?? null, fn ($scope, $value) => $scope->where('entity', $value))
            ->when($filters['entity_id'] ?? null, fn ($scope, $value) => $scope->where('entity_id', $value))
            ->when($filters['event_type'] ?? null, fn ($scope, $value) => $scope->where('action', $value));
        $this->applyTraceDateFilters($query, 'timestamp', $filters);

        $logs = $query->orderByDesc('timestamp')->orderByDesc('id')->get();
        $events = $logs->map(fn(AuditLog $log): array => $this->mapAuditEvent($booking, $log));

        $user = request()->user();
        $canViewSalesDecisions = $user && $this->salesAccessScope->hasPermission($user, 'sales.commission-decisions.view');
        $salesDecisionProfileIds = $canViewSalesDecisions
            ? $this->salesAccessScope->profileIds($user, 'sales.commission-decisions.view-all', 'sales.commission-decisions.view-team')
            : [];
        $canViewSalesAttributions = $user && $this->salesAccessScope->hasPermission($user, 'sales.attributions.view');
        $salesAttributionProfileIds = $canViewSalesAttributions
            ? $this->salesAccessScope->profileIds($user, 'sales.attributions.view-all', 'sales.attributions.view-team')
            : [];
        $canViewSalesCrm = $user && $this->salesAccessScope->hasPermission($user, 'sales.crm.view');
        $salesCrmProfileIds = $canViewSalesCrm
            ? $this->salesAccessScope->profileIds($user, 'sales.crm.view-all', 'sales.crm.view-team')
            : [];

        $historyQuery = BookingHistoryEvent::query()->where('booking_id', $booking->id);
        foreach ([
            'SalesCommissionDecision' => ['sales_commission_decisions', ['beneficiary_sales_profile_id'], $salesDecisionProfileIds],
            'SalesBookingAttribution' => ['sales_booking_attributions', ['acquisition_sales_profile_id', 'collection_sales_profile_id'], $salesAttributionProfileIds],
            'SalesActivity' => ['sales_activities', ['sales_profile_id'], $salesCrmProfileIds],
            'SalesTask' => ['sales_tasks', ['owner_sales_profile_id'], $salesCrmProfileIds],
            'SalesOpportunity' => ['sales_opportunities', ['owner_sales_profile_id'], $salesCrmProfileIds],
        ] as $entityType => [$table, $profileColumns, $profileIds]) {
            if ($profileIds === []) {
                $historyQuery->where('entity_type', '!=', $entityType);
            } elseif ($profileIds !== null) {
                $historyQuery->where(function ($scope) use ($entityType, $table, $profileColumns, $profileIds): void {
                    $scope->where('entity_type', '!=', $entityType)
                        ->orWhereExists(function ($record) use ($table, $profileColumns, $profileIds): void {
                            $record->selectRaw('1')->from($table . ' as sales_record')
                                ->whereRaw($this->historyEntityIdComparison('sales_record.id', 'booking_history_events.entity_id'))
                                ->where(function ($owners) use ($profileColumns, $profileIds): void {
                                    foreach ($profileColumns as $column) {
                                        $owners->orWhereIn('sales_record.' . $column, $profileIds);
                                    }
                                });
                        });
                });
            }
        }
        if (!$canViewSalesAttributions || $salesAttributionProfileIds === []) {
            $historyQuery->where('entity_type', '!=', 'SalesAttributionException');
        } elseif ($salesAttributionProfileIds !== null) {
            $historyQuery->where(function ($scope) use ($salesAttributionProfileIds): void {
                $scope->where('entity_type', '!=', 'SalesAttributionException')
                    ->orWhereExists(function ($exception) use ($salesAttributionProfileIds): void {
                        $exception->selectRaw('1')->from('sales_attribution_exceptions as sales_exception')
                            ->whereRaw($this->historyEntityIdComparison('sales_exception.id', 'booking_history_events.entity_id'))
                            ->whereExists(function ($attribution) use ($salesAttributionProfileIds): void {
                                $attribution->selectRaw('1')->from('sales_booking_attributions as sales_attribution')
                                    ->whereColumn('sales_attribution.booking_id', 'sales_exception.booking_id')
                                    ->where(fn ($owners) => $owners->whereIn('sales_attribution.acquisition_sales_profile_id', $salesAttributionProfileIds)
                                        ->orWhereIn('sales_attribution.collection_sales_profile_id', $salesAttributionProfileIds));
                            });
                    });
            });
        }

        $historyEvents = $historyQuery
            ->when($bookingItemId, fn ($scope) => $scope->where(fn ($items) => $items
                ->whereNull('booking_item_id')->orWhere('booking_item_id', $bookingItemId)))
            ->when($filters['actor_id'] ?? null, fn ($scope, $value) => $scope->where('actor_user_id', $value))
            ->when($filters['entity_type'] ?? null, fn ($scope, $value) => $scope->where('entity_type', $value))
            ->when($filters['entity_id'] ?? null, fn ($scope, $value) => $scope->where('entity_id', $value))
            ->when($filters['event_type'] ?? null, fn ($scope, $value) => $scope->where('event_type', $value))
            ->tap(fn ($scope) => $this->applyTraceDateFilters($scope, 'occurred_at', $filters))
            ->tap(fn ($scope) => $this->applyTraceCursorFilter($scope, 'occurred_at', $decodedCursor))
            ->orderByDesc('occurred_at')->orderByDesc('id')->get()
            ->map(fn (BookingHistoryEvent $event): array => $this->mapBookingHistoryEvent($event));

        $bookingStatusEvents = BookingStatus::withTrashed()->with('createdBy:id,first_name,last_name')
            ->where('booking_id', $booking->id)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('booking_history_events as status_history')
                ->whereRaw($this->historyEntityIdComparison('status_history.entity_id', 'booking_statuses.id'))
                ->where('status_history.entity_type', 'BookingStatus')
                ->where('status_history.event_type', 'booking_status_changed')
                ->where('status_history.booking_id', $booking->id))
            ->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where('created_user_id', $value))
            ->when(isset($filters['entity_type']) && strcasecmp($filters['entity_type'], 'BookingStatus') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($filters['entity_id'] ?? null, fn ($query, $value) => $query->whereKey($value))
            ->when(isset($filters['event_type']) && strcasecmp($filters['event_type'], 'booking_status_changed') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->tap(fn ($query) => $this->applyTraceDateFilters($query, 'created_at', $filters))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (BookingStatus $status): array => $this->mapBookingStatus($status));

        $bookingActivities = BookingActivity::query()
            ->where('booking_id', $booking->id)
            ->whereIn('event_key', [
                'booking_updated', 'booking_vehicle_changed', 'resource_swap_completed',
                'booking_responsible_user_changed', 'rental_return_no_show',
                'replacement_requested', 'replacement_request_closed',
                'rental_extension_requested', 'rental_extension_approved', 'rental_extension_rejected',
                'trip_price_changed', 'additional_rental_charge_added', 'post_trip_maintenance',
                'booking_inquiry_created',
            ])
            ->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where(fn ($actors) => $actors
                ->where('meta->actor_user_id', $value)->orWhere('meta->initiated_by', $value)
                ->orWhere('meta->changed_by', $value)->orWhere('meta->requested_by', $value)
                ->orWhere('meta->reviewed_by', $value)->orWhere('meta->closed_by', $value)
                ->orWhere('meta->completed_by', $value)->orWhere('meta->queued_by', $value)
                ->orWhere('created_user_id', $value)->orWhere('updated_user_id', $value)))
            ->when(isset($filters['entity_type']) && strcasecmp($filters['entity_type'], 'BookingActivity') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($filters['entity_id'] ?? null, fn ($query, $value) => $query->whereKey($value))
            ->when($filters['event_type'] ?? null, fn ($query, $value) => $query->where('event_key', $value))
            ->when($bookingItemId, fn ($query) => $query->where(fn ($scope) => $scope
                ->whereNull('booking_item_id')->orWhere('booking_item_id', $bookingItemId)))
            ->tap(fn ($query) => $this->applyTraceDateFilters($query, 'event_at', $filters))
            ->orderByDesc('event_at')->orderByDesc('id')->get();
        $activityActorIds = $bookingActivities->flatMap(fn (BookingActivity $activity) => [
            data_get($activity->meta, 'actor_user_id'),
            data_get($activity->meta, 'initiated_by'),
            data_get($activity->meta, 'changed_by'),
            data_get($activity->meta, 'requested_by'),
            data_get($activity->meta, 'reviewed_by'),
            data_get($activity->meta, 'closed_by'),
            data_get($activity->meta, 'completed_by'),
            data_get($activity->meta, 'queued_by'),
            $activity->created_user_id,
            $activity->updated_user_id,
        ])->filter()->unique();
        $activityActors = User::query()->whereIn('id', $activityActorIds)
            ->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $bookingActivityEvents = $bookingActivities->map(fn (BookingActivity $activity): array =>
            $this->mapBookingUpdate($booking, $activity, $activityActors->get(
                data_get($activity->meta, 'actor_user_id') ?? data_get($activity->meta, 'initiated_by')
                    ?? data_get($activity->meta, 'changed_by') ?? data_get($activity->meta, 'requested_by')
                    ?? data_get($activity->meta, 'reviewed_by') ?? data_get($activity->meta, 'closed_by')
                    ?? data_get($activity->meta, 'completed_by') ?? data_get($activity->meta, 'queued_by')
                    ?? $activity->created_user_id ?? $activity->updated_user_id
            )));

        $vehicleAssignments = VehicleAssignment::query()
            ->with(['vehicle:id,title,license_plate', 'assignedBy:id,first_name,last_name'])
            ->where('booking_id', $booking->id)
            ->when($bookingItemId, fn ($query, $value) => $query->where('booking_item_id', $value))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('booking_history_events as history')
                ->whereColumn('history.booking_id', 'vehicle_assignments.booking_id')
                ->whereRaw($this->historyEntityIdComparison('history.entity_id', 'vehicle_assignments.id'))
                ->where('history.entity_type', 'VehicleAssignment')
                ->where('history.event_type', 'vehicleassignment_created'))
            ->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where('assigned_by', $value))
            ->when(isset($filters['entity_type']) && strcasecmp($filters['entity_type'], 'VehicleAssignment') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($filters['entity_id'] ?? null, fn ($query, $value) => $query->whereKey($value))
            ->when(isset($filters['event_type']) && strcasecmp($filters['event_type'], 'vehicle_assigned') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->tap(fn ($query) => $this->applyTraceDateFilters($query, 'created_at', $filters))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
        $vehicleAssignmentEvents = $vehicleAssignments->map(fn (VehicleAssignment $assignment): array =>
            $this->mapVehicleAssignment($booking, $assignment));

        $salesAttributionQuery = DB::table('sales_booking_attribution_events as event')
            ->join('sales_booking_attributions as attribution', 'attribution.id', '=', 'event.attribution_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'event.actor_user_id')
            ->where('attribution.booking_id', $booking->id)
            ->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where('event.actor_user_id', $value))
            ->when(isset($filters['entity_type']) && strcasecmp($filters['entity_type'], 'SalesBookingAttributionEvent') !== 0, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($filters['entity_id'] ?? null, fn ($query, $value) => $query->where('event.id', $value))
            ->when($filters['event_type'] ?? null, function ($query, $value) {
                $prefix = 'booking_attribution_';
                $type = str_starts_with($value, $prefix) ? substr($value, strlen($prefix)) : $value;
                return $query->where('event.event_type', $type);
            });
        $this->applyTraceDateFilters($salesAttributionQuery, 'event.created_at', $filters);
        $salesAttributionEvents = $salesAttributionQuery
            ->select([
                'event.id', 'event.version', 'event.event_type', 'event.field_name', 'event.from_value',
                'event.to_value', 'event.from_sales_profile_id', 'event.to_sales_profile_id', 'event.effective_at',
                'event.reason', 'event.idempotency_key', 'event.actor_user_id', 'event.created_at',
                'actor.first_name as actor_first_name', 'actor.last_name as actor_last_name',
            ])
            ->orderByDesc('event.created_at')->orderByDesc('event.id')->get()
            ->map(fn (object $event): array => $this->mapSalesAttributionEvent($booking, $event));

        $deletedActivities = ActivityLog::query()
            ->with('causer')
            ->where('subject_type', Booking::class)
            ->where('subject_id', $booking->id)
            ->where(function ($query) {
                $query->where('event', 'deleted')
                    ->orWhere(fn ($query) => $query->whereNull('event')->where('description', 'deleted'));
            })
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (ActivityLog $activity): array => $this->mapDeletedActivity($booking, $activity));

        $financialHistoryKey = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb', 'sqlsrv' => "CONCAT('financial-audit:', financial_audit_events.id)",
            default => "'financial-audit:' || financial_audit_events.id",
        };
        $financialQuery = FinancialAuditEvent::query()
            ->with('performedBy:id,first_name,last_name')
            ->where('booking_id', $booking->id)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('booking_history_events as financial_history')
                ->whereColumn('financial_history.booking_id', 'financial_audit_events.booking_id')
                ->whereRaw('financial_history.idempotency_key = ' . $financialHistoryKey));
        $financialQuery->when($filters['actor_id'] ?? null, fn ($query, $value) => $query->where('performed_by', $value))
            ->when($filters['entity_type'] ?? null, fn ($query, $value) => $query->where('subject_type', $value))
            ->when($filters['entity_id'] ?? null, fn ($query, $value) => $query->where('subject_id', $value))
            ->when($filters['event_type'] ?? null, fn ($query, $value) => $query->where('event_type', $value));
        $this->applyTraceDateFilters($financialQuery, 'occurred_at', $filters);
        $financialEvents = $financialQuery->orderByDesc('occurred_at')->orderByDesc('id')
            ->get()
            ->map(fn(FinancialAuditEvent $event): array => $this->mapFinancialEvent($booking, $event));

        $tripEvents = $bookingItemId
            ? $this->tripMilestoneEvents($booking, $bookingItemId)
            : collect();
        $tripStopEvents = $bookingItemId
            ? $this->tripStopEvents($booking, $bookingItemId)
            : collect();
        $recoveryEvents = $bookingItemId
            ? $this->hireRecoveryEvents($booking, $bookingItemId)
            : collect();
        $communicationEvents = $this->communicationItems($booking, $bookingItemId)
            ->when(!$bookingItemId, fn(Collection $items) => $items->whereNull('booking_item_id'))
            ->map(fn (array $event): array => $this->mapCommunicationTraceEvent($booking, $event));
        $documentEvents = $this->documentItems($booking, $bookingItemId)
            ->when(!$bookingItemId, fn(Collection $items) => $items->whereNull('booking_item_id'))
            ->map(fn (array $event): array => $this->mapDocumentTraceEvent($booking, $event));

        // Apply the cursor after global deduplication so ties remain stable across event sources.
        $events = $events->concat($historyEvents)->concat($bookingStatusEvents)->concat($bookingActivityEvents)->concat($vehicleAssignmentEvents)
            ->concat($salesAttributionEvents)->concat($deletedActivities)->concat($financialEvents)->concat($tripEvents)
            ->concat($tripStopEvents)
            ->concat($recoveryEvents)
            ->concat($communicationEvents)->concat($documentEvents)
            ->map(fn (array $event): array => $this->withTraceIntegrity($event))
            ->unique('deduplication_key')
            ->filter(fn (array $event): bool => $this->matchesTraceFilter($event, $filter))
            ->filter(fn (array $event): bool => $this->matchesHistoryFilters($event, $filters))
            ->when($decodedCursor, fn(Collection $items) => $items->filter(
                fn (array $event): bool => $this->isBeforeCursor($event, $decodedCursor)
            ))
            ->sortByDesc(fn (array $event): string => $event['occurred_at'] . '|' . $event['id'])
            ->values();
        $hasMore = $events->count() > $limit;
        $events = $events->take($limit)->values();
        $last = $events->last();
        $events = $events->map(fn (array $event): array => $this->redactTraceIdentifiers($event));

        return [
            'booking_id' => (string) $booking->id,
            'selected_booking_item_id' => $bookingItemId,
            'selected_filter' => $filter,
            'selected_history_filters' => collect($filters)->only(['actor_id', 'entity_type', 'entity_id', 'event_type', 'from', 'to'])->filter()->all(),
            'events' => $events->all(),
            'next_cursor' => $hasMore && $last
                ? $this->encodeCursor($last['occurred_at'], $last['id'])
                : null,
            'generated_at' => now()->utc()->toIso8601String(),
            'coverage_start' => config('booking_history.coverage_start'),
        ];
    }

    public function communications(Booking $booking, ?string $bookingItemId): array
    {
        return [
            'booking_id' => (string) $booking->id,
            'selected_booking_item_id' => $bookingItemId,
            'items' => $this->communicationItems($booking, $bookingItemId)->sortByDesc('occurred_at')->values()->all(),
            'sources' => [
                'invoice_delivery' => 'connected',
                'dispatch_delivery' => 'connected',
                'transactional_sms' => 'connected',
                'booking_activities' => 'connected',
                'notification_logs' => 'unavailable_no_booking_link',
            ],
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    public function documents(Booking $booking, ?string $bookingItemId): array
    {
        return [
            'booking_id' => (string) $booking->id,
            'selected_booking_item_id' => $bookingItemId,
            'items' => $this->documentItems($booking, $bookingItemId)->sortByDesc('created_at')->values()->all(),
            'sources' => [
                'invoices' => 'connected',
                'payment_receipts' => 'connected',
                'dispatch_documents' => 'metadata_only',
            ],
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    public function trackingSummary(Booking $booking, string $bookingItemId): array
    {
        $bookingItem = $booking->bookingItems()->whereKey($bookingItemId)->first();
        $assignment = $this->assignmentForItem($booking, $bookingItemId);
        $routeQuery = $assignment ? $this->routeQuery($assignment) : null;
        $latest = $routeQuery
            ? (clone $routeQuery)->latest('recorded_at')->first([
                'id', 'recorded_at', 'latitude', 'longitude', 'accuracy', 'speed', 'heading',
            ])
            : null;
        $totalPoints = $routeQuery ? (clone $routeQuery)->count() : 0;
        $lastReportedAt = $latest?->recorded_at?->utc();
        $driver = $assignment?->driver;
        $trackingIncidents = $assignment
            ? DriverTrackingIncident::query()
                ->where('assignment_id', $assignment->id)
                ->orderByDesc('started_at')
                ->limit(20)
                ->get([
                    'incident_id', 'state', 'cause', 'started_at', 'reported_at',
                    'recovered_at', 'first_evidence', 'last_evidence',
                ])
                ->map(fn (DriverTrackingIncident $incident): array => [
                    'id' => (string) $incident->incident_id,
                    'state' => $incident->state,
                    'cause' => $incident->cause,
                    'started_at' => $incident->started_at?->utc()->toIso8601String(),
                    'reported_at' => $incident->reported_at?->utc()->toIso8601String(),
                    'recovered_at' => $incident->recovered_at?->utc()->toIso8601String(),
                    'first_evidence' => $incident->first_evidence,
                    'last_evidence' => $incident->last_evidence,
                ])->all()
            : [];
        $distanceEvidence = $assignment
            ? $this->trackingDistanceEvidence($assignment, $latest?->id, $totalPoints)
            : $this->routeEvidence->calculate(collect(), null, null);

        return [
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $bookingItemId,
            'assignment_id' => $assignment?->id,
            'driver_id' => $assignment?->driver_id,
            'enabled' => (bool) $assignment,
            'is_online' => (bool) ($driver?->is_online ?? false),
            'location_enabled' => $driver?->location_enabled !== null ? (bool) $driver->location_enabled : null,
            'location_status_updated_at' => $driver?->location_status_updated_at?->utc()->toIso8601String(),
            'freshness' => $this->freshness($lastReportedAt, (bool) ($driver?->is_online ?? false)),
            'last_reported_at' => $lastReportedAt?->toIso8601String(),
            'active_position' => $latest ? $this->mapPosition($latest) : null,
            'trip_phase' => $assignment?->trip_phase?->value ?? ($assignment?->trip_phase ? (string) $assignment->trip_phase : null),
            'total_points' => $totalPoints,
            'route_truncated' => false,
            'has_replay' => $totalPoints > 0,
            'distance_evidence' => $distanceEvidence,
            'completion_evidence' => data_get($bookingItem?->metadata, 'driver_route_evidence.completion'),
            'tracking_incidents' => $trackingIncidents,
            'pricing_effect' => 'none',
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    public function activeTrips(int $limit = 100, ?string $dashboardScope = null): array
    {
        $assignments = DriverAssignment::query()
            ->with([
                'booking:id,booking_number,status',
                'bookingItem:id,booking_id,trip_number,vehicle_id',
                'bookingItem.vehicle:id,title,license_plate',
                'driver.user:id,first_name,last_name',
            ])
            ->where('status', 'active')
            ->where('trip_phase', 'in_progress')
            ->whereHas('bookingItem', function ($query) {
                $query->whereNull('completed_at')
                    ->whereNotIn('status', ['completed', 'cancelled', 'rejected'])
                    ->whereRaw("(booking_items.to_date + COALESCE(booking_items.to_time, '23:59:59')::time) >= ?", [now()]);
            })
            ->whereHas('booking', function ($query) {
                $query->where(function ($paymentQuery) {
                    $paymentQuery->where('payment_status', 'paid')
                        ->orWhereIn('payment_collection_status', ['driver_collected', 'online_paid', 'paid']);
                });
            })
            ->when($dashboardScope === 'standard', function ($query) {
                $query->whereHas('booking', fn($bookingQuery) => $bookingQuery->whereNull('corporate_account_id'));
            })
            ->latest('updated_at')
            ->limit(max(1, min($limit, 200)))
            ->get();

        $rankedPoints = RoutePoint::query()
            ->select(['id', 'assignment_id', 'latitude', 'longitude', 'accuracy', 'speed', 'heading', 'recorded_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY assignment_id ORDER BY recorded_at DESC, id DESC) AS point_rank')
            ->whereIn('assignment_id', $assignments->pluck('id'));
        $latestPoints = DB::query()->fromSub($rankedPoints, 'ranked_route_points')
            ->where('point_rank', 1)
            ->get()
            ->keyBy('assignment_id');

        $items = $assignments->map(function (DriverAssignment $assignment) use ($latestPoints): array {
            $point = $latestPoints->get($assignment->id);
            $recordedAt = $point?->recorded_at ? Carbon::parse($point->recorded_at)->utc() : null;
            $driverName = trim((string) (($assignment->driver?->user?->first_name ?? '') . ' ' . ($assignment->driver?->user?->last_name ?? '')));

            return [
                'assignment_id' => (string) $assignment->id,
                'booking_id' => (string) $assignment->booking_id,
                'booking_item_id' => $assignment->booking_item_id ? (string) $assignment->booking_item_id : null,
                'booking_number' => $assignment->booking?->booking_number,
                'trip_number' => $assignment->bookingItem?->trip_number,
                'driver_id' => $assignment->driver_id ? (string) $assignment->driver_id : null,
                'driver_name' => $driverName !== '' ? $driverName : ($assignment->driver?->code ?? 'Assigned driver'),
                'vehicle_name' => $assignment->bookingItem?->vehicle?->title,
                'vehicle_registration' => $assignment->bookingItem?->vehicle?->license_plate,
                'trip_phase' => $assignment->trip_phase?->value ?? ($assignment->trip_phase ? (string) $assignment->trip_phase : null),
                'freshness' => $this->freshness($recordedAt, (bool) ($assignment->driver?->is_online ?? false)),
                'is_online' => (bool) ($assignment->driver?->is_online ?? false),
                'last_reported_at' => $recordedAt?->toIso8601String(),
                'position' => $point ? [
                    'latitude' => (float) $point->latitude,
                    'longitude' => (float) $point->longitude,
                    'recorded_at' => $recordedAt?->toIso8601String(),
                    'accuracy_m' => $point->accuracy !== null ? (float) $point->accuracy : null,
                    'speed_kph' => $point->speed !== null ? (float) $point->speed : null,
                    'heading_degrees' => $point->heading !== null ? (float) $point->heading : null,
                ] : null,
            ];
        })->values();

        return [
            'items' => $items->all(),
            'total' => $items->count(),
            'with_position' => $items->whereNotNull('position')->count(),
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    public function routeReplay(Booking $booking, string $bookingItemId, ?string $cursor = null, int $limit = 500): array
    {
        $assignments = DriverAssignment::query()->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->with('driver.user')
            ->orderBy('created_at')->orderBy('id')->get();
        [$query, $sessionAssignmentIds] = $this->routeQueryForAssignments($assignments);
        $totalPoints = (clone $query)->count();
        $previousPoint = null;

        if ($cursor && ($decoded = $this->decodeCursor($cursor))) {
            [$recordedAt, $id] = $decoded;
            $previousPoint = (clone $query)->where(fn($q) => $q->where('recorded_at', '<', $recordedAt)
                ->orWhere(fn($same) => $same->where('recorded_at', $recordedAt)->where('id', '<=', $id)))
                ->orderByDesc('recorded_at')->orderByDesc('id')->first();
            $query->where(fn($q) => $q->where('recorded_at', '>', $recordedAt)
                ->orWhere(fn($same) => $same->where('recorded_at', $recordedAt)->where('id', '>', $id)));
        }

        $points = $query->orderBy('recorded_at')->orderBy('id')->limit($limit + 1)->get();
        $hasMore = $points->count() > $limit;
        $points = $points->take($limit)->values();
        $assignmentsById = $assignments->keyBy(fn(DriverAssignment $assignment) => (string) $assignment->id);
        [$mapped, $segments, $quality] = $this->segmentRoutePoints(
            $points,
            $assignmentsById,
            $sessionAssignmentIds,
            $previousPoint
        );
        $last = $points->last();
        $activeAssignment = $this->assignmentForItem($booking, $bookingItemId);
        $handoffs = BookingActivity::query()
            ->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->where('event_key', 'resource_swap_completed')
            ->orderBy('event_at')
            ->get()
            ->map(function (BookingActivity $activity): ?array {
                $location = data_get($activity->meta, 'handoff_location');
                if (!is_array($location) || !is_numeric($location['latitude'] ?? null) || !is_numeric($location['longitude'] ?? null)) return null;
                return [
                    'id' => (string) $activity->id,
                    'latitude' => (float) $location['latitude'],
                    'longitude' => (float) $location['longitude'],
                    'occurred_at' => $activity->event_at?->utc()->toIso8601String(),
                    'label' => $activity->title,
                    'detail' => $activity->detail,
                ];
            })->filter()->values();

        return [
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $bookingItemId,
            'assignment_id' => $activeAssignment?->id,
            'assignment_count' => $assignments->count(),
            'segments' => $segments->all(),
            'handoffs' => $handoffs->all(),
            'total_points' => $totalPoints,
            'returned_points' => $mapped->count(),
            'truncated' => $hasMore,
            'quality' => $quality,
            'pricing_effect' => 'none',
            'governance' => [
                'retention_status' => config('booking_observability.route_retention_days')
                    ? 'configured' : 'not_configured',
                'retention_days' => config('booking_observability.route_retention_days'),
                'export_max_points' => (int) config('booking_observability.route_export_max_points', 10000),
            ],
            'next_cursor' => $hasMore && $last ? $this->encodeCursor($last->recorded_at->utc()->toIso8601String(), (string) $last->id) : null,
            'generated_at' => now()->utc()->toIso8601String(),
        ];
    }

    private function assignmentForItem(Booking $booking, string $bookingItemId): ?DriverAssignment
    {
        return DriverAssignment::with('driver')->withCount('routePoints')->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->orderByRaw("CASE WHEN status = 'active' AND (trip_phase IS NULL OR trip_phase NOT IN ('completed', 'declined')) THEN 0 ELSE 1 END")
            ->orderByDesc('route_points_count')
            ->latest('updated_at')
            ->first();
    }

    private function routeQuery(DriverAssignment $assignment)
    {
        $sessionIds = DriverSession::query()
            ->where('assignment_id', $assignment->id)
            ->pluck('id');
        $windowStart = $assignment->trip_started_at ?? $assignment->confirmed_at ?? $assignment->created_at;
        $windowEnd = $assignment->trip_completed_at ?? now('UTC');

        return RoutePoint::query()->where(function ($query) use ($assignment, $sessionIds, $windowStart, $windowEnd) {
            $query->where('assignment_id', $assignment->id);
            if ($sessionIds->isNotEmpty() && $windowStart) {
                $query->orWhere(function ($gapQuery) use ($sessionIds, $windowStart, $windowEnd) {
                    $gapQuery->whereNull('assignment_id')
                        ->whereIn('session_id', $sessionIds)
                        ->whereBetween('recorded_at', [$windowStart, $windowEnd]);
                });
            }
        });
    }

    private function trackingDistanceEvidence(DriverAssignment $assignment, ?string $latestPointId, int $totalPoints): array
    {
        $startedAt = $assignment->trip_started_at?->copy()->utc();
        $endedAt = ($assignment->trip_completed_at ?? $assignment->actual_end)?->copy()->utc();
        $asOf = now('UTC')->startOfSecond();
        $cacheKey = 'booking-tracking-route-evidence:v1:'.sha1(implode('|', [
            (string) $assignment->id,
            $startedAt?->toIso8601String() ?? '',
            $endedAt?->toIso8601String() ?? 'active',
            (string) ($latestPointId ?? ''),
            (string) $totalPoints,
            (string) $asOf->timestamp,
        ]));
        $cache = Cache::store('file');
        $calculate = fn () => $this->routeEvidence->calculate(
            $assignment->routePoints()
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->cursor(['id', 'latitude', 'longitude', 'accuracy', 'recorded_at']),
            $startedAt,
            $endedAt ?? $asOf
        );

        // shortcut: exact-second keys only coalesce concurrent viewers; use shared cache if the app spans hosts.
        if (is_array($cached = $cache->get($cacheKey))) {
            return $cached;
        }

        try {
            return $cache->lock($cacheKey.':lock', 30)->block(3, fn () => $cache->remember($cacheKey, 10, $calculate));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $cached = $cache->get($cacheKey);

            return is_array($cached) ? $cached : $calculate();
        }
    }

    private function routeQueryForAssignments(Collection $assignments): array
    {
        if ($assignments->isEmpty()) {
            return [RoutePoint::query()->whereRaw('1 = 0'), collect()];
        }

        $sessionAssignmentIds = DriverSession::query()->whereIn('assignment_id', $assignments->pluck('id'))
            ->pluck('assignment_id', 'id');
        $query = RoutePoint::query()->where(function ($scope) use ($assignments, $sessionAssignmentIds) {
            $scope->whereIn('assignment_id', $assignments->pluck('id'));
            foreach ($assignments as $assignment) {
                $sessionIds = $sessionAssignmentIds->filter(
                    fn($assignmentId) => (string) $assignmentId === (string) $assignment->id
                )->keys();
                $windowStart = $assignment->trip_started_at ?? $assignment->confirmed_at ?? $assignment->created_at;
                $windowEnd = $assignment->trip_completed_at ?? $assignment->actual_end ?? now('UTC');
                if ($sessionIds->isNotEmpty() && $windowStart) {
                    $scope->orWhere(function ($gapQuery) use ($sessionIds, $windowStart, $windowEnd) {
                        $gapQuery->whereNull('assignment_id')->whereIn('session_id', $sessionIds)
                            ->whereBetween('recorded_at', [$windowStart, $windowEnd]);
                    });
                }
            }
        });

        return [$query, $sessionAssignmentIds];
    }

    private function phase(RoutePoint $point, ?DriverAssignment $assignment): string
    {
        if (!$assignment)
            return 'unknown';
        if (!$assignment?->confirmed_at || $point->recorded_at->lt($assignment->confirmed_at))
            return 'before_accept';
        if (!$assignment->pickup_arrived_at || $point->recorded_at->lt($assignment->pickup_arrived_at))
            return 'accepted_to_pickup';
        if ($assignment->trip_completed_at && $point->recorded_at->gt($assignment->trip_completed_at))
            return 'post_dropoff';
        return 'pickup_to_dropoff';
    }

    private function segmentRoutePoints(
        Collection $points,
        Collection $assignmentsById,
        Collection $sessionAssignmentIds,
        ?RoutePoint $previousPoint = null
    ): array
    {
        $mapped = collect();
        $segments = collect();
        $current = null;
        $previousAssignmentId = $previousPoint ? $this->pointAssignmentId($previousPoint, $sessionAssignmentIds) : null;
        $quality = [
            'scope' => 'returned_page',
            'gap_threshold_seconds' => RouteEvidenceService::GAP_THRESHOLD_SECONDS,
            'gap_count' => 0,
            'invalid_coordinate_count' => 0,
            'inaccurate_point_count' => 0,
            'implausible_speed_count' => 0,
            'longest_gap_seconds' => 0,
            'operational_distance_km' => 0.0,
        ];

        foreach ($points as $index => $point) {
            $assignmentId = $this->pointAssignmentId($point, $sessionAssignmentIds);
            $assignment = $assignmentId ? $assignmentsById->get($assignmentId) : null;
            $gapSeconds = $previousPoint
                ? max(0, $previousPoint->recorded_at->diffInSeconds($point->recorded_at, false))
                : 0;
            $flags = [];
            $latitude = (float) $point->latitude;
            $longitude = (float) $point->longitude;
            $validCoordinate = $latitude >= -90 && $latitude <= 90 && $longitude >= -180 && $longitude <= 180;
            if (!$validCoordinate) {
                $flags[] = 'invalid_coordinate';
                $quality['invalid_coordinate_count']++;
            }
            if ($point->accuracy !== null && (float) $point->accuracy > 100) {
                $flags[] = 'low_accuracy';
                $quality['inaccurate_point_count']++;
            }
            if ($point->speed !== null && (float) $point->speed > 180) {
                $flags[] = 'implausible_speed';
                $quality['implausible_speed_count']++;
            }
            $previousCoordinateValid = $previousPoint
                && (float) $previousPoint->latitude >= -90 && (float) $previousPoint->latitude <= 90
                && (float) $previousPoint->longitude >= -180 && (float) $previousPoint->longitude <= 180;
            $segmentDistance = $previousCoordinateValid && $validCoordinate
                ? $this->haversineKm(
                    (float) $previousPoint->latitude,
                    (float) $previousPoint->longitude,
                    $latitude,
                    $longitude
                )
                : 0.0;
            $implausibleMovement = $gapSeconds > 0
                && $gapSeconds <= $quality['gap_threshold_seconds']
                && (($segmentDistance / $gapSeconds) * 3600) > RouteEvidenceService::MAX_PLAUSIBLE_SPEED_KPH;
            if ($implausibleMovement) {
                if (!in_array('implausible_speed', $flags, true)) {
                    $quality['implausible_speed_count']++;
                }
                $flags[] = 'implausible_movement';
            }
            if ($gapSeconds > $quality['gap_threshold_seconds']) {
                $flags[] = 'gap_before';
                $quality['gap_count']++;
                $quality['longest_gap_seconds'] = max($quality['longest_gap_seconds'], $gapSeconds);
            }

            $phase = $this->phase($point, $assignment);
            $mappedPoint = [
                'id' => (string) $point->id,
                'sequence' => $index,
                'tracking_phase' => $phase,
                'assignment_id' => $assignmentId,
                'quality_flags' => $flags,
                ...$this->mapPosition($point),
            ];
            $mapped->push($mappedPoint);

            $assignmentChanged = $previousPoint && $previousAssignmentId !== $assignmentId;
            $startsSegment = !$current || $current['phase'] !== $phase || $assignmentChanged
                || $gapSeconds > $quality['gap_threshold_seconds'] || $implausibleMovement;
            if ($startsSegment) {
                if ($current)
                    $segments->push($current);
                $current = [
                    'phase' => $phase,
                    'assignment_id' => $assignmentId,
                    'driver_id' => $assignment?->driver_id ? (string) $assignment->driver_id : null,
                    'driver_name' => $assignment ? trim((string) (($assignment->driver?->user?->first_name ?? '') . ' ' . ($assignment->driver?->user?->last_name ?? ''))) : null,
                    'boundary' => $assignmentChanged ? 'replacement_assignment' : null,
                    'continues_previous_segment' => $index === 0 && $previousPoint
                        && !$assignmentChanged && $gapSeconds <= $quality['gap_threshold_seconds']
                        && $this->phase($previousPoint, $assignment) === $phase,
                    'started_at' => $mappedPoint['recorded_at'],
                    'ended_at' => $mappedPoint['recorded_at'],
                    'gap_before_seconds' => $gapSeconds ?: null,
                    'distance_km' => 0.0,
                    'quality_flags' => $flags,
                    'points' => [],
                ];
            }

            if ($previousPoint && !$assignmentChanged && $previousCoordinateValid && $validCoordinate
                && $gapSeconds <= $quality['gap_threshold_seconds'] && !$implausibleMovement) {
                $current['distance_km'] += $segmentDistance;
                $quality['operational_distance_km'] += $segmentDistance;
            }
            $current['ended_at'] = $mappedPoint['recorded_at'];
            $current['quality_flags'] = array_values(array_unique([...$current['quality_flags'], ...$flags]));
            $current['points'][] = $mappedPoint;
            $previousPoint = $point;
            $previousAssignmentId = $assignmentId;
        }
        if ($current)
            $segments->push($current);

        $segments = $segments->map(function (array $segment): array {
            $segment['distance_km'] = round($segment['distance_km'], 3);
            return $segment;
        })->values();
        $quality['operational_distance_km'] = round($quality['operational_distance_km'], 3);

        return [$mapped, $segments, $quality];
    }

    private function pointAssignmentId(RoutePoint $point, Collection $sessionAssignmentIds): ?string
    {
        $assignmentId = $point->assignment_id ?? $sessionAssignmentIds->get($point->session_id);
        return $assignmentId ? (string) $assignmentId : null;
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0088;
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDelta / 2) ** 2;
        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
    }

    private function mapPosition(RoutePoint $point): array
    {
        return [
            'latitude' => (float) $point->latitude,
            'longitude' => (float) $point->longitude,
            'recorded_at' => $point->recorded_at?->utc()->toIso8601String(),
            'accuracy_m' => $point->accuracy !== null ? (float) $point->accuracy : null,
            'speed_kph' => $point->speed !== null ? (float) $point->speed : null,
            'heading_degrees' => $point->heading !== null ? (float) $point->heading : null,
        ];
    }

    private function freshness(?Carbon $reportedAt, bool $online): string
    {
        if (!$reportedAt)
            return 'never_reported';
        if (!$online)
            return 'offline';
        $age = $reportedAt->diffInSeconds(now(), true);
        return $age <= 120 ? 'live' : ($age <= 300 ? 'delayed' : 'stale');
    }

    private function mapAuditEvent(Booking $booking, AuditLog $log): array
    {
        $details = is_array($log->details) ? $log->details : [];
        $itemId = $log->entity === 'BookingItem'
            ? (string) $log->entity_id
            : ($details['booking_item_id'] ?? null);
        $action = (string) $log->action;
        $actorSnapshot = $details['actor_display_snapshot'] ?? null;
        $actorName = $actorSnapshot ?: ($log->user
            ? trim((string) $log->user->first_name . ' ' . (string) $log->user->last_name)
            : 'System');
        $title = match ($action) {
            'booking_lifecycle_transitioned' => 'Booking lifecycle changed',
            'booking_item_lifecycle_transitioned' => 'Trip lifecycle changed',
            'booking_force_completed' => 'Booking administratively completed',
            'corporate_booking_completed' => 'Corporate booking completed',
            'corporate_contractual_distance_overridden' => 'Contractual distance decision recorded',
            default => str($action)->replace('_', ' ')->title()->toString(),
        };
        $source = str_contains($action, 'lifecycle') ? 'lifecycle'
            : (str_contains($action, 'corporate') ? 'approval' : 'system');
        $metadata = collect($details)->only([
            'stage',
            'source',
            'transition_source',
            'reason',
            'booking_number',
        ])->all();

        return [
            'id' => 'audit:' . $log->id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $itemId ?: null,
            'occurred_at' => $log->timestamp->utc()->toIso8601String(),
            'source' => $source,
            'event_type' => $action,
            'title' => $title,
            'description' => null,
            'actor' => [
                'id' => $log->user_id ? (string) $log->user_id : null,
                'name' => $actorName !== '' ? $actorName : 'System',
                'type' => $log->user_id ? 'user' : 'system',
            ],
            'from_status' => $details['from_status'] ?? null,
            'to_status' => $details['to_status'] ?? ($details['stage'] ?? null),
            'severity' => str_contains($action, 'force') ? 'warning'
                : (str_contains($action, 'completed') ? 'success' : 'info'),
            'correlation_id' => $details['correlation_id'] ?? $details['idempotency_key'] ?? null,
            'metadata' => $metadata,
            'evidence' => null,
            'actor_display_snapshot' => $actorSnapshot,
            'entity_type' => $log->entity,
            'entity_id' => $log->entity_id ? (string) $log->entity_id : null,
        ];
    }

    private function mapBookingUpdate(Booking $booking, BookingActivity $activity, ?User $actor): array
    {
        $actorName = trim((string) ($actor?->first_name ?? '') . ' ' . (string) ($actor?->last_name ?? ''))
            ?: (string) data_get($activity->meta, 'changed_by_name', '');
        $actorId = data_get($activity->meta, 'actor_user_id') ?? data_get($activity->meta, 'initiated_by')
            ?? data_get($activity->meta, 'changed_by') ?? data_get($activity->meta, 'requested_by')
            ?? data_get($activity->meta, 'reviewed_by') ?? data_get($activity->meta, 'closed_by')
            ?? data_get($activity->meta, 'completed_by') ?? data_get($activity->meta, 'queued_by')
            ?? $activity->created_user_id ?? $activity->updated_user_id;
        $isSwap = $activity->event_key === 'resource_swap_completed';
        $changes = [];
        if ($isSwap) {
            $swapType = data_get($activity->meta, 'swap_type');
            if (in_array($swapType, ['vehicle', 'both'], true)) {
                $changes['vehicle_id'] = [
                    'from' => data_get($activity->meta, 'old_vehicle_snapshot.label') ?: data_get($activity->meta, 'old_vehicle_id'),
                    'to' => data_get($activity->meta, 'new_vehicle_snapshot.label') ?: data_get($activity->meta, 'new_vehicle_id'),
                ];
            }
            if (in_array($swapType, ['driver', 'both'], true)) {
                $changes['driver_id'] = [
                    'from' => data_get($activity->meta, 'old_driver_snapshot.label') ?: data_get($activity->meta, 'old_driver_id'),
                    'to' => data_get($activity->meta, 'new_driver_snapshot.label') ?: data_get($activity->meta, 'new_driver_id'),
                ];
            }
        }
        if ($activity->event_key === 'booking_responsible_user_changed') {
            $changes['responsible_user_id'] = [
                'from' => data_get($activity->meta, 'from_user_id'),
                'to' => data_get($activity->meta, 'to_user_id'),
            ];
        }
        if ($activity->event_key === 'trip_price_changed') {
            $changes['total_price'] = [
                'from' => data_get($activity->meta, 'previous_price'),
                'to' => data_get($activity->meta, 'final_price'),
            ];
            $changes['currency'] = [
                'from' => data_get($activity->meta, 'previous_currency'),
                'to' => data_get($activity->meta, 'currency'),
            ];
        }
        if ($activity->event_key === 'additional_rental_charge_added') {
            $changes['charge_amount'] = [
                'from' => null,
                'to' => data_get($activity->meta, 'amount'),
            ];
        }
        if ($activity->event_key === 'post_trip_maintenance') {
            $changes['result_status'] = [
                'from' => data_get($activity->meta, 'previous_result_status'),
                'to' => $activity->result_status,
            ];
        }
        $canViewPrice = auth()->user()?->can('bookings.price_override') ?? false;
        $canViewPayments = $this->canViewPayments();
        if (!$canViewPrice) unset($changes['total_price'], $changes['currency']);
        if (!$canViewPayments) unset($changes['charge_amount']);

        return [
            'id' => 'booking-activity:' . $activity->id . ($activity->event_key === 'post_trip_maintenance' ? ':' . $activity->result_status : ''),
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $activity->booking_item_id ? (string) $activity->booking_item_id : null,
            'occurred_at' => $activity->event_at?->utc()->toIso8601String(),
            'source' => match ($activity->event_key) {
                'resource_swap_completed', 'booking_vehicle_changed', 'booking_responsible_user_changed' => 'assignment',
                'trip_price_changed', 'additional_rental_charge_added' => 'finance',
                'rental_return_no_show', 'replacement_requested', 'replacement_request_closed',
                'rental_extension_requested', 'rental_extension_approved', 'rental_extension_rejected', 'post_trip_maintenance' => 'lifecycle',
                'booking_updated', 'booking_inquiry_created' => 'booking',
                default => 'system',
            },
            'event_type' => $activity->event_key,
            'title' => $activity->title ?: 'Booking details updated',
            'description' => null,
            'actor' => [
                'id' => $actorId ? (string) $actorId : null,
                'name' => data_get($activity->meta, 'actor_display_snapshot') ?: ($actorName ?: 'System'),
                'type' => $actorId ? 'user' : 'system',
            ],
            'from_status' => null,
            'to_status' => null,
            'severity' => 'info',
            'correlation_id' => $activity->event_key === 'trip_price_changed'
                ? 'booking-price-activity:' . $activity->id
                : 'booking-activity:' . $activity->id . ($activity->event_key === 'post_trip_maintenance' ? ':' . $activity->result_status : ''),
            'deduplication_key' => $activity->event_key === 'trip_price_changed'
                ? 'booking-price-activity:' . $activity->id
                : 'booking-activity:' . $activity->id . ($activity->event_key === 'post_trip_maintenance' ? ':' . $activity->result_status : ''),
            'metadata' => [],
            'evidence' => null,
            'actor_display_snapshot' => data_get($activity->meta, 'actor_display_snapshot'),
            'reason' => $activity->event_key === 'trip_price_changed'
                ? ($canViewPrice ? (data_get($activity->meta, 'reason') ?? $activity->detail) : null)
                : ($activity->event_key === 'additional_rental_charge_added'
                    ? ($canViewPayments ? data_get($activity->meta, 'change_reason') : null)
                    : (data_get($activity->meta, 'reason')
                    ?? data_get($activity->meta, 'change_reason')
                    ?? data_get($activity->meta, 'resolution_reason')
                    ?? data_get($activity->meta, 'review_notes'))),
            'changes' => $changes,
            'entity_type' => 'BookingActivity',
            'entity_id' => (string) $activity->id,
        ];
    }

    private function mapSalesAttributionEvent(Booking $booking, object $event): array
    {
        $actorName = trim((string) ($event->actor_first_name ?? '') . ' ' . (string) ($event->actor_last_name ?? ''));
        $changes = $event->field_name ? [
            $event->field_name => [
                'from' => $event->from_value,
                'to' => $event->to_value,
            ],
        ] : [];
        $canViewAttribution = auth()->user()?->can('collection-commissions.view') ?? false;
        if (!$canViewAttribution) {
            $changes = [];
        }

        return [
            'id' => 'sales-attribution-event:' . $event->id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => null,
            'occurred_at' => Carbon::parse($event->created_at)->utc()->toIso8601String(),
            'source' => 'sales',
            'event_type' => 'booking_attribution_' . $event->event_type,
            'title' => str('booking attribution ' . $event->event_type)->replace('_', ' ')->title()->toString(),
            'description' => null,
            'actor' => [
                'id' => $event->actor_user_id ? (string) $event->actor_user_id : null,
                'name' => $actorName !== '' ? $actorName : ($event->actor_user_id ? 'User ' . $event->actor_user_id : 'System'),
                'type' => $event->actor_user_id ? 'user' : 'system',
            ],
            'from_status' => null,
            'to_status' => null,
            'severity' => 'info',
            'correlation_id' => $event->idempotency_key,
            'metadata' => array_filter([
                'reason' => $canViewAttribution ? $event->reason : null,
                'field_name' => $canViewAttribution ? $event->field_name : null,
                'from_sales_profile_id' => $canViewAttribution ? $event->from_sales_profile_id : null,
                'to_sales_profile_id' => $canViewAttribution ? $event->to_sales_profile_id : null,
                'effective_at' => Carbon::parse($event->effective_at)->utc()->toIso8601String(),
                'version' => (int) $event->version,
                'changes' => $canViewAttribution ? $changes : null,
            ], fn ($value) => $value !== null),
            'evidence' => null,
            'actor_display_snapshot' => $actorName !== '' ? $actorName : null,
            'reason' => $canViewAttribution ? $event->reason : null,
            'changes' => $changes,
            'entity_type' => $canViewAttribution ? 'SalesBookingAttributionEvent' : null,
            'entity_id' => $canViewAttribution ? (string) $event->id : null,
            'affected_entity' => $canViewAttribution
                ? ['type' => 'SalesBookingAttributionEvent', 'id' => (string) $event->id]
                : null,
            'provenance' => 'live',
        ];
    }

    private function mapBookingHistoryEvent(BookingHistoryEvent $history): array
    {
        $changes = is_array($history->changes) ? $history->changes : [];
        unset($changes['transaction_id']);
        $isInvoiceEvent = $history->entity_type === 'Invoice';
        foreach (['customer_name', 'customer_email', 'customer_phone', 'customer_address', 'line_items', 'pdf_path'] as $field) {
            if (isset($changes[$field])) {
                $changes[$field] = ['from' => '[redacted]', 'to' => '[redacted]'];
            }
        }
        $rawChangeFields = array_keys($changes);
        $sourceAttributionEventId = data_get($history->context, 'source_attribution_event_id');
        $isSalesAttributionEvent = $history->entity_type === 'SalesBookingAttributionEvent';
        $canViewAttribution = auth()->user()?->can('collection-commissions.view') ?? false;
        if ($isSalesAttributionEvent && !$canViewAttribution) $changes = [];
        $entityType = $isSalesAttributionEvent && !$canViewAttribution ? null : $history->entity_type;
        $entityId = $isSalesAttributionEvent && !$canViewAttribution ? null : (string) $history->entity_id;
        $context = $history->context ?? [];
        if ($isSalesAttributionEvent && !$canViewAttribution) {
            $context = collect($context)->only(['version', 'effective_at', 'trigger'])->all();
        }
        $priceFields = ['unit_price', 'total_price', 'base_amount', 'total_estimated', 'total_actual', 'driver_cost', 'distance_cost', 'addons_cost', 'discount_amount', 'tax_amount', 'currency', 'price', 'rate', 'original_value', 'custom_value', 'original_amount', 'final_amount', 'calculated_amount', 'applied_rate', 'delta_source_amount', 'delta_lkr_amount', 'previous_effective_source_amount', 'previous_effective_lkr_amount', 'resulting_effective_source_amount', 'resulting_effective_lkr_amount', 'contract_value_source', 'contract_value_lkr', 'expected_value_source', 'expected_value_lkr', 'source_currency', 'subtotal', 'total_amount', 'commission_amount_lkr', 'eligible_lkr_amount', 'amount_spent', 'redemption_value', 'value', 'applied_amount', 'price_override_amount', 'price_override_reason', 'base_price_override', 'base_price_override_reason', 'base_price_edited_by', 'base_price_edited_at', 'addon_overrides', 'original_totals', 'edited_totals', 'gamify_discount_applied', 'estimated_repair_cost'];
        $paymentFields = ['amount', 'amount_due', 'amount_to_pay', 'payment_collected_amount', 'payment_collected_at', 'payment_collected_by_driver_id', 'payment_collection_method', 'payment_reference', 'payment_type', 'payment_arrangement_status', 'payment_responsibility', 'payment_schedule_frequency', 'payment_schedule_start_date', 'payment_schedule_installment_amount', 'payment_schedule_reminder_days', 'payment_notes', 'settlement_due_date', 'invoice_number', 'invoice_status', 'corporate_settlement_status', 'customer_settlement_status', 'driver_collection_status', 'refund_status', 'hourly_rate', 'exchange_rate', 'revision_amount_due', 'revision_total', 'currency', 'refunded_amount', 'payment_method', 'payment_stage', 'payment_purpose', 'source_amount', 'source_currency', 'lkr_amount', 'allocated_source_amount', 'adjusted_source_amount', 'additional_charges', 'late_return_fee', 'refund_method', 'allocated_amount', 'driver_company_settled_amount', 'driver_company_settlement_status', 'driver_company_settled_at', 'payments_total', 'refunds_total', 'adjustments_total', 'outstanding_total', 'settled_at', 'fx_rate_to_lkr', 'fx_rate_at', 'fx_source', 'reference', 'received_via', 'received_at', 'received_by', 'commission_amount', 'receipt_amount', 'eligible_amount', 'commission_rate', 'charge_amount', 'paid_before_amount', 'refund_amount', 'adjustment_amount', 'outstanding_amount', 'base_batta_amount', 'night_batta_rate', 'night_batta_amount', 'manual_adjustment_amount', 'approved_batta_amount', 'approved_expenses_total', 'iou_total', 'final_balance', 'cash_collected_unsettled'];
        $priceFields = array_merge($priceFields, [
            'slab_definition_id', 'vehicle_group_pricing_id', 'common_rate_definition_id',
            'vehicle_group_common_rate_pricing_id', 'calculation_base', 'is_mandatory',
            'loyalty_points_used', 'points_to_amount_rate', 'application_method', 'discount_code',
        ]);
        $paymentFields = array_merge($paymentFields, [
            'sequence', 'label', 'period_start', 'period_end', 'schedule_kind', 'reconciliation_role',
            'is_collection_target_eligible', 'collection_sales_profile_id', 'superseded_at',
            'superseded_by_revision_id', 'booking_payment_schedule_rule_id', 'rule_occurrence_number',
            'reminder_sent_at', 'overdue_notified_at', 'reconciliation_rule', 'contract_basis',
            'frequency', 'frequency_months', 'anchor_date', 'reminder_offset_days', 'horizon_months',
            'last_generated_occurrence', 'last_generated_through', 'impact_dimension', 'fx_quote_base',
            'fx_calculation_mode', 'original_fx_source', 'lkr_delta', 'cumulative_lkr_delta',
            'commission_decision_id', 'corrects_adjustment_id', 'lineage_root_adjustment_id',
            'correction_sequence', 'prior_corrected_lkr_amount', 'prior_fx_rate_to_lkr',
            'prior_fx_rate_at', 'prior_fx_source', 'contractual_source_amount', 'retained_source_amount',
            'replacement_source_amount', 'reconciliation_amount', 'contractual_lkr_amount',
            'retained_lkr_amount', 'replacement_lkr_amount',
            'work_type', 'reminder_offset_days', 'last_reminded_at', 'allocated_by', 'event_version',
            'finalized_at', 'initial_finality_status', 'payer_type', 'payer_id', 'corporate_remittance_id',
        ]);
        $canViewPrice = auth()->user()?->can('bookings.price_override') ?? false;
        $canViewPayments = $this->canViewPayments();
        $financeEntities = [
            'Invoice', 'FinancialAuditEvent', 'FinancialAdjustment', 'FinancialPaymentAllocation', 'PaymentTransaction',
            'VehicleMaintenanceRecord',
            'FinancialSettlementItem', 'DriverCashSettlementItem', 'DriverHireSettlement',
            'DriverIouAdvance', 'AgentCommission', 'BookingPaymentReceipt', 'BookingPaymentReceiptComponent',
            'BookingPaymentAdjustment', 'BookingPaymentScheduleAllocation', 'BookingPaymentScheduleRuleEvent',
            'BookingPaymentSchedule', 'BookingPaymentScheduleRule', 'BookingPaymentScheduleRevision',
            'BookingPaymentReceiptFinalityEvent', 'BookingCollectionWorkItem', 'BookingCollectionWorkItemFollowUp',
            'BookingCollectionReminderDelivery', 'BookingDiscount',
            'BookingDepositRefund', 'BookingCollectionCommission', 'BookingCommercialValueAdjustment',
            'BookingCollectionSubmission',
        ];
        $priceEntities = [
            'BookingPriceAdjustmentHistory', 'VehicleBookingPriceAdjustmentHistory',
            'BookingPricing', 'BookingCommonRatePricing',
        ];
        if ((!$canViewPayments && in_array($history->entity_type, $financeEntities, true))
            || (!$canViewPrice && in_array($history->entity_type, $priceEntities, true))) {
            $entityType = null;
            $entityId = null;
        }
        if (!$canViewPayments && in_array($history->entity_type, $financeEntities, true)) {
            unset($context['financial_audit_event_id'], $context['source_activity_id'], $context['source_record_id']);
        }
        if (!$canViewPrice && in_array($history->entity_type, $priceEntities, true)) {
            unset($context['source_activity_id'], $context['source_record_id']);
        }
        if (!$canViewPrice) {
            foreach ($priceFields as $field) unset($changes[$field]);
        }
        if (!$canViewPayments) {
            foreach ($paymentFields as $field) unset($changes[$field]);
        }
        if ($isInvoiceEvent && !$canViewPayments) $changes = [];
        $financialEventId = data_get($history->context, 'financial_audit_event_id');
        $correlationId = $history->source === 'financial_audit_events' && $financialEventId
            ? 'financial-audit:' . $financialEventId
            : ($history->correlation_id ?: 'booking-history:' . $history->id);
        $sourceActivityId = data_get($history->context, 'source_activity_id')
            ?? data_get($history->context, 'source_record_id');
        $status = $changes['status'] ?? $changes['dispatch_status'] ?? $changes['result_status'] ?? null;
        $source = 'booking';
        if ($isInvoiceEvent || in_array($history->entity_type, $financeEntities, true) || array_intersect($rawChangeFields, $paymentFields) !== []
            || in_array($history->event_type, ['trip_price_changed', 'additional_rental_charge_added'], true)
            || $history->source === 'financial_audit_events' || in_array($history->entity_type, ['FinancialAuditEvent', 'DriverIouAdvance', 'BookingPaymentReceiptComponent', 'BookingPaymentScheduleRuleEvent'], true)
            || str_contains($history->event_type, 'payment') || str_contains($history->event_type, 'refund')
            || str_contains($history->event_type, 'adjustment') || str_contains($history->event_type, 'price')) {
            $source = 'finance';
        } elseif (in_array($history->entity_type, ['BookingApproval', 'BookingApprovalDecision'], true)) {
            $source = 'approval';
        } elseif ($history->entity_type === 'BookingDispatch') {
            $source = 'dispatch';
        } elseif ($isSalesAttributionEvent || in_array($history->entity_type, [
            'SalesCommissionDecision', 'SalesBookingAttribution', 'SalesAttributionException',
            'SalesActivity', 'SalesTask', 'SalesOpportunity',
        ], true)) {
            $source = 'sales';
        } elseif ($history->entity_type === 'VehicleMaintenanceSchedule'
            || str_starts_with($history->event_type, 'booking_maintenance_schedule_')) {
            $source = 'maintenance';
        } elseif ($history->entity_type === 'WaitingTimeRecord'
            || str_starts_with($history->event_type, 'booking_waiting_time_')) {
            $source = 'tracking';
        } elseif (str_contains($history->event_type, 'incident') || $history->entity_type === 'DriverTrackingIncident') {
            $source = 'tracking';
        } elseif (in_array($history->event_type, ['resource_swap_completed', 'booking_vehicle_changed', 'booking_responsible_user_changed'], true)
            || str_contains($history->event_type, 'assignment') || $history->entity_type === 'VehicleAssignment') {
            $source = 'assignment';
        } elseif (in_array($history->event_type, [
            'rental_return_no_show', 'replacement_requested', 'replacement_request_closed',
            'rental_extension_requested', 'rental_extension_approved', 'rental_extension_rejected',
            'post_trip_maintenance', 'booking_vehicle_state_changed',
        ], true) || str_contains($history->event_type, 'status')) {
            $source = 'lifecycle';
        } elseif (in_array($history->event_type, ['booking_updated', 'booking_inquiry_created'], true)) {
            $source = 'booking';
        }
        $reason = $history->reason;
        if (!$canViewPrice && (in_array($history->entity_type, $priceEntities, true) || array_intersect($rawChangeFields, $priceFields) !== [] || str_contains($history->event_type, 'price'))) {
            $reason = null;
        }
        if (!$canViewPayments && (in_array($history->entity_type, $financeEntities, true) || array_intersect($rawChangeFields, $paymentFields) !== []
            || $history->source === 'financial_audit_events' || in_array($history->entity_type, ['Invoice', 'FinancialAuditEvent', 'DriverIouAdvance', 'BookingPaymentReceiptComponent', 'BookingPaymentScheduleRuleEvent'], true)
            || str_contains($history->event_type, 'payment') || str_contains($history->event_type, 'refund') || str_contains($history->event_type, 'adjustment'))) {
            $reason = null;
        }
        if ($isSalesAttributionEvent && !$canViewAttribution) $reason = null;
        $title = str($history->event_type)->replace('_', ' ')->title()->toString();
        $evidence = match ($source) {
            'approval' => ['section' => 'overview', 'label' => 'View approval status'],
            'assignment', 'dispatch', 'lifecycle' => ['section' => 'operations', 'label' => 'View booking operations'],
            'finance' => $canViewPayments ? ['section' => 'payments', 'label' => 'View finance records'] : null,
            default => null,
        };

        return [
            'id' => 'booking-history:' . $history->id,
            'booking_id' => (string) $history->booking_id,
            'booking_item_id' => $history->booking_item_id ? (string) $history->booking_item_id : null,
            'occurred_at' => $history->occurred_at?->utc()->toIso8601String(),
            'source' => $source,
            'event_type' => $history->event_type,
            'title' => $title,
            'description' => null,
            'actor' => [
                'id' => $history->actor_user_id ? (string) $history->actor_user_id : null,
                'name' => $history->actor_display_snapshot
                    ?: ($history->actor_user_id ? 'User ' . $history->actor_user_id : 'System'),
                'type' => $history->actor_type ?: 'system',
            ],
            'from_status' => $status['from'] ?? null,
            'to_status' => $status['to'] ?? null,
            'severity' => str_contains($history->event_type, 'deleted') ? 'warning' : 'info',
            'correlation_id' => $correlationId,
            'deduplication_key' => match (true) {
                $history->source === 'sales_booking_attribution_events' && $sourceAttributionEventId => 'sales-attribution-event:' . $sourceAttributionEventId,
                $history->source === 'legacy:booking_activities' && $sourceActivityId => 'booking-price-activity:' . $sourceActivityId,
                $history->source === 'booking_activities' && $history->event_type === 'post_trip_maintenance' => $history->idempotency_key,
                $history->source === 'booking_activities' && $sourceActivityId => 'booking-activity:' . $sourceActivityId,
                default => 'booking-history:' . $history->id,
            },
            'metadata' => [
                'reason' => $reason,
                'changes' => $changes,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'context' => $context,
                'provenance' => $history->provenance,
            ],
            'evidence' => $evidence,
            'actor_display_snapshot' => $history->actor_display_snapshot,
            'reason' => $reason,
            'changes' => $changes,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'affected_entity' => $entityType && $entityId ? ['type' => $entityType, 'id' => $entityId] : null,
            'provenance' => $history->provenance,
        ];
    }

    private function mapBookingStatus(BookingStatus $status): array
    {
        $actorName = trim((string) ($status->createdBy?->first_name ?? '') . ' ' . (string) ($status->createdBy?->last_name ?? ''));

        return [
            'id' => 'booking-status:' . $status->id,
            'booking_id' => (string) $status->booking_id,
            'booking_item_id' => null,
            'occurred_at' => $status->created_at?->utc()->toIso8601String(),
            'source' => 'lifecycle',
            'event_type' => 'booking_status_changed',
            'title' => 'Booking status changed',
            'description' => null,
            'actor' => ['id' => $status->created_user_id ? (string) $status->created_user_id : null, 'name' => $actorName ?: ($status->created_user_id ? 'User ' . $status->created_user_id : 'System'), 'type' => $status->created_user_id ? 'user' : 'system'],
            'from_status' => $status->old_status,
            'to_status' => $status->new_status,
            'severity' => 'info',
            'correlation_id' => 'booking-status:' . $status->id,
            'metadata' => ['entity_type' => 'BookingStatus', 'entity_id' => (string) $status->id, 'provenance' => 'reconstructed'],
            'evidence' => null,
            'actor_display_snapshot' => null,
            'entity_type' => 'BookingStatus',
            'entity_id' => (string) $status->id,
            'provenance' => 'reconstructed',
        ];
    }

    private function mapVehicleAssignment(Booking $booking, VehicleAssignment $assignment): array
    {
        $vehicle = $assignment->vehicle;
        $actor = $assignment->assignedBy;
        $actorName = trim((string) ($actor?->first_name ?? '') . ' ' . (string) ($actor?->last_name ?? ''));
        $description = $vehicle?->title;
        if ($vehicle?->license_plate) {
            $description = trim(($description ? $description . ' · ' : '') . $vehicle->license_plate);
        }

        return [
            'id' => 'vehicle-assignment:' . $assignment->id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $assignment->booking_item_id ? (string) $assignment->booking_item_id : null,
            'occurred_at' => $assignment->created_at?->utc()->toIso8601String(),
            'source' => 'assignment',
            'event_type' => 'vehicle_assigned',
            'title' => 'Vehicle assigned',
            'description' => $description ?: 'Vehicle assignment recorded',
            'actor' => ['id' => $assignment->assigned_by ? (string) $assignment->assigned_by : null, 'name' => $actorName ?: 'System', 'type' => $assignment->assigned_by ? 'user' : 'system'],
            'from_status' => null,
            'to_status' => $assignment->status,
            'severity' => 'info',
            'correlation_id' => 'vehicle-assignment:' . $assignment->id,
            'metadata' => collect([
                'assignment_type' => $assignment->assignment_type,
                'assigned_from' => $assignment->assigned_from?->toIso8601String(),
                'assigned_to' => $assignment->assigned_to?->toIso8601String(),
                'actual_end' => $assignment->actual_end?->toIso8601String(),
            ])->filter()->all(),
            'evidence' => null,
            'actor_display_snapshot' => null,
            'entity_type' => 'VehicleAssignment',
            'entity_id' => (string) $assignment->id,
        ];
    }

    private function mapDeletedActivity(Booking $booking, ActivityLog $activity): array
    {
        $actor = $activity->causer;
        $actorName = trim((string) ($actor?->first_name ?? '') . ' ' . (string) ($actor?->last_name ?? ''));

        return [
            'id' => 'activity:' . $activity->id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => null,
            'occurred_at' => $activity->created_at->utc()->toIso8601String(),
            'source' => 'audit',
            'event_type' => 'booking_deleted',
            'title' => 'Booking deleted',
            'description' => null,
            'actor' => [
                'id' => $activity->causer_id ? (string) $activity->causer_id : null,
                'name' => $actorName !== '' ? $actorName : 'System',
                'type' => $activity->causer_id ? 'user' : 'system',
            ],
            'from_status' => null,
            'to_status' => null,
            'severity' => 'warning',
            'correlation_id' => null,
            'metadata' => [],
            'evidence' => null,
            'actor_display_snapshot' => null,
        ];
    }

    private function mapFinancialEvent(Booking $booking, FinancialAuditEvent $event): array
    {
        $canViewPayments = $this->canViewPayments();
        $metadata = $canViewPayments ? collect(is_array($event->metadata) ? $event->metadata : [])->only([
            'method',
            'stage',
            'purpose',
            'received_via',
            'invoice_number',
            'reason',
        ])->all() : [];
        if ($canViewPayments && $event->amount !== null) {
            $metadata['amount'] = (float) $event->amount;
        }
        $actorSnapshot = ($event->metadata ?? [])['actor_display_snapshot'] ?? null;
        $actorName = $actorSnapshot ?: ($event->performedBy
            ? trim((string) $event->performedBy->first_name . ' ' . (string) $event->performedBy->last_name)
            : 'System');

        return [
            'id' => 'finance:' . $event->id,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => null,
            'occurred_at' => $event->occurred_at->utc()->toIso8601String(),
            'source' => 'finance',
            'event_type' => (string) $event->event_type,
            'title' => str((string) $event->event_type)->replace('_', ' ')->title()->toString(),
            'description' => null,
            'actor' => [
                'id' => $event->performed_by ? (string) $event->performed_by : null,
                'name' => $actorName !== '' ? $actorName : 'System',
                'type' => $event->performed_by ? 'user' : 'system',
            ],
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'severity' => in_array($event->event_type, ['disputed', 'refund', 'security_deposit_refunded'], true) ? 'warning' : 'info',
            'correlation_id' => 'financial-audit:' . $event->id,
            'metadata' => $metadata,
            'evidence' => $canViewPayments ? ['section' => 'payments', 'label' => 'View payments'] : null,
            'actor_display_snapshot' => $actorSnapshot,
            'entity_type' => (string) $event->subject_type,
            'entity_id' => (string) $event->subject_id,
        ];
    }

    private function canViewPayments(): bool
    {
        $request = request();
        if ($request->attributes->has('booking_history_can_view_payments')) {
            return (bool) $request->attributes->get('booking_history_can_view_payments');
        }

        $user = auth()->user();
        if (!$user) {
            $request->attributes->set('booking_history_can_view_payments', false);
            return false;
        }

        $allowed = app(PermissionEvaluator::class)->userHasAnyForRequest(
            $user,
            ['payments.view', 'payments.transactions', 'view_payments'],
            $request->attributes->get('resolved_active_context_type', $request->header('X-Active-Context-Type')),
            $request->attributes->get('resolved_active_context_id', $request->header('X-Active-Context-Id')),
        );
        $request->attributes->set('booking_history_can_view_payments', $allowed);

        return $allowed;
    }

    private function tripMilestoneEvents(Booking $booking, string $bookingItemId): Collection
    {
        $assignments = DriverAssignment::query()
            ->with(['driver.user:id,first_name,last_name', 'assignedBy:id,first_name,last_name', 'confirmedBy:id,first_name,last_name'])
            ->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return $assignments->flatMap(function (DriverAssignment $assignment) use ($booking, $bookingItemId): array {
            $milestones = [
                'assigned' => [$assignment->created_at, 'Driver assigned'],
                'assignment_confirmed' => [$assignment->confirmed_at, 'Assignment confirmed'],
                'pickup_arrived' => [$assignment->pickup_arrived_at, 'Driver arrived at pickup'],
                'trip_started' => [$assignment->trip_started_at ?? $assignment->actual_start, 'Trip started'],
                'trip_completed' => [$assignment->trip_completed_at ?? $assignment->actual_end, 'Trip completed'],
            ];
            $driverName = trim((string) (($assignment->driver?->user?->first_name ?? '') . ' ' . ($assignment->driver?->user?->last_name ?? '')));

            return collect($milestones)->filter(fn(array $milestone) => $milestone[0] !== null)
                ->map(function (array $milestone, string $type) use ($assignment, $booking, $bookingItemId, $driverName): array {
                    $assignedByName = trim((string) (($assignment->assignedBy?->first_name ?? '') . ' ' . ($assignment->assignedBy?->last_name ?? '')));
                    $confirmedByName = trim((string) (($assignment->confirmedBy?->first_name ?? '') . ' ' . ($assignment->confirmedBy?->last_name ?? '')));
                    $isAssignmentEvent = $type === 'assigned';
                    $isConfirmationEvent = $type === 'assignment_confirmed';
                    $actorId = $isAssignmentEvent ? $assignment->assigned_by
                        : ($isConfirmationEvent ? $assignment->confirmed_by : $assignment->driver_id);
                    $actorSnapshot = $isAssignmentEvent ? $assignment->assigned_by_name_snapshot
                        : ($isConfirmationEvent ? $assignment->confirmed_by_name_snapshot : $assignment->driver_name_snapshot);
                    $actorName = $actorSnapshot ?: ($isAssignmentEvent && $assignedByName !== '' ? $assignedByName
                        : ($isConfirmationEvent && $confirmedByName !== '' ? $confirmedByName : ($driverName !== '' ? $driverName : 'System')));

                    return [
                        'id' => 'assignment:' . $assignment->id . ':' . $type,
                        'booking_id' => (string) $booking->id,
                        'booking_item_id' => $bookingItemId,
                        'occurred_at' => Carbon::parse($milestone[0])->utc()->toIso8601String(),
                        'source' => 'trip',
                        'event_type' => $type,
                        'title' => $milestone[1],
                        'description' => $driverName !== '' ? $driverName : null,
                        'actor' => [
                            'id' => $actorId ? (string) $actorId : null,
                            'name' => $actorName,
                            'type' => ($isAssignmentEvent || $isConfirmationEvent) && $actorId ? 'user' : ($assignment->driver_id ? 'driver' : 'system'),
                        ],
                        'from_status' => null,
                        'to_status' => $type,
                        'severity' => $type === 'trip_completed' ? 'success' : 'info',
                        'correlation_id' => implode(':', ['assignment', $assignment->id, $type]),
                        'metadata' => array_filter([
                            'assignment_status' => (string) $assignment->status,
                            'latitude' => match ($type) {
                                'assignment_confirmed' => $assignment->accept_latitude,
                                'pickup_arrived' => $assignment->pickup_arrival_latitude,
                                'trip_started' => $assignment->trip_start_latitude,
                                'trip_completed' => $assignment->final_latitude,
                                default => null,
                            },
                            'longitude' => match ($type) {
                                'assignment_confirmed' => $assignment->accept_longitude,
                                'pickup_arrived' => $assignment->pickup_arrival_longitude,
                                'trip_started' => $assignment->trip_start_longitude,
                                'trip_completed' => $assignment->final_longitude,
                                default => null,
                            },
                        ], fn ($value) => $value !== null),
                        'evidence' => ['section' => 'tracking', 'label' => 'View trip tracking'],
                        'actor_display_snapshot' => $actorSnapshot,
                    ];
                })->values()->all();
        })->values();
    }

    private function hireRecoveryEvents(Booking $booking, string $bookingItemId): Collection
    {
        $assignments = DriverAssignment::query()
            ->with('driver.user:id,first_name,last_name')
            ->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->get(['id', 'driver_id']);
        if ($assignments->isEmpty()) return collect();

        return DB::table('driver_hire_recovery_events')
            ->whereIn('assignment_id', $assignments->pluck('id'))
            ->orderByDesc('occurred_at')->orderByDesc('event_id')->get()
            ->map(function ($event) use ($booking, $bookingItemId, $assignments): array {
                $assignment = $assignments->firstWhere('id', $event->assignment_id);
                $driver = $assignment?->driver;
                $driverName = trim((string) (($driver?->user?->first_name ?? '') . ' ' . ($driver?->user?->last_name ?? '')));
                $failed = in_array($event->outcome, ['failed', 'uncertain', 'error'], true);
                return [
                    'id' => 'hire-recovery:' . $event->event_id,
                    'booking_id' => (string) $booking->id,
                    'booking_item_id' => $bookingItemId,
                    'occurred_at' => Carbon::parse($event->occurred_at)->utc()->toIso8601String(),
                    'source' => 'tracking',
                    'event_type' => $event->event_type,
                    'title' => $event->event_type === 'recovery_attempt' ? 'Mobile hire recovery attempted' : 'Mobile hire recovery ' . str_replace('_', ' ', $event->outcome),
                    'description' => $event->error_code ? 'Error: ' . $event->error_code : null,
                    'actor' => ['id' => (string) $event->driver_id, 'name' => $driverName !== '' ? $driverName : 'Driver', 'type' => 'driver'],
                    'from_status' => $event->prior_state,
                    'to_status' => $event->new_state,
                    'severity' => $failed ? 'warning' : 'info',
                    'correlation_id' => (string) $event->correlation_id,
                    'metadata' => array_filter([
                        'reason' => $event->reason,
                        'trip_mode' => $event->trip_mode,
                        'outcome' => $event->outcome,
                        'cause' => $event->cause,
                        'error_code' => $event->error_code,
                        'connection_state' => $event->connection_state,
                        'device_uuid' => $event->device_uuid,
                        'app_version' => $event->app_version,
                        'app_build' => $event->app_build,
                    ], fn ($value) => $value !== null),
                    'evidence' => ['section' => 'tracking', 'label' => 'View trip tracking'],
                ];
            });
    }

    private function tripStopEvents(Booking $booking, string $bookingItemId): Collection
    {
        return DriverAssignment::query()
            ->with(['driver.user:id,first_name,last_name', 'stops'])
            ->where('booking_id', $booking->id)
            ->where('booking_item_id', $bookingItemId)
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->flatMap(function (DriverAssignment $assignment) use ($booking, $bookingItemId): array {
                $driverName = trim((string) (($assignment->driver?->user?->first_name ?? '') . ' ' . ($assignment->driver?->user?->last_name ?? '')));
                return $assignment->stops->flatMap(function ($stop) use ($assignment, $booking, $bookingItemId, $driverName): array {
                    $stopLabel = ucfirst((string) $stop->stop_type) . ' stop ' . $stop->route_order;
                    $events = [];
                    if ($stop->arrived_at) {
                        $events[] = $this->mapTripStopEvent(
                            $assignment, $stop, $booking, $bookingItemId, $driverName,
                            'arrived', 'Stop arrived', $stop->arrived_at, 'pending', 'arrived',
                        );
                    }
                    if ($stop->completed_at) {
                        $status = (string) $stop->status;
                        $label = $status === 'skipped' ? 'Stop skipped' : ($status === 'picked_up' ? 'Passenger picked up' : ($status === 'dropped_off' ? 'Passenger dropped off' : 'Stop completed'));
                        $events[] = $this->mapTripStopEvent(
                            $assignment, $stop, $booking, $bookingItemId, $driverName,
                            'completed', $label, $stop->completed_at, $stop->arrived_at ? 'arrived' : 'pending', $status,
                        );
                    }
                    return array_map(fn (array $event) => [...$event, 'description' => $stopLabel], $events);
                })->all();
            })->values();
    }

    private function mapTripStopEvent(
        DriverAssignment $assignment,
        $stop,
        Booking $booking,
        string $bookingItemId,
        string $driverName,
        string $milestone,
        string $title,
        $occurredAt,
        string $fromStatus,
        string $toStatus,
    ): array {
        $eventType = 'stop_' . $milestone;
        return [
            'id' => 'assignment:' . $assignment->id . ':stop:' . $stop->id . ':' . $milestone,
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $bookingItemId,
            'occurred_at' => Carbon::parse($occurredAt)->utc()->toIso8601String(),
            'source' => 'trip',
            'event_type' => $eventType,
            'title' => $title,
            'description' => null,
            'actor' => [
                'id' => $assignment->driver_id ? (string) $assignment->driver_id : null,
                'name' => $driverName !== '' ? $driverName : 'Driver',
                'type' => $assignment->driver_id ? 'driver' : 'system',
            ],
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'severity' => $toStatus === 'skipped' ? 'warning' : ($milestone === 'completed' ? 'success' : 'info'),
            'correlation_id' => implode(':', ['assignment', $assignment->id, 'stop', $stop->id, $milestone]),
            'metadata' => [
                'assignment_status' => (string) $assignment->status,
                'stop_type' => (string) $stop->stop_type,
                'route_order' => (int) $stop->route_order,
                'completed_action' => $stop->completed_action,
            ],
            'evidence' => ['section' => 'tracking', 'label' => 'View trip tracking'],
            'actor_display_snapshot' => $driverName !== '' ? $driverName : null,
        ];
    }

    private function communicationItems(Booking $booking, ?string $bookingItemId): Collection
    {
        $events = Invoice::query()->where('booking_id', $booking->id)
            ->whereNotNull('email_sent_at')->get()
            ->map(fn(Invoice $invoice): array => [
                'id' => 'invoice-email-' . $invoice->id,
                'entity_type' => 'Invoice',
                'entity_id' => (string) $invoice->id,
                'booking_item_id' => null,
                'channel' => 'email',
                'direction' => 'outbound',
                'title' => 'Invoice ' . $invoice->invoice_number . ' sent',
                'status' => 'sent',
                'occurred_at' => $invoice->email_sent_at->utc()->toIso8601String(),
                'recipient' => $invoice->customer_email,
                'source' => 'invoice_delivery',
            ]);

        $dispatchEvents = BookingDispatch::query()->where('booking_id', $booking->id)
            ->when($bookingItemId, fn($query) => $query->where('booking_item_id', $bookingItemId))
            ->whereNotNull('trigger_delivered_at')->get()
            ->map(fn(BookingDispatch $dispatch): array => [
                'id' => 'dispatch-trigger-' . $dispatch->id,
                'entity_type' => 'BookingDispatch',
                'entity_id' => (string) $dispatch->id,
                'booking_item_id' => $dispatch->booking_item_id ? (string) $dispatch->booking_item_id : null,
                'channel' => $dispatch->trigger_delivery_channel ?: 'system',
                'direction' => 'outbound',
                'title' => 'Dispatch instructions delivered',
                'status' => 'delivered',
                'occurred_at' => $dispatch->trigger_delivered_at->utc()->toIso8601String(),
                'recipient' => null,
                'source' => 'dispatch_delivery',
            ]);

        $smsQuery = SmsMessage::query()->where('booking_id', $booking->id);
        $smsEvents = $smsQuery
            ->when($bookingItemId, fn($query) => $query->where(function ($scope) use ($bookingItemId) {
                $scope->whereNull('booking_item_id')->orWhere('booking_item_id', $bookingItemId);
            }))
            ->get()
            ->map(fn(SmsMessage $message): array => [
                'id' => 'sms-' . $message->id,
                'entity_type' => 'SmsMessage',
                'entity_id' => (string) $message->id,
                'sms_message_id' => (string) $message->id,
                'booking_item_id' => $message->booking_item_id ? (string) $message->booking_item_id : null,
                'driver_assignment_id' => $message->driver_assignment_id ? (string) $message->driver_assignment_id : null,
                'channel' => 'sms',
                'direction' => 'outbound',
                'event_key' => $message->event_key,
                'title' => $message->event_key ? str_replace(['.', '_'], ' ', $message->event_key) : 'SMS message',
                'status' => $message->status,
                'provider_status' => $message->provider_status,
                'occurred_at' => ($message->triggered_at ?? $message->created_at)?->utc()->toIso8601String(),
                'recipient' => $this->maskRecipient((string) $message->normalized_recipient),
                'source' => $message->source ?: 'sms',
                'failure_reason' => $message->error_message,
                'segments' => (int) ($message->segments ?: 1),
                'total_cost' => $message->total_cost,
                'cost_currency' => $message->cost_currency,
            ]);

        $decisionEvents = BookingActivity::query()->where('booking_id', $booking->id)
            ->whereNull('sms_message_id')
            ->when($bookingItemId, fn($query) => $query->where(function ($scope) use ($bookingItemId) {
                $scope->whereNull('booking_item_id')->orWhere('booking_item_id', $bookingItemId);
            }))
            ->get()
            ->map(fn(BookingActivity $activity): array => [
                'id' => 'booking-activity-' . $activity->id,
                'entity_type' => 'BookingActivity',
                'entity_id' => (string) $activity->id,
                'sms_message_id' => null,
                'booking_item_id' => $activity->booking_item_id ? (string) $activity->booking_item_id : null,
                'driver_assignment_id' => $activity->driver_assignment_id ? (string) $activity->driver_assignment_id : null,
                'channel' => $activity->channel,
                'direction' => 'system',
                'event_key' => $activity->event_key,
                'title' => $activity->title,
                'status' => $activity->result_status,
                'provider_status' => null,
                'occurred_at' => $activity->event_at?->utc()->toIso8601String(),
                'recipient' => $activity->recipient_masked,
                'source' => $activity->source,
                'failure_reason' => $activity->detail,
                'segments' => null,
                'total_cost' => null,
                'cost_currency' => null,
            ]);

        return $events->concat($dispatchEvents)->concat($smsEvents)->concat($decisionEvents)
            ->when(!$bookingItemId, fn (Collection $items) => $items->whereNull('booking_item_id'))
            ->values();
    }

    private function maskRecipient(string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', $number);
        return $digits === '' ? null : str_repeat('*', max(0, strlen($digits) - 4)) . substr($digits, -4);
    }

    private function documentItems(Booking $booking, ?string $bookingItemId): Collection
    {
        $items = Invoice::query()->where('booking_id', $booking->id)->get()
            ->map(fn(Invoice $invoice): array => [
                'id' => 'invoice-' . $invoice->id,
                'entity_type' => 'Invoice',
                'entity_id' => (string) $invoice->id,
                'booking_item_id' => null,
                'type' => 'invoice',
                'title' => 'Invoice ' . $invoice->invoice_number,
                'status' => $invoice->status,
                'created_at' => ($invoice->pdf_generated_at ?? $invoice->created_at)?->utc()->toIso8601String(),
                'reference' => $invoice->invoice_number,
                'download_url' => null,
            ]);

        $receipts = BookingPaymentReceipt::query()->where('booking_id', $booking->id)->get()
            ->map(fn(BookingPaymentReceipt $receipt): array => [
                'id' => 'receipt-' . $receipt->id,
                'entity_type' => 'BookingPaymentReceipt',
                'entity_id' => (string) $receipt->id,
                'booking_item_id' => null,
                'type' => 'payment_receipt',
                'title' => 'Payment receipt',
                'status' => 'recorded',
                'created_at' => $receipt->received_at?->utc()->toIso8601String(),
                'reference' => $receipt->reference,
                'download_url' => null,
            ]);

        $dispatchDocuments = BookingDispatch::query()->where('booking_id', $booking->id)
            ->when($bookingItemId, fn($query) => $query->where('booking_item_id', $bookingItemId))
            ->get()->flatMap(function (BookingDispatch $dispatch): array {
                return collect($dispatch->documents_generated ?? [])->map(function ($document, int $index) use ($dispatch): array {
                    $value = is_array($document) ? ($document['name'] ?? $document['title'] ?? 'Generated document') : $document;
                    return [
                        'id' => 'dispatch-document-' . $dispatch->id . '-' . $index,
                        'entity_type' => 'BookingDispatch',
                        'entity_id' => (string) $dispatch->id,
                        'booking_item_id' => $dispatch->booking_item_id ? (string) $dispatch->booking_item_id : null,
                        'type' => 'dispatch_document',
                        'title' => basename((string) $value),
                        'status' => 'generated',
                        'created_at' => $dispatch->updated_at?->utc()->toIso8601String(),
                        'reference' => null,
                        'download_url' => null,
                    ];
                })->all();
            });

        return $items->concat($receipts)->concat($dispatchDocuments)
            ->filter(fn (array $document): bool => !empty($document['created_at']))
            ->values();
    }

    private function mapCommunicationTraceEvent(Booking $booking, array $event): array
    {
        return [
            'id' => 'communication:' . $event['id'],
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $event['booking_item_id'],
            'occurred_at' => $event['occurred_at'],
            'source' => 'communication',
            'event_type' => $event['source'],
            'title' => $event['title'],
            'description' => $event['failure_reason'] ?? null,
            'actor' => ['id' => null, 'name' => 'System', 'type' => 'system'],
            'from_status' => null,
            'to_status' => $event['status'],
            'severity' => 'info',
            'correlation_id' => 'communication:' . $event['id'],
            'metadata' => collect($event)->only(['channel', 'direction'])->all(),
            'evidence' => ['section' => 'communication', 'label' => 'View communication'],
            'entity_type' => $event['entity_type'],
            'entity_id' => $event['entity_id'],
        ];
    }

    private function mapDocumentTraceEvent(Booking $booking, array $event): array
    {
        return [
            'id' => 'document:' . $event['id'],
            'booking_id' => (string) $booking->id,
            'booking_item_id' => $event['booking_item_id'],
            'occurred_at' => $event['created_at'],
            'source' => 'document',
            'event_type' => $event['type'],
            'title' => $event['title'],
            'description' => null,
            'actor' => ['id' => null, 'name' => 'System', 'type' => 'system'],
            'from_status' => null,
            'to_status' => $event['status'],
            'severity' => 'info',
            'correlation_id' => 'document:' . $event['id'],
            'metadata' => collect($event)->only(['type', 'reference'])->filter()->all(),
            'evidence' => ['section' => 'documents', 'label' => 'View documents'],
            'entity_type' => $event['entity_type'],
            'entity_id' => $event['entity_id'],
        ];
    }

    private function matchesTraceFilter(array $event, string $filter): bool
    {
        return match ($filter) {
            'operations' => in_array($event['source'], ['booking', 'lifecycle', 'trip', 'assignment', 'dispatch', 'maintenance', 'sales'], true),
            'journey' => in_array($event['source'], ['trip', 'tracking'], true),
            'recovery' => $event['source'] === 'tracking' && str_starts_with($event['event_type'], 'recovery_'),
            'finance' => $event['source'] === 'finance',
            'communications' => $event['source'] === 'communication',
            'documents' => $event['source'] === 'document',
            'administration' => in_array($event['source'], ['system', 'approval', 'lifecycle', 'assignment'], true),
            'exceptions' => in_array($event['severity'], ['warning', 'danger'], true),
            default => true,
        };
    }

    private function matchesHistoryFilters(array $event, array $filters): bool
    {
        $actorId = data_get($event, 'actor.id');
        $entityType = $event['entity_type'] ?? data_get($event, 'metadata.entity_type');
        $entityId = $event['entity_id'] ?? data_get($event, 'metadata.entity_id');
        $occurredAt = $event['occurred_at'] ?? null;
        $isAttributionEvent = str_starts_with((string) ($event['event_type'] ?? ''), 'booking_attribution_');
        $canViewAttribution = $isAttributionEvent && (auth()->user()?->can('collection-commissions.view') ?? false);
        $eventTypeMatches = strcasecmp((string) ($event['event_type'] ?? ''), (string) ($filters['event_type'] ?? '')) === 0
            || (($event['source'] ?? null) === 'sales'
                && strcasecmp((string) ($event['event_type'] ?? ''), 'booking_attribution_' . (string) ($filters['event_type'] ?? '')) === 0);
        if (!empty($filters['actor_id']) && (string) $actorId !== (string) $filters['actor_id']) return false;
        if (!empty($filters['entity_type']) && (($isAttributionEvent && !$canViewAttribution) || strcasecmp((string) $entityType, (string) $filters['entity_type']) !== 0)) return false;
        if (!empty($filters['entity_id']) && (($isAttributionEvent && !$canViewAttribution) || (string) $entityId !== (string) $filters['entity_id'])) return false;
        if (!empty($filters['event_type']) && !$eventTypeMatches) return false;
        if (!$occurredAt && (!empty($filters['from']) || !empty($filters['to']))) return false;

        $time = $occurredAt ? Carbon::parse($occurredAt)->utc() : null;
        if (!empty($filters['from']) && $time->lt(Carbon::parse($filters['from'])->utc()->startOfDay())) return false;
        if (!empty($filters['to']) && $time->gt(Carbon::parse($filters['to'])->utc()->endOfDay())) return false;

        return true;
    }

    private function applyTraceDateFilters($query, string $column, array $filters): void
    {
        if (!empty($filters['from'])) {
            $query->where($column, '>=', Carbon::parse($filters['from'])->utc()->startOfDay());
        }
        if (!empty($filters['to'])) {
            $query->where($column, '<=', Carbon::parse($filters['to'])->utc()->endOfDay());
        }
    }

    private function applyTraceCursorFilter($query, string $column, ?array $cursor): void
    {
        if (!$cursor || count($cursor) !== 2) return;

        try {
            $timestamp = Carbon::parse($cursor[0])->utc();
        } catch (\Throwable) {
            return;
        }

        $idExpression = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb', 'sqlsrv' => "CONCAT('booking-history:', id)",
            default => "'booking-history:' || id",
        };
        $query->where(fn ($scope) => $scope
            ->where($column, '<', $timestamp)
            ->orWhere(fn ($tie) => $tie->where($column, '=', $timestamp)
                ->whereRaw($idExpression . ' < ?', [$cursor[1]])));
    }

    private function withTraceIntegrity(array $event): array
    {
        $deduplicationKey = $event['deduplication_key'] ?? $event['id'];
        $hasPersistedActorId = !empty($event['actor']['id']);
        $hasActorSnapshot = !empty($event['actor_display_snapshot']);

        return [
            ...$event,
            'deduplication_key' => $deduplicationKey,
            'attribution' => [
                'actor_id' => $hasPersistedActorId ? 'persisted_foreign_key' : 'system_or_unrecorded',
                'actor_display' => $hasActorSnapshot ? 'event_time_snapshot'
                    : ($hasPersistedActorId && ($event['provenance'] ?? null) === 'reconstructed'
                        ? 'source_identifier'
                        : ($hasPersistedActorId ? 'current_directory_display' : 'system_label')),
                'actor_display_immutable' => $hasActorSnapshot || !$hasPersistedActorId,
                'timestamp' => 'persisted_source_timestamp',
                'source' => 'canonical_persisted_record',
            ],
        ];
    }

    private function encodeCursor(string $timestamp, string $id): string
    {
        return Crypt::encryptString($timestamp . '|' . $id);
    }

    private function decodeCursor(string $cursor): ?array
    {
        try {
            $decoded = Crypt::decryptString($cursor);
        } catch (\Throwable) {
            $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        }
        if (!$decoded || !str_contains($decoded, '|'))
            return null;
        return explode('|', $decoded, 2);
    }

    private function redactTraceIdentifiers(array $event): array
    {
        $eventType = (string) ($event['event_type'] ?? '');
        $isPriceEvent = str_contains($eventType, 'price');
        $isSalesEvent = str_starts_with($eventType, 'booking_attribution_');
        $isRestricted = ($isPriceEvent && !(auth()->user()?->can('bookings.price_override') ?? false))
            || ($isSalesEvent && !(auth()->user()?->can('collection-commissions.view') ?? false))
            || (($event['source'] ?? null) === 'finance' && !$isPriceEvent && !$this->canViewPayments());
        if (!$isRestricted) return $event;

        $opaqueId = static fn (mixed $value): ?string => $value === null
            ? null
            : 'restricted:' . hash_hmac('sha256', (string) $value, (string) config('app.key'));

        $deduplicationKey = $event['deduplication_key'] ?? $event['id'] ?? null;
        $event['id'] = $opaqueId($event['id'] ?? null);
        $event['deduplication_key'] = $opaqueId($deduplicationKey);
        $event['correlation_id'] = null;
        $event['entity_type'] = null;
        $event['entity_id'] = null;
        $event['affected_entity'] = null;
        $event['reason'] = null;
        $event['changes'] = [];
        $event['metadata'] = array_filter([
            'provenance' => data_get($event, 'metadata.provenance') ?? $event['provenance'] ?? null,
        ], fn ($value) => $value !== null);

        return $event;
    }

    private function isBeforeCursor(array $event, array $cursor): bool
    {
        return $event['occurred_at'] < $cursor[0]
            || ($event['occurred_at'] === $cursor[0] && $event['id'] < $cursor[1]);
    }

}
