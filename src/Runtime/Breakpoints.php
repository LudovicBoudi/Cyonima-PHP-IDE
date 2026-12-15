<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Points d’arrêt Xdebug par fichier et par ligne (base 1, comme DBGp).
 */
final class Breakpoints
{
    /** @var array<string, array<int, bool>> */
    private array $files = [];

    public function toggle(string $path, int $line): bool
    {
        $path = self::normalize($path);
        $line = max(1, $line);

        if (isset($this->files[$path][$line])) {
            unset($this->files[$path][$line]);

            if ($this->files[$path] === []) {
                unset($this->files[$path]);
            }

            return false;
        }

        $this->files[$path][$line] = true;

        return true;
    }

    public function enable(string $path, int $line): bool
    {
        $path = self::normalize($path);
        $line = max(1, $line);

        if (isset($this->files[$path][$line])) {
            return false;
        }

        $this->files[$path][$line] = true;

        return true;
    }

    public function disable(string $path, int $line): bool
    {
        $path = self::normalize($path);
        $line = max(1, $line);

        if (!isset($this->files[$path][$line])) {
            return false;
        }

        unset($this->files[$path][$line]);

        if ($this->files[$path] === []) {
            unset($this->files[$path]);
        }

        return true;
    }

    public function isEnabled(string $path, int $line): bool
    {
        return isset($this->files[self::normalize($path)][max(1, $line)]);
    }

    /** @return list<int> lignes triées */
    public function lines(string $path): array
    {
        $lines = array_keys($this->files[self::normalize($path)] ?? []);
        sort($lines);

        return $lines;
    }

    /** @return array<string, list<int>> */
    public function all(): array
    {
        $all = [];

        foreach ($this->files as $path => $lines) {
            $numbers = array_keys($lines);
            sort($numbers);
            $all[$path] = $numbers;
        }

        ksort($all);

        return $all;
    }

    public function count(): int
    {
        $count = 0;

        foreach ($this->files as $lines) {
            $count += count($lines);
        }

        return $count;
    }

    public function clearFile(string $path): int
    {
        $path = self::normalize($path);
        $count = count($this->files[$path] ?? []);
        unset($this->files[$path]);

        return $count;
    }

    public function clear(): void
    {
        $this->files = [];
    }

    private static function normalize(string $path): string
    {
        return realpath($path) ?: $path;
    }
}
