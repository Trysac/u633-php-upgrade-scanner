# php-upgrade-scanner

Moving a project to a newer PHP starts with a list of what will stop working. php-upgrade-scanner reads the syntax tree of PHP code and reports features that were removed or deprecated between two PHP versions, with the place in the code, the PHP version of the change and a suggested replacement. It never rewrites code.

## Installation

The package is not published yet; install it from the repository:

```bash
composer config repositories.php-upgrade-scanner vcs https://github.com/Trysac/u633-php-upgrade-scanner
composer require trysac/u633-php-upgrade-scanner:dev-main
```

## Usage

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Trysac\PhpUpgradeScanner\Scanner;

$report = Scanner::between('8.3', '8.4')->scanSource('<?php function f(int $a = null) {}');
foreach ($report as $finding) {
    echo $finding->rule, ' ', $finding->line, ' ', $finding->suggestion, "\n";
}
```

## Public API

- `Scanner::between(string $source, string $target)`: creates a scanner for an upgrade; throws `BlankInputException` for a blank version and `ScannerException` for an invalid version (MAJOR.MINOR) or a target older than the source.
- `Scanner::scanSource(string $source, string $file = '<source>'): Report`: scans one PHP string. Throws `ScannerException` when the source is too large or too deeply nested.
- `Scanner::scanPath(string $path): Report`: scans a file or a directory tree of `.php`, `.phtml` and `.inc` files. Unreadable or oversized files become `skipped-file` findings; a file with a syntax error gives a `parse-error` finding.
- `Scanner::withExcludedDirectories(string ...$names)`: replaces the default skipped directory `vendor`.
- `Scanner::withMaxSourceBytes(int $bytes)`: changes the 2 MiB source size limit.
- `Report`: countable and iterable over `Finding` objects, with `forRule()`, `toJson()` and `toText()`. Output is sorted by file, line and rule, and gives identical bytes on every run.
- `Finding`: fields `rule`, `file`, `line`, `severity`, `certainty` (`certain` or `possible`), `version`, `message`, `suggestion` and `url`.
- `RuleCatalogue::standard()`: the 18 built-in rules, each with a PHP version, a severity (`removed` or `deprecated`) and a link to the PHP manual or RFC.

A syntax error gives a `parse-error` finding and the scan continues. Rules that depend on types are reported as `possible`.

## Limits

- Source files: 2 MiB by default.
- Syntax trees: 256 levels.
- Directory scans: 64 levels and 10000 PHP files.
- Rules cover PHP 8.1 to 8.5 only. The library does not rewrite code, does not check PHP extensions and does not check versions before 8.1.
- Errors extend `ScannerException` and carry a stable `errorCode()`.

See [SECURITY.md](docs/SECURITY.md) for the threat model.

## How to verify

```bash
composer install
php vendor/bin/phpunit
php scripts/check.php
```

The tests use no network.

## Licence

MIT.
