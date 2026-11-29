<?php

declare(strict_types=1);

namespace Rtcleaner\Console\Input;

use Symfony\Component\Console\Attribute\Option;

/**
 * Scanned directories that rm and mv may clean although they do not look dedicated to rtorrent.
 */
final class AllowedDirectories
{
    /** @var list<string> */
    #[Option('Clean this scanned directory although it does not look dedicated to rtorrent (home, system directory, .ssh...)')]
    public array $allowDir = [];
}
