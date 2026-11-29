<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Cleaner;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\RpcException;
use Rtcleaner\Rtorrent;
use Symfony\Component\Console\Output\BufferedOutput;

final class CleanerTest extends TestCase
{
    use TemporaryDirectory;

    public function testListsTheFilesThatNoTorrentTracks(): void
    {
        $root = $this->createTree([
            'downloads/single.mkv'         => 'single',
            'downloads/orphan.txt'         => 'orphan',
            'downloads/Album/01.flac'      => '01',
            'downloads/Album/cover.jpg'    => 'cover, not in the torrent'
        ]);
        $cleaner = $this->cleaner([
            ['AAA', 'single.mkv', $root.'/downloads', [['single.mkv', 6]]],
            ['BBB', 'Album', $root.'/downloads/Album', [['01.flac', 2], ['02.flac', 2]]]
        ]);

        $this->assertSame([$root.'/downloads/Album/cover.jpg', $root.'/downloads/orphan.txt'], $this->untracked($cleaner));
        $this->assertSame([['name' => '02.flac', 'size' => 2]], $cleaner->getMissingFiles()['BBB']['files']);
        $this->assertSame(2, $cleaner->getnumTorrents());
    }

    public function testRecognizesTrackedFilesWhateverTheSpellingOfTheirPath(): void
    {
        $root = $this->createTree([
            'downloads/a.mkv'     => 'a',
            'downloads/b.mkv'     => 'b',
            'downloads/c/c.mkv'   => 'c',
            'downloads/d.mkv'     => 'd',
            'downloads/orphan'    => 'orphan'
        ]);
        symlink($root.'/downloads', $root.'/link');

        // Same directory spelled four ways: rtorrent keeps "//" and the paths of rtorrent.rc as written.
        $cleaner = $this->cleaner([
            ['AAA', 'a.mkv', $root.'/downloads', [['a.mkv', 1]]],
            ['BBB', 'b.mkv', $root.'//downloads', [['b.mkv', 1]]],
            ['CCC', 'c', $root.'/downloads/./c/../c', [['c.mkv', 1]]],
            ['DDD', 'd.mkv', $root.'/link', [['d.mkv', 1]]]
        ]);

        $this->assertSame([$root.'/downloads/orphan'], $this->untracked($cleaner));
    }

    public function testConsidersAHardLinkOfATrackedFileAsTracked(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        link($root.'/downloads/movie.mkv', $root.'/downloads/movie-hardlink.mkv');

        $cleaner = $this->cleaner([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->assertSame([], $this->untracked($cleaner));
    }

    public function testResolvesRelativePathsAgainstTheWorkingDirectoryOfRtorrent(): void
    {
        $root = $this->createTree([
            'downloads/single.mkv'    => 'single',
            'downloads/Album/01.flac' => '01',
            'downloads/orphan.txt'    => 'orphan',
            'elsewhere/precious.doc'  => 'not a download'
        ]);
        // Run from another directory: directory.default is "./" by default, rtorrent then reports "." and "./<name>".
        $cleaner = self::inDirectory($root.'/elsewhere', fn (): Cleaner => $this->cleaner([
            ['AAA', 'single.mkv', '.', [['single.mkv', 6]]],
            ['BBB', 'Album', './Album', [['01.flac', 2]]]
        ], ['system.cwd' => $root.'/downloads']));

        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($cleaner));
    }

    public function testRefusesRelativePathsWhenTheWorkingDirectoryOfRtorrentIsUnknown(): void
    {
        $this->createTree(['downloads/single.mkv' => 'single']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('rtorrent reports the relative path "." for the torrent "single.mkv"');

        $this->cleaner([['AAA', 'single.mkv', '.', [['single.mkv', 6]]]]);
    }

    public function testScansTheDefaultDirectoryAlongWithTheDirectoriesOfTheTorrents(): void
    {
        $root = $this->createTree([
            'downloads/A/a.mkv'         => 'a',
            'downloads/B/b.mkv'         => 'b',
            'downloads/Removed/old.mkv' => 'remains of a torrent removed from rtorrent',
            'downloads/loose.txt'       => 'loose',
            'elsewhere/C/c.mkv'         => 'c',
            'elsewhere/C/extra.nfo'     => 'extra'
        ]);
        // Only multi-file torrents: none of them is stored in directory.default itself.
        $cleaner = $this->cleaner([
            ['AAA', 'A', $root.'/downloads/A', [['a.mkv', 1]]],
            ['BBB', 'B', $root.'/downloads/B', [['b.mkv', 1]]],
            ['CCC', 'C', $root.'/elsewhere/C', [['c.mkv', 1]]]
        ], ['directory.default' => $root.'/downloads']);

        $this->assertSame([$root.'/downloads', $root.'/elsewhere/C'], $cleaner->getScannedDirectories());
        $this->assertSame([$root.'/downloads/Removed/old.mkv', $root.'/downloads/loose.txt', $root.'/elsewhere/C/extra.nfo'], $this->untracked($cleaner));
    }

    public function testIgnoresADefaultDirectoryThatCannotBeReached(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);

        foreach (['/nonexistent/downloads', '', '~/downloads'] as $default) {
            $cleaner = $this->cleaner([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]], ['directory.default' => $default]);

            $this->assertSame([$root.'/downloads'], $cleaner->getScannedDirectories(), 'directory.default: "'.$default.'"');
        }
    }

