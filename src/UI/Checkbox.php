<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw;

/**
 * Case à cocher légère construite sur un bouton plat.
 *
 * Le rendu utilise ☐/☑ et le bouton conserve le focus clavier GTK.
 */
final class Checkbox extends Widget
{
    private string $label;

    private bool $active;

    /** @var list<\Closure(self): void> */
    private array $handlers = [];

    public function __construct(string $label = '', bool $active = false)
    {
        $this->label = $label;
        $this->active = $active;

        parent::__construct(Raw\Button::new());
        $this->cssClass('form-checkbox');
        $this->raw()->setHasFrame(false);
        $this->raw()->onClicked(fn () => $this->toggle());
        $this->refresh();
    }

    public function raw(): Raw\Button
    {
        /** @var Raw\Button $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function label(string $label): static
    {
        $this->label = $label;
        $this->refresh();
        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;
        $this->refresh();
        return $this;
    }

    public function onChanged(callable $handler): static
    {
        $this->handlers[] = $handler(...);
        return $this;
    }

    public function toggle(): static
    {
        $this->active = !$this->active;
        $this->refresh();

        foreach ($this->handlers as $handler) {
            $handler($this);
        }

        return $this;
    }

    private function refresh(): void
    {
        $this->raw()->setLabel(($this->active ? '☑ ' : '☐ ') . $this->label);
    }
}
