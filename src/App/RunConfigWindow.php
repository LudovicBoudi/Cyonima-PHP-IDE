<?php

declare(strict_types=1);

namespace Cyonima\App;

use Cyonima\Gtk\Raw\Orientation;
use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\RunConfiguration;
use Cyonima\UI\AdwWindow;
use Cyonima\UI\Box;
use Cyonima\UI\Button;
use Cyonima\UI\Entry;
use Cyonima\UI\Label;
use Cyonima\UI\ScrolledWindow;
use Cyonima\UI\SectionLabel;
use Cyonima\UI\Select;
use Cyonima\UI\Theme;
use Cyonima\UI\Widget;

/** Éditeur des configurations d’exécution du projet. */
final class RunConfigWindow
{
    private AdwWindow $window;

    private RunConfiguration $run;

    private Box $list;

    private Label $status;

    private Entry $name;

    private Entry $entry;

    private Entry $arguments;

    private Entry $workingDirectory;

    private Entry $environment;

    private Entry $modules;

    private Select $type;

    private Select $package;

    private Button $deleteButton;

    private ?string $selected = null;

    /** @var list<Button> */
    private array $listButtons = [];

    /** @var null|\Closure(RunConfiguration): void */
    private ?\Closure $onSaved;

    /** @var null|\Closure(): void */
    private ?\Closure $onClosed;

    public function __construct(
        AdwApplication $app,
        RunConfiguration $run,
        ?callable $onSaved = null,
        ?callable $onClosed = null,
    ) {
        $this->run = $run;
        $this->onSaved = $onSaved === null ? null : $onSaved(...);
        $this->onClosed = $onClosed === null ? null : $onClosed(...);

        $this->window = $app->window(
            'Configurations d’exécution',
            basename($run->root()),
        );
        $this->window->raw()->setDefaultSize(920, 680);
        Theme::apply($this->window);

        $this->name = new Entry('Nom de la configuration');
        $this->type = new Select(['PHP interprété', 'Natif (ELF)']);
        $this->entry = new Entry('src/main.php');
        $this->arguments = new Entry('--verbose');
        $this->workingDirectory = new Entry('(racine du projet)');
        $this->environment = new Entry('APP_ENV=dev; DEBUG=1');
        $this->modules = new Entry('sqlite, math');
        $this->package = new Select(['Aucun', 'AppImage', 'Flatpak']);
        $this->deleteButton = (new Button('Supprimer'))
            ->onClicked(fn () => $this->deleteSelection());
        $this->status = (new Label('Prêt'))->cssClass('scene-hint')->wrap(true)->xalign(0.0);

        $this->window->onCloseRequest(function (): void {
            if ($this->onClosed !== null) {
                ($this->onClosed)();
            }
        });

        $this->build();
        $this->selectName($run->activeName());
    }

    public function present(): void
    {
        $this->window->present();
    }

    public function close(): void
    {
        $this->window->raw()->close();
    }

    public function run(): RunConfiguration
    {
        return $this->run;
    }

    public function configurationCount(): int
    {
        return count($this->run->all());
    }

    public function addConfiguration(string $name = ''): ?array
    {
        $name = trim($name);

        if ($name === '') {
            $index = count($this->run->all()) + 1;
            do {
                $name = 'Configuration ' . $index++;
            } while ($this->run->find($name) !== null);
        }

        $configuration = $this->run->add($name);

        if ($configuration === null) {
            return null;
        }

        $this->persist();
        $this->refreshList();
        $this->selectName($name);

        return $configuration;
    }

    public function deleteSelection(): bool
    {
        if ($this->selected === null || !$this->run->remove($this->selected)) {
            return false;
        }

        $this->persist();
        $this->refreshList();
        $this->selectName($this->run->activeName());

        return true;
    }

    public function setActiveSelection(): bool
    {
        if ($this->selected === null || !$this->run->setActive($this->selected)) {
            return false;
        }

        $this->persist();
        $this->refreshList();
        $this->status->text('Configuration active : ' . $this->selected);

        return true;
    }

    public function apply(): bool
    {
        if ($this->selected === null) {
            return false;
        }

        $configuration = $this->run->update($this->selected, [
            'name' => $this->name->text(),
            'type' => $this->type->selectedIndex() === 1 ? 'native' : 'php',
            'entry' => $this->entry->text(),
            'arguments' => $this->arguments->text(),
            'workingDirectory' => $this->workingDirectory->text(),
            'environment' => $this->environment->text(),
            'modules' => $this->parseModules($this->modules->text()),
            'package' => ['none', 'appimage', 'flatpak'][$this->package->selectedIndex()] ?? 'none',
        ]);

        if ($configuration === null) {
            $this->status->text('Nom vide ou déjà utilisé');
            return false;
        }

        $this->selected = (string) $configuration['name'];
        $this->persist();
        $this->refreshList();
        $this->selectName($this->selected);
        $this->status->text('Configuration enregistrée');

        return true;
    }

