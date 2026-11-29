<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Rpc;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Rpc\ConnectionException;
use Rtcleaner\Rpc\RpcException;
use Rtcleaner\Rpc\ScgiTransport;
use Rtcleaner\Tests\FakeScgiServer;

final class ScgiTransportTest extends TestCase
{
    private ?FakeScgiServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    public function testBuildsTheAddressFromTheScgiArgument(): void
    {
        $this->assertSame('tcp://127.0.0.1:5000', ScgiTransport::fromAddress('127.0.0.1:5000')->getAddress());
        $this->assertSame('tcp://rtorrent:5000', ScgiTransport::fromAddress('rtorrent:5000')->getAddress());
        $this->assertSame('tcp://[::1]:5000', ScgiTransport::fromAddress('[::1]:5000')->getAddress());
        $this->assertSame('unix:///run/rtorrent/rpc.socket', ScgiTransport::fromAddress('/run/rtorrent/rpc.socket')->getAddress());
        $this->assertSame('unix://./rpc:1.socket', ScgiTransport::fromAddress('./rpc:1.socket')->getAddress());
        $this->assertSame('unix://rpc.socket', ScgiTransport::fromAddress('rpc.socket')->getAddress());
    }

    public function testRejectsAnInvalidPort(): void
    {
        foreach (['localhost:', 'localhost:http', 'localhost:99999', ':5000'] as $address) {
            try {
                ScgiTransport::fromAddress($address);
                $this->fail($address.' must be rejected.');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Invalid SCGI address "'.$address.'"', $e->getMessage());
            }
        }
    }

    public function testSendsAnScgiRequestAndReturnsTheBody(): void
    {
        $this->server = FakeScgiServer::start([FakeScgiServer::response('{"result":1}', 'application/json')]);

        $body = (new ScgiTransport($this->server->address))->request('{"id":1}', 'application/json');

        $this->assertSame('{"result":1}', $body);
        $request = $this->server->requests()[0];
        $this->assertSame("54:CONTENT_LENGTH\x008\x00SCGI\x001\x00CONTENT_TYPE\x00application/json\x00,{\"id\":1}", $request['raw']);
        $this->assertSame([['CONTENT_LENGTH', '8'], ['SCGI', '1'], ['CONTENT_TYPE', 'application/json']], $request['headers']);
    }

    public function testWorksOverAUnixSocket(): void
    {
        $this->server = FakeScgiServer::start([FakeScgiServer::response('<methodResponse/>', 'text/xml')], true);

        $this->assertStringStartsWith('unix://', $this->server->address);
        $this->assertSame('<methodResponse/>', (new ScgiTransport($this->server->address))->request('<methodCall/>', 'text/xml'));
    }

    public function testSendsLargeRequestsAndReadsLargeResponses(): void
    {
        $large = str_repeat('x', 3000000);
        $this->server = FakeScgiServer::start([FakeScgiServer::response($large, 'text/xml')]);

        $this->assertSame($large, (new ScgiTransport($this->server->address))->request($large, 'text/xml'));
        $this->assertSame($large, $this->server->requests()[0]['body']);
    }

    public function testAcceptsHeadersSeparatedByLineFeeds(): void
    {
        $this->server = FakeScgiServer::start(["Status: 200 OK\nContent-Type: text/xml\n\n<a>\r\n\r\n</a>"]);

        $this->assertSame("<a>\r\n\r\n</a>", (new ScgiTransport($this->server->address))->request('<b/>', 'text/xml'));
    }

    public function testFailsWhenRtorrentClosesTheConnectionWithoutAnswering(): void
    {
        $this->server = FakeScgiServer::start([FakeScgiServer::CLOSE]);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('closed the connection without answering');

        try {
            (new ScgiTransport($this->server->address))->request('<b/>', 'text/xml');
        } catch (ConnectionException $e) {
            $this->fail('The request reached rtorrent: this is not a connection failure.');
        }
    }

    public function testFailsOnAnErrorStatus(): void
    {
        $this->server = FakeScgiServer::start(["Status: 500 Internal Server Error\r\nContent-Type: text/xml\r\n\r\n"]);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('answered with the status "500 Internal Server Error"');

        (new ScgiTransport($this->server->address))->request('<b/>', 'text/xml');
    }

    public function testFailsOnAnIncompleteResponse(): void
    {
        $this->server = FakeScgiServer::start(["Status: 200 OK\r\nContent-Type: text/xml\r\nContent-Length: 100\r\n\r\n<methodResponse>"]);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('16 bytes received, 100 expected');

        (new ScgiTransport($this->server->address))->request('<b/>', 'text/xml');
    }

    public function testFailsWhenTheResponseIsOfAnotherType(): void
    {
        $this->server = FakeScgiServer::start([FakeScgiServer::response('<methodResponse/>', 'text/xml')]);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('answered with "text/xml" instead of "application/json"');

        (new ScgiTransport($this->server->address))->request('{}', 'application/json');
    }

    public function testFailsWithoutScgiHeader(): void
    {
        $this->server = FakeScgiServer::start(['<methodResponse/>']);

        $this->expectException(RpcException::class);
        $this->expectExceptionMessage('no SCGI header found');

        (new ScgiTransport($this->server->address))->request('<b/>', 'text/xml');
    }

    public function testFailsToConnectWhenNothingListens(): void
    {
        $address = FakeScgiServer::unusedAddress();

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('Unable to connect to rtorrent ('.$address.')');

        (new ScgiTransport($address))->request('<b/>', 'text/xml');
    }

    public function testFailsToConnectToAMissingSocketFile(): void
    {
        $this->expectException(ConnectionException::class);

        ScgiTransport::fromAddress(sys_get_temp_dir().'/rtc-missing.socket')->request('<b/>', 'text/xml');
    }

    public function testTimesOutWhenRtorrentDoesNotAnswer(): void
    {
        $this->server = FakeScgiServer::start([FakeScgiServer::HANG]);

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('did not answer within 0.5 seconds');

        (new ScgiTransport($this->server->address, 1.0, 0.5))->request('<b/>', 'text/xml');
    }
}
