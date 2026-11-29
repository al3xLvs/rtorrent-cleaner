<?php

declare(strict_types=1);

namespace Rtcleaner;

use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\RpcException;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\Finder;

/**
 * Compares the files of the torrents of rtorrent with the files of their download directories.
 *
 * @phpstan-type File array{absolute_path: string, size: int|float}
 * @phpstan-type MissingFile array{name: string, size: int|float}
 * @phpstan-type TorrentWithMissingFiles array{hash: string, torrent: string, files: non-empty-list<MissingFile>}
 * @phpstan-type UnreachableTorrent array{hash: string, torrent: string, directory: string}
 */
final class Cleaner
{
    private ?string $rtorrentCwd = null;
    private ?string $rtorrentHome = null;
    private int $numTorrents = 0;

    /** @var non-empty-list<string> canonical directories to scan */
    private array $directories;

    /** @var list<string> canonical paths never scanned */
    private array $protectedPaths = [];

    /** @var array<string, TorrentWithMissingFiles> by info-hash */
    private array $missingFiles = [];

    /** @var list<UnreachableTorrent> */
    private array $unreachableTorrents = [];

    /** @var array<string, true> real paths of the files of the torrents */
    private array $trackedPaths = [];

    /** @var array<string, true> "device:inode" of the files of the torrents */
    private array $trackedInodes = [];

    /** @var list<File> */
    private array $untrackedFiles = [];

    /** @var array<string, true> */
    private array $untrackedPaths = [];

    /** @var list<File> */
    private array $skippedFiles = [];

    /** @var list<string> */
    private array $emptyDirectories = [];

    /** @var array<string, string> scanned directories that do not look dedicated to rtorrent => reason */
    private array $undedicatedDirectories = [];

    /** @var list<string> names and relative paths of the directories left out of the scan */
    private array $relativeExclusions = [];

    /** @var list<string> canonical directories left out of the scan, given as absolute paths */
    private array $excludedPaths = [];

    /**
     * @param list<string> $excludeFiles       patterns of the file names left out of the scan
     * @param list<string> $excludeDirectories directories left out of the scan: a name (wherever it is), a path relative to the scanned directories, or an absolute path
     * @param list<string> $protectedPaths     directories never scanned, in addition to the session directory of rtorrent
     * @param list<string> $allowedDirectories scanned directories that may be cleaned although they do not look dedicated to rtorrent
     */
    public function __construct(
        private readonly Rtorrent $rtorrent,
        private readonly array $excludeFiles,
        array $excludeDirectories,
        private readonly OutputInterface $output,
        array $protectedPaths = [],
        array $allowedDirectories = []
    ) {
        $this->exclude($excludeDirectories);
        $this->loadTorrents();
        $this->checkDirectories($allowedDirectories);
        $this->protect($protectedPaths);
        $this->scanDisk();
    }

    /**
     * Without any torrent, every file looks unnecessary: rtorrent may have lost its session.
     */
    public function assertTorrentsLoaded(): void
    {
        if ($this->numTorrents === 0) {
            throw new \RuntimeException('rtorrent has no torrent, so every file would look unnecessary: nothing is deleted nor moved. Check that rtorrent loaded its session.');
        }
    }

    /**
     * Every file that no torrent tracks looks unnecessary: never clean a directory that may hold
     * other files, such as a home directory, unless it was allowed.
     */
    public function assertDirectoriesDedicated(): void
    {
        if ($this->undedicatedDirectories === []) {
            return;
        }

        $directories = $options = [];

        foreach ($this->undedicatedDirectories as $directory => $reason) {
            $directories[] = '"'.$directory.'" ('.$reason.')';
            $options[] = '--allow-dir='.escapeshellarg($directory);
        }

        throw new \RuntimeException('These scanned directories do not look dedicated to rtorrent: '.implode(', ', $directories).'. Nothing is deleted nor moved: every file that no torrent tracks would be. If they only hold data of rtorrent, allow them with '.implode(' ', $options).'.');
    }

    /**
     * @return non-empty-list<string> canonical directories scanned for unnecessary files
     */
    public function getScannedDirectories(): array
    {
        return $this->directories;
    }

