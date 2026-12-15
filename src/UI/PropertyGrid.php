<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Orientation;

/**
 * Grille de propriétés à la Visual Studio : catégories repliables, tri
 * alphabétique, filtre de recherche, ligne active et volet de description.
 *
 * Les contrôles de valeur sont créés par l’appelant et restent dans leur row ;
 * seules les rows et les en-têtes de catégorie sont réordonnés.
 */
final class PropertyGrid extends Widget
{
    private Entry $filterEntry;
    private Button $sortButton;
    private Box $body;
    private ScrolledWindow $scroll;
    private Label $description;
    private string $object = 'control';
    private string $objectDescription = '';
    private string $sortMode = 'categorized';
    private string $filter = '';
    private string $selectedId = '';

    /**
     * @var array<string, array{
     *     id: string,
     *     label: string,
     *     category: string,
     *     control: Widget,
     *     description: string,
     *     object: string,
     *     visible: bool,
     *     row: Box,
     *     nameLabel: Label
     * }>
     */
    private array $properties = [];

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
    private array $visibleIds = [];

    public function __construct()
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 0));
        $this->cssClass('property-grid');

        $this->filterEntry = (new Entry('Rechercher une propriété…'))
            ->cssClass('property-grid-filter')
            ->expand(true, false)
            ->onChanged(function (Entry $entry): void {
                $this->setFilter($entry->text());
            });
        $this->sortButton = (new Button('Catégories'))
            ->cssClass('property-grid-sort')
            ->tooltip('Basculer tri catégories / alphabétique')
            ->onClicked(fn () => $this->toggleSortMode());
        $toolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('property-grid-toolbar')
            ->append($this->filterEntry, $this->sortButton);

        $this->body = (new Box(Orientation::VERTICAL, 0))->cssClass('property-grid-body');
        $this->scroll = (new ScrolledWindow($this->body))
            ->cssClass('property-grid-scroll')
            ->expand(true, true);
        $this->description = (new Label('Sélectionnez une propriété pour afficher sa description.'))
            ->cssClass('property-grid-description')
            ->xalign(0.0)
            ->wrap(true);

        $this->raw()->append($toolbar->raw());
        $this->raw()->append($this->scroll->raw());
        $this->raw()->append($this->description->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function addProperty(
        string $id,
        string $label,
        string $category,
        Widget $control,
        string $description,
        string $object = 'control',
    ): void {
        $nameLabel = (new Label($label))
            ->cssClass('property-grid-name')
            ->xalign(0.0);
        $nameLabel->raw()->setSizeRequest(112, -1);
        $nameLabel->tooltip($description);
        $nameLabel->onClick(function () use ($id): void {
            $this->selectProperty($id);
        });

        $value = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('property-grid-value')
            ->expand(true, false)
            ->append($control->expand(true, false));

        $row = (new Box(Orientation::HORIZONTAL, 6))
            ->cssClass('property-grid-row')
            ->tooltip($description)
            ->append($nameLabel, $value);

        $this->properties[$id] = [
            'id' => $id,
            'label' => $label,
            'category' => $category,
            'control' => $control,
            'description' => $description,
            'object' => $object,
            'visible' => true,
            'row' => $row,
            'nameLabel' => $nameLabel,
        ];

        if (!in_array($category, $this->categoryOrder, true)) {
            $this->categoryOrder[] = $category;
        }

        $this->rebuild();
    }

    public function setObject(string $object, string $description = ''): void
    {
        $this->object = $object;
        $this->objectDescription = $description;

        if ($this->selectedId !== ''
            && (!isset($this->properties[$this->selectedId])
                || $this->properties[$this->selectedId]['object'] !== $object)) {
            $this->selectedId = '';
        }

        if ($this->selectedId === '') {
            $this->description->text(
                $description !== ''
                    ? $description
                    : 'Sélectionnez une propriété pour afficher sa description.',
            );
        }

        $this->rebuild();
    }

    public function currentObject(): string
    {
        return $this->object;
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

    public function setSortMode(string $mode): void
    {
        if ($mode !== 'categorized' && $mode !== 'alphabetical') {
            return;
        }

        $this->sortMode = $mode;
        $this->sortButton->label($mode === 'alphabetical' ? 'A→Z' : 'Catégories');
        $this->rebuild();
    }

    public function sortMode(): string
    {
        return $this->sortMode;
    }

    public function toggleSortMode(): void
    {
        $this->setSortMode($this->sortMode === 'alphabetical' ? 'categorized' : 'alphabetical');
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

    public function setPropertyLabel(
        string $id,
        string $label,
        ?string $description = null,
    ): void {
        if (!isset($this->properties[$id])) {
            return;
        }

        $this->properties[$id]['label'] = $label;
        $this->properties[$id]['nameLabel']->text($label);

        if ($description !== null) {
            $this->properties[$id]['description'] = $description;
            $this->properties[$id]['row']->tooltip($description);
            $this->properties[$id]['nameLabel']->tooltip($description);
        }

        if ($this->selectedId === $id) {
            $this->description->text($this->properties[$id]['description']);
        }

        $this->rebuild();
    }

    public function setPropertyVisibility(string $id, bool $visible): void
    {
        if (!isset($this->properties[$id])) {
            return;
        }

        if ($this->properties[$id]['visible'] === $visible) {
            return;
        }

        $this->properties[$id]['visible'] = $visible;

        if (!$visible && $this->selectedId === $id) {
            $this->selectedId = '';
            $this->description->text(
                $this->objectDescription !== ''
                    ? $this->objectDescription
                    : 'Sélectionnez une propriété pour afficher sa description.',
            );
        }

        $this->rebuild();
    }

    public function selectProperty(string $id): bool
    {
        if ($id === '' || !isset($this->properties[$id])) {
            return false;
        }

        $property = $this->properties[$id];

        if (!$property['visible']
            || $property['object'] !== $this->object
            || !in_array($id, $this->visibleIds, true)) {
            return false;
        }

        $this->selectedId = $id;
        $this->description->text($property['description']);
        $this->syncActiveRow();

        return true;
    }

    public function propertyLabel(string $id): ?string
    {
        return $this->properties[$id]['label'] ?? null;
    }

    public function descriptionText(): string
    {
        return $this->description->getText();
    }

    /** @return list<string> identifiants dans l’ordre affiché */
    public function visibleIds(): array
    {
        return $this->visibleIds;
    }

    /** @return list<string> */
    public function allIds(): array
    {
        return array_keys($this->properties);
    }

    private function rebuild(): void
    {
        foreach ($this->bodyChildren as $child) {
            $this->body->raw()->remove($child->raw());
        }

        $this->bodyChildren = [];
        $this->visibleIds = [];
        $matches = [];

        foreach ($this->properties as $id => $property) {
            if ($property['object'] !== $this->object || !$property['visible']) {
                continue;
            }

            if ($this->filter !== '' && !$this->matchesFilter($property)) {
                continue;
            }

            $matches[$id] = $property;
        }

        if ($this->sortMode === 'alphabetical') {
            uasort($matches, fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

            foreach ($matches as $id => $property) {
                $this->appendBody($property['row']);
                $this->visibleIds[] = $id;
            }
        } else {
            foreach ($this->categoryOrder as $category) {
                $categoryMatches = array_filter(
                    $matches,
                    static fn (array $property): bool => $property['category'] === $category,
                );

                if ($categoryMatches === []) {
                    continue;
                }

                uasort(
                    $categoryMatches,
                    fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']),
                );

                $header = $this->categoryHeader($category);
                $collapsed = ($this->collapsed[$category] ?? false) && $this->filter === '';
                $this->categoryLabels[$category]->text(
                    ($collapsed ? '▸ ' : '▾ ') . $category,
                );
                $this->appendBody($header);

                if ($collapsed) {
                    continue;
                }

                foreach ($categoryMatches as $id => $property) {
                    $this->appendBody($property['row']);
                    $this->visibleIds[] = $id;
                }
            }
        }

        $this->syncActiveRow();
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
                ->cssClass('property-grid-category-label')
                ->xalign(0.0)
                ->expand(true, false);
            $this->categoryLabels[$category] = $label;
            $this->categoryHeaders[$category] = (new Button(''))
                ->cssClass('property-grid-category')
                ->child($label)
                ->expand(true, false)
                ->onClicked(fn () => $this->toggleCategory($category));
        }

        return $this->categoryHeaders[$category];
    }

    private function syncActiveRow(): void
    {
        foreach ($this->properties as $id => $property) {
            $property['row']->removeCssClass('active');

            if ($id === $this->selectedId) {
                $property['row']->cssClass('active');
            }
        }
    }

    /**
     * @param array{id: string, label: string, category: string, description: string} $property
     */
    private function matchesFilter(array $property): bool
    {
        $haystack = implode(' ', [
            $property['id'],
            $property['label'],
            $property['category'],
            $property['description'],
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
