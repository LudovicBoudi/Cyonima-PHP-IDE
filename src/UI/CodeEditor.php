<?php

declare(strict_types=1);

namespace Cyonima\UI;

use FFI;
use Cyonima\GtkSource\Raw\Buffer as RawBuffer;
use Cyonima\GtkSource\Raw\LanguageManager;
use Cyonima\GtkSource\Raw\StyleSchemeManager;
use Cyonima\Gtk\Raw\EventControllerKey as RawEventControllerKey;
use Cyonima\Gtk\Raw\GestureClick as RawGestureClick;
use Cyonima\GtkSource\Raw\View as RawView;
use Cyonima\Runtime\FoldRegions;
use Cyonima\Runtime\GtkSourceGutter;
use Cyonima\Runtime\GtkText;
use Cyonima\Runtime\GtkSourceMarks;
use Cyonima\Runtime\Loop;
use Cyonima\Runtime\TextEdit;

/**
 * Éditeur de code natif (GtkSourceView 5).
 *
 * Le buffer est créé explicitement puis injecté dans la vue : les getters
 * typés du C renvoient la classe déclarée (`GtkTextBuffer`), pas le type réel,
 * donc `View::new_with_buffer()` garantit un `GtkSourceBuffer` typé.
 */
final class CodeEditor extends Widget
{
    private RawBuffer $buffer;
    private ?RawEventControllerKey $keyController = null;
    private int $tabSize = 4;
    private ?string $schemeId = null;
    private string $languageId = 'php';

    /** @var list<callable> */
    private array $changeHandlers = [];

    /** @var array<int, int> */
    private array $bufferHandlerCounts = [];

    /** @var array<int, array<int, int>> régions repliées par buffer */
    private array $foldedByBuffer = [];

    /** @var list<array{start: int, end: int}> */
    private array $foldRegions = [];

    /** @var list<string> */
    private array $foldMarkNames = [];

    private string $foldCacheKey = '';
    private int $contentVersion = 0;
    private ?int $foldRefreshTimer = null;
    private ?RawGestureClick $gutterClick = null;

    private static ?FFI $ffi = null;

    public function __construct(string $language = 'php', string $text = '')
    {
        $this->buffer = RawBuffer::new(null);
        $this->buffer->setEnableUndo(true);
        GtkText::installDiffTags($this->buffer->handle());
        GtkText::installDiagnosticTags($this->buffer->handle());
        GtkText::installFoldTag($this->buffer->handle());

        parent::__construct(RawView::newWithBuffer($this->buffer));

        $view = $this->raw();
        $view->setShowLineNumbers(true);
        $view->setHighlightCurrentLine(true);
        $view->setTabWidth(4);
        $view->setIndentWidth(4);
        $view->setAutoIndent(true);
        $view->setInsertSpacesInsteadOfTabs(true);
        $view->setShowRightMargin(true);
        $view->setRightMarginPosition(100);
        $view->setMonospace(true);
        GtkSourceMarks::installView($view->handle());
        $this->attachFoldGutter();

        if ($language !== '') {
            $this->language($language);
        }
        if ($text !== '') {
            $this->setText($text);
        }

        $this->connectFoldRefresh($this->buffer);
        $this->refreshFoldGutter();
    }

