<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_payroll_input_facts', function (Blueprint $t): void {
            $t->boolean('is_late')->default(false)->after('status');
            $t->uuid('outbox_id')->nullable()->after('is_late')->index();
            $t->foreignUuid('submitted_by')->nullable()->after('outbox_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at')->nullable()->after('submitted_by');
            $t->string('external_reference', 200)->nullable()->after('submitted_at');
            $t->text('rejection_reason')->nullable()->after('external_reference');
            $t->timestamp('reconciled_at')->nullable()->after('rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('hr_payroll_input_facts', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('submitted_by');
            $t->dropColumn([
                'is_late',
                'outbox_id',
                'submitted_at',
                'external_reference',
                'rejection_reason',
                'reconciled_at',
            ]);
        });
    }
};
