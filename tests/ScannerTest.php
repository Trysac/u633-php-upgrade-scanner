<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\Finding;
use Trysac\PhpUpgradeScanner\Report;
use Trysac\PhpUpgradeScanner\Scanner;
use Trysac\PhpUpgradeScanner\ScannerException;

/**
 * Tests of the scanner on source strings.
 *
 * @internal
 */
final class ScannerTest extends TestCase
{
    private static function first(Report $report): Finding
    {
        foreach ($report->findings as $finding) {
            return $finding;
        }
        self::fail('no finding');
    }

    public function testImplicitNullableIsReported(): void
    {
        $report = Scanner::between('8.3', '8.4')->scanSource('<?php function f(int $a = null) {}');
        self::assertCount(1, $report);
        $finding = self::first($report);
        self::assertSame('implicit-nullable', $finding->rule);
        self::assertSame(1, $finding->line);
        self::assertSame('?int $a = null', $finding->suggestion);
        self::assertSame('8.4', $finding->version);
        self::assertSame('deprecated', $finding->severity);
        self::assertSame(Finding::CERTAIN, $finding->certainty);
    }

    public function testUnionTypesGetNullAppended(): void
    {
        $report = Scanner::between('8.3', '8.4')->scanSource('<?php function f(int|string $a = null) {}');
        self::assertSame('int|string|null $a = null', self::first($report)->suggestion);
    }

    public function testIntersectionTypeSuggestion(): void
    {
        $report = Scanner::between('8.3', '8.4')->scanSource('<?php function f(A&B $a = null) {}');
        self::assertSame('(A&B)|null $a = null', self::first($report)->suggestion);
    }

    public function testTheDeprecationStartsInEightFour(): void
    {
        $report = Scanner::between('8.1', '8.3')->scanSource('<?php function f(int $a = null) {}');
        self::assertSame([], $report->forRule('implicit-nullable'));
    }

    public function testUtf8Encode(): void
    {
        $report = Scanner::between('8.1', '8.3')->scanSource('<?php utf8_encode($x);');
        self::assertCount(1, $report);
        $finding = self::first($report);
        self::assertSame('utf8-functions', $finding->rule);
        self::assertSame('8.2', $finding->version);
        self::assertSame('mb_convert_encoding($x, \'UTF-8\', \'ISO-8859-1\')', $finding->suggestion);
    }

    public function testUtf8Decode(): void
    {
        $report = Scanner::between('8.1', '8.3')->scanSource('<?php utf8_decode($x);');
        self::assertSame('mb_convert_encoding($x, \'ISO-8859-1\', \'UTF-8\')', self::first($report)->suggestion);
    }

    #[TestDox('a namespaced function is not reported')]
    public function testANamespacedFunctionIsNotReported(): void
    {
        $scanner = Scanner::between('8.1', '8.3');
        self::assertCount(0, $scanner->scanSource('<?php App\utf8_encode($x);'));
        self::assertCount(0, $scanner->scanSource('<?php namespace App; function utf8_encode($v) {} utf8_encode($x);'));
        self::assertCount(0, $scanner->scanSource('<?php use function Other\utf8_encode; utf8_encode($x);'));
        self::assertCount(1, $scanner->scanSource('<?php namespace App; utf8_encode($x);'));
        self::assertCount(1, $scanner->scanSource('<?php namespace App; \utf8_encode($x);'));
        self::assertCount(1, $scanner->scanSource('<?php use function utf8_encode; utf8_encode($x);'));
        self::assertCount(0, $scanner->scanSource('<?php my_utf8_encode($x); $o->utf8_encode($x);'));
    }

    public function testDynamicPropertyWrite(): void
    {
        $report = Scanner::between('8.1', '8.2')->scanSource('<?php class A { function f() { $this->foo = 1; } }');
        self::assertCount(1, $report);
        self::assertSame('dynamic-property', self::first($report)->rule);
        self::assertSame('8.2', self::first($report)->version);
    }

