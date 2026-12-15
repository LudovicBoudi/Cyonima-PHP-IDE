<?php

declare(strict_types=1);

namespace Cyonima\App;

use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\FormCompiler;
use Cyonima\Gtk\Raw\CssProvider as RawCssProvider;
use Cyonima\Gtk\Raw\EventControllerKey as RawEventControllerKey;
use Cyonima\Gtk\Raw\EventControllerMotion as RawEventControllerMotion;
use Cyonima\Gtk\Raw\GestureClick as RawGestureClick;
use Cyonima\Gtk\Raw\GestureDrag as RawGestureDrag;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\StyleContext;
use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\AlignmentGuides;
use Cyonima\Runtime\DesignerSettings;
use Cyonima\Runtime\FilePicker;
use Cyonima\Runtime\FormDocument;
use Cyonima\Runtime\FormTrash;
use Cyonima\Runtime\Loop;
use Cyonima\Runtime\ProjectFactory;
use Cyonima\Runtime\SelectionLayout;
use Cyonima\Runtime\UndoStack;
use Cyonima\UI\AdwWindow;
use Cyonima\UI\AssetPicker;
use Cyonima\UI\Box;
use Cyonima\UI\Button;
use Cyonima\UI\Checkbox;
use Cyonima\UI\DistanceFilter;
use Cyonima\UI\Entry;
use Cyonima\UI\Fixed;
use Cyonima\UI\FormDeletePrompt;
use Cyonima\UI\FormDuplicatePrompt;
use Cyonima\UI\FormRestorePrompt;
use Cyonima\UI\FormThumbnail;
use Cyonima\UI\FormThumbnailPreview;
use Cyonima\UI\FormTrashPopover;
use Cyonima\UI\Icon;
use Cyonima\UI\IconButton;
use Cyonima\UI\Image;
use Cyonima\UI\Label;
use Cyonima\UI\MenuBar;
use Cyonima\UI\PropertyGrid;
use Cyonima\UI\QuickPick;
use Cyonima\UI\ScrolledWindow;
use Cyonima\UI\SectionLabel;
use Cyonima\UI\Select;
use Cyonima\UI\Separator;
use Cyonima\UI\SwitchRow;
use Cyonima\UI\Theme;
use Cyonima\UI\Video;
use Cyonima\UI\Widget;
use FFI;

/**
 * Concepteur visuel de formulaires.
 *
 * Palette à gauche, canevas au centre, propriétés à droite. Les contrôles se
 * déposent par glisser-déposer ou par clic. Le formulaire est sérialisé en
 * `.cyonima/forms/*.form.json` et généré en classe PHP `App\Forms\...`.
 */
final class DesignerWindow
{
    private const POINT_CDEF = <<<'C'
        typedef struct { float x, y; } CyonimaPoint;
        int gtk_widget_compute_point(void *widget, void *target, const CyonimaPoint *point, CyonimaPoint *out);
        C;

    private const DISTANCE_LABEL_WIDTH = 58;

    private const DISTANCE_LABEL_HEIGHT = 20;

    /** @var array<string, array{icon: string, hint: string}> */
    private const PALETTE = [
        'label' => [
            'icon' => 'format-text-plaintext-symbolic',
            'hint' => 'Texte statique',
            'category' => 'TEXTE',
        ],
        'button' => [
            'icon' => 'insert-object-symbolic',
            'hint' => 'Bouton cliquable',
            'category' => 'INTERACTIONS',
        ],
        'entry' => [
            'icon' => 'input-keyboard-symbolic',
            'hint' => 'Saisie d’une ligne',
            'category' => 'INTERACTIONS',
        ],
        'switch' => [
            'icon' => 'preferences-system-symbolic',
            'hint' => 'Activer / désactiver',
            'category' => 'INTERACTIONS',
        ],
        'image' => [
            'icon' => 'image-x-generic-symbolic',
            'hint' => 'Image locale',
            'category' => 'MÉDIA',
        ],
        'video' => [
            'icon' => 'video-x-generic-symbolic',
            'hint' => 'Vidéo locale',
            'category' => 'MÉDIA',
        ],
        'separator' => [
            'icon' => 'list-drag-handle-symbolic',
            'hint' => 'Ligne de séparation',
            'category' => 'STRUCTURE',
        ],
        'checkbox' => [
            'icon' => 'checkbox-checked-symbolic',
            'hint' => 'Case à cocher',
            'category' => 'INTERACTIONS',
        ],
        'select' => [
            'icon' => 'pan-down-symbolic',
            'hint' => 'Liste d’options',
            'category' => 'INTERACTIONS',
        ],
        'menu' => [
            'icon' => 'open-menu-symbolic',
            'hint' => 'Barre de menus',
            'category' => 'STRUCTURE',
        ],
    ];

    /** @return array<string, array{icon: string, hint: string}> */
    public static function paletteDefinition(): array
    {
        return self::PALETTE;
    }

    private AdwWindow $window;
    private FormDocument $form;
    private Fixed $canvas;
    private string $root;

    /** @var null|\Closure(string): void */
    private ?\Closure $onSaved = null;

    /** @var null|\Closure(): void */
    private ?\Closure $onClosed = null;

    /** @var list<Widget> */
    private array $keepAlive = [];

    /** @var list<Widget> */
    private array $formRows = [];

    /** @var list<array{name: string, button: Button}> */
    private array $formSearchMatches = [];

    /** @var array<string, array{signature: string, data: array<string, mixed>}> */
    private array $formPaletteCache = [];

    private int $formSearchIndex = -1;

    private ?int $formSearchTimer = null;

    private ?int $thumbnailTimer = null;

    private ?int $thumbnailHideTimer = null;

    private FormThumbnailPreview $thumbnailPreview;

    private Box $formsBox;
    private Entry $formSearchEntry;
    private Button $newFormButton;
    private Button $duplicateFormButton;
    private Label $canvasSizeLabel;
    private Button $gridButton;
    private Button $gridApplyButton;
    private Entry $gridSizeEntry;
    private Button $marginApplyButton;
    private Entry $marginEntry;
    private Button $guideButton;
    private IconButton $resetButton;
    private DistanceFilter $distanceFilter;
    private FormDeletePrompt $deletePrompt;
    private FormDuplicatePrompt $duplicatePrompt;
    private FormRestorePrompt $restorePrompt;
    private FormTrash $formTrash;
    private FormTrashPopover $trashPopover;
    private bool $showGuides = true;
    private int $gridSize = 8;
    private int $margin = 16;
    private int $snapThreshold = AlignmentGuides::THRESHOLD;
    private bool $showGuideMargins = true;
    private bool $showGuideNearest = true;
    private bool $showGuideSpacing = true;
    private bool $showGuideCenters = true;
    private bool $showGuideAlignments = true;
    private ?RawCssProvider $gridProvider = null;

    /** @var list<Widget> */
    private array $guideWidgets = [];

    /** @var list<Label> */
    private array $distanceLabels = [];

    private IconButton $undoButton;
    private IconButton $redoButton;
    private UndoStack $history;
    private bool $snapToGrid = true;
    private Entry $formWidthEntry;
    private Entry $formHeightEntry;
    private PropertyGrid $propertyGrid;
    private AssetPicker $assetPicker;
    private string $assetTarget = 'text';

    /** @var list<object> */
    private array $controllers = [];

    /**
     * @var array<string, array{
     *     wrapper: Box,
     *     child: Widget,
     *     drag: array{0: int, 1: int}
     * }>
     */
    private array $items = [];

    private ?string $selectedId = null;

    /** @var list<string> */
    private array $selectionIds = [];

    /** @var array<string, array{0: int, 1: int}> */
    private array $dragGroup = [];

    /** @var array{0: int, 1: int} */
    private array $dragGroupDelta = [0, 0];

    private ?QuickPick $alignPicker = null;
    private int $cascade = 24;
    private DesignerSettings $settings;

    private Entry $formNameEntry;
    private Entry $nameEntry;
    private Box $eventsBox;
    private Entry $textEntry;
    private Entry $iconEntry;
    private IconButton $textBrowseButton;
    private IconButton $iconBrowseButton;
    private Entry $xEntry;
    private Entry $yEntry;
    private Entry $wEntry;
    private Entry $hEntry;
    private Label $message;
    private Button $applyButton;
    private Button $deleteButton;
    private Button $saveButton;
    private Button $nativeButton;

    /** @var array<string, Button> */
    private array $eventButtons = [];

    public function __construct(
        AdwApplication $app,
        string $root,
        ?callable $onSaved = null,
        ?callable $onClosed = null,
        ?DesignerSettings $settings = null,
    ) {
        $this->root = rtrim(realpath($root) ?: $root, '/');
        $this->onSaved = $onSaved === null ? null : $onSaved(...);
        $this->onClosed = $onClosed === null ? null : $onClosed(...);
        $this->settings = $settings ?? DesignerSettings::default();
        $this->snapToGrid = $this->settings->snapToGrid();
        $this->showGuides = $this->settings->guides();
        $this->gridSize = $this->settings->gridSize();
        $this->margin = $this->settings->margin();
        $this->snapThreshold = $this->settings->snapThreshold();
        $guideFilters = $this->settings->guideFilters();
        $this->showGuideMargins = $guideFilters['margins'];
        $this->showGuideNearest = $guideFilters['nearest'];
        $this->showGuideSpacing = $guideFilters['spacing'];
        $this->showGuideCenters = $guideFilters['centers'];
        $this->showGuideAlignments = $guideFilters['alignments'];
        $this->distanceFilter = new DistanceFilter(
            $this->showGuideMargins,
            $this->showGuideNearest,
            $this->showGuideSpacing,
            $this->showGuideCenters,
            $this->showGuideAlignments,
            $this->snapThreshold,
        );
        $this->distanceFilter->onThresholdChange(
            fn (int $threshold): static => $this->setSnapThreshold($threshold),
        );
        $this->distanceFilter->onChange(
            fn (bool $margins, bool $nearest, bool $spacing, bool $centers, bool $alignments): static => $this->setGuideFilters(
                $margins,
                $nearest,
                $spacing,
                $centers,
                $alignments,
            ),
        );
        $this->deletePrompt = new FormDeletePrompt();
        $this->duplicatePrompt = new FormDuplicatePrompt();
        $this->restorePrompt = new FormRestorePrompt();
        $thumbnailSize = $this->settings->thumbnailSize();
        $this->thumbnailPreview = new FormThumbnailPreview(
            function (string $name): void {
                $this->switchForm($name);
            },
            fn (
                string $name,
                int $margin,
                int $threshold,
                int $grid,
                int $width,
                int $height,
                bool $gridEnabled,
                bool $guidesEnabled,
                array $guideFilters,
            ): bool => $this->updateFormSettings(
                $name,
                $margin,
                $threshold,
                $grid,
                $gridEnabled,
                $guidesEnabled,
                $guideFilters,
                $width,
                $height,
            ),
            $thumbnailSize['width'],
            $thumbnailSize['height'],
            function (int $width, int $height): void {
                $this->settings->setThumbnailSize($width, $height);
            },
        );
        $previewMotion = RawEventControllerMotion::new();
        $previewMotion->connectSignal(
            RawEventControllerMotion::SIGNAL_ENTER,
            fn () => $this->cancelThumbnailHide(),
            ['double', 'double'],
            false,
        );
        $previewMotion->connectSignal(
            RawEventControllerMotion::SIGNAL_LEAVE,
            fn () => $this->scheduleThumbnailHide(),
            [],
            false,
        );
        $this->thumbnailPreview->widget()->raw()->addController($previewMotion);
        $this->controllers[] = $previewMotion;
        $this->formTrash = new FormTrash($this->root);
        $this->formTrash->purgeOlderThan($this->settings->trashRetentionDays());
        $trashState = $this->settings->trashState();
        $trashState['retention'] = $this->settings->trashRetentionDays();
        $this->trashPopover = new FormTrashPopover(
            $this->formTrash,
            fn (string $id): bool => $this->restoreForm($id),
            fn (array $ids): bool => $this->restoreForms($ids),
            fn (): bool => $this->restoreAllForms(),
            fn (): bool => $this->purgeTrash(),
            fn (array $ids): bool => $this->purgeForms($ids),
            $trashState,
            function (string $search, string $sort, string $direction): void {
                $this->settings->setTrashState($search, $sort, $direction);
            },
            function (int $days): void {
                $this->settings->setTrashRetentionDays($days);
            },
        );

        $forms = FormDocument::listForms($this->root);
        $initialName = 'main-form';
        if (FormDocument::load($this->root, $initialName) === null && $forms !== []) {
            $initialName = $forms[0]['name'];
        }
        $this->form = FormDocument::load(
            $this->root,
            $initialName,
            $this->margin,
            $this->snapThreshold,
            $this->gridSize,
            $this->snapToGrid,
            $this->showGuides,
            $guideFilters,
        ) ?? new FormDocument(
            $initialName,
            720,
            480,
            $this->margin,
            $this->snapThreshold,
            $this->gridSize,
            $this->snapToGrid,
            $this->showGuides,
            $guideFilters,
        );
        $this->syncFormSettingsFromDocument();
        $this->history = new UndoStack($this->form->toArray());
        $projectName = ProjectFactory::projectName($this->root);
        $this->window = $app->window('Concepteur d\'interface', $projectName);
        $windowSize = $this->settings->windowSize();
        $this->window->raw()->setDefaultSize($windowSize['width'], $windowSize['height']);

        Theme::apply($this->window);
        $this->assetPicker = new AssetPicker($this->root, function (): void {
            $this->browseSystemAsset($this->assetTarget);
        });

        $this->window->onCloseRequest(function (): void {
            $this->captureWindowSize();
            $this->flushFormSearchPersistence();
            $this->clearThumbnailPreview();
            $this->assetPicker->close();
            $this->distanceFilter->close();
            $this->deletePrompt->close();
            $this->duplicatePrompt->close();
            $this->restorePrompt->close();
            $this->trashPopover->close();

            if ($this->onClosed !== null) {
                ($this->onClosed)();
            }
        });

        $this->build();
    }

