<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;

/**
 * Explorateur de projet simple : une liste plate par répertoire, navigation
 * par activation. Évite GtkTreeView et ses iters, inutiles ici.
 */
final class FileBrowser extends Widget
{
    /** @var list<array{path: string, name: string}> */
    private readonly array $roots;

    private string $root;
    private string $directory;

    private RawListBox $list;
    private RawLabel $pathLabel;

    /** @var list<RawListBoxRow> garde les rows en vie */
    private array $rows = [];

    /** @var list<array{path: string, directory: bool, root: bool}> entrées dans l'ordre des rows */
    private array $entries = [];

    /** @var \Closure(string): void */
    private \Closure $onOpen;

    /**
     * @param string|list<string> $directory une ou plusieurs racines simultanées
     */
    public function __construct(string|array $directory, callable $onOpen)
    {
        $candidates = is_array($directory) ? $directory : [$directory];
        $roots = [];
        $seen = [];

        foreach ($candidates as $candidate) {
            $path = realpath($candidate) ?: $candidate;

            if ($path === '' || isset($seen[$path])) {
                continue;
            }

            $seen[$path] = true;
            $roots[] = ['path' => $path, 'name' => basename($path)];
        }

        if ($roots === []) {
            $fallback = (string) ($candidates[0] ?? '.');
            $roots[] = ['path' => $fallback, 'name' => basename($fallback)];
        }

        $this->roots = $roots;
        $this->root = $roots[0]['path'];
        $this->directory = $this->root;
        $this->onOpen = $onOpen(...);

        parent::__construct(RawBox::new(Orientation::VERTICAL, 6));

        $this->pathLabel = RawLabel::new('.');
        $this->pathLabel->setXalign(0.0);
        $this->pathLabel->addCssClass('browser-path');

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1); // GTK_SELECTION_SINGLE
        $this->list->setActivateOnSingleClick(true);

        // Un clic émet « row-activated » sur la ListBox (pas « activate »
        // sur la row) : gtk_list_box_activate() est interne.
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->activateIndex($wrapped->getIndex());
        });

        $this->raw()->append($this->pathLabel);
        $this->raw()->append($this->list);

        $this->refresh();
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function root(): string
    {
        return $this->root;
    }

    /** @return list<array{path: string, name: string}> */
    public function roots(): array
    {
        return $this->roots;
    }

    public function isMultiRoot(): bool
    {
        return count($this->roots) > 1;
    }

    public function selectRoot(string $path): bool
    {
        $path = realpath($path) ?: $path;

        foreach ($this->roots as $root) {
            if ($root['path'] !== $path) {
                continue;
            }

            $this->root = $path;
            $this->directory = $path;
            $this->refresh();

            return true;
        }

        return false;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function entryCount(): int
    {
        return count($this->rows);
    }

    public function firstFileIndex(): ?int
    {
        foreach ($this->entries as $index => $entry) {
            if (!$entry['directory']) {
                return $index;
            }
        }

        return null;
    }

    /** Simule un clic sur une ligne (même chemin que GTK : row-activated). */
    public function activateRow(int $index): void
    {
        if (isset($this->rows[$index])) {
            $this->list->emit('row-activated', $this->rows[$index]->handle());
        }
    }

    /** Ouvre un fichier comme le ferait un clic (utile aux tests/scénarios). */
    public function open(string $path): void
    {
        ($this->onOpen)($path);
    }

    public function refresh(): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }
        $this->rows = [];
        $this->entries = [];

        $this->pathLabel->setText($this->displayPath());

        $entries = @scandir($this->directory);
        if ($entries === false) {
            return;
        }

        $directories = [];
        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || str_starts_with($entry, '.')) {
                continue;
            }
            $path = $this->directory . '/' . $entry;
            if (is_dir($path)) {
                $directories[] = $entry;
            } else {
                $files[] = $entry;
            }
        }

        sort($directories);
        sort($files);

        if ($this->isMultiRoot()) {
            foreach ($this->roots as $root) {
                $marker = $root['path'] === $this->root ? '● ' : '○ ';
                $this->addRow($marker . $root['name'], $root['path'], true, false, true);
            }
        }

        if ($this->directory !== $this->root) {
            $this->addRow('..', dirname($this->directory), true, true);
        }
        foreach ($directories as $entry) {
            $this->addRow($entry, $this->directory . '/' . $entry, true);
        }
        foreach ($files as $entry) {
            $this->addRow($entry, $this->directory . '/' . $entry, false);
        }
    }

    private function addRow(
        string $entry,
        string $path,
        bool $isDirectory,
        bool $isParent = false,
        bool $isRoot = false,
    ): void {
        $prefix = $isRoot ? '' : ($isDirectory ? '▸ ' : '  ');
        $label = RawLabel::new($prefix . $entry);
        $label->setXalign(0.0);
        $label->addCssClass('file-row');

        $row = RawListBoxRow::new();
        $row->setChild($label);
        $row->setActivatable(true);

        $this->list->append($row);
        $this->rows[] = $row;
        $this->entries[] = [
            'path' => $path,
            'directory' => $isDirectory,
            'root' => $isRoot,
        ];
    }

    private function activateIndex(int $index): void
    {
        $entry = $this->entries[$index] ?? null;
        if ($entry === null) {
            return;
        }

        if ($entry['root'] ?? false) {
            $this->selectRoot($entry['path']);
            return;
        }

        if ($entry['directory']) {
            $this->directory = $entry['path'];
            $this->refresh();
            return;
        }

        ($this->onOpen)($entry['path']);
    }

    private function displayPath(): string
    {
        if ($this->isMultiRoot()) {
            $name = basename($this->root);

            foreach ($this->roots as $root) {
                if ($root['path'] === $this->root) {
                    $name = $root['name'];
                    break;
                }
            }

            if ($this->directory === $this->root) {
                return $name;
            }

            $relative = substr($this->directory, strlen($this->root));

            return $name . '/' . ltrim($relative, '/');
        }

        if ($this->directory === $this->root) {
            return '.';
        }

        $relative = substr($this->directory, strlen($this->root));

        return '.' . ($relative === '' ? '' : $relative);
    }
}
