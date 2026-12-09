<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\ProjectSearch;
use Cyonima\Runtime\ProjectSearchIndex;

/**
 * Panneau de recherche projet : requête, options, résultats, remplacement.
 * Chaque résultat s'ouvre à la ligne exacte dans l'éditeur.
 */
final class SearchPanel extends Widget
{
    private const OPTION_LABELS = [
        'caseSensitive' => 'Respecter la casse',
        'wholeWord' => 'Mot entier',
        'regex' => 'Expression régulière',
    ];

    private readonly string $root;

    /** @var list<string> */
    private readonly array $roots;

    /** @var list<ProjectSearchIndex> */
    private readonly array $indexes;
    private Entry $entry;
    private Button $button;
    private Entry $replaceEntry;
    private Button $replaceButton;
    private Button $caseButton;
    private Button $wordButton;
    private Button $regexButton;
    private RawLabel $countLabel;
    private RawListBox $list;

    /** @var array{caseSensitive: bool, wholeWord: bool, regex: bool} */
    private array $options = [
        'caseSensitive' => false,
        'wholeWord' => false,
        'regex' => false,
    ];

    /** @var list<RawListBoxRow> */
    private array $rows = [];

    /** @var list<array{path: string, display: string, line: int, column: int}> */
    private array $results = [];

    /** @var \Closure(string, int): void */
    private \Closure $onOpen;

    /** @var (\Closure(array{files: list<array{path: string, count: int}>, changes: int, replacements: int}): void)|null */
    private ?\Closure $onReplaced;

    /** @var (\Closure(array{files: list<array{path: string, count: int, diff: string}>, changes: int, replacements: int, diff: string}): void)|null */
    private ?\Closure $onPreview;

