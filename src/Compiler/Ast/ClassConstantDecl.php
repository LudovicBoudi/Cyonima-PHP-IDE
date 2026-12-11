<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class ClassConstantDecl extends Node
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly mixed $value,
        public readonly string $visibility,
        int $line,
        public readonly ?string $declaredType = null,
    ) {
        parent::__construct($line);
    }
}
