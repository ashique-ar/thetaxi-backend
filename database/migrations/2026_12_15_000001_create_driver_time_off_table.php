<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_time_off', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('driver_id')->index();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->index();
            $table->string('status', 20)->default('approved')->index();
            $table->string('reason', 500)->nullable();
            $table->uuid('created_user_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('driver_id')->references('id')->on('drivers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_time_off');
    }
};