    // --- Interface ---------------------------------------------------------

    private function build(): void
    {
        $listPanel = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('scene-panel')
            ->expand(false, true);
        $listPanel->raw()->setSizeRequest(240, -1);
        $listPanel->append(
            (new SectionLabel('CONFIGURATIONS', 'view-list-symbolic')),
        );

        $this->list = new Box(Orientation::VERTICAL, 2);
        $listPanel->append(
            (new ScrolledWindow($this->list))->sizeRequest(220, 360),
            (new Button('+ Nouvelle configuration'))
                ->onClicked(fn () => $this->addConfiguration()),
            (new Label(
                'La configuration active est utilisée par « Exécuter la configuration ».',
            ))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0),
        );

        $form = (new Box(Orientation::VERTICAL, 6))
            ->cssClass('scene-panel')
            ->expand();

        $form->append(
            $this->field('Nom', $this->name),
            $this->pair($this->field('Type', $this->type), $this->field('Packaging', $this->package)),
            $this->field('Fichier d’entrée', $this->entry),
            $this->field('Arguments', $this->arguments),
            $this->field('Répertoire de travail', $this->workingDirectory),
            $this->field('Environnement', $this->environment),
            (new Label('Variables séparées par « ; », par exemple APP_ENV=dev; DEBUG=1.'))
                ->cssClass('scene-hint')
                ->xalign(0.0),
            $this->field('Modules natifs', $this->modules),
            (new Label(
                'Modules : sqlite, fs, math, talib, ops, audio, gamepad, gl, curl, ssh2.',
            ))
                ->cssClass('scene-hint')
                ->wrap(true)
                ->xalign(0.0),
            (new Box(Orientation::HORIZONTAL, 6))
                ->append(
                    (new Button('Appliquer'))
                        ->cssClass('suggested-action')
                        ->onClicked(fn () => $this->apply()),
                    (new Button('Activer'))
                        ->onClicked(fn () => $this->setActiveSelection()),
                    $this->deleteButton,
                )
                ->marginTop(10),
            (new SectionLabel('JOURNAL', 'utilities-terminal-symbolic')),
            $this->status,
        );

        $root = (new Box(Orientation::HORIZONTAL, 0))
            ->append($listPanel, (new ScrolledWindow($form))->expand())
            ->expand();
        $this->window->content($root);
    }

    private function field(string $label, Widget $widget): Widget
    {
        return (new Box(Orientation::VERTICAL, 2))->append(
            (new Label($label))->cssClass('scene-hint')->xalign(0.0),
            $widget,
        );
    }

    private function pair(Widget $left, Widget $right): Box
    {
        return (new Box(Orientation::HORIZONTAL, 6))
            ->append($left, $right)
            ->homogeneous();
    }

    private function refreshList(): void
    {
        foreach ($this->listButtons as $button) {
            $this->list->remove($button);
        }

        $this->listButtons = [];

        foreach ($this->run->names() as $name) {
            $button = (new Button($name))->cssClass('scene-list-item');

            if ($name === $this->run->activeName()) {
                $button->cssClass('selected');
            }

            $button->onClicked(fn () => $this->selectName($name));
            $this->list->append($button);
            $this->listButtons[] = $button;
        }
    }

    private function selectName(?string $name): void
    {
        if ($name === null) {
            return;
        }

        $configuration = $this->run->find($name);

        if ($configuration === null) {
            return;
        }

        $this->selected = $name;
        $this->name->setText((string) $configuration['name']);
        $this->entry->setText((string) $configuration['entry']);
        $this->arguments->setText((string) $configuration['arguments']);
        $this->workingDirectory->setText((string) $configuration['workingDirectory']);
        $this->environment->setText((string) $configuration['environment']);
        $this->modules->setText(implode(', ', (array) $configuration['modules']));
        $this->type->setSelected($configuration['type'] === 'native' ? 1 : 0);
        $this->package->setSelected(
            array_search((string) $configuration['package'], ['none', 'appimage', 'flatpak'], true) ?: 0,
        );
        $this->refreshList();
        $this->status->text('Configuration sélectionnée : ' . $name);
    }

    private function persist(): void
    {
        $result = $this->run->save();

        if (!$result['ok']) {
            $this->status->text($result['message']);
            return;
        }

        if ($this->onSaved !== null) {
            ($this->onSaved)($this->run);
        }
    }

    /** @return list<string> */
    private function parseModules(string $raw): array
    {
        $modules = [];

        foreach (preg_split('/[,\s]+/', $raw) ?: [] as $module) {
            $module = trim($module);

            if (in_array($module, RunConfiguration::MODULES, true)
                && !in_array($module, $modules, true)
            ) {
                $modules[] = $module;
            }
        }

        return $modules;
    }
}
