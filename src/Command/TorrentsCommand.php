<?php

declare(strict_types=1);

namespace Rtcleaner\Command;

use Rtcleaner\Cleaner;
use Rtcleaner\Console\Input\Connection;
use Rtcleaner\Helpers;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Stopwatch\Stopwatch;

#[AsCommand(
    name: 'torrents',
    description: 'Delete torrents or redownload the missing files',
    help: 'Command torrents for delete torrents or redownload the missing files'
)]
final class TorrentsCommand
{
    public function __invoke(InputInterface $input, OutputInterface $output, #[MapInput] Connection $connection): int
    {
        $time = (new Stopwatch())->start('torrent');
        Helpers::title('rtorrent-cleaner - torrents', $output);

        $cleaner = new Cleaner($connection->rtorrent(), [], [], $output);
        $missingFiles = $cleaner->getMissingFiles();
        $helper = new QuestionHelper();

        if ($missingFiles === []) {
            $output->writeln(['', '> <fg=green>No missing files</>']);
        } else {
            $output->writeln(['', '> Files are missing for '.count($missingFiles).' torrents.']);
            foreach ($missingFiles as $torrent) {
                $name = OutputFormatter::escape($torrent['torrent']);
                $ask = PHP_EOL.'<options=bold>What do you want to do for the torrent: <options=bold,underscore>'.$name.'</> ? (defaults: nothing)</>'.PHP_EOL;

                foreach ($torrent['files'] as $file) {
                    $filename = OutputFormatter::escape(Helpers::truncate($file['name']));
                    $size = Helpers::convertFileSize($file['size'], 2);
                    $ask .= '> file: <fg=cyan>'.$filename.'</> size: <fg=cyan>'.$size.'</>'.PHP_EOL;
                }

                $question = new ChoiceQuestion($ask, ['nothing', 'delete', 'redownload', 'quit'], 0);
                $question->setErrorMessage('Option %s is invalid.');
                $answer = $helper->ask($input, $output, $question);

                if ($answer === 'delete') {
                    $cleaner->deleteTorrent($torrent['hash']);
                    $output->writeln('torrent: <fg=yellow>'.$name.'</> was deleted without the data');
                } elseif ($answer === 'redownload') {
                    $cleaner->redownload($torrent['hash']);
                    $output->writeln('torrent: <fg=yellow>'.$name.'</> has been restarted: rtorrent checks its files, then downloads the missing ones');
                } elseif ($answer === 'quit') {
                    break;
                } else {
                    $output->writeln('<fg=yellow>torrent ignored</>');
                }
            }
        }

        $unreachableTorrents = count($cleaner->getUnreachableTorrents());

        if ($unreachableTorrents > 0) {
            $output->writeln(['', '> <fg=yellow>'.$unreachableTorrents.' torrents are out of reach: their download directory does not exist here (see the report command).</>']);
        }

        $output->writeln(['', Helpers::summary($time->stop(), $cleaner)]);

        return Command::SUCCESS;
    }
}
