<?php

declare(strict_types=1);

namespace Rtcleaner\Tests\Command;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Console\Application;
use Rtcleaner\Tests\FakeScgiServer;
use Rtcleaner\Tests\TemporaryDirectory;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs the commands against a fake JSON-RPC rtorrent and a temporary download directory.
 */
abstract class CommandTestCase extends TestCase
{
    use TemporaryDirectory;

    private ?FakeScgiServer $rtorrent = null;

    protected function tearDown(): void
    {
        $this->rtorrent?->stop();
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: int, 2?: int}>, 4?: string, 5?: int}> $torrents hash, name, directory, files (path, size, priority), .torrent file, multi-file
     * @param array<string, mixed>                                                                                          $globals  results of the other commands
     */
    protected function startRtorrent(array $torrents, array $globals = []): void
    {
        $rows = array_map(fn (array $torrent): array => [$torrent[0], $torrent[1], $torrent[2], $torrent[4] ?? '', $torrent[5] ?? 0], $torrents);
        // d.multicall since rtorrent 0.16.16, d.multicall2 before.
        $routes = $globals + [
            'system.client_version' => '0.16.17',
            'session.path'          => '',
            'd.multicall'           => $rows,
            'd.multicall2'          => $rows
        ];

        foreach ($torrents as [$hash, , , $files]) {
            $routes['f.multicall '.$hash] = array_map(fn (array $file): array => [$file[0], $file[1], $file[2] ?? 1], $files);
        }

        $this->rtorrent = FakeScgiServer::rtorrent($routes);
    }

    /**
     * Methods received by the fake rtorrent, in JSON-RPC or XML-RPC, in order.
     *
     * @return list<string>
     */
    protected function calledMethods(): array
    {
        $methods = [];

        foreach ($this->rtorrent()->requests() as $request) {
            if (str_starts_with(ltrim($request['body']), '<')) {
                if (preg_match('#<methodName>([^<]*)</methodName>#', $request['body'], $match) !== 1) {
                    self::fail('XML-RPC request without methodName: '.$request['body']);
                }

                $methods[] = $match[1];

                continue;
            }

            $call = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($call);
            self::assertIsString($call['method'] ?? null);
            $methods[] = $call['method'];
        }

        return $methods;
    }

    /**
     * Parameters of each JSON-RPC call of $method received by the fake rtorrent, in order.
     *
     * @return list<list<mixed>>
     */
    protected function calledParameters(string $method): array
    {
        $parameters = [];

        foreach ($this->rtorrent()->requests() as $request) {
            $call = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($call);

            if (($call['method'] ?? null) === $method) {
                self::assertIsArray($call['params'] ?? null);
                $parameters[] = array_values($call['params']);
            }
        }

        return $parameters;
    }

    /**
     * @param array<string, mixed> $input   arguments and options
     * @param list<string>         $answers answers to the questions, in order
     */
    protected function execute(string $command, array $input = [], array $answers = []): CommandTester
    {
        $tester = new CommandTester((new Application())->find($command));
        $tester->setInputs($answers);
        $tester->execute(['scgi' => $this->rtorrent()->scgiArgument()] + $input, ['interactive' => $answers !== [], 'decorated' => false]);

        return $tester;
    }

    private function rtorrent(): FakeScgiServer
    {
        return $this->rtorrent ?? throw new \LogicException('startRtorrent() was not called.');
    }
}
