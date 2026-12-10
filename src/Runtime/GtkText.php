<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;
use RuntimeException;

/**
 * Accès au contenu et au curseur d'un GtkTextBuffer.
 *
 * `GtkTextIter` est une struct publique versionnée : 80 octets, alignement 8
 * pour GTK 4.x sur 64 bits (mesuré via GObject Introspection). On manipule donc
 * un blob correctement aligné plutôt que de figer la liste des champs.
 */
final class GtkText
{
    private const ITER_SIZE = 80;

    private const CDEF = <<<'C'
        typedef struct { long _alignment; char data[72]; } CyonimaTextIter;
        typedef struct { int x, y, width, height; } CyonimaRect;

        void         gtk_text_buffer_get_start_iter(void *buffer, CyonimaTextIter *iter);
        void         gtk_text_buffer_get_end_iter(void *buffer, CyonimaTextIter *iter);
        void         gtk_text_buffer_select_range(
            void *buffer, const CyonimaTextIter *start, const CyonimaTextIter *end);
        int          gtk_text_buffer_get_selection_bounds(
            void *buffer, CyonimaTextIter *start, CyonimaTextIter *end);
        char        *gtk_text_buffer_get_text(
            void *buffer, const CyonimaTextIter *start, const CyonimaTextIter *end, int include_hidden);
        void         g_free(void *pointer);

        void        *gtk_text_buffer_get_insert(void *buffer);
        void         gtk_text_buffer_get_iter_at_mark(void *buffer, CyonimaTextIter *iter, void *mark);
        void         gtk_text_buffer_place_cursor(void *buffer, const CyonimaTextIter *iter);
        void         gtk_text_buffer_get_iter_at_line(void *buffer, CyonimaTextIter *iter, int line_number);
        void         gtk_text_buffer_get_iter_at_line_offset(
            void *buffer, CyonimaTextIter *iter, int line_number, int char_offset);
        void         gtk_text_buffer_get_iter_at_offset(
            void *buffer, CyonimaTextIter *iter, int char_offset);
        int          gtk_text_iter_get_offset(const CyonimaTextIter *iter);
        int          gtk_text_iter_get_line(const CyonimaTextIter *iter);
        int          gtk_text_iter_get_line_offset(const CyonimaTextIter *iter);
        int          gtk_text_iter_backward_chars(CyonimaTextIter *iter, int count);
        unsigned int gtk_text_iter_get_char(const CyonimaTextIter *iter);

        void         gtk_text_view_get_cursor_locations(
            void *view, const CyonimaTextIter *iter, CyonimaRect *strong, CyonimaRect *weak);
        void         gtk_text_view_get_line_at_y(
            void *view, CyonimaTextIter *target_iter, int y, int *line_top);
        int          gtk_text_view_scroll_to_iter(
            void *view, CyonimaTextIter *iter, double within_margin,
            int use_align, double xalign, double yalign);

        void         gtk_text_buffer_delete(void *buffer, CyonimaTextIter *start, CyonimaTextIter *end);
        void         gtk_text_buffer_insert(void *buffer, CyonimaTextIter *iter, const char *text, int length);
        void        *gtk_text_buffer_create_tag(
            void *buffer, const char *tag_name, const char *first_property_name, ...);
        void         gtk_text_buffer_apply_tag_by_name(
            void *buffer, const char *name, const CyonimaTextIter *start, const CyonimaTextIter *end);
        void         gtk_text_buffer_remove_tag_by_name(
            void *buffer, const char *name, const CyonimaTextIter *start, const CyonimaTextIter *end);
        void        *gtk_text_buffer_get_tag_table(void *buffer);
        void        *gtk_text_tag_table_lookup(void *table, const char *name);
        int          gtk_text_iter_has_tag(const CyonimaTextIter *iter, void *tag);
        C;

    private static ?FFI $ffi = null;