    public function testExpandsTheHomeDirectoryOfRtorrent(): void
    {
        $root = $this->createTree(['home/rtorrent/downloads/orphan.txt' => 'orphan']);

        // directory.default is reported as written in rtorrent.rc, such as "~/downloads".
        $cleaner = $this->cleaner([], ['directory.default' => '~/downloads', 'system.env' => $root.'/home/rtorrent']);

        $this->assertSame([$root.'/home/rtorrent/downloads'], $cleaner->getScannedDirectories());
        $this->assertSame([$root.'/home/rtorrent/downloads/orphan.txt'], $this->untracked($cleaner));
    }

    public function testRefusesPathsInTheHomeOfRtorrentWhenItIsUnknown(): void
    {
        $this->createTree(['downloads/orphan.txt' => 'orphan']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('rtorrent reports the path "~/downloads" for directory.default and its home directory is unknown');

        $this->cleaner([], ['directory.default' => '~/downloads']);
    }

    public function testRefusesToScanTheWholeFilesystem(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('refusing to scan the whole filesystem');

        $this->cleaner([['AAA', 'weird', '/', []]]);
    }

    public function testScansNestedDownloadDirectoriesOnce(): void
    {
        $root = $this->createTree([
            'downloads/single.mkv'             => 'single',
            'downloads/series/S01/e01.mkv'     => 'e01',
            'downloads/series/S01/orphan.nfo'  => 'orphan',
            'downloads/orphan.txt'             => 'orphan'
        ]);
        $cleaner = $this->cleaner([
            ['BBB', 'S01', $root.'/downloads/series/S01', [['e01.mkv', 3]]],
            ['AAA', 'single.mkv', $root.'/downloads', [['single.mkv', 6]]]
        ]);

        $this->assertSame([$root.'/downloads/orphan.txt', $root.'/downloads/series/S01/orphan.nfo'], $this->untracked($cleaner));
    }

    public function testNeverListsTheSessionDirectoryOfRtorrent(): void
    {
        $root = $this->createTree([
            'downloads/single.mkv'                   => 'single',
            'downloads/session/AAA.torrent'          => 'torrent',
            'downloads/session/AAA.torrent.rtorrent' => 'state',
            'downloads/orphan.txt'                   => 'orphan'
        ]);
        $torrents = [['AAA', 'single.mkv', $root.'/downloads', [['single.mkv', 6]]]];

        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($this->cleaner($torrents, ['session.path' => $root.'/downloads/session/'])));
        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($this->cleaner($torrents, ['session.path' => './session/', 'system.cwd' => $root.'/downloads'])));
    }

    public function testNeverListsTheProtectedPaths(): void
    {
        $root = $this->createTree([
            'downloads/single.mkv'       => 'single',
            'downloads/old/moved.txt'    => 'moved by a previous run',
            'downloads/orphan.txt'       => 'orphan'
        ]);
        $output = new BufferedOutput();
        $rtorrent = $this->rtorrent([['AAA', 'single.mkv', $root.'/downloads', [['single.mkv', 6]]]]);

        $cleaner = new Cleaner($rtorrent, [], [], $output, [$root.'/downloads/old']);

        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($cleaner));
    }

    public function testIgnoresTheFilesWhoseNameIsNotValidUtf8(): void
    {
        $root = $this->createTree(['downloads/orphan.txt' => 'orphan']);

        if (@file_put_contents($root.'/downloads/caf'."\xE9".'.txt', 'latin1') === false) {
            $this->markTestSkipped('This filesystem only accepts UTF-8 file names.');
        }

        // xmlrpc-c reports "caf\xE9.txt" as "caf?.txt" (rtorrent 0.9.8) or "caf%E9.txt" (0.16.17).
        $cleaner = $this->cleaner([['AAA', 'caf?.txt', $root.'/downloads', [['caf?.txt', 6]]]]);

        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($cleaner));
        $this->assertSame([['absolute_path' => $root.'/downloads/caf'."\xE9".'.txt', 'size' => 6]], $cleaner->getSkippedFiles());
        $this->assertSame('caf?.txt', $cleaner->getMissingFiles()['AAA']['files'][0]['name']);
    }

    public function testScansTheDefaultDirectoryWhenRtorrentHasNoTorrent(): void
    {
        $root = $this->createTree(['downloads/orphan.txt' => 'orphan']);

        $cleaner = $this->cleaner([], ['directory.default' => './', 'system.cwd' => $root.'/downloads']);

        $this->assertSame(0, $cleaner->getnumTorrents());
        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($cleaner));

        try {
            $cleaner->removeFile($root.'/downloads/orphan.txt');
            $this->fail('Nothing can be deleted when rtorrent has no torrent.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('rtorrent has no torrent', $e->getMessage());
        }

        $this->assertFileExists($root.'/downloads/orphan.txt');
    }

    public function testKeepsScanningTheRootsWhenAProtectedPathHoldsThem(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        $rtorrent = $this->rtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        // mv into a parent of the download directory: the moved files land outside of the scan.
        $cleaner = new Cleaner($rtorrent, [], [], new BufferedOutput(), [$root]);

        $this->assertSame([$root.'/downloads/orphan.txt'], $this->untracked($cleaner));
    }

    public function testDeletesOrMovesOnlyTheUnnecessaryFilesOfTheScan(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'  => 'movie',
            'downloads/orphan.txt' => 'orphan',
            'downloads/other.txt'  => 'other',
            'elsewhere/file.txt'   => 'outside of the scan',
            'old/.keep'            => ''
        ]);
        $cleaner = $this->cleaner([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $operations = [
            'removeFile' => fn (string $path) => $cleaner->removeFile($path),
            'moveFile'   => fn (string $path) => $cleaner->moveFile($path, $root.'/old')
        ];

        foreach ([$root.'/downloads/movie.mkv', $root.'/elsewhere/file.txt', $root.'/downloads/missing.txt', $root.'/downloads/../downloads/orphan.txt'] as $path) {
            foreach ($operations as $name => $operation) {
                try {
                    $operation($path);
                    $this->fail($name.'('.$path.') must be refused.');
                } catch (\RuntimeException $e) {
                    $this->assertStringContainsString('is not a file found unnecessary by this scan', $e->getMessage());
                }
            }
        }

        $cleaner->removeFile($root.'/downloads/orphan.txt');
        $this->assertSame($root.'/old/other.txt', $cleaner->moveFile($root.'/downloads/other.txt', $root.'/old'));
        $this->assertFileDoesNotExist($root.'/downloads/orphan.txt');
        $this->assertFileExists($root.'/old/other.txt');
        $this->assertFileExists($root.'/downloads/movie.mkv');
        $this->assertFileExists($root.'/elsewhere/file.txt');
    }

    public function testListsTheEmptyDirectoriesDeepestFirst(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'            => 'movie',
            'downloads/full/file.txt'        => 'not empty',
            'downloads/hidden/.marker'       => 'a hidden file is a file',
            'downloads/repository/.git/HEAD' => 'ref'
        ]);
        foreach (['a/b/c', 'a/d', 'keep/empty', 'session', '.stfolder', 'Album/.thumbnails'] as $dir) {
            mkdir($root.'/downloads/'.$dir, 0777, true);
        }
        symlink($root.'/downloads/a/d', $root.'/downloads/link');
        $rtorrent = $this->rtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]], ['session.path' => $root.'/downloads/session']);

        $cleaner = new Cleaner($rtorrent, [], ['keep'], new BufferedOutput());

        $this->assertSame(
            [$root.'/downloads/a/b/c', $root.'/downloads/a/b', $root.'/downloads/a/d', $root.'/downloads/Album', $root.'/downloads/a'],
            $cleaner->getEmptyDirectories()
        );
    }

    public function testRemovesOnlyTheEmptyDirectoriesOfTheScan(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        mkdir($root.'/downloads/empty');
        $cleaner = $this->cleaner([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);
        $cleaner->getEmptyDirectories();

        foreach ([$root.'/downloads', $root, $root.'/downloads/movie.mkv'] as $path) {
            try {
                $cleaner->removeDirectory($path);
                $this->fail($path.' must not be removed.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('is not an empty directory of this scan', $e->getMessage());
            }
        }

        $cleaner->removeDirectory($root.'/downloads/empty');
        $this->assertDirectoryDoesNotExist($root.'/downloads/empty');
    }

    public function testNamesTheTorrentThatMadeTheScanFail(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $rtorrent = $this->rtorrent([
            ['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]],
            ['BBB', 'Removed', $root.'/downloads', new FaultException('Could not find info-hash.', -501)]
        ]);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('Unable to list the files of the torrent "Removed" (BBB): Could not find info-hash. The torrent was probably removed from rtorrent during the scan: run the command again.');

        new Cleaner($rtorrent, [], [], new BufferedOutput());
    }

    public function testSuggestsXmlRpcWhenJsonRpcCannotSendATorrent(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $rtorrent = $this->rtorrent([['AAA', 'caf', $root.'/downloads', new FaultException('internal error', -32603)]], [], Protocol::Json);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('Unable to list the files of the torrent "caf" (AAA): internal error. If a name is not valid UTF-8, JSON-RPC cannot send it: run the command again with --rpc=xml.');

        new Cleaner($rtorrent, [], [], new BufferedOutput());
    }

    public function testExplainsWhyTheTorrentsCannotBeListed(): void
    {
        $rtorrent = $this->createStub(Rtorrent::class);
        $rtorrent->method('call')->willThrowException(new FaultException('internal error', -32603));
        $rtorrent->method('protocol')->willReturn(Protocol::Json);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('Unable to list the torrents: internal error. If a name is not valid UTF-8, JSON-RPC cannot send it: run the command again with --rpc=xml.');

        new Cleaner($rtorrent, [], [], new BufferedOutput());
    }

    public function testIgnoresTheMissingFilesThatRtorrentDoesNotDownload(): void
    {
        $root = $this->createTree(['downloads/Album/01.flac' => '01', 'downloads/Album/02.flac' => 'not downloaded, but present']);

        // Priorities: 0 is "off" (not downloaded), 1 normal, 2 high.
        $cleaner = $this->cleaner([['AAA', 'Album', $root.'/downloads/Album', [['01.flac', 2], ['02.flac', 2, 0], ['03.flac', 2, 0], ['04.flac', 2, 2]]]]);

        $this->assertSame([['name' => '04.flac', 'size' => 2]], $cleaner->getMissingFiles()['AAA']['files']);
        $this->assertSame([], $this->untracked($cleaner), 'a file present on disk stays tracked whatever its priority');
    }

    public function testTellsTheTorrentsOutOfReachFromTheTorrentsWithMissingFiles(): void
    {
        $root = $this->createTree(['downloads/Kept/01.flac' => '01']);

        $cleaner = $this->cleaner([
            // Single-file torrent of a volume that is not mounted here.
            ['AAA', 'movie.mkv', '/nonexistent/downloads', [['movie.mkv', 5]]],
            // Multi-file torrent whose directory was deleted: its files are missing.
            ['BBB', 'Deleted', $root.'/downloads/Deleted', [['01.flac', 2]], '', 1],
            // Multi-file torrent of a volume that is not mounted here.
            ['CCC', 'Elsewhere', '/nonexistent/downloads/Elsewhere', [['01.flac', 2]], '', 1],
            ['DDD', 'Kept', $root.'/downloads/Kept', [['01.flac', 2], ['02.flac', 2]], '', 1]
        ]);

        $this->assertSame(['BBB', 'DDD'], array_keys($cleaner->getMissingFiles()));
        $this->assertSame([
            ['hash' => 'AAA', 'torrent' => 'movie.mkv', 'directory' => '/nonexistent/downloads'],
            ['hash' => 'CCC', 'torrent' => 'Elsewhere', 'directory' => '/nonexistent/downloads/Elsewhere']
        ], $cleaner->getUnreachableTorrents());
    }

    public function testNeverListsTheTorrentFileThatRtorrentLoadedTheTorrentFrom(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'           => 'movie',
            'downloads/watch/movie.torrent' => 'loaded by rtorrent',
            'downloads/watch/new.torrent'   => 'not loaded yet'
        ]);

        // d.tied_to_file is reported as written in rtorrent.rc.
        $cleaner = $this->cleaner(
            [['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]], '~/watch/movie.torrent']],
            ['system.env' => $root.'/downloads']
        );

        $this->assertSame([$root.'/downloads/watch/new.torrent'], $this->untracked($cleaner));
    }

    public function testExcludesDirectoriesByNameRelativePathOrAbsolutePath(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'         => 'movie',
            'downloads/Subs/a.srt'        => 'excluded by name',
            'downloads/Album/Subs/b.srt'  => 'excluded by name, deeper',
            'downloads/movies/old/c.txt'  => 'excluded by relative path',
            'downloads/movies/new/d.txt'  => 'not excluded',
            'downloads/keep/e.txt'        => 'excluded by absolute path'
        ]);
        mkdir($root.'/downloads/keep/empty');
        $rtorrent = $this->rtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $cleaner = new Cleaner($rtorrent, [], ['Subs', './movies/old/', $root.'/downloads/./keep'], new BufferedOutput());

        $this->assertSame([$root.'/downloads/movies/new/d.txt'], $this->untracked($cleaner));
        $this->assertNotContains($root.'/downloads/keep/empty', $cleaner->getEmptyDirectories());
    }

    public function testRefusesAnExcludedDirectoryThatDoesNotExist(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $rtorrent = $this->rtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        // A typo must not let rm delete what the user wanted to keep.
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The excluded directory "'.$root.'/downloads/kep" does not exist.');

        new Cleaner($rtorrent, [], [$root.'/downloads/kep'], new BufferedOutput());
    }

    public function testRefusesToCleanADirectoryThatIsNotDedicatedToRtorrent(): void
    {
        $root = $this->createTree([
            'home/user/ubuntu.iso'      => 'iso',
            'home/user/.ssh/id_ed25519' => 'private key',
            'home/user/notes.txt'       => 'notes'
        ]);
        mkdir($root.'/home/user/empty');
        $cleaner = $this->cleaner([['AAA', 'ubuntu.iso', $root.'/home/user', [['ubuntu.iso', 3]]]]);
        $cleaner->getEmptyDirectories();

        $this->assertSame([$root.'/home/user' => 'it holds .ssh'], $cleaner->getUndedicatedDirectories());

        $actions = [
            fn () => $cleaner->removeFile($root.'/home/user/notes.txt'),
            fn () => $cleaner->moveFile($root.'/home/user/notes.txt', $root),
            fn () => $cleaner->removeDirectory($root.'/home/user/empty')
        ];

        foreach ($actions as $action) {
            try {
                $action();
                $this->fail('A directory that is not dedicated to rtorrent must not be cleaned.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('"'.$root.'/home/user" (it holds .ssh)', $e->getMessage());
                $this->assertStringContainsString("--allow-dir='".$root."/home/user'", $e->getMessage());
            }
        }

        $this->assertFileExists($root.'/home/user/notes.txt');
        $this->assertDirectoryExists($root.'/home/user/empty');
    }

    public function testCleansADirectoryThatIsAllowed(): void
    {
        $root = $this->createTree(['home/user/ubuntu.iso' => 'iso', 'home/user/.bashrc' => 'rc', 'home/user/notes.txt' => 'notes']);
        $rtorrent = $this->rtorrent([['AAA', 'ubuntu.iso', $root.'/home/user', [['ubuntu.iso', 3]]]]);
        $cleaner = new Cleaner($rtorrent, [], [], new BufferedOutput(), [], [$root.'/home/./user']);

        $this->assertSame([], $cleaner->getUndedicatedDirectories());

        $cleaner->removeFile($root.'/home/user/notes.txt');
        $this->assertFileDoesNotExist($root.'/home/user/notes.txt');
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: int, 2?: int}>|FaultException, 4?: string, 5?: int}> $torrents hash, name, directory, files (path, size, priority) or the error of f.multicall, .torrent file, multi-file
     * @param array<string, string>                                                                                                        $globals  results of the global commands
     */
    private function cleaner(array $torrents, array $globals = []): Cleaner
    {
        return new Cleaner($this->rtorrent($torrents, $globals), [], [], new BufferedOutput());
    }

    /**
     * rtorrent double: d.multicall2, f.multicall and the global commands of $globals.
     *
     * @param list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: int, 2?: int}>|FaultException, 4?: string, 5?: int}> $torrents hash, name, directory, files (path, size, priority) or the error of f.multicall, .torrent file, multi-file
     * @param array<string, string>                                                                                                        $globals  results of the global commands
     */
    private function rtorrent(array $torrents, array $globals = [], Protocol $protocol = Protocol::Xml): Rtorrent
    {
        $rtorrent = $this->createStub(Rtorrent::class);
        $rtorrent->method('protocol')->willReturn($protocol);
        $rtorrent->method('call')->willReturnCallback(function (string $method, array $params = []) use ($torrents, $globals): mixed {
            if ($method === 'd.multicall2') {
                return array_map(fn (array $torrent): array => [$torrent[0], $torrent[1], $torrent[2], $torrent[4] ?? '', $torrent[5] ?? 0], $torrents);
            }

            if ($method === 'f.multicall') {
                foreach ($torrents as [$hash, , , $files]) {
                    if ($hash === $params[0]) {
                        if ($files instanceof FaultException) {
                            throw $files;
                        }

                        return array_map(fn (array $file): array => [$file[0], $file[1], $file[2] ?? 1], $files);
                    }
                }
            }

            if (array_key_exists($method, $globals)) {
                return $globals[$method];
            }

            if ($method === 'session.path') {
                return '';
            }

            throw new FaultException('method not found: '.$method, -32601);
        });

        return $rtorrent;
    }

    /**
     * @return list<string>
     */
    private function untracked(Cleaner $cleaner): array
    {
        return array_column($cleaner->getFilesNotTracked(), 'absolute_path');
    }
}
