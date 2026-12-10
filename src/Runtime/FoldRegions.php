<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Régions repliables d’un source PHP, calculées par appariement d’accolades.
 */
final class FoldRegions
{
    /**
     * @return list<array{start: int, end: int}> lignes 0-based
     */
    public static function fromCode(string $code): array
    {
        $tokens = token_get_all($code);
        $stack = [];
        $regions = [];
        $interpolation = 0;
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

            if ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $interpolation++;
                $lastLine = $line + substr_count($text, "\n");
                continue;
            }

            if ($text === '{' && $id === null) {
                $stack[] = $line;
                $lastLine = $line + substr_count($text, "\n");
                continue;
            }

            if ($text === '}') {
                if ($interpolation > 0) {
                    $interpolation--;
                } elseif ($stack !== []) {
                    $start = array_pop($stack);

                    if ($line - $start >= 2) {
                        $regions[] = [
                            'start' => $start - 1,
                            'end' => $line - 1,
                        ];
                    }
                }
            }

            $lastLine = $line + substr_count($text, "\n");
        }

        usort($regions, static function (array $left, array $right): int {
            return $left['start'] <=> $right['start']
                ?: $right['end'] <=> $left['end'];
        });

        return $regions;
    }
}
