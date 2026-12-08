<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class UnwrapNullableInstruction extends Instruction
{
    public function __construct(
        public readonly Operand $value,
        public readonly Operand $target,
    ) {
    }
}
