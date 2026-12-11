<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class EnumCaseDecl extends Node
{
    public function __construct(
        public readonly string $name,
        int $line,
        public readonly ?string $valueType = null,
        public readonly mixed $value = null,
    ) {
        parent::__construct($line);
    }
}
