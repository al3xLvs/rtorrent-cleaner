<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

final class TorrentsCommandTest extends CommandTestCase
{
    private const array ACTIONS = ['d.stop AAA' => 0, 'd.close AAA' => 0, 'd.check_hash AAA' => 0, 'd.start AAA' => 0, 'd.erase AAA' => 0];

    public function testRedownloadsTheMissingFilesAndStartsTheTorrentAgain(): void
    {
        $root = $this->createTree(['downloads/Album/01.flac' => '01']);
        $this->startRtorrent([['AAA', 'Album', $root.'/downloads/Album', [['01.flac', 2], ['02.flac', 2]]]], self::ACTIONS);

        $tester = $this->execute('torrents', [], ['redownload']);

        // d.check_hash alone leaves a stopped torrent stopped.
        $this->assertSame(['d.stop', 'd.close', 'f.multicall', 'd.check_hash', 'd.start'], array_slice($this->calledMethods(), -5));
        $this->assertStringContainsString('02.flac', $tester->getDisplay());
        $this->assertStringContainsString('Album has been restarted', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testDeletesATorrentWithoutItsData(): void
    {
        $root = $this->createTree(['downloads/Album/01.flac' => '01']);
        $this->startRtorrent([['AAA', 'Album', $root.'/downloads/Album', [['01.flac', 2], ['02.flac', 2]]]], self::ACTIONS);

        $tester = $this->execute('torrents', [], ['delete']);

        $this->assertSame(['d.erase'], array_slice($this->calledMethods(), -1));
        $this->assertStringContainsString('Album was deleted without the data', $tester->getDisplay());
        $this->assertFileExists($root.'/downloads/Album/01.flac');
    }

    public function testNeverOffersATorrentOutOfReach(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([
            ['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]],
            ['BBB', 'Elsewhere', '/nonexistent/volume/Elsewhere', [['01.flac', 2]], '', 1]
        ], self::ACTIONS);

        $display = $this->execute('torrents')->getDisplay();

        $this->assertStringContainsString('No missing files', $display);
        $this->assertStringContainsString('1 torrents are out of reach', $display);
    }

    public function testDoesNothingUnlessAskedAndStopsOnQuit(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([
            ['AAA', 'First', $root.'/downloads', [['first.mkv', 1]]],
            ['BBB', 'Second', $root.'/downloads', [['second.mkv', 1]]],
            ['CCC', 'Third', $root.'/downloads', [['third.mkv', 1]]]
        ], self::ACTIONS);

        $tester = $this->execute('torrents', [], ['nothing', 'quit']);

        $this->assertStringContainsString('Files are missing for 3 torrents.', $tester->getDisplay());
        $this->assertStringContainsString('torrent ignored', $tester->getDisplay());
        $this->assertStringNotContainsString('third.mkv', $tester->getDisplay(), 'no question after quit');
        $this->assertSame([], array_intersect(['d.stop', 'd.close', 'd.check_hash', 'd.start', 'd.erase'], $this->calledMethods()));
    }
}
