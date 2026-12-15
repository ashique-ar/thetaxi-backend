<?php

use App\Services\PerformanceTelemetry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    Schema::dropIfExists('performance_telemetry_minutes');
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
        $table->unique(['minute_bucket', 'route_key']);
    });
});

afterEach(function () {
    Schema::dropIfExists('performance_telemetry_minutes');
});

it('stores an opaque cache-key label without persisting the raw key', function () {
    $cacheKey = 'customer:billing:person@example.test';
    $telemetry = app(PerformanceTelemetry::class);

    $telemetry->start();
    $telemetry->recordCacheHit('redis', $cacheKey, ['status' => 'cached']);
    $telemetry->responseReady();
    usleep(150_000);
    $telemetry->finish(
        Request::create('/telemetry-check'),
        new Response('ok')
    );

    $row = DB::table('performance_telemetry_minutes')->first();
    $stored = (string) $row->cache_keys_json;
    $entries = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);
    $hash = hash_hmac('sha256', 'redis:' . $cacheKey, (string) config('app.key'));

    expect($stored)->not->toContain($cacheKey)
        ->and($entries[$hash]['name'])->toBe('Cache key ' . substr($hash, 0, 12))
        ->and($entries[$hash]['hits'])->toBe(1)
        ->and((float) $row->response_time_sum_ms)->toBeLessThan(100);
});

it('keeps aggregate cache counts when the app secret is unavailable', function () {
    config(['app.key' => '']);
    $telemetry = app(PerformanceTelemetry::class);

    $telemetry->start();
    $telemetry->recordCacheMiss('redis', 'customer:billing:person@example.test');
    $telemetry->responseReady();
    $telemetry->finish(Request::create('/telemetry-check'), new Response('ok'));

    $row = DB::table('performance_telemetry_minutes')->first();
    expect(json_decode((string) $row->cache_keys_json, true))->toBe([])
        ->and((int) $row->cache_misses)->toBe(1);
});

it('prunes only telemetry older than the requested retention period', function () {
    $now = now();
    foreach ([
        ['route_key' => 'old-route', 'minute_bucket' => $now->copy()->subDays(31)->timestamp],
        ['route_key' => 'recent-route', 'minute_bucket' => $now->copy()->subDays(29)->timestamp],
    ] as $row) {
        DB::table('performance_telemetry_minutes')->insert($row + [
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    $this->artisan('performance:prune-telemetry')->assertExitCode(0);

    expect(DB::table('performance_telemetry_minutes')->pluck('route_key')->all())
        ->toBe(['recent-route']);
});
