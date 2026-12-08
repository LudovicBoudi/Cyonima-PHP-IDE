<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class InstanceofInstruction extends Instruction
{
    public function __construct(
        public readonly Operand $value,
        public readonly string $className,
        public readonly bool $interface,
        public readonly ?int $interfaceId,
        public readonly TemporaryOperand $result,
    ) {
    }
}
