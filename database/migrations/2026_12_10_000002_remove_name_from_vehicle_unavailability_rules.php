<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('vehicle_unavailability_rules', 'name')) {
            Schema::table('vehicle_unavailability_rules', fn (Blueprint $table) => $table->dropColumn('name'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('vehicle_unavailability_rules') && !Schema::hasColumn('vehicle_unavailability_rules', 'name')) {
            Schema::table('vehicle_unavailability_rules', fn (Blueprint $table) => $table->string('name')->nullable());
        }
    }
};
