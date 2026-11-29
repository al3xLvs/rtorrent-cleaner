<?php

namespace Rtcleaner;

use Symfony\Component\Stopwatch\StopwatchEvent;

class Helpers
{
    public static function truncate($text, $maxChars = 100, $separator = '...')
    {
        if (($length = strlen($text)) > $maxChars) {
            return substr_replace($text, $separator, $maxChars / 2, $length - $maxChars);
        }

        return $text;
    }

    /**
     * Escapes the bytes that are not valid UTF-8, for display: "caf\xE9.txt".
     */
    public static function printable($path)
    {
        if (Paths::isUtf8($path)) {
            return $path;
        }

        return preg_replace_callback(
            '/([\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})|(.)/s',
            fn ($match) => ($match[2] ?? '') !== '' ? sprintf('\\x%02X', ord($match[2])) : $match[1],
            $path
        );
    }

    public static function convertFileSize($octets, $round = 0)
    {
        if ($octets === 0) {
            return 0;
        }

        $unit = ['o', 'ko', 'Mo', 'Go', 'To', 'Po', 'Eo', 'Zo', 'Yo'];
        for ($i = 0; $octets >= 1024; $i++) {
            $octets /= 1024;
        }

        return round($octets, $round).' '.$unit[$i];
    }

    public static function humanTime($ms)
    {
        $humanTime = '';
        $sec = (int) $ms / 1000;
        $min = floor($sec / 60);
        $sec = floor($sec - $min * 60);
        $ms = floor($ms - ($min * 60000) - ($sec * 1000));

        if ($min > 0) {
            $humanTime = $min.'min ';
        }

        if ($sec > 0) {
            $humanTime .= $sec.'sec ';
        }

        $humanTime .= $ms.'ms';

        return $humanTime;
    }

    public static function title($title, $output)
    {
        $dash = '';
        $characters = iconv_strlen(preg_replace('#<fg=[a-z]+>(.*)<\/>#', '$1', $title)) + 2;
        for ($i = 0; $i < $characters; $i++) {
            $dash .= '─';
        }

        $top = '┌'.$dash.'┐';
        $bottom = '└'.$dash.'┘';

        return $output->writeln([$top, '│ '.$title.' │', $bottom]);
    }

    public static function scgiArgument($string)
    {
        $string = explode(':', $string);

        if (!isset($string[1])) {
            $string[1] = -1;
        }

        return [
            'hostname' => $string[0],
            'port'     => $string[1]
        ];
    }

    /**
     * Last line of the commands: duration, number of torrents, free space and date.
     */
    public static function summary(StopwatchEvent $event, Cleaner $cleaner): string
    {
        return '> time: '.self::humanTime($event->getDuration())
            .', torrents: '.$cleaner->getnumTorrents()
            .', free: '.self::convertFileSize($cleaner->getFreeDiskSpace(), 2)
            .', date: '.date('d/m/Y H:i:s');
    }

    /**
     * Any value returned by rtorrent, for display.
     */
    public static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value)                 => self::printable($value),
            is_bool($value)                   => $value ? 'true' : 'false',
            is_int($value) || is_float($value) => (string) $value,
            $value === null                   => 'null',
            default                           => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        };
    }
}
