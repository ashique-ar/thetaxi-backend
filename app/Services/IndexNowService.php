<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class IndexNowService
{
    public function submit(string ...$urls): void
    {
        $key = (string) config('services.indexnow.key');
        if (! preg_match('/^[A-Fa-f0-9-]{8,128}$/', $key) || ! $urls) {
            return;
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urls = array_values(array_unique(array_filter($urls, static fn ($url) =>
            is_string($url)
            && parse_url($url, PHP_URL_HOST) === $host
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
        )));
        if (! $host || ! $urls) {
            return;
        }

        try {
            $response = Http::timeout(5)->post('https://api.indexnow.org/indexnow', [
                'host' => $host,
                'key' => $key,
                'keyLocation' => rtrim((string) config('app.url'), '/') . '/' . $key . '.txt',
                'urlList' => $urls,
            ]);

            if (! $response->successful()) {
                Log::warning('IndexNow submission failed', ['status' => $response->status(), 'host' => $host]);
            }
        } catch (Throwable $exception) {
            Log::warning('IndexNow submission errored', ['host' => $host, 'error' => $exception->getMessage()]);
        }
    }
}
