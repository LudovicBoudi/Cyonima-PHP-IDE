<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\Diagnostics;

/**
 * Liste d’erreurs à la Visual Studio : colonnes code, description, fichier et
 * ligne, filtres de sévérité et de source, recherche texte et navigation F8.
 */
final class ProblemsPanel extends Widget
{
    private const SEVERITY_OPTIONS = [
        'Toutes les sévérités',
        'Erreurs',
        'Avertissements',
        'Informations',
        'Indications',
    ];

    /** @var array<string, int> */
    private const COLUMN_WIDTHS = [
        'code' => 96,
        'description' => 380,
        'file' => 320,
        'line' => 72,
    ];

    private RawLabel $summaryLabel;
    private RawLabel $emptyLabel;
    private RawListBox $list;
    private Entry $searchEntry;
    private Select $severitySelect;
    private Select $sourceSelect;
    private RawBox $header;

    /** @var list<RawListBoxRow> */
    private array $rows = [];

    /** @var list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string}> */
    private array $entries = [];

    /** @var list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string}> */
    private array $visibleEntries = [];

    private int $cursor = -1;
    private ?int $severityFilter = null;
    private string $sourceFilter = '';
    private string $search = '';
    private bool $syncingFilters = false;

    /** @var \Closure(string, int): void */
    private \Closure $onOpen;

