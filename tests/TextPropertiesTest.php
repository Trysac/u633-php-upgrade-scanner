<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\Text;

/**
 * Property tests of the text helper over seeded random strings.
 *
 * @internal
 */
final class TextPropertiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function samples(): iterable
    {
        mt_srand(1234);
        $alphabet = ['a', "\u{E9}", "\u{65E5}", 'x', ' ', "\u{1F600}"];
        for ($i = 0; $i < 40; ++$i) {
            $text = '';
            $length = mt_rand(0, 30);
            for ($j = 0; $j < $length; ++$j) {
                $text .= $alphabet[mt_rand(0, 5)];
            }

            yield sprintf('sample %d', $i) => [$text, mt_rand(1, 40)];
        }
    }

    #[DataProvider('samples')]
    public function testTheExcerptIsAShortValidPrefix(string $input, int $max): void
    {
        $out = Text::excerpt($input, $max);
        self::assertLessThanOrEqual($max, strlen($out));
        self::assertSame(1, preg_match('//u', $out));
        self::assertTrue(str_starts_with($input, $out));
    }
}
