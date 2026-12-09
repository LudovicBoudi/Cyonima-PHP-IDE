<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class IncludeStmt extends Stmt
{
    public function __construct(
        public readonly string $path,
        public readonly bool $require,
        int $line,
    ) {
        parent::__construct($line);
    }
}