    public function __construct(callable $onOpen)
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 4));
        $this->raw()->addCssClass('error-list');

        $this->onOpen = $onOpen(...);

        $this->searchEntry = (new Entry('Rechercher dans la liste des erreurs…'))
            ->cssClass('error-list-search')
            ->expand(true, false)
            ->onChanged(function (Entry $entry): void {
                if ($this->syncingFilters) {
                    return;
                }

                $this->search = trim($entry->text());
                $this->rebuildRows();
            });
        $this->severitySelect = (new Select(self::SEVERITY_OPTIONS, 0))
            ->cssClass('error-list-select')
            ->sizeRequest(156, -1)
            ->onChanged(function (Select $select): void {
                if ($this->syncingFilters) {
                    return;
                }

                $index = $select->selectedIndex();
                $this->severityFilter = $index === 0 ? null : $index;
                $this->rebuildRows();
            });
        $this->sourceSelect = (new Select(['Toutes les sources'], 0))
            ->cssClass('error-list-select')
            ->sizeRequest(156, -1)
            ->onChanged(function (Select $select): void {
                if ($this->syncingFilters) {
                    return;
                }

                $this->sourceFilter = $select->selectedIndex() === 0 ? '' : $select->value();
                $this->rebuildRows();
            });
        $toolbar = (new Box(Orientation::HORIZONTAL, 6))
            ->cssClass('error-list-toolbar')
            ->append($this->searchEntry, $this->severitySelect, $this->sourceSelect);

        $this->summaryLabel = RawLabel::new('Aucun problème');
        $this->summaryLabel->setXalign(0.0);
        $this->summaryLabel->addCssClass('problems-summary');

        $this->header = RawBox::new(Orientation::HORIZONTAL, 8);
        $this->header->addCssClass('error-list-header');

        foreach (self::columns() as $key => $label) {
            $cell = RawLabel::new($label);
            $cell->setXalign(0.0);
            $cell->addCssClass('error-list-header-label');
            $cell->setSizeRequest(self::COLUMN_WIDTHS[$key], -1);

            if ($key === 'description' || $key === 'file') {
                $cell->setHexpand(true);
            }

            $this->header->append($cell);
        }

        $this->emptyLabel = RawLabel::new('Aucun problème');
        $this->emptyLabel->setXalign(0.0);
        $this->emptyLabel->addCssClass('error-list-empty');
        $this->emptyLabel->setVisible(true);

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1);
        $this->list->setActivateOnSingleClick(true);
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->activateIndex($wrapped->getIndex());
        });

        $this->raw()->append($toolbar->raw());
        $this->raw()->append($this->summaryLabel);
        $this->raw()->append($this->header);
        $this->raw()->append($this->emptyLabel);
        $this->raw()->append($this->list);
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    /** @return array{code: string, description: string, file: string, line: string} */
    public static function columns(): array
    {
        return [
            'code' => 'Code',
            'description' => 'Description',
            'file' => 'Fichier',
            'line' => 'Ligne',
        ];
    }

    /**
     * @param array{path: string, line: int, column: int, severity: int, message: string, source: string, code?: string} $entry
     * @return array{code: string, description: string, file: string, line: string}
     */
    public static function rowValues(array $entry): array
    {
        $code = trim((string) ($entry['code'] ?? ''));

        if ($code === '') {
            $code = trim((string) ($entry['source'] ?? ''));
        }

        if ($code === '') {
            $code = '—';
        }

        $line = max(0, (int) ($entry['line'] ?? 0));
        $column = max(0, (int) ($entry['column'] ?? 0));

        return [
            'code' => $code,
            'description' => (string) ($entry['message'] ?? ''),
            'file' => (string) ($entry['path'] ?? ''),
            'line' => ($line + 1) . ':' . ($column + 1),
        ];
    }

    /**
     * @param list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code?: string}> $entries
     */
    public function set(array $entries): void
    {
        $normalized = [];

        foreach ($entries as $entry) {
            $severity = (int) ($entry['severity'] ?? 3);

            if ($severity < 1 || $severity > 4) {
                $severity = 3;
            }

            $normalized[] = [
                'path' => (string) ($entry['path'] ?? ''),
                'line' => max(0, (int) ($entry['line'] ?? 0)),
                'column' => max(0, (int) ($entry['column'] ?? 0)),
                'severity' => $severity,
                'message' => (string) ($entry['message'] ?? ''),
                'source' => (string) ($entry['source'] ?? ''),
                'code' => trim((string) ($entry['code'] ?? '')),
            ];
        }

        $this->entries = $normalized;
        $this->cursor = -1;
        $this->syncFilterWidgets();
        $this->rebuildRows();
    }

    public function clear(): void
    {
        $this->set([]);
    }

    public function count(): int
    {
        return count($this->entries);
    }

    public function visibleCount(): int
    {
        return count($this->visibleEntries);
    }

    /**
     * @return list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string}>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    /**
     * @return list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string}>
     */
    public function filteredEntries(): array
    {
        return $this->visibleEntries;
    }

    public function setSeverityFilter(?int $severity): static
    {
        if ($severity !== null && ($severity < 1 || $severity > 4)) {
            $severity = null;
        }

        $this->severityFilter = $severity;
        $this->syncFilterWidgets();
        $this->rebuildRows();

        return $this;
    }

    public function severityFilter(): ?int
    {
        return $this->severityFilter;
    }

    public function setSourceFilter(?string $source): static
    {
        $source = trim((string) $source);

        if ($source === 'Toutes les sources') {
            $source = '';
        }

        $this->sourceFilter = $source;
        $this->syncFilterWidgets();
        $this->rebuildRows();

        return $this;
    }

    public function sourceFilter(): ?string
    {
        return $this->sourceFilter === '' ? null : $this->sourceFilter;
    }

    public function setSearch(string $query): static
    {
        $this->search = trim($query);
        $this->syncingFilters = true;
        $this->searchEntry->setText($this->search);
        $this->syncingFilters = false;
        $this->rebuildRows();

        return $this;
    }

    public function search(): string
    {
        return $this->search;
    }

    public function resetFilters(): static
    {
        $this->severityFilter = null;
        $this->sourceFilter = '';
        $this->search = '';
        $this->syncFilterWidgets();
        $this->rebuildRows();

        return $this;
    }

    public function summaryText(): string
    {
        return (string) $this->summaryLabel->getText();
    }

    /** Simule l'activation d'un problème visible. */
    public function activateRow(int $index): void
    {
        if (isset($this->rows[$index])) {
            $this->list->emit('row-activated', $this->rows[$index]->handle());
        }
    }

    /** Active le problème visible suivant, en bouclant. */
    public function next(): bool
    {
        return $this->step(1);
    }

    /** Active le problème visible précédent, en bouclant. */
    public function previous(): bool
    {
        return $this->step(-1);
    }

    private function step(int $delta): bool
    {
        $count = count($this->visibleEntries);

        if ($count === 0) {
            return false;
        }

        if ($this->cursor < 0) {
            $this->cursor = $delta > 0 ? 0 : $count - 1;
        } else {
            $this->cursor = ($this->cursor + $delta + $count) % $count;
        }

        $this->activateRow($this->cursor);

        return true;
    }

    private function activateIndex(int $index): void
    {
        $entry = $this->visibleEntries[$index] ?? null;

        if ($entry === null) {
            return;
        }

        ($this->onOpen)($entry['path'], $entry['line'] + 1);
    }

    private function rebuildRows(): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }

        $this->rows = [];
        $this->visibleEntries = [];
        $this->cursor = -1;
        $needle = self::lower($this->search);

        foreach ($this->entries as $entry) {
            if ($this->severityFilter !== null && $entry['severity'] !== $this->severityFilter) {
                continue;
            }

            if ($this->sourceFilter !== '' && $this->displaySource($entry) !== $this->sourceFilter) {
                continue;
            }

            if ($needle !== '' && !$this->matchesSearch($entry, $needle)) {
                continue;
            }

            $this->visibleEntries[] = $entry;
            $this->appendRow($entry);
        }

        $this->summaryLabel->setText($this->summary($this->visibleEntries, count($this->entries)));
        $this->emptyLabel->setText(
            count($this->entries) === 0
                ? 'Aucun problème'
                : 'Aucun problème ne correspond aux filtres.',
        );
        $this->emptyLabel->setVisible($this->visibleEntries === []);
    }

    /**
     * @param array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string} $entry
     */
    private function appendRow(array $entry): void
    {
        $values = self::rowValues($entry);
        $severityClass = match ($entry['severity']) {
            1 => 'problem-error',
            2 => 'problem-warning',
            3 => 'problem-info',
            default => 'problem-hint',
        };

        $rowBox = RawBox::new(Orientation::HORIZONTAL, 8);
        $rowBox->addCssClass('error-list-row');
        $rowBox->setTooltipText(sprintf(
            '%s · %s — %s:%d:%d',
            Diagnostics::severityLabel($entry['severity']),
            $this->displaySource($entry),
            $entry['path'],
            $entry['line'] + 1,
            $entry['column'] + 1,
        ));

        foreach (self::columns() as $key => $label) {
            $cell = RawLabel::new($values[$key]);
            $cell->setXalign(0.0);
            $cell->addCssClass('error-list-cell');
            $cell->addCssClass('error-list-' . $key);
            $cell->addCssClass($severityClass);
            $cell->setSizeRequest(self::COLUMN_WIDTHS[$key], -1);

            if ($key === 'description' || $key === 'file') {
                $cell->setHexpand(true);
            }

            $rowBox->append($cell);
        }

        $row = RawListBoxRow::new();
        $row->setChild($rowBox);
        $row->setActivatable(true);
        $this->list->append($row);
        $this->rows[] = $row;
    }

    private function syncFilterWidgets(): void
    {
        $sources = $this->availableSources();
        $options = ['Toutes les sources', ...$sources];

        if ($this->sourceFilter !== '' && !in_array($this->sourceFilter, $sources, true)) {
            $options[] = $this->sourceFilter;
        }

        $sourceIndex = 0;

        if ($this->sourceFilter !== '') {
            $found = array_search($this->sourceFilter, $options, true);
            $sourceIndex = is_int($found) ? $found : 0;
        }

        $this->syncingFilters = true;
        $this->searchEntry->setText($this->search);
        $this->severitySelect->setSelected($this->severityFilter ?? 0);
        $this->sourceSelect->setOptions($options);
        $this->sourceSelect->setSelected($sourceIndex);
        $this->syncingFilters = false;
    }

    /** @return list<string> */
    private function availableSources(): array
    {
        $sources = [];

        foreach ($this->entries as $entry) {
            $source = $this->displaySource($entry);

            if (!in_array($source, $sources, true)) {
                $sources[] = $source;
            }
        }

        sort($sources, SORT_NATURAL | SORT_FLAG_CASE);

        return $sources;
    }

    /**
     * @param array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string} $entry
     */
    private function displaySource(array $entry): string
    {
        $source = trim($entry['source']);

        return $source === '' ? 'Sans source' : $source;
    }

    /**
     * @param array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string} $entry
     */
    private function matchesSearch(array $entry, string $needle): bool
    {
        $values = self::rowValues($entry);
        $haystack = self::lower(implode(' ', [
            $values['code'],
            $values['description'],
            $values['file'],
            $values['line'],
            $this->displaySource($entry),
            Diagnostics::severityLabel($entry['severity']),
        ]));

        return str_contains($haystack, $needle);
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8')
            : strtolower($value);
    }

    /**
     * @param list<array{path: string, line: int, column: int, severity: int, message: string, source: string, code: string}> $entries
     */
    private function summary(array $entries, int $total): string
    {
        if ($total === 0) {
            return 'Aucun problème';
        }

        $count = count($entries);

        if ($count === 0) {
            return 'Aucun problème affiché';
        }

        $errors = 0;
        $warnings = 0;

        foreach ($entries as $entry) {
            if ($entry['severity'] === 1) {
                $errors++;
            } elseif ($entry['severity'] === 2) {
                $warnings++;
            }
        }

        $parts = [$count . ' problème' . ($count > 1 ? 's' : '')];

        if ($errors > 0) {
            $parts[] = $errors . ' erreur' . ($errors > 1 ? 's' : '');
        }

        if ($warnings > 0) {
            $parts[] = $warnings . ' avertissement' . ($warnings > 1 ? 's' : '');
        }

        if ($count < $total) {
            $hidden = $total - $count;
            $parts[] = $hidden . ' masqué' . ($hidden > 1 ? 's' : '');
        }

        return implode(' · ', $parts);
    }
}
