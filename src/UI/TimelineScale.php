<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\RawObject;
use Cyonima\Gtk\Raw\Widget as RawWidget;
use Cyonima\Runtime\GtkRange;

/** Curseur temporel de la timeline d’animation (0–60 s). */
final class TimelineScale extends Widget
{
    public const MAX_SECONDS = 60.0;

    private bool $updating = false;

    private float $span = self::MAX_SECONDS;

    /** @var list<\Closure(float): void> */
    private array $handlers = [];

    public function __construct(float $value = 0.0)
    {
        $pointer = GtkRange::newScale(0, 0.0, self::MAX_SECONDS, 0.05);
        parent::__construct(RawWidget::wrap(RawObject::adopt($pointer), true));

        GtkRange::setDrawValue($this->raw()->handle(), true);
        GtkRange::setDigits($this->raw()->handle(), 1);
        GtkRange::setValuePosition($this->raw()->handle(), 1);
        $this->raw()->setSizeRequest(220, -1);
        $this->setSpan(self::MAX_SECONDS);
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

    public function span(): float
    {
        return $this->span;
    }

    public function setSpan(float $seconds): static
    {
        $this->span = max(1.0, min(self::MAX_SECONDS, $seconds));
        GtkRange::setRange($this->raw()->handle(), 0.0, $this->span);
        GtkRange::clearMarks($this->raw()->handle());
        $midpoint = $this->span / 2.0;

        foreach ([0.0, $midpoint, $this->span] as $mark) {
            GtkRange::addMark(
                $this->raw()->handle(),
                $mark,
                3,
                (string) round($mark, 1) . ' s',
            );
        }

        if ($this->value() > $this->span) {
            $this->setValue($this->span);
        }

        return $this;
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
            max(0.0, min(self::MAX_SECONDS, $value)),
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
