<?php

declare(strict_types=1);

namespace Rtcleaner\Command;

use Rtcleaner\Console\Input\Connection;
use Rtcleaner\Debug;
use Rtcleaner\Helpers;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Stopwatch\Stopwatch;

#[AsCommand(
    name: 'debug',
    description: 'Debug torrents',
    help: 'Command debug for collect some informations about a torrent'
)]
final class DebugCommand
{
    public function __invoke(
        OutputInterface $output,
        #[MapInput] Connection $connection,
        #[Argument('Set the hash of the torrent')] string $hash
    ): int {
        $time = (new Stopwatch())->start('torrent');
        Helpers::title('rtorrent-cleaner - debug', $output);
        $rtorrent = $connection->rtorrent();
        $debug = new Debug($rtorrent, $hash);
        $output->writeln(['', '> RPC protocol: '.$rtorrent->protocol()->label()]);

        $output->writeln(['', '> Downloads infos', '']);
        self::table($output, 'command: d.*', $debug->getTorrentInfo());

        $output->writeln(['', '> Files infos']);

        foreach ($debug->getFilesInfo() as $file) {
            $output->writeln('');
            self::table($output, 'command: f.*', $file);
        }

        $output->writeln(['', '> time: '.Helpers::humanTime($time->stop()->getDuration()).', date: '.date('d/m/Y H:i:s')]);

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $results
     */
    private static function table(OutputInterface $output, string $header, array $results): void
    {
        $rows = [];

        foreach ($results as $command => $result) {
            $rows[] = [$command, OutputFormatter::escape(Helpers::truncate(Helpers::stringify($result), 80))];
        }

        (new Table($output))->setHeaders([$header, 'result'])->setRows($rows)->render();
    }
}
