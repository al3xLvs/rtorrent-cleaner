<?php

declare(strict_types=1);

namespace Rtcleaner\Command;

use Rtcleaner\Cleaner;
use Rtcleaner\Console\Input\AllowedDirectories;
use Rtcleaner\Console\Input\Connection;
use Rtcleaner\Console\Input\Exclusions;
use Rtcleaner\Helpers;
use Rtcleaner\Log\Output;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Stopwatch\Stopwatch;

#[AsCommand(
    name: 'report',
    description: 'Create a report on unnecessary files and missing files',
    help: 'Command report for create a report on unnecessary files and missing files'
)]
final class ReportCommand
{
    public function __invoke(
        OutputInterface $output,
        #[MapInput] Connection $connection,
        #[MapInput] Exclusions $exclusions,
        #[MapInput] AllowedDirectories $allowedDirectories,
        #[Option('Log output console in a file', shortcut: 'l')] bool|string $log = false
    ): int {
        $time = (new Stopwatch())->start('report');
        $console = new Output($output, $log);
        Helpers::title('rtorrent-cleaner - report', $console);

        $cleaner = new Cleaner($connection->rtorrent(), $exclusions->excludeFiles, $exclusions->excludeDirs, $output, allowedDirectories: $allowedDirectories->allowDir);

        $console->writeln(['', ...Helpers::scannedDirectories($cleaner), '']);

        if ($cleaner->getNumTorrents() === 0) {
            $console->writeln(['> <fg=yellow>rtorrent has no torrent: every file is listed as not tracked.</>', '']);
        }

        $filesNotTracked = $cleaner->getFilesNotTracked();

        if ($filesNotTracked !== []) {
            $rows = [];
            $totalSize = $i = 0;
            foreach ($filesNotTracked as $file) {
                $totalSize += $file['size'];
                $rows[] = [
                    ++$i,
                    OutputFormatter::escape(Helpers::truncate($file['absolute_path'])),
                    Helpers::convertFileSize($file['size'], 2)
                ];
            }

            $console->table(
                ['', '<fg=yellow>'.count($filesNotTracked).' files are not tracked by rtorrent</>', '<fg=yellow>Size</>'],
                $rows,
                ['', '<fg=yellow>Total recoverable space</>', '<fg=yellow>'.Helpers::convertFileSize($totalSize, 2).'</>']
            );
        } else {
            $console->writeln('> <fg=green>There is no file that is not tracked by rtorrent.</>');
        }

        $skippedFiles = $cleaner->getSkippedFiles();

        if ($skippedFiles !== []) {
            $rows = [];
            $i = 0;
            foreach ($skippedFiles as $file) {
                $rows[] = [
                    ++$i,
                    OutputFormatter::escape(Helpers::truncate(Helpers::printable($file['absolute_path']))),
                    Helpers::convertFileSize($file['size'], 2)
                ];
            }

            $console->writeln('');
            $console->table(
                ['', '<fg=yellow>'.count($skippedFiles).' files are ignored: their name is not valid UTF-8</>', '<fg=yellow>Size</>'],
                $rows,
                ['', new TableCell('rm and mv never touch them: rtorrent may report them as missing under an altered name', ['colspan' => 2])]
            );
        }

        $console->writeln('');
        $missingFiles = $cleaner->getMissingFiles();

        if ($missingFiles !== []) {
            $rows = [];
            $totalSize = $i = 0;

            foreach ($missingFiles as $torrent) {
                foreach ($torrent['files'] as $file) {
                    $totalSize += $file['size'];
                    $rows[] = [
                        ++$i,
                        OutputFormatter::escape(Helpers::truncate($file['name'], 50)),
                        OutputFormatter::escape(Helpers::truncate($torrent['torrent'], 50)),
                        Helpers::convertFileSize($file['size'], 2)
                    ];
                }
            }

            $console->table(
                ['', '<fg=yellow>'.$i.' files are missing</>', '<fg=yellow>Torrent</>', '<fg=yellow>Size</>'],
                $rows,
                ['', new TableCell('<fg=yellow>Total space to download</>', ['colspan' => 2]), '<fg=yellow>'.Helpers::convertFileSize($totalSize, 2).'</>']
            );
        } else {
            $console->writeln('> <fg=green>No missing files.</>');
        }

        $unreachableTorrents = $cleaner->getUnreachableTorrents();

        if ($unreachableTorrents !== []) {
            $rows = [];
            $i = 0;
            foreach ($unreachableTorrents as $torrent) {
                $rows[] = [
                    ++$i,
                    OutputFormatter::escape(Helpers::truncate($torrent['torrent'], 50)),
                    OutputFormatter::escape(Helpers::truncate(Helpers::printable($torrent['directory']), 50))
                ];
            }

            $console->writeln('');
            $console->table(
                ['', '<fg=yellow>'.count($unreachableTorrents).' torrents are out of reach</>', '<fg=yellow>Directory</>'],
                $rows,
                ['', new TableCell('their download directory does not exist here (check the volumes): their files are neither tracked nor missing', ['colspan' => 2])]
            );
        }

        $console->writeln(['', Helpers::summary($time->stop(), $cleaner)]);

        return Command::SUCCESS;
    }
}
