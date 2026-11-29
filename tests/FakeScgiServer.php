<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\Assert;

/**
 * Runs tests/Fixtures/fake-scgi-server.php in a separate process.
 */
final class FakeScgiServer
{
    public const string CLOSE = 'close';
    public const string HANG = 'hang';

    /** @var resource|null */
    private $process;

    /** @var list<resource> stdout and stderr of the process */
    private array $pipes;

    /**
     * @param resource       $process
     * @param list<resource> $pipes
     */
    private function __construct(private readonly string $dir, public readonly string $address, $process, array $pipes)
    {
        $this->process = $process;
        $this->pipes = $pipes;
    }

    /**
     * @param list<string> $responses raw SCGI responses served in order, or self::CLOSE / self::HANG
     */
    public static function start(array $responses, bool $unixSocket = false): self
    {
        $encoded = array_map(fn (string $response): string => in_array($response, [self::CLOSE, self::HANG], true) ? $response : base64_encode($response), $responses);

        return self::launch($encoded, $unixSocket);
    }

    /**
     * rtorrent answering by method, in JSON-RPC or XML-RPC like the request:
     * ["d.multicall2" => [...], "f.multicall <hash>" => [...]].
     *
     * @param array<string, mixed> $routes
     */
    public static function rtorrent(array $routes): self
    {
        return self::launch(['routes' => $routes], false);
    }

    /**
     * A TCP address on which nothing listens.
     */
    public static function unusedAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        Assert::assertIsResource($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        Assert::assertIsString($name);

        return 'tcp://'.$name;
    }

    /**
     * The address as given on the command line: "host:port" or the socket path.
     */
    public function scgiArgument(): string
    {
        foreach (['tcp://', 'unix://'] as $scheme) {
            if (str_starts_with($this->address, $scheme)) {
                return substr($this->address, strlen($scheme));
            }
        }

        return $this->address;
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
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        Assert::assertIsArray($lines);
        $requests = [];

        foreach ($lines as $line) {
            $request = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            Assert::assertIsArray($request);
            Assert::assertIsString($request['raw'] ?? null);
            Assert::assertIsString($request['body'] ?? null);
            Assert::assertIsArray($request['headers'] ?? null);
            $headers = [];

            foreach ($request['headers'] as $header) {
                Assert::assertIsArray($header);
                Assert::assertIsString($header[0] ?? null);
                Assert::assertIsString($header[1] ?? null);
                $headers[] = [$header[0], $header[1]];
            }

            $requests[] = ['raw' => base64_decode($request['raw']), 'headers' => $headers, 'body' => base64_decode($request['body'])];
        }

        return $requests;
    }

    public function stop(): void
    {
        if ($this->process === null) {
            return;
        }

        proc_terminate($this->process);

        foreach ($this->pipes as $pipe) {
            fclose($pipe);
        }

        proc_close($this->process);
        $this->process = null;

        foreach (glob($this->dir.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    public function __destruct()
    {
        $this->stop();
    }

    /**
     * @param array<mixed> $config
     */
    private static function launch(array $config, bool $unixSocket): self
    {
        $dir = sys_get_temp_dir().'/rtc-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/responses.json', json_encode($config, JSON_THROW_ON_ERROR));

        $process = proc_open(
            [PHP_BINARY, __DIR__.'/Fixtures/fake-scgi-server.php', $dir, $unixSocket ? $dir.'/rpc.socket' : 'tcp'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        Assert::assertIsResource($process, 'The fake SCGI server could not be started.');
        [$stdout, $stderr] = [$pipes[1] ?? null, $pipes[2] ?? null];
        Assert::assertIsResource($stdout);
        Assert::assertIsResource($stderr);

        stream_set_timeout($stdout, 5);
        $ready = fgets($stdout);

        if ($ready === false || !str_starts_with($ready, 'ready ')) {
            throw new \RuntimeException('The fake SCGI server did not start: '.stream_get_contents($stderr));
        }

        return new self($dir, trim(substr($ready, 6)), $process, [$stdout, $stderr]);
    }
}
