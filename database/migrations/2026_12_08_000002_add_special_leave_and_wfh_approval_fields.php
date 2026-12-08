<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_leave_types', function (Blueprint $table) {
            $table->boolean('deduct_from_balance')->default(true)->after('paid');
            $table->boolean('requires_director_approval')->default(false)->after('deduct_from_balance');
        });

        Schema::table('hr_leave_requests', function (Blueprint $table) {
            $table->boolean('is_special_request')->default(false)->after('unit');
            $table->boolean('deduct_from_balance')->default(true)->after('is_special_request');
        });

        Schema::table('hr_work_requests', function (Blueprint $table) {
            $table->uuid('current_approver_staff_id')->nullable()->after('requested_by');
            $table->unsignedSmallInteger('approval_level')->default(1)->after('current_approver_staff_id');
            $table->boolean('requires_director_approval')->default(false)->after('approval_level');
        });
    }

    public function down(): void
    {
        Schema::table('hr_work_requests', function (Blueprint $table) {
            $table->dropColumn(['current_approver_staff_id', 'approval_level', 'requires_director_approval']);
        });

        Schema::table('hr_leave_requests', function (Blueprint $table) {
            $table->dropColumn(['is_special_request', 'deduct_from_balance']);
        });

        Schema::table('hr_leave_types', function (Blueprint $table) {
            $table->dropColumn(['deduct_from_balance', 'requires_director_approval']);
        });
    }
};
