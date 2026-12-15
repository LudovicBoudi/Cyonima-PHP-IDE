<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/autoload.php';

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Gtk\Raw\GestureDrag;
use Cyonima\GtkSource\Raw\Buffer as RawBuffer;
use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\PhpCompiler;
use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\Breakpoints;
use Cyonima\Runtime\Breadcrumbs;
use Cyonima\Runtime\Clipboard;
use Cyonima\Runtime\Diagnostics;
use Cyonima\Runtime\DropTarget;
use Cyonima\Runtime\EditorSession;
use Cyonima\Runtime\Errors;
use Cyonima\Runtime\FilePicker;
use Cyonima\Runtime\GtkScroll;
use Cyonima\Runtime\GtkText;
use Cyonima\Runtime\GitRepository;
use Cyonima\Runtime\Loop;
use Cyonima\Runtime\LspClient;
use Cyonima\Runtime\Notification;
use Cyonima\Runtime\PdfDocument;
use Cyonima\Runtime\PhpIntellisense;
use Cyonima\Runtime\PhpTooling;
use Cyonima\Runtime\Process;
use Cyonima\Runtime\Preferences;
use Cyonima\Runtime\StickyHeaders;
use Cyonima\Runtime\RunConfiguration;
use Cyonima\Runtime\ProjectBuilder;
use Cyonima\Runtime\ProjectFactory;
use Cyonima\Runtime\ProjectFiles;
use Cyonima\Runtime\ProjectTrust;
use Cyonima\Runtime\RecentFiles;
use Cyonima\Runtime\ScrollSync;
use Cyonima\Runtime\Solution;
use Cyonima\Runtime\TabOrder;
use Cyonima\Runtime\Version;
use Cyonima\Runtime\TextEdit;
use Cyonima\Runtime\WorkspaceWatcher;
use Cyonima\Runtime\XdebugClient;
use Cyonima\UI\AssetPanel;
use Cyonima\UI\Box;
use Cyonima\UI\Button;
use Cyonima\UI\CodeEditor;
use Cyonima\UI\CommandPalette;
use Cyonima\UI\CompletionPopup;
use Cyonima\UI\ConflictPanel;
use Cyonima\UI\ConfirmPopover;
use Cyonima\UI\DebugPanel;
use Cyonima\UI\DiffPanel;
use Cyonima\UI\EditorToolbar;
use Cyonima\UI\Entry;
use Cyonima\App\DesignerWindow;
use Cyonima\App\PreferencesWindow;
use Cyonima\App\RunConfigWindow;
use Cyonima\App\SceneEditorWindow;
use Cyonima\UI\FileBrowser;
use Cyonima\UI\FindBar;
use Cyonima\UI\HoverPopover;
use Cyonima\UI\GitPanel;
use Cyonima\UI\IconButton;
use Cyonima\UI\Label;
use Cyonima\UI\MarkdownPreview;
use Cyonima\UI\MenuBar;
use Cyonima\UI\Paned;
use Cyonima\UI\OutlinePanel;
use Cyonima\UI\OpenEditorsPanel;
use Cyonima\UI\OutputPanel;
use Cyonima\UI\ProblemsPanel;
use Cyonima\UI\ProjectPropertiesPanel;
use Cyonima\UI\QuickOpen;
use Cyonima\UI\QuickPick;
use Cyonima\UI\RenamePopover;
use Cyonima\UI\ScrolledWindow;
use Cyonima\UI\SearchPanel;
use Cyonima\UI\SymbolSearch;
use Cyonima\UI\Terminal;
use Cyonima\UI\TerminalTabs;
use Cyonima\UI\TestPanel;
use Cyonima\UI\Theme;

/**
 * Cyonima-PHP-IDE — disposition et thème inspirés de Visual Studio (dark).
 */

$auto = in_array('--auto', $argv, true);
$projectRoot = getenv('CYONIMA_PROJECT');
$hasProject = $projectRoot !== false && trim($projectRoot) !== '';
$root = $hasProject
    ? (realpath($projectRoot) ?: $projectRoot)
    : dirname(__DIR__) . '/examples';
$solution = $hasProject ? Solution::discover($root) : null;
$explorerRoots = [$root];

if ($solution !== null) {
    foreach ($solution->projects() as $solutionProject) {
        if (!$solutionProject['exists']) {
            continue;
        }

        $solutionPath = str_starts_with($solutionProject['path'], '/')
            ? $solutionProject['path']
            : $solution->root() . '/' . $solutionProject['path'];
        $explorerRoots[] = realpath($solutionPath) ?: $solutionPath;
    }
}

$explorerRoots = array_values(array_unique($explorerRoots));
$manifest = $hasProject ? ProjectFactory::manifest($root) : null;
$editorSession = $hasProject ? new EditorSession($root) : null;
$preferences = Preferences::load();
$recentFiles = new RecentFiles();
$runConfigs = $hasProject ? RunConfiguration::load($root) : null;
$projectName = is_string($manifest['name'] ?? null) && $manifest['name'] !== ''
    ? $manifest['name']
    : ($hasProject ? basename($root) : 'Démonstration');
$projectLicense = is_string($manifest['license']['spdx'] ?? null)
    ? $manifest['license']['spdx']
    : '—';
$cyonimaHome = getenv('CYONIMA_HOME') ?: dirname(__DIR__);
$statusLicense = (new Label('Licence : ' . $projectLicense))->cssClass('status-item');

$app = new AdwApplication('com.cyonima.ide-demo');
$window = $app->window('Cyonima-PHP-IDE', $projectName);
$window->raw()->setDefaultSize(1280, 800);

$projectTrust = new ProjectTrust();
$projectTrusted = $hasProject ? $projectTrust->isTrusted($root) : false;
$requireTrust = function () use (
    $hasProject,
    &$projectTrusted,
    $projectTrust,
    $root,
    $window,
): bool {
    if (!$hasProject || $projectTrusted) {
        return true;
    }

    $window->toast(
        'Projet non approuvé : Fichier → Faire confiance à ce dossier',
        7000,
    );

    return false;
};
$trustProject = function () use (
    $hasProject,
    &$projectTrusted,
    $projectTrust,
    $root,
    $window,
): void {
    if (!$hasProject) {
        $window->toast('Aucun projet ouvert');
        return;
    }

    $projectTrust->trust($root);
    $projectTrusted = true;
    $window->toast('Projet approuvé : exécution et outils activés');
};
$revokeProjectTrust = function () use (
    $hasProject,
    &$projectTrusted,
    $projectTrust,
    $root,
    $window,
): void {
    if (!$hasProject) {
        $window->toast('Aucun projet ouvert');
        return;
    }

    $projectTrust->revoke($root);
    $projectTrusted = false;
    $window->toast('Confiance révoquée pour ce projet');
};

$editor = (new CodeEditor('php'))->tabWidth($preferences->editorTabWidth());
$hoverPopover = new HoverPopover($editor);
$terminal = new TerminalTabs(
    5000,
    $root,
    ['/bin/bash'],
    function (string $message) use ($window): void {
        $window->toast($message);
    },
);
$debugPanel = new DebugPanel();
$debugPanel->onAction(function (string $action) use (&$debug, $window): void {
    if ($debug === null || !$debug->isConnected()) {
        $window->toast('Aucune session de débogage active');
        return;
    }

    match ($action) {
        'over' => $debug->stepOver(),
        'into' => $debug->stepInto(),
        'out' => $debug->stepOut(),
        default => $debug->run(),
    };
});

Theme::apply($window, $editor);

// --- État ------------------------------------------------------------------
$spawnPid = null;
$currentFile = null;
$dirty = false;
$loading = false;

$lsp = null;
$lspReady = false;
/** @var array<string, true> $lspDocuments */
$lspDocuments = [];
/** @var array<string, int> $lspVersions */
$lspVersions = [];
$lspChangeTimer = null;
$diagnosticCount = 0;
$completionItems = 0;

$popup = new CompletionPopup($editor);
$findBar = new FindBar($editor, null, $window);

$breakpoints = new Breakpoints();
$refreshBreakpoints = function () use ($breakpoints, $editor, &$currentFile): void {
    if ($currentFile === null) {
        $editor->clearBreakpoints();

        return;
    }

    $lines = array_map(
        static fn (int $line): int => $line - 1,
        $breakpoints->lines($currentFile),
    );
    $editor->breakpointLines($lines);
};
$syncToolbar = null;

// --- Aperçu Markdown -------------------------------------------------------
$markdownPreview = new MarkdownPreview();
$previewVisible = false;
$editorScrolled = (new ScrolledWindow($editor))->expand();

$stickyRows = (new Box(Orientation::VERTICAL, 0))->cssClass('sticky-rows');
$stickyBar = (new Box(Orientation::VERTICAL, 0))
    ->cssClass('sticky-bar')
    ->append($stickyRows)
    ->visible(false);
$editorPage = (new Box(Orientation::VERTICAL, 0))
    ->expand()
    ->append($stickyBar, $editorScrolled);

/** @var list<array{start: int, end: int, label: string}> $stickyRegions */
$stickyRegions = [];
/** @var list<Button> $stickyButtons */
$stickyButtons = [];
$stickyShown = '';
$stickyBuffer = null;
$stickyRevision = -1;
$stickyLine = -1;
$stickyTimer = null;
$updateStickyHeaders = function () use (
    $editor,
    $editorScrolled,
    $stickyRows,
    $stickyBar,
    &$stickyRegions,
    &$stickyButtons,
    &$stickyShown,
    &$stickyBuffer,
    &$stickyRevision,
    &$stickyLine,
    &$stickyTimer,
    &$updateStickyHeaders,
): void {
    $adjustment = GtkScroll::vadjustment($editorScrolled->raw()->handle());
    $top = $adjustment === null ? 0.0 : GtkScroll::value($adjustment);
    $line = GtkText::lineAtY($editor->raw()->handle(), (int) $top);
    $bufferId = spl_object_id($editor->buffer());
    $revision = $editor->contentVersion();

    if ($bufferId !== $stickyBuffer) {
        $stickyBuffer = $bufferId;
        $stickyRevision = $revision;

        if ($stickyTimer !== null) {
            Loop::cancelTimer($stickyTimer);
            $stickyTimer = null;
        }

        $stickyRegions = StickyHeaders::fromCode($editor->text());
        $stickyShown = '';
    } elseif ($revision !== $stickyRevision) {
        $stickyRevision = $revision;

        if ($stickyTimer !== null) {
            Loop::cancelTimer($stickyTimer);
        }

        $stickyTimer = Loop::after(250, function () use (
            $editor,
            &$stickyRegions,
            &$stickyShown,
            &$stickyTimer,
            &$updateStickyHeaders,
        ): void {
            $stickyTimer = null;
            $stickyRegions = StickyHeaders::fromCode($editor->text());
            $stickyShown = '';
            $updateStickyHeaders();
        });

        return;
    }

    if ($line === $stickyLine && $stickyShown !== '') {
        return;
    }

    $stickyLine = $line;
    $headers = StickyHeaders::headersAt($stickyRegions, $line);
    $signature = implode("\n", array_map(
        static fn (array $header): string => $header['line'] . ':' . $header['label'],
        $headers,
    ));

    if ($signature === $stickyShown) {
        return;
    }

    $stickyShown = $signature;

    if ($stickyButtons !== []) {
        $stickyRows->remove(...$stickyButtons);
        $stickyButtons = [];
    }

    foreach ($headers as $header) {
        $button = (new Button($header['label']))->cssClass('sticky-header');
        $button->onClicked(function () use ($editor, $header): void {
            $editor->moveCursorToLine($header['line']);
            $editor->scrollToLine($header['line']);
        });
        $stickyRows->append($button);
        $stickyButtons[] = $button;
    }

    $stickyBar->visible($headers !== []);
};

$stickyAdjustment = GtkScroll::vadjustment($editorScrolled->raw()->handle());

if ($stickyAdjustment !== null) {
    GtkScroll::connectValueChanged($stickyAdjustment, $updateStickyHeaders);
}

$secondaryEditor = $editor->splitView();
$secondaryEmpty = $secondaryEditor->newBuffer('php');
$secondaryEditor->useBuffer($secondaryEmpty, 'php');
$secondaryFile = null;
$secondaryLabel = (new Label('Vue secondaire : aucun fichier'))
    ->cssClass('secondary-title')
    ->expand(true, false);
$secondaryChooseButton = (new Button('Choisir…'))
    ->cssClass('secondary-action');
$secondaryCloseButton = (new Button('Fermer'))
    ->cssClass('secondary-action');
$secondaryHeader = (new Box(Orientation::HORIZONTAL, 4))
    ->cssClass('secondary-header')
    ->append($secondaryLabel, $secondaryChooseButton, $secondaryCloseButton);
$secondaryScrolled = (new ScrolledWindow($secondaryEditor))->expand();
$secondaryGroup = (new Box(Orientation::VERTICAL, 0))
    ->append($secondaryHeader, $secondaryScrolled)
    ->visible(false);
$editorStackSplit = (new Paned(Orientation::VERTICAL, 400))
    ->start($editorPage)
    ->end($secondaryGroup);
$splitVisible = false;
$toggleSplit = function () use (
    $editor,
    $secondaryEditor,
    $secondaryGroup,
    &$splitVisible,
): void {
    $splitVisible = !$splitVisible;
    $secondaryGroup->visible($splitVisible);

    if ($splitVisible) {
        $secondaryEditor->grabFocus();
    } else {
        $editor->grabFocus();
    }
};

$foldCurrent = function () use ($editor, $window): void {
    $cursor = $editor->cursor();
    $folded = $editor->foldedCount();

    if (!$editor->toggleFoldAtLine($cursor['line'])) {
        $window->toast('Aucun bloc repliable ici');
        return;
    }

    $window->toast($editor->foldedCount() > $folded ? 'Bloc replié' : 'Bloc déplié');
};

$unfoldAll = function () use ($editor): void {
    $editor->unfoldAll();
};

$previewPage = (new ScrolledWindow($markdownPreview))->expand()->visible(false);
$editorSplit = (new Paned(Orientation::HORIZONTAL, 760))
    ->start($editorStackSplit)
    ->end($previewPage)
    ->expand()
    ->resizeStart(false);
$scrollSync = new ScrollSync(
    $editorScrolled->raw()->handle(),
    $previewPage->raw()->handle(),
);
$scrollSync->setMapper(function (bool $fromSource, float $fraction) use (
    $editor,
    $markdownPreview,
): float {
    $editorLines = max(1, $editor->lineCount());
    $previewLines = max(1, $markdownPreview->renderedLineCount());

    if ($fromSource) {
        $sourceLine = (int) round($fraction * ($editorLines - 1));
        $previewLine = $markdownPreview->previewLineForSourceLine($sourceLine);

        return $previewLines <= 1 ? 0.0 : $previewLine / ($previewLines - 1);
    }

    $previewLine = (int) round($fraction * ($previewLines - 1));
    $sourceLine = $markdownPreview->sourceLineForPreviewLine($previewLine);

    return $editorLines <= 1 ? 0.0 : $sourceLine / ($editorLines - 1);
});

$markdownPreview->setOnNavigate(function (int $line) use (
    $editor,
    $markdownPreview,
    $previewPage,
    &$updateCursor,
): void {
    $editor->moveCursorToLine($line);
    $editor->scrollToLine($line);
    $updateCursor();

    $previewLines = max(1, $markdownPreview->renderedLineCount());
    $previewLine = $markdownPreview->previewLineForSourceLine($line);
    $fraction = $previewLines <= 1 ? 0.0 : $previewLine / ($previewLines - 1);
    $adjustment = GtkScroll::vadjustment($previewPage->raw()->handle());

    if ($adjustment !== null) {
        GtkScroll::setFraction($adjustment, $fraction);
    }
});

$togglePreview = function () use (
    $window,
    $editor,
    $markdownPreview,
    $previewPage,
    $editorSplit,
    $scrollSync,
    &$previewVisible,
    &$currentFile,
): void {
    if ($currentFile === null
        || strtolower(pathinfo($currentFile, PATHINFO_EXTENSION)) !== 'md'
    ) {
        $window->toast('Aperçu Markdown : ouvrez un fichier .md');
        return;
    }

    $previewVisible = !$previewVisible;

    if (!$previewVisible) {
        $previewPage->visible(false);
        return;
    }

    $markdownPreview->render($editor->text());
    $previewPage->visible(true);
    $width = $editorSplit->raw()->getWidth();

    if ($width > 0) {
        $editorSplit->position((int) ($width * 0.55));
    }

    Loop::after(0, fn () => $scrollSync->syncFromSource());
};

$syncPreview = function () use (
    $editor,
    $markdownPreview,
    $previewPage,
    $scrollSync,
    &$previewVisible,
    &$currentFile,
): void {
    if (!$previewVisible) {
        return;
    }

    if ($currentFile !== null
        && strtolower(pathinfo($currentFile, PATHINFO_EXTENSION)) === 'md'
    ) {
        $markdownPreview->render($editor->text());
        $previewPage->visible(true);
        Loop::after(0, fn () => $scrollSync->syncFromSource());
        return;
    }

    $previewVisible = false;
    $previewPage->visible(false);
};

$editor->onChanged(function () use ($editor, $markdownPreview, &$previewVisible): void {
    if ($previewVisible) {
        $markdownPreview->render($editor->text());
    }
});

$statusPos = (new Label('Ln 1, Col 1'))->cssClass('status-item');

$updateBreadcrumbs = null;

$updateCursor = function () use (
    $editor,
    $statusPos,
    $updateStickyHeaders,
    &$updateBreadcrumbs,
    &$syncToolbar,
): void {
    $cursor = $editor->cursor();
    $statusPos->text(sprintf('Ln %d, Col %d', $cursor['line'] + 1, $cursor['character'] + 1));
    $updateStickyHeaders();

    if ($updateBreadcrumbs !== null) {
        ($updateBreadcrumbs)();
    }

    if ($syncToolbar !== null) {
        ($syncToolbar)();
    }
};

// --- Documents ouverts (onglets) -------------------------------------------
/** @var array<string, array{path: string, content: string, dirty: bool, line: int, character: int, language: string, buffer: RawBuffer}> $documents */
$documents = [];
/** @var list<string> $documentOrder */
$documentOrder = [];
/** @var list<Box> $tabWidgets */
$tabWidgets = [];
/** @var array<string, Label> $tabDots */
$tabDots = [];
/** @var array<string, Box> $tabContainers */
$tabContainers = [];

$tabBar = (new Box(Orientation::HORIZONTAL, 0))->cssClass('tab-bar');
$tabScroll = (new ScrolledWindow($tabBar))
    ->cssClass('tab-scroll')
    ->sizeRequest(-1, 36)
    ->expand(true, false);

$activateDocument = null;
$closeDocument = null;

$storeCurrentDocument = function () use (
    $editor,
    &$documents,
    &$currentFile,
    &$dirty,
): void {
    if ($currentFile === null || !isset($documents[$currentFile])) {
        return;
    }

    $cursor = $editor->cursor();
    $documents[$currentFile]['content'] = $editor->text();
    $documents[$currentFile]['dirty'] = $dirty;
    $documents[$currentFile]['line'] = $cursor['line'];
    $documents[$currentFile]['character'] = $cursor['character'];
};

$moveDocument = function (string $path, int $target) use (
    &$documentOrder,
    &$renderTabs,
): void {
    $documentOrder = TabOrder::move($documentOrder, $path, $target);
    ($renderTabs)();
};

$renderTabs = function () use (
    $tabBar,
    &$documents,
    &$documentOrder,
    &$currentFile,
    &$tabWidgets,
    &$tabDots,
    &$tabContainers,
    &$activateDocument,
    &$closeDocument,
    &$moveDocument,
    &$openEditorsRefresh,
): void {
    foreach ($tabWidgets as $widget) {
        $tabBar->remove($widget);
    }

    $tabWidgets = [];
    $tabDots = [];
    $tabContainers = [];

    foreach ($documentOrder as $path) {
        if (!isset($documents[$path])) {
            continue;
        }

        $label = (new Label(basename($path)))->cssClass('tab-label');
        $dot = (new Label('●'))->cssClass('tab-dot')->visible($documents[$path]['dirty']);
        $close = (new IconButton('window-close-symbolic', 'Fermer'))->cssClass('tab-close');
        $close->onClicked(fn () => ($closeDocument)($path));

        $tab = (new Box(Orientation::HORIZONTAL, 6))
            ->cssClass('tab')
            ->tooltip($path)
            ->append($label, $dot, $close);

        if ($path === $currentFile) {
            $tab->cssClass('active');
        }

        $tab->onClick(fn () => ($activateDocument)($path));

        $startX = 0.0;
        $drag = GestureDrag::new();
        $drag->onDragBegin(function (float $x, float $y) use (&$startX): void {
            $startX = $x;
        });
        $drag->onDragEnd(function (float $offsetX, float $offsetY) use (
            $path,
            $documentOrder,
            $tabContainers,
            &$startX,
            &$moveDocument,
        ): void {
            if (array_search($path, $documentOrder, true) === false) {
                return;
            }

            $left = 0.0;
            $widths = [];

            foreach ($documentOrder as $candidate) {
                if (!isset($tabContainers[$candidate])) {
                    continue;
                }

                $width = (float) $tabContainers[$candidate]->raw()->getWidth();
                $widths[$candidate] = $width;

                if ($candidate === $path) {
                    break;
                }

                $left += $width;
            }

            $target = TabOrder::targetAt(
                $documentOrder,
                $widths,
                $left + $startX + $offsetX,
            );
            ($moveDocument)($path, $target);
        });
        $tab->raw()->addController($drag);

        $tabBar->append($tab);
        $tabWidgets[] = $tab;
        $tabDots[$path] = $dot;
        $tabContainers[$path] = $tab;
    }

    if ($openEditorsRefresh !== null) {
        ($openEditorsRefresh)();
    }
};

