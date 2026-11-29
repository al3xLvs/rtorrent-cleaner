<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Rpc\ConnectionException;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\ScgiTransport;
use Rtcleaner\Rtorrent;

final class RtorrentTest extends TestCase
{
    // Answer of rtorrent < 0.15.2 to a JSON-RPC request: its XML-RPC parser rejects the body.
    private const string XML_PARSE_FAULT = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\r\n<methodResponse>\r\n<fault>\r\n<value><struct>\r\n"
        ."<member><name>faultCode</name>\r\n<value><i4>-503</i4></value></member>\r\n"
        ."<member><name>faultString</name>\r\n<value><string>XML-RPC parse error</string></value></member>\r\n"
        ."</struct></value>\r\n</fault>\r\n</methodResponse>\r\n";

    private ?FakeScgiServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    public function testUsesJsonRpcWhenRtorrentSupportsIt(): void
    {
        $this->server = FakeScgiServer::start([
            self::json('{"id":1,"jsonrpc":"2.0","result":"0.16.29"}'),
            self::json('{"id":2,"jsonrpc":"2.0","result":"/data/downloads"}'),
            self::json('{"id":3,"jsonrpc":"2.0","result":[["HASH","name",5368709120]]}')
        ]);
        $rtorrent = $this->client(Protocol::Auto);

        $this->assertSame('/data/downloads', $rtorrent->call('directory.default'));
        $this->assertSame([['HASH', 'name', 5368709120]], $rtorrent->call('d.multicall2', ['', 'default', 'd.hash=', 'd.name=', 'd.size_bytes=']));
        $this->assertSame(Protocol::Json, $rtorrent->protocol());

        $requests = $this->server->requests();
        $this->assertCount(3, $requests, 'the protocol is detected only once');
        $this->assertSame('{"jsonrpc":"2.0","method":"system.client_version","params":[],"id":1}', $requests[0]['body']);
        $this->assertSame('{"jsonrpc":"2.0","method":"directory.default","params":[],"id":2}', $requests[1]['body']);
        $this->assertSame(['CONTENT_TYPE', 'application/json'], $requests[2]['headers'][2]);
    }

    public function testFallsBackToXmlRpcWithAnOlderRtorrent(): void
    {
        $this->server = FakeScgiServer::start([
            self::xml(self::XML_PARSE_FAULT),
            self::xml('<?xml version="1.0" encoding="UTF-8"?><methodResponse><params><param><value><string>/data/downloads</string></value></param></params></methodResponse>')
        ]);
        $rtorrent = $this->client(Protocol::Auto);

        $this->assertSame('/data/downloads', $rtorrent->call('directory.default'));
        $this->assertSame(Protocol::Xml, $rtorrent->protocol());

        $requests = $this->server->requests();
        $this->assertCount(2, $requests);
        $this->assertSame(['CONTENT_TYPE', 'application/json'], $requests[0]['headers'][2]);
        $this->assertSame(['CONTENT_TYPE', 'text/xml'], $requests[1]['headers'][2]);
        $this->assertStringContainsString('<methodName>directory.default</methodName>', $requests[1]['body']);
    }

    public function testFallsBackToXmlRpcWhenJsonRpcIsDisabled(): void
    {
        $this->server = FakeScgiServer::start([
            self::json('{"jsonrpc":"2.0","error":{"code":-32601,"message":"JSON-RPC not supported"},"id":null}'),
            self::xml('<methodResponse><params><param><value><string>0.16.29</string></value></param></params></methodResponse>')
        ]);

        $this->assertSame(Protocol::Xml, $this->client(Protocol::Auto)->protocol());
    }

    public function testFallsBackToXmlRpcWhenTheJsonRequestIsRejected(): void
    {
        $this->server = FakeScgiServer::start([
            FakeScgiServer::CLOSE,
            self::xml('<methodResponse><params><param><value><string>0.9.8</string></value></param></params></methodResponse>')
        ]);

        $this->assertSame(Protocol::Xml, $this->client(Protocol::Auto)->protocol());
    }

    public function testDoesNotFallBackWhenRtorrentCannotBeReached(): void
    {
        $address = FakeScgiServer::unusedAddress();

        $this->expectException(ConnectionException::class);

        (new Rtorrent(new ScgiTransport($address)))->call('directory.default');
    }

