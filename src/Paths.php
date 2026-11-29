<?php

declare(strict_types=1);

namespace Rtcleaner;

/**
 * Pure string operations on absolute POSIX paths: no filesystem access.
 */
final class Paths
{
    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/');
    }

    public static function isUtf8(string $path): bool
    {
        return preg_match('//u', $path) === 1;
    }

    public static function join(string $directory, string $path): string
    {
        return rtrim($directory, '/').'/'.$path;
    }

    /**
     * Whether $path is $directory itself or is inside it.
     */
    public static function isWithin(string $path, string $directory): bool
    {
        return $path === $directory || str_starts_with($path, rtrim($directory, '/').'/');
    }

    /**
     * Drops the duplicates and the directories that are inside another one of the list.
     *
     * @param list<string> $directories canonical paths
     *
     * @return list<string>
     */
    public static function topMost(array $directories): array
    {
        $directories = array_values(array_unique($directories));
        sort($directories, SORT_STRING);
        $topMost = [];

        foreach ($directories as $directory) {
            foreach ($topMost as $parent) {
                if (self::isWithin($directory, $parent)) {
                    continue 2;
                }
            }

            $topMost[] = $directory;
        }

        return $topMost;
    }
}
