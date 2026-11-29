<?php

namespace Rtcleaner;

use Rtcleaner\Rpc\FaultException;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Finder\Finder;

class Cleaner
{
    protected $output;
    protected $excludeFiles;
    protected $excludeDirectories;
    protected $rtorrent;
    protected $rtorrentCwd;
    protected $directories = [];
    protected $protectedPaths = [];
    protected $numTorrents;
    protected $missingFileData;
    protected $rtorrentFileData;
    protected $trackedPaths = [];
    protected $trackedInodes = [];
    protected $untrackedFileData;
    protected $skippedFileData;
    protected $emptyDirectories = [];
    protected $untrackedPaths = [];

    /**
     * @param array $protectedPaths directories never scanned, in addition to the session directory of rtorrent
     */
    public function __construct(Rtorrent $rtorrent, $excludeFiles, $excludeDirectories, OutputInterface $output, array $protectedPaths = [])
    {
        $this->output = $output;
        $this->excludeFiles = $excludeFiles;
        $this->excludeDirectories = $excludeDirectories;
        $this->rtorrent = $rtorrent;
        $this->getFileListFromRtorrent()->protect($protectedPaths)->getFileListFromDisk();
    }

    protected function getFileListFromRtorrent()
    {
        $torrents = $this->rtorrent->call('d.multicall2', ['', 'default', 'd.hash=', 'd.name=', 'd.directory=']);
        $this->numTorrents = count($torrents);
        $this->missingFileData = [];
        $this->rtorrentFileData = [];

        if ($this->numTorrents === 0) {
            $this->directories = $this->scanRoots([$this->absolutePath($this->rtorrent->call('directory.default'), 'directory.default')]);

            return $this;
        }

        $directories = [];
        $progressBar = new ProgressBar($this->output, $this->numTorrents);
        $progressBar->setFormat(PHP_EOL.' %bar% %percent%%'.PHP_EOL.' remaining time: %remaining%'.PHP_EOL.' status: %status%'.PHP_EOL);
        $progressBar->setMessage('recovering the files list from rtorrent...', 'status');
        $progressBar->setBarCharacter('<fg=green>█</>');
        $progressBar->setEmptyBarCharacter('█');
        $progressBar->setProgressCharacter('<fg=green>█</>');
        $progressBar->start();

        foreach ($torrents as [$hash, $name, $directory]) {
            $directory = $this->absolutePath($directory, 'the torrent "'.$name.'"');

            if (is_dir($directory)) {
                $directories[] = $directory;
            }

            $files = $this->rtorrent->call('f.multicall', [$hash, '', 'f.path=', 'f.size_bytes=']);

            // Sizes are integers, or floats on 32-bit PHP above 2 GiB: no (int) cast, it would truncate them.
            foreach ($files as [$path, $size]) {
                $identity = self::identify(Paths::join($directory, $path));

                if ($identity !== null) {
                    $this->trackedPaths[$identity[0]] = true;
                    $this->trackedInodes[$identity[1]] = true;
                    $this->rtorrentFileData[] = [
                        'absolute_path' => Paths::join($directory, $path),
                        'size'          => $size
                    ];
                } else {
                    if (array_key_exists($hash, $this->missingFileData)) {
                        $this->missingFileData[$hash]['files'][] = [
                            'name' => $path,
                            'size' => $size
                        ];
                    } else {
                        $this->missingFileData[$hash] = [
                            'hash'     => $hash,
                            'torrent'  => $name,
                            'files'    => [
                                ['name' => $path, 'size' => $size]
                            ]
                        ];
                    }
                }
            }

            $progressBar->advance(1);
        }

        $this->directories = $this->scanRoots($directories);
        $progressBar->setMessage('<fg=green>completed successfully!</>', 'status');
        $progressBar->finish();

        return $this;
    }

