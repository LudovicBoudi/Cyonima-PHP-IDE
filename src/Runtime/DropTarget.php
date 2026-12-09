<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Glisser-déposer de fichiers GTK4 (`GtkDropTarget`).
 *
 * Le contrôleur est ajouté au widget cible et reste attaché pour la durée de
 * vie de la fenêtre. Les callbacks sont conservés en mémoire statique.
 */
final class DropTarget
{
    private const CDEF = <<<'C'
        typedef int (*CyonimaDropCallback)(void*, void*, double, double, void*);
        unsigned long gdk_file_list_get_type(void);
        void *gtk_drop_target_new(unsigned long type, int actions);
        void  gtk_widget_add_controller(void *widget, void *controller);
        void  g_signal_connect_data(void *instance, const char *signal, CyonimaDropCallback callback, void *data, void *destroy, int flags);
        void *gdk_file_list_get_files(void *list);
        char *g_file_get_path(void *file);
        void  g_free(void *pointer);
        C;

    private const CDEF_GOBJECT = <<<'C'
        void *g_value_get_boxed(void *value);
        C;

    private const CDEF_GLIB = <<<'C'
        unsigned int g_slist_length(void *list);
        void *g_slist_nth_data(void *list, unsigned int index);
        void  g_slist_free(void *list);
        C;

    private static ?FFI $ffi = null;
    private static ?FFI $gobject = null;
    private static ?FFI $glib = null;
    private static int $nextId = 0;

    /** @var array<int, \Closure> */
    private static array $closures = [];

    /** @var array<int, callable(string): void> */
    private static array $handlers = [];

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    private static function gobject(): FFI
    {
        return self::$gobject ??= FFI::cdef(
            self::CDEF_GOBJECT,
            'libgobject-2.0.so.0',
        );
    }

    private static function glib(): FFI
    {
        return self::$glib ??= FFI::cdef(self::CDEF_GLIB, 'libglib-2.0.so.0');
    }

    /**
     * @param CData $widget handle GTK du widget cible
     * @param callable(string): void $onFile
     */
    public static function attach(CData $widget, callable $onFile): bool
    {
        $ffi = self::ffi();
        $target = $ffi->gtk_drop_target_new(
            $ffi->gdk_file_list_get_type(),
            1, // GDK_ACTION_COPY
        );

        if ($target === null) {
            return false;
        }

        $id = ++self::$nextId;
        self::$handlers[$id] = $onFile(...);

        $callback = function (
            $target,
            $value,
            float $x,
            float $y,
            $data,
        ) use ($id): int {
            $handler = self::$handlers[$id] ?? null;

            if ($handler === null) {
                return 0;
            }

            $list = self::gobject()->g_value_get_boxed($value);

            if ($list === null) {
                return 0;
            }

            $files = self::ffi()->gdk_file_list_get_files($list);

            if ($files === null) {
                return 0;
            }

            $count = self::glib()->g_slist_length($files);
            $handled = 0;

            for ($index = 0; $index < $count; $index++) {
                $file = self::glib()->g_slist_nth_data($files, $index);

                if ($file === null) {
                    continue;
                }

                $path = self::ffi()->g_file_get_path($file);

                if (is_string($path) && $path !== '') {
                    $handler($path);
                    $handled = 1;
                }

                self::ffi()->g_free($path);
            }

            self::glib()->g_slist_free($files);

            return $handled;
        };

        self::$closures[$id] = $callback;
        $ffi->g_signal_connect_data($target, 'drop', $callback, null, null, 0);
        $ffi->gtk_widget_add_controller($widget, $target);

        return true;
    }
}
