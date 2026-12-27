<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

/**
 * The findings of one scan, ordered by file, line and rule.
 *
 * @implements \IteratorAggregate<int, Finding>
 */
final class Report implements \Countable, \IteratorAggregate
{
    /**
     * The PHP version being left.
     */
    public readonly string $source;

    /**
     * The PHP version being reached.
     */
    public readonly string $target;

    /**
     * The findings, sorted by file, line, rule and message.
     *
     * @var list<Finding>
     */
    public readonly array $findings;

    /**
     * Creates a report and sorts its findings.
     *
     * @param string $source the version being left
     * @param string $target the version being reached
     * @param list<Finding> $findings the findings in any order
     */
    public function __construct(string $source, string $target, array $findings)
    {
        usort($findings, static function (Finding $a, Finding $b): int {
            foreach ([strcmp($a->file, $b->file), $a->line <=> $b->line, strcmp($a->rule, $b->rule), strcmp($a->message, $b->message)] as $order) {
                if (0 !== $order) {
                    return $order;
                }
            }

            return 0;
        });
        $this->source = $source;
        $this->target = $target;
        $this->findings = $findings;
    }

    /**
     * Counts the findings.
     *
     * @return int<0, max> the number of findings
     */
    public function count(): int
    {
        return count($this->findings);
    }

    /**
     * Iterates over the findings in report order.
     *
     * @return \ArrayIterator<int, Finding> the iterator
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->findings);
    }

    /**
     * Returns the findings of one rule.
     *
     * @param string $rule the rule identifier
     *
     * @return list<Finding> the matching findings
     */
    public function forRule(string $rule): array
    {
        return array_values(array_filter($this->findings, static fn(Finding $f): bool => $f->rule === $rule));
    }

    /**
     * Renders the report as JSON; two runs over the same input give identical bytes.
     *
     * @return string the JSON document ending with a newline
     */
    public function toJson(): string
    {
        $data = [
            'source' => $this->source,
            'target' => $this->target,
            'count' => count($this->findings),
            'findings' => array_map(static fn(Finding $f): array => $f->toArray(), $this->findings),
        ];

        return sprintf("%s\n", json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Renders the report as plain text; two runs over the same input give identical bytes.
     *
     * @return string the text ending with a newline
     */
    public function toText(): string
    {
        $out = '';
        foreach ($this->findings as $f) {
            $out .= sprintf(
                "%s:%d: %s: %s (%s%s): %s\n",
                $f->file,
                $f->line,
                $f->severity,
                $f->rule,
                $f->version ?? 'n/a',
                Finding::POSSIBLE === $f->certainty ? ', possible' : '',
                $f->message,
            );
            if (null !== $f->suggestion) {
                $out .= sprintf("    suggestion: %s\n", $f->suggestion);
            }
        }

        return $out . sprintf("%d finding(s) for PHP %s to %s\n", count($this->findings), $this->source, $this->target);
    }
}
