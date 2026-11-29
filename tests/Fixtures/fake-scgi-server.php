<?php

declare(strict_types=1);

/*
 * Fake rtorrent SCGI endpoint, run in its own process by Rtcleaner\Tests\FakeScgiServer.
 *
 * Usage: php fake-scgi-server.php <work dir> <tcp|unix socket path>
 *
 * Serves the responses of <work dir>/responses.json in order, one per connection, and logs
 * each request in <work dir>/requests.jsonl before answering. A response is either a raw
 * SCGI response (base64), "close" to close the connection without answering, or "hang"
 * to keep it open without answering while the next connections are served.
 *
 * When responses.json is {"routes": {...}}, it behaves as a JSON-RPC rtorrent instead and
 * answers every connection: the result of "<method> <target>" or "<method>", else an error.
 */

/**
 * @param resource $connection
 */
function readExactly($connection, int $length): string
{
    $data = '';

    while (strlen($data) < $length) {
        $chunk = fread($connection, max(1, $length - strlen($data)));

        if ($chunk === false || $chunk === '') {
            throw new RuntimeException('connection closed while reading the request');
        }

        $data .= $chunk;
    }

    return $data;
}

/**
 * @param resource $connection
 *
 * @return array{raw: string, headers: list<array{string, string}>, body: string}
 */
function readRequest($connection): array
{
    $length = '';

    while (($char = readExactly($connection, 1)) !== ':') {
        $length .= $char;
    }

    $headers = readExactly($connection, (int) $length);
    $separator = readExactly($connection, 1);
    $fields = explode("\0", substr($headers, 0, -1));
    $pairs = [];

    for ($i = 0; $i + 1 < count($fields); $i += 2) {
        $pairs[] = [$fields[$i], $fields[$i + 1]];
    }

    $body = readExactly($connection, (int) ($pairs[0][1] ?? 0));

    return ['raw' => $length.':'.$headers.$separator.$body, 'headers' => $pairs, 'body' => $body];
}

/**
 * @param array{raw: string, headers: list<array{string, string}>, body: string} $request
 */
function logRequest(string $dir, array $request): void
{
    $line = ['raw' => base64_encode($request['raw']), 'headers' => $request['headers'], 'body' => base64_encode($request['body'])];
    file_put_contents($dir.'/requests.jsonl', json_encode($line, JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
}

/**
 * JSON-RPC response of the fake rtorrent to a request body.
 *
 * @param array<mixed> $routes
 */
function route(array $routes, string $body): string
{
    $call = json_decode($body, true);
    $call = is_array($call) ? $call : [];
    $method = isset($call['method']) && is_string($call['method']) ? $call['method'] : '';
    $params = isset($call['params']) && is_array($call['params']) ? $call['params'] : [];
    $target = isset($params[0]) && is_string($params[0]) ? $params[0] : '';
    $id = isset($call['id']) && (is_int($call['id']) || is_string($call['id'])) ? $call['id'] : null;
    $route = array_key_exists($method.' '.$target, $routes) ? $method.' '.$target : $method;
    $response = array_key_exists($route, $routes)
        ? ['jsonrpc' => '2.0', 'id' => $id, 'result' => $routes[$route]]
        : ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'method not found: '.$method]];
    $json = json_encode($response, JSON_THROW_ON_ERROR);

    return "Status: 200 OK\r\nContent-Type: application/json\r\nContent-Length: ".strlen($json)."\r\n\r\n".$json;
}

$arguments = $_SERVER['argv'] ?? null;

if (!is_array($arguments) || !isset($arguments[1], $arguments[2]) || !is_string($arguments[1]) || !is_string($arguments[2])) {
    fwrite(STDERR, "usage: php fake-scgi-server.php <work dir> <tcp|unix socket path>\n");
    exit(2);
}

[$dir, $listen] = [$arguments[1], $arguments[2]];
$address = $listen === 'tcp' ? 'tcp://127.0.0.1:0' : 'unix://'.$listen;
$server = stream_socket_server($address, $errorCode, $errorMessage);
$json = file_get_contents($dir.'/responses.json');
$config = $json === false ? null : json_decode($json, true);

if ($server === false || !is_array($config)) {
    fwrite(STDERR, "cannot listen on $address or read responses.json: $errorMessage\n");
    exit(1);
}

echo 'ready '.($listen === 'tcp' ? 'tcp://'.stream_socket_get_name($server, false) : $address)."\n";

if (isset($config['routes']) && is_array($config['routes'])) {
    while ($connection = @stream_socket_accept($server, 60)) {
        $request = readRequest($connection);
        logRequest($dir, $request);
        fwrite($connection, route($config['routes'], $request['body']));
        fclose($connection);
    }

    exit(0);
}

$hanging = [];

foreach ($config as $response) {
    $connection = @stream_socket_accept($server, 10);

    if ($connection === false || !is_string($response)) {
        break;
    }

    try {
        logRequest($dir, readRequest($connection));
    } catch (RuntimeException $e) {
        file_put_contents($dir.'/requests.jsonl', json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
    }

    if ($response === 'hang') {
        $hanging[] = $connection;

        continue;
    }

    if ($response !== 'close') {
        fwrite($connection, base64_decode($response));
    }

    fclose($connection);
}

// Keep the hanging connections open until the test stops the server.
if ($hanging !== []) {
    sleep(30);
}
