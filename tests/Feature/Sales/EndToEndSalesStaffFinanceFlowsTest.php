<?php

use App\Contracts\Foundation\DomainEventPublisher;
use App\Models\Booking\Booking;
use App\Models\Booking\BookingPaymentReceipt;
use App\Models\Customer;
use App\Models\Hr\PayrollInputFact;
use App\Models\Sales\SalesCommissionPayout;
use App\Models\Sales\SalesProfile;
use App\Models\Staff;
use App\Models\User;
use App\Services\Sales\CommissionPayoutService;
use App\Services\Sales\SalesPolicySettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('completes payroll input submission, rejection recovery, acceptance, and period reconciliation', function () {
    [$actor] = hr_seed_admin_actor();
    $staff = Staff::factory()->create();

    $fact = PayrollInputFact::create([
        'staff_id' => $staff->id,
        'fact_kind' => 'attendance_payable_minutes_adjustment',
        'effective_date' => '2026-12-01',
        'quantity_minutes' => 45,
        'source_type' => 'attendance_correction',
        'source_id' => (string) Str::uuid(),
        'status' => 'staged',
        'is_late' => true,
        'source_snapshot' => ['delta_minutes' => 45],
        'fact_checksum' => hash('sha256', 'fact-1'),
        'created_by' => $actor->id,
    ]);

    actingAs($actor, 'api')->getJson('/api/hr/workforce/payroll-inputs/reconciliation?date_from=2026-12-01&date_to=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.pending_count', 1)
        ->assertJsonPath('data.late_count', 1);

    $submitKey = (string) Str::uuid();
    actingAs($actor, 'api')->postJson('/api/hr/workforce/payroll-inputs/submit', [
        'fact_ids' => [$fact->id],
        'idempotency_key' => $submitKey,
    ])->assertOk()->assertJsonPath('data.count', 1);

    // Replay with same idempotency key is safe
    actingAs($actor, 'api')->postJson('/api/hr/workforce/payroll-inputs/submit', [
        'fact_ids' => [$fact->id],
        'idempotency_key' => $submitKey,
    ])->assertOk()->assertJsonPath('data.count', 1);

    $outbox = DB::table('hr_accounting_outbox')->where('aggregate_id', $fact->id)->first();
    expect($outbox)->not->toBeNull();

    // Reject via integration delivery adapter
    actingAs($actor, 'api')->postJson('/api/hr/integration-deliveries/'.$outbox->id.'/acknowledge', [
        'target_system' => 'payroll',
        'delivery_key' => 'reject-'.$outbox->id,
        'payload_checksum' => $outbox->payload_checksum,
        'outcome' => 'rejected',
        'response_message' => 'Invalid cost center code',
    ])->assertCreated();

    expect(DB::table('hr_payroll_input_facts')->where('id', $fact->id)->value('status'))->toBe('rejected')
        ->and(DB::table('hr_payroll_input_facts')->where('id', $fact->id)->value('rejection_reason'))->toBe('Invalid cost center code');

    // Retry rejected row
    actingAs($actor, 'api')->postJson('/api/hr/workforce/payroll-inputs/submit', [
        'fact_ids' => [$fact->id],
        'idempotency_key' => (string) Str::uuid(),
    ])->assertOk();

    $retryOutboxId = DB::table('hr_payroll_input_facts')->where('id', $fact->id)->value('outbox_id');
    $retryOutbox = DB::table('hr_accounting_outbox')->where('id', $retryOutboxId)->first();

    actingAs($actor, 'api')->postJson('/api/hr/integration-deliveries/'.$retryOutbox->id.'/acknowledge', [
        'target_system' => 'payroll',
        'delivery_key' => 'accept-'.$retryOutbox->id,
        'payload_checksum' => $retryOutbox->payload_checksum,
        'outcome' => 'accepted',
        'external_reference' => 'PR-2026-12-001',
        'response_checksum' => hash('sha256', 'accepted'),
    ])->assertCreated();

    expect(DB::table('hr_payroll_input_facts')->where('id', $fact->id)->value('status'))->toBe('approved')
        ->and(DB::table('hr_payroll_input_facts')->where('id', $fact->id)->value('external_reference'))->toBe('PR-2026-12-001');

    actingAs($actor, 'api')->getJson('/api/hr/workforce/payroll-inputs/reconciliation?date_from=2026-12-01&date_to=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.accepted_count', 1)
        ->assertJsonPath('data.rejected_count', 0);
});

