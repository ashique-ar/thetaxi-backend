<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('staff_payment_links', function (Blueprint $table) {
            $table->boolean('customer_entry_required')->default(true);
            $table->text('customer_contact')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_payment_links', function (Blueprint $table) {
            $table->dropColumn(['customer_entry_required', 'customer_contact']);
        });
    }
};