    /**
     * @return array<string, string> scanned directories that do not look dedicated to rtorrent => reason
     */
    public function getUndedicatedDirectories(): array
    {
        return $this->undedicatedDirectories;
    }

    public function getNumTorrents(): int
    {
        return $this->numTorrents;
    }

    public function getFreeDiskSpace(): float
    {
        $space = disk_free_space($this->directories[0]);

        return $space === false ? 0.0 : $space;
    }

    /**
     * @return array<string, TorrentWithMissingFiles> the torrents with missing files, by info-hash
     */
    public function getMissingFiles(): array
    {
        return $this->missingFiles;
    }

    /**
     * Torrents whose download directory does not exist here (a volume that is not mounted, another
     * machine): their files are neither tracked nor missing.
     *
     * @return list<UnreachableTorrent>
     */
    public function getUnreachableTorrents(): array
    {
        return $this->unreachableTorrents;
    }

    /**
     * @return list<File>
     */
    public function getFilesNotTracked(): array
    {
        return $this->untrackedFiles;
    }

    /**
     * Files not tracked by rtorrent but never deleted nor moved: their name is not valid UTF-8.
     *
     * @return list<File>
     */
    public function getSkippedFiles(): array
    {
        return $this->skippedFiles;
    }

    /**
     * Deletes a file listed by getFilesNotTracked().
     */
    public function removeFile(string $path): void
    {
        $this->assertUnnecessary($path);

        if (!@unlink($path)) {
            throw new \RuntimeException('Unable to delete the file "'.$path.'": '.self::lastError().'.');
        }
    }

    /**
     * Moves a file listed by getFilesNotTracked() into $folder without overwriting anything:
     * "name (2).ext" when "name.ext" already exists. Returns the new path.
     */
    public function moveFile(string $path, string $folder): string
    {
        $this->assertUnnecessary($path);
        $destination = self::availablePath($folder, basename($path));

        if (!@rename($path, $destination)) {
            throw new \RuntimeException('Unable to move the file "'.$path.'" to "'.$destination.'": '.self::lastError().'.');
        }

        return $destination;
    }

    /**
     * Directories that contain no file at any depth, deepest first: removed in this order, the
     * directories that only held empty directories become empty in turn. Hidden directories
     * (markers such as .stfolder), symbolic links and excluded or protected directories are
     * never listed.
     *
     * @return list<string>
     */
    public function getEmptyDirectories(): array
    {
        $holdsFiles = [];

        // Everything counts, hidden or not: a directory holding a hidden file is not empty.
        foreach ((new Finder())->in($this->directories)->ignoreDotFiles(false)->ignoreVCS(false) as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                continue;
            }

            for ($dir = dirname($entry->getPathname()); !isset($holdsFiles[$dir]) && !in_array($dir, $this->directories, true); $dir = dirname($dir)) {
                $holdsFiles[$dir] = true;
            }
        }

        $directories = [];

        foreach ($this->finder()->ignoreDotFiles(true)->ignoreVCS(true)->directories() as $dir) {
            if (!$dir->isLink() && !isset($holdsFiles[$dir->getPathname()])) {
                $directories[] = $dir->getPathname();
            }
        }

        usort($directories, fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/') ?: strcmp($a, $b));

        return $this->emptyDirectories = $directories;
    }

    public function isEmptyDirectory(string $path): bool
    {
        return is_dir($path) && !is_link($path) && !(new \FilesystemIterator($path))->valid();
    }

    /**
     * Removes a directory listed by getEmptyDirectories() if it is still empty.
     */
    public function removeDirectory(string $path): void
    {
        $this->assertDirectoriesDedicated();

        if (!in_array($path, $this->emptyDirectories, true) || !$this->isEmptyDirectory($path)) {
            throw new \RuntimeException('"'.$path.'" is not an empty directory of this scan.');
        }

        if (!@rmdir($path)) {
            throw new \RuntimeException('Unable to remove the directory "'.$path.'": '.self::lastError().'.');
        }
    }

