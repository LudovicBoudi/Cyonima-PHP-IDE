<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class NullCoalesceExpr extends Expr
{
    public function __construct(
        public readonly Expr $left,
        public readonly Expr $right,
        int $line,
    ) {
        parent::__construct($line);
    }
}
