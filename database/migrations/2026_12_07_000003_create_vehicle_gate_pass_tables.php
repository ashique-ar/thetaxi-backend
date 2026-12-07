<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_gate_passes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('pass_number', 32)->unique();
            $table->uuid('vehicle_id')->index();
            $table->foreign('vehicle_id')->references('id')->on('vehicles');
            $table->uuid('booking_id')->nullable()->index();
            $table->uuid('booking_item_id')->nullable()->index();
            $table->uuid('requester_id')->index();
            $table->uuid('approver_id')->nullable();
            $table->uuid('exit_officer_id')->nullable();
            $table->uuid('return_officer_id')->nullable();
            $table->uuid('resolver_id')->nullable();
            $table->string('reason_type', 40);
            $table->string('destination');
            $table->text('purpose');
            $table->string('driver_name');
            $table->string('driver_contact')->nullable();
            $table->timestampTz('expected_departure_at');
            $table->timestampTz('expected_return_at');
            $table->timestampTz('actual_departure_at')->nullable();
            $table->timestampTz('actual_return_at')->nullable();
            $table->unsignedInteger('odometer_out')->nullable();
            $table->unsignedInteger('odometer_in')->nullable();
            $table->json('exit_condition')->nullable();
            $table->json('return_condition')->nullable();
            $table->text('decision_note')->nullable();
            $table->text('exception_note')->nullable();
            $table->text('resolution_note')->nullable();
            $table->string('status', 32)->index();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vehicle_id', 'status']);
            $table->index(['status', 'expected_return_at']);
        });

        Schema::create('vehicle_gate_pass_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('gate_pass_id')->index();
            $table->foreign('gate_pass_id')->references('id')->on('vehicle_gate_passes');
            $table->uuid('actor_id')->nullable()->index();
            $table->string('event_type', 40);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_gate_pass_events');
        Schema::dropIfExists('vehicle_gate_passes');
    }
};
