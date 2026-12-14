<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/** Popover de confirmation pour une action destructive. */
final class ConfirmPopover
{
    private RawPopover $popover;
    private Label $heading;

    /** @var \Closure(): void */
    private \Closure $onConfirm;

    public function __construct(
        Widget $anchor,
        callable $onConfirm,
        string $confirmLabel = 'Supprimer',
    ) {
        $this->onConfirm = $onConfirm(...);

        $this->heading = (new Label('Confirmer ?'))->wrap();
        $confirm = (new Button($confirmLabel))
            ->cssClass('destructive-action')
            ->onClicked(fn () => $this->confirm());
        $cancel = (new Button('Annuler'))->onClicked(fn () => $this->close());
        $actions = (new Box(Orientation::HORIZONTAL, 6))->append($cancel, $confirm);

        $content = (new Box(Orientation::VERTICAL, 8))->append(
            $this->heading,
            $actions,
        );

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(true);
        $this->popover->setAutohide(true);
        $this->popover->setParent($anchor->raw());
        $this->popover->setChild($content->raw());
    }

    public function open(string $heading): void
    {
        $this->heading->text($heading);
        $this->popover->popup();
    }

    public function close(): void
    {
        $this->popover->popdown();
    }

    private function confirm(): void
    {
        $this->close();
        ($this->onConfirm)();
    }
}
