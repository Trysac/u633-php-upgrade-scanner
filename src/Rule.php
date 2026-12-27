<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

use Trysac\PhpUpgradeScanner\Internal\Version;

/**
 * One upgrade rule: what changes, in which PHP version and where it is documented.
 */
final class Rule
{
    /**
     * Severity of a feature that no longer exists.
     */
    public const SEVERITY_REMOVED = 'removed';

    /**
     * Severity of a feature that still works but emits a deprecation.
     */
    public const SEVERITY_DEPRECATED = 'deprecated';

    /**
     * Stable identifier of the rule.
     */
    public readonly string $id;

    /**
     * PHP version (MAJOR.MINOR) in which the change starts.
     */
    public readonly string $version;

    /**
     * Either removed or deprecated.
     */
    public readonly string $severity;

    /**
     * Short description of the change.
     */
    public readonly string $description;

    /**
     * Link to the PHP manual or RFC.
     */
    public readonly string $url;

    private readonly int $versionId;

    /**
     * Creates a rule.
     *
     * @param string $id stable identifier
     * @param string $version PHP version MAJOR.MINOR
     * @param string $severity removed or deprecated
     * @param string $description short description
     * @param string $url https link to the manual or RFC
     *
     * @throws ScannerException when the severity, version or link is invalid
     */
    public function __construct(string $id, string $version, string $severity, string $description, string $url)
    {
        if (self::SEVERITY_REMOVED !== $severity && self::SEVERITY_DEPRECATED !== $severity) {
            throw new ScannerException('severity must be removed or deprecated', 'invalid_severity');
        }
        if (!str_starts_with($url, 'https://')) {
            throw new ScannerException('rule link must be an https URL', 'invalid_url');
        }
        $this->versionId = Version::parse($version);
        $this->id = $id;
        $this->version = $version;
        $this->severity = $severity;
        $this->description = $description;
        $this->url = $url;
    }

    /**
     * Returns the version as a comparable integer (major * 100 + minor).
     *
     * @return int the version id
     */
    public function versionId(): int
    {
        return $this->versionId;
    }
}
