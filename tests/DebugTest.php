<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Debug;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rtorrent;

final class DebugTest extends TestCase
{
    public function testOnlyReadsInformation(): void
    {
        $calls = [];
        $rtorrent = $this->createStub(Rtorrent::class);
        $rtorrent->method('call')->willReturnCallback(function (string $method) use (&$calls) {
            $calls[] = $method;

            return $method === 'f.multicall' ? [] : 'value';
        });

        $debug = new Debug($rtorrent, 'HASH');
        $debug->getTorrentInfo();

        $this->assertSame([], $debug->getFilesInfo(), 'a magnet link without metadata has no file');
        $this->assertContains('d.name', $calls);

        foreach ($calls as $method) {
            $this->assertDoesNotMatchRegularExpression(
                '/^d\.(resume|start|stop|close|open|erase|pause|check_hash|save_.*|update_priorities|tracker_announce)$|\.set$/',
                $method,
                'debug must not change the state of rtorrent'
            );
        }
    }

    public function testShowsTheErrorOfACommandThisRtorrentDoesNotSupport(): void
    {
        $rtorrent = $this->createStub(Rtorrent::class);
        $rtorrent->method('call')->willReturnCallback(function (string $method) {
            if ($method === 'd.peer_exchange') {
                throw new FaultException('method not found: d.peer_exchange', -32601);
            }

            return 'value';
        });

        $info = (new Debug($rtorrent, 'HASH'))->getTorrentInfo();

        $this->assertSame('error: method not found: d.peer_exchange', $info['d.peer_exchange']);
        $this->assertSame('value', $info['d.name']);
    }
}