    /**
     * @param string|list<string> $root une ou plusieurs racines de recherche
     */
    public function __construct(
        string|array $root,
        callable $onOpen,
        ?callable $onReplaced = null,
        ?callable $onPreview = null,
    ) {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 6));

        $roots = [];

        foreach (is_array($root) ? $root : [$root] as $candidate) {
            $path = realpath($candidate) ?: $candidate;

            if ($path !== '' && !in_array($path, $roots, true)) {
                $roots[] = $path;
            }
        }

        if ($roots === []) {
            $roots[] = is_array($root) ? (string) ($root[0] ?? '.') : $root;
        }

        $this->roots = $roots;
        $this->root = $roots[0];
        $this->indexes = array_map(
            static fn (string $path): ProjectSearchIndex => new ProjectSearchIndex($path),
            $this->roots,
        );
        $this->onOpen = $onOpen(...);
        $this->onReplaced = $onReplaced === null ? null : $onReplaced(...);
        $this->onPreview = $onPreview === null ? null : $onPreview(...);

        $this->entry = (new Entry('Rechercher dans le projet'))
            ->onActivate(fn (): int => $this->runSearch());
        $this->button = (new Button('Rechercher'))
            ->onClicked(fn (): int => $this->runSearch());

        $searchToolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('search-toolbar')
            ->append($this->entry->expand(), $this->button);

        $this->caseButton = $this->makeOptionButton('caseSensitive', 'Aa');
        $this->wordButton = $this->makeOptionButton('wholeWord', 'Ab|');
        $this->regexButton = $this->makeOptionButton('regex', '.*');

        $optionsRow = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('search-options')
            ->append($this->caseButton, $this->wordButton, $this->regexButton);

        $this->replaceEntry = new Entry('Remplacer par');
        $previewButton = (new Button('Aperçu'))
            ->tooltip('Afficher le diff avant remplacement')
            ->onClicked(fn (): array => $this->previewAll());
        $this->replaceButton = (new Button('Tout remplacer'))
            ->tooltip('Remplacer toutes les occurrences dans le projet')
            ->onClicked(fn (): array => $this->replaceAll());

        $replaceToolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('search-toolbar')
            ->append(
                $this->replaceEntry->expand(),
                $previewButton,
                $this->replaceButton,
            );

        $this->countLabel = RawLabel::new('0 résultat');
        $this->countLabel->setXalign(0.0);
        $this->countLabel->addCssClass('search-count');

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1);
        $this->list->setActivateOnSingleClick(true);
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->activateIndex($wrapped->getIndex());
        });

        $this->raw()->append($searchToolbar->raw());
        $this->raw()->append($optionsRow->raw());
        $this->raw()->append($this->countLabel);
        $this->raw()->append($this->list);
        $this->raw()->append($replaceToolbar->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function query(): string
    {
        return $this->entry->text();
    }

    public function setQuery(string $query): static
    {
        $this->entry->setText($query);
        return $this;
    }

    public function replacement(): string
    {
        return $this->replaceEntry->text();
    }

    public function setReplacement(string $text): static
    {
        $this->replaceEntry->setText($text);
        return $this;
    }

    public function resultCount(): int
    {
        return count($this->results);
    }

    /** @return array{caseSensitive: bool, wholeWord: bool, regex: bool} */
    public function options(): array
    {
        return $this->options;
    }

    public function setOption(string $key, bool $value): static
    {
        if (!array_key_exists($key, $this->options)) {
            return $this;
        }

        $button = match ($key) {
            'caseSensitive' => $this->caseButton,
            'wholeWord' => $this->wordButton,
            'regex' => $this->regexButton,
        };

        $this->options[$key] = $value;

        if ($value) {
            $button->cssClass('active');
        } else {
            $button->removeCssClass('active');
        }

        return $this;
    }

    public function focus(): void
    {
        $this->entry->raw()->grabFocus();
    }

    public function refresh(): void
    {
        $this->search($this->entry->text());
    }

    /** @return array{files: int, lines: int, scanned: int} */
    public function indexStats(): array
    {
        $stats = ['files' => 0, 'lines' => 0, 'scanned' => 0];

        foreach ($this->indexes as $index) {
            $current = $index->stats();

            foreach ($stats as $key => $value) {
                $stats[$key] = $value + (int) ($current[$key] ?? 0);
            }
        }

        return $stats;
    }

    /** @return list<string> */
    public function roots(): array
    {
        return $this->roots;
    }

    public function search(string $query): int
    {
        $this->clearResults();

        $multiple = count($this->roots) > 1;
        $remaining = 200;

        foreach ($this->indexes as $rootIndex => $index) {
            if ($remaining <= 0) {
                break;
            }

            try {
                $matches = $index->search($query, $remaining, $this->options);
            } catch (\InvalidArgumentException) {
                $this->countLabel->setText('Expression invalide');
                return 0;
            }

            $root = $this->roots[$rootIndex];
            $prefix = $multiple ? basename($root) . '/' : '';

            foreach ($matches as $match) {
                $absolute = rtrim($root, '/') . '/' . $match['path'];
                $display = $prefix . $match['path'];
                $label = (new Label(sprintf(
                    '%s:%d  %s',
                    $display,
                    $match['line'],
                    $match['text'],
                )))->xalign(0.0)->cssClass('search-result');

                $replace = (new IconButton(
                    'edit-find-replace-symbolic',
                    'Remplacer cette occurrence',
                ))->onClicked(function () use ($absolute, $match): void {
                    $this->replaceAt($absolute, $match['line'], $match['column']);
                });

                $content = (new Box(Orientation::HORIZONTAL, 4))
                    ->append($label->expand(true, false), $replace);

                $row = RawListBoxRow::new();
                $row->setChild($content->raw());
                $row->setActivatable(true);
                $this->list->append($row);

                $this->rows[] = $row;
                $this->results[] = [
                    'path' => $absolute,
                    'display' => $display,
                    'line' => $match['line'],
                    'column' => $match['column'],
                ];
            }

            $remaining = 200 - count($this->results);
        }

        $count = count($this->results);
        $this->countLabel->setText($count === 1 ? '1 résultat' : $count . ' résultats');

        return $count;
    }

    /**
     * Calcule et affiche l’aperçu du remplacement global sans écrire.
     *
     * @return array{
     *     files: list<array{path: string, count: int, diff: string}>,
     *     changes: int,
     *     replacements: int,
     *     diff: string
     * }
     */
    public function previewAll(): array
    {
        $query = $this->entry->text();

        $files = [];
        $changes = 0;
        $replacements = 0;
        $diff = '';

        try {
            foreach ($this->roots as $root) {
                $report = ProjectSearch::previewReplace(
                    $root,
                    $query,
                    $this->replaceEntry->text(),
                    $this->options,
                );
                $files = array_merge($files, $report['files']);
                $changes += $report['changes'];
                $replacements += $report['replacements'];
                $diff .= $report['diff'];
            }
        } catch (\InvalidArgumentException) {
            $this->countLabel->setText('Expression invalide');

            return ['files' => [], 'changes' => 0, 'replacements' => 0, 'diff' => ''];
        }

        $report = [
            'files' => $files,
            'changes' => $changes,
            'replacements' => $replacements,
            'diff' => $diff,
        ];

        if ($this->onPreview !== null) {
            ($this->onPreview)($report);
        }

        return $report;
    }

    /**
     * Remplace une occurrence précise puis rafraîchit les résultats.
     *
     * @return array{files: list<array{path: string, count: int}>, changes: int, replacements: int}
     */
    public function replaceAt(string $path, int $line, int $column): array
    {
        $empty = ['files' => [], 'changes' => 0, 'replacements' => 0];
        $query = $this->entry->text();

        try {
            $report = ProjectSearch::replaceOne(
                $this->root,
                $path,
                $line,
                $column,
                $query,
                $this->replaceEntry->text(),
                $this->options,
            );
        } catch (\InvalidArgumentException) {
            $this->countLabel->setText('Expression invalide');
            return $empty;
        }

        if ($report['replacements'] === 0) {
            $this->countLabel->setText('Occurrence introuvable');
            return $report;
        }

        foreach ($this->indexes as $index) {
            $index->invalidate();
        }

        $remaining = $this->search($query);
        $this->countLabel->setText(sprintf(
            '1 remplacement · %d résultat(s)',
            $remaining,
        ));

        if ($this->onReplaced !== null) {
            ($this->onReplaced)($report);
        }

        return $report;
    }

    /**
     * Remplace le résultat à l’index donné.
     *
     * @return array{files: list<array{path: string, count: int}>, changes: int, replacements: int}
     */
    public function replaceOne(int $index): array
    {
        $result = $this->results[$index] ?? null;

        if ($result === null) {
            return ['files' => [], 'changes' => 0, 'replacements' => 0];
        }

        return $this->replaceAt($result['path'], $result['line'], $result['column']);
    }

    /**
     * Remplace toutes les occurrences puis rafraîchit les résultats.
     *
     * @return array{files: list<array{path: string, count: int}>, changes: int, replacements: int}
     */
    public function replaceAll(): array
    {
        $query = $this->entry->text();
        $files = [];
        $changes = 0;
        $replacements = 0;

        try {
            foreach ($this->roots as $root) {
                $report = ProjectSearch::replace(
                    $root,
                    $query,
                    $this->replaceEntry->text(),
                    $this->options,
                );
                $files = array_merge($files, $report['files']);
                $changes += $report['changes'];
                $replacements += $report['replacements'];
            }
        } catch (\InvalidArgumentException) {
            $this->countLabel->setText('Expression invalide');
            return ['files' => [], 'changes' => 0, 'replacements' => 0];
        }

        $report = [
            'files' => $files,
            'changes' => $changes,
            'replacements' => $replacements,
        ];

        foreach ($this->indexes as $index) {
            $index->invalidate();
        }

        $remaining = $this->search($query);

        if ($report['replacements'] > 0) {
            $this->countLabel->setText(sprintf(
                '%d remplacement(s) dans %d fichier(s) · %d résultat(s)',
                $report['replacements'],
                $report['changes'],
                $remaining,
            ));
        }

        if ($this->onReplaced !== null) {
            ($this->onReplaced)($report);
        }

        return $report;
    }

    /** Simule l'activation d'un résultat. */
    public function activateRow(int $index): void
    {
        if (isset($this->rows[$index])) {
            $this->list->emit('row-activated', $this->rows[$index]->handle());
        }
    }

    private function makeOptionButton(string $key, string $label): Button
    {
        return (new Button($label))
            ->tooltip(self::OPTION_LABELS[$key])
            ->cssClass('search-toggle')
            ->onClicked(fn (): static => $this->toggleOption($key));
    }

    private function toggleOption(string $key): static
    {
        $this->setOption($key, !$this->options[$key]);

        if (trim($this->entry->text()) !== '') {
            $this->refresh();
        }

        return $this;
    }

    private function clearResults(): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }

        $this->rows = [];
        $this->results = [];
    }

    private function runSearch(): int
    {
        return $this->search($this->entry->text());
    }

    private function activateIndex(int $index): void
    {
        $result = $this->results[$index] ?? null;

        if ($result === null) {
            return;
        }

        ($this->onOpen)($result['path'], $result['line']);
    }
}
