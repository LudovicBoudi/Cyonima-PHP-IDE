<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Index de recherche plein texte d'un projet.
 *
 * Les fichiers sont lus une fois puis conservés en mémoire. L'index est
 * rafraîchi de façon incrémentale : un fichier n'est relu que si sa taille ou
 * sa date de modification change. Aucun fichier d'index n'est écrit sur disque.
 */
final class ProjectSearchIndex
{
    /** @var array<string, array{mtime: int, size: int, lines: list<string>}> */
    private array $cache = [];

    private string $root;

    private int $lastScanned = 0;

    private int $lineCount = 0;

    public function __construct(string $root)
    {
        $this->root = realpath($root) ?: $root;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * @param array{caseSensitive?: bool, wholeWord?: bool, regex?: bool} $options
     *
     * @return list<array{path: string, line: int, column: int, text: string}>
     *
     * @throws \InvalidArgumentException quand l'expression régulière est invalide
     */
    public function search(string $query, int $limit = 200, array $options = []): array
    {
        $query = trim($query);

        if ($query === '' || $limit <= 0) {
            return [];
        }

        $pattern = ProjectSearch::pattern($query, $options, true);

        if ($pattern === null) {
            return [];
        }

        $this->refresh();
        $results = [];

        foreach ($this->cache as $path => $entry) {
            $relative = $this->relativePath($path);

            foreach ($entry['lines'] as $index => $line) {
                if (preg_match($pattern, $line, $match, PREG_OFFSET_CAPTURE) !== 1) {
                    continue;
                }

                $text = trim($line);

                if (strlen($text) > ProjectSearch::MAX_LINE_LENGTH) {
                    $text = substr($text, 0, ProjectSearch::MAX_LINE_LENGTH - 3) . '...';
                }

                $results[] = [
                    'path' => $relative,
                    'line' => $index + 1,
                    'column' => $match[0][1] + 1,
                    'text' => $text,
                ];

                if (count($results) >= $limit) {
                    return $results;
                }
            }
        }

        return $results;
    }

    public function refresh(): void
    {
        clearstatcache(true);

        $files = ProjectSearch::files($this->root);
        $present = array_fill_keys($files, true);

        foreach (array_keys($this->cache) as $cached) {
            if (!isset($present[$cached])) {
                unset($this->cache[$cached]);
            }
        }

        $this->lastScanned = 0;
        $this->lineCount = 0;

        foreach ($files as $file) {
            $mtime = @filemtime($file);
            $size = @filesize($file);

            if ($mtime === false || $size === false) {
                unset($this->cache[$file]);
                continue;
            }

            $cached = $this->cache[$file] ?? null;

            if ($cached === null || $cached['mtime'] !== $mtime || $cached['size'] !== $size) {
                $content = @file_get_contents($file);

                if ($content === false || str_contains($content, "\0")) {
                    unset($this->cache[$file]);
                    continue;
                }

                $this->cache[$file] = [
                    'mtime' => $mtime,
                    'size' => $size,
                    'lines' => preg_split('/\r\n|\r|\n/', $content) ?: [],
                ];
                $this->lastScanned++;
            }

            $this->lineCount += count($this->cache[$file]['lines']);
        }
    }

    public function invalidate(?string $path = null): void
    {
        if ($path === null) {
            $this->cache = [];
            return;
        }

        $absolute = realpath($path) ?: $path;
        unset($this->cache[$absolute]);
    }

    /** @return array{files: int, lines: int, scanned: int} */
    public function stats(): array
    {
        return [
            'files' => count($this->cache),
            'lines' => $this->lineCount,
            'scanned' => $this->lastScanned,
        ];
    }

    private function relativePath(string $path): string
    {
        return str_starts_with($path, $this->root . DIRECTORY_SEPARATOR)
            ? substr($path, strlen($this->root) + 1)
            : $path;
    }
}
