<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Internal;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PrettyPrinter\Standard;
use Trysac\PhpUpgradeScanner\Finding;
use Trysac\PhpUpgradeScanner\Rule;
use Trysac\PhpUpgradeScanner\ScannerException;
use Trysac\PhpUpgradeScanner\Text;

/**
 * Applies the active upgrade rules to a syntax tree.
 *
 * @internal
 */
final class RuleVisitor extends NodeVisitorAbstract
{
    private const MAX_DEPTH = 256;
    private const NO_OP_CLOSE = ['curl_close', 'curl_share_close', 'finfo_close', 'imagedestroy', 'xml_parser_free'];
    private const MYSQLI = ['mysqli_ping', 'mysqli_kill', 'mysqli_refresh'];
    private const NULL_SENSITIVE = ['strlen', 'strtolower', 'strtoupper', 'trim', 'ltrim', 'rtrim', 'htmlspecialchars', 'urlencode', 'md5', 'strip_tags'];
    private const CASTS = ['integer' => '(int)', 'boolean' => '(bool)', 'double' => '(float)', 'binary' => '(string)'];

    /** @var list<Finding> */
    private array $findings = [];
    private string $namespace = '';

    /** @var array<string, string> */
    private array $imports = [];

    /** @var array<string, true> */
    private array $declared = [];
    private int $depth = 0;
    private readonly Standard $printer;

    /**
     * Creates the visitor.
     *
     * @param string $source the source code, used to inspect token positions
     * @param string $file the name used in findings
     * @param array<string, Rule> $active the rules to apply, by identifier
     */
    public function __construct(
        private readonly string $source,
        private readonly string $file,
        private readonly array $active,
    ) {
        $this->printer = new Standard();
    }

    /**
     * Returns the findings collected so far.
     *
     * @return list<Finding> the findings
     */
    public function findings(): array
    {
        return $this->findings;
    }

    /**
     * Checks one node against the rules.
     *
     * @param Node $node the visited node
     *
     * @throws ScannerException when the tree is deeper than the limit
     */
    public function enterNode(Node $node): null
    {
        ++$this->depth;
        if ($this->depth > self::MAX_DEPTH) {
            throw new ScannerException(sprintf('syntax tree is deeper than %d levels', self::MAX_DEPTH), 'too_deep');
        }
        if ($node instanceof Stmt\Namespace_) {
            $this->namespace = null === $node->name ? '' : $node->name->toLowerString();
            $this->imports = [];
        } elseif ($node instanceof Stmt\Use_) {
            $this->collectImports($node->type, $node->uses, '');
        } elseif ($node instanceof Stmt\GroupUse) {
            $this->collectImports($node->type, $node->uses, sprintf('%s\\', $node->prefix->toLowerString()));
        } elseif ($node instanceof Stmt\Function_) {
            $this->declared[sprintf('%s\\%s', $this->namespace, $node->name->toLowerString())] = true;
        } elseif ($node instanceof Expr\FuncCall) {
            $this->handleFuncCall($node);
        } elseif ($node instanceof Stmt\Class_) {
            $this->handleClass($node);
        } elseif ($node instanceof Node\Param) {
            $this->handleParam($node);
        } elseif ($node instanceof Node\Scalar\InterpolatedString) {
            $this->handleInterpolated($node);
        } elseif ($node instanceof Expr\ConstFetch) {
            $this->handleConst($node);
        } elseif ($node instanceof Expr\ShellExec) {
            $this->report('backtick-operator', $node, 'the backtick operator is deprecated', 'shell_exec()');
        } elseif ($node instanceof Expr\Cast) {
            $this->handleCast($node);
        } elseif ($node instanceof Expr\ArrayDimFetch) {
            if (self::isNull($node->dim)) {
                $this->report('null-array-offset', $node, 'null as an array offset is deprecated', "''");
            }
        } elseif ($node instanceof Node\ArrayItem) {
            if (self::isNull($node->key)) {
                $this->report('null-array-offset', $node, 'null as an array key is deprecated', "''");
            }
        } elseif ($node instanceof Expr\MethodCall) {
            if ($node->name instanceof Identifier && 'setaccessible' === $node->name->toLowerString()) {
                $this->report('set-accessible', $node, 'setAccessible() has no effect since PHP 8.1 when called on a reflection object', 'remove the call', true);
            }
        }

        return null;
    }

    /**
     * Leaves one node.
     *
     * @param Node $node the left node
     */
    public function leaveNode(Node $node): null
    {
        --$this->depth;

        return null;
    }

    /**
     * @param array<Node\UseItem> $uses
     */
    private function collectImports(int $type, array $uses, string $prefix): void
    {
        foreach ($uses as $use) {
            $effective = Stmt\Use_::TYPE_UNKNOWN !== $type ? $type : $use->type;
            if (Stmt\Use_::TYPE_FUNCTION === $effective) {
                $this->imports[$use->getAlias()->toLowerString()] = sprintf('%s%s', $prefix, $use->name->toLowerString());
            }
        }
    }

