<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Popover de confirmation avant suppression d'un formulaire.
 *
 * Annuler ferme sans action ; Supprimer appelle le callback avec le nom ciblé.
 */
final class FormDeletePrompt
{
    private RawPopover $popover;
    private Box $content;
    private Label $title;
    private Label $detail;

    private bool $parented = false;

    private string $formName = '';

    /** @var null|\Closure(string): void */
    private ?\Closure $onConfirm = null;

    public function __construct()
    {
        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label('SUPPRIMER LE FORMULAIRE'))
            ->cssClass('designer-section')
            ->xalign(0.0);
        $this->detail = (new Label(''))
            ->cssClass('designer-hint')
            ->xalign(0.0)
            ->wrap(true);

        $actions = (new Box(Orientation::HORIZONTAL, 6))->append(
            (new Button('Annuler'))
                ->cssClass('designer-grid-toggle')
                ->expand(true, false)
                ->onClicked(fn () => $this->close()),
            (new Button('Supprimer'))
                ->cssClass('designer-delete')
                ->expand(true, false)
                ->onClicked(fn () => $this->confirm()),
        );

        $this->content = (new Box(Orientation::VERTICAL, 8))
            ->cssClass('form-delete-prompt')
            ->append($this->title, $this->detail, $actions);

        $this->popover->setChild($this->content->raw());
    }

    public function open(Widget $anchor, string $formName, callable $onConfirm): void
    {
        $this->formName = $formName;
        $this->onConfirm = $onConfirm(...);
        $this->title->text('SUPPRIMER : ' . $formName);
        $this->detail->text(
            'Le JSON, la classe de base et la sous-classe utilisateur seront supprimés.',
        );

        if ($this->parented) {
            $this->popover->popdown();
            $this->popover->unparent();
        }

        $this->popover->setParent($anchor->raw());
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

    private function confirm(): void
    {
        $name = $this->formName;
        $callback = $this->onConfirm;
        $this->close();

        if ($callback !== null) {
            $callback($name);
        }
    }
}
