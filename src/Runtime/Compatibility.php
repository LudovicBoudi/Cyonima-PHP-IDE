<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Matrice de compatibilité du profil « bureau Linux ».
 *
 * Le manifeste JSON est la source de vérité ; les sondes exécutées par
 * bin/cyonima-compat confirment ou infirment chaque statut.
 */
final class Compatibility
{
    public const STATUSES = [
        'compiled',
        'partial',
        'interpreted',
        'absent',
        'untested',
        'skipped',
        'failed',
    ];

    private const LABELS = [
        'compiled' => 'compilé',
        'partial' => 'partiel',
        'interpreted' => 'interprété',
        'absent' => 'absent',
        'untested' => 'non testé',
        'skipped' => 'ignoré',
        'failed' => 'échec',
    ];

    /**
     * @return array{
     *     profile: string,
     *     php: string,
     *     updated: string,
     *     boundary: array{mixed: bool, heterogeneousArrays: bool, note: string},
     *     extensions: list<array<string, mixed>>,
     *     modules: list<array<string, mixed>>,
     *     libraries: list<array<string, mixed>>
     * }
     */
    public static function load(string $file): array
    {
        $raw = @file_get_contents($file);

        if ($raw === false) {
            throw new \InvalidArgumentException('Manifeste de compatibilité introuvable : ' . $file);
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Manifeste de compatibilité invalide : ' . $file);
        }

        $boundary = is_array($data['boundary'] ?? null) ? $data['boundary'] : [];

        return [
            'profile' => (string) ($data['profile'] ?? 'desktop-linux'),
            'php' => (string) ($data['php'] ?? ''),
            'updated' => (string) ($data['updated'] ?? ''),
            'boundary' => [
                'mixed' => ($boundary['mixed'] ?? false) === true,
                'heterogeneousArrays' => ($boundary['heterogeneous_arrays'] ?? false) === true,
                'note' => (string) ($boundary['note'] ?? ''),
            ],
            'extensions' => self::entries($data['extensions'] ?? [], 'extension'),
            'modules' => self::entries($data['modules'] ?? [], 'module'),
            'libraries' => self::libraries($data['libraries'] ?? []),
        ];
    }

    /**
     * @param mixed $items
     *
     * @return list<array<string, mixed>>
     */
    private static function entries(mixed $items, string $kind): array
    {
        if (!is_array($items)) {
            return [];
        }

        $entries = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $status = (string) ($item['status'] ?? 'untested');

            if (!in_array($status, self::STATUSES, true)) {
                $status = 'untested';
            }

            $entries[] = [
                'name' => $name,
                'kind' => $kind,
                'priority' => (string) ($item['priority'] ?? 'P2'),
                'status' => $status,
                'probe' => isset($item['probe']) ? (string) $item['probe'] : null,
                'expect' => isset($item['expect']) ? (string) $item['expect'] : null,
                'errorContains' => isset($item['error_contains'])
                    ? (string) $item['error_contains']
                    : null,
                'requiresExtension' => isset($item['requires_extension'])
                    ? (string) $item['requires_extension']
                    : null,
                'modules' => self::strings($item['modules'] ?? []),
                'libraries' => self::strings($item['libraries'] ?? []),
                'note' => (string) ($item['note'] ?? ''),
            ];
        }

