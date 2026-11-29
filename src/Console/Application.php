<?php

namespace Rtcleaner\Console;

use Rtcleaner\Command\DebugCommand;
use Rtcleaner\Command\DefaultCommand;
use Rtcleaner\Command\MoveCommand;
use Rtcleaner\Command\RemoveCommand;
use Rtcleaner\Command\ReportCommand;
use Rtcleaner\Command\TorrentsCommand;
use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Application extends BaseApplication
{
    private $version = '0.9.8';
    private $name = 'rtorrent-cleaner';

    public function __construct()
    {
        parent::__construct($this->name, '<fg=white>version</> <comment>'.$this->version.'</>');
        $this->addCommands([
            new MoveCommand(),
            new ReportCommand(),
            new RemoveCommand(),
            new DefaultCommand(),
            new TorrentsCommand(),
            new DebugCommand()
        ]);
    }

    protected function getDefaultInputDefinition(): InputDefinition
    {
        $definition = parent::getDefaultInputDefinition();
        $definition->addOption(new InputOption(
            'rpc',
            null,
            InputOption::VALUE_REQUIRED,
            'RPC protocol: auto (JSON-RPC if rtorrent supports it, else XML-RPC), json (rtorrent 0.15.2+) or xml',
            'auto'
        ));

        return $definition;
    }

    public function run(?InputInterface $input = null, ?OutputInterface $output = null): int
    {
        return parent::run($input, $output);
    }
}