$updateTab = function (?string $path, bool $isDirty) use (
    &$documents,
    &$currentFile,
    &$dirty,
    &$tabDots,
    $window,
    &$openEditorsRefresh,
): void {
    if ($path !== null) {
        if (isset($documents[$path])) {
            $documents[$path]['dirty'] = $isDirty;
        }

        if ($path === $currentFile) {
            $dirty = $isDirty;
        }

        if (isset($tabDots[$path])) {
            $tabDots[$path]->visible($isDirty);
        }

        $window->subtitle(basename($path) . ($isDirty ? ' •' : ''));

        if ($openEditorsRefresh !== null) {
            ($openEditorsRefresh)();
        }

        return;
    }

    $window->subtitle('');

    if ($openEditorsRefresh !== null) {
        ($openEditorsRefresh)();
    }
};

$activateDocument = function (string $path, int $line = 0) use (
    $editor,
    $secondaryEditor,
    $window,
    $popup,
    $updateCursor,
    &$documents,
    &$currentFile,
    &$dirty,
    &$loading,
    &$lsp,
    &$lspReady,
    &$lspDocuments,
    &$lspVersions,
    &$storeCurrentDocument,
    &$renderTabs,
    &$secondaryFile,
    $syncPreview,
    $refreshBreakpoints,
): void {
    if (!isset($documents[$path])) {
        return;
    }

    $switched = $currentFile !== $path;

    if ($switched) {
        ($storeCurrentDocument)();

        $document = $documents[$path];
        $editor->useBuffer($document['buffer'], $document['language']);

        if ($secondaryFile === null || $secondaryFile === $path) {
            $secondaryEditor->useBuffer($editor->buffer(), $document['language']);
        }

        $currentFile = $path;
        $dirty = $document['dirty'];

        if ($lsp !== null && $lspReady && !isset($lspDocuments[$path])) {
            $lsp->didOpen('file://' . $path, $document['language'], $document['content']);
            $lspDocuments[$path] = true;
            $lspVersions[$path] = 1;
        }
    }

    if ($line > 0) {
        $editor->moveCursorToLine($line - 1);
    } elseif ($switched) {
        $document = $documents[$path];
        $editor->moveCursorTo($document['line'], $document['character']);
    }

    $popup->hide();
    $window->subtitle(basename($path) . ($dirty ? ' •' : ''));
    ($renderTabs)();
    $refreshBreakpoints();
    $updateCursor();
    $syncPreview();
    $editor->grabFocus();
};

$closeDocument = function (string $path) use (
    $editor,
    $secondaryEditor,
    $secondaryEmpty,
    $secondaryLabel,
    $secondaryGroup,
    $window,
    $popup,
    $editorSession,
    $updateCursor,
    &$documents,
    &$documentOrder,
    &$currentFile,
    &$dirty,
    &$loading,
    &$lsp,
    &$lspReady,
    &$lspDocuments,
    &$lspVersions,
    &$renderTabs,
    &$activateDocument,
    &$secondaryFile,
    &$splitVisible,
    $syncPreview,
): void {
    if (!isset($documents[$path])) {
        return;
    }

    if ($documents[$path]['dirty']) {
        $window->toast('Enregistrez ou annulez les modifications avant de fermer');
        return;
    }

    if ($secondaryFile === $path) {
        $secondaryFile = null;
        $secondaryEditor->useBuffer($secondaryEmpty, 'php');
        $secondaryLabel->text('Vue secondaire : aucun fichier');
        $secondaryGroup->visible(false);
        $splitVisible = false;
    }

    $index = array_search($path, $documentOrder, true);
    unset($documents[$path]);
    $documentOrder = array_values(array_filter(
        $documentOrder,
        fn (string $candidate): bool => $candidate !== $path,
    ));

    if ($lsp !== null && $lspReady && isset($lspDocuments[$path])) {
        $lsp->didClose('file://' . $path);
        unset($lspDocuments[$path], $lspVersions[$path]);
    }

    if ($editorSession !== null) {
        $editorSession->removeRecovery($path);
    }

    if ($currentFile !== $path) {
        ($renderTabs)();
        return;
    }

    $popup->hide();
    $currentFile = null;
    $dirty = false;
    $syncPreview();

    $next = $documentOrder[$index] ?? null;

    if ($next === null && $documentOrder !== []) {
        $next = $documentOrder[count($documentOrder) - 1];
    }

    if ($next !== null) {
        ($activateDocument)($next);
        return;
    }

    $loading = true;
    $editor->loadBuffer($editor->buffer(), '');
    $loading = false;
    $editor->language('php');
    $secondaryEditor->useBuffer($editor->buffer(), 'php');
    $window->subtitle('');
    ($renderTabs)();
    $refreshBreakpoints();
    $updateCursor();
};

$nextTab = function (int $direction) use (
    &$documentOrder,
    &$currentFile,
    &$activateDocument,
): void {
    if (count($documentOrder) < 2 || $currentFile === null) {
        return;
    }

    $index = array_search($currentFile, $documentOrder, true);

    if ($index === false) {
        return;
    }

    $count = count($documentOrder);
    $target = ($index + $direction + $count) % $count;
    ($activateDocument)($documentOrder[$target]);
};

$closeTab = function () use (&$currentFile, &$closeDocument): void {
    if ($currentFile !== null) {
        ($closeDocument)($currentFile);
    }
};

$terminal
    ->spawn(['/bin/bash'], $root, function (int $pid, ?string $error) use (&$spawnPid): void {
        $spawnPid = $pid;
        if ($error !== null) {
            fwrite(STDERR, "spawn VTE : {$error}\n");
        }
    })
    ->onChildExited(function (Terminal $term, int $status): void {
        // Le shell interactif ne sort pas pendant la démo.
    });

// --- Ouverture / modification / sauvegarde --------------------------------
$languageForPath = function (string $path): string {
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

    return match ($extension) {
        'php' => 'php',
        'md' => 'markdown',
        'json' => 'json',
        'css' => 'css',
        'svg', 'xml' => 'xml',
        'js' => 'js',
        'html' => 'html',
        'sh' => 'sh',
        'txt' => 'text',
        default => 'php',
    };
};

$openFile = function (string $path, int $line = 0, bool $reload = false) use (
    $editor,
    $window,
    $popup,
    &$documents,
    &$documentOrder,
    &$currentFile,
    &$dirty,
    &$loading,
    &$activateDocument,
    $recentFiles,
    $languageForPath,
): void {
    $popup->hide();

    if (!is_file($path) || !is_readable($path)) {
        $window->toast('Fichier illisible');
        return;
    }

    $path = realpath($path) ?: $path;
    $recentFiles->add($path);

    if (!isset($documents[$path])) {
        $language = ($languageForPath)($path);

        $content = (string) file_get_contents($path);
        $buffer = $editor->newBuffer($language);
        $loading = true;
        $editor->loadBuffer($buffer, $content);
        $loading = false;

        $documents[$path] = [
            'path' => $path,
            'content' => $content,
            'dirty' => false,
            'line' => 0,
            'character' => 0,
            'language' => $language,
            'buffer' => $buffer,
        ];
        $documentOrder[] = $path;
    } elseif ($reload) {
        $content = (string) file_get_contents($path);
        $documents[$path]['content'] = $content;
        $documents[$path]['dirty'] = false;

        if ($currentFile === $path) {
            $loading = true;
            $editor->loadBuffer($documents[$path]['buffer'], $content);
            $loading = false;
            $dirty = false;
        }
    }

    ($activateDocument)($path, $line);
};

$showInSecondary = function (string $path) use (
    $secondaryEditor,
    $secondaryLabel,
    $secondaryGroup,
    &$documents,
    &$secondaryFile,
    &$splitVisible,
    $window,
): void {
    $path = realpath($path) ?: $path;

    if (!isset($documents[$path])) {
        $window->toast('Fichier non ouvert : ' . basename($path));
        return;
    }

    $document = $documents[$path];
    $secondaryEditor->useBuffer($document['buffer'], $document['language']);
    $secondaryFile = $path;
    $secondaryLabel->text('Vue secondaire : ' . basename($path));
    $secondaryGroup->visible(true);
    $splitVisible = true;
};

$secondaryEditor->onChanged(function (CodeEditor $view, RawBuffer $buffer) use (
    &$documents,
    &$secondaryFile,
    &$currentFile,
    $updateTab,
    $window,
): void {
    if ($buffer !== $view->buffer() || $secondaryFile === null) {
        return;
    }

    if (!isset($documents[$secondaryFile])) {
        return;
    }

    $documents[$secondaryFile]['dirty'] = true;
    $documents[$secondaryFile]['content'] = $view->text();
    $updateTab($secondaryFile, true);

    if ($currentFile === $secondaryFile) {
        $window->subtitle(basename($secondaryFile) . ' •');
    }
});

$secondaryPicker = new QuickPick(
    $window,
    'Ouvrir dans la vue secondaire…',
    function (array $labels, string $query): array {
        if ($query === '') {
            return $labels;
        }

        return array_values(array_filter(
            $labels,
            static fn (string $label): bool => stripos($label, $query) !== false,
        ));
    },
    function (array $item) use (&$showInSecondary): void {
        $showInSecondary($item['label']);
    },
);

$chooseSecondary = function () use (
    $secondaryPicker,
    &$documentOrder,
): void {
    if ($documentOrder === []) {
        return;
    }

    $secondaryPicker->present(array_map(
        static fn (string $path): array => [
            'label' => $path,
            'detail' => basename($path),
        ],
        $documentOrder,
    ));
};

$secondaryChooseButton->onClicked($chooseSecondary);

$secondaryCloseButton->onClicked(function () use (
    $secondaryEditor,
    $secondaryEmpty,
    $secondaryLabel,
    $secondaryGroup,
    &$secondaryFile,
    &$splitVisible,
): void {
    $secondaryFile = null;
    $secondaryEditor->useBuffer($secondaryEmpty, 'php');
    $secondaryLabel->text('Vue secondaire : aucun fichier');
    $secondaryGroup->visible(false);
    $splitVisible = false;
});

$recentPicker = new QuickPick(
    $window,
    'Fichiers récents…',
    function (array $labels, string $query): array {
        if ($query === '') {
            return $labels;
        }

        return array_values(array_filter(
            $labels,
            static fn (string $label): bool => stripos($label, $query) !== false,
        ));
    },
    function (array $item) use ($openFile): void {
        $openFile($item['label']);
    },
);

$showRecentFiles = function () use ($recentPicker, $recentFiles, $window): void {
    $paths = $recentFiles->all();

    if ($paths === []) {
        $window->toast('Aucun fichier récent');
        return;
    }

    $recentPicker->present(array_map(
        static fn (string $path): array => [
            'label' => $path,
            'detail' => basename($path),
        ],
        $paths,
    ));
};

$clearRecentFiles = function () use ($recentFiles, $window): void {
    $recentFiles->clear();
    $window->toast('Fichiers récents effacés');
};

$openFileDialog = function () use ($window, $openFile, &$currentFile, $root): void {
    $initialFolder = $currentFile !== null ? dirname($currentFile) : $root;

    FilePicker::open(
        $window->raw()->handle(),
        'Ouvrir un fichier',
        function (string $path) use ($openFile): void {
            $openFile($path);
        },
        $initialFolder,
        [
            'Fichiers PHP' => ['*.php'],
            'Markdown' => ['*.md'],
            'Tous les fichiers' => ['*'],
        ],
    );
};

$copyPath = function () use ($window, &$currentFile): void {
    if ($currentFile === null) {
        $window->toast('Aucun fichier ouvert');
        return;
    }

    Clipboard::setText($currentFile);
    $window->toast('Chemin copié : ' . basename($currentFile));
};

$testNotification = function () use ($app, $window): void {
    $sent = Notification::send(
        $app->raw()->handle(),
        'Cyonima-PHP-IDE',
        'Notification native de test',
    );
    $window->toast($sent ? 'Notification envoyée' : 'Notification indisponible');
};

$openClipboardPath = function () use ($window, $openFile): void {
    Clipboard::readText(function (string $text) use ($window, $openFile): void {
        $text = trim($text);

        if ($text === '' || !is_file($text)) {
            $window->toast('Aucun chemin de fichier dans le presse-papiers');
            return;
        }

        $openFile($text);
    });
};

DropTarget::attach(
    $window->raw()->handle(),
    function (string $path) use ($openFile, $window): void {
        if (is_dir($path)) {
            $window->toast('Dossier déposé : ' . basename($path));
            return;
        }

        $openFile($path);
        $window->toast('Fichier déposé : ' . basename($path));
    },
);

// --- Navigation LSP -------------------------------------------------------
$openLocation = function (array $location) use (
    $openFile,
    $editor,
    &$currentFile,
): void {
    $path = LspClient::uriToPath($location['uri']);

    if ($path === null) {
        return;
    }

    $openFile($path, (int) $location['line'] + 1);

    if ($currentFile === $path) {
        $editor->moveCursorTo(
            (int) $location['line'],
            (int) $location['character'],
        );
    }
};

$navigationPicker = new QuickPick(
    $window,
    'Résultats de navigation…',
    function (array $labels, string $query): array {
        if ($query === '') {
            return $labels;
        }

        return array_values(array_filter(
            $labels,
            static fn (string $label): bool => stripos($label, $query) !== false,
        ));
    },
    function (array $item) use ($openLocation): void {
        $openLocation([
            'uri' => $item['uri'],
            'line' => $item['line'],
            'character' => $item['character'],
        ]);
    },
);

$showLocations = function (array $locations) use (
    $navigationPicker,
    $openLocation,
    $window,
): void {
    if ($locations === []) {
        $window->toast('Aucun résultat LSP');
        return;
    }

    if (count($locations) === 1) {
        $openLocation($locations[0]);
        return;
    }

    $items = [];

    foreach ($locations as $location) {
        $path = LspClient::uriToPath($location['uri']);

        if ($path === null) {
            continue;
        }

        $items[] = [
            'label' => $path . ':' . ((int) $location['line'] + 1)
                . ':' . ((int) $location['character'] + 1),
            'detail' => basename($path),
            'uri' => $location['uri'],
            'line' => $location['line'],
            'character' => $location['character'],
        ];
    }

    $navigationPicker->present($items);
};

$lspPosition = function () use (&$currentFile, $editor): ?array {
    if ($currentFile === null) {
        return null;
    }

    $position = $editor->lspPosition();

    return [
        'uri' => 'file://' . $currentFile,
        'line' => (int) $position['line'],
        'character' => (int) $position['character'],
    ];
};

$goToDefinition = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $window,
    $showLocations,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/definition', [
        'textDocument' => ['uri' => $position['uri']],
        'position' => [
            'line' => $position['line'],
            'character' => $position['character'],
        ],
    ], function (mixed $result) use ($showLocations): void {
        $showLocations(LspClient::normalizeLocations($result));
    });
};

$findReferences = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $window,
    $showLocations,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/references', [
        'textDocument' => ['uri' => $position['uri']],
        'position' => [
            'line' => $position['line'],
            'character' => $position['character'],
        ],
        'context' => ['includeDeclaration' => true],
    ], function (mixed $result) use ($showLocations): void {
        $showLocations(LspClient::normalizeLocations($result));
    });
};

$applyWorkspaceEdit = function (array $edits) use (
    $editor,
    $window,
    $openFile,
    $activateDocument,
    $updateTab,
    &$documents,
    &$currentFile,
    &$dirty,
    &$loading,
): int {
    $origin = $currentFile;
    $changed = 0;

    foreach ($edits as $uri => $fileEdits) {
        $path = LspClient::uriToPath((string) $uri);

        if ($path === null) {
            continue;
        }

        if (!isset($documents[$path])) {
            $openFile($path);
        }

        if (!isset($documents[$path])) {
            continue;
        }

        $content = $path === $currentFile
            ? $editor->text()
            : (string) $documents[$path]['content'];
        $updated = TextEdit::apply($content, $fileEdits);

        if ($updated === $content) {
            continue;
        }

        $documents[$path]['content'] = $updated;
        $documents[$path]['dirty'] = true;
        $updateTab($path, true);
        $changed++;
    }

    if ($origin !== null && isset($documents[$origin])) {
        ($activateDocument)($origin);
    }

    if ($currentFile !== null
        && isset($documents[$currentFile])
        && $documents[$currentFile]['dirty']
    ) {
        $loading = true;
        $editor->loadBuffer(
            $documents[$currentFile]['buffer'],
            (string) $documents[$currentFile]['content'],
        );
        $loading = false;
        $dirty = true;
    }

    if ($changed > 0) {
        $window->toast(
            'Renommage appliqué à ' . $changed . ' fichier(s) — enregistrez pour écrire',
            8000,
        );
    } else {
        $window->toast('Aucune modification LSP');
    }

    return $changed;
};

$renameTarget = null;
$renamePopover = new RenamePopover(
    $editor,
    function (string $newName) use (
        &$renameTarget,
        &$lsp,
        &$lspReady,
        $window,
        $applyWorkspaceEdit,
    ): void {
        if ($renameTarget === null || $lsp === null || !$lspReady) {
            $window->toast('LSP non configuré (CYONIMA_LSP)');
            return;
        }

        $position = $renameTarget;

        $lsp->request('textDocument/rename', [
            'textDocument' => ['uri' => $position['uri']],
            'position' => [
                'line' => $position['line'],
                'character' => $position['character'],
            ],
            'newName' => $newName,
        ], function (mixed $result) use ($applyWorkspaceEdit): void {
            $applyWorkspaceEdit(LspClient::normalizeWorkspaceEdit($result));
        });
    },
);

$renameSymbol = function () use (
    &$lsp,
    &$lspReady,
    &$renameTarget,
    $lspPosition,
    $editor,
    $window,
    $renamePopover,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $renameTarget = $position;
    $renamePopover->open($editor->wordPrefix());
};

$selectionRange = function () use ($editor): array {
    $selection = $editor->lspSelection();

    if ($selection !== null) {
        return $selection;
    }

    $position = $editor->lspPosition();

    return [
        'start' => $position,
        'end' => [
            'line' => $position['line'],
            'character' => $position['character'] + 1,
        ],
    ];
};

$codeActionPicker = new QuickPick(
    $window,
    'Code actions…',
    function (array $labels, string $query): array {
        if ($query === '') {
            return $labels;
        }

        return array_values(array_filter(
            $labels,
            static fn (string $label): bool => stripos($label, $query) !== false,
        ));
    },
    function (array $item) use (
        $applyWorkspaceEdit,
        &$lsp,
        &$lspReady,
        $window,
    ): void {
        if (($item['edits'] ?? []) !== []) {
            $applyWorkspaceEdit($item['edits']);
            return;
        }

        $command = $item['command'] ?? null;

        if (!is_array($command) || $lsp === null || !$lspReady) {
            $window->toast('Code action sans édition applicable');
            return;
        }

        $lsp->executeCommand(
            (string) $command['command'],
            (array) $command['arguments'],
            function (mixed $result) use ($applyWorkspaceEdit, $window): void {
                if (LspClient::looksLikeWorkspaceEdit($result)) {
                    $applyWorkspaceEdit(LspClient::normalizeWorkspaceEdit($result));
                    return;
                }

                $window->toast('Commande LSP exécutée');
            },
        );
    },
);

$codeActions = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $selectionRange,
    $window,
    $codeActionPicker,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/codeAction', [
        'textDocument' => ['uri' => $position['uri']],
        'range' => $selectionRange(),
        'context' => ['diagnostics' => []],
    ], function (mixed $result) use ($codeActionPicker, $window): void {
        $actions = LspClient::normalizeCodeActions($result);

        if ($actions === []) {
            $window->toast('Aucune code action disponible');
            return;
        }

        $items = [];

        foreach ($actions as $action) {
            $items[] = [
                'label' => $action['title'],
                'detail' => $action['kind'],
                'edits' => $action['edits'],
            ];
        }

        $codeActionPicker->present($items);
    });
};

$formatSelection = function () use (
    &$lsp,
    &$lspReady,
    $editor,
    $window,
    $selectionRange,
    $updateTab,
    &$currentFile,
    &$documents,
    &$dirty,
    &$loading,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    if ($currentFile === null || $editor->selection() === null) {
        $window->toast('Sélectionnez du texte à formater');
        return;
    }

    $uri = 'file://' . $currentFile;
    $lsp->request('textDocument/rangeFormatting', [
        'textDocument' => ['uri' => $uri],
        'range' => $selectionRange(),
        'options' => [
            'tabSize' => $editor->tabSize(),
            'insertSpaces' => true,
        ],
    ], function (mixed $result) use (
        $editor,
        $window,
        $currentFile,
        $updateTab,
        &$documents,
        &$dirty,
        &$loading,
    ): void {
        $edits = LspClient::normalizeTextEdits($result);

        if ($edits === []) {
            $window->toast('Aucun formatage LSP');
            return;
        }

        $updated = TextEdit::apply($editor->text(), $edits);

        if ($updated === $editor->text()) {
            return;
        }

        $loading = true;
        $editor->replaceText($updated);
        $loading = false;
        $dirty = true;

        if (isset($documents[$currentFile])) {
            $documents[$currentFile]['content'] = $updated;
            $documents[$currentFile]['dirty'] = true;
        }

        $updateTab($currentFile, true);
        $window->toast('Sélection formatée par le LSP');
    });
};

