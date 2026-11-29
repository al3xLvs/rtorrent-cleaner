<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

/**
 * JSON-RPC 2.0, supported by rtorrent 0.15.2 and later on the same SCGI socket as XML-RPC.
 *
 * rtorrent only accepts positional parameters, the first one being the target
 * (info-hash or empty string). It cannot serialize strings that are not valid UTF-8:
 * such a call fails with an error instead of returning altered data.
 */
final class JsonRpcCodec implements Codec
{
    private int $id = 0;

    #[\Override]
    public function protocol(): Protocol
    {
        return Protocol::Json;
    }

    #[\Override]
    public function contentType(): string
    {
        return 'application/json';
    }

    /**
     * @param array<mixed> $params any array: sent as a list
     */
    #[\Override]
    public function encodeRequest(string $method, array $params): string
    {
        $request = [
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => array_values($params),
            'id'      => ++$this->id
        ];

        try {
            return json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Unable to encode the JSON-RPC request: '.$e->getMessage().'.', 0, $e);
        }
    }

    #[\Override]
    public function decodeResponse(string $body): mixed
    {
        try {
            $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new RpcException('Invalid JSON-RPC response: '.$e->getMessage().'.', 0, $e);
        }

        if (!is_array($response) || ($response['jsonrpc'] ?? null) !== '2.0') {
            throw new RpcException('Invalid JSON-RPC response: "jsonrpc": "2.0" member not found.');
        }

        if (isset($response['error'])) {
            $error = $response['error'];

            throw new FaultException(
                is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : 'unknown error',
                is_array($error) && is_int($error['code'] ?? null) ? $error['code'] : 0
            );
        }

        if (!array_key_exists('result', $response)) {
            throw new RpcException('Invalid JSON-RPC response: "result" member not found.');
        }

        if (($response['id'] ?? null) !== $this->id) {
            throw new RpcException('Invalid JSON-RPC response: the id does not match the request.');
        }

        return self::decodeBinary($response['result']);
    }

    /**
     * rtorrent serializes binary strings (*.as_binary commands) as {"bytes": [...], "subtype": null}.
     * Turn them back into strings, as XML-RPC does for <base64> values.
     */
    private static function decodeBinary(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $binary = self::binary($value);

        if ($binary !== null) {
            return $binary;
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::decodeBinary($item);
            }
        }

        return $value;
    }

    /**
     * @param array<mixed> $value
     */
    private static function binary(array $value): ?string
    {
        if (count($value) !== 2 || !array_key_exists('subtype', $value) || !($value['subtype'] === null || is_int($value['subtype']))) {
            return null;
        }

        if (!isset($value['bytes']) || !is_array($value['bytes']) || !array_is_list($value['bytes'])) {
            return null;
        }

        $string = '';

        foreach ($value['bytes'] as $byte) {
            if (!is_int($byte) || $byte < 0 || $byte > 255) {
                return null;
            }

            $string .= chr($byte);
        }

        return $string;
    }
}
