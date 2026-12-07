<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_payment_links', function (Blueprint $table): void {
            $table->string('creation_source', 32)->default('system')->after('type');
            $table->string('payment_purpose', 32)->default('booking_payment')->after('creation_source');
            $table->string('gateway_order_id')->nullable()->after('payment_purpose')->index();
            $table->string('email_status', 24)->nullable()->after('access_count');
            $table->string('email_sent_to')->nullable()->after('email_status');
            $table->timestamp('email_sent_at')->nullable()->after('email_sent_to');
            $table->string('payment_transaction_id')->nullable()->after('email_sent_at');
            $table->timestamp('paid_at')->nullable()->after('payment_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('pending_payment_links', function (Blueprint $table): void {
            $table->dropColumn(['creation_source', 'payment_purpose', 'gateway_order_id', 'email_status', 'email_sent_to', 'email_sent_at', 'payment_transaction_id', 'paid_at']);
        });
    }
};
