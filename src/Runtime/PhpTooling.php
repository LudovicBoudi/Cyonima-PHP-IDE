<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Détection des outils PHP disponibles pour un projet.
 *
 * Privilégie `vendor/bin` puis le `PATH`. Ne lance rien : retourne des
 * commandes prêtes pour `Process`.
 */
final class PhpTooling
{
    private string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim(realpath($root) ?: $root, '/');
    }

    /** @return list<string> */
    public function lintCommand(string $path): array
    {
        return [PHP_BINARY, '-l', $path];
    }

    /** @return null|array{name: string, path: string} */
    public function formatter(): ?array
    {
        foreach (['pint', 'php-cs-fixer'] as $name) {
            $path = $this->tool($name);

            if ($path !== null) {
                return ['name' => $name, 'path' => $path];
            }
        }

        return null;
    }

    /** @return null|array{name: string, path: string} */
    public function analyser(): ?array
    {
        foreach (['phpstan', 'psalm'] as $name) {
            $path = $this->tool($name);

            if ($path !== null) {
                return ['name' => $name, 'path' => $path];
            }
        }

        return null;
    }

    /** @return null|list<string> */
    public function formatCommand(string $path): ?array
    {
        $formatter = $this->formatter();

        if ($formatter === null) {
            return null;
        }

        return match ($formatter['name']) {
            'pint' => [$formatter['path'], '--quiet', $path],
            'php-cs-fixer' => [
                $formatter['path'],
                'fix',
                $path,
                '--quiet',
                '--using-cache=no',
            ],
            default => null,
        };
    }

    /** @return null|list<string> */
    public function analyseCommand(): ?array
    {
        $analyser = $this->analyser();

        if ($analyser === null) {
            return null;
        }

        return match ($analyser['name']) {
            'phpstan' => [
                $analyser['path'],
                'analyse',
                '--no-progress',
                '--error-format=raw',
                '--memory-limit=1G',
            ],
            'psalm' => [
                $analyser['path'],
                '--no-progress',
                '--output-format=compact',
            ],
            default => null,
        };
    }

    public function tool(string $name): ?string
    {
        $local = $this->root . '/vendor/bin/' . $name;

        if (is_file($local) && is_executable($local)) {
            return $local;
        }

        $found = trim((string) shell_exec(
            'command -v ' . escapeshellarg($name) . ' 2>/dev/null',
        ));

        return $found !== '' ? $found : null;
    }
}
