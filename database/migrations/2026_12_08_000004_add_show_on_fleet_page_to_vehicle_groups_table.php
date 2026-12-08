<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicle_groups', 'show_on_fleet_page')) {
            Schema::table('vehicle_groups', function (Blueprint $table) {
                $table->boolean('show_on_fleet_page')->default(false)->after('is_featured');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicle_groups', 'show_on_fleet_page')) {
            Schema::table('vehicle_groups', function (Blueprint $table) {
                $table->dropColumn('show_on_fleet_page');
            });
        }
    }
};
