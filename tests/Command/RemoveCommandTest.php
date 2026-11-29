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
}
