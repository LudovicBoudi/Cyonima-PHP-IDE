<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;
use Cyonima\Runtime\FormTrash;
use Cyonima\Runtime\Loop;

/**
 * Popover de corbeille : liste les formulaires supprimés et permet de les
 * restaurer. L'état est relu depuis le disque à chaque ouverture.
 */
final class FormTrashPopover
{
    private RawPopover $popover;
    private Button $trigger;
    private Box $list;
    private Box $content;
    private Entry $searchEntry;
    private Button $sortButton;
    private Button $directionButton;
    private Entry $retentionEntry;
    private Button $selectAllButton;
    private Button $restoreSelectionButton;
    private Button $purgeSelectionButton;
    private Button $restoreAllButton;
    private Button $purgeButton;

    /** @var list<Widget> */
    private array $rows = [];

    /** @var array<string, bool> */
    private array $selected = [];

    /** @var array<string, IconButton> */
    private array $selectionButtons = [];

    private bool $parented = false;

    private bool $confirmPurge = false;

    private bool $confirmPurgeSelection = false;

    private ?int $searchTimer = null;

    private string $sort = FormTrash::SORT_DATE;

    private string $direction = FormTrash::SORT_DESC;

    /** @var \Closure(string): bool */
    private \Closure $onRestore;

    /** @var \Closure(list<string>): bool */
    private \Closure $onRestoreSelection;

    /** @var \Closure(): bool */
    private \Closure $onRestoreAll;

    /** @var \Closure(): bool */
    private \Closure $onPurge;

    /** @var \Closure(list<string>): bool */
    private \Closure $onPurgeSelection;

    private int $retentionDays;

    /** @var null|\Closure(string, string, string): void */
    private ?\Closure $onStateChange = null;

    /** @var null|\Closure(int): void */
    private ?\Closure $onRetentionChange = null;

