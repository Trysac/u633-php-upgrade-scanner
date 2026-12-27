<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\BlankInputException;
use Trysac\PhpUpgradeScanner\Rule;
use Trysac\PhpUpgradeScanner\RuleCatalogue;
use Trysac\PhpUpgradeScanner\Scanner;
use Trysac\PhpUpgradeScanner\ScannerException;

/**
 * Tests of the typed errors and of the rule catalogue.
 *
 * @internal
 */
final class ErrorsTest extends TestCase
{
    public function testBlankVersion(): void
    {
        try {
            Scanner::between('', '8.4');
            self::fail('expected an exception');
        } catch (BlankInputException $e) {
            self::assertSame('blank_input', $e->errorCode());
        }
    }

    public function testInvalidVersionKeepsTheMessageShort(): void
    {
        try {
            Scanner::between(str_repeat('x', 500), '8.4');
            self::fail('expected an exception');
        } catch (ScannerException $e) {
            self::assertSame('invalid_version', $e->errorCode());
            self::assertLessThanOrEqual(200, strlen($e->getMessage()));
        }
    }

    public function testAdversarialVersions(): void
    {
        foreach (['8', '8.', '.4', '8.4.1', '8.4 ', "8.4\n", 'v8.4'] as $version) {
            try {
                Scanner::between('8.1', $version);
                self::fail(sprintf('accepted %s', $version));
            } catch (ScannerException $e) {
                self::assertSame('invalid_version', $e->errorCode());
            }
        }
    }

    public function testTheCatalogue(): void
    {
        $catalogue = RuleCatalogue::standard();
        self::assertGreaterThanOrEqual(15, count($catalogue->all()));
        foreach ($catalogue->all() as $rule) {
            self::assertTrue(str_starts_with($rule->url, 'https://'));
            self::assertContains($rule->severity, ['removed', 'deprecated']);
            self::assertMatchesRegularExpression('/^8\.\d$/', $rule->version);
            self::assertTrue($catalogue->has($rule->id));
        }
        self::assertContains('removed', array_map(static fn(Rule $r): string => $r->severity, $catalogue->all()));
        self::assertFalse($catalogue->has('nope'));
        self::assertSame(804, $catalogue->get('implicit-nullable')->versionId());
    }

    public function testUnknownRule(): void
    {
        try {
            RuleCatalogue::standard()->get('nope');
            self::fail('expected an exception');
        } catch (ScannerException $e) {
            self::assertSame('unknown_rule', $e->errorCode());
        }
    }

    public function testDuplicateRule(): void
    {
        $rule = new Rule('a', '8.2', 'removed', 'd', 'https://example.org/a');
        $this->expectException(ScannerException::class);
        new RuleCatalogue([$rule, $rule]);
    }

    public function testInvalidRules(): void
    {
        foreach ([['8.2', 'odd', 'https://example.org/a'], ['8.2', 'removed', 'http://example.org/a'], ['x', 'removed', 'https://example.org/a']] as [$version, $severity, $url]) {
            try {
                new Rule('a', $version, $severity, 'd', $url);
                self::fail('expected an exception');
            } catch (ScannerException $e) {
                self::assertNotSame('', $e->errorCode());
            }
        }
    }

    public function testBetweenSelectsByVersion(): void
    {
        $active = RuleCatalogue::standard()->between('8.3', '8.4');
        self::assertArrayHasKey('implicit-nullable', $active);
        self::assertArrayNotHasKey('utf8-functions', $active);
        self::assertArrayNotHasKey('backtick-operator', $active);
    }

    public function testErrorKeepsItsCause(): void
    {
        $cause = new \RuntimeException('cause');
        $error = new ScannerException('custom', 'my_code', $cause);
        self::assertSame('custom', $error->getMessage());
        self::assertSame('my_code', $error->errorCode());
        self::assertSame($cause, $error->getPrevious());
    }
}