    public function raw(): RawView
    {
        /** @var RawView $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function buffer(): RawBuffer
    {
        return $this->buffer;
    }

    public function language(string $languageId): static
    {
        $this->languageId = $languageId;
        $this->applyLanguage($this->buffer, $languageId);

        return $this;
    }

    public function currentLanguage(): string
    {
        return $this->languageId;
    }

    public function scheme(string $schemeId): static
    {
        $this->schemeId = $schemeId;
        $this->applyScheme($this->buffer, $schemeId);

        return $this;
    }

    /**
     * Crée un buffer indépendant, avec sa propre pile d’annulation.
     */
    public function newBuffer(string $languageId = 'php'): RawBuffer
    {
        $buffer = RawBuffer::new(null);
        $buffer->setEnableUndo(true);
        $this->applyLanguage($buffer, $languageId);

        if ($this->schemeId !== null) {
            $this->applyScheme($buffer, $this->schemeId);
        }

        GtkText::installSearchTags($buffer->handle());
        GtkText::installDiffTags($buffer->handle());
        GtkText::installDiagnosticTags($buffer->handle());
        GtkText::installFoldTag($buffer->handle());
        $this->connectHandlers($buffer);
        $this->connectFoldRefresh($buffer);

        return $buffer;
    }

    /**
     * Active un buffer existant dans la vue.
     */
    public function useBuffer(RawBuffer $buffer, string $languageId = 'php'): static
    {
        self::ffi()->gtk_text_view_set_buffer(
            $this->raw()->handle(),
            $buffer->handle(),
        );
        $this->buffer = $buffer;
        $this->languageId = $languageId;
        $this->applyLanguage($buffer, $languageId);

        if ($this->schemeId !== null) {
            $this->applyScheme($buffer, $this->schemeId);
        }

        $this->connectHandlers($buffer);
        $this->refreshFoldGutter();

        return $this;
    }

    /**
     * Charge un contenu sans créer d’entrée d’annulation.
     */
    public function loadBuffer(RawBuffer $buffer, string $text): void
    {
        $buffer->setEnableUndo(false);
        $buffer->setText($text, -1);
        $buffer->setModified(false);
        $buffer->setEnableUndo(true);
    }

    /**
     * Remplace le texte courant en conservant l’annulation.
     */
    public function replaceText(string $text): static
    {
        $this->buffer->setText($text, -1);

        return $this;
    }

    /**
     * Seconde vue partageant le buffer courant (éditeur scindé).
     */
    public function splitView(): self
    {
        $view = new self($this->languageId);
        $view->tabWidth($this->tabSize);

        if ($this->schemeId !== null) {
            $view->scheme($this->schemeId);
        }

        $view->useBuffer($this->buffer, $this->languageId);

        return $view;
    }

    /** Largeur d’indentation en espaces (2 à 8 en pratique). */
    public function tabWidth(int $width): static
    {
        $width = max(1, min(12, $width));
        $this->tabSize = $width;
        $this->raw()->setTabWidth($width);
        $this->raw()->setIndentWidth($width);
        return $this;
    }

    public function tabSize(): int
    {
        return $this->tabSize;
    }

    /**
     * @return null|array{
     *     start: array{offset: int, line: int, character: int},
     *     end: array{offset: int, line: int, character: int}
     * }
     */
    public function selection(): ?array
    {
        return GtkText::selection($this->buffer->handle());
    }

    /**
     * Position du curseur au format LSP (ligne, unités UTF-16).
     *
     * @return array{line: int, character: int}
     */
    public function lspPosition(): array
    {
        $cursor = $this->cursor();
        $line = $this->lineText((int) $cursor['line']);

        return [
            'line' => (int) $cursor['line'],
            'character' => TextEdit::utf16Column($line, (int) $cursor['character']),
        ];
    }

    /**
     * Sélection au format LSP, ou null si le curseur est seul.
     *
     * @return null|array{
     *     start: array{line: int, character: int},
     *     end: array{line: int, character: int}
     * }
     */
    public function lspSelection(): ?array
    {
        $selection = $this->selection();

        if ($selection === null) {
            return null;
        }

        return [
            'start' => [
                'line' => (int) $selection['start']['line'],
                'character' => TextEdit::utf16Column(
                    $this->lineText((int) $selection['start']['line']),
                    (int) $selection['start']['character'],
                ),
            ],
            'end' => [
                'line' => (int) $selection['end']['line'],
                'character' => TextEdit::utf16Column(
                    $this->lineText((int) $selection['end']['line']),
                    (int) $selection['end']['character'],
                ),
            ],
        ];
    }

    private function lineText(int $line): string
    {
        $lines = preg_split('/\r\n|\n|\r/', $this->text()) ?: [];
        $text = $lines[$line] ?? '';

        return str_ends_with($text, "\r") ? substr($text, 0, -1) : $text;
    }

    /** Remplace tout le contenu (setText avec longueur -1 = NUL-terminé). */
    public function setText(string $text): static
    {
        // Le chargement d'un fichier ne doit pas être annulable par Ctrl+Z.
        $this->buffer->setEnableUndo(false);
        $this->buffer->setText($text, -1);
        $this->buffer->setModified(false);
        $this->buffer->setEnableUndo(true);
        return $this;
    }

    /** Relit tout le contenu depuis le buffer GTK (y compris les frappes). */
    public function text(): string
    {
        return GtkText::fromBuffer($this->buffer->handle());
    }

    /** Appelé à chaque modification du buffer (frappe, setText…). */
    public function onChanged(callable $handler): static
    {
        $this->changeHandlers[] = $handler;
        $this->connectHandlers($this->buffer);

        return $this;
    }

    private function connectHandlers(RawBuffer $buffer): void
    {
        $id = spl_object_id($buffer);
        $connected = $this->bufferHandlerCounts[$id] ?? 0;
        $total = count($this->changeHandlers);

        for ($index = $connected; $index < $total; $index++) {
            $handler = $this->changeHandlers[$index];
            $buffer->connectSignal(
                'changed',
                fn () => $handler($this, $buffer),
                [],
                true,
            );
        }

        $this->bufferHandlerCounts[$id] = $total;
    }

    private function applyLanguage(RawBuffer $buffer, string $languageId): void
    {
        $language = LanguageManager::getDefault()?->getLanguage($languageId);

        if ($language !== null) {
            $buffer->setLanguage($language);
        }
    }

    private function applyScheme(RawBuffer $buffer, string $schemeId): void
    {
        $scheme = StyleSchemeManager::getDefault()?->getScheme($schemeId);

        if ($scheme !== null) {
            $buffer->setStyleScheme($scheme);
        }
    }

    private static function ffi(): FFI
    {
        return self::$ffi ??= FFI::cdef(
            'void gtk_text_view_set_buffer(void *view, void *buffer);',
            'libgtk-4.so.1',
        );
    }

    /** @return array{offset: int, line: int, character: int} */
    public function cursor(): array
    {
        return GtkText::cursor($this->buffer->handle());
    }

    /** Rectangle du curseur dans la vue (pour ancrer le popover IntelliSense). */
    public function cursorRect(): array
    {
        return GtkText::cursorRect($this->raw()->handle(), $this->buffer->handle());
    }

    /** Point de code Unicode du caractère avant le curseur. */
    public function charBeforeCursor(): int
    {
        return GtkText::charBeforeCursor($this->buffer->handle());
    }

    /** Mot en cours de frappe avant le curseur. */
    public function wordPrefix(): string
    {
        return GtkText::wordPrefix($this->buffer->handle());
    }

    public function replacePrefix(int $characters, string $replacement): void
    {
        GtkText::replacePrefix($this->buffer->handle(), $characters, $replacement);
    }

    public function moveCursorToEnd(): static
    {
        GtkText::moveCursorToEnd($this->buffer->handle());
        return $this;
    }

    /** Ligne 0-indexée (DBGp compte à partir de 1 : soustraire côté appelant). */
    public function moveCursorToLine(int $line): static
    {
        GtkText::moveCursorToLine($this->buffer->handle(), $line);
        return $this;
    }

    /** Ligne et colonne 0-indexées. La colonne est bornée par GTK à la ligne. */
    public function moveCursorTo(int $line, int $character = 0): static
    {
        GtkText::moveCursorTo($this->buffer->handle(), $line, $character);
        return $this;
    }

    /** Sélection par offsets en octets dans le buffer. */
    public function selectRange(int $start, int $end): static
    {
        GtkText::selectOffsets($this->buffer->handle(), $start, $end);
        return $this;
    }

    /** Remplace une plage par un texte, en conservant l'historique d'annulation. */
    public function replaceRange(int $start, int $end, string $replacement): static
    {
        GtkText::replaceRange($this->buffer->handle(), $start, $end, $replacement);
        return $this;
    }

    public function scrollToOffset(int $offset): static
    {
        GtkText::scrollToOffset($this->raw()->handle(), $this->buffer->handle(), $offset);
        return $this;
    }

    public function scrollToLine(int $line): static
    {
        GtkText::scrollToLine($this->raw()->handle(), $this->buffer->handle(), $line);
        return $this;
    }

    /**
     * Handler : function (CodeEditor $editor, int $keyval, int $state): bool
     * Retourner true consomme la touche.
     */
    public function onKeyPressed(callable $handler): static
    {
        if ($this->keyController === null) {
            $this->keyController = RawEventControllerKey::new();
            $this->raw()->addController($this->keyController);
        }

        $this->keyController->onKeyPressed(
            fn ($controller, int $keyval, int $keycode, int $state): bool
                => (bool) $handler($this, $keyval, $state),
        );

        return $this;
    }

    public function charCount(): int
    {
        return $this->buffer->getCharCount();
    }

    public function lineCount(): int
    {
        return $this->buffer->getLineCount();
    }

    public function editable(bool $editable = true): static
    {
        $this->raw()->setEditable($editable);
        return $this;
    }

    /**
     * Surligne des lignes 0-based avec le tag de diff.
     *
     * @param list<int> $lines
     */
    public function highlightLines(array $lines, string $tag = 'cyonima-diff-add'): static
    {
        $handle = $this->buffer->handle();
        GtkText::removeTagEverywhere($handle, $tag);
        $text = $this->text();
        $length = strlen($text);
        $starts = [0];

        for ($offset = 0; $offset < $length; $offset++) {
            if ($text[$offset] === "\n") {
                $starts[] = $offset + 1;
            }
        }

        $count = count($starts);

        foreach (array_unique($lines) as $line) {
            if ($line < 0 || $line >= $count) {
                continue;
            }

            $start = $starts[$line];
            $end = $line + 1 < $count ? $starts[$line + 1] - 1 : $length;
            GtkText::applyTagByName($handle, $tag, $start, $end);
        }

        return $this;
    }

    /** @param list<int> $lines lignes 0-based */
    public function breakpointLines(array $lines): static
    {
        GtkSourceMarks::setBreakpoints($this->buffer->handle(), $lines);

        return $this;
    }

    public function clearBreakpoints(): static
    {
        GtkSourceMarks::clearBreakpoints($this->buffer->handle());

        return $this;
    }

    /** @param list<int> $lines lignes 0-based */
    public function diagnosticLines(array $lines, int $severity = 1): static
    {
        $tag = $severity === 1
            ? 'cyonima-diagnostic-error'
            : 'cyonima-diagnostic-warning';

        $this->clearDiagnostics();

        $this->highlightLines($lines, $tag);
        GtkSourceMarks::set($this->buffer->handle(), $lines, $severity);

        return $this;
    }

    public function foldLineRange(int $start, int $end): static
    {
        if ($end < $start) {
            return $this;
        }

        [$startOffset, $endOffset] = $this->lineRangeOffsets($start, $end);

        if ($startOffset === null || $endOffset === null) {
            return $this;
        }

        GtkText::applyTagByName($this->buffer->handle(), 'cyonima-fold', $startOffset, $endOffset);

        return $this;
    }

    public function unfoldLineRange(int $start, int $end): static
    {
        if ($end < $start) {
            return $this;
        }

        [$startOffset, $endOffset] = $this->lineRangeOffsets($start, $end);

        if ($startOffset === null || $endOffset === null) {
            return $this;
        }

        GtkText::removeTagByName($this->buffer->handle(), 'cyonima-fold', $startOffset, $endOffset);

        return $this;
    }

    /** Replie ou déplie la région englobant la ligne donnée (0-based). */
    public function toggleFoldAtLine(int $line): bool
    {
        $this->syncFoldRegions();
        $candidate = null;

        foreach ($this->foldRegions as $region) {
            if ($region['start'] <= $line && $line <= $region['end']) {
                if ($candidate === null || $region['start'] > $candidate['start']) {
                    $candidate = $region;
                }
            }
        }

        if ($candidate === null) {
            return false;
        }

        $header = $candidate['start'];
        $folded = &$this->foldedState();

        if (isset($folded[$header])) {
            return $this->unfoldRegionAt($header);
        }

        $folded[$header] = $candidate['end'];
        $this->foldLineRange($header + 1, max($header + 1, $candidate['end'] - 1));
        $this->refreshFoldGutter();

        return true;
    }

    public function unfoldRegionAt(int $headerLine): bool
    {
        $folded = &$this->foldedState();

        if (!isset($folded[$headerLine])) {
            return false;
        }

        $end = $folded[$headerLine];
        unset($folded[$headerLine]);
        $this->unfoldLineRange($headerLine + 1, max($headerLine + 1, $end - 1));
        $this->refreshFoldGutter();

        return true;
    }

    public function foldedCount(): int
    {
        return count($this->foldedState());
    }

    public function foldGutterMarkCount(): int
    {
        return count($this->foldMarkNames);
    }

    public function unfoldAll(): static
    {
        GtkText::removeTagEverywhere($this->buffer->handle(), 'cyonima-fold');
        $this->foldedByBuffer[$this->bufferKey()] = [];
        $this->refreshFoldGutter();

        return $this;
    }

    public function contentVersion(): int
    {
        return $this->contentVersion;
    }

    private function connectFoldRefresh(RawBuffer $buffer): void
    {
        $buffer->connectSignal(
            'changed',
            function () use ($buffer): void {
                $this->contentVersion++;

                if ($this->buffer === $buffer) {
                    $this->scheduleFoldRefresh();
                }
            },
            [],
            true,
        );
    }

    private function scheduleFoldRefresh(): void
    {
        if ($this->foldRefreshTimer !== null) {
            Loop::cancelTimer($this->foldRefreshTimer);
        }

        $this->foldRefreshTimer = Loop::after(250, function (): void {
            $this->foldRefreshTimer = null;
            $this->refreshFoldGutter();
        });
    }

    private function attachFoldGutter(): void
    {
        $gutter = GtkSourceGutter::left($this->raw()->handle());

        if ($gutter === null) {
            return;
        }

        $click = RawGestureClick::new();
        $click->connectSignal(
            RawGestureClick::SIGNAL_PRESSED,
            function (RawGestureClick $gesture, int $press, float $x, float $y): void {
                if ($x > 24) {
                    return;
                }

                $line = GtkText::lineAtY($this->raw()->handle(), (int) $y);
                $this->toggleFoldAtLine($line);
            },
            ['int', 'double', 'double'],
            false,
        );
        GtkSourceGutter::addController($gutter, $click->handle());
        $this->gutterClick = $click;
    }

    private function refreshFoldGutter(): void
    {
        if ($this->foldRefreshTimer !== null) {
            Loop::cancelTimer($this->foldRefreshTimer);
            $this->foldRefreshTimer = null;
        }

        $handle = $this->buffer->handle();

        foreach ($this->foldMarkNames as $name) {
            GtkSourceMarks::removeMark($handle, $name);
        }
        $this->foldMarkNames = [];

        $this->syncFoldRegions();
        $folded = $this->foldedState();

        foreach ($this->foldRegions as $region) {
            $name = 'cyonima-fold-' . $region['start'];
            $category = isset($folded[$region['start']])
                ? GtkSourceMarks::CATEGORY_FOLD_CLOSED
                : GtkSourceMarks::CATEGORY_FOLD_OPEN;

            if (GtkSourceMarks::addMark($handle, $region['start'], $category, $name)) {
                $this->foldMarkNames[] = $name;
            }
        }
    }

    private function syncFoldRegions(): void
    {
        $key = $this->bufferKey() . ':' . $this->contentVersion;

        if ($key === $this->foldCacheKey) {
            return;
        }

        $this->foldCacheKey = $key;
        $this->foldRegions = FoldRegions::fromCode($this->text());
    }

    /** @return array<int, int> */
    private function &foldedState(): array
    {
        $key = $this->bufferKey();

        if (!isset($this->foldedByBuffer[$key])) {
            $this->foldedByBuffer[$key] = [];
        }

        return $this->foldedByBuffer[$key];
    }

    private function bufferKey(): int
    {
        return (int) FFI::cast('uintptr_t', $this->buffer->handle())->cdata;
    }

    /** @return null|array{0: int, 1: int} */
    private function lineRangeOffsets(int $start, int $end): ?array
    {
        $text = $this->text();
        $length = strlen($text);
        $starts = [0];

        for ($offset = 0; $offset < $length; $offset++) {
            if ($text[$offset] === "\n") {
                $starts[] = $offset + 1;
            }
        }

        if (!isset($starts[$start])) {
            return null;
        }

        return [$starts[$start], $starts[$end + 1] ?? $length];
    }

    public function clearDiagnostics(): static
    {
        $handle = $this->buffer->handle();
        GtkText::removeTagEverywhere($handle, 'cyonima-diagnostic-error');
        GtkText::removeTagEverywhere($handle, 'cyonima-diagnostic-warning');
        GtkSourceMarks::clear($handle);

        return $this;
    }

    public function undo(): static
    {
        $this->buffer->undo();
        return $this;
    }

    public function redo(): static
    {
        $this->buffer->redo();
        return $this;
    }

    public function canUndo(): bool
    {
        return $this->buffer->getCanUndo();
    }

    public function canRedo(): bool
    {
        return $this->buffer->getCanRedo();
    }

    public function selectAll(): static
    {
        GtkText::selectAll($this->buffer->handle());
        return $this;
    }

    public function hasSelection(): bool
    {
        return $this->buffer->getHasSelection();
    }
}
