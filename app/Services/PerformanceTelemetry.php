<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class PerformanceTelemetry
{
    private bool $active = false;
    private ?int $requestStartedAtNs = null;
    private ?float $responseTimeMs = null;
    private float $queryTimeMs = 0;
    private int $cacheHits = 0;
    private int $cacheMisses = 0;
    private array $cacheKeys = [];

    public function start(): void
    {
        $this->requestStartedAtNs = hrtime(true);
        $this->responseTimeMs = null;
        $this->active = true;
        $this->queryTimeMs = 0;
        $this->cacheHits = 0;
        $this->cacheMisses = 0;
        $this->cacheKeys = [];
    }

    public function responseReady(): void
    {
        if ($this->requestStartedAtNs === null || $this->responseTimeMs !== null) return;

        $this->responseTimeMs = max(0, round((hrtime(true) - $this->requestStartedAtNs) / 1_000_000, 3));
        $this->active = false;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function recordQuery(QueryExecuted $query): void
    {
        if ($this->active) {
            $this->queryTimeMs += max(0, (float) $query->time);
        }
    }

    public function recordCacheHit(string $store, string $key, mixed $value): void
    {
        if (!$this->active) return;
        $this->cacheHits++;
        $this->recordCacheKey($store, $key, 1, 0, $this->estimateBytes($value));
    }

    public function recordCacheMiss(string $store, string $key): void
    {
        if (!$this->active) return;
        $this->cacheMisses++;
        $this->recordCacheKey($store, $key, 0, 1, null);
    }

    public function finish(Request $request, Response $response): void
    {
        $this->responseReady();
        if ($this->isExcluded($request) || !Schema::hasTable('performance_telemetry_minutes')) return;

        $route = $request->route();
        $routeKey = $route?->getName() ?: ($request->method() . ' ' . ($route?->uri() ?: $this->normalizedPath($request)));
        $routeKey = mb_substr($routeKey, 0, 190);
        $now = now();
        $bucket = $now->copy()->startOfMinute()->timestamp;
        $connection = DB::connection();

        $responseTimeMs = $this->responseTimeMs ?? 0;
        $connection->transaction(function () use ($connection, $bucket, $routeKey, $now, $responseTimeMs): void {
            $table = $connection->table('performance_telemetry_minutes');
            $table->insertOrIgnore([
                'minute_bucket' => $bucket,
                'route_key' => $routeKey,
                'request_count' => 0,
                'response_time_sum_ms' => 0,
                'database_query_time_sum_ms' => 0,
                'cache_hits' => 0,
                'cache_misses' => 0,
                'cache_keys_json' => '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = $table->where('minute_bucket', $bucket)->where('route_key', $routeKey)->lockForUpdate()->first();
            if (!$row) return;

            $keys = json_decode((string) $row->cache_keys_json, true);
            $keys = is_array($keys) ? $keys : [];
            foreach ($this->cacheKeys as $keyHash => $event) {
                if (!isset($keys[$keyHash])) {
                    if (count($keys) >= 100) continue;
                    $keys[$keyHash] = ['name' => $event['name'], 'hits' => 0, 'misses' => 0, 'bytes' => null];
                }
                $keys[$keyHash]['hits'] += $event['hits'];
                $keys[$keyHash]['misses'] += $event['misses'];
                if ($event['bytes'] !== null) {
                    $keys[$keyHash]['bytes'] = max((int) ($keys[$keyHash]['bytes'] ?? 0), $event['bytes']);
                }
            }

            $table->where('id', $row->id)->update([
                'request_count' => DB::raw('request_count + 1'),
                'response_time_sum_ms' => DB::raw('response_time_sum_ms + ' . (float) $responseTimeMs),
                'database_query_time_sum_ms' => DB::raw('database_query_time_sum_ms + ' . (float) round($this->queryTimeMs, 3)),
                'cache_hits' => DB::raw('cache_hits + ' . $this->cacheHits),
                'cache_misses' => DB::raw('cache_misses + ' . $this->cacheMisses),
                'cache_keys_json' => json_encode($keys, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
        });

    }

    public function metrics(int $hours = 24): array
    {
        $from = now()->subHours(max(1, min(720, $hours)))->startOfMinute()->timestamp;
        $rows = DB::table('performance_telemetry_minutes')->where('minute_bucket', '>=', $from)->get();
        $requests = (int) $rows->sum('request_count');
        $hits = (int) $rows->sum('cache_hits');
        $misses = (int) $rows->sum('cache_misses');
        $routeMetrics = $rows->groupBy('route_key')->map(function ($routeRows): ?float {
            $count = (int) $routeRows->sum('request_count');
            return $count > 0 ? round((float) $routeRows->sum('response_time_sum_ms') / $count, 2) : null;
        })->filter(fn ($value) => $value !== null)->sortKeys();

        return [
            'period_hours' => max(1, min(720, $hours)),
            'request_samples' => $requests,
            'cache_event_samples' => $hits + $misses,
            'cache_miss_rate' => ($hits + $misses) > 0 ? round($misses / ($hits + $misses) * 100, 2) : null,
            'cache_hit_rate' => ($hits + $misses) > 0 ? round($hits / ($hits + $misses) * 100, 2) : null,
            'average_response_time' => $requests > 0 ? round((float) $rows->sum('response_time_sum_ms') / $requests, 2) : null,
            'route_response_times' => $routeMetrics->all(),
            'database_query_time' => $requests > 0 ? round((float) $rows->sum('database_query_time_sum_ms') / $requests, 2) : null,
        ];
    }

    public function cacheKeySummary(int $hours = 24): array
    {
        $from = now()->subHours(max(1, min(720, $hours)))->startOfMinute()->timestamp;
        $rows = DB::table('performance_telemetry_minutes')
            ->where('minute_bucket', '>=', $from)
            ->pluck('cache_keys_json');
        $keys = [];
        foreach ($rows as $json) {
            $decoded = json_decode((string) $json, true);
            if (!is_array($decoded)) continue;
            foreach ($decoded as $hash => $value) {
                $keys[$hash] ??= ['name' => $value['name'] ?? 'Cache key', 'hits' => 0, 'misses' => 0, 'bytes' => null];
                $keys[$hash]['hits'] += (int) ($value['hits'] ?? 0);
                $keys[$hash]['misses'] += (int) ($value['misses'] ?? 0);
                if (is_numeric($value['bytes'] ?? null)) {
                    $keys[$hash]['bytes'] = max((int) ($keys[$hash]['bytes'] ?? 0), (int) $value['bytes']);
                }
            }
        }
        return $keys;
    }

    private function recordCacheKey(string $store, string $key, int $hits, int $misses, ?int $bytes): void
    {
        $appKey = trim((string) config('app.key'));
        if ($appKey === '') return;

        $hash = hash_hmac('sha256', $store . ':' . $key, $appKey);
        $label = 'Cache key ' . substr($hash, 0, 12);
        if (!isset($this->cacheKeys[$hash]) && count($this->cacheKeys) >= 100) return;
        $this->cacheKeys[$hash] ??= ['name' => $label, 'hits' => 0, 'misses' => 0, 'bytes' => null];
        $this->cacheKeys[$hash]['hits'] += $hits;
        $this->cacheKeys[$hash]['misses'] += $misses;
        if ($bytes !== null) {
            $this->cacheKeys[$hash]['bytes'] = max((int) ($this->cacheKeys[$hash]['bytes'] ?? 0), $bytes);
        }
    }

    private function estimateBytes(mixed $value): ?int
    {
        return is_string($value) || is_scalar($value) ? strlen((string) $value) : null;
    }

    private function isExcluded(Request $request): bool
    {
        return $request->is('api/system/performance', 'api/system/stats', 'api/system/health');
    }

    private function normalizedPath(Request $request): string
    {
        $path = preg_replace('/\b[0-9a-f]{8}-[0-9a-f-]{27,}\b/i', '{id}', $request->path()) ?? $request->path();
        $path = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '{email}', $path) ?? $path;
        return preg_replace('#(?<=/)\d{4,}(?=/|$)#', '{id}', $path) ?? $path;
    }
}
