<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_ntr_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignUuid('vehicle_owner_id')->nullable()->constrained('vehicle_owners')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('reason', 255);
            $table->text('notes')->nullable();
            $table->string('previous_availability_status', 50)->nullable();
            $table->foreignUuid('started_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('ended_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vehicle_id', 'started_at']);
            $table->index(['vehicle_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_ntr_periods');
    }
};
