<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Application de `TextEdit` LSP sur une chaîne UTF-8.
 *
 * Les positions LSP sont des couples (ligne, caractère) exprimés en unités
 * UTF-16. La conversion est faite avec `mbstring` quand il est disponible,
 * sinon en octets. Les éditions sont appliquées de la fin vers le début pour
 * ne pas décaler les suivantes.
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

        return min($length, $offset + self::utf16PrefixBytes($lineText, $character));
    }

    /**
     * Convertit une colonne en points de code (celle de GtkTextIter) vers une
     * colonne LSP en unités UTF-16.
     */
    public static function utf16Column(string $lineText, int $character): int
    {
        if ($character <= 0) {
            return 0;
        }

        if (function_exists('mb_substr')) {
            $prefix = mb_substr($lineText, 0, $character, 'UTF-8');
            $utf16 = mb_convert_encoding($prefix, 'UTF-16LE', 'UTF-8');

            return intdiv(strlen($utf16), 2);
        }

        return min(strlen($lineText), $character);
    }

    /**
     * Convertit une colonne LSP UTF-16 vers une colonne en points de code.
     */
    public static function characterColumn(string $lineText, int $utf16): int
    {
        if ($utf16 <= 0) {
            return 0;
        }

        if (!function_exists('mb_convert_encoding')) {
            return min(strlen($lineText), $utf16);
        }

        $bytes = self::utf16PrefixBytes($lineText, $utf16);
        $prefix = substr($lineText, 0, $bytes);

        return mb_strlen($prefix, 'UTF-8');
    }

    private static function utf16PrefixBytes(string $text, int $units): int
    {
        if ($units <= 0) {
            return 0;
        }

        if (!function_exists('mb_convert_encoding')) {
            return min(strlen($text), $units);
        }

        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $bytes = min(strlen($utf16), $units * 2);

        if ($bytes % 2 !== 0) {
            $bytes--;
        }

        if ($bytes >= 2) {
            $unit = unpack('v', substr($utf16, $bytes - 2, 2))[1] ?? 0;

            if ($unit >= 0xD800 && $unit <= 0xDBFF) {
                $bytes -= 2;
            }
        }

        $prefix = substr($utf16, 0, max(0, $bytes));
        $utf8 = mb_convert_encoding($prefix, 'UTF-8', 'UTF-16LE');

        return strlen($utf8);
    }
}
