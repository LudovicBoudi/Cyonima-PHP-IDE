<?php

declare(strict_types=1);

namespace Cyonima\App;

use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\SceneCompiler;
use Cyonima\Gtk\Raw\CssProvider as RawCssProvider;
use Cyonima\Gtk\Raw\EventControllerKey as RawEventControllerKey;
use Cyonima\Gtk\Raw\EventControllerMotion as RawEventControllerMotion;
use Cyonima\Gtk\Raw\GestureClick as RawGestureClick;
use Cyonima\Gtk\Raw\GestureDrag as RawGestureDrag;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\StyleContext;
use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\Loop;
use Cyonima\Runtime\SceneDocument;
use Cyonima\Runtime\SceneTween;
use Cyonima\Runtime\UndoStack;
use Cyonima\UI\AdwWindow;
use Cyonima\UI\Box;
use Cyonima\UI\Button;
use Cyonima\UI\Checkbox;
use Cyonima\UI\Entry;
use Cyonima\UI\Fixed;
use Cyonima\UI\Icon;
use Cyonima\UI\IconButton;
use Cyonima\UI\Image;
use Cyonima\UI\Label;
use Cyonima\UI\ScenePreviewPopover;
use Cyonima\UI\SceneThumbnail;
use Cyonima\UI\OpacityScale;
use Cyonima\UI\ScrolledWindow;
use Cyonima\UI\SectionLabel;
use Cyonima\UI\Select;
use Cyonima\UI\Theme;
use Cyonima\UI\TileImage;
use Cyonima\UI\TimelineScale;
use Cyonima\UI\Widget;

/**
 * Éditeur de scènes de jeu 2D.
 *
 * La scène est un document JSON (`scenes/<slug>.scene.json`) indépendant de
 * GTK. L’aperçu est un `GtkFixed` de widgets colorés, sans moteur de rendu :
 * il montre la disposition exacte que produira `SceneCompiler`.
 */
final class SceneEditorWindow
{
    private const TWEEN_PROPERTY_LABELS = [
        'opacity' => 'Opacité',
        'x' => 'Position X',
        'y' => 'Position Y',
        'width' => 'Largeur',
        'height' => 'Hauteur',
        'color' => 'Couleur',
        'rotation' => 'Rotation (°)',
        'fontSize' => 'Taille de police',
        'radius' => 'Rayon de collision',
    ];

    private const TWEEN_EASING_LABELS = [
        'linear' => 'Linéaire',
        'smooth' => 'Lissé',
        'in' => 'Entrée',
        'out' => 'Sortie',
        'quad' => 'Quadratique',
        'cubic' => 'Cubique',
        'quart' => 'Quartique',
        'back' => 'Retour',
        'bounce' => 'Rebond',
        'elastic' => 'Élastique',
        'elastic-in' => 'Élastique entrée',
        'elastic-out' => 'Élastique sortie',
    ];

    private const TWEEN_MODE_LABELS = [
        'once' => 'Une fois',
        'loop' => 'Boucle',
        'yoyo' => 'Aller-retour',
    ];

    private AdwWindow $window;

    private SceneDocument $scene;

    private string $scenePath = '';

    private string $root;

    private UndoStack $history;

    private Fixed $canvas;

    private Box $sceneList;

    private Box $entityList;

    private Box $properties;

    private Label $status;

    private Label $sceneTitle;

    private Entry $sceneNameEntry;

    private Entry $widthEntry;

    private Entry $heightEntry;

    private Entry $backgroundEntry;

    private Entry $nameEntry;

    private Entry $xEntry;

    private Entry $yEntry;

    private Entry $entityWidthEntry;

    private Entry $entityHeightEntry;

    private Entry $textEntry;

    private Entry $textureEntry;

    private Entry $colorEntry;

    private Entry $fontSizeEntry;

    private OpacityScale $opacityScale;

    private Entry $opacityValue;

    private ?int $opacityTimer = null;

    private Entry $tileSizeEntry;

    private Entry $tileColumnsEntry;

    private Checkbox $tweenEnabled;

    private Select $tweenProperty;

    private Entry $tweenFrom;

    private Entry $tweenTo;

    private Entry $tweenDuration;

    private Entry $tweenDelay;

    private Select $tweenEasing;

    private Select $tweenMode;

    private Button $tweenApplyButton;

    private Button $tweenPreviewButton;

    private Button $tweenSelectionButton;

    private int $activeTweenIndex = 0;

    private Select $tweenTrack;

    private IconButton $tweenAddButton;

    private IconButton $tweenDuplicateButton;

    private IconButton $tweenRemoveButton;

    private IconButton $tweenUpButton;

    private IconButton $tweenDownButton;

    private bool $tweenTrackUpdating = false;

    private Checkbox $logicEnabled;

    private Select $logicPlayer;

    private Entry $logicSpeed;

    private Checkbox $logicCollide;

    private Button $logicApplyButton;

    /** @var list<string> */
    private array $logicPlayerIds = [''];

    private Checkbox $spriteAnimEnabled;

    private Entry $spriteFrameWidth;

    private Entry $spriteFrameHeight;

    private Entry $spriteFrames;

    private Entry $spriteFps;

    private Checkbox $spriteLoop;

    private Button $spriteAnimApplyButton;

    private ?RawCssProvider $previewCss = null;

    private bool $tweenPreviewPlaying = false;

    private float $tweenPreviewTime = 0.0;

    private float $tweenPreviewLast = 0.0;

    private Box $timelineList;

    private TimelineScale $timelineScale;

    private Label $timelineHint;

    private Entry $timelineDelay;

    private Entry $timelineDuration;

    private Button $timelineApplyButton;

    private Select $timelineZoom;

    /** @var list<Widget> */
    private array $timelineWidgets = [];

    private Button $paintButton;

    private Button $fillButton;

    private Box $palette;

    private bool $paintMode = false;

    private int $brushTile = 1;

    private float $zoom = 1.0;

    private bool $showGrid = false;

    private bool $snapEnabled = false;

    private int $gridSize = 16;

    private Button $gridButton;

    private Button $snapButton;

    private Select $zoomSelect;

    private Select $layerSelect;

    private IconButton $addLayerButton;

    private IconButton $removeLayerButton;

    private IconButton $duplicateLayerButton;

    private IconButton $layerVisibleButton;

    private IconButton $layerLockButton;

    private Entry $layerNameEntry;

    private OpacityScale $layerOpacityScale;

    private Entry $layerOpacityValue;

    private ?int $layerOpacityTimer = null;

    private IconButton $layerUpButton;

    private IconButton $layerDownButton;

    private IconButton $layerRenameButton;

    private ?string $activeLayerId = null;

    private bool $layerControlsUpdating = false;

    /** @var list<string> */
    private array $layerChoices = [];

    /** @var array<int, Button> */
    private array $paletteButtons = [];

    /** @var list<Widget> */
    private array $paletteWidgets = [];

    /** @var array<string, array{box: Box, label: null|Label, image: null|TileImage}> */
    private array $tileCells = [];

    private Button $applyButton;

    private Button $duplicateButton;

    private Button $deleteButton;

    private Button $raiseButton;

    private Button $lowerButton;

    private Button $frontButton;

    private Button $backButton;

    private Button $multiButton;

    private Button $visibleButton;

    private Button $lockButton;

    /** @var array<string, IconButton> */
    private array $alignButtons = [];

    /** @var array<string, IconButton> */
    private array $distributeButtons = [];

    private IconButton $undoButton;

    private IconButton $redoButton;

    private ?RawCssProvider $css = null;

    private ?string $selectedId = null;

    /** @var array<string, true> */
    private array $selectedIds = [];

    private bool $multiSelect = false;

    /** @var list<Widget> */
    private array $previewWidgets = [];

    /** @var list<Widget> */
    private array $entityListWidgets = [];

    /** @var array<string, Button> */
    private array $entityButtons = [];

    /** @var array<string, array{wrapper: Box, drag: array{0: int, 1: int}}> */
    private array $items = [];

    /** @var list<object> */
    private array $controllers = [];

    /** @var list<Widget> */
    private array $sceneListWidgets = [];

    /** @var array<string, Button> */
    private array $sceneButtons = [];

    /** @var null|\Closure(string): void */
    private ?\Closure $onExported;

    /** @var null|\Closure(): void */
    private ?\Closure $onClosed;

    private bool $dirty = false;

    private int $cascade = 16;

    private ScenePreviewPopover $scenePreview;

    public function __construct(
        AdwApplication $app,
        string $root,
        ?callable $onExported = null,
        ?callable $onClosed = null,
    ) {
        $this->root = rtrim(realpath($root) ?: $root, '/');
        $this->onExported = $onExported === null ? null : $onExported(...);
        $this->onClosed = $onClosed === null ? null : $onClosed(...);

        $scenes = SceneDocument::listScenes($this->root);
        $this->scene = $scenes === []
            ? SceneDocument::default()
            : SceneDocument::open($scenes[0]['path']);
        $this->scenePath = $scenes === [] ? '' : $scenes[0]['path'];
        $this->history = new UndoStack($this->scene->toArray());

        $this->window = $app->window('Éditeur de scènes', basename($this->root));
        $this->window->raw()->setDefaultSize(1240, 780);
        $this->scenePreview = new ScenePreviewPopover();
        Theme::apply($this->window);
        $this->window->addCss(self::css());

        $this->window->onCloseRequest(function (): void {
            $this->tweenPreviewPlaying = false;

            if ($this->previewCss !== null) {
                $this->previewCss->loadFromString('');
            }

            if ($this->onClosed !== null) {
                ($this->onClosed)();
            }
        });

        $this->build();
        $this->renderScene();
        $this->refreshSceneList();
        $this->syncHistoryButtons();
        Loop::onTick(function (): void {
            $this->advanceTweenPreview();
        });
    }

