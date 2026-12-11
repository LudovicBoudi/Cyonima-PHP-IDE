<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class TernaryExpr extends Expr
{
    public function __construct(
        public readonly Expr $condition,
        public readonly ?Expr $then,
        public readonly Expr $otherwise,
        int $line,
    ) {
        parent::__construct($line);
    }
}
