<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ir;

final class ExceptionMatchInstruction extends Instruction
{
    public function __construct(
        public readonly ?string $classType,
        public readonly Operand $result,
        public readonly bool $interface = false,
        public readonly ?int $interfaceId = null,
    ) {
    }
}
