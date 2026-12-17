<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('vehicle_group_service_pricing_settings', 'is_active')) {
            Schema::table('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
                $table->boolean('is_active')->default(true)->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicle_group_service_pricing_settings', 'is_active')) {
            Schema::table('vehicle_group_service_pricing_settings', function (Blueprint $table): void {
                $table->dropColumn('is_active');
            });
        }
    }
};
