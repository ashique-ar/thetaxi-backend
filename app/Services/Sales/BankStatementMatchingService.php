<?php

namespace App\Services\Sales;

use App\Contracts\Foundation\DomainEventPublisher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BankStatementMatchingService
{
    public function __construct(
        private readonly DomainEventPublisher $events,
    ) {}

    public function import(array $data, string $actorUserId): array
    {
        $currency = strtoupper($data['currency']);
        $checksum = hash('sha256', json_encode([
            'statement_reference' => $data['statement_reference'],
            'bank_account_label' => $data['bank_account_label'],
            'currency' => $currency,
            'statement_date' => $data['statement_date'],
            'lines' => $data['lines'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($data, $currency, $checksum, $actorUserId): array {
            $existing = DB::table('bank_statement_imports')
                ->where('idempotency_key', $data['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                abort_unless(hash_equals((string) $existing->payload_checksum, $checksum), 409,
                    'This statement import key was already used with different statement lines.');

                return [
                    'import' => $existing,
                    'lines' => DB::table('bank_statement_lines')->where('import_id', $existing->id)->orderBy('line_number')->get(),
                    'idempotent_replay' => true,
                ];
            }

            $importId = (string) Str::uuid();
            $matched = 0;
            $ambiguous = 0;
            $unmatched = 0;
            $lineRows = [];

            foreach ($data['lines'] as $index => $line) {
                $amount = round((float) $line['amount'], 2);
                $reference = trim((string) $line['reference']);
                $match = $this->evaluateLineMatch($reference, $currency, $amount);

                match ($match['status']) {
                    'matched' => $matched++,
                    'ambiguous' => $ambiguous++,
                    default => $unmatched++,
                };

                $lineRows[] = [
                    'id' => (string) Str::uuid(),
                    'import_id' => $importId,
                    'line_number' => $index + 1,
                    'transaction_date' => $line['transaction_date'],
                    'reference' => $reference,
                    'description' => $line['description'] ?? null,
                    'currency' => $currency,
                    'amount' => $amount,
                    'match_status' => $match['status'],
                    'matched_type' => $match['matched_type'],
                    'matched_id' => $match['matched_id'],
                    'match_candidates' => $match['candidates'] ? json_encode($match['candidates'], JSON_THROW_ON_ERROR) : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('bank_statement_imports')->insert([
                'id' => $importId,
                'statement_reference' => $data['statement_reference'],
                'bank_account_label' => $data['bank_account_label'],
                'currency' => $currency,
                'statement_date' => $data['statement_date'],
                'imported_by' => $actorUserId,
                'idempotency_key' => $data['idempotency_key'],
                'payload_checksum' => $checksum,
                'total_lines' => count($lineRows),
                'matched_count' => $matched,
                'ambiguous_count' => $ambiguous,
                'unmatched_count' => $unmatched,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($lineRows !== []) {
                DB::table('bank_statement_lines')->insert($lineRows);
            }

            $this->events->record('sales', 'bank_statement_import', $importId,
                'sales.bank_statement.imported', 1, 1, [
                    'import_id' => $importId,
                    'statement_reference' => $data['statement_reference'],
                    'currency' => $currency,
                    'total_lines' => count($lineRows),
                    'matched_count' => $matched,
                    'ambiguous_count' => $ambiguous,
                    'unmatched_count' => $unmatched,
                ], now(), $data['idempotency_key']);

            return [
                'import' => DB::table('bank_statement_imports')->find($importId),
                'lines' => DB::table('bank_statement_lines')->where('import_id', $importId)->orderBy('line_number')->get(),
                'idempotent_replay' => false,
            ];
        });
    }

    public function assign(string $lineId, string $assigneeUserId, string $note, string $actorUserId): object
    {
        return DB::transaction(function () use ($lineId, $assigneeUserId, $note, $actorUserId): object {
            $line = DB::table('bank_statement_lines')->where('id', $lineId)->lockForUpdate()->first();
            abort_unless($line, 404, 'Statement line not found.');
            abort_unless(in_array($line->match_status, ['ambiguous', 'unmatched'], true), 409,
                'Only ambiguous or unmatched statement lines can be assigned.');

            $assignee = User::query()->whereKey($assigneeUserId)->where('is_active', true)->first();
            abort_unless($assignee, 422, 'Select an active user to assign this statement line.');

            DB::table('bank_statement_lines')->where('id', $lineId)->update([
                'assigned_to_user_id' => $assignee->id,
                'assigned_by' => $actorUserId,
                'assigned_at' => now(),
                'resolution_note' => trim($note) !== '' ? trim($note) : $line->resolution_note,
                'updated_at' => now(),
            ]);

            return DB::table('bank_statement_lines')->find($lineId);
        });
    }

    public function resolve(string $lineId, array $data, string $actorUserId): object
    {
        return DB::transaction(function () use ($lineId, $data, $actorUserId): object {
            $line = DB::table('bank_statement_lines')->where('id', $lineId)->lockForUpdate()->first();
            abort_unless($line, 404, 'Statement line not found.');
            abort_unless(in_array($line->match_status, ['ambiguous', 'unmatched'], true), 409,
                'Only ambiguous or unmatched statement lines can be resolved.');

            $status = $data['outcome'] === 'ignored' ? 'ignored' : 'resolved';
            $matchedType = $status === 'resolved' ? ($data['matched_type'] ?? null) : null;
            $matchedId = $status === 'resolved' ? ($data['matched_id'] ?? null) : null;

            if ($status === 'resolved') {
                abort_unless($matchedType && $matchedId, 422, 'Select a target record to resolve this statement line.');
                $this->assertTargetExists($matchedType, $matchedId);
            }

            DB::table('bank_statement_lines')->where('id', $lineId)->update([
                'match_status' => $status,
                'matched_type' => $matchedType,
                'matched_id' => $matchedId,
                'resolution_note' => $data['resolution_note'],
                'resolved_by' => $actorUserId,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);

            return DB::table('bank_statement_lines')->find($lineId);
        });
    }

    private function evaluateLineMatch(string $reference, string $currency, float $amount): array
    {
        if ($reference === '') {
            return ['status' => 'unmatched', 'matched_type' => null, 'matched_id' => null, 'candidates' => null];
        }

        $receipts = DB::table('booking_payment_receipts as receipt')
            ->join('bookings as booking', 'booking.id', '=', 'receipt.booking_id')
            ->whereNull('receipt.deleted_at')
            ->where(fn ($q) => $q->where('receipt.reference', $reference)->orWhere('booking.booking_number', $reference))
            ->whereRaw('UPPER(COALESCE(booking.currency, ?)) = ?', [$currency, $currency])
            ->select(['receipt.id', 'receipt.amount', 'receipt.reference', 'booking.booking_number'])
            ->get();

        $settlements = $currency === 'LKR'
            ? DB::table('financial_account_settlements')
                ->where('settlement_number', $reference)
                ->select(['id', 'settlement_number as reference', 'outstanding_total as amount'])
                ->get()
            : collect();

        $exactMatches = [];
        $candidates = [];

        foreach ($receipts as $receipt) {
            $candidates[] = ['type' => 'booking_payment_receipt', 'id' => $receipt->id, 'reference' => $receipt->reference ?: $receipt->booking_number, 'amount' => (float) $receipt->amount];
            if (abs((float) $receipt->amount - $amount) <= 0.01) {
                $exactMatches[] = ['type' => 'booking_payment_receipt', 'id' => $receipt->id];
            }
        }

        foreach ($settlements as $settlement) {
            $candidates[] = ['type' => 'financial_account_settlement', 'id' => $settlement->id, 'reference' => $settlement->reference, 'amount' => (float) $settlement->amount];
            if (abs((float) $settlement->amount - $amount) <= 0.01) {
                $exactMatches[] = ['type' => 'financial_account_settlement', 'id' => $settlement->id];
            }
        }

        if (count($exactMatches) === 1 && count($candidates) === 1) {
            return [
                'status' => 'matched',
                'matched_type' => $exactMatches[0]['type'],
                'matched_id' => $exactMatches[0]['id'],
                'candidates' => null,
            ];
        }

        if ($candidates !== []) {
            return [
                'status' => 'ambiguous',
                'matched_type' => null,
                'matched_id' => null,
                'candidates' => $candidates,
            ];
        }

        return ['status' => 'unmatched', 'matched_type' => null, 'matched_id' => null, 'candidates' => null];
    }

    private function assertTargetExists(string $type, string $id): void
    {
        $exists = match ($type) {
            'booking_payment_receipt' => DB::table('booking_payment_receipts')->where('id', $id)->whereNull('deleted_at')->exists(),
            'financial_account_settlement' => DB::table('financial_account_settlements')->where('id', $id)->exists(),
            'corporate_remittance' => DB::table('corporate_remittances')->where('id', $id)->exists(),
            default => false,
        };
        abort_unless($exists, 422, 'Selected match target could not be found.');
    }
}
