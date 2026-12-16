<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_dispositions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->string('disposition_type', 30)->index();
            $table->string('reference')->unique();
            $table->uuid('idempotency_key')->unique();
            $table->string('request_checksum', 64);
            $table->string('reason_code', 40);
            $table->text('reason');
            $table->timestamp('effective_at');
            $table->foreignUuid('owner_id_at_disposition')->nullable()->constrained('vehicle_owners')->nullOnDelete();
            $table->string('owner_name_snapshot')->nullable();
            $table->json('vehicle_snapshot')->nullable();
            $table->string('agreement_status_at_disposition', 30)->nullable();
            $table->date('agreement_start_date_at_disposition')->nullable();
            $table->date('agreement_end_date_at_disposition')->nullable();
            $table->foreignUuid('buyer_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('buyer_name')->nullable();
            $table->text('buyer_identity_number')->nullable();
            $table->string('buyer_phone')->nullable();
            $table->decimal('sale_amount', 14, 2)->nullable();
            $table->string('currency', 3)->default('LKR');
            $table->string('settlement_direction', 40)->nullable();
            $table->decimal('settlement_amount', 14, 2)->default(0);
            $table->unsignedBigInteger('odometer')->nullable();
            $table->string('condition_status', 40)->nullable();
            $table->text('condition_notes')->nullable();
            $table->string('location')->nullable();
            $table->string('handover_recipient')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at');
            $table->foreignUuid('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vehicle_id', 'effective_at'], 'vehicle_disposition_vehicle_date_idx');
        });

        Schema::create('vehicle_disposition_documents', function (Blueprint $table) {
            $table->foreignUuid('vehicle_disposition_id')->constrained('vehicle_dispositions')->restrictOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['vehicle_disposition_id', 'document_id'], 'vehicle_disposition_document_pk');
        });

        Schema::create('vehicle_disposition_settlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_disposition_id')->constrained('vehicle_dispositions')->restrictOnDelete();
            $table->string('direction', 40);
            $table->decimal('amount', 14, 2);
            $table->string('request_checksum', 64);
            $table->date('settlement_date');
            $table->string('payment_method', 40);
            $table->string('reference')->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->string('status', 30)->default('recorded')->index();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reversal_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vehicle_disposition_id', 'settlement_date'], 'vehicle_disposition_settlement_date_idx');
        });

        Schema::create('vehicle_disposition_settlement_documents', function (Blueprint $table) {
            $table->foreignUuid('vehicle_disposition_settlement_id')->constrained('vehicle_disposition_settlements')->restrictOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['vehicle_disposition_settlement_id', 'document_id'], 'vehicle_disposition_settlement_document_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_disposition_settlement_documents');
        Schema::dropIfExists('vehicle_disposition_settlements');
        Schema::dropIfExists('vehicle_disposition_documents');
        Schema::dropIfExists('vehicle_dispositions');
    }
};
