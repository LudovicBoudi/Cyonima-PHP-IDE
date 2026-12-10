<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Ast;

final class CatchClause extends Node
{
    /** @var list<string> */
    public readonly array $types;

    /** Premier type, conservé pour les usages à type unique. */
    public readonly string $type;

    /** @param list<string>|string $types */
    public function __construct(
        array|string $types,
        public readonly string $variable,
        public readonly Block $body,
        int $line,
    ) {
        $this->types = is_array($types) ? array_values($types) : [$types];
        $this->type = $this->types[0] ?? 'string';
        parent::__construct($line);
    }
}
