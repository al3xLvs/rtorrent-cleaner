<?php

declare(strict_types=1);

/*
 * Runs a built phar against the fake rtorrent of the tests (tests/Fixtures/fake-scgi-server.php):
 * report in JSON-RPC and in XML-RPC, then rm, on a download directory holding a file of a torrent
 * and a file that no torrent tracks. Needs neither PHPUnit nor the dependencies of development.
 * Usage: php tools/smoke-test.php rtorrent-cleaner.phar
 */

$arguments = $_SERVER['argv'] ?? null;
$phar = is_array($arguments) && isset($arguments[1]) && is_string($arguments[1]) ? realpath($arguments[1]) : false;

if ($phar === false || !is_file($phar)) {
    fwrite(STDERR, "usage: php tools/smoke-test.php <rtorrent-cleaner.phar>\n");
    exit(2);
}

$work = sys_get_temp_dir().'/rtc-smoke-'.bin2hex(random_bytes(4));
mkdir($work.'/downloads', 0777, true);
mkdir($work.'/server');
// Canonical, as rtorrent-cleaner prints it: on macOS, the temporary directory is behind /var -> /private/var.
$downloads = realpath($work.'/downloads');

if ($downloads === false) {
    fwrite(STDERR, "Unable to create a temporary directory.\n");
    exit(1);
}

file_put_contents($downloads.'/movie.mkv', 'movie');
file_put_contents($downloads.'/orphan.txt', 'orphan');

$torrents = [['AAA', 'movie.mkv', $downloads, '', 0]];
$routes = [
    'system.client_version' => '0.16.17',
    'session.path'          => '',
    'directory.default'     => $downloads,
    'd.multicall'           => $torrents,
    'd.multicall2'          => $torrents,
    'f.multicall AAA'       => [['movie.mkv', 5, 1]]
];
file_put_contents($work.'/server/responses.json', json_encode(['routes' => $routes], JSON_THROW_ON_ERROR));

$server = proc_open([PHP_BINARY, dirname(__DIR__).'/tests/Fixtures/fake-scgi-server.php', $work.'/server', 'tcp'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$ready = $server === false ? false : fgets($pipes[1]);

if ($server === false || $ready === false || !str_starts_with($ready, 'ready tcp://')) {
    fwrite(STDERR, "The fake rtorrent did not start.\n");
    exit(1);
}

$address = trim(substr($ready, strlen('ready tcp://')));

/**
 * @param list<string> $arguments
 *
 * @return array{int, string} exit status and output
 */
function run(string $phar, array $arguments): array
{
    $process = proc_open([PHP_BINARY, $phar, ...$arguments, '--no-ansi'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if ($process === false) {
        return [-1, 'unable to run the phar'];
    }

    $output = '';

    // stdout, then stderr: the outputs are short.
    foreach ([1, 2] as $descriptor) {
        $content = stream_get_contents($pipes[$descriptor]);
        $output .= $content === false ? '' : $content;
        fclose($pipes[$descriptor]);
    }

    return [proc_close($process), $output];
}

/**
 * @param array{int, string} $result
 */
function check(string $label, array $result, bool $passed): bool
{
    echo ($passed && $result[0] === 0 ? 'ok    ' : 'FAIL  ').$label.PHP_EOL;

    if (!$passed || $result[0] !== 0) {
        echo '      exit status '.$result[0].PHP_EOL.$result[1].PHP_EOL;

        return false;
    }

    return true;
}

$passed = true;

foreach (['JSON-RPC' => [], 'XML-RPC' => ['--rpc=xml']] as $protocol => $options) {
    $result = run($phar, ['report', ...$options, $address]);
    $passed = check('report ('.$protocol.') lists the file that no torrent tracks, and only it', $result, str_contains($result[1], $downloads.'/orphan.txt') && !str_contains($result[1], 'movie.mkv')) && $passed;
}

$result = run($phar, ['rm', '--assume-yes', $address]);
$passed = check('rm deletes the file that no torrent tracks, and only it', $result, !is_file($downloads.'/orphan.txt') && is_file($downloads.'/movie.mkv')) && $passed;

proc_terminate($server);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($server);

foreach ([$downloads.'/movie.mkv', $downloads.'/orphan.txt', $work.'/server/responses.json', $work.'/server/requests.jsonl'] as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}

foreach ([$downloads, $work.'/server', $work] as $directory) {
    rmdir($directory);
}

exit($passed ? 0 : 1);
