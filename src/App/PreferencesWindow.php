<?php

declare(strict_types=1);

namespace Cyonima\App;

use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\Preferences;
use Cyonima\UI\ActionRow;
use Cyonima\UI\AdwWindow;
use Cyonima\UI\Button;
use Cyonima\UI\Clamp;
use Cyonima\UI\Entry;
use Cyonima\UI\PreferencesGroup;
use Cyonima\UI\PreferencesPage;
use Cyonima\UI\SwitchRow;
use Cyonima\UI\Theme;

/** Fenêtre de préférences globales de l’IDE. */
final class PreferencesWindow
{
    private AdwWindow $window;

    private Preferences $preferences;

    private Entry $tabWidth;

    private Entry $autosaveInterval;

    private Entry $recentProjects;

    private SwitchRow $autosave;

    private SwitchRow $restoreSession;

    private SwitchRow $recoveryNotice;
    private SwitchRow $formatOnSave;
    private SwitchRow $lintOnSave;

    /** @var null|\Closure(Preferences): void */
    private ?\Closure $onSaved;

    /** @var null|\Closure(): void */
    private ?\Closure $onClosed;

    public function __construct(
        AdwApplication $app,
        Preferences $preferences,
        ?callable $onSaved = null,
        ?callable $onClosed = null,
    ) {
        $this->preferences = $preferences;
        $this->onSaved = $onSaved === null ? null : $onSaved(...);
        $this->onClosed = $onClosed === null ? null : $onClosed(...);

        $this->window = $app->window('Préférences', 'Cyonima-PHP-IDE');
        $this->window->raw()->setDefaultSize(620, 640);
        Theme::apply($this->window);

        $this->tabWidth = (new Entry('4', (string) $preferences->editorTabWidth()))
            ->sizeRequest(72, -1);
        $this->autosaveInterval = (new Entry(
            '3',
            (string) $preferences->autosaveInterval(),
        ))->sizeRequest(72, -1);
        $this->autosave = new SwitchRow(
            'Sauvegarde automatique',
            'Enregistre les buffers modifiés dans .cyonima/recovery toutes les N secondes.',
            $preferences->autosaveEnabled(),
        );
        $this->restoreSession = new SwitchRow(
            'Restaurer la session',
            'Rouvre les onglets et les curseurs au démarrage.',
            $preferences->restoreSession(),
        );
        $this->recoveryNotice = new SwitchRow(
            'Afficher l’avis de récupération',
            'Signale les fichiers restaurés après un arrêt brutal.',
            $preferences->recoveryNotice(),
        );
        $this->recentProjects = (new Entry(
            '15',
            (string) $preferences->recentProjectsLimit(),
        ))->sizeRequest(72, -1);
        $this->formatOnSave = new SwitchRow(
            'Formater à l’enregistrement',
            'Lance Pint ou php-cs-fixer après chaque sauvegarde.',
            $preferences->formatOnSave(),
        );
        $this->lintOnSave = new SwitchRow(
            'Vérifier la syntaxe à l’enregistrement',
            'Lance php -l et signale la ligne en cas d’erreur.',
            $preferences->lintOnSave(),
        );

        $editor = (new PreferencesGroup('Éditeur'))
            ->add(
                (new ActionRow(
                    'Largeur des tabulations',
                    'De 2 à 8 espaces.',
                ))->suffix($this->tabWidth),
                $this->autosave,
                (new ActionRow(
                    'Intervalle d’autosave',
                    'De 2 à 60 secondes.',
                ))->suffix($this->autosaveInterval),
                $this->formatOnSave,
                $this->lintOnSave,
            );

        $session = (new PreferencesGroup('Session'))
            ->add(
                $this->restoreSession,
                $this->recoveryNotice,
                (new ActionRow(
                    'Projets récents',
                    'Nombre maximum de projets mémorisés (5 à 50).',
                ))->suffix($this->recentProjects),
            );

        $page = (new PreferencesPage('Réglages', 'Comportement général de l’IDE'))
            ->add($editor, $session);

        $this->window->onCloseRequest(function (): void {
            if ($this->onClosed !== null) {
                ($this->onClosed)();
            }
        });
        $this->window->content((new Clamp($page, 620))->expand());
        $this->window->headerEnd(
            (new Button('Réinitialiser'))
                ->onClicked(fn () => $this->reset()),
            (new Button('Enregistrer'))
                ->cssClass('suggested-action')
                ->onClicked(fn () => $this->apply()),
        );
    }

    public function present(): void
    {
        $this->window->present();
    }

    public function close(): void
    {
        $this->window->raw()->close();
    }

    public function preferences(): Preferences
    {
        return $this->preferences;
    }

    public function apply(): bool
    {
        $this->preferences
            ->setEditorTabWidth((int) $this->tabWidth->text())
            ->setAutosaveEnabled($this->autosave->isActive())
            ->setAutosaveInterval((int) $this->autosaveInterval->text())
            ->setRestoreSession($this->restoreSession->isActive())
            ->setRecoveryNotice($this->recoveryNotice->isActive())
            ->setFormatOnSave($this->formatOnSave->isActive())
            ->setLintOnSave($this->lintOnSave->isActive())
            ->setRecentProjectsLimit((int) $this->recentProjects->text());

        try {
            $result = $this->preferences->save();
        } catch (\RuntimeException $exception) {
            $this->window->toast($exception->getMessage(), 5000);
            return false;
        }

        if (!$result['ok']) {
            $this->window->toast($result['message'], 5000);
            return false;
        }

        $this->syncFields();
        $this->window->toast($result['message']);

        if ($this->onSaved !== null) {
            ($this->onSaved)($this->preferences);
        }

        return true;
    }

    public function reset(): void
    {
        $this->preferences->reset();
        $this->syncFields();
        $this->window->toast('Préférences réinitialisées');
    }

    private function syncFields(): void
    {
        $this->tabWidth->setText((string) $this->preferences->editorTabWidth());
        $this->autosaveInterval->setText((string) $this->preferences->autosaveInterval());
        $this->recentProjects->setText((string) $this->preferences->recentProjectsLimit());
        $this->autosave->active($this->preferences->autosaveEnabled());
        $this->restoreSession->active($this->preferences->restoreSession());
        $this->recoveryNotice->active($this->preferences->recoveryNotice());
        $this->formatOnSave->active($this->preferences->formatOnSave());
        $this->lintOnSave->active($this->preferences->lintOnSave());
    }
}
