<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Application de `TextEdit` LSP sur une chaîne UTF-8.
 *
 * Les positions LSP sont des couples (ligne, caractère) ; le caractère est
 * interprété en points de code UTF-8 quand `mbstring` est disponible, sinon en
 * octets. Les éditions sont appliquées de la fin vers le début pour ne pas
 * décaler les suivantes.
 */
final class TextEdit
{
    /**
     * @param list<array{
     *     startLine: int,
     *     startCharacter: int,
     *     endLine: int,
     *     endCharacter: int,
     *     newText: string
     * }> $edits
     */
    public static function apply(string $text, array $edits): string
    {
        $resolved = [];

        foreach ($edits as $edit) {
            $start = self::offset(
                $text,
                (int) ($edit['startLine'] ?? 0),
                (int) ($edit['startCharacter'] ?? 0),
            );
            $end = self::offset(
                $text,
                (int) ($edit['endLine'] ?? 0),
                (int) ($edit['endCharacter'] ?? 0),
            );

            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }

            $resolved[] = [
                'start' => $start,
                'length' => $end - $start,
                'text' => (string) ($edit['newText'] ?? ''),
            ];
        }

        usort(
            $resolved,
            static fn (array $left, array $right): int => $right['start'] <=> $left['start'],
        );

        foreach ($resolved as $edit) {
            $text = substr_replace($text, $edit['text'], $edit['start'], $edit['length']);
        }

        return $text;
    }

    public static function offset(string $text, int $line, int $character): int
    {
        $line = max(0, $line);
        $character = max(0, $character);
        $offset = 0;
        $current = 0;
        $length = strlen($text);

        while ($current < $line && $offset < $length) {
            $newline = strpos($text, "\n", $offset);

            if ($newline === false) {
                return $length;
            }

            $offset = $newline + 1;
            $current++;
        }

        $end = strpos($text, "\n", $offset);
        $end = $end === false ? $length : $end;
        $lineText = substr($text, $offset, $end - $offset);

        if (str_ends_with($lineText, "\r")) {
            $lineText = substr($lineText, 0, -1);
        }

        if (function_exists('mb_substr')) {
            $prefix = mb_substr($lineText, 0, $character, 'UTF-8');
        } else {
            $prefix = substr($lineText, 0, $character);
        }

        return min($length, $offset + strlen($prefix));
    }
}
