<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_payment_links', function (Blueprint $table): void {
            $table->string('reference', 160)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('staff_payment_links', function (Blueprint $table): void {
            $table->dropColumn('reference');
        });
    }
};