    public function present(): void
    {
        $this->window->present();
        $this->applyGridCss();
    }

    public function toggleMaximize(): void
    {
        $this->window->toggleMaximize();
    }

    public function toggleFullscreen(): void
    {
        $this->window->toggleFullscreen();
    }

    public function close(): void
    {
        $this->window->raw()->close();
    }

    public function selectedId(): ?string
    {
        return $this->selectedId;
    }

    /** @return list<string> */
    public function selectedIds(): array
    {
        return $this->selectionIds;
    }

    public function selectionCount(): int
    {
        return count($this->selectionIds);
    }

    public function widgetCount(): int
    {
        return count($this->items);
    }

    /** @return null|array<string, mixed> */
    public function selectedWidget(): ?array
    {
        return $this->selectedId === null ? null : $this->form->get($this->selectedId);
    }

    /** Grille de propriétés du concepteur (sélection courante ou formulaire). */
    public function propertyGrid(): PropertyGrid
    {
        return $this->propertyGrid;
    }

    public function canUndo(): bool
    {
        return $this->history->canUndo();
    }

    public function canRedo(): bool
    {
        return $this->history->canRedo();
    }

    public function undo(): bool
    {
        $snapshot = $this->history->undo();
        if ($snapshot === null) {
            return false;
        }

        $this->restoreSnapshot($snapshot);
        $this->showMessage('Modification annulée.', true);

        return true;
    }

    public function redo(): bool
    {
        $snapshot = $this->history->redo();
        if ($snapshot === null) {
            return false;
        }

        $this->restoreSnapshot($snapshot);
        $this->showMessage('Modification rétablie.', true);

        return true;
    }

    private function commitState(): void
    {
        $this->history->commit($this->form->toArray());
        $this->syncHistoryButtons();
    }

    private function resetHistory(): void
    {
        $this->history->reset($this->form->toArray());
        $this->syncHistoryButtons();
    }

    private function syncHistoryButtons(): void
    {
        $this->undoButton->sensitive($this->history->canUndo());
        $this->redoButton->sensitive($this->history->canRedo());
    }

    /** @param array<string, mixed> $snapshot */
    private function restoreSnapshot(array $snapshot): void
    {
        $selected = $this->selectedId;
        $selection = $this->selectionIds;
        $this->form = FormDocument::fromArray(
            $snapshot,
            $this->settings->margin(),
            $this->settings->snapThreshold(),
            $this->settings->gridSize(),
            $this->settings->snapToGrid(),
            $this->settings->guides(),
            $this->settings->guideFilters(),
        );
        $this->syncFormSettingsFromDocument();
        $this->formNameEntry->setText($this->form->name());
        $this->resetCanvas();
        $this->syncFormFields();
        $this->renderForm();
        $this->refreshFormList();

        if ($selected !== null && isset($this->items[$selected])) {
            $this->select($selected);

            foreach ($selection as $id) {
                if ($id !== $selected && isset($this->items[$id])) {
                    $this->select($id, true, false);
                }
            }
        }

        $this->syncHistoryButtons();
    }

    public function selectControl(?string $id, bool $additive = false): bool
    {
        if ($id === null || !isset($this->items[$id])) {
            return false;
        }

        $this->select($id, $additive);

        return true;
    }

    public function alignSelection(string $mode): bool
    {
        $labels = [
            'left' => 'Alignés à gauche',
            'center-h' => 'Centrés horizontalement',
            'right' => 'Alignés à droite',
            'top' => 'Alignés en haut',
            'center-v' => 'Centrés verticalement',
            'bottom' => 'Alignés en bas',
            'distribute-h' => 'Répartis horizontalement',
            'distribute-v' => 'Répartis verticalement',
        ];

        if (!isset($labels[$mode])) {
            return false;
        }

        if (count($this->selectionIds) < 2) {
            $this->showMessage('Sélectionnez au moins deux contrôles (Ctrl+clic).', false);
            return false;
        }

        $items = [];

        foreach ($this->selectionIds as $id) {
            $item = $this->form->get($id);

            if ($item === null) {
                continue;
            }

            $items[] = [
                'id' => $id,
                'x' => $item['x'],
                'y' => $item['y'],
                'width' => $item['width'],
                'height' => $item['height'],
            ];
        }

        $positions = SelectionLayout::align($items, $mode);

        if ($positions === []) {
            return false;
        }

        foreach ($positions as $id => $position) {
            if (!isset($this->items[$id])) {
                continue;
            }

            $item = $this->form->update($id, $position);

            if ($item === null) {
                continue;
            }

            $this->canvas->move($this->items[$id]['wrapper'], $item['x'], $item['y']);
            $this->items[$id]['drag'] = [$item['x'], $item['y']];
        }

        if ($this->selectedId !== null) {
            $primary = $this->form->get($this->selectedId);

            if ($primary !== null) {
                $this->fillProperties($primary);
            }
        }

        $this->commitState();
        $this->refreshSelectionGuides();
        $this->showMessage($labels[$mode] . ' (' . count($positions) . ' contrôles).', true);

        return true;
    }

    public function duplicateSelection(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $item = $this->form->duplicate($this->selectedId);
        if ($item === null) {
            return false;
        }

        $this->attachWidget($item);
        $this->message->text('Contrôle dupliqué : ' . $item['name'])->visible(true);
        $this->commitState();

        return true;
    }

    public function nudgeSelection(int $dx, int $dy): bool
    {
        if ($this->selectionIds === []) {
            return false;
        }

        $moved = 0;

        foreach ($this->selectionIds as $id) {
            if (!isset($this->items[$id])) {
                continue;
            }

            $item = $this->form->nudge($id, $dx, $dy);

            if ($item === null) {
                continue;
            }

            $this->canvas->move($this->items[$id]['wrapper'], $item['x'], $item['y']);
            $this->items[$id]['drag'] = [$item['x'], $item['y']];
            $moved++;
        }

        if ($moved === 0) {
            return false;
        }

        if ($this->selectedId !== null) {
            $primary = $this->form->get($this->selectedId);

            if ($primary !== null) {
                $this->fillProperties($primary);
            }
        }

        $this->commitState();
        $this->refreshSelectionGuides();

        return true;
    }

    public function setCanvasSize(int $width, int $height): bool
    {
        $size = $this->form->setSize($width, $height);
        $this->syncFormFields();

        foreach ($this->form->widgets() as $widget) {
            if (!isset($this->items[$widget['id']])) {
                continue;
            }

            $this->canvas->move($this->items[$widget['id']]['wrapper'], $widget['x'], $widget['y']);
            $this->items[$widget['id']]['wrapper']->raw()->setSizeRequest($widget['width'], $widget['height']);
            $this->items[$widget['id']]['drag'] = [$widget['x'], $widget['y']];

            if ($this->selectedId === $widget['id']) {
                $this->updateChild($this->items[$widget['id']]['child'], $widget);
                $this->fillProperties($widget);
            }
        }

        $this->showMessage('Canevas : ' . $size['width'] . ' × ' . $size['height'], true);
        $this->commitState();
        $this->refreshSelectionGuides();

        return true;
    }

    public function applyFormSize(): bool
    {
        return $this->setCanvasSize((int) $this->formWidthEntry->text(), (int) $this->formHeightEntry->text());
    }

    public function setSnapToGrid(bool $enabled): static
    {
        $this->snapToGrid = $enabled;
        $this->applySnapToGridUi($enabled);
        $this->form->setGridEnabled($enabled);
        $this->settings->setSnapToGrid($enabled);
        $this->commitState();

        return $this;
    }

    private function applySnapToGridUi(bool $enabled): void
    {
        $this->gridButton
            ->removeCssClass('selected')
            ->label('Grille ' . $this->gridSize . ' px : ' . ($enabled ? 'activée' : 'désactivée'));

        if ($enabled) {
            $this->gridButton->cssClass('selected');
            $this->canvas->cssClass('grid-visible');
        } else {
            $this->canvas->removeCssClass('grid-visible');
        }

        $this->applyGridCss();
    }

    public function snapToGrid(): bool
    {
        return $this->snapToGrid;
    }

    public function toggleSnapToGrid(): static
    {
        return $this->setSnapToGrid(!$this->snapToGrid);
    }

    public function gridSize(): int
    {
        return $this->gridSize;
    }

    public function setGridSize(int $size): bool
    {
        $size = max(4, min(32, $size));
        $this->gridSize = $size;
        $this->gridSizeEntry->setText((string) $size);
        $this->gridButton->label('Grille ' . $size . ' px : ' . ($this->snapToGrid ? 'activée' : 'désactivée'));
        $this->form->setGridSize($size);
        $this->settings->setGridSize($size);
        $this->applyGridCss();
        $this->showMessage('Pas du formulaire : ' . $size . ' px.', true);
        $this->commitState();

        return true;
    }

    public function applyGridSize(): bool
    {
        return $this->setGridSize((int) $this->gridSizeEntry->text());
    }

    public function margin(): int
    {
        return $this->margin;
    }

    public function setMargin(int $margin): bool
    {
        $margin = max(
            DesignerSettings::MARGIN_MIN,
            min(DesignerSettings::MARGIN_MAX, $margin),
        );
        $this->margin = $margin;
        $this->marginEntry->setText((string) $margin);
        $this->form->setMargin($margin);
        $this->settings->setMargin($margin);
        $this->showMessage('Marge du formulaire : ' . $margin . ' px.', true);
        $this->commitState();
        $this->refreshSelectionGuides();

        return true;
    }

    public function applyMargin(): bool
    {
        return $this->setMargin((int) $this->marginEntry->text());
    }

    public function snapThreshold(): int
    {
        return $this->snapThreshold;
    }

    public function setSnapThreshold(int $threshold): static
    {
        $threshold = max(
            DesignerSettings::THRESHOLD_MIN,
            min(DesignerSettings::THRESHOLD_MAX, $threshold),
        );
        $this->snapThreshold = $threshold;
        $this->form->setSnapThreshold($threshold);
        $this->distanceFilter->setThreshold($threshold);
        $this->settings->setSnapThreshold($threshold);
        $this->showMessage('Seuil d’aimantation : ' . $threshold . ' px.', true);
        $this->commitState();
        $this->refreshSelectionGuides();

        return $this;
    }

    /**
     * @return array{
     *     margins: bool, nearest: bool, spacing: bool, centers: bool, alignments: bool
     * }
     */
    public function guideFilters(): array
    {
        return [
            'margins' => $this->showGuideMargins,
            'nearest' => $this->showGuideNearest,
            'spacing' => $this->showGuideSpacing,
            'centers' => $this->showGuideCenters,
            'alignments' => $this->showGuideAlignments,
        ];
    }

    public function setGuideFilters(
        bool $margins,
        bool $nearest,
        bool $spacing,
        bool $centers,
        bool $alignments,
    ): static {
        $this->showGuideMargins = $margins;
        $this->showGuideNearest = $nearest;
        $this->showGuideSpacing = $spacing;
        $this->showGuideCenters = $centers;
        $this->showGuideAlignments = $alignments;
        $this->form->setGuideFilters($margins, $nearest, $spacing, $centers, $alignments);
        $this->distanceFilter->setState($margins, $nearest, $spacing, $centers, $alignments);
        $this->settings->setGuideFilters($margins, $nearest, $spacing, $centers, $alignments);
        $this->commitState();
        $this->refreshSelectionGuides();

        return $this;
    }

    public function resetPreferences(): static
    {
        $this->settings->reset();

        $defaults = DesignerSettings::defaults();
        $this->setSnapToGrid($defaults['snapToGrid']);
        $this->setGuidesEnabled($defaults['guides']);
        $this->setGridSize($defaults['gridSize']);
        $this->setMargin($defaults['margin']);
        $this->setSnapThreshold($defaults['snapThreshold']);
        $this->setGuideFilters(
            $defaults['distanceMargins'],
            $defaults['distanceNearest'],
            $defaults['distanceSpacing'],
            $defaults['guideCenters'],
            $defaults['guideAlignments'],
        );
        $this->trashPopover->setState(
            $defaults['trashSearch'],
            $defaults['trashSort'],
            $defaults['trashDirection'],
        );
        $this->trashPopover->setRetentionDays($defaults['trashRetentionDays']);
        $this->thumbnailPreview->setSize(
            $defaults['thumbnailWidth'],
            $defaults['thumbnailHeight'],
        );
        if ($this->formSearchTimer !== null) {
            Loop::cancelTimer($this->formSearchTimer);
            $this->formSearchTimer = null;
        }
        $this->formSearchEntry->setText($defaults['formSearch']);
        if ($this->formSearchTimer !== null) {
            Loop::cancelTimer($this->formSearchTimer);
            $this->formSearchTimer = null;
        }
        $this->refreshFormList();
        $this->resizeWindow($defaults['windowWidth'], $defaults['windowHeight']);

        $this->showMessage('Préférences du concepteur réinitialisées.', true);

        return $this;
    }

