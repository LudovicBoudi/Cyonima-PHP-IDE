<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class ContinueStmt extends Stmt
{
    public function __construct(int $line)
    {
        parent::__construct($line);
    }
}
