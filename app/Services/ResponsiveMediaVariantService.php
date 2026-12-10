<?php

namespace App\Services;

use App\Models\UserMedia;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class ResponsiveMediaVariantService
{
    private const WIDTHS = [480, 768, 1024, 1440, 1920];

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
        $path = $this->sourcePath($source);
        if (!$path) {
            return null;
        }

        $variants = Cache::remember('responsive-media-srcset:' . sha1($path), now()->addMinutes(10), function () use ($path) {
            $media = $this->findSource($path);
            if (!$media || !in_array($media->category, ['banners', 'sliders', 'heroes'], true)) {
                return [];
            }

            return $media->thumbnails
                ->filter(fn (UserMedia $variant) => ($variant->metadata['variant'] ?? null) === 'responsive-webp')
                ->filter(fn (UserMedia $variant) => $variant->width)
                ->sortBy('width')
                ->map(fn (UserMedia $variant) => [
                    'path' => $variant->full_path,
                    'width' => $variant->width,
                    'disk' => $variant->storage_type,
                ])
                ->values()
                ->all();
        });

        return collect($variants)
            ->map(fn (array $variant) => route('resources.assets', ['path' => $variant['path'], 'disk' => $variant['disk']]) . ' ' . $variant['width'] . 'w')
            ->implode(', ') ?: null;
    }

    public function createFromStored(UserMedia $source, bool $force = false): int
    {
        if ($source->is_thumbnail || !$source->is_image || !in_array($source->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            || !in_array($source->category, ['banners', 'sliders', 'heroes'], true)) {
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

        Cache::forget('responsive-media-srcset:' . sha1($source->full_path));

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
            || !in_array($source->category, ['banners', 'sliders', 'heroes'], true)) {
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

        Cache::forget('responsive-media-srcset:' . sha1($source->full_path));
    }

    private function variantPath(string $sourcePath, int $width): string
    {
        return dirname($sourcePath) . '/responsive/' . pathinfo($sourcePath, PATHINFO_FILENAME) . '-' . $width . '.webp';
    }
}