$documentSymbolPicker = new QuickPick(
    $window,
    'Symboles du document…',
    function (array $labels, string $query): array {
        if ($query === '') {
            return $labels;
        }

        return array_values(array_filter(
            $labels,
            static fn (string $label): bool => stripos($label, $query) !== false,
        ));
    },
    function (array $item) use ($openLocation): void {
        $openLocation([
            'uri' => $item['uri'],
            'line' => $item['line'],
            'character' => $item['character'],
        ]);
    },
);

$hoverAtCursor = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $window,
    $hoverPopover,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/hover', [
        'textDocument' => ['uri' => $position['uri']],
        'position' => [
            'line' => $position['line'],
            'character' => $position['character'],
        ],
    ], function (mixed $result) use ($window, $hoverPopover): void {
        $text = LspClient::normalizeHover($result);

        if ($text === null) {
            $window->toast('Aucune documentation pour ce symbole');
            return;
        }

        $hoverPopover->show($text);
    });
};

$signatureHelp = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $window,
    $hoverPopover,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/signatureHelp', [
        'textDocument' => ['uri' => $position['uri']],
        'position' => [
            'line' => $position['line'],
            'character' => $position['character'],
        ],
        'context' => [
            'triggerKind' => 1,
            'isRetrigger' => false,
        ],
    ], function (mixed $result) use ($window, $hoverPopover): void {
        $help = LspClient::normalizeSignatureHelp($result);

        if ($help === null) {
            $window->toast('Aucune signature disponible');
            return;
        }

        $lines = [];

        foreach ($help['signatures'] as $index => $signature) {
            $prefix = $index === $help['activeSignature'] ? '▶ ' : '  ';
            $lines[] = $prefix . $signature['label'];

            if ($signature['documentation'] !== '') {
                $lines[] = '    ' . $signature['documentation'];
            }
        }

        if ($help['activeParameter'] > 0) {
            $lines[] = '';
            $lines[] = 'Paramètre actif : ' . ($help['activeParameter'] + 1);
        }

        $hoverPopover->show(implode("\n", $lines));
    });
};

$documentSymbols = function () use (
    &$lsp,
    &$lspReady,
    $lspPosition,
    $window,
    $documentSymbolPicker,
): void {
    if ($lsp === null || !$lspReady) {
        $window->toast('LSP non configuré (CYONIMA_LSP)');
        return;
    }

    $position = $lspPosition();

    if ($position === null) {
        return;
    }

    $lsp->request('textDocument/documentSymbol', [
        'textDocument' => ['uri' => $position['uri']],
    ], function (mixed $result) use ($position, $window, $documentSymbolPicker): void {
        $symbols = LspClient::normalizeSymbols($result, $position['uri']);

        if ($symbols === []) {
            $window->toast('Aucun symbole dans ce document');
            return;
        }

        $items = [];

        foreach ($symbols as $symbol) {
            $items[] = [
                'label' => $symbol['name'] . '  (' . ($symbol['line'] + 1) . ')',
                'detail' => $symbol['detail'],
                'uri' => $symbol['uri'],
                'line' => $symbol['line'],
                'character' => $symbol['character'],
            ];
        }

        $documentSymbolPicker->present($items);
    });
};

// --- Session et récupération ----------------------------------------------
$persistSession = function () use (
    $editorSession,
    $storeCurrentDocument,
    $editor,
    &$documents,
    &$currentFile,
    &$dirty,
): void {
    if ($editorSession === null) {
        return;
    }

    ($storeCurrentDocument)();

    foreach ($documents as $path => $document) {
        if (($document['dirty'] ?? false) === true) {
            $editorSession->writeRecovery($path, (string) $document['content']);
        }
    }

    if ($currentFile !== null && $dirty) {
        $editorSession->writeRecovery($currentFile, $editor->text());
    }

    $editorSession->save($documents, $currentFile);
};

$restoreEditorSession = function () use (
    $editorSession,
    $preferences,
    $openFile,
    $activateDocument,
    $editor,
    $window,
    $updateTab,
    &$documents,
    &$currentFile,
    &$dirty,
    &$loading,
): void {
    if ($editorSession === null) {
        return;
    }

    $editorSession->pruneRecoveries(7);
    $session = $editorSession->load();

    foreach ($session['documents'] as $document) {
        if (is_file($document['path'])) {
            $openFile($document['path']);
        }
    }

    $recovered = 0;

    foreach ($editorSession->pendingRecoveries() as $recovery) {
        if (!$recovery['exists']) {
            continue;
        }

        if (!$recovery['changed']) {
            $editorSession->removeRecovery($recovery['path']);
            continue;
        }

        $path = $recovery['path'];

        if (!isset($documents[$path])) {
            $openFile($path);
        }

        if (!isset($documents[$path])) {
            continue;
        }

        $documents[$path]['content'] = $recovery['content'];
        $documents[$path]['dirty'] = true;
        $recovered++;
    }

    $active = $session['active'];

    if ($active !== null && isset($documents[$active])) {
        ($activateDocument)($active);
    }

    if ($currentFile !== null
        && isset($documents[$currentFile])
        && $documents[$currentFile]['dirty']
    ) {
        $loading = true;
        $editor->loadBuffer(
            $documents[$currentFile]['buffer'],
            $documents[$currentFile]['content'],
        );
        $loading = false;
        $dirty = true;
        $updateTab($currentFile, true);
    }

    if ($active !== null && isset($documents[$active])) {
        $document = $documents[$active];
        $editor->moveCursorTo($document['line'], $document['character']);
    }

    if ($recovered > 0 && $preferences->recoveryNotice()) {
        $window->toast(
            $recovered . ' fichier(s) récupéré(s) après un arrêt brutal',
            8000,
        );
    }
};

$clearRecoveries = function () use ($editorSession, $window): void {
    if ($editorSession === null) {
        $window->toast('Aucun projet ouvert');
        return;
    }

    $removed = $editorSession->clearRecoveries();
    $window->toast($removed . ' sauvegarde(s) de récupération effacée(s)');
};

$clearSession = function () use ($editorSession, $window): void {
    if ($editorSession === null) {
        $window->toast('Aucun projet ouvert');
        return;
    }

    $editorSession->clear();
    $window->toast('Session d’édition effacée');
};

$lastSessionSnapshot = 0.0;
$lastRecoverySnapshot = 0.0;

if ($editorSession !== null && !$auto) {
    Loop::onTick(function () use (
        $editorSession,
        $preferences,
        $storeCurrentDocument,
        $editor,
        &$documents,
        &$currentFile,
        &$dirty,
        &$lastSessionSnapshot,
        &$lastRecoverySnapshot,
    ): void {
        $now = Loop::now();

        if ($preferences->autosaveEnabled()
            && $now - $lastRecoverySnapshot >= $preferences->autosaveInterval() * 1000.0
        ) {
            foreach ($documents as $path => $document) {
                if (($document['dirty'] ?? false) === true) {
                    $editorSession->writeRecovery($path, (string) $document['content']);
                }
            }

            if ($currentFile !== null && $dirty) {
                $editorSession->writeRecovery($currentFile, $editor->text());
            }

            $lastRecoverySnapshot = $now;
        }

        if ($preferences->restoreSession() && $now - $lastSessionSnapshot >= 5000.0) {
            ($storeCurrentDocument)();
            $editorSession->save($documents, $currentFile);
            $lastSessionSnapshot = $now;
        }
    });
}

$quickOpen = new QuickOpen($window, $root, function (string $path) use ($openFile): void {
    $openFile($path);
});

$symbolSearch = new SymbolSearch(
    $window,
    $explorerRoots,
    function (string $path, int $line) use ($root, $openFile): void {
        $absolute = str_starts_with($path, '/')
            ? $path
            : $root . DIRECTORY_SEPARATOR . $path;
        $openFile($absolute, $line);
    },
);

$commandPalette = null;

$diagnostics = new Diagnostics();
$problemsPanel = new ProblemsPanel(function (string $path, int $line) use ($openFile): void {
    $openFile($path, $line);
});
$refreshProblemsTab = null;
$problemsNext = null;
$problemsPrevious = null;

$outputPanel = new OutputPanel();
$outputPanel->append('Cyonima-PHP-IDE prêt', 'IDE');
$showOutput = null;
$showBottomTab = null;

$refreshGit = null;
$diffPanel = new DiffPanel(
    function (string $path) use (
        &$refreshGit,
        &$currentFile,
        &$dirty,
        $openFile,
        $window,
    ): void {
        if ($refreshGit !== null) {
            ($refreshGit)();
        }

        $window->toast('Fichier enregistré : ' . basename($path));

        if ($currentFile !== null
            && !$dirty
            && realpath($currentFile) === realpath($path)) {
            $openFile($path, 0, true);
        }
    },
);
$showDiff = null;

$statusBranch = null;
$gitPanel = null;
$showConflict = null;
$hunkPicker = null;
$hunkMap = [];
$gitPanel = new GitPanel(
    $root,
    function (string $path) use ($openFile): void {
        $openFile($path);
    },
    function (string $branch, int $changes) use (&$statusBranch): void {
        if ($statusBranch !== null) {
            $statusBranch->text($branch);
        }
    },
    function (string $message, bool $error) use ($window, $outputPanel, &$showOutput): void {
        $outputPanel->append($message, 'Git');
        $window->toast($message, $error ? 6000 : 3000);

        if ($error && $showOutput !== null) {
            ($showOutput)();
        }
    },
    function (string $path, string $diff) use ($diffPanel, &$showDiff): void {
        $diffPanel->show($path, $diff);

        if ($showDiff !== null) {
            ($showDiff)();
        }
    },
    function (string $branch) use (&$currentFile, &$dirty, $openFile, $window): void {
        $window->toast('Branche courante : ' . $branch);

        if ($currentFile !== null && !$dirty && is_file($currentFile)) {
            $openFile($currentFile, 0, true);
        }
    },
    function (int $index) use ($window, &$gitPanel, &$hunkPicker, &$hunkMap): void {
        $data = $gitPanel?->hunksAt($index);

        if ($data === null || $data['hunks'] === []) {
            $window->toast('Git : aucun hunk à traiter');
            return;
        }

        if ($hunkPicker === null) {
            $hunkPicker = new QuickPick(
                $window,
                'Hunks Git…',
                static fn (array $labels, string $query): array
                    => QuickOpenMatcher::matchLabels($labels, $query),
                function (array $item) use (&$gitPanel, &$hunkMap): void {
                    $target = $hunkMap[$item['label']] ?? null;

                    if ($target !== null) {
                        $gitPanel?->stageHunkAt($target[0], $target[1]);
                    }
                },
            );
        }

        $hunkMap = [];
        $items = [];

        foreach ($data['hunks'] as $position => $hunk) {
            $label = ($data['staged'] ? 'Désindexer ' : 'Indexer ')
                . $hunk['header'];
            $hunkMap[$label] = [$index, $position];
            $items[] = [
                'label' => $label,
                'detail' => basename($data['path']),
            ];
        }

        $hunkPicker->present($items);
    },
    function (int $index) use ($window, &$gitPanel, $outputPanel, &$showOutput): void {
        $text = $gitPanel?->blameAt($index);

        if ($text === null || trim($text) === '') {
            $window->toast('Git : blame indisponible');
            return;
        }

        $outputPanel->append($text, 'Git blame');

        if ($showOutput !== null) {
            ($showOutput)();
        }
    },
    function (string $path) use (&$showConflict): void {
        if ($showConflict !== null) {
            ($showConflict)($path);
        }
    },
);
$refreshGit = function () use ($gitPanel): void {
    $gitPanel->refresh();
};

$showInlineDiagnostic = function (
    string $path,
    int $line,
    string $message,
    string $source = 'cyonima',
    string $code = '',
) use (
    $diagnostics,
    $editor,
    $window,
    &$currentFile,
    &$refreshProblemsTab,
    &$showBottomTab,
): void {
    $line = max(0, $line);
    $diagnostics->update('file://' . $path, [[
        'range' => ['start' => ['line' => $line, 'character' => 0]],
        'severity' => 1,
        'message' => $message,
        'source' => $source,
        'code' => $code,
    ]]);

    if ($refreshProblemsTab !== null) {
        ($refreshProblemsTab)();
    }

    if ($currentFile !== null && realpath($currentFile) === realpath($path)) {
        $editor->diagnosticLines([$line]);
    }

    if ($showBottomTab !== null) {
        ($showBottomTab)('problems');
    }

    $window->toast('Diagnostic : ' . substr($message, 0, 180), 8000);
};

$compilerDiagnostic = function (CompilerException $exception, string $path) use (
    $showInlineDiagnostic,
): void {
    $message = $exception->getMessage();
    $line = 1;

    if (preg_match('/ligne\s+(\d+)/i', $message, $match) === 1) {
        $line = (int) $match[1];
    }

    $clean = preg_replace('/^ligne\s+\d+\s*:\s*/i', '', $message) ?? $message;
    ($showInlineDiagnostic)($path, $line - 1, $clean, 'cyonima', 'CYN');
};
$afterSave = function (string $path) use (
    $preferences,
    $diagnostics,
    $editor,
    $openFile,
    $window,
    $root,
    &$tooling,
    &$currentFile,
    &$dirty,
    $showInlineDiagnostic,
): void {
    if ($tooling === null || !str_ends_with($path, '.php')) {
        return;
    }

    $lint = function () use (
        $path,
        $preferences,
        $diagnostics,
        $editor,
        $openFile,
        $window,
        $root,
        &$tooling,
        &$currentFile,
        &$dirty,
        $showInlineDiagnostic,
    ): void {
        if (!$preferences->lintOnSave() || $tooling === null) {
            return;
        }

        $process = Process::start($tooling->lintCommand($path), null, null, $root);
        $process->onComplete(function (Process $process) use (
            $path,
            $diagnostics,
            $editor,
            $openFile,
            $window,
            &$currentFile,
            &$dirty,
            $showInlineDiagnostic,
        ): void {
            $result = $process->result();
            $output = $result->output() !== '' ? $result->output() : $result->stderr;

            if ($result->succeeded()) {
                $diagnostics->update('file://' . $path, []);
                $editor->clearDiagnostics();
                return;
            }

            $line = 1;

            if (preg_match('/(?:on line|line)\s+(\d+)/i', $output, $match) === 1) {
                $line = (int) $match[1];
            }

            $showInlineDiagnostic($path, $line - 1, trim($output), 'php -l', 'PHP');
        });
    };

    if (!$preferences->formatOnSave()) {
        $lint();
        return;
    }

    $command = $tooling->formatCommand($path);

    if ($command === null) {
        $lint();
        return;
    }

    $process = Process::start($command, null, null, $root);
    $process->onComplete(function (Process $process) use (
        $path,
        $openFile,
        $window,
        &$currentFile,
        &$dirty,
        $lint,
    ): void {
        if (!$process->result()->succeeded()) {
            $window->toast('Formatage impossible : ' . basename($path), 6000);
        } elseif ($currentFile !== null
            && realpath($currentFile) === realpath($path)
            && !$dirty) {
            $openFile($path, 0, true);
        } else {
            $window->toast('Fichier formaté : ' . basename($path));
        }

        $lint();
    });
};
$conflictPanel = new ConflictPanel(
    function (string $path) use (
        &$gitPanel,
        &$refreshGit,
        &$currentFile,
        &$dirty,
        $openFile,
        $window,
    ): void {
        $gitPanel?->resolve($path);

        if ($refreshGit !== null) {
            ($refreshGit)();
        }

        $window->toast('Conflit résolu : ' . basename($path));

        if ($currentFile !== null
            && !$dirty
            && realpath($currentFile) === realpath($path)) {
            $openFile($path, 0, true);
        }
    },
);
$showGitDiff = function () use ($gitPanel, $diffPanel, &$showDiff): void {
    $diffPanel->show('Projet', $gitPanel->diff());

    if ($showDiff !== null) {
        ($showDiff)();
    }
};

$complete = null;
$intellisenseTimer = null;
$suppressIntellisenseUntil = 0.0;

$editor->onChanged(function (CodeEditor $view, RawBuffer $buffer) use (
    &$dirty,
    &$loading,
    &$currentFile,
    $window,
    $updateTab,
    $updateCursor,
    &$complete,
    &$intellisenseTimer,
    &$suppressIntellisenseUntil,
    &$lsp,
    &$lspReady,
    &$lspVersions,
    &$lspChangeTimer,
    $editor,
    $popup,
): void {
    if ($buffer !== $editor->buffer()) {
        return;
    }

    if ($loading || $currentFile === null) {
        return;
    }

    $dirty = true;
    $window->subtitle(basename($currentFile) . ' •');
    $updateTab($currentFile, true);
    $updateCursor();

    if ($lsp !== null && $lspReady) {
        if ($lspChangeTimer !== null) {
            Loop::cancelTimer($lspChangeTimer);
        }

        $lspChangeTimer = Loop::after(250, function () use (
            &$lspChangeTimer,
            &$lsp,
            &$lspReady,
            &$lspVersions,
            &$currentFile,
            $editor,
        ): void {
            $lspChangeTimer = null;

            if ($lsp === null || !$lspReady || $currentFile === null) {
                return;
            }

            $version = ($lspVersions[$currentFile] ?? 1) + 1;
            $lspVersions[$currentFile] = $version;
            $lsp->didChange('file://' . $currentFile, $editor->text(), $version);
        });
    }

    if (Loop::now() < $suppressIntellisenseUntil) {
        return;
    }

    // Filtrage local tant que le préfixe s'allonge : aucune nouvelle requête.
    if ($popup->active() && $popup->filterByPrefix($editor->wordPrefix())) {
        if ($intellisenseTimer !== null) {
            Loop::cancelTimer($intellisenseTimer);
        }

        $intellisenseTimer = Loop::after(90, function () use (&$intellisenseTimer, $popup): void {
            $intellisenseTimer = null;
            $popup->present();
        });

        return;
    }

    if ($intellisenseTimer !== null) {
        Loop::cancelTimer($intellisenseTimer);
    }

    $intellisenseTimer = Loop::after(180, function () use (
        &$intellisenseTimer,
        &$complete,
        &$suppressIntellisenseUntil,
        $editor,
    ): void {
        $intellisenseTimer = null;

        if (Loop::now() < $suppressIntellisenseUntil) {
            return;
        }

        if ($complete === null) {
            return;
        }

        $prefix = $editor->wordPrefix();
        $before = $editor->charBeforeCursor();
        $memberAccess = in_array($before, [46, 62, 58, 92], true); // . > : \\

        if (strlen($prefix) < 2 && !$memberAccess) {
            return;
        }

        $complete(true);
    });
});

$tooling = null;
$afterSave = null;
$saveDocument = function (string $path) use (
    $editor,
    $window,
    $updateTab,
    $refreshGit,
    $symbolSearch,
    $editorSession,
    &$documents,
    &$currentFile,
    &$dirty,
    &$afterSave,
): bool {
    if (!isset($documents[$path])) {
        return false;
    }

    $isCurrent = $path === $currentFile;
    $content = $isCurrent
        ? $editor->text()
        : (string) ($documents[$path]['content'] ?? '');

    if (file_put_contents($path, $content) === false) {
        $window->toast('Écriture impossible : ' . basename($path), 6000);
        return false;
    }

    if ($isCurrent) {
        $editor->buffer()->setModified(false);
        $dirty = false;
        $window->subtitle(basename($path));
    }

    $documents[$path]['content'] = $content;
    $documents[$path]['dirty'] = false;
    $symbolSearch->invalidate($path);
    $updateTab($path, false);
    $refreshGit();

    if ($editorSession !== null) {
        $editorSession->removeRecovery($path);
    }

    $window->toast('Enregistré : ' . basename($path));

    if ($afterSave !== null) {
        ($afterSave)($path);
    }

    return true;
};

$save = function () use (&$currentFile, $window, $saveDocument): bool {
    if ($currentFile === null) {
        $window->toast('Aucun fichier ouvert');
        return false;
    }

    return ($saveDocument)($currentFile);
};

$saveAll = function () use (
    &$documentOrder,
    &$documents,
    $saveDocument,
    $window,
): bool {
    $paths = [];

    foreach ($documentOrder as $path) {
        if (isset($documents[$path]) && ($documents[$path]['dirty'] ?? false) === true) {
            $paths[] = $path;
        }
    }

    if ($paths === []) {
        $window->toast('Aucun document modifié');
        return false;
    }

    $saved = 0;

    foreach ($paths as $path) {
        if (($saveDocument)($path)) {
            $saved++;
        }
    }

    if ($saved === count($paths)) {
        $window->toast($saved . ' document(s) enregistré(s)');
    }

    return $saved === count($paths);
};