    public function deleteTorrent(string $hash): void
    {
        $this->rtorrent->call('d.erase', [$hash]);
    }

    public function redownload(string $hash): void
    {
        $this->rtorrent->call('d.stop', [$hash]);
        $this->rtorrent->call('d.close', [$hash]);
        $this->rtorrent->call('f.multicall', [$hash, '', 'f.set_create_queued=0', 'f.set_resize_queued=0']);
        $this->rtorrent->call('d.check_hash', [$hash]);
        // Once checked, rtorrent resumes a torrent only when it is started (d.state = 1).
        $this->rtorrent->call('d.start', [$hash]);
    }

    private function loadTorrents(): void
    {
        // rtorrent 0.16.16 renamed d.multicall2 to d.multicall and kept d.multicall2 as a deprecated
        // alias. Older versions, such as 0.9.8, have no d.multicall.
        $multicall = version_compare($this->rtorrent->clientVersion(), '0.16.16', '>=') ? 'd.multicall' : 'd.multicall2';

        try {
            $result = $this->rtorrent->call($multicall, ['', 'main', 'd.hash=', 'd.name=', 'd.directory=', 'd.tied_to_file=', 'd.is_multi_file=']);
        } catch (FaultException $e) {
            throw new RpcException('Unable to list the torrents: '.rtrim($e->getFaultString(), '.').'.'.$this->scanFailureHint($e), 0, $e);
        }

        $torrents = self::rows($result, 5, $multicall);
        $this->numTorrents = count($torrents);

        if ($this->numTorrents === 0) {
            $this->directories = self::scanRoots([$this->absolutePath($this->defaultDirectory(), 'directory.default')]);

            return;
        }

        $directories = [];
        $progressBar = new ProgressBar($this->output, $this->numTorrents);
        $progressBar->setFormat(PHP_EOL.' %bar% %percent%%'.PHP_EOL.' remaining time: %remaining%'.PHP_EOL.' status: %status%'.PHP_EOL);
        $progressBar->setMessage('recovering the files list from rtorrent...', 'status');
        $progressBar->setBarCharacter('<fg=green>█</>');
        $progressBar->setEmptyBarCharacter('█');
        $progressBar->setProgressCharacter('<fg=green>█</>');
        $progressBar->start();

        foreach ($torrents as $torrent) {
            $hash = self::string($torrent[0], $multicall);
            $name = self::string($torrent[1], $multicall);
            $directory = $this->absolutePath(self::string($torrent[2], $multicall), 'the torrent "'.$name.'"');

            $this->trackTiedFile(self::string($torrent[3], $multicall), $name);

            // A multi-file torrent is stored in its own directory, inside the download directory.
            if (!is_dir(self::flag($torrent[4], $multicall) ? dirname($directory) : $directory)) {
                $this->unreachableTorrents[] = ['hash' => $hash, 'torrent' => $name, 'directory' => $directory];
                $progressBar->advance();

                continue;
            }

            if (is_dir($directory)) {
                $directories[] = $directory;
            }

            try {
                $files = $this->rtorrent->call('f.multicall', [$hash, '', 'f.path=', 'f.size_bytes=', 'f.priority=']);
            } catch (FaultException $e) {
                throw new RpcException('Unable to list the files of the torrent "'.$name.'" ('.$hash.'): '.rtrim($e->getFaultString(), '.').'.'.$this->scanFailureHint($e), 0, $e);
            }

            foreach (self::rows($files, 3, 'f.multicall') as $file) {
                $path = self::string($file[0], 'f.multicall');
                // An integer, or a float on 32-bit PHP above 2 GiB.
                $size = self::size($file[1], 'f.multicall');
                $identity = self::identify(Paths::join($directory, $path));

                if ($identity !== null) {
                    $this->trackedPaths[$identity[0]] = true;
                    $this->trackedInodes[$identity[1]] = true;
                } elseif (self::integer($file[2], 'f.multicall') === 0) {
                    // Priority "off": rtorrent does not download this file, it is not missing.
                    continue;
                } elseif (isset($this->missingFiles[$hash])) {
                    $this->missingFiles[$hash]['files'][] = ['name' => $path, 'size' => $size];
                } else {
                    $this->missingFiles[$hash] = ['hash' => $hash, 'torrent' => $name, 'files' => [['name' => $path, 'size' => $size]]];
                }
            }

            $progressBar->advance();
        }

        $default = $this->reachableDefaultDirectory();

        if ($default !== null) {
            $directories[] = $default;
        }

        $this->directories = self::scanRoots($directories);
        $progressBar->setMessage('<fg=green>completed successfully!</>', 'status');
        $progressBar->finish();
    }