        return $entries;
    }

    /**
     * @param mixed $items
     *
     * @return list<array<string, mixed>>
     */
    private static function libraries(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $libraries = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $status = (string) ($item['status'] ?? 'untested');

            if (!in_array($status, self::STATUSES, true)) {
                $status = 'untested';
            }

            $libraries[] = [
                'name' => $name,
                'kind' => 'library',
                'priority' => (string) ($item['priority'] ?? 'P2'),
                'status' => $status,
                'probe' => isset($item['probe']) ? (string) $item['probe'] : null,
                'expect' => isset($item['expect']) ? (string) $item['expect'] : null,
                'errorContains' => isset($item['error_contains'])
                    ? (string) $item['error_contains']
                    : null,
                'requiresExtension' => isset($item['requires_extension'])
                    ? (string) $item['requires_extension']
                    : null,
                'modules' => self::strings($item['modules'] ?? []),
                'requires' => self::strings($item['requires'] ?? []),
                'note' => (string) ($item['note'] ?? ''),
            ];
        }

        return $libraries;
    }

    /**
     * @param mixed $value
     *
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $strings[] = trim($item);
            }
        }

        return $strings;
    }

    /**
     * Exécute une sonde par entrée via le callback fourni.
     *
     * @param array{extensions: list<array<string, mixed>>, modules: list<array<string, mixed>>} $manifest
     * @param callable(array<string, mixed>): array{status: string, output?: string, message?: string} $runner
     *
     * @return array<string, array{status: string, output?: string, message?: string}>
     */
    public static function evaluate(array $manifest, callable $runner): array
    {
        $results = [];

        foreach (['extensions', 'modules', 'libraries'] as $section) {
            foreach ($manifest[$section] as $entry) {
                if ($entry['probe'] === null) {
                    continue;
                }

                $results[$entry['kind'] . ':' . $entry['name']] = $runner($entry);
            }
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, array{status: string, output?: string, message?: string}> $results
     */
    public static function render(array $manifest, array $results): string
    {
        $lines = [
            '# Compatibilité desktop',
            '',
            'Profil **' . (string) $manifest['profile'] . '**'
                . ($manifest['php'] !== '' ? ' — PHP ' . $manifest['php'] : '')
                . ($manifest['updated'] !== '' ? ' — mise à jour ' . $manifest['updated'] : ''),
            '',
            'Source : `spec/compatibility.json`. Les statuts sont vérifiés par',
            '`php bin/cyonima-compat --check` : `compilé` et `partiel` exécutent la',
            'sonde dans un binaire natif, `interprété` la lance avec PHP, `absent`',
            'vérifie que la compilation échoue explicitement.',
            '',
            '## Frontière du profil',
            '',
            '- type `mixed` : ' . ($manifest['boundary']['mixed'] ? 'supporté' : 'non supporté'),
            '- tableaux hétérogènes : '
                . ($manifest['boundary']['heterogeneousArrays'] ? 'supportés' : 'non supportés'),
        ];

        if ($manifest['boundary']['note'] !== '') {
            $lines[] = '';
            $lines[] = $manifest['boundary']['note'];
        }

        $lines[] = '';
        $lines = array_merge($lines, self::summary($manifest, $results));

        foreach (['extensions' => 'Extensions PHP', 'modules' => 'Modules natifs'] as $section => $title) {
            $lines[] = '## ' . $title;
            $lines[] = '';
            $lines[] = '| Nom | Priorité | Statut | Sonde | Notes |';
            $lines[] = '|---|---|---|---|---|';

            foreach ($manifest[$section] as $entry) {
                $result = $results[$entry['kind'] . ':' . $entry['name']] ?? null;
                $status = $result['status'] ?? $entry['status'];
                $probe = $entry['probe'] === null
                    ? '—'
                    : '`' . basename((string) $entry['probe']) . '`';
                $lines[] = '| `' . $entry['name'] . '` | ' . $entry['priority']
                    . ' | ' . self::label($status) . ' | ' . $probe
                    . ' | ' . self::escape($entry['note']) . ' |';
            }

            $lines[] = '';
        }

        $lines[] = '## Bibliothèques';
        $lines[] = '';
        $lines[] = '| Bibliothèque | Statut | Dépend de | Sonde | Notes |';
        $lines[] = '|---|---|---|---|---|';

        foreach ($manifest['libraries'] as $library) {
            $requires = $library['requires'] === []
                ? '—'
                : '`' . implode('`, `', $library['requires']) . '`';
            $result = $results[$library['kind'] . ':' . $library['name']] ?? null;
            $status = $result['status'] ?? $library['status'];
            $probe = $library['probe'] === null
                ? '—'
                : '`' . basename((string) $library['probe']) . '`';
            $lines[] = '| `' . $library['name'] . '` | ' . self::label($status)
                . ' | ' . $requires . ' | ' . $probe
                . ' | ' . self::escape($library['note']) . ' |';
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, array{status: string}> $results
     *
     * @return list<string>
     */
    private static function summary(array $manifest, array $results): array
    {
        $counts = [];

        foreach (['extensions', 'modules'] as $section) {
            foreach ($manifest[$section] as $entry) {
                $status = $results[$entry['kind'] . ':' . $entry['name']]['status']
                    ?? $entry['status'];
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            }
        }

        $parts = [];

        foreach (self::STATUSES as $status) {
            if (($counts[$status] ?? 0) > 0) {
                $parts[] = self::label($status) . ' : ' . $counts[$status];
            }
        }

        return [
            'Bilan : ' . ($parts === [] ? 'aucune entrée' : implode(' · ', $parts)) . '.',
            '',
        ];
    }

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    private static function escape(string $text): string
    {
        return str_replace('|', '\\|', trim($text));
    }
}
