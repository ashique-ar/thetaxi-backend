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
            $savedRedirects = app(\App\Services\WebsiteSettingsService::class)->get('website_legacy_redirects', '__use_legacy_config__');
            $redirects = $savedRedirects === '__use_legacy_config__'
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
            || !str_starts_with($target, '/')
            || str_starts_with($target, '//')
            || str_contains($target, '\\')
            || $target === $path
            || array_key_exists($target, $redirects)) {
            return $response;
        }

        $query = $request->getQueryString();

        return redirect()->to($target . ($query ? '?' . $query : ''), 301);
    }
}
