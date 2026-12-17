<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Intervention\Image\Laravel\Facades\Image;
use App\Models\Page;
use App\Models\NavigationMenu;
use App\Models\FooterLink;
use Carbon\Carbon;

class PerformanceOptimizationService
{
    protected int $defaultCacheTtl = 3600; // 1 hour
    protected array $imageFormats = ['webp', 'avif', 'jpg', 'png'];
    protected array $imageSizes = [
        'thumbnail' => [150, 150],
        'small' => [300, 300],
        'medium' => [600, 600],
        'large' => [1200, 1200],
        'xl' => [1920, 1080]
    ];

    /**
     * Get or cache page content with optimizations
     */
    public function getCachedPageContent(string $slug): ?array
    {
        $cacheKey = "page_content_{$slug}";

        return Cache::remember($cacheKey, $this->defaultCacheTtl, function () use ($slug) {
            $page = Page::where('slug', $slug)
                ->where('status', 'published')
                ->where('is_active', true)
                ->first();

            if (!$page) {
                return null;
            }

            // Optimize content
            $optimizedContent = $this->optimizeContent($page->content);

            return [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $optimizedContent,
                'excerpt' => $page->excerpt,
                'featured_image' => $this->getOptimizedImageUrl($page->featured_image),
                'seo_title' => $page->seo_title ?: $page->title,
                'seo_description' => $page->seo_description ?: $page->excerpt,
                'seo_keywords' => $page->seo_keywords,
                'published_at' => $page->published_at,
                'updated_at' => $page->updated_at,
                'cache_timestamp' => now()->toISOString()
            ];
        });
    }

