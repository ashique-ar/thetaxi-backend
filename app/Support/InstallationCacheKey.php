<?php

namespace App\Support;

final class InstallationCacheKey
{
    public static function prefix(): string
    {
        return 'installation:' . sha1((string) config('app.url')) . ':';
    }

    public static function make(string $key): string
    {
        return self::prefix() . ltrim($key, ':');
    }
}
