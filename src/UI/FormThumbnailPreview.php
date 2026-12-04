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
    private Entry $marginEntry;
    private Entry $thresholdEntry;
    private Entry $gridEntry;
    private ?Box $previewBox = null;

    private bool $parented = false;

    private string $formName = '';

    /** @var null|\Closure(string): void */
    private ?\Closure $onOpen = null;

    /** @var null|\Closure(string, int, int, int): bool */
    private ?\Closure $onSettingsUpdate = null;

    public function __construct(?callable $onOpen = null, ?callable $onSettingsUpdate = null)
    {
        $this->onOpen = $onOpen === null ? null : $onOpen(...);
        $this->onSettingsUpdate = $onSettingsUpdate === null ? null : $onSettingsUpdate(...);

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label(''))->cssClass('designer-section')->xalign(0.0);
        $this->settings = (new Label(''))
            ->cssClass('form-thumbnail-settings')
            ->xalign(0.0)
            ->wrap(true);
        $this->marginEntry = $this->settingEntry('16');
        $this->thresholdEntry = $this->settingEntry('6');
        $this->gridEntry = $this->settingEntry('8');
        $settingsRow = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('form-thumbnail-settings-row')
            ->append(
                (new Label('Marge'))->cssClass('form-thumbnail-settings'),
                $this->marginEntry,
                (new Label('Seuil'))->cssClass('form-thumbnail-settings'),
                $this->thresholdEntry,
                (new Label('Pas'))->cssClass('form-thumbnail-settings'),
                $this->gridEntry,
                (new Button('OK'))
                    ->cssClass('designer-grid-toggle')
                    ->onClicked(fn () => $this->applySettings()),
            );
        $this->content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('form-thumbnail-preview')
            ->append($this->title, $this->settings, $settingsRow);

        $this->popover->setChild($this->content->raw());
    }

    private function settingEntry(string $value): Entry
    {
        $entry = (new Entry('', $value))->cssClass('designer-entry');
        $entry->raw()->setSizeRequest(34, -1);
        return $entry;
    }

    private function applySettings(): void
    {
        if ($this->formName === '' || $this->onSettingsUpdate === null) {
            return;
        }

        $updated = ($this->onSettingsUpdate)(
            $this->formName,
            (int) $this->marginEntry->text(),
            (int) $this->thresholdEntry->text(),
            (int) $this->gridEntry->text(),
        );

        if ($updated) {
            $this->hide();
        }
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
        $this->marginEntry->setText((string) (int) ($form['margin'] ?? 16));
        $this->thresholdEntry->setText((string) (int) ($form['snapThreshold'] ?? 6));
        $this->gridEntry->setText((string) (int) ($form['gridSize'] ?? 8));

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