$closeOtherDocuments = function () use (
    &$documentOrder,
    &$documents,
    &$currentFile,
    $closeDocument,
    $window,
): void {
    $others = array_values(array_filter(
        $documentOrder,
        static fn (string $path): bool => $path !== $currentFile,
    ));

    if ($others === []) {
        $window->toast('Aucun autre onglet');
        return;
    }

    foreach ($others as $path) {
        if (isset($documents[$path]) && ($documents[$path]['dirty'] ?? false) === true) {
            $window->toast('Enregistrez ou fermez les onglets modifiés avant de fermer les autres', 6000);
            return;
        }
    }

    foreach ($others as $path) {
        ($closeDocument)($path);
    }

    $window->toast('Autres onglets fermés');
};

$closeAllDocuments = function () use (
    &$documentOrder,
    &$documents,
    $closeDocument,
    $window,
): void {
    $paths = array_values($documentOrder);

    if ($paths === []) {
        $window->toast('Aucun onglet ouvert');
        return;
    }

    foreach ($paths as $path) {
        if (isset($documents[$path]) && ($documents[$path]['dirty'] ?? false) === true) {
            $window->toast('Enregistrez ou fermez les onglets modifiés avant de tout fermer', 6000);
            return;
        }
    }

    foreach ($paths as $path) {
        ($closeDocument)($path);
    }

    $window->toast('Tous les onglets sont fermés');
};

$saveAs = function () use (
    $editor,
    $secondaryEditor,
    $window,
    $updateTab,
    $refreshGit,
    $symbolSearch,
    $editorSession,
    $renderTabs,
    &$lsp,
    &$lspReady,
    &$documents,
    &$documentOrder,
    &$currentFile,
    &$dirty,
    &$lspDocuments,
    &$lspVersions,
): void {
    if ($currentFile === null) {
        $window->toast('Aucun fichier ouvert');
        return;
    }

    $old = $currentFile;

    FilePicker::save(
        $window->raw()->handle(),
        'Enregistrer sous',
        function (string $path) use (
            $editor,
            $window,
            $updateTab,
            $refreshGit,
            $symbolSearch,
            $editorSession,
            $renderTabs,
            $secondaryEditor,
            $lsp,
            $lspReady,
            $old,
            &$documents,
            &$documentOrder,
            &$currentFile,
            &$dirty,
            &$lspDocuments,
            &$lspVersions,
        ): void {
            $path = realpath($path) ?: $path;
            $content = $editor->text();

            if ($path !== $old
                && isset($documents[$path])
                && $documents[$path]['dirty']) {
                $window->toast('Un autre onglet modifié utilise déjà ce chemin');
                return;
            }

            if (file_put_contents($path, $content) === false) {
                $window->toast('Écriture impossible : ' . basename($path));
                return;
            }

            if ($lsp !== null && $lspReady) {
                if (isset($lspDocuments[$old])) {
                    $lsp->didClose('file://' . $old);
                    unset($lspDocuments[$old], $lspVersions[$old]);
                }

                if ($path !== $old && isset($lspDocuments[$path])) {
                    $lsp->didClose('file://' . $path);
                    unset($lspDocuments[$path], $lspVersions[$path]);
                }
            }

            if ($editorSession !== null) {
                $editorSession->removeRecovery($old);
            }

            unset($documents[$old]);
            $documentOrder = array_values(array_filter(
                $documentOrder,
                static fn (string $candidate): bool => $candidate !== $old && $candidate !== $path,
            ));
            $documentOrder[] = $path;

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $language = match ($extension) {
                'php' => 'php',
                'md' => 'markdown',
                'json' => 'json',
                'css' => 'css',
                'svg', 'xml' => 'xml',
                'js' => 'js',
                'html' => 'html',
                'sh' => 'sh',
                'txt' => 'text',
                default => 'php',
            };

            $buffer = $editor->buffer();
            $editor->useBuffer($buffer, $language);
            $secondaryEditor->useBuffer($buffer, $language);
            $documents[$path] = [
                'path' => $path,
                'content' => $content,
                'dirty' => false,
                'line' => 0,
                'character' => 0,
                'language' => $language,
                'buffer' => $buffer,
            ];

            $currentFile = $path;
            $dirty = false;
            $symbolSearch->invalidate($path);
            $refreshGit();

            if ($lsp !== null && $lspReady) {
                $lsp->didOpen('file://' . $path, $language, $content);
                $lspDocuments[$path] = true;
                $lspVersions[$path] = 1;
            }

            $window->subtitle(basename($path));
            $updateTab($path, false);
            ($renderTabs)();
            $window->toast('Enregistré sous : ' . basename($path));
        },
        basename($old),
        dirname($old),
        [
            'Fichiers PHP' => ['*.php'],
            'Markdown' => ['*.md'],
            'Tous les fichiers' => ['*'],
        ],
    );
};

$exportPdf = function () use (
    $app,
    $editor,
    $window,
    $root,
    &$currentFile,
): void {
    $initialName = $currentFile === null
        ? 'document.pdf'
        : pathinfo($currentFile, PATHINFO_FILENAME) . '.pdf';
    $initialFolder = $currentFile === null ? $root : dirname($currentFile);

    FilePicker::save(
        $window->raw()->handle(),
        'Exporter le document en PDF',
        function (string $path) use ($app, $editor, $window): void {
            if (!str_ends_with(strtolower($path), '.pdf')) {
                $path .= '.pdf';
            }

            try {
                PdfDocument::fromMarkdown($path, $editor->text());
            } catch (\Throwable $exception) {
                Errors::report($exception, 'pdf-export');
                $window->toast('Export PDF impossible : ' . basename($path));
                return;
            }

            Notification::send(
                $app->raw()->handle(),
                'Export PDF terminé',
                basename($path),
            );
            $window->toast('PDF exporté : ' . basename($path));
        },
        $initialName,
        $initialFolder,
        [
            'Documents PDF' => ['*.pdf'],
            'Tous les fichiers' => ['*'],
        ],
    );
};

$run = function () use ($editor, $terminal, $window, $save, $outputPanel, $requireTrust, &$currentFile): void {
    if (!$requireTrust()) {
        return;
    }

    if ($currentFile !== null && str_ends_with($currentFile, '.php')) {
        $save();
        $terminal->write('php ' . escapeshellarg($currentFile) . "\n");
        $outputPanel->append('php ' . $currentFile . ' (terminal)', 'Exécuter');
        return;
    }

    $temp = tempnam(sys_get_temp_dir(), 'cyonima_');
    file_put_contents($temp, $editor->text());
    $terminal->write('php ' . escapeshellarg($temp) . "\n");
    $outputPanel->append('php ' . $temp . ' (terminal)', 'Exécuter');
    $window->toast('Script temporaire exécuté');
};

$compileNativeFile = function () use (
    $window,
    $save,
    $outputPanel,
    $requireTrust,
    $compilerDiagnostic,
    &$showOutput,
    &$currentFile,
    $root,
    $hasProject,
): void {
    if (!$requireTrust()) {
        return;
    }

    if (!$hasProject) {
        $window->toast('Ouvrez un projet pour compiler en natif.');
        return;
    }

    if ($currentFile === null || !str_ends_with($currentFile, '.php')) {
        $window->toast('Ouvrez un fichier PHP pour le compiler en natif.');
        return;
    }

    if (!$save()) {
        return;
    }

    if ($showOutput !== null) {
        ($showOutput)();
    }

    $outputPanel->append('Compilation native : ' . $currentFile, 'Compiler');
    $compiler = new PhpCompiler($root);

    try {
        $result = $compiler->compile($currentFile, null, 'elf');
        $binary = (string) $result['binaryPath'];
        $outputPanel->append('ELF : ' . $binary, 'Compiler');
        $window->toast('Binaire natif : ' . basename($binary), 8000);
        return;
    } catch (CompilerException $exception) {
        $reason = $exception->getMessage();
        $outputPanel->append('ELF impossible : ' . $reason, 'Compiler');
        $compilerDiagnostic($exception, $currentFile);
    }

    try {
        $fallback = $compiler->compile($currentFile, null, 'c');
        $cPath = (string) $fallback['cPath'];
        $outputPanel->append('C généré : ' . $cPath, 'Compiler');
        $window->toast(
            'ELF impossible (' . substr($reason, 0, 140) . ') — C généré : ' . basename($cPath),
            10000,
        );
    } catch (CompilerException $exception) {
        $outputPanel->append('Échec : ' . $exception->getMessage(), 'Compiler');
        $compilerDiagnostic($exception, $currentFile);
        $window->toast('Compilation native : ' . substr($exception->getMessage(), 0, 220), 10000);
    }
};

$toggleBreakpoint = function () use (
    $breakpoints,
    $editor,
    $window,
    $refreshBreakpoints,
    &$currentFile,
    &$syncToolbar,
): void {
    if ($currentFile === null || !str_ends_with($currentFile, '.php')) {
        $window->toast('Ouvrez un fichier PHP pour poser un point d’arrêt');
        return;
    }

    $line = $editor->cursor()['line'] + 1;
    $active = $breakpoints->toggle($currentFile, $line);
    ($refreshBreakpoints)();

    if ($syncToolbar !== null) {
        ($syncToolbar)();
    }

    $window->toast(
        ($active ? 'Point d’arrêt ajouté' : 'Point d’arrêt retiré')
        . ' : ' . basename($currentFile) . ':' . $line,
    );
};

$runConfigured = function () use (
    $window,
    $save,
    $terminal,
    $outputPanel,
    $requireTrust,
    $compilerDiagnostic,
    &$showOutput,
    $root,
    $hasProject,
    &$currentFile,
    $runConfigs,
): void {
    if (!$requireTrust()) {
        return;
    }

    if (!$hasProject || $runConfigs === null) {
        $window->toast('Ouvrez un projet pour utiliser une configuration.');
        return;
    }

    $configuration = $runConfigs->active();

    if ($configuration === null) {
        $window->toast('Aucune configuration d’exécution.');
        return;
    }

    $entry = $runConfigs->entryPath();

    if ($entry === null || !is_file($entry)) {
        $window->toast('Fichier d’entrée introuvable : ' . $configuration['entry']);
        return;
    }

    if ($currentFile !== null) {
        $save();
    }

    if ($showOutput !== null) {
        ($showOutput)();
    }

    $directory = trim((string) $configuration['workingDirectory']);
    $workdir = $directory === ''
        ? $root
        : rtrim($root, '/') . '/' . ltrim($directory, '/');

    if (!is_dir($workdir)) {
        $workdir = $root;
    }

    $environment = RunConfiguration::parseEnvironment(
        (string) $configuration['environment'],
    );
    $envArguments = [];

    foreach ($environment as $name => $value) {
        $envArguments[] = escapeshellarg($name . '=' . $value);
    }

    $prefix = 'cd -- ' . escapeshellarg($workdir) . ' && ';

    if ($envArguments !== []) {
        $prefix .= 'env ' . implode(' ', $envArguments) . ' ';
    }

    $arguments = trim((string) $configuration['arguments']);
    $suffix = $arguments === '' ? '' : ' ' . $arguments;
    $name = (string) $configuration['name'];

    if ($configuration['type'] !== 'native') {
        $command = $prefix . 'php ' . escapeshellarg($entry) . $suffix;
        $terminal->write($command . "\n");
        $outputPanel->append($command, 'Exécuter');
        $window->toast('Exécution : ' . $name);
        return;
    }

    $compiler = new PhpCompiler($root, (array) $configuration['modules']);
    $package = $configuration['package'] !== 'none'
        ? (string) $configuration['package']
        : null;

    try {
        $result = $compiler->compile($entry, null, 'elf', $package);
    } catch (CompilerException $exception) {
        $outputPanel->append('Exécution native impossible : ' . $exception->getMessage(), 'Compiler');
        $compilerDiagnostic($exception, $entry);
        $window->toast('Exécution native : ' . substr($exception->getMessage(), 0, 220), 10000);
        return;
    }

    if ($package !== null) {
        $window->toast('Paquet généré : ' . basename((string) ($result['packagePath'] ?? $result['binaryPath'])), 8000);
        return;
    }

    $binary = (string) $result['binaryPath'];
    $command = $prefix . escapeshellarg($binary) . $suffix;
    $terminal->write($command . "\n");
    $outputPanel->append($command, 'Exécuter');
    $window->toast('Exécution native : ' . $name, 5000);
};

$compileConfigured = function () use (
    $window,
    $save,
    $outputPanel,
    $requireTrust,
    $compilerDiagnostic,
    &$showOutput,
    $root,
    $hasProject,
    &$currentFile,
    $runConfigs,
): void {
    if (!$requireTrust()) {
        return;
    }

    if (!$hasProject || $runConfigs === null) {
        $window->toast('Ouvrez un projet pour compiler.');
        return;
    }

    $configuration = $runConfigs->active();

    if ($configuration === null) {
        $window->toast('Aucune configuration d’exécution.');
        return;
    }

    $entry = $runConfigs->entryPath();

    if ($entry === null || !is_file($entry)) {
        $window->toast('Fichier d’entrée introuvable : ' . $configuration['entry']);
        return;
    }

    if ($currentFile !== null) {
        $save();
    }

    if ($showOutput !== null) {
        ($showOutput)();
    }

    $outputPanel->append('Compilation : ' . $configuration['name'], 'Compiler');
    $compiler = new PhpCompiler($root, (array) $configuration['modules']);
    $package = $configuration['package'] !== 'none'
        ? (string) $configuration['package']
        : null;

    try {
        $result = $compiler->compile($entry, null, 'elf', $package);
        $path = (string) ($result['packagePath'] ?? $result['binaryPath']);
        $outputPanel->append('Sortie : ' . $path, 'Compiler');
        $window->toast('Compilation réussie : ' . basename($path), 8000);
    } catch (CompilerException $exception) {
        $outputPanel->append('Échec : ' . $exception->getMessage(), 'Compiler');
        $compilerDiagnostic($exception, $entry);
        $window->toast('Compilation : ' . substr($exception->getMessage(), 0, 220), 10000);
    }
};

$tooling = $hasProject ? new PhpTooling($root) : null;

$showToolOutput = function (string $title, string $output) use (
    $outputPanel,
    &$showOutput,
): void {
    if ($showOutput !== null) {
        ($showOutput)();
    }

    $outputPanel->append($title, 'Outil');

    if (trim($output) !== '') {
        $outputPanel->append($output, 'Outil');
    }
};

$lintCurrent = function () use (
    $tooling,
    $save,
    $window,
    $diagnostics,
    $editor,
    $showToolOutput,
    $showInlineDiagnostic,
    &$currentFile,
): void {
    if ($tooling === null || $currentFile === null || !str_ends_with($currentFile, '.php')) {
        $window->toast('Ouvrez un fichier PHP dans un projet.');
        return;
    }

    $save();
    $process = Process::start($tooling->lintCommand($currentFile));
    $process->onComplete(function (Process $process) use (
        $showToolOutput,
        $showInlineDiagnostic,
        $diagnostics,
        $editor,
        $window,
        $currentFile,
    ): void {
        $result = $process->result();
        $output = $result->output() !== '' ? $result->output() : $result->stderr;
        $showToolOutput('php -l : ' . basename($currentFile), $output);

        if ($result->succeeded()) {
            $diagnostics->update('file://' . $currentFile, []);
            $editor->clearDiagnostics();
        } else {
            $line = 1;

            if (preg_match('/(?:on line|line)\s+(\d+)/i', $output, $match) === 1) {
                $line = (int) $match[1];
            }

            $showInlineDiagnostic($currentFile, $line - 1, trim($output), 'php -l', 'PHP');
        }

        $window->toast(
            $result->succeeded() ? 'Syntaxe valide' : 'Erreur de syntaxe',
            $result->succeeded() ? 3000 : 6000,
        );
    });
};

$formatCurrent = function () use (
    $tooling,
    $save,
    $window,
    $openFile,
    $showToolOutput,
    $requireTrust,
    &$currentFile,
): void {
    if (!$requireTrust()) {
        return;
    }

    if ($tooling === null || $currentFile === null || !str_ends_with($currentFile, '.php')) {
        $window->toast('Ouvrez un fichier PHP dans un projet.');
        return;
    }

    $formatter = $tooling->formatter();
    $command = $tooling->formatCommand($currentFile);

    if ($formatter === null || $command === null) {
        $window->toast('Formateur absent : installez Laravel Pint ou php-cs-fixer.');
        return;
    }

    $save();
    $process = Process::start($command);
    $process->onComplete(function (Process $process) use (
        $formatter,
        $showToolOutput,
        $window,
        $openFile,
        $currentFile,
    ): void {
        $result = $process->result();
        $output = $result->output() !== '' ? $result->output() : $result->stderr;
        $showToolOutput($formatter['name'] . ' : ' . basename($currentFile), $output);

        if ($result->succeeded()) {
            $openFile($currentFile, 0, true);
            $window->toast('Fichier formaté avec ' . $formatter['name']);
            return;
        }

        $window->toast('Échec du formatage : ' . substr($output, 0, 220), 8000);
    });
};

$analyseProject = function () use (
    $tooling,
    $window,
    $root,
    $showToolOutput,
    $requireTrust,
): void {
    if (!$requireTrust()) {
        return;
    }

    if ($tooling === null) {
        $window->toast('Ouvrez un projet pour lancer l’analyse.');
        return;
    }

    $analyser = $tooling->analyser();
    $command = $tooling->analyseCommand();

    if ($analyser === null || $command === null) {
        $window->toast('Analyseur absent : installez PHPStan ou Psalm.');
        return;
    }

    $process = Process::start($command);
    $process->onComplete(function (Process $process) use (
        $analyser,
        $showToolOutput,
        $window,
        $root,
    ): void {
        $result = $process->result();
        $output = $result->output();

        if ($output === '') {
            $output = $result->stderr;
        }

        $showToolOutput(
            $analyser['name'] . ' : ' . basename($root),
            $output === '' ? 'Aucun problème détecté.' : $output,
        );
        $window->toast(
            $result->succeeded() ? 'Analyse réussie' : 'Analyse : problèmes détectés',
            $result->succeeded() ? 4000 : 8000,
        );
    });
};

$preferencesWindow = null;
$preferencesApplied = function (Preferences $updated) use ($editor): void {
    $editor->tabWidth($updated->editorTabWidth());
};
$openPreferences = function () use (
    $app,
    $preferences,
    $window,
    $preferencesApplied,
    &$preferencesWindow,
): void {
    if ($preferencesWindow !== null) {
        $preferencesWindow->present();
        return;
    }

    $preferencesWindow = new PreferencesWindow(
        $app,
        $preferences,
        function (Preferences $updated) use ($preferencesApplied, $window): void {
            ($preferencesApplied)($updated);
            $window->toast('Préférences appliquées');
        },
        function () use (&$preferencesWindow): void {
            $preferencesWindow = null;
        },
    );
    $preferencesWindow->present();
};

$runConfigWindow = null;
$openRunConfigs = function () use (
    $app,
    $window,
    $hasProject,
    $runConfigs,
    &$runConfigWindow,
): void {
    if (!$hasProject || $runConfigs === null) {
        $window->toast('Ouvrez un projet pour configurer les exécutions.');
        return;
    }

    if ($runConfigWindow !== null) {
        $runConfigWindow->present();
        return;
    }

    $runConfigWindow = new RunConfigWindow(
        $app,
        $runConfigs,
        function () use ($window): void {
            $window->toast('Configurations enregistrées');
        },
        function () use (&$runConfigWindow): void {
            $runConfigWindow = null;
        },
    );
    $runConfigWindow->present();
};

// --- LSP optionnel ---------------------------------------------------------
$lspCommand = getenv('CYONIMA_LSP');
if ($lspCommand !== false && trim($lspCommand) !== '') {
    $lsp = LspClient::start(preg_split('/\s+/', trim($lspCommand)) ?: []);
    $lsp->attach();
    $lsp->on('textDocument/publishDiagnostics', function (array $params) use (
        $window,
        $diagnostics,
        $problemsPanel,
        &$refreshProblemsTab,
        &$diagnosticCount,
    ): void {
        $incoming = is_array($params['diagnostics'] ?? null) ? $params['diagnostics'] : [];
        $diagnosticCount += count($incoming);

        $diagnostics->update((string) ($params['uri'] ?? ''), $incoming);
        $problemsPanel->set($diagnostics->all());

        if ($refreshProblemsTab !== null) {
            ($refreshProblemsTab)();
        }

        if ($diagnostics->count() > 0) {
            $window->toast('LSP : ' . $diagnostics->summary(), 4000);
        }
    });
    $lsp->initialize('file://' . $root, function () use ($window, &$lspReady): void {
        $lspReady = true;
        $window->toast('LSP prêt');
    });
}

