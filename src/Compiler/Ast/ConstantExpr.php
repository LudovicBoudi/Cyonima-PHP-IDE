<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class ConstantExpr extends Expr
{
    public ?string $constantType = null;

    public mixed $constantValue = null;

    public function __construct(
        public readonly string $name,
        int $line,
        public readonly ?string $fallback = null,
    ) {
        parent::__construct($line);
    }
}
