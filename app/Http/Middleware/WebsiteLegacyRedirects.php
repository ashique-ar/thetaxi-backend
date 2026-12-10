<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebsiteLegacyRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404
            || (!$request->isMethod('GET') && !$request->isMethod('HEAD'))
            || $request->expectsJson()) {
            return $response;
        }

        $path = '/' . ltrim($request->path(), '/');
        try {
            $savedRedirects = app(\App\Services\WebsiteSettingsService::class)->get('website_legacy_redirects');
            $redirects = $savedRedirects === null || $savedRedirects === ''
                ? config('app.legacy_redirects', [])
                : json_decode((string) $savedRedirects, true);
        } catch (\Throwable) {
            $redirects = config('app.legacy_redirects', []);
        }
        if (!is_array($redirects)) {
            return $response;
        }

        $target = $redirects[$path] ?? null;

        if (!is_string($target)
            || strlen($target) > 2048
            || !str_starts_with($target, '/')
            || str_starts_with($target, '//')
            || str_contains($target, '\\')
            || preg_match('/[\x00-\x20]/', $target)) {
            return $response;
        }

        $targetParts = parse_url($target);
        $targetPath = $targetParts['path'] ?? null;
        if (!is_string($targetPath)
            || !str_starts_with($targetPath, '/')
            || str_starts_with($targetPath, '//')
            || $targetPath === $path
            || array_key_exists($targetPath, $redirects)) {
            return $response;
        }

        $configuredQuery = [];
        parse_str((string) ($targetParts['query'] ?? ''), $configuredQuery);
        $query = array_merge($request->query->all(), $configuredQuery);
        $location = $targetPath . ($query ? '?' . http_build_query($query) : '');
        if (isset($targetParts['fragment'])) {
            $location .= '#' . $targetParts['fragment'];
        }

        return redirect()->to($location, 301);
    }
}
