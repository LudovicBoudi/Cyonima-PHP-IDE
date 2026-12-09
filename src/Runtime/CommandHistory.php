<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Historique des commandes exécutées depuis la palette.
 *
 * Stocké en JSON, dédoublonné, du plus récent au plus ancien, limité.
 */
final class CommandHistory
{
    public const LIMIT = 10;

    private string $file;

    private int $limit;

    public function __construct(?string $file = null, int $limit = self::LIMIT)
    {
        $this->file = $file ?? Config::file('command-history.json');
        $this->limit = max(1, min(50, $limit));
    }

    public function file(): string
    {
        return $this->file;
    }

    /** @return list<string> */
    public function labels(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->file), true);

        if (!is_array($data)) {
            return [];
        }

        $labels = [];

        foreach ($data as $label) {
            if (is_string($label) && trim($label) !== '') {
                $labels[] = $label;
            }
        }

        return array_values(array_unique(array_slice($labels, 0, $this->limit)));
    }

    public function add(string $label): void
    {
        $label = trim($label);

        if ($label === '') {
            return;
        }

        $labels = array_values(array_filter(
            $this->labels(),
            static fn (string $entry): bool => $entry !== $label,
        ));
        array_unshift($labels, $label);
        $this->write(array_slice($labels, 0, $this->limit));
    }

    public function clear(): void
    {
        @unlink($this->file);
    }

    /** @param list<string> $labels */
    private function write(array $labels): void
    {
        $directory = dirname($this->file);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }

        $encoded = json_encode($labels, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (is_string($encoded)) {
            @file_put_contents($this->file, $encoded . "\n", LOCK_EX);
        }
    }
}
