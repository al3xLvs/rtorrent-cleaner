<?php

declare(strict_types=1);

namespace Rtcleaner\Rpc;

enum Protocol: string
{
    case Auto = 'auto';
    case Json = 'json';
    case Xml = 'xml';

    public function label(): string
    {
        return match ($this) {
            self::Auto => 'auto',
            self::Json => 'JSON-RPC',
            self::Xml  => 'XML-RPC',
        };
    }
}
