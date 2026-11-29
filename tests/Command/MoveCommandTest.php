<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class MoveCommandTest extends CommandTestCase
{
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
