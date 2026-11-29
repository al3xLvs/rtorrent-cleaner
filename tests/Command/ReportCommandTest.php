<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;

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
        $parameters = $this->calledParameters('d.multicall');
        $this->assertCount(1, $parameters);
        $this->assertSame('main', $parameters[0][1] ?? null);
    }

    public function testDetectsTheProtocolUnlessRpcIsGiven(): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]]);

        $this->execute('report');
        $auto = $this->calledMethods();
        $this->execute('report', ['--rpc' => 'json']);
        $forced = array_slice($this->calledMethods(), count($auto));

        $this->assertSame('system.client_version', $auto[0] ?? null, 'auto mode probes JSON-RPC first');
        $this->assertSame(1, array_count_values($auto)['system.client_version'], 'the probe also gives the version of rtorrent');
        $this->assertSame(1, array_count_values($forced)['system.client_version'] ?? 0, '--rpc=json only asks the version of rtorrent');
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string}>
     */
    public static function multicalls(): iterable
    {
        yield 'rtorrent 0.16.17' => ['0.16.17', [], 'd.multicall'];
        yield 'rtorrent 0.16.16' => ['0.16.16', [], 'd.multicall'];
        yield 'rtorrent 0.16.12' => ['0.16.12', [], 'd.multicall2'];
        yield 'rtorrent 0.9.8 in XML-RPC' => ['0.9.8', ['--rpc' => 'xml'], 'd.multicall2'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('multicalls')]
    public function testListsTheTorrentsWithTheMulticallOfTheVersionOfRtorrent(string $version, array $input, string $multicall): void
    {
        $root = $this->createTree(['downloads/movie.mkv' => 'movie', 'downloads/orphan.txt' => 'orphan']);
        $this->startRtorrent([['AAA', 'movie.mkv', $root.'/downloads', [['movie.mkv', 5]]]], ['system.client_version' => $version]);

        $display = $this->execute('report', $input)->getDisplay();

        $this->assertStringContainsString($root.'/downloads/orphan.txt', $display);
        $this->assertStringNotContainsString($root.'/downloads/movie.mkv', $display);
        $this->assertContains($multicall, $this->calledMethods());
        $this->assertNotContains($multicall === 'd.multicall' ? 'd.multicall2' : 'd.multicall', $this->calledMethods());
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
