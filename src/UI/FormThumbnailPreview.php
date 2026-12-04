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
    private Label $sizeLabel;
    private Label $settings;
    private int $previewWidth = 240;
    private int $previewHeight = 160;

    /** @var null|array<string, mixed> */
    private ?array $currentForm = null;

    private Entry $marginEntry;
    private Entry $thresholdEntry;
    private Entry $gridEntry;
    private Entry $widthEntry;
    private Entry $heightEntry;
    private Button $gridToggle;
    private Button $guidesToggle;

    /** @var array<string, Button> */
    private array $filterToggles = [];

    private bool $gridEnabled = true;

    private bool $guidesEnabled = true;

    /** @var array<string, bool> */
    private array $filterState = [
        'margins' => true,
        'nearest' => true,
        'spacing' => true,
        'centers' => true,
        'alignments' => true,
    ];

    private ?Box $previewBox = null;

    private bool $parented = false;

    private string $formName = '';

    /** @var null|\Closure(string): void */
    private ?\Closure $onOpen = null;

    /** @var null|\Closure(string, int, int, int, int, int, bool, bool, array<string, bool>): bool */
    private ?\Closure $onSettingsUpdate = null;

    /** @var null|\Closure(int, int): void */
    private ?\Closure $onResize = null;

    public function __construct(
        ?callable $onOpen = null,
        ?callable $onSettingsUpdate = null,
        int $width = 240,
        int $height = 160,
        ?callable $onResize = null,
    ) {
        $this->onOpen = $onOpen === null ? null : $onOpen(...);
        $this->onSettingsUpdate = $onSettingsUpdate === null ? null : $onSettingsUpdate(...);
        $this->onResize = $onResize === null ? null : $onResize(...);
        $this->previewWidth = max(180, min(480, $width));
        $this->previewHeight = max(120, min(320, $height));

        $this->popover = RawPopover::new();
        $this->popover->setHasArrow(false);
        $this->popover->setAutohide(true);

        $this->title = (new Label(''))->cssClass('designer-section')->xalign(0.0);
        $this->sizeLabel = (new Label($this->previewWidth . '×' . $this->previewHeight))
            ->cssClass('form-thumbnail-settings');
        $titleRow = (new Box(Orientation::HORIZONTAL, 4))->append(
            $this->title->expand(true, false),
            $this->sizeLabel,
            (new Button('−'))
                ->cssClass('designer-grid-toggle')
                ->onClicked(fn () => $this->adjustPreview(-40)),
            (new Button('+'))
                ->cssClass('designer-grid-toggle')
                ->onClicked(fn () => $this->adjustPreview(40)),
        );
        $this->settings = (new Label(''))
            ->cssClass('form-thumbnail-settings')
            ->xalign(0.0)
            ->wrap(true);
        $this->marginEntry = $this->settingEntry('16');
        $this->thresholdEntry = $this->settingEntry('6');
        $this->gridEntry = $this->settingEntry('8');
        $this->widthEntry = $this->settingEntry('720');
        $this->heightEntry = $this->settingEntry('480');
        $this->widthEntry->raw()->setTooltipText('Largeur du canevas');
        $this->heightEntry->raw()->setTooltipText('Hauteur du canevas');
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

        $this->gridToggle = (new Button('Grille'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->toggleGrid());
        $this->guidesToggle = (new Button('Guides'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->toggleGuides());

        $filterRow = new Box(Orientation::HORIZONTAL, 3);
        foreach ([
            'margins' => 'Marges',
            'nearest' => 'Voisin',
            'spacing' => 'Espacements',
            'centers' => 'Centre',
            'alignments' => 'Alignements',
        ] as $key => $label) {
            $toggle = (new Button(substr($label, 0, 1)))
                ->cssClass('designer-grid-toggle')
                ->onClicked(fn () => $this->toggleFilter($key));
            $toggle->raw()->setTooltipText($label);
            $this->filterToggles[$key] = $toggle;
            $filterRow->append($toggle);
        }

        $this->content = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('form-thumbnail-preview')
            ->append(
                $titleRow,
                $this->settings,
                $settingsRow,
                (new Box(Orientation::HORIZONTAL, 4))->append(
                    (new Label('L'))->cssClass('form-thumbnail-settings'),
                    $this->widthEntry,
                    (new Label('H'))->cssClass('form-thumbnail-settings'),
                    $this->heightEntry,
                ),
                (new Box(Orientation::HORIZONTAL, 4))->append(
                    $this->gridToggle,
                    $this->guidesToggle,
                    $filterRow,
                ),
            );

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
            (int) $this->widthEntry->text(),
            (int) $this->heightEntry->text(),
            $this->gridEnabled,
            $this->guidesEnabled,
            $this->filterState,
        );

        if ($updated) {
            $this->hide();
        }
    }

    private function toggleGrid(): void
    {
        $this->gridEnabled = !$this->gridEnabled;
        $this->refreshToggle($this->gridToggle, $this->gridEnabled);
    }

    private function toggleGuides(): void
    {
        $this->guidesEnabled = !$this->guidesEnabled;
        $this->refreshToggle($this->guidesToggle, $this->guidesEnabled);
    }

    private function toggleFilter(string $key): void
    {
        if (!isset($this->filterToggles[$key])) {
            return;
        }

        $this->filterState[$key] = !($this->filterState[$key] ?? true);
        $this->refreshToggle($this->filterToggles[$key], $this->filterState[$key]);
    }

    private function refreshToggle(Button $button, bool $enabled): void
    {
        $button->removeCssClass('selected');
        if ($enabled) {
            $button->cssClass('selected');
        }
    }

    private function adjustPreview(int $delta): void
    {
        $size = self::resize($this->previewWidth, $this->previewHeight, $delta);
        $this->previewWidth = $size['width'];
        $this->previewHeight = $size['height'];
        $this->sizeLabel->text($this->previewWidth . '×' . $this->previewHeight);

        if ($this->onResize !== null) {
            ($this->onResize)($this->previewWidth, $this->previewHeight);
        }

        if ($this->currentForm !== null) {
            $this->renderPreview($this->currentForm);
        }
    }

    public function setSize(int $width, int $height): void
    {
        $this->previewWidth = max(180, min(480, $width));
        $this->previewHeight = max(120, min(320, $height));
        $this->sizeLabel->text($this->previewWidth . '×' . $this->previewHeight);

        if ($this->currentForm !== null) {
            $this->renderPreview($this->currentForm);
        }
    }

    /** @param array<string, mixed> $form */
    private function renderPreview(array $form): void
    {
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
            FormThumbnail::render($form, $this->previewWidth, $this->previewHeight),
            $openButton,
        );
        $this->content->append($this->previewBox);
    }

    /** @return array{width: int, height: int} */
    public static function resize(int $width, int $height, int $delta): array
    {
        $width = max(180, min(480, $width + $delta));
        $height = max(120, min(320, (int) round($width * 2 / 3)));

        return ['width' => $width, 'height' => $height];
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

        return 'Canevas ' . (int) ($form['width'] ?? 720) . ' × ' . (int) ($form['height'] ?? 480)
            . ' · Marge ' . (int) ($form['margin'] ?? 16) . ' px'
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
        $this->currentForm = $form;
        $this->title->text($name);
        $this->settings->text(self::summary($form));
        $this->marginEntry->setText((string) (int) ($form['margin'] ?? 16));
        $this->thresholdEntry->setText((string) (int) ($form['snapThreshold'] ?? 6));
        $this->gridEntry->setText((string) (int) ($form['gridSize'] ?? 8));
        $this->widthEntry->setText((string) (int) ($form['width'] ?? 720));
        $this->heightEntry->setText((string) (int) ($form['height'] ?? 480));
        $this->gridEnabled = (bool) ($form['gridEnabled'] ?? true);
        $this->guidesEnabled = (bool) ($form['guidesEnabled'] ?? true);
        $filters = is_array($form['guideFilters'] ?? null) ? $form['guideFilters'] : [];
        $this->refreshToggle($this->gridToggle, $this->gridEnabled);
        $this->refreshToggle($this->guidesToggle, $this->guidesEnabled);
        foreach ($this->filterToggles as $key => $toggle) {
            $this->filterState[$key] = (bool) ($filters[$key] ?? true);
            $this->refreshToggle($toggle, $this->filterState[$key]);
        }

        $this->renderPreview($form);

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