    /**
     * How to get past an error of rtorrent during the scan, which stops before anything is deleted or moved.
     */
    private function scanFailureHint(FaultException $e): string
    {
        // "Could not find info-hash." (XML-RPC), "invalid parameters: info-hash not found" (JSON-RPC).
        if (stripos($e->getFaultString(), 'info-hash') !== false) {
            return ' The torrent was probably removed from rtorrent during the scan: run the command again.';
        }

        if ($this->rtorrent->protocol() === Protocol::Json) {
            return ' If a name is not valid UTF-8, JSON-RPC cannot send it: run the command again with --rpc=xml.';
        }

        return '';
    }

    /**
     * The .torrent file that rtorrent loaded the torrent from, such as in a watched directory:
     * it belongs to the torrent. Reported as written in rtorrent.rc ("~/watch/movie.torrent").
     */
    private function trackTiedFile(string $path, string $name): void
    {
        if ($path === '') {
            return;
        }

        try {
            $identity = self::identify($this->absolutePath($path, 'the .torrent file of "'.$name.'"'));
        } catch (\RuntimeException) {
            return;
        }

        if ($identity !== null) {
            $this->trackedPaths[$identity[0]] = true;
            $this->trackedInodes[$identity[1]] = true;
        }
    }

    private function defaultDirectory(): string
    {
        return self::string($this->rtorrent->call('directory.default'), 'directory.default');
    }

    /**
     * directory.default, when it can be reached: the remains of the torrents removed from rtorrent
     * are there, even when every remaining torrent is a multi-file one stored in its own directory.
     */
    private function reachableDefaultDirectory(): ?string
    {
        try {
            $default = $this->defaultDirectory();
        } catch (FaultException) {
            return null;
        }

        if ($default === '') {
            return null;
        }

        try {
            $directory = $this->absolutePath($default, 'directory.default');
        } catch (\RuntimeException) {
            // A relative or "~" path whose base directory rtorrent does not report.
            return null;
        }

        return is_dir($directory) ? $directory : null;
    }

    /**
     * @param list<string> $allowedDirectories
     */
    private function checkDirectories(array $allowedDirectories): void
    {
        $allowed = array_map(fn (string $directory): string|false => realpath($directory), $allowedDirectories);
        $home = getenv('HOME');

        foreach ($this->directories as $directory) {
            $reason = in_array($directory, $allowed, true) ? null : DirectoryGuard::reason($directory, is_string($home) && $home !== '' ? $home : null);

            if ($reason !== null) {
                $this->undedicatedDirectories[$directory] = $reason;
            }
        }
    }

    /**
     * Never scan the session directory of rtorrent: its files are not tracked by any torrent.
     *
     * @param list<string> $paths
     */
    private function protect(array $paths): void
    {
        try {
            $session = self::string($this->rtorrent->call('session.path'), 'session.path');
        } catch (FaultException) {
            $session = '';
        }

        if ($session !== '') {
            $paths[] = $this->absolutePath($session, 'session.path');
        }

        foreach ($paths as $path) {
            $realPath = realpath($path);

            if ($realPath === false) {
                continue;
            }

            // A directory holding the scan roots: what it holds outside of them is never scanned.
            foreach ($this->directories as $root) {
                if ($root !== $realPath && Paths::isWithin($root, $realPath)) {
                    continue 2;
                }
            }

            $this->protectedPaths[] = $realPath;
        }
    }

