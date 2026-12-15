<?php

declare(strict_types=1);

namespace Cyonima\UI;

use Cyonima\Gtk\Raw\Box as RawBox;
use Cyonima\Gtk\Raw\Orientation;

/**
 * Barre d’outils contextuelle à la Visual Studio.
 *
 * Les actions Enregistrer, Exécuter, Compiler, Déboguer, Point d’arrêt et
 * Exporter sont activées selon le fichier courant, le projet et l’état du
 * débogueur. Le libellé de contexte rappelle le document et le mode courant.
 */
final class EditorToolbar extends Widget
{
    /**
     * @var array<string, array{
     *     icon: string,
     *     tooltip: string,
     *     shortcut: string
     * }>
     */
    private const ACTIONS = [
        'save' => [
            'icon' => 'document-save-symbolic',
            'tooltip' => 'Enregistrer',
            'shortcut' => 'Ctrl+S',
        ],
        'run' => [
            'icon' => 'media-playback-start-symbolic',
            'tooltip' => 'Exécuter',
            'shortcut' => 'F5',
        ],
        'compile' => [
            'icon' => 'application-x-executable-symbolic',
            'tooltip' => 'Compiler en natif',
            'shortcut' => 'F7',
        ],
        'debug' => [
            'icon' => 'applications-engineering-symbolic',
            'tooltip' => 'Déboguer',
            'shortcut' => '',
        ],
        'breakpoint' => [
            'icon' => 'media-record-symbolic',
            'tooltip' => 'Point d’arrêt',
            'shortcut' => 'F9',
        ],
        'export' => [
            'icon' => 'package-x-generic-symbolic',
            'tooltip' => 'Exporter l’application autonome',
            'shortcut' => '',
        ],
    ];

    private Label $contextLabel;

    /** @var array<string, IconButton> */
    private array $buttons = [];

    /** @var array<string, \Closure(): void> */
    private array $actions = [];

    /** @var array<string, bool> */
    private array $context = [];

    /** @param array<string, callable> $actions */
    public function __construct(array $actions = [])
    {
        parent::__construct(RawBox::new(Orientation::HORIZONTAL, 2));
        $this->cssClass('editor-toolbar');

        foreach (self::ACTIONS as $name => $definition) {
            $button = (new IconButton(
                $definition['icon'],
                $this->actionTooltip($definition['tooltip'], $definition['shortcut']),
            ))->cssClass('editor-toolbar-button');

            if (isset($actions[$name])) {
                $this->actions[$name] = $actions[$name](...);
                $button->onClicked(function () use ($name): void {
                    $this->execute($name);
                });
            }

            $this->buttons[$name] = $button;
            $this->context[$name] = false;
            $this->raw()->append($button->raw());

            if ($name === 'save' || $name === 'compile') {
                $this->raw()->append(
                    (new Separator(Orientation::VERTICAL))->cssClass('editor-toolbar-separator')->raw(),
                );
            }
        }

        $this->contextLabel = (new Label(''))
            ->cssClass('editor-toolbar-context')
            ->xalign(0.0)
            ->expand(true, false)
            ->visible(false);
        $this->raw()->append($this->contextLabel->raw());
    }

    public function raw(): RawBox
    {
        /** @var RawBox $raw */
        $raw = $this->raw;
        return $raw;
    }

    public function button(string $action): ?IconButton
    {
        return $this->buttons[$action] ?? null;
    }

    public function execute(string $action): bool
    {
        if (!isset($this->actions[$action]) || !($this->context[$action] ?? false)) {
            return false;
        }

        ($this->actions[$action])();

        return true;
    }

    /**
     * @param array{
     *     save?: bool,
     *     run?: bool,
     *     compile?: bool,
     *     debug?: bool,
     *     breakpoint?: bool,
     *     export?: bool,
     *     breakpointActive?: bool,
     *     debugging?: bool,
     *     label?: string,
     *     debugTooltip?: string
     * } $context
     */
    public function setContext(array $context): static
    {
        foreach (['save', 'run', 'compile', 'debug', 'breakpoint', 'export'] as $action) {
            $enabled = (bool) ($context[$action] ?? false);
            $this->context[$action] = $enabled;
            $this->buttons[$action]->sensitive($enabled);
        }

        $breakpointActive = (bool) ($context['breakpointActive'] ?? false);
        $this->context['breakpointActive'] = $breakpointActive;
        $this->buttons['breakpoint']
            ->removeCssClass('active')
            ->tooltip(
                $breakpointActive
                    ? 'Point d’arrêt actif — F9 pour retirer'
                    : 'Ajouter un point d’arrêt — F9',
            );

        if ($breakpointActive) {
            $this->buttons['breakpoint']->cssClass('active');
        }

        $debugging = (bool) ($context['debugging'] ?? false);
        $this->context['debugging'] = $debugging;
        $this->buttons['debug']
            ->removeCssClass('active')
            ->tooltip((string) ($context['debugTooltip'] ?? ($debugging ? 'Reprendre le débogage' : 'Déboguer')));

        if ($debugging) {
            $this->buttons['debug']->cssClass('active');
        }

        $label = trim((string) ($context['label'] ?? ''));
        $this->context['label'] = $label;
        $this->contextLabel->text($label)->visible($label !== '');

        return $this;
    }

    /** @return array<string, bool|string> */
    public function context(): array
    {
        return $this->context;
    }

    private function actionTooltip(string $label, string $shortcut): string
    {
        return $shortcut === '' ? $label : $label . ' (' . $shortcut . ')';
    }
}
