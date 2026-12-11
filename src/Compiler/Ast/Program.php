<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class Program extends Node
{
    /**
     * @param list<FunctionDecl> $functions
     * @param list<ClassDecl> $classes
     * @param list<InterfaceDecl> $interfaces
     * @param list<Stmt> $statements
     * @param array<string, array{type: string, value: mixed}> $constants
     * @param list<TraitDecl> $traits
     * @param list<EnumDecl> $enums
     */
    public function __construct(
        public readonly array $functions,
        public readonly array $classes,
        public readonly array $interfaces,
        public readonly array $statements,
        int $line = 1,
        public readonly array $constants = [],
        public readonly array $traits = [],
        public readonly array $enums = [],
    ) {
        parent::__construct($line);
    }
}
