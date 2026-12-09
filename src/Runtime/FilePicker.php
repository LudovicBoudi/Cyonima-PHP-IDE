<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;
use Throwable;

/**
 * Sélecteur de fichier natif GTK4 (`GtkFileDialog`).
 *
 * Les dialogues sont asynchrones : la callback reçoit le chemin choisi.
 * Les objets GTK et la closure C sont conservés jusqu'à la réponse pour
 * éviter un ramasse-miettes prématuré.
 */
final class FilePicker
{
    private const CDEF = <<<'C'
        typedef void (*CyonimaFileCallback)(void*, void*, void*);
        void *gtk_file_dialog_new(void);
        void  gtk_file_dialog_set_title(void *dialog, const char *title);
        void  gtk_file_dialog_set_modal(void *dialog, int modal);
        void  gtk_file_dialog_set_initial_folder(void *dialog, void *folder);
        void  gtk_file_dialog_set_initial_name(void *dialog, const char *name);
        void  gtk_file_dialog_open(void *dialog, void *parent, void *cancellable, CyonimaFileCallback callback, void *data);
        void *gtk_file_dialog_open_finish(void *dialog, void *result, void *error);
        void  gtk_file_dialog_save(void *dialog, void *parent, void *cancellable, CyonimaFileCallback callback, void *data);
        void *gtk_file_dialog_save_finish(void *dialog, void *result, void *error);
        void  gtk_file_dialog_select_folder(void *dialog, void *parent, void *cancellable, CyonimaFileCallback callback, void *data);
        void *gtk_file_dialog_select_folder_finish(void *dialog, void *result, void *error);
        void *g_file_new_for_path(const char *path);
        char *g_file_get_path(void *file);
        void  g_free(void *pointer);
        void  g_object_unref(void *object);
        C;

    private static ?FFI $ffi = null;
    private static int $nextId = 0;

    /** @var array<int, CData> */
    private static array $dialogs = [];

    /** @var array<int, \Closure> */
    private static array $closures = [];

    /** @var array<int, callable(string): void> */
    private static array $callbacks = [];

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(self::CDEF, 'libgtk-4.so.1');
    }

    /**
     * Ancien nom conservé pour les appelants existants.
     *
     * @param CData $parent fenêtre GTK parente (handle)
     * @param callable(string): void $onSelected
     */
    public static function choose(
        CData $parent,
        string $title,
        callable $onSelected,
        ?string $initialFolder = null,
    ): void {
        self::open($parent, $title, $onSelected, $initialFolder);
    }

    /**
     * @param CData $parent fenêtre GTK parente (handle)
     * @param callable(string): void $onSelected
     */
    public static function open(
        CData $parent,
        string $title,
        callable $onSelected,
        ?string $initialFolder = null,
    ): void {
        self::present('open', $parent, $title, $onSelected, $initialFolder, null);
    }

    /**
     * @param CData $parent fenêtre GTK parente (handle)
     * @param callable(string): void $onSelected
     */
    public static function save(
        CData $parent,
        string $title,
        callable $onSelected,
        ?string $initialName = null,
        ?string $initialFolder = null,
    ): void {
        self::present('save', $parent, $title, $onSelected, $initialFolder, $initialName);
    }

    /**
     * @param CData $parent fenêtre GTK parente (handle)
     * @param callable(string): void $onSelected
     */
    public static function selectFolder(
        CData $parent,
        string $title,
        callable $onSelected,
        ?string $initialFolder = null,
    ): void {
        self::present('folder', $parent, $title, $onSelected, $initialFolder, null);
    }

    /**
     * @param callable(string): void $onSelected
     */
    private static function present(
        string $kind,
        CData $parent,
        string $title,
        callable $onSelected,
        ?string $initialFolder,
        ?string $initialName,
    ): void {
        $ffi = self::ffi();
        $dialog = $ffi->gtk_file_dialog_new();

        if ($dialog === null) {
            return;
        }

        $ffi->gtk_file_dialog_set_title($dialog, $title);
        $ffi->gtk_file_dialog_set_modal($dialog, 1);

        if ($initialFolder !== null && $initialFolder !== '') {
            $folder = $ffi->g_file_new_for_path($initialFolder);

            if ($folder !== null) {
                $ffi->gtk_file_dialog_set_initial_folder($dialog, $folder);
                $ffi->g_object_unref($folder);
            }
        }

        if ($kind === 'save' && $initialName !== null && $initialName !== '') {
            $ffi->gtk_file_dialog_set_initial_name($dialog, $initialName);
        }

        $id = ++self::$nextId;
        self::$dialogs[$id] = $dialog;
        self::$callbacks[$id] = $onSelected(...);

        $callback = function ($source, $result) use ($id, $kind): void {
            $dialog = self::$dialogs[$id] ?? null;
            $handler = self::$callbacks[$id] ?? null;
            unset(self::$dialogs[$id], self::$callbacks[$id], self::$closures[$id]);

            if ($dialog === null) {
                return;
            }

            $path = null;

            try {
                if ($handler !== null) {
                    $file = match ($kind) {
                        'save' => self::ffi()->gtk_file_dialog_save_finish(
                            $dialog,
                            $result,
                            null,
                        ),
                        'folder' => self::ffi()->gtk_file_dialog_select_folder_finish(
                            $dialog,
                            $result,
                            null,
                        ),
                        default => self::ffi()->gtk_file_dialog_open_finish(
                            $dialog,
                            $result,
                            null,
                        ),
                    };

                    if ($file !== null) {
                        $selected = self::ffi()->g_file_get_path($file);

                        if (is_string($selected) && $selected !== '') {
                            $path = $selected;
                        }

                        self::ffi()->g_free($selected);
                        self::ffi()->g_object_unref($file);
                    }
                }
            } catch (Throwable $exception) {
                Errors::report($exception, 'file-picker');
            } finally {
                self::ffi()->g_object_unref($dialog);
            }

            if ($path !== null && $handler !== null) {
                try {
                    $handler($path);
                } catch (Throwable $exception) {
                    Errors::report($exception, 'file-picker');
                }
            }
        };

        self::$closures[$id] = $callback;

        match ($kind) {
            'save' => $ffi->gtk_file_dialog_save($dialog, $parent, null, $callback, null),
            'folder' => $ffi->gtk_file_dialog_select_folder(
                $dialog,
                $parent,
                null,
                $callback,
                null,
            ),
            default => $ffi->gtk_file_dialog_open($dialog, $parent, null, $callback, null),
        };
    }
}
