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

    public function testWarnsAboutADirectoryThatIsNotDedicatedToRtorrent(): void
    {
        $root = $this->createTree(['home/user/ubuntu.iso' => 'iso', 'home/user/.zshrc' => 'rc', 'home/user/notes.txt' => 'notes']);
        $home = $root.'/home/user';
        $this->startRtorrent([['AAA', 'ubuntu.iso', $home, [['ubuntu.iso', 3]]]]);

        $display = $this->execute('report')->getDisplay();

        $this->assertStringContainsString('> scanned: '.$home, $display);
        $this->assertStringContainsString($home.' does not look dedicated to rtorrent (it holds .zshrc)', $display);
        $this->assertStringContainsString($home.'/notes.txt', $display, 'report still lists the files');
        $this->assertStringNotContainsString('does not look dedicated', $this->execute('report', ['--allow-dir' => [$home]])->getDisplay());
    }

    public function testExcludesADirectoryOfTheDefaultDirectory(): void
    {
        $root = $this->createTree(['dl/movies/film.mkv' => 'film', 'dl/movies/extra/bonus.nfo' => 'bonus', 'dl/orphan.txt' => 'orphan']);
        $this->startRtorrent([['AAA', 'film.mkv', $root.'/dl/movies', [['film.mkv', 4]]]], ['directory.default' => $root.'/dl']);

        $display = $this->execute('report', ['--exclude-dirs' => ['movies']])->getDisplay();

        $this->assertStringNotContainsString('bonus.nfo', $display);
        $this->assertStringContainsString($root.'/dl/orphan.txt', $display);
    }

    public function testListsTheTorrentsOutOfReachApart(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([
            ['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]],
            ['BBB', 'Elsewhere', '/nonexistent/volume/Elsewhere', [['01.flac', 2]], '', 1]
        ]);

        $display = $this->execute('report')->getDisplay();

        $this->assertStringContainsString('No missing files.', $display);
        $this->assertStringContainsString('1 torrents are out of reach', $display);
        $this->assertStringContainsString('/nonexistent/volume/Elsewhere', $display);
    }

    public function testListsTheTorrentsOfTheMainView(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->execute('report');

        // "default" is the view of the ncurses interface, which rtorrent.rc may filter.
        $parameters = $this->calledParameters('d.multicall2');
        $this->assertCount(1, $parameters);
        $this->assertSame('main', $parameters[0][1] ?? null);
    }

    public function testDetectsTheProtocolUnlessRpcIsGiven(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->execute('report');
        $this->execute('report', ['--rpc' => 'json']);

        $methods = $this->calledMethods();
        $this->assertSame('system.client_version', $methods[0], 'auto mode probes JSON-RPC first');
        $this->assertSame(1, array_count_values($methods)['system.client_version'], '--rpc=json does not probe');
    }

    public function testLogsTheOutputInAFile(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);
        self::inDirectory($root, function () use ($root): void {
            $this->execute('report', ['--log' => null]);
            $this->execute('report', ['--log' => $root.'/custom.log']);
        });

        $this->assertStringContainsString($root.'/downloads/orphan.txt', self::read($root.'/rtorrent-cleaner.log'), '--log without value');
        $this->assertStringContainsString($root.'/downloads/orphan.txt', self::read($root.'/custom.log'));
    }

    private static function read(string $file): string
    {
        $content = file_get_contents($file);
        self::assertIsString($content, $file.' is missing');

        return $content;
    }
}
