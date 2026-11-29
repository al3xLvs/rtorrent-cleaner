<?php

declare(strict_types=1);

namespace Rtcleaner\Tests;

use PHPUnit\Framework\TestCase;
use Rtcleaner\Helpers;

final class HelpersTest extends TestCase
{
    public function testEscapesTheBytesThatAreNotValidUtf8(): void
    {
        $this->assertSame('/d/été ✓.mkv', Helpers::printable('/d/été ✓.mkv'));
        $this->assertSame('/d/caf\xE9 été.txt', Helpers::printable('/d/caf'."\xE9".' été.txt'));
        $this->assertSame('\xC3', Helpers::printable("\xC3"), 'truncated sequence');
        $this->assertSame('\xED\xA0\x80', Helpers::printable("\xED\xA0\x80"), 'surrogate');
    }
}
