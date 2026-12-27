<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

use PhpParser\Error;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;
use Trysac\PhpUpgradeScanner\Internal\RuleVisitor;
use Trysac\PhpUpgradeScanner\Internal\Version;

/**
 * Scans PHP code for features removed or deprecated between two PHP versions.
 */
final class Scanner
{
    /**
     * Default maximum size of one source file in bytes.
     */
    public const DEFAULT_MAX_SOURCE_BYTES = 2_097_152;

    /**
     * Maximum number of PHP files read from one directory scan.
     */
    public const MAX_FILES = 10_000;

    /**
     * Maximum directory depth of a scan.
     */
    public const MAX_DEPTH = 64;

    /** @var array<string, Rule> */
    private readonly array $active;

    /**
     * @param list<string> $excluded directory names that are skipped at any depth
     */
    private function __construct(
        private readonly string $from,
        private readonly string $to,
        private readonly RuleCatalogue $catalogue,
        private readonly array $excluded,
        private readonly int $maxBytes,
    ) {
        $this->active = $catalogue->between($from, $to);
    }

    /**
     * Creates a scanner for an upgrade from one PHP version to another.
     *
     * @param string $source the version being left, such as 8.3
     * @param string $target the version being reached, such as 8.4
     *
     * @return self the scanner, skipping vendor by default
     *
     * @throws ScannerException when a version is invalid or the target is older than the source
     */
    public static function between(string $source, string $target): self
    {
        $from = Version::parse($source);
        $to = Version::parse($target);
        if ($to < $from) {
            throw new ScannerException(sprintf('target %s is older than source %s', $target, $source), 'target_older_than_source');
        }

        return new self($source, $target, RuleCatalogue::standard(), ['vendor'], self::DEFAULT_MAX_SOURCE_BYTES);
    }

    /**
     * Returns a scanner that skips the given directory names instead of vendor.
     *
     * @param string ...$names directory names skipped at any depth
     *
     * @return self a new scanner
     */
    public function withExcludedDirectories(string ...$names): self
    {
        return new self($this->from, $this->to, $this->catalogue, array_values($names), $this->maxBytes);
    }

    /**
     * Returns a scanner with another maximum source size.
     *
     * @param int $bytes the limit in bytes, at least 1
     *
     * @return self a new scanner
     *
     * @throws ScannerException when the limit is below 1
     */
    public function withMaxSourceBytes(int $bytes): self
    {
        if ($bytes < 1) {
            throw new ScannerException('source size limit must be at least 1', 'invalid_limit');
        }

        return new self($this->from, $this->to, $this->catalogue, $this->excluded, $bytes);
    }

    /**
     * Scans one source string.
     *
     * @param string $source the PHP code
     * @param string $file the name used in findings
     *
     * @return Report the findings; a syntax error gives one parse-error finding
     *
     * @throws ScannerException when the source is too large or too deeply nested
     */
    public function scanSource(string $source, string $file = '<source>'): Report
    {
        return new Report($this->from, $this->to, $this->analyze($source, $file));
    }

    /**
     * Scans a file or a directory tree of .php, .phtml and .inc files.
     *
     * @param string $path the file or directory
     *
     * @return Report the findings; unreadable, oversized or unparsable files become findings
     *
     * @throws ScannerException when the path does not exist or the tree is too large
     */
    public function scanPath(string $path): Report
    {
        if (is_file($path)) {
            return new Report($this->from, $this->to, $this->scanFile($path, $path));
        }
        if (!is_dir($path)) {
            throw new ScannerException('path does not exist', 'path_not_found');
        }
        $base = rtrim($path, '/\\');
        $findings = [];
        foreach ($this->walk($base, '', 0) as $relative) {
            array_push($findings, ...$this->scanFile(sprintf('%s/%s', $base, $relative), $relative));
        }

        return new Report($this->from, $this->to, $findings);
    }

    /**
     * @return list<string>
     */
    private function walk(string $dir, string $prefix, int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new ScannerException(sprintf('directory tree is deeper than %d levels', self::MAX_DEPTH), 'too_deep');
        }
        $entries = scandir($dir);
        if (false === $entries) {
            throw new ScannerException('directory is not readable', 'path_not_readable');
        }
        sort($entries, SORT_STRING);
        $files = [];
        foreach ($entries as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }
            $full = sprintf('%s/%s', $dir, $entry);
            $relative = sprintf('%s%s', $prefix, $entry);
            if (is_link($full)) {
                continue;
            }
            if (is_dir($full)) {
                if (!in_array($entry, $this->excluded, true)) {
                    array_push($files, ...$this->walk($full, sprintf('%s/', $relative), $depth + 1));
                }
            } elseif (is_file($full) && in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), ['php', 'phtml', 'inc'], true)) {
                $files[] = $relative;
            }
            if (count($files) > self::MAX_FILES) {
                throw new ScannerException(sprintf('more than %d PHP files', self::MAX_FILES), 'too_many_files');
            }
        }

        return $files;
    }

    /**
     * @return list<Finding>
     */
    private function scanFile(string $full, string $display): array
    {
        $size = filesize($full);
        if (false === $size || !is_readable($full)) {
            return [$this->skipped($display, 'file is not readable')];
        }
        if ($size > $this->maxBytes) {
            return [$this->skipped($display, sprintf('file is larger than %d bytes', $this->maxBytes))];
        }
        $code = file_get_contents($full);
        if (false === $code) {
            return [$this->skipped($display, 'file is not readable')];
        }
        try {
            return $this->analyze($code, $display);
        } catch (ScannerException $e) {
            return [$this->skipped($display, $e->getMessage())];
        }
    }

    private function skipped(string $file, string $reason): Finding
    {
        return new Finding('skipped-file', $file, 1, Finding::SEVERITY_ERROR, Finding::CERTAIN, null, Text::excerpt(sprintf('file skipped: %s', $reason)), null, null);
    }

    /**
     * @return list<Finding>
     */
    private function analyze(string $code, string $file): array
    {
        if (strlen($code) > $this->maxBytes) {
            throw new ScannerException(sprintf('source is larger than %d bytes', $this->maxBytes), 'source_too_large');
        }
        $parser = new ParserFactory()->createForNewestSupportedVersion();
        try {
            $statements = $parser->parse($code);
        } catch (Error $error) {
            $message = sprintf('syntax error: %s', Text::excerpt($error->getRawMessage(), 150));

            return [new Finding('parse-error', $file, max(1, $error->getStartLine()), Finding::SEVERITY_ERROR, Finding::CERTAIN, null, $message, null, null)];
        }
        if (null === $statements) {
            return [];
        }
        $visitor = new RuleVisitor($code, $file, $this->active);
        new NodeTraverser($visitor)->traverse($statements);

        return $visitor->findings();
    }
}
