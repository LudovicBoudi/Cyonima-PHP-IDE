<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\SymbolIndex;

/**
 * Plan du document : symboles PHP du fichier courant, cliquables.
 */
final class OutlinePanel extends Widget
{
    private RawListBox $list;

    /** @var list<RawListBoxRow> */
    private array $rows = [];

    /** @var list<array{path: string, line: int, label: string}> */
    private array $entries = [];

    /** @var \Closure(string, int): void */
    private \Closure $onOpen;

    public function __construct(callable $onOpen)
    {
        $this->onOpen = $onOpen(...);

        parent::__construct(RawBox::new(Orientation::VERTICAL, 4));

        $this->list = RawListBox::new();
        $this->list->setSelectionMode(1);
        $this->list->setActivateOnSingleClick(true);
        $this->list->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $this->activateRow($wrapped->getIndex());
        });

        $this->raw()->append($this->list);
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function count(): int
    {
        return count($this->rows);
    }

    /** @return list<string> */
    public function labels(): array
    {
        return array_column($this->entries, 'label');
    }

    public function activateRow(int $index): void
    {
        $entry = $this->entries[$index] ?? null;

        if ($entry !== null) {
            ($this->onOpen)($entry['path'], $entry['line']);
        }
    }

    public function update(?string $path, string $code): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }

        $this->rows = [];
        $this->entries = [];

        if ($path === null || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
            return;
        }

        foreach (SymbolIndex::scanSource($code) as $symbol) {
            $kind = $symbol['kind'];
            $indent = in_array($kind, ['method', 'property', 'constant', 'case'], true)
                ? '    '
                : '';
            $marker = match ($kind) {
                'class' => '▸ ',
                'interface' => '◇ ',
                'trait' => '◆ ',
                'enum' => '▣ ',
                'function' => 'ƒ ',
                'method' => 'ƒ ',
                'constant' => '• ',
                'property' => '· ',
                'case' => '• ',
                default => '',
            };
            $label = $indent . $marker . $symbol['shortName'];

            $rowLabel = RawLabel::new($label);
            $rowLabel->setXalign(0.0);
            $rowLabel->addCssClass('outline-row');
            $rowLabel->addCssClass('outline-' . $kind);

            $row = RawListBoxRow::new();
            $row->setChild($rowLabel);
            $row->setActivatable(true);
            $row->setTooltipText($symbol['name'] . ' · ' . SymbolIndex::kindLabel($kind));

            $this->list->append($row);
            $this->rows[] = $row;
            $this->entries[] = [
                'path' => $path,
                'line' => (int) $symbol['line'],
                'label' => $label,
            ];
        }
    }
}
