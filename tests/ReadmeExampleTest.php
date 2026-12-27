<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Runs the README example in a separate PHP process, exactly as written.
 *
 * @internal
 */
final class ReadmeExampleTest extends TestCase
{
    public function testTheReadmeExampleRunsAsWritten(): void
    {
        $root = dirname(__DIR__);
        $readme = file_get_contents(sprintf('%s/README.md', $root));
        self::assertIsString($readme);
        self::assertSame(1, preg_match('/```php\n(.*?)```/s', $readme, $m));
        $script = sprintf('%s/.readme-example-%s.php', $root, bin2hex(random_bytes(4)));
        file_put_contents($script, $m[1]);
        try {
            $process = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            self::assertArrayHasKey(1, $pipes);
            self::assertArrayHasKey(2, $pipes);
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($process);
        } finally {
            unlink($script);
        }
        self::assertSame(0, $code, (string) $err);
        self::assertSame("implicit-nullable 1 ?int \$a = null\n", $out);
    }
}
