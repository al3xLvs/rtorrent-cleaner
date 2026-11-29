<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class ReportCommandTest extends CommandTestCase
{
    public function testWarnsThatEveryFileIsListedWhenRtorrentHasNoTorrent(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([], ['directory.default' => $root.'/downloads']);

        $display = $this->execute('report')->getDisplay();

        $this->assertStringContainsString('rtorrent has no torrent: every file is listed as not tracked.', $display);
        $this->assertStringContainsString($root.'/downloads/movie.mkv', $display);
    }
}
