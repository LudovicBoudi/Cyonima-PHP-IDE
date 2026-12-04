<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Liste déroulante légère : bouton + popover d'options.
 */
final class Select extends Widget
{
    private RawPopover $popover;
    private Box $content;

    /** @var list<string> */
    private array $options;

    private int $selected = 0;

    /** @var list<Button> */
    private array $optionButtons = [];

    /** @var list<\Closure(self): void> */
    private array $handlers = [];

    /** @param list<string> $options */
    public function __construct(array $options = ['Option'], int $selected = 0)
    {
        $this->options = array_values(array_filter(
            array_map(static fn ($option): string => trim((string) $option), $options),
            static fn (string $option): bool => $option !== '',
        ));
        if ($this->options === []) {
            $this->options = ['Option'];
        }

        $this->selected = max(0, min(count($this->options) - 1, $selected));

        parent::__construct(Raw\Button::new());
        $this->cssClass('form-select');
        $this->raw()->setHasFrame(true);

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);
        $this->popover->setParent($this->raw());

        $this->content = (new Box(Orientation::VERTICAL, 2))->cssClass('form-select-popover');
        $this->popover->setChild($this->content->raw());

        $this->rebuildOptions();
        $this->raw()->onClicked(fn () => $this->popover->popup());
        $this->refreshLabel();
    }

    public function raw(): Raw\Button
    {
        /** @var Raw\Button $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function value(): string
    {
        return $this->options[$this->selected];
    }

    public function selectedIndex(): int
    {
        return $this->selected;
    }

    public function setSelected(int $index): static
    {
        $index = max(0, min(count($this->options) - 1, $index));
        if ($index === $this->selected) {
            return $this;
        }

        $this->selected = $index;
        $this->refreshLabel();

        foreach ($this->handlers as $handler) {
            $handler($this);
        }

        return $this;
    }

    /** @param list<string> $options */
    public function setOptions(array $options): static
    {
        $this->options = array_values(array_filter(
            array_map(static fn ($option): string => trim((string) $option), $options),
            static fn (string $option): bool => $option !== '',
        ));
        if ($this->options === []) {
            $this->options = ['Option'];
        }

        $this->selected = max(0, min(count($this->options) - 1, $this->selected));
        $this->rebuildOptions();
        $this->refreshLabel();

        return $this;
    }

    public function onChanged(callable $handler): static
    {
        $this->handlers[] = $handler(...);
        return $this;
    }

    public function __destruct()
    {
        $this->popover->popdown();
        $this->popover->unparent();
    }

    private function rebuildOptions(): void
    {
        foreach ($this->optionButtons as $button) {
            $this->content->remove($button);
        }
        $this->optionButtons = [];

        foreach ($this->options as $index => $option) {
            $button = (new Button($option))
                ->cssClass('form-select-option')
                ->onClicked(function () use ($index): void {
                    $this->popover->popdown();
                    $this->setSelected($index);
                });
            $this->content->append($button);
            $this->optionButtons[] = $button;
        }
    }

    private function refreshLabel(): void
    {
        $this->raw()->setLabel($this->value() . ' ▾');
    }
}
