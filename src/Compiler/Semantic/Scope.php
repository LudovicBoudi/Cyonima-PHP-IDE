<?php

declare(strict_types=1);

namespace Cyonima\Compiler\Semantic;

final class Scope
{
    /** @var array<string, string> Types de stockage déclarés. */
    public array $variables = [];

    /** @var array<string, string> Types de flux après rétrécissement. */
    private array $narrowed = [];

    /** @param array<string, string> $initial */
    public function __construct(array $initial = [])
    {
        $this->variables = $initial;
        $this->narrowed = $initial;
    }

    public function copy(): self
    {
        $scope = new self($this->variables);
        $scope->narrowed = $this->narrowed;

        return $scope;
    }

    public function has(string $name): bool
    {
        return isset($this->variables[$name]);
    }

    public function typeOf(string $name): ?string
    {
        return $this->narrowed[$name] ?? $this->variables[$name] ?? null;
    }

    public function declaredTypeOf(string $name): ?string
    {
        return $this->variables[$name] ?? null;
    }

    /**
     * Déclare une variable, ou met à jour son type de flux pour une variable
     * déjà déclarée sans changer son type de stockage.
     */
    public function define(string $name, string $type): void
    {
        if (!isset($this->variables[$name])) {
            $this->variables[$name] = $type;
            $this->narrowed[$name] = $type;

            return;
        }

        if (str_contains($this->variables[$name], '|')) {
            $this->narrowed[$name] = $type;

            return;
        }

        $this->variables[$name] = $type;
        $this->narrowed[$name] = $type;
    }

    public function defineNarrowed(string $name, string $type): void
    {
        if (isset($this->variables[$name])) {
            $this->narrowed[$name] = $type;
        }
    }

    public function adoptNarrowing(self $other): void
    {
        foreach ($other->narrowed as $name => $type) {
            if (isset($this->variables[$name])) {
                $this->narrowed[$name] = $type;
            }
        }
    }

    public function adoptDeclarations(self $other): void
    {
        foreach ($other->variables as $name => $type) {
            if (!isset($this->variables[$name])) {
                $this->variables[$name] = $type;
                $this->narrowed[$name] = $type;
                continue;
            }

            if (str_contains($this->variables[$name], '|')) {
                continue;
            }

            if ($this->variables[$name] === 'array'
                && str_starts_with($type, 'array<')) {
                $this->variables[$name] = $type;
                $this->narrowed[$name] = $type;
            }
        }
    }
}
