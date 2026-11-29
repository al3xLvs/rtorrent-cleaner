<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Paths;

final class PathsTest extends TestCase
{
    public function testTellsAbsolutePaths(): void
    {
        $this->assertTrue(Paths::isAbsolute('/data/downloads'));
        $this->assertFalse(Paths::isAbsolute('./'));
        $this->assertFalse(Paths::isAbsolute('downloads'));
        $this->assertFalse(Paths::isAbsolute(''));
    }

    public function testTellsValidUtf8(): void
    {
        $this->assertTrue(Paths::isUtf8('/data/été ✓.mkv'));
        $this->assertFalse(Paths::isUtf8('/data/caf'."\xE9".'.txt'));
    }

    public function testJoinsPaths(): void
    {
        $this->assertSame('/data/downloads/a.mkv', Paths::join('/data/downloads', 'a.mkv'));
        $this->assertSame('/data/downloads/a.mkv', Paths::join('/data/downloads/', 'a.mkv'));
        $this->assertSame('/a.mkv', Paths::join('/', 'a.mkv'));
    }

    public function testTellsWhetherAPathIsInsideADirectory(): void
    {
        $this->assertTrue(Paths::isWithin('/d/old', '/d/old'));
        $this->assertTrue(Paths::isWithin('/d/old/x.txt', '/d/old'));
        $this->assertTrue(Paths::isWithin('/d/old/x.txt', '/d/old/'));
        $this->assertTrue(Paths::isWithin('/d/old/x.txt', '/'));
        $this->assertFalse(Paths::isWithin('/d/older/x.txt', '/d/old'), 'a sibling sharing a prefix is not inside');
        $this->assertFalse(Paths::isWithin('/d', '/d/old'));
    }

    public function testKeepsTheTopMostDirectories(): void
    {
        $this->assertSame(
            ['/d/a', '/d/ab', '/e'],
            Paths::topMost(['/d/a/x/y', '/e', '/d/ab', '/d/a', '/d/a/x', '/e', '/e/z'])
        );
    }
}