    public function testDoesNotFallBackWhenTheDetectionTimesOut(): void
    {
        $this->server = FakeScgiServer::start([
            FakeScgiServer::HANG,
            self::xml('<methodResponse><params><param><value><string>/data/downloads</string></value></param></params></methodResponse>')
        ]);

        try {
            (new Rtorrent(new ScgiTransport($this->server->address, 1.0, 0.5)))->call('directory.default');
            $this->fail('A ConnectionException was expected.');
        } catch (ConnectionException $e) {
            $this->assertCount(1, $this->server->requests(), 'no XML-RPC request after the timeout');
        }
    }

    public function testForcedProtocolsSkipTheDetection(): void
    {
        $this->server = FakeScgiServer::start([
            self::json('{"id":1,"jsonrpc":"2.0","result":"/data/downloads"}'),
            self::xml('<methodResponse><params><param><value><string>/data/downloads</string></value></param></params></methodResponse>')
        ]);

        $this->assertSame('/data/downloads', $this->client(Protocol::Json)->call('directory.default'));
        $this->assertSame('/data/downloads', $this->client(Protocol::Xml)->call('directory.default'));

        $requests = $this->server->requests();
        $this->assertSame('{"jsonrpc":"2.0","method":"directory.default","params":[],"id":1}', $requests[0]['body']);
        $this->assertStringContainsString('<methodName>directory.default</methodName>', $requests[1]['body']);
    }

    public function testForcedJsonRpcFailsWithAnOlderRtorrent(): void
    {
        $this->server = FakeScgiServer::start([self::xml(self::XML_PARSE_FAULT)]);

        $this->expectExceptionMessage('answered with "text/xml" instead of "application/json"');

        $this->client(Protocol::Json)->call('directory.default');
    }

    public function testReportsTheMethodOfAFault(): void
    {
        $this->server = FakeScgiServer::start([
            self::json('{"error":{"code":-32602,"message":"invalid parameters: info-hash not found"},"id":1,"jsonrpc":"2.0"}')
        ]);

        try {
            $this->client(Protocol::Json)->call('d.name', ['0000000000000000000000000000000000000000']);
            $this->fail('A FaultException was expected.');
        } catch (FaultException $e) {
            $this->assertSame('rtorrent returned an error to "d.name": invalid parameters: info-hash not found (code: -32602)', $e->getMessage());
            $this->assertSame('d.name', $e->getMethod());
            $this->assertSame(-32602, $e->getFaultCode());
            $this->assertSame(0, $e->getCode(), 'the console turns the exception code into the exit status');
        }
    }

    public function testReadsTheVersionOfRtorrentOnce(): void
    {
        $this->server = FakeScgiServer::rtorrent(['system.client_version' => '0.16.29']);

        $auto = $this->client(Protocol::Auto);
        $this->assertSame(Protocol::Json, $auto->protocol());
        $this->assertSame('0.16.29', $auto->clientVersion());
        $this->assertCount(1, $this->server->requests(), 'given by the detection of the protocol');

        $this->assertSame('0.16.29', $this->client(Protocol::Xml)->clientVersion());
        $this->assertCount(2, $this->server->requests(), 'asked once without detection');
    }

    public function testTheVersionOfRtorrentMayBeUnknown(): void
    {
        $this->server = FakeScgiServer::rtorrent([]);

        $this->assertSame('', $this->client(Protocol::Json)->clientVersion());
    }

    public function testTheFakeRtorrentAnswersInTheProtocolOfTheRequest(): void
    {
        $this->server = FakeScgiServer::rtorrent([
            'directory.default' => '/data/downloads',
            'f.multicall AAA'   => [['café & <co>.mkv', 5368709120, 1]],
            'd.is_open AAA'     => true
        ]);

        foreach ([Protocol::Json, Protocol::Xml] as $protocol) {
            $rtorrent = $this->client($protocol);

            $this->assertSame('/data/downloads', $rtorrent->call('directory.default'), $protocol->label());
            $this->assertSame([['café & <co>.mkv', 5368709120, 1]], $rtorrent->call('f.multicall', ['AAA', '', 'f.path=']), $protocol->label());
            $this->assertTrue($rtorrent->call('d.is_open', ['AAA']), $protocol->label());

            try {
                $rtorrent->call('d.name', ['AAA']);
                $this->fail('A FaultException was expected with '.$protocol->label().'.');
            } catch (FaultException $e) {
                $this->assertSame('d.name', $e->getMethod());
            }
        }
    }

    private function client(Protocol $protocol): Rtorrent
    {
        self::assertNotNull($this->server);

        return new Rtorrent(new ScgiTransport($this->server->address), $protocol);
    }

    private static function json(string $body): string
    {
        return FakeScgiServer::response($body, 'application/json');
    }

    private static function xml(string $body): string
    {
        return FakeScgiServer::response($body, 'text/xml');
    }
}
