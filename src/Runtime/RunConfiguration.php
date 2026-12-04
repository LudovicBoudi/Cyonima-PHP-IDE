<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use InvalidArgumentException;
use RuntimeException;

/**
 * Configurations d’exécution d’un projet.
 *
 * Fichier `.cyonima/run.json`. Une configuration décrit :
 *  - le type (`php` interprété ou `native` compilé) ;
 *  - le fichier d’entrée, les arguments, le répertoire de travail ;
 *  - les variables d’environnement (`KEY=VALUE`, séparées par `;` ou retours) ;
 *  - les modules natifs et le format de packaging éventuel.
 */
final class RunConfiguration
{
    public const FILE = '.cyonima/run.json';

    public const TYPES = ['php', 'native'];

    public const MODULES = [
        'sqlite',
        'fs',
        'math',
        'talib',
        'ops',
        'audio',
        'gamepad',
        'gl',
        'curl',
        'ssh2',
    ];

    public const PACKAGES = ['none', 'appimage', 'flatpak'];

    private string $root;

    /** @var list<array<string, mixed>> */
    private array $configurations = [];

    private ?string $active = null;

    public function __construct(string $root)
    {
        $this->root = rtrim(realpath($root) ?: $root, '/');
    }

    public static function load(string $root): self
    {
        $run = new self($root);
        $path = $run->path();

        if (!is_file($path) || !is_readable($path)) {
            $run->configurations = [$run->defaultConfiguration()];
            $run->active = (string) $run->configurations[0]['name'];
            return $run;
        }

        $json = @file_get_contents($path);
        $data = $json === false ? null : json_decode($json, true);

        if (!is_array($data)) {
            $run->configurations = [$run->defaultConfiguration()];
            $run->active = (string) $run->configurations[0]['name'];
            return $run;
        }

        foreach ((array) ($data['configurations'] ?? []) as $configuration) {
            if (!is_array($configuration)) {
                continue;
            }

            try {
                $run->configurations[] = self::sanitize($configuration);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        if ($run->configurations === []) {
            $run->configurations = [$run->defaultConfiguration()];
        }

        $active = $data['active'] ?? null;

        if (is_string($active) && $run->find($active) !== null) {
            $run->active = $active;
        } else {
            $run->active = (string) $run->configurations[0]['name'];
        }

        return $run;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function path(): string
    {
        return $this->root . '/' . self::FILE;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->configurations;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(
            static fn (array $configuration): string => (string) $configuration['name'],
            $this->configurations,
        );
    }

    /** @return null|array<string, mixed> */
    public function find(string $name): ?array
    {
        foreach ($this->configurations as $configuration) {
            if ($configuration['name'] === $name) {
                return $configuration;
            }
        }

        return null;
    }

    /** @return null|array<string, mixed> */
    public function active(): ?array
    {
        if ($this->active === null) {
            return $this->configurations[0] ?? null;
        }

        return $this->find($this->active);
    }

    public function activeName(): ?string
    {
        $active = $this->active();

        return $active === null ? null : (string) $active['name'];
    }

    public function setActive(string $name): bool
    {
        if ($this->find($name) === null) {
            return false;
        }

        $this->active = $name;

        return true;
    }

    /** @param array<string, mixed> $changes */
    public function add(string $name, array $changes = []): ?array
    {
        $name = trim($name);

        if ($name === '' || $this->find($name) !== null) {
            return null;
        }

        try {
            $configuration = self::sanitize(array_merge([
                'name' => $name,
                'type' => 'php',
                'entry' => $this->defaultEntry(),
                'arguments' => '',
                'workingDirectory' => '',
                'environment' => '',
                'modules' => [],
                'package' => 'none',
            ], $changes, ['name' => $name]));
        } catch (InvalidArgumentException) {
            return null;
        }

        $this->configurations[] = $configuration;

        if ($this->active === null) {
            $this->active = $name;
        }

        return $configuration;
    }

    /** @param array<string, mixed> $changes */
    public function update(string $name, array $changes): ?array
    {
        foreach ($this->configurations as $index => $configuration) {
            if ($configuration['name'] !== $name) {
                continue;
            }

            $changes['name'] = $changes['name'] ?? $name;
            $newName = trim((string) $changes['name']);

            if ($newName === '' || ($newName !== $name && $this->find($newName) !== null)) {
                return null;
            }

            try {
                $updated = self::sanitize(array_merge($configuration, $changes));
            } catch (InvalidArgumentException) {
                return null;
            }

            $this->configurations[$index] = $updated;

            if ($this->active === $name) {
                $this->active = (string) $updated['name'];
            }

            return $updated;
        }

        return null;
    }

    public function remove(string $name): bool
    {
        foreach ($this->configurations as $index => $configuration) {
            if ($configuration['name'] !== $name) {
                continue;
            }

            if (count($this->configurations) === 1) {
                return false;
            }

            array_splice($this->configurations, $index, 1);

            if ($this->active === $name) {
                $this->active = (string) $this->configurations[0]['name'];
            }

            return true;
        }

        return false;
    }

    public function duplicate(string $name, string $copyName): ?array
    {
        $configuration = $this->find($name);

        if ($configuration === null) {
            return null;
        }

        return $this->add($copyName, $configuration);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'version' => 1,
            'active' => $this->active,
            'configurations' => array_values($this->configurations),
        ];
    }

    /** @return array{ok: bool, message: string, path: string} */
    public function save(): array
    {
        $path = $this->path();
        $directory = dirname($path);

        if (!is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)
        ) {
            return [
                'ok' => false,
                'message' => 'Dossier de configuration inaccessible : ' . $directory,
                'path' => $path,
            ];
        }

        $json = json_encode(
            $this->toArray(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false) {
            return ['ok' => false, 'message' => 'Encodage impossible', 'path' => $path];
        }

        $temporary = $path . '.tmp.' . getmypid();

        if (file_put_contents($temporary, $json . "\n") === false) {
            return ['ok' => false, 'message' => 'Écriture impossible', 'path' => $path];
        }

        if (!@rename($temporary, $path)) {
            @unlink($temporary);
            return ['ok' => false, 'message' => 'Renommage impossible', 'path' => $path];
        }

        return ['ok' => true, 'message' => 'Exécutions enregistrées', 'path' => $path];
    }

    /**
     * Variables d’environnement analysées depuis la chaîne brute.
     *
     * @return array<string, string>
     */
    public function environment(): array
    {
        $active = $this->active();
        $raw = $active === null ? '' : (string) ($active['environment'] ?? '');

        return self::parseEnvironment($raw);
    }

    /** @return array<string, string> */
    public static function parseEnvironment(string $raw): array
    {
        $pairs = [];

        foreach (preg_split('/[;\n\r]+/', $raw) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            $pairs[$key] = trim($value);
        }

        return $pairs;
    }

    public function entryPath(): ?string
    {
        $active = $this->active();

        if ($active === null) {
            return null;
        }

        return $this->root . '/' . $active['entry'];
    }

    /** @param array<string, mixed> $data */
    /** @return array<string, mixed> */
    private static function sanitize(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('nom d’exécution vide');
        }

        $type = (string) ($data['type'] ?? 'php');

        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('type d’exécution inconnu : ' . $type);
        }

        $entry = self::normalizePath((string) ($data['entry'] ?? 'src/main.php'));
        $workingDirectory = trim((string) ($data['workingDirectory'] ?? ''));
        $modules = [];

        foreach ((array) ($data['modules'] ?? []) as $module) {
            $module = trim((string) $module);

            if (in_array($module, self::MODULES, true) && !in_array($module, $modules, true)) {
                $modules[] = $module;
            }
        }

        $package = (string) ($data['package'] ?? 'none');

        if (!in_array($package, self::PACKAGES, true)) {
            $package = 'none';
        }

        return [
            'name' => $name,
            'type' => $type,
            'entry' => $entry,
            'arguments' => trim((string) ($data['arguments'] ?? '')),
            'workingDirectory' => $workingDirectory,
            'environment' => trim((string) ($data['environment'] ?? '')),
            'modules' => $modules,
            'package' => $package,
        ];
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '..')) {
            return 'src/main.php';
        }

        return ltrim($path, './');
    }

    /** @return array<string, mixed> */
    private function defaultConfiguration(): array
    {
        $manifest = ProjectFactory::manifest($this->root);
        $name = is_string($manifest['name'] ?? null) && $manifest['name'] !== ''
            ? (string) $manifest['name']
            : basename($this->root);

        return self::sanitize([
            'name' => $name,
            'type' => 'php',
            'entry' => $this->defaultEntry(),
            'arguments' => '',
            'workingDirectory' => '',
            'environment' => '',
            'modules' => [],
            'package' => 'none',
        ]);
    }

    private function defaultEntry(): string
    {
        $manifest = ProjectFactory::manifest($this->root);
        $entry = $manifest['entry'] ?? null;

        return is_string($entry) && $entry !== '' ? self::normalizePath($entry) : 'src/main.php';
    }
}
