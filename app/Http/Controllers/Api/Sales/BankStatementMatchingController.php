<?php

namespace App\Http\Controllers\Api\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\BankStatementMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BankStatementMatchingController extends Controller
{
    public function lines(Request $request): JsonResponse
    {
        $data = $request->validate([
            'match_status' => ['nullable', Rule::in(['matched', 'ambiguous', 'unmatched', 'resolved', 'ignored'])],
            'import_id' => ['nullable', 'uuid'],
            'assigned_to_user_id' => ['nullable', 'uuid'],
            'currency' => ['nullable', 'string', 'size:3'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('bank_statement_lines as line')
            ->join('bank_statement_imports as imp', 'imp.id', '=', 'line.import_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'line.assigned_to_user_id')
            ->when($data['match_status'] ?? null, fn ($q, $status) => $q->where('line.match_status', $status))
            ->when($data['import_id'] ?? null, fn ($q, $importId) => $q->where('line.import_id', $importId))
            ->when($data['assigned_to_user_id'] ?? null, fn ($q, $userId) => $q->where('line.assigned_to_user_id', $userId))
            ->when($data['currency'] ?? null, fn ($q, $currency) => $q->where('line.currency', strtoupper($currency)))
            ->orderByDesc('line.transaction_date')
            ->orderBy('line.line_number')
            ->select([
                'line.*',
                'imp.statement_reference',
                'imp.bank_account_label',
                'assignee.first_name as assignee_first_name',
                'assignee.last_name as assignee_last_name',
            ]);

        $page = $query->paginate($data['per_page'] ?? 50);
        $page->getCollection()->transform(function (object $row): object {
            $row->match_candidates = is_string($row->match_candidates)
                ? json_decode($row->match_candidates, true)
                : $row->match_candidates;

            return $row;
        });

        return response()->json([
            'status' => 'success',
            'data' => $page,
        ]);
    }

    public function import(Request $request, BankStatementMatchingService $service): JsonResponse
    {
        $data = $request->validate([
            'statement_reference' => ['required', 'string', 'max:120'],
            'bank_account_label' => ['required', 'string', 'max:120'],
            'currency' => ['required', 'string', 'size:3'],
            'statement_date' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'max:160'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.transaction_date' => ['required', 'date'],
            'lines.*.reference' => ['required', 'string', 'max:160'],
            'lines.*.description' => ['nullable', 'string', 'max:1000'],
            'lines.*.amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $result = $service->import($data, (string) $request->user()->id);

        return response()->json([
            'status' => 'success',
            'data' => $result,
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function assign(Request $request, string $line, BankStatementMatchingService $service): JsonResponse
    {
        $data = $request->validate([
            'assigned_to_user_id' => ['required', 'uuid'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $service->assign($line, $data['assigned_to_user_id'], $data['note'] ?? '', (string) $request->user()->id),
        ]);
    }

    public function resolve(Request $request, string $line, BankStatementMatchingService $service): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['resolved', 'ignored'])],
            'matched_type' => ['nullable', 'required_if:outcome,resolved', Rule::in(['booking_payment_receipt', 'financial_account_settlement', 'corporate_remittance'])],
            'matched_id' => ['nullable', 'required_if:outcome,resolved', 'uuid'],
            'resolution_note' => ['required', 'string', 'max:2000'],
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $service->resolve($line, $data, (string) $request->user()->id),
        ]);
    }
}
