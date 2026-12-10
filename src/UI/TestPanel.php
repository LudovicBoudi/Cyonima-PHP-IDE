<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Label as RawLabel;
use Cyonima\Gtk\Raw\ListBox as RawListBox;
use Cyonima\Gtk\Raw\ListBoxRow as RawListBoxRow;
use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\TestRunner;

/**
 * Panneau de tests : découverte, exécution et résultats cliquables.
 */
final class TestPanel extends Widget
{
    private TestRunner $runner;

    private Label $summaryLabel;
    private Label $statusLabel;
    private Button $runAllButton;
    private Button $runCurrentButton;
    private RawListBox $fileList;
    private RawListBox $resultList;

    /** @var list<RawListBoxRow> */
    private array $fileRows = [];

    /** @var list<RawListBoxRow> */
    private array $resultRows = [];

    /** @var list<string> */
    private array $tests = [];

    /** @var list<array{file: string, line: int, message: string}> */
    private array $failures = [];

    private bool $running = false;

    private ?string $currentFile = null;

    /** @var \Closure(string, int): void */
    private \Closure $onOpen;

    /** @var (\Closure(string): void)|null */
    private ?\Closure $onMessage;

    public function __construct(string $root, callable $onOpen, ?callable $onMessage = null)
    {
        parent::__construct(RawBox::new(Orientation::VERTICAL, 6));

        $this->runner = new TestRunner($root);
        $this->onOpen = $onOpen(...);
        $this->onMessage = $onMessage === null ? null : $onMessage(...);

        $this->summaryLabel = (new Label('Aucun test exécuté'))
            ->cssClass('tests-summary')
            ->xalign(0.0);
        $this->statusLabel = (new Label(''))
            ->cssClass('tests-status')
            ->xalign(0.0);

        $this->runAllButton = (new Button('Lancer tous les tests'))
            ->cssClass('tests-action')
            ->onClicked(fn (): ?object => $this->runAll());
        $this->runCurrentButton = (new Button('Tester le fichier courant'))
            ->cssClass('tests-action')
            ->onClicked(fn (): ?object => $this->runCurrent($this->currentFile ?? ''));

        $toolbar = (new Box(Orientation::HORIZONTAL, 4))
            ->cssClass('tests-toolbar')
            ->append($this->runAllButton, $this->runCurrentButton);

        $this->fileList = RawListBox::new();
        $this->fileList->setSelectionMode(1);

        $this->resultList = RawListBox::new();
        $this->resultList->setSelectionMode(1);
        $this->resultList->setActivateOnSingleClick(true);
        $this->resultList->onRowActivated(function ($listBox, $row): void {
            $wrapped = RawListBoxRow::wrap($row, false);
            $failure = $this->failures[$wrapped->getIndex()] ?? null;

            if ($failure !== null && $failure['file'] !== '') {
                ($this->onOpen)($failure['file'], max(1, $failure['line']));
            }
        });

        $this->raw()->append($toolbar->raw());
        $this->raw()->append($this->summaryLabel->raw());
        $this->raw()->append($this->statusLabel->raw());
        $this->raw()->append(
            (new Label('Fichiers de test'))->cssClass('tests-section')->raw(),
        );
        $this->raw()->append($this->fileList);
        $this->raw()->append(
            (new Label('Résultats'))->cssClass('tests-section')->raw(),
        );
        $this->raw()->append($this->resultList);

        $this->refresh();
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    /** @return list<string> */
    public function tests(): array
    {
        return $this->tests;
    }

    /** @return list<array{file: string, line: int, message: string}> */
    public function failures(): array
    {
        return $this->failures;
    }

    public function summary(): string
    {
        return $this->summaryLabel->getText();
    }

    public function isRunning(): bool
    {
        return $this->running;
    }

    public function setCurrentFile(?string $path): static
    {
        $this->currentFile = $path;

        return $this;
    }

    public function runAll(): ?TestRunner
    {
        return $this->run(null);
    }

    public function runFile(string $path): ?TestRunner
    {
        return $this->run($path);
    }

    public function runCurrent(string $path): ?TestRunner
    {
        return $this->run($path !== '' ? $path : null);
    }

    public function refresh(): static
    {
        foreach ($this->fileRows as $row) {
            $this->fileList->remove($row);
        }

        $this->fileRows = [];
        $this->tests = $this->runner->discover();

        if (!$this->runner->available()) {
            $this->statusLabel->text('PHPUnit ou tests/run.php introuvable');
        } else {
            $this->statusLabel->text(
                count($this->tests) . ' fichier(s) de test détecté(s)',
            );
        }

        foreach ($this->tests as $path) {
            $label = (new Label($path))->cssClass('tests-file')->expand(true, false);
            $run = (new IconButton('media-playback-start-symbolic', 'Exécuter ce fichier'))
                ->onClicked(function () use ($path): void {
                    $this->runFile($path);
                });
            $open = (new IconButton('document-open-symbolic', 'Ouvrir'))
                ->onClicked(function () use ($path): void {
                    ($this->onOpen)($this->runner->root() . '/' . $path, 1);
                });

            $row = RawListBoxRow::new();
            $row->setChild(
                (new Box(Orientation::HORIZONTAL, 4))
                    ->append($label, $run, $open)
                    ->raw(),
            );
            $row->setActivatable(false);
            $this->fileList->append($row);
            $this->fileRows[] = $row;
        }

        return $this;
    }

    private function run(?string $path): ?TestRunner
    {
        if ($this->running) {
            return null;
        }

        $process = $this->runner->run($path, function (array $report): void {
            $this->running = false;
            $this->summaryLabel->text($report['summary']);
            $this->statusLabel->text(sprintf(
                '%d échec(s), %d ignoré(s)',
                $report['failed'],
                $report['skipped'],
            ));
            $this->renderFailures($report['failures']);

            if ($this->onMessage !== null) {
                ($this->onMessage)($report['summary']);
            }
        });

        if ($process === null) {
            $this->statusLabel->text('Aucun lanceur de tests disponible');
            return null;
        }

        $this->running = true;
        $this->summaryLabel->text('Tests en cours…');
        $this->statusLabel->text('Exécution…');

        return $this->runner;
    }

    /** @param list<array{file: string, line: int, message: string}> $failures */
    private function renderFailures(array $failures): void
    {
        foreach ($this->resultRows as $row) {
            $this->resultList->remove($row);
        }

        $this->resultRows = [];
        $this->failures = $failures;

        foreach ($failures as $failure) {
            $location = $failure['file'] === ''
                ? ''
                : $failure['file'] . ':' . $failure['line'] . '  ';
            $label = (new Label($location . $failure['message']))
                ->cssClass('tests-failure')
                ->expand(true, false);

            $row = RawListBoxRow::new();
            $row->setChild($label->raw());
            $row->setActivatable($failure['file'] !== '');
            $this->resultList->append($row);
            $this->resultRows[] = $row;
        }
    }
}
