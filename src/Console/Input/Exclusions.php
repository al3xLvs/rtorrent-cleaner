<?php

declare(strict_types=1);

namespace Rtcleaner\Console\Input;

use Symfony\Component\Console\Attribute\Option;

/**
 * Files and directories left out of the scan, for report, rm and mv.
 */
final class Exclusions
{
    /** @var list<string> */
    #[Option('Excludes files with a pattern', shortcut: 'f')]
    public array $excludeFiles = [];

    /** @var list<string> */
    #[Option('Excludes directories: a name (wherever it is), a path relative to the scanned directories, or an absolute path', shortcut: 'd')]
    public array $excludeDirs = [];
}
