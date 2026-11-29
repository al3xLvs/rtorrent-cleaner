<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class DebugCommandTest extends CommandTestCase
{
    public function testShowsTheInformationOfATorrent(): void
    {
        $this->startRtorrent([], [
            'd.hash AAA'       => 'AAA',
            'd.name AAA'       => 'movie.mkv',
            'd.size_bytes AAA' => 5368709120,
            'f.multicall AAA'  => [['movie.mkv', 5368709120, 320, '/data/movie.mkv', 0, 1, 0, 0, 1764000000, 0, 0, 0, 1, 0, 0, 1, 0, 320, 320]]
        ]);

        $display = $this->execute('debug', ['hash' => 'AAA'])->getDisplay();

        $this->assertMatchesRegularExpression('/d\.name\s+\| movie\.mkv/', $display);
        $this->assertMatchesRegularExpression('/d\.size_bytes\s+\| 5368709120/', $display);
        $this->assertMatchesRegularExpression('/d\.peer_exchange\s+\| error: method not found: d\.peer_exchange/', $display, 'a command this rtorrent lacks');
        $this->assertMatchesRegularExpression('/f\.frozen_path\s+\| \/data\/movie\.mkv/', $display);
    }
}
