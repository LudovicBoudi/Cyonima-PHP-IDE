<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class MethodCallExpr extends Expr
{
    /** @param list<Expr> $arguments */
    /** @var list<null|string> */
    public array $argumentNames = [];

    public function __construct(
        public readonly Expr $object,
        public readonly string $method,
        public array $arguments,
        int $line,
        public readonly bool $nullsafe = false,
    ) {
        parent::__construct($line);
    }
}
