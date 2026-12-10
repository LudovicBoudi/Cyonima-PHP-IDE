<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Marques GtkSourceView pour les diagnostics dans la marge gauche.
 *
 * Les liaisons générées n’exposent pas `GtkSourceMarkAttributes` ; on garde
 * donc les appels FFI ici, comme `GtkText` pour les buffers. Une marque est
 * créée par ligne (0-based) et supprimée avec le buffer.
 */
final class GtkSourceMarks
{
    public const CATEGORY_ERROR = 'cyonima-diagnostic-error';
    public const CATEGORY_WARNING = 'cyonima-diagnostic-warning';

    private const CDEF = <<<'C'
        typedef struct { long _alignment; char data[72]; } CyonimaMarkIter;

        void  gtk_text_buffer_get_iter_at_line(
            void *buffer, CyonimaMarkIter *iter, int line_number);
        void *gtk_source_buffer_create_source_mark(
            void *buffer, const char *name, const char *category, const CyonimaMarkIter *iter);
        void *gtk_source_mark_attributes_new(void);
        void  gtk_source_mark_attributes_set_icon_name(void *attributes, const char *icon_name);
        void  gtk_source_view_set_mark_attributes(
            void *view, const char *category, void *attributes, int priority);
        void  gtk_text_buffer_delete_mark(void *buffer, void *mark);
        void *gtk_text_buffer_get_mark(void *buffer, const char *name);
        C;

    private static ?FFI $ffi = null;

    /** @var array<int, list<string>> noms de marques par adresse de buffer */
    private static array $marks = [];

    public static function installView(CData $view): void
    {
        $ffi = self::ffi();
        $categories = [
            self::CATEGORY_ERROR => 'dialog-error-symbolic',
            self::CATEGORY_WARNING => 'dialog-warning-symbolic',
        ];

        foreach ($categories as $category => $icon) {
            $attributes = $ffi->gtk_source_mark_attributes_new();
            $ffi->gtk_source_mark_attributes_set_icon_name($attributes, $icon);
            $ffi->gtk_source_view_set_mark_attributes($view, $category, $attributes, 0);
        }
    }

    /** @param list<int> $lines lignes 0-based */
    public static function set(CData $buffer, array $lines, int $severity = 1): void
    {
        self::clear($buffer);
        $category = $severity === 1 ? self::CATEGORY_ERROR : self::CATEGORY_WARNING;
        $ffi = self::ffi();
        $key = self::key($buffer);

        foreach ($lines as $line) {
            $line = max(0, $line);
            $name = sprintf('cyonima-diag-%d-%d', $severity, $line);
            $iter = $ffi->new('CyonimaMarkIter');
            $ffi->gtk_text_buffer_get_iter_at_line(
                $buffer,
                FFI::addr($iter),
                $line,
            );
            $mark = $ffi->gtk_source_buffer_create_source_mark(
                $buffer,
                $name,
                $category,
                FFI::addr($iter),
            );

            if ($mark !== null) {
                self::$marks[$key][] = $name;
            }
        }
    }

    public static function clear(CData $buffer): void
    {
        $key = self::key($buffer);

        if (!isset(self::$marks[$key])) {
            return;
        }

        $ffi = self::ffi();

        foreach (self::$marks[$key] as $name) {
            $mark = $ffi->gtk_text_buffer_get_mark($buffer, $name);

            if ($mark !== null) {
                $ffi->gtk_text_buffer_delete_mark($buffer, $mark);
            }
        }

        unset(self::$marks[$key]);
    }

    public static function count(CData $buffer): int
    {
        return count(self::$marks[self::key($buffer)] ?? []);
    }

    private static function key(CData $buffer): int
    {
        return (int) FFI::cast('uintptr_t', $buffer)->cdata;
    }

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtksourceview-5.so.0');
    }
}
