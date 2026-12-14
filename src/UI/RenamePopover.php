<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/** Petit popover de saisie pour renommer un symbole ou nommer un fichier. */
final class RenamePopover
{
    private RawPopover $popover;

    private Entry $entry;

    private ?Label $heading;

    /** @var \Closure(string): void */
    private \Closure $onConfirm;

    public function __construct(
        Widget $anchor,
        callable $onConfirm,
        string $placeholder = 'Nouveau nom…',
        string $confirmLabel = 'Renommer',
        string $heading = '',
    ) {
        $this->onConfirm = $onConfirm(...);

        $this->entry = (new Entry($placeholder))->sizeRequest(260, -1);
        $this->entry->onActivate(fn () => $this->confirm());

        $confirm = (new Button($confirmLabel))
            ->cssClass('suggested-action')
            ->onClicked(fn () => $this->confirm());

        $content = new Box(Orientation::VERTICAL, 6);
        $this->heading = $heading === '' ? null : (new Label($heading))->wrap();

        if ($this->heading !== null) {
            $content->append($this->heading);
        }

        $content->append($this->entry, $confirm);

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(true);
        $this->popover->setAutohide(true);
        $this->popover->setParent($anchor->raw());
        $this->popover->setChild($content->raw());
    }

    public function open(string $initial = ''): void
    {
        $this->entry->setText($initial);
        $this->popover->popup();
        $this->entry->grabFocus();
    }

    public function close(): void
    {
        $this->popover->popdown();
    }

    public function value(): string
    {
        return trim($this->entry->text());
    }

    public function heading(string $text): void
    {
        $this->heading?->text($text);
    }

    private function confirm(): void
    {
        $value = $this->value();

        if ($value === '') {
            return;
        }

        $this->close();
        ($this->onConfirm)($value);
    }
}
