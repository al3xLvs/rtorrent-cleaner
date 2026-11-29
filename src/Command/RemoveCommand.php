<?php

namespace Rtcleaner\Command;

use Rtcleaner\Cleaner;
use Rtcleaner\Helpers;
use Rtcleaner\Log\Output;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Stopwatch\Stopwatch;

class RemoveCommand extends Command
{
    protected function configure()
    {
        $this
            ->setName('rm')
            ->setDescription('Delete your unnecessary files in your download folder')
            ->setHelp('Command rm for delete your unnecessary files in your download folder')
            ->addArgument(
                'scgi',
                InputArgument::REQUIRED,
                'Set the scgi hostname:port or socket file of rtorrent'
            )
            ->addOption(
                'exclude-files',
                'f',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Excludes files with a pattern'
            )
            ->addOption(
                'exclude-dirs',
                'd',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Excludes directories, must be relative to the default rtorrent directory'
            )
            ->addOption(
                'log',
                'l',
                InputOption::VALUE_OPTIONAL,
                'Log output console in a file',
                false
            )
            ->addOption(
                'assume-yes',
                'y',
                InputOption::VALUE_NONE,
                'Delete all the files without confirmation'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $time = (new Stopwatch())->start('rm');
        $console = new Output($output, $input->getOption('log'));
        Helpers::title('rtorrent-cleaner - rm', $console);

        $cleaner = new Cleaner(
            Helpers::rtorrent($input),
            $input->getOption('exclude-files'),
            $input->getOption('exclude-dirs'),
            $output
        );

        $cleaner->assertTorrentsLoaded();
        $quit = false;
        $failures = 0;
        $filesNotTracked = $cleaner->getFilesNotTracked();
        $nbFileNotTracked = count($filesNotTracked);
        $helper = $this->getHelper('question');

        if ($nbFileNotTracked === 0) {
            $console->writeln(['', '> <fg=green>No files to remove.</>']);
        } else {
            $console->writeln(['', '> '.$nbFileNotTracked.' unnecessary files to delete.']);
            foreach ($filesNotTracked as $file) {
                if ($input->getOption('assume-yes') === true) {
                    unlink($file['absolute_path']);
                    $viewFile = Helpers::truncate($file['absolute_path']);
                    $console->writeln('file: <fg=yellow>'.$viewFile.'</> has been removed.');
                } else {
                    $viewFile = Helpers::truncate($file['absolute_path'], 70);
                    $ask = PHP_EOL.'<options=bold>Do you want delete: <fg=red;options=bold,underscore>'.$viewFile.'</> ? (defaults: no)</>';
                    $question = new ChoiceQuestion($ask, ['yes', 'no', 'quit'], 1);
                    $question->setErrorMessage('Option %s is invalid.');
                    $answer = $helper->ask($input, $output, $question);

                    if ($answer == 'yes') {
                        unlink($file['absolute_path']);
                        $viewFile = Helpers::truncate($file['absolute_path']);
                        $console->writeln('file: <fg=yellow>'.$viewFile.'</> has been removed.');
                    } elseif ($answer == 'no') {
                        $console->writeln('<fg=yellow>file not deleted.</>');
                    } elseif ($answer == 'quit') {
                        $quit = true;
                        break;
                    }
                }
            }
        }

        $skippedFiles = count($cleaner->getSkippedFiles());

        if ($skippedFiles > 0) {
            $console->writeln('> <fg=yellow>'.$skippedFiles.' files ignored: their name is not valid UTF-8 (see the report command).</>');
        }

        $emptyDirectories = $quit ? [] : $cleaner->getEmptyDirectories();

        if (!$quit && count($emptyDirectories) === 0) {
            $console->writeln('> <fg=green>No empty directory.</>');
        }

        foreach ($emptyDirectories as $directory) {
            // A parent becomes empty only once its empty subdirectories are removed.
            if (!$cleaner->isEmptyDirectory($directory)) {
                continue;
            }

            if ($input->getOption('assume-yes') !== true) {
                $viewDirectory = OutputFormatter::escape(Helpers::truncate($directory, 70));
                $ask = PHP_EOL.'<options=bold>Do you want delete the empty directory: <fg=red;options=bold,underscore>'.$viewDirectory.'</> ? (defaults: no)</>';
                $question = new ChoiceQuestion($ask, ['yes', 'no', 'quit'], 1);
                $question->setErrorMessage('Option %s is invalid.');
                $answer = $helper->ask($input, $output, $question);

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

        $date = (new \DateTime())->format('d/m/Y H:i:s');
        $torrents = $cleaner->getnumTorrents();
        $space = Helpers::convertFileSize($cleaner->getFreeDiskSpace(), 2);
        $event = $time->stop();
        $time = Helpers::humanTime($event->getDuration());
        $console->writeln(['', '> time: '.$time.', torrents: '.$torrents.', free: '.$space.', date: '.$date]);

        return $failures === 0 ? 0 : 1;
    }
}
