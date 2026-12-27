<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\ScannerException;
use Trysac\PhpUpgradeScanner\Text;

/**
 * Tests of the text helper.
 *
 * @internal
 */
final class TextTest extends TestCase
{
    public function testShortTextIsKept(): void
    {
        self::assertSame('abc', Text::excerpt('abc'));
    }

    public function testLongTextIsCutToTheLimit(): void
    {
        self::assertSame(200, strlen(Text::excerpt(str_repeat('x', 500))));
        self::assertSame('abc', Text::excerpt('abcdef', 3));
    }

    public function testAMultibyteCharacterIsNeverSplit(): void
    {
        self::assertSame('a', Text::excerpt('a' . "\u{E9}", 2));
    }

    public function testRejectsALimitBelowOne(): void
    {
        $this->expectException(ScannerException::class);
        Text::excerpt('abc', 0);
    }
}
