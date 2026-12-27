<?php

declare(strict_types=1);

namespace Trysac\PhpUpgradeScanner\Internal;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects the writes to a property of $this in method bodies, without entering nested classes.
 *
 * @internal
 */
final class ThisWriteCollector extends NodeVisitorAbstract
{
    /** @var list<Expr\PropertyFetch> */
    private array $writes = [];

    /**
     * Records the property write of one node, if any.
     *
     * @param Node $node the visited node
     */
    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Stmt\Class_) {
            return NodeTraverser::DONT_TRAVERSE_CHILDREN;
        }
        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignRef || $node instanceof Expr\AssignOp) {
            $target = $node->var;
            if ($target instanceof Expr\PropertyFetch && $target->var instanceof Expr\Variable && 'this' === $target->var->name) {
                $this->writes[] = $target;
            }
        }

        return null;
    }

    /**
     * Returns the collected writes.
     *
     * @return list<Expr\PropertyFetch> the property fetches that are assignment targets
     */
    public function writes(): array
    {
        return $this->writes;
    }
}
