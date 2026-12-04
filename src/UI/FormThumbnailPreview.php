<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\Popover as RawPopover;

/**
 * Aperçu agrandi d'un formulaire au survol de sa vignette.
 */
final class FormThumbnailPreview
{
    private RawPopover $popover;
    private Box $content;
    private Label $title;
    private ?Widget $preview = null;

    private bool $parented = false;

    public function __construct()
    {
        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label(''))->cssClass('designer-section')->xalign(0.0);
        $this->content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('form-thumbnail-preview')
            ->append($this->title);

        $this->popover->setChild($this->content->raw());
    }

    /** @param array<string, mixed> $form */
    public function show(Widget $anchor, string $name, array $form): void
    {
        $this->title->text($name);

        if ($this->preview !== null) {
            $this->content->remove($this->preview);
            $this->preview = null;
        }

        $this->preview = FormThumbnail::render($form, 240, 160);
        $this->content->append($this->preview);

        if ($this->parented) {
            $this->popover->popdown();
            $this->popover->unparent();
        }

        $this->popover->setParent($anchor->raw());
        $this->parented = true;
        $this->popover->popup();
    }

    public function hide(): void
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
}
