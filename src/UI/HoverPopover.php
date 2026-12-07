<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/** Popover de documentation LSP (hover, signature, symboles). */
final class HoverPopover
{
    private RawPopover $popover;

    private Label $label;

    public function __construct(Widget $anchor)
    {
        $this->label = (new Label(''))->wrap(true)->xalign(0.0)->selectable(true);

        $content = (new Box(Orientation::VERTICAL, 0))
            ->cssClass('hover-content')
            ->append((new ScrolledWindow($this->label))->sizeRequest(520, 280));

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(true);
        $this->popover->setAutohide(true);
        $this->popover->setParent($anchor->raw());
        $this->popover->setChild($content->raw());
    }

    public function show(string $text): void
    {
        if (trim($text) === '') {
            return;
        }

        $this->label->text($text);
        $this->popover->popup();
    }

    public function hide(): void
    {
        $this->popover->popdown();
    }
}
