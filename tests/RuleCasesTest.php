<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\RuleCatalogue;
use Trysac\PhpUpgradeScanner\Scanner;

/**
 * One positive and one negative test for every rule of the catalogue.
 *
 * @internal
 */
final class RuleCasesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'null-to-internal-param' => ['null-to-internal-param', '8.0', '8.1', '<?php strlen($x);', '<?php strlen(\'abc\');'];

        yield 'utf8-functions' => ['utf8-functions', '8.1', '8.5', '<?php utf8_decode($x);', '<?php $o->utf8_encode($x);'];

        yield 'dynamic-property' => ['dynamic-property', '8.1', '8.5', '<?php class A { function f() { $this->foo = 1; } }', '<?php class A { public int $foo = 0; function f() { $this->foo = 1; } }'];

        yield 'dollar-brace-interpolation' => ['dollar-brace-interpolation', '8.1', '8.5', '<?php $s = "${name}";', '<?php $s = "{$name} $other";'];

        yield 'get-class-without-args' => ['get-class-without-args', '8.1', '8.5', '<?php class A { function f() { return get_class(); } }', '<?php class A { function f() { return get_class($this); } }'];

        yield 'assert-options' => ['assert-options', '8.1', '8.5', '<?php assert_options(ASSERT_ACTIVE, 1);', '<?php assert(true);'];

        yield 'implicit-nullable' => ['implicit-nullable', '8.1', '8.5', '<?php function f(int $a = null) {}', '<?php function f(?int $a = null, mixed $b = null, int|null $c = null) {}'];

        yield 'e-strict-constant' => ['e-strict-constant', '8.1', '8.5', '<?php error_reporting(E_ALL | E_STRICT);', '<?php error_reporting(E_ALL);'];

        yield 'user-error-level' => ['user-error-level', '8.1', '8.5', '<?php trigger_error(\'x\', E_USER_ERROR);', '<?php trigger_error(\'x\', E_USER_WARNING);'];

        yield 'mt-rand-php' => ['mt-rand-php', '8.1', '8.5', '<?php mt_srand(1, MT_RAND_PHP);', '<?php mt_srand(1, MT_RAND_MT19937);'];

        yield 'lcg-value' => ['lcg-value', '8.1', '8.5', '<?php $r = lcg_value();', '<?php $r = mt_rand();'];

        yield 'mysqli-deprecated-functions' => ['mysqli-deprecated-functions', '8.1', '8.5', '<?php mysqli_ping($link);', '<?php mysqli_query($link, \'SELECT 1\');'];

        yield 'pecl-extensions' => ['pecl-extensions', '8.1', '8.5', '<?php imap_open($a, $b, $c);', '<?php imagecreate(1, 1);'];

        yield 'backtick-operator' => ['backtick-operator', '8.1', '8.5', '<?php $o = `ls`;', '<?php $o = shell_exec(\'ls\');'];

        yield 'non-canonical-cast' => ['non-canonical-cast', '8.1', '8.5', '<?php $a = (integer) $x;', '<?php $a = (int) $x;'];

        yield 'null-array-offset' => ['null-array-offset', '8.1', '8.5', '<?php $a = [null => 1]; $b = $a[null];', '<?php $a = [1 => 1]; $b = $a[1];'];

        yield 'no-op-close-functions' => ['no-op-close-functions', '8.1', '8.5', '<?php curl_close($ch);', '<?php curl_init();'];

        yield 'set-accessible' => ['set-accessible', '8.1', '8.5', '<?php $p->setAccessible(true);', '<?php $p->getValue();'];
    }

    #[DataProvider('cases')]
    public function testPositiveAndNegative(string $rule, string $from, string $to, string $positive, string $negative): void
    {
        $scanner = Scanner::between($from, $to);
        self::assertNotSame([], $scanner->scanSource($positive)->forRule($rule), 'positive');
        self::assertSame([], $scanner->scanSource($negative)->forRule($rule), 'negative');
        $version = RuleCatalogue::standard()->get($rule)->version;
        self::assertSame([], Scanner::between($version, $version)->scanSource($positive)->forRule($rule), 'range');
    }

    public function testEveryRuleHasACase(): void
    {
        $ids = array_map(static fn($rule): string => $rule->id, RuleCatalogue::standard()->all());
        self::assertEqualsCanonicalizing($ids, array_keys(iterator_to_array(self::cases())));
    }

    public function testCastNeighbours(): void
    {
        $report = Scanner::between('8.1', '8.5')->scanSource('<?php $a = ( Boolean ) $x; $b = (double) $x; $c = (binary) $x; $d = (float) $x;');
        self::assertSame(['(string)', '(bool)', '(float)'], array_map(static fn($f): ?string => $f->suggestion, $report->forRule('non-canonical-cast')));
    }
}
