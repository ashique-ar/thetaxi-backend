<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('statement_reference', 120);
            $table->string('bank_account_label', 120);
            $table->string('currency', 3);
            $table->date('statement_date');
            $table->foreignUuid('imported_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 160)->unique();
            $table->char('payload_checksum', 64);
            $table->unsignedInteger('total_lines')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('ambiguous_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_id')->constrained('bank_statement_imports')->cascadeOnDelete();
            $table->unsignedInteger('line_number');
            $table->date('transaction_date');
            $table->string('reference', 160);
            $table->text('description')->nullable();
            $table->string('currency', 3);
            $table->decimal('amount', 14, 2);
            $table->string('match_status', 30)->index();
            $table->string('matched_type', 60)->nullable();
            $table->uuid('matched_id')->nullable();
            $table->foreignUuid('assigned_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->json('match_candidates')->nullable();
            $table->timestamps();

            $table->unique(['import_id', 'line_number']);
            $table->index(['match_status', 'assigned_to_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statement_imports');
    }
};
