<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\RawObject;
use Cyonima\Gtk\Raw\Widget as RawWidget;
use Cyonima\Runtime\GtkRange;

/** Curseur graphique d’opacité, exprimé en pourcentage (0–100). */
final class OpacityScale extends Widget
{
    private bool $updating = false;

    /** @var list<\Closure(float): void> */
    private array $handlers = [];

    public function __construct(float $value = 100.0)
    {
        $pointer = GtkRange::newScale(0, 0.0, 100.0, 5.0);
        parent::__construct(RawWidget::wrap(RawObject::adopt($pointer), true));

        GtkRange::setDrawValue($this->raw()->handle(), true);
        GtkRange::setDigits($this->raw()->handle(), 0);
        GtkRange::setValuePosition($this->raw()->handle(), 1);
        GtkRange::addMark($this->raw()->handle(), 0.0, 3, '0 %');
        GtkRange::addMark($this->raw()->handle(), 50.0, 3, '50 %');
        GtkRange::addMark($this->raw()->handle(), 100.0, 3, '100 %');
        $this->raw()->setSizeRequest(190, -1);
        $this->setValue($value);

        $this->raw()->connectSignal(
            'value-changed',
            function (): void {
                if ($this->updating) {
                    return;
                }

                foreach ($this->handlers as $handler) {
                    $handler($this->value());
                }
            },
            [],
            false,
        );
    }

    public function raw(): RawWidget
    {
        /** @var RawWidget $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function value(): float
    {
        return GtkRange::value($this->raw()->handle());
    }

    public function setValue(float $value): static
    {
        $this->updating = true;
        GtkRange::setValue(
            $this->raw()->handle(),
            max(0.0, min(100.0, $value)),
        );
        $this->updating = false;

        return $this;
    }

    public function onChanged(callable $handler): static
    {
        $this->handlers[] = $handler(...);
        return $this;
    }
}
