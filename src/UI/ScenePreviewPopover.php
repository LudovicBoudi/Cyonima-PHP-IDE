<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;
use Cyonima\Runtime\SceneDocument;

/** Aperçu agrandi d’une scène au survol de sa miniature. */
final class ScenePreviewPopover
{
    private RawPopover $popover;

    public function __construct()
    {
        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);
    }

    public function show(Widget $anchor, string $name, SceneDocument $scene): void
    {
        $content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('scene-preview')
            ->append(
                (new Label($name))->cssClass('scene-preview-title')->xalign(0.0),
                SceneThumbnail::render($scene, 320, 220),
                (new Label(
                    $scene->width() . ' × ' . $scene->height()
                    . ' · ' . $scene->entityCount() . ' entité(s)',
                ))->cssClass('scene-preview-meta')->xalign(0.0),
            );

        $this->popover->setParent($anchor->raw());
        $this->popover->setChild($content->raw());
        $this->popover->popup();
    }

    public function hide(): void
    {
        $this->popover->popdown();
    }
}