    /**
     * Never scan the session directory of rtorrent: its files are not tracked by any torrent.
     */
    protected function protect(array $paths)
    {
        try {
            $session = $this->rtorrent->call('session.path');
        } catch (FaultException $e) {
            $session = '';
        }

        if (is_string($session) && $session !== '') {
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

        return $this;
    }

    protected function getFileListFromDisk()
    {
        if (count($this->directories) === 0) {
            throw new \Exception('The files are not able to be reached locally.');
        }

        $this->untrackedFileData = [];
        $this->skippedFileData = [];

        foreach ($this->finder()->files() as $file) {
            $identity = self::identify($file->getPathname());

            // A file is tracked when rtorrent reaches it, whatever the spelling of the path
            // (symbolic links, "//", "./"): same real path, or same inode (hard links).
            if ($identity === null || isset($this->trackedPaths[$identity[0]]) || isset($this->trackedInodes[$identity[1]])) {
                continue;
            }

            $entry = [
                'absolute_path' => $file->getPathname(),
                'size'          => $file->getSize()
            ];

            // rtorrent cannot report a name that is not valid UTF-8 as is: xmlrpc-c alters it
            // ("caf?.txt", "caf%E9.txt"), so the file of a torrent would look unnecessary.
            if (Paths::isUtf8($entry['absolute_path'])) {
                $this->untrackedFileData[] = $entry;
            } else {
                $this->skippedFileData[] = $entry;
            }
        }

        usort($this->untrackedFileData, fn ($a, $b) => strcmp($a['absolute_path'], $b['absolute_path']));
        usort($this->skippedFileData, fn ($a, $b) => strcmp($a['absolute_path'], $b['absolute_path']));
        $this->untrackedPaths = array_flip(array_column($this->untrackedFileData, 'absolute_path'));

        return $this;
    }

    /**
     * rtorrent reports relative paths when they are relative in rtorrent.rc: directory.default
     * is "./" by default. They are relative to the working directory of rtorrent, not to ours.
     */
    protected function absolutePath($path, $context)
    {
        if (Paths::isAbsolute($path)) {
            return $path;
        }

        if ($this->rtorrentCwd === null) {
            try {
                $cwd = $this->rtorrent->call('system.cwd');
            } catch (FaultException $e) {
                $cwd = '';
            }

            if (!is_string($cwd) || !Paths::isAbsolute($cwd)) {
                throw new \RuntimeException('rtorrent reports the relative path "'.$path.'" for '.$context.' and its working directory is unknown: use absolute paths in rtorrent.rc (directory.default, session.path).');
            }

            $this->rtorrentCwd = $cwd;
        }

        return Paths::join($this->rtorrentCwd, $path);
    }

    /**
     * Canonical directories to scan, without duplicates nor nested directories.
     */
    protected function scanRoots(array $directories)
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

        return Paths::topMost($roots);
    }

    protected function finder()
    {
        $finder = (new Finder())->in($this->directories)->ignoreDotFiles(false);

        if ($this->excludeDirectories !== null) {
            foreach ($this->excludeDirectories as $dir) {
                $finder->exclude($dir);
            }
        }

        if ($this->excludeFiles !== null) {
            foreach ($this->excludeFiles as $file) {
                $finder->notName($file);
            }
        }

        if ($this->protectedPaths !== []) {
            $finder->filter(fn (\SplFileInfo $file) => !$this->isProtected($file->getPathname()));
        }

        return $finder;
    }

