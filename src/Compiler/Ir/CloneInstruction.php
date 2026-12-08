<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class CloneInstruction extends Instruction
{
    public function __construct(
        public readonly Operand $value,
        public readonly string $className,
        public readonly TemporaryOperand $result,
    ) {
    }
}
