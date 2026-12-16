<?php

namespace App\Http\Controllers\Api\Vehicle;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Vehicle\Vehicle;
use App\Models\Vehicle\VehicleDisposition;
use App\Models\Vehicle\VehicleDispositionSettlement;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class VehicleDispositionController extends Controller
{
    public function all(Request $request): JsonResponse
    {
        $data = $request->validate([
            'disposition_type' => ['nullable', Rule::in(['owner_return', 'sale'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $records = VehicleDisposition::query()
            ->with(['vehicle', 'settlements.documents:id'])
            ->withCount('documents')
            ->when($data['disposition_type'] ?? null, fn ($query, $type) => $query->where('disposition_type', $type))
            ->when($data['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->whereLikeInsensitive('reference', $search)
                        ->orWhereLikeInsensitive('buyer_name', $search)
                        ->orWhereLikeInsensitive('owner_name_snapshot', $search)
                        ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->whereLikeInsensitive('title', $search)->orWhereLikeInsensitive('license_plate', $search)->orWhereLikeInsensitive('registration_no', $search))
                        ->orWhereHas('ownerAtDisposition.user', fn ($user) => $user->whereLikeInsensitive('first_name', $search)->orWhereLikeInsensitive('last_name', $search));
                });
            })
            ->latest('effective_at')
            ->paginate(min(100, max(1, (int) ($data['per_page'] ?? 25))));

        return response()->json(['status' => 'success', 'data' => $records->through(fn (VehicleDisposition $record) => $this->present($record, false))]);
    }

    public function index(Request $request, Vehicle $vehicle): JsonResponse
    {
        $records = VehicleDisposition::query()
            ->where('vehicle_id', $vehicle->id)
            ->with(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents:id,document_type,document_number,file_name,status'])
            ->latest('effective_at')
            ->paginate(min(100, max(1, (int) $request->input('per_page', 25))));

        return response()->json([
            'status' => 'success',
            'data' => $records->through(fn (VehicleDisposition $record) => $this->present($record)),
        ]);
    }

    public function paymentEvidence(VehicleDisposition $vehicleDisposition): JsonResponse
    {
        $record = $vehicleDisposition->load(['documents' => fn ($query) => $query->where('document_type', 'payment_evidence')]);
        $usedDocumentIds = DB::table('vehicle_disposition_settlement_documents')
            ->join('vehicle_disposition_settlements', 'vehicle_disposition_settlements.id', '=', 'vehicle_disposition_settlement_documents.vehicle_disposition_settlement_id')
            ->where('vehicle_disposition_settlements.vehicle_disposition_id', $record->id)
            ->whereNull('vehicle_disposition_settlements.deleted_at')
            ->pluck('vehicle_disposition_settlement_documents.document_id');
        $documents = $record->documents->reject(fn (Document $document) => $usedDocumentIds->contains($document->id))
            ->map(fn (Document $document) => $document->only(['id', 'document_type', 'document_number', 'file_name', 'status']))
            ->values();

        return response()->json(['status' => 'success', 'data' => ['documents' => $documents]]);
    }

    public function attachPaymentEvidence(Request $request, VehicleDisposition $vehicleDisposition): JsonResponse
    {
        $data = $request->validate([
            'document_ids' => ['required', 'array', 'min:1', 'max:8'],
            'document_ids.*' => ['required', 'uuid', 'distinct', 'exists:documents,id'],
        ]);
        $vehicle = Vehicle::query()->findOrFail($vehicleDisposition->vehicle_id);
        $this->assertPaymentEvidenceDocuments($data['document_ids'], $vehicle);

        $alreadyUsed = DB::table('vehicle_disposition_settlement_documents')
            ->whereIn('document_id', $data['document_ids'])->exists();
        if ($alreadyUsed) {
            throw ValidationException::withMessages(['document_ids' => ['A payment evidence document can only support one disposition payment.']]);
        }

        $vehicleDisposition->documents()->syncWithoutDetaching($data['document_ids']);
        return response()->json(['status' => 'success', 'message' => 'Payment evidence attached to the vehicle disposition.']);
    }

    public function store(Request $request, Vehicle $vehicle): JsonResponse
    {
        $data = $request->validate([
            'disposition_type' => ['required', Rule::in(['owner_return', 'sale'])],
            'reason_code' => ['required', Rule::in(['contract_end', 'early_termination', 'owner_request', 'business_decision', 'other'])],
            'reason' => ['required', 'string', 'max:3000'],
            'effective_at' => ['required', 'date', 'before_or_equal:now'],
            'odometer' => ['nullable', 'integer', 'min:' . (int) ($vehicle->current_mileage ?? $vehicle->initial_mileage ?? 0)],
            'condition_status' => ['required', Rule::in(['excellent', 'good', 'fair', 'damaged'])],
            'condition_notes' => ['nullable', 'string', 'max:3000'],
            'location' => ['nullable', 'string', 'max:255'],
            'handover_recipient' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'document_ids' => ['required', 'array', 'min:1', 'max:12'],
            'document_ids.*' => ['required', 'uuid', 'distinct', 'exists:documents,id'],
            'currency' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/', Rule::exists('currencies', 'code')->whereNull('deleted_at')],
            'buyer_customer_id' => ['nullable', 'uuid', 'exists:customers,id'],
            'buyer_name' => ['required_if:disposition_type,sale', 'nullable', 'string', 'max:255'],
            'buyer_identity_number' => ['nullable', 'string', 'max:100'],
            'buyer_phone' => ['nullable', 'string', 'max:100'],
            'sale_amount' => ['required_if:disposition_type,sale', 'nullable', 'numeric', 'min:0.01'],
            'settlement_direction' => ['nullable', Rule::in(['payable_to_owner', 'receivable_from_owner'])],
            'settlement_amount' => ['nullable', 'numeric', 'min:0'],
            'idempotency_key' => ['required', 'uuid'],
            'initial_payment.amount' => ['nullable', 'numeric', 'min:0.01'],
            'initial_payment.document_ids' => ['required_with:initial_payment.amount', 'array', 'min:1', 'max:8'],
            'initial_payment.document_ids.*' => ['required', 'uuid', 'distinct', 'exists:documents,id'],
            'initial_payment.settlement_date' => ['required_with:initial_payment.amount', 'date', 'before_or_equal:today'],
            'initial_payment.payment_method' => ['required_with:initial_payment.amount', Rule::in(['cash', 'bank_transfer', 'cheque', 'card', 'online', 'offset', 'other'])],
            'initial_payment.reference' => ['nullable', 'string', 'max:255'],
            'initial_payment.idempotency_key' => ['required_with:initial_payment.amount', 'uuid'],
            'initial_payment.notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $checksumPayload = $data;
        unset($checksumPayload['idempotency_key']);
        $checksum = hash('sha256', json_encode($checksumPayload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $existingDisposition = VehicleDisposition::query()->where('idempotency_key', $data['idempotency_key'])->first();
        if ($existingDisposition) {
            if ($existingDisposition->vehicle_id !== $vehicle->id || !hash_equals($existingDisposition->request_checksum, $checksum)) {
                throw ValidationException::withMessages(['idempotency_key' => ['This key was already used for a different vehicle disposition.']]);
            }
            return response()->json(['status' => 'success', 'data' => $this->present($existingDisposition->load(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents:id']))]);
        }
        $type = $data['disposition_type'];
        $currency = strtoupper($data['currency']);
        $rawAmountDue = $type === 'sale'
            ? (float) $data['sale_amount']
            : (float) ($data['settlement_amount'] ?? 0);
        $this->assertCurrencyPrecision($rawAmountDue, $currency, $type === 'sale' ? 'sale_amount' : 'settlement_amount');
        $amountDue = app(\App\Services\CurrencyService::class)->roundAmount($rawAmountDue, $currency);

        if ($type === 'owner_return' && !$vehicle->owner_id) {
            throw ValidationException::withMessages(['vehicle' => ['Owner return requires the existing vehicle to have a registered legal owner.']]);
        }
        if ($type === 'owner_return' && $vehicle->ownership_type === 'company_owned') {
            throw ValidationException::withMessages(['vehicle' => ['Company-owned vehicles cannot be returned to an external owner. Record a sale or ownership transfer instead.']]);
        }
        if ($type === 'sale' && $vehicle->ownership_type !== 'company_owned') {
            throw ValidationException::withMessages(['vehicle' => ['Only company-owned vehicles can be sold from the fleet. Resolve ownership first.']]);
        }
        if (!$vehicle->is_active) {
            throw ValidationException::withMessages(['vehicle' => ['Only an active vehicle can be returned or sold.']]);
        }
        if ($vehicle->agreement_start_date && Carbon::parse($data['effective_at'])->lt(Carbon::parse($vehicle->agreement_start_date))) {
            throw ValidationException::withMessages(['effective_at' => ['The handover date cannot predate the current owner agreement.']]);
        }
        if ($vehicle->availability_status === 'on_hire') {
            throw ValidationException::withMessages(['vehicle' => ['A vehicle on hire must be returned and checked in before disposition.']]);
        }
        if ($vehicle->currentLease()->exists()) {
            throw ValidationException::withMessages(['vehicle' => ['Close or release the open finance/lease contract in Finance & Leasing before disposing of this vehicle.']]);
        }

        $documentIds = collect($data['document_ids'])->unique()->values();
        $documentType = (new Vehicle)->getMorphClass();
        $validDocumentCount = Document::query()
            ->whereIn('id', $documentIds)
            ->where('documentable_type', $documentType)
            ->where('documentable_id', $vehicle->id)
            ->count();
        if ($validDocumentCount !== $documentIds->count()) {
            throw ValidationException::withMessages(['document_ids' => ['Every supporting document must already be attached to this vehicle.']]);
        }
        $requiredDocumentType = $type === 'sale' ? 'vehicle_sale_agreement' : 'vehicle_return_handover';
        if (!Document::query()
            ->whereIn('id', $documentIds)
            ->where('documentable_type', $documentType)
            ->where('documentable_id', $vehicle->id)
            ->where('document_type', $requiredDocumentType)
            ->where('status', 'verified')
            ->exists()) {
            throw ValidationException::withMessages(['document_ids' => ["Attach, verify, and select a {$requiredDocumentType} document before completing this handover."]]);
        }

        if ($initialPayment = $data['initial_payment'] ?? null) {
            $this->assertCurrencyPrecision($initialPayment['amount'], $currency, 'initial_payment.amount');
            $initialPaymentAmount = app(\App\Services\CurrencyService::class)->roundAmount((float) $initialPayment['amount'], $currency);
            if ($amountDue > 0 && abs($initialPaymentAmount - $amountDue) > 0.00000001) {
                throw ValidationException::withMessages([
                    'initial_payment.amount' => ['Settle the full disposition amount before completing the vehicle handover. Partial settlement is not enough.'],
                ]);
            }
            $this->assertPaymentEvidenceDocuments($initialPayment['document_ids'] ?? [], $vehicle);
            $alreadyUsed = DB::table('vehicle_disposition_settlement_documents')
                ->whereIn('document_id', $initialPayment['document_ids'] ?? [])
                ->exists();
            if ($alreadyUsed) {
                throw ValidationException::withMessages(['initial_payment.document_ids' => ['A payment evidence document can only support one disposition payment.']]);
            }
        }

        if ($type === 'owner_return' && $amountDue > 0 && empty($data['settlement_direction'])) {
            throw ValidationException::withMessages(['settlement_direction' => ['Choose whether the amount is payable to or receivable from the owner.']]);
        }
        if ($type === 'owner_return' && $amountDue === 0 && !empty($data['settlement_direction'])) {
            throw ValidationException::withMessages(['settlement_amount' => ['Enter an amount for the selected settlement direction, or leave the direction blank.']]);
        }
        if ($type === 'sale' && isset($data['settlement_direction'])) {
            throw ValidationException::withMessages(['settlement_direction' => ['Sale settlements are receivable from the buyer.']]);
        }
        if ($type === 'sale' && blank(trim((string) ($data['buyer_identity_number'] ?? ''))) && blank(trim((string) ($data['buyer_phone'] ?? '')))) {
            throw ValidationException::withMessages(['buyer_identity_number' => ['Provide the buyer identity number or phone so the sale can be traced to its recipient.']]);
        }
        $initialPayment = $data['initial_payment'] ?? null;
        if ($amountDue > 0 && empty($initialPayment['amount'])) {
            throw ValidationException::withMessages([
                'initial_payment.amount' => ['Settle the full disposition amount before completing the vehicle handover.'],
            ]);
        }
        if ($initialPayment && (float) $initialPayment['amount'] > $amountDue) {
            throw ValidationException::withMessages(['initial_payment.amount' => ['The initial payment cannot exceed the disposition amount due.']]);
        }

        return DB::transaction(function () use ($vehicle, $data, $checksum, $type, $amountDue, $initialPayment, $documentIds, $request) {
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $duplicate = VehicleDisposition::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($duplicate) {
                if ($duplicate->vehicle_id !== $vehicle->id || !hash_equals($duplicate->request_checksum, $checksum)) {
                    throw ValidationException::withMessages(['idempotency_key' => ['This key was already used for a different vehicle disposition.']]);
                }
                return response()->json(['status' => 'success', 'data' => $this->present($duplicate->load(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents:id']))]);
            }
            if (!$vehicle->is_active) {
                throw ValidationException::withMessages(['vehicle' => ['This vehicle is no longer active. Refresh and review its lifecycle history.']]);
            }
            if ($type === 'owner_return' && (!$vehicle->owner_id || $vehicle->ownership_type === 'company_owned')) {
                throw ValidationException::withMessages(['vehicle' => ['The vehicle owner changed. Refresh and review its ownership history.']]);
            }
            if ($type === 'sale' && $vehicle->ownership_type !== 'company_owned') {
                throw ValidationException::withMessages(['vehicle' => ['The vehicle is no longer company-owned. Refresh and review its ownership history.']]);
            }
            if ($vehicle->availability_status === 'on_hire' || $vehicle->currentLease()->exists()) {
                throw ValidationException::withMessages(['vehicle' => ['Vehicle availability or finance terms changed. Refresh the vehicle and resolve its open assignment or contract first.']]);
            }
            $effectiveAt = Carbon::parse($data['effective_at']);
            if ($vehicle->assignments()
                ->whereIn('status', ['active', 'pending', 'pending_approval'])
                ->where('assigned_to', '>=', $effectiveAt)
                ->exists()) {
                throw ValidationException::withMessages(['vehicle' => ['Resolve active or future vehicle assignments before returning or selling it.']]);
            }
            if (DB::table('booking_dispatches')
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('dispatch_status', ['dispatched', 'in_progress'])
                ->whereNull('actual_return_at')
                ->exists()) {
                throw ValidationException::withMessages(['vehicle' => ['Complete the active dispatch and check the vehicle back in before returning or selling it.']]);
            }

            $record = VehicleDisposition::create([
                'vehicle_id' => $vehicle->id,
                'disposition_type' => $type,
                'reference' => strtoupper($type === 'sale' ? 'SALE-' : 'RETURN-') . Str::ulid(),
                'idempotency_key' => $data['idempotency_key'],
                'request_checksum' => $checksum,
                'reason_code' => $data['reason_code'],
                'reason' => trim($data['reason']),
                'effective_at' => $effectiveAt,
                'owner_id_at_disposition' => $vehicle->owner_id,
                'owner_name_snapshot' => trim(implode(' ', array_filter([
                    $vehicle->owner?->user?->first_name,
                    $vehicle->owner?->user?->last_name,
                ]))) ?: null,
                'vehicle_snapshot' => [
                    'title' => $vehicle->title,
                    'license_plate' => $vehicle->license_plate,
                    'registration_no' => $vehicle->registration_no,
                    'make' => $vehicle->make,
                    'model' => $vehicle->model,
                    'chassis_no' => $vehicle->chassis_no,
                ],
                'agreement_status_at_disposition' => $vehicle->agreement_status,
                'agreement_start_date_at_disposition' => $vehicle->agreement_start_date,
                'agreement_end_date_at_disposition' => $vehicle->agreement_end_date,
                'buyer_customer_id' => $type === 'sale' ? ($data['buyer_customer_id'] ?? null) : null,
                'buyer_name' => $type === 'sale' ? trim($data['buyer_name']) : null,
                'buyer_identity_number' => $data['buyer_identity_number'] ?? null,
                'buyer_phone' => $data['buyer_phone'] ?? null,
                'sale_amount' => $type === 'sale' ? $amountDue : null,
                'currency' => strtoupper($data['currency'] ?? 'LKR'),
                'settlement_direction' => $type === 'sale' ? 'receivable_from_buyer' : ($amountDue > 0 ? $data['settlement_direction'] : null),
                'settlement_amount' => $amountDue,
                'odometer' => $data['odometer'] ?? $vehicle->current_mileage,
                'condition_status' => $data['condition_status'],
                'condition_notes' => $data['condition_notes'] ?? null,
                'location' => $data['location'] ?? null,
                'handover_recipient' => trim($data['handover_recipient']),
                'notes' => $data['notes'] ?? null,
                'completed_at' => now(),
                'performed_by' => $request->user()->id,
            ]);
            $record->documents()->sync($documentIds->all());

            if ($initialPayment) {
                $record->documents()->syncWithoutDetaching($initialPayment['document_ids']);
                $this->createSettlement($record, [
                    ...$initialPayment,
                    'direction' => $record->settlement_direction,
                ], $request->user()->id);
            }

            $vehicleChanges = [
                'is_active' => false,
                'status' => $type === 'sale' ? 'sold' : 'owner_returned',
                'availability_status' => 'unavailable_offline',
                'agreement_status' => 'ended',
                'agreement_end_date' => $effectiveAt->toDateString(),
                'handover_mileage' => $data['odometer'] ?? $vehicle->current_mileage,
                'handover_at' => $effectiveAt,
                'handover_location' => $data['location'] ?? null,
                'handover_notes' => trim($data['reason']),
                'default_driver_id' => null,
            ];
            if (isset($data['odometer']) && (int) $data['odometer'] > (int) ($vehicle->current_mileage ?? 0)) {
                $vehicleChanges['current_mileage'] = (int) $data['odometer'];
            }
            $vehicle->update($vehicleChanges);

            $record->refresh()->load(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents:id,document_type,document_number,file_name,status']);
            return response()->json(['status' => 'success', 'message' => $type === 'sale' ? 'Vehicle sale and handover recorded.' : 'Vehicle returned to its owner and removed from active fleet.', 'data' => $this->present($record)], 201);
        });
    }

    public function recordSettlement(Request $request, VehicleDisposition $vehicleDisposition): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'settlement_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'cheque', 'card', 'online', 'offset', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'],
            'document_ids' => ['required', 'array', 'min:1', 'max:8'],
            'document_ids.*' => ['required', 'uuid', 'distinct', 'exists:documents,id'],
            'idempotency_key' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $this->assertPaymentEvidenceDocuments($data['document_ids'], Vehicle::query()->findOrFail($vehicleDisposition->vehicle_id));
        $this->assertCurrencyPrecision($data['amount'], (string) $vehicleDisposition->currency, 'amount');

        return DB::transaction(function () use ($vehicleDisposition, $data, $request) {
            $record = VehicleDisposition::query()->lockForUpdate()->findOrFail($vehicleDisposition->id);
            $attachedEvidenceCount = $record->documents()
                ->whereIn('documents.id', $data['document_ids'])
                ->where('documents.document_type', 'payment_evidence')
                ->count();
            if ($attachedEvidenceCount !== count($data['document_ids'])) {
                throw ValidationException::withMessages(['document_ids' => ['Attach the selected payment evidence to this disposition before recording the settlement.']]);
            }
            $payment = $this->createSettlement($record, [
                ...$data,
                'direction' => $record->settlement_direction,
            ], $request->user()->id);

            return response()->json(['status' => 'success', 'message' => 'Disposition settlement recorded.', 'data' => $this->present($record->fresh()->load(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents']))]);
        }, 3);
    }

    public function reverseSettlement(Request $request, VehicleDisposition $vehicleDisposition, string $settlement): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:3000']]);

        return DB::transaction(function () use ($vehicleDisposition, $settlement, $data, $request) {
            $record = VehicleDisposition::query()->lockForUpdate()->findOrFail($vehicleDisposition->id);
            $payment = $record->settlements()->lockForUpdate()->findOrFail($settlement);
            if ($payment->status !== 'recorded') {
                throw ValidationException::withMessages(['settlement' => ['Only a recorded settlement can be reversed.']]);
            }
            $payment->update([
                'status' => 'reversed',
                'reversed_at' => now(),
                'reversed_by' => $request->user()->id,
                'reversal_reason' => trim($data['reason']),
            ]);
            return response()->json(['status' => 'success', 'message' => 'Disposition settlement reversed with the original record retained.', 'data' => $this->present($record->fresh()->load(['vehicle', 'ownerAtDisposition.user', 'buyer', 'documents', 'settlements.documents']))]);
        }, 3);
    }

    private function createSettlement(VehicleDisposition $record, array $data, string $userId): VehicleDispositionSettlement
    {
        $checksum = hash('sha256', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $existing = VehicleDispositionSettlement::query()->where('idempotency_key', $data['idempotency_key'])->first();
        if ($existing) {
            if ($existing->vehicle_disposition_id !== $record->id || !hash_equals($existing->request_checksum, $checksum)) {
                throw ValidationException::withMessages(['idempotency_key' => ['This key was already used for a different disposition settlement.']]);
            }
            return $existing;
        }
        if (!$record->settlement_direction || (float) $record->settlement_amount <= 0) {
            throw ValidationException::withMessages(['settlement' => ['This disposition has no settlement balance.']]);
        }
        if ($data['direction'] !== $record->settlement_direction) {
            throw ValidationException::withMessages(['settlement' => ['Settlement direction does not match this disposition.']]);
        }
        $received = (float) $record->settlements()->where('status', 'recorded')->sum('amount');
        $currencyService = app(\App\Services\CurrencyService::class);
        $received = $currencyService->roundAmount($received, (string) $record->currency);
        $nextPaid = $currencyService->roundAmount($received + (float) $data['amount'], (string) $record->currency);
        if ($nextPaid > (float) $record->settlement_amount + 0.00000001) {
            throw ValidationException::withMessages(['amount' => ['The payment cannot exceed the remaining disposition balance.']]);
        }

        $documentIds = $data['document_ids'] ?? [];
        unset($data['document_ids']);
        $settlement = $record->settlements()->create([
            ...$data,
            'request_checksum' => $checksum,
            'recorded_by' => $userId,
        ]);
        try {
            $settlement->documents()->sync($documentIds);
        } catch (QueryException $exception) {
            if (!str_contains($exception->getMessage(), 'vehicle_disposition_settlement_doc_unique')) {
                throw $exception;
            }
            throw ValidationException::withMessages([
                'document_ids' => ['A payment evidence document has already been used for another disposition payment. Select different evidence.'],
            ]);
        }
        return $settlement;
    }

    private function assertPaymentEvidenceDocuments(array $documentIds, Vehicle $vehicle): void
    {
        $ids = collect($documentIds)->unique()->values();
        $documentType = $vehicle->getMorphClass();
        $validCount = Document::query()->whereIn('id', $ids)
            ->where('documentable_type', $documentType)
            ->where('documentable_id', $vehicle->id)
            ->where('document_type', 'payment_evidence')
            ->count();
        if ($ids->isEmpty() || $validCount !== $ids->count()) {
            throw ValidationException::withMessages(['document_ids' => ['Attach and select payment evidence already linked to this vehicle.']]);
        }
    }

    private function assertCurrencyPrecision(float|int|string $amount, string $currency, string $field): void
    {
        $service = app(\App\Services\CurrencyService::class);
        $rounded = $service->roundAmount($amount, $currency);
        if (abs((float) $amount - $rounded) > 0.00000001) {
            $digits = $service->fractionDigits($currency);
            throw ValidationException::withMessages([
                $field => ["Enter no more than {$digits} decimal places for {$currency} amounts."],
            ]);
        }
    }

    private function present(VehicleDisposition $record, bool $includeEvidence = true): array
    {
        $currencyService = app(\App\Services\CurrencyService::class);
        $due = $currencyService->roundAmount((float) ($record->settlement_amount ?? 0), (string) $record->currency);
        $settled = $currencyService->roundAmount((float) $record->settlements->where('status', 'recorded')->sum('amount'), (string) $record->currency);
        $balance = $currencyService->roundAmount(max(0, $due - $settled), (string) $record->currency);

        $vehicle = $record->relationLoaded('vehicle') ? $record->vehicle : null;
        $costBasis = $record->disposition_type === 'sale' ? $vehicle?->acquisition_cost : null;
        $costCurrency = $vehicle?->acquisition_currency;

        $attributes = $record->toArray();
        unset($attributes['owner_at_disposition'], $attributes['buyer'], $attributes['documents'], $attributes['settlements'], $attributes['vehicle'], $attributes['buyer_identity_number']);
        if (!$includeEvidence) {
            if (isset($attributes['vehicle_snapshot']) && is_array($attributes['vehicle_snapshot'])) {
                unset($attributes['vehicle_snapshot']['chassis_no']);
            }
        }
        $documents = $includeEvidence ? $record->documents->map(fn (Document $document) => $document->only([
            'id', 'document_type', 'document_number', 'file_name', 'status', 'verified_at',
        ]))->values()->all() : [];
        $settlements = $record->settlements->map(fn (VehicleDispositionSettlement $settlement) => $settlement->only([
            'id', 'direction', 'amount', 'settlement_date', 'payment_method', 'reference', 'status',
            'reversed_at', 'reversal_reason',
        ]) + [
            'documents_count' => $settlement->relationLoaded('documents') ? $settlement->documents->count() : null,
            'documents' => $settlement->relationLoaded('documents') ? $settlement->documents->map(fn (Document $document) => $document->only(['id', 'document_type', 'document_number', 'file_name', 'status']))->values()->all() : [],
        ])->values()->all();
        $vehicleSummary = $vehicle ? collect($vehicle->only([
            'id', 'title', 'license_plate', 'registration_no', 'make', 'model', 'acquisition_cost', 'acquisition_currency',
        ]))->all() : null;

        return [
            ...$attributes,
            'vehicle' => $vehicleSummary,
            'buyer_identity_number_present' => filled($record->buyer_identity_number),
            'documents' => $documents,
            'documents_count' => $includeEvidence ? count($documents) : (int) ($record->documents_count ?? 0),
            'settlements' => $settlements,
            'financial_summary' => [
                'direction' => $record->settlement_direction,
                'amount_due' => $due,
                'amount_settled' => $settled,
                'balance' => $balance,
                'status' => $due <= 0 ? 'not_applicable' : ($balance <= 0 ? 'settled' : ($settled > 0 ? 'partially_settled' : 'pending')),
                'original_acquisition_cost' => $costBasis !== null ? (float) $costBasis : null,
                'original_cost_currency' => $costCurrency,
                'difference_from_original_cost' => $costBasis !== null && strtoupper((string) $costCurrency) === strtoupper((string) $record->currency)
                    ? $currencyService->roundAmount((float) $record->sale_amount - (float) $costBasis, (string) $record->currency)
                    : null,
                'difference_label' => 'Sale less original acquisition cost; excludes depreciation, tax, and sale expenses.',
            ],
        ];
    }
}
