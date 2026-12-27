<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

/**
 * Base error of the library; every failure carries a stable machine-readable code.
 */
class ScannerException extends \InvalidArgumentException
{
    private readonly string $machineCode;

    /**
     * Creates the error.
     *
     * @param string $message human readable text, cut to 200 characters
     * @param string $machineCode stable code such as invalid_version
     * @param \Throwable|null $previous the cause, if any
     */
    public function __construct(string $message, string $machineCode = 'scanner_error', ?\Throwable $previous = null)
    {
        parent::__construct(Text::excerpt($message), 0, $previous);
        $this->machineCode = $machineCode;
    }

    /**
     * Returns the stable machine-readable code of this error.
     *
     * @return string the code
     */
    public function errorCode(): string
    {
        return $this->machineCode;
    }
}
