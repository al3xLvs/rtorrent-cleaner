<?php

declare(strict_types=1);

namespace Rtcleaner\Console;

use Rtcleaner\Command\DebugCommand;
use Rtcleaner\Command\DefaultCommand;
use Rtcleaner\Command\MoveCommand;
use Rtcleaner\Command\RemoveCommand;
use Rtcleaner\Command\ReportCommand;
use Rtcleaner\Command\TorrentsCommand;
use Symfony\Component\Console\Application as BaseApplication;

final class Application extends BaseApplication
{
    public const string NAME = 'rtorrent-cleaner';
    public const string VERSION = '0.9.8';

    public function __construct()
    {
        parent::__construct(self::NAME, '<fg=white>version</> <comment>'.self::VERSION.'</>');

        $this->addCommands([
            new MoveCommand(),
            new ReportCommand(),
            new RemoveCommand(),
            new DefaultCommand(),
            new TorrentsCommand(),
            new DebugCommand()
        ]);
    }
}
