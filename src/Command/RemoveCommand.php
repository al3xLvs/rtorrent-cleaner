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
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Stopwatch\Stopwatch;

#[AsCommand(
    name: 'rm',
    description: 'Delete your unnecessary files in your download folder',
    help: 'Command rm for delete your unnecessary files in your download folder'
)]
final class RemoveCommand
{
    public function __invoke(
        InputInterface $input,
        OutputInterface $output,
        #[MapInput] Connection $connection,
        #[MapInput] Exclusions $exclusions,
        #[MapInput] AllowedDirectories $allowedDirectories,
        #[Option('Log output console in a file', shortcut: 'l')] bool|string $log = false,
        #[Option('Delete all the files without confirmation', shortcut: 'y')] bool $assumeYes = false
    ): int {
        $time = (new Stopwatch())->start('rm');
        $console = new Output($output, $log);
        Helpers::title('rtorrent-cleaner - rm', $console);

        $cleaner = new Cleaner($connection->rtorrent(), $exclusions->excludeFiles, $exclusions->excludeDirs, $output, allowedDirectories: $allowedDirectories->allowDir);
        $console->writeln(['', ...Helpers::scannedDirectories($cleaner)]);
        $cleaner->assertTorrentsLoaded();
        $cleaner->assertDirectoriesDedicated();

        $quit = false;
        $failures = 0;
        $helper = new QuestionHelper();
        $filesNotTracked = $cleaner->getFilesNotTracked();

        if ($filesNotTracked === []) {
            $console->writeln(['', '> <fg=green>No files to remove.</>']);
        } else {
            $console->writeln(['', '> '.count($filesNotTracked).' unnecessary files to delete.']);
            foreach ($filesNotTracked as $file) {
                $viewFile = OutputFormatter::escape(Helpers::truncate($file['absolute_path']));

                if (!$assumeYes) {
                    $ask = PHP_EOL.'<options=bold>Do you want delete: <fg=red;options=bold,underscore>'.OutputFormatter::escape(Helpers::truncate($file['absolute_path'], 70)).'</> ? (defaults: no)</>';
                    $answer = $helper->ask($input, $output, self::question($ask));

                    if ($answer === 'quit') {
                        $quit = true;
                        break;
                    }

                    if ($answer !== 'yes') {
                        $console->writeln('<fg=yellow>file not deleted.</>');
                        continue;
                    }
                }

                try {
                    $cleaner->removeFile($file['absolute_path']);
                    $console->writeln('file: <fg=yellow>'.$viewFile.'</> has been removed.');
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

        $emptyDirectories = $quit ? [] : $cleaner->getEmptyDirectories();

        if (!$quit && $emptyDirectories === []) {
            $console->writeln('> <fg=green>No empty directory.</>');
        }

        foreach ($emptyDirectories as $directory) {
            // A parent becomes empty only once its empty subdirectories are removed.
            if (!$cleaner->isEmptyDirectory($directory)) {
                continue;
            }

            if (!$assumeYes) {
                $ask = PHP_EOL.'<options=bold>Do you want delete the empty directory: <fg=red;options=bold,underscore>'.OutputFormatter::escape(Helpers::truncate($directory, 70)).'</> ? (defaults: no)</>';
                $answer = $helper->ask($input, $output, self::question($ask));

                if ($answer === 'quit') {
                    break;
                }

                if ($answer !== 'yes') {
                    $console->writeln('<fg=yellow>directory not deleted.</>');
                    continue;
                }
            }

            try {
                $cleaner->removeDirectory($directory);
                $console->writeln('directory: <fg=yellow>'.OutputFormatter::escape(Helpers::truncate($directory)).'</> has been removed.');
            } catch (\RuntimeException $e) {
                $console->writeln('<fg=red>'.OutputFormatter::escape($e->getMessage()).'</>');
                $failures++;
            }
        }

        $console->writeln(['', Helpers::summary($time->stop(), $cleaner)]);

        return $failures === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private static function question(string $ask): ChoiceQuestion
    {
        $question = new ChoiceQuestion($ask, ['yes', 'no', 'quit'], 1);
        $question->setErrorMessage('Option %s is invalid.');

        return $question;
    }
}
