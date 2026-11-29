<?php

declare(strict_types=1);

namespace Rtcleaner;

use Rtcleaner\Rpc\Codec;
use Rtcleaner\Rpc\ConnectionException;
use Rtcleaner\Rpc\FaultException;
use Rtcleaner\Rpc\JsonRpcCodec;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rpc\RpcException;
use Rtcleaner\Rpc\ScgiTransport;
use Rtcleaner\Rpc\XmlRpcCodec;

/**
 * rtorrent client over SCGI, speaking JSON-RPC or XML-RPC.
 *
 * With Protocol::Auto, the first call sends a harmless JSON-RPC request
 * (system.client_version) and falls back to XML-RPC when rtorrent does not answer it
 * in JSON: versions older than 0.15.2 answer with an XML-RPC fault, and recent ones
 * can run with JSON-RPC disabled (network.rpc.use_jsonrpc.set = 0).
 */
class Rtorrent
{
    private ?Codec $codec = null;

    public function __construct(
        private readonly ScgiTransport $transport,
        private readonly Protocol $protocol = Protocol::Auto
    ) {
    }

    /**
     * @param string $address "host:port", or the path of a socket file
     */
    public static function connect(string $address, Protocol $protocol = Protocol::Auto): self
    {
        return new self(ScgiTransport::fromAddress($address), $protocol);
    }

    /**
     * @param list<mixed> $params the first parameter is the target: info-hash, or '' for global commands
     *
     * @throws FaultException       when rtorrent answers with an error
     * @throws ConnectionException  when rtorrent cannot be reached
     * @throws RpcException         when the response is invalid
     */
    public function call(string $method, array $params = []): mixed
    {
        return $this->send($this->codec(), $method, $params);
    }

    /**
     * Protocol in use: JSON-RPC or XML-RPC (detected on the first call in auto mode).
     */
    public function protocol(): Protocol
    {
        return $this->codec()->protocol();
    }

    private function codec(): Codec
    {
        return $this->codec ??= match ($this->protocol) {
            Protocol::Json => new JsonRpcCodec(),
            Protocol::Xml => new XmlRpcCodec(),
            Protocol::Auto => $this->detect(),
        };
    }

    private function detect(): Codec
    {
        $json = new JsonRpcCodec();

        try {
            $this->send($json, 'system.client_version', []);

            return $json;
        } catch (ConnectionException $e) {
            throw $e;
        } catch (RpcException) {
            return new XmlRpcCodec();
        }
    }

    /**
     * @param list<mixed> $params
     */
    private function send(Codec $codec, string $method, array $params): mixed
    {
        $body = $this->transport->request($codec->encodeRequest($method, $params), $codec->contentType());

        try {
            return $codec->decodeResponse($body);
        } catch (FaultException $e) {
            throw $e->withMethod($method);
        }
    }
}