$complete = function (bool $auto = false) use (
    $editor,
    $lsp,
    $popup,
    &$lspReady,
    &$currentFile,
    &$completionItems,
    &$suppressIntellisenseUntil,
    &$intellisenseTimer,
): void {
    if ($currentFile === null) {
        return;
    }

    $prefix = $editor->wordPrefix();
    $caret = $editor->cursorRect();

    $insert = function (array $item) use (
        $editor,
        &$suppressIntellisenseUntil,
        &$intellisenseTimer,
    ): void {
        $suppressIntellisenseUntil = Loop::now() + 400;

        if ($intellisenseTimer !== null) {
            Loop::cancelTimer($intellisenseTimer);
            $intellisenseTimer = null;
        }

        // Longueur courante : le préfixe peut avoir grandi depuis l'affichage.
        $currentPrefix = $editor->wordPrefix();
        $length = function_exists('mb_strlen')
            ? mb_strlen($currentPrefix, 'UTF-8')
            : strlen($currentPrefix);
        $editor->replacePrefix($length, $item['insertText'] ?? $item['label']);
    };

    // Sans serveur LSP : suggestions PHP intégrées.
    if ($lsp === null || !$lspReady) {
        if ($auto && strlen($prefix) < 2) {
            return;
        }

        $items = PhpIntellisense::suggest($prefix);
        $completionItems = count($items);
        if ($items !== []) {
            $popup->show($items, $insert, $caret, $prefix);
        }
        return;
    }

    $cursor = $editor->cursor();

    $lsp->request('textDocument/completion', [
        'textDocument' => ['uri' => 'file://' . $currentFile],
        'position' => ['line' => $cursor['line'], 'character' => $cursor['character']],
    ], function (mixed $result) use (
        $popup,
        $insert,
        $caret,
        $prefix,
        &$completionItems,
    ): void {
        $items = LspClient::normalizeCompletion($result);

        // Repli local si le serveur ne propose rien.
        if ($items === [] && $prefix !== '') {
            $items = PhpIntellisense::suggest($prefix);
        }

        $completionItems = count($items);
        if ($items === []) {
            return;
        }

        $popup->show($items, $insert, $caret, $prefix);
    });
};

$editor->onKeyPressed(function (CodeEditor $editor, int $keyval, int $state) use (
    $popup,
    $complete,
    $updateCursor,
    $save,
    $saveAs,
    $saveAll,
    $openFileDialog,
    $run,
    $compileNativeFile,
    $toggleBreakpoint,
    $closeTab,
    $nextTab,
    $quickOpen,
    $symbolSearch,
    $findBar,
    $togglePreview,
    $toggleSplit,
    $foldCurrent,
    $unfoldAll,
    $goToDefinition,
    $findReferences,
    $renameSymbol,
    $codeActions,
    $formatSelection,
    $hoverAtCursor,
    $signatureHelp,
    $documentSymbols,
    &$commandPalette,
    &$problemsNext,
    &$problemsPrevious,
    &$newFileAction,
    &$newFolderAction,
): bool {
    Loop::after(0, $updateCursor);

    $control = ($state & 4) !== 0; // GDK_CONTROL_MASK
    $shift = ($state & 1) !== 0;   // GDK_SHIFT_MASK

    if ($keyval === 0xffbf) { // F2
        $renameSymbol();
        return true;
    }

    if ($keyval === 0xffc9) { // F12 / Maj+F12
        $shift ? $findReferences() : $goToDefinition();
        return true;
    }

    if ($keyval === 0xffc5) { // F8 / Maj+F8
        if ($shift) {
            $problemsPrevious !== null ? $problemsPrevious() : null;
        } else {
            $problemsNext !== null ? $problemsNext() : null;
        }

        return true;
    }

    if ($control) {
        if ($keyval === 0x73) { // Ctrl+S / Ctrl+Shift+S / Ctrl+Alt+S
            if ($shift) {
                $saveAs();
            } elseif (($state & 8) !== 0) {
                $saveAll();
            } else {
                $save();
            }

            return true;
        }
        if ($keyval === 0x6e) { // Ctrl+N / Ctrl+Shift+N
            if ($shift) {
                if ($newFolderAction !== null) {
                    ($newFolderAction)();
                }
            } elseif ($newFileAction !== null) {
                ($newFileAction)();
            }

            return true;
        }

        if ($keyval === 0x6f && !$shift) { // Ctrl+O
            $openFileDialog();
            return true;
        }
        if ($keyval === 0x7a) { // Ctrl+Z / Ctrl+Shift+Z
            $shift ? $editor->redo() : $editor->undo();
            return true;
        }
        if ($keyval === 0x79) { // Ctrl+Y
            $editor->redo();
            return true;
        }
        if ($keyval === 0x61) { // Ctrl+A
            $editor->selectAll();
            return true;
        }
        if ($keyval === 0x70) { // Ctrl+P / Ctrl+Shift+P
            if ($shift) {
                $commandPalette?->present();
            } else {
                $quickOpen->present();
            }
            return true;
        }
        if ($keyval === 0x74) { // Ctrl+T
            $symbolSearch->present();
            return true;
        }
        if ($keyval === 0x66) { // Ctrl+F
            $findBar->show();
            return true;
        }
        if ($keyval === 0x68) { // Ctrl+H
            $findBar->showReplace();
            return true;
        }
        if ($keyval === 0x76 && $shift) { // Ctrl+Shift+V
            $togglePreview();
            return true;
        }
        if ($keyval === 0x5c) { // Ctrl+\
            $toggleSplit();
            return true;
        }
        if ($keyval === 0x5b && $shift) { // Ctrl+Shift+[
            $foldCurrent();
            return true;
        }
        if ($keyval === 0x5d && $shift) { // Ctrl+Shift+]
            $unfoldAll();
            return true;
        }
        if ($keyval === 0x2e) { // Ctrl+.
            $codeActions();
            return true;
        }
        if ($keyval === 0x6c && ($state & 8) !== 0) { // Ctrl+Alt+L
            $formatSelection();
            return true;
        }
        if ($keyval === 0x69 && !$shift) { // Ctrl+I
            $hoverAtCursor();
            return true;
        }
        if ($keyval === 0x6f && $shift) { // Ctrl+Shift+O
            $documentSymbols();
            return true;
        }
        if ($keyval === 0x20 && $shift) { // Ctrl+Shift+Espace
            $signatureHelp();
            return true;
        }
        if ($keyval === 0x77) { // Ctrl+W
            $closeTab();
            return true;
        }
        if ($keyval === 0xff09 || $keyval === 0xfe20) { // Ctrl+Tab
            $nextTab($shift || $keyval === 0xfe20 ? -1 : 1);
            return true;
        }
        if ($keyval === 0xff56) { // Ctrl+Page_Down
            $nextTab(1);
            return true;
        }
        if ($keyval === 0xff55) { // Ctrl+Page_Up
            $nextTab(-1);
            return true;
        }
    }

    if ($keyval === 0xffc2) { // F5
        $run();
        return true;
    }

    if ($keyval === 0xffc4) { // F7
        $compileNativeFile();
        return true;
    }

    if ($keyval === 0xffc6) { // F9
        $toggleBreakpoint();
        return true;
    }

    if ($control && $keyval === 0x20) { // Ctrl+Espace
        $complete(false);
        return true;
    }

    if (!$popup->visible()) {
        return false;
    }

    return match ($keyval) {
        0xff1b => $popup->hide() ?? true,
        0xff0d, 0xff8d => $popup->chooseCurrent() ?? true,
        0xff52 => $popup->move(-1) ?? true,
        0xff54 => $popup->move(1) ?? true,
        default => false,
    };
});

// --- Débogage --------------------------------------------------------------
$debugPort = (int) (getenv('CYONIMA_XDEBUG_PORT') ?: XdebugClient::DEFAULT_PORT);
$debug = null;

// --- Concepteur d'interface ------------------------------------------------
$designer = null;
$openDesigner = function () use ($app, $root, $hasProject, $window, $openFile, &$designer): void {
    if (!$hasProject) {
        $window->toast('Ouvrez un projet pour utiliser le concepteur.');
        return;
    }

    if ($designer !== null) {
        $designer->present();
        return;
    }

    $designer = new DesignerWindow(
        $app,
        $root,
        function (string $phpPath) use ($openFile, $window): void {
            $openFile($phpPath);
            $window->toast('Formulaire généré : ' . basename($phpPath));
        },
        function () use (&$designer): void {
            $designer = null;
        },
    );

    $designer->present();
};

// --- Éditeur de scènes -----------------------------------------------------
$sceneEditor = null;
$openSceneEditor = function () use ($app, $root, $hasProject, $window, $openFile, &$sceneEditor): void {
    if (!$hasProject) {
        $window->toast('Ouvrez un projet pour utiliser l’éditeur de scènes.');
        return;
    }

    if ($sceneEditor !== null) {
        $sceneEditor->present();
        return;
    }

    $sceneEditor = new SceneEditorWindow(
        $app,
        $root,
        function (string $phpPath) use ($openFile, $window): void {
            $openFile($phpPath);
            $window->toast('Scène exportée : ' . basename($phpPath));
        },
        function () use (&$sceneEditor): void {
            $sceneEditor = null;
        },
    );

    $sceneEditor->present();
};

// --- Export d'application autonome ----------------------------------------
$exportApplication = function (string $format = ProjectBuilder::FORMAT_APPIMAGE) use (
    $app,
    $hasProject,
    $root,
    $cyonimaHome,
    $window,
    $outputPanel,
    $requireTrust,
    &$showOutput,
): void {
    if (!$requireTrust()) {
        return;
    }

    if (!$hasProject) {
        $window->toast('Ouvrez un projet pour exporter une application.');
        return;
    }

    $result = ProjectBuilder::start($cyonimaHome, $root, null, $format);
    $formatLabel = strtoupper($format);

    if (!$result['ok'] || $result['process'] === null) {
        $outputPanel->append($result['message'], 'Export');
        $window->toast($result['message'], 8000);
        return;
    }

    if ($showOutput !== null) {
        ($showOutput)();
    }

    $outputPanel->append(sprintf('Export %s : %s', $formatLabel, $root), 'Export');
    $window->toast($result['message'], 5000);

    $result['process']->onComplete(function ($process) use ($app, $window, $outputPanel, $formatLabel): void {
        $build = $process->result();

        if (trim($build->stdout) !== '') {
            $outputPanel->append($build->stdout, 'Export');
        }

        if (trim($build->stderr) !== '') {
            $outputPanel->append($build->stderr, 'Export');
        }

        $outputPanel->append(sprintf(
            'Terminé avec le code %d en %d ms',
            $build->exitCode,
            (int) $build->durationMs,
        ), 'Export');

        if ($build->succeeded()) {
            $lines = preg_split('/\R/', trim($build->stdout)) ?: [];
            $last = $lines === [] ? '' : (string) end($lines);
            Notification::send(
                $app->raw()->handle(),
                'Export terminé',
                'Application autonome : ' . basename($last),
            );
            $window->toast('Application autonome : ' . basename($last), 10000);
            return;
        }

        $error = trim($build->stderr) !== '' ? trim($build->stderr) : trim($build->stdout);
        Notification::send(
            $app->raw()->handle(),
            'Échec de l’export',
            substr($error, 0, 180),
        );
        $window->toast('Échec de l’export : ' . substr($error, 0, 220), 10000);
    });
};

// --- Barre d'activité ------------------------------------------------------
$activityBar = (new Box(Orientation::VERTICAL, 0))->cssClass('activity-bar');
$activityBar->raw()->setSizeRequest(48, -1);

$explorerButton = (new IconButton('folder-symbolic', 'Explorateur'))->cssClass('active');
$openEditorsButton = (new IconButton('document-open-symbolic', 'Fichiers ouverts'));
$searchButton = (new IconButton('edit-find-symbolic', 'Recherche'));
$outlineButton = (new IconButton('format-justify-left-symbolic', 'Plan du document'));
$gitButton = (new IconButton('view-list-symbolic', 'Git'));
$debugActivity = (new IconButton('applications-engineering-symbolic', 'Débogage'));
$assetsButton = (new IconButton('folder-pictures-symbolic', 'Assets'));
$designerActivity = (new IconButton('applications-graphics-symbolic', 'Concepteur d\'interface'));
$sceneActivity = (new IconButton('applications-games-symbolic', 'Éditeur de scènes'));
$settingsButton = (new IconButton('preferences-system-symbolic', 'Propriétés du projet'));
$activitySpacer = (new Box(Orientation::VERTICAL, 0))->expand(false, true);

$activityBar->append(
    $explorerButton,
    $openEditorsButton,
    $searchButton,
    $outlineButton,
    $gitButton,
    $debugActivity,
    $assetsButton,
    $designerActivity,
    $sceneActivity,
    $activitySpacer,
    $settingsButton,
);

// --- Panneau latéral -------------------------------------------------------
$activePanel = 'explorer';
$browser = (new FileBrowser($explorerRoots, $openFile))->setTreeMode(true);
$outlinePanel = new OutlinePanel(
    function (string $path, int $line) use ($openFile): void {
        $openFile($path, $line);
    },
);

$openEditorsRefresh = null;
$openEditorsPanel = new OpenEditorsPanel(
    function (string $path) use ($openFile): void {
        $openFile($path);
    },
    function (string $path) use ($closeDocument): void {
        ($closeDocument)($path);
    },
);
$openEditorsRefresh = function () use (
    $openEditorsPanel,
    $root,
    &$documentOrder,
    &$documents,
    &$currentFile,
): void {
    $entries = [];
    $rootPrefix = rtrim($root, '/') . '/';

    foreach ($documentOrder as $path) {
        if (!isset($documents[$path])) {
            continue;
        }

        $relative = str_starts_with($path, $rootPrefix)
            ? substr($path, strlen($rootPrefix))
            : basename($path);
        $directory = dirname($relative);
        $entries[] = [
            'path' => $path,
            'name' => basename($path),
            'detail' => $directory === '.' ? '' : $directory,
            'dirty' => ($documents[$path]['dirty'] ?? false) === true,
        ];
    }

    $openEditorsPanel->update($entries, $currentFile);
};

if ($solution !== null && count($explorerRoots) > 1) {
    $window->toast(sprintf(
        'Solution %s : %d racines',
        $solution->name(),
        count($explorerRoots),
    ));
}
$assetPanel = new AssetPanel(
    $root,
    $openFile,
    function (string $message) use ($window): void {
        $window->toast($message);
    },
);
$projectProperties = new ProjectPropertiesPanel(
    $root,
    function (string $license) use ($statusLicense, $window): void {
        $statusLicense->text('Licence : ' . $license);
        $window->toast('Licence du projet mise à jour : ' . $license);
    },
);
$searchPanel = new SearchPanel(
    $explorerRoots,
    function (string $path, int $line) use ($openFile): void {
        $openFile($path, $line);
    },
    function (array $report) use (
        $root,
        $window,
        $openFile,
        $symbolSearch,
        &$currentFile,
        &$dirty,
    ): void {
        if ($report['replacements'] === 0) {
            $window->toast('Aucun remplacement');
            return;
        }

        foreach ($report['files'] as $file) {
            $symbolSearch->invalidate(
                $file['absolute'] ?? $root . DIRECTORY_SEPARATOR . $file['path'],
            );
        }

        $window->toast(sprintf(
            '%d remplacement(s) dans %d fichier(s)',
            $report['replacements'],
            $report['changes'],
        ));

        if ($currentFile === null) {
            return;
        }

        foreach ($report['files'] as $file) {
            $absolute = $file['absolute'] ?? $root . '/' . $file['path'];

            if (realpath($absolute) !== realpath($currentFile)) {
                continue;
            }

            if ($dirty) {
                $window->toast('Fichier courant modifié : non rechargé après remplacement', 8000);
                return;
            }

            $openFile($absolute, 0, true);
            return;
        }
    },
    function (array $report) use ($diffPanel, &$showDiff, $window): void {
        if ($report['replacements'] === 0) {
            $window->toast('Aucun remplacement à prévisualiser');
            return;
        }

        $diffPanel->show('Remplacement projet', $report['diff']);

        if ($showDiff !== null) {
            ($showDiff)();
        }

        $window->toast(sprintf(
            'Aperçu : %d remplacement(s) dans %d fichier(s)',
            $report['replacements'],
            $report['changes'],
        ));
    },
);

$panelTitle = (new Label('EXPLORATEUR'))->cssClass('panel-header')->expand(true, false);
$refreshButton = (new IconButton('view-refresh-symbolic', 'Rafraîchir'))
    ->onClicked(function () use (
        $browser,
        $assetPanel,
        $projectProperties,
        $searchPanel,
        $gitPanel,
        $outlinePanel,
        $editor,
        &$currentFile,
        &$activePanel,
    ): void {
        if ($activePanel === 'outline') {
            $outlinePanel->update($currentFile, $editor->text());
            return;
        }

        if ($activePanel === 'assets') {
            $assetPanel->refresh();
            return;
        }

        if ($activePanel === 'properties') {
            $projectProperties->refresh();
            return;
        }

        if ($activePanel === 'search') {
            $searchPanel->refresh();
            return;
        }

        if ($activePanel === 'git') {
            $gitPanel->refresh();
            return;
        }

        $browser->refresh();
    });
$panelHeader = (new Box(Orientation::HORIZONTAL, 4))
    ->cssClass('panel-header-bar')
    ->append($panelTitle, $refreshButton);

$explorerTools = (new Box(Orientation::HORIZONTAL, 2))->cssClass('explorer-toolbar');
$explorerFilter = (new Entry('Filtrer les fichiers…'))
    ->cssClass('explorer-filter')
    ->expand(true, false)
    ->onChanged(function (Entry $entry) use ($browser): void {
        $browser->setFilter($entry->text());
    });
$browser->onFilterReset(function () use ($explorerFilter): void {
    $explorerFilter->setText('');
});
$explorerPage = (new Box(Orientation::VERTICAL, 0))
    ->append($explorerTools, $explorerFilter, (new ScrolledWindow($browser))->expand())
    ->expand();
$outlinePage = (new ScrolledWindow($outlinePanel))->expand()->visible(false);
$openEditorsPage = (new ScrolledWindow($openEditorsPanel))->expand()->visible(false);
$searchPage = (new ScrolledWindow($searchPanel))->expand()->visible(false);
$gitPage = (new ScrolledWindow($gitPanel))->expand()->visible(false);
$debugPage = (new ScrolledWindow($debugPanel))->expand()->visible(false);
$assetsPage = (new ScrolledWindow($assetPanel))->expand()->visible(false);
$propertiesPage = (new ScrolledWindow($projectProperties))->expand()->visible(false);

$panelPages = (new Box(Orientation::VERTICAL, 0))
    ->append(
        $explorerPage,
        $openEditorsPage,
        $outlinePage,
        $searchPage,
        $gitPage,
        $debugPage,
        $assetsPage,
        $propertiesPage,
    )
    ->expand();

$sidePanel = (new Box(Orientation::VERTICAL, 0))
    ->cssClass('side-panel')
    ->append($panelHeader, $panelPages);
$sidePanel->raw()->setSizeRequest(180, -1);

$sidePanelMap = [
    'explorer' => [$explorerPage, $explorerButton, 'EXPLORER'],
    'open' => [$openEditorsPage, $openEditorsButton, 'FICHIERS OUVERTS'],
    'outline' => [$outlinePage, $outlineButton, 'PLAN'],
    'search' => [$searchPage, $searchButton, 'RECHERCHE'],
    'git' => [$gitPage, $gitButton, 'GIT'],
    'debug' => [$debugPage, $debugActivity, 'DÉBOGAGE'],
    'assets' => [$assetsPage, $assetsButton, 'ASSETS'],
    'properties' => [$propertiesPage, $settingsButton, 'PROPRIÉTÉS'],
];

$showSidePanel = function (string $name) use (
    &$sidePanelMap,
    &$activePanel,
    $panelTitle,
    $searchPanel,
    $assetPanel,
    $projectProperties,
    $gitPanel,
    $outlinePanel,
    $editor,
    &$currentFile,
    &$openEditorsRefresh,
): void {
    if (!isset($sidePanelMap[$name])) {
        return;
    }

    foreach ($sidePanelMap as $key => [$page, $button, $title]) {
        $page->visible($key === $name);

        if ($key === $name) {
            $button->cssClass('active');
        } else {
            $button->removeCssClass('active');
        }
    }

    $panelTitle->text($sidePanelMap[$name][2]);
    $activePanel = $name;

    match ($name) {
        'search' => $searchPanel->focus(),
        'assets' => $assetPanel->refresh(),
        'properties' => $projectProperties->refresh(),
        'git' => $gitPanel->refresh(),
        'outline' => $outlinePanel->update($currentFile, $editor->text()),
        'open' => $openEditorsRefresh !== null ? $openEditorsRefresh() : null,
        default => null,
    };
};

$showExplorer = fn () => $showSidePanel('explorer');
$showOpenEditors = fn () => $showSidePanel('open');
$showOutlinePanel = fn () => $showSidePanel('outline');
$showSearchPanel = fn () => $showSidePanel('search');
$showGitPanel = fn () => $showSidePanel('git');
$showDebugPanel = fn () => $showSidePanel('debug');
$showAssetsPanel = fn () => $showSidePanel('assets');
$showPropertiesPanel = fn () => $showSidePanel('properties');

$explorerButton->onClicked(fn () => $showExplorer());
$openEditorsButton->onClicked(fn () => $showOpenEditors());
$outlineButton->onClicked(fn () => $showOutlinePanel());
$searchButton->onClicked(fn () => $showSearchPanel());
$gitButton->onClicked(fn () => $showGitPanel());
$debugActivity->onClicked(fn () => $showDebugPanel());
$assetsButton->onClicked(fn () => $showAssetsPanel());
$designerActivity->onClicked(fn () => $openDesigner());
$sceneActivity->onClicked(fn () => $openSceneEditor());
$settingsButton->onClicked(fn () => $showPropertiesPanel());

// --- Surveillance du projet ------------------------------------------------
$workspaceWatcher = null;

