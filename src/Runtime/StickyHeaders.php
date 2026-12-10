<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * En-têtes persistants (« sticky scroll ») d’un source PHP.
 *
 * Le tokenizer repère les déclarations de classe, trait, interface, énumération
 * et fonction, puis apparie les accolades pour connaître leur étendue. Pour une
 * ligne visible donnée, l’éditeur affiche les déclarations englobantes dont
 * l’en-tête est au-dessus de la zone visible.
 */
final class StickyHeaders
{
    private const LABEL_LIMIT = 110;

    /**
     * @return list<array{start: int, end: int, label: string}> lignes 0-based
     */
    public static function fromCode(string $code): array
    {
        $tokens = token_get_all($code);
        $declarationIds = [
            T_CLASS => true,
            T_INTERFACE => true,
            T_TRAIT => true,
            T_ENUM => true,
            T_FUNCTION => true,
        ];

        /** @var list<array{label: null|string, line: int}> $stack */
        $stack = [];
        /** @var list<array{start: int, end: int, label: string}> $regions */
        $regions = [];
        /** @var null|array{offset: int, line: int} $pending */
        $pending = null;
        $previousId = null;
        $interpolation = 0;
        $offset = 0;
        $lastLine = 1;

        foreach ($tokens as $token) {
            if (is_array($token)) {
                $id = $token[0];
                $text = $token[1];
                $line = $token[2];
            } else {
                $id = null;
                $text = $token;
                $line = $lastLine;
            }

            if ($id !== null && isset($declarationIds[$id]) && $pending === null
                && $previousId !== T_DOUBLE_COLON) {
                $pending = ['offset' => $offset, 'line' => $line];
            } elseif ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $interpolation++;
            } elseif ($id === null && $text === '{') {
                $label = null;
                $startLine = $line;

                if ($pending !== null) {
                    $label = self::label(substr(
                        $code,
                        $pending['offset'],
                        max(0, $offset - $pending['offset']),
                    ));
                    $startLine = $pending['line'];
                    $pending = null;
                }

                $stack[] = ['label' => $label, 'line' => $startLine];
            } elseif ($id === null && $text === '}') {
                if ($interpolation > 0) {
                    $interpolation--;
                } elseif ($stack !== []) {
                    $frame = array_pop($stack);

                    if ($frame['label'] !== null && $line > $frame['line']) {
                        $regions[] = [
                            'start' => $frame['line'] - 1,
                            'end' => $line - 1,
                            'label' => $frame['label'],
                        ];
                    }
                }
            } elseif ($id === null && $text === ';') {
                $pending = null;
            }

            $previousId = $id;
            $offset += strlen($text);
            $lastLine = $line + substr_count($text, "\n");
        }

        usort($regions, static function (array $left, array $right): int {
            return $left['start'] <=> $right['start']
                ?: $right['end'] <=> $left['end'];
        });

        return $regions;
    }

    /**
     * @param list<array{start: int, end: int, label: string}> $regions
     * @return list<array{line: int, label: string}> lignes 0-based, 3 maximum
     */
    public static function headersAt(array $regions, int $line): array
    {
        $headers = [];

        foreach ($regions as $region) {
            if ($region['start'] < $line && $line <= $region['end']) {
                $headers[] = [
                    'line' => $region['start'],
                    'label' => $region['label'],
                ];
            }
        }

        usort($headers, static fn (array $left, array $right): int => $left['line'] <=> $right['line']);

        return array_slice($headers, 0, 3);
    }

    private static function label(string $declaration): string
    {
        $label = trim((string) preg_replace('/\s+/', ' ', $declaration));

        if (strlen($label) > self::LABEL_LIMIT) {
            $label = substr($label, 0, self::LABEL_LIMIT - 1) . '…';
        }

        return $label;
    }
}
