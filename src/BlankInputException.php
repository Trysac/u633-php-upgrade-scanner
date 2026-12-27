<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

/**
 * Thrown when a PHP version string is blank.
 */
final class BlankInputException extends ScannerException
{
    /**
     * Creates the error.
     *
     * @param string $message the text
     * @param \Throwable|null $previous the cause, if any
     */
    public function __construct(string $message = 'version is blank', ?\Throwable $previous = null)
    {
        parent::__construct($message, 'blank_input', $previous);
    }
}
