<?php

declare(strict_types=1);

namespace Rtcleaner\Console\Input;

use Rtcleaner\Helpers;
use Rtcleaner\Rpc\Protocol;
use Rtcleaner\Rtorrent;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/**
 * How to reach rtorrent, for every command.
 */
final class Connection
{
    #[Argument('Set the scgi hostname:port or socket file of rtorrent')]
    public string $scgi;

    #[Option('RPC protocol: auto uses JSON-RPC when rtorrent supports it (0.15.2+), XML-RPC otherwise')]
    public Protocol $rpc = Protocol::Auto;

    public function rtorrent(): Rtorrent
    {
        $scgi = Helpers::scgiArgument($this->scgi);

        return Rtorrent::connect($scgi['hostname'], $scgi['port'], $this->rpc);
    }
}
