<?php

declare(strict_types=1);

namespace Rtcleaner\Command;

use Rtcleaner\Cleaner;
use Rtcleaner\Console\Input\AllowedDirectories;
use Rtcleaner\Console\Input\Connection;
use Rtcleaner\Console\Input\Exclusions;
use Rtcleaner\Helpers;
use Rtcleaner\Log\Output;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Stopwatch\Stopwatch;

#[AsCommand(
    name: 'mv',
    description: 'Move your unnecessary files in a specified folder',
    help: 'Command mv for move your unnecessary files in a specified folder'
)]
final class MoveCommand
{
    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[MapInput] Connection $connection,
        #[Argument('Set a folder to move unnecessary files')] string $folder,
        #[MapInput] Exclusions $exclusions,
        #[MapInput] AllowedDirectories $allowedDirectories,
        #[Option('Log output console in a file', shortcut: 'l')] bool|string $log = false,
        #[Option('Move all the files without confirmation', shortcut: 'y')] bool $assumeYes = false
    ): int {
        $time = (new Stopwatch())->start('mv');
        $console = new Output($output, $log);
        Helpers::title('rtorrent-cleaner - mv', $console);

        $directory = realpath($folder);

        if ($directory === false || !is_dir($directory)) {
            throw new \RuntimeException('The folder: "'.$folder.'" does not exist.');
        }

        // Files already moved there are not listed again.
        $cleaner = new Cleaner($connection->rtorrent(), $exclusions->excludeFiles, $exclusions->excludeDirs, $output, [$directory], $allowedDirectories->allowDir);
        $console->writeln(['', ...Helpers::scannedDirectories($cleaner)]);
        $cleaner->assertTorrentsLoaded();
        $cleaner->assertDirectoriesDedicated();

        $failures = 0;
        $helper = new QuestionHelper();
        $filesNotTracked = $cleaner->getFilesNotTracked();

        if ($filesNotTracked === []) {
            $console->writeln(['', '> <fg=green>No files to move.</>']);
        } else {
            $console->writeln(['', '> '.count($filesNotTracked).' unnecessary files to move.']);
            foreach ($filesNotTracked as $file) {
                $viewFile = OutputFormatter::escape(Helpers::truncate($file['absolute_path']));

                if (!$assumeYes) {
                    $ask = PHP_EOL.'<options=bold>Do you want move: <fg=green;options=bold,underscore>'.OutputFormatter::escape(Helpers::truncate($file['absolute_path'], 70)).'</> ? (defaults: no)</>';
                    $question = new ChoiceQuestion($ask, ['yes', 'no', 'quit'], 1);
                    $question->setErrorMessage('Option %s is invalid.');
                    $answer = $helper->ask($input, $output, $question);

                    if ($answer === 'quit') {
                        break;
                    }

                    if ($answer !== 'yes') {
                        $console->writeln('<fg=yellow>file not moved.</>');
                        continue;
                    }
                }

                try {
                    $destination = $cleaner->moveFile($file['absolute_path'], $directory);
                    $console->writeln('file: <fg=yellow>'.$viewFile.'</> has been moved to <fg=yellow>'.OutputFormatter::escape(Helpers::truncate($destination)).'</>.');
                } catch (\RuntimeException $e) {
                    $console->writeln('<fg=red>'.OutputFormatter::escape($e->getMessage()).'</>');
                    $failures++;
                }
            }
        }

        $skippedFiles = count($cleaner->getSkippedFiles());

        if ($skippedFiles > 0) {
            $console->writeln('> <fg=yellow>'.$skippedFiles.' files ignored: their name is not valid UTF-8 (see the report command).</>');
        }

        $console->writeln(['', Helpers::summary($time->stop(), $cleaner)]);

        return $failures === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
