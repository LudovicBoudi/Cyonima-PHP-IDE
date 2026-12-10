<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Accès minimal à la gouttière gauche de GtkSourceView.
 *
 * Les liaisons générées n’exposent pas `GtkSourceGutter` ; ce helper garde les
 * appels FFI dans le runtime.
 */
final class GtkSourceGutter
{
    /** GtkTextWindowType::GTK_TEXT_WINDOW_LEFT */
    public const WINDOW_LEFT = 3;

    private const CDEF = <<<'C'
        void *gtk_source_view_get_gutter(void *view, int window_type);
        void *gtk_widget_add_controller(void *widget, void *controller);
        C;

    private static ?FFI $ffi = null;

    public static function left(CData $view): ?CData
    {
        $gutter = self::ffi()->gtk_source_view_get_gutter($view, self::WINDOW_LEFT);

        return $gutter === null ? null : $gutter;
    }

    public static function addController(CData $widget, CData $controller): void
    {
        self::ffi()->gtk_widget_add_controller($widget, $controller);
    }

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtksourceview-5.so.0');
    }
}
