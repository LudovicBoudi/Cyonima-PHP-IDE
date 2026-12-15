<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use RuntimeException;

/**
 * Session d’édition et sauvegardes de récupération d’un projet.
 *
 * Deux fichiers distincts :
 *  - `.cyonima/session.json` : onglets ouverts, onglet actif et curseurs ;
 *  - `.cyonima/recovery/<sha1>.json` : contenu non enregistré d’un fichier.
 *
 * Les écritures sont atomiques (fichier temporaire + rename) pour éviter un
 * JSON tronqué si le processus est interrompu.
 */
final class EditorSession
{
    private string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim(realpath($root) ?: $root, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function directory(): string
    {
        return $this->root . '/.cyonima';
    }

    public function sessionPath(): string
    {
        return $this->directory() . '/session.json';
    }

    public function recoveryDirectory(): string
    {
        return $this->directory() . '/recovery';
    }

    /**
     * Enregistre les onglets ouverts.
     *
     * @param array<string, array{content?: string, dirty?: bool, line?: int, character?: int}> $documents
     */
    public function save(array $documents, ?string $activePath): bool
    {
        $open = [];

        foreach ($documents as $path => $document) {
            $open[] = [
                'path' => (string) $path,
                'line' => max(0, (int) ($document['line'] ?? 0)),
                'character' => max(0, (int) ($document['character'] ?? 0)),
            ];
        }

        $payload = [
            'version' => 1,
            'updatedAt' => gmdate('c'),
            'active' => $activePath,
            'documents' => $open,
        ];

        return $this->writeJson($this->sessionPath(), $payload);
    }

    /**
     * @return array{
     *     active: null|string,
     *     documents: list<array{path: string, line: int, character: int}>
     * }
     */
    public function load(): array
    {
        $empty = ['active' => null, 'documents' => []];
        $data = $this->readJson($this->sessionPath());

        if ($data === null || !is_array($data['documents'] ?? null)) {
            return $empty;
        }

        $documents = [];

        foreach ($data['documents'] as $document) {
            if (!is_array($document) || !is_string($document['path'] ?? null)) {
                continue;
            }

            $documents[] = [
                'path' => $document['path'],
                'line' => max(0, (int) ($document['line'] ?? 0)),
                'character' => max(0, (int) ($document['character'] ?? 0)),
            ];
        }

        $active = $data['active'] ?? null;

        return [
            'active' => is_string($active) ? $active : null,
            'documents' => $documents,
        ];
    }

    /**
     * Chemins des documents marqués modifiés, dans l’ordre du tableau.
     *
     * @param array<string, array{dirty?: bool}> $documents
     * @return list<string>
     */
    public static function dirtyPaths(array $documents): array
    {
        $paths = [];

        foreach ($documents as $path => $document) {
            if (($document['dirty'] ?? false) === true) {
                $paths[] = (string) $path;
            }
        }

        return $paths;
    }

    public function clear(): bool
    {
        return !is_file($this->sessionPath()) || @unlink($this->sessionPath());
    }

    public function writeRecovery(string $path, string $content): bool
    {
        $payload = [
            'version' => 1,
            'path' => $path,
            'updatedAt' => gmdate('c'),
            'content' => $content,
        ];

        return $this->writeJson($this->recoveryPath($path), $payload);
    }

    /** @return null|array{path: string, content: string, updatedAt: string} */
    public function recovery(string $path): ?array
    {
        $data = $this->readJson($this->recoveryPath($path));

        if ($data === null
            || !is_string($data['path'] ?? null)
            || !is_string($data['content'] ?? null)
        ) {
            return null;
        }

        return [
            'path' => $data['path'],
            'content' => $data['content'],
            'updatedAt' => (string) ($data['updatedAt'] ?? ''),
        ];
    }

    /**
     * @return list<array{path: string, content: string, updatedAt: string, file: string}>
     */
    public function recoveries(): array
    {
        $directory = $this->recoveryDirectory();

        if (!is_dir($directory)) {
            return [];
        }

        $files = glob($directory . '/*.json');

        if ($files === false) {
            return [];
        }

        $recoveries = [];

        foreach ($files as $file) {
            $data = $this->readJson($file);

            if ($data === null
                || !is_string($data['path'] ?? null)
                || !is_string($data['content'] ?? null)
            ) {
                continue;
            }

            $recoveries[] = [
                'path' => $data['path'],
                'content' => $data['content'],
                'updatedAt' => (string) ($data['updatedAt'] ?? ''),
                'file' => $file,
            ];
        }

        usort(
            $recoveries,
            static fn (array $left, array $right): int =>
                strcmp($right['updatedAt'], $left['updatedAt']),
        );

        return $recoveries;
    }

    /**
     * Sauvegardes à restaurer, avec comparaison au contenu sur disque.
     *
     * @return list<array{
     *     path: string,
     *     content: string,
     *     updatedAt: string,
     *     file: string,
     *     exists: bool,
     *     changed: bool
     * }>
     */
    public function pendingRecoveries(): array
    {
        $pending = [];

        foreach ($this->recoveries() as $recovery) {
            $path = realpath($recovery['path']) ?: $recovery['path'];
            $exists = is_file($path);
            $disk = $exists ? @file_get_contents($path) : false;
            $changed = !$exists || $disk === false || $disk !== $recovery['content'];

            $pending[] = [
                'path' => $path,
                'content' => $recovery['content'],
                'updatedAt' => $recovery['updatedAt'],
                'file' => $recovery['file'],
                'exists' => $exists,
                'changed' => $changed,
            ];
        }

        return $pending;
    }

    public function removeRecovery(string $path): bool
    {
        $file = $this->recoveryPath($path);

        return !is_file($file) || @unlink($file);
    }

    public function clearRecoveries(): int
    {
        $removed = 0;

        foreach ($this->recoveries() as $recovery) {
            if (@unlink($recovery['file'])) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Supprime les sauvegardes plus anciennes que `$days` jours.
     */
    public function pruneRecoveries(int $days = 7): int
    {
        $threshold = time() - max(1, $days) * 86400;
        $removed = 0;

        foreach ($this->recoveries() as $recovery) {
            $timestamp = strtotime($recovery['updatedAt']);

            if ($timestamp === false || $timestamp >= $threshold) {
                continue;
            }

            if (@unlink($recovery['file'])) {
                $removed++;
            }
        }

        return $removed;
    }

    public function recoveryPath(string $path): string
    {
        return $this->recoveryDirectory() . '/' . sha1($path) . '.json';
    }

    /** @param array<string, mixed> $payload */
    private function writeJson(string $file, array $payload): bool
    {
        $directory = dirname($file);

        if (!is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)
        ) {
            throw new RuntimeException('Dossier de session inaccessible : ' . $directory);
        }

        $json = json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            return false;
        }

        $temporary = $file . '.tmp.' . getmypid();

        if (file_put_contents($temporary, $json . "\n") === false) {
            return false;
        }

        if (!@rename($temporary, $file)) {
            @unlink($temporary);
            return false;
        }

        return true;
    }

    /** @return null|array<string, mixed> */
    private function readJson(string $file): ?array
    {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }

        $json = @file_get_contents($file);

        if ($json === false) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }
}
