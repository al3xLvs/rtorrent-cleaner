<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Rpc;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\JsonRpcCodec;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\RpcException;

final class JsonRpcCodecTest extends TestCase
{
    public function testDescribesTheProtocol(): void
    {
        $codec = new JsonRpcCodec();

        $this->assertSame(Protocol::Json, $codec->protocol());
        $this->assertSame('application/json', $codec->contentType());
    }

    public function testEncodesARequestWithIncreasingIds(): void
    {
        $codec = new JsonRpcCodec();

        $this->assertSame(
            '{"jsonrpc":"2.0","method":"d.multicall2","params":["","default","d.hash=","d.directory="],"id":1}',
            $codec->encodeRequest('d.multicall2', ['', 'default', 'd.hash=', 'd.directory='])
        );
        $this->assertSame(
            '{"jsonrpc":"2.0","method":"directory.default","params":[],"id":2}',
            $codec->encodeRequest('directory.default', [])
        );
    }

    public function testEncodesParametersAsAList(): void
    {
        $json = (new JsonRpcCodec())->encodeRequest('m', ['first' => 'été/✓', 'second' => 5368709120, 'third' => true, 'fourth' => ['k' => 'v']]);

        $this->assertSame('{"jsonrpc":"2.0","method":"m","params":["été/✓",5368709120,true,{"k":"v"}],"id":1}', $json);
    }

    public function testRejectsInvalidUtf8Parameters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new JsonRpcCodec())->encodeRequest('m', ["caf\xE9"]);
    }

    public function testDecodesTheResult(): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('f.multicall', ['HASH', '', 'f.path=', 'f.size_bytes=']);

        $this->assertSame(
            [['dir/été.mkv', 5368709120], ['dir/sub.srt', 0]],
            $codec->decodeResponse('{"id":1,"jsonrpc":"2.0","result":[["dir/été.mkv",5368709120],["dir/sub.srt",0]]}')
        );
    }

    public function testDecodesIntegersTooLargeForPhpAsFloats(): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('m', []);

        $this->assertSame(9.223372036854775808E18, $codec->decodeResponse('{"id":1,"jsonrpc":"2.0","result":9223372036854775808}'));
    }

    public function testDecodesBinaryValuesAsStrings(): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('f.multicall', ['HASH', '', 'f.path_components.as_binary=']);

        $this->assertSame(
            [[['caf'."\xE9".'.txt']], ['bytes' => 'not binary', 'subtype' => null], ['bytes' => [256], 'subtype' => null]],
            $codec->decodeResponse('{"id":1,"jsonrpc":"2.0","result":['
                .'[[{"bytes":[99,97,102,233,46,116,120,116],"subtype":null}]],'
                .'{"bytes":"not binary","subtype":null},'
                .'{"bytes":[256],"subtype":null}'
                .']}')
        );
    }

    public function testThrowsTheError(): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('d.name', ['UNKNOWN']);

        try {
            $codec->decodeResponse('{"error":{"code":-32602,"message":"invalid parameters: invalid target"},"id":1,"jsonrpc":"2.0"}');
            $this->fail('A FaultException was expected.');
        } catch (FaultException $e) {
            $this->assertSame('invalid parameters: invalid target', $e->getFaultString());
            $this->assertSame(-32602, $e->getFaultCode());
        }
    }

    public function testThrowsTheErrorOfAnRtorrentWithJsonRpcDisabled(): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('system.client_version', []);

        $this->expectException(FaultException::class);
        $this->expectExceptionMessage('JSON-RPC not supported (code: -32601)');

        $codec->decodeResponse('{"jsonrpc":"2.0","error":{"code":-32601,"message":"JSON-RPC not supported"},"id":null}');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidResponses(): iterable
    {
        yield 'empty body' => [''];
        yield 'XML' => ['<?xml version="1.0"?><methodResponse/>'];
        yield 'truncated JSON' => ['{"id":1,"jsonrpc":"2.0","result":[["a"'];
        yield 'not an object' => ['"0.16.29"'];
        yield 'no jsonrpc member' => ['{"id":1,"result":"0.16.29"}'];
        yield 'no result' => ['{"id":1,"jsonrpc":"2.0"}'];
        yield 'other id' => ['{"id":2,"jsonrpc":"2.0","result":"0.16.29"}'];
    }

    #[DataProvider('invalidResponses')]
    public function testRejectsInvalidResponses(string $body): void
    {
        $codec = new JsonRpcCodec();
        $codec->encodeRequest('system.client_version', []);

        $this->expectException(RpcException::class);

        try {
            $codec->decodeResponse($body);
        } catch (FaultException $e) {
            $this->fail('A malformed response must not be reported as a fault: '.$e->getMessage());
        }
    }
}