    private static function ffi(): FFI
    {
        if (PHP_INT_SIZE !== 8) {
            throw new RuntimeException('GtkTextIter : plateforme 64 bits requise');
        }

        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    public static function selectAll(CData $buffer): void
    {
        $ffi = self::ffi();

        $start = $ffi->new('CyonimaTextIter');
        $end = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_start_iter($buffer, FFI::addr($start));
        $ffi->gtk_text_buffer_get_end_iter($buffer, FFI::addr($end));
        $ffi->gtk_text_buffer_select_range($buffer, FFI::addr($start), FFI::addr($end));
    }

    public static function fromBuffer(CData $buffer): string
    {
        $ffi = self::ffi();

        $start = $ffi->new('CyonimaTextIter');
        $end = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_start_iter($buffer, FFI::addr($start));
        $ffi->gtk_text_buffer_get_end_iter($buffer, FFI::addr($end));

        return self::textBetween($buffer, $start, $end);
    }

    /** @return array{offset: int, line: int, character: int} */
    public static function cursor(CData $buffer): array
    {
        $ffi = self::ffi();
        $iter = self::insertIter($buffer);

        return [
            'offset' => $ffi->gtk_text_iter_get_offset(FFI::addr($iter)),
            'line' => $ffi->gtk_text_iter_get_line(FFI::addr($iter)),
            'character' => $ffi->gtk_text_iter_get_line_offset(FFI::addr($iter)),
        ];
    }

    /**
     * Bornes de la sélection courante, ou null si le curseur est seul.
     *
     * @return null|array{
     *     start: array{offset: int, line: int, character: int},
     *     end: array{offset: int, line: int, character: int}
     * }
     */
    public static function selection(CData $buffer): ?array
    {
        $ffi = self::ffi();
        $start = $ffi->new('CyonimaTextIter');
        $end = $ffi->new('CyonimaTextIter');

        if (!$ffi->gtk_text_buffer_get_selection_bounds(
            $buffer,
            FFI::addr($start),
            FFI::addr($end),
        )) {
            return null;
        }

        return [
            'start' => [
                'offset' => $ffi->gtk_text_iter_get_offset(FFI::addr($start)),
                'line' => $ffi->gtk_text_iter_get_line(FFI::addr($start)),
                'character' => $ffi->gtk_text_iter_get_line_offset(FFI::addr($start)),
            ],
            'end' => [
                'offset' => $ffi->gtk_text_iter_get_offset(FFI::addr($end)),
                'line' => $ffi->gtk_text_iter_get_line(FFI::addr($end)),
                'character' => $ffi->gtk_text_iter_get_line_offset(FFI::addr($end)),
            ],
        ];
    }

    /** Préfixe de mot avant le curseur (`[A-Za-z0-9_$\\]`). */
    public static function wordPrefix(CData $buffer, int $maxLength = 256): string
    {
        $ffi = self::ffi();
        $end = self::insertIter($buffer);
        $probe = self::copy($end);

        $count = 0;
        while ($count < $maxLength
            && $ffi->gtk_text_iter_backward_chars(FFI::addr($probe), 1) !== 0
        ) {
            if (!self::isWordChar($ffi->gtk_text_iter_get_char(FFI::addr($probe)))) {
                break;
            }
            $count++;
        }

        $start = self::copy($end);
        if ($count > 0) {
            $ffi->gtk_text_iter_backward_chars(FFI::addr($start), $count);
        }

        return self::textBetween($buffer, $start, $end);
    }

    /** Remplace les N caractères avant le curseur par `$text`. */
    public static function replacePrefix(CData $buffer, int $prefixLength, string $text): void
    {
        $ffi = self::ffi();

        $insert = self::insertIter($buffer);
        $start = self::copy($insert);
        if ($prefixLength > 0) {
            $ffi->gtk_text_iter_backward_chars(FFI::addr($start), $prefixLength);
        }

        $ffi->gtk_text_buffer_delete($buffer, FFI::addr($start), FFI::addr($insert));

        $after = self::insertIter($buffer);
        $ffi->gtk_text_buffer_insert($buffer, FFI::addr($after), $text, -1);
    }

    public static function moveCursorToEnd(CData $buffer): void
    {
        $ffi = self::ffi();
        $end = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_end_iter($buffer, FFI::addr($end));
        $ffi->gtk_text_buffer_place_cursor($buffer, FFI::addr($end));
    }

    /** @return array{x: int, y: int, width: int, height: int} rectangle du curseur dans la vue */
    public static function cursorRect(CData $view, CData $buffer): array
    {
        $ffi = self::ffi();
        $iter = self::insertIter($buffer);
        $strong = $ffi->new('CyonimaRect');
        $weak = $ffi->new('CyonimaRect');

        $ffi->gtk_text_view_get_cursor_locations(
            $view,
            FFI::addr($iter),
            FFI::addr($strong),
            FFI::addr($weak),
        );

        return [
            'x' => $strong->x,
            'y' => $strong->y,
            'width' => $strong->width,
            'height' => $strong->height,
        ];
    }

    /** Ligne du buffer affichée à la coordonnée verticale `y` (0-based). */
    public static function lineAtY(CData $view, int $y): int
    {
        $ffi = self::ffi();
        $iter = $ffi->new('CyonimaTextIter');
        $top = $ffi->new('int');
        $ffi->gtk_text_view_get_line_at_y(
            $view,
            FFI::addr($iter),
            max(0, $y),
            FFI::addr($top),
        );

        return $ffi->gtk_text_iter_get_line(FFI::addr($iter));
    }

    /** Point de code Unicode du caractère précédant le curseur (0 en début de buffer). */
    public static function charBeforeCursor(CData $buffer): int
    {
        $ffi = self::ffi();
        $iter = self::insertIter($buffer);

        if ($ffi->gtk_text_iter_backward_chars(FFI::addr($iter), 1) === 0) {
            return 0;
        }

        return (int) $ffi->gtk_text_iter_get_char(FFI::addr($iter));
    }

    public static function moveCursorToLine(CData $buffer, int $line): void
    {
        self::moveCursorTo($buffer, $line);
    }

    public static function moveCursorTo(CData $buffer, int $line, int $character = 0): void
    {
        $ffi = self::ffi();
        $iter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_line_offset(
            $buffer,
            FFI::addr($iter),
            max(0, $line),
            max(0, $character),
        );
        $ffi->gtk_text_buffer_place_cursor($buffer, FFI::addr($iter));
    }

    public static function selectOffsets(CData $buffer, int $start, int $end): void
    {
        $ffi = self::ffi();
        $startIter = $ffi->new('CyonimaTextIter');
        $endIter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($startIter), max(0, $start));
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($endIter), max(0, $end));
        $ffi->gtk_text_buffer_select_range($buffer, FFI::addr($startIter), FFI::addr($endIter));
    }

    public static function replaceRange(CData $buffer, int $start, int $end, string $replacement): void
    {
        $ffi = self::ffi();
        $startIter = $ffi->new('CyonimaTextIter');
        $endIter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($startIter), max(0, $start));
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($endIter), max(0, $end));
        $ffi->gtk_text_buffer_delete($buffer, FFI::addr($startIter), FFI::addr($endIter));

        $insertIter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($insertIter), max(0, $start));
        $ffi->gtk_text_buffer_insert($buffer, FFI::addr($insertIter), $replacement, -1);
    }

    public static function scrollToOffset(CData $view, CData $buffer, int $offset): void
    {
        $ffi = self::ffi();
        $iter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($iter), max(0, $offset));
        $ffi->gtk_text_view_scroll_to_iter($view, FFI::addr($iter), 0.1, 1, 0.0, 0.5);
    }

    public static function scrollToLine(CData $view, CData $buffer, int $line): void
    {
        $ffi = self::ffi();
        $iter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_line($buffer, FFI::addr($iter), max(0, $line));
        $ffi->gtk_text_view_scroll_to_iter($view, FFI::addr($iter), 0.1, 1, 0.0, 0.5);
    }

    /** Installe les deux tags de surlignage de recherche sur un buffer. */
    public static function installSearchTags(CData $buffer): void
    {
        $ffi = self::ffi();
        $ffi->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-find',
            'background',
            '#613214',
            null,
        );
        $ffi->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-find-current',
            'background',
            '#a45a00',
            'foreground',
            '#ffffff',
            null,
        );
    }

    /** Installe le tag de ligne ajoutée/modifiée utilisé par le diff éditable. */
    public static function installDiffTags(CData $buffer): void
    {
        self::ffi()->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-diff-add',
            'background',
            '#1f4d2e',
            null,
        );
    }

    public static function installFoldTag(CData $buffer): void
    {
        self::ffi()->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-fold',
            'invisible',
            1,
            null,
        );
    }

    public static function installDiagnosticTags(CData $buffer): void
    {
        self::ffi()->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-diagnostic-error',
            'background',
            '#5a1d1d',
            null,
        );
        self::ffi()->gtk_text_buffer_create_tag(
            $buffer,
            'cyonima-diagnostic-warning',
            'background',
            '#4d421b',
            null,
        );
    }

    public static function applyTagByName(CData $buffer, string $name, int $start, int $end): void
    {
        $ffi = self::ffi();
        $startIter = $ffi->new('CyonimaTextIter');
        $endIter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($startIter), max(0, $start));
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($endIter), max(0, $end));
        $ffi->gtk_text_buffer_apply_tag_by_name(
            $buffer,
            $name,
            FFI::addr($startIter),
            FFI::addr($endIter),
        );
    }

    public static function removeTagByName(CData $buffer, string $name, int $start, int $end): void
    {
        $ffi = self::ffi();
        $startIter = $ffi->new('CyonimaTextIter');
        $endIter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($startIter), max(0, $start));
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($endIter), max(0, $end));
        $ffi->gtk_text_buffer_remove_tag_by_name(
            $buffer,
            $name,
            FFI::addr($startIter),
            FFI::addr($endIter),
        );
    }

    public static function removeTagEverywhere(CData $buffer, string $name): void
    {
        $ffi = self::ffi();
        $start = $ffi->new('CyonimaTextIter');
        $end = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_start_iter($buffer, FFI::addr($start));
        $ffi->gtk_text_buffer_get_end_iter($buffer, FFI::addr($end));
        $ffi->gtk_text_buffer_remove_tag_by_name(
            $buffer,
            $name,
            FFI::addr($start),
            FFI::addr($end),
        );
    }

    public static function hasTagAtOffset(CData $buffer, string $name, int $offset): bool
    {
        $ffi = self::ffi();
        $table = $ffi->gtk_text_buffer_get_tag_table($buffer);

        if ($table === null) {
            return false;
        }

        $tag = $ffi->gtk_text_tag_table_lookup($table, $name);

        if ($tag === null) {
            return false;
        }

        $iter = $ffi->new('CyonimaTextIter');
        $ffi->gtk_text_buffer_get_iter_at_offset($buffer, FFI::addr($iter), max(0, $offset));

        return $ffi->gtk_text_iter_has_tag(FFI::addr($iter), $tag) !== 0;
    }

    private static function insertIter(CData $buffer): CData
    {
        $ffi = self::ffi();
        $iter = $ffi->new('CyonimaTextIter');
        $mark = $ffi->gtk_text_buffer_get_insert($buffer);
        $ffi->gtk_text_buffer_get_iter_at_mark($buffer, FFI::addr($iter), $mark);

        return $iter;
    }

    private static function copy(CData $iter): CData
    {
        $copy = self::ffi()->new('CyonimaTextIter');
        FFI::memcpy(FFI::addr($copy), FFI::addr($iter), self::ITER_SIZE);

        return $copy;
    }

    private static function textBetween(CData $buffer, CData $start, CData $end): string
    {
        $ffi = self::ffi();
        $pointer = $ffi->gtk_text_buffer_get_text($buffer, FFI::addr($start), FFI::addr($end), 1);

        if ($pointer === null) {
            return '';
        }

        $text = FFI::string($pointer);
        $ffi->g_free($pointer);

        return $text;
    }

    private static function isWordChar(int $code): bool
    {
        return ($code >= 48 && $code <= 57)   // 0-9
            || ($code >= 65 && $code <= 90)   // A-Z
            || ($code >= 97 && $code <= 122)  // a-z
            || $code === 95                   // _
            || $code === 36                   // $
            || $code === 92;                  // backslash
    }
}
