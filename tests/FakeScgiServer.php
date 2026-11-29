<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

/**
 * Runs tests/Fixtures/fake-scgi-server.php in a separate process.
 */
final class FakeScgiServer
{
    public const CLOSE = 'close';
    public const HANG = 'hang';

    /** @var resource */
    private $process;
    private array $pipes;

    private function __construct(private readonly string $dir, public readonly string $address)
    {
    }

    /**
     * @param list<string> $responses raw SCGI responses served in order, or self::CLOSE / self::HANG
     */
    public static function start(array $responses, bool $unixSocket = false): self
    {
        $encoded = array_map(fn (string $response) => in_array($response, [self::CLOSE, self::HANG], true) ? $response : base64_encode($response), $responses);

        return self::launch($encoded, $unixSocket);
    }

    /**
     * JSON-RPC rtorrent answering by method: ["d.multicall2" => [...], "f.multicall <hash>" => [...]].
     */
    public static function rtorrent(array $routes): self
    {
        return self::launch(['routes' => $routes], false);
    }

    private static function launch(array $responses, bool $unixSocket): self
    {
        $dir = sys_get_temp_dir().'/rtc-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/responses.json', json_encode($responses));

        $process = proc_open(
            [PHP_BINARY, __DIR__.'/Fixtures/fake-scgi-server.php', $dir, $unixSocket ? $dir.'/rpc.socket' : 'tcp'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        stream_set_timeout($pipes[1], 5);
        $ready = fgets($pipes[1]);

        if ($ready === false || !str_starts_with($ready, 'ready ')) {
            throw new \RuntimeException('The fake SCGI server did not start: '.stream_get_contents($pipes[2]));
        }

        $server = new self($dir, trim(substr($ready, 6)));
        $server->process = $process;
        $server->pipes = $pipes;

        return $server;
    }

    /**
     * The address as given on the command line: "host:port" or the socket path.
     */
    public function scgiArgument(): string
    {
        return preg_replace('#^(tcp|unix)://#', '', $this->address);
    }

    /**
     * Raw SCGI response as rtorrent writes it.
     */
    public static function response(string $body, string $contentType): string
    {
        return "Status: 200 OK\r\nContent-Type: ".$contentType."\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body;
    }

    /**
     * Requests received so far.
     *
     * @return list<array{raw: string, headers: list<array{string, string}>, body: string}>
     */
    public function requests(): array
    {
        $file = $this->dir.'/requests.jsonl';

        if (!is_file($file)) {
            return [];
        }

        return array_map(function (string $line) {
            $request = json_decode($line, true);

            return ['raw' => base64_decode($request['raw']), 'headers' => $request['headers'], 'body' => base64_decode($request['body'])];
        }, file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
    }

    public function stop(): void
    {
        if (!isset($this->process)) {
            return;
        }

        proc_terminate($this->process);

        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }

        proc_close($this->process);
        unset($this->process);

        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function __destruct()
    {
        $this->stop();
    }
}
