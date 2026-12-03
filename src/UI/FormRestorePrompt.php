<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Popover de nommage lorsqu'une restauration entre en conflit avec un
 * formulaire ou une classe existante.
 */
final class FormRestorePrompt
{
    private RawPopover $popover;
    private Box $content;
    private Label $title;
    private Label $detail;
    private Entry $entry;
    private Label $error;

    private bool $parented = false;

    private string $id = '';

    /** @var null|\Closure(string, string): void */
    private ?\Closure $onConfirm = null;

    public function __construct()
    {
        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label('RESTAURER LE FORMULAIRE'))
            ->cssClass('designer-section')
            ->xalign(0.0);
        $this->detail = (new Label(''))
            ->cssClass('designer-hint')
            ->xalign(0.0)
            ->wrap(true);
        $this->entry = (new Entry('', ''))->cssClass('designer-entry');
        $this->entry->raw()->setSizeRequest(240, -1);
        $this->entry->onActivate(fn () => $this->confirm());

        $this->error = (new Label(''))
            ->cssClass('designer-message error')
            ->xalign(0.0)
            ->visible(false);

        $actions = (new Box(Orientation::HORIZONTAL, 6))->append(
            (new Button('Annuler'))
                ->cssClass('designer-grid-toggle')
                ->expand(true, false)
                ->onClicked(fn () => $this->close()),
            (new Button('Restaurer'))
                ->cssClass('designer-grid-toggle selected')
                ->expand(true, false)
                ->onClicked(fn () => $this->confirm()),
        );

        $this->content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('form-restore-prompt')
            ->append($this->title, $this->detail, $this->entry, $this->error, $actions);

        $this->popover->setChild($this->content->raw());
    }

    public function open(
        Widget $anchor,
        string $id,
        string $sourceName,
        string $suggestedName,
        callable $onConfirm,
    ): void {
        $this->id = $id;
        $this->onConfirm = $onConfirm(...);
        $this->title->text('RESTAURER : ' . $sourceName);
        $this->detail->text(
            'Ce nom est déjà utilisé. Choisissez un autre nom pour restaurer le formulaire.',
        );
        $this->entry->setText($suggestedName);
        $this->error->text('')->visible(false);

        if ($this->parented) {
            $this->popover->popdown();
            $this->popover->unparent();
        }

        $this->popover->setParent($anchor->raw());
        $this->parented = true;
        $this->popover->popup();
        $this->entry->grabFocus();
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

    private function confirm(): void
    {
        $name = trim($this->entry->text());
        if ($name === '') {
            $this->error->text('Le nom est requis.')->visible(true);
            $this->entry->grabFocus();
            return;
        }

        $id = $this->id;
        $callback = $this->onConfirm;
        $this->close();

        if ($callback !== null) {
            $callback($id, $name);
        }
    }
}
