<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_gate_pass_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('gate_pass_id')->index();
            $table->foreign('gate_pass_id')->references('id')->on('vehicle_gate_passes');
            $table->string('disk', 40);
            $table->string('path');
            $table->string('file_name');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size');
            $table->uuid('uploaded_by')->nullable()->index();
            $table->uuid('created_user_id')->nullable();
            $table->uuid('updated_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_gate_pass_attachments');
    }
};
