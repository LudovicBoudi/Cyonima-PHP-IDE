<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Corbeille des formulaires du concepteur.
 *
 * Chaque suppression déplace le JSON, la classe de base et la sous-classe
 * utilisateur dans `.cyonima/trash/forms/<id>/`, avec un fichier `entry.json`.
 */
final class FormTrash
{
    private string $directory;

    public function __construct(private readonly string $root)
    {
        $this->directory = rtrim($root, '/') . '/.cyonima/trash/forms';
    }

    /** @return null|array<string, mixed> */
    public function trash(string $name, string $className): ?array
    {
        $slug = FormDocument::slug($name);
        $id = date('YmdHis') . '-' . $slug . '-' . bin2hex(random_bytes(3));
        $directory = $this->directory . '/' . $id;

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return null;
        }

        $sources = [
            'json' => $this->root . '/.cyonima/forms/' . $slug . '.form.json',
            'php' => $this->root . '/src/Forms/' . $className . '.php',
            'base' => $this->root . '/src/Forms/' . $className . 'Base.php',
        ];
        $files = [];
        $moved = [];

        foreach ($sources as $key => $source) {
            if (!is_file($source)) {
                continue;
            }

            $target = $directory . '/' . basename($source);
            if (!@rename($source, $target)) {
                foreach ($moved as [$movedSource, $movedTarget]) {
                    @rename($movedTarget, $movedSource);
                }
                $this->removeDirectory($directory);
                return null;
            }

            $moved[] = [$source, $target];
            $files[$key] = basename($source);
        }

        $entry = [
            'id' => $id,
            'name' => $name,
            'slug' => $slug,
            'className' => $className,
            'deletedAt' => date(DATE_ATOM),
            'files' => $files,
        ];

        $json = json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($directory . '/entry.json', $json . "\n") === false) {
            foreach ($moved as [$movedSource, $movedTarget]) {
                @rename($movedTarget, $movedSource);
            }
            $this->removeDirectory($directory);
            return null;
        }

        return $entry;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }

        $entries = [];
        foreach (glob($this->directory . '/*/entry.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data)
                || !is_string($data['id'] ?? null)
                || !is_string($data['name'] ?? null)
                || !is_string($data['slug'] ?? null)
                || !is_string($data['className'] ?? null)
            ) {
                continue;
            }

            $data['deletedAt'] = is_string($data['deletedAt'] ?? null)
                ? $data['deletedAt']
                : '';
            $data['files'] = is_array($data['files'] ?? null) ? $data['files'] : [];
            $data['path'] = dirname($file);
            $entries[] = $data;
        }

        usort(
            $entries,
            static fn (array $a, array $b): int => strcmp(
                (string) ($b['deletedAt'] ?? ''),
                (string) ($a['deletedAt'] ?? ''),
            ),
        );

        return $entries;
    }

    /** @return array{ok: bool, message: string, name?: string} */
    public function restore(string $id): array
    {
        if ($id === '' || basename($id) !== $id) {
            return ['ok' => false, 'message' => 'Entrée de corbeille invalide.'];
        }

        $directory = $this->directory . '/' . $id;
        $metadataPath = $directory . '/entry.json';
        if (!is_file($metadataPath)) {
            return ['ok' => false, 'message' => 'Entrée de corbeille introuvable.'];
        }

        $data = json_decode((string) file_get_contents($metadataPath), true);
        if (!is_array($data)
            || !is_string($data['name'] ?? null)
            || !is_string($data['slug'] ?? null)
            || !is_string($data['className'] ?? null)
        ) {
            return ['ok' => false, 'message' => 'Entrée de corbeille corrompue.'];
        }

        $files = is_array($data['files'] ?? null) ? $data['files'] : [];
        if ($files === []) {
            return ['ok' => false, 'message' => 'Aucun fichier à restaurer.'];
        }

        $targets = [
            'json' => $this->root . '/.cyonima/forms/' . $data['slug'] . '.form.json',
            'php' => $this->root . '/src/Forms/' . $data['className'] . '.php',
            'base' => $this->root . '/src/Forms/' . $data['className'] . 'Base.php',
        ];

        foreach ($files as $key => $basename) {
            if (isset($targets[$key]) && is_file($targets[$key])) {
                return [
                    'ok' => false,
                    'message' => 'Un formulaire ou une classe porte déjà ce nom : ' . $data['name'],
                ];
            }
        }

        $moved = [];
        foreach ($files as $key => $basename) {
            if (!isset($targets[$key])) {
                continue;
            }

            $source = $directory . '/' . basename((string) $basename);
            if (!is_file($source)) {
                continue;
            }

            $directoryName = dirname($targets[$key]);
            if (!is_dir($directoryName)
                && !mkdir($directoryName, 0775, true)
                && !is_dir($directoryName)
            ) {
                $this->rollback($moved);
                return ['ok' => false, 'message' => 'Dossier de restauration impossible à créer.'];
            }

            if (!@rename($source, $targets[$key])) {
                $this->rollback($moved);
                return ['ok' => false, 'message' => 'Restauration impossible.'];
            }

            $moved[] = [$targets[$key], $source];
        }

        @unlink($metadataPath);
        @rmdir($directory);

        return [
            'ok' => true,
            'message' => 'Formulaire restauré : ' . $data['name'],
            'name' => $data['name'],
        ];
    }

    /** @param list<array{0: string, 1: string}> $moved */
    private function rollback(array $moved): void
    {
        foreach (array_reverse($moved) as [$target, $source]) {
            @rename($target, $source);
        }
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory . '/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($directory);
    }
}
