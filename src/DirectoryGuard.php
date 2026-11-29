<?php

declare(strict_types=1);

namespace Rtcleaner;

/**
 * Whether a scanned directory looks dedicated to rtorrent: rm and mv delete every file that no
 * torrent tracks, so a home or a system directory must never be cleaned by mistake. That happens
 * with the default configuration of rtorrent: directory.default is "./", and rtorrent downloads
 * into the directory it was started from, often the home of the user.
 */
final class DirectoryGuard
{
    private const array SYSTEM_DIRECTORIES = [
        '/bin', '/boot', '/dev', '/etc', '/home', '/lib', '/lib32', '/lib64', '/media', '/mnt', '/opt', '/proc',
        '/run', '/sbin', '/srv', '/sys', '/tmp', '/usr', '/var', '/var/tmp', '/Users', '/Volumes'
    ];

    /** Entries that only a home directory holds. */
    private const array HOME_MARKERS = ['.ssh', '.gnupg', '.bashrc', '.bash_profile', '.profile', '.zshrc', '.config'];

    /**
     * Why $directory does not look dedicated to rtorrent, or null when it does.
     *
     * @param string      $directory canonical path of a scanned directory
     * @param string|null $home      home directory of the user who runs rtorrent-cleaner
     */
    public static function reason(string $directory, ?string $home): ?string
    {
        if (in_array($directory, self::SYSTEM_DIRECTORIES, true)) {
            return 'a system directory';
        }

        if (preg_match('#^/(?:root|(?:home|Users)/[^/]+)$#', $directory) === 1 || ($home !== null && realpath($home) === $directory)) {
            return 'a home directory';
        }

        foreach (self::HOME_MARKERS as $marker) {
            if (file_exists($directory.'/'.$marker) || is_link($directory.'/'.$marker)) {
                return 'it holds '.$marker;
            }
        }

        return null;
    }
}
