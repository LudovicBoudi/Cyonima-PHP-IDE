<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;
use Cyonima\Runtime\FormTrash;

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
    private Button $restoreAllButton;
    private Button $purgeButton;

    /** @var list<Widget> */
    private array $rows = [];

    private bool $parented = false;

    private bool $confirmPurge = false;

    /** @var \Closure(string): bool */
    private \Closure $onRestore;

    /** @var \Closure(): bool */
    private \Closure $onRestoreAll;

    /** @var \Closure(): bool */
    private \Closure $onPurge;

    public function __construct(
        private readonly FormTrash $trash,
        callable $onRestore,
        callable $onRestoreAll,
        callable $onPurge,
    ) {
        $this->onRestore = $onRestore(...);
        $this->onRestoreAll = $onRestoreAll(...);
        $this->onPurge = $onPurge(...);

        $this->trigger = (new Button('Corbeille'))
            ->cssClass('designer-form-new')
            ->onClicked(fn () => $this->open());

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->list = (new Box(Orientation::VERTICAL, 4))->cssClass('form-trash-list');
        $scroll = (new ScrolledWindow($this->list))->expand();
        $scroll->raw()->setSizeRequest(260, 180);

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
                $scroll,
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

    public function open(): void
    {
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

        $entries = $this->trash->all();
        $this->trigger->label('Corbeille (' . count($entries) . ')');
        $this->confirmPurge = false;
        $this->resetPurgeButton();
        $this->restoreAllButton->sensitive($entries !== []);
        $this->purgeButton->sensitive($entries !== []);

        if ($entries === []) {
            $empty = (new Label('Aucun formulaire supprimé.'))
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

            $restore = (new Button('Restaurer'))
                ->cssClass('designer-grid-toggle')
                ->onClicked(function () use ($id): void {
                    if (($this->onRestore)($id)) {
                        $this->refresh();
                    }
                });

            $row = (new Box(Orientation::HORIZONTAL, 6))
                ->cssClass('form-trash-row')
                ->append($label->expand(true, false), $restore);

            $this->list->append($row);
            $this->rows[] = $row;
        }
    }
}