    private function globalFunction(Name $name): ?string
    {
        $lower = $name->toLowerString();
        if ($name->isFullyQualified()) {
            return str_contains($lower, '\\') ? null : $lower;
        }
        if ($name->isQualified()) {
            return null;
        }
        if (isset($this->imports[$lower])) {
            return str_contains($this->imports[$lower], '\\') ? null : $this->imports[$lower];
        }
        if ('' !== $this->namespace && isset($this->declared[sprintf('%s\\%s', $this->namespace, $lower)])) {
            return null;
        }

        return $lower;
    }

    private function report(string $ruleId, Node $node, string $message, ?string $suggestion = null, bool $possible = false): void
    {
        $rule = $this->active[$ruleId] ?? null;
        if (null === $rule) {
            return;
        }
        $this->findings[] = new Finding(
            $ruleId,
            $this->file,
            max(1, $node->getStartLine()),
            $rule->severity,
            $possible ? Finding::POSSIBLE : Finding::CERTAIN,
            $rule->version,
            $message,
            $suggestion,
            $rule->url,
        );
    }

    private static function isNull(?Node $node): bool
    {
        return $node instanceof Expr\ConstFetch && 'null' === $node->name->toLowerString();
    }

    private function firstArg(Expr\FuncCall $call): ?Expr
    {
        $arg = $call->args[0] ?? null;
        if ($arg instanceof Arg && !$arg->unpack && null === $arg->name) {
            return $arg->value;
        }

        return null;
    }

    private function handleFuncCall(Expr\FuncCall $call): void
    {
        if (!$call->name instanceof Name) {
            return;
        }
        $fn = $this->globalFunction($call->name);
        if (null === $fn) {
            return;
        }
        if ('utf8_encode' === $fn || 'utf8_decode' === $fn) {
            $arg = $this->firstArg($call);
            $expr = null !== $arg && 1 === count($call->args) ? $this->printer->prettyPrintExpr($arg) : '$string';
            [$to, $from] = 'utf8_encode' === $fn ? ['UTF-8', 'ISO-8859-1'] : ['ISO-8859-1', 'UTF-8'];
            $this->report('utf8-functions', $call, sprintf('%s() is deprecated', $fn), sprintf("mb_convert_encoding(%s, '%s', '%s')", $expr, $to, $from));
        } elseif ('get_class' === $fn || 'get_parent_class' === $fn) {
            if ([] === $call->args) {
                $this->report('get-class-without-args', $call, sprintf('%s() without arguments is deprecated', $fn), 'get_class' === $fn ? 'self::class' : 'parent::class');
            }
        } elseif ('assert_options' === $fn) {
            $this->report('assert-options', $call, 'assert_options() is deprecated', 'configure assertions with ini_set()');
        } elseif ('trigger_error' === $fn || 'user_error' === $fn) {
            $level = $call->args[1] ?? null;
            if ($level instanceof Arg && $level->value instanceof Expr\ConstFetch && 'e_user_error' === $level->value->name->toLowerString()) {
                $this->report('user-error-level', $call, 'E_USER_ERROR is deprecated', 'throw an exception');
            }
        } elseif ('lcg_value' === $fn) {
            $this->report('lcg-value', $call, 'lcg_value() is deprecated', '(new \\Random\\Randomizer())->getFloat(0.0, 1.0)');
        } elseif (in_array($fn, self::MYSQLI, true)) {
            $this->report('mysqli-deprecated-functions', $call, sprintf('%s() is deprecated', $fn));
        } elseif (in_array($fn, self::NO_OP_CLOSE, true)) {
            $this->report('no-op-close-functions', $call, sprintf('%s() no longer does anything', $fn), 'remove the call; unset the variable to release the handle');
        } elseif (str_starts_with($fn, 'imap_') || str_starts_with($fn, 'oci_') || str_starts_with($fn, 'pspell_')) {
            $this->report('pecl-extensions', $call, sprintf('%s() belongs to an extension that moved to PECL in PHP 8.4', $fn));
        } elseif (in_array($fn, self::NULL_SENSITIVE, true)) {
            $this->handleNullArgument($call, $fn);
        }
    }

    private function handleNullArgument(Expr\FuncCall $call, string $fn): void
    {
        $arg = $this->firstArg($call);
        if (null === $arg) {
            return;
        }
        $suggestion = 1 === count($call->args) ? sprintf('%s((string) %s)', $fn, $this->printer->prettyPrintExpr($arg)) : null;
        if (self::isNull($arg)) {
            $this->report('null-to-internal-param', $call, sprintf('passing null to %s() is deprecated', $fn), $suggestion);
        } elseif ($arg instanceof Expr\Variable || $arg instanceof Expr\PropertyFetch || $arg instanceof Expr\ArrayDimFetch || $arg instanceof Expr\StaticPropertyFetch || $arg instanceof Expr\MethodCall || $arg instanceof Expr\StaticCall) {
            $this->report('null-to-internal-param', $call, sprintf('the argument of %s() may be null, which is deprecated', $fn), $suggestion, true);
        }
    }

