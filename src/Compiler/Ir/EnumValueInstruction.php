<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class EnumValueInstruction extends Instruction
{
    public function __construct(
        public readonly string $enumType,
        public readonly Operand $value,
        public readonly Operand $result,
    ) {
    }
}
