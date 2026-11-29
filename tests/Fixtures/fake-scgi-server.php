<?php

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

[, $dir, $listen] = $argv;

$address = $listen === 'tcp' ? 'tcp://127.0.0.1:0' : 'unix://'.$listen;
$server = stream_socket_server($address, $errorCode, $errorMessage);

if ($server === false) {
    fwrite(STDERR, "cannot listen on $address: $errorMessage\n");
    exit(1);
}

echo 'ready '.($listen === 'tcp' ? 'tcp://'.stream_socket_get_name($server, false) : $address)."\n";

function readExactly($connection, int $length): string
{
    $data = '';

    while (strlen($data) < $length) {
        $chunk = fread($connection, $length - strlen($data));

        if ($chunk === false || $chunk === '') {
            throw new RuntimeException('connection closed while reading the request');
        }

        $data .= $chunk;
    }

    return $data;
}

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

    $contentLength = (int) ($pairs[0][1] ?? 0);
    $body = readExactly($connection, $contentLength);

    return [
        'raw'     => base64_encode($length.':'.$headers.$separator.$body),
        'headers' => $pairs,
        'body'    => base64_encode($body)
    ];
}

$responses = json_decode(file_get_contents($dir.'/responses.json'), true);
$hanging = [];

if (isset($responses['routes'])) {
    while ($connection = @stream_socket_accept($server, 60)) {
        $request = readRequest($connection);
        file_put_contents($dir.'/requests.jsonl', json_encode($request)."\n", FILE_APPEND);
        $call = json_decode(base64_decode($request['body']), true);
        $target = $call['params'][0] ?? '';
        $route = array_key_exists($call['method'].' '.$target, $responses['routes']) ? $call['method'].' '.$target : $call['method'];
        $body = json_encode(array_key_exists($route, $responses['routes'])
            ? ['jsonrpc' => '2.0', 'id' => $call['id'], 'result' => $responses['routes'][$route]]
            : ['jsonrpc' => '2.0', 'id' => $call['id'], 'error' => ['code' => -32601, 'message' => 'method not found: '.$call['method']]]);
        fwrite($connection, "Status: 200 OK\r\nContent-Type: application/json\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body);
        fclose($connection);
    }

    exit;
}

foreach ($responses as $response) {
    $connection = @stream_socket_accept($server, 10);

    if ($connection === false) {
        break;
    }

    try {
        $request = readRequest($connection);
    } catch (RuntimeException $e) {
        $request = ['error' => $e->getMessage()];
    }

    file_put_contents($dir.'/requests.jsonl', json_encode($request)."\n", FILE_APPEND);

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
