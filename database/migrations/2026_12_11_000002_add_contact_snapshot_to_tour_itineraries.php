<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tour_itineraries', 'contact_snapshot')) {
            Schema::table('tour_itineraries', function (Blueprint $table): void {
                $table->json('contact_snapshot')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tour_itineraries', 'contact_snapshot')) {
            Schema::table('tour_itineraries', function (Blueprint $table): void {
                $table->dropColumn('contact_snapshot');
            });
        }
    }
};