    protected function isProtected($path)
    {
        foreach ($this->protectedPaths as $protectedPath) {
            if (Paths::isWithin($path, $protectedPath)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Real path and "device:inode" of an existing regular file, null otherwise.
     */
    protected static function identify($path)
    {
        $realPath = realpath($path);

        if ($realPath === false || !is_file($realPath)) {
            return null;
        }

        $stat = stat($realPath);

        return $stat === false ? null : [$realPath, $stat['dev'].':'.$stat['ino']];
    }

    /**
     * Deletes a file listed by getFilesNotTracked().
     */
    public function removeFile($path)
    {
        $this->assertUnnecessary($path);

        if (!@unlink($path)) {
            throw new \RuntimeException('Unable to delete the file "'.$path.'": '.(error_get_last()['message'] ?? 'unknown error').'.');
        }
    }

    /**
     * Moves a file listed by getFilesNotTracked() into $folder without overwriting anything:
     * "name (2).ext" when "name.ext" already exists. Returns the new path.
     */
    public function moveFile($path, $folder)
    {
        $this->assertUnnecessary($path);
        $destination = self::availablePath($folder, substr(strrchr($path, '/'), 1));

        if (!@rename($path, $destination)) {
            throw new \RuntimeException('Unable to move the file "'.$path.'" to "'.$destination.'": '.(error_get_last()['message'] ?? 'unknown error').'.');
        }

        return $destination;
    }

    protected function assertUnnecessary($path)
    {
        $this->assertTorrentsLoaded();

        if (!isset($this->untrackedPaths[$path])) {
            throw new \RuntimeException('"'.$path.'" is not a file found unnecessary by this scan.');
        }
    }

    protected static function availablePath($folder, $name)
    {
        $dot = strrpos($name, '.');
        [$base, $extension] = $dot > 0 ? [substr($name, 0, $dot), substr($name, $dot)] : [$name, ''];
        $path = Paths::join($folder, $name);

        for ($i = 2; file_exists($path) || is_link($path); $i++) {
            $path = Paths::join($folder, $base.' ('.$i.')'.$extension);
        }

        return $path;
    }

    public function getFreeDiskSpace()
    {
        return disk_free_space($this->directories[0]);
    }

    /**
     * Without any torrent, every file looks unnecessary: rtorrent may have lost its session.
     */
    public function assertTorrentsLoaded()
    {
        if ($this->numTorrents === 0) {
            throw new \RuntimeException('rtorrent has no torrent, so every file would look unnecessary: nothing is deleted nor moved. Check that rtorrent loaded its session.');
        }
    }

    public function getnumTorrents()
    {
        return $this->numTorrents;
    }

    public function getMissingFiles()
    {
        return $this->missingFileData;
    }

    public function getFilesNotTracked()
    {
        return $this->untrackedFileData;
    }

    /**
     * Files not tracked by rtorrent but never deleted nor moved: their name is not valid UTF-8.
     */
    public function getSkippedFiles()
    {
        return $this->skippedFileData;
    }

    /**
     * Directories that contain no file at any depth, deepest first: removed in this order, the
     * directories that only held empty directories become empty in turn. Hidden directories
     * (markers such as .stfolder), symbolic links and excluded or protected directories are
     * never listed.
     */
    public function getEmptyDirectories()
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

        usort($directories, fn ($a, $b) => substr_count($b, '/') <=> substr_count($a, '/') ?: strcmp($a, $b));

        return $this->emptyDirectories = $directories;
    }

    public function isEmptyDirectory($path)
    {
        return is_dir($path) && !is_link($path) && !(new \FilesystemIterator($path))->valid();
    }

    /**
     * Removes a directory listed by getEmptyDirectories() if it is still empty.
     */
    public function removeDirectory($path)
    {
        if (!in_array($path, $this->emptyDirectories, true) || !$this->isEmptyDirectory($path)) {
            throw new \RuntimeException('"'.$path.'" is not an empty directory of this scan.');
        }

        if (!@rmdir($path)) {
            throw new \RuntimeException('Unable to remove the directory "'.$path.'": '.(error_get_last()['message'] ?? 'unknown error').'.');
        }
    }

    public function deleteTorrent($hash)
    {
        $this->rtorrent->call('d.erase', [$hash]);
    }

    public function redownload($hash)
    {
        $this->rtorrent->call('d.stop', [$hash]);
        $this->rtorrent->call('d.close', [$hash]);
        $this->rtorrent->call('f.multicall', [$hash, '', 'f.set_create_queued=0', 'f.set_resize_queued=0']);
        $this->rtorrent->call('d.check_hash', [$hash]);
    }
}
