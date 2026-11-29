<?php

declare(strict_types=1);

/*
 * Builds rtorrent-cleaner.phar with Box (box.json), downloaded once and checked against the
 * SHA-256 published with its release. Usage: composer build
 */

const BOX_VERSION = '4.7.1';
const BOX_SHA256 = 'aedabb38bad96a90868603f118956c3faa662b545c06be66df1b145aba703c0a';

$root = dirname(__DIR__);
$box = $root.'/tools/box-'.BOX_VERSION.'.phar';

if (!is_file($box) || hash_file('sha256', $box) !== BOX_SHA256) {
    echo 'Downloading Box '.BOX_VERSION."...\n";
    $phar = @file_get_contents('https://github.com/box-project/box/releases/download/'.BOX_VERSION.'/box.phar');

    if ($phar === false || hash('sha256', $phar) !== BOX_SHA256) {
        fwrite(STDERR, 'Box '.BOX_VERSION." could not be downloaded, or its SHA-256 does not match.\n");
        exit(1);
    }

    file_put_contents($box, $phar);
}

passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($box).' compile --no-interaction --working-dir='.escapeshellarg($root), $exitCode);

exit($exitCode);
