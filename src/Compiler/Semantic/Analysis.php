<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Semantic;

final class Analysis
{
    /**
     * @param array<string, FunctionInfo> $functions
     * @param array<string, ClassInfo> $classes
     * @param array<string, string> $mainVariables
     * @param array<string, array{type: string, value: mixed}> $constants
     * @param array<string, array{cases: array<string, int>, order: list<string>, line: int}> $enums
     */
    public function __construct(
        public readonly array $functions,
        public readonly array $classes,
        public readonly array $mainVariables,
        public readonly array $constants = [],
        public readonly array $enums = [],
    ) {
    }
}