if (is_dir($root)) {
    $workspaceWatcher = new WorkspaceWatcher($root, function (array $paths) use (
        $browser,
        $symbolSearch,
        $gitPanel,
    ): void {
        $browser->refresh();

        foreach ($paths as $path) {
            $symbolSearch->invalidate($path);
        }

        $gitPanel->refresh();
    });

    $allowWindowClose = false;
    $forceClosePopover = new ConfirmPopover(
        $editor,
        function () use (&$allowWindowClose, $window): void {
            $allowWindowClose = true;
            $window->raw()->close();
        },
        'Fermer sans enregistrer',
    );
    $window->raw()->onCloseRequest(function () use (
        $workspaceWatcher,
        $scrollSync,
        $persistSession,
        $forceClosePopover,
        &$documents,
        &$allowWindowClose,
    ): bool {
        if (!$allowWindowClose) {
            $modified = EditorSession::dirtyPaths($documents);

            if ($modified !== []) {
                $forceClosePopover->open(
                    count($modified) === 1
                        ? 'Un document modifié sera perdu. Fermer quand même ?'
                        : count($modified) . ' documents modifiés seront perdus. Fermer quand même ?',
                );

                return true;
            }
        }

        $workspaceWatcher->cancel();
        $scrollSync->detach();
        ($persistSession)();

        return false;
    });
}

// --- Onglet, éditeur, terminal --------------------------------------------
$breadcrumbBar = (new Box(Orientation::HORIZONTAL, 4))->cssClass('breadcrumb');

/** @var list<Widget> $breadcrumbWidgets */
$breadcrumbWidgets = [];
$outlineFile = null;
$testPanel = null;

$updateBreadcrumbs = function () use (
    $editor,
    $breadcrumbBar,
    $outlinePanel,
    &$testPanel,
    &$breadcrumbWidgets,
    &$currentFile,
    &$outlineFile,
    &$updateBreadcrumbs,
): void {
    foreach ($breadcrumbWidgets as $widget) {
        $breadcrumbBar->remove($widget);
    }

    $breadcrumbWidgets = [];

    if ($currentFile === null) {
        return;
    }

    $text = $editor->text();

    if ($outlineFile !== $currentFile) {
        $outlinePanel->update($currentFile, $text);
        $testPanel?->setCurrentFile($currentFile);
        $outlineFile = $currentFile;
    }

    $cursor = $editor->cursor();
    $crumbs = Breadcrumbs::fromCode($text, $cursor['line']);
    array_unshift($crumbs, [
        'label' => basename($currentFile),
        'line' => 1,
        'kind' => 'file',
    ]);

    $last = count($crumbs) - 1;

    foreach ($crumbs as $index => $crumb) {
        if ($index > 0) {
            $separator = (new Label('›'))->cssClass('breadcrumb-separator');
            $breadcrumbBar->append($separator);
            $breadcrumbWidgets[] = $separator;
        }

        if ($index === $last) {
            $label = (new Label($crumb['label']))->cssClass('breadcrumb-active');
            $breadcrumbBar->append($label);
            $breadcrumbWidgets[] = $label;
            continue;
        }

        $button = (new Button($crumb['label']))
            ->cssClass('breadcrumb-item')
            ->onClicked(function () use ($editor, $crumb, &$updateBreadcrumbs): void {
                $editor->moveCursorToLine($crumb['line'] - 1);
                $editor->grabFocus();

                if ($updateBreadcrumbs !== null) {
                    ($updateBreadcrumbs)();
                }
            });
        $breadcrumbBar->append($button);
        $breadcrumbWidgets[] = $button;
    }
};

$editorArea = (new Box(Orientation::VERTICAL, 0))
    ->append($findBar, $breadcrumbBar, $editorSplit)
    ->expand();

$testPanel = new TestPanel(
    $root,
    function (string $path, int $line) use ($openFile): void {
        $openFile($path, $line);
    },
    function (string $message) use ($window): void {
        $window->toast($message);
    },
);

$panelProblemsTab = (new Button('PROBLÈMES'))->cssClass('panel-tab');
$panelOutputTab = (new Button('SORTIE'))->cssClass('panel-tab');
$panelDiffTab = (new Button('DIFF'))->cssClass('panel-tab');
$panelConflictTab = (new Button('CONFLITS'))->cssClass('panel-tab');
$panelTestsTab = (new Button('TESTS'))->cssClass('panel-tab');
$panelTerminalTab = (new Button('TERMINAL'))->cssClass('panel-tab')->cssClass('active');

$panelTabs = (new Box(Orientation::HORIZONTAL, 0))
    ->cssClass('panel-tabs')
    ->append(
        $panelProblemsTab,
        $panelOutputTab,
        $panelDiffTab,
        $panelConflictTab,
        $panelTestsTab,
        $panelTerminalTab,
    );

$problemsPage = (new ScrolledWindow($problemsPanel))->expand()->visible(false);
$outputPage = $outputPanel->expand()->visible(false);
$diffPage = $diffPanel->expand()->visible(false);
$conflictPage = $conflictPanel->expand()->visible(false);
$testsPage = $testPanel->expand()->visible(false);
$terminalPage = $terminal->expand();

$bottomPages = (new Box(Orientation::VERTICAL, 0))
    ->append(
        $problemsPage,
        $outputPage,
        $diffPage,
        $conflictPage,
        $testsPage,
        $terminalPage,
    )
    ->expand();

$terminalVisible = true;
$terminalPanel = (new Box(Orientation::VERTICAL, 0))
    ->append($panelTabs, $bottomPages)
    ->expand();

$showBottomTab = function (string $tab) use (
    $problemsPage,
    $outputPage,
    $diffPage,
    $conflictPage,
    $testsPage,
    $terminalPage,
    $panelProblemsTab,
    $panelOutputTab,
    $panelDiffTab,
    $panelConflictTab,
    $panelTestsTab,
    $panelTerminalTab,
    $terminalPanel,
    &$terminalVisible,
): void {
    $pages = [
        'problems' => $problemsPage,
        'output' => $outputPage,
        'diff' => $diffPage,
        'conflict' => $conflictPage,
        'tests' => $testsPage,
        'terminal' => $terminalPage,
    ];
    $tabs = [
        'problems' => $panelProblemsTab,
        'output' => $panelOutputTab,
        'diff' => $panelDiffTab,
        'conflict' => $panelConflictTab,
        'tests' => $panelTestsTab,
        'terminal' => $panelTerminalTab,
    ];

    foreach ($pages as $name => $page) {
        $page->visible($name === $tab);
    }

    foreach ($tabs as $name => $button) {
        if ($name === $tab) {
            $button->cssClass('active');
        } else {
            $button->removeCssClass('active');
        }
    }

    $terminalPanel->visible(true);
    $terminalVisible = true;
};

$problemsNext = function () use ($problemsPanel, $showBottomTab, $window): void {
    $showBottomTab('problems');

    if (!$problemsPanel->next()) {
        $window->toast('Aucun problème');
    }
};

$problemsPrevious = function () use ($problemsPanel, $showBottomTab, $window): void {
    $showBottomTab('problems');

    if (!$problemsPanel->previous()) {
        $window->toast('Aucun problème');
    }
};

$panelProblemsTab->onClicked(fn () => $showBottomTab('problems'));
$panelOutputTab->onClicked(fn () => $showBottomTab('output'));
$panelDiffTab->onClicked(fn () => $showBottomTab('diff'));
$panelConflictTab->onClicked(fn () => $showBottomTab('conflict'));
$panelTestsTab->onClicked(fn () => $showBottomTab('tests'));
$panelTerminalTab->onClicked(fn () => $showBottomTab('terminal'));

$showOutput = function () use ($showBottomTab): void {
    ($showBottomTab)('output');
};

$showDiff = function () use ($showBottomTab): void {
    ($showBottomTab)('diff');
};

$showConflict = function (string $path) use (
    $conflictPanel,
    $showBottomTab,
    $window,
): void {
    if (!$conflictPanel->load($path)) {
        $window->toast('Conflit illisible : ' . basename($path));
        return;
    }

    ($showBottomTab)('conflict');
};

$showTests = function () use ($showBottomTab): void {
    ($showBottomTab)('tests');
};

$runTests = function () use ($testPanel, $showBottomTab): void {
    ($showBottomTab)('tests');
    $testPanel->refresh();
    $testPanel->runAll();
};

$runCurrentTests = function () use (
    $testPanel,
    $showBottomTab,
    &$currentFile,
): void {
    ($showBottomTab)('tests');
    $testPanel->refresh();
    $testPanel->runCurrent($currentFile ?? '');
};

$refreshProblemsTab = function () use ($diagnostics, $panelProblemsTab): void {
    $count = $diagnostics->count();
    $panelProblemsTab->label('PROBLÈMES' . ($count > 0 ? ' (' . $count . ')' : ''));
};

$refreshProblemsTab();

$toggleTerminal = function () use ($terminalPanel, &$terminalVisible, $showBottomTab): void {
    $terminalVisible = !$terminalVisible;
    $terminalPanel->visible($terminalVisible);

    if ($terminalVisible) {
        ($showBottomTab)('terminal');
    }
};

$showTerminal = fn () => ($showBottomTab)('terminal');
$newTerminalAction = function () use ($terminal, $showTerminal, $window): void {
    $terminal->newTab();
    ($showTerminal)();
    $terminal->active()->grabFocus();
    $window->toast('Nouveau terminal');
};
$closeTerminalAction = function () use ($terminal, $window): void {
    if (!$terminal->closeActive()) {
        $window->toast('Au moins un terminal doit rester ouvert');
    }
};
$renameTerminalAction = function () use ($terminal): void {
    $terminal->renameActivePrompt();
};
$nextTerminalAction = function () use ($terminal): void {
    $terminal->nextTab();
};
$previousTerminalAction = function () use ($terminal): void {
    $terminal->previousTab();
};

$databaseCommand = function (string $command) use (
    $terminal,
    $cyonimaHome,
    $root,
    $toggleTerminal,
    &$terminalVisible,
    $showBottomTab,
): void {
    if (!$terminalVisible) {
        $toggleTerminal();
    }

    ($showBottomTab)('terminal');

    $terminal->write(
        escapeshellarg(rtrim($cyonimaHome, '/') . '/bin/cyonima')
        . ' ' . $command
        . ' --project=' . escapeshellarg($root)
        . "\n",
    );
};

$mainSplit = (new Paned(Orientation::VERTICAL, 520))
    ->start($editorArea)
    ->end($terminalPanel)
    ->expand();

$mainColumn = (new Box(Orientation::VERTICAL, 0))
    ->append($tabScroll, $mainSplit)
    ->expand();

$workspace = (new Paned(Orientation::HORIZONTAL, 270))
    ->start($sidePanel)
    ->end($mainColumn)
    ->expand()
    ->resizeStart(false)
    ->shrinkStart(true);

$body = (new Box(Orientation::HORIZONTAL, 0))
    ->append($activityBar, $workspace)
    ->expand();

// --- Barre de statut -------------------------------------------------------
$statusProject = (new Label($projectName))->cssClass('status-item');
$statusBranch = (new Label($gitPanel->branch()))->cssClass('status-item');
$statusSpaces = (new Label('Espaces : 4'))->cssClass('status-item');
$statusEncoding = (new Label('UTF-8'))->cssClass('status-item');
$statusPhp = (new Label('PHP 8.3'))->cssClass('status-item');
$statusFiller = (new Label(''))->expand(true, false);

$statusBar = (new Box(Orientation::HORIZONTAL, 0))
    ->cssClass('statusbar')
    ->append(
        $statusProject,
        $statusLicense,
        $statusBranch,
        $statusFiller,
        $statusPos,
        $statusSpaces,
        $statusEncoding,
        $statusPhp,
    );

$toolbarSlot = new Box(Orientation::VERTICAL, 0);
$content = (new Box(Orientation::VERTICAL, 0))->append($toolbarSlot, $body, $statusBar);
$window->content($content);

// --- Barre de titre et actions --------------------------------------------

$debugButton = (new IconButton('applications-engineering-symbolic', 'Déboguer'))->onClicked(function () use (
    $debugPort,
    $window,
    $editor,
    $debugPanel,
    $openFile,
    $showDebugPanel,
    $requireTrust,
    $breakpoints,
    &$debug,
    &$currentFile,
    &$syncToolbar,
): void {
    $showDebugPanel();

    if (($debug === null || !$debug->isConnected()) && !$requireTrust()) {
        return;
    }

    if ($debug !== null && $debug->isConnected()) {
        $debug->run();
        $window->toast('Reprise de l\'exécution');

        if ($syncToolbar !== null) {
            ($syncToolbar)();
        }

        return;
    }

    if ($debug === null) {
        $debug = XdebugClient::listen($debugPort);
        $debug->attach();

        $debug->on('connect', function () use (
            $debug,
            $window,
            $editor,
            $breakpoints,
            &$currentFile,
            &$syncToolbar,
        ): void {
            $configured = false;

            foreach ($breakpoints->all() as $path => $lines) {
                foreach ($lines as $line) {
                    $debug->setBreakpoint('file://' . $path, $line);
                    $configured = true;
                }
            }

            if (!$configured && $currentFile !== null) {
                $debug->setBreakpoint('file://' . $currentFile, $editor->cursor()['line'] + 1);
            }

            if ($syncToolbar !== null) {
                ($syncToolbar)();
            }

            $window->toast('Xdebug connecté');
        });

        $debug->on('break', function (?string $fileUri, ?int $line) use (
            $debug,
            $window,
            $editor,
            $debugPanel,
            $openFile,
            &$currentFile,
            &$syncToolbar,
        ): void {
            if ($fileUri === null || $line === null) {
                return;
            }

            $path = XdebugClient::localPath($fileUri);
            if ($path !== $currentFile && is_file($path)) {
                $openFile($path);
            }

            $editor->moveCursorToLine(max(0, $line - 1));
            $window->subtitle(basename($path) . ' : ligne ' . $line);
            $window->toast('Pause en ' . basename($path) . ':' . $line);

            $debug->stackGet(function (array $frames) use ($debugPanel): void {
                $debugPanel->showStack($frames);
            });

            $debug->contextGet(0, function (array $variables) use ($debugPanel): void {
                $debugPanel->showVariables($variables);
            });

            if ($syncToolbar !== null) {
                ($syncToolbar)();
            }
        });

        $debug->on('running', function () use ($debugPanel, &$syncToolbar): void {
            $debugPanel->clear();

            if ($syncToolbar !== null) {
                ($syncToolbar)();
            }
        });

        $debug->on('stop', function () use ($window, $debugPanel, &$syncToolbar): void {
            $debugPanel->clear();
            $window->toast('Session de débogage terminée');

            if ($syncToolbar !== null) {
                ($syncToolbar)();
            }
        });
    }

    $window->toast('Xdebug en attente sur 127.0.0.1:' . $debugPort);
});

// --- Barre d’outils contextuelle ------------------------------------------
$editorToolbar = new EditorToolbar([
    'save' => fn () => $save(),
    'run' => fn () => $run(),
    'compile' => fn () => $compileNativeFile(),
    'debug' => fn () => $debugButton->click(),
    'breakpoint' => fn () => $toggleBreakpoint(),
    'export' => fn () => $exportApplication(),
]);
$toolbarSlot->append($editorToolbar);

$syncToolbar = function () use (
    $editorToolbar,
    $breakpoints,
    $editor,
    $hasProject,
    &$currentFile,
    &$dirty,
    &$debug,
): void {
    $cursor = $editor->cursor();
    $php = $currentFile !== null && str_ends_with($currentFile, '.php');
    $debugging = $debug !== null && $debug->isConnected();
    $label = $currentFile !== null
        ? strtoupper((string) pathinfo($currentFile, PATHINFO_EXTENSION)) . ' · ' . basename($currentFile)
        : ($hasProject ? 'Projet prêt' : 'Aucun fichier');

    if ($dirty) {
        $label .= ' •';
    }

    $editorToolbar->setContext([
        'save' => $currentFile !== null,
        'run' => $currentFile !== null || trim($editor->text()) !== '',
        'compile' => $hasProject && $php,
        'debug' => $hasProject,
        'breakpoint' => $php,
        'export' => $hasProject,
        'breakpointActive' => $php
            && $breakpoints->isEnabled((string) $currentFile, $cursor['line'] + 1),
        'debugging' => $debugging,
        'debugTooltip' => $debugging ? 'Reprendre le débogage' : 'Déboguer',
        'label' => $label,
    ]);
};
($syncToolbar)();

// --- Opérations de fichiers ------------------------------------------------
$newFileDirectory = null;
$newFolderDirectory = null;
$renameEntryPath = null;
$deleteEntryPath = null;