it('imports bank statements, auto-matches exact receipts, and assigns/resolves ambiguous lines', function () {
    [$actor] = hr_seed_admin_actor();
    $customer = Customer::create(['user_id' => $actor->id]);
    $booking = Booking::create([
        'customer_id' => $customer->id,
        'booking_number' => 'BK-MATCH-100',
        'status' => 'confirmed',
        'currency' => 'LKR',
        'created_user_id' => $actor->id,
    ]);
    $receipt = BookingPaymentReceipt::create([
        'booking_id' => $booking->id,
        'amount' => 15000.00,
        'payment_method' => 'bank_transfer',
        'payment_stage' => 'full_payment',
        'reference' => 'TRX-EXACT-100',
        'received_at' => now(),
        'received_by' => $actor->id,
    ]);

    $importKey = (string) Str::uuid();
    $payload = [
        'statement_reference' => 'STMT-2026-12-01',
        'bank_account_label' => 'Commercial Bank LKR',
        'currency' => 'LKR',
        'statement_date' => '2026-12-01',
        'idempotency_key' => $importKey,
        'lines' => [
            ['transaction_date' => '2026-12-01', 'reference' => 'TRX-EXACT-100', 'amount' => 15000.00, 'description' => 'Exact transfer'],
            ['transaction_date' => '2026-12-01', 'reference' => 'BK-MATCH-100', 'amount' => 7500.00, 'description' => 'Partial transfer'],
            ['transaction_date' => '2026-12-01', 'reference' => 'UNKNOWN-REF-999', 'amount' => 5000.00, 'description' => 'Unknown deposit'],
        ],
    ];

    $res = actingAs($actor, 'api')->postJson('/api/sales/bank-statements/import', $payload)
        ->assertCreated()
        ->assertJsonPath('data.import.matched_count', 1)
        ->assertJsonPath('data.import.ambiguous_count', 1)
        ->assertJsonPath('data.import.unmatched_count', 1);

    // Replay is idempotent
    actingAs($actor, 'api')->postJson('/api/sales/bank-statements/import', $payload)
        ->assertOk()
        ->assertJsonPath('data.idempotent_replay', true);

    $ambiguousLineId = collect($res->json('data.lines'))->firstWhere('match_status', 'ambiguous')['id'];

    actingAs($actor, 'api')->postJson('/api/sales/bank-statements/lines/'.$ambiguousLineId.'/assign', [
        'assigned_to_user_id' => $actor->id,
        'note' => 'Verify partial payment with customer',
    ])->assertOk()->assertJsonPath('data.assigned_to_user_id', $actor->id);

    actingAs($actor, 'api')->postJson('/api/sales/bank-statements/lines/'.$ambiguousLineId.'/resolve', [
        'outcome' => 'resolved',
        'matched_type' => 'booking_payment_receipt',
        'matched_id' => $receipt->id,
        'resolution_note' => 'Confirmed partial settlement against receipt',
    ])->assertOk()->assertJsonPath('data.match_status', 'resolved');
});

