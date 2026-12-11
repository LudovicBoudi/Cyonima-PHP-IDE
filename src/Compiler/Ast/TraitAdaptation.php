<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class TraitAdaptation extends Node
{
    /**
     * @param list<string> $targets
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $trait,
        public readonly string $method,
        int $line,
        public readonly array $targets = [],
        public readonly ?string $alias = null,
    ) {
        parent::__construct($line);
    }
}
