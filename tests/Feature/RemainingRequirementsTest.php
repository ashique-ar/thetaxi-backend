<?php

use App\Models\IntegrationConnection;
use App\Models\Vehicle\Vehicle;
use App\Models\Vehicle\VehicleNtrPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('ntr proration deducts ntr days daily from monthly owner commitment', function () {
    $vehicle = new Vehicle([
        'payment_model' => 'fixed_monthly',
        'monthly_payment_commitment' => 30000,
    ]);

    $period = new VehicleNtrPeriod([
        'started_at' => CarbonImmutable::parse('2026-11-10 09:00:00'),
        'ended_at' => CarbonImmutable::parse('2026-11-15 18:00:00'),
    ]);

    $result = VehicleNtrPeriod::calculateProratedCommitment(
        $vehicle,
        CarbonImmutable::parse('2026-11-01'),
        CarbonImmutable::parse('2026-11-30'),
        collect([$period])
    );

    expect($result['total_days'])->toBe(30)
        ->and($result['ntr_days'])->toBe(6)
        ->and($result['payable_days'])->toBe(24)
        ->and($result['payable_commitment'])->toBe(24000.0)
        ->and($result['ntr_deduction'])->toBe(6000.0);
});

test('new migrations create expected tables and columns', function () {
    expect(Schema::hasTable('vehicle_ntr_periods'))->toBeTrue()
        ->and(Schema::hasColumns('hr_leave_types', ['deduct_from_balance', 'requires_director_approval']))->toBeTrue()
        ->and(Schema::hasColumns('hr_leave_requests', ['is_special_request', 'deduct_from_balance']))->toBeTrue()
        ->and(Schema::hasColumns('hr_work_requests', ['current_approver_staff_id', 'approval_level', 'requires_director_approval']))->toBeTrue()
        ->and(Schema::hasColumns('cms_content_types', ['inquiry_form_id', 'inquiry_enabled']))->toBeTrue();
});

test('3cx missed inbound hotline call auto-creates and links an inquiry', function () {
    $plainKey = Str::random(64);
    IntegrationConnection::create([
        'id' => (string) Str::uuid(),
        'provider' => '3cx',
        'name' => 'Test 3CX',
        'enabled' => true,
        'api_key_hash' => hash('sha256', $plainKey),
        'webhook_secret_hash' => hash('sha256', Str::random(64)),
    ]);

    app(\App\Services\WebsiteSettingsService::class)->set('feature_3cx_enabled', true);

    $response = $this->withHeaders([
        'X-Cassons-Integration-Key' => $plainKey,
    ])->postJson('/api/integrations/3cx/report-call', [
        'number' => '+94771234567',
        'call_type' => 'Missed',
        'direction' => 'Inbound',
        'queue_extension' => '800',
        'started_at' => '2026-12-08T08:00:00Z',
        'ended_at' => '2026-12-08T08:00:30Z',
    ]);

    $response->assertCreated()
        ->assertJsonPath('status', 'success')
        ->assertJsonStructure(['call_id', 'inquiry_id']);

    $inquiryId = $response->json('inquiry_id');
    expect($inquiryId)->not->toBeNull();
    $this->assertDatabaseHas('inquiries', [
        'id' => $inquiryId,
        'source' => 'hotline',
        'phone' => '+94771234567',
    ]);
});
