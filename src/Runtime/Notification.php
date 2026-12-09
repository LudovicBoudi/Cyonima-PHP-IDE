<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;

/**
 * Notifications système via `GNotification`.
 *
 * L’application doit être un `GApplication` enregistré (cas de
 * `AdwApplication`) pour que `g_application_send_notification` fonctionne.
 */
final class Notification
{
    private const CDEF = <<<'C'
        void *g_notification_new(const char *title);
        void  g_notification_set_body(void *notification, const char *body);
        void  g_application_send_notification(void *application, const char *id, void *notification);
        void  g_object_unref(void *object);
        C;

    private static ?FFI $ffi = null;
    private static ?FFI $gobject = null;

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgio-2.0.so.0');
    }

    private static function gobject(): FFI
    {
        return self::$gobject ??= FFI::cdef(
            'void g_object_unref(void *object);',
            'libgobject-2.0.so.0',
        );
    }

    /**
     * @param CData $application handle `GApplication`
     */
    public static function send(
        CData $application,
        string $title,
        string $body = '',
        ?string $id = null,
    ): bool {
        $notification = self::ffi()->g_notification_new($title);

        if ($notification === null) {
            return false;
        }

        if ($body !== '') {
            self::ffi()->g_notification_set_body($notification, $body);
        }

        self::ffi()->g_application_send_notification(
            $application,
            $id,
            $notification,
        );
        self::gobject()->g_object_unref($notification);

        return true;
    }
}
