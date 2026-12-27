# Architecture

`php-upgrade-scanner` parses PHP with nikic/php-parser and walks the syntax tree once with a single visitor.

## Components

| Class | Role |
|---|---|
| `Scanner` | Public entry point. `between(source, target)` validates the versions, selects the active rules and scans a source string (`scanSource`) or a path (`scanPath`). Immutable. |
| `RuleCatalogue` / `Rule` | The rules: identifier, PHP version, severity (`removed` or `deprecated`), description and a link to the manual or RFC. |
| `Finding` | One place where a rule applies, with line, certainty (`certain` or `possible`) and suggestion. |
| `Report` | Findings sorted by file, line, rule and message; `toJson()` and `toText()` are byte-for-byte deterministic. |
| `Internal\RuleVisitor` | Applies all active rules in one traversal. |
| `Internal\ThisWriteCollector` | Finds writes to `$this->name` for the dynamic property rule, without entering nested classes. |
| `ScannerException` | Base error with a stable `errorCode()`; `BlankInputException` is a subclass. |

## Behaviour decisions

- A rule applies when `source < rule version <= target`.
- Function rules resolve names: `App\utf8_encode()` is not the global function; an unqualified call in a namespace is reported unless the file declares or imports a function of that name.
- Rules that depend on types (null passed to a built-in, `setAccessible()`) are reported as `possible`.
- `${name}` interpolation is detected from the file position of the interpolated expression.
- Dynamic properties are skipped for classes with a parent, `__set` or `#[AllowDynamicProperties]`; classes using traits give `possible`.
- Limits: 2 MiB per source, 256 tree levels, 64 directory levels, 10000 files. Over-limit files in a directory scan become `skipped-file` findings.
- Syntax errors become `parse-error` findings; the scan goes on.
