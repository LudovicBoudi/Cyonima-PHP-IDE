<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class InstanceofExpr extends Expr
{
    public ?string $resolvedClass = null;

    public ?bool $constantResult = null;

    public function __construct(
        public readonly Expr $value,
        public readonly string $className,
        int $line,
    ) {
        parent::__construct($line);
    }
}
