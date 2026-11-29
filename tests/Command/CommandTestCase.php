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
     * @param list<array{string, string, string, list<array{string, int}>}> $torrents hash, name, directory, files
     */
    protected function startRtorrent(array $torrents, array $globals = []): void
    {
        $routes = $globals + [
            'system.client_version' => '0.16.17',
            'session.path'          => '',
            'd.multicall2'          => array_map(fn (array $torrent) => array_slice($torrent, 0, 3), $torrents)
        ];

        foreach ($torrents as [$hash, , , $files]) {
            $routes['f.multicall '.$hash] = $files;
        }

        $this->rtorrent = FakeScgiServer::rtorrent($routes);
    }

    /**
     * JSON-RPC methods received by the fake rtorrent, in order.
     *
     * @return list<string>
     */
    protected function calledMethods(): array
    {
        return array_map(fn (array $request) => json_decode($request['body'], true)['method'], $this->rtorrent->requests());
    }

    /**
     * @param list<string> $answers answers to the questions, in order
     */
    protected function execute(string $command, array $input = [], array $answers = []): CommandTester
    {
        $tester = new CommandTester((new Application())->find($command));
        $tester->setInputs($answers);
        $tester->execute(['scgi' => $this->rtorrent->scgiArgument()] + $input, ['interactive' => $answers !== [], 'decorated' => false]);

        return $tester;
    }
}
