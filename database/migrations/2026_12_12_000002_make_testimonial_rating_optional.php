<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('testimonials') || ! Schema::hasColumn('testimonials', 'rating')) {
            return;
        }

        Schema::table('testimonials', function (Blueprint $table): void {
            $table->integer('rating')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // Keep the column nullable so rolling back code cannot require or invent a score.
    }
};
