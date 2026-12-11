<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class NewExpr extends Expr
{
    /** @param list<Expr> $arguments */
    /** @var list<null|string> */
    public array $argumentNames = [];

    public function __construct(
        public readonly string $className,
        public array $arguments,
        int $line,
    ) {
        parent::__construct($line);
    }
}