    private function scanDisk(): void
    {
        foreach ($this->finder()->files() as $file) {
            $path = $file->getPathname();
            $identity = self::identify($path);
            $size = $identity === null ? false : $file->getSize();

            // A file is tracked when rtorrent reaches it, whatever the spelling of the path
            // (symbolic links, "//", "./"): same real path, or same inode (hard links).
            if ($identity === null || $size === false || isset($this->trackedPaths[$identity[0]]) || isset($this->trackedInodes[$identity[1]])) {
                continue;
            }

            // rtorrent cannot report a name that is not valid UTF-8 as is: xmlrpc-c alters it
            // ("caf?.txt", "caf%E9.txt"), so the file of a torrent would look unnecessary.
            if (Paths::isUtf8($path)) {
                $this->untrackedFiles[] = ['absolute_path' => $path, 'size' => $size];
                $this->untrackedPaths[$path] = true;
            } else {
                $this->skippedFiles[] = ['absolute_path' => $path, 'size' => $size];
            }
        }

        usort($this->untrackedFiles, fn (array $a, array $b): int => strcmp($a['absolute_path'], $b['absolute_path']));
        usort($this->skippedFiles, fn (array $a, array $b): int => strcmp($a['absolute_path'], $b['absolute_path']));
    }

    /**
     * rtorrent reports some paths as written in rtorrent.rc (directory.default, d.tied_to_file) and
     * expands them itself when it uses them. Relative paths (directory.default is "./" by default)
     * are relative to the working directory of rtorrent, not to ours, and "~" is its home directory.
     */
    private function absolutePath(string $path, string $context): string
    {
        if (Paths::isAbsolute($path)) {
            return $path;
        }

        if ($path === '~' || str_starts_with($path, '~/')) {
            return Paths::join($this->rtorrentHome($path, $context), substr($path, 2));
        }

        if ($this->rtorrentCwd === null) {
            try {
                $cwd = self::string($this->rtorrent->call('system.cwd'), 'system.cwd');
            } catch (FaultException) {
                $cwd = '';
            }

            if (!Paths::isAbsolute($cwd)) {
                throw new \RuntimeException('rtorrent reports the relative path "'.$path.'" for '.$context.' and its working directory is unknown: use absolute paths in rtorrent.rc (directory.default, session.path).');
            }

            $this->rtorrentCwd = $cwd;
        }

        return Paths::join($this->rtorrentCwd, $path);
    }

    private function rtorrentHome(string $path, string $context): string
    {
        if ($this->rtorrentHome === null) {
            try {
                $home = self::string($this->rtorrent->call('system.env', ['', 'HOME']), 'system.env');
            } catch (FaultException) {
                $home = '';
            }

            if (!Paths::isAbsolute($home)) {
                throw new \RuntimeException('rtorrent reports the path "'.$path.'" for '.$context.' and its home directory is unknown: use absolute paths in rtorrent.rc (directory.default).');
            }

            $this->rtorrentHome = $home;
        }

        return $this->rtorrentHome;
    }

    private function finder(): Finder
    {
        $finder = (new Finder())
            ->in($this->directories)
            ->ignoreDotFiles(false)
            ->exclude($this->relativeExclusions)
            ->notName($this->excludeFiles);

        if ($this->protectedPaths !== [] || $this->excludedPaths !== []) {
            // Pruned: the protected and excluded directories are not even traversed.
            $finder->filter(fn (\SplFileInfo $file): bool => !$this->isProtected($file->getPathname()), true);
        }

        return $finder;
    }

    /**
     * Finder takes names ("movies": every directory with that name) and paths relative to the
     * scanned directories ("movies/old"). It reads "/data/keep" as "data/keep" relative to them:
     * absolute paths are pruned like the protected paths instead.
     *
     * @param list<string> $directories
     */
    private function exclude(array $directories): void
    {
        foreach ($directories as $directory) {
            if (Paths::isAbsolute($directory)) {
                $realPath = realpath($directory);

                if ($realPath === false || !is_dir($realPath)) {
                    throw new \RuntimeException('The excluded directory "'.$directory.'" does not exist.');
                }

                $this->excludedPaths[] = $realPath;

                continue;
            }

            // Finder never sees "./movies/", only "movies".
            $relative = trim((string) preg_replace('#^(?:\./)+#', '', $directory), '/');

            if ($relative !== '') {
                $this->relativeExclusions[] = $relative;
            }
        }
    }

