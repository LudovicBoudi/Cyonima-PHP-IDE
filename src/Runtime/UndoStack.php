<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Pile d'annulation/rétablissement générique.
 *
 * Les états sont comparés avec une comparaison stricte : les snapshots sont
 * donc de préférence des tableaux scalaires (sérialisation d'un document).
 */
final class UndoStack
{
    /** @var list<mixed> */
    private array $past = [];

    /** @var list<mixed> */
    private array $future = [];

    public function __construct(
        private mixed $current = null,
        private readonly int $limit = 50,
    ) {
    }

    public function current(): mixed
    {
        return $this->current;
    }

    public function commit(mixed $state): bool
    {
        if ($state === $this->current) {
            return false;
        }

        $this->past[] = $this->current;
        if (count($this->past) > $this->limit) {
            array_shift($this->past);
        }

        $this->current = $state;
        $this->future = [];

        return true;
    }

    public function reset(mixed $state): void
    {
        $this->current = $state;
        $this->past = [];
        $this->future = [];
    }

    public function undo(): mixed
    {
        if ($this->past === []) {
            return null;
        }

        $this->future[] = $this->current;
        $this->current = array_pop($this->past);

        return $this->current;
    }

    public function redo(): mixed
    {
        if ($this->future === []) {
            return null;
        }

        $this->past[] = $this->current;
        $this->current = array_pop($this->future);

        return $this->current;
    }

    public function canUndo(): bool
    {
        return $this->past !== [];
    }

    public function canRedo(): bool
    {
        return $this->future !== [];
    }

    public function undoCount(): int
    {
        return count($this->past);
    }

    public function redoCount(): int
    {
        return count($this->future);
    }
}
