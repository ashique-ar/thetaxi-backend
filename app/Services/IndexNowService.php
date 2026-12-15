<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Throwable;

class IndexNowService
{
    public function submit(string ...$urls): void
    {
        Cache::forget('sitemap:' . sha1((string) config('app.url')));

        // Prefer the installation setting so each client can manage search
        // notifications in the website settings. Keep the environment value
        // as a fallback for existing deployments.
        $key = (string) app(WebsiteSettingsService::class)->get(
            'indexnow_key',
            config('services.indexnow.key'),
        );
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

    public function submitVehicleGroup(string $id, string $name, ?string $slug, array $servicePages = []): void
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $vehicleSlug = $slug ?: \Illuminate\Support\Str::slug($name) ?: $id;
        $urls = [$baseUrl . route('vehicle.details.seo', ['vehicleSlug' => $vehicleSlug, 'id' => $id], false)];

        foreach ($servicePages as $page) {
            if (! empty($page['is_indexable']) && ! empty($page['slug']) && ! empty($page['title'])
                && ! empty($page['meta_description']) && ! empty($page['intro'])) {
                $urls[] = $baseUrl . route('vehicle.details.seo', [
                    'vehicleSlug' => $vehicleSlug,
                    'id' => $id,
                    'serviceSlug' => $page['slug'],
                ], false);
            }
        }

        $this->submit(...$urls);
    }
}
