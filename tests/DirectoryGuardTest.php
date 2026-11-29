<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rtcleaner\DirectoryGuard;

final class DirectoryGuardTest extends TestCase
{
    use TemporaryDirectory;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function undedicatedDirectories(): iterable
    {
        yield 'system directory' => ['/srv', 'a system directory'];
        yield 'mount points' => ['/mnt', 'a system directory'];
        yield 'parent of the homes' => ['/home', 'a system directory'];
        yield 'home on Linux' => ['/home/alice', 'a home directory'];
        yield 'home on macOS' => ['/Users/alice', 'a home directory'];
        yield 'home of root' => ['/root', 'a home directory'];
    }

    #[DataProvider('undedicatedDirectories')]
    public function testRecognizesTheSystemAndHomeDirectories(string $directory, string $reason): void
    {
        $this->assertSame($reason, DirectoryGuard::reason($directory, null));
    }

    public function testRecognizesTheHomeOfTheUserWhereverItIs(): void
    {
        $root = $this->createTree(['users/alice/notes.txt' => 'notes']);

        $this->assertSame('a home directory', DirectoryGuard::reason($root.'/users/alice', $root.'/users/./alice'));
        $this->assertNull(DirectoryGuard::reason($root.'/users/alice', $root.'/users/bob'));
    }

    public function testRecognizesADirectoryHoldingTheFilesOfAHome(): void
    {
        $root = $this->createTree([
            'ssh/.ssh/id_ed25519'    => 'private key',
            'bashrc/.bashrc'         => 'rc',
            'config/.config/app.ini' => 'config',
            'downloads/movie.mkv'    => 'movie',
            'downloads/.hidden'      => 'not a marker'
        ]);

        $this->assertSame('it holds .ssh', DirectoryGuard::reason($root.'/ssh', null));
        $this->assertSame('it holds .bashrc', DirectoryGuard::reason($root.'/bashrc', null));
        $this->assertSame('it holds .config', DirectoryGuard::reason($root.'/config', null));
        $this->assertNull(DirectoryGuard::reason($root.'/downloads', null));
    }

    public function testAcceptsTheUsualDownloadDirectories(): void
    {
        foreach (['/data/downloads', '/home/alice/downloads', '/srv/rtorrent/downloads', '/mnt/disk1/torrents'] as $directory) {
            $this->assertNull(DirectoryGuard::reason($directory, '/home/alice'), $directory);
        }
    }
}
