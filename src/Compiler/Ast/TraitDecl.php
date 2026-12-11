<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class TraitDecl extends Node
{
    /**
     * @param list<PropertyDecl> $properties
     * @param list<MethodDecl> $methods
     * @param list<ClassConstantDecl> $constants
     * @param list<string> $traits
     */
    public function __construct(
        public readonly string $name,
        public readonly array $properties,
        public readonly array $methods,
        public readonly array $constants,
        int $line,
        public readonly array $traits = [],
        public readonly array $traitAdaptations = [],
    ) {
        parent::__construct($line);
    }
}
