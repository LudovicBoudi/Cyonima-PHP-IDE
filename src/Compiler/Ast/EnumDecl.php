<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class EnumDecl extends Node
{
    /** @param list<EnumCaseDecl> $cases */
    public function __construct(
        public readonly string $name,
        public readonly array $cases,
        int $line,
        public readonly ?string $backingType = null,
    ) {
        parent::__construct($line);
    }
}
