<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PublicRuntimeConfigController extends Controller
{
    /**
     * Return only the Reverb values required by browser clients.
     * The app key is public by design; the secret and app ID stay server-side.
     */
    public function __invoke(): JsonResponse
    {
        $connection = config('broadcasting.connections.reverb', []);
        $options = is_array($connection['options'] ?? null) ? $connection['options'] : [];
        $key = trim((string) ($connection['key'] ?? ''));
        $host = trim((string) ($options['host'] ?? config('reverb.servers.reverb.hostname', '')));
        $scheme = strtolower((string) ($options['scheme'] ?? 'https')) === 'https'
            ? 'https'
            : 'http';
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = (int) ($options['port'] ?? $defaultPort);

        return response()->json([
            'status' => 'success',
            'data' => [
                'realtime' => [
                    'enabled' => $key !== '' && $host !== '',
                    'key' => $key,
                    'host' => $host,
                    'port' => $port > 0 ? $port : $defaultPort,
                    'scheme' => $scheme,
                ],
            ],
        ])->header('Cache-Control', 'no-store, max-age=0');
    }
}
