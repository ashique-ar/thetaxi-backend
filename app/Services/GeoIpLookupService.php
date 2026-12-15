<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeoIpLookupService
{
    public function locate(?string $ip, ?string $edgeCountry = null): array
    {
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return ['country' => 'Local', 'city' => 'Local', 'source' => 'loopback'];
        }

        $edgeCountry = is_string($edgeCountry) && preg_match('/^[A-Z]{2}$/i', trim($edgeCountry))
            && strtoupper(trim($edgeCountry)) !== 'XX' ? strtoupper(trim($edgeCountry)) : null;
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['country' => $edgeCountry ?? 'Unknown', 'city' => 'Unknown', 'source' => $edgeCountry ? 'cloudflare' : 'unresolved'];
        }

        $cacheKey = 'short-url-geo:' . hash('sha256', $ip);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['country'], $cached['city'], $cached['source'])) return $cached;

        foreach (['ipapi', 'ipwhois'] as $provider) {
            try {
                $response = $provider === 'ipapi'
                    ? Http::timeout(1.5)->acceptJson()->get('https://ipapi.co/' . rawurlencode($ip) . '/json/')
                    : Http::timeout(1.5)->acceptJson()->get('https://ipwho.is/' . rawurlencode($ip));
                if (!$response->successful() || !is_array($data = $response->json())) continue;

                if ($provider === 'ipapi' && empty($data['error']) && !empty($data['country_name'])) {
                    $location = [
                        'country' => (string) $data['country_name'],
                        'city' => trim((string) ($data['city'] ?? '')) ?: 'Unknown',
                        'source' => 'ipapi',
                    ];
                    Cache::put($cacheKey, $location, now()->addDay());
                    return $location;
                }

                if ($provider === 'ipwhois' && ($data['success'] ?? false) && !empty($data['country'])) {
                    $location = [
                        'country' => (string) $data['country'],
                        'city' => trim((string) ($data['city'] ?? '')) ?: 'Unknown',
                        'source' => 'ipwhois',
                    ];
                    Cache::put($cacheKey, $location, now()->addDay());
                    return $location;
                }
            } catch (\Throwable $exception) {
                Log::debug('Short URL GeoIP provider request failed', ['provider' => $provider, 'error' => $exception->getMessage()]);
            }
        }

        $location = ['country' => $edgeCountry ?? 'Unknown', 'city' => 'Unknown', 'source' => $edgeCountry ? 'cloudflare' : 'unresolved'];
        Cache::put($cacheKey, $location, now()->addMinutes(5));
        return $location;
    }
}
