<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\GestureClick as RawGestureClick;
use Cyonima\Gtk\Raw\Orientation;

/**
 * Boîte à outils à la Visual Studio : recherche, groupes repliables, sélection
 * d’un outil et double-clic pour l’insérer.
 *
 * Le glisser-déposer vers le canevas est attaché par l’appelant sur les widgets
 * retournés par `item()`.
 */
final class Toolbox extends Widget
{
    private Entry $filterEntry;
    private Box $body;
    private string $filter = '';
    private string $selectedType = '';
    private ?\Closure $onActivate = null;

    /**
     * @var array<string, array{
     *     type: string,
     *     name: string,
     *     hint: string,
     *     category: string,
     *     icon: string,
     *     row: Box
     * }>
     */
    private array $items = [];

    /** @var list<string> */
    private array $categoryOrder = [];

    /** @var array<string, Button> */
    private array $categoryHeaders = [];

    /** @var array<string, Label> */
    private array $categoryLabels = [];

    /** @var array<string, bool> */
    private array $collapsed = [];

    /** @var list<Widget> */
    private array $bodyChildren = [];

    /** @var list<string> */
    private array $visibleTypes = [];

    /** @var list<object> */
    private array $controllers = [];

    public function __construct(string $placeholder = 'Rechercher dans la boîte à outils…')
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 0));
        $this->cssClass('toolbox');

        $this->filterEntry = (new Entry($placeholder))
            ->cssClass('toolbox-filter')
            ->expand(true, false)
            ->onChanged(function (Entry $entry): void {
                $this->setFilter($entry->text());
            });
        $toolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('toolbox-toolbar')
            ->append($this->filterEntry);
        $this->body = (new Box(Orientation::VERTICAL, 0))->cssClass('toolbox-body');

        $this->raw()->append($toolbar->raw());
        $this->raw()->append($this->body->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function setOnActivate(callable $handler): static
    {
        $this->onActivate = $handler(...);
        return $this;
    }

    public function addItem(
        string $type,
        string $name,
        string $hint,
        string $category,
        string $icon = 'insert-object-symbolic',
        string $tooltip = '',
    ): Box {
        if (isset($this->items[$type])) {
            throw new \InvalidArgumentException('Type d’outil déjà présent : ' . $type);
        }

        $labels = (new Box(Orientation::VERTICAL, 0))
            ->append(
                (new Label($name))
                    ->cssClass('toolbox-name')
                    ->xalign(0.0),
                (new Label($hint))
                    ->cssClass('toolbox-hint')
                    ->xalign(0.0),
            )
            ->expand(true, false);

        $row = (new Box(Orientation::HORIZONTAL, 10))
            ->cssClass('toolbox-item')
            ->append(
                (new Icon($icon, 24))->cssClass('toolbox-icon'),
                $labels,
            )
            ->expand(true, false)
            ->tooltip($tooltip !== '' ? $tooltip : $hint);

        $click = RawGestureClick::new();
        $click->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            function ($controller, int $presses) use ($type): void {
                if ($presses >= 2) {
                    $this->activateItem($type);
                    return;
                }

                $this->selectItem($type);
            },
            ['int', 'double', 'double'],
            false,
        );
        $row->raw()->addController($click);
        $this->controllers[] = $click;

        $this->items[$type] = [
            'type' => $type,
            'name' => $name,
            'hint' => $hint,
            'category' => $category,
            'icon' => $icon,
            'row' => $row,
        ];

        if (!in_array($category, $this->categoryOrder, true)) {
            $this->categoryOrder[] = $category;
        }

        $this->rebuild();

        return $row;
    }

    public function setFilter(string $query): void
    {
        $query = trim($query);

        if ($query === $this->filter) {
            return;
        }

        $this->filter = $query;
        $this->rebuild();
    }

    public function filter(): string
    {
        return $this->filter;
    }

    public function toggleCategory(string $category): void
    {
        if (!in_array($category, $this->categoryOrder, true)) {
            return;
        }

        $this->collapsed[$category] = !($this->collapsed[$category] ?? false);
        $this->rebuild();
    }

    public function isCategoryCollapsed(string $category): bool
    {
        return $this->collapsed[$category] ?? false;
    }

    public function selectItem(string $type): bool
    {
        if (!isset($this->items[$type]) || !in_array($type, $this->visibleTypes, true)) {
            return false;
        }

        $this->selectedType = $type;
        $this->syncActiveItem();

        return true;
    }

    public function selectedType(): ?string
    {
        return $this->selectedType === '' ? null : $this->selectedType;
    }

    public function activateItem(string $type): bool
    {
        if (!$this->selectItem($type)) {
            return false;
        }

        if ($this->onActivate !== null) {
            ($this->onActivate)($type);
        }

        return true;
    }

    public function item(string $type): ?Box
    {
        return $this->items[$type]['row'] ?? null;
    }

    /** @return array<string, Box> widgets des outils, dans l’ordre d’ajout */
    public function items(): array
    {
        return array_map(
            static fn (array $item): Box => $item['row'],
            $this->items,
        );
    }

    /** @return list<string> types visibles dans l’ordre affiché */
    public function visibleTypes(): array
    {
        return $this->visibleTypes;
    }

    /** @return list<string> */
    public function allTypes(): array
    {
        return array_keys($this->items);
    }

    private function rebuild(): void
    {
        foreach ($this->bodyChildren as $child) {
            $this->body->raw()->remove($child->raw());
        }

        $this->bodyChildren = [];
        $this->visibleTypes = [];

        foreach ($this->categoryOrder as $category) {
            $categoryMatches = [];

            foreach ($this->items as $type => $item) {
                if ($item['category'] !== $category) {
                    continue;
                }

                if ($this->filter !== '' && !$this->matchesFilter($item)) {
                    continue;
                }

                $categoryMatches[$type] = $item;
            }

            if ($categoryMatches === []) {
                continue;
            }

            $header = $this->categoryHeader($category);
            $collapsed = ($this->collapsed[$category] ?? false) && $this->filter === '';
            $this->categoryLabels[$category]->text(
                ($collapsed ? '▸ ' : '▾ ') . $category,
            );
            $this->appendBody($header);

            if ($collapsed) {
                continue;
            }

            foreach ($categoryMatches as $type => $item) {
                $this->appendBody($item['row']);
                $this->visibleTypes[] = $type;
            }
        }

        if ($this->visibleTypes === []) {
            $this->appendBody(
                (new Label($this->filter !== '' ? 'Aucun contrôle correspondant.' : 'Aucun contrôle disponible.'))
                    ->cssClass('toolbox-empty')
                    ->xalign(0.0),
            );
        }

        $this->syncActiveItem();
    }

    private function appendBody(Widget $child): void
    {
        $this->body->append($child);
        $this->bodyChildren[] = $child;
    }

    private function categoryHeader(string $category): Button
    {
        if (!isset($this->categoryHeaders[$category])) {
            $label = (new Label('▾ ' . $category))
                ->cssClass('toolbox-category-label')
                ->xalign(0.0)
                ->expand(true, false);
            $this->categoryLabels[$category] = $label;
            $this->categoryHeaders[$category] = (new Button(''))
                ->cssClass('toolbox-category')
                ->child($label)
                ->expand(true, false)
                ->onClicked(fn () => $this->toggleCategory($category));
        }

        return $this->categoryHeaders[$category];
    }

    private function syncActiveItem(): void
    {
        foreach ($this->items as $type => $item) {
            $item['row']->removeCssClass('selected');

            if ($type === $this->selectedType) {
                $item['row']->cssClass('selected');
            }
        }
    }

    /**
     * @param array{type: string, name: string, hint: string, category: string} $item
     */
    private function matchesFilter(array $item): bool
    {
        $haystack = implode(' ', [
            $item['type'],
            $item['name'],
            $item['hint'],
            $item['category'],
        ]);
        $haystack = function_exists('mb_strtolower')
            ? mb_strtolower($haystack, 'UTF-8')
            : strtolower($haystack);
        $needle = function_exists('mb_strtolower')
            ? mb_strtolower($this->filter, 'UTF-8')
            : strtolower($this->filter);

        return str_contains($haystack, $needle);
    }
}