    public function testDynamicPropertyNeighbours(): void
    {
        $scanner = Scanner::between('8.1', '8.2');
        $sources = [
            '<?php class A { function f() { return $this->foo; } }',
            '<?php class A extends B { function f() { $this->foo = 1; } }',
            '<?php class A { function __set($n, $v) {} function f() { $this->foo = 1; } }',
            '<?php #[\AllowDynamicProperties] class A { function f() { $this->foo = 1; } }',
            '<?php class A { function __construct(public int $foo) {} function f() { $this->foo = 1; } }',
            '<?php class A { function f() { $o = new class { public int $x = 0; function g() { $this->x = 1; } }; } }',
        ];
        foreach ($sources as $source) {
            self::assertCount(0, $scanner->scanSource($source), $source);
        }
        self::assertCount(1, $scanner->scanSource('<?php class A { function f() { $this->a = 1; $this->a .= 2; } }'));
    }

    public function testDynamicPropertyWithTraitsIsPossible(): void
    {
        $report = Scanner::between('8.1', '8.2')->scanSource('<?php class A { use T; function f() { $this->foo = 1; } }');
        self::assertSame(Finding::POSSIBLE, self::first($report)->certainty);
    }

    public function testDollarBraceInterpolation(): void
    {
        $report = Scanner::between('8.1', '8.2')->scanSource('<?php $s = "${name}";');
        self::assertCount(1, $report);
        $finding = self::first($report);
        self::assertSame('dollar-brace-interpolation', $finding->rule);
        self::assertSame('8.2', $finding->version);
        self::assertSame('{$name}', $finding->suggestion);
    }

    public function testDollarBraceNeighbours(): void
    {
        $scanner = Scanner::between('8.1', '8.2');
        self::assertCount(0, $scanner->scanSource('<?php $s = "$name {$name} $other[0]"; $t = \'${name}\';'));
        self::assertCount(1, $scanner->scanSource('<?php $s = "a $b ${name[0]} c";'));
    }

    #[TestDox('passing null to strlen')]
    public function testTypeDependentCasesArePossible(): void
    {
        $scanner = Scanner::between('8.0', '8.1');
        $report = $scanner->scanSource('<?php strlen($x);');
        self::assertCount(1, $report);
        self::assertSame('null-to-internal-param', self::first($report)->rule);
        self::assertSame(Finding::POSSIBLE, self::first($report)->certainty);
        self::assertSame(Finding::CERTAIN, self::first($scanner->scanSource('<?php strlen(null);'))->certainty);
        self::assertCount(0, $scanner->scanSource('<?php strlen(\'abc\');'));
    }

    public function testTargetOlderThanSource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('target 8.2 is older than source 8.4');
        Scanner::between('8.4', '8.2');
    }

    public function testSyntaxErrorGivesParseError(): void
    {
        $report = Scanner::between('8.1', '8.5')->scanSource("<?php\n\n\$a = ;\n");
        self::assertCount(1, $report);
        $finding = self::first($report);
        self::assertSame('parse-error', $finding->rule);
        self::assertSame(3, $finding->line);
        self::assertNull($finding->version);
    }

    public function testEmptyInputHasNoFindings(): void
    {
        self::assertCount(0, Scanner::between('8.1', '8.5')->scanSource(''));
    }

    public function testTooLargeSourceIsRejected(): void
    {
        try {
            Scanner::between('8.1', '8.5')->withMaxSourceBytes(5)->scanSource('<?php 123');
            self::fail('expected an exception');
        } catch (ScannerException $e) {
            self::assertSame('source_too_large', $e->errorCode());
        }
    }

    public function testTooDeepSourceIsRejected(): void
    {
        $source = sprintf('<?php $a = %s%s;', str_repeat('[', 300), str_repeat(']', 300));
        try {
            Scanner::between('8.1', '8.5')->scanSource($source);
            self::fail('expected an exception');
        } catch (ScannerException $e) {
            self::assertSame('too_deep', $e->errorCode());
        }
    }

    public function testTheSizeLimitMustBePositive(): void
    {
        $this->expectException(ScannerException::class);
        Scanner::between('8.1', '8.5')->withMaxSourceBytes(0);
    }

    #[TestDox('two runs give identical report bytes')]
    public function testTwoRunsGiveIdenticalReportBytes(): void
    {
        $source = '<?php utf8_encode($a); function f(int $x = null) {} $s = "${n}";';
        $one = Scanner::between('8.1', '8.5')->scanSource($source);
        $two = Scanner::between('8.1', '8.5')->scanSource($source);
        self::assertSame($one->toJson(), $two->toJson());
        self::assertSame($one->toText(), $two->toText());
    }
}
