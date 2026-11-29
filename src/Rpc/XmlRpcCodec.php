<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

/**
 * XML-RPC, supported by every rtorrent version (xmlrpc-c or tinyxml2 backend).
 *
 * Accepts both the indented output of xmlrpc-c and the single-line output of tinyxml2,
 * and the 64-bit <i8> integers rtorrent uses for sizes.
 */
final class XmlRpcCodec implements Codec
{
    #[\Override]
    public function protocol(): Protocol
    {
        return Protocol::Xml;
    }

    #[\Override]
    public function contentType(): string
    {
        return 'text/xml';
    }

    /**
     * @param list<mixed> $params
     */
    #[\Override]
    public function encodeRequest(string $method, array $params): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><methodCall><methodName>'.self::escape($method).'</methodName><params>';

        foreach ($params as $param) {
            $xml .= '<param><value>'.self::encodeValue($param).'</value></param>';
        }

        return $xml.'</params></methodCall>';
    }

    #[\Override]
    public function decodeResponse(string $body): mixed
    {
        $root = self::load($body)->documentElement;

        if ($root === null || $root->localName !== 'methodResponse') {
            throw new RpcException('Invalid XML-RPC response: <methodResponse> element not found.');
        }

        $fault = self::findChild($root, 'fault');

        if ($fault !== null) {
            $value = self::decodeValue(self::child($fault, 'value'));

            if (!is_array($value) || !isset($value['faultString']) || !is_string($value['faultString'])) {
                throw new RpcException('Invalid XML-RPC response: malformed fault.');
            }

            throw new FaultException($value['faultString'], is_int($value['faultCode'] ?? null) ? $value['faultCode'] : 0);
        }

        $param = self::child(self::child($root, 'params'), 'param');

        return self::decodeValue(self::child($param, 'value'));
    }

    private static function encodeValue(mixed $value): string
    {
        if (is_string($value)) {
            return '<string>'.self::escape($value).'</string>';
        }

        if (is_bool($value)) {
            return '<boolean>'.($value ? '1' : '0').'</boolean>';
        }

        if (is_int($value)) {
            return $value >= -2147483648 && $value <= 2147483647 ? '<i4>'.$value.'</i4>' : '<i8>'.$value.'</i8>';
        }

        if (is_array($value) && array_is_list($value)) {
            $xml = '<array><data>';

            foreach ($value as $item) {
                $xml .= '<value>'.self::encodeValue($item).'</value>';
            }

            return $xml.'</data></array>';
        }

        if (is_array($value)) {
            $xml = '<struct>';

            foreach ($value as $name => $item) {
                $xml .= '<member><name>'.self::escape((string) $name).'</name><value>'.self::encodeValue($item).'</value></member>';
            }

            return $xml.'</struct>';
        }

        throw new \InvalidArgumentException('Unsupported XML-RPC parameter type: '.get_debug_type($value).'.');
    }

    private static function escape(string $text): string
    {
        if (preg_match('//u', $text) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text) === 1) {
            throw new \InvalidArgumentException('XML-RPC strings must be valid UTF-8 without control characters.');
        }

        // "\r" would be normalized to "\n" by the XML parser of rtorrent.
        return str_replace(['&', '<', '>', "\r"], ['&amp;', '&lt;', '&gt;', '&#13;'], $text);
    }

    private static function load(string $xml): \DOMDocument
    {
        if (trim($xml) === '') {
            throw new RpcException('Invalid XML-RPC response: empty body.');
        }

        $useInternalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new \DOMDocument();

            if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                $error = libxml_get_last_error();

                throw new RpcException('Invalid XML-RPC response: '.($error === false ? 'unreadable XML document' : trim($error->message)).'.');
            }

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }
    }

    private static function decodeValue(\DOMElement $value): mixed
    {
        $type = null;

        foreach ($value->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                if ($type !== null) {
                    throw new RpcException('Invalid XML-RPC response: a <value> holds several elements.');
                }

                $type = $node;
            }
        }

        // A <value> without type element is a string.
        if ($type === null) {
            return $value->textContent;
        }

        $text = $type->textContent;

        return match ($type->localName) {
            'string'          => $text,
            'i8', 'i4', 'int' => self::decodeInteger($text),
            'boolean'         => match (trim($text)) {
                '1'     => true,
                '0'     => false,
                default => throw new RpcException('Invalid XML-RPC response: malformed boolean "'.$text.'".'),
            },
            'double'           => is_numeric(trim($text)) ? (float) trim($text) : throw new RpcException('Invalid XML-RPC response: malformed double "'.$text.'".'),
            'base64'           => self::decodeBase64($text),
            'nil'              => null,
            'dateTime.iso8601' => trim($text),
            'array'            => self::decodeArray($type),
            'struct'           => self::decodeStruct($type),
            default            => throw new RpcException('Invalid XML-RPC response: unsupported type <'.$type->localName.'>.'),
        };
    }

    /**
     * An integer, or a float when it does not fit in a PHP integer (32-bit platforms).
     */
    private static function decodeInteger(string $text): int|float
    {
        if (preg_match('/^([+-]?)(\d+)$/', trim($text), $matches) !== 1) {
            throw new RpcException('Invalid XML-RPC response: malformed integer "'.$text.'".');
        }

        $digits = ltrim($matches[2], '0');

        if ($digits === '') {
            return 0;
        }

        $canonical = ($matches[1] === '-' ? '-' : '').$digits;
        $integer = (int) $canonical;

        return (string) $integer === $canonical ? $integer : (float) $canonical;
    }

    private static function decodeBase64(string $text): string
    {
        $decoded = base64_decode((string) preg_replace('/\s+/', '', $text), true);

        if ($decoded === false) {
            throw new RpcException('Invalid XML-RPC response: malformed base64 value.');
        }

        return $decoded;
    }

    /**
     * @return list<mixed>
     */
    private static function decodeArray(\DOMElement $array): array
    {
        $items = [];

        foreach (self::child($array, 'data')->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                if ($node->localName !== 'value') {
                    throw new RpcException('Invalid XML-RPC response: unexpected <'.$node->localName.'> in an array.');
                }

                $items[] = self::decodeValue($node);
            }
        }

        return $items;
    }

    /**
     * @return array<mixed>
     */
    private static function decodeStruct(\DOMElement $struct): array
    {
        $members = [];

        foreach ($struct->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                if ($node->localName !== 'member') {
                    throw new RpcException('Invalid XML-RPC response: unexpected <'.$node->localName.'> in a struct.');
                }

                $members[self::child($node, 'name')->textContent] = self::decodeValue(self::child($node, 'value'));
            }
        }

        return $members;
    }

    private static function child(\DOMElement $parent, string $name): \DOMElement
    {
        return self::findChild($parent, $name)
            ?? throw new RpcException('Invalid XML-RPC response: <'.$name.'> element not found in <'.$parent->localName.'>.');
    }

    private static function findChild(\DOMElement $parent, string $name): ?\DOMElement
    {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->localName === $name) {
                return $node;
            }
        }

        return null;
    }
}
