<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class Param extends Node
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        int $line,
        public readonly bool $byRef = false,
        public readonly bool $hasDefault = false,
        public readonly mixed $defaultValue = null,
        public readonly ?string $defaultType = null,
    ) {
        parent::__construct($line);
    }
}
