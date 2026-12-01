<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Popover compact pour filtrer les repères et cotes de distance du concepteur.
 *
 * Cinq catégories indépendantes : marges, centre, alignements, espacements
 * égaux et voisin le plus proche, plus le seuil d'aimantation. Le bouton
 * affiche le nombre de catégories actives.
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

    private bool $centers;

    private bool $alignments;

    private int $threshold;

    private Entry $thresholdEntry;

    /** @var null|\Closure(bool, bool, bool, bool, bool): void */
    private ?\Closure $onChange = null;

    /** @var null|\Closure(int): void */
    private ?\Closure $onThresholdChange = null;

    public function __construct(
        bool $margins = true,
        bool $nearest = true,
        bool $spacing = true,
        bool $centers = true,
        bool $alignments = true,
        int $threshold = 6,
    ) {
        $this->margins = $margins;
        $this->nearest = $nearest;
        $this->spacing = $spacing;
        $this->centers = $centers;
        $this->alignments = $alignments;
        $this->threshold = $threshold;

        $this->trigger = (new Button())
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->popover->popup());
        $this->trigger->raw()->setTooltipText('Filtrer les repères et cotes');

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);
        $this->popover->setParent($this->trigger->raw());
        $this->parented = true;

        $this->content = (new Box(Orientation::VERTICAL, 4))->cssClass('distance-filter');
        $this->content->append(
            (new Label('REPÈRES ET COTES'))->cssClass('distance-filter-title')->xalign(0.0),
        );

        foreach ($this->labels() as $key => $label) {
            $button = (new Button($label))
                ->cssClass('distance-filter-option')
                ->expand(true, false)
                ->onClicked(fn () => $this->toggle($key));
            $this->content->append($button);
            $this->options[$key] = $button;
        }

        $this->content->append(
            (new Label('SEUIL D’AIMANTATION'))->cssClass('distance-filter-title')->xalign(0.0),
        );

        $this->thresholdEntry = (new Entry('', (string) $this->threshold))
            ->cssClass('designer-entry')
            ->onActivate(fn () => $this->applyThreshold());
        $this->thresholdEntry->raw()->setSizeRequest(52, -1);

        $this->content->append(
            (new Box(Orientation::HORIZONTAL, 6))->append(
                (new Label('Seuil (px)'))->cssClass('designer-hint')->expand(true, false),
                $this->thresholdEntry,
                (new Button('Appliquer'))
                    ->cssClass('designer-grid-toggle')
                    ->onClicked(fn () => $this->applyThreshold()),
            ),
        );

        $this->content->raw()->setSizeRequest(240, -1);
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

    public function onThresholdChange(callable $callback): static
    {
        $this->onThresholdChange = $callback(...);

        return $this;
    }

    public function setThreshold(int $threshold): static
    {
        $this->threshold = $threshold;
        $this->thresholdEntry->setText((string) $threshold);

        return $this;
    }

    /**
     * @return array{
     *     margins: bool, nearest: bool, spacing: bool, centers: bool, alignments: bool
     * }
     */
    public function state(): array
    {
        return [
            'margins' => $this->margins,
            'nearest' => $this->nearest,
            'spacing' => $this->spacing,
            'centers' => $this->centers,
            'alignments' => $this->alignments,
        ];
    }

    public function setState(
        bool $margins,
        bool $nearest,
        bool $spacing,
        bool $centers,
        bool $alignments,
    ): static {
        $this->margins = $margins;
        $this->nearest = $nearest;
        $this->spacing = $spacing;
        $this->centers = $centers;
        $this->alignments = $alignments;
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

    private function applyThreshold(): void
    {
        $value = (int) $this->thresholdEntry->text();

        if ($this->onThresholdChange !== null) {
            ($this->onThresholdChange)($value);
            return;
        }

        $this->setThreshold($value);
    }

    private function toggle(string $key): void
    {
        match ($key) {
            'margins' => $this->margins = !$this->margins,
            'nearest' => $this->nearest = !$this->nearest,
            'spacing' => $this->spacing = !$this->spacing,
            'centers' => $this->centers = !$this->centers,
            'alignments' => $this->alignments = !$this->alignments,
            default => null,
        };

        $this->refresh();

        if ($this->onChange !== null) {
            ($this->onChange)(
                $this->margins,
                $this->nearest,
                $this->spacing,
                $this->centers,
                $this->alignments,
            );
        }
    }

    private function refresh(): void
    {
        $active = 0;

        foreach ($this->labels() as $key => $label) {
            $button = $this->options[$key] ?? null;
            if ($button === null) {
                continue;
            }

            $enabled = match ($key) {
                'margins' => $this->margins,
                'nearest' => $this->nearest,
                'spacing' => $this->spacing,
                'centers' => $this->centers,
                'alignments' => $this->alignments,
                default => false,
            };

            $button
                ->removeCssClass('selected')
                ->label(($enabled ? '✓ ' : '') . $label);

            if ($enabled) {
                $button->cssClass('selected');
                $active++;
            }
        }

        $this->trigger->label('Repères : ' . $active . '/5');
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        return [
            'margins' => 'Marges du canevas',
            'centers' => 'Centre du canevas',
            'alignments' => 'Alignements',
            'spacing' => 'Espacements égaux',
            'nearest' => 'Voisin le plus proche',
        ];
    }
}
