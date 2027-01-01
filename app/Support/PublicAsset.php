<?php

namespace App\Support;

/**
 * Links to files in public/ that keep their name when they change: the icons
 * and the share image. They are cached for a year under that name, so each
 * link carries a short hash of the file, and a new logo gets a new URL.
 */
class PublicAsset
{
    /** @var array<string, string> */
    private static array $urls = [];

    public static function url(string $path): string
    {
        return self::$urls[$path] ??= is_file($file = public_path($path))
            ? $path.'?v='.substr(hash_file('xxh3', $file), 0, 8)
            : $path;
    }
}
