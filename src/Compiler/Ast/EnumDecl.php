<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class EnumDecl extends Node
{
    /**
     * @param list<EnumCaseDecl> $cases
     * @param list<MethodDecl> $methods
     * @param list<ClassConstantDecl> $constants
     * @param list<string> $traits
     */
    public function __construct(
        public readonly string $name,
        public readonly array $cases,
        int $line,
        public readonly ?string $backingType = null,
        public readonly array $methods = [],
        public readonly array $constants = [],
        public readonly array $traits = [],
        public readonly array $traitAdaptations = [],
        public readonly array $interfaces = [],
    ) {
        parent::__construct($line);
    }
}
