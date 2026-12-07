<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Création d’images GTK à partir d’un nom d’icône du thème.
 *
 * `GtkImage::new_from_icon_name` n’est pas encore exposé par le générateur de
 * bindings ; ce pont minimal reste dans le runtime, pas dans la couche UI.
 */
final class GtkIcon
{
    private static ?FFI $ffi = null;

    private const CDEF = <<<'C'
        void *gtk_image_new_from_icon_name(const char *icon_name);
        void *gtk_image_new_from_pixbuf(void *pixbuf);
        C;

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    public static function newImage(string $iconName): CData
    {
        $pointer = self::ffi()->gtk_image_new_from_icon_name($iconName);

        if ($pointer === null) {
            return self::newImage('image-missing-symbolic');
        }

        return $pointer;
    }

    public static function newImageFromPixbuf(CData $pixbuf): CData
    {
        return self::ffi()->gtk_image_new_from_pixbuf($pixbuf);
    }
}
