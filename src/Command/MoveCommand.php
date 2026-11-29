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

class MoveCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->setName('mv')
            ->setDescription('Move your unnecessary files in a specified folder')
            ->setHelp('Command mv for move your unnecessary files in a specified folder')
            ->addArgument(
                'scgi',
                InputArgument::REQUIRED,
                'Set the scgi hostname:port or socket file of rtorrent'
            )
            ->addArgument(
                'folder',
                InputArgument::REQUIRED,
                'Set a folder to move unnecessary files'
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
                'Move all the files without confirmation'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $time = (new Stopwatch())->start('mv');
        $console = new Output($output, $input->getOption('log'));
        Helpers::title('rtorrent-cleaner - mv', $console);

        if (!is_dir($input->getArgument('folder'))) {
            throw new \Exception('The folder: "'.$input->getArgument('folder').'" does not exist.');
        } else {
            $folder = realpath($input->getArgument('folder'));
        }

        $cleaner = new Cleaner(
            Helpers::rtorrent($input),
            $input->getOption('exclude-files'),
            $input->getOption('exclude-dirs'),
            $output,
            // Files already moved there are not listed again.
            [$folder]
        );

        $cleaner->assertTorrentsLoaded();
        $failures = 0;
        $filesNotTracked = $cleaner->getFilesNotTracked();
        $nbFileNotTracked = count($filesNotTracked);
        $helper = $this->getHelper('question');

        if ($nbFileNotTracked === 0) {
            $console->writeln(['', '> <fg=green>No files to move.</>']);
        } else {
            $console->writeln(['', '> '.$nbFileNotTracked.' unnecessary files to move.']);
            foreach ($filesNotTracked as $file) {
                $viewFile = OutputFormatter::escape(Helpers::truncate($file['absolute_path']));

                if ($input->getOption('assume-yes') !== true) {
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
                    $destination = $cleaner->moveFile($file['absolute_path'], $folder);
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

        $date = (new \DateTime())->format('d/m/Y H:i:s');
        $torrents = $cleaner->getnumTorrents();
        $space = Helpers::convertFileSize($cleaner->getFreeDiskSpace(), 2);
        $event = $time->stop();
        $time = Helpers::humanTime($event->getDuration());
        $console->writeln(['', '> time: '.$time.', torrents: '.$torrents.', free: '.$space.', date: '.$date]);

        return $failures === 0 ? 0 : 1;
    }
}
