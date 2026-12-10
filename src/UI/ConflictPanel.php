<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\ConflictFile;
use Throwable;

/**
 * Éditeur de conflits à trois volets : mien, base, leur, avec résolution
 * bloc par bloc et aperçu du résultat.
 */
final class ConflictPanel extends Widget
{
    private Label $titleLabel;
    private Label $countLabel;
    private RawBox $conflictBox;
    private CodeEditor $preview;

    private ?ConflictFile $document = null;
    private string $path = '';

    /** @var array<int, string> */
    private array $choices = [];

    /** @var list<Widget> */
    private array $rows = [];

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onSaved;

    public function __construct(?callable $onSaved = null)
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 6));

        $this->onSaved = $onSaved === null ? null : $onSaved(...);

        $this->titleLabel = (new Label('Aucun conflit'))->cssClass('conflict-title');
        $this->countLabel = (new Label(''))->cssClass('conflict-count');

        $this->conflictBox = RawBox::new(Orientation::VERTICAL, 8);

        $this->preview = new CodeEditor('php');
        $this->preview->editable(false);

        $saveButton = (new Button('Enregistrer la résolution'))
            ->cssClass('conflict-save')
            ->onClicked(fn (): bool => $this->save());

        $previewBox = (new Box(Orientation::VERTICAL, 4))
            ->cssClass('conflict-preview')
            ->append(
                (new Label('Résultat'))->cssClass('conflict-side-title'),
                $saveButton,
                (new ScrolledWindow($this->preview))->expand(),
            );

        $this->raw()->append($this->titleLabel->raw());
        $this->raw()->append($this->countLabel->raw());
        $this->raw()->append(
            (new ScrolledWindow($this->rawBoxWidget()))
                ->expand()
                ->raw(),
        );
        $this->raw()->append($previewBox->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function load(string $path): bool
    {
        $content = @file_get_contents($path);

        if ($content === false) {
            return false;
        }

        $this->path = $path;
        $this->document = ConflictFile::parse($content);
        $this->choices = array_fill(0, $this->document->conflictCount(), 'ours');
        $this->titleLabel->text('Conflits — ' . $path);
        $this->countLabel->text(
            $this->document->conflictCount()
                . ' conflit(s) · choisissez un côté par bloc',
        );

        foreach ($this->rows as $row) {
            $this->conflictBox->remove($row->raw());
        }

        $this->rows = [];

        foreach ($this->document->conflicts() as $index => $conflict) {
            $this->rows[] = $this->conflictRow($index, $conflict);
        }

        $this->refreshPreview();

        return true;
    }

    public function count(): int
    {
        return $this->document?->conflictCount() ?? 0;
    }

    public function choices(): array
    {
        return $this->choices;
    }

    public function setChoice(int $index, string $choice): static
    {
        if (!in_array($choice, ['ours', 'base', 'theirs', 'both'], true)) {
            return $this;
        }

        if (array_key_exists($index, $this->choices)) {
            $this->choices[$index] = $choice;
            $this->refreshPreview();
        }

        return $this;
    }

    public function resolved(): string
    {
        return $this->document?->resolve($this->choices) ?? '';
    }

    public function save(): bool
    {
        if ($this->document === null || $this->path === '') {
            return false;
        }

        if (@file_put_contents($this->path, $this->resolved(), LOCK_EX) === false) {
            return false;
        }

        $this->countLabel->text('Résolution enregistrée');

        if ($this->onSaved !== null) {
            ($this->onSaved)($this->path);
        }

        return true;
    }

    private function refreshPreview(): void
    {
        $this->preview->setText($this->resolved());
    }

    /** @param array{ours: string, base: string, theirs: string, line: int} $conflict */
    private function conflictRow(int $index, array $conflict): Widget
    {
        $header = (new Label('Conflit ' . ($index + 1) . ' — ligne ' . $conflict['line']))
            ->cssClass('conflict-header');

        $columns = (new Box(Orientation::HORIZONTAL, 6))->homogeneous(true);
        $columns->append(
            $this->side('Mien', $conflict['ours']),
            $this->side('Base', $conflict['base']),
            $this->side('Leur', $conflict['theirs']),
        );

        $actions = (new Box(Orientation::HORIZONTAL, 4))->cssClass('conflict-actions');

        foreach ([
            'ours' => 'Mien',
            'base' => 'Base',
            'theirs' => 'Leur',
            'both' => 'Les deux',
        ] as $choice => $label) {
            $button = (new Button($label))
                ->cssClass('conflict-choice')
                ->onClicked(function () use ($index, $choice): void {
                    $this->setChoice($index, $choice);
                });

            if (($this->choices[$index] ?? 'ours') === $choice) {
                $button->cssClass('active');
            }

            $actions->append($button);
        }

        return (new Box(Orientation::VERTICAL, 4))
            ->cssClass('conflict-block')
            ->append($header, $columns, $actions);
    }

    private function side(string $title, string $text): Widget
    {
        $label = (new Label($text === '' ? '—' : $text))
            ->cssClass('conflict-side')
            ->wrap(true)
            ->selectable(true)
            ->xalign(0.0);

        return (new Box(Orientation::VERTICAL, 2))
            ->cssClass('conflict-column')
            ->append(
                (new Label($title))->cssClass('conflict-side-title'),
                (new ScrolledWindow($label))->expand(),
            );
    }

    /**
     * Enveloppe le conteneur brut pour le ScrolledWindow.
     */
    private function rawBoxWidget(): Widget
    {
        // RawBox n'est pas un Widget de la façade : on l'expose via un Box
        // minimal qui possède déjà le bon handle.
        return new class($this->conflictBox) extends Widget {
            public function __construct(RawBox $raw)
            {
                parent::__construct($raw);
            }
        };
    }
}
