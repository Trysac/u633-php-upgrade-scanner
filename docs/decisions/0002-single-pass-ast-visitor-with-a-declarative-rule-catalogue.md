# Single-pass AST visitor with a declarative rule catalogue

Status: accepted (generated, pending human review)

## Context

The scanner must report removed and deprecated PHP features between two versions, with the place, the version and a replacement. Regular expressions on source text confuse strings, comments and namespaced functions; running the PHP engine itself is not an option.

## Decision

Parse with nikic/php-parser and apply every active rule in one NodeVisitor pass. The catalogue (Rule, RuleCatalogue) holds the metadata; the visitor holds the detection logic. A rule applies when source < version <= target. Names are resolved by hand (namespace, use function, local declarations). Type-dependent cases are reported as possible. The ${} interpolation is found from file positions. Reports are sorted and serialised deterministically. Limits on size, depth and file count raise a typed ScannerException with a stable code.

## Consequences

Detection is accurate for syntax and function calls, and the output is stable and testable. Rules that need real type inference can only be possible findings. Adding a rule means a catalogue entry, a visitor branch and one positive and one negative test. The package depends on nikic/php-parser 5.x.
