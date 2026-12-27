# Testing

## Running

```sh
php vendor/bin/phpunit   # PHPUnit tests
php scripts/check.php    # gates as the factory runs them
```

## Test files

- `tests/ScannerTest.php`: the scanner on source strings: implicit nullable types, union and intersection suggestions, UTF-8 encode and decode, namespaced function resolution, dynamic property writes.
- `tests/RuleCasesTest.php`: one positive and one negative case for every rule of the catalogue, and a check that the range of each rule is respected.
- `tests/ErrorsTest.php`: typed errors (blank and invalid versions, unknown and duplicate rules, invalid rule definitions), the catalogue, version range selection and error causes.
- `tests/ReportTest.php`: ordering, text and JSON output, invalid UTF-8 in output, empty reports.
- `tests/ReadmeExampleTest.php`: runs the PHP example in the README in a separate process and checks its output.
- `tests/ScanPathTest.php`, `tests/TextTest.php`, `tests/TextPropertiesTest.php`: path scanning and text excerpts.

## Policy

- Tests exercise the public API and assert returned values and thrown exceptions with their codes.
- Tests use no network and do not depend on test order.
