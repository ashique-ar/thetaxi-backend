<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vehicle_unavailability_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->json('service_type_ids')->nullable();
            $table->json('vehicle_group_ids')->nullable();
            $table->json('applicable_contexts');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('action', 20)->default('hide');
            $table->boolean('is_active')->default(true);
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'valid_from', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_unavailability_rules');
    }
};
