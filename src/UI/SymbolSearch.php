<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Runtime\QuickOpenMatcher;
use Cyonima\Runtime\SymbolIndex;

/**
 * Recherche de symboles (Ctrl+T) : classes, interfaces, traits, énumérations,
 * fonctions et méthodes du projet, via le même popover que Ctrl+P.
 */
final class SymbolSearch
{
    private readonly string $root;

    /** @var list<string> */
    private readonly array $roots;

    /** @var list<SymbolIndex> */
    private readonly array $indexes;

    private QuickPick $pick;

    /** @var list<array{name: string, shortName: string, kind: string, path: string, line: int, display: string}> */
    private array $symbols = [];

    /** @var array<string, array{name: string, shortName: string, kind: string, path: string, line: int, display: string}> */
    private array $byLabel = [];

    /** @var \Closure(string, int): void */
    private \Closure $onOpen;

    /** @param string|list<string> $root */
    public function __construct(AdwWindow|Window $window, string|array $root, callable $onOpen)
    {
        $roots = [];

        foreach (is_array($root) ? $root : [$root] as $candidate) {
            $path = realpath($candidate) ?: $candidate;

            if ($path !== '' && !in_array($path, $roots, true)) {
                $roots[] = $path;
            }
        }

        if ($roots === []) {
            $roots[] = is_array($root) ? (string) ($root[0] ?? '.') : $root;
        }

        $this->roots = $roots;
        $this->root = $roots[0];
        $this->indexes = array_map(
            static fn (string $path): SymbolIndex => new SymbolIndex($path),
            $this->roots,
        );
        $this->onOpen = $onOpen(...);

        $this->pick = new QuickPick(
            $window,
            'Rechercher un symbole…',
            static fn (array $labels, string $query): array
                => QuickOpenMatcher::matchLabels($labels, $query),
            function (array $item): void {
                $symbol = $this->byLabel[$item['label']] ?? null;

                if ($symbol !== null) {
                    ($this->onOpen)($symbol['path'], $symbol['line']);
                }
            },
        );

        $this->refresh();
    }

    public function refresh(): static
    {
        $this->symbols = [];
        $multiple = count($this->roots) > 1;

        foreach ($this->indexes as $rootIndex => $index) {
            $root = $this->roots[$rootIndex];
            $prefix = $multiple ? basename($root) . '/' : '';

            foreach ($index->refresh() as $symbol) {
                $relative = $symbol['path'];
                $symbol['path'] = $multiple
                    ? rtrim($root, '/') . '/' . $relative
                    : $relative;
                $symbol['display'] = $prefix . $relative;
                $this->symbols[] = $symbol;
            }
        }

        $this->byLabel = [];
        $items = [];
        $seen = [];

        foreach ($this->symbols as $symbol) {
            $label = $symbol['name'] . ' · ' . SymbolIndex::kindLabel($symbol['kind']);

            if (isset($seen[$label])) {
                $label .= ' :' . $symbol['line'];
            }

            if (isset($seen[$label])) {
                $label .= ' · ' . $symbol['display'];
            }

            $seen[$label] = true;
            $this->byLabel[$label] = $symbol;
            $items[] = [
                'label' => $label,
                'detail' => $symbol['display'] . ':' . $symbol['line'],
            ];
        }

        $this->pick->setItems($items);

        return $this;
    }

    public function present(): void
    {
        $this->refresh();
        $this->pick->present($this->items());
    }

    public function dismiss(): void
    {
        $this->pick->dismiss();
    }

    public function visible(): bool
    {
        return $this->pick->visible();
    }

    public function setQuery(string $query): static
    {
        $this->pick->setQuery($query);
        return $this;
    }

    public function filter(): int
    {
        return $this->pick->filter();
    }

    public function count(): int
    {
        return $this->pick->count();
    }

    /** @return list<string> */
    public function labels(): array
    {
        return $this->pick->labels();
    }

    /** @return list<array{name: string, shortName: string, kind: string, path: string, line: int, display: string}> */
    public function symbols(): array
    {
        return $this->symbols;
    }

    /** @return list<string> */
    public function roots(): array
    {
        return $this->roots;
    }

    public function invalidate(string $path): static
    {
        foreach ($this->indexes as $index) {
            $index->invalidate($path);
        }

        return $this;
    }

    public function cachedFileCount(): int
    {
        $count = 0;

        foreach ($this->indexes as $index) {
            $count += $index->stats()['files'];
        }

        return $count;
    }

    public function move(int $delta): void
    {
        $this->pick->move($delta);
    }

    public function chooseCurrent(): int
    {
        return $this->pick->chooseCurrent();
    }

    public function choose(int $index): int
    {
        return $this->pick->choose($index);
    }

    /** @return list<array{label: string, detail: string}> */
    private function items(): array
    {
        $items = [];

        foreach ($this->byLabel as $label => $symbol) {
            $items[] = [
                'label' => $label,
                'detail' => $symbol['display'] . ':' . $symbol['line'],
            ];
        }

        return $items;
    }
}
