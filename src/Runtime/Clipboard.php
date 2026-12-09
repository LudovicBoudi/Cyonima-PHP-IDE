<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;
use Throwable;

/**
 * Presse-papiers natif GTK4 (`GdkClipboard`).
 *
 * L’écriture est synchrone ; la lecture est asynchrone et rend le texte via
 * une callback. Les closures C sont conservées jusqu’à la réponse.
 */
final class Clipboard
{
    private const CDEF = <<<'C'
        typedef void (*CyonimaClipboardCallback)(void*, void*, void*);
        void *gdk_display_get_default(void);
        void *gdk_display_get_clipboard(void *display);
        void  gdk_clipboard_set_text(void *clipboard, const char *text);
        void  gdk_clipboard_read_text_async(void *clipboard, void *cancellable, CyonimaClipboardCallback callback, void *data);
        char *gdk_clipboard_read_text_finish(void *clipboard, void *result, void *error);
        void  g_free(void *pointer);
        C;

    private static ?FFI $ffi = null;
    private static int $nextId = 0;

    /** @var array<int, \Closure> */
    private static array $closures = [];

    /** @var array<int, callable(string): void> */
    private static array $callbacks = [];

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    public static function setText(string $text): bool
    {
        $clipboard = self::clipboard();

        if ($clipboard === null) {
            return false;
        }

        self::ffi()->gdk_clipboard_set_text($clipboard, $text);

        return true;
    }

    /**
     * @param callable(string): void $onText
     */
    public static function readText(callable $onText): bool
    {
        $clipboard = self::clipboard();

        if ($clipboard === null) {
            return false;
        }

        $id = ++self::$nextId;
        self::$callbacks[$id] = $onText(...);

        $callback = function ($source, $result) use ($id, $clipboard): void {
            $handler = self::$callbacks[$id] ?? null;
            unset(self::$callbacks[$id], self::$closures[$id]);

            if ($handler === null) {
                return;
            }

            $text = '';

            try {
                $value = self::ffi()->gdk_clipboard_read_text_finish(
                    $clipboard,
                    $result,
                    null,
                );

                if ($value !== null) {
                    $text = (string) $value;
                    self::ffi()->g_free($value);
                }
            } catch (Throwable $exception) {
                Errors::report($exception, 'clipboard');
            }

            try {
                $handler($text);
            } catch (Throwable $exception) {
                Errors::report($exception, 'clipboard');
            }
        };

        self::$closures[$id] = $callback;
        self::ffi()->gdk_clipboard_read_text_async($clipboard, null, $callback, null);

        return true;
    }

    private static function clipboard(): ?CData
    {
        $display = self::ffi()->gdk_display_get_default();

        if ($display === null) {
            return null;
        }

        $clipboard = self::ffi()->gdk_display_get_clipboard($display);

        return $clipboard === null ? null : $clipboard;
    }
}
