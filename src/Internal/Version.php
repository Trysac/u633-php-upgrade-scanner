<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Internal;

use Trysac\PhpUpgradeScanner\BlankInputException;
use Trysac\PhpUpgradeScanner\ScannerException;
use Trysac\PhpUpgradeScanner\Text;

/**
 * Parses MAJOR.MINOR PHP versions into comparable integers.
 *
 * @internal
 */
final class Version
{
    /**
     * Parses a version such as 8.4 into 804.
     *
     * @param string $version the version text
     *
     * @return int major * 100 + minor
     *
     * @throws BlankInputException when the text is blank
     * @throws ScannerException when the text is not MAJOR.MINOR
     */
    public static function parse(string $version): int
    {
        if ('' === trim($version)) {
            throw new BlankInputException();
        }
        if (1 !== preg_match('/^(\d{1,2})\.(\d{1,2})$/D', $version, $m)) {
            throw new ScannerException(sprintf("invalid PHP version '%s', expected MAJOR.MINOR", Text::excerpt($version, 50)), 'invalid_version');
        }

        return ((int) $m[1]) * 100 + (int) $m[2];
    }
}
