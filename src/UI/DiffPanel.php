<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Orientation;

/**
 * Vue de diff colorée par GtkSourceView, avec édition inline de la version
 * courante du fichier.
 */
final class DiffPanel extends Widget
{
    private Label $titleLabel;
    private CodeEditor $editor;
    private Button $editButton;
    private Button $saveButton;
    private Button $cancelButton;

    private string $path = '';
    private string $diff = '';
    private bool $editable = false;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onSaved;

    public function __construct(?callable $onSaved = null)
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 0));

        $this->onSaved = $onSaved === null ? null : $onSaved(...);

        $this->titleLabel = (new Label('Aucun diff sélectionné'))
            ->cssClass('diff-title')
            ->expand(true, false);

        $this->editButton = (new Button('Éditer'))
            ->cssClass('diff-action')
            ->tooltip('Éditer la version courante du fichier')
            ->onClicked(fn (): bool => $this->edit())
            ->visible(false);

        $this->saveButton = (new Button('Enregistrer'))
            ->cssClass('diff-action')
            ->tooltip('Écrire la version éditée')
            ->onClicked(fn (): bool => $this->save())
            ->visible(false);

        $this->cancelButton = (new Button('Annuler'))
            ->cssClass('diff-action')
            ->onClicked(fn (): static => $this->cancel())
            ->visible(false);

        $toolbar = (new Box(Orientation::HORIZONTAL, 6))
            ->cssClass('diff-toolbar')
            ->append(
                $this->titleLabel,
                $this->editButton,
                $this->saveButton,
                $this->cancelButton,
            );

        $this->editor = new CodeEditor('diff');
        $this->editor->editable(false);

        $this->raw()->append($toolbar->raw());
        $this->raw()->append(
            (new ScrolledWindow($this->editor))->expand()->raw(),
        );
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function show(string $path, string $diff): static
    {
        $this->path = $path;
        $this->diff = trim($diff) !== '' ? $diff : 'Aucune différence';
        $this->editable = false;
        $this->titleLabel->text('Diff — ' . $path);
        $this->editor->editable(false);
        $this->editor->setText($this->diff);
        $this->editor->moveCursorToLine(0);
        $this->editButton->visible(is_file($path));
        $this->saveButton->visible(false);
        $this->cancelButton->visible(false);

        return $this;
    }

    public function edit(): bool
    {
        if ($this->path === '' || !is_file($this->path)) {
            return false;
        }

        $content = @file_get_contents($this->path);

        if ($content === false) {
            return false;
        }

        $this->editable = true;
        $this->titleLabel->text('Édition — ' . $this->path);
        $this->editor->editable(true);
        $this->editor->setText($content);
        $this->editor->highlightLines($this->addedLines($this->diff));
        $this->editButton->visible(false);
        $this->saveButton->visible(true);
        $this->cancelButton->visible(true);

        return true;
    }

    public function save(): bool
    {
        if (!$this->editable || $this->path === '') {
            return false;
        }

        if (@file_put_contents($this->path, $this->editor->text(), LOCK_EX) === false) {
            return false;
        }

        $this->editable = false;
        $this->editor->editable(false);
        $this->titleLabel->text('Enregistré — ' . $this->path);
        $this->editButton->visible(true);
        $this->saveButton->visible(false);
        $this->cancelButton->visible(false);

        if ($this->onSaved !== null) {
            ($this->onSaved)($this->path);
        }

        return true;
    }

    public function cancel(): static
    {
        if ($this->path !== '' && is_file($this->path)) {
            $this->show($this->path, $this->diff);
        }

        return $this;
    }

    public function clear(): static
    {
        $this->path = '';
        $this->diff = '';
        $this->editable = false;
        $this->titleLabel->text('Aucun diff sélectionné');
        $this->editor->editable(false);
        $this->editor->setText('');
        $this->editButton->visible(false);
        $this->saveButton->visible(false);
        $this->cancelButton->visible(false);

        return $this;
    }

    public function title(): string
    {
        return $this->titleLabel->getText();
    }

    public function text(): string
    {
        return $this->editor->text();
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isEditing(): bool
    {
        return $this->editable;
    }

    public function editor(): CodeEditor
    {
        return $this->editor;
    }

    /** @return list<int> */
    private function addedLines(string $diff): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $diff) ?: [];
        $newLine = 0;
        $added = [];

        foreach ($lines as $line) {
            if (preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)/', $line, $match) === 1) {
                $newLine = (int) $match[1];
                continue;
            }

            if (str_starts_with($line, 'diff ')
                || str_starts_with($line, 'index ')
                || str_starts_with($line, '--- ')
                || str_starts_with($line, '+++ ')) {
                continue;
            }

            if ($line === '') {
                continue;
            }

            if (str_starts_with($line, '+')) {
                $added[] = $newLine - 1;
                $newLine++;
                continue;
            }

            if (str_starts_with($line, ' ')) {
                $newLine++;
            }
        }

        return array_values(array_unique(array_filter(
            $added,
            static fn (int $line): bool => $line >= 0,
        )));
    }
}
