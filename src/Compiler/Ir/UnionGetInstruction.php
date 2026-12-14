<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class UnionGetInstruction extends Instruction
{
    public function __construct(
        public readonly Operand $value,
        public readonly string $memberType,
        public readonly TemporaryOperand $result,
    ) {
    }
}
