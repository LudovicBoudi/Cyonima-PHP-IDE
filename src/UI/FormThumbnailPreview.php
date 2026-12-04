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
    private Label $settings;
    private ?Box $previewBox = null;

    private bool $parented = false;

    private string $formName = '';

    /** @var null|\Closure(string): void */
    private ?\Closure $onOpen = null;

    public function __construct(?callable $onOpen = null)
    {
        $this->onOpen = $onOpen === null ? null : $onOpen(...);

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label(''))->cssClass('designer-section')->xalign(0.0);
        $this->settings = (new Label(''))
            ->cssClass('form-thumbnail-settings')
            ->xalign(0.0)
            ->wrap(true);
        $this->content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('form-thumbnail-preview')
            ->append($this->title, $this->settings);

        $this->popover->setChild($this->content->raw());
    }

    /** @param array<string, mixed> $form */
    public static function summary(array $form): string
    {
        $filters = is_array($form['guideFilters'] ?? null) ? $form['guideFilters'] : [];
        $active = 0;
        foreach (['margins', 'nearest', 'spacing', 'centers', 'alignments'] as $key) {
            if (($filters[$key] ?? true) === true) {
                $active++;
            }
        }

        return 'Marge ' . (int) ($form['margin'] ?? 16) . ' px'
            . ' · Seuil ' . (int) ($form['snapThreshold'] ?? 6) . ' px'
            . ' · Grille ' . (int) ($form['gridSize'] ?? 8) . ' px'
            . ' · Grille ' . (($form['gridEnabled'] ?? true) ? 'activée' : 'désactivée')
            . ' · Guides ' . (($form['guidesEnabled'] ?? true) ? 'activés' : 'désactivés')
            . ' · Repères ' . $active . '/5';
    }

    public function widget(): Widget
    {
        return $this->content;
    }

    /** @param array<string, mixed> $form */
    public function show(Widget $anchor, string $name, array $form): void
    {
        $this->formName = $name;
        $this->title->text($name);
        $this->settings->text(self::summary($form));

        if ($this->previewBox !== null) {
            $this->content->remove($this->previewBox);
            $this->previewBox = null;
        }

        $openButton = (new Button('Ouvrir'))
            ->cssClass('designer-grid-toggle selected')
            ->expand(true, false)
            ->onClicked(function (): void {
                $name = $this->formName;
                $callback = $this->onOpen;
                $this->hide();

                if ($callback !== null && $name !== '') {
                    $callback($name);
                }
            });

        $this->previewBox = (new Box(Orientation::VERTICAL, 6))->append(
            FormThumbnail::render($form, 240, 160),
            $openButton,
        );
        $this->content->append($this->previewBox);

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