    /**
     * Get cached navigation menu with optimizations
     */
    public function getCachedNavigation(string $location = 'header'): array
    {
        $cacheKey = "navigation_{$location}";

        return Cache::remember($cacheKey, $this->defaultCacheTtl, function () use ($location) {
            return NavigationMenu::where('location', $location)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->with([
                    'children' => function ($query) {
                        $query->where('is_active', true)->orderBy('sort_order');
                    }
                ])
                ->get()
                ->map(function ($menu) {
                    return [
                        'id' => $menu->id,
                        'title' => $menu->title,
                        'url' => $menu->url,
                        'icon' => $menu->icon,
                        'target' => $menu->target,
                        'children' => $menu->children->map(function ($child) {
                            return [
                                'id' => $child->id,
                                'title' => $child->title,
                                'url' => $child->url,
                                'icon' => $child->icon,
                                'target' => $child->target,
                            ];
                        })
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Get cached footer links with optimizations
     */
    public function getCachedFooterLinks(string $section = 'main'): array
    {
        $cacheKey = "footer_links_{$section}";

        return Cache::remember($cacheKey, $this->defaultCacheTtl, function () use ($section) {
            return FooterLink::where('section', $section)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
                ->map(function ($link) {
                    return [
                        'id' => $link->id,
                        'title' => $link->title,
                        'url' => $link->url,
                        'icon' => $link->icon,
                        'target' => $link->target,
                        'description' => $link->description,
                    ];
                })
                ->toArray();
        });
    }

    /**
     * Optimize content by processing images and links
     */
    protected function optimizeContent(string $content): string
    {
        // Add lazy loading to images
        $content = preg_replace_callback(
            '/<img([^>]+)>/i',
            function ($matches) {
                $img = $matches[0];

                // Add lazy loading if not present
                if (!strpos($img, 'loading=')) {
                    $img = str_replace('<img', '<img loading="lazy"', $img);
                }

                // Add responsive class if not present
                if (!strpos($img, 'class=')) {
                    $img = str_replace('<img', '<img class="img-responsive"', $img);
                } elseif (!strpos($img, 'img-responsive')) {
                    $img = str_replace('class="', 'class="img-responsive ', $img);
                }

                return $img;
            },
            $content
        );

        // Optimize external links
        $content = preg_replace_callback(
            '/<a([^>]+)href="([^"]*)"([^>]*)>/i',
            function ($matches) {
                $url = $matches[2];
                $beforeHref = $matches[1];
                $afterHref = $matches[3];

                // Add security attributes to external links
                if ($this->isExternalUrl($url)) {
                    $securityAttrs = '';
                    if (!strpos($afterHref, 'rel=')) {
                        $securityAttrs .= ' rel="noopener noreferrer"';
                    }
                    if (!strpos($afterHref, 'target=')) {
                        $securityAttrs .= ' target="_blank"';
                    }

                    return "<a{$beforeHref}href=\"{$url}\"{$afterHref}{$securityAttrs}>";
                }

                return $matches[0];
            },
            $content
        );

        return $content;
    }

    /**
     * Generate optimized image URLs with different sizes and formats
     */
    public function getOptimizedImageUrl(?string $imageUrl): ?array
    {
        if (!$imageUrl) {
            return null;
        }

        $srcset = app(ResponsiveMediaVariantService::class)->srcset($imageUrl);

        return [
            'original' => $imageUrl,
            'optimized' => [],
            'responsive_srcset' => $srcset ?? '',
        ];
    }

    /**
     * Check if URL is external
     */
    protected function isExternalUrl(string $url): bool
    {
        $parsedUrl = parse_url($url);

        if (!isset($parsedUrl['host'])) {
            return false; // Relative URL
        }

        $currentHost = request()->getHost();
        return $parsedUrl['host'] !== $currentHost;
    }

    /**
     * Clear specific cache keys
     */
    public function clearCache(array $keys = []): bool
    {
        if (empty($keys)) {
            // Clear all CMS-related cache
            $patterns = [
                'page_content_*',
                'navigation_*',
                'footer_links_*',
                'faq_*',
                'seo_*'
            ];

            foreach ($patterns as $pattern) {
                Cache::flush();
            }
        } else {
            foreach ($keys as $key) {
                Cache::forget($key);
            }
        }

        return true;
    }

    /**
     * Get cache statistics
     */
    public function getCacheStats(): array
    {
        $driver = (string) config('cache.default', 'unknown');
        $backend = $this->getCacheBackendStats($driver);
        $measured = app(PerformanceTelemetry::class)->metrics(24);
        $trackedKeys = app(PerformanceTelemetry::class)->cacheKeySummary();
        $topKeys = collect($trackedKeys)->map(fn ($item, $key) => [
            'name' => $item['name'],
            'hits' => (int) $item['hits'],
            'misses' => (int) $item['misses'],
            'size' => is_numeric($item['bytes'] ?? null)
                ? $this->formatBytes((float) $item['bytes'])
                : 'Not measured',
        ])->sortByDesc('hits')->take(10)->keyBy('name')->all();
        return [
            'driver' => $driver,
            'total_keys' => array_key_exists('total_keys', $backend) ? $backend['total_keys'] : count($trackedKeys),
            'tracked_keys' => count($trackedKeys),
            'total_size' => array_key_exists('total_size', $backend)
                ? $backend['total_size']
                : $this->formatBytes((float) array_sum(array_column($trackedKeys, 'bytes'))),
            'hit_rate' => $measured['cache_hit_rate'],
            'miss_rate' => $measured['cache_miss_rate'],
            'cache_event_samples' => $measured['cache_event_samples'],
            'top_keys' => $topKeys,
        ];
    }

    private function getCacheBackendStats(string $driver): array
    {
        if ($driver === 'database') {
            $store = config('cache.stores.database', []);
            $connection = DB::connection($store['connection'] ?? null);
            $table = $store['table'] ?? 'cache';
            if (!Schema::connection($store['connection'] ?? null)->hasTable($table)) {
                throw new \RuntimeException("The configured cache table [{$table}] does not exist.");
            }
            $entries = $connection->table($table)->where('expiration', '>', now()->timestamp);
            $lengthExpression = match ($connection->getDriverName()) {
                'sqlsrv' => 'DATALENGTH(value)',
                default => 'LENGTH(value)',
            };
            return [
                'total_keys' => (clone $entries)->count(),
                'total_size' => $this->formatBytes((float) (clone $entries)->sum($connection->raw($lengthExpression))),
            ];
        }

        if ($driver === 'file') {
            $path = config('cache.stores.file.path', storage_path('framework/cache/data'));
            if (!File::isDirectory($path)) return ['total_keys' => 0, 'total_size' => '0 B'];
            $keys = 0;
            $bytes = 0;
            foreach (File::allFiles($path) as $file) {
                $contents = @file_get_contents($file->getPathname());
                if (!is_string($contents) || strlen($contents) < 10) continue;
                if ((int) substr($contents, 0, 10) <= now()->timestamp) continue;
                $keys++;
                $bytes += strlen($contents);
            }
            return ['total_keys' => $keys, 'total_size' => $this->formatBytes((float) $bytes)];
        }

        if ($driver === 'redis') {
            $connectionName = config('cache.stores.redis.connection', 'cache');
            $redis = Redis::connection($connectionName);
            $prefix = (string) Cache::store($driver)->getStore()->getPrefix();
            $cursor = '0';
            $keys = 0;
            $bytes = 0;
            do {
                [$cursor, $batch] = $redis->scan($cursor, ['match' => $prefix . '*', 'count' => 500]);
                foreach ($batch ?: [] as $key) {
                    $keys++;
                    $value = $redis->get($key);
                    if (is_string($value)) $bytes += strlen($value);
                }
            } while ((string) $cursor !== '0');
            return ['total_keys' => $keys, 'total_size' => $this->formatBytes((float) $bytes)];
        }

        return [
            'total_keys' => null,
            'total_size' => 'Backend statistics are unavailable for the configured cache driver.',
        ];
    }

    /**
     * Optimize database queries for better performance
     */
    public function optimizeQueries(): array
    {
        $optimizations = [];

        // Add indexes if they don't exist
        $requiredIndexes = [
            'pages' => ['slug', 'status', 'is_active', 'published_at'],
            'navigation_menus' => ['location', 'is_active', 'sort_order'],
            'footer_links' => ['section', 'is_active', 'sort_order'],
            'faqs' => ['faq_category_id', 'is_active', 'sort_order'],
            'faq_categories' => ['is_active', 'sort_order']
        ];

        foreach ($requiredIndexes as $table => $columns) {
            foreach ($columns as $column) {
                // Check if index exists and add if needed
                $optimizations[] = "Index check for {$table}.{$column}";
            }
        }

        return $optimizations;
    }

    /**
     * Generate sitemap for SEO
     */
    public function generateSitemap(): string
    {
        $settings = app(\App\Services\WebsiteSettingsService::class);
        $indexable = $settings->get('seo_indexable', config('app.seo_indexable', true));
        if (!filter_var($indexable ?? config('app.seo_indexable', true), FILTER_VALIDATE_BOOLEAN)) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
            Cache::put('sitemap:' . sha1((string) config('app.url')), $xml, 86400);

            return $xml;
        }

        $urls = collect();

        // Include only service pages the current customer has configured.
        $serviceTypes = \App\Models\Service\ServiceType::publicContext()->active();
        $enabledLandingPages = ['home', 'contact', 'faq'];
        if ((clone $serviceTypes)->where('code', 'point_to_point')->exists()) {
            $enabledLandingPages[] = 'point-to-point';
        }
        if ((clone $serviceTypes)->where('code', 'day_rental')->exists()) {
            $enabledLandingPages[] = 'rate-chart';
        }
        if (app(\App\Services\WebsiteSettingsService::class)->getTourService(true)) {
            $enabledLandingPages[] = 'tours.index';

            $hasPublishedTourFaqs = \App\Models\Website\FAQCategory::query()
                ->where('slug', 'tours')
                ->where('is_active', true)
                ->whereHas('activeFaqs')
                ->exists();
            if ($hasPublishedTourFaqs) {
                $enabledLandingPages[] = 'tours.faqs';
            }
        }
        if (filter_var(app(\App\Services\WebsiteSettingsService::class)->get('fleet_page_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            $enabledLandingPages[] = 'fleet';
        }

        foreach ($enabledLandingPages as $routeName) {
            if (!\Illuminate\Support\Facades\Route::has($routeName)) {
                continue;
            }

            $urls->push([
                'loc' => route($routeName),
                'lastmod' => null,
                'changefreq' => 'weekly',
                'priority' => $routeName === 'home' ? '1.0' : '0.8'
            ]);
        }

        // CMS type indexes are public landing pages when the type has published content.
        $reservedCmsPaths = ['about', 'contact', 'inquiry', 'faq', 'point-to-point', 'corporate-transfers', 'rate-chart', 'fleet', 'checkout', 'search', 'vehicle', 'vehicles', 'content', 'tours'];
        $contentTypes = \App\Models\Website\CmsContentType::query()
            ->where('is_active', true)
            ->whereDoesntHave('parent', fn ($query) => $query->where('is_active', false))
            ->whereNotIn('slug', $reservedCmsPaths)
            ->whereHas('contents', fn ($query) => $query->published())
            ->get(['slug', 'updated_at', 'created_at']);

        foreach ($contentTypes as $contentType) {
            $urls->push([
                'loc' => url('/' . $contentType->public_path),
                'lastmod' => optional($contentType->updated_at)->toISOString() ?? optional($contentType->created_at)->toISOString(),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ]);
        }

        // Add inquiry service pages (/services/{slug})
        $servicePages = \App\Models\InquiryServicePage::where('status', 'published')
            ->where('is_active', true)
            ->select('slug', 'canonical_url', 'updated_at', 'created_at')
            ->get();

        foreach ($servicePages as $page) {
            $loc = route('inquiry-services.show', $page->slug);
            if (!$this->isSitemapCanonicalUrl($loc, $page->canonical_url)) {
                continue;
            }

            $urls->push([
                'loc' => $loc,
                'lastmod' => optional($page->updated_at)->toISOString() ?? optional($page->created_at)->toISOString(),
                'changefreq' => 'weekly',
                'priority' => '0.8'
            ]);
        }

        // Add published standalone website pages managed in the Pages area.
        $websitePages = \App\Models\Page::published()
            ->where('visibility', 'public')
            ->get(['slug', 'updated_at', 'created_at']);
        foreach ($websitePages as $page) {
            $urls->push([
                'loc' => url('/' . $page->slug),
                'lastmod' => optional($page->updated_at)->toISOString() ?? optional($page->created_at)->toISOString(),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ]);
        }

        // Add CMS content (blog/articles) - include content type for correct URL
        $cmsContents = \App\Models\Website\CmsContent::published()
            ->whereHas('contentType', function ($query) {
                $query->where('is_active', true)
                    ->whereDoesntHave('parent', fn ($parentQuery) => $parentQuery->where('is_active', false));
            })
            ->with('contentType')
            ->select('slug', 'published_at', 'updated_at', 'created_at', 'cms_content_type_id')
            ->get();
        foreach ($cmsContents as $content) {
            $loc = $content->public_url;
            $urls->push([
                'loc' => $loc,
                'lastmod' => optional($content->updated_at)->toISOString() ?? optional($content->published_at)->toISOString() ?? optional($content->created_at)->toISOString(),
                'changefreq' => 'weekly',
                'priority' => '0.7'
            ]);
        }

        // Add active vehicle group detail pages and only fully authored service variants.
        $activeServiceTypeIds = \App\Models\Service\ServiceType::publicContext()
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $vehicleGroups = \App\Models\Vehicle\VehicleGroup::query()
            ->where('is_active', true)
            ->whereHas('vehicles', fn ($query) => $query->where('is_active', true)->where('status', 'published'))
            ->get(['id', 'name', 'seo_slug', 'service_seo', 'updated_at', 'created_at']);
        foreach ($vehicleGroups as $vehicleGroup) {
            $lastmod = optional($vehicleGroup->updated_at)->toISOString() ?? optional($vehicleGroup->created_at)->toISOString();
            $vehicleSlug = $vehicleGroup->seo_slug ?: (\Illuminate\Support\Str::slug($vehicleGroup->name) ?: (string) $vehicleGroup->id);
            $urls->push([
                'loc' => route('vehicle.details.seo', ['vehicleSlug' => $vehicleSlug, 'id' => $vehicleGroup->id]),
                'lastmod' => $lastmod,
                'changefreq' => 'monthly',
                'priority' => '0.6'
            ]);

            foreach (($vehicleGroup->service_seo ?? []) as $servicePage) {
                if (empty($servicePage['is_indexable'])
                    || empty($servicePage['slug'])
                    || empty($servicePage['title'])
                    || empty($servicePage['meta_description'])
                    || empty($servicePage['intro'])
                    || !in_array((string) ($servicePage['service_type_id'] ?? ''), $activeServiceTypeIds, true)) {
                    continue;
                }

                $loc = route('vehicle.details.seo', [
                    'vehicleSlug' => $vehicleSlug,
                    'id' => $vehicleGroup->id,
                    'serviceSlug' => $servicePage['slug'],
                ]);
                $urls->push([
                    'loc' => $loc,
                    'lastmod' => $lastmod,
                    'changefreq' => 'monthly',
                    'priority' => '0.7'
                ]);
            }
        }

        // Sitemaps must use the configured site host even when the first request uses an alias.
        $appUrl = parse_url((string) config('app.url'));
        $canonicalOrigin = ($appUrl['scheme'] ?? 'https') . '://' . ($appUrl['host'] ?? 'localhost')
            . (isset($appUrl['port']) ? ':' . $appUrl['port'] : '');
        $urls = $urls->map(function ($item) use ($canonicalOrigin) {
            $item['loc'] = preg_replace('#^https?://[^/]+#', $canonicalOrigin, $item['loc']);
            if ($item['loc'] === $canonicalOrigin) {
                $item['loc'] .= '/';
            }

            return $item;
        });

        // Deduplicate by loc
        $urls = $urls->unique(function ($item) {
            return $item['loc'];
        })->values();

        // Generate XML
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= "    <loc>" . htmlspecialchars($url['loc']) . "</loc>\n";
            if (!empty($url['lastmod'])) {
                $xml .= "    <lastmod>{$url['lastmod']}</lastmod>\n";
            }
            $xml .= "    <changefreq>{$url['changefreq']}</changefreq>\n";
            $xml .= "    <priority>{$url['priority']}</priority>\n";
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        // Cache the sitemap
        Cache::put('sitemap:' . sha1((string) config('app.url')), $xml, 86400); // 24 hours

        return $xml;
    }

    /**
     * Keep explicit non-self-canonical service pages out of the sitemap.
     */
    private function isSitemapCanonicalUrl(string $url, ?string $canonicalUrl): bool
    {
        $canonicalUrl = trim((string) $canonicalUrl);
        if ($canonicalUrl === '') {
            return true;
        }

        $candidate = filter_var($canonicalUrl, FILTER_VALIDATE_URL)
            ? $canonicalUrl
            : url(ltrim($canonicalUrl, '/'));
        $candidateParts = parse_url($candidate);
        $urlParts = parse_url($url);
        if (!is_array($candidateParts) || !is_array($urlParts)
            || array_key_exists('query', $candidateParts) || array_key_exists('fragment', $candidateParts)) {
            return false;
        }

        $candidateScheme = strtolower((string) ($candidateParts['scheme'] ?? ''));
        $urlScheme = strtolower((string) ($urlParts['scheme'] ?? ''));
        if (!in_array($candidateScheme, ['http', 'https'], true)
            || $candidateScheme !== $urlScheme
            || isset($candidateParts['user']) || isset($candidateParts['pass'])) {
            return false;
        }

        $configuredHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $alternateHost = $configuredHost === ''
            ? ''
            : (str_starts_with($configuredHost, 'www.') ? substr($configuredHost, 4) : 'www.' . $configuredHost);
        $candidateHost = strtolower((string) ($candidateParts['host'] ?? ''));
        if ($candidateHost === '' || !in_array($candidateHost, array_filter([$configuredHost, $alternateHost]), true)) {
            return false;
        }

        $defaultPort = $candidateScheme === 'https' ? 443 : 80;
        $candidatePort = $candidateParts['port'] ?? $defaultPort;
        $urlPort = $urlParts['port'] ?? $defaultPort;

        return $candidatePort === $urlPort
            && ($candidateParts['path'] ?? '/') === ($urlParts['path'] ?? '/');
    }

    /**
     * Get performance metrics
     */
    public function getPerformanceMetrics(): array
    {
        $measured = app(PerformanceTelemetry::class)->metrics(24);
        return [
            ...$measured,
            'memory_usage' => $this->getMemoryUsage(),
            'storage_usage' => $this->getStorageUsage(),
        ];
    }

    protected function getMemoryUsage(): array
    {
        return [
            'current' => memory_get_usage(true),
            'peak' => memory_get_peak_usage(true),
            'limit' => ini_get('memory_limit')
        ];
    }

    protected function getStorageUsage(): array
    {
        $disk = config('filesystems.disks.' . config('filesystems.default', 'local'), []);
        if (($disk['driver'] ?? null) !== 'local') {
            $usedBytes = (int) \App\Models\UserMedia::query()
                ->where('storage_type', config('filesystems.default', 'local'))
                ->sum('size');
            return [
                'total' => 'Capacity managed by ' . (string) config('filesystems.default', 'storage provider'),
                'used' => $this->formatBytes((float) $usedBytes),
                'free' => 'Capacity managed by provider',
                'percentage' => null,
            ];
        }
        $path = $disk['root'] ?? storage_path('app');
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if ($total === false || $free === false || $total <= 0) {
            throw new \RuntimeException('The configured local storage path is not accessible for capacity measurement.');
        }
        $used = max(0, $total - $free);
        return [
            'total' => $this->formatBytes((float) $total),
            'used' => $this->formatBytes((float) $used),
            'free' => $this->formatBytes((float) $free),
            'percentage' => round($used / $total * 100, 1),
        ];
    }

    private function formatBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = 0;
        while ($bytes >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }
        return round($bytes, 1) . ' ' . $units[$unit];
    }
}
