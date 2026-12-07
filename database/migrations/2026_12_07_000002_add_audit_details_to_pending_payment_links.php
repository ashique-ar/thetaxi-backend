<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pending_payment_links', function (Blueprint $table): void {
            $table->string('payment_purpose', 32)->default('booking_payment')->after('creation_source');
            $table->string('gateway_order_id')->nullable()->after('payment_purpose')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pending_payment_links', function (Blueprint $table): void {
            $table->dropColumn(['creation_source', 'payment_purpose', 'gateway_order_id', 'email_status', 'email_sent_to', 'email_sent_at', 'payment_transaction_id', 'paid_at']);
        });
    }
};
