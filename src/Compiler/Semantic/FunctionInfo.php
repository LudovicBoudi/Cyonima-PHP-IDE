<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Semantic;

final class FunctionInfo
{
    public bool $isAbstract = false;

    public bool $isStatic = false;

    public bool $isFinal = false;

    /** @var array<string, true> */
    public array $byRefParams = [];

    /** @var array<string, array{type: string, value: mixed}> */
    public array $paramDefaults = [];

    public int $requiredParams = 0;

    /** @var array<string, string> */
    public array $variables = [];

    /** @param array<string, string> $params */
    public function __construct(
        public readonly string $name,
        public readonly array $params,
        public readonly string $returnType,
    ) {
    }
}
