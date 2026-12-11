<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class PropertyDecl extends Node
{
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly bool $isStatic,
        int $line,
        public readonly string $visibility = 'public',
        public readonly bool $hasDefault = false,
        public readonly mixed $defaultValue = null,
        public readonly ?string $defaultType = null,
        public readonly bool $isReadonly = false,
    ) {
        parent::__construct($line);
    }
}
