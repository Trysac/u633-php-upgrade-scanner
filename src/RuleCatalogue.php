<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner;

use Trysac\PhpUpgradeScanner\Internal\Version;

/**
 * The set of upgrade rules known to the scanner.
 */
final class RuleCatalogue
{
    /** @var array<string, Rule> */
    private array $rules = [];

    /**
     * Creates a catalogue.
     *
     * @param list<Rule> $rules the rules, with unique identifiers
     *
     * @throws ScannerException when two rules share an identifier
     */
    public function __construct(array $rules)
    {
        foreach ($rules as $rule) {
            if (isset($this->rules[$rule->id])) {
                throw new ScannerException(sprintf('duplicate rule %s', Text::excerpt($rule->id, 60)), 'duplicate_rule');
            }
            $this->rules[$rule->id] = $rule;
        }
    }

    /**
     * Returns the catalogue shipped with the library.
     *
     * @return self the standard catalogue
     */
    public static function standard(): self
    {
        $d = Rule::SEVERITY_DEPRECATED;
        $r = Rule::SEVERITY_REMOVED;
        $m81 = 'https://wiki.php.net/rfc/deprecate_null_to_scalar_internal_arg';
        $rfc83 = 'https://wiki.php.net/rfc/deprecations_php_8_3';
        $rfc84 = 'https://wiki.php.net/rfc/deprecations_php_8_4';
        $rfc85 = 'https://wiki.php.net/rfc/deprecations_php_8_5';

        return new self([
            new Rule('null-to-internal-param', '8.1', $d, 'null passed to a non-nullable parameter of a built-in function', $m81),
            new Rule('utf8-functions', '8.2', $d, 'utf8_encode() and utf8_decode() are deprecated', 'https://wiki.php.net/rfc/remove_utf8_decode_and_utf8_encode'),
            new Rule('dynamic-property', '8.2', $d, 'creating a property that the class does not declare', 'https://wiki.php.net/rfc/deprecate_dynamic_properties'),
            new Rule('dollar-brace-interpolation', '8.2', $d, '"${name}" string interpolation', 'https://wiki.php.net/rfc/deprecate_dollar_brace_string_interpolation'),
            new Rule('get-class-without-args', '8.3', $d, 'get_class() and get_parent_class() without arguments', $rfc83),
            new Rule('assert-options', '8.3', $d, 'assert_options() is deprecated', $rfc83),
            new Rule('implicit-nullable', '8.4', $d, 'a typed parameter with a null default is implicitly nullable', 'https://wiki.php.net/rfc/deprecate-implicitly-nullable-types'),
            new Rule('e-strict-constant', '8.4', $d, 'the E_STRICT constant is deprecated', $rfc84),
            new Rule('user-error-level', '8.4', $d, 'trigger_error() with E_USER_ERROR is deprecated', $rfc84),
            new Rule('mt-rand-php', '8.4', $d, 'the MT_RAND_PHP mode is deprecated', $rfc84),
            new Rule('lcg-value', '8.4', $d, 'lcg_value() is deprecated', $rfc84),
            new Rule('mysqli-deprecated-functions', '8.4', $d, 'mysqli_ping(), mysqli_kill() and mysqli_refresh() are deprecated', $rfc84),
            new Rule('pecl-extensions', '8.4', $r, 'the imap, oci8 and pspell extensions moved to PECL', 'https://wiki.php.net/rfc/unbundle_imap_oci8_odbc_pspell'),
            new Rule('backtick-operator', '8.5', $d, 'the backtick shell execution operator is deprecated', $rfc85),
            new Rule('non-canonical-cast', '8.5', $d, 'the (integer), (boolean), (double) and (binary) casts are deprecated', $rfc85),
            new Rule('null-array-offset', '8.5', $d, 'null used as an array offset', $rfc85),
            new Rule('no-op-close-functions', '8.5', $d, 'close and free functions that no longer do anything', 'https://www.php.net/manual/en/migration85.deprecated.php'),
            new Rule('set-accessible', '8.5', $d, 'setAccessible() has had no effect since PHP 8.1', 'https://www.php.net/manual/en/migration85.deprecated.php'),
        ]);
    }

    /**
     * Returns every rule.
     *
     * @return list<Rule> the rules in catalogue order
     */
    public function all(): array
    {
        return array_values($this->rules);
    }

    /**
     * Tells whether a rule exists.
     *
     * @param string $id the rule identifier
     *
     * @return bool true when the rule is known
     */
    public function has(string $id): bool
    {
        return isset($this->rules[$id]);
    }

    /**
     * Returns one rule.
     *
     * @param string $id the rule identifier
     *
     * @return Rule the rule
     *
     * @throws ScannerException when the rule is unknown
     */
    public function get(string $id): Rule
    {
        return $this->rules[$id] ?? throw new ScannerException(sprintf('unknown rule %s', Text::excerpt($id, 60)), 'unknown_rule');
    }

    /**
     * Returns the rules whose version is after the source and not after the target.
     *
     * @param string $source the version being left
     * @param string $target the version being reached
     *
     * @return array<string, Rule> the matching rules by identifier
     *
     * @throws ScannerException when a version is invalid
     */
    public function between(string $source, string $target): array
    {
        $from = Version::parse($source);
        $to = Version::parse($target);
        $active = [];
        foreach ($this->rules as $id => $rule) {
            if ($rule->versionId() > $from && $rule->versionId() <= $to) {
                $active[$id] = $rule;
            }
        }

        return $active;
    }
}
