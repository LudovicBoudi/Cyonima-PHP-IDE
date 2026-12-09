<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Fichiers récents de l’IDE.
 *
 * Stockés en JSON, dédoublonnés, du plus récent au plus ancien, limités.
 * Les chemins disparus sont filtrés à la lecture.
 */
final class RecentFiles
{
    public const LIMIT = 15;

    private string $file;
    private int $limit;

    public function __construct(?string $file = null, int $limit = self::LIMIT)
    {
        $this->file = $file ?? Config::file('recent-files.json');
        $this->limit = max(1, min(50, $limit));
    }

    public function file(): string
    {
        return $this->file;
    }

    /** @return list<string> */
    public function all(): array
    {
        $paths = [];

        foreach ($this->read() as $path) {
            if (is_file($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    public function add(string $path): void
    {
        $path = realpath($path) ?: $path;

        if (!is_file($path)) {
            return;
        }

        $paths = array_values(array_filter(
            $this->read(),
            static fn (string $candidate): bool => $candidate !== $path,
        ));
        array_unshift($paths, $path);
        $this->write(array_slice($paths, 0, $this->limit));
    }

    public function remove(string $path): void
    {
        $path = realpath($path) ?: $path;
        $this->write(array_values(array_filter(
            $this->read(),
            static fn (string $candidate): bool => $candidate !== $path,
        )));
    }

    public function clear(): void
    {
        @unlink($this->file);
    }

    /** @return list<string> */
    private function read(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->file), true);

        if (!is_array($data)) {
            return [];
        }

        $paths = [];

        foreach ($data as $path) {
            if (is_string($path) && trim($path) !== '') {
                $paths[] = $path;
            }
        }

        return array_values(array_unique(array_slice($paths, 0, $this->limit)));
    }

    /** @param list<string> $paths */
    private function write(array $paths): void
    {
        $directory = dirname($this->file);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return;
        }

        $encoded = json_encode($paths, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (!is_string($encoded)) {
            return;
        }

        $temporary = $this->file . '.tmp';

        if (file_put_contents($temporary, $encoded . "\n", LOCK_EX) === false) {
            return;
        }

        @rename($temporary, $this->file);
    }
}
