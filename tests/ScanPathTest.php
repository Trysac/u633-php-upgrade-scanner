<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\PhpUpgradeScanner\Finding;
use Trysac\PhpUpgradeScanner\Report;
use Trysac\PhpUpgradeScanner\Scanner;
use Trysac\PhpUpgradeScanner\ScannerException;

/**
 * Tests of directory and file scans on a temporary tree.
 *
 * @internal
 */
final class ScanPathTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sprintf('%s/pus-%s', sys_get_temp_dir(), bin2hex(random_bytes(6)));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    private static function remove(string $path): void
    {
        if (is_dir($path)) {
            $entries = scandir($path);
            foreach (false === $entries ? [] : $entries as $entry) {
                if ('.' !== $entry && '..' !== $entry) {
                    self::remove(sprintf('%s/%s', $path, $entry));
                }
            }
            rmdir($path);
        } elseif (file_exists($path)) {
            unlink($path);
        }
    }

    private function put(string $relative, string $content): void
    {
        $full = sprintf('%s/%s', $this->dir, $relative);
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0o777, true);
        }
        file_put_contents($full, $content);
    }

    /**
     * @return list<string>
     */
    private static function pairs(Report $report): array
    {
        return array_map(static fn(Finding $f): string => sprintf('%s|%s', $f->file, $f->rule), $report->findings);
    }

    public function testScansATreeAndSkipsVendor(): void
    {
        $this->put('src/a.php', '<?php utf8_encode($x);');
        $this->put('vendor/v.php', '<?php utf8_encode($x);');
        $this->put('bad.php', "<?php\n\n\$a = ;\n");
        $this->put('notes.txt', 'utf8_encode($x)');
        $report = Scanner::between('8.1', '8.5')->scanPath($this->dir);
        self::assertSame(['bad.php|parse-error', 'src/a.php|utf8-functions'], self::pairs($report));
        self::assertSame(3, ($report->findings[0] ?? null)?->line);
    }

    public function testVendorCanBeIncluded(): void
    {
        $this->put('vendor/v.php', '<?php utf8_encode($x);');
        $report = Scanner::between('8.1', '8.5')->withExcludedDirectories()->scanPath($this->dir);
        self::assertSame(['vendor/v.php|utf8-functions'], self::pairs($report));
    }

    public function testScansASingleFile(): void
    {
        $this->put('one.php', '<?php utf8_encode($x);');
        $path = sprintf('%s/one.php', $this->dir);
        $report = Scanner::between('8.1', '8.5')->scanPath($path);
        self::assertSame($path, ($report->findings[0] ?? null)?->file);
    }

    public function testMissingPathIsRejected(): void
    {
        try {
            Scanner::between('8.1', '8.5')->scanPath(sprintf('%s/missing', $this->dir));
            self::fail('expected an exception');
        } catch (ScannerException $e) {
            self::assertSame('path_not_found', $e->errorCode());
        }
    }

    public function testOversizedFileIsSkippedWithAFinding(): void
    {
        $this->put('big.php', '<?php utf8_encode($x); utf8_encode($y);');
        $report = Scanner::between('8.1', '8.5')->withMaxSourceBytes(10)->scanPath($this->dir);
        self::assertSame(['big.php|skipped-file'], self::pairs($report));
    }

    public function testTooDeepFileIsSkippedWithAFinding(): void
    {
        $this->put('deep.php', sprintf('<?php $a = %s%s;', str_repeat('[', 300), str_repeat(']', 300)));
        $report = Scanner::between('8.1', '8.5')->scanPath($this->dir);
        self::assertSame(['deep.php|skipped-file'], self::pairs($report));
        self::assertStringContainsString('deeper', ($report->findings[0] ?? null)->message ?? '');
    }

    public function testTwoDirectoryScansGiveIdenticalBytes(): void
    {
        $this->put('b.php', '<?php utf8_encode($x);');
        $this->put('a/c.php', '<?php function f(int $a = null) {}');
        $scanner = Scanner::between('8.1', '8.5');
        self::assertSame($scanner->scanPath($this->dir)->toJson(), $scanner->scanPath($this->dir)->toJson());
        self::assertSame($scanner->scanPath($this->dir)->toText(), $scanner->scanPath($this->dir)->toText());
    }
}
