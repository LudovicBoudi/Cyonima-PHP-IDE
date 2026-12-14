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
