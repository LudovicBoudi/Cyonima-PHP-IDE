<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Liste des dossiers de projet approuvés pour exécuter du code.
 *
 * Fichier global `trusted-projects.json` dans le répertoire de configuration.
 * Un projet non approuvé ne peut pas lancer d’exécution, de compilation, de
 * débogage, de formatage ou d’analyse.
 */
final class ProjectTrust
{
    private string $file;

    public function __construct(?string $file = null)
    {
        $this->file = $file ?? Config::file('trusted-projects.json');
    }

    public function file(): string
    {
        return $this->file;
    }

    public function isTrusted(string $root): bool
    {
        $path = $this->canonical($root);
        $entries = $this->all();

        return isset($entries[$path]);
    }

    public function trust(string $root): bool
    {
        $path = $this->canonical($root);
        $entries = $this->all();
        $entries[$path] = gmdate('c');

        return $this->write($entries);
    }

    public function revoke(string $root): bool
    {
        $path = $this->canonical($root);
        $entries = $this->all();

        if (!isset($entries[$path])) {
            return false;
        }

        unset($entries[$path]);

        return $this->write($entries);
    }

    /** @return array<string, string> chemin canonique => date d’approbation */
    public function all(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $json = @file_get_contents($this->file);

        if ($json === false) {
            return [];
        }

        $data = json_decode($json, true);

        if (!is_array($data['trusted'] ?? null)) {
            return [];
        }

        $entries = [];

        foreach ($data['trusted'] as $path => $date) {
            if (is_string($path) && $path !== '') {
                $entries[$path] = is_string($date) ? $date : '';
            }
        }

        return $entries;
    }

    public function clear(): bool
    {
        if (!is_file($this->file)) {
            return true;
        }

        return @unlink($this->file);
    }

    /** @param array<string, string> $entries */
    private function write(array $entries): bool
    {
        $directory = dirname($this->file);

        if (!is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)
        ) {
            return false;
        }

        $json = json_encode(
            ['version' => 1, 'trusted' => $entries],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            return false;
        }

        $temporary = $this->file . '.tmp.' . getmypid();

        if (file_put_contents($temporary, $json . "\n") === false) {
            return false;
        }

        if (!@rename($temporary, $this->file)) {
            @unlink($temporary);
            return false;
        }

        return true;
    }

    private function canonical(string $root): string
    {
        return rtrim(realpath($root) ?: $root, '/');
    }
}