it('records accounting delivery failure and verifies QuickBooks delivery via API', function () {
    [$actor] = hr_seed_admin_actor();
    $preparer = User::factory()->create();
    $staff = Staff::factory()->create();
    $now = now();
    $profileId = (string) Str::uuid();
    $cycleVersionId = (string) Str::uuid();
    $cycleAssignmentId = (string) Str::uuid();
    $statementId = (string) Str::uuid();

    DB::table('sales_profiles')->insert([
        'id' => $profileId, 'staff_id' => $staff->id,
        'sales_code' => 'QB-'.Str::upper(Str::random(6)), 'effective_from' => $now->copy()->subYear(),
        'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('sales_commission_cycle_versions')->insert([
        'id' => $cycleVersionId, 'code' => 'QB-CYCLE', 'version' => 1,
        'timezone' => 'Asia/Colombo', 'earning_period_rule' => 'monthly', 'cutoff_day' => 25,
        'finalization_day' => 26, 'approval_deadline_day' => 27, 'settlement_day' => 28,
        'holiday_rule' => 'next_business_day', 'effective_from' => $now->copy()->subYear(),
        'status' => 'approved', 'created_by' => $actor->id, 'approved_by' => $actor->id,
        'approved_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('sales_commission_cycle_assignments')->insert([
        'id' => $cycleAssignmentId, 'cycle_version_id' => $cycleVersionId,
        'scope_type' => 'installation', 'precedence' => 1, 'effective_from' => $now->copy()->subYear(),
        'status' => 'approved', 'created_by' => $actor->id, 'approved_by' => $actor->id,
        'approved_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('sales_commission_statements')->insert([
        'id' => $statementId, 'staff_id' => $staff->id,
        'sales_profile_id' => $profileId, 'cycle_version_id' => $cycleVersionId,
        'cycle_assignment_id' => $cycleAssignmentId, 'statement_number' => 'SCS-'.Str::uuid(),
        'period_start' => $now->toDateString(), 'period_end' => $now->toDateString(), 'cutoff_at' => $now,
        'timezone' => 'Asia/Colombo', 'net_payable_lkr' => 1000, 'paid_lkr' => 0,
        'status' => 'approved', 'settlement_at' => $now->copy()->subDay(),
        'state_version' => 1, 'prepared_by' => $preparer->id, 'prepared_at' => $now,
        'generation_idempotency_key' => (string) Str::uuid(), 'generation_payload_checksum' => str_repeat('c', 64),
        'created_at' => $now, 'updated_at' => $now,
    ]);

    $policy = Mockery::mock(SalesPolicySettingsService::class);
    $policy->shouldReceive('featureEnabled')->zeroOrMoreTimes()->with('payouts')->andReturn(true);
    $service = new CommissionPayoutService(app(DomainEventPublisher::class), $policy);

    $payout = $service->pay([$statementId], [
        'amount_lkr' => 1000,
        'payment_method' => 'bank',
        'payment_account_snapshot' => ['holder' => 'Test payee'],
        'payment_reference' => 'QB-PAY-'.Str::uuid(),
        'paid_at' => $now->toIso8601String(),
        'idempotency_key' => (string) Str::uuid(),
    ], (string) $actor->id);

    // Simulate timeout / delivery failure
    actingAs($actor, 'api')->postJson('/api/sales/commission-payouts/'.$payout->id.'/accounting-delivery', [
        'status' => 'failed',
        'message' => 'QuickBooks API timeout',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertCreated()->assertJsonPath('data.status', 'failed');

    // Retry and verify QuickBooks acceptance
    $outboxEventId = DB::table('domain_outbox_events')
        ->where('aggregate_type', 'commission_payout')
        ->where('aggregate_id', $payout->id)
        ->where('event_type', 'sales.commission.accounting_ready')
        ->value('id');

    actingAs($actor, 'api')->postJson('/api/sales/commission-payouts/'.$payout->id.'/accounting-delivery/verify-quickbooks', [
        'source_event_id' => $outboxEventId,
        'provider_transaction_id' => 'QB-TXN-998877',
        'provider_response_checksum' => hash('sha256', 'qb-ok'),
        'idempotency_key' => (string) Str::uuid(),
    ])->assertCreated()
        ->assertJsonPath('data.status', 'accepted')
        ->assertJsonPath('data.verification_source', 'quickbooks')
        ->assertJsonPath('data.provider_transaction_id', 'QB-TXN-998877');

    expect($payout->fresh()->accounting_status)->toBe('delivered');
});

it('enforces role and scope boundaries across payroll inputs, bank statements, and commission delivery', function () {
    [$admin] = hr_seed_admin_actor();

    $limitedUser = User::factory()->create();
    $limitedStaff = Staff::factory()->create(['user_id' => $limitedUser->id]);
    \App\Models\UserContext::create([
        'user_id' => $limitedUser->id,
        'context_type' => 'staff',
        'context_id' => $limitedStaff->id,
        'is_active' => true,
        'created_user_id' => $admin->id,
    ]);
    $limitedUser->givePermissionTo(Permission::findByName('hr.payroll-inputs.view', 'api'));
    $limitedUser->givePermissionTo(Permission::findByName('sales.commission-statements.view', 'api'));

    $otherStaff = Staff::factory()->create();
    $fact = PayrollInputFact::create([
        'staff_id' => $otherStaff->id,
        'fact_kind' => 'attendance_payable_minutes_adjustment',
        'effective_date' => '2026-12-02',
        'quantity_minutes' => 30,
        'source_type' => 'attendance_correction',
        'source_id' => (string) Str::uuid(),
        'status' => 'staged',
        'is_late' => false,
        'source_snapshot' => ['delta_minutes' => 30],
        'fact_checksum' => hash('sha256', 'scope-fact'),
        'created_by' => $admin->id,
    ]);

    // View-only user cannot submit payroll inputs
    actingAs($limitedUser, 'api')->postJson('/api/hr/workforce/payroll-inputs/submit', [
        'fact_ids' => [$fact->id],
        'idempotency_key' => (string) Str::uuid(),
    ])->assertForbidden();

    // Even with manage permission, cannot submit another staff member's payroll input outside scope
    $limitedUser->givePermissionTo(Permission::findByName('hr.payroll-inputs.manage', 'api'));
    actingAs($limitedUser, 'api')->postJson('/api/hr/workforce/payroll-inputs/submit', [
        'fact_ids' => [$fact->id],
        'idempotency_key' => (string) Str::uuid(),
    ])->assertForbidden();

    // Cannot import bank statements or verify QuickBooks without dedicated permissions
    actingAs($limitedUser, 'api')->postJson('/api/sales/bank-statements/import', [
        'statement_reference' => 'UNAUTH-STMT',
        'bank_account_label' => 'Test',
        'currency' => 'LKR',
        'statement_date' => '2026-12-02',
        'idempotency_key' => (string) Str::uuid(),
        'lines' => [['transaction_date' => '2026-12-02', 'reference' => 'X', 'amount' => 100]],
    ])->assertForbidden();

    $payout = SalesCommissionPayout::create([
        'staff_id' => $otherStaff->id,
        'payout_number' => 'SCP-'.Str::uuid(),
        'amount_lkr' => 500,
        'payment_method' => 'bank',
        'payment_account_snapshot' => ['holder' => 'Other'],
        'payment_reference' => 'unauth-'.Str::uuid(),
        'paid_at' => now(),
        'status' => 'confirmed',
        'accounting_status' => 'pending',
        'paid_by' => $admin->id,
        'idempotency_key' => (string) Str::uuid(),
        'request_payload_checksum' => str_repeat('b', 64),
    ]);

    actingAs($limitedUser, 'api')->postJson('/api/sales/commission-payouts/'.$payout->id.'/accounting-delivery/verify-quickbooks', [
        'source_event_id' => (string) Str::uuid(),
        'provider_transaction_id' => 'QB-1',
        'provider_response_checksum' => hash('sha256', 'x'),
        'idempotency_key' => (string) Str::uuid(),
    ])->assertForbidden();
});
