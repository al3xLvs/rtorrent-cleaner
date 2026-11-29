<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

/**
 * Serialization of rtorrent calls for one RPC protocol.
 *
 * Decoded values are protocol independent: strings, integers (a float when the value
 * does not fit in a PHP integer), lists and string-keyed arrays. Binary values are
 * returned as raw byte strings.
 */
interface Codec
{
    public function protocol(): Protocol;

    /**
     * Media type sent in the SCGI CONTENT_TYPE header, and expected in the response.
     */
    public function contentType(): string;

    /**
     * @param list<mixed> $params
     *
     * @throws \InvalidArgumentException when a parameter cannot be encoded
     */
    public function encodeRequest(string $method, array $params): string;

    /**
     * @throws FaultException when rtorrent answered with an error
     * @throws RpcException   when the body is not a valid response
     */
    public function decodeResponse(string $body): mixed;
}