    /**
     * @param array{
     *     search?: string, sort?: string, direction?: string, retention?: int
     * } $initialState
     */
    public function __construct(
        private readonly FormTrash $trash,
        callable $onRestore,
        callable $onRestoreSelection,
        callable $onRestoreAll,
        callable $onPurge,
        callable $onPurgeSelection,
        array $initialState = [],
        ?callable $onStateChange = null,
        ?callable $onRetentionChange = null,
    ) {
        $this->onRestore = $onRestore(...);
        $this->onRestoreSelection = $onRestoreSelection(...);
        $this->onRestoreAll = $onRestoreAll(...);
        $this->onPurge = $onPurge(...);
        $this->onPurgeSelection = $onPurgeSelection(...);
        $this->onStateChange = $onStateChange === null ? null : $onStateChange(...);
        $this->onRetentionChange = $onRetentionChange === null ? null : $onRetentionChange(...);

        $initialSearch = (string) ($initialState['search'] ?? '');
        $this->sort = ($initialState['sort'] ?? null) === FormTrash::SORT_NAME
            ? FormTrash::SORT_NAME
            : FormTrash::SORT_DATE;
        $this->direction = ($initialState['direction'] ?? null) === FormTrash::SORT_ASC
            ? FormTrash::SORT_ASC
            : FormTrash::SORT_DESC;
        $this->retentionDays = max(
            0,
            min(365, (int) ($initialState['retention'] ?? FormTrash::RETENTION_DAYS)),
        );

        $this->trigger = (new Button('Corbeille'))
            ->cssClass('designer-form-new')
            ->onClicked(fn () => $this->open());

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->searchEntry = (new Entry('Rechercher…', $initialSearch))
            ->cssClass('designer-entry')
            ->onChanged(function (): void {
                $this->refresh();
                $this->scheduleStateChange();
            });
        $this->searchEntry->raw()->setSizeRequest(180, -1);
        $this->sortButton = (new Button('Tri : date'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->toggleSort());
        $this->directionButton = (new Button('↓'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->toggleDirection());
        $this->directionButton->raw()->setTooltipText('Inverser le sens du tri');
        $this->retentionEntry = (new Entry('', (string) $this->retentionDays))
            ->cssClass('designer-entry')
            ->onActivate(fn () => $this->applyRetention());
        $this->retentionEntry->raw()->setSizeRequest(48, -1);

        $this->list = (new Box(Orientation::VERTICAL, 4))->cssClass('form-trash-list');
        $scroll = (new ScrolledWindow($this->list))->expand();
        $scroll->raw()->setSizeRequest(260, 180);

        $this->selectAllButton = (new Button('Tout sélectionner'))
            ->cssClass('designer-form-new')
            ->expand(true, false)
            ->onClicked(fn () => $this->toggleSelectAll());
        $this->restoreSelectionButton = (new Button('Restaurer la sélection'))
            ->cssClass('designer-form-new')
            ->expand(true, false)
            ->onClicked(function (): void {
                $ids = array_keys($this->selected);
                if ($ids !== [] && ($this->onRestoreSelection)($ids)) {
                    $this->refresh();
                }
            });
        $this->purgeSelectionButton = (new Button('Supprimer la sélection'))
            ->cssClass('designer-form-new')
            ->expand(true, false)
            ->onClicked(fn () => $this->handlePurgeSelection());
        $this->restoreAllButton = (new Button('Tout restaurer'))
            ->cssClass('designer-form-new')
            ->expand(true, false)
            ->onClicked(function (): void {
                if (($this->onRestoreAll)()) {
                    $this->refresh();
                }
            });
        $this->purgeButton = (new Button('Vider la corbeille'))
            ->cssClass('designer-form-new')
            ->expand(true, false)
            ->onClicked(fn () => $this->handlePurge());

        $this->content = (new Box(Orientation::VERTICAL, 8))
            ->cssClass('form-trash')
            ->append(
                (new Label('CORBEILLE DES FORMULAIRES'))->cssClass('designer-section')->xalign(0.0),
                (new Box(Orientation::HORIZONTAL, 6))->append(
                    $this->searchEntry->expand(true, false),
                    $this->sortButton,
                    $this->directionButton,
                ),
                (new Box(Orientation::HORIZONTAL, 6))->append(
                    (new Label('Rétention (j)'))->cssClass('designer-hint')->expand(true, false),
                    $this->retentionEntry,
                    (new Button('OK'))
                        ->cssClass('designer-grid-toggle')
                        ->onClicked(fn () => $this->applyRetention()),
                ),
                $scroll,
                $this->selectAllButton,
                $this->restoreSelectionButton,
                $this->purgeSelectionButton,
                (new Box(Orientation::HORIZONTAL, 6))->homogeneous()->append(
                    $this->restoreAllButton,
                    $this->purgeButton,
                ),
            );

        $this->popover->setChild($this->content->raw());
        $this->refresh();
    }

    public function button(): Button
    {
        return $this->trigger;
    }

    /** @return array{search: string, sort: string, direction: string} */
    public function state(): array
    {
        return [
            'search' => trim($this->searchEntry->text()),
            'sort' => $this->sort,
            'direction' => $this->direction,
        ];
    }

    public function setState(string $search, string $sort, string $direction): void
    {
        $this->sort = $sort === FormTrash::SORT_NAME ? FormTrash::SORT_NAME : FormTrash::SORT_DATE;
        $this->direction = $direction === FormTrash::SORT_ASC
            ? FormTrash::SORT_ASC
            : FormTrash::SORT_DESC;
        $this->searchEntry->setText($search);
        if ($this->searchTimer !== null) {
            Loop::cancelTimer($this->searchTimer);
            $this->searchTimer = null;
        }
        $this->refresh();
        $this->notifyState();
    }

    public function setRetentionDays(int $days): void
    {
        $this->retentionDays = max(0, min(365, $days));
        $this->retentionEntry->setText((string) $this->retentionDays);
        $this->trash->purgeOlderThan($this->retentionDays);
        $this->refresh();
    }

    public function open(): void
    {
        $this->trash->purgeOlderThan($this->retentionDays);
        $this->refresh();

        if ($this->parented) {
            $this->popover->popdown();
            $this->popover->unparent();
        }

        $this->popover->setParent($this->trigger->raw());
        $this->parented = true;
        $this->popover->popup();
    }

    public function close(): void
    {
        if ($this->searchTimer !== null) {
            Loop::cancelTimer($this->searchTimer);
            $this->searchTimer = null;
            $this->notifyState();
        }

        $this->popover->popdown();

        if ($this->parented) {
            $this->popover->unparent();
            $this->parented = false;
        }
    }

    public function __destruct()
    {
        if ($this->parented) {
            $this->popover->unparent();
        }
    }

    private function scheduleStateChange(): void
    {
        if ($this->searchTimer !== null) {
            Loop::cancelTimer($this->searchTimer);
        }

        $this->searchTimer = Loop::after(150, function (): void {
            $this->searchTimer = null;
            $this->notifyState();
        });
    }

    private function notifyState(): void
    {
        if ($this->onStateChange !== null) {
            ($this->onStateChange)(
                trim($this->searchEntry->text()),
                $this->sort,
                $this->direction,
            );
        }
    }

    private function toggleSort(): void
    {
        $this->sort = $this->sort === FormTrash::SORT_DATE
            ? FormTrash::SORT_NAME
            : FormTrash::SORT_DATE;
        $this->refresh();
        $this->notifyState();
    }

    private function toggleDirection(): void
    {
        $this->direction = $this->direction === FormTrash::SORT_ASC
            ? FormTrash::SORT_DESC
            : FormTrash::SORT_ASC;
        $this->refresh();
        $this->notifyState();
    }

    private function refreshSortButton(): void
    {
        $this->sortButton->label(
            $this->sort === FormTrash::SORT_NAME ? 'Tri : nom' : 'Tri : date',
        );
        $this->directionButton->label(
            $this->direction === FormTrash::SORT_ASC ? '↑' : '↓',
        );
    }

    private function toggleSelectAll(): void
    {
        $selectAll = count($this->selected) !== count($this->selectionButtons);
        $this->confirmPurgeSelection = false;
        $this->purgeSelectionButton->removeCssClass('designer-delete');

        $this->selected = [];
        foreach ($this->selectionButtons as $id => $button) {
            if ($selectAll) {
                $this->selected[$id] = true;
                $button->cssClass('selected');
            } else {
                $button->removeCssClass('selected');
            }
        }

        $this->refreshSelectionButton();
        $this->refreshSelectAllButton();
    }

    private function refreshSelectAllButton(): void
    {
        $total = count($this->selectionButtons);
        $allSelected = $total > 0 && count($this->selected) === $total;

        $this->selectAllButton
            ->label($allSelected ? 'Tout désélectionner' : 'Tout sélectionner')
            ->sensitive($total > 0);
    }

    private function toggleSelection(string $id, IconButton $button): void
    {
        $this->confirmPurgeSelection = false;
        $this->purgeSelectionButton->removeCssClass('designer-delete');

        if (isset($this->selected[$id])) {
            unset($this->selected[$id]);
            $button->removeCssClass('selected');
        } else {
            $this->selected[$id] = true;
            $button->cssClass('selected');
        }

        $this->refreshSelectionButton();
        $this->refreshSelectAllButton();
    }

    private function refreshSelectionButton(): void
    {
        $count = count($this->selected);
        $this->restoreSelectionButton
            ->label('Restaurer la sélection' . ($count > 0 ? ' (' . $count . ')' : ''))
            ->sensitive($count > 0);
        $this->refreshPurgeSelectionButton();
    }

    private function refreshPurgeSelectionButton(): void
    {
        $count = count($this->selected);
        $label = $this->confirmPurgeSelection
            ? 'Confirmer la suppression'
            : 'Supprimer la sélection' . ($count > 0 ? ' (' . $count . ')' : '');

        $this->purgeSelectionButton
            ->label($label)
            ->sensitive($count > 0);
    }

    private function applyRetention(): void
    {
        $days = max(0, min(365, (int) $this->retentionEntry->text()));
        $this->retentionDays = $days;
        $this->retentionEntry->setText((string) $days);

        if ($this->onRetentionChange !== null) {
            ($this->onRetentionChange)($days);
        }

        $this->trash->purgeOlderThan($days);
        $this->refresh();
    }

    private function handlePurgeSelection(): void
    {
        $ids = array_keys($this->selected);
        if ($ids === []) {
            return;
        }

        if (!$this->confirmPurgeSelection) {
            $this->confirmPurgeSelection = true;
            $this->purgeSelectionButton
                ->label('Confirmer la suppression')
                ->cssClass('designer-delete');
            return;
        }

        $this->confirmPurgeSelection = false;
        if (($this->onPurgeSelection)($ids)) {
            $this->refresh();
        } else {
            $this->purgeSelectionButton->removeCssClass('designer-delete');
            $this->refreshPurgeSelectionButton();
        }
    }

    private function handlePurge(): void
    {
        if (!$this->confirmPurge) {
            $this->confirmPurge = true;
            $this->purgeButton
                ->label('Confirmer la purge')
                ->cssClass('designer-delete');
            return;
        }

        $this->confirmPurge = false;
        if (($this->onPurge)()) {
            $this->refresh();
        } else {
            $this->resetPurgeButton();
        }
    }

    private function resetPurgeButton(): void
    {
        $this->purgeButton
            ->removeCssClass('designer-delete')
            ->label('Vider la corbeille');
    }

    public function refresh(): void
    {
        foreach ($this->rows as $row) {
            $this->list->remove($row);
        }
        $this->rows = [];

        $allEntries = $this->trash->all($this->sort, $this->direction);
        $query = trim($this->searchEntry->text());
        $entries = $query === ''
            ? $allEntries
            : $this->trash->search($query, $this->sort, $this->direction);

        $this->trigger->label('Corbeille (' . count($allEntries) . ')');
        $this->refreshSortButton();
        $this->selected = [];
        $this->selectionButtons = [];
        $this->confirmPurgeSelection = false;
        $this->purgeSelectionButton->removeCssClass('designer-delete');
        $this->refreshSelectionButton();
        $this->refreshSelectAllButton();
        $this->confirmPurge = false;
        $this->resetPurgeButton();
        $this->restoreAllButton->sensitive($allEntries !== []);
        $this->purgeButton->sensitive($allEntries !== []);

        if ($entries === []) {
            $empty = (new Label(
                $allEntries === []
                    ? 'Aucun formulaire supprimé.'
                    : 'Aucun formulaire ne correspond à la recherche.',
            ))
                ->cssClass('form-trash-empty')
                ->xalign(0.0);
            $this->list->append($empty);
            $this->rows[] = $empty;
            return;
        }

        foreach ($entries as $entry) {
            $id = (string) ($entry['id'] ?? '');
            $name = (string) ($entry['name'] ?? '');
            $deletedAt = (string) ($entry['deletedAt'] ?? '');

            $label = (new Box(Orientation::VERTICAL, 1))->append(
                (new Label($name))->cssClass('designer-form-item')->xalign(0.0),
                (new Label($deletedAt))->cssClass('designer-hint')->xalign(0.0),
            );

            $select = (new IconButton('object-select-symbolic', 'Sélectionner ' . $name))
                ->cssClass('form-trash-select');
            $select->onClicked(fn () => $this->toggleSelection($id, $select));
            $this->selectionButtons[$id] = $select;

            $restore = (new Button('Restaurer'))
                ->cssClass('designer-grid-toggle')
                ->onClicked(function () use ($id): void {
                    if (($this->onRestore)($id)) {
                        $this->refresh();
                    }
                });

            $row = (new Box(Orientation::HORIZONTAL, 6))
                ->cssClass('form-trash-row')
                ->append($label->expand(true, false), $select, $restore);

            $this->list->append($row);
            $this->rows[] = $row;
        }

        $this->refreshSelectAllButton();
    }
}