    public static function css(): string
    {
        return <<<'CSS'
            .scene-panel { background-color: rgba(255, 255, 255, 0.025); padding: 10px; }
            .scene-timeline-row { padding: 3px 8px; font-size: 11px; }
            .scene-section { font-size: 11px; font-weight: 700; letter-spacing: 1px; opacity: 0.55; margin: 12px 0 4px 0; }
            .scene-canvas { background-color: #101418; border: 1px solid rgba(255, 255, 255, 0.12); border-radius: 4px; }
            .scene-item { border-radius: 3px; }
            .scene-item.selected { box-shadow: 0 0 0 2px #3ddc97; }
            .scene-item-label { color: #ffffff; background-color: rgba(0, 0, 0, 0.45); border-radius: 3px; padding: 2px 5px; font-size: 11px; }
            .scene-tile { border: 1px solid rgba(255, 255, 255, 0.08); }
            .scene-tile-label { font-size: 9px; color: #101418; opacity: 0.75; }
            .scene-tile-0 { background-color: transparent; border-color: transparent; }
            .scene-tile-1 { background-color: #3ddc97; }
            .scene-tile-2 { background-color: #5aa9ff; }
            .scene-tile-3 { background-color: #ffb45a; }
            .scene-tile-4 { background-color: #ff6b81; }
            .scene-tile-5 { background-color: #b18cff; }
            .scene-tile-6 { background-color: #69d2e7; }
            .scene-tile-7 { background-color: #f8e16c; }
            .scene-tile-8 { background-color: #9be564; }
            .scene-tile-9 { background-color: #d4d4d4; }
            .scene-tile-10 { background-color: #c084fc; }
            .scene-tile-11 { background-color: #f472b6; }
            .scene-tile-12 { background-color: #facc15; }
            .scene-tile-13 { background-color: #38bdf8; }
            .scene-tile-14 { background-color: #34d399; }
            .scene-tile-15 { background-color: #fb923c; }
            .scene-palette-tile { min-width: 30px; min-height: 26px; border-radius: 4px; border: 1px solid rgba(255, 255, 255, 0.12); }
            .scene-palette-tile.selected { box-shadow: 0 0 0 2px #3ddc97; }
            .scene-palette-tile-0 { background-color: rgba(255, 255, 255, 0.06); }
            .scene-palette-tile-1 { background-color: #3ddc97; }
            .scene-palette-tile-2 { background-color: #5aa9ff; }
            .scene-palette-tile-3 { background-color: #ffb45a; }
            .scene-palette-tile-4 { background-color: #ff6b81; }
            .scene-palette-tile-5 { background-color: #b18cff; }
            .scene-palette-tile-6 { background-color: #69d2e7; }
            .scene-palette-tile-7 { background-color: #f8e16c; }
            .scene-palette-tile-8 { background-color: #9be564; }
            .scene-palette-tile-9 { background-color: #d4d4d4; }
            .scene-palette-tile-10 { background-color: #c084fc; }
            .scene-palette-tile-11 { background-color: #f472b6; }
            .scene-palette-tile-12 { background-color: #facc15; }
            .scene-palette-tile-13 { background-color: #38bdf8; }
            .scene-palette-tile-14 { background-color: #34d399; }
            .scene-palette-tile-15 { background-color: #fb923c; }
            .scene-hint { font-size: 11px; opacity: 0.6; }
            .scene-list-item { border-radius: 4px; }
            .scene-list-item.selected { background-color: rgba(61, 220, 151, 0.18); }
            .scene-field { min-width: 92px; }
            CSS;
    }

    public function present(): void
    {
        $this->window->present();
    }

    public function close(): void
    {
        $this->window->raw()->close();
    }

    public function scene(): SceneDocument
    {
        return $this->scene;
    }

    public function entityCount(): int
    {
        return $this->scene->entityCount();
    }

    public function selectedId(): ?string
    {
        return $this->selectedId;
    }

    /** @return list<string> */
    public function selectedIds(): array
    {
        return array_keys($this->selectedIds);
    }

    public function multiSelect(): bool
    {
        return $this->multiSelect;
    }

    public function setMultiSelect(bool $enabled): void
    {
        $this->multiSelect = $enabled;

        if (!$enabled && count($this->selectedIds) > 1 && $this->selectedId !== null) {
            $this->selectedIds = [$this->selectedId => true];
            $this->applySelectionState();
        }

        $this->multiButton
            ->label($enabled ? 'Multi : activé' : 'Multi : désactivé')
            ->removeCssClass('selected');

        if ($enabled) {
            $this->multiButton->cssClass('selected');
        }
    }

    public function sceneCount(): int
    {
        return count(SceneDocument::listScenes($this->root));
    }

    /** @return null|array<string, mixed> */
    public function addEntity(string $type): ?array
    {
        if (!in_array($type, SceneDocument::TYPES, true)) {
            return null;
        }

        $offset = ($this->scene->entityCount() * 16) % 160;
        $entity = $this->scene->add($type, 32 + $offset, 32 + $offset);
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $entity['id']);
        $this->showMessage('Entité ajoutée : ' . $entity['name'], true);

        return $entity;
    }

    public function selectEntity(string $id): void
    {
        if ($this->scene->entity($id) === null) {
            return;
        }

        $this->selectedId = $id;
        $this->selectedIds = [$id => true];
        $this->canvas->raw()->grabFocus();
        $this->applySelectionState();
    }

    public function toggleEntity(string $id): void
    {
        if ($this->scene->entity($id) === null) {
            return;
        }

        if (isset($this->selectedIds[$id])) {
            unset($this->selectedIds[$id]);

            if ($this->selectedId === $id) {
                $ids = array_keys($this->selectedIds);
                $this->selectedId = $ids === [] ? null : (string) end($ids);
            }
        } else {
            $this->selectedIds[$id] = true;

            if ($this->selectedId === null) {
                $this->selectedId = $id;
            }
        }

        $this->canvas->raw()->grabFocus();
        $this->applySelectionState();
    }

    private function handleEntityClick(string $id): void
    {
        if ($this->multiSelect) {
            $this->toggleEntity($id);
            return;
        }

        $this->selectEntity($id);
    }

    private function applySelectionState(): void
    {
        $valid = [];

        foreach (array_keys($this->selectedIds) as $id) {
            if ($this->scene->entity($id) !== null) {
                $valid[$id] = true;
            }
        }

        $this->selectedIds = $valid;

        if ($this->selectedIds === []) {
            $this->selectedId = null;
            $this->syncSelectionClasses();
            $this->setPropertiesEnabled(false);
            $this->refreshPalette();
            $this->updatePaintPanel();
            $this->updateVisibilityButtons();

            return;
        }

        if ($this->selectedId === null || !isset($this->selectedIds[$this->selectedId])) {
            $this->selectedId = (string) array_key_first($this->selectedIds);
        }

        $this->syncSelectionClasses();
        $this->fillProperties();
        $this->setPropertiesEnabled(true);
        $this->refreshPalette();
        $this->updatePaintPanel();
        $this->updateVisibilityButtons();
    }

    private function updateVisibilityButtons(): void
    {
        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);

        if (!isset($this->visibleButton, $this->lockButton)) {
            return;
        }

        $this->visibleButton->sensitive($entity !== null);
        $this->lockButton->sensitive($entity !== null);

        if ($entity === null) {
            return;
        }

        $visible = ($entity['visible'] ?? true) !== false;
        $locked = ($entity['locked'] ?? false) === true;
        $this->visibleButton
            ->label($visible ? 'Visible' : 'Masqué')
            ->removeCssClass('selected');
        $this->lockButton
            ->label($locked ? 'Verrouillé' : 'Déverrouillé')
            ->removeCssClass('selected');

        if ($visible) {
            $this->visibleButton->cssClass('selected');
        }

        if ($locked) {
            $this->lockButton->cssClass('selected');
        }
    }

    private function syncSelectionClasses(): void
    {
        foreach ($this->items as $id => $item) {
            $item['wrapper']->removeCssClass('selected');

            if (isset($this->selectedIds[$id])) {
                $item['wrapper']->cssClass('selected');
            }
        }

        foreach ($this->entityButtons as $id => $button) {
            $button->removeCssClass('selected');

            if (isset($this->selectedIds[$id])) {
                $button->cssClass('selected');
            }
        }

        $this->updateAlignButtons();
    }

    private function updateAlignButtons(): void
    {
        $enabled = count($this->selectedIds) >= 2;

        foreach ($this->alignButtons as $button) {
            $button->sensitive($enabled);
        }

        foreach ($this->distributeButtons as $button) {
            $button->sensitive(count($this->selectedIds) >= 3);
        }
    }

    private function alignButton(string $mode, string $icon, string $tooltip): IconButton
    {
        return (new IconButton($icon, $tooltip))
            ->sensitive(false)
            ->onClicked(fn () => $this->alignSelection($mode));
    }

    private function distributeButton(string $axis, string $icon, string $tooltip): IconButton
    {
        return (new IconButton($icon, $tooltip))
            ->sensitive(false)
            ->onClicked(fn () => $this->distributeSelection($axis));
    }

    public function nudgeSelection(int $dx, int $dy): bool
    {
        if ($this->selectedIds === []) {
            return false;
        }

        $changed = false;

        foreach (array_keys($this->selectedIds) as $id) {
            $entity = $this->scene->entity($id);

            if ($entity === null || ($entity['locked'] ?? false) === true) {
                continue;
            }

            $x = (int) $entity['x'] + $dx;
            $y = (int) $entity['y'] + $dy;

            if ($this->snapEnabled) {
                $x = $this->snap($x);
                $y = $this->snap($y);
            }

            $updated = $this->scene->update($id, ['x' => $x, 'y' => $y]);

            if ($updated === null) {
                continue;
            }

            $changed = true;

            if (isset($this->items[$id])) {
                $this->canvas->move(
                    $this->items[$id]['wrapper'],
                    (int) round((int) $updated['x'] * $this->zoom),
                    (int) round((int) $updated['y'] * $this->zoom),
                );
            }
        }

        if (!$changed) {
            return false;
        }

        $this->fillProperties();
        $this->commitState();

        return true;
    }

    public function setSelectionOpacity(float $opacity): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $this->opacityScale->setValue($opacity * 100.0);
        $this->opacityValue->setText((string) (int) round($opacity * 100.0));
        $this->applyProperties();

        return true;
    }

    /** @param array<string, mixed> $changes */
    public function setSelectionTween(array $changes): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $updated = $this->scene->setTween($this->selectedId, $changes);

        if ($updated === null) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);

        return true;
    }

    public function clearSelectionTween(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $updated = $this->scene->clearTween($this->selectedId);

        if ($updated === null) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);

        return true;
    }

    public function toggleTweenPreview(): bool
    {
        if ($this->tweenPreviewPlaying) {
            $this->stopTweenPreview();

            return true;
        }

        $hasTween = false;

        foreach ($this->scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            if ($this->scene->tweens((string) $entity['id']) !== []) {
                $hasTween = true;
                break;
            }
        }

        if (!$hasTween) {
            $this->showMessage('Aucune animation à prévisualiser', false);

            return false;
        }

        $this->tweenPreviewPlaying = true;
        $this->tweenPreviewTime = 0.0;
        $this->tweenPreviewLast = Loop::now();
        $this->timelineScale->setValue(0.0);
        $this->tweenPreviewButton
            ->label('Arrêter l’aperçu')
            ->cssClass('selected');
        $this->patchTweenPreviewCss();

        return true;
    }

    public function stopTweenPreview(): void
    {
        if (!$this->tweenPreviewPlaying) {
            return;
        }

        $this->tweenPreviewPlaying = false;
        $this->tweenPreviewTime = 0.0;
        $this->tweenPreviewButton
            ->label('Lire l’aperçu')
            ->removeCssClass('selected');

        if ($this->previewCss !== null) {
            $this->previewCss->loadFromString('');
        }

        $this->timelineScale->setValue(0.0);
        $this->renderScene();
    }

    /**
     * @return list<array{id: string, name: string, index: int, property: string, duration: float, delay: float, end: float}>
     */
    public function timelineEntries(): array
    {
        $entries = [];

        foreach ($this->scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            foreach ($this->scene->tweens((string) $entity['id']) as $index => $tween) {
                $delay = max(0.0, (float) ($tween['delay'] ?? 0.0));
                $duration = max(0.0, (float) ($tween['duration'] ?? 0.0));

                $entries[] = [
                    'id' => (string) $entity['id'],
                    'name' => (string) $entity['name'],
                    'index' => $index,
                    'property' => (string) $tween['property'],
                    'duration' => $duration,
                    'delay' => $delay,
                    'end' => $delay + $duration,
                ];
            }
        }

        return $entries;
    }

    public function timelineDuration(): float
    {
        $duration = 0.0;

        foreach ($this->timelineEntries() as $entry) {
            if ($entry['end'] > $duration) {
                $duration = $entry['end'];
            }
        }

        return $duration;
    }

    public function scrubTimeline(float $seconds): bool
    {
        if ($this->timelineDuration() <= 0.0) {
            return false;
        }

        $this->tweenPreviewPlaying = false;
        $this->tweenPreviewButton
            ->label('Lire l’aperçu')
            ->removeCssClass('selected');
        $this->tweenPreviewTime = max(
            0.0,
            min(TimelineScale::MAX_SECONDS, $seconds),
        );
        $this->patchTweenPreviewCss();

        return true;
    }

    private function refreshTimeline(): void
    {
        foreach ($this->timelineWidgets as $widget) {
            $this->timelineList->remove($widget);
        }

        $this->timelineWidgets = [];
        $entries = $this->timelineEntries();

        if ($entries === []) {
            $empty = (new Label('Aucune animation dans la scène.'))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0);
            $this->timelineList->append($empty);
            $this->timelineWidgets[] = $empty;
            $this->timelineHint->text('Aucune animation');
            $this->fillTimelineEditor();

            return;
        }

        foreach ($entries as $entry) {
            $property = (string) $entry['property'];
            $button = (new Button(
                $entry['name'] . ' · Piste ' . ($entry['index'] + 1)
                . ' · ' . (self::TWEEN_PROPERTY_LABELS[$property] ?? $property)
                . ' · ' . number_format($entry['end'], 1, '.', '') . ' s',
            ))
                ->cssClass('scene-timeline-row')
                ->onClicked(function () use ($entry): void {
                    $this->selectEntity($entry['id']);
                    $this->activeTweenIndex = $entry['index'];
                    $this->fillProperties();
                });
            $this->timelineList->append($button);
            $this->timelineWidgets[] = $button;
        }

        $this->timelineHint->text(
            count($entries) . ' piste(s) animée(s) · '
            . number_format($this->timelineDuration(), 1, '.', '') . ' s',
        );
        $this->fillTimelineEditor();
    }

    public function duplicateSelection(): bool
    {
        if ($this->selectedIds === []) {
            return false;
        }

        $copies = [];

        foreach (array_keys($this->selectedIds) as $id) {
            $copy = $this->scene->duplicate($id);

            if ($copy !== null) {
                $copies[(string) $copy['id']] = true;
            }
        }

        if ($copies === []) {
            return false;
        }

        $this->commitState();
        $this->selectedIds = $copies;
        $this->selectedId = (string) array_key_last($copies);
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage(count($copies) . ' entité(s) dupliquée(s)', true);

        return true;
    }

    public function deleteSelection(): bool
    {
        if ($this->selectedIds === []) {
            return false;
        }

        $count = 0;

        foreach (array_keys($this->selectedIds) as $id) {
            $entity = $this->scene->entity($id);

            if ($entity !== null
                && ($entity['locked'] ?? false) === false
                && $this->scene->remove($id)
            ) {
                $count++;
            }
        }

        if ($count === 0) {
            return false;
        }

        $this->selectedId = null;
        $this->selectedIds = [];
        $this->commitState();
        $this->renderScene();
        $this->clearProperties();
        $this->showMessage($count . ' entité(s) supprimée(s)', true);

        return true;
    }

    public function raiseSelection(): bool
    {
        return $this->reorderSelection('raise', 'Entité avancée');
    }

    public function lowerSelection(): bool
    {
        return $this->reorderSelection('lower', 'Entité reculée');
    }

    public function bringSelectionToFront(): bool
    {
        return $this->reorderSelection('front', 'Entité au premier plan');
    }

    public function sendSelectionToBack(): bool
    {
        return $this->reorderSelection('back', 'Entité à l’arrière-plan');
    }

    private function reorderSelection(string $operation, string $message): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $changed = match ($operation) {
            'raise' => $this->scene->raise($this->selectedId),
            'lower' => $this->scene->lower($this->selectedId),
            'front' => $this->scene->bringToFront($this->selectedId),
            'back' => $this->scene->sendToBack($this->selectedId),
            default => false,
        };

        if (!$changed) {
            return false;
        }

        $this->renderScene();
        $this->selectEntity($this->selectedId);
        $this->commitState();
        $this->showMessage($message, true);

        return true;
    }

    public function duplicateInLine(int $count = 3, int $dx = 32, int $dy = 0): bool
    {
        if ($this->selectedIds === []) {
            return false;
        }

        $count = max(1, min(10, $count));
        $originals = array_keys($this->selectedIds);
        $created = [];

        for ($repeat = 1; $repeat <= $count; $repeat++) {
            foreach ($originals as $id) {
                $source = $this->scene->entity($id);

                if ($source === null) {
                    continue;
                }

                $copy = $this->scene->duplicate($id);

                if ($copy === null) {
                    continue;
                }

                $this->scene->update((string) $copy['id'], [
                    'x' => (int) $source['x'] + ($dx * $repeat),
                    'y' => (int) $source['y'] + ($dy * $repeat),
                ]);
                $created[(string) $copy['id']] = true;
            }
        }

        if ($created === []) {
            return false;
        }

        $this->commitState();
        $this->selectedIds = $created;
        $this->selectedId = (string) array_key_last($created);
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage(count($created) . ' copie(s) créée(s)', true);

        return true;
    }

    public function distributeSelection(string $axis): bool
    {
        if (count($this->selectedIds) < 3) {
            return false;
        }

        if (!$this->scene->distribute(array_keys($this->selectedIds), $axis)) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage('Distribution appliquée : ' . $axis, true);

        return true;
    }

    public function alignSelection(string $mode): bool
    {
        if (count($this->selectedIds) < 2) {
            return false;
        }

        if (!$this->scene->align(array_keys($this->selectedIds), $mode)) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage('Alignement appliqué : ' . $mode, true);

        return true;
    }

    public function toggleVisibility(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null) {
            return false;
        }

        $visible = ($entity['visible'] ?? true) !== false;

        if (!$this->scene->setVisible($this->selectedId, !$visible)) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage($visible ? 'Entité masquée' : 'Entité visible', true);

        return true;
    }

    public function toggleLock(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null) {
            return false;
        }

        $locked = ($entity['locked'] ?? false) === true;

        if (!$this->scene->setLocked($this->selectedId, !$locked)) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->applySelectionState();
        $this->showMessage($locked ? 'Entité déverrouillée' : 'Entité verrouillée', true);

        return true;
    }

    public function undo(): bool
    {
        $state = $this->history->undo();

        if ($state === null) {
            return false;
        }

        $this->restoreState($state);

        return true;
    }

    public function redo(): bool
    {
        $state = $this->history->redo();

        if ($state === null) {
            return false;
        }

        $this->restoreState($state);

        return true;
    }

    public function applyOpacityValue(): void
    {
        if (!is_numeric($this->opacityValue->text())) {
            $this->opacityValue->setText((string) (int) round($this->opacityScale->value()));
            return;
        }

        $percent = max(0.0, min(100.0, (float) $this->opacityValue->text()));
        $this->opacityScale->setValue($percent);
        $this->applyProperties();
    }

    public function applyProperties(): void
    {
        if ($this->selectedId === null) {
            return;
        }

        $x = (int) $this->xEntry->text();
        $y = (int) $this->yEntry->text();

        if ($this->snapEnabled) {
            $x = $this->snap($x);
            $y = $this->snap($y);
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity !== null && ($entity['locked'] ?? false) === true) {
            $this->showMessage('Entité verrouillée', false);
            return;
        }

        $updated = $this->scene->update($this->selectedId, [
            'name' => $this->nameEntry->text(),
            'x' => $x,
            'y' => $y,
            'width' => (int) $this->entityWidthEntry->text(),
            'height' => (int) $this->entityHeightEntry->text(),
            'text' => $this->textEntry->text(),
            'texture' => $this->textureEntry->text(),
            'color' => $this->colorEntry->text(),
            'fontSize' => (int) $this->fontSizeEntry->text(),
            'opacity' => $this->opacityScale->value() / 100.0,
            'tileSize' => (int) $this->tileSizeEntry->text(),
            'tileColumns' => (int) $this->tileColumnsEntry->text(),
        ]);

        if ($updated === null) {
            return;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Propriétés appliquées', true);
    }

    public function applyTween(): void
    {
        if ($this->selectedId === null) {
            return;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null) {
            return;
        }

        if (($entity['locked'] ?? false) === true) {
            $this->showMessage('Entité verrouillée', false);
            return;
        }

        if (!$this->tweenEnabled->active()) {
            $tweens = $this->scene->tweens($this->selectedId);
            $updated = $tweens === []
                ? $this->scene->clearTween($this->selectedId)
                : $this->scene->removeTween(
                    $this->selectedId,
                    min($this->activeTweenIndex, count($tweens) - 1),
                );

            if ($updated === null) {
                return;
            }

            $this->activeTweenIndex = max(0, $this->activeTweenIndex - 1);
            $this->commitState();
            $this->renderScene();
            $this->selectEntity((string) $updated['id']);
            $this->showMessage('Animation retirée', true);

            return;
        }

        $changes = $this->tweenChanges($entity);

        if ($changes === null) {
            return;
        }

        $tweens = $this->scene->tweens($this->selectedId);
        $index = min(
            $this->activeTweenIndex,
            max(0, count($tweens) - 1),
        );

        if ($tweens === []) {
            $tweens[] = $changes;
            $index = 0;
        } else {
            $tweens[$index] = array_merge($tweens[$index], $changes);
        }

        $updated = $this->scene->setTweens($this->selectedId, $tweens);

        if ($updated === null) {
            return;
        }

        $this->activeTweenIndex = $index;
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Animation appliquée', true);
    }

    public function addTweenTrack(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null || ($entity['locked'] ?? false) === true) {
            $this->showMessage('Entité verrouillée', false);

            return false;
        }

        $updated = $this->scene->addTween($this->selectedId, [
            'property' => 'opacity',
            'from' => (float) ($entity['opacity'] ?? 1.0),
            'to' => 0.2,
            'duration' => 1.0,
        ]);

        if ($updated === null) {
            return false;
        }

        $this->activeTweenIndex = max(
            0,
            count($this->scene->tweens((string) $updated['id'])) - 1,
        );
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Piste ajoutée', true);

        return true;
    }

    public function duplicateTweenTrack(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);
        $tweens = $this->scene->tweens($this->selectedId);

        if ($entity === null
            || ($entity['locked'] ?? false) === true
            || !isset($tweens[$this->activeTweenIndex])
        ) {
            $this->showMessage('Aucune piste à dupliquer', false);

            return false;
        }

        $updated = $this->scene->addTween(
            $this->selectedId,
            $tweens[$this->activeTweenIndex],
        );

        if ($updated === null) {
            return false;
        }

        $this->activeTweenIndex = max(
            0,
            count($this->scene->tweens((string) $updated['id'])) - 1,
        );
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Piste dupliquée', true);

        return true;
    }

    public function removeTweenTrack(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null || ($entity['locked'] ?? false) === true) {
            $this->showMessage('Entité verrouillée', false);

            return false;
        }

        $updated = $this->scene->removeTween(
            $this->selectedId,
            $this->activeTweenIndex,
        );

        if ($updated === null) {
            $this->showMessage('Aucune piste à supprimer', false);

            return false;
        }

        $this->activeTweenIndex = max(0, $this->activeTweenIndex - 1);
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Piste supprimée', true);

        return true;
    }

    public function moveTweenTrack(int $delta): bool
    {
        if ($this->selectedId === null || $delta === 0) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);
        $tweens = $this->scene->tweens($this->selectedId);

        if ($entity === null
            || ($entity['locked'] ?? false) === true
            || !isset($tweens[$this->activeTweenIndex])
        ) {
            $this->showMessage('Aucune piste à déplacer', false);

            return false;
        }

        $target = $this->activeTweenIndex + $delta;

        if ($target < 0 || $target >= count($tweens)) {
            return false;
        }

        $updated = $this->scene->moveTween(
            $this->selectedId,
            $this->activeTweenIndex,
            $target,
        );

        if ($updated === null) {
            return false;
        }

        $this->activeTweenIndex = $target;
        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Piste déplacée', true);

        return true;
    }

    public function applyTimelineTrack(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);
        $tweens = $this->scene->tweens($this->selectedId);

        if ($entity === null
            || ($entity['locked'] ?? false) === true
            || !isset($tweens[$this->activeTweenIndex])
        ) {
            $this->showMessage('Aucune piste à ajuster', false);

            return false;
        }

        $current = $tweens[$this->activeTweenIndex];
        $delay = max(0.0, $this->tweenNumber(
            $this->timelineDelay,
            (float) ($current['delay'] ?? 0.0),
        ));
        $duration = max(0.05, $this->tweenNumber(
            $this->timelineDuration,
            (float) ($current['duration'] ?? 1.0),
        ));
        $tweens[$this->activeTweenIndex] = array_merge($current, [
            'delay' => $delay,
            'duration' => $duration,
        ]);
        $updated = $this->scene->setTweens($this->selectedId, $tweens);

        if ($updated === null) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Piste ajustée', true);

        return true;
    }

    public function setTimelineTiming(float $delay, float $duration): bool
    {
        $this->timelineDelay->setText((string) $delay);
        $this->timelineDuration->setText((string) $duration);

        return $this->applyTimelineTrack();
    }

    private function fillTimelineEditor(): void
    {
        if (!isset($this->timelineDelay)) {
            return;
        }

        $tween = $this->selectedId === null
            ? null
            : ($this->scene->tweens($this->selectedId)[$this->activeTweenIndex] ?? null);
        $enabled = $tween !== null;

        $this->timelineDelay->sensitive($enabled);
        $this->timelineDuration->sensitive($enabled);
        $this->timelineApplyButton->sensitive($enabled);

        if ($tween === null) {
            $this->timelineDelay->setText('');
            $this->timelineDuration->setText('');

            return;
        }

        $this->timelineDelay->setText((string) ($tween['delay'] ?? 0.0));
        $this->timelineDuration->setText((string) ($tween['duration'] ?? 1.0));
    }

    public function applyLogic(): bool
    {
        $speed = $this->scene->logic()['speed'];

        if (is_numeric($this->logicSpeed->text())) {
            $speed = (float) $this->logicSpeed->text();
        } else {
            $this->logicSpeed->setText((string) $speed);
        }

        $player = $this->logicPlayerIds[$this->logicPlayer->selectedIndex()] ?? '';

        return $this->setGameLogic([
            'enabled' => $this->logicEnabled->active(),
            'player' => $player,
            'speed' => $speed,
            'collide' => $this->logicCollide->active(),
        ]);
    }

    /** @param array<string, mixed> $changes */
    public function setGameLogic(array $changes): bool
    {
        $this->scene->setLogic($changes);
        $this->commitState();
        $this->renderScene();
        $this->showMessage('Logique de jeu appliquée', true);

        return true;
    }

    private function refreshLogicControls(): void
    {
        if (!isset($this->logicEnabled)) {
            return;
        }

        $logic = $this->scene->logic();
        $labels = ['Aucun'];
        $ids = [''];

        foreach ($this->scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            $labels[] = (string) $entity['name'];
            $ids[] = (string) $entity['id'];
        }

        $this->logicPlayerIds = $ids;
        $this->logicPlayer->setOptions($labels);
        $index = array_search((string) $logic['player'], $ids, true);
        $this->logicPlayer->setSelected($index === false ? 0 : (int) $index);
        $this->logicEnabled->setActive((bool) $logic['enabled']);
        $this->logicSpeed->setText((string) $logic['speed']);
        $this->logicCollide->setActive((bool) $logic['collide']);
        $this->updateLogicControls();
    }

    private function updateLogicControls(): void
    {
        if (!isset($this->logicEnabled)) {
            return;
        }

        $enabled = $this->logicEnabled->active();
        $this->logicPlayer->sensitive($enabled);
        $this->logicSpeed->sensitive($enabled);
        $this->logicCollide->sensitive($enabled);
    }

    public function applySpriteAnimation(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null
            || ($entity['locked'] ?? false) === true
            || $entity['type'] !== 'sprite'
        ) {
            $this->showMessage('Sélectionnez un sprite déverrouillé', false);

            return false;
        }

        $updated = $this->scene->setAnimation($this->selectedId, [
            'enabled' => $this->spriteAnimEnabled->active(),
            'frameWidth' => max(1, (int) $this->tweenNumber(
                $this->spriteFrameWidth,
                (float) ($entity['width'] ?? 64),
            )),
            'frameHeight' => max(1, (int) $this->tweenNumber(
                $this->spriteFrameHeight,
                (float) ($entity['height'] ?? 64),
            )),
            'frames' => max(1, (int) $this->tweenNumber($this->spriteFrames, 1.0)),
            'fps' => $this->tweenNumber($this->spriteFps, 8.0),
            'loop' => $this->spriteLoop->active(),
        ]);

        if ($updated === null) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);
        $this->showMessage('Animation de sprite appliquée', true);

        return true;
    }

    /** @param array<string, mixed> $changes */
    public function setSpriteAnimation(array $changes): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $updated = $this->scene->setAnimation($this->selectedId, $changes);

        if ($updated === null) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->selectEntity((string) $updated['id']);

        return true;
    }

    private function fillSpriteAnimationControls(): void
    {
        if (!isset($this->spriteAnimEnabled)) {
            return;
        }

        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);
        $animation = $entity === null ? null : ($entity['animation'] ?? null);
        $isSprite = $entity !== null && $entity['type'] === 'sprite';

        if (is_array($animation) && ($animation['enabled'] ?? false) === true) {
            $this->spriteAnimEnabled->setActive(true);
            $this->spriteFrameWidth->setText((string) ($animation['frameWidth'] ?? 64));
            $this->spriteFrameHeight->setText((string) ($animation['frameHeight'] ?? 64));
            $this->spriteFrames->setText((string) ($animation['frames'] ?? 1));
            $this->spriteFps->setText((string) ($animation['fps'] ?? 8.0));
            $this->spriteLoop->setActive((bool) ($animation['loop'] ?? true));
        } else {
            $this->spriteAnimEnabled->setActive(false);
            $this->spriteFrameWidth->setText((string) ($entity['width'] ?? 64));
            $this->spriteFrameHeight->setText((string) ($entity['height'] ?? 64));
            $this->spriteFrames->setText('1');
            $this->spriteFps->setText('8.0');
            $this->spriteLoop->setActive(true);
        }

        $this->spriteAnimEnabled->sensitive($isSprite);
        $this->updateSpriteAnimationControls();
    }

    private function updateSpriteAnimationControls(): void
    {
        if (!isset($this->spriteAnimEnabled)) {
            return;
        }

        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);
        $enabled = $entity !== null
            && $entity['type'] === 'sprite'
            && $this->spriteAnimEnabled->active();

        foreach ([
            $this->spriteFrameWidth,
            $this->spriteFrameHeight,
            $this->spriteFrames,
            $this->spriteFps,
            $this->spriteLoop,
        ] as $widget) {
            $widget->sensitive($enabled);
        }

        $this->spriteAnimApplyButton->sensitive(
            $entity !== null && $entity['type'] === 'sprite',
        );
    }

    public function applyTweenSelection(): bool
    {
        if ($this->selectedIds === []) {
            return false;
        }

        $applied = 0;

        if (!$this->tweenEnabled->active()) {
            foreach (array_keys($this->selectedIds) as $id) {
                $entity = $this->scene->entity($id);

                if ($entity === null || ($entity['locked'] ?? false) === true) {
                    continue;
                }

                if ($this->scene->clearTween($id) !== null) {
                    $applied++;
                }
            }
        } else {
            $changes = $this->tweenChanges(
                $this->selectedId === null
                    ? null
                    : $this->scene->entity($this->selectedId),
            );

            if ($changes === null) {
                return false;
            }

            foreach (array_keys($this->selectedIds) as $id) {
                $entity = $this->scene->entity($id);

                if ($entity === null || ($entity['locked'] ?? false) === true) {
                    continue;
                }

                if ($this->scene->setTween($id, $changes) !== null) {
                    $applied++;
                }
            }
        }

        if ($applied === 0) {
            $this->showMessage('Aucune animation appliquée', false);

            return false;
        }

        $selected = $this->selectedId;
        $this->commitState();
        $this->renderScene();

        if ($selected !== null) {
            $this->selectEntity($selected);
        }

        $this->showMessage(
            $applied . ' animation(s) appliquée(s) à la sélection',
            true,
        );

        return true;
    }

    /** @param null|array<string, mixed> $entity */
    /** @return null|array<string, mixed> */
    private function tweenChanges(?array $entity): ?array
    {
        if ($entity === null) {
            return null;
        }

        $property = $this->tweenOptionValue(
            $this->tweenProperty,
            self::TWEEN_PROPERTY_LABELS,
        );

        if ($property === 'color') {
            $fromValue = $this->tweenColor(
                $this->tweenFrom,
                (string) ($entity['color'] ?? '#ffffff'),
            );
            $toValue = $this->tweenColor($this->tweenTo, '#ffffff');
        } else {
            $fromValue = $this->tweenNumber($this->tweenFrom, 0.0);
            $toValue = $this->tweenNumber($this->tweenTo, 0.0);
        }

        return [
            'property' => $property,
            'from' => $fromValue,
            'to' => $toValue,
            'duration' => $this->tweenNumber($this->tweenDuration, 1.0),
            'delay' => $this->tweenNumber($this->tweenDelay, 0.0),
            'easing' => $this->tweenOptionValue(
                $this->tweenEasing,
                self::TWEEN_EASING_LABELS,
            ),
            'mode' => $this->tweenOptionValue(
                $this->tweenMode,
                self::TWEEN_MODE_LABELS,
            ),
        ];
    }

    /** @param array<string, string> $labels */
    private function tweenOptionValue(Select $select, array $labels): string
    {
        $keys = array_keys($labels);
        $index = $select->selectedIndex();

        return (string) ($keys[$index] ?? $keys[0]);
    }

    /** @param array<string, string> $labels */
    private function tweenOptionIndex(array $labels, string $value): int
    {
        $keys = array_keys($labels);
        $index = array_search($value, $keys, true);

        return $index === false ? 0 : (int) $index;
    }

    private function tweenNumber(Entry $entry, float $fallback): float
    {
        if (!is_numeric($entry->text())) {
            $entry->setText((string) $fallback);

            return $fallback;
        }

        return (float) $entry->text();
    }

    private function tweenColor(Entry $entry, string $fallback): string
    {
        $color = strtolower(trim($entry->text()));

        if (preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/', $color) !== 1) {
            $entry->setText($fallback);

            return $fallback;
        }

        return $color;
    }

    private function updateTweenControls(): void
    {
        if (!isset($this->tweenEnabled)) {
            return;
        }

        $enabled = $this->selectedId !== null && $this->tweenEnabled->active();

        foreach ([
            $this->tweenProperty,
            $this->tweenFrom,
            $this->tweenTo,
            $this->tweenDuration,
            $this->tweenDelay,
            $this->tweenEasing,
            $this->tweenMode,
        ] as $widget) {
            $widget->sensitive($enabled);
        }
    }

    private function updateTweenTrackControls(): void
    {
        if (!isset($this->tweenTrack)) {
            return;
        }

        $tweens = $this->selectedId === null
            ? []
            : $this->scene->tweens($this->selectedId);
        $hasTween = isset($tweens[$this->activeTweenIndex]);

        $this->tweenTrack->sensitive($tweens !== []);
        $this->tweenAddButton->sensitive($this->selectedId !== null);
        $this->tweenDuplicateButton->sensitive($hasTween);
        $this->tweenRemoveButton->sensitive($hasTween);
        $this->tweenUpButton->sensitive($hasTween && $this->activeTweenIndex > 0);
        $this->tweenDownButton->sensitive(
            $hasTween && $this->activeTweenIndex < count($tweens) - 1,
        );
    }

    private function advanceTweenPreview(): void
    {
        if (!$this->tweenPreviewPlaying) {
            return;
        }

        $now = Loop::now();
        $delta = ($now - $this->tweenPreviewLast) / 1000.0;
        $this->tweenPreviewLast = $now;

        if ($delta < 0.0) {
            $delta = 0.0;
        }

        if ($delta > 0.1) {
            $delta = 0.1;
        }

        $this->tweenPreviewTime += $delta;
        $this->patchTweenPreviewCss();
        $this->timelineScale->setValue(
            min(TimelineScale::MAX_SECONDS, $this->tweenPreviewTime),
        );
    }

    private function patchTweenPreviewCss(): void
    {
        $rules = '';

        foreach ($this->scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            $id = (string) $entity['id'];
            $tweens = $this->scene->tweens($id);

            if ($tweens === [] || !isset($this->items[$id])) {
                continue;
            }

            foreach ($tweens as $tween) {
                $evaluator = SceneTween::fromArray($tween);
                $value = $evaluator->valueAt($this->tweenPreviewTime);

                if ($evaluator->property() === 'opacity') {
                    $rules .= '.scene-entity-'
                        . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id)
                        . ' { opacity: ' . max(0.0, min(1.0, $value)) . '; }'
                        . "\n";

                    continue;
                }

                if ($evaluator->property() === 'color') {
                    $color = $evaluator->colorAt($this->tweenPreviewTime);
                    $rules .= '.scene-entity-'
                        . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id)
                        . ' { color: ' . $color . '; background-color: '
                        . $color . '; }' . "\n";

                    continue;
                }

                if ($evaluator->property() === 'rotation') {
                    $rules .= '.scene-entity-'
                        . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id)
                        . ' { transform: rotate(' . $value
                        . 'deg); transform-origin: center; }' . "\n";

                    continue;
                }

                if ($evaluator->property() === 'fontSize') {
                    $rules .= '.scene-entity-'
                        . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id)
                        . ' { font-size: '
                        . max(1, (int) round($value * $this->zoom))
                        . 'px; }' . "\n";

                    continue;
                }

                if ($evaluator->property() === 'width'
                    || $evaluator->property() === 'height'
                ) {
                    $widthValue = (float) $entity['width'];
                    $heightValue = (float) $entity['height'];

                    if ($evaluator->property() === 'width') {
                        $widthValue = $value;
                    } else {
                        $heightValue = $value;
                    }

                    $this->items[$id]['wrapper']->sizeRequest(
                        max(1, (int) round($widthValue * $this->zoom)),
                        max(1, (int) round($heightValue * $this->zoom)),
                    );

                    continue;
                }

                $x = (float) $entity['x'];
                $y = (float) $entity['y'];

                if ($evaluator->property() === 'x') {
                    $x = $value;
                }

                if ($evaluator->property() === 'y') {
                    $y = $value;
                }

                $this->canvas->move(
                    $this->items[$id]['wrapper'],
                    (int) round($x * $this->zoom),
                    (int) round($y * $this->zoom),
                );
            }
        }

        if ($this->previewCss === null) {
            $this->previewCss = RawCssProvider::new();
            $display = $this->window->raw()->getDisplay();

            if ($display !== null) {
                StyleContext::addProviderForDisplay(
                    $display,
                    $this->previewCss->handle(),
                    800,
                );
            }
        }

        $this->previewCss->loadFromString($rules);
    }

    public function applySceneSettings(): void
    {
        $this->scene->setSize(
            (int) $this->widthEntry->text(),
            (int) $this->heightEntry->text(),
        );
        $this->scene->setBackground($this->backgroundEntry->text());
        $this->commitState();
        $this->renderScene();
        $this->showMessage('Scène mise à jour', true);
    }

    public function createScene(string $name): bool
    {
        $name = trim($name);

        if ($name === '') {
            return false;
        }

        $this->scene = new SceneDocument($name);
        $this->selectedId = null;
        $this->history->reset($this->scene->toArray());
        $this->scenePath = '';
        $this->renderScene();
        $this->clearProperties();
        $this->showMessage('Nouvelle scène : ' . $name, true);

        return true;
    }

    public function loadScene(string $name): bool
    {
        foreach (SceneDocument::listScenes($this->root) as $candidate) {
            if ($candidate['name'] !== $name) {
                continue;
            }

            $this->scene = SceneDocument::open($candidate['path']);
            $this->scenePath = $candidate['path'];
            $this->selectedId = null;
            $this->history->reset($this->scene->toArray());
            $this->renderScene();
            $this->clearProperties();
            $this->refreshSceneList();
            $this->showMessage('Scène chargée : ' . $name, true);

            return true;
        }

        return false;
    }

    public function nextScene(): bool
    {
        return $this->navigateScene(1);
    }

    public function previousScene(): bool
    {
        return $this->navigateScene(-1);
    }

    private function navigateScene(int $delta): bool
    {
        $scenes = SceneDocument::listScenes($this->root);

        if ($scenes === []) {
            return false;
        }

        $index = 0;

        foreach ($scenes as $position => $candidate) {
            if ($candidate['path'] === $this->scenePath) {
                $index = $position;
                break;
            }
        }

        $target = max(0, min(count($scenes) - 1, $index + $delta));

        if ($target === $index) {
            return false;
        }

        $name = $scenes[$target]['name'];

        if (!$this->loadScene($name)) {
            return false;
        }

        if (isset($this->sceneButtons[$name])) {
            $button = $this->sceneButtons[$name];
            Loop::after(0, fn () => $button->grabFocus());
        }

        return true;
    }

    public function saveScene(): bool
    {
        $result = $this->scene->save($this->root);

        if (!$result['ok'] || $result['path'] === null) {
            $this->showMessage($result['message'], false);
            return false;
        }

        $this->scenePath = $result['path'];
        $this->dirty = false;
        $this->refreshSceneList();
        $this->showMessage('Scène enregistrée : ' . basename($result['path']), true);

        return true;
    }

    public function exportScene(): ?string
    {
        try {
            $result = (new SceneCompiler($this->root))->compile($this->scene);
        } catch (CompilerException $exception) {
            $this->showMessage($exception->getMessage(), false);
            return null;
        }

        $this->showMessage('Scène exportée : ' . basename($result['path']), true);

        if ($this->onExported !== null) {
            ($this->onExported)($result['path']);
        }

        return $result['path'];
    }

    public function paintMode(): bool
    {
        return $this->paintMode;
    }

    public function brushTile(): int
    {
        return $this->brushTile;
    }

    public function zoom(): float
    {
        return $this->zoom;
    }

    public function gridEnabled(): bool
    {
        return $this->showGrid;
    }

    public function snapEnabled(): bool
    {
        return $this->snapEnabled;
    }

    public function gridSize(): int
    {
        return $this->gridSize;
    }

    public function setSnapEnabled(bool $enabled): void
    {
        $this->snapEnabled = $enabled;

        if ($enabled && !$this->showGrid) {
            $this->setGridEnabled(true);
        }

        $this->snapButton
            ->label($enabled ? 'Magnétisme : ' . $this->gridSize . ' px' : 'Magnétisme : désactivé')
            ->removeCssClass('selected');

        if ($enabled) {
            $this->snapButton->cssClass('selected');
        }
    }

    public function setGridSize(int $size): void
    {
        $this->gridSize = max(4, min(64, $size));
        $this->setSnapEnabled($this->snapEnabled);
        $this->applyCss();
    }

    public function setZoom(float $zoom): void
    {
        $this->zoom = max(0.25, min(3.0, $zoom));
        $index = array_search($this->zoom, [0.5, 0.75, 1.0, 1.25, 1.5], true);

        if ($index !== false) {
            $this->zoomSelect->setSelected((int) $index);
        }

        $this->renderScene();
        $this->showMessage('Zoom : ' . round($this->zoom * 100) . ' %', true);
    }

    public function setGridEnabled(bool $enabled): void
    {
        $this->showGrid = $enabled;
        $this->gridButton
            ->label($enabled ? 'Grille : activée' : 'Grille : désactivée')
            ->removeCssClass('selected');

        if ($enabled) {
            $this->gridButton->cssClass('selected');
        }

        $this->applyCss();
    }

    public function setPaintMode(bool $enabled): void
    {
        if ($enabled) {
            $entity = $this->selectedId === null
                ? null
                : $this->scene->entity($this->selectedId);

            if ($entity === null || $entity['type'] !== 'tilemap') {
                $this->showMessage('Sélectionnez une tilemap pour peindre.', false);
                return;
            }
        }

        $this->paintMode = $enabled;
        $this->updatePaintPanel();
        $this->showMessage(
            $enabled ? 'Peinture activée · tuile ' . $this->brushTile : 'Peinture désactivée',
            true,
        );
    }

    public function setBrush(int $tile): void
    {
        $this->brushTile = max(0, min(15, $tile));

        foreach ($this->paletteButtons as $value => $button) {
            $button->removeCssClass('selected');

            if ($value === $this->brushTile) {
                $button->cssClass('selected');
            }
        }

        $this->updatePaintPanel();
    }

    public function paintTile(int $column, int $row, int $tile): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null || $entity['type'] !== 'tilemap') {
            return false;
        }

        if (($entity['locked'] ?? false) === true) {
            $this->showMessage('Tilemap verrouillée', false);
            return false;
        }

        $layer = $this->activeLayer();

        if ($layer === null) {
            return false;
        }

        if (($layer['locked'] ?? false) === true) {
            $this->showMessage('Calque verrouillé', false);
            return false;
        }

        if (!$this->scene->setTile($this->selectedId, $column, $row, $tile, $layer['id'])) {
            return false;
        }

        $this->paintCellVisual($this->selectedId, $column, $row, $tile, $layer['id']);
        $this->commitState();
        $this->showMessage(
            'Tuile ' . $tile . ' peinte en (' . $column . ', ' . $row . ')',
            true,
        );

        return true;
    }

    public function fillSelectedTile(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $entity = $this->scene->entity($this->selectedId);

        if ($entity === null || $entity['type'] !== 'tilemap') {
            return false;
        }

        if (($entity['locked'] ?? false) === true) {
            $this->showMessage('Tilemap verrouillée', false);
            return false;
        }

        $layer = $this->activeLayer();

        if ($layer === null) {
            return false;
        }

        if (($layer['locked'] ?? false) === true) {
            $this->showMessage('Calque verrouillé', false);
            return false;
        }

        if (!$this->scene->fillTile($this->selectedId, $this->brushTile, $layer['id'])) {
            return false;
        }

        foreach ((array) $layer['rows'] as $row => $line) {
            for ($column = 0; $column < strlen((string) $line); $column++) {
                $this->paintCellVisual(
                    $this->selectedId,
                    $column,
                    (int) $row,
                    $this->brushTile,
                    $layer['id'],
                );
            }
        }

        $this->commitState();
        $this->showMessage('Tilemap remplie avec la tuile ' . $this->brushTile, true);

        return true;
    }

    private function activeLayer(): ?array
    {
        if ($this->selectedId === null) {
            return null;
        }

        $layers = $this->scene->layers($this->selectedId);

        foreach ($layers as $layer) {
            if ($layer['id'] === $this->activeLayerId) {
                return $layer;
            }
        }

        return $layers[0] ?? null;
    }

    private function selectLayerByIndex(int $index): void
    {
        $this->activeLayerId = $this->layerChoices[$index] ?? null;
        $this->refreshLayerControls();
    }

    public function addTileLayer(): bool
    {
        if ($this->selectedId === null) {
            return false;
        }

        $layer = $this->scene->addLayer($this->selectedId);

        if ($layer === null) {
            return false;
        }

        $this->activeLayerId = $layer['id'];
        $this->commitState();
        $this->renderScene();
        $this->showMessage('Calque ajouté : ' . $layer['name'], true);

        return true;
    }

    public function duplicateTileLayer(): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        $copy = $this->scene->duplicateLayer($this->selectedId, $layer['id']);

        if ($copy === null) {
            return false;
        }

        $this->activeLayerId = $copy['id'];
        $this->commitState();
        $this->renderScene();
        $this->showMessage('Calque dupliqué', true);

        return true;
    }

    public function removeTileLayer(): bool
    {
        if ($this->selectedId === null || $this->activeLayerId === null) {
            return false;
        }

        if (!$this->scene->removeLayer($this->selectedId, $this->activeLayerId)) {
            return false;
        }

        $layers = $this->scene->layers($this->selectedId);
        $this->activeLayerId = $layers[0]['id'] ?? null;
        $this->commitState();
        $this->renderScene();
        $this->showMessage('Calque supprimé', true);

        return true;
    }

    public function renameTileLayer(): bool
    {
        return $this->renameActiveLayer($this->layerNameEntry->text());
    }

    public function renameActiveLayer(string $name): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        if (!$this->scene->renameLayer($this->selectedId, $layer['id'], $name)) {
            return false;
        }

        $this->commitState();
        $this->refreshLayerControls();
        $this->showMessage('Calque renommé', true);

        return true;
    }

    public function setActiveLayerOpacity(float $opacity): bool
    {
        $this->layerOpacityScale->setValue($opacity * 100.0);
        $this->layerOpacityValue->setText((string) (int) round($opacity * 100.0));
        return $this->applyLayerOpacity();
    }

    public function applyLayerOpacityValue(): bool
    {
        if (!is_numeric($this->layerOpacityValue->text())) {
            $this->layerOpacityValue->setText(
                (string) (int) round($this->layerOpacityScale->value()),
            );
            return false;
        }

        $percent = max(0.0, min(100.0, (float) $this->layerOpacityValue->text()));
        $this->layerOpacityScale->setValue($percent);

        return $this->applyLayerOpacity();
    }

    public function applyLayerOpacity(): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        if (!$this->scene->setLayerOpacity(
            $this->selectedId,
            $layer['id'],
            $this->layerOpacityScale->value() / 100.0,
        )) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->showMessage('Opacité du calque mise à jour', true);

        return true;
    }

    public function raiseTileLayer(): bool
    {
        return $this->moveTileLayer(1, 'Calque monté');
    }

    public function lowerTileLayer(): bool
    {
        return $this->moveTileLayer(-1, 'Calque descendu');
    }

    private function moveTileLayer(int $direction, string $message): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        $changed = $direction > 0
            ? $this->scene->raiseLayer($this->selectedId, $layer['id'])
            : $this->scene->lowerLayer($this->selectedId, $layer['id']);

        if (!$changed) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->showMessage($message, true);

        return true;
    }

    public function toggleTileLayerVisibility(): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        $visible = ($layer['visible'] ?? true) !== false;

        if (!$this->scene->setLayerVisible($this->selectedId, $layer['id'], !$visible)) {
            return false;
        }

        $this->commitState();
        $this->renderScene();
        $this->showMessage($visible ? 'Calque masqué' : 'Calque visible', true);

        return true;
    }

    public function toggleTileLayerLock(): bool
    {
        $layer = $this->activeLayer();

        if ($layer === null || $this->selectedId === null) {
            return false;
        }

        $locked = ($layer['locked'] ?? false) === true;

        if (!$this->scene->setLayerLocked($this->selectedId, $layer['id'], !$locked)) {
            return false;
        }

        $this->commitState();
        $this->refreshLayerControls();
        $this->showMessage($locked ? 'Calque déverrouillé' : 'Calque verrouillé', true);

        return true;
    }

    private function refreshLayerControls(): void
    {
        if ($this->layerControlsUpdating
            || !isset(
                $this->layerSelect,
                $this->addLayerButton,
                $this->duplicateLayerButton,
                $this->removeLayerButton,
            )
        ) {
            return;
        }

        $this->layerControlsUpdating = true;

        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);
        $isTilemap = $entity !== null && $entity['type'] === 'tilemap';
        $this->layerSelect->sensitive($isTilemap);
        $this->addLayerButton->sensitive($isTilemap);
        $this->removeLayerButton->sensitive($isTilemap);
        $this->duplicateLayerButton->sensitive($isTilemap);
        $this->layerVisibleButton->sensitive($isTilemap);
        $this->layerLockButton->sensitive($isTilemap);
        $this->layerNameEntry->sensitive($isTilemap);
        $this->layerOpacityScale->sensitive($isTilemap);
        $this->layerOpacityValue->sensitive($isTilemap);
        $this->layerUpButton->sensitive($isTilemap);
        $this->layerDownButton->sensitive($isTilemap);
        $this->layerRenameButton->sensitive($isTilemap);

        if (!$isTilemap) {
            $this->activeLayerId = null;
            $this->layerChoices = [];
            $this->layerControlsUpdating = false;
            return;
        }

        $layers = $this->scene->layers($this->selectedId);
        $this->layerChoices = array_column($layers, 'id');
        $names = array_column($layers, 'name');

        if (!in_array($this->activeLayerId, $this->layerChoices, true)) {
            $this->activeLayerId = $this->layerChoices[0] ?? null;
        }

        $index = array_search($this->activeLayerId, $this->layerChoices, true);
        $this->layerSelect->setOptions($names)->setSelected($index === false ? 0 : (int) $index);
        $this->removeLayerButton->sensitive(count($layers) > 1);

        $layer = $this->activeLayer();

        if ($layer === null) {
            $this->layerControlsUpdating = false;
            return;
        }

        $this->layerNameEntry->setText((string) $layer['name']);
        $opacity = max(0.0, min(1.0, (float) ($layer['opacity'] ?? 1.0)));
        $this->layerOpacityScale->setValue($opacity * 100.0);
        $this->layerOpacityValue->setText((string) (int) round($opacity * 100.0));
        $position = array_search($layer['id'], $this->layerChoices, true);
        $this->layerUpButton->sensitive(
            $position !== false && $position < count($this->layerChoices) - 1,
        );
        $this->layerDownButton->sensitive($position !== false && $position > 0);
        $this->layerVisibleButton->tooltip(
            ($layer['visible'] ?? true) ? 'Calque visible' : 'Calque masqué',
        );
        $this->layerLockButton->tooltip(
            ($layer['locked'] ?? false) ? 'Calque verrouillé' : 'Calque déverrouillé',
        );
        $this->layerControlsUpdating = false;
    }

    private function updatePaintPanel(): void
    {
        if (!isset($this->paintButton, $this->fillButton, $this->palette)) {
            return;
        }

        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);
        $isTilemap = $entity !== null && $entity['type'] === 'tilemap';

        $this->paintButton->sensitive($isTilemap);
        $this->fillButton->sensitive($isTilemap);

        foreach ($this->paletteButtons as $button) {
            $button->sensitive($isTilemap);
        }

        if (!$isTilemap) {
            $this->paintMode = false;
        }

        $this->paintButton->label(
            $this->paintMode
                ? 'Peindre : activé · tuile ' . $this->brushTile
                : 'Peindre : désactivé',
        );
        $this->refreshLayerControls();
    }

    private function paintCellVisual(
        string $id,
        int $column,
        int $row,
        int $tile,
        string $layerId,
    ): void {
        $key = $id . ':' . $layerId . ':' . $row . ':' . $column;

        if (!isset($this->tileCells[$key])) {
            return;
        }

        $cell = $this->tileCells[$key];
        $entity = $this->scene->entity($id);
        $texture = $entity === null ? '' : (string) $entity['texture'];
        $texturePath = $texture === ''
            ? null
            : ($this->root . '/' . ltrim($texture, '/'));

        if ($texturePath !== null && !is_file($texturePath)) {
            $texturePath = null;
        }

        for ($value = 0; $value <= 9; $value++) {
            $cell['box']->removeCssClass('scene-tile-' . $value);
        }

        $cell['box']->cssClass('scene-tile-' . $tile);

        if ($texturePath !== null && $entity !== null) {
            if ($cell['image'] !== null) {
                $cell['box']->remove($cell['image']);
            }

            $tileSize = max(1, (int) $entity['tileSize']);
            $columns = max(1, (int) $entity['tileColumns']);
            $sourceX = ($tile % $columns) * $tileSize;
            $sourceY = intdiv($tile, $columns) * $tileSize;
            $display = max(4, min(96, (int) round($tileSize * $this->zoom)));
            $image = new TileImage(
                $texturePath,
                $sourceX,
                $sourceY,
                $tileSize,
                $tileSize,
                $display,
            );
            $cell['box']->append($image);
            $this->tileCells[$key]['image'] = $image;
            $this->tileCells[$key]['label'] = null;

            return;
        }

        if ($cell['label'] !== null) {
            $cell['label']->text((string) $tile);
        }
    }

    // --- Construction de l’interface --------------------------------------

    private function build(): void
    {
        $left = $this->scenePanel();
        $right = (new ScrolledWindow($this->propertiesPanel()))->expand(false, true);
        $right->raw()->setSizeRequest(300, -1);

        $root = (new Box(Orientation::HORIZONTAL, 0))->expand();
        $root->append($left, $this->canvasArea(), $right);

        $this->window->content($root);
        $this->undoButton = (new IconButton('edit-undo-symbolic', 'Annuler (Ctrl+Z)'))
            ->onClicked(fn () => $this->undo());
        $this->redoButton = (new IconButton('edit-redo-symbolic', 'Rétablir (Ctrl+Maj+Z)'))
            ->onClicked(fn () => $this->redo());

        $this->window->headerEnd(
            $this->undoButton,
            $this->redoButton,
            $this->iconButton('Exporter en PHP', 'document-save-as-symbolic')
                ->cssClass('suggested-action')
                ->onClicked(fn () => $this->exportScene()),
            $this->iconButton('Enregistrer', 'document-save-symbolic')
                ->onClicked(fn () => $this->saveScene()),
        );
    }

    private function scenePanel(): Box
    {
        $panel = (new Box(Orientation::VERTICAL, 4))
            ->cssClass('scene-panel')
            ->expand(false, true);
        $panel->raw()->setSizeRequest(220, -1);

        $panel->append(
            (new SectionLabel('SCÈNES', 'view-list-symbolic')),
        );

        $this->sceneList = new Box(Orientation::VERTICAL, 2);
        $panel->append((new ScrolledWindow($this->sceneList))->sizeRequest(200, 130));

        $this->sceneNameEntry = (new Entry('Nom de la scène…'))
            ->onActivate(fn () => $this->createScene($this->sceneNameEntry->text()));
        $this->sceneNameEntry->raw()->setSizeRequest(198, -1);

        $panel->append(
            $this->sceneNameEntry,
            $this->iconButton('Nouvelle scène', 'list-add-symbolic')
                ->onClicked(fn () => $this->createScene($this->sceneNameEntry->text())),
            (new SectionLabel('AJOUTER', 'list-add-symbolic')),
            $this->paletteButton('Sprite', 'sprite', 'image-x-generic-symbolic'),
            $this->paletteButton('Rectangle', 'rect', 'view-grid-symbolic'),
            $this->paletteButton('Texte', 'text', 'format-text-plaintext-symbolic'),
            $this->paletteButton('Tilemap', 'tilemap', 'view-paged-symbolic'),
            (new Label(
                'Cliquez pour sélectionner. Flèches : déplacer (Maj ×10), '
                . 'Ctrl+D : dupliquer, Suppr : supprimer.',
            ))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0),
        );

        return $panel;
    }

    private function paletteButton(string $label, string $type, string $icon): Button
    {
        return $this->iconButton($label, $icon)
            ->cssClass('scene-palette-button')
            ->tooltip('Cliquer pour ajouter ' . $label)
            ->onClicked(fn () => $this->addEntity($type));
    }

    private function iconButton(string $label, string $icon): Button
    {
        $content = (new Box(Orientation::HORIZONTAL, 7))->append(
            (new Icon($icon, 17))->cssClass('scene-action-icon'),
            (new Label($label))->xalign(0.0),
        );

        return (new Button(''))
            ->cssClass('scene-action-button')
            ->child($content);
    }

    private function canvasArea(): Box
    {
        $this->canvas = (new Fixed($this->scene->width(), $this->scene->height()))
            ->cssClass('scene-canvas')
            ->align(1);
        $this->canvas->raw()->setFocusable(true);

        $keys = RawEventControllerKey::new();
        $keys->onKeyPressed(
            fn ($controller, int $keyval, int $keycode, int $state): bool => $this->onCanvasKey($keyval, $state),
        );
        $this->canvas->raw()->addController($keys);
        $this->controllers[] = $keys;

        $this->sceneTitle = (new Label($this->scene->name()))
            ->cssClass('scene-hint');

        $this->widthEntry = (new Entry('Largeur', (string) $this->scene->width()))
            ->cssClass('scene-field');
        $this->heightEntry = (new Entry('Hauteur', (string) $this->scene->height()))
            ->cssClass('scene-field');
        $this->backgroundEntry = (new Entry('Fond', $this->scene->background()))
            ->cssClass('scene-field');

        $this->zoomSelect = (new Select(
            ['50 %', '75 %', '100 %', '125 %', '150 %'],
            2,
        ))
            ->sizeRequest(92, -1)
            ->onChanged(function (Select $select): void {
                $zooms = [0.5, 0.75, 1.0, 1.25, 1.5];
                $this->setZoom($zooms[$select->selectedIndex()] ?? 1.0);
            });
        $this->gridButton = (new Button('Grille : désactivée'))
            ->cssClass('scene-grid-toggle')
            ->onClicked(fn () => $this->setGridEnabled(!$this->showGrid));
        $this->snapButton = (new Button('Magnétisme : désactivé'))
            ->cssClass('scene-grid-toggle')
            ->onClicked(fn () => $this->setSnapEnabled(!$this->snapEnabled));
        $this->multiButton = (new Button('Multi : désactivé'))
            ->cssClass('scene-grid-toggle')
            ->onClicked(fn () => $this->setMultiSelect(!$this->multiSelect));

        $bar = (new Box(Orientation::HORIZONTAL, 6))
            ->append(
                $this->sceneTitle,
                $this->widthEntry,
                (new Label('×'))->cssClass('scene-hint'),
                $this->heightEntry,
                $this->backgroundEntry,
                $this->zoomSelect,
                $this->gridButton,
                $this->snapButton,
                $this->multiButton,
                (new Button('Appliquer'))
                    ->onClicked(fn () => $this->applySceneSettings()),
            )
            ->margin(8);

        $holder = (new Box(Orientation::VERTICAL, 0))
            ->append(
                $bar,
                (new ScrolledWindow($this->canvas))
                    ->expand()
                    ->margin(12),
            )
            ->expand();

        return $holder;
    }

    private function propertiesPanel(): Box
    {
        $this->properties = new Box(Orientation::VERTICAL, 4);
        $this->entityList = new Box(Orientation::VERTICAL, 2);

        $this->nameEntry = new Entry('Nom');
        $this->xEntry = new Entry('X');
        $this->yEntry = new Entry('Y');
        $this->entityWidthEntry = new Entry('Largeur');
        $this->entityHeightEntry = new Entry('Hauteur');
        $this->textEntry = new Entry('Texte');
        $this->textureEntry = new Entry('assets/…');
        $this->colorEntry = new Entry('#3ddc97');
        $this->fontSizeEntry = new Entry('18');
        $this->opacityValue = (new Entry('100', '100'))
            ->sizeRequest(54, -1)
            ->onActivate(fn () => $this->applyOpacityValue());
        $this->opacityScale = (new OpacityScale(100.0))
            ->onChanged(function (float $value): void {
                $this->opacityValue->setText((string) (int) round($value));

                if ($this->opacityTimer !== null) {
                    Loop::cancelTimer($this->opacityTimer);
                }

                $this->opacityTimer = Loop::after(200, function (): void {
                    $this->opacityTimer = null;
                    $this->applyProperties();
                });
            });
        $this->tileSizeEntry = new Entry('32');
        $this->tileColumnsEntry = new Entry('2');
        $this->tweenEnabled = (new Checkbox('Activer une animation'))
            ->onChanged(fn () => $this->updateTweenControls());
        $this->tweenProperty = new Select(array_values(self::TWEEN_PROPERTY_LABELS));
        $this->tweenFrom = new Entry('1.0');
        $this->tweenTo = new Entry('0.2');
        $this->tweenDuration = new Entry('1.0');
        $this->tweenDelay = new Entry('0.0');
        $this->tweenEasing = new Select(array_values(self::TWEEN_EASING_LABELS));
        $this->tweenMode = new Select(array_values(self::TWEEN_MODE_LABELS));
        $this->tweenTrack = (new Select(['Piste 1']))
            ->onChanged(function (Select $select): void {
                if ($this->tweenTrackUpdating) {
                    return;
                }

                $this->activeTweenIndex = $select->selectedIndex();
                $this->fillProperties();
            });
        $this->tweenAddButton = (new IconButton(
            'list-add-symbolic',
            'Ajouter une piste',
        ))->onClicked(fn () => $this->addTweenTrack());
        $this->tweenDuplicateButton = (new IconButton(
            'edit-copy-symbolic',
            'Dupliquer la piste',
        ))->onClicked(fn () => $this->duplicateTweenTrack());
        $this->tweenRemoveButton = (new IconButton(
            'list-remove-symbolic',
            'Supprimer la piste',
        ))->onClicked(fn () => $this->removeTweenTrack());
        $this->tweenUpButton = (new IconButton(
            'go-up-symbolic',
            'Monter la piste',
        ))->onClicked(fn () => $this->moveTweenTrack(-1));
        $this->tweenDownButton = (new IconButton(
            'go-down-symbolic',
            'Descendre la piste',
        ))->onClicked(fn () => $this->moveTweenTrack(1));
        $this->tweenApplyButton = $this
            ->iconButton('Appliquer l’animation', 'media-playback-start-symbolic')
            ->onClicked(fn () => $this->applyTween());
        $this->tweenPreviewButton = $this
            ->iconButton('Lire l’aperçu', 'media-playback-start-symbolic')
            ->onClicked(fn () => $this->toggleTweenPreview());
        $this->tweenSelectionButton = $this
            ->iconButton('Appliquer à la sélection', 'edit-select-all-symbolic')
            ->onClicked(fn () => $this->applyTweenSelection());
        $this->timelineScale = (new TimelineScale())
            ->onChanged(fn (float $value) => $this->scrubTimeline($value));
        $this->timelineHint = (new Label('Aucune animation'))
            ->cssClass('scene-hint')
            ->xalign(0.0);
        $this->timelineList = new Box(Orientation::VERTICAL, 2);
        $this->timelineDelay = (new Entry('0.0'))->sizeRequest(60, -1);
        $this->timelineDuration = (new Entry('1.0'))->sizeRequest(60, -1);
        $this->timelineApplyButton = $this
            ->iconButton('Ajuster la piste', 'emblem-ok-symbolic')
            ->onClicked(fn () => $this->applyTimelineTrack());
        $this->timelineZoom = (new Select(['5 s', '15 s', '60 s'], 2))
            ->onChanged(function (Select $select): void {
                $spans = [5.0, 15.0, 60.0];
                $span = $spans[$select->selectedIndex()] ?? 60.0;
                $this->timelineScale->setSpan($span);
                $this->timelineScale->setValue(
                    min($this->timelineScale->value(), $span),
                );
            });
        $this->logicEnabled = (new Checkbox('Activer la logique de jeu'))
            ->onChanged(fn () => $this->updateLogicControls());
        $this->logicPlayer = new Select(['Aucun']);
        $this->logicSpeed = (new Entry('180'))->sizeRequest(70, -1);
        $this->logicCollide = new Checkbox('Collisions AABB', true);
        $this->logicApplyButton = $this
            ->iconButton('Appliquer la logique', 'applications-games-symbolic')
            ->onClicked(fn () => $this->applyLogic());
        $this->spriteAnimEnabled = (new Checkbox('Animer le sprite'))
            ->onChanged(fn () => $this->updateSpriteAnimationControls());
        $this->spriteFrameWidth = (new Entry('64'))->sizeRequest(54, -1);
        $this->spriteFrameHeight = (new Entry('64'))->sizeRequest(54, -1);
        $this->spriteFrames = (new Entry('1'))->sizeRequest(54, -1);
        $this->spriteFps = (new Entry('8'))->sizeRequest(54, -1);
        $this->spriteLoop = new Checkbox('Boucler', true);
        $this->spriteAnimApplyButton = $this
            ->iconButton('Appliquer l’animation de sprite', 'media-playback-start-symbolic')
            ->onClicked(fn () => $this->applySpriteAnimation());
        $this->paintButton = (new Button('Peindre : désactivé'))
            ->onClicked(fn () => $this->setPaintMode(!$this->paintMode));
        $this->fillButton = (new Button('Remplir avec la tuile'))
            ->onClicked(fn () => $this->fillSelectedTile());
        $this->palette = new Box(Orientation::VERTICAL, 4);
        $this->refreshPalette();
        $this->layerSelect = (new Select(['Calque 1']))
            ->onChanged(fn (Select $select) => $this->selectLayerByIndex($select->selectedIndex()));
        $this->addLayerButton = (new IconButton('list-add-symbolic', 'Ajouter un calque'))
            ->onClicked(fn () => $this->addTileLayer());
        $this->removeLayerButton = (new IconButton('list-remove-symbolic', 'Supprimer le calque'))
            ->onClicked(fn () => $this->removeTileLayer());
        $this->duplicateLayerButton = (new IconButton('edit-copy-symbolic', 'Dupliquer le calque'))
            ->onClicked(fn () => $this->duplicateTileLayer());
        $this->layerVisibleButton = (new IconButton('view-reveal-symbolic', 'Visibilité du calque'))
            ->onClicked(fn () => $this->toggleTileLayerVisibility());
        $this->layerLockButton = (new IconButton('changes-allow-symbolic', 'Verrou du calque'))
            ->onClicked(fn () => $this->toggleTileLayerLock());
        $this->layerNameEntry = (new Entry('Nom du calque…'))
            ->onActivate(fn () => $this->renameTileLayer());
        $this->layerOpacityValue = (new Entry('100', '100'))
            ->sizeRequest(54, -1)
            ->onActivate(fn () => $this->applyLayerOpacityValue());
        $this->layerOpacityScale = (new OpacityScale(100.0))
            ->onChanged(function (float $value): void {
                if ($this->layerControlsUpdating) {
                    return;
                }

                $this->layerOpacityValue->setText((string) (int) round($value));

                if ($this->layerOpacityTimer !== null) {
                    Loop::cancelTimer($this->layerOpacityTimer);
                }

                $this->layerOpacityTimer = Loop::after(150, function (): void {
                    $this->layerOpacityTimer = null;
                    $this->applyLayerOpacity();
                });
            });
        $this->layerUpButton = (new IconButton('go-up-symbolic', 'Monter le calque'))
            ->onClicked(fn () => $this->raiseTileLayer());
        $this->layerDownButton = (new IconButton('go-down-symbolic', 'Descendre le calque'))
            ->onClicked(fn () => $this->lowerTileLayer());
        $this->layerRenameButton = (new IconButton('document-edit-symbolic', 'Renommer le calque'))
            ->onClicked(fn () => $this->renameTileLayer());

        $this->applyButton = $this->iconButton(
            'Appliquer les propriétés',
            'emblem-ok-symbolic',
        )->onClicked(fn () => $this->applyProperties());
        $this->duplicateButton = $this->iconButton('Dupliquer', 'edit-copy-symbolic')
            ->onClicked(fn () => $this->duplicateSelection());
        $this->deleteButton = $this->iconButton('Supprimer', 'edit-delete-symbolic')
            ->onClicked(fn () => $this->deleteSelection());
        $this->raiseButton = $this->iconButton('Devant', 'go-up-symbolic')
            ->onClicked(fn () => $this->raiseSelection());
        $this->lowerButton = $this->iconButton('Derrière', 'go-down-symbolic')
            ->onClicked(fn () => $this->lowerSelection());
        $this->frontButton = $this->iconButton('Premier plan', 'go-top-symbolic')
            ->onClicked(fn () => $this->bringSelectionToFront());
        $this->backButton = $this->iconButton('Arrière-plan', 'go-bottom-symbolic')
            ->onClicked(fn () => $this->sendSelectionToBack());
        $this->visibleButton = $this->iconButton('Visible', 'view-reveal-symbolic')
            ->onClicked(fn () => $this->toggleVisibility());
        $this->lockButton = $this->iconButton('Déverrouillé', 'changes-allow-symbolic')
            ->onClicked(fn () => $this->toggleLock());
        $this->distributeButtons = [
            'x' => $this->distributeButton('x', 'object-flip-horizontal-symbolic', 'Distribuer horizontalement'),
            'y' => $this->distributeButton('y', 'object-flip-vertical-symbolic', 'Distribuer verticalement'),
        ];
        $this->alignButtons = [
            'left' => $this->alignButton('left', 'format-justify-left-symbolic', 'Aligner à gauche'),
            'hcenter' => $this->alignButton('hcenter', 'format-justify-center-symbolic', 'Centrer horizontalement'),
            'right' => $this->alignButton('right', 'format-justify-right-symbolic', 'Aligner à droite'),
            'top' => $this->alignButton('top', 'go-top-symbolic', 'Aligner en haut'),
            'vcenter' => $this->alignButton('vcenter', 'format-justify-fill-symbolic', 'Centrer verticalement'),
            'bottom' => $this->alignButton('bottom', 'go-bottom-symbolic', 'Aligner en bas'),
        ];

        $this->status = (new Label('Prêt'))->cssClass('scene-hint')->wrap(true)->xalign(0.0);

        $this->properties->append(
            (new SectionLabel('ENTITÉS', 'view-grid-symbolic')),
            (new ScrolledWindow($this->entityList))->sizeRequest(280, 130),
            (new SectionLabel('CALQUES', 'view-list-symbolic')),
            $this->pair($this->raiseButton, $this->lowerButton),
            $this->pair($this->frontButton, $this->backButton),
            $this->pair($this->visibleButton, $this->lockButton),
            (new Box(Orientation::HORIZONTAL, 4))->append(
                (new IconButton('view-list-symbolic', 'Dupliquer en ligne (×3)'))
                    ->onClicked(fn () => $this->duplicateInLine(3, 32, 0)),
                (new IconButton('view-grid-symbolic', 'Dupliquer en colonne (×3)'))
                    ->onClicked(fn () => $this->duplicateInLine(3, 0, 32)),
            ),
            (new SectionLabel('ALIGNEMENT', 'format-justify-left-symbolic')),
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->alignButtons['left'],
                $this->alignButtons['hcenter'],
                $this->alignButtons['right'],
            ),
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->alignButtons['top'],
                $this->alignButtons['vcenter'],
                $this->alignButtons['bottom'],
            ),
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->distributeButtons['x'],
                $this->distributeButtons['y'],
            ),
            (new SectionLabel('PROPRIÉTÉS', 'document-properties-symbolic')),
            $this->field('Nom', $this->nameEntry),
            $this->pair($this->field('X', $this->xEntry), $this->field('Y', $this->yEntry)),
            $this->pair(
                $this->field('Largeur', $this->entityWidthEntry),
                $this->field('Hauteur', $this->entityHeightEntry),
            ),
            $this->field('Texte', $this->textEntry),
            $this->field('Texture', $this->textureEntry),
            $this->pair($this->field('Couleur', $this->colorEntry), $this->field('Police', $this->fontSizeEntry)),
            (new Box(Orientation::VERTICAL, 2))->append(
                (new Label('Opacité'))->cssClass('scene-hint')->xalign(0.0),
                (new Box(Orientation::HORIZONTAL, 6))->append(
                    $this->opacityScale,
                    $this->opacityValue,
                    (new Label('%'))->cssClass('scene-hint'),
                ),
            ),
            $this->pair($this->field('Tuile', $this->tileSizeEntry), $this->field('Colonnes', $this->tileColumnsEntry)),
            (new SectionLabel('ANIMATION', 'media-playback-start-symbolic')),
            $this->tweenEnabled,
            $this->field('Piste', $this->tweenTrack),
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->tweenAddButton,
                $this->tweenDuplicateButton,
                $this->tweenRemoveButton,
                $this->tweenUpButton,
                $this->tweenDownButton,
            ),
            $this->field('Propriété', $this->tweenProperty),
            $this->pair(
                $this->field('Départ', $this->tweenFrom),
                $this->field('Arrivée', $this->tweenTo),
            ),
            $this->pair(
                $this->field('Durée (s)', $this->tweenDuration),
                $this->field('Délai (s)', $this->tweenDelay),
            ),
            $this->pair(
                $this->field('Courbe', $this->tweenEasing),
                $this->field('Mode', $this->tweenMode),
            ),
            $this->pair($this->tweenApplyButton, $this->tweenPreviewButton),
            $this->tweenSelectionButton,
            (new SectionLabel('SPRITE ANIMÉ', 'media-playback-start-symbolic')),
            $this->spriteAnimEnabled,
            $this->pair(
                $this->field('Frame L', $this->spriteFrameWidth),
                $this->field('Frame H', $this->spriteFrameHeight),
            ),
            $this->pair(
                $this->field('Frames', $this->spriteFrames),
                $this->field('FPS', $this->spriteFps),
            ),
            $this->spriteLoop,
            $this->spriteAnimApplyButton,
            (new SectionLabel('TIMELINE', 'media-playback-start-symbolic')),
            $this->timelineScale,
            $this->field('Fenêtre', $this->timelineZoom),
            $this->timelineHint,
            (new ScrolledWindow($this->timelineList))->sizeRequest(280, 92),
            $this->pair(
                $this->field('Début (s)', $this->timelineDelay),
                $this->field('Durée (s)', $this->timelineDuration),
            ),
            $this->timelineApplyButton,
            (new SectionLabel('JEU', 'applications-games-symbolic')),
            $this->logicEnabled,
            $this->field('Joueur', $this->logicPlayer),
            $this->field('Vitesse (px/s)', $this->logicSpeed),
            $this->logicCollide,
            $this->logicApplyButton,
            (new SectionLabel('CALQUES TILEMAP', 'view-paged-symbolic')),
            $this->layerSelect,
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->addLayerButton,
                $this->duplicateLayerButton,
                $this->removeLayerButton,
                $this->layerVisibleButton,
                $this->layerLockButton,
            ),
            $this->layerNameEntry,
            (new Box(Orientation::HORIZONTAL, 4))->append(
                $this->layerUpButton,
                $this->layerDownButton,
                $this->layerRenameButton,
            ),
            (new Box(Orientation::HORIZONTAL, 6))->append(
                $this->layerOpacityScale,
                $this->layerOpacityValue,
                (new Label('%'))->cssClass('scene-hint'),
            ),
            (new SectionLabel('PEINTURE', 'color-select-symbolic')),
            $this->paintButton,
            $this->palette,
            $this->fillButton,
            (new Label(
                'Sélectionnez une tilemap, choisissez une tuile puis cliquez les cases. '
                . 'Tuiles 0–9 et A–F ; la tuile 0 est vide.',
            ))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0),
            (new Box(Orientation::HORIZONTAL, 6))->append(
                $this->applyButton,
                $this->duplicateButton,
                $this->deleteButton,
            )->marginTop(8),
            (new SectionLabel('JOURNAL', 'utilities-terminal-symbolic')),
            $this->status,
        );

        $this->setPropertiesEnabled(false);
        $this->updatePaintPanel();

        return (new Box(Orientation::VERTICAL, 0))
            ->cssClass('scene-panel')
            ->append($this->properties);
    }

    private function refreshPalette(): void
    {
        foreach ($this->paletteWidgets as $widget) {
            $this->palette->remove($widget);
        }

        $this->paletteWidgets = [];
        $this->paletteButtons = [];
        $entity = $this->selectedId === null
            ? null
            : $this->scene->entity($this->selectedId);
        $texturePath = null;
        $tileWidth = 32;
        $tileHeight = 32;
        $columns = 2;

        if ($entity !== null && $entity['type'] === 'tilemap') {
            $texture = (string) $entity['texture'];
            $candidate = $this->root . '/' . ltrim($texture, '/');

            if ($texture !== '' && is_file($candidate)) {
                $texturePath = $candidate;
                $tileWidth = max(1, (int) $entity['tileSize']);
                $tileHeight = $tileWidth;
                $columns = max(1, (int) $entity['tileColumns']);
            }
        }

        for ($row = 0; $row < 4; $row++) {
            $line = new Box(Orientation::HORIZONTAL, 4);

            for ($column = 0; $column < 4; $column++) {
                $tile = $row * 4 + $column;
                $label = strtoupper(dechex($tile));
                $button = new Button('');

                if ($texturePath !== null) {
                    $sourceX = ($tile % $columns) * $tileWidth;
                    $sourceY = intdiv($tile, $columns) * $tileHeight;
                    $button->child(new TileImage(
                        $texturePath,
                        $sourceX,
                        $sourceY,
                        $tileWidth,
                        $tileHeight,
                        26,
                    ));
                } else {
                    $button->label($label)
                        ->cssClass('scene-palette-tile-' . $tile);
                }

                $button
                    ->cssClass('scene-palette-tile')
                    ->sizeRequest(34, 30)
                    ->tooltip('Tuile ' . $tile . ' (' . $label . ')')
                    ->onClicked(fn () => $this->setBrush($tile));
                $line->append($button);
                $this->paletteButtons[$tile] = $button;
            }

            $this->palette->append($line);
            $this->paletteWidgets[] = $line;
        }

        if (isset($this->paletteButtons[$this->brushTile])) {
            $this->paletteButtons[$this->brushTile]->cssClass('selected');
        }
    }

    private function field(string $label, Widget $entry): Widget
    {
        return (new Box(Orientation::VERTICAL, 2))->append(
            (new Label($label))->cssClass('scene-hint')->xalign(0.0),
            $entry,
        );
    }

    private function pair(Widget $left, Widget $right): Box
    {
        return (new Box(Orientation::HORIZONTAL, 6))
            ->append($left, $right)
            ->homogeneous();
    }

    private function setPropertiesEnabled(bool $enabled): void
    {
        foreach ([
            $this->nameEntry,
            $this->xEntry,
            $this->yEntry,
            $this->entityWidthEntry,
            $this->entityHeightEntry,
            $this->textEntry,
            $this->textureEntry,
            $this->colorEntry,
            $this->fontSizeEntry,
            $this->opacityScale,
            $this->opacityValue,
            $this->tileSizeEntry,
            $this->tileColumnsEntry,
        ] as $entry) {
            $entry->sensitive($enabled);
        }

        $this->applyButton->sensitive($enabled);
        $this->duplicateButton->sensitive($enabled);
        $this->deleteButton->sensitive($enabled);
        $this->raiseButton->sensitive($enabled);
        $this->lowerButton->sensitive($enabled);
        $this->frontButton->sensitive($enabled);
        $this->backButton->sensitive($enabled);

        if (isset($this->tweenEnabled)) {
            $this->tweenEnabled->sensitive($enabled);
            $this->tweenApplyButton->sensitive($enabled);
            $this->tweenPreviewButton->sensitive($enabled);
            $this->tweenSelectionButton->sensitive($enabled);
            $this->updateTweenControls();
            $this->updateTweenTrackControls();
        }
    }

    private function fillProperties(): void
    {
        $entity = $this->selectedId === null ? null : $this->scene->entity($this->selectedId);

        if ($entity === null) {
            $this->clearProperties();
            return;
        }

        $this->nameEntry->setText((string) $entity['name']);
        $this->xEntry->setText((string) $entity['x']);
        $this->yEntry->setText((string) $entity['y']);
        $this->entityWidthEntry->setText((string) $entity['width']);
        $this->entityHeightEntry->setText((string) $entity['height']);
        $this->textEntry->setText((string) $entity['text']);
        $this->textureEntry->setText((string) $entity['texture']);
        $this->colorEntry->setText((string) $entity['color']);
        $this->fontSizeEntry->setText((string) $entity['fontSize']);
        $opacity = max(0.0, min(1.0, (float) ($entity['opacity'] ?? 1.0)));
        $this->opacityScale->setValue($opacity * 100.0);
        $this->opacityValue->setText((string) (int) round($opacity * 100.0));
        $this->tileSizeEntry->setText((string) $entity['tileSize']);
        $this->tileColumnsEntry->setText((string) $entity['tileColumns']);

        $tweens = $this->scene->tweens((string) $entity['id']);

        if ($this->activeTweenIndex >= count($tweens)) {
            $this->activeTweenIndex = max(0, count($tweens) - 1);
        }

        $trackLabels = [];

        foreach ($tweens as $index => $track) {
            $property = (string) $track['property'];
            $trackLabels[] = 'Piste ' . ($index + 1) . ' · '
                . (self::TWEEN_PROPERTY_LABELS[$property] ?? $property);
        }

        if ($trackLabels === []) {
            $trackLabels[] = 'Piste 1';
        }

        $this->tweenTrackUpdating = true;
        $this->tweenTrack->setOptions($trackLabels);
        $this->tweenTrack->setSelected($this->activeTweenIndex);
        $this->tweenTrackUpdating = false;

        $tween = $tweens[$this->activeTweenIndex] ?? null;

        if ($tween === null) {
            $this->tweenEnabled->setActive(false);
            $this->tweenProperty->setSelected(
                $this->tweenOptionIndex(self::TWEEN_PROPERTY_LABELS, 'opacity'),
            );
            $this->tweenFrom->setText((string) $opacity);
            $this->tweenTo->setText($opacity >= 0.5 ? '0.2' : '1.0');
            $this->tweenDuration->setText('1.0');
            $this->tweenDelay->setText('0.0');
            $this->tweenEasing->setSelected(
                $this->tweenOptionIndex(self::TWEEN_EASING_LABELS, 'linear'),
            );
            $this->tweenMode->setSelected(
                $this->tweenOptionIndex(self::TWEEN_MODE_LABELS, 'once'),
            );
        } else {
            $this->tweenEnabled->setActive(true);
            $this->tweenProperty->setSelected(
                $this->tweenOptionIndex(
                    self::TWEEN_PROPERTY_LABELS,
                    (string) $tween['property'],
                ),
            );
            $this->tweenFrom->setText((string) $tween['from']);
            $this->tweenTo->setText((string) $tween['to']);
            $this->tweenDuration->setText((string) $tween['duration']);
            $this->tweenDelay->setText((string) $tween['delay']);
            $this->tweenEasing->setSelected(
                $this->tweenOptionIndex(
                    self::TWEEN_EASING_LABELS,
                    (string) $tween['easing'],
                ),
            );
            $this->tweenMode->setSelected(
                $this->tweenOptionIndex(
                    self::TWEEN_MODE_LABELS,
                    (string) $tween['mode'],
                ),
            );
        }

        $this->updateTweenTrackControls();
        $this->fillTimelineEditor();
        $this->fillSpriteAnimationControls();
    }

    private function clearProperties(): void
    {
        foreach ([
            $this->nameEntry,
            $this->xEntry,
            $this->yEntry,
            $this->entityWidthEntry,
            $this->entityHeightEntry,
            $this->textEntry,
            $this->textureEntry,
            $this->colorEntry,
            $this->fontSizeEntry,
            $this->tileSizeEntry,
            $this->tileColumnsEntry,
        ] as $entry) {
            $entry->setText('');
        }

        $this->opacityScale->setValue(100.0);
        $this->opacityValue->setText('100');
        $this->tweenEnabled->setActive(false);
        $this->tweenProperty->setSelected(0);
        $this->tweenFrom->setText('');
        $this->tweenTo->setText('');
        $this->tweenDuration->setText('');
        $this->tweenDelay->setText('');
        $this->tweenEasing->setSelected(0);
        $this->tweenMode->setSelected(0);
        $this->activeTweenIndex = 0;
        $this->tweenTrackUpdating = true;
        $this->tweenTrack->setOptions(['Piste 1']);
        $this->tweenTrack->setSelected(0);
        $this->tweenTrackUpdating = false;
        $this->selectedId = null;
        $this->selectedIds = [];
        $this->setPropertiesEnabled(false);
        $this->refreshPalette();
        $this->updatePaintPanel();
        $this->updateAlignButtons();
        $this->fillTimelineEditor();
        $this->fillSpriteAnimationControls();
    }

    // --- Aperçu ------------------------------------------------------------

    private function renderScene(): void
    {
        foreach ($this->previewWidgets as $widget) {
            $this->canvas->remove($widget);
        }

        $this->previewWidgets = [];
        $this->items = [];
        $this->tileCells = [];
        $this->canvas->size(
            max(1, (int) round($this->scene->width() * $this->zoom)),
            max(1, (int) round($this->scene->height() * $this->zoom)),
        );
        $this->sceneTitle->text($this->scene->name());
        $this->widthEntry->setText((string) $this->scene->width());
        $this->heightEntry->setText((string) $this->scene->height());
        $this->backgroundEntry->setText($this->scene->background());
        $this->applyCss();

        foreach ($this->scene->entities() as $entity) {
            if (($entity['visible'] ?? true) === false) {
                continue;
            }

            $wrapper = (new Box(Orientation::VERTICAL, 0))
                ->cssClass($this->entityClass((string) $entity['id']))
                ->sizeRequest(
                    max(1, (int) round((int) $entity['width'] * $this->zoom)),
                    max(1, (int) round((int) $entity['height'] * $this->zoom)),
                );

            $wrapper->append($this->entityPreview($entity));
            $this->canvas->put(
                $wrapper,
                (int) round((int) $entity['x'] * $this->zoom),
                (int) round((int) $entity['y'] * $this->zoom),
            );
            $this->items[(string) $entity['id']] = [
                'wrapper' => $wrapper,
                'drag' => [(int) $entity['x'], (int) $entity['y']],
            ];
            $this->previewWidgets[] = $wrapper;
            $this->attachGestures((string) $entity['id'], $wrapper);
        }

        $this->refreshEntityList();
        $this->applySelectionState();
        $this->refreshTimeline();
        $this->refreshLogicControls();
    }

    /** @param array<string, mixed> $entity */
    private function entityPreview(array $entity): Widget
    {
        $type = (string) $entity['type'];
        $label = (new Label((string) $entity['name']))
            ->cssClass('scene-item-label')
            ->xalign(0.5);

        if ($type === 'rect') {
            return $label;
        }

        if ($type === 'sprite') {
            $texture = (string) $entity['texture'];
            $path = $this->root . '/' . ltrim($texture, '/');

            if ($texture !== '' && is_file($path)) {
                $image = new Image($path);
                $image->pixelSize(max(
                    1,
                    (int) round(max((int) $entity['width'], (int) $entity['height']) * $this->zoom),
                ));
                return $image;
            }

            return $label;
        }

        if ($type === 'text') {
            return (new Label((string) $entity['text']))->xalign(0.0);
        }

        if ($type === 'tilemap') {
            $actualTileSize = max(1, (int) $entity['tileSize']);
            $tileSize = max(4, min(96, (int) round($actualTileSize * $this->zoom)));
            $columns = max(1, (int) $entity['tileColumns']);
            $layers = (array) ($entity['layers'] ?? []);
            $texture = (string) $entity['texture'];
            $texturePath = $texture === ''
                ? null
                : ($this->root . '/' . ltrim($texture, '/'));

            if ($texturePath !== null && !is_file($texturePath)) {
                $texturePath = null;
            }

            $firstRows = (array) ($layers[0]['rows'] ?? []);
            $rowsCount = min(count($firstRows), 12);
            $columnsCount = min(strlen((string) ($firstRows[0] ?? '')), 16);
            $fixed = new Fixed(
                max(1, $columnsCount * $tileSize),
                max(1, $rowsCount * $tileSize),
            );
            $entityId = (string) $entity['id'];

            foreach ($layers as $layer) {
                if (($layer['visible'] ?? true) === false) {
                    continue;
                }

                $grid = (new Box(Orientation::VERTICAL, 0))
                    ->cssClass('scene-layer-' . preg_replace(
                        '/[^a-zA-Z0-9_-]/',
                        '-',
                        $entityId . '-' . $layer['id'],
                    ));
                $rows = array_slice((array) $layer['rows'], 0, $rowsCount);
                $rowIndex = 0;

                foreach ($rows as $row) {
                    $line = new Box(Orientation::HORIZONTAL, 0);
                    $cells = substr((string) $row, 0, $columnsCount);

                    for ($index = 0; $index < strlen($cells); $index++) {
                        $value = (int) $cells[$index];
                        $cell = (new Box(Orientation::VERTICAL, 0))
                            ->cssClass('scene-tile')
                            ->cssClass('scene-tile-' . $value)
                            ->sizeRequest($tileSize, $tileSize);
                        $label = null;
                        $image = null;

                        if ($texturePath !== null) {
                            $sourceX = ($value % $columns) * $actualTileSize;
                            $sourceY = intdiv($value, $columns) * $actualTileSize;
                            $image = new TileImage(
                                $texturePath,
                                $sourceX,
                                $sourceY,
                                $actualTileSize,
                                $actualTileSize,
                                $tileSize,
                            );
                            $cell->append($image);
                        } elseif ($value !== 0) {
                            $label = (new Label(strtoupper(dechex($value))))
                                ->cssClass('scene-tile-label')
                                ->xalign(0.5);
                            $cell->append($label);
                        }

                        $this->tileCells[
                            $entityId . ':' . $layer['id'] . ':' . $rowIndex . ':' . $index
                        ] = [
                            'box' => $cell,
                            'label' => $label,
                            'image' => $image,
                        ];
                        $this->attachTileGesture($cell, $entityId, $index, $rowIndex);
                        $line->append($cell);
                    }

                    $grid->append($line);
                    $rowIndex++;
                }

                $fixed->put($grid, 0, 0);
            }

            return $fixed;
        }
        return $label;
    }

    private function attachTileGesture(
        Box $cell,
        string $entityId,
        int $column,
        int $row,
    ): void {
        $click = RawGestureClick::new();
        $click->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            function () use ($entityId, $column, $row): void {
                $this->selectEntity($entityId);

                if ($this->paintMode) {
                    $this->paintTile($column, $row, $this->brushTile);
                }
            },
            ['int', 'double', 'double'],
            false,
        );
        $cell->raw()->addController($click);
        $this->controllers[] = $click;
    }

    private function attachGestures(string $id, Box $wrapper): void
    {
        $click = RawGestureClick::new();
        $click->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            fn () => $this->handleEntityClick($id),
            ['int', 'double', 'double'],
            false,
        );
        $wrapper->raw()->addController($click);
        $this->controllers[] = $click;

        $drag = RawGestureDrag::new();
        $drag->connectSignal(
            RawGestureDrag::SIGNAL_DRAG_BEGIN,
            function () use ($id): void {
                $entity = $this->scene->entity($id);

                if ($entity === null || ($entity['locked'] ?? false) === true) {
                    return;
                }

                $this->items[$id]['drag'] = [(int) $entity['x'], (int) $entity['y']];
                $this->selectEntity($id);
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

                [$startX, $startY] = $this->items[$id]['drag'];
                $this->canvas->move(
                    $this->items[$id]['wrapper'],
                    (int) round(($startX * $this->zoom) + $offsetX),
                    (int) round(($startY * $this->zoom) + $offsetY),
                );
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

                [$startX, $startY] = $this->items[$id]['drag'];
                $x = (int) round(($startX * $this->zoom + $offsetX) / $this->zoom);
                $y = (int) round(($startY * $this->zoom + $offsetY) / $this->zoom);

                if ($this->snapEnabled) {
                    $x = $this->snap($x);
                    $y = $this->snap($y);
                }

                $updated = $this->scene->update($id, [
                    'x' => $x,
                    'y' => $y,
                ]);

                if ($updated === null) {
                    return;
                }

                $this->canvas->move(
                    $this->items[$id]['wrapper'],
                    (int) round((int) $updated['x'] * $this->zoom),
                    (int) round((int) $updated['y'] * $this->zoom),
                );
                $this->items[$id]['drag'] = [(int) $updated['x'], (int) $updated['y']];
                $this->fillProperties();
                $this->commitState();
            },
            ['double', 'double'],
            false,
        );
        $wrapper->raw()->addController($drag);
        $this->controllers[] = $drag;
    }

    private function entityClass(string $id): string
    {
        return 'scene-item scene-entity-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id);
    }

    private function applyCss(): void
    {
        if ($this->css === null) {
            $this->css = RawCssProvider::new();
            $display = $this->window->raw()->getDisplay();

            if ($display !== null) {
                StyleContext::addProviderForDisplay($display, $this->css->handle(), 700);
            }
        }

        $rules = '.scene-canvas { background-color: ' . $this->scene->background() . ';';

        if ($this->showGrid) {
            $step = max(4, (int) round(16 * $this->zoom));
            $line = 'rgba(255, 255, 255, 0.055)';
            $horizontal = "repeating-linear-gradient(to right, {$line} 0px, {$line} 1px, transparent 1px, transparent {$step}px)";
            $vertical = "repeating-linear-gradient(to bottom, {$line} 0px, {$line} 1px, transparent 1px, transparent {$step}px)";
            $rules .= " background-image: {$horizontal}, {$vertical};";
        }

        $rules .= ' }' . "\n";

        foreach ($this->scene->entities() as $entity) {
            $selector = '.scene-entity-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) $entity['id']);
            $rules .= $selector . ' { color: ' . $entity['color'] . '; font-size: '
                . (int) round((int) $entity['fontSize'] * $this->zoom) . 'px; opacity: '
                . max(0.0, min(1.0, (float) ($entity['opacity'] ?? 1.0))) . '; ';

            if ($entity['type'] === 'rect') {
                $rules .= 'background-color: ' . $entity['color'] . '; ';
            }

            $rules .= '}' . "\n";

            if ($entity['type'] === 'tilemap') {
                foreach ((array) ($entity['layers'] ?? []) as $layer) {
                    $layerSelector = '.scene-layer-' . preg_replace(
                        '/[^a-zA-Z0-9_-]/',
                        '-',
                        (string) $entity['id'] . '-' . (string) $layer['id'],
                    );
                    $rules .= $layerSelector . ' { opacity: '
                        . max(0.0, min(1.0, (float) ($layer['opacity'] ?? 1.0)))
                        . '; }' . "\n";
                }
            }
        }

        $this->css->loadFromString($rules);
    }

    private function refreshEntityList(): void
    {
        foreach ($this->entityListWidgets as $widget) {
            $this->entityList->remove($widget);
        }

        $this->entityListWidgets = [];
        $this->entityButtons = [];

        if ($this->scene->entityCount() === 0) {
            $empty = (new Label('Aucune entité. Utilisez les boutons d’ajout.'))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0);
            $this->entityList->append($empty);
            $this->entityListWidgets[] = $empty;

            return;
        }

        foreach ($this->scene->entities() as $entity) {
            $suffix = '';

            if (($entity['visible'] ?? true) === false) {
                $suffix .= ' · masqué';
            }

            if (($entity['locked'] ?? false) === true) {
                $suffix .= ' · verrouillé';
            }

            $button = (new Button(
                (string) $entity['name'] . '  ·  ' . $entity['type'] . $suffix,
            ))->cssClass('scene-list-item');

            if (isset($this->selectedIds[(string) $entity['id']])) {
                $button->cssClass('selected');
            }

            $button->onClicked(fn () => $this->selectEntity((string) $entity['id']));
            $this->entityList->append($button);
            $this->entityListWidgets[] = $button;
            $this->entityButtons[(string) $entity['id']] = $button;
        }
    }

    private function refreshSceneList(): void
    {
        $this->scenePreview->hide();

        foreach ($this->sceneListWidgets as $widget) {
            $this->sceneList->remove($widget);
        }

        $this->sceneListWidgets = [];
        $this->sceneButtons = [];
        $scenes = SceneDocument::listScenes($this->root);

        if ($scenes === []) {
            $this->sceneList->append(
                (new Label('Aucune scène enregistrée.'))->cssClass('scene-hint')->xalign(0.0),
            );

            return;
        }

        foreach ($scenes as $scene) {
            $previewDocument = null;

            try {
                $document = SceneDocument::open($scene['path']);
                $previewDocument = $document;
                $content = (new Box(Orientation::HORIZONTAL, 8))->append(
                    SceneThumbnail::render($document, 64, 40),
                    (new Label($scene['name']))->xalign(0.0),
                );
                $button = (new Button(''))
                    ->child($content)
                    ->tooltip(
                        $document->width() . ' × ' . $document->height()
                        . ' · ' . $document->entityCount() . ' entité(s)'
                        . ' · ↑↓ changer de scène',
                    );
            } catch (\Throwable) {
                $button = (new Button($scene['name']))
                    ->tooltip('↑↓ changer de scène');
            }

            $button->cssClass('scene-list-item');

            if ($this->scenePath !== '' && $scene['path'] === $this->scenePath) {
                $button->cssClass('selected');
            }

            if ($previewDocument !== null) {
                $motion = RawEventControllerMotion::new();
                $motion->onEnter(
                    fn () => $this->scenePreview->show(
                        $button,
                        $scene['name'],
                        $previewDocument,
                    ),
                );
                $motion->onLeave(fn () => $this->scenePreview->hide());
                $button->raw()->addController($motion);
                $this->controllers[] = $motion;
            }

            $keys = RawEventControllerKey::new();
            $keys->onKeyPressed(
                function (
                    $controller,
                    int $keyval,
                    int $keycode,
                    int $state,
                ): bool {
                    if ($keyval === 0xff52) { // Haut
                        return $this->navigateScene(-1);
                    }

                    if ($keyval === 0xff54) { // Bas
                        return $this->navigateScene(1);
                    }

                    return false;
                },
            );
            $button->raw()->addController($keys);
            $this->controllers[] = $keys;
            $button->onClicked(fn () => $this->loadScene($scene['name']));
            $this->sceneList->append($button);
            $this->sceneListWidgets[] = $button;
            $this->sceneButtons[$scene['name']] = $button;
        }
    }

    // --- État --------------------------------------------------------------

    private function onCanvasKey(int $keyval, int $state): bool
    {
        $shift = ($state & 1) !== 0;
        $control = ($state & 4) !== 0;

        if ($keyval === 0xff1b) {
            $this->selectedId = null;
            $this->selectedIds = [];
            $this->applySelectionState();
            $this->clearProperties();
            return true;
        }

        if ($control && $keyval === 0x7a) {
            return $shift ? $this->redo() : $this->undo();
        }

        if ($control && $keyval === 0x79) {
            return $this->redo();
        }

        if ($this->selectedId === null) {
            return false;
        }

        if ($control && $keyval === 0x64) {
            return $this->duplicateSelection();
        }

        if ($keyval === 0xffff || $keyval === 0xff08) {
            return $this->deleteSelection();
        }

        $step = $shift ? 10 : 1;
        $movement = match ($keyval) {
            0xff51 => [-1 * $step, 0],
            0xff52 => [0, -1 * $step],
            0xff53 => [$step, 0],
            0xff54 => [0, $step],
            default => null,
        };

        if ($movement === null) {
            return false;
        }

        return $this->nudgeSelection($movement[0], $movement[1]);
    }

    public static function snapValue(int $value, int $gridSize): int
    {
        $gridSize = max(1, $gridSize);

        return max(0, (int) round($value / $gridSize) * $gridSize);
    }

    private function snap(int $value): int
    {
        if (!$this->snapEnabled) {
            return $value;
        }

        return self::snapValue($value, $this->gridSize);
    }

    private function commitState(): void
    {
        if ($this->history->commit($this->scene->toArray())) {
            $this->dirty = true;
        }

        $this->syncHistoryButtons();
    }

    /** @param mixed $state */
    private function restoreState(mixed $state): void
    {
        if (!is_array($state)) {
            return;
        }

        $this->scene = SceneDocument::fromArray($state);
        $this->selectedId = null;
        $this->renderScene();
        $this->clearProperties();
        $this->syncHistoryButtons();
        $this->showMessage('Historique restauré', true);
    }

    private function syncHistoryButtons(): void
    {
        if (!isset($this->undoButton, $this->redoButton)) {
            return;
        }

        $this->undoButton->sensitive($this->history->canUndo());
        $this->redoButton->sensitive($this->history->canRedo());
    }

    private function showMessage(string $message, bool $ok): void
    {
        $this->status->text(($ok ? '✓ ' : '✗ ') . $message);
    }
}