$newFilePopover = new RenamePopover(
    $browser,
    function (string $name) use (
        $browser,
        $openFile,
        $symbolSearch,
        $searchPanel,
        $window,
        &$newFileDirectory,
    ): void {
        $directory = $newFileDirectory ?? $browser->directory();
        $contents = str_ends_with(strtolower($name), '.php') ? "<?php\n\n" : '';
        $result = ProjectFiles::createFile($directory, $name, $contents);

        if (!$result['ok']) {
            $window->toast('Création impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
            return;
        }

        $path = (string) $result['path'];
        $symbolSearch->invalidate($path);
        $searchPanel->refresh();
        $browser->refresh();
        $openFile($path);
        $window->toast('Fichier créé : ' . basename($path));
    },
    'Nom du fichier…',
    'Créer',
    'Nouveau fichier',
);
$newFolderPopover = new RenamePopover(
    $browser,
    function (string $name) use ($browser, $window, &$newFolderDirectory): void {
        $directory = $newFolderDirectory ?? $browser->directory();
        $result = ProjectFiles::createDirectory($directory, $name);

        if (!$result['ok']) {
            $window->toast('Création impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
            return;
        }

        $browser->refresh();
        $window->toast('Dossier créé : ' . basename((string) $result['path']));
    },
    'Nom du dossier…',
    'Créer',
    'Nouveau dossier',
);

$fileClipboard = null;

$relocateEntry = function (string $old, string $new) use (
    $window,
    $browser,
    $editor,
    $secondaryLabel,
    $languageForPath,
    $symbolSearch,
    $searchPanel,
    $recentFiles,
    $editorSession,
    $updateBreadcrumbs,
    &$currentFile,
    &$secondaryFile,
    &$documents,
    &$documentOrder,
    &$dirty,
    &$lsp,
    &$lspReady,
    &$lspDocuments,
    &$lspVersions,
    &$renderTabs,
): void {
    $isOpen = isset($documents[$old]);

    if ($isOpen) {
        $language = ($languageForPath)($new);
        $document = $documents[$old];
        $document['path'] = $new;
        $document['language'] = $language;
        $documents[$new] = $document;
        unset($documents[$old]);

        foreach ($documentOrder as $index => $path) {
            if ($path === $old) {
                $documentOrder[$index] = $new;
            }
        }

        if ($currentFile === $old) {
            $currentFile = $new;
            $editor->language($language);
            $dirty = false;
            $window->subtitle(basename($new));
        }

        if ($secondaryFile === $old) {
            $secondaryFile = $new;
            $secondaryLabel->text('Vue secondaire : ' . basename($new));
        }

        if ($lsp !== null && $lspReady) {
            if (isset($lspDocuments[$old])) {
                $lsp->didClose('file://' . $old);
                unset($lspDocuments[$old], $lspVersions[$old]);
            }

            $lsp->didOpen('file://' . $new, $language, (string) $document['content']);
            $lspDocuments[$new] = true;
            $lspVersions[$new] = 1;
        }

        if ($editorSession !== null) {
            $editorSession->removeRecovery($old);
        }

        ($renderTabs)();

        if ($updateBreadcrumbs !== null) {
            ($updateBreadcrumbs)();
        }
    }

    $prefix = rtrim($old, '/') . '/';

    foreach ($recentFiles->all() as $recent) {
        if ($recent === $old) {
            $recentFiles->remove($recent);
            $recentFiles->add($new);
        } elseif (str_starts_with($recent, $prefix)) {
            $recentFiles->remove($recent);
            $recentFiles->add($new . substr($recent, strlen($old)));
        }
    }

    $symbolSearch->invalidate($old);
    $symbolSearch->invalidate($new);
    $searchPanel->refresh();
    $browser->refresh();
};

$performRename = function (string $old, string $newName) use (
    $window,
    &$documents,
    $relocateEntry,
): void {
    if (!isset($documents[$old]) && !file_exists($old)) {
        $window->toast('Entrée introuvable');
        return;
    }

    $isDirectory = is_dir($old);
    $isOpen = isset($documents[$old]);

    if ($isOpen && ($documents[$old]['dirty'] ?? false) === true) {
        $window->toast('Enregistrez le fichier avant de le renommer', 6000);
        return;
    }

    if ($isDirectory) {
        $prefix = rtrim($old, '/') . '/';

        foreach (array_keys($documents) as $openPath) {
            if (str_starts_with($openPath, $prefix)) {
                $window->toast('Fermez les fichiers du dossier avant de le renommer', 7000);
                return;
            }
        }
    }

    $result = ProjectFiles::rename($old, $newName);

    if (!$result['ok']) {
        $window->toast('Renommage impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
        return;
    }

    $new = (string) $result['path'];

    if ($new === $old) {
        return;
    }

    ($relocateEntry)($old, $new);
    $window->toast(($isDirectory ? 'Dossier renommé : ' : 'Fichier renommé : ') . basename($new));
};

$performMove = function (string $source, string $directory) use (
    $window,
    &$documents,
    $relocateEntry,
): bool {
    if (!file_exists($source)) {
        $window->toast('Entrée introuvable');
        return false;
    }

    $isDirectory = is_dir($source);

    if ($isDirectory) {
        $prefix = rtrim($source, '/') . '/';

        foreach (array_keys($documents) as $openPath) {
            if (str_starts_with($openPath, $prefix)) {
                $window->toast('Fermez les fichiers du dossier avant de le déplacer', 7000);
                return false;
            }
        }
    } elseif (isset($documents[$source])
        && ($documents[$source]['dirty'] ?? false) === true) {
        $window->toast('Enregistrez le fichier avant de le déplacer', 6000);
        return false;
    }

    $result = ProjectFiles::move($source, $directory);

    if (!$result['ok']) {
        $window->toast('Déplacement impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
        return false;
    }

    $new = (string) $result['path'];

    if ($new === $source) {
        $window->toast('Déjà dans ce dossier');
        return false;
    }

    ($relocateEntry)($source, $new);
    $window->toast(($isDirectory ? 'Dossier déplacé : ' : 'Fichier déplacé : ') . basename($new));

    return true;
};

$performDelete = function (string $path) use (
    $window,
    $browser,
    $symbolSearch,
    $searchPanel,
    $recentFiles,
    $closeDocument,
    &$documents,
): void {
    if (!file_exists($path)) {
        $window->toast('Entrée introuvable');
        return;
    }

    $isDirectory = is_dir($path);

    if ($isDirectory) {
        $prefix = rtrim($path, '/') . '/';

        foreach (array_keys($documents) as $openPath) {
            if (str_starts_with($openPath, $prefix)) {
                $window->toast('Fermez les fichiers du dossier avant de le supprimer', 7000);
                return;
            }
        }

        $result = ProjectFiles::deleteDirectory($path);

        if (!$result['ok']) {
            $window->toast('Suppression impossible : ' . ($result['error'] ?? 'erreur inconnue'), 7000);
            return;
        }

        foreach ($recentFiles->all() as $recent) {
            if ($recent === $path || str_starts_with($recent, $prefix)) {
                $recentFiles->remove($recent);
            }
        }

        $symbolSearch->invalidate($path);
        $searchPanel->refresh();
        $browser->refresh();
        $window->toast('Dossier supprimé : ' . basename($path));
        return;
    }

    $isOpen = isset($documents[$path]);

    if ($isOpen && ($documents[$path]['dirty'] ?? false) === true) {
        $window->toast('Enregistrez ou annulez les modifications avant de supprimer', 6000);
        return;
    }

    $result = ProjectFiles::deleteFile($path);

    if (!$result['ok']) {
        $window->toast('Suppression impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
        return;
    }

    $recentFiles->remove($path);
    $symbolSearch->invalidate($path);
    $searchPanel->refresh();
    $browser->refresh();

    if ($isOpen) {
        ($closeDocument)($path);
    }

    $window->toast('Fichier supprimé : ' . basename($path));
};

$duplicateEntry = function (string $path) use (
    $browser,
    $symbolSearch,
    $searchPanel,
    $window,
): void {
    $result = ProjectFiles::duplicate($path);

    if (!$result['ok']) {
        $window->toast('Duplication impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
        return;
    }

    $copy = (string) $result['path'];
    $symbolSearch->invalidate($copy);
    $searchPanel->refresh();
    $browser->refresh();
    $window->toast('Copie créée : ' . basename($copy));
};

$renameFilePopover = new RenamePopover(
    $editor,
    function (string $newName) use (&$currentFile, $performRename): void {
        if ($currentFile !== null) {
            ($performRename)($currentFile, $newName);
        }
    },
    'Nom du fichier…',
    'Renommer',
    'Renommer le fichier',
);

$renameEntryPopover = new RenamePopover(
    $browser,
    function (string $newName) use (&$renameEntryPath, $performRename): void {
        if ($renameEntryPath !== null) {
            ($performRename)($renameEntryPath, $newName);
        }
    },
    'Nouveau nom…',
    'Renommer',
    'Renommer',
);

$deleteFilePopover = new ConfirmPopover(
    $editor,
    function () use (&$currentFile, $performDelete): void {
        if ($currentFile !== null) {
            ($performDelete)($currentFile);
        }
    },
);

$deleteEntryPopover = new ConfirmPopover(
    $browser,
    function () use (&$deleteEntryPath, $performDelete): void {
        if ($deleteEntryPath !== null) {
            ($performDelete)($deleteEntryPath);
        }
    },
);

$newFileAction = function () use (&$newFileDirectory, $newFilePopover): void {
    $newFileDirectory = null;
    $newFilePopover->open();
};
$newFolderAction = function () use (&$newFolderDirectory, $newFolderPopover): void {
    $newFolderDirectory = null;
    $newFolderPopover->open();
};
$renameFileAction = function () use ($currentFile, $renameFilePopover, $window): void {
    if ($currentFile === null) {
        $window->toast('Aucun fichier ouvert à renommer');
        return;
    }

    $renameFilePopover->open(basename($currentFile));
};
$deleteFileAction = function () use ($currentFile, $deleteFilePopover, $window): void {
    if ($currentFile === null) {
        $window->toast('Aucun fichier ouvert à supprimer');
        return;
    }

    $deleteFilePopover->open('Supprimer ' . basename($currentFile) . ' du disque ?');
};

$cutEntry = function (string $path) use (&$fileClipboard, $window): void {
    $fileClipboard = ['mode' => 'cut', 'path' => $path];
    $window->toast('Coupé : ' . basename($path));
};
$copyEntry = function (string $path) use (&$fileClipboard, $window): void {
    $fileClipboard = ['mode' => 'copy', 'path' => $path];
    $window->toast('Copié : ' . basename($path));
};
$pasteEntry = function (string $directory) use (
    &$fileClipboard,
    $window,
    $browser,
    $symbolSearch,
    $searchPanel,
    $performMove,
): void {
    if ($fileClipboard === null) {
        $window->toast('Presse-papiers de fichiers vide');
        return;
    }

    $source = (string) $fileClipboard['path'];

    if ($fileClipboard['mode'] === 'cut') {
        if (($performMove)($source, $directory)) {
            $fileClipboard = null;
        }

        return;
    }

    $result = ProjectFiles::copyTo($source, $directory);

    if (!$result['ok']) {
        $window->toast('Copie impossible : ' . ($result['error'] ?? 'erreur inconnue'), 6000);
        return;
    }

    $copy = (string) $result['path'];
    $symbolSearch->invalidate($copy);
    $searchPanel->refresh();
    $browser->refresh();
    $window->toast('Copie créée : ' . basename($copy));
};

$browser->setContextActions([
    'newFile' => function (string $directory) use (&$newFileDirectory, $newFilePopover): void {
        $newFileDirectory = $directory;
        $newFilePopover->open();
    },
    'newFolder' => function (string $directory) use (&$newFolderDirectory, $newFolderPopover): void {
        $newFolderDirectory = $directory;
        $newFolderPopover->open();
    },
    'rename' => function (string $path) use (&$renameEntryPath, $renameEntryPopover): void {
        $renameEntryPath = $path;
        $renameEntryPopover->open(basename($path));
    },
    'duplicate' => $duplicateEntry,
    'delete' => function (string $path) use (&$deleteEntryPath, $deleteEntryPopover): void {
        $deleteEntryPath = $path;
        $deleteEntryPopover->open('Supprimer ' . basename($path) . ' du disque ?');
    },
    'cut' => $cutEntry,
    'copy' => $copyEntry,
    'paste' => $pasteEntry,
    'canPaste' => function () use (&$fileClipboard): bool {
        return $fileClipboard !== null;
    },
]);

$explorerTools->append(
    (new IconButton('document-new-symbolic', 'Nouveau fichier'))->onClicked($newFileAction),
    (new IconButton('folder-new-symbolic', 'Nouveau dossier'))->onClicked($newFolderAction),
);

$commandPalette = new CommandPalette($window, [
    ['label' => 'Fichier : Ouvrir un fichier…', 'detail' => 'Ctrl+O', 'action' => $openFileDialog],
    ['label' => 'Fichier : nouveau fichier…', 'action' => $newFileAction],
    ['label' => 'Fichier : nouveau dossier…', 'action' => $newFolderAction],
    ['label' => 'Fichier : renommer le fichier courant…', 'action' => $renameFileAction],
    ['label' => 'Fichier : supprimer le fichier courant…', 'action' => $deleteFileAction],
    ['label' => 'Fichier : fichiers récents…', 'action' => $showRecentFiles],
    ['label' => 'Fichier : effacer les fichiers récents', 'action' => $clearRecentFiles],
    ['label' => 'Fichier : Enregistrer', 'detail' => 'Ctrl+S', 'action' => $save],
    ['label' => 'Fichier : Enregistrer tout', 'detail' => 'Ctrl+Alt+S', 'action' => $saveAll],
    ['label' => 'Fichier : Enregistrer sous…', 'detail' => 'Ctrl+Shift+S', 'action' => $saveAs],
    ['label' => 'Fichier : fermer les autres onglets', 'action' => $closeOtherDocuments],
    ['label' => 'Fichier : fermer tous les onglets', 'action' => $closeAllDocuments],
    ['label' => 'Fichier : exporter le document en PDF…', 'action' => $exportPdf],
    ['label' => 'Édition : copier le chemin du fichier', 'action' => $copyPath],
    ['label' => 'Édition : ouvrir le chemin du presse-papiers', 'action' => $openClipboardPath],
    ['label' => 'Fichier : Fermer l\'onglet', 'detail' => 'Ctrl+W', 'action' => $closeTab],
    ['label' => 'Fichier : Onglet suivant', 'detail' => 'Ctrl+Tab', 'action' => fn () => $nextTab(1)],
    ['label' => 'Fichier : Onglet précédent', 'detail' => 'Ctrl+Shift+Tab', 'action' => fn () => $nextTab(-1)],
    ['label' => 'Navigation : Aller au fichier', 'detail' => 'Ctrl+P', 'action' => fn () => $quickOpen->present()],
    ['label' => 'Navigation : rechercher un symbole', 'detail' => 'Ctrl+T', 'action' => fn () => $symbolSearch->present()],
    ['label' => 'Édition : rechercher', 'detail' => 'Ctrl+F', 'action' => fn () => $findBar->show()],
    ['label' => 'Édition : remplacer', 'detail' => 'Ctrl+H', 'action' => fn () => $findBar->showReplace()],
    ['label' => 'Recherche : requête précédente', 'action' => function () use ($findBar): void {
        $findBar->show();
        $findBar->historyPrevious();
    }],
    ['label' => 'Recherche : vider l’historique', 'action' => fn () => $findBar->clearHistory()],
    ['label' => 'Affichage : aperçu Markdown', 'detail' => 'Ctrl+Shift+V', 'action' => fn () => $togglePreview()],
    ['label' => 'Affichage : éditeur scindé', 'detail' => 'Ctrl+\\', 'action' => $toggleSplit],
    ['label' => 'Affichage : vue secondaire — choisir un fichier', 'action' => $chooseSecondary],
    ['label' => 'Affichage : vue secondaire — fichier courant', 'action' => function () use (&$currentFile, $showInSecondary): void {
        if ($currentFile !== null) {
            $showInSecondary($currentFile);
        }
    }],
    ['label' => 'Affichage : replier le bloc', 'detail' => 'Ctrl+Shift+[', 'action' => $foldCurrent],
    ['label' => 'Affichage : déplier tout', 'detail' => 'Ctrl+Shift+]', 'action' => $unfoldAll],
    ['label' => 'Affichage : Explorateur', 'action' => $showExplorer],
    ['label' => 'Affichage : plan du document', 'action' => $showOutlinePanel],
    ['label' => 'Affichage : tests', 'action' => $showTests],
    ['label' => 'Tests : lancer tous les tests', 'action' => $runTests],
    ['label' => 'Tests : tester le fichier courant', 'action' => $runCurrentTests],
    ['label' => 'Affichage : Recherche', 'action' => $showSearchPanel],
    ['label' => 'Affichage : Problèmes', 'action' => fn () => ($showBottomTab)('problems')],
    ['label' => 'Navigation : problème suivant', 'detail' => 'F8', 'action' => $problemsNext],
    ['label' => 'Navigation : problème précédent', 'detail' => 'Maj+F8', 'action' => $problemsPrevious],
    ['label' => 'Affichage : Sortie', 'action' => fn () => ($showBottomTab)('output')],
    ['label' => 'Affichage : Diff', 'action' => fn () => ($showBottomTab)('diff')],
    ['label' => 'Sortie : vider', 'action' => fn () => $outputPanel->clear()],
    ['label' => 'Affichage : Git', 'action' => fn () => $showGitPanel()],
    ['label' => 'Git : actualiser', 'action' => fn () => $refreshGit()],
    ['label' => 'Git : indexer tout', 'action' => fn () => $gitPanel->stageAll()],
    ['label' => 'Git : afficher le diff', 'action' => fn () => $showGitDiff()],
    ['label' => 'Git : changer de branche', 'action' => function () use ($showGitPanel, $gitPanel): void {
        $showGitPanel();
        $gitPanel->openBranches();
    }],
    ['label' => 'Git : créer une branche', 'action' => function () use ($showGitPanel, $gitPanel): void {
        $showGitPanel();
        $gitPanel->focusBranchEntry();
    }],
    ['label' => 'Git : fusionner une branche', 'action' => function () use ($showGitPanel, $gitPanel): void {
        $showGitPanel();
        $gitPanel->focusMergeEntry();
    }],
    ['label' => 'Affichage : Débogage', 'action' => $showDebugPanel],
    ['label' => 'Affichage : Assets', 'action' => $showAssetsPanel],
    ['label' => 'Affichage : Propriétés du projet', 'action' => $showPropertiesPanel],
    ['label' => 'Affichage : Concepteur d\'interface', 'action' => $openDesigner],
    ['label' => 'Affichage : Éditeur de scènes', 'action' => $openSceneEditor],
    ['label' => 'Projet : faire confiance à ce dossier', 'action' => $trustProject],
    ['label' => 'Projet : révoquer la confiance', 'action' => $revokeProjectTrust],
    ['label' => 'Fichier : effacer les sauvegardes de récupération', 'action' => $clearRecoveries],
    ['label' => 'Fichier : effacer la session d’édition', 'action' => $clearSession],
    ['label' => 'Affichage : Terminal', 'action' => $toggleTerminal],
    ['label' => 'Affichage : fichiers ouverts', 'action' => $showOpenEditors],
    ['label' => 'Explorateur : effacer le filtre', 'action' => fn () => $explorerFilter->setText('')],
    ['label' => 'Terminal : nouveau terminal', 'action' => $newTerminalAction],
    ['label' => 'Terminal : terminal suivant', 'action' => $nextTerminalAction],
    ['label' => 'Terminal : terminal précédent', 'action' => $previousTerminalAction],
    ['label' => 'Terminal : renommer le terminal actif…', 'action' => $renameTerminalAction],
    ['label' => 'Terminal : fermer le terminal actif', 'action' => $closeTerminalAction],
    ['label' => 'Base de données : état des migrations', 'action' => fn () => $databaseCommand('db:status')],
    ['label' => 'Base de données : appliquer les migrations', 'action' => fn () => $databaseCommand('db:migrate')],
    ['label' => 'Base de données : annuler la dernière migration', 'action' => fn () => $databaseCommand('db:rollback')],
    ['label' => 'Exécuter : fichier courant', 'detail' => 'F5', 'action' => fn () => $run()],
    ['label' => 'Exécuter : compiler en natif', 'action' => $compileNativeFile],
    ['label' => 'Exécuter : configuration active', 'action' => $runConfigured],
    ['label' => 'Exécuter : compiler la configuration active', 'action' => $compileConfigured],
    ['label' => 'Exécuter : configurer les exécutions…', 'action' => $openRunConfigs],
    ['label' => 'Outils : vérifier la syntaxe', 'action' => $lintCurrent],
    ['label' => 'Outils : formater le fichier', 'action' => $formatCurrent],
    ['label' => 'Outils : analyser le projet', 'action' => $analyseProject],
    ['label' => 'Préférences…', 'action' => $openPreferences],
    ['label' => 'Navigation : aller à la définition', 'action' => $goToDefinition],
    ['label' => 'Navigation : références', 'action' => $findReferences],
    ['label' => 'Navigation : renommer le symbole', 'action' => $renameSymbol],
    ['label' => 'Édition : code actions', 'action' => $codeActions],
    ['label' => 'Édition : formater la sélection (LSP)', 'action' => $formatSelection],
    ['label' => 'Navigation : documentation du symbole', 'action' => $hoverAtCursor],
    ['label' => 'Navigation : aide à la signature', 'action' => $signatureHelp],
    ['label' => 'Navigation : symboles du document', 'action' => $documentSymbols],
    ['label' => 'Exécuter : déboguer', 'action' => fn () => $debugButton->click()],
    ['label' => 'Exporter : application AppImage', 'action' => fn () => $exportApplication()],
    ['label' => 'Exporter : application Flatpak', 'action' => fn () => $exportApplication(ProjectBuilder::FORMAT_FLATPAK)],
    ['label' => 'Aide : raccourcis clavier', 'action' => fn () => $window->toast(
        'Ctrl+S Enregistrer · Ctrl+P Aller au fichier · Ctrl+Shift+P Commandes · Ctrl+W Fermer · Ctrl+Tab Onglet suivant',
        8000,
    )],
    ['label' => 'Aide : à propos de Cyonima-PHP-IDE', 'action' => fn () => $window->toast(
        Version::label() . ' · MIT · PHP 8.3 + GTK4',
        6000,
    )],
    ['label' => 'Aide : envoyer une notification de test', 'action' => $testNotification],
]);

$menuBar = (new MenuBar())
    ->addMenu('Fichier', [
        ['label' => 'Nouveau fichier…', 'shortcut' => 'Ctrl+N', 'action' => $newFileAction],
        ['label' => 'Nouveau dossier…', 'shortcut' => 'Ctrl+Shift+N', 'action' => $newFolderAction],
        ['separator' => true],
        ['label' => 'Ouvrir un fichier…', 'shortcut' => 'Ctrl+O', 'action' => $openFileDialog],
        ['label' => 'Fichiers récents…', 'action' => $showRecentFiles],
        ['label' => 'Effacer les fichiers récents', 'action' => $clearRecentFiles],
        ['separator' => true],
        ['label' => 'Enregistrer', 'shortcut' => 'Ctrl+S', 'action' => $save],
        ['label' => 'Enregistrer tout', 'shortcut' => 'Ctrl+Alt+S', 'action' => $saveAll],
        ['label' => 'Enregistrer sous…', 'shortcut' => 'Ctrl+Shift+S', 'action' => $saveAs],
        ['label' => 'Renommer le fichier…', 'action' => $renameFileAction],
        ['label' => 'Supprimer le fichier…', 'action' => $deleteFileAction],
        ['label' => 'Fermer l\'onglet', 'shortcut' => 'Ctrl+W', 'action' => $closeTab],
        ['label' => 'Fermer les autres onglets', 'action' => $closeOtherDocuments],
        ['label' => 'Fermer tous les onglets', 'action' => $closeAllDocuments],
        ['label' => 'Onglet suivant', 'shortcut' => 'Ctrl+Tab', 'action' => fn () => $nextTab(1)],
        ['label' => 'Onglet précédent', 'shortcut' => 'Ctrl+Shift+Tab', 'action' => fn () => $nextTab(-1)],
        ['separator' => true],
        ['label' => 'Exporter le document en PDF…', 'action' => $exportPdf],
        ['label' => 'Exporter l’application (AppImage)', 'action' => $exportApplication],
        ['label' => 'Exporter l’application (Flatpak)', 'action' => fn () => $exportApplication(ProjectBuilder::FORMAT_FLATPAK)],
        ['separator' => true],
        ['label' => 'Faire confiance à ce dossier', 'action' => $trustProject],
        ['label' => 'Révoquer la confiance du projet', 'action' => $revokeProjectTrust],
        ['separator' => true],
        ['label' => 'Effacer les sauvegardes de récupération', 'action' => $clearRecoveries],
        ['label' => 'Effacer la session d’édition', 'action' => $clearSession],
        ['separator' => true],
        ['label' => 'Quitter', 'action' => fn () => $window->raw()->close()],
    ])
    ->addMenu('Édition', [
        ['label' => 'Annuler', 'shortcut' => 'Ctrl+Z', 'action' => fn () => $editor->undo()],
        ['label' => 'Rétablir', 'shortcut' => 'Ctrl+Shift+Z', 'action' => fn () => $editor->redo()],
        ['separator' => true],
        ['label' => 'Rechercher…', 'shortcut' => 'Ctrl+F', 'action' => fn () => $findBar->show()],
        ['label' => 'Remplacer…', 'shortcut' => 'Ctrl+H', 'action' => fn () => $findBar->showReplace()],
        ['separator' => true],
        ['label' => 'Tout sélectionner', 'shortcut' => 'Ctrl+A', 'action' => fn () => $editor->selectAll()],
        ['separator' => true],
        ['label' => 'Copier le chemin du fichier', 'action' => $copyPath],
        ['label' => 'Ouvrir le chemin du presse-papiers', 'action' => $openClipboardPath],
        ['separator' => true],
        ['label' => 'Aller à la définition', 'shortcut' => 'F12', 'action' => $goToDefinition],
        ['label' => 'Références du symbole', 'shortcut' => 'Maj+F12', 'action' => $findReferences],
        ['label' => 'Renommer le symbole', 'shortcut' => 'F2', 'action' => $renameSymbol],
        ['label' => 'Code actions…', 'shortcut' => 'Ctrl+.', 'action' => $codeActions],
        ['label' => 'Formater la sélection (LSP)', 'shortcut' => 'Ctrl+Alt+L', 'action' => $formatSelection],
        ['label' => 'Documentation du symbole', 'shortcut' => 'Ctrl+I', 'action' => $hoverAtCursor],
        ['label' => 'Aide à la signature', 'shortcut' => 'Ctrl+Maj+Espace', 'action' => $signatureHelp],
        ['label' => 'Symboles du document', 'shortcut' => 'Ctrl+Maj+O', 'action' => $documentSymbols],
        ['separator' => true],
        ['label' => 'Préférences…', 'action' => $openPreferences],
    ])
    ->addMenu('Affichage', [
        ['label' => 'Palette de commandes…', 'shortcut' => 'Ctrl+Shift+P', 'action' => fn () => $commandPalette->present()],
        ['label' => 'Explorateur', 'action' => $showExplorer],
        ['label' => 'Plan du document', 'action' => $showOutlinePanel],
        ['label' => 'Recherche', 'action' => $showSearchPanel],
        ['label' => 'Problèmes', 'action' => fn () => ($showBottomTab)('problems')],
        ['label' => 'Problème suivant', 'shortcut' => 'F8', 'action' => $problemsNext],
        ['label' => 'Problème précédent', 'shortcut' => 'Maj+F8', 'action' => $problemsPrevious],
        ['label' => 'Sortie', 'action' => fn () => ($showBottomTab)('output')],
        ['label' => 'Diff', 'action' => fn () => ($showBottomTab)('diff')],
        ['label' => 'Aperçu Markdown', 'shortcut' => 'Ctrl+Shift+V', 'action' => fn () => $togglePreview()],
        ['label' => 'Éditeur scindé', 'shortcut' => 'Ctrl+\\', 'action' => $toggleSplit],
        ['label' => 'Vue secondaire : choisir un fichier…', 'action' => $chooseSecondary],
        ['label' => 'Vue secondaire : fichier courant', 'action' => function () use (&$currentFile, $showInSecondary): void {
            if ($currentFile !== null) {
                $showInSecondary($currentFile);
            }
        }],
        ['label' => 'Replier le bloc', 'shortcut' => 'Ctrl+Shift+[', 'action' => $foldCurrent],
        ['label' => 'Déplier tout', 'shortcut' => 'Ctrl+Shift+]', 'action' => $unfoldAll],
        ['label' => 'Git', 'action' => fn () => $showGitPanel()],
        ['label' => 'Changer de branche…', 'action' => function () use ($showGitPanel, $gitPanel): void {
            $showGitPanel();
            $gitPanel->openBranches();
        }],
        ['label' => 'Fusionner une branche…', 'action' => function () use ($showGitPanel, $gitPanel): void {
            $showGitPanel();
            $gitPanel->focusMergeEntry();
        }],
        ['label' => 'Aller au fichier…', 'shortcut' => 'Ctrl+P', 'action' => fn () => $quickOpen->present()],
        ['label' => 'Rechercher un symbole…', 'shortcut' => 'Ctrl+T', 'action' => fn () => $symbolSearch->present()],
        ['label' => 'Débogage', 'action' => $showDebugPanel],
        ['label' => 'Assets', 'action' => $showAssetsPanel],
        ['label' => 'Propriétés du projet', 'action' => $showPropertiesPanel],
        ['label' => 'Concepteur d\'interface', 'action' => $openDesigner],
        ['label' => 'Éditeur de scènes', 'action' => $openSceneEditor],
        ['separator' => true],
        ['label' => 'Afficher / masquer le terminal', 'action' => $toggleTerminal],
        ['label' => 'Fichiers ouverts', 'action' => $showOpenEditors],
        ['label' => 'Nouveau terminal', 'action' => $newTerminalAction],
        ['label' => 'Terminal suivant', 'action' => $nextTerminalAction],
        ['label' => 'Terminal précédent', 'action' => $previousTerminalAction],
        ['label' => 'Renommer le terminal actif…', 'action' => $renameTerminalAction],
        ['label' => 'Fermer le terminal actif', 'action' => $closeTerminalAction],
    ])
    ->addMenu('Exécuter', [
        ['label' => 'Exécuter le fichier', 'shortcut' => 'F5', 'action' => fn () => $run()],
        ['label' => 'Compiler le fichier en natif', 'action' => $compileNativeFile],
        ['separator' => true],
        ['label' => 'Exécuter la configuration active', 'shortcut' => 'Ctrl+Shift+F5', 'action' => $runConfigured],
        ['label' => 'Compiler la configuration active', 'action' => $compileConfigured],
        ['label' => 'Configurer les exécutions…', 'action' => $openRunConfigs],
        ['separator' => true],
        ['label' => 'Lancer tous les tests', 'action' => $runTests],
        ['label' => 'Tester le fichier courant', 'action' => $runCurrentTests],
        ['separator' => true],
        ['label' => 'Déboguer', 'action' => fn () => $debugButton->click()],
        ['separator' => true],
        ['label' => 'Arrêter le débogage', 'action' => function () use (&$debug, $debugPanel, $window): void {
            if ($debug === null) {
                $window->toast('Aucune session de débogage');
                return;
            }

            $debug->close();
            $debug = null;
            $debugPanel->clear();
            $window->toast('Session de débogage arrêtée');
        }],
    ])
    ->addMenu('Outils', [
        ['label' => 'Vérifier la syntaxe (php -l)', 'action' => $lintCurrent],
        ['label' => 'Formater le fichier', 'action' => $formatCurrent],
        ['label' => 'Analyser le projet (PHPStan/Psalm)', 'action' => $analyseProject],
    ])
    ->addMenu('Base de données', [
        ['label' => 'État des migrations', 'action' => fn () => $databaseCommand('db:status')],
        ['label' => 'Appliquer les migrations', 'action' => fn () => $databaseCommand('db:migrate')],
        ['separator' => true],
        ['label' => 'Annuler la dernière migration', 'action' => fn () => $databaseCommand('db:rollback')],
    ])
    ->addMenu('Aide', [
        ['label' => 'Raccourcis clavier', 'action' => fn () => $window->toast(
            'Ctrl+N Nouveau fichier · Ctrl+Shift+N Nouveau dossier · Ctrl+S Enregistrer · Ctrl+Alt+S Tout enregistrer · Ctrl+F Rechercher · Ctrl+H Remplacer · Ctrl+P Fichier · Ctrl+T Symbole · Ctrl+I Documentation · Ctrl+Shift+O Symboles du document · Ctrl+Shift+Espace Signature · Ctrl+Shift+P Commandes · Ctrl+. Code actions · Ctrl+Alt+L Formater la sélection · Ctrl+Shift+V Aperçu Markdown · Ctrl+W Fermer · Ctrl+Tab Onglet suivant · Ctrl+Z Annuler · Ctrl+Y Rétablir · Ctrl+A Tout sélectionner · Ctrl+Espace IntelliSense · F2 Renommer · F12 Définition · Maj+F12 Références · F5 Exécuter',
            8000,
        )],
        ['label' => 'À propos de Cyonima-PHP-IDE', 'action' => fn () => $window->toast(
            Version::label() . ' · MIT · PHP 8.3 + GTK4',
            6000,
        )],
        ['label' => 'Envoyer une notification de test', 'action' => $testNotification],
        ['separator' => true],
        ['label' => 'Licence MIT', 'action' => fn () => $window->toast(
            'Cyonima-PHP-IDE est distribué sous licence MIT, en open source.',
            6000,
        )],
    ]);

$window->headerStart($menuBar);

$window->present();

if (!$auto && $preferences->restoreSession()) {
    ($restoreEditorSession)();
}

$sample = null;
$sampleSecond = null;
$sampleMd = null;

if ($auto) {
    // On travaille sur une copie : le scénario automatique sauvegarde.
    $sample = sys_get_temp_dir() . '/cyonima_ide_demo.php';
    $sampleSecond = sys_get_temp_dir() . '/cyonima_ide_demo2.php';
    $sampleMd = sys_get_temp_dir() . '/cyonima_ide_demo.md';
    $source = $root . '/hello.php';

    if (is_file($source) && is_readable($source)) {
        copy($source, $sample);
    } else {
        file_put_contents($sample, "<?php\n\ndeclare(strict_types=1);\n\necho \"Cyonima\\n\";\n");
    }

    file_put_contents($sampleSecond, "<?php\n\necho \"Second onglet\\n\";\n");
    file_put_contents($sampleMd, "# Aperçu\n\n**Markdown** et `code`.\n");

    Loop::after(210, function () use ($diagnostics, $problemsPanel, $refreshProblemsTab, $sample): void {
        $diagnostics->update('file://' . $sample, [
            [
                'range' => ['start' => ['line' => 1, 'character' => 0]],
                'severity' => 2,
                'message' => 'Variable inutilisée',
                'source' => 'demo',
                'code' => 'CY001',
            ],
            [
                'range' => ['start' => ['line' => 2, 'character' => 4]],
                'severity' => 1,
                'message' => 'Accolade manquante',
                'source' => 'demo',
                'code' => 'CY002',
            ],
        ]);
        $problemsPanel->set($diagnostics->all());
        $refreshProblemsTab();
    });
    Loop::after(215, fn () => ($showGitPanel)());
    Loop::after(225, fn () => ($showExplorer)());
    Loop::after(230, fn () => ($showBottomTab)('problems'));
    Loop::after(235, function () use ($diffPanel): void {
        $diffPanel->show('demo.php', "--- a/demo.php\n+++ b/demo.php\n@@ -1 +1 @@\n-old\n+new");
    });
    Loop::after(240, fn () => ($showBottomTab)('diff'));
    Loop::after(250, function () use ($outputPanel): void {
        $outputPanel->append('Sortie de démonstration', 'Auto');
        $outputPanel->append("Ligne 2\nLigne 3", 'Auto');
    });
    Loop::after(270, fn () => ($showBottomTab)('output'));
    Loop::after(290, fn () => ($showBottomTab)('terminal'));

    Loop::after(180, function () use ($symbolSearch): void {
        $symbolSearch->present();
        $symbolSearch->setQuery('hello');
        $symbolSearch->dismiss();
    });
    Loop::after(200, function () use ($quickOpen): void {
        $quickOpen->present();
        $quickOpen->setQuery('hello');
        $quickOpen->chooseCurrent();
    });
    Loop::after(240, fn () => $commandPalette->present());
    Loop::after(280, fn () => $commandPalette->dismiss());
    Loop::after(260, fn () => $closeDocument(realpath($root . '/hello.php') ?: $root . '/hello.php'));
    Loop::after(300, fn () => $openFile($sample));
    Loop::after(380, fn () => $openFile($sampleSecond));
    Loop::after(450, fn () => $openFile($sample));
    Loop::after(500, fn () => $editorToolbar->execute('run'));
    Loop::after(620, function () use ($findBar): void {
        $findBar->show();
        $findBar->setQuery('terminal');
        $findBar->findNext();
    });
    Loop::after(640, fn () => $findBar->showHistory());
    Loop::after(650, fn () => $findBar->dismissHistory());
    Loop::after(660, fn () => $findBar->hide());
    Loop::after(700, function () use ($editor): void {
        $editor->replaceText($editor->text() . "\nstr");
        $editor->moveCursorToEnd();
    });
    Loop::after(950, fn () => $complete(false));
    Loop::after(1250, fn () => $popup->chooseCurrent());
    Loop::after(1300, function () use ($app, $root, $hasProject, $openDesigner, &$designer): void {
        if ($hasProject) {
            $openDesigner();
        } elseif ($designer === null) {
            $designer = new DesignerWindow($app, $root);
            $designer->present();
        }

        if ($designer === null) {
            return;
        }

        $control = $designer->addControl('button', 30, 30);
        if ($control !== null) {
            $designer->selectControl($control['id']);
            $designer->nudgeSelection(8, 8);
            $designer->duplicateSelection();
            $designer->undo();
            $designer->redo();
            $designer->previewAlignment((string) $control['id'], 36, 36);
            $designer->previewAlignment((string) $control['id'], 18, 14);
            $designer->previewAlignment((string) $control['id'], 297, 224);
            $designer->setSnapToGrid(false);
            $designer->setGridSize(10);
            $designer->setMargin(24);
            $designer->setSnapThreshold(12);
            $designer->setGuideFilters(false, true, false, false, true);
            $designer->setGuideFilters(true, true, true, true, true);
            $designer->setSnapToGrid(true);
            $designer->resetPreferences();
        }
        $designer->setCanvasSize(760, 500);
        $designer->toggleMaximize();
        $designer->toggleMaximize();
        $designer->toggleFullscreen();
        $designer->toggleFullscreen();
    });
    Loop::after(1500, function () use (&$designer): void {
        $designer?->close();
        $designer = null;
    });
    Loop::after(1400, function () use ($app, &$sceneEditor): void {
        $sceneRoot = sys_get_temp_dir() . '/cyonima_scene_demo_' . getmypid();
        @mkdir($sceneRoot . '/scenes', 0775, true);
        @mkdir($sceneRoot . '/assets', 0775, true);
        @copy(
            dirname(__DIR__) . '/examples/assets/tileset.png',
            $sceneRoot . '/assets/tileset.png',
        );
        $sceneEditor = new SceneEditorWindow($app, $sceneRoot);
        $sceneEditor->present();

        $rect = $sceneEditor->addEntity('rect');
        $sprite = $sceneEditor->addEntity('sprite');
        $text = $sceneEditor->addEntity('text');
        $tilemap = $sceneEditor->addEntity('tilemap');

        if ($rect !== null) {
            $sceneEditor->selectEntity((string) $rect['id']);
            $sceneEditor->nudgeSelection(12, 8);
        }

        $sceneEditor->duplicateSelection();
        $sceneEditor->undo();
        $sceneEditor->redo();

        if ($rect !== null) {
            $sceneEditor->selectEntity((string) $rect['id']);
            $sceneEditor->bringSelectionToFront();
            $sceneEditor->lowerSelection();
            $sceneEditor->toggleVisibility();
            $sceneEditor->toggleVisibility();
            $sceneEditor->toggleLock();
            $sceneEditor->toggleLock();
            $sceneEditor->setSelectionOpacity(0.5);
            $sceneEditor->setSelectionOpacity(1.0);
            $sceneEditor->setSelectionTween([
                'property' => 'opacity',
                'from' => 1.0,
                'to' => 0.3,
                'duration' => 1.2,
                'delay' => 0.1,
                'easing' => 'smooth',
                'mode' => 'yoyo',
            ]);
            $sceneEditor->applyTween();
            $sceneEditor->toggleTweenPreview();
            $sceneEditor->toggleTweenPreview();
        }

        if ($sprite !== null) {
            $sceneEditor->selectEntity((string) $sprite['id']);
            $sceneEditor->setSelectionTween([
                'property' => 'height',
                'from' => 64.0,
                'to' => 120.0,
                'duration' => 0.9,
                'easing' => 'bounce',
                'mode' => 'loop',
            ]);
            $sceneEditor->toggleTweenPreview();
            $sceneEditor->toggleTweenPreview();
        }

        if ($text !== null) {
            $sceneEditor->selectEntity((string) $text['id']);
            $sceneEditor->setSelectionTween([
                'property' => 'color',
                'from' => '#ffffff',
                'to' => '#3ddc97',
                'duration' => 1.0,
                'easing' => 'smooth',
                'mode' => 'yoyo',
            ]);
            $sceneEditor->applyTween();
            $sceneEditor->toggleTweenPreview();
            $sceneEditor->toggleTweenPreview();
            $sceneEditor->scrubTimeline(0.4);
        }

        if ($tilemap !== null) {
            $sceneEditor->selectEntity((string) $tilemap['id']);
            $sceneEditor->setSelectionTween([
                'property' => 'rotation',
                'from' => 0.0,
                'to' => 90.0,
                'duration' => 1.5,
                'easing' => 'linear',
                'mode' => 'loop',
            ]);
            $sceneEditor->toggleTweenPreview();
            $sceneEditor->toggleTweenPreview();
        }

        $sceneEditor->setMultiSelect(true);

        if ($rect !== null) {
            $sceneEditor->selectEntity((string) $rect['id']);

            if ($tilemap !== null) {
                $sceneEditor->toggleEntity((string) $tilemap['id']);
                $sceneEditor->alignSelection('left');
            }
        }

        $sceneEditor->selectEntity((string) $rect['id']);

        if ($tilemap !== null) {
            $sceneEditor->toggleEntity((string) $tilemap['id']);
            if ($sprite !== null) {
                $sceneEditor->toggleEntity((string) $sprite['id']);
            }
            $sceneEditor->distributeSelection('x');
            $sceneEditor->duplicateInLine(2, 24, 0);
            $sceneEditor->undo();
        }

        $sceneEditor->setMultiSelect(false);

        if ($tilemap !== null) {
            $sceneEditor->selectEntity((string) $tilemap['id']);
            $sceneEditor->setBrush(3);
            $sceneEditor->setPaintMode(true);
            $sceneEditor->paintTile(1, 1, 3);
            $sceneEditor->fillSelectedTile();
            $sceneEditor->undo();
            $sceneEditor->addTileLayer();
            $sceneEditor->renameActiveLayer('Décor');
            $sceneEditor->lowerTileLayer();
            $sceneEditor->raiseTileLayer();
            $sceneEditor->setActiveLayerOpacity(0.5);
            $sceneEditor->paintTile(2, 2, 3);
            $sceneEditor->duplicateTileLayer();
            $sceneEditor->toggleTileLayerLock();
            $sceneEditor->toggleTileLayerLock();
            $sceneEditor->toggleTileLayerVisibility();
            $sceneEditor->toggleTileLayerVisibility();
            $sceneEditor->removeTileLayer();
        }

        $sceneEditor->setGridEnabled(true);
        $sceneEditor->setZoom(1.5);
        $sceneEditor->setZoom(0.75);
        $sceneEditor->setZoom(1.0);
        $sceneEditor->setSnapEnabled(true);

        if ($rect !== null) {
            $sceneEditor->selectEntity((string) $rect['id']);
            $sceneEditor->nudgeSelection(3, 5);
        }

        $sceneEditor->setSnapEnabled(false);
        $sceneEditor->setGridEnabled(false);

        $sceneEditor->saveScene();
        $sceneEditor->exportScene();
        $sceneEditor->createScene('Scène secondaire');
        $sceneEditor->saveScene();
        $sceneEditor->previousScene();
        $sceneEditor->nextScene();
    });
    Loop::after(1680, function () use (&$sceneEditor): void {
        $sceneEditor?->close();
        $sceneEditor = null;
    });
    Loop::after(1500, function () use ($app): void {
        $preferencesFile = sys_get_temp_dir() . '/cyonima_prefs_demo.json';
        $demoPreferences = Preferences::load($preferencesFile);
        $demoPreferencesWindow = new PreferencesWindow($app, $demoPreferences);
        $demoPreferencesWindow->present();
        $demoPreferencesWindow->apply();
        $demoPreferencesWindow->close();

        $runRoot = sys_get_temp_dir() . '/cyonima_run_demo';
        @mkdir($runRoot . '/.cyonima', 0775, true);
        @mkdir($runRoot . '/src', 0775, true);
        file_put_contents($runRoot . '/src/main.php', "<?php\necho \"demo\";\n");
        file_put_contents($runRoot . '/.cyonima/project.json', json_encode([
            'name' => 'Run Demo',
            'entry' => 'src/main.php',
        ]));
        $demoRun = RunConfiguration::load($runRoot);
        $demoRunWindow = new RunConfigWindow($app, $demoRun);
        $demoRunWindow->present();
        $demoRunWindow->addConfiguration('Demo');
        $demoRunWindow->setActiveSelection();
        $demoRunWindow->close();
    });
    Loop::after(1600, fn () => $save());
    Loop::after(1750, fn () => $closeDocument(realpath($sampleSecond) ?: $sampleSecond));
    Loop::after(1800, fn () => $openFile($sampleMd));
    Loop::after(1820, fn () => $togglePreview());
    Loop::after(1840, fn () => $togglePreview());
    Loop::after(1860, fn () => $openFile($sample));
    Loop::after(1950, fn () => $window->raw()->close());
}

$app->run();

$lsp?->stop();
$debug?->close();

foreach ([$sample, $sampleSecond, $sampleMd] as $temporary) {
    if ($temporary !== null && is_file($temporary)) {
        @unlink($temporary);
    }
}

printf(
    "Fichier : %s | lignes : %d | caractères : %d | modifié : %s | terminal : %s | diagnostics : %d | propositions : %d\n",
    $currentFile ?? 'aucun',
    $editor->lineCount(),
    $editor->charCount(),
    $dirty ? 'oui' : 'non',
    $spawnPid ?? 'aucun',
    $diagnosticCount,
    $completionItems,
);
