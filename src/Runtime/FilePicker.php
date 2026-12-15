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
        void  gtk_file_dialog_set_filters(void *dialog, void *filters);
        void  gtk_file_dialog_set_default_filter(void *dialog, void *filter);
        unsigned long gtk_file_filter_get_type(void);
        void *gtk_file_filter_new(void);
        void  gtk_file_filter_set_name(void *filter, const char *name);
        void  gtk_file_filter_add_pattern(void *filter, const char *pattern);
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
    private static ?FFI $gio = null;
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

    private static function gio(): FFI
    {
        return self::$gio ??= FFI::cdef(
            'void *g_list_store_new(unsigned long item_type);'
            . 'void g_list_store_append(void *store, void *item);',
            'libgio-2.0.so.0',
        );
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
        array $filters = [],
    ): void {
        self::open($parent, $title, $onSelected, $initialFolder, $filters);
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
        array $filters = [],
    ): void {
        self::present('open', $parent, $title, $onSelected, $initialFolder, null, $filters);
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
        array $filters = [],
    ): void {
        self::present(
            'save',
            $parent,
            $title,
            $onSelected,
            $initialFolder,
            $initialName,
            $filters,
        );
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
        array $filters = [],
    ): void {
        self::present(
            'folder',
            $parent,
            $title,
            $onSelected,
            $initialFolder,
            null,
            $filters,
        );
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
        array $filters = [],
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

        self::applyFilters($dialog, $filters);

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

    /**
     * @param array<string, list<string>> $filters
     */
    private static function applyFilters(CData $dialog, array $filters): void
    {
        if ($filters === []) {
            return;
        }

        $ffi = self::ffi();
        $store = self::gio()->g_list_store_new($ffi->gtk_file_filter_get_type());

        if ($store === null) {
            return;
        }

        $created = [];
        $default = null;

        foreach ($filters as $name => $patterns) {
            $filter = $ffi->gtk_file_filter_new();

            if ($filter === null) {
                continue;
            }

            $ffi->gtk_file_filter_set_name($filter, (string) $name);

            foreach ((array) $patterns as $pattern) {
                if (!is_string($pattern) || $pattern === '') {
                    continue;
                }

                $ffi->gtk_file_filter_add_pattern($filter, $pattern);

                if (str_starts_with($pattern, '*.')
                    && strlen($pattern) > 2
                    && preg_match('/\.[a-z0-9]+$/', $pattern) === 1) {
                    $ffi->gtk_file_filter_add_pattern($filter, strtoupper($pattern));
                }
            }

            self::gio()->g_list_store_append($store, $filter);
            $created[] = $filter;

            if ($default === null) {
                $default = $filter;
            }
        }

        $ffi->gtk_file_dialog_set_filters($dialog, $store);

        if ($default !== null) {
            $ffi->gtk_file_dialog_set_default_filter($dialog, $default);
        }

        foreach ($created as $filter) {
            $ffi->g_object_unref($filter);
        }

        $ffi->g_object_unref($store);
    }
}
