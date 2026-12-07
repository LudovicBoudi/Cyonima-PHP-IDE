<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Pont minimal vers GdkPixbuf pour découper une tuile d’un tileset.
 *
 * Utilisé par l’aperçu réel de la palette de l’éditeur de scènes. Les
 * références sont libérées explicitement par `unref`.
 */
final class GdkPixbuf
{
    private static ?FFI $ffi = null;

    private const CDEF = <<<'C'
        void *gdk_pixbuf_new_from_file(const char *filename, void *error);
        void *gdk_pixbuf_new_subpixbuf(void *src, int x, int y, int width, int height);
        int   gdk_pixbuf_get_width(const void *pixbuf);
        int   gdk_pixbuf_get_height(const void *pixbuf);
        void  g_object_unref(void *object);
        C;

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgdk_pixbuf-2.0.so.0');
    }

    public static function fromFile(string $path): ?CData
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $pixbuf = self::ffi()->gdk_pixbuf_new_from_file($path, null);

        return $pixbuf === null ? null : $pixbuf;
    }

    public static function crop(CData $source, int $x, int $y, int $width, int $height): ?CData
    {
        $sourceWidth = self::ffi()->gdk_pixbuf_get_width($source);
        $sourceHeight = self::ffi()->gdk_pixbuf_get_height($source);
        $x = max(0, $x);
        $y = max(0, $y);
        $width = min(max(1, $width), max(0, $sourceWidth - $x));
        $height = min(max(1, $height), max(0, $sourceHeight - $y));

        if ($width <= 0 || $height <= 0) {
            return null;
        }

        $pixbuf = self::ffi()->gdk_pixbuf_new_subpixbuf(
            $source,
            $x,
            $y,
            $width,
            $height,
        );

        return $pixbuf === null ? null : $pixbuf;
    }

    public static function unref(CData $pixbuf): void
    {
        self::ffi()->g_object_unref($pixbuf);
    }
}
