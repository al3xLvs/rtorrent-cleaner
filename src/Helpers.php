<?php

declare(strict_types=1);

namespace Rtcleaner;

use Rtcleaner\Log\Output;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Stopwatch\StopwatchEvent;

/**
 * Formatting for the console.
 */
final class Helpers
{
    private const array UNITS = ['o', 'ko', 'Mo', 'Go', 'To', 'Po', 'Eo', 'Zo', 'Yo'];

    /**
     * Keeps the start and the end of a long text: "/data/downloads/a...b/movie.mkv".
     */
    public static function truncate(string $text, int $maxChars = 100, string $separator = '...'): string
    {
        $length = mb_strlen($text, 'UTF-8');

        if ($length <= $maxChars) {
            return $text;
        }

        $start = intdiv($maxChars, 2);

        return mb_substr($text, 0, $start, 'UTF-8').$separator.mb_substr($text, $length - ($maxChars - $start), null, 'UTF-8');
    }

    /**
     * Escapes the bytes that are not valid UTF-8, for display: "caf\xE9.txt".
     */
    public static function printable(string $path): string
    {
        if (Paths::isUtf8($path)) {
            return $path;
        }

        return preg_replace_callback(
            '/([\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})|(.)/s',
            fn (array $match): string => ($match[2] ?? '') !== '' ? sprintf('\x%02X', ord($match[2])) : $match[1],
            $path
        ) ?? $path;
    }

    public static function convertFileSize(int|float $octets, int $round = 0): string
    {
        if ($octets <= 0) {
            return '0';
        }

        for ($unit = 0; $octets >= 1024 && $unit < count(self::UNITS) - 1; $unit++) {
            $octets /= 1024;
        }

        return round($octets, $round).' '.self::UNITS[$unit];
    }

    public static function humanTime(int|float $milliseconds): string
    {
        $milliseconds = (int) floor($milliseconds);
        $minutes = intdiv($milliseconds, 60000);
        $seconds = intdiv($milliseconds % 60000, 1000);

        return ($minutes > 0 ? $minutes.'min ' : '').($seconds > 0 ? $seconds.'sec ' : '').($milliseconds % 1000).'ms';
    }

    public static function title(string $title, OutputInterface|Output $output): void
    {
        $text = preg_replace('#<fg=[a-z]+>(.*)</>#', '$1', $title) ?? $title;
        $dashes = str_repeat('─', mb_strlen($text, 'UTF-8') + 2);

        $output->writeln(['┌'.$dashes.'┐', '│ '.$title.' │', '└'.$dashes.'┘']);
    }

    /**
     * The directories scanned by $cleaner, and those that do not look dedicated to rtorrent.
     *
     * @return list<string>
     */
    public static function scannedDirectories(Cleaner $cleaner): array
    {
        $lines = [];

        foreach ($cleaner->getScannedDirectories() as $directory) {
            $lines[] = '> scanned: '.OutputFormatter::escape(self::printable($directory));
        }

        foreach ($cleaner->getUndedicatedDirectories() as $directory => $reason) {
            $lines[] = '> <fg=yellow>'.OutputFormatter::escape(self::printable($directory)).' does not look dedicated to rtorrent ('.$reason.'): rm and mv refuse to clean it without --allow-dir.</>';
        }

        return $lines;
    }

    /**
     * Last line of the commands: duration, number of torrents, free space and date.
     */
    public static function summary(StopwatchEvent $event, Cleaner $cleaner): string
    {
        return '> time: '.self::humanTime($event->getDuration())
            .', torrents: '.$cleaner->getNumTorrents()
            .', free: '.self::convertFileSize($cleaner->getFreeDiskSpace(), 2)
            .', date: '.date('d/m/Y H:i:s');
    }

    /**
     * Any value returned by rtorrent, for display.
     */
    public static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value)                  => self::printable($value),
            is_bool($value)                    => $value ? 'true' : 'false',
            is_int($value) || is_float($value) => (string) $value,
            $value === null                    => 'null',
            default                            => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        };
    }
}
