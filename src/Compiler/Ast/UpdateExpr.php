<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class UpdateExpr extends Expr
{
    public function __construct(
        public readonly string $operator,
        public readonly bool $prefix,
        public readonly Expr $target,
        int $line,
    ) {
        parent::__construct($line);
    }
}
