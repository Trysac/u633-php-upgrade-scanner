# Security notes

## Threat model

`trysac/u633-php-upgrade-scanner` is a library that reads files and PHP source strings and returns findings. It does not execute the scanned code, does not use the network and does not run shell commands.

Defended:

- **Hostile input text**: messages copy untrusted text through `Text::excerpt()`, cut to at most 200 bytes without splitting a UTF-8 character; invalid UTF-8 in JSON output is replaced.
- **Resource exhaustion**: source strings and files are capped at 2 MiB by default (`withMaxSourceBytes()`); syntax trees at 256 levels; directory scans at 64 levels and 10000 PHP files; symbolic links are not followed.
- **Invalid versions**: versions must match MAJOR.MINOR exactly; blank and malformed versions raise typed errors.
- **Unsafe deserialization and command building**: the library uses no `unserialize()` and builds no shell command.

Not defended:

- The library does not sandbox parsing; a file that the parser cannot handle becomes a `parse-error` or `skipped-file` finding, but memory use within the size limit is not bounded further.
- Version checks are format checks only; the catalogue is the only source of truth for which rules apply.
- Rule URLs are checked to start with `https://`; the library does not verify that the linked pages exist.
- Supply chain: dependencies are locked by `composer.lock`, and Composer plugins are disabled in the repository configuration.

To report a vulnerability, see [SECURITY.md](../SECURITY.md).
