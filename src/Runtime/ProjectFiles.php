<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Opérations de fichiers de l’explorateur : création, renommage et suppression.
 *
 * Les chemins sont limités à un nom simple dans un répertoire existant ; les
 * séparateurs et les noms réservés sont refusés.
 */
final class ProjectFiles
{
    public static function validateName(string $name): ?string
    {
        $name = trim($name);

        if ($name === '') {
            return 'Le nom est vide';
        }

        if ($name === '.' || $name === '..') {
            return 'Nom réservé : ' . $name;
        }

        if (str_contains($name, '/') || str_contains($name, '\\')) {
            return 'Le nom ne peut pas contenir de séparateur';
        }

        if (str_contains($name, "\0") || preg_match('/[\x00-\x1f]/', $name) === 1) {
            return 'Le nom contient un caractère interdit';
        }

        return null;
    }

    /**
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function createFile(
        string $directory,
        string $name,
        string $contents = '',
    ): array {
        $path = self::targetPath($directory, $name);

        if (isset($path['error'])) {
            return ['ok' => false, 'error' => $path['error']];
        }

        if (file_exists($path['path'])) {
            return ['ok' => false, 'error' => 'Le fichier existe déjà'];
        }

        if (@file_put_contents($path['path'], $contents) === false) {
            return ['ok' => false, 'error' => 'Écriture impossible'];
        }

        return ['ok' => true, 'path' => $path['path']];
    }

    /**
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function createDirectory(string $directory, string $name): array
    {
        $path = self::targetPath($directory, $name);

        if (isset($path['error'])) {
            return ['ok' => false, 'error' => $path['error']];
        }

        if (file_exists($path['path'])) {
            return ['ok' => false, 'error' => 'L’entrée existe déjà'];
        }

        if (!@mkdir($path['path'], 0775)) {
            return ['ok' => false, 'error' => 'Création du dossier impossible'];
        }

        return ['ok' => true, 'path' => $path['path']];
    }

    /**
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function rename(string $path, string $newName): array
    {
        if (!file_exists($path)) {
            return ['ok' => false, 'error' => 'Fichier introuvable'];
        }

        $target = self::targetPath(dirname($path), $newName);

        if (isset($target['error'])) {
            return ['ok' => false, 'error' => $target['error']];
        }

        if ($target['path'] === $path) {
            return ['ok' => true, 'path' => $path];
        }

        if (file_exists($target['path'])) {
            return ['ok' => false, 'error' => 'La destination existe déjà'];
        }

        if (!@rename($path, $target['path'])) {
            return ['ok' => false, 'error' => 'Renommage impossible'];
        }

        return ['ok' => true, 'path' => $target['path']];
    }

    /**
     * Duplique un fichier ou un dossier dans le même répertoire avec un nom
     * « -copie », « -copie-2 », etc.
     *
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function duplicate(string $path): array
    {
        if (!file_exists($path)) {
            return ['ok' => false, 'error' => 'Entrée introuvable'];
        }

        $isDirectory = is_dir($path);
        $directory = dirname($path);
        $base = basename($path);
        $target = null;

        if ($isDirectory) {
            $stem = $base;
            $extension = '';
        } else {
            $extension = pathinfo($base, PATHINFO_EXTENSION);
            $stem = $extension === ''
                ? $base
                : substr($base, 0, -strlen($extension) - 1);
            $extension = $extension === '' ? '' : '.' . $extension;
        }

        for ($attempt = 1; $attempt <= 999; $attempt++) {
            $suffix = $attempt === 1 ? '-copie' : '-copie-' . $attempt;
            $candidate = $directory . '/' . $stem . $suffix . $extension;

            if (!file_exists($candidate)) {
                $target = $candidate;
                break;
            }
        }

        if ($target === null) {
            return ['ok' => false, 'error' => 'Aucun nom de copie disponible'];
        }

        $ok = $isDirectory
            ? self::copyDirectory($path, $target)
            : @copy($path, $target);

        if (!$ok) {
            return ['ok' => false, 'error' => 'Duplication impossible'];
        }

        return ['ok' => true, 'path' => $target];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function deleteDirectory(string $path): array
    {
        if (!is_dir($path)) {
            return ['ok' => false, 'error' => 'Dossier introuvable'];
        }

        if (!@rmdir($path)) {
            return ['ok' => false, 'error' => 'Dossier non vide ou suppression impossible'];
        }

        return ['ok' => true];
    }

    private static function copyDirectory(string $source, string $target): bool
    {
        if (!@mkdir($target, 0775)) {
            return false;
        }

        $entries = @scandir($source);

        if ($entries === false) {
            return false;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $from = $source . '/' . $entry;
            $to = $target . '/' . $entry;
            $ok = is_dir($from) ? self::copyDirectory($from, $to) : @copy($from, $to);

            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * Copie une entrée dans un dossier cible en conservant son nom (ou un nom
     * explicite).
     *
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function copyTo(
        string $source,
        string $directory,
        ?string $name = null,
    ): array {
        if (!file_exists($source)) {
            return ['ok' => false, 'error' => 'Entrée introuvable'];
        }

        if (!is_dir($directory)) {
            return ['ok' => false, 'error' => 'Dossier cible introuvable'];
        }

        $target = self::destinationPath($source, $directory, $name);

        if (isset($target['error'])) {
            return ['ok' => false, 'error' => $target['error']];
        }

        $path = $target['path'];

        if (is_dir($source)) {
            if (str_starts_with(rtrim($path, '/') . '/', rtrim($source, '/') . '/')) {
                return ['ok' => false, 'error' => 'Impossible de copier un dossier dans lui-même'];
            }

            if (file_exists($path)) {
                return ['ok' => false, 'error' => 'La destination existe déjà'];
            }

            if (!self::copyDirectory($source, $path)) {
                return ['ok' => false, 'error' => 'Copie impossible'];
            }

            return ['ok' => true, 'path' => $path];
        }

        if (file_exists($path)) {
            return ['ok' => false, 'error' => 'La destination existe déjà'];
        }

        if (!@copy($source, $path)) {
            return ['ok' => false, 'error' => 'Copie impossible'];
        }

        return ['ok' => true, 'path' => $path];
    }

    /**
     * Déplace une entrée dans un dossier cible.
     *
     * @return array{ok: bool, path?: string, error?: string}
     */
    public static function move(
        string $source,
        string $directory,
        ?string $name = null,
    ): array {
        if (!file_exists($source)) {
            return ['ok' => false, 'error' => 'Entrée introuvable'];
        }

        if (!is_dir($directory)) {
            return ['ok' => false, 'error' => 'Dossier cible introuvable'];
        }

        $target = self::destinationPath($source, $directory, $name);

        if (isset($target['error'])) {
            return ['ok' => false, 'error' => $target['error']];
        }

        $path = $target['path'];

        if (is_dir($source)
            && str_starts_with(rtrim($path, '/') . '/', rtrim($source, '/') . '/')) {
            return ['ok' => false, 'error' => 'Impossible de déplacer un dossier dans lui-même'];
        }

        if ($path === $source) {
            return ['ok' => true, 'path' => $path];
        }

        if (file_exists($path)) {
            return ['ok' => false, 'error' => 'La destination existe déjà'];
        }

        if (!@rename($source, $path)) {
            return ['ok' => false, 'error' => 'Déplacement impossible'];
        }

        return ['ok' => true, 'path' => $path];
    }

    /**
     * @return array{path: string}|array{error: string}
     */
    private static function destinationPath(
        string $source,
        string $directory,
        ?string $name,
    ): array {
        $name ??= basename($source);
        $error = self::validateName($name);

        if ($error !== null) {
            return ['error' => $error];
        }

        return ['path' => rtrim($directory, '/') . '/' . trim($name)];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function deleteFile(string $path): array
    {
        if (!is_file($path)) {
            return ['ok' => false, 'error' => 'Fichier introuvable'];
        }

        if (!@unlink($path)) {
            return ['ok' => false, 'error' => 'Suppression impossible'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{path: string}|array{error: string}
     */
    private static function targetPath(string $directory, string $name): array
    {
        $error = self::validateName($name);

        if ($error !== null) {
            return ['error' => $error];
        }

        if (!is_dir($directory)) {
            return ['error' => 'Dossier introuvable'];
        }

        return ['path' => rtrim($directory, '/') . '/' . trim($name)];
    }
}
