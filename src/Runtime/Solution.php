<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Solution multi-projets : un fichier .cyonima/solution.json regroupe
 * plusieurs projets Cyonima et désigne éventuellement un projet par défaut.
 *
 * Les chemins sont stockés relativement à la racine de la solution et résolus
 * à la lecture. Aucun état global n'est conservé.
 */
final class Solution
{
    public const FILE = '.cyonima/solution.json';

    private string $file;

    private string $root;

    private string $name;

    /** @var list<array{path: string, name: string, default: bool}> */
    private array $projects = [];

    private function __construct(string $file)
    {
        $this->file = $file;
        $this->root = dirname($file, 2);
    }

    /**
     * Ouvre un fichier de solution ou un dossier contenant
     * `.cyonima/solution.json`.
     */
    public static function open(string $path): ?self
    {
        $file = self::locate($path);

        if ($file === null) {
            return null;
        }

        $raw = @file_get_contents($file);

        if ($raw === false) {
            return null;
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            return null;
        }

        $solution = new self(realpath($file) ?: $file);
        $solution->name = is_string($data['name'] ?? null) && trim($data['name']) !== ''
            ? trim($data['name'])
            : basename($solution->root);

        $projects = $data['projects'] ?? null;

        if (!is_array($projects)) {
            return null;
        }

        foreach ($projects as $entry) {
            if (!is_array($entry) || !is_string($entry['path'] ?? null)) {
                continue;
            }

            $relative = trim($entry['path']);

            if ($relative === '') {
                continue;
            }

            $solution->projects[] = [
                'path' => $relative,
                'name' => is_string($entry['name'] ?? null) && trim($entry['name']) !== ''
                    ? trim($entry['name'])
                    : basename($relative),
                'default' => ($entry['default'] ?? false) === true,
            ];
        }

        return $solution;
    }

    /** Cherche une solution dans un dossier, puis dans ses parents. */
    public static function discover(string $path): ?self
    {
        $path = realpath($path) ?: $path;

        if (is_file($path)) {
            $path = dirname($path);
        }

        while (true) {
            $solution = self::open($path);

            if ($solution !== null) {
                return $solution;
            }

            $parent = dirname($path);

            if ($parent === $path) {
                return null;
            }

            $path = $parent;
        }
    }

    /** Crée une solution vide dans un dossier. */
    public static function create(string $root, string $name): self
    {
        $root = realpath($root) ?: $root;
        $solution = new self(rtrim($root, '/') . '/' . self::FILE);
        $solution->name = trim($name) !== '' ? trim($name) : basename($root);
        $solution->save();

        return $solution;
    }

    public function file(): string
    {
        return $this->file;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function rename(string $name): static
    {
        $name = trim($name);

        if ($name !== '') {
            $this->name = $name;
        }

        return $this;
    }

    /**
     * @return list<array{path: string, name: string, default: bool, exists: bool}>
     */
    public function projects(): array
    {
        $projects = [];

        foreach ($this->projects as $project) {
            $projects[] = $project + ['exists' => is_dir($this->absolute($project['path']))];
        }

        return $projects;
    }

    public function add(string $path, ?string $name = null): static
    {
        $relative = $this->relative($path);

        if ($relative === '') {
            return $this;
        }

        foreach ($this->projects as $project) {
            if ($project['path'] === $relative) {
                return $this;
            }
        }

        $this->projects[] = [
            'path' => $relative,
            'name' => $name !== null && trim($name) !== '' ? trim($name) : basename($relative),
            'default' => $this->projects === [],
        ];

        return $this;
    }

    public function remove(string $path): static
    {
        $relative = $this->relative($path);
        $removedDefault = false;

        $this->projects = array_values(array_filter(
            $this->projects,
            static function (array $project) use ($relative, &$removedDefault): bool {
                if ($project['path'] !== $relative) {
                    return true;
                }

                $removedDefault = $project['default'];

                return false;
            },
        ));

        if ($removedDefault && $this->projects !== []) {
            $this->projects[0]['default'] = true;
        }

        return $this;
    }

    public function setDefault(string $path): bool
    {
        $relative = $this->relative($path);
        $found = false;

        foreach ($this->projects as &$project) {
            $project['default'] = $project['path'] === $relative;
            $found = $found || $project['default'];
        }
        unset($project);

        return $found;
    }

    /** @return array{path: string, name: string, default: bool, exists: bool}|null */
    public function defaultProject(): ?array
    {
        $projects = $this->projects();

        foreach ($projects as $project) {
            if ($project['default'] && $project['exists']) {
                return $project;
            }
        }

        foreach ($projects as $project) {
            if ($project['exists']) {
                return $project;
            }
        }

        return $projects[0] ?? null;
    }

    /** @return array{path: string, name: string, default: bool, exists: bool}|null */
    public function project(string $name): ?array
    {
        $name = trim($name);

        foreach ($this->projects() as $project) {
            if ($project['name'] === $name || basename($project['path']) === $name) {
                return $project;
            }
        }

        return null;
    }

    public function save(): bool
    {
        $directory = dirname($this->file);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return false;
        }

        $data = [
            'name' => $this->name,
            'projects' => array_map(
                static fn (array $project): array => [
                    'path' => $project['path'],
                    'name' => $project['name'],
                    'default' => $project['default'],
                ],
                $this->projects,
            ),
        ];

        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (!is_string($encoded)) {
            return false;
        }

        $temporary = $this->file . '.tmp';

        if (file_put_contents($temporary, $encoded . "\n") === false) {
            return false;
        }

        return @rename($temporary, $this->file);
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'file' => $this->file,
            'root' => $this->root,
            'projects' => $this->projects(),
        ];
    }

    private static function locate(string $path): ?string
    {
        $candidate = is_dir($path)
            ? rtrim($path, '/') . '/' . self::FILE
            : $path;

        return is_file($candidate) ? (realpath($candidate) ?: $candidate) : null;
    }

    private function absolute(string $relative): string
    {
        if (str_starts_with($relative, '/')) {
            return $relative;
        }

        return rtrim($this->root, '/') . '/' . $relative;
    }

    private function relative(string $path): string
    {
        $path = realpath($path) ?: $path;

        if ($path === $this->root) {
            return '';
        }

        $prefix = rtrim($this->root, '/') . '/';

        if (str_starts_with($path, $prefix)) {
            return substr($path, strlen($prefix));
        }

        return $path;
    }
}
