<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\EventControllerKey as RawEventControllerKey;
use Cyonima\Gtk\Raw\GestureClick as RawGestureClick;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Explorateur de projet.
 *
 * En mode plat (par défaut), une liste par répertoire conserve la navigation
 * historique. En mode arborescent, les dossiers se replient/déplient, les
 * chemins peuvent être épinglés et le clavier navigue dans l’arbre.
 */
final class FileBrowser extends Widget
{
    /** @var list<array{path: string, name: string}> */
    private readonly array $roots;

    private string $root;
    private string $directory;

    private RawListBox $list;
    private RawLabel $pathLabel;
    private RawLabel $pinsLabel;
    private RawEventControllerKey $keyController;

    /** @var list<RawListBoxRow> garde les rows en vie */
    private array $rows = [];

    /**
     * @var list<array{
     *     path: string,
     *     directory: bool,
     *     root: bool,
     *     parent: bool,
     *     depth: int,
     *     expanded: bool,
     *     pinned: bool
     * }> entrées dans l'ordre des rows
     */
    private array $entries = [];

    /** @var array<string, callable> actions du menu contextuel */
    private array $contextActions = [];

    private string $filter = '';

    /** @var (\Closure(): void)|null */
    private ?\Closure $onFilterReset = null;

    private ?RawPopover $contextPopover = null;

    private ?Box $contextMenu = null;

    /** @var list<RawGestureClick> */
    private array $contextGestures = [];

    /** @var array<string, bool> */
    private array $pins = [];

    /** @var array<string, bool> */
    private array $expanded = [];

    private bool $treeMode = false;
    private int $selectedIndex = -1;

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