    public static function gridCss(int $step): string
    {
        $step = max(4, min(32, $step));
        $line = 'rgba(255, 255, 255, 0.07)';
        $horizontal = "repeating-linear-gradient(to right, {$line} 0px, {$line} 1px, transparent 1px, transparent {$step}px)";
        $vertical = "repeating-linear-gradient(to bottom, {$line} 0px, {$line} 1px, transparent 1px, transparent {$step}px)";

        return '.designer-canvas.grid-visible {'
            . "background-image: {$horizontal}, {$vertical};"
            . '}';
    }

    private function applyGridCss(): void
    {
        if ($this->gridProvider === null) {
            $this->gridProvider = RawCssProvider::new();
            $display = $this->window->raw()->getDisplay();
            if ($display !== null) {
                StyleContext::addProviderForDisplay($display, $this->gridProvider->handle(), 700);
            }
        }

        $this->gridProvider->loadFromString(self::gridCss($this->gridSize));
    }

    public function setGuidesEnabled(bool $enabled): static
    {
        $this->showGuides = $enabled;
        $this->applyGuidesUi($enabled);
        $this->form->setGuidesEnabled($enabled);
        $this->settings->setGuides($enabled);
        $this->commitState();

        return $this;
    }

    private function applyGuidesUi(bool $enabled): void
    {
        $this->guideButton
            ->removeCssClass('selected')
            ->label($enabled ? 'Guides : activés' : 'Guides : désactivés');

        if ($enabled) {
            $this->guideButton->cssClass('selected');
            $this->refreshSelectionGuides();
        } else {
            $this->clearGuides();
        }
    }

    public function guidesEnabled(): bool
    {
        return $this->showGuides;
    }

    public function toggleGuides(): static
    {
        return $this->setGuidesEnabled(!$this->showGuides);
    }

    public function guideCount(): int
    {
        return count($this->guideWidgets);
    }

    public function distanceLabelCount(): int
    {
        return count($this->distanceLabels);
    }

    /** @return list<string> */
    public function distanceLabels(): array
    {
        return array_map(
            static fn (Label $label): string => $label->getText(),
            $this->distanceLabels,
        );
    }

    /**
     * @return array{
     *     x: int,
     *     y: int,
     *     vertical: list<int>,
     *     horizontal: list<int>,
     *     margins: array{vertical: list<int>, horizontal: list<int>},
     *     centers: array{vertical: null|int, horizontal: null|int},
     *     spacing: list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}>,
     *     distances: list<array{
     *         axis: 'x'|'y', start: int, end: int, gap: int, cross: int,
     *         kind: 'margin'|'nearest'
     *     }>,
     *     aligned: bool
     * }
     */
    public function previewAlignment(
        string $id,
        int $x,
        int $y,
        bool $showDistances = true,
        bool $snap = true,
    ): array {
        $item = $this->form->get($id);
        if ($item === null) {
            return [
                'x' => $x,
                'y' => $y,
                'vertical' => [],
                'horizontal' => [],
                'margins' => ['vertical' => [], 'horizontal' => []],
                'centers' => ['vertical' => null, 'horizontal' => null],
                'spacing' => [],
                'distances' => [],
                'aligned' => false,
            ];
        }

        [$x, $y] = $snap ? $this->snapPoint($x, $y) : $this->clampPoint($x, $y);

        if (!$this->showGuides) {
            $this->clearGuides();
            return [
                'x' => $x,
                'y' => $y,
                'vertical' => [],
                'horizontal' => [],
                'margins' => ['vertical' => [], 'horizontal' => []],
                'centers' => ['vertical' => null, 'horizontal' => null],
                'spacing' => [],
                'distances' => [],
                'aligned' => false,
            ];
        }

        $others = [];
        foreach ($this->form->widgets() as $widget) {
            if ($widget['id'] === $id) {
                continue;
            }
            $others[] = [
                'x' => $widget['x'],
                'y' => $widget['y'],
                'width' => $widget['width'],
                'height' => $widget['height'],
            ];
        }

        $result = AlignmentGuides::align(
            [
                'x' => $x,
                'y' => $y,
                'width' => $item['width'],
                'height' => $item['height'],
            ],
            $others,
            $this->snapThreshold,
            [
                'width' => $this->form->width(),
                'height' => $this->form->height(),
            ],
            $this->margin,
            [
                'margins' => $this->showGuideMargins,
                'centers' => $this->showGuideCenters,
                'alignments' => $this->showGuideAlignments,
                'spacing' => $this->showGuideSpacing,
            ],
        );

        [$result['x'], $result['y']] = $this->clampPoint($result['x'], $result['y']);
        $this->showGuides(
            $result['vertical'],
            $result['horizontal'],
            $result['margins']['vertical'],
            $result['margins']['horizontal'],
            $result['centers'],
            $result['spacing'],
            $result['distances'],
            $showDistances,
        );

        return $result;
    }

    private function refreshSelectionGuides(): void
    {
        if (!$this->showGuides || $this->selectedId === null) {
            $this->clearGuides();
            return;
        }

        $item = $this->form->get($this->selectedId);
        if ($item === null) {
            $this->clearGuides();
            return;
        }

        $this->previewAlignment($this->selectedId, $item['x'], $item['y'], true, false);
    }

    /**
     * @param list<int> $vertical
     * @param list<int> $horizontal
     * @param list<int> $marginVertical
     * @param list<int> $marginHorizontal
     * @param array{vertical?: null|int, horizontal?: null|int} $centers
     * @param list<array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int}> $spacing
     * @param list<array{
     *     axis: 'x'|'y', start: int, end: int, gap: int, cross: int,
     *     kind: 'margin'|'nearest'
     * }> $distances
     */
    private function showGuides(
        array $vertical,
        array $horizontal,
        array $marginVertical = [],
        array $marginHorizontal = [],
        array $centers = [],
        array $spacing = [],
        array $distances = [],
        bool $showDistances = true,
    ): void {
        $this->clearGuides();

        $height = max(1, $this->form->height());
        $width = max(1, $this->form->width());

        if ($this->showGuideCenters) {
            if (($centers['vertical'] ?? null) !== null) {
                $this->addVerticalGuide((int) $centers['vertical'], $height, 'designer-guide-center');
            }
            if (($centers['horizontal'] ?? null) !== null) {
                $this->addHorizontalGuide((int) $centers['horizontal'], $width, 'designer-guide-center');
            }
        }

        if ($this->showGuideMargins) {
            foreach ($marginVertical as $x) {
                $this->addVerticalGuide($x, $height, 'designer-guide-margin');
            }
            foreach ($marginHorizontal as $y) {
                $this->addHorizontalGuide($y, $width, 'designer-guide-margin');
            }
        }

        $spacingKeys = [];
        if ($this->showGuideSpacing) {
            foreach ($spacing as $segment) {
                $spacingKeys[$segment['axis'] . ':' . $segment['start'] . ':' . $segment['end']] = true;

                if ($segment['axis'] === 'x') {
                    $this->addVerticalGuide($segment['start'], $height, 'designer-guide-spacing');
                    $this->addVerticalGuide($segment['end'], $height, 'designer-guide-spacing');
                    if ($showDistances) {
                        $middle = (int) round(($segment['start'] + $segment['end']) / 2);
                        $this->addDistanceLabel(
                            $middle,
                            $segment['cross'],
                            $segment['gap'],
                            $width,
                            $height,
                        );
                    }
                } else {
                    $this->addHorizontalGuide($segment['start'], $width, 'designer-guide-spacing');
                    $this->addHorizontalGuide($segment['end'], $width, 'designer-guide-spacing');
                    if ($showDistances) {
                        $middle = (int) round(($segment['start'] + $segment['end']) / 2);
                        $this->addDistanceLabel(
                            $segment['cross'],
                            $middle,
                            $segment['gap'],
                            $width,
                            $height,
                        );
                    }
                }
            }
        }

        foreach ($distances as $segment) {
            if ($segment['kind'] === 'margin' && !$this->showGuideMargins) {
                continue;
            }
            if ($segment['kind'] === 'nearest' && !$this->showGuideNearest) {
                continue;
            }

            $key = $segment['axis'] . ':' . $segment['start'] . ':' . $segment['end'];
            $duplicate = isset($spacingKeys[$key]);
            if ($duplicate && $this->showGuideSpacing) {
                continue;
            }

            if (!$duplicate) {
                $this->addDistanceSegment($segment);
            }
            if ($showDistances) {
                $middle = (int) round(($segment['start'] + $segment['end']) / 2);
                $this->addDistanceLabel(
                    $segment['axis'] === 'x' ? $middle : $segment['cross'],
                    $segment['axis'] === 'x' ? $segment['cross'] : $middle,
                    $segment['gap'],
                    $width,
                    $height,
                    'designer-guide-label-' . $segment['kind'],
                );
            }
        }

        if ($this->showGuideAlignments) {
            foreach ($vertical as $x) {
                $this->addVerticalGuide($x, $height, '');
            }
            foreach ($horizontal as $y) {
                $this->addHorizontalGuide($y, $width, '');
            }
        }
    }

    private function addVerticalGuide(int $x, int $height, string $extraClass): void
    {
        $classes = trim('designer-guide designer-guide-vertical ' . $extraClass);
        $guide = (new Box(Orientation::VERTICAL, 0))
            ->cssClass($classes)
            ->canTarget(false)
            ->sizeRequest(1, $height);
        $this->canvas->put($guide, $x, 0);
        $this->guideWidgets[] = $guide;
    }

    private function addHorizontalGuide(int $y, int $width, string $extraClass): void
    {
        $classes = trim('designer-guide designer-guide-horizontal ' . $extraClass);
        $guide = (new Box(Orientation::HORIZONTAL, 0))
            ->cssClass($classes)
            ->canTarget(false)
            ->sizeRequest($width, 1);
        $this->canvas->put($guide, 0, $y);
        $this->guideWidgets[] = $guide;
    }

    /** @param array{axis: 'x'|'y', start: int, end: int, gap: int, cross: int, kind: string} $segment */
    private function addDistanceSegment(array $segment): void
    {
        $classes = 'designer-guide designer-guide-distance designer-guide-distance-' . $segment['kind'];
        $length = max(1, $segment['gap']);

        if ($segment['axis'] === 'x') {
            $line = (new Box(Orientation::HORIZONTAL, 0))
                ->cssClass($classes)
                ->canTarget(false)
                ->sizeRequest($length, 1);
            $this->canvas->put($line, $segment['start'], $segment['cross']);
        } else {
            $line = (new Box(Orientation::VERTICAL, 0))
                ->cssClass($classes)
                ->canTarget(false)
                ->sizeRequest(1, $length);
            $this->canvas->put($line, $segment['cross'], $segment['start']);
        }

        $this->guideWidgets[] = $line;
    }

    private function addDistanceLabel(
        int $x,
        int $y,
        int $gap,
        int $canvasWidth,
        int $canvasHeight,
        string $extraClass = '',
    ): void {
        $label = new Label($gap . ' px');
        $label
            ->cssClass(trim('designer-guide-label ' . $extraClass))
            ->canTarget(false)
            ->sizeRequest(self::DISTANCE_LABEL_WIDTH, self::DISTANCE_LABEL_HEIGHT);
        $label->xalign(0.5);

        $labelX = max(
            0,
            min(
                max(0, $canvasWidth - self::DISTANCE_LABEL_WIDTH),
                $x - intdiv(self::DISTANCE_LABEL_WIDTH, 2),
            ),
        );
        $labelY = max(
            0,
            min(
                max(0, $canvasHeight - self::DISTANCE_LABEL_HEIGHT),
                $y - intdiv(self::DISTANCE_LABEL_HEIGHT, 2),
            ),
        );

        $this->canvas->put($label, $labelX, $labelY);
        $this->guideWidgets[] = $label;
        $this->distanceLabels[] = $label;
    }

    private function clearGuides(): void
    {
        foreach ($this->guideWidgets as $guide) {
            $this->canvas->remove($guide);
        }
        $this->guideWidgets = [];
        $this->distanceLabels = [];
    }

    private function build(): void
    {
        $properties = $this->propertiesPanel();
        $palette = (new ScrolledWindow($this->palette()))
            ->cssClass('designer-palette-scroll')
            ->expand(false, true);
        $palette->raw()->setSizeRequest(232, -1);

        $root = (new Box(Orientation::HORIZONTAL, 0))->expand();
        $root->append($palette, $this->canvasArea(), $properties);

        $this->window->headerEnd(
            (new IconButton('window-maximize-symbolic', 'Maximiser / restaurer'))
                ->onClicked(fn () => $this->window->toggleMaximize()),
            (new IconButton('view-fullscreen-symbolic', 'Plein écran (F11)'))
                ->onClicked(fn () => $this->window->toggleFullscreen()),
        );

        $this->window->content($root);
        $this->renderForm();
        $this->refreshFormList();
        $this->setSnapToGrid($this->snapToGrid);
        $this->setGuidesEnabled($this->showGuides);
        $this->applyGridCss();
        $this->syncHistoryButtons();
    }

    private function iconButton(string $label, string $icon): Button
    {
        $content = (new Box(Orientation::HORIZONTAL, 7))->append(
            (new Icon($icon, 17))->cssClass('designer-action-icon'),
            (new Label($label))->xalign(0.0),
        );

        return (new Button(''))->child($content);
    }

