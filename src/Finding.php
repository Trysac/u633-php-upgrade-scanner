<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

/**
 * One place in the code where an upgrade rule applies.
 */
final class Finding
{
    /**
     * The code certainly matches the rule.
     */
    public const CERTAIN = 'certain';

    /**
     * The code matches only if a type that the scanner cannot know is wrong.
     */
    public const POSSIBLE = 'possible';

    /**
     * Severity of a problem that is not an upgrade rule, such as a syntax error.
     */
    public const SEVERITY_ERROR = 'error';

    /**
     * Rule identifier, or parse-error or skipped-file.
     */
    public readonly string $rule;

    /**
     * File path as given or relative to the scanned directory.
     */
    public readonly string $file;

    /**
     * Line number, starting at 1.
     */
    public readonly int $line;

    /**
     * removed, deprecated or error.
     */
    public readonly string $severity;

    /**
     * certain or possible.
     */
    public readonly string $certainty;

    /**
     * PHP version in which the change starts, null for non-rule findings.
     */
    public readonly ?string $version;

    /**
     * Explanation of the finding.
     */
    public readonly string $message;

    /**
     * What to write instead, when known.
     */
    public readonly ?string $suggestion;

    /**
     * Link to the PHP manual or RFC, null for non-rule findings.
     */
    public readonly ?string $url;

    /**
     * Creates a finding.
     *
     * @param string $rule rule identifier
     * @param string $file file path
     * @param int $line line number
     * @param string $severity removed, deprecated or error
     * @param string $certainty certain or possible
     * @param string|null $version PHP version of the change
     * @param string $message explanation
     * @param string|null $suggestion replacement
     * @param string|null $url documentation link
     */
    public function __construct(string $rule, string $file, int $line, string $severity, string $certainty, ?string $version, string $message, ?string $suggestion, ?string $url)
    {
        $this->rule = $rule;
        $this->file = $file;
        $this->line = $line;
        $this->severity = $severity;
        $this->certainty = $certainty;
        $this->version = $version;
        $this->message = $message;
        $this->suggestion = $suggestion;
        $this->url = $url;
    }

    /**
     * Returns the finding as an ordered array.
     *
     * @return array<string, int|string|null> the fields in a fixed order
     */
    public function toArray(): array
    {
        return [
            'rule' => $this->rule,
            'file' => $this->file,
            'line' => $this->line,
            'severity' => $this->severity,
            'certainty' => $this->certainty,
            'version' => $this->version,
            'message' => $this->message,
            'suggestion' => $this->suggestion,
            'url' => $this->url,
        ];
    }
}
