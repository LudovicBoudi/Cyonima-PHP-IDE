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
    public const SORT_DATE = 'date';

    public const SORT_NAME = 'name';

    public const SORT_ASC = 'asc';

    public const SORT_DESC = 'desc';

    public const RETENTION_DAYS = 30;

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
    public function search(
        string $query,
        string $sort = self::SORT_DATE,
        string $direction = '',
    ): array {
        $query = trim($query);
        if ($query === '') {
            return $this->all($sort, $direction);
        }

        return array_values(array_filter(
            $this->all($sort, $direction),
            static function (array $entry) use ($query): bool {
                foreach (['name', 'slug', 'className', 'deletedAt'] as $key) {
                    $value = $entry[$key] ?? null;
                    if (is_string($value) && stripos($value, $query) !== false) {
                        return true;
                    }
                }

                return false;
            },
        ));
    }

    /** @return list<array<string, mixed>> */
    public function all(string $sort = self::SORT_DATE, string $direction = ''): array
    {
        $direction = $direction === self::SORT_ASC || $direction === self::SORT_DESC
            ? $direction
            : ($sort === self::SORT_NAME ? self::SORT_ASC : self::SORT_DESC);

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

        usort($entries, static function (array $a, array $b) use ($sort, $direction): int {
            $byName = strcasecmp(
                (string) ($a['name'] ?? ''),
                (string) ($b['name'] ?? ''),
            );
            $byDate = strcmp(
                (string) ($a['deletedAt'] ?? ''),
                (string) ($b['deletedAt'] ?? ''),
            );

            if ($sort === self::SORT_NAME) {
                $primary = $direction === self::SORT_DESC ? -$byName : $byName;
                return $primary !== 0 ? $primary : -$byDate;
            }

            $primary = $direction === self::SORT_ASC ? $byDate : -$byDate;
            return $primary !== 0 ? $primary : $byName;
        });

        return $entries;
    }

    /** @return null|array<string, mixed> */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $entry) {
            if (($entry['id'] ?? null) === $id) {
                return $entry;
            }
        }

        return null;
    }

    /** @return array{ok: bool, message: string, name?: string, renamed?: bool, conflict?: bool} */
    public function restore(string $id, ?string $newName = null, bool $autoRename = true): array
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

        $targetName = trim($newName ?? $data['name']);
        if ($targetName === '') {
            return ['ok' => false, 'message' => 'Le nom de restauration est requis.'];
        }

        $targetSlug = FormDocument::slug($targetName);
        $targetClass = (new FormDocument($targetName))->className();
        $targets = [
            'json' => $this->root . '/.cyonima/forms/' . $targetSlug . '.form.json',
            'php' => $this->root . '/src/Forms/' . $targetClass . '.php',
            'base' => $this->root . '/src/Forms/' . $targetClass . 'Base.php',
        ];

        foreach ($files as $key => $basename) {
            if (isset($targets[$key]) && is_file($targets[$key])) {
                if ($newName === null && $autoRename) {
                    $fallback = FormDocument::uniqueFormName(
                        $this->root,
                        $data['name'] . '-restaure',
                    );
                    return $this->restore($id, $fallback);
                }

                return [
                    'ok' => false,
                    'message' => 'Un formulaire ou une classe porte déjà ce nom : ' . $targetName,
                    'conflict' => true,
                ];
            }
        }

        $written = [];
        foreach ($files as $key => $basename) {
            if (!isset($targets[$key])) {
                continue;
            }

            $source = $directory . '/' . basename((string) $basename);
            if (!is_file($source)) {
                continue;
            }

            $contents = file_get_contents($source);
            if ($contents === false) {
                $this->removeFiles($written);
                return ['ok' => false, 'message' => 'Lecture de la corbeille impossible.'];
            }

            if ($key === 'json') {
                $json = json_decode($contents, true);
                if (!is_array($json)) {
                    $this->removeFiles($written);
                    return ['ok' => false, 'message' => 'JSON de corbeille invalide.'];
                }

                $json['name'] = $targetName;
                $contents = json_encode(
                    $json,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                );
                if ($contents === false) {
                    $this->removeFiles($written);
                    return ['ok' => false, 'message' => 'Restauration du JSON impossible.'];
                }
                $contents .= "\n";
            } else {
                $contents = $this->renameClass(
                    $contents,
                    (string) $data['className'],
                    $targetClass,
                );
            }

            $targetDirectory = dirname($targets[$key]);
            if (!is_dir($targetDirectory)
                && !mkdir($targetDirectory, 0775, true)
                && !is_dir($targetDirectory)
            ) {
                $this->removeFiles($written);
                return ['ok' => false, 'message' => 'Dossier de restauration impossible à créer.'];
            }

            if (file_put_contents($targets[$key], $contents) === false) {
                $this->removeFiles($written);
                return ['ok' => false, 'message' => 'Restauration impossible.'];
            }

            $written[] = $targets[$key];
        }

        if ($written === []) {
            return ['ok' => false, 'message' => 'Aucun fichier à restaurer.'];
        }

        $this->removeDirectory($directory);

        return [
            'ok' => true,
            'message' => $targetName === $data['name']
                ? 'Formulaire restauré : ' . $targetName
                : 'Formulaire restauré sous un autre nom : ' . $targetName,
            'name' => $targetName,
            'renamed' => $targetName !== $data['name'],
        ];
    }

    /**
     * @param list<string> $ids
     * @return array{restored: int, failed: int}
     */
    public function restoreMany(array $ids): array
    {
        $restored = 0;
        $failed = 0;

        foreach (array_values(array_unique($ids)) as $id) {
            $result = $this->restore($id);
            if ($result['ok']) {
                $restored++;
            } else {
                $failed++;
            }
        }

        return ['restored' => $restored, 'failed' => $failed];
    }

    /** @return array{restored: int, failed: int} */
    public function restoreAll(): array
    {
        return $this->restoreMany(array_map(
            static fn (array $entry): string => (string) ($entry['id'] ?? ''),
            $this->all(),
        ));
    }

    public function purgeOlderThan(int $days = self::RETENTION_DAYS): int
    {
        if ($days <= 0 || !is_dir($this->directory)) {
            return 0;
        }

        $cutoff = time() - ($days * 86400);
        $count = 0;

        foreach ($this->all() as $entry) {
            $deletedAt = is_string($entry['deletedAt'] ?? null)
                ? strtotime($entry['deletedAt'])
                : false;
            if ($deletedAt === false || $deletedAt >= $cutoff) {
                continue;
            }

            $id = (string) ($entry['id'] ?? '');
            if ($id === '' || basename($id) !== $id) {
                continue;
            }

            $directory = $this->directory . '/' . $id;
            if (is_dir($directory)) {
                $this->removeDirectory($directory);
                $count++;
            }
        }

        return $count;
    }

    /** @param list<string> $ids */
    public function purgeMany(array $ids): int
    {
        $count = 0;

        foreach (array_values(array_unique($ids)) as $id) {
            $count += $this->purge($id);
        }

        return $count;
    }

    public function purge(?string $id = null): int
    {
        if ($id !== null) {
            if ($id === '' || basename($id) !== $id) {
                return 0;
            }

            $directory = $this->directory . '/' . $id;
            if (!is_dir($directory)) {
                return 0;
            }

            $this->removeDirectory($directory);
            return 1;
        }

        if (!is_dir($this->directory)) {
            return 0;
        }

        $count = 0;
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $this->removeDirectory($directory);
            $count++;
        }

        return $count;
    }

    private function renameClass(string $contents, string $oldClass, string $newClass): string
    {
        if ($oldClass === $newClass) {
            return $contents;
        }

        $contents = preg_replace(
            '/\b' . preg_quote($oldClass . 'Base', '/') . '\b/',
            $newClass . 'Base',
            $contents,
        ) ?? $contents;
        $contents = preg_replace(
            '/\b' . preg_quote($oldClass, '/') . '\b/',
            $newClass,
            $contents,
        ) ?? $contents;

        return $contents;
    }

    /** @param list<string> $files */
    private function removeFiles(array $files): void
    {
        foreach ($files as $file) {
            @unlink($file);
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
