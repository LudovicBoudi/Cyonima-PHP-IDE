<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/** Contrôle de l’état d’une fenêtre GTK (maximisation, plein écran). */
final class GtkWindow
{
    private static ?FFI $ffi = null;

    private const CDEF = <<<'C'
        void gtk_window_maximize(void *window);
        void gtk_window_unmaximize(void *window);
        void gtk_window_fullscreen(void *window);
        void gtk_window_unfullscreen(void *window);
        int  gtk_window_is_maximized(void *window);
        int  gtk_window_is_fullscreen(void *window);
        C;

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    public static function maximize(CData $window): void
    {
        self::ffi()->gtk_window_maximize($window);
    }

    public static function unmaximize(CData $window): void
    {
        self::ffi()->gtk_window_unmaximize($window);
    }

    public static function fullscreen(CData $window): void
    {
        self::ffi()->gtk_window_fullscreen($window);
    }

    public static function unfullscreen(CData $window): void
    {
        self::ffi()->gtk_window_unfullscreen($window);
    }

    public static function isMaximized(CData $window): bool
    {
        return self::ffi()->gtk_window_is_maximized($window) !== 0;
    }

    public static function isFullscreen(CData $window): bool
    {
        return self::ffi()->gtk_window_is_fullscreen($window) !== 0;
    }
}
