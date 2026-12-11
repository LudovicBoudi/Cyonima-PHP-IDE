<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class ClassDecl extends Node
{
    /**
     * @param list<PropertyDecl> $properties
     * @param list<MethodDecl> $methods
     * @param list<ClassConstantDecl> $constants
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $parentName,
        public readonly array $interfaces,
        public readonly bool $isAbstract,
        public readonly array $properties,
        public readonly array $methods,
        public readonly array $constants,
        int $line,
        public readonly bool $isFinal = false,
        public readonly array $traits = [],
        public readonly array $traitAdaptations = [],
        public readonly bool $isReadonly = false,
    ) {
        parent::__construct($line);
    }
}
