<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_telemetry_minutes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('minute_bucket');
            $table->string('route_key', 190);
            $table->unsignedInteger('request_count')->default(0);
            $table->decimal('response_time_sum_ms', 16, 3)->default(0);
            $table->decimal('database_query_time_sum_ms', 16, 3)->default(0);
            $table->unsignedInteger('cache_hits')->default(0);
            $table->unsignedInteger('cache_misses')->default(0);
            $table->text('cache_keys_json')->nullable();
            $table->timestamps();
            $table->unique(['minute_bucket', 'route_key'], 'performance_telemetry_minute_route_unique');
            $table->index('minute_bucket', 'performance_telemetry_minute_bucket_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_telemetry_minutes');
    }
};
