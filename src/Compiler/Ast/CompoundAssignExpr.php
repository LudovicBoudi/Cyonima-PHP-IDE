<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class CompoundAssignExpr extends Expr
{
    public function __construct(
        public readonly string $operator,
        public readonly Expr $target,
        public readonly Expr $value,
        int $line,
    ) {
        parent::__construct($line);
    }
}
