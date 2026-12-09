<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Index de symboles PHP pour la recherche rapide (Ctrl+T).
 *
 * Parcours par tokenizer : classes, interfaces, traits, énumérations,
 * fonctions et méthodes, avec espace de noms. L'index est incrémental : un
 * fichier n'est réanalysé que si sa taille ou sa date de modification change.
 */
final class SymbolIndex
{
    private const MAX_SYMBOLS = 5000;

    private const KIND_LABELS = [
        'class' => 'classe',
        'interface' => 'interface',
        'trait' => 'trait',
        'enum' => 'énumération',
        'function' => 'fonction',
        'method' => 'méthode',
        'constant' => 'constante',
        'property' => 'propriété',
        'case' => 'cas',
    ];

    /** @var array<string, array{mtime: int, size: int, symbols: list<array{name: string, shortName: string, kind: string, path: string, line: int}>}> */
    private array $cache = [];

    private string $root;

    private int $lastScanned = 0;

    public function __construct(string $root)
    {
        $this->root = realpath($root) ?: $root;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Rafraîchit l'index et retourne les symboles triés.
     *
     * @return list<array{name: string, shortName: string, kind: string, path: string, line: int}>
     */
    public function refresh(): array
    {
        clearstatcache(true);

        $files = array_values(array_filter(
            ProjectSearch::files($this->root),
            static fn (string $file): bool => strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'php',
        ));

        $present = array_fill_keys($files, true);

        foreach (array_keys($this->cache) as $cached) {
            if (!isset($present[$cached])) {
                unset($this->cache[$cached]);
            }
        }

        $symbols = [];
        $this->lastScanned = 0;

        foreach ($files as $file) {
            $mtime = @filemtime($file);
            $size = @filesize($file);

            if ($mtime === false || $size === false) {
                continue;
            }

            $cached = $this->cache[$file] ?? null;

            if ($cached === null || $cached['mtime'] !== $mtime || $cached['size'] !== $size) {
                $code = @file_get_contents($file);

                if ($code === false || str_contains($code, "\0")) {
                    unset($this->cache[$file]);
                    continue;
                }

                $relative = str_starts_with($file, $this->root . DIRECTORY_SEPARATOR)
                    ? substr($file, strlen($this->root) + 1)
                    : $file;

                $fileSymbols = [];

                foreach (self::scanCode($code) as $symbol) {
                    $symbol['path'] = $relative;
                    $fileSymbols[] = $symbol;
                }

                $this->cache[$file] = [
                    'mtime' => $mtime,
                    'size' => $size,
                    'symbols' => $fileSymbols,
                ];
                $this->lastScanned++;
            }

            foreach ($this->cache[$file]['symbols'] as $symbol) {
                $symbols[] = $symbol;

                if (count($symbols) >= self::MAX_SYMBOLS) {
                    break 2;
                }
            }
        }

        usort($symbols, static function (array $left, array $right): int {
            return strcmp($left['name'], $right['name'])
                ?: strcmp($left['path'], $right['path'])
                ?: $left['line'] <=> $right['line'];
        });

        return $symbols;
    }

    public function invalidate(?string $path = null): void
    {
        if ($path === null) {
            $this->cache = [];
            return;
        }

        $absolute = realpath($path) ?: $path;
        unset($this->cache[$absolute]);
    }

    /** @return array{files: int, scanned: int} */
    public function stats(): array
    {
        return [
            'files' => count($this->cache),
            'scanned' => $this->lastScanned,
        ];
    }

    /** @return list<array{name: string, shortName: string, kind: string, path: string, line: int}> */
    public static function scan(string $root): array
    {
        return (new self($root))->refresh();
    }

    /**
     * Analyse un source PHP déjà chargé (éditeur, buffer non enregistré).
     *
     * @return list<array{name: string, shortName: string, kind: string, line: int}>
     */
    public static function scanSource(string $code): array
    {
        return self::scanCode($code);
    }

    public static function kindLabel(string $kind): string
    {
        return self::KIND_LABELS[$kind] ?? $kind;
    }

    /**
     * @return list<array{name: string, shortName: string, kind: string, line: int}>
     */
    private static function scanCode(string $code): array
    {
        if (!\function_exists('token_get_all')) {
            return self::scanCodeFallback($code);
        }

        $tokens = token_get_all($code);
        $count = count($tokens);
        $symbols = [];
        $namespace = '';
        $depth = 0;
        $class = null;
        $classKind = null;
        $classDepth = 0;
        $pendingClass = null;
        $pendingKind = null;
        $inFunctionSignature = false;

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if (is_array($token)) {
                [$type, $text, $line] = $token;

                if ($type === T_NAMESPACE) {
                    $namespace = self::readNamespace($tokens, $index + 1);
                    continue;
                }

                if (in_array($type, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                    $name = self::nextSymbolName($tokens, $index + 1);

                    if ($name !== null) {
                        $kind = match ($type) {
                            T_INTERFACE => 'interface',
                            T_TRAIT => 'trait',
                            T_ENUM => 'enum',
                            default => 'class',
                        };
                        $fqn = self::qualify($namespace, $name);
                        $symbols[] = [
                            'name' => $fqn,
                            'shortName' => $name,
                            'kind' => $kind,
                            'line' => $line,
                        ];
                        $pendingClass = $fqn;
                        $pendingKind = $kind;
                    }

                    continue;
                }

                if ($type === T_FUNCTION) {
                    if ($class !== null && $depth === $classDepth) {
                        $inFunctionSignature = true;
                    }

                    $name = self::nextSymbolName($tokens, $index + 1, allowAmpersand: true);

                    if ($name !== null) {
                        $kind = $class === null ? 'function' : 'method';
                        $symbols[] = [
                            'name' => $class === null
                                ? self::qualify($namespace, $name)
                                : $class . '::' . $name,
                            'shortName' => $name,
                            'kind' => $kind,
                            'line' => $line,
                        ];
                    }

                    continue;
                }

                if ($type === T_CONST) {
                    $inClass = $class !== null && $depth === $classDepth;
                    $expectName = true;

                    for ($scan = $index + 1; $scan < $count; $scan++) {
                        $candidate = $tokens[$scan];

                        if (is_array($candidate)) {
                            if ($candidate[0] === T_STRING && $expectName) {
                                $shortName = $candidate[1];
                                $symbols[] = [
                                    'name' => $inClass
                                        ? $class . '::' . $shortName
                                        : self::qualify($namespace, $shortName),
                                    'shortName' => $shortName,
                                    'kind' => 'constant',
                                    'line' => $candidate[2],
                                ];
                                $expectName = false;
                            }

                            continue;
                        }

                        if ($candidate === ',') {
                            $expectName = true;
                            continue;
                        }

                        if ($candidate === ';') {
                            break;
                        }
                    }

                    continue;
                }

                if ($type === T_CASE
                    && $classKind === 'enum'
                    && $class !== null
                    && $depth === $classDepth) {
                    $name = self::nextSymbolName($tokens, $index + 1);

                    if ($name !== null) {
                        $symbols[] = [
                            'name' => $class . '::' . $name,
                            'shortName' => $name,
                            'kind' => 'case',
                            'line' => $line,
                        ];
                    }

                    continue;
                }

                if ($type === T_VARIABLE
                    && $class !== null
                    && $depth === $classDepth
                    && !$inFunctionSignature) {
                    $shortName = ltrim($text, '$');

                    if ($shortName !== '') {
                        $symbols[] = [
                            'name' => $class . '::$' . $shortName,
                            'shortName' => $shortName,
                            'kind' => 'property',
                            'line' => $line,
                        ];
                    }

                    continue;
                }

                if ($type === T_CURLY_OPEN || $type === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $depth++;
                    continue;
                }

                continue;
            }

            if ($token === '{') {
                $depth++;
                $inFunctionSignature = false;

                if ($pendingClass !== null) {
                    $class = $pendingClass;
                    $classKind = $pendingKind;
                    $classDepth = $depth;
                    $pendingClass = null;
                    $pendingKind = null;
                }

                continue;
            }

            if ($token === ';') {
                $inFunctionSignature = false;
                continue;
            }

            if ($token === '}') {
                if ($class !== null && $depth <= $classDepth) {
                    $class = null;
                    $classKind = null;
                }

                $depth = max(0, $depth - 1);
            }
        }

        return $symbols;
    }

    /**
     * Repli sans extension tokenizer : analyse ligne à ligne, suffisante pour
     * les définitions usuelles. Les constructions avancées restent ignorées.
     *
     * @return list<array{name: string, shortName: string, kind: string, line: int}>
     */
    private static function scanCodeFallback(string $code): array
    {
        $lines = preg_split('/\R/', $code) ?: [];
        $symbols = [];
        $namespace = '';
        $class = null;
        $classKind = null;
        $depth = 0;
        $classDepth = null;

        foreach ($lines as $offset => $line) {
            $lineNumber = $offset + 1;
            $clean = preg_replace('~//.*$|#.*$|/\*.*?\*/~', '', $line) ?? $line;

            if (preg_match('/^\s*namespace\s+([^;{]+)/', $clean, $match) === 1) {
                $namespace = trim($match[1], " \t\\");
            }

            if (preg_match('/\b(class|interface|trait|enum)\s+([A-Za-z_]\w*)/', $clean, $match) === 1
                && !str_contains($clean, '::')
            ) {
                $kind = match ($match[1]) {
                    'interface' => 'interface',
                    'trait' => 'trait',
                    'enum' => 'enum',
                    default => 'class',
                };
                $fqn = self::qualify($namespace, $match[2]);
                $symbols[] = [
                    'name' => $fqn,
                    'shortName' => $match[2],
                    'kind' => $kind,
                    'line' => $lineNumber,
                ];
                $class = $fqn;
                $classKind = $kind;
                $classDepth = null;
            }

            if (preg_match('/\bfunction\s+&?\s*([A-Za-z_]\w*)\s*\(/', $clean, $match) === 1) {
                $symbols[] = [
                    'name' => $class === null
                        ? self::qualify($namespace, $match[1])
                        : $class . '::' . $match[1],
                    'shortName' => $match[1],
                    'kind' => $class === null ? 'function' : 'method',
                    'line' => $lineNumber,
                ];
            }

            if (preg_match('/^\s*(?:(?:public|protected|private)\s+)?const\s+([A-Za-z_]\w*)/', $clean, $match) === 1) {
                $symbols[] = [
                    'name' => $class === null
                        ? self::qualify($namespace, $match[1])
                        : $class . '::' . $match[1],
                    'shortName' => $match[1],
                    'kind' => 'constant',
                    'line' => $lineNumber,
                ];
            }

            if ($class !== null
                && $classKind === 'enum'
                && preg_match('/^\s*case\s+([A-Za-z_]\w*)/', $clean, $match) === 1) {
                $symbols[] = [
                    'name' => $class . '::' . $match[1],
                    'shortName' => $match[1],
                    'kind' => 'case',
                    'line' => $lineNumber,
                ];
            }

            if ($class !== null
                && !str_contains($clean, 'function')
                && !str_contains($clean, '(')
                && preg_match('/\b(?:public|protected|private|static|readonly)\b[^;$]*\$([A-Za-z_]\w*)/', $clean, $match) === 1) {
                $symbols[] = [
                    'name' => $class . '::$' . $match[1],
                    'shortName' => $match[1],
                    'kind' => 'property',
                    'line' => $lineNumber,
                ];
            }

            $depth += substr_count($clean, '{') - substr_count($clean, '}');

            if ($class !== null && $classDepth === null && str_contains($clean, '{')) {
                $classDepth = $depth;
            }

            if ($class !== null && $classDepth !== null && $depth < $classDepth) {
                $class = null;
                $classKind = null;
                $classDepth = null;
            }
        }

        return $symbols;
    }

    /** @param list<array{0: int, 1: string, 2: int}|string> $tokens */
    private static function readNamespace(array $tokens, int $start): string
    {
        $namespace = '';
        $count = count($tokens);

        for ($index = $start; $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token === ';' || $token === '{') {
                break;
            }

            if (is_array($token) && in_array($token[0], [
                T_STRING,
                T_NAME_QUALIFIED,
                T_NAME_FULLY_QUALIFIED,
                T_NS_SEPARATOR,
            ], true)) {
                $namespace .= $token[1];
            }
        }

        return trim($namespace, '\\');
    }

    /** @param list<array{0: int, 1: string, 2: int}|string> $tokens */
    private static function nextSymbolName(array $tokens, int $start, bool $allowAmpersand = false): ?string
    {
        $count = count($tokens);

        for ($index = $start; $index < $count; $index++) {
            $token = $tokens[$index];

            if (is_array($token)) {
                if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                if ($token[0] === T_STRING) {
                    return $token[1];
                }

                return null;
            }

            if ($allowAmpersand && $token === '&') {
                continue;
            }

            return null;
        }

        return null;
    }

    private static function qualify(string $namespace, string $name): string
    {
        return $namespace === '' ? $name : $namespace . '\\' . $name;
    }
}
