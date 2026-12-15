<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Marques GtkSourceView pour les diagnostics et les chevrons de pliage.
 *
 * Les liaisons générées n’exposent pas `GtkSourceMarkAttributes` ; on garde
 * donc les appels FFI ici, comme `GtkText` pour les buffers. Les marques
 * portent un nom déterministe et sont supprimées par nom.
 */
final class GtkSourceMarks
{
    public const CATEGORY_ERROR = 'cyonima-diagnostic-error';
    public const CATEGORY_WARNING = 'cyonima-diagnostic-warning';
    public const CATEGORY_FOLD_OPEN = 'cyonima-fold-open';
    public const CATEGORY_FOLD_CLOSED = 'cyonima-fold-closed';
    public const CATEGORY_BREAKPOINT = 'cyonima-breakpoint';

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
            self::CATEGORY_FOLD_OPEN => 'go-down-symbolic',
            self::CATEGORY_FOLD_CLOSED => 'go-next-symbolic',
            self::CATEGORY_BREAKPOINT => 'media-record-symbolic',
        ];

        foreach ($categories as $category => $icon) {
            $attributes = $ffi->gtk_source_mark_attributes_new();
            $ffi->gtk_source_mark_attributes_set_icon_name($attributes, $icon);
            $ffi->gtk_source_view_set_mark_attributes($view, $category, $attributes, 0);
        }
    }

    public static function addMark(CData $buffer, int $line, string $category, string $name): bool
    {
        $ffi = self::ffi();
        $key = self::key($buffer);

        if ($ffi->gtk_text_buffer_get_mark($buffer, $name) !== null) {
            return false;
        }

        $iter = $ffi->new('CyonimaMarkIter');
        $ffi->gtk_text_buffer_get_iter_at_line(
            $buffer,
            FFI::addr($iter),
            max(0, $line),
        );
        $mark = $ffi->gtk_source_buffer_create_source_mark(
            $buffer,
            $name,
            $category,
            FFI::addr($iter),
        );

        if ($mark === null) {
            return false;
        }

        self::$marks[$key][] = $name;

        return true;
    }

    public static function removeMark(CData $buffer, string $name): void
    {
        $ffi = self::ffi();
        $mark = $ffi->gtk_text_buffer_get_mark($buffer, $name);

        if ($mark === null) {
            return;
        }

        $ffi->gtk_text_buffer_delete_mark($buffer, $mark);
        $key = self::key($buffer);

        if (isset(self::$marks[$key])) {
            self::$marks[$key] = array_values(array_filter(
                self::$marks[$key],
                static fn (string $candidate): bool => $candidate !== $name,
            ));
        }
    }

    /** @param list<int> $lines lignes 0-based */
    public static function set(CData $buffer, array $lines, int $severity = 1): void
    {
        self::clear($buffer);
        $category = $severity === 1 ? self::CATEGORY_ERROR : self::CATEGORY_WARNING;

        foreach ($lines as $line) {
            $line = max(0, $line);
            self::addMark(
                $buffer,
                $line,
                $category,
                sprintf('cyonima-diag-%d-%d', $severity, $line),
            );
        }
    }

    /** @param list<int> $lines lignes 0-based */
    public static function setBreakpoints(CData $buffer, array $lines): void
    {
        self::clearBreakpoints($buffer);

        foreach (array_unique($lines) as $line) {
            $line = max(0, $line);
            self::addMark(
                $buffer,
                $line,
                self::CATEGORY_BREAKPOINT,
                sprintf('cyonima-breakpoint-%d', $line),
            );
        }
    }

    public static function clearBreakpoints(CData $buffer): void
    {
        $key = self::key($buffer);

        if (!isset(self::$marks[$key])) {
            return;
        }

        $names = self::$marks[$key];

        foreach ($names as $name) {
            if (str_starts_with($name, 'cyonima-breakpoint-')) {
                self::removeMark($buffer, $name);
            }
        }
    }

    public static function countBreakpoints(CData $buffer): int
    {
        return count(array_filter(
            self::$marks[self::key($buffer)] ?? [],
            static fn (string $name): bool => str_starts_with($name, 'cyonima-breakpoint-'),
        ));
    }

    public static function clear(CData $buffer): void
    {
        $key = self::key($buffer);

        if (!isset(self::$marks[$key])) {
            return;
        }

        $names = self::$marks[$key];
        unset(self::$marks[$key]);

        foreach ($names as $name) {
            if (!str_starts_with($name, 'cyonima-diag-')) {
                continue;
            }

            self::removeMark($buffer, $name);
        }
    }

    public static function count(CData $buffer): int
    {
        $prefix = 'cyonima-diag-';

        return count(array_filter(
            self::$marks[self::key($buffer)] ?? [],
            static fn (string $name): bool => str_starts_with($name, $prefix),
        ));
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
