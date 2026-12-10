<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('vehicle_unavailability_rules', 'name')) {
            Schema::table('vehicle_unavailability_rules', fn (Blueprint $table) => $table->string('name')->nullable()->change());
        }
    }

    public function down(): void
    {
        // Keep this legacy column nullable so rollback does not fail for unnamed rules.
    }
};
