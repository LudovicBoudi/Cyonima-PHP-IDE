<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class DestructureAssignExpr extends Expr
{
    /**
     * @param list<array{key: null|Literal, variable: null|VariableExpr, default: null|Expr}> $entries
     */
    public function __construct(
        public readonly array $entries,
        public readonly Expr $value,
        int $line,
    ) {
        parent::__construct($line);
    }
}