        $this->pinsLabel = RawLabel::new('ÉPINGLÉS');
        $this->pinsLabel->setXalign(0.0);
        $this->pinsLabel->addCssClass('browser-pins-label');
        $this->pinsLabel->setVisible(false);

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1); // GTK_SELECTION_SINGLE
        $this->list->setActivateOnSingleClick(true);

        // Un clic émet « row-activated » sur la ListBox (pas « activate »
        // sur la row) : gtk_list_box_activate() est interne.
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->activateIndex($wrapped->getIndex());
        });

        $this->keyController = RawEventControllerKey::new();
        $this->keyController->onKeyPressed(
            fn ($controller, int $keyval, int $keycode, int $state): bool => $this->onKey($keyval, $state),
        );
        $this->list->addController($this->keyController);

        $this->raw()->append($this->pathLabel);
        $this->raw()->append($this->pinsLabel);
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

    public function setTreeMode(bool $enabled): static
    {
        if ($enabled === $this->treeMode) {
            return $this;
        }

        $this->treeMode = $enabled;

        if ($enabled) {
            $this->expanded[$this->root] = true;
        }

        $this->refresh();

        return $this;
    }

    public function treeMode(): bool
    {
        return $this->treeMode;
    }

    /** @return list<string> chemins des dossiers dépliés */
    public function expandedPaths(): array
    {
        return array_keys(array_filter($this->expanded));
    }

    public function isExpanded(string $path): bool
    {
        return $this->expanded[$this->normalizePath($path)] ?? false;
    }

    public function expandPath(string $path): bool
    {
        $path = $this->normalizePath($path);

        if (!is_dir($path) || ($this->expanded[$path] ?? false)) {
            return false;
        }

        $this->expanded[$path] = true;
        $this->refresh();

        return true;
    }

    public function collapsePath(string $path): bool
    {
        $path = $this->normalizePath($path);

        if (!is_dir($path) || !($this->expanded[$path] ?? false)) {
            return false;
        }

        unset($this->expanded[$path]);
        $this->refresh();

        return true;
    }

    public function toggleExpanded(string $path): bool
    {
        $path = $this->normalizePath($path);

        if (!is_dir($path)) {
            return false;
        }

        $this->expanded[$path] = !($this->expanded[$path] ?? false);
        $this->refresh();

        return true;
    }

    /** @return list<string> */
    public function pinnedPaths(): array
    {
        $paths = array_keys($this->pins);
        sort($paths, SORT_NATURAL | SORT_FLAG_CASE);

        return $paths;
    }

    public function isPinned(string $path): bool
    {
        return $this->pins[$this->normalizePath($path)] ?? false;
    }

    public function pin(string $path): bool
    {
        $path = $this->normalizePath($path);

        if (!file_exists($path)) {
            return false;
        }

        $this->pins[$path] = true;
        $this->refresh();

        return true;
    }

    public function unpin(string $path): bool
    {
        $path = $this->normalizePath($path);

        if (!isset($this->pins[$path])) {
            return false;
        }

        unset($this->pins[$path]);
        $this->refresh();

        return true;
    }

    public function revealPath(string $path): bool
    {
        $path = $this->normalizePath($path);
        $root = null;

        foreach ($this->roots as $candidate) {
            $candidatePath = $candidate['path'];

            if ($path === $candidatePath || str_starts_with($path, $candidatePath . '/')) {
                $root = $candidatePath;
                break;
            }
        }

        if ($root === null) {
            return false;
        }

        $folder = is_dir($path) ? $path : dirname($path);

        while ($folder !== $root && str_starts_with($folder, $root . '/')) {
            $this->expanded[$folder] = true;
            $parent = dirname($folder);

            if ($parent === $folder) {
                break;
            }

            $folder = $parent;
        }

        $this->expanded[$root] = true;
        $this->directory = is_dir($path) ? $path : dirname($path);
        $this->refresh();
        $index = $this->indexOfPath($path);

        if ($index !== null) {
            $this->selectIndex($index);
        }

        return true;
    }

    public function selectedIndex(): ?int
    {
        $row = $this->list->getSelectedRow();

        if ($row !== null) {
            $index = $row->getIndex();

            if (isset($this->rows[$index])) {
                $this->selectedIndex = $index;

                return $index;
            }
        }

        return $this->selectedIndex >= 0 && isset($this->rows[$this->selectedIndex])
            ? $this->selectedIndex
            : null;
    }

    public function selectIndex(int $index): bool
    {
        if (!isset($this->rows[$index])) {
            return false;
        }

        $this->list->selectRow($this->rows[$index]);
        $this->selectedIndex = $index;

        return true;
    }

    public function selectedPath(): ?string
    {
        $index = $this->selectedIndex();

        return $index === null ? null : ($this->entries[$index]['path'] ?? null);
    }

    public function moveSelection(int $delta): bool
    {
        $count = count($this->rows);

        if ($count === 0) {
            return false;
        }

        $current = $this->selectedIndex();

        if ($current === null) {
            $index = $delta > 0 ? 0 : $count - 1;
        } else {
            $index = ($current + $delta + $count) % $count;
        }

        return $this->selectIndex($index);
    }

    public function activateSelected(): bool
    {
        $index = $this->selectedIndex();

        if ($index === null) {
            return false;
        }

        $this->activateRow($index);

        return true;
    }

    public function toggleSelectedDirectory(): bool
    {
        $index = $this->selectedIndex();

        if ($index === null || !($this->entries[$index]['directory'] ?? false)) {
            return false;
        }

        if (!$this->treeMode) {
            $this->activateRow($index);

            return true;
        }

        return $this->toggleExpanded($this->entries[$index]['path']);
    }

    public function expandSelected(): bool
    {
        $index = $this->selectedIndex();

        if ($index === null || !$this->treeMode || !($this->entries[$index]['directory'] ?? false)) {
            return false;
        }

        return $this->expandPath($this->entries[$index]['path']);
    }

    public function collapseSelected(): bool
    {
        $index = $this->selectedIndex();

        if ($index === null || !$this->treeMode) {
            return false;
        }

        $entry = $this->entries[$index];

        if ($entry['directory'] && $this->isExpanded($entry['path'])) {
            return $this->collapsePath($entry['path']);
        }

        $parentIndex = $this->indexOfPath(dirname($entry['path']));

        if ($parentIndex === null) {
            return false;
        }

        return $this->selectIndex($parentIndex);
    }

    /**
     * Callbacks du menu contextuel (clic droit) : newFile, newFolder,
     * rename, duplicate et delete reçoivent un chemin ; cut/copy aussi ;
     * paste reçoit un dossier et canPaste indique si le presse-papiers est
     * rempli.
     *
     * @param array<string, callable> $actions
     */
    public function setContextActions(array $actions): void
    {
        $this->contextActions = $actions;
    }

    public function setFilter(string $filter): static
    {
        $filter = trim($filter);

        if ($filter === $this->filter) {
            return $this;
        }

        $this->filter = $filter;
        $this->refresh();

        return $this;
    }

    public function clearFilter(): static
    {
        return $this->setFilter('');
    }

    public function filter(): string
    {
        return $this->filter;
    }

    public function onFilterReset(callable $handler): static
    {
        $this->onFilterReset = $handler(...);

        return $this;
    }

    /** @return list<string> chemins des entrées visibles dans l’ordre des rows */
    public function entryPaths(): array
    {
        return array_map(
            static fn (array $entry): string => $entry['path'],
            $this->entries,
        );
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

            if ($this->treeMode) {
                $this->expanded[$path] = true;
            }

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
        $selectedPath = $this->selectedPath();

        if ($this->contextPopover !== null) {
            $this->contextPopover->popdown();
            $this->contextPopover = null;
            $this->contextMenu = null;
        }

        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }
        $this->rows = [];
        $this->entries = [];
        $this->contextGestures = [];
        $this->selectedIndex = -1;

        if (!$this->treeMode || $this->filter !== '') {
            $this->pinsLabel->setVisible(false);
        }

        if ($this->filter !== '') {
            $this->refreshFiltered();
        } elseif ($this->treeMode) {
            $this->refreshTree();
        } else {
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

        if ($selectedPath !== null) {
            $index = $this->indexOfPath($selectedPath);

            if ($index !== null) {
                $this->selectIndex($index);
            }
        }
    }

    private function refreshTree(): void
    {
        foreach (array_keys($this->pins) as $path) {
            if (!file_exists($path)) {
                unset($this->pins[$path]);
            }
        }

        $this->pinsLabel->setVisible($this->pins !== []);
        $this->pathLabel->setText($this->displayPath());

        foreach ($this->pinnedPaths() as $path) {
            $this->addRow(
                '★ ' . $this->pinLabel($path),
                $path,
                is_dir($path),
                false,
                $this->isRootPath($path),
                0,
                true,
                $this->isExpanded($path),
            );
        }

        foreach ($this->roots as $root) {
            $active = $root['path'] === $this->root;
            $label = ($this->isMultiRoot() ? ($active ? '● ' : '○ ') : '') . $root['name'];
            $expanded = $this->isExpanded($root['path']);

            $this->addRow($label, $root['path'], true, false, true, 0, false, $expanded);

            if ($expanded) {
                $this->addTreeChildren($root['path'], 1);
            }
        }
    }

    private function addTreeChildren(string $directory, int $depth): void
    {
        $entries = @scandir($directory);

        if ($entries === false) {
            return;
        }

        $directories = [];
        $files = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || str_starts_with($entry, '.')) {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path) && !is_link($path)) {
                $directories[] = $entry;
            } else {
                $files[] = $entry;
            }
        }

        sort($directories);
        sort($files);

        foreach ($directories as $entry) {
            $path = $directory . '/' . $entry;
            $expanded = $this->isExpanded($path);
            $this->addRow($entry, $path, true, false, false, $depth, false, $expanded);

            if ($expanded) {
                $this->addTreeChildren($path, $depth + 1);
            }
        }

        foreach ($files as $entry) {
            $this->addRow($entry, $directory . '/' . $entry, false, false, false, $depth);
        }
    }

    private function indexOfPath(string $path): ?int
    {
        $path = $this->normalizePath($path);

        foreach ($this->entries as $index => $entry) {
            if ($entry['path'] === $path) {
                return $index;
            }
        }

        return null;
    }

    private function isRootPath(string $path): bool
    {
        foreach ($this->roots as $root) {
            if ($root['path'] === $path) {
                return true;
            }
        }

        return false;
    }

    private function pinLabel(string $path): string
    {
        foreach ($this->roots as $root) {
            if ($path === $root['path']) {
                return $root['name'];
            }

            if (str_starts_with($path, $root['path'] . '/')) {
                $relative = substr($path, strlen($root['path']) + 1);

                return $this->isMultiRoot() ? $root['name'] . '/' . $relative : $relative;
            }
        }

        return basename($path);
    }

    private function normalizePath(string $path): string
    {
        return realpath($path) ?: $path;
    }

    private function refreshFiltered(): void
    {
        $results = [];
        $multi = $this->isMultiRoot();

        foreach ($this->roots as $root) {
            $rootResults = [];
            $this->scanFilter($root['path'], '', $rootResults);

            foreach ($rootResults as [$relative, $path, $isDirectory]) {
                $label = $multi ? $root['name'] . '/' . $relative : $relative;
                $results[] = [$label, $path, $isDirectory];
            }

            if (count($results) >= 500) {
                break;
            }
        }

        usort($results, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        foreach (array_slice($results, 0, 500) as [$label, $path, $isDirectory]) {
            $this->addRow($label, $path, $isDirectory);
        }

        $this->pathLabel->setText('Filtre : ' . count($this->entries) . ' résultat(s)');
    }

    /**
     * @param list<array{0: string, 1: string, 2: bool}> $results
     */
    private function scanFilter(string $directory, string $relative, array &$results): void
    {
        if (count($results) >= 500) {
            return;
        }

        $entries = @scandir($directory);

        if ($entries === false) {
            return;
        }

        $excluded = ['vendor', 'node_modules', 'dist', 'build', 'build-dir', '.git'];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }

            $path = $directory . '/' . $entry;
            $isDirectory = is_dir($path);

            if ($isDirectory && in_array($entry, $excluded, true)) {
                continue;
            }

            $current = $relative === '' ? $entry : $relative . '/' . $entry;

            if (stripos($current, $this->filter) !== false) {
                $results[] = [$current, $path, $isDirectory];

                if (count($results) >= 500) {
                    return;
                }
            }

            if ($isDirectory && !is_link($path)) {
                $this->scanFilter($path, $current, $results);
            }
        }
    }

    private function addRow(
        string $entry,
        string $path,
        bool $isDirectory,
        bool $isParent = false,
        bool $isRoot = false,
        int $depth = 0,
        bool $pinned = false,
        bool $expanded = false,
    ): void {
        if ($this->treeMode && $this->filter === '') {
            $prefix = str_repeat('  ', $depth) . ($isDirectory ? ($expanded ? '▾ ' : '▸ ') : '  ');
        } else {
            $prefix = $isRoot ? '' : ($isDirectory ? '▸ ' : '  ');
        }

        $label = RawLabel::new($prefix . $entry);
        $label->setXalign(0.0);
        $label->addCssClass('file-row');

        $row = RawListBoxRow::new();
        $row->setChild($label);
        $row->setActivatable(true);

        $this->list->append($row);
        $entryIndex = count($this->entries);
        $this->rows[] = $row;
        $this->entries[] = [
            'path' => $path,
            'directory' => $isDirectory,
            'root' => $isRoot,
            'parent' => $isParent,
            'depth' => $depth,
            'expanded' => $expanded,
            'pinned' => $pinned,
        ];

        $gesture = RawGestureClick::new();
        $gesture->setButton(3);
        $gesture->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            function (
                RawGestureClick $click,
                int $press,
                float $x,
                float $y,
            ) use ($entryIndex, $row): void {
                if ($press !== 1) {
                    return;
                }

                $entry = $this->entries[$entryIndex] ?? null;

                if ($entry !== null) {
                    $this->showContextMenu($entry, $row);
                }
            },
            ['int', 'double', 'double'],
            false,
        );
        $row->addController($gesture);
        $this->contextGestures[] = $gesture;
    }

    /**
     * @param array{path: string, directory: bool, root: bool, parent: bool} $entry
     */
    private function showContextMenu(array $entry, RawListBoxRow $row): void
    {
        if ($this->contextPopover !== null) {
            $this->contextPopover->popdown();
            $this->contextPopover = null;
            $this->contextMenu = null;
        }

        $menu = new Box(Orientation::VERTICAL, 2);
        $directory = $entry['directory']
            ? $entry['path']
            : dirname($entry['path']);
        $canManage = !$entry['root'] && !$entry['parent'];

        $add = function (string $label, callable $action) use ($menu): void {
            $button = (new Button($label))->cssClass('flat');
            $button->onClicked(function () use ($action): void {
                if ($this->contextPopover !== null) {
                    $this->contextPopover->popdown();
                    $this->contextPopover = null;
                    $this->contextMenu = null;
                }

                $action();
            });
            $menu->append($button);
        };

        if (!$entry['directory'] && !$entry['parent']) {
            $add('Ouvrir', fn () => ($this->onOpen)($entry['path']));
        } elseif ($entry['directory'] && $canManage) {
            $add('Ouvrir', function () use ($entry): void {
                if ($this->treeMode) {
                    $this->revealPath($entry['path']);

                    return;
                }

                $this->directory = $entry['path'];
                $this->refresh();
            });
        }

        if ($canManage && isset($this->contextActions['duplicate'])) {
            $add('Dupliquer', fn () => ($this->contextActions['duplicate'])($entry['path']));
        }

        if ($canManage && isset($this->contextActions['rename'])) {
            $add('Renommer…', fn () => ($this->contextActions['rename'])($entry['path']));
        }

        if ($canManage && isset($this->contextActions['delete'])) {
            $add('Supprimer…', fn () => ($this->contextActions['delete'])($entry['path']));
        }

        if ($canManage && isset($this->contextActions['cut'])) {
            $add('Couper', fn () => ($this->contextActions['cut'])($entry['path']));
        }

        if ($canManage && isset($this->contextActions['copy'])) {
            $add('Copier', fn () => ($this->contextActions['copy'])($entry['path']));
        }

        if (!$entry['parent'] && $this->treeMode) {
            if ($entry['pinned'] ?? false) {
                $add('Désépingler', fn () => $this->unpin($entry['path']));
            } else {
                $add('Épingler dans l’explorateur', fn () => $this->pin($entry['path']));
            }
        }

        $canPaste = isset($this->contextActions['paste'])
            && (!isset($this->contextActions['canPaste'])
                || (bool) ($this->contextActions['canPaste'])());

        if (!$entry['parent'] && $canPaste) {
            $add('Coller ici', fn () => ($this->contextActions['paste'])($directory));
        }

        if (!$entry['parent'] && isset($this->contextActions['newFile'])) {
            $add('Nouveau fichier…', fn () => ($this->contextActions['newFile'])($directory));
        }

        if (!$entry['parent'] && isset($this->contextActions['newFolder'])) {
            $add('Nouveau dossier…', fn () => ($this->contextActions['newFolder'])($directory));
        }

        if ($menu->raw()->handle === null) {
            return;
        }

        $popover = RawPopover::new();
        $popover->setHasArrow(true);
        $popover->setAutohide(true);
        $popover->setParent($row);
        $popover->setChild($menu->raw());
        $this->contextPopover = $popover;
        $this->contextMenu = $menu;
        $popover->popup();
    }

    private function activateIndex(int $index): void
    {
        $entry = $this->entries[$index] ?? null;
        if ($entry === null) {
            return;
        }

        if ($entry['root'] ?? false) {
            $this->selectRoot($entry['path']);

            if ($this->treeMode && !$this->isExpanded($entry['path'])) {
                $this->expandPath($entry['path']);
            }

            return;
        }

        if ($entry['directory']) {
            if ($this->filter !== '') {
                $this->filter = '';

                if ($this->treeMode) {
                    $this->revealPath($entry['path']);
                } else {
                    $this->directory = $entry['path'];
                    $this->refresh();
                }

                if ($this->onFilterReset !== null) {
                    ($this->onFilterReset)();
                }

                return;
            }

            if ($this->treeMode) {
                $this->directory = $entry['path'];
                $this->toggleExpanded($entry['path']);

                return;
            }

            $this->directory = $entry['path'];
            $this->refresh();
            return;
        }

        ($this->onOpen)($entry['path']);
    }

    private function onKey(int $keyval, int $state): bool
    {
        if ($keyval === 0xff52) { // Haut
            return $this->moveSelection(-1);
        }

        if ($keyval === 0xff54) { // Bas
            return $this->moveSelection(1);
        }

        if ($keyval === 0xff51) { // Gauche
            return $this->collapseSelected();
        }

        if ($keyval === 0xff53) { // Droite
            return $this->expandSelected();
        }

        if ($keyval === 0xff0d || $keyval === 0xff8d) { // Entrée
            return $this->activateSelected();
        }

        if ($keyval === 0x20) { // Espace
            return $this->toggleSelectedDirectory();
        }

        if ($keyval === 0xffbf) { // F2
            return $this->runContextAction('rename');
        }

        if ($keyval === 0xffff) { // Suppr
            return $this->runContextAction('delete');
        }

        return false;
    }

    private function runContextAction(string $action): bool
    {
        $index = $this->selectedIndex();

        if ($index === null || !isset($this->contextActions[$action])) {
            return false;
        }

        $entry = $this->entries[$index];

        if ($entry['parent']) {
            return false;
        }

        ($this->contextActions[$action])($entry['path']);

        return true;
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
