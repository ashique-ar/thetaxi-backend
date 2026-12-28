<?php

use App\Console\Commands\MonitorDriverNotifications;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Schema::dropIfExists('driver_assignment_notifications');
    Schema::dropIfExists('driver_assignments');
    Schema::dropIfExists('booking_items');
    Schema::dropIfExists('bookings');

    Schema::create('bookings', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('status');
    });
    Schema::create('booking_items', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('status');
    });
    Schema::create('driver_assignments', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('booking_id');
        $table->uuid('booking_item_id')->nullable();
        $table->string('status');
        $table->timestamp('assigned_to')->nullable();
    });
    Schema::create('driver_assignment_notifications', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('assignment_id');
        $table->timestamp('delivered_at')->nullable();
        $table->timestamp('acknowledged_at')->nullable();
        $table->timestamp('fallback_due_at')->nullable();
        $table->timestamp('fallback_checked_at')->nullable();
        $table->json('meta')->nullable();
        $table->timestamp('created_at')->nullable();
    });
});

afterEach(function (): void {
    Schema::dropIfExists('driver_assignment_notifications');
    Schema::dropIfExists('driver_assignments');
    Schema::dropIfExists('booking_items');
    Schema::dropIfExists('bookings');
});

it('ignores stale notifications for expired assignments and terminal trips', function (): void {
    $now = now()->subMinutes(15);
    DB::table('bookings')->insert([
        ['id' => 'booking-active', 'status' => 'confirmed'],
        ['id' => 'booking-done', 'status' => 'completed'],
    ]);
    DB::table('booking_items')->insert([
        ['id' => 'item-done', 'status' => 'completed'],
    ]);
    DB::table('driver_assignments')->insert([
        ['id' => 'assignment-active', 'booking_id' => 'booking-active', 'booking_item_id' => null, 'status' => 'active', 'assigned_to' => now()->addHour()],
        ['id' => 'assignment-done', 'booking_id' => 'booking-done', 'booking_item_id' => null, 'status' => 'active', 'assigned_to' => now()->addHour()],
        ['id' => 'assignment-item-done', 'booking_id' => 'booking-active', 'booking_item_id' => 'item-done', 'status' => 'active', 'assigned_to' => now()->addHour()],
        ['id' => 'assignment-expired', 'booking_id' => 'booking-active', 'booking_item_id' => null, 'status' => 'active', 'assigned_to' => now()->subHour()],
    ]);
    foreach (['assignment-active', 'assignment-done', 'assignment-item-done', 'assignment-expired'] as $index => $assignmentId) {
        DB::table('driver_assignment_notifications')->insert([
            'id' => 'notification-'.$index,
            'assignment_id' => $assignmentId,
            'delivered_at' => null,
            'acknowledged_at' => null,
            'fallback_due_at' => $now,
            'fallback_checked_at' => null,
            'created_at' => $now,
        ]);
    }

    $command = new MonitorDriverNotifications;
    $staleDeliveries = new ReflectionMethod($command, 'countStaleDeliveries');
    $stuckFallbacks = new ReflectionMethod($command, 'countStuckFallbacks');

    expect($staleDeliveries->invoke($command))->toBe(1)
        ->and($stuckFallbacks->invoke($command))->toBe(1);
});
