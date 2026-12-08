<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class ClassConstantExpr extends Expr
{
    public ?string $constantType = null;

    public mixed $constantValue = null;

    public function __construct(
        public readonly string $className,
        public readonly string $name,
        int $line,
    ) {
        parent::__construct($line);
    }
}
