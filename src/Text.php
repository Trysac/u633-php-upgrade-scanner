<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

/**
 * Helpers that keep untrusted text short inside messages.
 */
final class Text
{
    /**
     * Default maximum length of text copied into a message.
     */
    public const MAX_EXCERPT = 200;

    /**
     * Cuts the text to at most the given number of bytes without splitting a UTF-8 character.
     *
     * @param string $input the text to shorten
     * @param int $max the maximum length in bytes, at least 1
     *
     * @return string a prefix of the input that is at most max bytes long
     *
     * @throws ScannerException when max is below 1
     */
    public static function excerpt(string $input, int $max = self::MAX_EXCERPT): string
    {
        if ($max < 1) {
            throw new ScannerException('excerpt length must be at least 1', 'invalid_limit');
        }
        $cut = substr($input, 0, $max);
        while ('' !== $cut && 1 !== preg_match('//u', $cut)) {
            $cut = substr($cut, 0, -1);
        }

        return $cut;
    }
}
