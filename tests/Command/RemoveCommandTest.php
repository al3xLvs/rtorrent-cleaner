<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class RemoveCommandTest extends CommandTestCase
{
    public function testDeletesTheFilesThatNoTorrentTracks(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $tester = $this->execute('rm', ['--assume-yes' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileExists($root.'/downloads/movie.mkv');
        $this->assertFileDoesNotExist($root.'/downloads/orphan.txt');
        $this->assertStringContainsString('> scanned: '.$root.'/downloads', $tester->getDisplay());
    }

    public function testKeepsTheTorrentFilesOfAWatchedDirectoryThatRtorrentLoaded(): void
    {
        $root = $this->createTree([
            'downloads/movie.mkv'           => 'movie',
            'downloads/watch/movie.torrent' => 'loaded by rtorrent',
            'downloads/watch/new.torrent'   => 'not loaded yet'
        ]);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]], $root.'/downloads/watch/movie.torrent']]);

        $this->execute('rm', ['--assume-yes' => true]);

        $this->assertFileExists($root.'/downloads/watch/movie.torrent');
        $this->assertFileDoesNotExist($root.'/downloads/watch/new.torrent', 'not loaded: exclude the watched directory to keep it');
    }

    public function testRefusesToCleanAHomeDirectoryUnlessItIsAllowed(): void
    {
        $root = $this->createTree([
            'home/user/ubuntu.iso'            => 'iso',
            'home/user/.ssh/id_ed25519'       => 'private key',
            'home/user/.bashrc'               => 'rc',
            'home/user/Documents/invoice.pdf' => 'invoice'
        ]);
        $home = $root.'/home/user';
        $this->startRtorrent([['AAA', 'ubuntu.iso', $home, [['ubuntu.iso', 3]]]]);

        try {
            $this->execute('rm', ['--assume-yes' => true]);
            $this->fail('rm must refuse to clean a home directory.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('"'.$home.'" (it holds .ssh)', $e->getMessage());
        }

        $this->assertFileExists($home.'/.ssh/id_ed25519');
        $this->assertFileExists($home.'/Documents/invoice.pdf');

        $tester = $this->execute('rm', ['--assume-yes' => true, '--allow-dir' => [$home]]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileDoesNotExist($home.'/Documents/invoice.pdf');
        $this->assertFileExists($home.'/ubuntu.iso');
    }

    public function testRefusesToCleanTheDefaultDirectoryOfRtorrentWhenItIsAHome(): void
    {
        $root = $this->createTree(['home/user/.bashrc' => 'rc', 'home/user/notes.txt' => 'notes', 'downloads/Album/01.flac' => '01']);
        // Default configuration of rtorrent, started from the home directory.
        $this->startRtorrent([['AAA', 'Album', $root.'/downloads/Album', [['01.flac', 2]]]], [
            'directory.default' => './',
            'system.cwd'        => $root.'/home/user'
        ]);

        try {
            $this->execute('rm', ['--assume-yes' => true]);
            $this->fail('rm must refuse to clean a home directory.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('"'.$root.'/home/user" (it holds .bashrc)', $e->getMessage());
        }

        $this->assertFileExists($root.'/home/user/notes.txt');
    }

    public function testReportsAFileThatCannotBeDeletedAndCarriesOn(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can delete from a read-only directory.');
        }

        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/locked/a.txt' => 'a', 'downloads/b.txt' => 'b']);
        chmod($root.'/downloads/locked', 0555);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $tester = $this->execute('rm', ['--assume-yes' => true]);

        chmod($root.'/downloads/locked', 0755);
        $this->assertStringContainsString('Unable to delete the file "'.$root.'/downloads/locked/a.txt"', $tester->getDisplay());
        $this->assertStringNotContainsString('locked/a.txt</> has been removed', $tester->getDisplay());
        $this->assertFileExists($root.'/downloads/locked/a.txt');
        $this->assertFileDoesNotExist($root.'/downloads/b.txt');
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testAsksBeforeRemovingEachEmptyDirectory(): void
    {
        $root = $this->createDirectories(['nested/inner', 'empty']);

        $tester = $this->execute('rm', [], ['yes', 'no', 'yes']);

        $this->assertDirectoryDoesNotExist($root.'/downloads/nested/inner');
        $this->assertDirectoryExists($root.'/downloads/empty');
        $this->assertDirectoryDoesNotExist($root.'/downloads/nested', 'emptied by the removal of its subdirectory');
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testDoesNotAskForADirectoryThatIsNotEmpty(): void
    {
        $root = $this->createDirectories(['nested/inner', 'empty']);

        $tester = $this->execute('rm', [], ['no', 'yes']);

        $this->assertDirectoryExists($root.'/downloads/nested/inner');
        $this->assertDirectoryDoesNotExist($root.'/downloads/empty');
        $this->assertSame(2, substr_count($tester->getDisplay(), 'Do you want delete the empty directory'), 'nested still holds inner');
    }

    public function testKeepsTheEmptyDirectoriesWithoutConfirmation(): void
    {
        $root = $this->createDirectories(['nested/inner', 'empty']);

        $this->execute('rm');

        $this->assertDirectoryExists($root.'/downloads/nested/inner');
        $this->assertDirectoryExists($root.'/downloads/empty');
    }

    public function testRemovesTheEmptyDirectoriesWithAssumeYesExceptTheExcludedOnes(): void
    {
        $root = $this->createDirectories(['nested/inner', 'keep/inner', 'synced/.stfolder']);

        $tester = $this->execute('rm', ['--assume-yes' => true, '--exclude-dirs' => ['keep']]);

        $this->assertDirectoryDoesNotExist($root.'/downloads/nested');
        $this->assertDirectoryExists($root.'/downloads/keep/inner');
        $this->assertDirectoryExists($root.'/downloads/synced/.stfolder', 'hidden directories are markers');
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testQuitStopsTheCommand(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        mkdir($root.'/downloads/empty');
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $tester = $this->execute('rm', [], ['quit']);

        $this->assertFileExists($root.'/downloads/orphan.txt');
        $this->assertDirectoryExists($root.'/downloads/empty');
        $this->assertStringNotContainsString('empty directory', $tester->getDisplay(), 'no question about the directories after quit');
    }

    public function testReportsADirectoryThatCannotBeRemovedAndCarriesOn(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can remove a directory from a read-only parent.');
        }

        $root = $this->createDirectories(['locked/inner', 'empty']);
        chmod($root.'/downloads/locked', 0555);

        $tester = $this->execute('rm', ['--assume-yes' => true]);

        chmod($root.'/downloads/locked', 0755);
        $this->assertStringContainsString('Unable to remove the directory "'.$root.'/downloads/locked/inner"', $tester->getDisplay());
        $this->assertDirectoryExists($root.'/downloads/locked/inner');
        $this->assertDirectoryDoesNotExist($root.'/downloads/empty');
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testRefusesToDeleteAnythingWhenRtorrentHasNoTorrent(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([], ['directory.default' => $root.'/downloads']);

        try {
            $this->execute('rm', ['--assume-yes' => true]);
            $this->fail('rm must refuse to run.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('rtorrent has no torrent', $e->getMessage());
        }

        $this->assertFileExists($root.'/downloads/movie.mkv');
    }

    /**
     * A download directory with one tracked file and the given empty directories.
     *
     * @param list<string> $directories
     */
    private function createDirectories(array $directories): string
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);

        foreach ($directories as $directory) {
            mkdir($root.'/downloads/'.$directory, 0777, true);
        }

        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        return $root;
    }
}
