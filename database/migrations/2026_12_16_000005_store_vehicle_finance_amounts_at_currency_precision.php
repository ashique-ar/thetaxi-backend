<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('acquisition_cost', 18, 4)->nullable()->change();
        });
        Schema::table('vehicle_dispositions', function (Blueprint $table) {
            $table->decimal('sale_amount', 18, 4)->nullable()->change();
            $table->decimal('settlement_amount', 18, 4)->default(0)->change();
        });
        Schema::table('vehicle_disposition_settlements', function (Blueprint $table) {
            $table->decimal('amount', 18, 4)->change();
        });
    }

    public function down(): void
    {
        $precisionLoss = DB::table('vehicles')->whereNotNull('acquisition_cost')->whereRaw('acquisition_cost <> ROUND(acquisition_cost, 2)')->exists()
            || DB::table('vehicle_dispositions')->whereNotNull('sale_amount')->whereRaw('sale_amount <> ROUND(sale_amount, 2)')->exists()
            || DB::table('vehicle_dispositions')->whereRaw('settlement_amount <> ROUND(settlement_amount, 2)')->exists()
            || DB::table('vehicle_disposition_settlements')->whereRaw('amount <> ROUND(amount, 2)')->exists();
        if ($precisionLoss) {
            throw new RuntimeException('Vehicle finance amounts contain currency precision beyond two decimal places; reconcile them before rolling back this migration.');
        }

        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('acquisition_cost', 14, 2)->nullable()->change();
        });
        Schema::table('vehicle_dispositions', function (Blueprint $table) {
            $table->decimal('sale_amount', 14, 2)->nullable()->change();
            $table->decimal('settlement_amount', 14, 2)->default(0)->change();
        });
        Schema::table('vehicle_disposition_settlements', function (Blueprint $table) {
            $table->decimal('amount', 14, 2)->change();
        });
    }
};