    private function handleClass(Stmt\Class_ $class): void
    {
        if (null !== $class->extends || $this->allowsDynamicProperties($class)) {
            return;
        }
        $declared = [];
        $traits = false;
        $methods = [];
        foreach ($class->stmts as $stmt) {
            if ($stmt instanceof Stmt\Property) {
                foreach ($stmt->props as $prop) {
                    $declared[$prop->name->toString()] = true;
                }
            } elseif ($stmt instanceof Stmt\TraitUse) {
                $traits = true;
            } elseif ($stmt instanceof Stmt\ClassMethod) {
                $lower = $stmt->name->toLowerString();
                if ('__set' === $lower) {
                    return;
                }
                if ('__construct' === $lower) {
                    foreach ($stmt->params as $param) {
                        if ($param->isPromoted() && $param->var instanceof Expr\Variable && is_string($param->var->name)) {
                            $declared[$param->var->name] = true;
                        }
                    }
                }
                $methods[] = $stmt;
            }
        }
        $collector = new ThisWriteCollector();
        $traverser = new NodeTraverser($collector);
        foreach ($methods as $method) {
            $traverser->traverse($method->stmts ?? []);
        }
        $seen = [];
        foreach ($collector->writes() as $fetch) {
            if (!$fetch->name instanceof Identifier) {
                continue;
            }
            $name = $fetch->name->toString();
            if (isset($declared[$name]) || isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $shown = Text::excerpt($name, 80);
            $this->report('dynamic-property', $fetch, sprintf('property $%s is not declared in the class', $shown), sprintf('public mixed $%s;', $shown), $traits);
        }
    }

    private function allowsDynamicProperties(Stmt\Class_ $class): bool
    {
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                if ('allowdynamicproperties' === $attr->name->toLowerString()) {
                    return true;
                }
            }
        }

        return false;
    }

    private function handleParam(Node\Param $param): void
    {
        $type = $param->type;
        if (null === $type || !self::isNull($param->default) || $type instanceof Node\NullableType) {
            return;
        }
        if ($type instanceof Identifier && in_array($type->toLowerString(), ['mixed', 'null'], true)) {
            return;
        }
        if ($type instanceof Node\UnionType) {
            foreach ($type->types as $member) {
                if (($member instanceof Identifier || $member instanceof Name) && 'null' === $member->toLowerString()) {
                    return;
                }
            }
        }
        $var = $param->var;
        if (!$var instanceof Expr\Variable || !is_string($var->name)) {
            return;
        }
        $text = $type instanceof Identifier || $type instanceof Name ? sprintf('?%s', self::typeText($type)) : sprintf('%s|null', self::typeText($type));
        $suggestion = sprintf('%s %s$%s = null', $text, $param->byRef ? '&' : '', $var->name);
        $this->report('implicit-nullable', $param, 'a typed parameter with a null default is implicitly nullable', $suggestion);
    }

    private static function typeText(Node $type): string
    {
        if ($type instanceof Identifier) {
            return $type->toString();
        }
        if ($type instanceof Name) {
            return $type->toCodeString();
        }
        if ($type instanceof Node\UnionType) {
            return implode('|', array_map(self::typeText(...), $type->types));
        }
        if ($type instanceof Node\IntersectionType) {
            return sprintf('(%s)', implode('&', array_map(self::typeText(...), $type->types)));
        }
        if ($type instanceof Node\NullableType) {
            return sprintf('?%s', self::typeText($type->type));
        }

        return '';
    }

    private function handleInterpolated(Node\Scalar\InterpolatedString $string): void
    {
        foreach ($string->parts as $part) {
            if (!$part instanceof Expr) {
                continue;
            }
            $pos = $part->getStartFilePos();
            if ($pos >= 0 && '${' === substr($this->source, $pos, 2)) {
                $this->report('dollar-brace-interpolation', $part, 'the "${...}" interpolation syntax is deprecated', sprintf('{%s}', $this->printer->prettyPrintExpr($part)));
            }
        }
    }

    private function handleConst(Expr\ConstFetch $const): void
    {
        if ($const->name->isQualified()) {
            return;
        }
        $lower = $const->name->toLowerString();
        if ('e_strict' === $lower) {
            $this->report('e-strict-constant', $const, 'E_STRICT is deprecated');
        } elseif ('mt_rand_php' === $lower) {
            $this->report('mt-rand-php', $const, 'MT_RAND_PHP is deprecated', 'MT_RAND_MT19937');
        }
    }

    private function handleCast(Expr\Cast $cast): void
    {
        $pos = $cast->getStartFilePos();
        if ($pos < 0 || 1 !== preg_match('/\G\(\s*(integer|boolean|double|binary)\s*\)/i', $this->source, $m, 0, $pos)) {
            return;
        }
        $key = strtolower($m[1]);
        $this->report('non-canonical-cast', $cast, sprintf('the (%s) cast is deprecated', $key), self::CASTS[$key] ?? null);
    }
}
