<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Popover compact pour filtrer les cotes de distance du concepteur.
 *
 * Trois catégories indépendantes : marges du canevas, voisin le plus proche et
 * espacements égaux. Le bouton affiche le nombre de catégories actives.
 */
final class DistanceFilter
{
    private RawPopover $popover;
    private Button $trigger;
    private Box $content;

    /** @var array<string, Button> */
    private array $options = [];

    private bool $parented = false;

    private bool $margins;

    private bool $nearest;

    private bool $spacing;

    /** @var null|\Closure(bool, bool, bool): void */
    private ?\Closure $onChange = null;

    public function __construct(
        bool $margins = true,
        bool $nearest = true,
        bool $spacing = true,
    ) {
        $this->margins = $margins;
        $this->nearest = $nearest;
        $this->spacing = $spacing;

        $this->trigger = (new Button())
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->popover->popup());
        $this->trigger->raw()->setTooltipText('Filtrer les cotes de distance');

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);
        $this->popover->setParent($this->trigger->raw());
        $this->parented = true;

        $this->content = (new Box(Orientation::VERTICAL, 4))->cssClass('distance-filter');
        $this->content->append(
            (new Label('COTES DE DISTANCE'))->cssClass('distance-filter-title')->xalign(0.0),
        );

        foreach ([
            'margins' => 'Marges du canevas',
            'nearest' => 'Voisin le plus proche',
            'spacing' => 'Espacements égaux',
        ] as $key => $label) {
            $button = (new Button($label))
                ->cssClass('distance-filter-option')
                ->expand(true, false)
                ->onClicked(fn () => $this->toggle($key));
            $this->content->append($button);
            $this->options[$key] = $button;
        }

        $this->popover->setChild($this->content->raw());
        $this->refresh();
    }

    public function button(): Button
    {
        return $this->trigger;
    }

    public function onChange(callable $callback): static
    {
        $this->onChange = $callback(...);

        return $this;
    }

    /** @return array{margins: bool, nearest: bool, spacing: bool} */
    public function state(): array
    {
        return [
            'margins' => $this->margins,
            'nearest' => $this->nearest,
            'spacing' => $this->spacing,
        ];
    }

    public function setState(bool $margins, bool $nearest, bool $spacing): static
    {
        $this->margins = $margins;
        $this->nearest = $nearest;
        $this->spacing = $spacing;
        $this->refresh();

        return $this;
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

    private function toggle(string $key): void
    {
        match ($key) {
            'margins' => $this->margins = !$this->margins,
            'nearest' => $this->nearest = !$this->nearest,
            'spacing' => $this->spacing = !$this->spacing,
            default => null,
        };

        $this->refresh();

        if ($this->onChange !== null) {
            ($this->onChange)($this->margins, $this->nearest, $this->spacing);
        }
    }

    private function refresh(): void
    {
        $active = 0;

        foreach ([
            'margins' => $this->margins,
            'nearest' => $this->nearest,
            'spacing' => $this->spacing,
        ] as $key => $enabled) {
            $button = $this->options[$key] ?? null;
            if ($button === null) {
                continue;
            }

            $labels = [
                'margins' => 'Marges du canevas',
                'nearest' => 'Voisin le plus proche',
                'spacing' => 'Espacements égaux',
            ];
            $button
                ->removeCssClass('selected')
                ->label(($enabled ? '✓ ' : '') . ($labels[$key] ?? $key));

            if ($enabled) {
                $button->cssClass('selected');
                $active++;
            }
        }

        $this->trigger->label('Cotes : ' . $active . '/3');
    }
}