    private function isProtected(string $path): bool
    {
        foreach ([...$this->protectedPaths, ...$this->excludedPaths] as $protectedPath) {
            if (Paths::isWithin($path, $protectedPath)) {
                return true;
            }
        }

        return false;
    }

    private function assertUnnecessary(string $path): void
    {
        $this->assertTorrentsLoaded();
        $this->assertDirectoriesDedicated();

        if (!isset($this->untrackedPaths[$path])) {
            throw new \RuntimeException('"'.$path.'" is not a file found unnecessary by this scan.');
        }
    }

    /**
     * Canonical directories to scan, without duplicates nor nested directories.
     *
     * @param list<string> $directories
     *
     * @return non-empty-list<string>
     */
    private static function scanRoots(array $directories): array
    {
        $roots = [];

        foreach ($directories as $directory) {
            $realPath = realpath($directory);

            if ($realPath === false || !is_dir($realPath)) {
                continue;
            }

            if ($realPath === '/') {
                throw new \RuntimeException('rtorrent reports "/" as a download directory: refusing to scan the whole filesystem.');
            }

            $roots[] = $realPath;
        }

        $roots = Paths::topMost($roots);

        if ($roots === []) {
            throw new \RuntimeException('The files are not able to be reached locally.');
        }

        return $roots;
    }

    /**
     * Real path and "device:inode" of an existing regular file, null otherwise.
     *
     * @return array{string, string}|null
     */
    private static function identify(string $path): ?array
    {
        $realPath = realpath($path);

        if ($realPath === false || !is_file($realPath)) {
            return null;
        }

        $stat = stat($realPath);

        return $stat === false ? null : [$realPath, $stat['dev'].':'.$stat['ino']];
    }

    private static function availablePath(string $folder, string $name): string
    {
        $dot = strrpos($name, '.');
        [$base, $extension] = $dot !== false && $dot > 0 ? [substr($name, 0, $dot), substr($name, $dot)] : [$name, ''];
        $path = Paths::join($folder, $name);

        for ($i = 2; file_exists($path) || is_link($path); $i++) {
            $path = Paths::join($folder, $base.' ('.$i.')'.$extension);
        }

        return $path;
    }

    private static function lastError(): string
    {
        return error_get_last()['message'] ?? 'unknown error';
    }

    /**
     * @return list<list<mixed>>
     */
    private static function rows(mixed $result, int $columns, string $method): array
    {
        if (!is_array($result) || !array_is_list($result)) {
            throw new RpcException('Unexpected response of rtorrent to "'.$method.'": a list was expected.');
        }

        $rows = [];

        foreach ($result as $row) {
            if (!is_array($row) || !array_is_list($row) || count($row) !== $columns) {
                throw new RpcException('Unexpected response of rtorrent to "'.$method.'": rows of '.$columns.' values were expected.');
            }

            $rows[] = $row;
        }

        return $rows;
    }

    private static function string(mixed $value, string $method): string
    {
        if (!is_string($value)) {
            throw new RpcException('Unexpected response of rtorrent to "'.$method.'": a string was expected, '.get_debug_type($value).' received.');
        }

        return $value;
    }

    private static function integer(mixed $value, string $method): int
    {
        if (!is_int($value)) {
            throw new RpcException('Unexpected response of rtorrent to "'.$method.'": an integer was expected, '.get_debug_type($value).' received.');
        }

        return $value;
    }

    private static function flag(mixed $value, string $method): bool
    {
        if (!is_int($value) && !is_bool($value)) {
            throw new RpcException('Unexpected response of rtorrent to "'.$method.'": a boolean was expected, '.get_debug_type($value).' received.');
        }

        return (bool) $value;
    }

    private static function size(mixed $value, string $method): int|float
    {
        if (!is_int($value) && !is_float($value)) {
            throw new RpcException('Unexpected response of rtorrent to "'.$method.'": a size was expected, '.get_debug_type($value).' received.');
        }

        return $value;
    }
}
