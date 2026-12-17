<?php

namespace App\Services;

use App\Models\UserMedia;
use App\Support\InstallationCacheKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class ResponsiveMediaVariantService
{
    private const WIDTHS = [480, 768, 1024, 1280, 1440, 1920];

    public function sourcePath(string|array|null $source): ?string
    {
        if (is_array($source)) {
            $source = $source['path'] ?? $source['url'] ?? null;
        }

        if (!is_string($source) || trim($source) === '') {
            return null;
        }

        $parts = parse_url(trim($source));
        if (!empty($parts['host'])) {
            $host = strtolower($parts['host']);
            $trustedHosts = array_filter([
                strtolower(parse_url(config('app.url'), PHP_URL_HOST) ?: ''),
                strtolower(parse_url(config('filesystems.disks.s3.url'), PHP_URL_HOST) ?: ''),
            ]);
            $isS3Host = str_ends_with($host, '.amazonaws.com') || str_ends_with($host, '.cloudfront.net');
            if (!in_array($host, $trustedHosts, true) && !$isS3Host) {
                return null;
            }
        }

        $path = $parts['path'] ?? $source;
        if (str_starts_with($path, '/resources/')) {
            $path = substr($path, strlen('/resources/'));
        }

        return ltrim(rawurldecode($path), '/');
    }

    public function findSource(string|array|null $source): ?UserMedia
    {
        $path = $this->sourcePath($source);
        if (!$path) {
            return null;
        }

        return UserMedia::withInactive()
            ->where('full_path', $path)
            ->where('is_image', true)
            ->where('is_thumbnail', false)
            ->first();
    }

    public function srcset(string|array|null $source): ?string
    {
        $mediaData = $this->mediaData($source);
        if (!$mediaData || !$mediaData['category']
            || (!$this->isPublicMediaCategory($mediaData['category']) && !$this->hasValidSignedSource($source))) {
            return null;
        }

        return collect($mediaData['variants'])
            ->map(function (array $variant) {
                $url = $variant['public']
                    ? route('resources.assets', ['path' => $variant['path'], 'disk' => $variant['disk']])
                    : resource_proxy_url($variant['path'], $variant['disk'], now()->addMinutes(15));

                return $url . ' ' . $variant['width'] . 'w';
            })
            ->implode(', ') ?: null;
    }

    /**
     * Return stored source dimensions so templates can reserve image space.
     */
    public function dimensions(string|array|null $source): ?array
    {
        $path = $this->sourcePath($source);
        if ($path && str_starts_with($path, 'assets/')) {
            return $this->localAssetDimensions($path);
        }

        $mediaData = $this->mediaData($source);
        $width = (int) ($mediaData['width'] ?? 0);
        $height = (int) ($mediaData['height'] ?? 0);

        if ($width > 0 && $height > 0) {
            return ['width' => $width, 'height' => $height];
        }

        return null;
    }

    public function addDimensionsToHtml(?string $html): ?string
    {
        if (!$html || stripos($html, '<img') === false) {
            return $html;
        }

        return preg_replace_callback('/<img\b[^>]*>/i', function (array $match): string {
            $tag = $match[0];
            $hasWidth = preg_match('/\bwidth\s*=/i', $tag) === 1;
            $hasHeight = preg_match('/\bheight\s*=/i', $tag) === 1;
            if ($hasWidth && $hasHeight) {
                return $tag;
            }

            if (!preg_match('/\bsrc\s*=\s*(["\'])(.*?)\1/i', $tag, $sourceMatch, PREG_OFFSET_CAPTURE)) {
                return $tag;
            }

            $source = html_entity_decode($sourceMatch[2][0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with(strtolower(trim($source)), 'data:')) {
                $dimensions = $this->dataUriDimensions($source);
                if (!$dimensions) {
                    return $tag;
                }
            } else {
                $dimensions = $this->dimensions($source);
            }

            if (!$dimensions) {
                return $tag;
            }

            $attributes = '';
            if (!$hasWidth) {
                $attributes .= ' width="' . $dimensions['width'] . '"';
            }
            if (!$hasHeight) {
                $attributes .= ' height="' . $dimensions['height'] . '"';
            }

            $insertAt = $sourceMatch[0][1] + strlen($sourceMatch[0][0]);

            return substr_replace($tag, $attributes, $insertAt, 0);
        }, $html) ?? $html;
    }

    private function dataUriDimensions(string $source): ?array
    {
        // Keep work bounded: inline images should stay small and are only inspected in CMS body HTML.
        if (strlen($source) > 2_800_000 || !preg_match('/^data:(image\/(?:png|jpeg|gif|webp|svg\+xml))((?:;[^,]*)*),(.*)$/is', $source, $matches)) {
            return null;
        }

        $mime = strtolower($matches[1]);
        $metadata = strtolower($matches[2]);
        $payload = $matches[3];

        if (str_contains($metadata, ';base64')) {
            $content = base64_decode($payload, true);
            if (!is_string($content)) {
                return null;
            }
        } else {
            $content = rawurldecode($payload);
        }

        if (strlen($content) > 2_000_000) {
            return null;
        }

        if ($mime !== 'image/svg+xml') {
            $size = @getimagesizefromstring($content);

            return is_array($size) && ($size[0] ?? 0) > 0 && ($size[1] ?? 0) > 0
                ? ['width' => (int) $size[0], 'height' => (int) $size[1]]
                : null;
        }

        preg_match('/\bwidth=["\']([0-9]+(?:\.[0-9]+)?)(?:px)?["\']/i', $content, $widthMatch);
        preg_match('/\bheight=["\']([0-9]+(?:\.[0-9]+)?)(?:px)?["\']/i', $content, $heightMatch);
        if (!empty($widthMatch[1]) && !empty($heightMatch[1])) {
            return ['width' => (int) ceil((float) $widthMatch[1]), 'height' => (int) ceil((float) $heightMatch[1])];
        }

        if (preg_match('/\bviewBox=["\']\s*[-+0-9.]+[ ,]+[-+0-9.]+[ ,]+([0-9.]+)[ ,]+([0-9.]+)\s*["\']/i', $content, $viewBoxMatch)) {
            $width = (int) ceil((float) $viewBoxMatch[1]);
            $height = (int) ceil((float) $viewBoxMatch[2]);

            return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : null;
        }

        return null;
    }

    private function localAssetDimensions(?string $path): ?array
    {
        if (!$path) {
            return null;
        }

        $request = app()->bound('request') ? request() : null;
        $requestKey = 'responsive-static-image-dimensions:' . sha1($path);
        if ($request && $request->attributes->has($requestKey)) {
            return $request->attributes->get($requestKey);
        }

        $dimensions = $this->readLocalAssetDimensions($path);
        if ($request) {
            $request->attributes->set($requestKey, $dimensions);
        }

        return $dimensions;
    }

    private function readLocalAssetDimensions(string $path): ?array
    {
        if (!str_starts_with($path, 'assets/')) {
            return null;
        }

        $assetRoot = realpath(public_path('assets'));
        $filePath = realpath(public_path($path));
        if (!$assetRoot || !$filePath || !str_starts_with($filePath, $assetRoot . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $imageSize = @getimagesize($filePath);
        if (is_array($imageSize) && ($imageSize[0] ?? 0) > 0 && ($imageSize[1] ?? 0) > 0) {
            return ['width' => (int) $imageSize[0], 'height' => (int) $imageSize[1]];
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'svg' || filesize($filePath) > 1_048_576) {
            return null;
        }

        $svg = @file_get_contents($filePath);
        if (!is_string($svg)) {
            return null;
        }

        preg_match('/\bwidth=["\']([0-9]+(?:\.[0-9]+)?)(?:px)?["\']/i', $svg, $widthMatch);
        preg_match('/\bheight=["\']([0-9]+(?:\.[0-9]+)?)(?:px)?["\']/i', $svg, $heightMatch);
        if (!empty($widthMatch[1]) && !empty($heightMatch[1])) {
            return ['width' => (int) ceil((float) $widthMatch[1]), 'height' => (int) ceil((float) $heightMatch[1])];
        }

        if (preg_match('/\bviewBox=["\']\s*[-+0-9.]+[ ,]+[-+0-9.]+[ ,]+([0-9.]+)[ ,]+([0-9.]+)\s*["\']/i', $svg, $viewBoxMatch)) {
            $width = (int) ceil((float) $viewBoxMatch[1]);
            $height = (int) ceil((float) $viewBoxMatch[2]);

            return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : null;
        }

        return null;
    }

    private function mediaData(string|array|null $source): ?array
    {
        $path = $this->sourcePath($source);
        if (!$path) {
            return null;
        }

        $request = app()->bound('request') ? request() : null;
        $requestKey = 'responsive-media-metadata:' . sha1($path);
        if ($request && $request->attributes->has($requestKey)) {
            return $request->attributes->get($requestKey);
        }

        $mediaData = Cache::remember(InstallationCacheKey::make('responsive-media-metadata:v4:' . sha1($path)), now()->addMinutes(10), function () use ($path) {
            $media = $this->findSource($path);
            if (!$media) {
                return ['category' => null, 'width' => null, 'height' => null, 'variants' => []];
            }

            $variants = $media->thumbnails
                ->filter(fn (UserMedia $variant) => ($variant->metadata['variant'] ?? null) === 'responsive-webp')
                ->filter(fn (UserMedia $variant) => $variant->width)
                ->sortBy('width')
                ->map(fn (UserMedia $variant) => [
                    'path' => $variant->full_path,
                    'width' => $variant->width,
                    'disk' => $variant->storage_type,
                    'public' => $this->isPublicMediaCategory($variant->category),
                ])
                ->values()
                ->all();

            return [
                'category' => $media->category,
                'width' => $media->width,
                'height' => $media->height,
                'variants' => $variants,
            ];
        });

        if ($request) {
            $request->attributes->set($requestKey, $mediaData);
        }

        return $mediaData;
    }

    public function createFromStored(UserMedia $source, bool $force = false): int
    {
        if ($source->is_thumbnail || !$source->is_image || !in_array($source->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            || !in_array($source->category, ['banners', 'sliders', 'heroes', 'thumbnail', 'vehicles', 'logo', 'logos'], true)) {
            return 0;
        }

        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            throw new \RuntimeException('WebP image support is not available on this server.');
        }

        $storageType = $source->storage_type ?: 's3';
        $disk = Storage::disk($storageType);
        $bytes = $disk->get($source->full_path);
        if (!$bytes) {
            throw new \RuntimeException('The source image could not be read.');
        }

        $image = Image::decode($bytes);
        $created = 0;

        foreach (self::WIDTHS as $width) {
            if ($width >= $image->width()) {
                continue;
            }

            $path = $this->variantPath($source->full_path, $width);
            $existing = UserMedia::withInactive()
                ->where('full_path', $path)
                ->where('storage_type', $storageType)
                ->first();

            if (!$force && $existing && $disk->exists($path)) {
                continue;
            }

            $variantImage = Image::decode($bytes)->scaleDown(width: $width, height: $width);
            $encoded = (string) $variantImage->encodeUsingFileExtension('webp', quality: 82);
            $disk->put($path, $encoded, ['CacheControl' => 'public, max-age=31536000, immutable']);

            UserMedia::query()->updateOrCreate(
                ['full_path' => $path, 'storage_type' => $storageType],
                [
                    'file_name' => basename($path),
                    'original_name' => 'responsive_' . basename($source->full_path),
                    'file_path' => dirname($path),
                    'mime_type' => 'image/webp',
                    'size' => strlen($encoded),
                    'width' => $variantImage->width(),
                    'height' => $variantImage->height(),
                    'user_id' => $source->user_id,
                    'category' => $source->category,
                    'is_image' => true,
                    'is_thumbnail' => true,
                    'parent_id' => $source->id,
                    'storage_type' => $storageType,
                    'metadata' => ['variant' => 'responsive-webp', 'source_width' => $source->width],
                ]
            );
            $created++;
        }

        $this->forgetMediaData($source->full_path);

        return $created;
    }

    public function createForUpload(string $bytes, UserMedia $source): void
    {
        try {
            $this->createFromBytes($bytes, $source);
        } catch (\Throwable $exception) {
            Log::warning('Could not create responsive image variants', [
                'path' => $source->full_path,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function createFromBytes(string $bytes, UserMedia $source): void
    {
        if ($source->is_thumbnail || !$source->is_image || !in_array($source->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            || !in_array($source->category, ['banners', 'sliders', 'heroes', 'thumbnail', 'vehicles', 'logo', 'logos'], true)) {
            return;
        }

        if (!extension_loaded('gd') || !function_exists('imagewebp')) {
            return;
        }

        $image = Image::decode($bytes);
        $storageType = $source->storage_type ?: 's3';
        $disk = Storage::disk($storageType);

        foreach (self::WIDTHS as $width) {
            if ($width >= $image->width()) {
                continue;
            }

            $path = $this->variantPath($source->full_path, $width);
            $variantImage = Image::decode($bytes)->scaleDown(width: $width, height: $width);
            $encoded = (string) $variantImage->encodeUsingFileExtension('webp', quality: 82);
            $disk->put($path, $encoded, ['CacheControl' => 'public, max-age=31536000, immutable']);

            UserMedia::query()->updateOrCreate(
                ['full_path' => $path, 'storage_type' => $storageType],
                [
                    'file_name' => basename($path),
                    'original_name' => 'responsive_' . basename($source->full_path),
                    'file_path' => dirname($path),
                    'mime_type' => 'image/webp',
                    'size' => strlen($encoded),
                    'width' => $variantImage->width(),
                    'height' => $variantImage->height(),
                    'user_id' => $source->user_id,
                    'category' => $source->category,
                    'is_image' => true,
                    'is_thumbnail' => true,
                    'parent_id' => $source->id,
                    'storage_type' => $storageType,
                    'metadata' => ['variant' => 'responsive-webp', 'source_width' => $source->width],
                ]
            );
        }

        $this->forgetMediaData($source->full_path);
    }

    private function forgetMediaData(string $path): void
    {
        Cache::forget(InstallationCacheKey::make('responsive-media-metadata:v4:' . sha1($path)));

        if (app()->bound('request')) {
            request()->attributes->remove('responsive-media-metadata:' . sha1($path));
        }
    }

    private function variantPath(string $sourcePath, int $width): string
    {
        return dirname($sourcePath) . '/responsive/' . pathinfo($sourcePath, PATHINFO_FILENAME) . '-' . $width . '.webp';
    }

    private function isPublicMediaCategory(string $category): bool
    {
        return in_array($category, [
            'general', 'vehicles', 'gallery', 'branding', 'logo', 'logos', 'banners', 'breadcrumbs',
            'sliders', 'team', 'vectors', 'icons', 'sections', 'heroes', 'maps', 'popups',
            'seo', 'videos', 'favicons',
        ], true);
    }

    private function hasValidSignedSource(string|array|null $source): bool
    {
        if (is_array($source)) {
            $source = $source['url'] ?? $source['path'] ?? null;
        }

        if (!is_string($source) || !preg_match('/[?&](?:signature)=/', $source)) {
            return false;
        }

        return Request::create($source)->hasValidSignature();
    }
}
