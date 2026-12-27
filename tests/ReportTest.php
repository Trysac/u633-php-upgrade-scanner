<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\Finding;
use Trysac\PhpUpgradeScanner\Report;

/**
 * Tests of the report and finding classes.
 *
 * @internal
 */
final class ReportTest extends TestCase
{
    private static function finding(string $file, int $line, string $rule): Finding
    {
        return new Finding($rule, $file, $line, 'deprecated', Finding::CERTAIN, '8.2', 'msg', null, 'https://example.org/x');
    }

    public function testFindingsAreOrderedByFileLineAndRule(): void
    {
        $report = new Report('8.1', '8.5', [
            self::finding('b.php', 1, 'a'),
            self::finding('a.php', 9, 'a'),
            self::finding('a.php', 2, 'z'),
            self::finding('a.php', 2, 'b'),
        ]);
        $order = array_map(static fn(Finding $f): string => sprintf('%s:%d:%s', $f->file, $f->line, $f->rule), iterator_to_array($report));
        self::assertSame(['a.php:2:b', 'a.php:2:z', 'a.php:9:a', 'b.php:1:a'], $order);
        self::assertCount(4, $report);
    }

    public function testTextFormat(): void
    {
        $finding = new Finding('implicit-nullable', 'a.php', 3, 'deprecated', Finding::CERTAIN, '8.4', 'msg', '?int $a = null', 'https://example.org/x');
        $possible = new Finding('set-accessible', 'a.php', 5, 'deprecated', Finding::POSSIBLE, '8.5', 'other', null, null);
        $report = new Report('8.3', '8.4', [$possible, $finding]);
        self::assertSame(
            "a.php:3: deprecated: implicit-nullable (8.4): msg\n    suggestion: ?int \$a = null\na.php:5: deprecated: set-accessible (8.5, possible): other\n2 finding(s) for PHP 8.3 to 8.4\n",
            $report->toText(),
        );
    }

    public function testJsonFormat(): void
    {
        $report = new Report('8.3', '8.4', [self::finding('a.php', 1, 'r')]);
        $data = json_decode($report->toJson(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertArrayHasKey('count', $data);
        self::assertArrayHasKey('source', $data);
        self::assertArrayHasKey('findings', $data);
        self::assertSame(1, $data['count']);
        self::assertSame('8.3', $data['source']);
        $findings = $data['findings'];
        self::assertIsArray($findings);
        self::assertArrayHasKey(0, $findings);
        self::assertIsArray($findings[0]);
        self::assertSame(['rule', 'file', 'line', 'severity', 'certainty', 'version', 'message', 'suggestion', 'url'], array_keys($findings[0]));
        self::assertSame($report->toJson(), $report->toJson());
    }

    public function testJsonSurvivesInvalidUtf8(): void
    {
        $report = new Report('8.3', '8.4', [new Finding('r', "a\xFF.php", 1, 'deprecated', Finding::CERTAIN, null, 'm', null, null)]);
        self::assertStringContainsString('a', $report->toJson());
    }

    public function testEmptyReport(): void
    {
        $report = new Report('8.1', '8.2', []);
        self::assertSame("0 finding(s) for PHP 8.1 to 8.2\n", $report->toText());
        self::assertSame([], $report->forRule('x'));
    }
}
