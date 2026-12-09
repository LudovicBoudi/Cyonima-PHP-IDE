<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Calcule le fil d’Ariane d’un fichier PHP à une ligne donnée.
 *
 * Le tokenizer suit les accolades pour connaître l’espace de noms, la classe
 * (ou interface/trait/énumération) et la fonction/méthode englobantes.
 */
final class Breadcrumbs
{
    /**
     * @param int $line ligne 0-based, comme le curseur de l’éditeur
     *
     * @return list<array{label: string, line: int, kind: string}>
     */
    public static function fromCode(string $code, int $line): array
    {
        $cursor = max(1, $line + 1);
        $tokens = token_get_all($code);
        $count = count($tokens);
        $depth = 0;
        $lastLine = 1;
        $namespace = '';
        $namespaceLine = 1;
        $pending = null;
        $open = [];
        $records = [];

        for ($index = 0; $index < $count; $index++) {
            $token = $tokens[$index];

            if (is_array($token)) {
                $id = $token[0];
                $text = $token[1];
                $lastLine = $token[2];
            } else {
                $id = null;
                $text = $token;
            }

            if ($id === T_NAMESPACE) {
                [$name, $end] = self::readNamespace($tokens, $index + 1);
                $namespace = $name;
                $namespaceLine = $lastLine;
                $index = $end;
                $lastLine += substr_count($text, "\n");
                continue;
            }

            if (self::isClassKeyword($id) && !self::previousIsDoubleColon($tokens, $index)) {
                $name = self::nextString($tokens, $index + 1);

                if ($name !== null) {
                    $pending = [
                        'kind' => 'class',
                        'name' => $name,
                        'line' => $lastLine,
                    ];
                }
            }

            if ($id === T_FUNCTION) {
                $name = self::nextString($tokens, $index + 1, true);

                if ($name !== null) {
                    $pending = [
                        'kind' => 'method',
                        'name' => $name,
                        'line' => $lastLine,
                    ];
                }
            }

            if ($text === '{') {
                $depth++;

                if ($pending !== null) {
                    $open[] = [
                        'kind' => $pending['kind'],
                        'name' => $pending['name'],
                        'startLine' => $pending['line'],
                        'depth' => $depth,
                    ];
                    $pending = null;
                }
            } elseif ($text === '}') {
                while ($open !== [] && $open[count($open) - 1]['depth'] >= $depth) {
                    $record = array_pop($open);
                    $record['endLine'] = $lastLine;
                    $records[] = $record;
                }

                $depth = max(0, $depth - 1);
            } elseif ($text === ';') {
                $pending = null;
            }

            if (is_array($token)) {
                $lastLine += substr_count($text, "\n");
            } elseif ($text === "\n") {
                $lastLine++;
            }
        }

        foreach ($open as $record) {
            $record['endLine'] = $lastLine;
            $records[] = $record;
        }

        $matches = array_values(array_filter(
            $records,
            static fn (array $record): bool => $record['startLine'] <= $cursor
                && $record['endLine'] >= $cursor,
        ));

        usort(
            $matches,
            static fn (array $left, array $right): int => $left['startLine'] <=> $right['startLine'],
        );

        $class = null;
        $callable = null;

        foreach ($matches as $record) {
            if ($record['kind'] === 'class') {
                $class = $record;
                continue;
            }

            $callable = $record;
        }

        $crumbs = [];

        if ($namespace !== '' && $cursor >= $namespaceLine) {
            $crumbs[] = [
                'label' => $namespace,
                'line' => $namespaceLine,
                'kind' => 'namespace',
            ];
        }

        if ($class !== null) {
            $crumbs[] = [
                'label' => $class['name'],
                'line' => $class['startLine'],
                'kind' => 'class',
            ];
        }

        if ($callable !== null) {
            $crumbs[] = [
                'label' => $callable['name'],
                'line' => $callable['startLine'],
                'kind' => $callable['kind'],
            ];
        }

        return $crumbs;
    }

    private static function isClassKeyword(?int $id): bool
    {
        if ($id === T_CLASS || $id === T_INTERFACE || $id === T_TRAIT) {
            return true;
        }

        return defined('T_ENUM') && $id === T_ENUM;
    }

    /** @param list<array{0: int, 1: string, 2: int}|string> $tokens */
    private static function previousIsDoubleColon(array $tokens, int $index): bool
    {
        for ($scan = $index - 1; $scan >= 0; $scan--) {
            $token = $tokens[$scan];

            if (is_array($token) && in_array(
                $token[0],
                [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT],
                true,
            )) {
                continue;
            }

            return $token === '::' || (is_array($token) && $token[0] === T_DOUBLE_COLON);
        }

        return false;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function nextString(array $tokens, int $start, bool $allowAmpersand = false): ?string
    {
        $count = count($tokens);

        for ($index = $start; $index < $count; $index++) {
            $token = $tokens[$index];

            if (is_array($token)) {
                if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                if ($allowAmpersand && $token[0] === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG) {
                    continue;
                }

                return $token[0] === T_STRING ? $token[1] : null;
            }

            if ($allowAmpersand && $token === '&') {
                continue;
            }

            return null;
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return array{0: string, 1: int}
     */
    private static function readNamespace(array $tokens, int $start): array
    {
        $name = '';
        $count = count($tokens);

        for ($index = $start; $index < $count; $index++) {
            $token = $tokens[$index];

            if ($token === ';' || $token === '{') {
                return [trim($name, '\\'), $index];
            }

            if (is_array($token)) {
                if (in_array(
                    $token[0],
                    [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR],
                    true,
                )) {
                    $name .= $token[1];
                }
            }
        }

        return [trim($name, '\\'), $count - 1];
    }
}
