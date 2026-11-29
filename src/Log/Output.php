<?php

declare(strict_types=1);

namespace Rtcleaner\Log;

use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * Writes to the console and, with --log, appends the same lines to a log file.
 */
final class Output
{
    private const string DEFAULT_FILE = 'rtorrent-cleaner.log';

    private readonly ?StreamOutput $log;

    /**
     * @param bool|string $log false: no log, true: rtorrent-cleaner.log in the working directory, or the path of the log file
     */
    public function __construct(private readonly OutputInterface $output, bool|string $log)
    {
        $this->log = $log === false ? null : new StreamOutput(self::open($log === true ? self::DEFAULT_FILE : $log));
    }

    /**
     * @param string|iterable<string> $messages
     */
    public function writeln(string|iterable $messages): void
    {
        $this->output->writeln($messages);
        $this->log?->writeln($messages);
    }

    /**
     * @param list<string>                     $header
     * @param list<list<int|string|TableCell>> $rows
     * @param list<string|TableCell>           $footer
     */
    public function table(array $header, array $rows, array $footer): void
    {
        foreach ([$this->output, $this->log] as $output) {
            if ($output !== null) {
                (new Table($output))
                    ->setHeaders($header)
                    ->setRows($rows)
                    ->addRow(new TableSeparator())
                    ->addRow($footer)
                    ->render();
            }
        }
    }

    /**
     * @return resource
     */
    private static function open(string $path)
    {
        $stream = @fopen($path, 'a');

        if ($stream === false) {
            throw new \RuntimeException('Unable to open the log file "'.$path.'".');
        }

        return $stream;
    }
}