    // --- Palette -----------------------------------------------------------

    private function palette(): Box
    {
        $panel = (new Box(Orientation::VERTICAL, 0))
            ->cssClass('designer-palette')
            ->expand(false, true);
        $panel->raw()->setSizeRequest(220, -1);

        $this->formsBox = new Box(Orientation::VERTICAL, 2);
        $this->formSearchEntry = (new Entry(
            'Rechercher un formulaire…',
            $this->settings->formSearch(),
        ))
            ->cssClass('designer-entry')
            ->onChanged(function (): void {
                $this->refreshFormList();
                $this->scheduleFormSearchPersistence();
            });
        $this->formSearchEntry->raw()->setSizeRequest(198, -1);
        $this->formSearchEntry->raw()->setTooltipText(
            '↑↓ parcourir, Entrée ouvrir, Ctrl+D dupliquer, Ctrl+Suppr supprimer',
        );
        $formKeys = RawEventControllerKey::new();
        $formKeys->onKeyPressed(
            fn ($controller, int $keyval, int $keycode, int $state): bool => $this->onFormSearchKey($keyval, $state),
        );
        $this->formSearchEntry->raw()->addController($formKeys);
        $this->controllers[] = $formKeys;
        $this->newFormButton = (new Button('+ Nouveau formulaire'))
            ->cssClass('designer-form-new')
            ->onClicked(fn () => $this->newForm());
        $this->duplicateFormButton = (new Button('Dupliquer le formulaire'))
            ->cssClass('designer-form-new')
            ->onClicked(
                fn () => $this->openDuplicatePrompt(
                    $this->duplicateFormButton,
                    $this->form->name(),
                ),
            );

        $formsScroll = new ScrolledWindow($this->formsBox);
        $formsScroll->raw()->setSizeRequest(198, 150);

        $panel->append(
            (new SectionLabel('FORMULAIRES', 'view-list-symbolic')),
            $this->formSearchEntry,
            $formsScroll,
            $this->newFormButton,
            $this->duplicateFormButton,
            $this->trashPopover->button(),
            (new SectionLabel('CONTRÔLES', 'insert-object-symbolic')),
            (new Label('Cliquez ou glissez sur le canevas. Flèches : déplacer, Maj+Flèches : 10 px, Ctrl+D : dupliquer, Suppr : effacer, Ctrl+Z / Ctrl+Maj+Z : annuler/rétablir.'))
                ->cssClass('designer-hint')->xalign(0.0)->wrap(true),
        );

        $categories = [];

        foreach (FormDocument::types() as $type => $definition) {
            $palette = self::PALETTE[$type] ?? [
                'icon' => 'insert-object-symbolic',
                'hint' => 'Contrôle',
                'category' => 'STRUCTURE',
            ];
            $categories[$palette['category']][$type] = $definition;
        }

        foreach ($categories as $category => $definitions) {
            $panel->append(
                (new Label($category))
                    ->cssClass('designer-palette-category')
                    ->xalign(0.0),
            );

            foreach ($definitions as $type => $definition) {
                $palette = self::PALETTE[$type] ?? [
                    'icon' => 'insert-object-symbolic',
                    'hint' => 'Contrôle',
                ];
                $labels = (new Box(Orientation::VERTICAL, 0))
                    ->append(
                        (new Label($definition['name']))
                            ->cssClass('designer-palette-name')
                            ->xalign(0.0),
                        (new Label($palette['hint']))
                            ->cssClass('designer-palette-hint')
                            ->xalign(0.0),
                    )
                    ->expand(true, false);

                $item = (new Box(Orientation::HORIZONTAL, 10))
                    ->cssClass('designer-palette-item')
                    ->append(
                        (new Icon($palette['icon'], 24))
                            ->cssClass('designer-palette-icon'),
                        $labels,
                    )
                    ->expand(true, false)
                    ->tooltip('Cliquer ou glisser sur le canevas');

                $this->attachPaletteGestures($item, $type);
                $panel->append($item);
                $this->keepAlive[] = $item;
            }
        }

        $panel->append((new Box(Orientation::VERTICAL, 0))->expand(false, true));

        return $panel;
    }

