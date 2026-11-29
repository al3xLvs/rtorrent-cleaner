<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class MoveCommandTest extends CommandTestCase
{
    public function testMovesTheUnnecessaryFilesWithoutOverwritingAnything(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'    => 'movie',
            'downloads/a/info.nfo'   => 'from a',
            'downloads/b/info.nfo'   => 'from b',
            'downloads/README'       => 'no extension',
            'old/info.nfo'           => 'already there',
            'old/README'             => 'already there too'
        ]);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $tester = $this->execute('mv', ['folder' => $root.'/old', '--assume-yes' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertSame('already there', file_get_contents($root.'/old/info.nfo'));
        $this->assertSame('already there too', file_get_contents($root.'/old/README'));
        $this->assertSame('no extension', file_get_contents($root.'/old/README (2)'));
        $this->assertEqualsCanonicalizing(['from a', 'from b'], [file_get_contents($root.'/old/info (2).nfo'), file_get_contents($root.'/old/info (3).nfo')]);
        $this->assertFileExists($root.'/downloads/movie.mkv');
        $this->assertStringContainsString('has been moved to '.$root.'/old/info (2).nfo', $tester->getDisplay());
    }

    public function testDoesNotMoveAgainTheFilesOfATargetFolderInsideTheDownloads(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'          => 'movie',
            'downloads/orphan.txt'         => 'orphan',
            'downloads/old/previous.txt'   => 'moved by a previous run'
        ]);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->execute('mv', ['folder' => $root.'/downloads/old', '--assume-yes' => true]);

        $this->assertFileExists($root.'/downloads/old/previous.txt');
        $this->assertFileDoesNotExist($root.'/downloads/old/previous (2).txt');
        $this->assertFileExists($root.'/downloads/old/orphan.txt');
    }

    public function testMovesIntoAParentOfTheDownloadDirectory(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->execute('mv', ['folder' => $root, '--assume-yes' => true]);

        $this->assertFileExists($root.'/orphan.txt');
        $this->assertFileExists($root.'/downloads/movie.mkv');
    }

    public function testReportsAFileThatCannotBeMovedAndCarriesOn(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write into a read-only directory.');
        }

        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/locked/a.txt' => 'a', 'downloads/b.txt' => 'b', 'old/.keep' => '']);
        chmod($root.'/downloads/locked', 0555);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $tester = $this->execute('mv', ['folder' => $root.'/old', '--assume-yes' => true]);

        chmod($root.'/downloads/locked', 0755);
        $this->assertStringContainsString('Unable to move the file "'.$root.'/downloads/locked/a.txt"', $tester->getDisplay());
        $this->assertFileExists($root.'/downloads/locked/a.txt');
        $this->assertFileExists($root.'/old/b.txt');
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testRefusesToMoveTheFilesOfAHomeDirectory(): void
    {
        $root = $this->createTree(['home/user/ubuntu.iso' => 'iso', 'home/user/.profile' => 'profile', 'home/user/notes.txt' => 'notes', 'old/.keep' => '']);
        $this->startRtorrent([['AAA', 'ubuntu.iso', $root.'/home/user', [['ubuntu.iso', 3]]]]);

        try {
            $this->execute('mv', ['folder' => $root.'/old', '--assume-yes' => true]);
            $this->fail('mv must refuse to clean a home directory.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('"'.$root.'/home/user" (it holds .profile)', $e->getMessage());
        }

        $this->assertFileExists($root.'/home/user/notes.txt');
        $this->assertFileDoesNotExist($root.'/old/notes.txt');
    }

    public function testRefusesToMoveAnythingWhenRtorrentHasNoTorrent(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'old/.keep' => '']);
        $this->startRtorrent([], ['directory.default' => $root.'/downloads']);

        try {
            $this->execute('mv', ['folder' => $root.'/old', '--assume-yes' => true]);
            $this->fail('mv must refuse to run.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('rtorrent has no torrent', $e->getMessage());
        }

        $this->assertFileExists($root.'/downloads/movie.mkv');
    }
}
