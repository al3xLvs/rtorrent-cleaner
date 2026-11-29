<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\ScgiTransport;
use Rtcleaner\Rtorrent;

/**
 * Replays raw SCGI responses recorded from real rtorrent instances (tests/Fixtures/rtorrent):
 * 0.9.8 (xmlrpc-c, Debian 12 and 13), 0.16.12 (tinyxml2, Alpine 3.24) and 0.16.17 (xmlrpc-c, Debian sid).
 */
final class RecordedResponsesTest extends TestCase
{
    private const array MULTICALL = ['', 'default', 'd.hash=', 'd.name=', 'd.directory=', 'd.size_bytes='];

    private const array TORRENTS = [
        ['5A545DBAA71FD4FEE9ED4D8494E0C3BCE5AADE4B', 'Multi & <Folder> été ✓', '/data/downloads/Multi & <Folder> été ✓', 33802],
        ['7B8B09ECB6356ABB1B66BE22E41D787804D63273', 'huge.iso', '/data/downloads', 5368709120],
        ['8ADA7242A044C5F024A5985D1FDEF6762C9F7E36', 'single.bin', '/data/downloads', 65536]
    ];

    private ?FakeScgiServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    /**
     * @return iterable<string, array{string, Protocol}> version, protocol detected
     */
    public static function versions(): iterable
    {
        yield '0.9.8 xmlrpc-c' => ['0.9.8', Protocol::Xml];
        yield '0.16.12 tinyxml2' => ['0.16.12', Protocol::Json];
        yield '0.16.17 xmlrpc-c' => ['0.16.17', Protocol::Json];
    }

    #[DataProvider('versions')]
    public function testDetectsTheProtocolAndDecodesAMulticall(string $version, Protocol $expected): void
    {
        $this->server = FakeScgiServer::start([
            self::fixture($version, 'json-probe'),
            // Recorded alone with id 1: here it answers the second JSON-RPC request.
            $expected === Protocol::Json ? str_replace('{"id":1,', '{"id":2,', self::fixture($version, 'json-d.multicall2')) : self::fixture($version, 'xml-d.multicall2')
        ]);
        $rtorrent = new Rtorrent(new ScgiTransport($this->server->address));

        $this->assertSame(self::TORRENTS, self::sorted($rtorrent->call('d.multicall2', self::MULTICALL)));
        $this->assertSame($expected, $rtorrent->protocol());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function backends(): iterable
    {
        foreach (self::versions() as $name => [$version]) {
            yield $name => [$version];
        }
    }

    #[DataProvider('backends')]
    public function testDecodesTheXmlRpcOutputOfEveryBackend(string $version): void
    {
        $this->server = FakeScgiServer::start([self::fixture($version, 'xml-d.multicall2')]);

        $result = (new Rtorrent(new ScgiTransport($this->server->address), Protocol::Xml))->call('d.multicall2', self::MULTICALL);

        $this->assertSame(self::TORRENTS, self::sorted($result));
    }

    #[DataProvider('backends')]
    public function testDecodesXmlRpcFaults(string $version): void
    {
        $this->server = FakeScgiServer::start([self::fixture($version, 'xml-fault-unknown-method')]);

        try {
            (new Rtorrent(new ScgiTransport($this->server->address), Protocol::Xml))->call('d.does_not_exist', ['']);
            $this->fail('A FaultException was expected.');
        } catch (FaultException $e) {
            $this->assertSame(-506, $e->getFaultCode());
            $this->assertStringContainsStringIgnoringCase("method 'd.does_not_exist' not defined", $e->getFaultString());
        }
    }

    public function testDecodesJsonRpcErrors(): void
    {
        $this->server = FakeScgiServer::start([self::fixture('0.16.17', 'json-error-unknown-hash')]);

        try {
            (new Rtorrent(new ScgiTransport($this->server->address), Protocol::Json))->call('d.name', ['0000000000000000000000000000000000000000']);
            $this->fail('A FaultException was expected.');
        } catch (FaultException $e) {
            $this->assertSame(-32602, $e->getFaultCode());
            $this->assertSame('invalid parameters: info-hash not found', $e->getFaultString());
        }
    }

    public function testFallsBackToXmlRpcWhenJsonRpcIsDisabled(): void
    {
        $this->server = FakeScgiServer::start([
            self::fixture('0.16.17', 'json-disabled-probe'),
            self::fixture('0.16.17', 'xml-d.multicall2')
        ]);
        $rtorrent = new Rtorrent(new ScgiTransport($this->server->address));

        $this->assertSame(self::TORRENTS, self::sorted($rtorrent->call('d.multicall2', self::MULTICALL)));
        $this->assertSame(Protocol::Xml, $rtorrent->protocol());
    }

    private static function fixture(string $version, string $name): string
    {
        $fixture = file_get_contents(__DIR__.'/Fixtures/rtorrent/'.$version.'/'.$name.'.txt');
        self::assertIsString($fixture);

        return $fixture;
    }

    /**
     * The torrents of a d.multicall2 result, sorted by name.
     *
     * @return list<array<mixed>>
     */
    private static function sorted(mixed $torrents): array
    {
        self::assertIsArray($torrents);
        $byName = [];

        foreach ($torrents as $torrent) {
            self::assertIsArray($torrent);
            self::assertIsString($torrent[1] ?? null);
            $byName[$torrent[1]] = $torrent;
        }

        ksort($byName, SORT_STRING);

        return array_values($byName);
    }
}
