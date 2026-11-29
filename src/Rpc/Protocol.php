<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

enum Protocol: string
{
    case Auto = 'auto';
    case Json = 'json';
    case Xml = 'xml';

    public static function fromOption(?string $value): self
    {
        $protocol = self::tryFrom(strtolower(trim((string) $value)));

        if ($protocol === null) {
            throw new \InvalidArgumentException('Invalid RPC protocol "'.$value.'": expected "auto", "json" or "xml".');
        }

        return $protocol;
    }

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'auto',
            self::Json => 'JSON-RPC',
            self::Xml => 'XML-RPC',
        };
    }
}