    private function attachPaletteGestures(Box $item, string $type): void
    {
        $drag = RawGestureDrag::new();
        $start = [0.0, 0.0];

        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_BEGIN,
            function ($gesture, $x, $y) use (&$start): void {
                $start = [(float) $x, (float) $y];
                $this->message->text('Déposez le contrôle sur le canevas…')->visible(true);
            },
            ['double', 'double'],
            false,
        );

        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_END,
            function ($gesture, $offsetX, $offsetY) use (&$start, $type, $item): void {
                // Un simple clic est interprété comme « ajouter au canevas » ;
                // au-delà de 3 px, c'est un vrai glisser-déposer.
                if (abs($offsetX) < 3.0 && abs($offsetY) < 3.0) {
                    $this->addWidget($type, $this->cascade, $this->cascade + 12);
                    return;
                }

                $point = self::computePoint(
                    $item,
                    $this->canvas,
                    $start[0] + (float) $offsetX,
                    $start[1] + (float) $offsetY,
                );

                if ($point === null
                    || $point[0] < 0
                    || $point[1] < 0
                    || $point[0] > $this->form->width()
                    || $point[1] > $this->form->height()
                ) {
                    $this->message->text('Déposez le contrôle dans le canevas.')->visible(true);
                    return;
                }

                $this->message->visible(false);
                $this->addWidget($type, (int) round($point[0]), (int) round($point[1]));
            },
            ['double', 'double'],
            false,
        );

        $item->raw()->addController($drag);
        $this->controllers[] = $drag;
    }

    private function scheduleFormSearchPersistence(): void
    {
        if ($this->formSearchTimer !== null) {
            Loop::cancelTimer($this->formSearchTimer);
        }

        $this->formSearchTimer = Loop::after(150, function (): void {
            $this->formSearchTimer = null;
            $this->settings->setFormSearch($this->formSearchEntry->text());
        });
    }

    private function flushFormSearchPersistence(): void
    {
        if ($this->formSearchTimer !== null) {
            Loop::cancelTimer($this->formSearchTimer);
            $this->formSearchTimer = null;
        }

        $this->settings->setFormSearch($this->formSearchEntry->text());
    }

    /** @param array<string, mixed> $form */
    private function scheduleThumbnailPreview(Widget $thumbnail, string $name, array $form): void
    {
        if ($this->thumbnailTimer !== null) {
            Loop::cancelTimer($this->thumbnailTimer);
        }
        $this->cancelThumbnailHide();

        $this->thumbnailTimer = Loop::after(300, function () use ($thumbnail, $name, $form): void {
            $this->thumbnailTimer = null;
            $this->thumbnailPreview->show($thumbnail, $name, $form);
        });
    }

    private function cancelThumbnailHide(): void
    {
        if ($this->thumbnailHideTimer !== null) {
            Loop::cancelTimer($this->thumbnailHideTimer);
            $this->thumbnailHideTimer = null;
        }
    }

    private function scheduleThumbnailHide(): void
    {
        if ($this->thumbnailTimer !== null) {
            Loop::cancelTimer($this->thumbnailTimer);
            $this->thumbnailTimer = null;
        }
        $this->cancelThumbnailHide();
        $this->thumbnailHideTimer = Loop::after(600, function (): void {
            $this->thumbnailHideTimer = null;
            $this->thumbnailPreview->hide();
        });
    }

    private function clearThumbnailPreview(): void
    {
        if ($this->thumbnailTimer !== null) {
            Loop::cancelTimer($this->thumbnailTimer);
            $this->thumbnailTimer = null;
        }
        $this->cancelThumbnailHide();

        $this->thumbnailPreview->hide();
    }

    /**
     * @param array{name: string, slug: string, className: string, path: string} $form
     * @return array<string, mixed>
     */
    private function thumbnailDataForForm(array $form, bool $isCurrent): array
    {
        if ($isCurrent) {
            return $this->form->toArray();
        }

        $path = $form['path'] ?? '';
        if (!is_string($path) || $path === '' || !is_file($path)) {
            return ['width' => 720, 'height' => 480, 'widgets' => []];
        }

        $signature = FormDocument::fileSignature($path);
        $key = FormDocument::slug($form['name']);
        $cached = $this->formPaletteCache[$key] ?? null;
        if (is_array($cached) && ($cached['signature'] ?? null) === $signature) {
            return $cached['data'];
        }

        $document = FormDocument::load(
            $this->root,
            $form['name'],
            $this->settings->margin(),
            $this->settings->snapThreshold(),
            $this->settings->gridSize(),
            $this->settings->snapToGrid(),
            $this->settings->guides(),
            $this->settings->guideFilters(),
        );
        $data = $document?->toArray() ?? [
            'width' => 720,
            'height' => 480,
            'widgets' => [],
        ];
        $this->formPaletteCache[$key] = ['signature' => $signature, 'data' => $data];

        return $data;
    }

    private function refreshFormList(): void
    {
        foreach ($this->formRows as $row) {
            $this->formsBox->remove($row);
        }
        $this->formRows = [];
        $this->formSearchMatches = [];
        $this->formSearchIndex = -1;
        $this->clearThumbnailPreview();

        $forms = FormDocument::listForms($this->root);
        $names = array_column($forms, 'name');

        if (!in_array($this->form->name(), $names, true)) {
            $forms[] = [
                'name' => $this->form->name(),
                'slug' => FormDocument::slug($this->form->name()),
                'className' => $this->form->className(),
                'path' => '',
            ];
            usort($forms, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        }

        $forms = FormDocument::filterForms($forms, $this->formSearchEntry->text());
        if ($forms === []) {
            $empty = (new Label('Aucun formulaire correspondant.'))
                ->cssClass('designer-hint')
                ->xalign(0.0)
                ->wrap(true);
            $this->formsBox->append($empty);
            $this->formRows[] = $empty;
            return;
        }

        $currentSlug = FormDocument::slug($this->form->name());

        foreach ($forms as $form) {
            $isCurrent = FormDocument::slug($form['name']) === $currentSlug;
            $thumbnailData = $this->thumbnailDataForForm($form, $isCurrent);
            $thumbnail = FormThumbnail::render($thumbnailData);

            $motion = RawEventControllerMotion::new();
            $motion->connectSignal(
                RawEventControllerMotion::SIGNAL_ENTER,
                fn () => $this->scheduleThumbnailPreview(
                    $thumbnail,
                    $form['name'],
                    $thumbnailData,
                ),
                ['double', 'double'],
                false,
            );
            $motion->connectSignal(
                RawEventControllerMotion::SIGNAL_LEAVE,
                fn () => $this->scheduleThumbnailHide(),
                [],
                false,
            );
            $thumbnail->raw()->addController($motion);
            $this->controllers[] = $motion;

            $button = (new Button($form['name']))
                ->cssClass('designer-form-item')
                ->expand(true, false)
                ->onClicked(fn () => $this->switchForm($form['name']));

            if ($isCurrent) {
                $button->cssClass('selected');
            }

            $duplicate = (new IconButton('edit-copy-symbolic', 'Dupliquer ' . $form['name']))
                ->cssClass('designer-form-duplicate');
            $duplicate->onClicked(
                fn () => $this->openDuplicatePrompt($duplicate, $form['name']),
            );

            $delete = (new IconButton('user-trash-symbolic', 'Supprimer ' . $form['name']))
                ->cssClass('designer-form-delete');
            $delete->onClicked(
                fn () => $this->openDeletePrompt($delete, $form['name']),
            );

            $row = (new Box(Orientation::HORIZONTAL, 4))
                ->append($thumbnail, $button, $duplicate, $delete);

            $this->formsBox->append($row);
            $this->formRows[] = $row;
            $this->formSearchMatches[] = ['name' => $form['name'], 'button' => $button];
        }
    }

    private function switchForm(string $name, bool $persist = true): bool
    {
        if (FormDocument::slug($name) === FormDocument::slug($this->form->name())) {
            return true;
        }

        if ($persist) {
            $this->persistCurrent();
        }

        $loaded = FormDocument::load(
            $this->root,
            $name,
            $this->settings->margin(),
            $this->settings->snapThreshold(),
            $this->settings->gridSize(),
            $this->settings->snapToGrid(),
            $this->settings->guides(),
            $this->settings->guideFilters(),
        );
        if ($loaded === null) {
            return false;
        }

        $this->form = $loaded;
        $this->syncFormSettingsFromDocument();
        $this->formNameEntry->setText($loaded->name());
        $this->resetCanvas();
        $this->syncFormFields();
        $this->resetHistory();
        $this->renderForm();
        $this->refreshFormList();
        $this->showMessage('Formulaire ouvert : ' . $loaded->name(), true);

        return true;
    }

    private function newForm(): void
    {
        $this->persistCurrent();

        $name = FormDocument::uniqueFormName($this->root, 'form');
        $this->form = new FormDocument(
            $name,
            720,
            480,
            $this->settings->margin(),
            $this->settings->snapThreshold(),
            $this->settings->gridSize(),
            $this->settings->snapToGrid(),
            $this->settings->guides(),
            $this->settings->guideFilters(),
        );
        $this->syncFormSettingsFromDocument();
        $this->formNameEntry->setText($name);
        $this->resetCanvas();
        $this->syncFormFields();
        $this->resetHistory();
        $this->refreshFormList();
        $this->showMessage('Nouveau formulaire : ' . $name, true);
    }

    /** @param null|array<string, bool> $guideFilters */
    public function updateFormSettings(
        string $name,
        int $margin,
        int $threshold,
        int $gridSize,
        ?bool $gridEnabled = null,
        ?bool $guidesEnabled = null,
        ?array $guideFilters = null,
        ?int $width = null,
        ?int $height = null,
    ): bool {
        $margin = max(
            DesignerSettings::MARGIN_MIN,
            min(DesignerSettings::MARGIN_MAX, $margin),
        );
        $threshold = max(
            DesignerSettings::THRESHOLD_MIN,
            min(DesignerSettings::THRESHOLD_MAX, $threshold),
        );
        $gridSize = max(4, min(32, $gridSize));
        $filters = null;
        if ($guideFilters !== null) {
            $filters = [];
            foreach (['margins', 'nearest', 'spacing', 'centers', 'alignments'] as $key) {
                $filters[$key] = (bool) ($guideFilters[$key] ?? true);
            }
        }

        if (FormDocument::slug($name) === FormDocument::slug($this->form->name())) {
            $this->setMargin($margin);
            $this->setSnapThreshold($threshold);
            $this->setGridSize($gridSize);
            if ($width !== null && $height !== null) {
                $this->setCanvasSize($width, $height);
            }
            if ($gridEnabled !== null) {
                $this->setSnapToGrid($gridEnabled);
            }
            if ($guidesEnabled !== null) {
                $this->setGuidesEnabled($guidesEnabled);
            }
            if ($filters !== null) {
                $this->setGuideFilters(
                    $filters['margins'],
                    $filters['nearest'],
                    $filters['spacing'],
                    $filters['centers'],
                    $filters['alignments'],
                );
            }
            $this->refreshFormList();
            $this->showMessage('Réglages mis à jour : ' . $this->form->name(), true);
            return true;
        }

        $form = FormDocument::load(
            $this->root,
            $name,
            $this->settings->margin(),
            $this->settings->snapThreshold(),
            $this->settings->gridSize(),
            $this->settings->snapToGrid(),
            $this->settings->guides(),
            $this->settings->guideFilters(),
        );
        if ($form === null) {
            $this->showMessage('Formulaire introuvable : ' . $name, false);
            return false;
        }

        $form->setMargin($margin);
        $form->setSnapThreshold($threshold);
        $form->setGridSize($gridSize);
        if ($width !== null && $height !== null) {
            $form->setSize($width, $height);
        }
        if ($gridEnabled !== null) {
            $form->setGridEnabled($gridEnabled);
        }
        if ($guidesEnabled !== null) {
            $form->setGuidesEnabled($guidesEnabled);
        }
        if ($filters !== null) {
            $form->setGuideFilters(
                $filters['margins'],
                $filters['nearest'],
                $filters['spacing'],
                $filters['centers'],
                $filters['alignments'],
            );
        }
        $result = $form->save($this->root);
        if (!$result['ok']) {
            $this->showMessage($result['message'], false);
            return false;
        }

        unset($this->formPaletteCache[FormDocument::slug($name)]);
        $this->refreshFormList();
        $this->showMessage('Réglages mis à jour : ' . $form->name(), true);

        return true;
    }

    private function openDeletePrompt(Widget $anchor, string $formName): void
    {
        $this->deletePrompt->open(
            $anchor,
            $formName,
            function (string $name): void {
                $this->deleteForm($name);
            },
        );
    }

    public function deleteForm(string $name): bool
    {
        $targetSlug = FormDocument::slug($name);
        $currentSlug = FormDocument::slug($this->form->name());
        $forms = FormDocument::listForms($this->root);
        $target = null;
        foreach ($forms as $form) {
            if (FormDocument::slug($form['name']) === $targetSlug) {
                $target = $form;
                break;
            }
        }

        $isCurrent = $targetSlug === $currentSlug;
        if ($target === null && !$isCurrent) {
            $this->showMessage('Formulaire introuvable : ' . $name, false);
            return false;
        }

        $targetName = $isCurrent ? $this->form->name() : (string) $target['name'];
        $className = $isCurrent ? $this->form->className() : (string) $target['className'];
        $remaining = array_values(array_filter(
            $forms,
            static fn (array $form): bool => FormDocument::slug($form['name']) !== $targetSlug,
        ));

        if ($isCurrent && $remaining === []) {
            $this->showMessage('Impossible de supprimer le dernier formulaire.', false);
            return false;
        }

        if ($isCurrent && !$this->switchForm($remaining[0]['name'], false)) {
            $this->showMessage('Suppression impossible : formulaire suivant introuvable.', false);
            return false;
        }

        unset($this->formPaletteCache[$targetSlug]);
        $trashed = $this->formTrash->trash($targetName, $className);
        if ($trashed === null) {
            $this->showMessage('Suppression impossible : corbeille indisponible.', false);
            return false;
        }

        $this->trashPopover->refresh();
        $this->refreshFormList();
        $this->showMessage('Formulaire supprimé : ' . $targetName, true);

        return true;
    }

    public function restoreForm(string $id, ?string $newName = null): bool
    {
        $result = $this->formTrash->restore($id, $newName, false);

        if (!$result['ok'] && ($result['conflict'] ?? false) && $newName === null) {
            $entry = $this->formTrash->find($id);
            if ($entry === null) {
                $this->showMessage($result['message'], false);
                return false;
            }

            $sourceName = (string) $entry['name'];
            $this->restorePrompt->open(
                $this->trashPopover->button(),
                $id,
                $sourceName,
                FormDocument::uniqueFormName($this->root, $sourceName . '-restaure'),
                function (string $restoreId, string $name): void {
                    $this->restoreForm($restoreId, $name);
                },
            );

            return false;
        }

        $this->showMessage($result['message'], $result['ok']);

        if ($result['ok']) {
            $this->refreshFormList();
        }
        $this->trashPopover->refresh();

        return $result['ok'];
    }

    /** @param list<string> $ids */
    public function restoreForms(array $ids): bool
    {
        if ($ids === []) {
            $this->showMessage('Aucune entrée sélectionnée.', false);
            return false;
        }

        $result = $this->formTrash->restoreMany($ids);

        return $this->reportRestoreResult($result['restored'], $result['failed']);
    }

    public function restoreAllForms(): bool
    {
        $result = $this->formTrash->restoreAll();

        return $this->reportRestoreResult($result['restored'], $result['failed']);
    }

    private function reportRestoreResult(int $restored, int $failed): bool
    {
        if ($restored === 0 && $failed === 0) {
            $this->showMessage('La corbeille est déjà vide.', false);
            return false;
        }

        $message = $restored . ' formulaire' . ($restored > 1 ? 's' : '') . ' restauré'
            . ($restored > 1 ? 's' : '');
        if ($failed > 0) {
            $message .= ', ' . $failed . ' échec' . ($failed > 1 ? 's' : '');
        }

        $this->showMessage($message . '.', $failed === 0);
        $this->refreshFormList();
        $this->trashPopover->refresh();

        return $restored > 0;
    }

    /** @param list<string> $ids */
    public function purgeForms(array $ids): bool
    {
        if ($ids === []) {
            $this->showMessage('Aucune entrée sélectionnée.', false);
            return false;
        }

        $count = $this->formTrash->purgeMany($ids);
        if ($count === 0) {
            $this->showMessage('Aucune entrée de corbeille supprimée.', false);
            return false;
        }

        $this->showMessage(
            $count . ' formulaire' . ($count > 1 ? 's' : '') . ' supprimé'
            . ($count > 1 ? 's' : '') . ' définitivement.',
            true,
        );
        $this->trashPopover->refresh();

        return true;
    }

    public function purgeTrash(): bool
    {
        $count = $this->formTrash->purge();
        if ($count === 0) {
            $this->showMessage('La corbeille est déjà vide.', false);
            return false;
        }

        $this->showMessage(
            $count . ' formulaire' . ($count > 1 ? 's' : '') . ' supprimé'
            . ($count > 1 ? 's' : '') . ' définitivement.',
            true,
        );
        $this->trashPopover->refresh();

        return true;
    }

    private function openDuplicatePrompt(Widget $anchor, string $sourceName): void
    {
        $this->duplicatePrompt->open(
            $anchor,
            $sourceName,
            FormDocument::uniqueFormName($this->root, $sourceName . '-copie'),
            function (string $source, string $name): void {
                $this->duplicateForm($source, $name);
            },
        );
    }

    public function duplicateForm(?string $sourceName = null, ?string $name = null): ?FormDocument
    {
        $this->persistCurrent();

        if ($sourceName !== null
            && FormDocument::slug($sourceName) !== FormDocument::slug($this->form->name())) {
            $source = FormDocument::load(
                $this->root,
                $sourceName,
                $this->settings->margin(),
                $this->settings->snapThreshold(),
                $this->settings->gridSize(),
                $this->settings->snapToGrid(),
                $this->settings->guides(),
                $this->settings->guideFilters(),
            );
            if ($source === null) {
                return null;
            }
        } else {
            $source = $this->form;
        }

        $baseName = trim($name ?? '') !== '' ? trim($name) : $source->name() . '-copie';
        $name = FormDocument::uniqueFormName($this->root, $baseName);
        $copy = FormDocument::fromArray($source->toArray());
        $copy->setName($name);

        $saved = $copy->save($this->root);
        if (!$saved['ok']) {
            $this->showMessage('Duplication impossible : ' . $saved['message'], false);
            return null;
        }

        $copiedUserClass = $this->copyUserClass(
            $source->className(),
            $copy->className(),
            (string) $saved['phpPath'],
        );

        $this->form = $copy;
        $this->syncFormSettingsFromDocument();
        $this->formNameEntry->setText($name);
        $this->resetCanvas();
        $this->syncFormFields();
        $this->resetHistory();
        $this->renderForm();
        $this->refreshFormList();
        $this->showMessage(
            $copiedUserClass
                ? 'Formulaire dupliqué et enregistré : ' . $name
                : 'Formulaire dupliqué, sous-classe source non copiée : ' . $name,
            $copiedUserClass,
        );

        return $copy;
    }

    private function copyUserClass(
        string $sourceClass,
        string $targetClass,
        string $targetPath,
        ?string $sourcePath = null,
    ): bool {
        $sourcePath ??= $this->root . '/src/Forms/' . $sourceClass . '.php';
        if (!is_file($sourcePath)) {
            return true;
        }

        $contents = file_get_contents($sourcePath);
        if ($contents === false) {
            return false;
        }

        $contents = preg_replace(
            '/\b' . preg_quote($sourceClass . 'Base', '/') . '\b/',
            $targetClass . 'Base',
            $contents,
        );
        $contents = preg_replace(
            '/\b' . preg_quote($sourceClass, '/') . '\b/',
            $targetClass,
            $contents,
        );

        if ($contents === null) {
            return false;
        }

        return file_put_contents($targetPath, $contents) !== false;
    }

    /** @return array{0: int, 1: int} */
    private function clampPoint(int $x, int $y): array
    {
        return [
            max(0, min($this->form->width() - 20, $x)),
            max(0, min($this->form->height() - 20, $y)),
        ];
    }

    /** @return array{0: int, 1: int} */
    private function snapPoint(int $x, int $y): array
    {
        if ($this->snapToGrid) {
            $x = FormDocument::snap($x, $this->gridSize);
            $y = FormDocument::snap($y, $this->gridSize);
        }

        return $this->clampPoint($x, $y);
    }

    /** @return array{0: int, 1: int} */
    private function clampGroupDelta(int $dx, int $dy): array
    {
        if ($this->dragGroup === []) {
            return [$dx, $dy];
        }

        $minX = PHP_INT_MAX;
        $minY = PHP_INT_MAX;
        $maxX = PHP_INT_MIN;
        $maxY = PHP_INT_MIN;

        foreach ($this->dragGroup as $id => [$x, $y]) {
            $item = $this->form->get($id);

            if ($item === null) {
                continue;
            }

            $minX = min($minX, $x);
            $minY = min($minY, $y);
            $maxX = max($maxX, $x + $item['width']);
            $maxY = max($maxY, $y + $item['height']);
        }

        if ($minX === PHP_INT_MAX) {
            return [$dx, $dy];
        }

        $dx = max(-$minX, min($this->form->width() - $maxX, $dx));
        $dy = max(-$minY, min($this->form->height() - $maxY, $dy));

        return [$dx, $dy];
    }

    private function syncFormSettingsFromDocument(): void
    {
        $this->margin = $this->form->margin();
        $this->snapThreshold = $this->form->snapThreshold();
        $this->gridSize = $this->form->gridSize();
        $this->snapToGrid = $this->form->gridEnabled();
        $this->showGuides = $this->form->guidesEnabled();

        $guideFilters = $this->form->guideFilters();
        $this->showGuideMargins = $guideFilters['margins'];
        $this->showGuideNearest = $guideFilters['nearest'];
        $this->showGuideSpacing = $guideFilters['spacing'];
        $this->showGuideCenters = $guideFilters['centers'];
        $this->showGuideAlignments = $guideFilters['alignments'];

        $this->distanceFilter->setThreshold($this->snapThreshold);
        $this->distanceFilter->setState(
            $this->showGuideMargins,
            $this->showGuideNearest,
            $this->showGuideSpacing,
            $this->showGuideCenters,
            $this->showGuideAlignments,
        );
    }

    private function syncFormFields(): void
    {
        $this->formWidthEntry->setText((string) $this->form->width());
        $this->formHeightEntry->setText((string) $this->form->height());
        $this->gridSizeEntry->setText((string) $this->gridSize);
        $this->marginEntry->setText((string) $this->margin);
        $this->distanceFilter->setThreshold($this->snapThreshold);
        $this->distanceFilter->setState(
            $this->showGuideMargins,
            $this->showGuideNearest,
            $this->showGuideSpacing,
            $this->showGuideCenters,
            $this->showGuideAlignments,
        );
        $this->applySnapToGridUi($this->snapToGrid);
        $this->applyGuidesUi($this->showGuides);
        $this->canvas->size($this->form->width(), $this->form->height());
        $this->canvasSizeLabel->text($this->form->width() . ' × ' . $this->form->height());

        if (isset($this->propertyGrid) && $this->propertyGrid->currentObject() === 'form') {
            $this->propertyGrid->setObject('form', 'Formulaire · ' . $this->form->name());
        }
    }

    private function persistCurrent(): void
    {
        $path = $this->root . '/.cyonima/forms/' . FormDocument::slug($this->form->name()) . '.form.json';
        if (!is_file($path) && $this->form->widgets() === []) {
            return;
        }

        $result = $this->form->save($this->root);
        if (!$result['ok']) {
            $this->showMessage($result['message'], false);
        }
    }

    private function resetCanvas(): void
    {
        $this->clearGuides();

        foreach ($this->items as $item) {
            $this->canvas->remove($item['wrapper']);
        }
        $this->items = [];
        $this->clearSelectionFields();
    }

    // --- Canevas -----------------------------------------------------------

    private function canvasArea(): Box
    {
        $this->canvas = (new Fixed($this->form->width(), $this->form->height()))
            ->cssClass('designer-canvas')
            ->align(1);

        $this->canvas->raw()->setFocusable(true);
        $keys = RawEventControllerKey::new();
        $keys->onKeyPressed(function ($controller, int $keyval, int $keycode, int $state): bool {
            return $this->onCanvasKey($keyval, $state);
        });
        $this->canvas->raw()->addController($keys);
        $this->controllers[] = $keys;

        $holder = (new Box(Orientation::VERTICAL, 0))
            ->cssClass('designer-canvas-wrap')
            ->margin(24)
            ->append($this->canvas)
            ->expand();

        $scroll = (new ScrolledWindow($holder))->expand();

        $this->canvasSizeLabel = (new Label($this->form->width() . ' × ' . $this->form->height()))
            ->cssClass('designer-hint');

        $this->undoButton = (new IconButton('edit-undo-symbolic', 'Annuler (Ctrl+Z)'))
            ->onClicked(fn () => $this->undo());
        $this->redoButton = (new IconButton('edit-redo-symbolic', 'Rétablir (Ctrl+Maj+Z)'))
            ->onClicked(fn () => $this->redo());
        $this->gridButton = (new Button('Grille ' . $this->gridSize . ' px : activée'))
            ->cssClass('designer-grid-toggle selected')
            ->onClicked(fn () => $this->toggleSnapToGrid());
        $this->gridSizeEntry = (new Entry((string) $this->gridSize))
            ->cssClass('designer-entry');
        $this->gridSizeEntry->raw()->setSizeRequest(42, -1);
        $this->gridApplyButton = (new Button('Pas'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->applyGridSize());
        $this->marginEntry = (new Entry((string) $this->margin))
            ->cssClass('designer-entry');
        $this->marginEntry->raw()->setSizeRequest(42, -1);
        $this->marginEntry->raw()->setTooltipText('Marge du canevas (0–96 px)');
        $this->marginApplyButton = (new Button('Marge'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->applyMargin());
        $this->guideButton = (new Button('Guides : activés'))
            ->cssClass('designer-grid-toggle selected')
            ->onClicked(fn () => $this->toggleGuides());
        $this->resetButton = (new IconButton('edit-clear-all-symbolic', 'Réinitialiser les préférences'))
            ->onClicked(fn () => $this->resetPreferences());

        $alignItems = [
            ['label' => 'Aligner à gauche', 'detail' => 'mode gauche'],
            ['label' => 'Centrer horizontalement', 'detail' => 'axe vertical'],
            ['label' => 'Aligner à droite', 'detail' => 'mode droite'],
            ['label' => 'Aligner en haut', 'detail' => 'mode haut'],
            ['label' => 'Centrer verticalement', 'detail' => 'axe horizontal'],
            ['label' => 'Aligner en bas', 'detail' => 'mode bas'],
            ['label' => 'Répartir horizontalement', 'detail' => 'espacement égal'],
            ['label' => 'Répartir verticalement', 'detail' => 'espacement égal'],
        ];
        $this->alignPicker = new QuickPick(
            $this->window,
            'Aligner ou répartir la sélection…',
            static function (array $labels, string $query): array {
                if ($query === '') {
                    return $labels;
                }

                return array_values(array_filter(
                    $labels,
                    static fn (string $label): bool => stripos($label, $query) !== false,
                ));
            },
            function (array $item): void {
                $modes = [
                    'Aligner à gauche' => 'left',
                    'Centrer horizontalement' => 'center-h',
                    'Aligner à droite' => 'right',
                    'Aligner en haut' => 'top',
                    'Centrer verticalement' => 'center-v',
                    'Aligner en bas' => 'bottom',
                    'Répartir horizontalement' => 'distribute-h',
                    'Répartir verticalement' => 'distribute-v',
                ];

                $mode = $modes[$item['label']] ?? null;

                if ($mode !== null) {
                    $this->alignSelection($mode);
                }
            },
        );
        $alignButton = (new Button('Aligner…'))
            ->cssClass('designer-grid-toggle')
            ->onClicked(fn () => $this->alignPicker?->present($alignItems));

        $header = (new Box(Orientation::HORIZONTAL, 8))
            ->cssClass('designer-canvas-header')
            ->append(
                (new SectionLabel('CANEVAS', 'view-grid-symbolic'))->expand(true, false),
                $this->canvasSizeLabel,
                $this->undoButton,
                $this->redoButton,
                $this->gridButton,
                $this->gridSizeEntry,
                $this->gridApplyButton,
                $this->marginEntry,
                $this->marginApplyButton,
                $this->guideButton,
                $this->distanceFilter->button(),
                $alignButton,
                $this->resetButton,
            );

        return (new Box(Orientation::VERTICAL, 0))
            ->expand()
            ->append($header, $scroll);
    }

    private function renderForm(): void
    {
        foreach ($this->form->widgets() as $widget) {
            $this->attachWidget($widget, false);
        }
    }

    /** @param array{id: string, type: string, x: int, y: int, width: int, height: int, text: string} $item */
    private function attachWidget(array $item, bool $select = true): void
    {
        $child = $this->createChild($item);
        $wrapper = (new Box(Orientation::VERTICAL, 0))
            ->cssClass('designer-item')
            ->cssClass('designer-item-' . $item['type'])
            ->append($child);

        $wrapper->raw()->setSizeRequest($item['width'], $item['height']);
        $child->canTarget(false);

        $this->canvas->put($wrapper, $item['x'], $item['y']);

        $id = $item['id'];
        $this->items[$id] = [
            'wrapper' => $wrapper,
            'child' => $child,
            'drag' => [$item['x'], $item['y']],
        ];

        $this->attachItemGestures($id, $wrapper);
        $this->keepAlive[] = $wrapper;

        if ($select) {
            $this->select($id);
        }
    }

    private function attachItemGestures(string $id, Box $wrapper): void
    {
        $click = RawGestureClick::new();
        $click->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            function (RawGestureClick $gesture) use ($id): void {
                $state = $this->clickState($gesture);
                $control = ($state & 4) !== 0; // GDK_CONTROL_MASK
                $shift = ($state & 1) !== 0;   // GDK_SHIFT_MASK
                $this->select($id, $control || $shift, $control);
            },
            ['int', 'double', 'double'],
            false,
        );
        $wrapper->raw()->addController($click);
        $this->controllers[] = $click;

        $drag = RawGestureDrag::new();
        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_BEGIN,
            function () use ($id): void {
                if (!in_array($id, $this->selectionIds, true)) {
                    $this->select($id);
                }

                $this->dragGroup = [];

                foreach ($this->selectionIds as $selected) {
                    $item = $this->form->get($selected);

                    if ($item === null) {
                        continue;
                    }

                    $this->items[$selected]['drag'] = [$item['x'], $item['y']];
                    $this->dragGroup[$selected] = [$item['x'], $item['y']];
                }

                $this->dragGroupDelta = [0, 0];

                $item = $this->form->get($id);

                if ($item !== null) {
                    $this->selectedId = $id;
                    $this->syncSelectionClasses();
                    $this->fillProperties($item);
                }
            },
            ['double', 'double'],
            false,
        );

        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_UPDATE,
            function ($gesture, $offsetX, $offsetY) use ($id): void {
                if (!isset($this->items[$id])) {
                    return;
                }

                [$startX, $startY] = $this->dragGroup[$id] ?? $this->items[$id]['drag'];
                $aligned = $this->previewAlignment($id, $startX + (int) round($offsetX), $startY + (int) round($offsetY));
                [$deltaX, $deltaY] = $this->clampGroupDelta(
                    $aligned['x'] - $startX,
                    $aligned['y'] - $startY,
                );
                $this->dragGroupDelta = [$deltaX, $deltaY];

                foreach ($this->dragGroup as $selected => [$x, $y]) {
                    if (isset($this->items[$selected])) {
                        $this->canvas->move(
                            $this->items[$selected]['wrapper'],
                            $x + $deltaX,
                            $y + $deltaY,
                        );
                    }
                }
            },
            ['double', 'double'],
            false,
        );

        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_END,
            function ($gesture, $offsetX, $offsetY) use ($id): void {
                if (!isset($this->items[$id])) {
                    return;
                }

                [$deltaX, $deltaY] = $this->dragGroupDelta;

                foreach ($this->dragGroup as $selected => [$x, $y]) {
                    $item = $this->form->update($selected, [
                        'x' => $x + $deltaX,
                        'y' => $y + $deltaY,
                    ]);

                    if ($item === null || !isset($this->items[$selected])) {
                        continue;
                    }

                    $this->canvas->move($this->items[$selected]['wrapper'], $item['x'], $item['y']);
                    $this->items[$selected]['drag'] = [$item['x'], $item['y']];

                    if ($this->selectedId === $selected) {
                        $this->fillProperties($item);
                    }
                }

                $this->dragGroup = [];
                $this->dragGroupDelta = [0, 0];
                $this->commitState();
                $this->refreshSelectionGuides();
            },
            ['double', 'double'],
            false,
        );

        $wrapper->raw()->addController($drag);
        $this->controllers[] = $drag;
    }

    private function createChild(array $item): Widget
    {
        $text = $item['text'];

        return match ($item['type']) {
            'button' => $this->makeButton($item),
            'entry' => (new Entry($text))->cssClass('form-entry'),
            'switch' => (new SwitchRow($text, '', false))->cssClass('form-switch'),
            'checkbox' => (new Checkbox($text, false))->cssClass('form-checkbox'),
            'select' => new Select(FormDocument::selectOptions($text)),
            'menu' => $this->makeMenu($text),
            'image' => (new Image($this->resolveAsset($text)))->cssClass('form-image'),
            'video' => (new Video($this->resolveAsset($text)))->cssClass('form-video'),
            'separator' => (new Separator())->cssClass('form-separator'),
            default => (new Label($text))->cssClass('form-label'),
        };
    }

    private function chooseAsset(string $target): void
    {
        if ($this->selectedId === null) {
            return;
        }

        $item = $this->form->get($this->selectedId);
        if ($item === null) {
            return;
        }

        if ($target === 'icon' && $item['type'] !== 'button') {
            return;
        }
        if ($target === 'text' && !in_array($item['type'], ['image', 'video'], true)) {
            return;
        }

        $this->assetTarget = $target;
        $anchor = $target === 'icon' ? $this->iconBrowseButton : $this->textBrowseButton;

        $this->assetPicker->open($anchor, function (string $path) use ($target): void {
            $this->applyAssetPath($target, $path);
        });
    }

    private function browseSystemAsset(string $target): void
    {
        FilePicker::choose(
            $this->window->raw()->handle(),
            $target === 'icon' ? 'Choisir une image pour le bouton' : 'Choisir une image ou une vidéo',
            function (string $path) use ($target): void {
                $this->applyAssetPath($target, $path);
            },
            null,
            [
                'Images' => ['*.png', '*.jpg', '*.jpeg', '*.svg', '*.webp'],
                'Vidéos' => ['*.mp4', '*.webm'],
                'Tous les fichiers' => ['*'],
            ],
        );
    }

    private function applyAssetPath(string $target, string $path): void
    {
        $path = $this->relativeAsset($path);

        if ($target === 'icon') {
            $this->iconEntry->setText($path);
        } else {
            $this->textEntry->setText($path);
        }

        $this->applySelection();
        $this->message->text('Fichier sélectionné : ' . $path)->visible(true);
    }

    private function relativeAsset(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, '~')) {
            $home = getenv('HOME');

            if ($home !== false) {
                $path = rtrim($home, '/') . substr($path, 1);
            }
        }

        $real = realpath($path);
        $root = realpath($this->root);

        if ($real !== false && $root !== false && str_starts_with($real, $root . '/')) {
            return substr($real, strlen($root) + 1);
        }

        return $real !== false ? $real : $path;
    }

    private function makeMenu(string $definition): MenuBar
    {
        $menuBar = (new MenuBar())->cssClass('form-menu');

        foreach (FormDocument::menuDefinition($definition) as $menu) {
            $items = [];
            foreach ($menu['items'] as $item) {
                $items[] = $item === '-'
                    ? ['separator' => true]
                    : ['label' => $item, 'action' => static fn (): null => null];
            }
            $menuBar->addMenu($menu['title'], $items);
        }

        return $menuBar;
    }

    private function makeButton(array $item): Button
    {
        $button = (new Button())->cssClass('form-button');
        $button->child($this->buttonContent($item['text'], $item['icon'] ?? ''));

        return $button;
    }

    private function buttonContent(string $text, string $icon): Box
    {
        $content = (new Box(Orientation::HORIZONTAL, 6));

        if ($icon !== '') {
            $content->append((new Image($this->resolveAsset($icon)))->sizeRequest(20, 20));
        }
        if ($text !== '') {
            $content->append((new Label($text)));
        }

        return $content;
    }

    private function resolveAsset(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, '~')) {
            $home = getenv('HOME');
            return ($home === false ? '' : rtrim($home, '/')) . substr($path, 1);
        }

        if (str_starts_with($path, '/')) {
            return $path;
        }

        return $this->root . '/' . ltrim($path, '/');
    }

    private function updateChild(Widget $child, array $item): void
    {
        $text = $item['text'];

        if ($child instanceof Button) {
            $child->child($this->buttonContent($item['text'], $item['icon'] ?? ''));
        } elseif ($child instanceof Entry) {
            $child->placeholder($text);
        } elseif ($child instanceof SwitchRow) {
            $child->title($text);
        } elseif ($child instanceof Image) {
            $child->fromFile($this->resolveAsset($text));
        } elseif ($child instanceof Video) {
            $child->filename($this->resolveAsset($text));
        } elseif ($child instanceof Label) {
            $child->text($text);
        }
    }

    // --- Propriétés --------------------------------------------------------

    private function propertiesPanel(): Box
    {
        $panel = (new Box(Orientation::VERTICAL, 0))
            ->cssClass('designer-properties')
            ->expand(false, true);
        $panel->raw()->setSizeRequest(320, -1);

        $this->formNameEntry = (new Entry('main-form', $this->form->name()))
            ->cssClass('designer-entry')
            ->expand(true, false);

        $this->formWidthEntry = (new Entry((string) $this->form->width()))
            ->cssClass('designer-entry');
        $this->formHeightEntry = (new Entry((string) $this->form->height()))
            ->cssClass('designer-entry');

        $sizeButton = (new Button('Appliquer la taille'))
            ->cssClass('designer-apply')
            ->onClicked(fn () => $this->applyFormSize());

        $this->saveButton = $this->iconButton(
            'Enregistrer et générer',
            'document-save-symbolic',
        )
            ->cssClass('designer-save')
            ->onClicked(fn () => $this->saveForm());

        $this->nativeButton = $this->iconButton(
            'Compiler en natif',
            'application-x-executable-symbolic',
        )
            ->cssClass('designer-native')
            ->onClicked(fn () => $this->compileNative());

        $this->message = (new Label(''))->cssClass('designer-message')->xalign(0.0)->wrap(true)->visible(false);

        $this->nameEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);
        $this->eventsBox = new Box(Orientation::VERTICAL, 3);

        $this->textEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);
        $this->iconEntry = (new Entry('assets/icon.svg'))->cssClass('designer-entry')->expand(true, false);
        $this->textBrowseButton = (new IconButton('document-open-symbolic', 'Choisir un fichier'))
            ->cssClass('designer-browse')
            ->onClicked(fn () => $this->chooseAsset('text'));
        $this->iconBrowseButton = (new IconButton('document-open-symbolic', 'Choisir une image'))
            ->cssClass('designer-browse')
            ->onClicked(fn () => $this->chooseAsset('icon'));
        $this->xEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);
        $this->yEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);
        $this->wEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);
        $this->hEntry = (new Entry())->cssClass('designer-entry')->expand(true, false);

        foreach ([
            $this->nameEntry,
            $this->textEntry,
            $this->iconEntry,
            $this->xEntry,
            $this->yEntry,
            $this->wEntry,
            $this->hEntry,
        ] as $entry) {
            $entry->onActivate(fn () => $this->applySelection());
        }

        $this->applyButton = (new Button('Appliquer'))
            ->cssClass('designer-apply')
            ->onClicked(fn () => $this->applySelection());

        $this->deleteButton = (new Button('Supprimer'))
            ->cssClass('designer-delete')
            ->onClicked(fn () => $this->deleteSelection());

        $textValue = (new Box(Orientation::HORIZONTAL, 4))
            ->append($this->textEntry, $this->textBrowseButton);
        $iconValue = (new Box(Orientation::HORIZONTAL, 4))
            ->append($this->iconEntry, $this->iconBrowseButton);

        $this->propertyGrid = (new PropertyGrid())->expand(true, true);
        $this->propertyGrid->addProperty(
            'form-name',
            'Nom',
            'Formulaire',
            $this->formNameEntry,
            'Nom du formulaire ; à l’enregistrement, un changement renomme le JSON et les classes PHP.',
            'form',
        );
        $this->propertyGrid->addProperty(
            'form-width',
            'Largeur du canevas',
            'Mise en page',
            $this->formWidthEntry,
            'Largeur du formulaire en pixels (320–3840).',
            'form',
        );
        $this->propertyGrid->addProperty(
            'form-height',
            'Hauteur du canevas',
            'Mise en page',
            $this->formHeightEntry,
            'Hauteur du formulaire en pixels (240–2160).',
            'form',
        );
        $this->propertyGrid->addProperty(
            'form-size',
            'Appliquer la taille',
            'Mise en page',
            $sizeButton,
            'Redimensionne le canevas et replace les contrôles dans ses nouvelles limites.',
            'form',
        );
        $this->propertyGrid->addProperty(
            'control-name',
            'Nom',
            'Général',
            $this->nameEntry,
            'Nom unique du contrôle, utilisé comme propriété PHP publique de la classe de base.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-text',
            'Texte / libellé',
            'Général',
            $textValue,
            'Texte affiché par le contrôle, ou chemin du fichier pour une image ou une vidéo.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-icon',
            'Image du bouton',
            'Général',
            $iconValue,
            'Image affichée à côté du libellé du bouton ; chemin relatif au projet ou externe.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-x',
            'X',
            'Disposition',
            $this->xEntry,
            'Position horizontale du contrôle sur le canevas, en pixels.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-y',
            'Y',
            'Disposition',
            $this->yEntry,
            'Position verticale du contrôle sur le canevas, en pixels.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-width',
            'Largeur',
            'Disposition',
            $this->wEntry,
            'Largeur du contrôle en pixels.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-height',
            'Hauteur',
            'Disposition',
            $this->hEntry,
            'Hauteur du contrôle en pixels.',
            'control',
        );
        $this->propertyGrid->addProperty(
            'control-events',
            'Événements',
            'Événements',
            $this->eventsBox,
            'Événements câblés vers les méthodes on<Nom><Événement>() de la sous-classe utilisateur.',
            'control',
        );
        $this->propertyGrid->setObject('form', 'Formulaire · ' . $this->form->name());

        $panel->append(
            (new SectionLabel('PROPRIÉTÉS', 'document-properties-symbolic')),
            $this->propertyGrid,
            $this->message,
            (new Box(Orientation::HORIZONTAL, 8))->append($this->applyButton, $this->deleteButton),
            $this->saveButton,
            $this->nativeButton,
        );

        $this->setPropertiesEnabled(false);

        return $panel;
    }

    private function setPropertiesEnabled(bool $enabled): void
    {
        foreach ([
            $this->nameEntry,
            $this->textEntry,
            $this->iconEntry,
            $this->textBrowseButton,
            $this->iconBrowseButton,
            $this->xEntry,
            $this->yEntry,
            $this->wEntry,
            $this->hEntry,
            $this->applyButton,
            $this->deleteButton,
            $this->eventsBox,
        ] as $widget) {
            $widget->sensitive($enabled);
        }
    }

    private function clearSelectionFields(): void
    {
        foreach ($this->items as $item) {
            $item['wrapper']->removeCssClass('selected')->removeCssClass('primary');
        }

        $this->selectedId = null;
        $this->selectionIds = [];

        foreach ($this->eventButtons as $button) {
            $this->eventsBox->remove($button);
        }
        $this->eventButtons = [];

        $this->nameEntry->setText('');
        $this->textEntry->setText('');
        $this->iconEntry->setText('');
        $this->xEntry->setText('');
        $this->yEntry->setText('');
        $this->wEntry->setText('');
        $this->hEntry->setText('');
        $this->setPropertiesEnabled(false);
        $this->propertyGrid->setObject('form', 'Formulaire · ' . $this->form->name());
        $this->clearGuides();
    }

    private function onFormSearchKey(int $keyval, int $state): bool
    {
        $control = ($state & 4) !== 0; // GDK_CONTROL_MASK

        if ($control && ($keyval === 0x64 || $keyval === 0xffff)) { // Ctrl+D / Ctrl+Suppr
            if ($this->formSearchMatches === []) {
                return false;
            }

            $index = $this->formSearchIndex >= 0 ? $this->formSearchIndex : 0;
            $match = $this->formSearchMatches[$index] ?? null;
            if ($match === null) {
                return false;
            }

            if ($keyval === 0x64) {
                $this->openDuplicatePrompt($match['button'], $match['name']);
            } else {
                $this->openDeletePrompt($match['button'], $match['name']);
            }

            return true;
        }

        if ($keyval === 0xff52 || $keyval === 0xff54) { // Haut / Bas
            $count = count($this->formSearchMatches);
            if ($count === 0) {
                return false;
            }

            if ($keyval === 0xff52) {
                $this->formSearchIndex = $this->formSearchIndex <= 0
                    ? $count - 1
                    : $this->formSearchIndex - 1;
            } else {
                $this->formSearchIndex = $this->formSearchIndex >= $count - 1
                    ? 0
                    : $this->formSearchIndex + 1;
            }

            $this->highlightFormMatch();
            return true;
        }

        if ($keyval === 0xff0d || $keyval === 0xff8d) { // Entrée
            if ($this->formSearchMatches === []) {
                return false;
            }

            $index = $this->formSearchIndex >= 0 ? $this->formSearchIndex : 0;
            $name = $this->formSearchMatches[$index]['name'] ?? null;
            if ($name !== null) {
                $this->switchForm($name);
                $this->formSearchEntry->grabFocus();
            }
            return true;
        }

        if ($keyval === 0xff1b) { // Échap
            $this->formSearchEntry->setText('');
            $this->refreshFormList();
            return true;
        }

        return false;
    }

    private function highlightFormMatch(): void
    {
        foreach ($this->formSearchMatches as $index => $match) {
            if ($index === $this->formSearchIndex) {
                $match['button']->cssClass('keyboard-selected');
            } else {
                $match['button']->removeCssClass('keyboard-selected');
            }
        }
    }

    private function onCanvasKey(int $keyval, int $state): bool
    {
        $shift = ($state & 1) !== 0;   // GDK_SHIFT_MASK
        $control = ($state & 4) !== 0; // GDK_CONTROL_MASK

        if ($keyval === 0xff1b) { // Échap
            $this->clearSelectionFields();
            return true;
        }

        if ($control && $keyval === 0x7a) { // Ctrl+Z / Ctrl+Maj+Z
            return $shift ? $this->redo() : $this->undo();
        }
        if ($control && $keyval === 0x79) { // Ctrl+Y
            return $this->redo();
        }

        if ($this->selectedId === null) {
            return false;
        }

        if ($control && $keyval === 0x64) { // Ctrl+D
            return $this->duplicateSelection();
        }

        if ($keyval === 0xffc8) { // F11
            $this->window->toggleFullscreen();
            return true;
        }

        if ($keyval === 0xffff || $keyval === 0xff08) { // Suppr / Retour arrière
            return $this->deleteSelection();
        }

        $step = $shift ? 10 : 1;
        $movement = match ($keyval) {
            0xff51 => [-1 * $step, 0], // Gauche
            0xff52 => [0, -1 * $step], // Haut
            0xff53 => [$step, 0],      // Droite
            0xff54 => [0, $step],      // Bas
            default => null,
        };

        if ($movement === null) {
            return false;
        }

        return $this->nudgeSelection($movement[0], $movement[1]);
    }

    private function select(string $id, bool $additive = false, bool $toggle = true): void
    {
        $item = $this->form->get($id);
        if ($item === null) {
            return;
        }

        if ($additive && $toggle && in_array($id, $this->selectionIds, true)) {
            $this->selectionIds = array_values(array_filter(
                $this->selectionIds,
                static fn (string $candidate): bool => $candidate !== $id,
            ));

            if ($this->selectedId === $id) {
                $this->selectedId = $this->selectionIds === []
                    ? null
                    : $this->selectionIds[count($this->selectionIds) - 1];
            }

            $this->syncSelectionClasses();

            if ($this->selectedId === null) {
                $this->clearSelectionFields();
                return;
            }

            $primary = $this->form->get($this->selectedId);

            if ($primary !== null) {
                $this->fillProperties($primary);
                $this->setPropertiesEnabled(true);
                $this->syncBindingButtons($primary);
            }

            $this->refreshSelectionGuides();

            return;
        }

        if (!$additive) {
            $this->selectionIds = [];
        }

        if (!in_array($id, $this->selectionIds, true)) {
            $this->selectionIds[] = $id;
        }

        $this->selectedId = $id;
        $this->syncSelectionClasses();
        $this->canvas->raw()->grabFocus();
        $this->fillProperties($item);
        $this->setPropertiesEnabled(true);
        $this->syncBindingButtons($item);
        $this->refreshSelectionGuides();
    }

    private function syncSelectionClasses(): void
    {
        foreach ($this->items as $id => $item) {
            $item['wrapper']->removeCssClass('selected')->removeCssClass('primary');

            if (in_array($id, $this->selectionIds, true)) {
                $item['wrapper']->cssClass('selected');

                if ($id === $this->selectedId) {
                    $item['wrapper']->cssClass('primary');
                }
            }
        }
    }

    /** @param array<string, mixed> $item */
    private function syncBindingButtons(array $item): void
    {
        $isButton = $item['type'] === 'button';
        $isMedia = in_array($item['type'], ['image', 'video'], true);
        $this->iconEntry->sensitive($isButton);
        $this->iconBrowseButton->sensitive($isButton);
        $this->textBrowseButton->sensitive($isMedia);
    }

    private function fillProperties(array $item): void
    {
        $types = FormDocument::types();
        $count = count($this->selectionIds);
        $typeName = $types[$item['type']]['name'] ?? $item['type'];
        $textLabel = match ($item['type']) {
            'image', 'video' => 'Chemin du fichier',
            'separator' => 'Texte (ignoré)',
            default => 'Texte / libellé',
        };
        $textDescription = match ($item['type']) {
            'image', 'video' => 'Chemin du fichier image ou vidéo ; un chemin externe est conservé en absolu.',
            'separator' => 'Un séparateur n’affiche pas de texte.',
            default => 'Texte affiché par le contrôle.',
        };
        $this->propertyGrid->setObject(
            'control',
            $count > 1
                ? $count . ' éléments sélectionnés — ' . $item['id'] . ' (' . $typeName . ')'
                : 'Contrôle · ' . $item['name'] . ' (' . $typeName . ')',
        );
        $this->propertyGrid->setPropertyLabel('control-text', $textLabel, $textDescription);
        $this->propertyGrid->setPropertyVisibility('control-icon', $item['type'] === 'button');
        $this->propertyGrid->setPropertyVisibility(
            'control-events',
            FormDocument::eventsForType($item['type']) !== [],
        );
        $this->nameEntry->setText($item['name']);
        $this->textEntry->setText($item['text']);
        $this->iconEntry->setText($item['icon'] ?? '');
        $this->xEntry->setText((string) $item['x']);
        $this->yEntry->setText((string) $item['y']);
        $this->wEntry->setText((string) $item['width']);
        $this->hEntry->setText((string) $item['height']);
        $this->refreshEventButtons($item);
    }

    private function refreshEventButtons(array $item): void
    {
        foreach ($this->eventButtons as $button) {
            $this->eventsBox->remove($button);
        }
        $this->eventButtons = [];

        foreach (FormDocument::eventsForType($item['type']) as $event => $label) {
            $button = (new Button($label))
                ->cssClass('designer-event')
                ->expand(true, false)
                ->onClicked(fn () => $this->toggleEvent($event));

            if (in_array($event, $item['events'], true)) {
                $button->cssClass('selected');
            }

            $this->eventsBox->append($button);
            $this->eventButtons[$event] = $button;
        }
    }

    private function toggleEvent(string $event): void
    {
        if ($this->selectedId === null) {
            return;
        }

        $item = $this->form->get($this->selectedId);
        if ($item === null) {
            return;
        }

        $events = in_array($event, $item['events'], true)
            ? array_values(array_diff($item['events'], [$event]))
            : [...$item['events'], $event];

        $updated = $this->form->update($this->selectedId, ['events' => $events]);
        if ($updated !== null) {
            $this->refreshEventButtons($updated);
            $this->message
                ->text($event . ' ' . (in_array($event, $updated['events'], true) ? 'activé' : 'désactivé'))
                ->visible(true);
            $this->commitState();
        }
    }

    private function applySelection(): void
    {
        if ($this->selectedId === null || !isset($this->items[$this->selectedId])) {
            return;
        }

        $requestedName = FormDocument::normalizeName($this->nameEntry->text(), $this->form->get($this->selectedId)['type']);
        [$x, $y] = $this->snapPoint((int) $this->xEntry->text(), (int) $this->yEntry->text());

        $item = $this->form->update($this->selectedId, [
            'name' => $requestedName,
            'text' => $this->textEntry->text(),
            'icon' => $this->iconEntry->text(),
            'x' => $x,
            'y' => $y,
            'width' => (int) $this->wEntry->text(),
            'height' => (int) $this->hEntry->text(),
        ]);

        if ($item === null) {
            return;
        }

        $stored = $this->items[$this->selectedId];
        $this->canvas->move($stored['wrapper'], $item['x'], $item['y']);
        $stored['wrapper']->raw()->setSizeRequest($item['width'], $item['height']);
        $this->updateChild($stored['child'], $item);
        $this->fillProperties($item);
        $this->commitState();
        $this->refreshSelectionGuides();

        if ($item['name'] !== $requestedName) {
            $this->showMessage('Nom invalide ou déjà utilisé : ' . $requestedName, false);
            return;
        }

        $this->message->text('Élément mis à jour.')->visible(true);
    }

    public function deleteSelection(): bool
    {
        if ($this->selectionIds === []) {
            return false;
        }

        $removed = 0;

        foreach ($this->selectionIds as $id) {
            if (!isset($this->items[$id])) {
                continue;
            }

            $this->canvas->remove($this->items[$id]['wrapper']);
            $this->form->remove($id);
            unset($this->items[$id]);
            $removed++;
        }

        if ($removed === 0) {
            return false;
        }

        $this->clearSelectionFields();
        $this->message->text($removed > 1 ? $removed . ' éléments supprimés.' : 'Élément supprimé.')->visible(true);
        $this->commitState();

        return true;
    }

    // --- Ajout / sauvegarde ------------------------------------------------

    /** @return null|array<string, mixed> */
    public function addControl(string $type, int $x, int $y): ?array
    {
        if (!isset(FormDocument::types()[$type])) {
            $this->showMessage('Type de contrôle inconnu : ' . $type, false);
            return null;
        }

        [$x, $y] = $this->snapPoint($x, $y);
        $item = $this->form->add($type, $x, $y);
        $this->attachWidget($item);
        $this->cascade = min(180, $this->cascade + 20);
        $this->message->text('Contrôle ajouté.')->visible(true);
        $this->commitState();

        return $item;
    }

    private function addWidget(string $type, int $x, int $y): void
    {
        $this->addControl($type, $x, $y);
    }

    public function renameForm(string $name): bool
    {
        $name = trim($name);
        if ($name === '') {
            $this->showMessage('Le nom du formulaire est requis.', false);
            return false;
        }

        $oldName = $this->form->name();
        $oldSlug = FormDocument::slug($oldName);
        $oldClass = $this->form->className();
        $targetSlug = FormDocument::slug($name);
        unset($this->formPaletteCache[$oldSlug]);

        if ($targetSlug === $oldSlug) {
            $this->form->setName($name);
            $this->formNameEntry->setText($this->form->name());

            if ($this->propertyGrid->currentObject() === 'form') {
                $this->propertyGrid->setObject('form', 'Formulaire · ' . $this->form->name());
            }

            return $this->saveForm();
        }

        $targetPath = $this->root . '/.cyonima/forms/' . $targetSlug . '.form.json';
        if (is_file($targetPath)) {
            $this->showMessage('Un formulaire porte déjà ce nom : ' . $name, false);
            return false;
        }

        $this->form->setName($name);
        $result = $this->form->save($this->root);
        if (!$result['ok']) {
            $this->form->setName($oldName);
            $this->formNameEntry->setText($oldName);
            $this->showMessage($result['message'], false);
            return false;
        }

        $copied = $this->copyUserClass(
            $oldClass,
            $this->form->className(),
            (string) $result['phpPath'],
            $this->root . '/src/Forms/' . $oldClass . '.php',
        );

        if ($copied) {
            @unlink($this->root . '/.cyonima/forms/' . $oldSlug . '.form.json');
            @unlink($this->root . '/src/Forms/' . $oldClass . '.php');
            @unlink($this->root . '/src/Forms/' . $oldClass . 'Base.php');
        }

        $this->formNameEntry->setText($this->form->name());

        if ($this->propertyGrid->currentObject() === 'form') {
            $this->propertyGrid->setObject('form', 'Formulaire · ' . $this->form->name());
        }

        $this->refreshFormList();
        $this->commitState();

        if ($result['phpPath'] !== null && $this->onSaved !== null) {
            ($this->onSaved)($result['phpPath']);
        }

        $this->showMessage(
            $copied
                ? 'Formulaire renommé : ' . $this->form->name()
                : 'Formulaire renommé, sous-classe source non copiée : ' . $this->form->name(),
            $copied,
        );

        return true;
    }

    private function saveForm(): bool
    {
        $targetSlug = FormDocument::slug($this->formNameEntry->text());
        $currentSlug = FormDocument::slug($this->form->name());

        if ($targetSlug !== $currentSlug) {
            return $this->renameForm($this->formNameEntry->text());
        }

        $this->form->setName($this->formNameEntry->text());
        $result = $this->form->save($this->root);

        if (!$result['ok']) {
            $this->showMessage($result['message'], false);
            return false;
        }

        $this->showMessage($result['message'], true);
        $this->refreshFormList();
        $this->commitState();

        if ($result['phpPath'] !== null && $this->onSaved !== null) {
            ($this->onSaved)($result['phpPath']);
        }

        return true;
    }

    private function compileNative(): void
    {
        if (!$this->saveForm()) {
            return;
        }

        $compiler = new FormCompiler($this->root);
        $reason = '';

        try {
            $native = $compiler->compile($this->form->name(), null, 'elf');
            $this->showMessage('Binaire natif : ' . ($native['binaryPath'] ?? $native['cPath']), true);
            return;
        } catch (CompilerException $exception) {
            $reason = $exception->getMessage();
        }

        try {
            $fallback = $compiler->compile($this->form->name(), null, 'c');
            $detail = $reason !== '' ? ' (' . substr($reason, 0, 160) . ')' : '';
            $this->showMessage(
                'ELF impossible' . $detail . ' — code C généré : ' . $fallback['cPath'],
                false,
            );
        } catch (CompilerException $exception) {
            $this->showMessage('Compilation impossible : ' . $exception->getMessage(), false);
        }
    }

    private function showMessage(string $message, bool $success): void
    {
        $this->message
            ->removeCssClass('error')
            ->cssClass('designer-message')
            ->text($message)
            ->visible(true);

        if (!$success) {
            $this->message->cssClass('error');
        }
    }

    private static ?FFI $windowFfi = null;

    private static function windowFfi(): ?FFI
    {
        if (self::$windowFfi === null) {
            try {
                self::$windowFfi = FFI::cdef(
                    'int gtk_window_get_width(void *window);'
                    . ' int gtk_window_get_height(void *window);'
                    . ' void gtk_window_resize(void *window, int width, int height);',
                    'libgtk-4.so.1',
                );
            } catch (\Throwable) {
                return null;
            }
        }

        return self::$windowFfi;
    }

    private function captureWindowSize(): void
    {
        $ffi = self::windowFfi();
        if ($ffi === null) {
            return;
        }

        try {
            $handle = $this->window->raw()->handle();
            $width = (int) $ffi->gtk_window_get_width($handle);
            $height = (int) $ffi->gtk_window_get_height($handle);

            if ($width > 0 && $height > 0) {
                $this->settings->setWindowSize($width, $height);
            }
        } catch (\Throwable) {
            return;
        }
    }

    private function resizeWindow(int $width, int $height): void
    {
        $ffi = self::windowFfi();
        if ($ffi === null) {
            return;
        }

        try {
            $ffi->gtk_window_resize($this->window->raw()->handle(), $width, $height);
        } catch (\Throwable) {
            return;
        }
    }

    private static ?FFI $pointFfi = null;
    private static ?FFI $stateFfi = null;

    /** Modificateurs GDK du clic courant (0 si indisponible). */
    private function clickState(RawGestureClick $gesture): int
    {
        if (self::$stateFfi === null) {
            try {
                self::$stateFfi = FFI::cdef(
                    'unsigned int gtk_event_controller_get_current_event_state(void *controller);',
                    'libgtk-4.so.1',
                );
            } catch (\Throwable) {
                return 0;
            }
        }

        try {
            return (int) self::$stateFfi->gtk_event_controller_get_current_event_state(
                $gesture->handle(),
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return null|array{0: float, 1: float} */
    private static function computePoint(Widget $source, Widget $target, float $x, float $y): ?array
    {
        if (self::$pointFfi === null) {
            self::$pointFfi = FFI::cdef(self::POINT_CDEF, 'libgtk-4.so.1');
        }

        $in = self::$pointFfi->new('CyonimaPoint');
        $in->x = $x;
        $in->y = $y;
        $out = self::$pointFfi->new('CyonimaPoint');

        if (!self::$pointFfi->gtk_widget_compute_point(
            $source->raw()->handle(),
            $target->raw()->handle(),
            FFI::addr($in),
            FFI::addr($out),
        )) {
            return null;
        }

        return [(float) $out->x, (float) $out->y];
    }
}
