<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class EnumFromInstruction extends Instruction
{
    public function __construct(
        public readonly string $enumType,
        public readonly Operand $value,
        public readonly Operand $result,
        public readonly bool $tryFrom = false,
    ) {
    }
}
