<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class CallableCallExpr extends Expr
{
    /** @param list<Expr> $arguments */
    /** @var list<null|string> */
    public array $argumentNames = [];

    public function __construct(
        public readonly VariableExpr $callee,
        public array $arguments,
        int $line,
    ) {
        parent::__construct($line);
    }
}
