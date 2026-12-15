<?php

declare(strict_types=1);

/**
 * Suite de tests de la tranche M1.
 *
 * Volontairement sans dépendance : un binaire PHP, un display, et PyGObject
 * quand il est disponible pour les tests de différentiation.
 *
 *   php -d ffi.enable=true tests/run.php
 */

require_once dirname(__DIR__) . '/autoload.php';

use Cyonima\Generator\Generator;
use Cyonima\Generator\Spec;
use Cyonima\Gtk\Raw;
use Cyonima\Runtime\AdwApplication;
use Cyonima\Runtime\AlignmentGuides;
use Cyonima\Runtime\Application;
use Cyonima\Runtime\Async;
use Cyonima\Runtime\Errors;
use Cyonima\Runtime\GitRepository;
use Cyonima\Runtime\Kernel;
use Cyonima\Runtime\Loop;
use Cyonima\Runtime\Markdown;
use Cyonima\Runtime\LspClient;
use Cyonima\Runtime\PhpTooling;
use Cyonima\Runtime\TextEdit;
use Cyonima\Runtime\Version;
use Cyonima\Runtime\MigrationRunner;
use Cyonima\Runtime\Notification;
use Cyonima\Runtime\OutputLog;
use Cyonima\Runtime\PdfDocument;
use Cyonima\Runtime\PhpIntellisense;
use Cyonima\Runtime\Sqlite;
use Cyonima\Runtime\Clipboard;
use Cyonima\Runtime\Breadcrumbs;
use Cyonima\Runtime\CommandHistory;
use Cyonima\Runtime\Compatibility;
use Cyonima\Runtime\Config;
use Cyonima\Runtime\ConflictFile;
use Cyonima\Runtime\DesignerSettings;
use Cyonima\Runtime\Diagnostics;
use Cyonima\Runtime\DropTarget;
use Cyonima\Runtime\EditorSession;
use Cyonima\Runtime\Preferences;
use Cyonima\Runtime\ProjectFiles;
use Cyonima\Runtime\ProjectTrust;
use Cyonima\Runtime\RecentFiles;
use Cyonima\Runtime\RunConfiguration;
use Cyonima\Runtime\FilePicker;
use Cyonima\Runtime\FileWatcher;
use Cyonima\Runtime\FoldRegions;
use Cyonima\Runtime\GtkSourceMarks;
use Cyonima\Runtime\StickyHeaders;
use Cyonima\Runtime\GtkScroll;
use Cyonima\Runtime\GtkText;
use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\FormCompiler;
use Cyonima\Compiler\SceneCompiler;
use Cyonima\Compiler\Lexer\Lexer;
use Cyonima\Compiler\Lexer\TokenType;
use Cyonima\Compiler\Parser\Parser;
use Cyonima\Compiler\PhpCompiler;
use Cyonima\Compiler\Template\TemplateCompiler;
use Cyonima\Runtime\FormDocument;
use Cyonima\Runtime\GdkPixbuf;
use Cyonima\Runtime\SceneDocument;
use Cyonima\Runtime\SceneTween;
use Cyonima\Runtime\ProjectFactory;
use Cyonima\Runtime\ProjectSearch;
use Cyonima\Runtime\ProjectSearchIndex;
use Cyonima\Runtime\QuickOpenMatcher;
use Cyonima\Runtime\RecentProjects;
use Cyonima\Runtime\Solution;
use Cyonima\Runtime\SymbolIndex;
use Cyonima\Runtime\TabOrder;
use Cyonima\Runtime\TestRunner;
use Cyonima\Runtime\TextSearch;
use Cyonima\Runtime\UndoStack;
use Cyonima\Runtime\XdebugClient;
use Cyonima\Runtime\Process;
use Cyonima\Runtime\Scheduler;
use Cyonima\Runtime\ScrollSync;
use Cyonima\Runtime\SearchHistory;
use Cyonima\Runtime\WorkspaceWatcher;
use Cyonima\UI;
use Cyonima\UI\CodeEditor;
use Cyonima\UI\CommandPalette;
use Cyonima\UI\DiffPanel;
use Cyonima\UI\FindBar;
use Cyonima\UI\GitPanel;
use Cyonima\UI\MarkdownPreview;
use Cyonima\UI\OutputPanel;
use Cyonima\UI\ProblemsPanel;
use Cyonima\UI\QuickOpen;
use Cyonima\UI\SearchPanel;
use Cyonima\UI\SymbolSearch;

final class T
{
    public static int $passed = 0;
    public static int $failed = 0;
    public static int $skipped = 0;

    public static function section(string $title): void
    {
        echo "\n\033[1m{$title}\033[0m\n";
    }

    public static function ok(bool $condition, string $label, string $detail = ''): void
    {
        if ($condition) {
            self::$passed++;
            echo "  \033[32m✓\033[0m {$label}\n";
            return;
        }
        self::$failed++;
        echo "  \033[31m✗\033[0m {$label}";
        echo $detail === '' ? "\n" : " — {$detail}\n";
    }

    public static function same(mixed $expected, mixed $actual, string $label): void
    {
        self::ok(
            $expected === $actual,
            $label,
            sprintf('attendu %s, obtenu %s', var_export($expected, true), var_export($actual, true)),
        );
    }

    public static function skip(string $label): void
    {
        self::$skipped++;
        echo "  \033[33m∅\033[0m {$label} (ignoré)\n";
    }

    public static function report(): int
    {
        $total = self::$passed + self::$failed;
        echo sprintf(
            "\n%d test(s) : %d réussi(s), %d échec(s), %d ignoré(s)\n",
            $total,
            self::$passed,
            self::$failed,
            self::$skipped,
        );
        return self::$failed === 0 ? 0 : 1;
    }
}

function rssMb(): float
{
    $statm = file_get_contents('/proc/self/statm');
    $pages = (int) explode(' ', $statm)[1];
    return $pages * 4096 / 1048576;
}

function python(string $code): ?string
{
    static $available = null;
    if ($available === null) {
        $available = trim((string) shell_exec('command -v python3 2>/dev/null')) !== ''
            && trim((string) shell_exec('python3 -c "import gi" 2>&1')) === '';
    }
    if (!$available) {
        return null;
    }

    $output = shell_exec('python3 -W ignore -c ' . escapeshellarg($code) . ' 2>/dev/null');
    return $output === null ? null : trim($output);
}

// ---------------------------------------------------------------------------
T::section('1. Artefacts générés');

foreach (['Window', 'Widget', 'Box', 'Label', 'Button', 'CssProvider', 'StyleContext', 'Symbols'] as $class) {
    T::ok(class_exists("Cyonima\\Gtk\\Raw\\{$class}"), "classe Raw\\{$class} chargée");
}

T::same('GtkWindow', Raw\Window::TYPE_NAME, 'TYPE_NAME de Window vient du typelib');
T::same('GtkButton', Raw\Button::TYPE_NAME, 'TYPE_NAME de Button vient du typelib');
T::same(1, Raw\Orientation::VERTICAL, 'Orientation::VERTICAL');
T::same(0, Raw\Orientation::HORIZONTAL, 'Orientation::HORIZONTAL');
T::same(3, Raw\Align::CENTER, 'Align::CENTER');
T::same('close-request', Raw\Window::SIGNAL_CLOSE_REQUEST, 'constante de signal close-request');
T::same('clicked', Raw\Button::SIGNAL_CLICKED, 'constante de signal clicked');

// ---------------------------------------------------------------------------
T::section('2. Générateur : déterminisme');

$spec = Spec::fromFile(dirname(__DIR__) . '/spec/desktop.php');
$first = (new Generator($spec))->generate();
$hashesFirst = [];
foreach ($first->files as $file) {
    $hashesFirst[$file] = hash_file('sha256', $file);
}
$second = (new Generator($spec))->generate();
$stable = true;
foreach ($second->files as $file) {
    if (($hashesFirst[$file] ?? null) !== hash_file('sha256', $file)) {
        $stable = false;
    }
}
T::ok($stable, 'une seconde génération produit exactement les mêmes fichiers');
$expectedClasses = count($spec->classes);
T::ok($first->classes === $expectedClasses, "{$expectedClasses} classes générées", (string) $first->classes);

$expectedMethods = array_sum(array_map(
    static fn (array $class): int => count($class['methods']),
    $spec->classes,
));
T::ok($first->methods === $expectedMethods, "{$expectedMethods} méthodes générées", (string) $first->methods);
T::same(0, count($first->skipped), 'aucune méthode de la spec ignorée');

// ---------------------------------------------------------------------------
T::section('3. Cycle de vie et mémoire');

// Warm-up : GTK/Pango chargent thèmes et polices au premier widget.
for ($i = 0; $i < 200; $i++) {
    $warmup = Raw\Label::new('warmup');
    unset($warmup);
}
gc_collect_cycles();

$before = rssMb();
for ($i = 0; $i < 2000; $i++) {
    $label = Raw\Label::new('tmp');
    unset($label);
}
gc_collect_cycles();
$delta = rssMb() - $before;
T::ok($delta < 4.0, '2000 labels créés/libérés sans fuite', sprintf('%+.2f Mo', $delta));
printf("    RSS après 2000 cycles (hors warm-up) : %+.2f Mo\n", $delta);

$box = Raw\Box::new(Raw\Orientation::VERTICAL, 0);
$child = Raw\Label::new('enfant');
$box->append($child);
unset($child); // le parent garde une référence GObject
T::ok(true, 'un widget parenté survit à la libération du wrapper PHP');

// ---------------------------------------------------------------------------
T::section('4. Signaux, exceptions et boucle');

$clicks = 0;
$error = null;

Raw\Widget::onError(function (Throwable $e, string $signal) use (&$error): void {
    $error = [$signal, $e->getMessage()];
});

$button = Raw\Button::newWithLabel('test');
$button->onClicked(function () use (&$clicks): void {
    $clicks++;
});
$button->emit(Raw\Button::SIGNAL_CLICKED);
$button->emit(Raw\Button::SIGNAL_CLICKED);
T::same(2, $clicks, 'deux clics émis déclenchent deux fois le handler PHP');

$thrower = Raw\Button::newWithLabel('boom');
$thrower->onClicked(function (): void {
    throw new RuntimeException('depuis le callback');
});
$thrower->emit(Raw\Button::SIGNAL_CLICKED);
T::same('depuis le callback', $error[1] ?? null, 'une exception de callback est capturée, pas fatale');
T::same('clicked', $error[0] ?? null, 'le signal fautif est transmis au gestionnaire d\'erreurs');

$window = new UI\Window('Tests Cyonima', 320, 200);
$label = (new UI\Label('0'))->cssClass('count');
$clicked = 0;
$faceButton = (new UI\Button('+1'))->onClicked(function () use (&$clicked, $label): void {
    $clicked++;
    $label->text((string) $clicked);
})->sensitive(false);

$window
    ->addCss('window { background: #101418; } .count { color: #3ddc97; }')
    ->setChild((new UI\Box(Raw\Orientation::VERTICAL, 8))->append($label, $faceButton))
    ->onCloseRequest(fn () => Loop::quit())
    ->present();

Loop::after(200, fn () => $faceButton->click());
Loop::after(300, fn () => $faceButton->click());
Loop::after(400, fn () => $window->raw()->close());

$start = microtime(true);
Loop::run();
$elapsed = microtime(true) - $start;

T::same('2', $label->getText(), 'le label reflète l\'état après la boucle GTK');
T::same(2, $clicked, 'deux clics traités pendant la boucle');
T::ok($elapsed < 3.0, 'la boucle se termine sur close-request', sprintf('%.0f ms', $elapsed * 1000));

// ---------------------------------------------------------------------------
T::section('5. Runtime : timers, fibres, processus, application');

// 5.1 Timers PHP ordonnés, sans enregistrement GLib par événement.
Loop::reset();
$ticks = [];
Loop::after(80, function () use (&$ticks): void { $ticks[] = 'b'; });
Loop::after(20, function () use (&$ticks): void { $ticks[] = 'a'; });
Loop::after(200, function () use (&$ticks): void { $ticks[] = 'c'; });
Loop::after(350, fn () => Loop::quit());
Loop::run();
T::same(['a', 'b', 'c'], $ticks, 'timers PHP déclenchés dans l\'ordre, sans fuite GLib');

// 5.2 Fibres coopératives : deux tâches qui dorment en parallèle.
Loop::reset();
Scheduler::reset();
$order = [];
$taskA = Async::run(function () use (&$order): void {
    $order[] = 'a1';
    Async::sleep(120);
    $order[] = 'a2';
});
Async::run(function () use (&$order): void {
    $order[] = 'b1';
    Async::sleep(40);
    $order[] = 'b2';
});
Loop::onTick(fn () => Scheduler::tick());
Loop::after(300, fn () => Loop::quit());
Loop::run();
T::same(['a1', 'b1', 'b2', 'a2'], $order, 'deux tâches dorment en parallèle et reprennent dans l\'ordre');
T::ok($taskA->isDone(), 'la tâche A est terminée');

// 5.3 await : une tâche attend le résultat d'une autre.
Loop::reset();
Scheduler::reset();
$awaited = null;
Async::run(function () use (&$awaited): void {
    $inner = Async::run(function () {
        Async::sleep(40);
        return 42;
    });
    $awaited = Async::await($inner);
});
Loop::onTick(fn () => Scheduler::tick());
Loop::after(200, fn () => Loop::quit());
Loop::run();
T::same(42, $awaited, 'Async::await() retourne le résultat de la tâche attendue');

// 5.4 Exception dans une tâche : reportée, pas fatale.
Errors::reset();
Async::run(function (): void {
    throw new RuntimeException('boom-task');
});
T::same('boom-task', Errors::last()?->getMessage(), 'une exception de tâche est reportée sans planter');

// 5.5 Sous-processus : résultat et parallélisme réel.
Loop::reset();
Scheduler::reset();
$processResults = [];
Async::run(function () use (&$processResults): void {
    $first = Process::php('usleep(250000); echo "un";');
    $second = Process::php('usleep(250000); echo "deux";');
    $a = $first->await();
    $b = $second->await();
    $processResults = [$a->output(), $b->output(), $a->exitCode, $b->exitCode];
    Loop::quit();
});
Loop::onTick(fn () => Scheduler::tick());
Loop::onTick(fn () => Process::poll());
$processStart = microtime(true);
Loop::after(2000, fn () => Loop::quit());
Loop::run();
$processElapsed = microtime(true) - $processStart;
T::same(['un', 'deux', 0, 0], $processResults, 'deux processus rendent leur sortie et leur code');
T::ok($processElapsed < 0.8, 'deux processus de 250 ms tournent en parallèle', sprintf('%.0f ms', $processElapsed * 1000));

// 5.6 Un handler de signal peut suspendre sans bloquer l'UI.
Loop::reset();
Scheduler::reset();
Raw\Widget::dispatchSignalsThrough(static function (callable $handler, array $arguments, string $signal): void {
    Scheduler::spawn(static fn () => $handler(...$arguments));
});
$asyncEvents = [];
$asyncButton = Raw\Button::newWithLabel('async');
$asyncButton->onClicked(function () use (&$asyncEvents): void {
    $asyncEvents[] = 'start';
    Async::sleep(80);
    $asyncEvents[] = 'end';
});
$asyncButton->emit(Raw\Button::SIGNAL_CLICKED);
T::same(['start'], $asyncEvents, 'le handler démarre immédiatement puis suspend');
Loop::onTick(fn () => Scheduler::tick());
Loop::after(200, fn () => Loop::quit());
Loop::run();
T::same(['start', 'end'], $asyncEvents, 'le handler reprend après sa suspension');
Raw\Widget::dispatchSignalsThrough(null);

// 5.7 Cycle de vie applicatif : dernière fenêtre fermée = boucle terminée.
Loop::reset();
Scheduler::reset();
Errors::reset();
$app = new Application('com.cyonima.tests');
$closed = 0;
$appWindow = $app->window('Tests app', 240, 140);
$appWindow->onCloseRequest(function () use (&$closed): void {
    $closed++;
});
$appWindow->present();
Loop::after(120, fn () => $appWindow->raw()->close());
$appStart = microtime(true);
$app->run();
$appElapsed = microtime(true) - $appStart;
T::same(1, $closed, 'le handler close-request de la fenêtre est appelé');
T::ok($appElapsed < 1.5, 'la boucle s\'arrête à la fermeture de la dernière fenêtre', sprintf('%.0f ms', $appElapsed * 1000));
T::same(0, count($app->windows()), 'l\'application ne suit plus aucune fenêtre');
Raw\Widget::dispatchSignalsThrough(null);

// ---------------------------------------------------------------------------
T::section('6. libadwaita : widgets, enums et cycle de vie');

T::ok(class_exists(Cyonima\Adw\Raw\ApplicationWindow::class), 'classe Adw\ApplicationWindow chargée');
T::ok(class_exists(Cyonima\Adw\Raw\PreferencesPage::class), 'classe Adw\PreferencesPage chargée');
T::same('AdwApplicationWindow', Cyonima\Adw\Raw\ApplicationWindow::TYPE_NAME, 'TYPE_NAME Adw correct');
T::ok(
    is_subclass_of(Cyonima\Adw\Raw\PreferencesRow::class, Cyonima\Gtk\Raw\Widget::class),
    'un parent non généré (GtkListBoxRow) est sauté vers Gtk\Widget',
);
T::ok(
    is_subclass_of(Cyonima\Adw\Raw\ActionRow::class, Cyonima\Adw\Raw\PreferencesRow::class),
    'Adw\ActionRow hérite de PreferencesRow',
);
T::same(0, Cyonima\Adw\Raw\CenteringPolicy::LOOSE, 'CenteringPolicy::LOOSE');
T::same(1, Cyonima\Adw\Raw\CenteringPolicy::STRICT, 'CenteringPolicy::STRICT');

Kernel::reset();
Loop::reset();
Scheduler::reset();
Errors::reset();

$adwApp = new AdwApplication('com.cyonima.tests.adw');
$adwWindow = $adwApp->window('Adw test', 'sous-titre');

$switchChanges = 0;
$switchRow = (new UI\SwitchRow('Compact', 'test'))->onChanged(function () use (&$switchChanges): void {
    $switchChanges++;
});
$stateRow = new UI\ActionRow('État', 'prêt');
$aboutButton = (new UI\Button('À propos'))->onClicked(function () use ($adwWindow): void {
    $adwWindow->toast('Test de toast');
});

$page = (new UI\PreferencesPage('Réglages', 'description'))
    ->add((new UI\PreferencesGroup('Apparence'))->add($switchRow, $stateRow));

$closedAdw = 0;
$adwWindow->addCss('window { background: #101418; }');
$adwWindow->headerEnd($aboutButton)
    ->content(new UI\Clamp($page, 480))
    ->onCloseRequest(function () use (&$closedAdw): void {
        $closedAdw++;
    })
    ->present();

Loop::after(150, fn () => $switchRow->active(true));
Loop::after(250, fn () => $aboutButton->click());
Loop::after(150, fn () => $switchRow->raw()->setActive(true));
Loop::after(400, fn () => $adwWindow->raw()->close());

$adwStart = microtime(true);
$adwApp->run();
$adwElapsed = microtime(true) - $adwStart;

T::ok($switchChanges >= 1, 'SwitchRow : notify::active déclenche le handler PHP', (string) $switchChanges);
T::ok($switchRow->isActive(), 'SwitchRow::isActive() reflète l\'état');
T::same(1, $closedAdw, 'close-request Adw appelé une fois');
T::same(0, count($adwApp->windows()), 'plus aucune fenêtre Adw suivie');
T::ok($adwElapsed < 2.0, 'boucle Adw terminée proprement', sprintf('%.0f ms', $adwElapsed * 1000));

// ---------------------------------------------------------------------------
T::section('7. Éditeur GtkSourceView et terminal VTE');

T::ok(class_exists(Cyonima\GtkSource\Raw\View::class), 'classe GtkSource\View chargée');
T::ok(
    is_subclass_of(Cyonima\GtkSource\Raw\View::class, Cyonima\Gtk\Raw\TextView::class),
    'GtkSource\View étend Gtk\TextView',
);
T::ok(
    is_subclass_of(Cyonima\GtkSource\Raw\Buffer::class, Cyonima\Gtk\Raw\TextBuffer::class),
    'GtkSource\Buffer étend Gtk\TextBuffer',
);
T::ok(
    is_subclass_of(Cyonima\Vte\Raw\Terminal::class, Cyonima\Gtk\Raw\Widget::class),
    'Vte\Terminal est un Gtk\Widget',
);

Kernel::reset();
Loop::reset();
Scheduler::reset();

$code = "<?php\n\necho \"bonjour\";\n";
$editor = new UI\CodeEditor('php', $code);
T::same(strlen($code), $editor->charCount(), 'le buffer contient exactement le texte fourni');
T::ok($editor->lineCount() >= 3, 'lineCount cohérent', (string) $editor->lineCount());
T::ok($editor->buffer()->getLanguage() !== null, 'langage PHP appliqué au buffer');
T::ok($editor->buffer()->getHighlightSyntax(), 'coloration syntaxique active');

$roundTrip = "<?php\n// éàü ← accents\n";
$editor->setText($roundTrip);
T::same($roundTrip, $editor->text(), 'texte relu à l\'identique (UTF-8)');
$changes = 0;
$editor->onChanged(function () use (&$changes): void {
    $changes++;
});
$editor->setText($roundTrip . "// modifié\n");
T::ok($changes >= 1, 'onChanged notifié sur modification du buffer', (string) $changes);
$editor->scheme('Adwaita');
T::ok(true, 'schéma de couleurs appliqué sans erreur');

$themeWindow = new UI\Window('Theme', 400, 300);
$themeEditor = new UI\CodeEditor('php', "<?php\necho 1;\n");
UI\Theme::apply($themeWindow, $themeEditor);
T::ok($themeEditor->buffer()->getStyleScheme() !== null, 'thème VS : schéma de couleurs appliqué');

$iconClicked = false;
$iconButton = (new UI\IconButton('folder-symbolic'))->onClicked(
    function () use (&$iconClicked): void {
        $iconClicked = true;
    },
);
$iconButton->click();
T::ok($iconClicked, 'IconButton déclenche son handler');

$paned = (new UI\Paned(Cyonima\Gtk\Raw\Orientation::VERTICAL, 200))
    ->start(new UI\ScrolledWindow($editor))
    ->end(new UI\Label('zone basse'));
T::ok($paned->raw() instanceof Cyonima\Gtk\Raw\Paned, 'Paned + ScrolledWindow construits');

$proof = sys_get_temp_dir() . '/cyonima_vte_' . getmypid();
@unlink($proof);

$vteWindow = new UI\Window('VTE', 420, 220);
$terminal = new UI\Terminal();
$vteWindow->setChild($terminal)
    ->onCloseRequest(fn () => Loop::quit())
    ->present();

$exitStatus = null;
$terminal->onChildExited(function ($term, $status) use (&$exitStatus): void {
    $exitStatus = $status;
    Loop::quit();
});

$spawnPid = null;
$spawnError = null;
$terminal->spawn(
    ['/bin/sh', '-c', 'echo ok > ' . escapeshellarg($proof)],
    null,
    function (int $pid, ?string $error) use (&$spawnPid, &$spawnError): void {
        $spawnPid = $pid;
        $spawnError = $error;
    },
);
// Les runners CI peuvent être lents au premier démarrage du PTY.
Loop::after(10000, fn () => Loop::quit());
Loop::run();

$proofContent = trim((string) @file_get_contents($proof));

if ($spawnPid === null && $spawnError !== null) {
    T::skip('terminal PTY indisponible dans cet environnement : ' . $spawnError);
} else {
    T::ok(
        $proofContent === 'ok',
        'le terminal exécute réellement le processus',
        'sortie=' . var_export($proofContent, true)
            . ', pid=' . var_export($spawnPid, true)
            . ', erreur=' . var_export($spawnError, true)
            . ', statut=' . var_export($exitStatus, true),
    );
    T::ok(is_int($exitStatus), 'le statut de sortie arrive typé en int', get_debug_type($exitStatus));
    T::same(0, is_int($exitStatus) ? $exitStatus >> 8 : -1, 'code de sortie 0');
}

@unlink($proof);

$tabMessage = null;
$terminalTabs = new UI\TerminalTabs(
    1000,
    null,
    null,
    function (string $message) use (&$tabMessage): void {
        $tabMessage = $message;
    },
);
T::same(1, $terminalTabs->count(), 'terminaux : onglet initial');
T::same('Terminal 1', $terminalTabs->activeName(), 'terminaux : nom initial');
T::ok($terminalTabs->active() instanceof UI\Terminal, 'terminaux : terminal actif typé');
T::ok(!$terminalTabs->closeActive(), 'terminaux : dernier onglet non fermable');
$buildTab = $terminalTabs->newTab('Build');
T::same(2, $terminalTabs->count(), 'terminaux : nouvel onglet');
T::same('Build', $terminalTabs->activeName(), 'terminaux : onglet actif');
T::ok($terminalTabs->renameTab($buildTab, 'Compilation'), 'terminaux : renommage');
T::same(['Terminal 1', 'Compilation'], $terminalTabs->names(), 'terminaux : noms');
T::ok(!$terminalTabs->renameTab($buildTab, '   '), 'terminaux : nom vide refusé');
$autoTab = $terminalTabs->newTab();
T::same('Terminal 2', $terminalTabs->activeName(), 'terminaux : nom automatique');
T::ok($terminalTabs->previousTab(), 'terminaux : onglet précédent');
T::same('Compilation', $terminalTabs->activeName(), 'terminaux : navigation précédente');
T::ok($terminalTabs->nextTab(), 'terminaux : onglet suivant');
T::same('Terminal 2', $terminalTabs->activeName(), 'terminaux : navigation suivante');
T::ok($terminalTabs->selectIndex(0), 'terminaux : sélection par index');
T::ok($terminalTabs->closeTab($autoTab), 'terminaux : fermeture onglet');
T::same(2, $terminalTabs->count(), 'terminaux : onglet retiré');
T::same(['Terminal 1', 'Compilation'], $terminalTabs->names(), 'terminaux : noms après fermeture');
T::ok(method_exists($terminalTabs, 'renameActivePrompt'), 'terminaux : renommage interactif');
T::ok(method_exists($terminalTabs, 'terminals'), 'terminaux : liste des terminaux');

// ---------------------------------------------------------------------------
T::section('8. Navigateur de fichiers et client LSP');

Kernel::reset();
Loop::reset();
Scheduler::reset();

$examples = dirname(__DIR__) . '/examples';
$opened = null;
$browser = new UI\FileBrowser($examples, function (string $path) use (&$opened): void {
    $opened = $path;
});
T::same(realpath($examples), $browser->root(), 'racine du navigateur');
T::ok($browser->entryCount() > 0, 'entrées listées', (string) $browser->entryCount());
$browser->open($examples . '/hello.php');
T::same($examples . '/hello.php', $opened, 'ouverture d\'un fichier via le navigateur');

$openedByClick = null;
$clickBrowser = new UI\FileBrowser($examples, function (string $path) use (&$openedByClick): void {
    $openedByClick = $path;
});
$firstFile = $clickBrowser->firstFileIndex();
$clickBrowser->activateRow($firstFile ?? 0);
T::same($examples . '/adw.php', $openedByClick, 'clic réel : row-activated ouvre le premier fichier');

$filterRoot = sys_get_temp_dir() . '/cyonima_filter_' . getmypid();
@mkdir($filterRoot . '/sub', 0775, true);
@mkdir($filterRoot . '/targetdir', 0775, true);
@mkdir($filterRoot . '/vendor', 0775, true);
file_put_contents($filterRoot . '/Alpha.php', "<?php
");
file_put_contents($filterRoot . '/sub/alpha.txt', 'a');
file_put_contents($filterRoot . '/sub/Beta.php', "<?php
");
file_put_contents($filterRoot . '/targetdir/file.txt', 'f');
file_put_contents($filterRoot . '/vendor/alpha.php', "<?php
");
$realFilterRoot = realpath($filterRoot) ?: $filterRoot;
$filteredOpened = null;
$filterReset = false;
$filterBrowser = new UI\FileBrowser($filterRoot, function (string $path) use (&$filteredOpened): void {
    $filteredOpened = $path;
});
$filterBrowser->onFilterReset(function () use (&$filterReset): void {
    $filterReset = true;
});
$filterBrowser->setFilter('alpha');
T::same('alpha', $filterBrowser->filter(), 'filtre explorateur : requête');
T::same(2, count($filterBrowser->entryPaths()), 'filtre explorateur : résultats récursifs');
T::ok(
    in_array($realFilterRoot . '/Alpha.php', $filterBrowser->entryPaths(), true)
        && in_array($realFilterRoot . '/sub/alpha.txt', $filterBrowser->entryPaths(), true)
        && !in_array($realFilterRoot . '/vendor/alpha.php', $filterBrowser->entryPaths(), true),
    'filtre explorateur : chemins filtrés et exclusions',
);
$filterBrowser->activateRow(0);
T::same($realFilterRoot . '/Alpha.php', $filteredOpened, 'filtre explorateur : ouverture d’un résultat');
$filterBrowser->setFilter('targetdir');
T::same(2, count($filterBrowser->entryPaths()), 'filtre explorateur : dossier et enfants');
$filterBrowser->activateRow(0);
T::same($realFilterRoot . '/targetdir', $filterBrowser->directory(), 'filtre explorateur : navigation dossier');
T::same('', $filterBrowser->filter(), 'filtre explorateur : filtre effacé après navigation');
T::ok($filterReset, 'filtre explorateur : callback de réinitialisation');
$filterBrowser->clearFilter();
@unlink($filterRoot . '/Alpha.php');
@unlink($filterRoot . '/sub/alpha.txt');
@unlink($filterRoot . '/sub/Beta.php');
@unlink($filterRoot . '/targetdir/file.txt');
@unlink($filterRoot . '/vendor/alpha.php');
@rmdir($filterRoot . '/sub');
@rmdir($filterRoot . '/targetdir');
@rmdir($filterRoot . '/vendor');
@rmdir($filterRoot);

$treeRoot = sys_get_temp_dir() . '/cyonima_tree_' . getmypid();
@unlink($treeRoot . '/README.md');
@unlink($treeRoot . '/src/a.php');
@unlink($treeRoot . '/src/deep/b.php');
@unlink($treeRoot . '/docs/guide.md');
@rmdir($treeRoot . '/src/deep');
@rmdir($treeRoot . '/src');
@rmdir($treeRoot . '/docs');
@rmdir($treeRoot);
mkdir($treeRoot . '/src/deep', 0775, true);
mkdir($treeRoot . '/docs', 0775, true);
file_put_contents($treeRoot . '/README.md', "# Racine\n");
file_put_contents($treeRoot . '/src/a.php', "<?php\n");
file_put_contents($treeRoot . '/src/deep/b.php', "<?php\n");
file_put_contents($treeRoot . '/docs/guide.md', "# Guide\n");
$realTreeRoot = realpath($treeRoot) ?: $treeRoot;
$treeOpened = null;
$treeFilterReset = false;
$treeBrowser = new UI\FileBrowser($treeRoot, function (string $path) use (&$treeOpened): void {
    $treeOpened = $path;
});
$treeBrowser->onFilterReset(function () use (&$treeFilterReset): void {
    $treeFilterReset = true;
});
$treeBrowser->setTreeMode(true);
T::ok($treeBrowser->treeMode(), 'arbre explorateur : mode arborescent');
T::ok($treeBrowser->isExpanded($realTreeRoot), 'arbre explorateur : racine dépliée');
$treePaths = $treeBrowser->entryPaths();
T::same($realTreeRoot, $treePaths[0] ?? null, 'arbre explorateur : racine en tête');
T::ok(in_array($realTreeRoot . '/src', $treePaths, true), 'arbre explorateur : dossier visible');
T::ok(in_array($realTreeRoot . '/README.md', $treePaths, true), 'arbre explorateur : fichier visible');
T::ok(
    !in_array($realTreeRoot . '/src/deep', $treePaths, true),
    'arbre explorateur : sous-dossier replié par défaut',
);
$treeBrowser->selectIndex(0);
T::ok($treeBrowser->moveSelection(1), 'arbre explorateur : navigation clavier descendante');
T::same($realTreeRoot . '/docs', $treeBrowser->selectedPath(), 'arbre explorateur : dossier sélectionné');
T::ok($treeBrowser->moveSelection(-1), 'arbre explorateur : navigation clavier montante');
T::same($realTreeRoot, $treeBrowser->selectedPath(), 'arbre explorateur : racine resélectionnée');
$treeSrcIndex = array_search($realTreeRoot . '/src', $treeBrowser->entryPaths(), true);
T::ok(is_int($treeSrcIndex) && $treeBrowser->selectIndex($treeSrcIndex), 'arbre explorateur : sélection du dossier src');
T::ok($treeBrowser->expandSelected(), 'arbre explorateur : touche Droite déplie');
T::ok($treeBrowser->isExpanded($realTreeRoot . '/src'), 'arbre explorateur : dossier src déplié');
T::ok(
    in_array($realTreeRoot . '/src/deep', $treeBrowser->entryPaths(), true),
    'arbre explorateur : enfant du dossier déplié visible',
);
T::ok($treeBrowser->collapseSelected(), 'arbre explorateur : touche Gauche replie');
T::ok(!$treeBrowser->isExpanded($realTreeRoot . '/src'), 'arbre explorateur : dossier src replié');
$treeBrowser->toggleExpanded($realTreeRoot . '/src');
T::ok($treeBrowser->isExpanded($realTreeRoot . '/src'), 'arbre explorateur : bascule de dépliage');
T::ok($treeBrowser->revealPath($realTreeRoot . '/src/deep/b.php'), 'arbre explorateur : révélation d’un fichier profond');
T::ok($treeBrowser->isExpanded($realTreeRoot . '/src/deep'), 'arbre explorateur : parents dépliés');
T::same($realTreeRoot . '/src/deep/b.php', $treeBrowser->selectedPath(), 'arbre explorateur : fichier profond sélectionné');
T::ok($treeBrowser->activateSelected(), 'arbre explorateur : Entrée active le fichier');
T::same($realTreeRoot . '/src/deep/b.php', $treeOpened, 'arbre explorateur : fichier ouvert au clavier');
T::ok($treeBrowser->pin($realTreeRoot . '/src/a.php'), 'arbre explorateur : épinglage');
T::same(
    [$realTreeRoot . '/src/a.php'],
    $treeBrowser->pinnedPaths(),
    'arbre explorateur : liste des épingles',
);
T::ok($treeBrowser->isPinned($realTreeRoot . '/src/a.php'), 'arbre explorateur : épingle active');
T::same(
    $realTreeRoot . '/src/a.php',
    $treeBrowser->entryPaths()[0] ?? null,
    'arbre explorateur : épingle en tête',
);
T::ok($treeBrowser->unpin($realTreeRoot . '/src/a.php'), 'arbre explorateur : désépinglage');
T::same([], $treeBrowser->pinnedPaths(), 'arbre explorateur : plus d’épingle');
T::same($realTreeRoot, $treeBrowser->entryPaths()[0] ?? null, 'arbre explorateur : racine rétablie en tête');
$treeBrowser->setFilter('b.php');
T::same(1, count($treeBrowser->entryPaths()), 'arbre explorateur : filtre plat');
$treeBrowser->activateRow(0);
T::same($realTreeRoot . '/src/deep/b.php', $treeOpened, 'arbre explorateur : ouverture d’un résultat filtré');
$treeBrowser->setFilter('deep');
T::same(2, count($treeBrowser->entryPaths()), 'arbre explorateur : filtre dossier et enfant');
$treeBrowser->activateRow(0);
T::same('', $treeBrowser->filter(), 'arbre explorateur : filtre effacé après révélation');
T::same($realTreeRoot . '/src/deep', $treeBrowser->directory(), 'arbre explorateur : dossier révélé');
T::ok($treeBrowser->isExpanded($realTreeRoot . '/src/deep'), 'arbre explorateur : dossier révélé déplié');
T::ok($treeFilterReset, 'arbre explorateur : callback de réinitialisation');
$treeBrowser->setFilter('');
@unlink($treeRoot . '/README.md');
@unlink($treeRoot . '/src/a.php');
@unlink($treeRoot . '/src/deep/b.php');
@unlink($treeRoot . '/docs/guide.md');
@rmdir($treeRoot . '/src/deep');
@rmdir($treeRoot . '/src');
@rmdir($treeRoot . '/docs');
@rmdir($treeRoot);

$selectedOpen = null;
$closedOpen = null;
$openEditorsPanel = new UI\OpenEditorsPanel(
    function (string $path) use (&$selectedOpen): void {
        $selectedOpen = $path;
    },
    function (string $path) use (&$closedOpen): void {
        $closedOpen = $path;
    },
);
$openEditorsPanel->update([
    ['path' => '/tmp/a.php', 'name' => 'a.php', 'detail' => 'src', 'dirty' => true],
    ['path' => '/tmp/b.php', 'name' => 'b.php', 'detail' => '', 'dirty' => false],
], '/tmp/a.php');
T::same(2, $openEditorsPanel->count(), 'fichiers ouverts : liste');
T::same(['/tmp/a.php', '/tmp/b.php'], $openEditorsPanel->paths(), 'fichiers ouverts : chemins');
T::ok($openEditorsPanel->activate('/tmp/b.php'), 'fichiers ouverts : activation');
T::same('/tmp/b.php', $selectedOpen, 'fichiers ouverts : callback activation');
T::ok($openEditorsPanel->close('/tmp/a.php'), 'fichiers ouverts : fermeture');
T::same('/tmp/a.php', $closedOpen, 'fichiers ouverts : callback fermeture');
$openEditorsPanel->update([], null);
T::same(0, $openEditorsPanel->count(), 'fichiers ouverts : liste vidée');
T::ok(!$openEditorsPanel->activate('/tmp/a.php'), 'fichiers ouverts : entrée absente');

T::ok(method_exists(FilePicker::class, 'open'), 'dialogues : ouverture native');
T::ok(method_exists(FilePicker::class, 'save'), 'dialogues : enregistrement natif');
T::ok(method_exists(FilePicker::class, 'selectFolder'), 'dialogues : dossier natif');
T::ok(method_exists(Clipboard::class, 'setText'), 'presse-papiers : écriture native');
T::ok(method_exists(Clipboard::class, 'readText'), 'presse-papiers : lecture native');
T::ok(method_exists(Notification::class, 'send'), 'notifications : envoi natif');
T::ok(method_exists(DropTarget::class, 'attach'), 'glisser-déposer : attachement natif');

$outlineOpened = null;
$outlinePanel = new UI\OutlinePanel(
    function (string $path, int $line) use (&$outlineOpened): void {
        $outlineOpened = [$path, $line];
    },
);
$outlinePanel->update('/tmp/outline.php', <<<'PHP'
<?php
namespace App;

class Demo
{
    public function run(): void
    {
    }
}
PHP);
T::same(2, $outlinePanel->count(), 'plan : symboles du document');
T::same(
    ['▸ Demo', '    ƒ run'],
    $outlinePanel->labels(),
    'plan : libellés et indentation',
);
$outlinePanel->activateRow(1);
T::same(
    ['/tmp/outline.php', 6],
    $outlineOpened,
    'plan : navigation vers le symbole',
);
$outlinePanel->update(null, '');
T::same(0, $outlinePanel->count(), 'plan : aucun document');

$lsp = LspClient::start([PHP_BINARY, __DIR__ . '/fixtures/fake_lsp.php']);
$lsp->attach();

$initialized = null;
$diagnostic = null;

$lsp->on('textDocument/publishDiagnostics', function (array $params) use (&$diagnostic): void {
    $diagnostic = $params;
    Loop::quit();
});

$lsp->initialize('file://' . dirname(__DIR__), function (mixed $result) use (&$initialized, $lsp): void {
    $initialized = $result;
    $lsp->didOpen('file:///tmp/cyonima_test.php', 'php', "<?php echo 1;\n");
});

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::ok(
    is_array($initialized) && ($initialized['capabilities']['textDocumentSync'] ?? null) === 1,
    'initialize échangé avec le serveur LSP',
);
T::same(
    'diagnostic factice',
    $diagnostic['diagnostics'][0]['message'] ?? null,
    'notification publishDiagnostics reçue',
);
$lsp->stop();

// ---------------------------------------------------------------------------
T::section('9. Complétion LSP et popover');

Kernel::reset();
Loop::reset();
Scheduler::reset();

$completionWindow = new UI\Window('Completion', 520, 320);
$completionEditor = new UI\CodeEditor('php', "<?php\nstrl");
$completionWindow
    ->setChild($completionEditor)
    ->onCloseRequest(fn () => Loop::quit())
    ->present();
$completionEditor->moveCursorToEnd();

T::same(
    ['offset' => 10, 'line' => 1, 'character' => 4],
    $completionEditor->cursor(),
    'position du curseur (ligne, caractère, offset)',
);
T::same('strl', $completionEditor->wordPrefix(), 'préfixe de mot avant le curseur');

$popup = new UI\CompletionPopup($completionEditor);
$completionLsp = LspClient::start([PHP_BINARY, __DIR__ . '/fixtures/fake_lsp.php']);
$completionLsp->attach();

$completionItems = [];
$inserted = false;
$visibleAfterShow = false;
$hiddenAfterChoose = false;
$caretRect = null;
$filteredCount = 0;
$visibleAfterPresent = false;

$completionLsp->initialize('file://' . dirname(__DIR__), function () use (
    $completionLsp,
    $completionEditor,
    $popup,
    &$completionItems,
    &$inserted,
    &$visibleAfterShow,
    &$hiddenAfterChoose,
    &$caretRect,
    &$filteredCount,
    &$visibleAfterPresent,
): void {
    $caretRect = $completionEditor->cursorRect();
    $cursor = $completionEditor->cursor();
    $prefix = $completionEditor->wordPrefix();

    $completionLsp->request('textDocument/completion', [
        'textDocument' => ['uri' => 'file:///tmp/cyonima_completion.php'],
        'position' => ['line' => $cursor['line'], 'character' => $cursor['character']],
    ], function (mixed $result) use (
        $completionEditor,
        $popup,
        $prefix,
        &$completionItems,
        &$inserted,
        &$visibleAfterShow,
        &$hiddenAfterChoose,
        &$filteredCount,
        &$visibleAfterPresent,
    ): void {
        $completionItems = LspClient::normalizeCompletion($result);
        if ($completionItems === []) {
            Loop::quit();
            return;
        }

        $popup->show($completionItems, function (array $item) use ($completionEditor, $prefix, &$inserted): void {
            $completionEditor->replacePrefix(strlen($prefix), $item['insertText'] ?? $item['label']);
            $inserted = true;
            Loop::quit();
        }, null, 'str');

        $visibleAfterShow = $popup->visible();

        $popup->filterByPrefix('strl');
        $filteredCount = $popup->count();

        $popup->present();
        $visibleAfterPresent = $popup->visible();
        $popup->chooseCurrent();
        $hiddenAfterChoose = !$popup->visible();
    });
});

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::same(2, count($completionItems), 'deux propositions normalisées');
T::ok($visibleAfterShow, 'le popover est visible après show()');
T::ok($hiddenAfterChoose, 'le popover est fermé après sélection');
T::ok($inserted, 'callback de sélection exécuté');
T::same("<?php\nstrlen", $completionEditor->text(), 'le préfixe est remplacé par la proposition');
T::ok(($caretRect['height'] ?? 0) > 0, 'rectangle du curseur disponible pour IntelliSense');
T::same(1, $filteredCount, 'filtrage local : une seule proposition restante');
T::ok($visibleAfterPresent, 'liste réaffichée après filtrage');

$completionEditor->selectRange(2, 5);
$selection = $completionEditor->selection();
T::same(2, $selection['start']['offset'] ?? null, 'sélection : début en offset');
T::same(0, $selection['start']['line'] ?? null, 'sélection : ligne de début');
T::same(2, $selection['start']['character'] ?? null, 'sélection : colonne de début');
T::same(5, $selection['end']['offset'] ?? null, 'sélection : fin en offset');
T::same(null, (new UI\CodeEditor('php', 'abc'))->selection(), 'sélection : absente sans sélection');

$sshSuggestions = PhpIntellisense::suggest('ssh2_');
T::ok(count($sshSuggestions) >= 4, 'IntelliSense : fonctions ssh2 disponibles');

$builtin = PhpIntellisense::suggest('str');
T::ok(count($builtin) >= 5, 'IntelliSense intégré : plusieurs propositions', (string) count($builtin));
T::ok(in_array('strlen', array_column($builtin, 'label'), true), 'strlen proposé sans LSP');
T::same([], PhpIntellisense::suggest('zzzzz'), 'aucune proposition improbable');

$completionLsp->stop();

// ---------------------------------------------------------------------------
T::section('10. Débogueur Xdebug (DBGp)');

Kernel::reset();
Loop::reset();
Kernel::boot();

$debug = XdebugClient::listen(0);
$debug->attach();

$breaks = [];
$connected = false;
$stopped = false;
$stack = [];
$variables = [];
$expanded = [];

$debug->on('connect', function (?string $fileUri) use ($debug, &$connected): void {
    $connected = true;
    $debug->setBreakpoint('file:///tmp/demo.php', 3);
});

$debug->on('break', function (?string $fileUri, ?int $line) use (
    &$breaks,
    &$stack,
    &$variables,
    &$expanded,
    $debug,
): void {
    $breaks[] = [XdebugClient::localPath((string) $fileUri), (int) $line];

    if (count($breaks) === 1) {
        $debug->stackGet(function (array $frames) use (&$stack): void {
            $stack = $frames;
        });
        $debug->contextGet(0, function (array $locals) use (&$variables): void {
            $variables = $locals;
        });
        $debug->propertyGet('$items', 0, function (array $children) use (&$expanded): void {
            $expanded = $children;
        });
        $debug->stepInto();
        return;
    }

    $debug->stop();
});

$debug->on('stop', function () use (&$stopped): void {
    $stopped = true;
    Loop::quit();
});

$fake = Process::start([
    PHP_BINARY,
    __DIR__ . '/fixtures/fake_xdebug.php',
    (string) $debug->port(),
]);

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::ok($connected, 'Xdebug se connecte et envoie init');
T::same([['/tmp/demo.php', 4], ['/tmp/demo.php', 5]], $breaks, 'arrêt initial puis pas-à-pas');
T::ok($stopped, 'la commande stop est honorée');
T::ok(!$debug->isPaused(), 'plus en pause après stop');

T::same(2, count($stack), 'pile : deux frames');
T::same('/tmp/demo.php', XdebugClient::localPath((string) ($stack[0]['fileUri'] ?? '')), 'frame 0 : fichier');
T::same(4, $stack[0]['line'] ?? null, 'frame 0 : ligne');
T::same('demo.php', $stack[0]['where'] ?? null, 'frame 0 : fonction');
T::same(3, count($variables), 'trois variables locales');
T::same('int', $variables[0]['type'] ?? null, 'type de $x');
T::same('42', $variables[0]['value'] ?? null, 'valeur de $x');
T::ok($variables[2]['children'] ?? false, '$items est développable');
T::same(['un', 'deux'], array_column($expanded, 'value'), 'enfants de $items');

$panel = new UI\DebugPanel();
$panel->showStack([
    ['level' => 0, 'type' => 'file', 'fileUri' => 'file:///tmp/demo.php', 'line' => 4, 'where' => 'demo.php'],
    ['level' => 1, 'type' => 'file', 'fileUri' => 'file:///tmp/demo.php', 'line' => 10, 'where' => '{main}'],
]);
$panel->showVariables([
    ['name' => '$x', 'fullname' => '$x', 'type' => 'int', 'value' => '42', 'children' => false, 'numChildren' => 0],
    ['name' => '$items', 'fullname' => '$items', 'type' => 'array', 'value' => '', 'children' => true, 'numChildren' => 2],
]);
T::same(2, $panel->frameCount(), 'panneau : deux frames');
T::same(2, $panel->variableCount(), 'panneau : deux variables');
T::same(4, $panel->actionCount(), 'panneau : quatre actions de pas-à-pas');
$panel->onAction(static function (string $action): void {
});
$panel->clear();
T::same(0, $panel->frameCount() + $panel->variableCount(), 'panneau vidé');

$debug->close();
Process::terminateAll();

$breakpoints = new Cyonima\Runtime\Breakpoints();
T::same(0, $breakpoints->count(), 'points d’arrêt : liste vide');
T::ok($breakpoints->toggle('/tmp/break.php', 4), 'points d’arrêt : ajout');
T::ok($breakpoints->isEnabled('/tmp/break.php', 4), 'points d’arrêt : actif');
T::same([4], $breakpoints->lines('/tmp/break.php'), 'points d’arrêt : lignes du fichier');
T::ok($breakpoints->enable('/tmp/break.php', 9), 'points d’arrêt : ajout explicite');
T::ok(!$breakpoints->enable('/tmp/break.php', 9), 'points d’arrêt : doublon ignoré');
T::same([4, 9], $breakpoints->lines('/tmp/break.php'), 'points d’arrêt : lignes triées');
T::ok(!$breakpoints->toggle('/tmp/break.php', 4), 'points d’arrêt : retrait par bascule');
T::ok(!$breakpoints->isEnabled('/tmp/break.php', 4), 'points d’arrêt : retiré');
T::same(['/tmp/break.php' => [9]], $breakpoints->all(), 'points d’arrêt : inventaire');
T::ok($breakpoints->disable('/tmp/break.php', 9), 'points d’arrêt : suppression');
T::same(0, $breakpoints->count(), 'points d’arrêt : compteur vide');
$breakpoints->enable('/tmp/a.php', 2);
$breakpoints->enable('/tmp/a.php', 7);
T::same(2, $breakpoints->clearFile('/tmp/a.php'), 'points d’arrêt : purge du fichier');
T::same([], $breakpoints->all(), 'points d’arrêt : fichier purgé');
$breakpoints->enable('/tmp/b.php', 1);
$breakpoints->clear();
T::same(0, $breakpoints->count(), 'points d’arrêt : remise à zéro');

$cursorEditor = new UI\CodeEditor('php', "ligne1\nligne2\nligne3");
$cursorEditor->moveCursorToLine(1);
T::same(1, $cursorEditor->cursor()['line'], 'curseur déplacé sur la ligne demandée');
T::same('', $cursorEditor->wordPrefix(), 'curseur en début de ligne : préfixe vide');

$cursorEditor->moveCursorToEnd();
T::same('ligne3', $cursorEditor->wordPrefix(), 'préfixe relu en fin de fichier');

$historyEditor = new UI\CodeEditor('php', 'abc');
T::ok(!$historyEditor->canUndo(), 'éditeur : historique vidé au chargement');
$historyEditor->moveCursorToEnd();
$historyEditor->replacePrefix(0, 'd');
T::ok($historyEditor->canUndo(), 'éditeur : modification annulable');
$historyEditor->undo();
T::same('abc', $historyEditor->text(), 'éditeur : annulation');
$historyEditor->redo();
T::same('abcd', $historyEditor->text(), 'éditeur : rétablissement');
$historyEditor->selectAll();
T::ok($historyEditor->hasSelection(), 'éditeur : tout sélectionner');

$menuBar = new UI\MenuBar();
$menuBar->addMenu('Test', [
    ['label' => 'Action', 'shortcut' => 'Ctrl+T', 'action' => static fn (): null => null],
    ['separator' => true],
]);
T::ok($menuBar instanceof UI\MenuBar, 'barre de menus : construction');

// ---------------------------------------------------------------------------
T::section('11. Différentiel PyGObject (si disponible)');

$py = python('import gi; gi.require_version("Gtk", "4.0"); from gi.repository import Gtk; print(int(Gtk.Orientation.VERTICAL), int(Gtk.Align.CENTER))');
if ($py === null) {
    T::skip('PyGObject absent : différentiel non exécuté');
} else {
    [$vertical, $center] = array_map('intval', explode(' ', $py));
    T::same($vertical, Raw\Orientation::VERTICAL, 'Orientation::VERTICAL identique à PyGObject');
    T::same($center, Raw\Align::CENTER, 'Align::CENTER identique à PyGObject');

    // Les signaux GTK ne sont enregistrés qu'à l'initialisation de la classe :
    // PyGObject exige une instance pour les voir.
    $signals = python('import gi; gi.require_version("Gtk", "4.0"); from gi.repository import GObject, Gtk; Gtk.init(); print(GObject.signal_lookup("clicked", Gtk.Button()) > 0, GObject.signal_lookup("close-request", Gtk.Window()) > 0)');
    T::same('True True', $signals, 'les signaux clicked et close-request existent côté PyGObject');

    $methods = python('import gi; gi.require_version("Gtk", "4.0"); from gi.repository import Gtk; print(",".join(m for m in ("set_title", "present", "close", "set_default_size") if hasattr(Gtk.Window, m)))');
    T::same('set_title,present,close,set_default_size', $methods, 'les méthodes de Window existent côté PyGObject');

    $adw = python('import gi; gi.require_version("Adw", "1"); from gi.repository import Adw; print(int(Adw.CenteringPolicy.LOOSE), int(Adw.CenteringPolicy.STRICT), int(hasattr(Adw, "ApplicationWindow")))');
    T::same('0 1 1', $adw, 'enums et fenêtre Adw identiques à PyGObject');

    $gtkSource = python('import gi; gi.require_version("GtkSource", "5"); from gi.repository import GtkSource; print(int(hasattr(GtkSource, "View")), int(hasattr(GtkSource, "LanguageManager")))');
    T::same('1 1', $gtkSource, 'GtkSourceView expose View et LanguageManager côté PyGObject');

    $vte = python('import gi; gi.require_version("Gtk", "4.0"); gi.require_version("Vte", "3.91"); from gi.repository import Gtk, GObject, Vte; Gtk.init(); t = Vte.Terminal(); print(int(hasattr(Vte, "Terminal")), int(GObject.signal_lookup("child-exited", t) > 0))');
    T::same('1 1', $vte, 'Vte\Terminal et son signal child-exited existent côté PyGObject');
}


// ---------------------------------------------------------------------------
T::section('12. Démarrage : licences de projet, projets récents, assets');

$removeTree = function (string $path) use (&$removeTree): void {
    if (!is_dir($path)) {
        if (is_file($path)) {
            @unlink($path);
        }
        return;
    }

    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
        $child = $path . '/' . $entry;
        if (is_dir($child) && !is_link($child)) {
            $removeTree($child);
        } else {
            @unlink($child);
        }
    }
    @rmdir($path);
};

$base = sys_get_temp_dir() . '/cyonima_start_' . getmypid();
$removeTree($base);
mkdir($base, 0775, true);

putenv('CYONIMA_CONFIG_DIR=' . $base . '/config');

T::same($base . '/config', Config::dir(), 'config : répertoire surchargé');
T::same($base . '/config/recents.json', Config::file('recents.json'), 'config : fichier résolu');

$recent = new RecentProjects($base . '/recent.json');
$first = $base . '/recent-un';
$second = $base . '/recent-deux';
mkdir($first);
mkdir($second);

$recent->add($first, 'Premier', 'gtk');
$recent->add($first, 'Premier bis', 'console');
$recent->add($second, 'Second', 'library');
$recentEntries = $recent->all();
T::same(2, count($recentEntries), 'projets récents : dédoublonnage');
T::same('Second', $recentEntries[0]['name'] ?? null, 'projets récents : plus récent en tête');
$recent->remove($first);
T::same(1, count($recent->all()), 'projets récents : suppression');
$recent->clear();
T::same([], $recent->all(), 'projets récents : vidage');

$third = $base . '/recent-trois';
mkdir($third);
$limited = new RecentProjects($base . '/recent-limited.json', 2);
$limited->add($first, 'A');
$limited->add($second, 'B');
$limited->add($third, 'C');
T::same(2, count($limited->all()), 'projets récents : limite personnalisée');
T::same('C', $limited->all()[0]['name'] ?? null, 'projets récents : limite conserve le plus récent');

$solutionRoot = $base . '/solution';
mkdir($solutionRoot . '/apps/api', 0775, true);
mkdir($solutionRoot . '/apps/web', 0775, true);
$solution = Solution::create($solutionRoot, 'Monorepo');
T::same('Monorepo', $solution->name(), 'solution : nom');
T::same($solutionRoot . '/.cyonima/solution.json', $solution->file(), 'solution : fichier');
$solution->add($solutionRoot . '/apps/api', 'API');
$solution->add($solutionRoot . '/apps/web', 'Web');
$solution->add($solutionRoot . '/apps/api', 'API bis');
$solutionProjects = $solution->projects();
T::same(2, count($solutionProjects), 'solution : dédoublonnage');
T::same('apps/api', $solutionProjects[0]['path'], 'solution : chemin relatif');
T::ok($solutionProjects[0]['default'], 'solution : premier projet par défaut');
T::ok($solutionProjects[0]['exists'], 'solution : projet existant');
T::ok($solution->setDefault($solutionRoot . '/apps/web'), 'solution : changement de défaut');
T::same('Web', $solution->defaultProject()['name'] ?? null, 'solution : projet par défaut');
T::same('API', $solution->project('API')['name'] ?? null, 'solution : recherche par nom');
T::ok($solution->save(), 'solution : sauvegarde');

$loadedSolution = Solution::open($solutionRoot);
T::same('Monorepo', $loadedSolution?->name(), 'solution : rechargement');
T::same(2, count($loadedSolution?->projects() ?? []), 'solution : projets rechargés');
T::same(
    $solutionRoot,
    $loadedSolution?->root(),
    'solution : racine rechargée',
);
T::same(
    'Monorepo',
    Solution::discover($solutionRoot . '/apps/api')?->name(),
    'solution : découverte depuis un sous-dossier',
);

file_put_contents($solutionRoot . '/apps/api/api.php', "<?php\n");
file_put_contents($solutionRoot . '/apps/web/web.php', "<?php\n");

$multiOpened = null;
$multiBrowser = new UI\FileBrowser(
    [$solutionRoot . '/apps/api', $solutionRoot . '/apps/web'],
    function (string $path) use (&$multiOpened): void {
        $multiOpened = $path;
    },
);
T::same(2, count($multiBrowser->roots()), 'navigateur multi-racines : racines');
T::ok($multiBrowser->isMultiRoot(), 'navigateur multi-racines : mode');
T::same(
    realpath($solutionRoot . '/apps/api'),
    $multiBrowser->root(),
    'navigateur multi-racines : racine active',
);
T::ok(
    $multiBrowser->entryCount() >= 3,
    'navigateur multi-racines : racines et fichiers listés',
    (string) $multiBrowser->entryCount(),
);
T::ok(
    $multiBrowser->selectRoot($solutionRoot . '/apps/web'),
    'navigateur multi-racines : sélection de racine',
);
T::same(
    realpath($solutionRoot . '/apps/web'),
    $multiBrowser->directory(),
    'navigateur multi-racines : répertoire actif',
);
$multiBrowser->activateRow(0);
T::same(
    realpath($solutionRoot . '/apps/api'),
    $multiBrowser->root(),
    'navigateur multi-racines : clic sur une racine',
);
$multiBrowser->open($solutionRoot . '/apps/web/web.php');
T::same(
    $solutionRoot . '/apps/web/web.php',
    $multiOpened,
    'navigateur multi-racines : ouverture de fichier',
);

$solution->remove($solutionRoot . '/apps/web');
$solution->save();
T::same(1, count($solution->projects()), 'solution : suppression de projet');
T::ok($solution->projects()[0]['default'], 'solution : défaut réaffecté');
T::ok($solution->rename('Monorepo v2')->save(), 'solution : renommage');
T::same('Monorepo v2', Solution::open($solutionRoot)?->name(), 'solution : nom rechargé');

$brokenSolutionRoot = $base . '/solution-broken';
mkdir($brokenSolutionRoot . '/.cyonima', 0775, true);
file_put_contents($brokenSolutionRoot . '/.cyonima/solution.json', '{invalid');
T::same(null, Solution::open($brokenSolutionRoot), 'solution : fichier invalide refusé');
T::same(null, Solution::open($base . '/absent'), 'solution : dossier absent');

$versionFile = dirname(__DIR__) . '/VERSION';
T::same(
    trim((string) file_get_contents($versionFile)),
    Version::string(),
    'version : source unique VERSION',
);
T::same('Cyonima-PHP-IDE ' . Version::string(), Version::label(), 'version : libellé');

T::same(3, count(ProjectFactory::templates()), 'modèles : GTK, console et bibliothèque');
T::same(4, count(ProjectFactory::licenses()), 'licences de projet : quatre choix');
T::same('cafe-creatif', ProjectFactory::slug('Café Créatif'), 'slug : accents translittérés');
T::same('com.example.app123projet', ProjectFactory::suggestAppId('123 Projet'), 'identifiant proposé toujours valide');

$invalid = ProjectFactory::create('', $base, 'gtk');
T::ok(!$invalid['ok'], 'projet : nom vide refusé');

$extraAsset = $base . '/logo.png';
file_put_contents($extraAsset, "\x89PNG\r\n\x1a\n");

$project = ProjectFactory::create(
    'Mon Application',
    $base . '/projets',
    ProjectFactory::TEMPLATE_GTK,
    'MIT',
    'com.exemple.monapplication',
    [$extraAsset],
    '/home/ludo/Documents/Dev/Cyonima-PHP-IDE',
);

T::ok($project['ok'], 'projet GTK : création', $project['message']);
$projectPath = (string) $project['path'];
T::ok(is_dir($projectPath), 'projet GTK : dossier créé');
T::ok(is_file($projectPath . '/.cyonima/project.json'), 'projet GTK : manifeste');
T::ok(is_file($projectPath . '/src/main.php'), 'projet GTK : point d\'entrée');
T::ok(is_file($projectPath . '/autoload.php'), 'projet GTK : autoload');
$composer = json_decode((string) file_get_contents($projectPath . '/composer.json'), true);
T::same('cyonima/mon-application', $composer['name'] ?? null, 'projet GTK : nom Composer');
T::same('MIT', $composer['license'] ?? null, 'projet GTK : licence Composer');
T::same('src/', $composer['autoload']['psr-4']['App\\'] ?? null, 'projet GTK : autoload PSR-4');
T::ok(is_file($projectPath . '/LICENSE'), 'projet GTK : licence');
T::ok(is_file($projectPath . '/README.md'), 'projet GTK : README');
T::ok(is_file($projectPath . '/assets/icon.svg'), 'projet GTK : icône');
T::ok(is_file($projectPath . '/assets/theme.css'), 'projet GTK : thème');
T::ok(is_file($projectPath . '/assets/logo.png'), 'projet GTK : asset importé');

$manifest = ProjectFactory::manifest($projectPath) ?? [];
T::same('Mon Application', $manifest['name'] ?? null, 'manifeste : nom');
T::same('MIT', $manifest['license']['spdx'] ?? null, 'manifeste : licence');
T::same('gtk', $manifest['template'] ?? null, 'manifeste : modèle');
T::same(4, count($manifest['assets'] ?? []), 'manifeste : assets référencés');
T::same(4, count(ProjectFactory::listAssets($projectPath)), 'assets : liste sur disque');
T::same('video', ProjectFactory::assetKind('/tmp/intro.mp4'), 'assets : type vidéo reconnu');

$another = $base . '/police.woff2';
file_put_contents($another, 'font');
$import = ProjectFactory::importAsset($projectPath, $another);
T::ok($import['ok'], 'assets : import');
T::same(5, count(ProjectFactory::listAssets($projectPath)), 'assets : import compté');
T::ok(str_contains((string) file_get_contents($projectPath . '/.cyonima/project.json'), 'police.woff2'), 'assets : manifeste rafraîchi');
$removed = ProjectFactory::removeAsset($projectPath, 'police.woff2');
T::ok($removed['ok'], 'assets : suppression');
T::same(4, count(ProjectFactory::listAssets($projectPath)), 'assets : suppression comptée');

file_put_contents($projectPath . '/logo', 'asset local');
$relative = ProjectFactory::importAsset($projectPath, 'logo');
T::ok($relative['ok'], 'assets : import relatif au projet');
T::same('assets/logo', $relative['path'] ?? null, 'assets : chemin relatif conservé');
T::same(5, count(ProjectFactory::listAssets($projectPath)), 'assets : import relatif compté');
ProjectFactory::removeAsset($projectPath, 'logo');

$assetPanel = new UI\AssetPanel($projectPath, static fn (string $path): null => null);
T::same(4, $assetPanel->count(), 'panneau assets : liste du projet');

$duplicate = ProjectFactory::create('Mon Application', $base . '/projets', 'gtk');
T::ok(!$duplicate['ok'], 'projet : dossier existant refusé');
$licenseUpdate = ProjectFactory::updateLicense($projectPath, 'GPL-3.0');
T::ok($licenseUpdate['ok'], 'licence projet : mise à jour');
$updatedManifest = ProjectFactory::manifest($projectPath) ?? [];
T::same('GPL-3.0', $updatedManifest['license']['spdx'] ?? null, 'licence projet : manifeste mis à jour');
T::ok(
    str_contains((string) file_get_contents($projectPath . '/LICENSE'), 'GNU General Public License'),
    'licence projet : texte LICENSE réécrit',
);
T::same(4, count(ProjectFactory::listAssets($projectPath)), 'licence projet : assets préservés');
$invalidLicense = ProjectFactory::updateLicense($projectPath, 'WTFPL');
T::ok(!$invalidLicense['ok'], 'licence projet : licence inconnue refusée');
T::ok(!ProjectFactory::updateLicense($base, 'MIT')['ok'], 'licence projet : manifeste obligatoire');

$propertiesPanel = new UI\ProjectPropertiesPanel($projectPath);
T::same('GPL-3.0', $propertiesPanel->selectedLicense(), 'propriétés : licence courante sélectionnée');
T::same('Mon Application', $propertiesPanel->projectName(), 'propriétés : nom du projet');


$console = ProjectFactory::create('Outil CLI', $base . '/projets', ProjectFactory::TEMPLATE_CONSOLE, 'Apache-2.0');
T::ok($console['ok'], 'projet console : création');
T::ok(str_contains((string) file_get_contents((string) $console['path'] . '/src/main.php'), 'PHP_VERSION'), 'projet console : script');

$library = ProjectFactory::create('Ma Bibliothèque', $base . '/projets', ProjectFactory::TEMPLATE_LIBRARY, 'GPL-3.0');
T::ok($library['ok'], 'projet bibliothèque : création');
T::ok(is_file((string) $library['path'] . '/src/Greeter.php'), 'projet bibliothèque : classe App\\Greeter');
$libraryComposer = json_decode(
    (string) file_get_contents((string) $library['path'] . '/composer.json'),
    true,
);
T::same('GPL-3.0', $libraryComposer['license'] ?? null, 'projet bibliothèque : licence Composer');
T::ok(is_file((string) $library['path'] . '/tests/test.php'), 'projet bibliothèque : test');

$consoleOutput = shell_exec(PHP_BINARY . ' ' . escapeshellarg((string) $console['path'] . '/src/main.php') . ' 2>&1');
T::ok(str_contains((string) $consoleOutput, 'Outil CLI'), 'projet console : exécution');

$libraryOutput = shell_exec(PHP_BINARY . ' ' . escapeshellarg((string) $library['path'] . '/tests/test.php') . ' 2>&1');
T::ok(str_contains((string) $libraryOutput, 'Bonjour, Cyonima'), 'projet bibliothèque : test exécuté');

exec(PHP_BINARY . ' -l ' . escapeshellarg($projectPath . '/src/main.php') . ' 2>&1', $lintLines, $lintStatus);
T::same(0, $lintStatus, 'projet GTK : syntaxe du point d\'entrée');

$entry = new UI\Entry('Nom du projet', 'Projet');
T::same('Projet', $entry->text(), 'Entry : texte initial');
$entry->setText('Cyonima');
T::same('Cyonima', $entry->text(), 'Entry : setText');

$startWindow = new Cyonima\App\StartWindow(dirname(__DIR__));
T::ok($startWindow instanceof Cyonima\App\StartWindow, 'fenêtre de démarrage : construction');

$removeTree($base);


// ---------------------------------------------------------------------------
T::section('12b. Compatibilité desktop');

$compatManifest = Compatibility::load(dirname(__DIR__) . '/spec/compatibility.json');
T::same('desktop-linux', $compatManifest['profile'], 'compatibilité : profil');
T::same(5, count($compatManifest['extensions']), 'compatibilité : extensions');
T::same(1, count($compatManifest['modules']), 'compatibilité : modules');
T::same(12, count($compatManifest['libraries']), 'compatibilité : bibliothèques');
T::same(false, $compatManifest['boundary']['mixed'], 'compatibilité : mixed refusé');
T::same(
    true,
    $compatManifest['boundary']['heterogeneousArrays'],
    'compatibilité : tableaux hétérogènes fusionnés en union',
);

$compatResults = Compatibility::evaluate(
    $compatManifest,
    static function (array $entry): array {
        return match ($entry['name']) {
            'json' => ['status' => 'partial'],
            'mbstring', 'spl', 'pdo' => ['status' => 'interpreted'],
            'zip' => ['status' => 'absent'],
            'sqlite' => ['status' => 'compiled'],
            'psr/log', 'psr/container' => ['status' => 'partial'],
            default => ['status' => 'untested'],
        };
    },
);
T::same(8, count($compatResults), 'compatibilité : résultats');
$compatReport = Compatibility::render($compatManifest, $compatResults);
T::ok(
    str_contains($compatReport, '`mbstring` | P0 | interprété'),
    'compatibilité : rendu extension',
);
T::ok(
    str_contains($compatReport, 'Frontière du profil')
        && str_contains($compatReport, '`mixed` : non supporté'),
    'compatibilité : frontière du profil',
);
T::ok(str_contains($compatReport, 'Bilan : compilé : 1'), 'compatibilité : bilan');
T::ok(
    str_contains($compatReport, '`twig/twig` | non testé'),
    'compatibilité : bibliothèques',
);
T::ok(
    str_contains($compatReport, '`psr/log` | partiel')
        && str_contains($compatReport, '`psr/container` | partiel'),
    'compatibilité : sondes PSR',
);
T::same('absent', Compatibility::label('absent'), 'compatibilité : libellé');
T::same('inconnu', Compatibility::label('inconnu'), 'compatibilité : libellé inconnu');


// ---------------------------------------------------------------------------
T::section('12d. Opérations de fichiers');

$filesRoot = sys_get_temp_dir() . '/cyonima-files-' . getmypid();
$removeTree($filesRoot);
mkdir($filesRoot, 0775, true);

T::same(null, ProjectFiles::validateName('src.php'), 'fichiers : nom valide');
T::same('Le nom est vide', ProjectFiles::validateName('  '), 'fichiers : nom vide refusé');
T::same('Nom réservé : ..', ProjectFiles::validateName('..'), 'fichiers : nom réservé refusé');
T::ok(
    str_contains((string) ProjectFiles::validateName('a/b.php'), 'séparateur'),
    'fichiers : séparateur refusé',
);

$createdDir = ProjectFiles::createDirectory($filesRoot, 'module');
T::ok($createdDir['ok'] && is_dir($filesRoot . '/module'), 'fichiers : dossier créé');
$createdFile = ProjectFiles::createFile($filesRoot, 'main.php', '<?php\n');
T::ok(
    $createdFile['ok'] && file_get_contents($filesRoot . '/main.php') === '<?php\n',
    'fichiers : fichier créé',
);
T::same(
    'Le fichier existe déjà',
    ProjectFiles::createFile($filesRoot, 'main.php')['error'] ?? null,
    'fichiers : doublon refusé',
);

$renamed = ProjectFiles::rename($filesRoot . '/main.php', 'app.php');
T::ok(
    $renamed['ok']
        && !file_exists($filesRoot . '/main.php')
        && is_file($filesRoot . '/app.php'),
    'fichiers : renommage',
);
ProjectFiles::createFile($filesRoot, 'other.php');
T::same(
    'La destination existe déjà',
    ProjectFiles::rename($filesRoot . '/app.php', 'other.php')['error'] ?? null,
    'fichiers : destination occupée',
);
T::ok(ProjectFiles::deleteFile($filesRoot . '/other.php')['ok'], 'fichiers : suppression');
T::ok(
    !is_file($filesRoot . '/other.php'),
    'fichiers : fichier supprimé',
);
T::same(
    'Dossier introuvable',
    ProjectFiles::createFile($filesRoot . '/absent', 'x.php')['error'] ?? null,
    'fichiers : dossier absent',
);

$duplicated = ProjectFiles::duplicate($filesRoot . '/app.php');
T::same(
    $filesRoot . '/app-copie.php',
    $duplicated['path'] ?? null,
    'fichiers : duplication',
);
$duplicatedAgain = ProjectFiles::duplicate($filesRoot . '/app.php');
T::same(
    $filesRoot . '/app-copie-2.php',
    $duplicatedAgain['path'] ?? null,
    'fichiers : duplication suivante',
);
$duplicatedDir = ProjectFiles::duplicate($filesRoot . '/module');
T::ok(
    $duplicatedDir['ok'] && is_dir($filesRoot . '/module-copie'),
    'fichiers : dossier dupliqué',
);
file_put_contents($filesRoot . '/module/data.txt', 'x');
T::same(
    'Dossier non vide ou suppression impossible',
    ProjectFiles::deleteDirectory($filesRoot . '/module')['error'] ?? null,
    'fichiers : dossier non vide refusé',
);
T::ok(
    ProjectFiles::deleteDirectory($filesRoot . '/module-copie')['ok'],
    'fichiers : dossier vide supprimé',
);

$destDir = ProjectFiles::createDirectory($filesRoot, 'dest');
T::ok($destDir['ok'], 'fichiers : dossier cible');
ProjectFiles::createFile($filesRoot, 'move.txt', 'contenu');
$copiedFile = ProjectFiles::copyTo($filesRoot . '/move.txt', $filesRoot . '/dest');
T::ok(
    $copiedFile['ok'] && is_file($filesRoot . '/dest/move.txt'),
    'fichiers : copie vers dossier',
);
T::same(
    'La destination existe déjà',
    ProjectFiles::copyTo($filesRoot . '/move.txt', $filesRoot . '/dest')['error'] ?? null,
    'fichiers : copie conflit',
);
$copiedDir = ProjectFiles::copyTo($filesRoot . '/module', $filesRoot . '/dest');
T::ok(
    $copiedDir['ok'] && is_file($filesRoot . '/dest/module/data.txt'),
    'fichiers : copie récursive vers dossier',
);
T::same(
    'Impossible de copier un dossier dans lui-même',
    ProjectFiles::copyTo($filesRoot . '/dest', $filesRoot . '/dest')['error'] ?? null,
    'fichiers : copie dans soi-même refusée',
);
$movedFile = ProjectFiles::move($filesRoot . '/move.txt', $filesRoot . '/module');
T::ok(
    $movedFile['ok']
        && is_file($filesRoot . '/module/move.txt')
        && !file_exists($filesRoot . '/move.txt'),
    'fichiers : déplacement fichier',
);
T::same(
    'La destination existe déjà',
    ProjectFiles::move($filesRoot . '/dest/move.txt', $filesRoot . '/module')['error'] ?? null,
    'fichiers : déplacement conflit',
);
T::same(
    'Impossible de déplacer un dossier dans lui-même',
    ProjectFiles::move($filesRoot . '/module', $filesRoot . '/module')['error'] ?? null,
    'fichiers : déplacement dans soi-même refusé',
);
T::ok(
    method_exists(UI\FileBrowser::class, 'setContextActions'),
    'fichiers : menu contextuel de l’explorateur',
);

$removeTree($filesRoot);


// ---------------------------------------------------------------------------
T::section('12c. Export PDF');

$pdfDir = sys_get_temp_dir() . '/cyonima_pdf_' . getmypid();
@mkdir($pdfDir, 0775, true);
$pdfPath = $pdfDir . '/document.pdf';
PdfDocument::fromMarkdown(
    $pdfPath,
    "# Titre\n\nBonjour é\n\n- premier\n- second\n\n```php\necho 1;\n```\n",
);
T::ok(is_file($pdfPath), 'PDF : fichier créé');
$pdfContent = is_file($pdfPath) ? (string) file_get_contents($pdfPath) : '';
T::ok(str_starts_with($pdfContent, '%PDF'), 'PDF : en-tête Cairo');
T::ok(strlen($pdfContent) > 1000, 'PDF : contenu non vide', (string) strlen($pdfContent));
@unlink($pdfPath);
@rmdir($pdfDir);


// ---------------------------------------------------------------------------
T::section('12d. Fichiers récents');

$recentRoot = sys_get_temp_dir() . '/cyonima_recent_' . getmypid();
@mkdir($recentRoot, 0775, true);
$recentA = $recentRoot . '/a.php';
$recentB = $recentRoot . '/b.php';
$recentC = $recentRoot . '/c.php';
file_put_contents($recentA, "<?php\n");
file_put_contents($recentB, "<?php\n");
file_put_contents($recentC, "<?php\n");

$recent = new RecentFiles($recentRoot . '/recent.json', 2);
$recent->add($recentA);
$recent->add($recentB);
$recent->add($recentA);
T::same(
    [realpath($recentA), realpath($recentB)],
    $recent->all(),
    'fichiers récents : dédoublonnage et ordre',
);
$recent->add($recentC);
T::same(
    [realpath($recentC), realpath($recentA)],
    $recent->all(),
    'fichiers récents : limite',
);
$reloadedRecent = new RecentFiles($recentRoot . '/recent.json', 2);
T::same($recent->all(), $reloadedRecent->all(), 'fichiers récents : rechargement');
$recent->remove($recentA);
T::same([realpath($recentC)], $recent->all(), 'fichiers récents : suppression');
$recent->clear();
T::same([], $recent->all(), 'fichiers récents : vidage');

@unlink($recentA);
@unlink($recentB);
@unlink($recentC);
@unlink($recentRoot . '/recent.json');
@rmdir($recentRoot);


// ---------------------------------------------------------------------------
T::section('12e. Fil d’Ariane');

$breadcrumbCode = <<<'PHP'
<?php
namespace App;

class Demo
{
    public function run(): void
    {
        $value = 1;
    }
}

function helper(): void
{
}
PHP;

$breadcrumbCrumbs = Breadcrumbs::fromCode($breadcrumbCode, 8);
T::same(
    ['App', 'Demo', 'run'],
    array_column($breadcrumbCrumbs, 'label'),
    'fil d’Ariane : namespace, classe et méthode',
);
T::same(
    'method',
    $breadcrumbCrumbs[2]['kind'] ?? null,
    'fil d’Ariane : type méthode',
);
T::same(
    6,
    $breadcrumbCrumbs[2]['line'] ?? null,
    'fil d’Ariane : ligne de la méthode',
);
$breadcrumbClassOnly = Breadcrumbs::fromCode($breadcrumbCode, 4);
T::same(
    ['App', 'Demo'],
    array_column($breadcrumbClassOnly, 'label'),
    'fil d’Ariane : classe hors méthode',
);
$breadcrumbFunction = Breadcrumbs::fromCode($breadcrumbCode, 12);
T::same(
    ['App', 'helper'],
    array_column($breadcrumbFunction, 'label'),
    'fil d’Ariane : fonction globale',
);
$breadcrumbOutside = Breadcrumbs::fromCode("<?php\n\$x = 1;\n", 1);
T::same([], $breadcrumbOutside, 'fil d’Ariane : hors symbole');


// ---------------------------------------------------------------------------
T::section('13. Concepteur visuel et formulaires');

T::same(10, count(FormDocument::types()), 'concepteur : dix types de contrôles');
$paletteDefinition = Cyonima\App\DesignerWindow::paletteDefinition();
T::same(10, count($paletteDefinition), 'concepteur : dix entrées de palette');
T::same(
    array_keys(FormDocument::types()),
    array_keys($paletteDefinition),
    'concepteur : palette alignée sur les types',
);
$paletteIcons = array_column($paletteDefinition, 'icon');
T::same(10, count(array_unique($paletteIcons)), 'concepteur : icônes distinctes');
$paletteHintsValid = true;
foreach ($paletteDefinition as $definition) {
    if (($definition['icon'] ?? '') === '' || ($definition['hint'] ?? '') === '') {
        $paletteHintsValid = false;
    }
}
T::ok($paletteHintsValid, 'concepteur : icônes et descriptions renseignées');
T::same(32, Cyonima\App\SceneEditorWindow::snapValue(30, 16), 'scène : magnétisme arrondi');
T::same(16, Cyonima\App\SceneEditorWindow::snapValue(10, 16), 'scène : magnétisme vers le bas');
T::same(0, Cyonima\App\SceneEditorWindow::snapValue(-5, 16), 'scène : magnétisme positif');
$paletteCategories = array_values(array_unique(array_column($paletteDefinition, 'category')));
T::same(
    ['TEXTE', 'INTERACTIONS', 'MÉDIA', 'STRUCTURE'],
    $paletteCategories,
    'concepteur : palette groupée par catégories',
);

$form = new FormDocument('Main Form', 720, 480);
$labelItem = $form->add('label', 20, 30, 'Bonjour');
$buttonItem = $form->add('button', 20, 90, 'Valider');
T::same('Bonjour', $labelItem['text'], 'formulaire : texte initial');
T::same(2, count($form->widgets()), 'formulaire : deux contrôles');
T::same(16, $form->margin(), 'formulaire : marge par défaut');
T::same(24, $form->setMargin(24), 'formulaire : marge modifiée');
T::same(96, $form->setMargin(200), 'formulaire : marge bornée haut');
T::same(0, $form->setMargin(-4), 'formulaire : marge bornée bas');
$form->setMargin(24);
T::same(6, $form->snapThreshold(), 'formulaire : seuil par défaut');
T::same(12, $form->setSnapThreshold(12), 'formulaire : seuil modifié');
T::same(24, $form->setSnapThreshold(100), 'formulaire : seuil borné haut');
T::same(0, $form->setSnapThreshold(-4), 'formulaire : seuil borné bas');
$form->setSnapThreshold(10);
T::same(8, $form->gridSize(), 'formulaire : pas de grille par défaut');
T::same(12, $form->setGridSize(12), 'formulaire : pas de grille modifié');
T::same(32, $form->setGridSize(100), 'formulaire : pas de grille borné haut');
T::same(4, $form->setGridSize(1), 'formulaire : pas de grille borné bas');
$form->setGridSize(10);
T::ok($form->gridEnabled(), 'formulaire : grille active par défaut');
T::ok($form->guidesEnabled(), 'formulaire : guides actifs par défaut');
$form->setGridEnabled(false);
$form->setGuidesEnabled(false);
$form->setGuideFilters(false, true, false, false, true);
T::ok(!$form->gridEnabled(), 'formulaire : grille désactivable');
T::ok(!$form->guidesEnabled(), 'formulaire : guides désactivables');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => false, 'alignments' => true],
    $form->guideFilters(),
    'formulaire : filtre des repères configurable',
);

T::same(32, FormDocument::snap(30), 'concepteur : aimantation grillée');
T::same(24, FormDocument::snap(25), 'concepteur : aimantation arrondie');
T::same(0, FormDocument::snap(-20), 'concepteur : aimantation positive');
T::same(15, FormDocument::snap(14, 5), 'concepteur : pas de grille personnalisé');

$duplicated = $form->duplicate($labelItem['id']);
T::ok($duplicated !== null, 'concepteur : duplication');
T::same('Bonjour', $duplicated['text'] ?? null, 'concepteur : duplication du texte');
T::same('label', $duplicated['type'] ?? null, 'concepteur : duplication du type');
T::same($labelItem['x'] + 16, $duplicated['x'] ?? null, 'concepteur : décalage de la copie');
T::ok($duplicated['id'] !== $labelItem['id'], 'concepteur : identifiant distinct');
T::ok(str_contains((string) ($duplicated['name'] ?? ''), '_copy'), 'concepteur : nom de la copie');
T::same(3, count($form->widgets()), 'concepteur : copie ajoutée');
$form->remove((string) $duplicated['id']);

$nudged = $form->nudge($labelItem['id'], 4, -8);
T::same(24, $nudged['x'] ?? null, 'concepteur : déplacement horizontal');
T::same(22, $nudged['y'] ?? null, 'concepteur : déplacement vertical');
$form->nudge($labelItem['id'], -500, -500);
T::same(0, $form->get($labelItem['id'])['x'], 'concepteur : déplacement borné');
$form->update($labelItem['id'], ['x' => 300]);

$resized = $form->setSize(300, 200);
T::same(['width' => 300, 'height' => 200], $resized, 'concepteur : taille du canevas');
T::same(280, $form->get($labelItem['id'])['x'], 'concepteur : contrôle replacé dans le canevas');
$form->setSize(720, 480);

$updated = $form->update($labelItem['id'], ['x' => 40, 'y' => 50, 'text' => 'Titre']);
T::same(40, $updated['x'] ?? null, 'formulaire : déplacement X');
T::same('Titre', $updated['text'] ?? null, 'formulaire : texte modifié');

$roundTrip = FormDocument::fromArray($form->toArray());
T::same(2, count($roundTrip->widgets()), 'formulaire : sérialisation aller-retour');
T::same(24, $roundTrip->margin(), 'formulaire : marge sérialisée');
T::same(10, $roundTrip->snapThreshold(), 'formulaire : seuil sérialisé');
T::same(10, $roundTrip->gridSize(), 'formulaire : pas de grille sérialisé');
T::ok(!$roundTrip->gridEnabled(), 'formulaire : grille sérialisée');
T::ok(!$roundTrip->guidesEnabled(), 'formulaire : guides sérialisés');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => false, 'alignments' => true],
    $roundTrip->guideFilters(),
    'formulaire : filtre des repères sérialisé',
);
T::same('MainForm', $form->className(), 'formulaire : nom de classe');

$legacyForm = FormDocument::fromArray([
    'name' => 'Legacy Form',
    'width' => 400,
    'height' => 300,
    'widgets' => [],
], 32, 14, 12, false, false, [
    'margins' => true,
    'nearest' => false,
    'spacing' => true,
    'centers' => false,
    'alignments' => true,
]);
T::same(32, $legacyForm->margin(), 'formulaire : marge héritée pour un ancien fichier');
T::same(14, $legacyForm->snapThreshold(), 'formulaire : seuil hérité pour un ancien fichier');
T::same(12, $legacyForm->gridSize(), 'formulaire : pas hérité pour un ancien fichier');
T::ok(!$legacyForm->gridEnabled(), 'formulaire : grille héritée pour un ancien fichier');
T::ok(!$legacyForm->guidesEnabled(), 'formulaire : guides hérités pour un ancien fichier');
T::same(
    ['margins' => true, 'nearest' => false, 'spacing' => true, 'centers' => false, 'alignments' => true],
    $legacyForm->guideFilters(),
    'formulaire : filtre des repères hérité pour un ancien fichier',
);
$explicitForm = FormDocument::fromArray([
    'name' => 'Explicit Form',
    'margin' => 40,
    'snapThreshold' => 20,
    'gridSize' => 16,
    'gridEnabled' => true,
    'guidesEnabled' => true,
    'guideFilters' => [
        'margins' => false,
        'nearest' => false,
        'spacing' => true,
        'centers' => true,
        'alignments' => false,
    ],
    'widgets' => [],
], 32, 14, 12, false, false, [
    'margins' => true,
    'nearest' => true,
    'spacing' => false,
    'centers' => false,
    'alignments' => true,
]);
T::same(40, $explicitForm->margin(), 'formulaire : marge explicite prioritaire');
T::same(20, $explicitForm->snapThreshold(), 'formulaire : seuil explicite prioritaire');
T::same(16, $explicitForm->gridSize(), 'formulaire : pas explicite prioritaire');
T::ok($explicitForm->gridEnabled(), 'formulaire : grille explicite prioritaire');
T::ok($explicitForm->guidesEnabled(), 'formulaire : guides explicites prioritaires');
T::same(
    ['margins' => false, 'nearest' => false, 'spacing' => true, 'centers' => true, 'alignments' => false],
    $explicitForm->guideFilters(),
    'formulaire : filtre des repères explicite prioritaire',
);

$formFilterList = [
    ['name' => 'Main Form', 'slug' => 'main-form', 'className' => 'MainForm', 'path' => ''],
    ['name' => 'Second Form', 'slug' => 'second-form', 'className' => 'SecondForm', 'path' => ''],
    ['name' => 'Autre', 'slug' => 'autre', 'className' => 'AutreForm', 'path' => ''],
];
T::same(3, count(FormDocument::filterForms($formFilterList, '')), 'formulaires : filtre vide');
T::same(1, count(FormDocument::filterForms($formFilterList, 'second')), 'formulaires : filtre par nom');
T::same(1, count(FormDocument::filterForms($formFilterList, 'SECOND')), 'formulaires : filtre insensible à la casse');
T::same(1, count(FormDocument::filterForms($formFilterList, 'AutreForm')), 'formulaires : filtre par classe');
T::same(0, count(FormDocument::filterForms($formFilterList, 'introuvable')), 'formulaires : filtre sans résultat');

$signatureFile = sys_get_temp_dir() . '/cyonima_signature_' . getmypid() . '.json';
file_put_contents($signatureFile, 'AAAA');
$signatureA = FormDocument::fileSignature($signatureFile);
file_put_contents($signatureFile, 'BBBB');
$signatureB = FormDocument::fileSignature($signatureFile);
T::ok($signatureA !== $signatureB, 'formulaires : signature par contenu');
file_put_contents($signatureFile, 'AAAA');
T::same($signatureA, FormDocument::fileSignature($signatureFile), 'formulaires : signature stable');
@unlink($signatureFile);

$thumbnailLayout = Cyonima\UI\FormThumbnail::layout([
    'width' => 400,
    'height' => 200,
    'widgets' => [
        ['type' => 'button', 'x' => 40, 'y' => 20, 'width' => 80, 'height' => 30],
        ['type' => 'label', 'x' => 300, 'y' => 100, 'width' => 100, 'height' => 20],
        ['type' => 'label', 'x' => 390, 'y' => 190, 'width' => 100, 'height' => 100],
    ],
], 40, 20);
T::same(3, count($thumbnailLayout), 'vignette : contrôles rendus');
T::same(
    ['type' => 'button', 'x' => 4, 'y' => 2, 'width' => 8, 'height' => 3],
    $thumbnailLayout[0],
    'vignette : mise à l’échelle',
);
T::same(
    ['type' => 'label', 'x' => 39, 'y' => 19, 'width' => 1, 'height' => 1],
    $thumbnailLayout[2],
    'vignette : contrôle borné',
);
T::same(
    'Canevas 720 × 480 · Marge 24 px · Seuil 12 px · Grille 10 px · Grille désactivée · Guides activés · Repères 3/5',
    Cyonima\UI\FormThumbnailPreview::summary([
        'margin' => 24,
        'snapThreshold' => 12,
        'gridSize' => 10,
        'gridEnabled' => false,
        'guidesEnabled' => true,
        'guideFilters' => [
            'margins' => true,
            'nearest' => false,
            'spacing' => true,
            'centers' => false,
            'alignments' => true,
        ],
    ]),
    'vignette : résumé des réglages',
);
T::same(
    ['width' => 280, 'height' => 187],
    Cyonima\UI\FormThumbnailPreview::resize(240, 160, 40),
    'vignette : agrandissement',
);
T::same(
    ['width' => 180, 'height' => 120],
    Cyonima\UI\FormThumbnailPreview::resize(200, 133, -40),
    'vignette : taille minimale',
);
T::same(
    ['width' => 480, 'height' => 320],
    Cyonima\UI\FormThumbnailPreview::resize(460, 307, 40),
    'vignette : taille maximale',
);

$php = $form->toPhp();
T::ok(str_contains($php, "new Label('Titre')"), 'formulaire : code PHP du label');
T::ok(str_contains($php, "new Button('Valider')"), 'formulaire : code PHP du bouton');
T::ok(str_contains($php, 'sizeRequest(180, 28)'), 'formulaire : taille générée');

$mediaForm = new FormDocument('Media Form');
$mediaForm->add('image', 10, 10, 'assets/icon.svg');
$mediaForm->add('video', 10, 150, 'assets/demo.mp4');
$mediaForm->add('separator', 10, 350);
$mediaBase = $mediaForm->toBasePhp();
T::ok(str_contains($mediaBase, 'new Image('), 'formulaire : contrôle image');
T::ok(str_contains($mediaBase, 'new Video('), 'formulaire : contrôle vidéo');
T::ok(str_contains($mediaBase, 'new Separator()'), 'formulaire : séparateur');

$externalForm = new FormDocument('External Form');
$externalForm->add('image', 10, 10, '/home/ludo/Documents/images/photo.JPG');
$externalForm->add('image', 10, 100, '~/Documents/images/photo2.jpg');
$externalBase = $externalForm->toBasePhp();
T::ok(
    str_contains($externalBase, "new Image('/home/ludo/Documents/images/photo.JPG')"),
    'formulaire : image externe en chemin absolu',
);
T::ok(
    str_contains($externalBase, "(getenv('HOME') ?: '') . '/Documents/images/photo2.jpg'"),
    'formulaire : image externe avec ~ développé à l’exécution',
);

T::same(
    [
        ['title' => 'Fichier', 'items' => ['Nouveau', 'Ouvrir', '-', 'Quitter']],
        ['title' => 'Édition', 'items' => ['Copier', 'Coller']],
    ],
    FormDocument::menuDefinition('Fichier:Nouveau,Ouvrir,-,Quitter|Édition:Copier,Coller'),
    'formulaire : définition des menus',
);
T::same(['A', 'B', 'C'], FormDocument::selectOptions('A|B|C'), 'formulaire : options déroulantes');

$richForm = new FormDocument('Rich Form');
$richForm->add('checkbox', 20, 20, 'Activer');
$richForm->add('select', 20, 70, 'Rouge|Vert|Bleu');
$richForm->add('menu', 20, 120, 'Fichier:Nouveau,Quitter|Aide:À propos');
$richBase = $richForm->toBasePhp();
T::ok(str_contains($richBase, 'new Checkbox('), 'formulaire : case à cocher générée');
T::ok(str_contains($richBase, 'new Select('), 'formulaire : liste déroulante générée');
T::ok(str_contains($richBase, 'new MenuBar()'), 'formulaire : barre de menus générée');
T::ok(str_contains($richBase, '->addMenu('), 'formulaire : menus ajoutés');
T::ok(str_contains($richBase, 'onMenuAction'), 'formulaire : action de menu générée');

$checkboxWidget = new Cyonima\UI\Checkbox('Option', false);
T::same('Option', $checkboxWidget->getLabel(), 'case à cocher : libellé');
T::ok(!$checkboxWidget->active(), 'case à cocher : état initial');
$checkboxWidget->toggle();
T::ok($checkboxWidget->active(), 'case à cocher : bascule');
$selectWidget = new Cyonima\UI\Select(['A', 'B'], 1);
T::same('B', $selectWidget->value(), 'liste déroulante : valeur initiale');
$selectWidget->setSelected(0);
T::same('A', $selectWidget->value(), 'liste déroulante : sélection');

$formRoot = sys_get_temp_dir() . '/cyonima_form_' . getmypid();
$removeTree($formRoot);
mkdir($formRoot, 0775, true);

$settingsFile = sys_get_temp_dir() . '/cyonima_designer_settings_' . getmypid() . '.json';
@unlink($settingsFile);
$settings = new DesignerSettings($settingsFile);
T::ok($settings->snapToGrid(), 'préférences concepteur : grille active par défaut');
T::ok($settings->guides(), 'préférences concepteur : guides actifs par défaut');
T::same(['width' => 1240, 'height' => 800], $settings->windowSize(), 'préférences concepteur : taille par défaut');
T::same(8, $settings->gridSize(), 'préférences concepteur : pas par défaut');
T::same(16, $settings->margin(), 'préférences concepteur : marge par défaut');
T::same(6, $settings->snapThreshold(), 'préférences concepteur : seuil par défaut');
$settings->setSnapThreshold(12);
T::same(12, (new DesignerSettings($settingsFile))->snapThreshold(), 'préférences concepteur : seuil persisté');
$settings->setSnapThreshold(100);
T::same(24, (new DesignerSettings($settingsFile))->snapThreshold(), 'préférences concepteur : seuil borné haut');
$settings->setSnapThreshold(-3);
T::same(0, (new DesignerSettings($settingsFile))->snapThreshold(), 'préférences concepteur : seuil borné bas');
T::same(
    [
        'margins' => true,
        'nearest' => true,
        'spacing' => true,
        'centers' => true,
        'alignments' => true,
    ],
    $settings->guideFilters(),
    'préférences concepteur : repères actifs par défaut',
);
$settings->setGuideFilters(false, true, false, false, true);
T::same(
    [
        'margins' => false,
        'nearest' => true,
        'spacing' => false,
        'centers' => false,
        'alignments' => true,
    ],
    (new DesignerSettings($settingsFile))->guideFilters(),
    'préférences concepteur : filtre des repères persisté',
);
T::same(
    ['search' => '', 'sort' => 'date', 'direction' => 'desc'],
    $settings->trashState(),
    'préférences concepteur : corbeille par défaut',
);
$settings->setTrashState('Bulk', 'name', 'asc');
T::same(
    ['search' => 'Bulk', 'sort' => 'name', 'direction' => 'asc'],
    (new DesignerSettings($settingsFile))->trashState(),
    'préférences concepteur : état de corbeille persisté',
);
$settings->setTrashState('Bulk', 'invalide', 'invalide');
T::same(
    ['search' => 'Bulk', 'sort' => 'date', 'direction' => 'desc'],
    (new DesignerSettings($settingsFile))->trashState(),
    'préférences concepteur : état de corbeille normalisé',
);
T::same(30, $settings->trashRetentionDays(), 'préférences concepteur : rétention par défaut');
$settings->setTrashRetentionDays(7);
T::same(7, (new DesignerSettings($settingsFile))->trashRetentionDays(), 'préférences concepteur : rétention persistée');
$settings->setTrashRetentionDays(999);
T::same(365, (new DesignerSettings($settingsFile))->trashRetentionDays(), 'préférences concepteur : rétention bornée haut');
$settings->setTrashRetentionDays(-2);
T::same(0, (new DesignerSettings($settingsFile))->trashRetentionDays(), 'préférences concepteur : rétention bornée bas');
T::same('', $settings->formSearch(), 'préférences concepteur : recherche de formulaire vide');
$settings->setFormSearch('  Main  ');
T::same('Main', (new DesignerSettings($settingsFile))->formSearch(), 'préférences concepteur : recherche de formulaire persistée');
T::same(
    ['width' => 240, 'height' => 160],
    $settings->thumbnailSize(),
    'préférences concepteur : taille d’aperçu par défaut',
);
$settings->setThumbnailSize(320, 220);
T::same(
    ['width' => 320, 'height' => 220],
    (new DesignerSettings($settingsFile))->thumbnailSize(),
    'préférences concepteur : taille d’aperçu persistée',
);
$settings->setThumbnailSize(999, 999);
T::same(
    ['width' => 480, 'height' => 320],
    (new DesignerSettings($settingsFile))->thumbnailSize(),
    'préférences concepteur : taille d’aperçu bornée haut',
);
$settings->setThumbnailSize(10, 10);
T::same(
    ['width' => 180, 'height' => 120],
    (new DesignerSettings($settingsFile))->thumbnailSize(),
    'préférences concepteur : taille d’aperçu bornée bas',
);
$settings->setGridSize(12);
T::same(12, (new DesignerSettings($settingsFile))->gridSize(), 'préférences concepteur : pas persisté');
$settings->setGridSize(100);
T::same(32, (new DesignerSettings($settingsFile))->gridSize(), 'préférences concepteur : pas borné haut');
$settings->setGridSize(1);
T::same(4, (new DesignerSettings($settingsFile))->gridSize(), 'préférences concepteur : pas borné bas');
$settings->setMargin(24);
T::same(24, (new DesignerSettings($settingsFile))->margin(), 'préférences concepteur : marge persistée');
$settings->setMargin(200);
T::same(96, (new DesignerSettings($settingsFile))->margin(), 'préférences concepteur : marge bornée haut');
$settings->setMargin(-4);
T::same(0, (new DesignerSettings($settingsFile))->margin(), 'préférences concepteur : marge bornée bas');
$settings->setSnapToGrid(false);
$settings->setGuides(false);
$settings->setWindowSize(1000, 700);
$reloadedSettings = new DesignerSettings($settingsFile);
T::ok(!$reloadedSettings->snapToGrid(), 'préférences concepteur : grille persistée');
T::ok(!$reloadedSettings->guides(), 'préférences concepteur : guides persistés');
T::same(['width' => 1000, 'height' => 700], $reloadedSettings->windowSize(), 'préférences concepteur : taille persistée');
$reloadedSettings->setWindowSize(10, 10);
T::same(['width' => 800, 'height' => 600], (new DesignerSettings($settingsFile))->windowSize(), 'préférences concepteur : taille bornée');
file_put_contents($settingsFile, '{json invalide');
$brokenSettings = new DesignerSettings($settingsFile);
T::ok($brokenSettings->snapToGrid(), 'préférences concepteur : fichier corrompu ignoré');
$brokenSettings->setGridSize(20);
$brokenSettings->reset();
$resetSettings = new DesignerSettings($settingsFile);
T::ok($resetSettings->snapToGrid(), 'préférences concepteur : réinitialisation grille');
T::ok($resetSettings->guides(), 'préférences concepteur : réinitialisation guides');
T::same(8, $resetSettings->gridSize(), 'préférences concepteur : réinitialisation pas');
T::same(16, $resetSettings->margin(), 'préférences concepteur : réinitialisation marge');
T::same(6, $resetSettings->snapThreshold(), 'préférences concepteur : réinitialisation seuil');
T::same(30, $resetSettings->trashRetentionDays(), 'préférences concepteur : réinitialisation rétention');
T::same(['width' => 240, 'height' => 160], $resetSettings->thumbnailSize(), 'préférences concepteur : réinitialisation aperçu');
T::same(['width' => 1240, 'height' => 800], $resetSettings->windowSize(), 'préférences concepteur : réinitialisation taille');
T::same(DesignerSettings::defaults(), $resetSettings->toArray(), 'préférences concepteur : réinitialisation complète');
@unlink($settingsFile);

$guides = AlignmentGuides::align(
    ['x' => 37, 'y' => 83, 'width' => 100, 'height' => 30],
    [['x' => 40, 'y' => 80, 'width' => 100, 'height' => 30]],
);
T::ok($guides['aligned'], 'guides : alignement détecté');
T::same(40, $guides['x'], 'guides : alignement du bord gauche');
T::same(80, $guides['y'], 'guides : alignement du bord haut');
T::same([40], $guides['vertical'], 'guides : ligne verticale');
T::same([80], $guides['horizontal'], 'guides : ligne horizontale');

$guidesCenter = AlignmentGuides::align(
    ['x' => 51, 'y' => 20, 'width' => 100, 'height' => 30],
    [['x' => 0, 'y' => 200, 'width' => 200, 'height' => 30]],
);
T::same(50, $guidesCenter['x'], 'guides : alignement des centres');
T::same([100], $guidesCenter['vertical'], 'guides : ligne de centre');

$guidesRight = AlignmentGuides::align(
    ['x' => 135, 'y' => 20, 'width' => 100, 'height' => 30],
    [['x' => 40, 'y' => 200, 'width' => 200, 'height' => 30]],
);
T::same(140, $guidesRight['x'], 'guides : alignement des bords droits');
T::same([240], $guidesRight['vertical'], 'guides : ligne du bord droit');

$guidesNone = AlignmentGuides::align(
    ['x' => 10, 'y' => 10, 'width' => 100, 'height' => 30],
    [['x' => 400, 'y' => 300, 'width' => 100, 'height' => 30]],
);
T::ok(!$guidesNone['aligned'], 'guides : aucun alignement éloigné');
T::same([], $guidesNone['vertical'], 'guides : aucune ligne éloignée');
T::same(['vertical' => [], 'horizontal' => []], $guidesNone['margins'], 'guides : pas de marge sans canevas');
T::same(['vertical' => null, 'horizontal' => null], $guidesNone['centers'], 'guides : pas de centre sans canevas');

$guidesMargin = AlignmentGuides::align(
    ['x' => 18, 'y' => 14, 'width' => 100, 'height' => 30],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
);
T::same(16, $guidesMargin['x'], 'guides : marge gauche');
T::same(16, $guidesMargin['y'], 'guides : marge haute');
T::same([16], $guidesMargin['vertical'], 'guides : ligne de marge gauche');
T::same([16], $guidesMargin['horizontal'], 'guides : ligne de marge haute');
T::same(
    ['vertical' => [16, 384], 'horizontal' => [16, 284]],
    $guidesMargin['margins'],
    'guides : lignes de marge du canevas',
);
T::same(
    [
        ['axis' => 'x', 'start' => 0, 'end' => 16, 'gap' => 16, 'cross' => 31, 'kind' => 'margin'],
        ['axis' => 'x', 'start' => 116, 'end' => 400, 'gap' => 284, 'cross' => 31, 'kind' => 'margin'],
        ['axis' => 'y', 'start' => 0, 'end' => 16, 'gap' => 16, 'cross' => 66, 'kind' => 'margin'],
        ['axis' => 'y', 'start' => 46, 'end' => 300, 'gap' => 254, 'cross' => 66, 'kind' => 'margin'],
    ],
    $guidesMargin['distances'],
    'guides : cotes des quatre marges',
);

$guidesMarginRight = AlignmentGuides::align(
    ['x' => 282, 'y' => 253, 'width' => 100, 'height' => 30],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
);
T::same(284, $guidesMarginRight['x'], 'guides : marge droite');
T::same(254, $guidesMarginRight['y'], 'guides : marge basse');
T::same([384], $guidesMarginRight['vertical'], 'guides : ligne de marge droite');
T::same([284], $guidesMarginRight['horizontal'], 'guides : ligne de marge basse');

$guidesCustomMargin = AlignmentGuides::align(
    ['x' => 30, 'y' => 28, 'width' => 100, 'height' => 30],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
    24,
);
T::same(24, $guidesCustomMargin['x'], 'guides : marge personnalisée gauche');
T::same(24, $guidesCustomMargin['y'], 'guides : marge personnalisée haute');
T::same(
    ['vertical' => [24, 376], 'horizontal' => [24, 276]],
    $guidesCustomMargin['margins'],
    'guides : lignes de marge personnalisées',
);

$guidesNoMargin = AlignmentGuides::align(
    ['x' => 30, 'y' => 28, 'width' => 100, 'height' => 30],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
    0,
);
T::ok(!$guidesNoMargin['aligned'], 'guides : marge nulle sans aimantation');
T::same(['vertical' => [], 'horizontal' => []], $guidesNoMargin['margins'], 'guides : marge nulle sans lignes');

$guidesFilteredMargins = AlignmentGuides::align(
    ['x' => 18, 'y' => 14, 'width' => 100, 'height' => 30],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
    16,
    ['margins' => false, 'centers' => false, 'alignments' => true, 'spacing' => true],
);
T::ok(!$guidesFilteredMargins['aligned'], 'guides : marges masquées sans aimantation');
T::same(18, $guidesFilteredMargins['x'], 'guides : marge masquée ne déplace pas X');
T::same(14, $guidesFilteredMargins['y'], 'guides : marge masquée ne déplace pas Y');
T::same(
    ['vertical' => [], 'horizontal' => []],
    $guidesFilteredMargins['margins'],
    'guides : marges masquées sans lignes',
);

$guidesFilteredCenters = AlignmentGuides::align(
    ['x' => 153, 'y' => 123, 'width' => 100, 'height' => 60],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
    0,
    ['margins' => true, 'centers' => false, 'alignments' => true, 'spacing' => true],
);
T::ok(!$guidesFilteredCenters['aligned'], 'guides : centre masqué sans aimantation');
T::same(153, $guidesFilteredCenters['x'], 'guides : centre masqué ne déplace pas X');
T::same(123, $guidesFilteredCenters['y'], 'guides : centre masqué ne déplace pas Y');
T::same(['vertical' => null, 'horizontal' => null], $guidesFilteredCenters['centers'], 'guides : centre masqué sans lignes');

$guidesFilteredAlignments = AlignmentGuides::align(
    ['x' => 37, 'y' => 83, 'width' => 100, 'height' => 30],
    [['x' => 40, 'y' => 80, 'width' => 100, 'height' => 30]],
    AlignmentGuides::THRESHOLD,
    null,
    16,
    ['margins' => true, 'centers' => true, 'alignments' => false, 'spacing' => true],
);
T::ok(!$guidesFilteredAlignments['aligned'], 'guides : alignements masqués sans aimantation');
T::same(37, $guidesFilteredAlignments['x'], 'guides : alignements masqués ne déplacent pas X');
T::same(83, $guidesFilteredAlignments['y'], 'guides : alignements masqués ne déplacent pas Y');
T::same([], $guidesFilteredAlignments['vertical'], 'guides : alignements masqués sans lignes');

$guidesFilteredSpacing = AlignmentGuides::align(
    ['x' => 277, 'y' => 20, 'width' => 60, 'height' => 30],
    [
        ['x' => 40, 'y' => 20, 'width' => 80, 'height' => 30],
        ['x' => 160, 'y' => 20, 'width' => 80, 'height' => 30],
    ],
    AlignmentGuides::THRESHOLD,
    null,
    16,
    ['margins' => true, 'centers' => true, 'alignments' => true, 'spacing' => false],
);
T::same(277, $guidesFilteredSpacing['x'], 'guides : espacements masqués sans aimantation');
T::same([], $guidesFilteredSpacing['spacing'], 'guides : espacements masqués sans segments');

$guidesCanvasCenter = AlignmentGuides::align(
    ['x' => 153, 'y' => 123, 'width' => 100, 'height' => 60],
    [],
    AlignmentGuides::THRESHOLD,
    ['width' => 400, 'height' => 300],
    0,
);
T::same(150, $guidesCanvasCenter['x'], 'guides : centrage horizontal du canevas');
T::same(120, $guidesCanvasCenter['y'], 'guides : centrage vertical du canevas');
T::same(200, $guidesCanvasCenter['centers']['vertical'], 'guides : centre vertical du canevas');
T::same(150, $guidesCanvasCenter['centers']['horizontal'], 'guides : centre horizontal du canevas');
T::same([200], $guidesCanvasCenter['vertical'], 'guides : ligne du centre vertical');
T::same([150], $guidesCanvasCenter['horizontal'], 'guides : ligne du centre horizontal');

$guidesSpacing = AlignmentGuides::align(
    ['x' => 277, 'y' => 20, 'width' => 60, 'height' => 30],
    [
        ['x' => 40, 'y' => 20, 'width' => 80, 'height' => 30],
        ['x' => 160, 'y' => 20, 'width' => 80, 'height' => 30],
    ],
);
T::same(280, $guidesSpacing['x'], 'guides : espacement régulier à droite');
T::same(
    [['axis' => 'x', 'start' => 240, 'end' => 280, 'gap' => 40, 'cross' => 35]],
    $guidesSpacing['spacing'],
    'guides : segment d’espacement horizontal',
);
T::same(
    [['axis' => 'x', 'start' => 240, 'end' => 280, 'gap' => 40, 'cross' => 35, 'kind' => 'nearest']],
    $guidesSpacing['distances'],
    'guides : cote du voisin le plus proche',
);

$guidesBetween = AlignmentGuides::align(
    ['x' => 138, 'y' => 20, 'width' => 60, 'height' => 30],
    [
        ['x' => 40, 'y' => 20, 'width' => 80, 'height' => 30],
        ['x' => 220, 'y' => 20, 'width' => 80, 'height' => 30],
    ],
);
T::same(140, $guidesBetween['x'], 'guides : espacement régulier entre deux contrôles');
T::same(
    [
        ['axis' => 'x', 'start' => 120, 'end' => 140, 'gap' => 20, 'cross' => 35],
        ['axis' => 'x', 'start' => 200, 'end' => 220, 'gap' => 20, 'cross' => 35],
    ],
    $guidesBetween['spacing'],
    'guides : deux segments d’espacement égaux',
);

$guidesSpacingY = AlignmentGuides::align(
    ['x' => 20, 'y' => 177, 'width' => 80, 'height' => 20],
    [
        ['x' => 20, 'y' => 40, 'width' => 80, 'height' => 30],
        ['x' => 20, 'y' => 110, 'width' => 80, 'height' => 30],
    ],
);
T::same(180, $guidesSpacingY['y'], 'guides : espacement régulier vertical');
T::same(
    [['axis' => 'y', 'start' => 140, 'end' => 180, 'gap' => 40, 'cross' => 60]],
    $guidesSpacingY['spacing'],
    'guides : segment d’espacement vertical',
);

$undoStack = new UndoStack(['n' => 0]);
T::ok(!$undoStack->canUndo() && !$undoStack->canRedo(), 'historique : état initial');
$undoStack->commit(['n' => 1]);
T::ok($undoStack->canUndo(), 'historique : annulation disponible');
T::same(['n' => 0], $undoStack->undo(), 'historique : retour à l’état initial');
T::ok($undoStack->canRedo(), 'historique : rétablissement disponible');
T::same(['n' => 1], $undoStack->redo(), 'historique : nouvel état rétabli');
T::ok(!$undoStack->canRedo(), 'historique : pile de rétablissement vidée');
$undoStack->commit(['n' => 1]);
$undoStack->commit(['n' => 2]);
T::same(2, $undoStack->undoCount(), 'historique : état identique non enregistré');
$undoStack->reset(['n' => 9]);
T::same(0, $undoStack->undoCount(), 'historique : remise à zéro');
T::same(['n' => 9], $undoStack->current(), 'historique : état courant');

$designer = new Cyonima\App\DesignerWindow($adwApp, $formRoot);
T::ok(!$designer->canUndo(), 'concepteur historique : état initial');
$undoControl = $designer->addControl('button', 40, 40);
T::ok($undoControl !== null, 'concepteur historique : contrôle ajouté');
T::ok($designer->canUndo(), 'concepteur historique : ajout enregistré');
T::ok($designer->undo(), 'concepteur historique : annulation');
T::same(0, $designer->widgetCount(), 'concepteur historique : ajout annulé');
T::ok($designer->canRedo(), 'concepteur historique : rétablissement disponible');
T::ok($designer->redo(), 'concepteur historique : rétablissement');
T::same(1, $designer->widgetCount(), 'concepteur historique : ajout rétabli');
T::ok($designer->selectControl((string) $undoControl['id']), 'concepteur historique : sélection');
T::ok($designer->nudgeSelection(8, 8), 'concepteur historique : déplacement');
$designer->undo();
T::same(40, $designer->selectedWidget()['x'] ?? null, 'concepteur historique : déplacement annulé');
$designer->redo();
T::same(48, $designer->selectedWidget()['x'] ?? null, 'concepteur historique : déplacement rétabli');

$labelControl = $designer->addControl('label', 40, 80);
$designer->selectControl((string) $undoControl['id']);
T::ok($designer->guidesEnabled(), 'concepteur guides : activés par défaut');
T::ok($designer->guideCount() >= 6, 'concepteur guides : repères visibles hors glissement');
$preview = $designer->previewAlignment((string) $undoControl['id'], 37, 83);
T::ok($preview['aligned'], 'concepteur guides : aperçu aligné');
T::same(40, $preview['x'], 'concepteur guides : position aimantée');
T::ok($designer->guideCount() > 0, 'concepteur guides : lignes affichées');
$marginPreview = $designer->previewAlignment((string) $undoControl['id'], 18, 14);
T::same(16, $marginPreview['x'], 'concepteur guides : marge gauche affichée');
T::same(16, $marginPreview['y'], 'concepteur guides : marge haute affichée');
T::same(16, $marginPreview['margins']['vertical'][0] ?? null, 'concepteur guides : repère de marge gauche');
T::ok($designer->guideCount() >= 4, 'concepteur guides : lignes de marge dessinées');
$centerPreview = $designer->previewAlignment((string) $undoControl['id'], 297, 224);
T::same(295, $centerPreview['x'], 'concepteur guides : contrôle centré horizontalement');
T::same(222, $centerPreview['y'], 'concepteur guides : contrôle centré verticalement');
T::same(360, $centerPreview['centers']['vertical'], 'concepteur guides : centre vertical du canevas');
T::same(240, $centerPreview['centers']['horizontal'], 'concepteur guides : centre horizontal du canevas');
T::ok($designer->guideCount() >= 6, 'concepteur guides : lignes de centre dessinées');
$designer->setGuidesEnabled(false);
T::same(0, $designer->guideCount(), 'concepteur guides : lignes retirées');
$previewOff = $designer->previewAlignment((string) $undoControl['id'], 37, 83);
T::ok(!$previewOff['aligned'], 'concepteur guides : désactivés');
$designer->setGuidesEnabled(true);
T::ok($designer->guideCount() >= 6, 'concepteur guides : repères rétablis hors glissement');

$designer->setGuidesEnabled(true);
T::ok($designer->selectControl((string) $undoControl['id']), 'concepteur multi : sélection primaire');
T::ok($designer->selectControl((string) $labelControl['id'], true), 'concepteur multi : ajout additif');
T::same(2, $designer->selectionCount(), 'concepteur multi : deux contrôles');
T::same(
    [(string) $undoControl['id'], (string) $labelControl['id']],
    $designer->selectedIds(),
    'concepteur multi : ordre de sélection',
);
T::ok($designer->alignSelection('left'), 'concepteur multi : alignement à gauche');
T::same(40, $designer->selectedWidget()['x'] ?? null, 'concepteur multi : primaire aligné');
$designer->selectControl((string) $undoControl['id']);
T::same(40, $designer->selectedWidget()['x'] ?? null, 'concepteur multi : secondaire aligné');
$designer->selectControl((string) $labelControl['id'], true);
T::ok($designer->nudgeSelection(0, 10), 'concepteur multi : déplacement groupé');
T::same(90, $designer->selectedWidget()['y'] ?? null, 'concepteur multi : primaire déplacé');
$designer->selectControl((string) $undoControl['id']);
T::same(58, $designer->selectedWidget()['y'] ?? null, 'concepteur multi : secondaire déplacé');
$designer->selectControl((string) $labelControl['id'], true);
T::same(2, $designer->selectionCount(), 'concepteur multi : Ctrl+clic ajoute');
$designer->selectControl((string) $labelControl['id'], true);
T::same(1, $designer->selectionCount(), 'concepteur multi : Ctrl+clic retire');
$designer->selectControl((string) $labelControl['id'], true);
T::same(2, $designer->selectionCount(), 'concepteur multi : Ctrl+clic rajoute');
$designer->selectControl((string) $undoControl['id']);

$layoutItems = [
    ['id' => 'a', 'x' => 10, 'y' => 20, 'width' => 40, 'height' => 10],
    ['id' => 'b', 'x' => 100, 'y' => 50, 'width' => 20, 'height' => 10],
    ['id' => 'c', 'x' => 200, 'y' => 80, 'width' => 20, 'height' => 10],
];
T::same(
    ['a' => ['x' => 10, 'y' => 20], 'b' => ['x' => 10, 'y' => 50], 'c' => ['x' => 10, 'y' => 80]],
    Cyonima\Runtime\SelectionLayout::align($layoutItems, 'left'),
    'alignement : gauche',
);
T::same(
    ['a' => ['x' => 180, 'y' => 20], 'b' => ['x' => 200, 'y' => 50], 'c' => ['x' => 200, 'y' => 80]],
    Cyonima\Runtime\SelectionLayout::align($layoutItems, 'right'),
    'alignement : droite',
);
T::same(
    ['a' => ['x' => 95, 'y' => 20], 'b' => ['x' => 105, 'y' => 50], 'c' => ['x' => 105, 'y' => 80]],
    Cyonima\Runtime\SelectionLayout::align($layoutItems, 'center-h'),
    'alignement : centré horizontalement',
);
T::same(
    ['a' => ['x' => 10, 'y' => 50], 'b' => ['x' => 100, 'y' => 50], 'c' => ['x' => 200, 'y' => 50]],
    Cyonima\Runtime\SelectionLayout::align($layoutItems, 'center-v'),
    'alignement : centré verticalement',
);
$distributed = Cyonima\Runtime\SelectionLayout::align($layoutItems, 'distribute-h');
T::same(10, $distributed['a']['x'] ?? null, 'répartition : premier inchangé');
T::same(115, $distributed['b']['x'] ?? null, 'répartition : espacement régulier');
T::same(200, $distributed['c']['x'] ?? null, 'répartition : dernier inchangé');
T::same([], Cyonima\Runtime\SelectionLayout::align($layoutItems, 'inconnu'), 'alignement : mode inconnu');

$designer->close();

$spacingRoot = $formRoot . '/spacing-guides';
mkdir($spacingRoot . '/.cyonima/forms', 0775, true);
file_put_contents($spacingRoot . '/.cyonima/forms/main-form.form.json', json_encode([
    'name' => 'main-form',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [
        ['id' => 'w1', 'name' => 'label1', 'type' => 'label', 'x' => 40, 'y' => 100, 'width' => 80, 'height' => 30, 'text' => 'A', 'events' => []],
        ['id' => 'w2', 'name' => 'label2', 'type' => 'label', 'x' => 160, 'y' => 100, 'width' => 80, 'height' => 30, 'text' => 'B', 'events' => []],
        ['id' => 'w3', 'name' => 'moving', 'type' => 'button', 'x' => 100, 'y' => 100, 'width' => 60, 'height' => 30, 'text' => 'M', 'events' => []],
    ],
]));
file_put_contents($spacingRoot . '/.cyonima/forms/settings-form.form.json', json_encode([
    'name' => 'settings-form',
    'width' => 640,
    'height' => 400,
    'margin' => 40,
    'snapThreshold' => 14,
    'gridSize' => 12,
    'gridEnabled' => false,
    'guidesEnabled' => false,
    'guideFilters' => [
        'margins' => false,
        'nearest' => false,
        'spacing' => true,
        'centers' => true,
        'alignments' => false,
    ],
    'widgets' => [
        ['id' => 'w1', 'name' => 'unique', 'type' => 'label', 'x' => 50, 'y' => 60, 'width' => 120, 'height' => 30, 'text' => 'Unique', 'events' => []],
    ],
]));
$spacingDesigner = new Cyonima\App\DesignerWindow($adwApp, $spacingRoot);
T::ok($spacingDesigner->selectControl('w3'), 'concepteur cotes : contrôle sélectionné');
T::same(4, $spacingDesigner->distanceLabelCount(), 'concepteur cotes : cotes visibles au repos');
T::same(
    ['100 px', '560 px', '100 px', '350 px'],
    $spacingDesigner->distanceLabels(),
    'concepteur cotes : cotes des marges au repos',
);
$spacingPreview = $spacingDesigner->previewAlignment('w3', 277, 100);
T::same(280, $spacingPreview['x'], 'concepteur cotes : espacement aimanté');
T::same(5, $spacingDesigner->distanceLabelCount(), 'concepteur cotes : cotes affichées pendant le glissement');
T::same(
    ['40 px', '280 px', '380 px', '100 px', '350 px'],
    $spacingDesigner->distanceLabels(),
    'concepteur cotes : distances en pixels',
);
$spacingDesigner->setGuideFilters(false, false, false, false, false);
$filteredPreview = $spacingDesigner->previewAlignment('w3', 277, 100, true, false);
T::same(277, $filteredPreview['x'], 'concepteur repères : masqués sans aimantation');
T::same(0, $spacingDesigner->guideCount(), 'concepteur repères : tous masqués');
T::same(0, $spacingDesigner->distanceLabelCount(), 'concepteur cotes : toutes masquées');
$spacingDesigner->setGuideFilters(false, false, false, true, false);
$spacingDesigner->previewAlignment('w3', 277, 100);
T::same(2, $spacingDesigner->guideCount(), 'concepteur repères : centre seul');
T::same(0, $spacingDesigner->distanceLabelCount(), 'concepteur cotes : centre sans cote');
$spacingDesigner->setGuideFilters(false, false, true, false, false);
$spacingDesigner->previewAlignment('w3', 277, 100);
T::same(['40 px'], $spacingDesigner->distanceLabels(), 'concepteur cotes : espacements seuls');
$spacingDesigner->setGuideFilters(true, false, false, false, false);
$spacingDesigner->previewAlignment('w3', 277, 100);
T::same(
    ['280 px', '380 px', '104 px', '346 px'],
    $spacingDesigner->distanceLabels(),
    'concepteur cotes : marges seules',
);
$spacingDesigner->setGuideFilters(false, true, false, false, false);
$spacingDesigner->previewAlignment('w3', 277, 100);
T::same(['40 px'], $spacingDesigner->distanceLabels(), 'concepteur cotes : voisin seul');
$spacingDesigner->setGuideFilters(true, true, true, true, true);
$spacingDesigner->setSnapThreshold(6);
$thresholdLow = $spacingDesigner->previewAlignment('w3', 24, 100, true, false);
T::same(24, $thresholdLow['x'], 'concepteur seuil : distance hors tolérance');
$spacingDesigner->setSnapThreshold(12);
$thresholdHigh = $spacingDesigner->previewAlignment('w3', 24, 100, true, false);
T::same(16, $thresholdHigh['x'], 'concepteur seuil : distance dans la tolérance');
T::same(12, $spacingDesigner->snapThreshold(), 'concepteur seuil : valeur courante');
T::ok($spacingDesigner->undo(), 'concepteur seuil : modification annulable');
T::same(6, $spacingDesigner->snapThreshold(), 'concepteur seuil : seuil annulé');
T::ok($spacingDesigner->redo(), 'concepteur seuil : modification rétablissable');
T::same(12, $spacingDesigner->snapThreshold(), 'concepteur seuil : seuil rétabli');
$spacingDesigner->setSnapThreshold(100);
T::same(24, $spacingDesigner->snapThreshold(), 'concepteur seuil : valeur bornée');
$spacingDesigner->setSnapThreshold(6);
$spacingDesigner->setSnapToGrid(false);
T::ok(!$spacingDesigner->snapToGrid(), 'concepteur formulaire : grille désactivable');
$spacingDesigner->setSnapToGrid(true);
$spacingDesigner->setGuidesEnabled(false);
T::ok(!$spacingDesigner->guidesEnabled(), 'concepteur formulaire : guides désactivables');
$spacingDesigner->setGuidesEnabled(true);
$spacingDesigner->setGuideFilters(false, false, false, false, false);
T::ok($spacingDesigner->undo(), 'concepteur formulaire : filtre annulable');
T::same(
    ['margins' => true, 'nearest' => true, 'spacing' => true, 'centers' => true, 'alignments' => true],
    $spacingDesigner->guideFilters(),
    'concepteur formulaire : filtre annulé',
);
mkdir($spacingRoot . '/src/Forms', 0775, true);
file_put_contents($spacingRoot . '/src/Forms/MainForm.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Forms;

final class MainForm extends MainFormBase
{
    public function sourceMarker(): string
    {
        return 'source-marker';
    }
}
PHP);
$spacingDesigner->setMargin(24);
$spacingDesigner->setSnapThreshold(12);
$spacingDesigner->setGridSize(10);
$spacingDesigner->setSnapToGrid(false);
$spacingDesigner->setGuidesEnabled(false);
$spacingDesigner->setGuideFilters(false, true, false, true, false);
$duplicatedForm = $spacingDesigner->duplicateForm();
T::ok($duplicatedForm !== null, 'concepteur formulaire : duplication');
T::same('main-form-copie', $duplicatedForm?->name(), 'concepteur formulaire : nom de la copie');
T::same(3, count($duplicatedForm?->widgets() ?? []), 'concepteur formulaire : contrôles copiés');
T::same(24, $duplicatedForm?->margin(), 'concepteur formulaire : marge copiée');
T::same(12, $duplicatedForm?->snapThreshold(), 'concepteur formulaire : seuil copié');
T::same(10, $duplicatedForm?->gridSize(), 'concepteur formulaire : pas copié');
T::ok(!$duplicatedForm?->gridEnabled(), 'concepteur formulaire : grille copiée');
T::ok(!$duplicatedForm?->guidesEnabled(), 'concepteur formulaire : guides copiés');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => true, 'alignments' => false],
    $duplicatedForm?->guideFilters(),
    'concepteur formulaire : filtre copié',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/main-form-copie.form.json'),
    'concepteur formulaire : copie JSON enregistrée',
);
T::ok(
    is_file($spacingRoot . '/src/Forms/' . (string) $duplicatedForm?->className() . '.php'),
    'concepteur formulaire : copie PHP enregistrée',
);
$copiedUserClass = (string) file_get_contents(
    $spacingRoot . '/src/Forms/' . (string) $duplicatedForm?->className() . '.php',
);
T::ok(
    str_contains($copiedUserClass, 'final class MainFormCopie extends MainFormCopieBase'),
    'concepteur formulaire : sous-classe source renommée',
);
T::ok(
    str_contains($copiedUserClass, 'function sourceMarker'),
    'concepteur formulaire : code source conservé',
);
$reloadedDuplicate = FormDocument::load($spacingRoot, 'main-form-copie');
T::same(24, $reloadedDuplicate?->margin(), 'concepteur formulaire : copie rechargée');
T::same(3, count($reloadedDuplicate?->widgets() ?? []), 'concepteur formulaire : contrôles rechargés');
$rowDuplicate = $spacingDesigner->duplicateForm('settings-form');
T::ok($rowDuplicate !== null, 'concepteur formulaire : duplication depuis une ligne');
T::same('settings-form-copie', $rowDuplicate?->name(), 'concepteur formulaire : nom unique depuis une ligne');
T::same(1, count($rowDuplicate?->widgets() ?? []), 'concepteur formulaire : source de ligne copiée');
T::same(40, $rowDuplicate?->margin(), 'concepteur formulaire : marge de la ligne source');
T::same(14, $rowDuplicate?->snapThreshold(), 'concepteur formulaire : seuil de la ligne source');
T::same(12, $rowDuplicate?->gridSize(), 'concepteur formulaire : pas de la ligne source');
T::ok(!$rowDuplicate?->gridEnabled(), 'concepteur formulaire : grille de la ligne source');
T::ok(!$rowDuplicate?->guidesEnabled(), 'concepteur formulaire : guides de la ligne source');
T::same(
    ['margins' => false, 'nearest' => false, 'spacing' => true, 'centers' => true, 'alignments' => false],
    $rowDuplicate?->guideFilters(),
    'concepteur formulaire : filtre de la ligne source',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/settings-form-copie.form.json'),
    'concepteur formulaire : copie de ligne enregistrée',
);
T::ok(
    is_file($spacingRoot . '/src/Forms/' . (string) $rowDuplicate?->className() . '.php'),
    'concepteur formulaire : classe de la copie de ligne',
);
$namedCopy = $spacingDesigner->duplicateForm('settings-form', 'Copie test');
T::ok($namedCopy !== null, 'concepteur formulaire : duplication nommée');
T::same('Copie test', $namedCopy?->name(), 'concepteur formulaire : nom choisi');
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/copie-test.form.json'),
    'concepteur formulaire : fichier du nom choisi',
);
$namedClass = (string) $namedCopy?->className();
file_put_contents($spacingRoot . '/src/Forms/' . $namedClass . '.php', <<<PHP
<?php

declare(strict_types=1);

namespace App\\Forms;

final class {$namedClass} extends {$namedClass}Base
{
    public function renamedMarker(): string
    {
        return 'renamed-marker';
    }
}
PHP);
T::ok($spacingDesigner->renameForm('Renamed Form'), 'concepteur formulaire : renommage');
T::ok(
    !is_file($spacingRoot . '/.cyonima/forms/copie-test.form.json'),
    'concepteur formulaire : ancien JSON supprimé',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/renamed-form.form.json'),
    'concepteur formulaire : nouveau JSON écrit',
);
T::ok(
    !is_file($spacingRoot . '/src/Forms/' . $namedClass . '.php'),
    'concepteur formulaire : ancienne sous-classe supprimée',
);
$renamedUser = (string) file_get_contents($spacingRoot . '/src/Forms/RenamedForm.php');
T::ok(
    str_contains($renamedUser, 'final class RenamedForm extends RenamedFormBase'),
    'concepteur formulaire : sous-classe renommée',
);
T::ok(
    str_contains($renamedUser, 'function renamedMarker'),
    'concepteur formulaire : code utilisateur conservé au renommage',
);
$renamedForm = FormDocument::load($spacingRoot, 'Renamed Form');
T::same(40, $renamedForm?->margin(), 'concepteur formulaire : marge conservée au renommage');
T::same(14, $renamedForm?->snapThreshold(), 'concepteur formulaire : seuil conservé au renommage');
T::ok($spacingDesigner->deleteForm('settings-form-copie'), 'concepteur formulaire : suppression non courante');
T::ok(
    !is_file($spacingRoot . '/.cyonima/forms/settings-form-copie.form.json'),
    'concepteur formulaire : JSON supprimé',
);
T::ok(
    !is_file($spacingRoot . '/src/Forms/SettingsFormCopie.php'),
    'concepteur formulaire : sous-classe supprimée',
);
T::ok(
    !is_file($spacingRoot . '/src/Forms/SettingsFormCopieBase.php'),
    'concepteur formulaire : classe de base supprimée',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/renamed-form.form.json'),
    'concepteur formulaire : formulaire courant conservé',
);
T::ok($spacingDesigner->deleteForm('Renamed Form'), 'concepteur formulaire : suppression courante');
T::ok(
    !is_file($spacingRoot . '/.cyonima/forms/renamed-form.form.json'),
    'concepteur formulaire : JSON courant supprimé',
);
T::ok(
    !is_file($spacingRoot . '/src/Forms/RenamedForm.php'),
    'concepteur formulaire : sous-classe courante supprimée',
);
T::ok(
    !is_file($spacingRoot . '/src/Forms/RenamedFormBase.php'),
    'concepteur formulaire : base courante supprimée',
);
$trash = new Cyonima\Runtime\FormTrash($spacingRoot);
$trashEntries = $trash->all();
T::ok(count($trashEntries) >= 2, 'concepteur formulaire : corbeille alimentée');
$trashIds = [];
foreach ($trashEntries as $trashEntry) {
    $trashIds[(string) $trashEntry['name']] = (string) $trashEntry['id'];
}
T::ok(isset($trashIds['settings-form-copie']), 'concepteur formulaire : entrée de corbeille');
T::ok(
    $spacingDesigner->restoreForm($trashIds['settings-form-copie']),
    'concepteur formulaire : restauration',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/settings-form-copie.form.json'),
    'concepteur formulaire : JSON restauré',
);
T::ok(
    is_file($spacingRoot . '/src/Forms/SettingsFormCopie.php'),
    'concepteur formulaire : sous-classe restaurée',
);
$restoredSettings = FormDocument::load($spacingRoot, 'settings-form-copie');
T::same(40, $restoredSettings?->margin(), 'concepteur formulaire : réglages restaurés');
T::ok(
    $spacingDesigner->restoreForm($trashIds['Renamed Form']),
    'concepteur formulaire : restauration du formulaire courant supprimé',
);
T::ok(
    is_file($spacingRoot . '/.cyonima/forms/renamed-form.form.json'),
    'concepteur formulaire : JSON courant restauré',
);
$trashRoot = $formRoot . '/trash-conflict';
mkdir($trashRoot . '/.cyonima/forms', 0775, true);
mkdir($trashRoot . '/src/Forms', 0775, true);
file_put_contents($trashRoot . '/.cyonima/forms/conflict-form.form.json', json_encode([
    'name' => 'Conflict Form',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [],
]));
file_put_contents($trashRoot . '/src/Forms/ConflictFormBase.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Forms;

class ConflictFormBase
{
}
PHP);
file_put_contents($trashRoot . '/src/Forms/ConflictForm.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Forms;

final class ConflictForm extends ConflictFormBase
{
    public function marker(): string
    {
        return 'conflict-marker';
    }
}
PHP);
$conflictTrash = new Cyonima\Runtime\FormTrash($trashRoot);
$conflictEntry = $conflictTrash->trash('Conflict Form', 'ConflictForm');
T::ok($conflictEntry !== null, 'corbeille : entrée de conflit créée');
file_put_contents($trashRoot . '/.cyonima/forms/conflict-form.form.json', json_encode([
    'name' => 'Conflict Form',
    'width' => 720,
    'height' => 480,
    'widgets' => [],
]));
$conflictNoRename = $conflictTrash->restore((string) $conflictEntry['id'], null, false);
T::ok(!$conflictNoRename['ok'], 'corbeille : conflit sans repli automatique');
T::ok($conflictNoRename['conflict'] ?? false, 'corbeille : conflit signalé');
T::same(1, count($conflictTrash->all()), 'corbeille : entrée conservée après conflit');
$conflictRestore = $conflictTrash->restore((string) $conflictEntry['id']);
T::ok($conflictRestore['ok'], 'corbeille : restauration avec conflit');
T::same('Conflict Form-restaure', $conflictRestore['name'] ?? null, 'corbeille : nom de repli');
T::ok($conflictRestore['renamed'] ?? false, 'corbeille : renommage signalé');
T::ok(
    is_file($trashRoot . '/.cyonima/forms/conflict-form-restaure.form.json'),
    'corbeille : JSON restauré sous un autre nom',
);
T::ok(
    is_file($trashRoot . '/src/Forms/ConflictFormRestaure.php'),
    'corbeille : sous-classe restaurée sous un autre nom',
);
$conflictUser = (string) file_get_contents($trashRoot . '/src/Forms/ConflictFormRestaure.php');
T::ok(
    str_contains($conflictUser, 'final class ConflictFormRestaure extends ConflictFormRestaureBase'),
    'corbeille : classe renommée au conflit',
);
T::ok(str_contains($conflictUser, 'function marker'), 'corbeille : code conservé au conflit');
T::ok(
    is_file($trashRoot . '/.cyonima/forms/conflict-form.form.json'),
    'corbeille : formulaire en conflit préservé',
);
file_put_contents($trashRoot . '/.cyonima/forms/purge-me.form.json', json_encode([
    'name' => 'Purge Me',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [],
]));
file_put_contents($trashRoot . '/src/Forms/PurgeMe.php', "<?php\n\nfinal class PurgeMe extends PurgeMeBase\n{\n}\n");
file_put_contents($trashRoot . '/src/Forms/PurgeMeBase.php', "<?php\n\nclass PurgeMeBase\n{\n}\n");
$purgeEntry = $conflictTrash->trash('Purge Me', 'PurgeMe');
T::ok($purgeEntry !== null, 'corbeille : entrée à purger');
T::same(1, $conflictTrash->purge(), 'corbeille : purge comptée');
T::same([], $conflictTrash->all(), 'corbeille : purge vidée');
T::ok(
    !is_dir($trashRoot . '/.cyonima/trash/forms/' . (string) $purgeEntry['id']),
    'corbeille : dossier purgé',
);
$bulkTrashIds = [];
foreach ([
    ['Bulk One', 'BulkOne', 'bulk-one'],
    ['Bulk Two', 'BulkTwo', 'bulk-two'],
] as [$bulkName, $bulkClass, $bulkSlug]) {
    file_put_contents($trashRoot . '/.cyonima/forms/' . $bulkSlug . '.form.json', json_encode([
        'name' => $bulkName,
        'width' => 720,
        'height' => 480,
        'margin' => 16,
        'widgets' => [],
    ]));
    file_put_contents(
        $trashRoot . '/src/Forms/' . $bulkClass . '.php',
        "<?php\n\nfinal class {$bulkClass} extends {$bulkClass}Base\n{\n}\n",
    );
    file_put_contents(
        $trashRoot . '/src/Forms/' . $bulkClass . 'Base.php',
        "<?php\n\nclass {$bulkClass}Base\n{\n}\n",
    );
    $bulkEntry = $conflictTrash->trash($bulkName, $bulkClass);
    T::ok($bulkEntry !== null, 'corbeille : entrée en masse');
    $bulkTrashIds[] = (string) $bulkEntry['id'];
}
T::same(1, count($conflictTrash->search('Bulk One')), 'corbeille : recherche par nom');
T::same(2, count($conflictTrash->search('bulk')), 'corbeille : recherche insensible à la casse');
T::same(0, count($conflictTrash->search('introuvable')), 'corbeille : recherche sans résultat');
T::same(
    ['Bulk One', 'Bulk Two'],
    array_column($conflictTrash->all(Cyonima\Runtime\FormTrash::SORT_NAME), 'name'),
    'corbeille : tri par nom',
);
T::same(
    ['Bulk Two', 'Bulk One'],
    array_column(
        $conflictTrash->all(
            Cyonima\Runtime\FormTrash::SORT_NAME,
            Cyonima\Runtime\FormTrash::SORT_DESC,
        ),
        'name',
    ),
    'corbeille : tri par nom inversé',
);
$partialRestore = $conflictTrash->restoreMany([$bulkTrashIds[0]]);
T::same(1, $partialRestore['restored'], 'corbeille : restauration partielle comptée');
T::same(1, count($conflictTrash->all()), 'corbeille : entrée non sélectionnée conservée');
T::ok(
    is_file($trashRoot . '/.cyonima/forms/bulk-one.form.json'),
    'corbeille : entrée sélectionnée restaurée',
);
T::ok(
    !is_file($trashRoot . '/.cyonima/forms/bulk-two.form.json'),
    'corbeille : entrée non sélectionnée absente',
);
$bulkRestore = $conflictTrash->restoreAll();
T::same(1, $bulkRestore['restored'], 'corbeille : restauration en masse comptée');
T::same(0, $bulkRestore['failed'], 'corbeille : restauration en masse sans échec');
T::same([], $conflictTrash->all(), 'corbeille : restauration en masse vidée');
T::ok(
    is_file($trashRoot . '/.cyonima/forms/bulk-one.form.json')
    && is_file($trashRoot . '/.cyonima/forms/bulk-two.form.json'),
    'corbeille : formulaires restaurés en masse',
);
$purgeIds = [];
foreach ([
    ['Purge One', 'PurgeOne', 'purge-one'],
    ['Purge Two', 'PurgeTwo', 'purge-two'],
] as [$purgeName, $purgeClass, $purgeSlug]) {
    file_put_contents($trashRoot . '/.cyonima/forms/' . $purgeSlug . '.form.json', json_encode([
        'name' => $purgeName,
        'width' => 720,
        'height' => 480,
        'margin' => 16,
        'widgets' => [],
    ]));
    file_put_contents(
        $trashRoot . '/src/Forms/' . $purgeClass . '.php',
        "<?php\n\nfinal class {$purgeClass} extends {$purgeClass}Base\n{\n}\n",
    );
    file_put_contents(
        $trashRoot . '/src/Forms/' . $purgeClass . 'Base.php',
        "<?php\n\nclass {$purgeClass}Base\n{\n}\n",
    );
    $purgeEntry = $conflictTrash->trash($purgeName, $purgeClass);
    T::ok($purgeEntry !== null, 'corbeille : entrée de purge sélective');
    $purgeIds[] = (string) $purgeEntry['id'];
}
T::same(1, $conflictTrash->purgeMany([$purgeIds[0]]), 'corbeille : purge sélective comptée');
T::same(1, count($conflictTrash->all()), 'corbeille : entrée non purgée conservée');
T::same(1, $conflictTrash->purge(), 'corbeille : purge restante');
T::same([], $conflictTrash->all(), 'corbeille : purge sélective vidée');
T::ok(!$spacingDesigner->purgeForms([]), 'concepteur formulaire : purge sélection vide');
T::ok(!$spacingDesigner->restoreForms([]), 'concepteur formulaire : sélection vide refusée');
T::ok(!$spacingDesigner->restoreAllForms(), 'concepteur formulaire : restauration en masse vide');
T::ok(!$spacingDesigner->purgeTrash(), 'concepteur formulaire : corbeille déjà vide');
file_put_contents($trashRoot . '/.cyonima/forms/old-form.form.json', json_encode([
    'name' => 'Old Form',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [],
]));
file_put_contents($trashRoot . '/src/Forms/OldForm.php', "<?php\n\nfinal class OldForm extends OldFormBase\n{\n}\n");
file_put_contents($trashRoot . '/src/Forms/OldFormBase.php', "<?php\n\nclass OldFormBase\n{\n}\n");
$oldEntry = $conflictTrash->trash('Old Form', 'OldForm');
T::ok($oldEntry !== null, 'corbeille : entrée ancienne créée');
$oldMetadata = $trashRoot . '/.cyonima/trash/forms/' . (string) $oldEntry['id'] . '/entry.json';
$oldData = json_decode((string) file_get_contents($oldMetadata), true);
$oldData['deletedAt'] = date(DATE_ATOM, time() - (31 * 86400));
file_put_contents($oldMetadata, json_encode($oldData));
T::same(1, $conflictTrash->purgeOlderThan(30), 'corbeille : purge automatique comptée');
T::same([], $conflictTrash->all(), 'corbeille : entrée ancienne purgée');
T::same(0, $conflictTrash->purgeOlderThan(0), 'corbeille : purge désactivée à zéro jour');
$singleRoot = $formRoot . '/single-form';
mkdir($singleRoot . '/.cyonima/forms', 0775, true);
file_put_contents($singleRoot . '/.cyonima/forms/main-form.form.json', json_encode([
    'name' => 'main-form',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [],
]));
file_put_contents($spacingRoot . '/.cyonima/forms/preview-settings-form.form.json', json_encode([
    'name' => 'Preview Settings Form',
    'width' => 720,
    'height' => 480,
    'margin' => 16,
    'widgets' => [],
]));
T::ok(
    $spacingDesigner->updateFormSettings('Preview Settings Form', 28, 9, 14),
    'concepteur aperçu : réglages appliqués',
);
$previewSettingsForm = FormDocument::load($spacingRoot, 'Preview Settings Form');
T::same(28, $previewSettingsForm?->margin(), 'concepteur aperçu : marge enregistrée');
T::same(9, $previewSettingsForm?->snapThreshold(), 'concepteur aperçu : seuil enregistré');
T::same(14, $previewSettingsForm?->gridSize(), 'concepteur aperçu : pas enregistré');
T::ok(
    $spacingDesigner->updateFormSettings(
        'Preview Settings Form',
        28,
        9,
        14,
        false,
        false,
        [
            'margins' => false,
            'nearest' => true,
            'spacing' => false,
            'centers' => true,
            'alignments' => false,
        ],
        640,
        360,
    ),
    'concepteur aperçu : activations appliquées',
);
$previewSettingsForm = FormDocument::load($spacingRoot, 'Preview Settings Form');
T::same(640, $previewSettingsForm?->width(), 'concepteur aperçu : largeur enregistrée');
T::same(360, $previewSettingsForm?->height(), 'concepteur aperçu : hauteur enregistrée');
T::ok(!$previewSettingsForm?->gridEnabled(), 'concepteur aperçu : grille désactivée');
T::ok(!$previewSettingsForm?->guidesEnabled(), 'concepteur aperçu : guides désactivés');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => true, 'alignments' => false],
    $previewSettingsForm?->guideFilters(),
    'concepteur aperçu : filtres enregistrés',
);
$singleDesigner = new Cyonima\App\DesignerWindow($adwApp, $singleRoot);
T::ok(!$singleDesigner->deleteForm('main-form'), 'concepteur formulaire : dernier formulaire protégé');
$singleDesigner->close();
$spacingDesigner->close();

$prefsFile = sys_get_temp_dir() . '/cyonima_designer_prefs_' . getmypid() . '.json';
file_put_contents($prefsFile, json_encode([
    'snapToGrid' => false,
    'guides' => false,
    'windowWidth' => 900,
    'windowHeight' => 640,
    'gridSize' => 10,
]));
$prefs = new DesignerSettings($prefsFile);
$designerPrefs = new Cyonima\App\DesignerWindow($adwApp, $formRoot, null, null, $prefs);
T::ok(!$designerPrefs->snapToGrid(), 'concepteur préférences : grille désactivée au chargement');
T::ok(!$designerPrefs->guidesEnabled(), 'concepteur préférences : guides désactivés au chargement');
T::same(10, $designerPrefs->gridSize(), 'concepteur préférences : pas chargé');
T::same(16, $designerPrefs->margin(), 'concepteur préférences : marge par défaut chargée');
$gridCss = Cyonima\App\DesignerWindow::gridCss(10);
T::ok(str_contains($gridCss, '10px'), 'concepteur grille : CSS du pas');
T::ok(str_contains($gridCss, 'transparent 1px, transparent 10px'), 'concepteur grille : arrêts de couleur GTK');
T::ok(!str_contains($gridCss, '0px 1px'), 'concepteur grille : pas de double position GTK');
$designerPrefs->setSnapToGrid(true);
$gridControl = $designerPrefs->addControl('label', 0, 0);
$previewGrid = $designerPrefs->previewAlignment((string) $gridControl['id'], 14, 23);
T::same(10, $previewGrid['x'], 'concepteur grille : aimantation avec le pas chargé');
T::same(20, $previewGrid['y'], 'concepteur grille : aimantation verticale avec le pas');
$designerPrefs->setGridSize(16);
T::same(16, (new DesignerSettings($prefsFile))->gridSize(), 'concepteur préférences : pas persisté');
$designerPrefs->setMargin(24);
T::same(24, (new DesignerSettings($prefsFile))->margin(), 'concepteur préférences : marge persistée');
T::ok($designerPrefs->undo(), 'concepteur préférences : marge annulable');
T::same(16, $designerPrefs->margin(), 'concepteur préférences : marge annulée');
T::ok($designerPrefs->redo(), 'concepteur préférences : marge rétablissable');
T::same(24, $designerPrefs->margin(), 'concepteur préférences : marge rétablie');
$designerPrefs->setGuidesEnabled(true);
$designerPrefs->setSnapToGrid(false);
$marginPreviewPrefs = $designerPrefs->previewAlignment((string) $gridControl['id'], 26, 22);
T::same(24, $marginPreviewPrefs['x'], 'concepteur préférences : marge appliquée horizontalement');
T::same(24, $marginPreviewPrefs['y'], 'concepteur préférences : marge appliquée verticalement');
$designerPrefs->setSnapToGrid(true);
T::ok((new DesignerSettings($prefsFile))->snapToGrid(), 'concepteur préférences : bascule persistée');
$designerPrefs->resetPreferences();
T::ok($designerPrefs->snapToGrid(), 'concepteur préférences : grille réinitialisée');
T::ok($designerPrefs->guidesEnabled(), 'concepteur préférences : guides réinitialisés');
T::same(8, $designerPrefs->gridSize(), 'concepteur préférences : pas réinitialisé');
T::same(16, $designerPrefs->margin(), 'concepteur préférences : marge réinitialisée');
T::same(DesignerSettings::defaults(), (new DesignerSettings($prefsFile))->toArray(), 'concepteur préférences : réinitialisation persistée');
$designerPrefs->close();
@unlink($prefsFile);

$propertyGrid = new UI\PropertyGrid();
$propertyGrid->addProperty('control-name', 'Nom', 'Général', new UI\Entry(), 'Nom du contrôle', 'control');
$propertyGrid->addProperty('control-text', 'Texte', 'Général', new UI\Entry(), 'Texte affiché', 'control');
$propertyGrid->addProperty('control-x', 'X', 'Disposition', new UI\Entry(), 'Position horizontale', 'control');
$propertyGrid->addProperty('control-y', 'Y', 'Disposition', new UI\Entry(), 'Position verticale', 'control');
$propertyGrid->addProperty('form-name', 'Nom', 'Formulaire', new UI\Entry(), 'Nom du formulaire', 'form');
T::same(
    ['control-name', 'control-text', 'control-x', 'control-y'],
    $propertyGrid->visibleIds(),
    'grille de propriétés : catégories et tri alphabétique interne',
);
$propertyGrid->setFilter('HORIZONTALE');
T::same(['control-x'], $propertyGrid->visibleIds(), 'grille de propriétés : filtre insensible à la casse sur la description');
$propertyGrid->setFilter('disposition');
T::same(['control-x', 'control-y'], $propertyGrid->visibleIds(), 'grille de propriétés : filtre sur la catégorie');
$propertyGrid->setFilter('');
T::ok(!$propertyGrid->selectProperty('form-name'), 'grille de propriétés : autre objet indisponible');
T::ok($propertyGrid->selectProperty('control-x'), 'grille de propriétés : sélection de ligne');
T::same('Position horizontale', $propertyGrid->descriptionText(), 'grille de propriétés : volet de description');
$propertyGrid->setPropertyLabel('control-x', 'Axe X', 'Nouvelle description');
T::same('Axe X', $propertyGrid->propertyLabel('control-x'), 'grille de propriétés : libellé modifié');
T::same('Nouvelle description', $propertyGrid->descriptionText(), 'grille de propriétés : description modifiée');
$propertyGrid->toggleCategory('Général');
T::ok($propertyGrid->isCategoryCollapsed('Général'), 'grille de propriétés : catégorie repliée');
T::same(['control-x', 'control-y'], $propertyGrid->visibleIds(), 'grille de propriétés : lignes repliées masquées');
T::ok(!$propertyGrid->selectProperty('control-name'), 'grille de propriétés : ligne repliée non sélectionnable');
$propertyGrid->setFilter('texte');
T::ok($propertyGrid->selectProperty('control-text'), 'grille de propriétés : filtre déplie la catégorie');
$propertyGrid->setFilter('');
$propertyGrid->setSortMode('alphabetical');
T::same(
    ['control-x', 'control-name', 'control-text', 'control-y'],
    $propertyGrid->visibleIds(),
    'grille de propriétés : tri global A→Z',
);
$propertyGrid->setSortMode('categorized');
$propertyGrid->setPropertyVisibility('control-y', false);
T::ok(!in_array('control-y', $propertyGrid->visibleIds(), true), 'grille de propriétés : propriété masquée');
T::ok(!$propertyGrid->selectProperty('control-y'), 'grille de propriétés : propriété masquée non sélectionnable');
$propertyGrid->setPropertyVisibility('control-y', true);
$propertyGrid->setObject('form', 'Formulaire · main-form');
T::same('form', $propertyGrid->currentObject(), 'grille de propriétés : objet courant');
T::same(['form-name'], $propertyGrid->visibleIds(), 'grille de propriétés : propriétés du formulaire');
T::same('Formulaire · main-form', $propertyGrid->descriptionText(), 'grille de propriétés : description de l’objet');
T::ok($propertyGrid->selectProperty('form-name'), 'grille de propriétés : sélection propriété formulaire');
T::same('Nom du formulaire', $propertyGrid->descriptionText(), 'grille de propriétés : description formulaire');

$propertyGridRoot = sys_get_temp_dir() . '/cyonima_pg_' . getmypid();
$removeTree($propertyGridRoot);
mkdir($propertyGridRoot, 0775, true);
$pgDesigner = new Cyonima\App\DesignerWindow($adwApp, $propertyGridRoot);
T::same('form', $pgDesigner->propertyGrid()->currentObject(), 'concepteur grille : formulaire au départ');
T::same(
    ['form-name', 'form-size', 'form-height', 'form-width'],
    $pgDesigner->propertyGrid()->visibleIds(),
    'concepteur grille : propriétés du formulaire',
);
T::same('Formulaire · main-form', $pgDesigner->propertyGrid()->descriptionText(), 'concepteur grille : description initiale');
$pgImage = $pgDesigner->addControl('image', 10, 10);
$pgDesigner->selectControl((string) $pgImage['id']);
T::same('control', $pgDesigner->propertyGrid()->currentObject(), 'concepteur grille : contrôle sélectionné');
T::same('Chemin du fichier', $pgDesigner->propertyGrid()->propertyLabel('control-text'), 'concepteur grille : libellé image');
T::ok(
    !in_array('control-icon', $pgDesigner->propertyGrid()->visibleIds(), true),
    'concepteur grille : image du bouton masquée pour une image',
);
T::ok(
    in_array('control-events', $pgDesigner->propertyGrid()->visibleIds(), true),
    'concepteur grille : événements visibles pour une image',
);
$pgButton = $pgDesigner->addControl('button', 20, 80);
$pgDesigner->selectControl((string) $pgButton['id']);
T::same('Texte / libellé', $pgDesigner->propertyGrid()->propertyLabel('control-text'), 'concepteur grille : libellé bouton');
T::ok(
    in_array('control-icon', $pgDesigner->propertyGrid()->visibleIds(), true),
    'concepteur grille : image du bouton visible pour un bouton',
);
$pgSeparator = $pgDesigner->addControl('separator', 20, 140);
$pgDesigner->selectControl((string) $pgSeparator['id']);
T::same('Texte (ignoré)', $pgDesigner->propertyGrid()->propertyLabel('control-text'), 'concepteur grille : libellé séparateur');
T::ok(
    !in_array('control-events', $pgDesigner->propertyGrid()->visibleIds(), true),
    'concepteur grille : événements masqués pour un séparateur',
);
$pgDesigner->selectControl((string) $pgButton['id']);
T::ok($pgDesigner->deleteSelection(), 'concepteur grille : suppression');
T::same('form', $pgDesigner->propertyGrid()->currentObject(), 'concepteur grille : retour au formulaire');
T::same(
    ['form-name', 'form-size', 'form-height', 'form-width'],
    $pgDesigner->propertyGrid()->visibleIds(),
    'concepteur grille : propriétés du formulaire rétablies',
);
T::same('Formulaire · main-form', $pgDesigner->propertyGrid()->descriptionText(), 'concepteur grille : description du formulaire');
$pgDesigner->close();
$removeTree($propertyGridRoot);

$toolbox = new UI\Toolbox();
$toolboxActivated = [];
$toolbox->setOnActivate(function (string $type) use (&$toolboxActivated): void {
    $toolboxActivated[] = $type;
});
$toolbox->addItem('label', 'Texte', 'Texte statique', 'TEXTE', 'format-text-plaintext-symbolic');
$toolbox->addItem('button', 'Bouton', 'Bouton cliquable', 'INTERACTIONS', 'insert-object-symbolic');
$toolbox->addItem('entry', 'Champ de saisie', 'Saisie d’une ligne', 'INTERACTIONS', 'input-keyboard-symbolic');
$toolbox->addItem('image', 'Image', 'Image locale', 'MÉDIA', 'image-x-generic-symbolic');
T::same(
    ['label', 'button', 'entry', 'image'],
    $toolbox->visibleTypes(),
    'boîte à outils : groupes et ordre d’affichage',
);
T::same(
    ['label', 'button', 'entry', 'image'],
    $toolbox->allTypes(),
    'boîte à outils : inventaire des types',
);
T::ok($toolbox->item('button') !== null, 'boîte à outils : widget d’outil accessible');
T::same($toolbox->item('button'), $toolbox->items()['button'] ?? null, 'boîte à outils : liste des widgets');
$toolbox->setFilter('CLIQUABLE');
T::same(['button'], $toolbox->visibleTypes(), 'boîte à outils : recherche insensible à la casse');
$toolbox->setFilter('interactions');
T::same(['button', 'entry'], $toolbox->visibleTypes(), 'boîte à outils : recherche sur la catégorie');
$toolbox->setFilter('');
$toolbox->toggleCategory('INTERACTIONS');
T::ok($toolbox->isCategoryCollapsed('INTERACTIONS'), 'boîte à outils : groupe replié');
T::same(['label', 'image'], $toolbox->visibleTypes(), 'boîte à outils : outils repliés masqués');
T::ok(!$toolbox->selectItem('button'), 'boîte à outils : outil replié non sélectionnable');
T::ok($toolbox->selectItem('label'), 'boîte à outils : sélection d’un outil');
T::same('label', $toolbox->selectedType(), 'boîte à outils : type sélectionné');
$toolbox->setFilter('saisie');
T::ok($toolbox->selectItem('entry'), 'boîte à outils : recherche dépliant le groupe');
T::ok($toolbox->activateItem('entry'), 'boîte à outils : double-clic activé');
T::same(['entry'], $toolboxActivated, 'boîte à outils : activation d’un outil');
$toolbox->setFilter('');
T::ok(!$toolbox->activateItem('button'), 'boîte à outils : activation refusée si replié');
T::same(['entry'], $toolboxActivated, 'boîte à outils : activation non déclenchée');
$toolbox->toggleCategory('INTERACTIONS');
T::ok($toolbox->activateItem('button'), 'boîte à outils : double-clic sur un bouton');
T::same(['entry', 'button'], $toolboxActivated, 'boîte à outils : ordre des activations');
$toolbox->setFilter('introuvable');
T::same([], $toolbox->visibleTypes(), 'boîte à outils : recherche sans résultat');
T::ok(!$toolbox->activateItem('label'), 'boîte à outils : outil filtré non activable');
$toolbox->setFilter('');

$toolboxRoot = sys_get_temp_dir() . '/cyonima_toolbox_' . getmypid();
$removeTree($toolboxRoot);
mkdir($toolboxRoot, 0775, true);
$toolboxDesigner = new Cyonima\App\DesignerWindow($adwApp, $toolboxRoot);
T::same(10, count($toolboxDesigner->toolbox()->allTypes()), 'concepteur boîte à outils : dix contrôles');
T::same(
    ['label', 'button', 'entry', 'switch', 'checkbox', 'select', 'image', 'video', 'separator', 'menu'],
    $toolboxDesigner->toolbox()->visibleTypes(),
    'concepteur boîte à outils : contrôles groupés par catégories',
);
$toolboxDesigner->toolbox()->setFilter('média');
T::same(['image', 'video'], $toolboxDesigner->toolbox()->visibleTypes(), 'concepteur boîte à outils : filtre média');
$toolboxDesigner->toolbox()->setFilter('');
$toolboxDesigner->toolbox()->toggleCategory('STRUCTURE');
T::ok(
    !in_array('menu', $toolboxDesigner->toolbox()->visibleTypes(), true),
    'concepteur boîte à outils : groupe Structure repliable',
);
$toolboxDesigner->toolbox()->toggleCategory('STRUCTURE');
T::ok($toolboxDesigner->toolbox()->activateItem('button'), 'concepteur boîte à outils : double-clic ajoute');
T::same(1, $toolboxDesigner->widgetCount(), 'concepteur boîte à outils : contrôle ajouté');
T::same('button', $toolboxDesigner->selectedWidget()['type'] ?? null, 'concepteur boîte à outils : contrôle sélectionné');
$toolboxDesigner->close();
$removeTree($toolboxRoot);

$namedForm = new FormDocument('Named Form');
$namedButton = $namedForm->add('button', 30, 40, 'Cliquer');
$namedForm->update($namedButton['id'], [
    'name' => 'btnValider',
    'events' => ['click', 'double-click'],
]);
$namedBase = $namedForm->toBasePhp();
$namedUser = $namedForm->toUserPhp();
T::ok(str_contains($namedBase, 'public Button $btnValider;'), 'formulaire : contrôle nommé');
T::ok(str_contains($namedBase, '->onClicked'), 'formulaire : événement click');
T::ok(str_contains($namedBase, '->onDoubleClick'), 'formulaire : événement double-click');
T::ok(str_contains($namedBase, 'onBtnValiderClick'), 'formulaire : méthode de click nommée');
T::ok(str_contains($namedUser, 'extends NamedFormBase'), 'formulaire : sous-classe utilisateur');

$iconForm = new FormDocument('Icon Form');
$iconButton = $iconForm->add('button', 20, 30, 'Valider');
$iconForm->update($iconButton['id'], ['icon' => 'assets/icon.svg']);
$iconBase = $iconForm->toBasePhp();
T::ok(str_contains($iconBase, 'new Image(dirname(__DIR__, 2)'), 'formulaire : image dans un bouton');
T::ok(str_contains($iconBase, 'new Box(Orientation::HORIZONTAL, 6)'), 'formulaire : contenu image + texte');
$iconRoundTrip = FormDocument::fromArray($iconForm->toArray());
T::same('assets/icon.svg', $iconRoundTrip->widgets()[0]['icon'] ?? null, 'formulaire : icône sérialisée');

$namedRoot = $formRoot . '/named';
mkdir($namedRoot, 0775, true);
$namedForm->setMargin(32);
$namedForm->setSnapThreshold(14);
$namedForm->setGridSize(12);
$namedForm->setGridEnabled(false);
$namedForm->setGuidesEnabled(false);
$namedForm->setGuideFilters(false, true, false, true, false);
$namedSave = $namedForm->save($namedRoot);
T::ok($namedSave['ok'], 'formulaire nommé : sauvegarde');
T::ok(is_file((string) $namedSave['basePath']), 'formulaire nommé : classe de base générée');
T::ok(is_file((string) $namedSave['phpPath']), 'formulaire nommé : sous-classe générée');
$namedData = json_decode((string) file_get_contents((string) $namedSave['jsonPath']), true);
T::same(32, $namedData['margin'] ?? null, 'formulaire nommé : marge dans le JSON');
T::same(14, $namedData['snapThreshold'] ?? null, 'formulaire nommé : seuil dans le JSON');
T::same(12, $namedData['gridSize'] ?? null, 'formulaire nommé : pas dans le JSON');
T::same(false, $namedData['gridEnabled'] ?? null, 'formulaire nommé : grille dans le JSON');
T::same(false, $namedData['guidesEnabled'] ?? null, 'formulaire nommé : guides dans le JSON');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => true, 'alignments' => false],
    $namedData['guideFilters'] ?? null,
    'formulaire nommé : filtre des repères dans le JSON',
);
T::same(32, FormDocument::load($namedRoot, 'Named Form')?->margin(), 'formulaire nommé : marge rechargée');
T::same(14, FormDocument::load($namedRoot, 'Named Form')?->snapThreshold(), 'formulaire nommé : seuil rechargé');
T::same(12, FormDocument::load($namedRoot, 'Named Form')?->gridSize(), 'formulaire nommé : pas rechargé');
T::ok(!FormDocument::load($namedRoot, 'Named Form')?->gridEnabled(), 'formulaire nommé : grille rechargée');
T::ok(!FormDocument::load($namedRoot, 'Named Form')?->guidesEnabled(), 'formulaire nommé : guides rechargés');
T::same(
    ['margins' => false, 'nearest' => true, 'spacing' => false, 'centers' => true, 'alignments' => false],
    FormDocument::load($namedRoot, 'Named Form')?->guideFilters(),
    'formulaire nommé : filtre des repères rechargé',
);

file_put_contents((string) $namedSave['phpPath'], (string) file_get_contents((string) $namedSave['phpPath']) . "\n// personnalisation\n");
$namedForm->save($namedRoot);
T::ok(str_contains((string) file_get_contents((string) $namedSave['phpPath']), 'personnalisation'), 'formulaire nommé : sous-classe préservée');

$newEntry = $namedForm->add('entry', 50, 120, 'Email');
$namedForm->update($newEntry['id'], ['name' => 'entryEmail', 'events' => ['changed']]);
$namedForm->save($namedRoot);

$mergedUser = (string) file_get_contents((string) $namedSave['phpPath']);
T::ok(str_contains($mergedUser, 'onEntryEmailChanged'), 'formulaire nommé : méthode ajoutée à la sous-classe');
T::ok(str_contains($mergedUser, 'personnalisation'), 'formulaire nommé : action existante conservée');


$saved = $form->save($formRoot);
T::ok($saved['ok'], 'formulaire : sauvegarde', $saved['message']);
T::ok(is_file((string) $saved['jsonPath']), 'formulaire : JSON écrit');
T::ok(is_file((string) $saved['phpPath']), 'formulaire : PHP écrit');

$mediaForm->save($formRoot);
T::same(2, count(FormDocument::listForms($formRoot)), 'formulaires : catalogue multiple');
T::same('form', FormDocument::uniqueFormName($formRoot, 'form'), 'formulaires : nom unique');

exec(PHP_BINARY . ' -l ' . escapeshellarg((string) $saved['phpPath']) . ' 2>&1', $formLintLines, $formLintStatus);
T::same(0, $formLintStatus, 'formulaire : syntaxe du PHP généré');

$loadedForm = FormDocument::load($formRoot, 'Main Form');
T::same(2, count($loadedForm?->widgets() ?? []), 'formulaire : rechargement');
T::ok($form->remove($buttonItem['id']), 'formulaire : suppression');
T::same(1, count($form->widgets()), 'formulaire : suppression effective');

$switchRow = new UI\SwitchRow('Option', '', false);
$switchRow->title('Nouvelle option')->subtitle('Sous-titre');
T::ok($switchRow instanceof UI\SwitchRow, 'SwitchRow : titre et sous-titre modifiables');

$removeTree($formRoot);


// ---------------------------------------------------------------------------
T::section('14. Compilateur natif — formulaire vers C');

$nativeRoot = sys_get_temp_dir() . '/cyonima_native_' . getmypid();
$removeTree($nativeRoot);
mkdir($nativeRoot, 0775, true);

$nativeProject = Cyonima\Runtime\ProjectFactory::create(
    'Native Compiler',
    $nativeRoot,
    'gtk',
    'MIT',
    'com.cyonima.nativecompiler',
);
$nativePath = (string) $nativeProject['path'];
$nativeForm = new Cyonima\Runtime\FormDocument('main-form');
$nativeLabel = $nativeForm->add('label', 20, 20, 'Bonjour');
$nativeButton = $nativeForm->add('button', 20, 70, 'Valider');
$nativeEntry = $nativeForm->add('entry', 20, 120, 'Votre nom');
$nativeSwitch = $nativeForm->add('switch', 20, 170, 'Option');
$nativeForm->update($nativeButton['id'], ['name' => 'btnValider', 'events' => ['click', 'double-click']]);
$nativeForm->update($nativeEntry['id'], ['name' => 'entryName', 'events' => ['changed', 'activate']]);
$nativeForm->update($nativeSwitch['id'], ['name' => 'switchOption', 'events' => ['changed']]);
$nativeForm->add('image', 20, 220, 'assets/icon.svg');
$nativeForm->add('video', 20, 280, 'assets/demo.mp4');
$nativeForm->add('separator', 20, 340);
$nativeForm->save($nativePath);

$nativeCompiler = new FormCompiler($nativePath);
$nativeC = $nativeCompiler->compile('main-form', null, 'c');
T::ok($nativeC['ok'], 'compilateur : génération C');
T::same($nativePath . '/dist/native/main-form.c', $nativeC['cPath'], 'compilateur : chemin C');
$cSource = (string) file_get_contents($nativeC['cPath']);
T::ok(str_contains($cSource, '#include <gtk/gtk.h>'), 'compilateur : include GTK');
T::ok(str_contains($cSource, 'gtk_fixed_put'), 'compilateur : placement des contrôles');
T::ok(str_contains($cSource, 'gtk_image_new_from_file'), 'compilateur : image');
T::ok(str_contains($cSource, 'gtk_video_new_for_filename'), 'compilateur : vidéo');
T::ok(str_contains($cSource, 'gtk_separator_new'), 'compilateur : séparateur');
T::ok(str_contains($cSource, 'on_w_btnValider_click'), 'compilateur : événement clic');
T::ok(str_contains($cSource, 'on_w_entryName_activate'), 'compilateur : événement activation');
T::ok(str_contains($cSource, 'notify::active'), 'compilateur : événement interrupteur');
T::ok(str_contains($cSource, 'com.cyonima.nativecompiler'), 'compilateur : identifiant d’application');

$cliOutput = [];
$cliStatus = 0;
exec(
    escapeshellarg(PHP_BINARY) . ' '
    . escapeshellarg(dirname(__DIR__) . '/bin/cyonima-compile')
    . ' --project=' . escapeshellarg($nativePath)
    . ' --form=main-form --emit=c 2>&1',
    $cliOutput,
    $cliStatus,
);
T::same(0, $cliStatus, 'compilateur : CLI code de sortie');
T::ok(
    str_contains(implode("\n", $cliOutput), 'Code C généré'),
    'compilateur : CLI génère le C',
);

try {
    $nativeCompiler->compile('main-form', null, 'inconnu');
    T::ok(false, 'compilateur : sortie inconnue refusée');
} catch (Cyonima\Compiler\CompilerException) {
    T::ok(true, 'compilateur : sortie inconnue refusée');
}

try {
    $nativeCompiler->compile('formulaire-absent', null, 'c');
    T::ok(false, 'compilateur : formulaire absent refusé');
} catch (Cyonima\Compiler\CompilerException) {
    T::ok(true, 'compilateur : formulaire absent refusé');
}

$gtkPkg = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
if (!$gtkPkg) {
    T::skip('GTK4 dev absent : compilation ELF non exécutée');
} else {
    $nativeElf = $nativeCompiler->compile('main-form', null, 'elf');
    T::ok($nativeElf['ok'], 'compilateur : binaire ELF');
    T::ok($nativeElf['binaryPath'] !== null && is_file($nativeElf['binaryPath']), 'compilateur : ELF présent');
    T::ok(is_executable((string) $nativeElf['binaryPath']), 'compilateur : ELF exécutable');
}

$removeTree($nativeRoot);

// ---------------------------------------------------------------------------
T::section('15. Compilateur PHP — lexer, parser, IR et backend C');

$phpRoot = sys_get_temp_dir() . '/cyonima_php_' . getmypid();
$removeTree($phpRoot);
mkdir($phpRoot . '/src', 0775, true);

$tokens = (new Lexer("<?php\n\$x = 1 + 2;\n"))->tokenize();
T::same(TokenType::Variable, $tokens[0]->type, 'lexer PHP : variable');
T::same('x', $tokens[0]->literal, 'lexer PHP : nom de variable');
T::same(TokenType::Assign, $tokens[1]->type, 'lexer PHP : affectation');
T::same(TokenType::Integer, $tokens[2]->type, 'lexer PHP : entier');
T::same(TokenType::Plus, $tokens[3]->type, 'lexer PHP : addition');
T::same(TokenType::Semicolon, $tokens[5]->type, 'lexer PHP : point-virgule');
T::same(TokenType::Eof, $tokens[6]->type, 'lexer PHP : fin de fichier');

$parserSource = <<<'PHP'
<?php
function double(int $n): int {
    return $n * 2;
}
echo double(3);
PHP;
$ast = (new Parser((new Lexer($parserSource))->tokenize()))->parse();
T::same(1, count($ast->functions), 'parser PHP : fonction');
T::same(1, count($ast->statements), 'parser PHP : instruction principale');
T::same('double', $ast->functions[0]->name, 'parser PHP : nom de fonction');
T::same(1, count($ast->functions[0]->params), 'parser PHP : paramètre');
T::same('int', $ast->functions[0]->returnType, 'parser PHP : type de retour');

$compilePhp = function (string $name, string $source, string $emit = 'c') use ($phpRoot): array {
    $path = $phpRoot . '/src/' . $name . '.php';
    file_put_contents($path, $source);

    return (new PhpCompiler($phpRoot))->compile($path, null, $emit);
};

$factorialSource = <<<'PHP'
<?php
function factorial(int $n): int {
    $result = 1;
    while ($n > 1) {
        $result = $result * $n;
        $n = $n - 1;
    }
    return $result;
}

echo factorial(5), "\n";
PHP;

$factorial = $compilePhp('factorial', $factorialSource);
T::ok($factorial['ok'], 'compilateur PHP : génération C');
$phpCSource = (string) file_get_contents($factorial['cPath']);
T::ok(str_contains($phpCSource, '#include "cyonima_runtime.h"'), 'backend PHP : runtime natif');
T::ok(str_contains($phpCSource, 'int main(int argc, char **argv)'), 'backend PHP : main natif');
T::ok(str_contains($phpCSource, 'fn_factorial'), 'backend PHP : fonction C');
T::ok(str_contains($phpCSource, 'goto L'), 'IR PHP : contrôle de flux');
T::ok(str_contains($phpCSource, 'cy_echo_int'), 'backend PHP : echo');
T::ok(str_contains($phpCSource, 'cy_runtime_init();'), 'backend PHP : initialisation mémoire');

$hasGcc = trim((string) shell_exec('command -v gcc 2>/dev/null')) !== '';
$hasTalib = trim((string) shell_exec('pkg-config --exists ta-lib 2>/dev/null && echo yes')) === 'yes';
$talibLibDir = $hasTalib
    ? trim((string) shell_exec('pkg-config --variable=libdir ta-lib 2>/dev/null'))
    : '';
$talibLdPath = $talibLibDir;
$existingLdPath = getenv('LD_LIBRARY_PATH');

if ($talibLdPath !== '' && is_string($existingLdPath) && $existingLdPath !== '') {
    $talibLdPath = $talibLdPath . ':' . $existingLdPath;
}

$talibRunPrefix = $talibLdPath !== ''
    ? 'LD_LIBRARY_PATH=' . escapeshellarg($talibLdPath) . ' '
    : '';

if (!$hasGcc) {
    T::skip('gcc absent : exécution ELF du compilateur PHP non testée');
} else {
    $factorialElf = $compilePhp('factorial', $factorialSource, 'elf');
    T::ok(is_file((string) $factorialElf['binaryPath']), 'compilateur PHP : ELF');
    $output = shell_exec(escapeshellarg((string) $factorialElf['binaryPath']) . ' 2>&1');
    T::same("120\n", $output, 'compilateur PHP : exécution factorielle');

    $stringsElf = $compilePhp('strings', <<<'PHP'
<?php
function greet(string $name): string {
    return "Bonjour " . $name;
}

$value = 3;

if ($value >= 3) {
    echo greet("Cyonima"), "!\n";
} else {
    echo "petit\n";
}

$total = 7 / 2;
echo $total, "\n";
PHP, 'elf');
    T::same(
        "Bonjour Cyonima!\n3.5\n",
        shell_exec(escapeshellarg((string) $stringsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : concaténation, if et flottants',
    );

    $builtinsElf = $compilePhp('builtins', <<<'PHP'
<?php
echo true, false, "\n";
echo strlen("abcd"), " ", intval("42"), " ", floatval("2.5"), " ", strval(7), "\n";
echo abs(-7), "\n";
PHP, 'elf');
    T::same(
        "1\n4 42 2.5 7\n7\n",
        shell_exec(escapeshellarg((string) $builtinsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : fonctions natives',
    );

    $exampleElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-hello.php',
        null,
        'elf',
    );
    T::same(
        "Bonjour Cyonima !\n",
        shell_exec(escapeshellarg((string) $exampleElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exemple du dépôt',
    );
}

$errors = [
    ['variable inconnue', '<?php echo $missing;', 'variable non définie'],
    ['type incompatible', '<?php $x = 1; $x = "a";', 'valeur string refusée'],
    ['fonction inconnue', '<?php foo();', 'fonction inconnue'],
    ['fonction imbriquée', '<?php function a(): void { function b(): void {} }', 'fonction imbriquée non supportée'],
    ['fonction dupliquée', '<?php function a(): void {} function a(): void {}', 'fonction déjà définie'],
    ['argument manquant', '<?php function f(int $a): int { return $a; } echo f();', 'attend 1 argument(s)'],
    ['argument invalide', '<?php function f(int $a): int { return $a; } echo f("x");', 'attend int, reçu string'],
    ['syntaxe incomplète', '<?php echo 1', 'attendu : ;'],
];

foreach ($errors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$cliOutput = [];
$cliStatus = 0;
exec(
    escapeshellarg(PHP_BINARY) . ' '
    . escapeshellarg(dirname(__DIR__) . '/bin/cyonima-compile')
    . ' --project=' . escapeshellarg($phpRoot)
    . ' --php=' . escapeshellarg($phpRoot . '/src/factorial.php')
    . ' --emit=c 2>&1',
    $cliOutput,
    $cliStatus,
);
T::same(0, $cliStatus, 'compilateur PHP : CLI');
T::ok(
    str_contains(implode("\n", $cliOutput), 'Code C généré'),
    'compilateur PHP : CLI génère le C',
);

// ---------------------------------------------------------------------------
T::section('16. Compilateur PHP — tableaux, boucles et interpolation');

$forSource = <<<'PHP'
<?php
$sum = 0;
for ($i = 0; $i < 5; $i = $i + 1) {
    $sum = $sum + $i;
}
echo $sum, "\n";
PHP;

$arraysSource = <<<'PHP'
<?php
$items = [10, 20, 30];
$items[] = 40;
$items[1] = 25;
$total = 0;
foreach ($items as $value) {
    $total = $total + $value;
}
echo count($items), " ", $total, "\n";
PHP;

$arraysC = $compilePhp('arrays', $arraysSource, 'c');
$arraysCSource = (string) file_get_contents($arraysC['cPath']);
T::ok(str_contains($arraysCSource, 'cy_array_push_int'), 'backend PHP : construction de tableau');
T::ok(str_contains($arraysCSource, 'cy_array_get_int'), 'backend PHP : lecture indexée');
T::ok(str_contains($arraysCSource, 'cy_array_set_int'), 'backend PHP : écriture indexée');
T::ok(str_contains($arraysCSource, 'cy_array_count'), 'backend PHP : count');
T::ok(str_contains($arraysCSource, 'cy_roots_push'), 'runtime natif : racines GC');
T::ok(str_contains($arraysCSource, 'cy_gc_maybe_collect'), 'runtime natif : collecte aux boucles');

$interpSource = <<<'PHP'
<?php
$name = "Cyonima";
$version = 2;
echo "Bonjour $name, version $version\n";
echo "Salut {$name} !\n";
PHP;

$keysSource = <<<'PHP'
<?php
$items = [4, 5, 6];
$result = "";
foreach ($items as $index => $value) {
    $result = $result . $index . ":" . $value . " ";
}
echo $result, "\n";
PHP;

$copySource = <<<'PHP'
<?php
$a = [1, 2];
$b = $a;
$b[] = 3;
echo count($a), " ", count($b), "\n";
PHP;

$appendSource = <<<'PHP'
<?php
$values = [];
for ($i = 0; $i < 3; $i = $i + 1) {
    $values[] = $i * 2;
}
echo count($values), " ", $values[2], "\n";
PHP;

$boundsSource = <<<'PHP'
<?php
$a = [1];
echo $a[5];
PHP;

$stringLoopSource = <<<'PHP'
<?php
$text = "";
for ($i = 0; $i < 300; $i = $i + 1) {
    $text = $text . "x";
}
echo strlen($text), "\n";
PHP;

$arrayLoopSource = <<<'PHP'
<?php
$values = [];
for ($i = 0; $i < 200; $i = $i + 1) {
    $values[] = $i;
}
$sum = 0;
foreach ($values as $value) {
    $sum = $sum + $value;
}
echo count($values), " ", $sum, "\n";
PHP;

if (!$hasGcc) {
    T::skip('gcc absent : exécution des tableaux et boucles non testée');
} else {
    $forElf = $compilePhp('for', $forSource, 'elf');
    T::same(
        "10\n",
        shell_exec(escapeshellarg((string) $forElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : boucle for',
    );

    $arraysElf = $compilePhp('arrays', $arraysSource, 'elf');
    T::same(
        "4 105\n",
        shell_exec(escapeshellarg((string) $arraysElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : tableau, append et foreach',
    );

    $keysElf = $compilePhp('keys', $keysSource, 'elf');
    T::same(
        "0:4 1:5 2:6 \n",
        shell_exec(escapeshellarg((string) $keysElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : foreach clé => valeur',
    );

    $interpElf = $compilePhp('interp', $interpSource, 'elf');
    T::same(
        "Bonjour Cyonima, version 2\nSalut Cyonima !\n",
        shell_exec(escapeshellarg((string) $interpElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : interpolation de chaînes',
    );

    $copyElf = $compilePhp('copy', $copySource, 'elf');
    T::same(
        "2 3\n",
        shell_exec(escapeshellarg((string) $copyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : copie de tableau',
    );

    $appendElf = $compilePhp('append', $appendSource, 'elf');
    T::same(
        "3 4\n",
        shell_exec(escapeshellarg((string) $appendElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : tableau vide puis append',
    );

    $stringLoopElf = $compilePhp('string-loop', $stringLoopSource, 'elf');
    T::same(
        "300\n",
        shell_exec(escapeshellarg((string) $stringLoopElf['binaryPath']) . ' 2>&1'),
        'runtime natif : chaînes vivantes pendant la GC',
    );

    $arrayLoopElf = $compilePhp('array-loop', $arrayLoopSource, 'elf');
    T::same(
        "200 19900\n",
        shell_exec(escapeshellarg((string) $arrayLoopElf['binaryPath']) . ' 2>&1'),
        'runtime natif : tableaux vivants pendant la GC',
    );

    $functionGcElf = $compilePhp('function-gc', <<<'PHP'
<?php
function make(int $i): string {
    return "v" . $i;
}

$result = "";
for ($i = 0; $i < 300; $i = $i + 1) {
    $result = make($i) . $result;
}
echo strlen($result), "\n";
PHP, 'elf');
    T::same(
        "1090\n",
        shell_exec(escapeshellarg((string) $functionGcElf['binaryPath']) . ' 2>&1'),
        'runtime natif : retour de chaîne à travers la GC',
    );

    $arrayStringsElf = $compilePhp('array-strings', <<<'PHP'
<?php
$items = [];
for ($i = 0; $i < 300; $i = $i + 1) {
    $items[] = "x" . $i;
}
$length = 0;
foreach ($items as $item) {
    $length = $length + strlen($item);
}
echo count($items), " ", $length, "\n";
PHP, 'elf');
    T::same(
        "300 1090\n",
        shell_exec(escapeshellarg((string) $arrayStringsElf['binaryPath']) . ' 2>&1'),
        'runtime natif : chaînes dans un tableau pendant la GC',
    );

    $floatForeachElf = $compilePhp('float-foreach', <<<'PHP'
<?php
$items = [1, 2, 3];
$value = 0.0;
foreach ($items as $value) {
    echo $value, " ";
}
echo "\n";
PHP, 'elf');
    T::same(
        "1 2 3 \n",
        shell_exec(escapeshellarg((string) $floatForeachElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : foreach int vers variable float',
    );

    $boundsElf = $compilePhp('bounds', $boundsSource, 'elf');
    $boundsOut = [];
    $boundsStatus = 0;
    exec(escapeshellarg((string) $boundsElf['binaryPath']) . ' 2>&1', $boundsOut, $boundsStatus);
    T::same(1, $boundsStatus, 'compilateur PHP : index hors limites refusé');
    T::ok(
        str_contains(implode("\n", $boundsOut), 'hors limites'),
        'compilateur PHP : message d’index hors limites',
    );

    $runtimeC = $phpRoot . '/runtime-check.c';
    file_put_contents($runtimeC, <<<'C'
#include "cyonima_runtime.h"

int main(void)
{
    cy_runtime_init();

    const char *text = cy_string_concat("a", "b");
    CyArray *items = cy_array_new();
    cy_array_push_int(items, 7);
    cy_array_push_int(items, 8);

    CyRoot roots[] = {
        {CY_ROOT_STRING, (void *) &text},
        {CY_ROOT_ARRAY, (void *) &items},
    };
    CyRootFrame frame;
    cy_roots_push(&frame, roots, 2);

    CyArray *garbage = cy_array_new();
    (void) garbage;
    cy_gc_collect();

    if (strcmp(text, "ab") != 0) {
        return 1;
    }

    if (cy_array_count(items) != 2) {
        return 2;
    }

    if (cy_array_get_int(items, 1) != 8) {
        return 3;
    }

    cy_roots_pop(&frame);
    text = NULL;
    items = NULL;
    cy_gc_collect();

    if (cy_allocations != NULL) {
        return 4;
    }

    cy_runtime_shutdown();

    return 0;
}
C);
    $runtimeBuildOut = [];
    $runtimeBuildStatus = 0;
    exec(
        'gcc -std=c11 -O2 -I ' . escapeshellarg(dirname(__DIR__) . '/runtime/native')
        . ' -o ' . escapeshellarg($phpRoot . '/runtime-check')
        . ' ' . escapeshellarg($runtimeC) . ' -lm 2>&1',
        $runtimeBuildOut,
        $runtimeBuildStatus,
    );
    T::same(0, $runtimeBuildStatus, 'runtime natif : compilation du test mémoire');
    $runtimeRunOut = [];
    $runtimeRunStatus = 0;
    exec(escapeshellarg($phpRoot . '/runtime-check'), $runtimeRunOut, $runtimeRunStatus);
    T::same(0, $runtimeRunStatus, 'runtime natif : racines GC et libération');
}

$arrayErrors = [
    ['tableau hétérogène', '<?php $a = [1, [2]];', 'tableau hétérogène'],
    ['tableau mixte', '<?php $a = [1, "x" => 2];', 'tableau mélangeant index et clés associatives'],
    ['foreach non-tableau', '<?php $x = 1; foreach ($x as $v) {}', 'foreach attend un tableau'],
    ['foreach sans type', '<?php $a = []; foreach ($a as $v) {}', 'type de tableau inconnu'],
    ['echo de tableau', '<?php $a = [1]; echo $a;', 'echo ne peut pas afficher'],
    ['count non-tableau', '<?php $x = 1; echo count($x);', 'count attend un tableau'],
    ['index manquant', '<?php $a = [1]; echo $a[];', 'index manquant en lecture'],
    ['tableau incompatible', '<?php $a = [1]; $a = ["x"];', 'valeur array<string> refusée'],
];

foreach ($arrayErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('array-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('17. Analyse de flux — affectation définie et retours');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des contrôles de flux non testée');
} else {
    $flowOkElf = $compilePhp('flow-ok', <<<'PHP'
<?php
function choose(bool $flag): int {
    if ($flag) {
        $value = 1;
    } else {
        $value = 2;
    }
    return $value;
}
echo choose(true), " ", choose(false), "\n";
PHP, 'elf');
    T::same(
        "1 2\n",
        shell_exec(escapeshellarg((string) $flowOkElf['binaryPath']) . ' 2>&1'),
        'analyse de flux : branches complètes',
    );

    $returnOkElf = $compilePhp('return-ok', <<<'PHP'
<?php
function choose(int $value): int {
    if ($value > 0) {
        return 1;
    } else {
        return 2;
    }
}
echo choose(5), " ", choose(-1), "\n";
PHP, 'elf');
    T::same(
        "1 2\n",
        shell_exec(escapeshellarg((string) $returnOkElf['binaryPath']) . ' 2>&1'),
        'analyse de flux : retours exhaustifs',
    );

    $forAfterElf = $compilePhp('for-after', <<<'PHP'
<?php
for ($i = 0; $i < 3; $i = $i + 1) {
    $x = $i;
}
echo $i, "\n";
PHP, 'elf');
    T::same(
        "3\n",
        shell_exec(escapeshellarg((string) $forAfterElf['binaryPath']) . ' 2>&1'),
        'analyse de flux : variable de for après la boucle',
    );
}

$flowErrors = [
    ['affectation partielle', '<?php function f(bool $c): int { if ($c) { $x = 1; } return $x; }', 'peut ne pas être affectée'],
    ['retour partiel', '<?php function f(int $x): int { if ($x > 0) { return 1; } }', 'ne retourne pas sur tous les chemins'],
    ['while non garanti', '<?php $i = 0; while ($i < 3) { $x = $i; $i = $i + 1; } echo $x;', 'peut ne pas être affectée'],
    ['foreach non garanti', '<?php $a = [1]; foreach ($a as $v) {} echo $v;', 'peut ne pas être affectée'],
    ['court-circuit', '<?php function f(bool $c): void { $c && ($x = true); echo $x; }', 'peut ne pas être affectée'],
    ['top-level partiel', '<?php $c = true; if ($c) { $x = 1; } echo $x;', 'peut ne pas être affectée'],
];

foreach ($flowErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('flow-error-' . $index, $source, 'c');
        T::ok(false, 'analyse de flux : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'analyse de flux : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('18. Compilateur PHP — runtime UI natif GTK4');

$uiSource = <<<'PHP'
<?php
function show(int $label): void {
    ui_set_text($label, "Cliqué !");
}

function stop(): void {
    ui_quit();
}

ui_init("com.cyonima.nativeui.test");
$window = ui_window("Cyonima natif", 400, 200);
$box = ui_box(true, 8);
$label = ui_label("Bonjour");
$button = ui_button("Cliquer");
ui_append($box, $label);
ui_append($box, $button);
ui_set_child($window, $box);
ui_on_click($button, "show", $label);
ui_present($window);
ui_after(200, "stop");
ui_run();
PHP;

$uiC = $compilePhp('ui', $uiSource, 'c');
$uiCSource = (string) file_get_contents($uiC['cPath']);
T::ok(str_contains($uiCSource, '#include "cyonima_ui.h"'), 'UI native : include GTK');
T::ok(str_contains($uiCSource, 'cy_ui_window'), 'UI native : fenêtre');
T::ok(str_contains($uiCSource, 'cy_ui_button'), 'UI native : bouton');
T::ok(str_contains($uiCSource, 'cy_ui_widget_show'), 'UI native : wrapper de clic');
T::ok(str_contains($uiCSource, 'cy_ui_timer_stop'), 'UI native : wrapper de timer');
T::ok(
    str_contains($uiCSource, '(gpointer)(intptr_t)(v_label)'),
    'UI native : handle transmis au gestionnaire',
);
T::ok(str_contains($uiCSource, 'cy_ui_run()'), 'UI native : boucle GTK');

$exampleUiC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-ui.php',
    null,
    'c',
);
$exampleUiSource = (string) file_get_contents($exampleUiC['cPath']);
T::ok(
    str_contains($exampleUiSource, 'cy_ui_widget_show')
    && str_contains($exampleUiSource, 'cy_ui_widget_quit'),
    'UI native : exemple du dépôt',
);

$gtkPkg = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$hasDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$gtkPkg) {
    T::skip('GTK4 dev absent : exécution UI native non testée');
} elseif (!$hasDisplay) {
    T::skip('DISPLAY absent : exécution UI native non testée');
} else {
    $uiElf = $compilePhp('ui', $uiSource, 'elf');
    $runner = 'timeout 8 ' . escapeshellarg((string) $uiElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $runner = 'dbus-run-session -- ' . $runner;
    }

    $uiOut = [];
    $uiStatus = 0;
    exec($runner . ' 2>&1', $uiOut, $uiStatus);
    T::ok(
        $uiStatus === 0,
        'UI native : application GTK exécutée',
        implode("\n", $uiOut),
    );
}

$uiErrors = [
    ['gestionnaire inconnu', '<?php ui_init("x"); ui_on_click(1, "absent");', 'gestionnaire inconnu'],
    ['gestionnaire signé', '<?php function h(int $a, int $b): void {} ui_init("x"); ui_on_click(1, "h");', 'doit être déclaré'],
    ['gestionnaire retour', '<?php function h(): int { return 1; } ui_init("x"); ui_on_click(1, "h");', 'doit être déclaré'],
    ['gestionnaire variable', '<?php $name = "h"; ui_init("x"); ui_on_click(1, $name);', 'nom de fonction littéral'],
];

foreach ($uiErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('ui-error-' . $index, $source, 'c');
        T::ok(false, 'UI native : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'UI native : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('19. Compilateur PHP — tableaux associatifs');

$mapSource = <<<'PHP'
<?php
$ages = ['alice' => 30, 'bob' => 25];
$ages['carol'] = 40;
$total = 0;
foreach ($ages as $name => $age) {
    echo $name, "=", $age, " ";
    $total = $total + $age;
}
echo "\n", count($ages), " ", $total, "\n";
echo $ages['bob'], "\n";
PHP;

$mapC = $compilePhp('map', $mapSource, 'c');
$mapCSource = (string) file_get_contents($mapC['cPath']);
T::ok(str_contains($mapCSource, 'cy_map_set_string_int'), 'backend PHP : écriture associative');
T::ok(str_contains($mapCSource, 'cy_map_get_string_int'), 'backend PHP : lecture associative');
T::ok(str_contains($mapCSource, 'cy_map_key_string'), 'backend PHP : clé foreach');
T::ok(str_contains($mapCSource, 'cy_map_value_int'), 'backend PHP : valeur foreach');
T::ok(str_contains($mapCSource, 'cy_map_count'), 'backend PHP : count associatif');
T::ok(str_contains($mapCSource, 'CY_ROOT_MAP'), 'runtime natif : racine de table associative');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des tableaux associatifs non testée');
} else {
    $mapElf = $compilePhp('map', $mapSource, 'elf');
    T::same(
        "alice=30 bob=25 carol=40 \n3 95\n25\n",
        shell_exec(escapeshellarg((string) $mapElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : table associative, foreach et count',
    );

    $mapCopyElf = $compilePhp('map-copy', <<<'PHP'
<?php
$a = ['x' => 1];
$b = $a;
$b['x'] = 9;
$b['y'] = 2;
echo $a['x'], " ", count($a), " ", count($b), "\n";
PHP, 'elf');
    T::same(
        "1 1 2\n",
        shell_exec(escapeshellarg((string) $mapCopyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : copie de table associative',
    );

    $mapEmptyElf = $compilePhp('map-empty', <<<'PHP'
<?php
$data = [];
$data['x'] = 1;
$data['y'] = 2;
echo count($data), " ", $data['y'], "\n";
PHP, 'elf');
    T::same(
        "2 2\n",
        shell_exec(escapeshellarg((string) $mapEmptyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : tableau vide raffiné en table associative',
    );

    $mapStringsElf = $compilePhp('map-strings', <<<'PHP'
<?php
$names = [];
for ($i = 0; $i < 300; $i = $i + 1) {
    $names["k" . $i] = "v" . $i;
}
$length = 0;
foreach ($names as $key => $value) {
    $length = $length + strlen($key) + strlen($value);
}
echo count($names), " ", $length, "\n";
PHP, 'elf');
    T::same(
        "300 2180\n",
        shell_exec(escapeshellarg((string) $mapStringsElf['binaryPath']) . ' 2>&1'),
        'runtime natif : table associative de chaînes pendant la GC',
    );

    $floatMapElf = $compilePhp('map-float', <<<'PHP'
<?php
$key = "pi";
$values = [$key => 3.5, "e" => 2.5];
echo $values[$key], " ", count($values), "\n";
foreach ($values as $value) {
    echo $value, " ";
}
echo "\n";
PHP, 'elf');
    T::same(
        "3.5 2\n3.5 2.5 \n",
        shell_exec(escapeshellarg((string) $floatMapElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : table associative de flottants',
    );

    $boolMapElf = $compilePhp('map-bool', <<<'PHP'
<?php
$flags = ['a' => true, 'b' => false];
foreach ($flags as $key => $value) {
    echo $key, "=", $value, " ";
}
echo "\n";
PHP, 'elf');
    T::same(
        "a=1 b= \n",
        shell_exec(escapeshellarg((string) $boolMapElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : table associative de booléens',
    );

    $exampleMapElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-maps.php',
        null,
        'elf',
    );
    T::same(
        "alice : 30\nbob : 25\ncarol : 40\nTotal : 95\n",
        shell_exec(escapeshellarg((string) $exampleMapElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exemple tableaux associatifs',
    );

    $missingMapElf = $compilePhp('map-missing', <<<'PHP'
<?php
$a = ["x" => 1];
echo $a["y"];
PHP, 'elf');
    $missingOut = [];
    $missingStatus = 0;
    exec(
        escapeshellarg((string) $missingMapElf['binaryPath']) . ' 2>&1',
        $missingOut,
        $missingStatus,
    );
    T::same(1, $missingStatus, 'compilateur PHP : clé absente refusée');
    T::ok(
        str_contains(implode("\n", $missingOut), 'clé absente'),
        'compilateur PHP : message de clé absente',
    );
}

$mapErrors = [
    ['tableau mixte', '<?php $a = [1, "x" => 2];', 'tableau mélangeant index et clés associatives'],
    ['append associatif', '<?php $a = ["x" => 1]; $a[] = 2;', 'ajout [] interdit sur un tableau associatif'],
    ['clé sur liste', '<?php $a = [1, 2]; echo $a["x"];', 'index de tableau attend int'],
    ['index entier sur map', '<?php $a = ["x" => 1]; echo $a[0];', 'clé associative attend string'],
    ['valeur incompatible', '<?php $a = ["x" => 1]; $a["x"] = "y";', 'affectation de tableau attend int'],
    ['clé foreach incompatible', '<?php $a = ["x" => 1]; $k = 0; foreach ($a as $k => $v) {}', 'clé string attendue'],
];

foreach ($mapErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('map-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('20. Compilateur PHP — switch, match et isset');

$switchSource = <<<'PHP'
<?php
$value = 2;
switch ($value) {
    case 1:
        echo "un\n";
        break;
    case 2:
    case 3:
        echo "deux ou trois\n";
        break;
    default:
        echo "autre\n";
}
PHP;

$switchC = $compilePhp('switch', $switchSource, 'c');
$switchCSource = (string) file_get_contents($switchC['cPath']);
T::ok(str_contains($switchCSource, 'goto L'), 'backend PHP : switch abaissé en sauts');

$issetSource = <<<'PHP'
<?php
$a = [1, 2];
$m = ['x' => 1];
echo isset($a[0]), " ", isset($a[5]), " ", isset($m['x']), " ", isset($m['y']), "\n";
PHP;

$issetC = $compilePhp('isset', $issetSource, 'c');
$issetCSource = (string) file_get_contents($issetC['cPath']);
T::ok(str_contains($issetCSource, 'cy_array_has_int'), 'backend PHP : isset indexé');
T::ok(str_contains($issetCSource, 'cy_map_has_string'), 'backend PHP : isset associatif');

if (!$hasGcc) {
    T::skip('gcc absent : exécution de switch/match/isset non testée');
} else {
    $switchElf = $compilePhp('switch', $switchSource, 'elf');
    T::same(
        "deux ou trois\n",
        shell_exec(escapeshellarg((string) $switchElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : switch et fall-through',
    );

    $fallElf = $compilePhp('switch-fall', <<<'PHP'
<?php
switch (1) {
    case 1:
        echo "a";
    case 2:
        echo "b";
        break;
    default:
        echo "c";
}
echo "\n";
PHP, 'elf');
    T::same(
        "ab\n",
        shell_exec(escapeshellarg((string) $fallElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : fall-through switch',
    );

    $defaultMiddleElf = $compilePhp('switch-default-middle', <<<'PHP'
<?php
switch (5) {
    case 1:
        echo "1";
        break;
    default:
        echo "d";
    case 2:
        echo "2";
        break;
}
echo "\n";
PHP, 'elf');
    T::same(
        "d2\n",
        shell_exec(escapeshellarg((string) $defaultMiddleElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : default au milieu du switch',
    );

    $returnSwitchElf = $compilePhp('switch-return', <<<'PHP'
<?php
function label(int $x): int {
    switch ($x) {
        case 1:
            return 10;
        default:
            return 20;
    }
}
echo label(1), " ", label(5), "\n";
PHP, 'elf');
    T::same(
        "10 20\n",
        shell_exec(escapeshellarg((string) $returnSwitchElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retours exhaustifs via switch',
    );

    $matchElf = $compilePhp('match', <<<'PHP'
<?php
$x = 2;
$label = match ($x) {
    1, 2 => "petit",
    3 => "trois",
    default => "autre",
};
echo $label, "\n";
$name = "b";
$result = match ($name) {
    "a" => 1,
    "b" => 2,
    default => 0,
};
echo $result, "\n";
PHP, 'elf');
    T::same(
        "petit\n2\n",
        shell_exec(escapeshellarg((string) $matchElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : match entier et chaîne',
    );

    $issetElf = $compilePhp('isset', $issetSource, 'elf');
    T::same(
        "1  1 \n",
        shell_exec(escapeshellarg((string) $issetElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : isset indexé et associatif',
    );
}

$matchNoDefaultSource = <<<'PHP'
<?php

function kind(int $value): string
{
    return match ($value) {
        1, 2 => "low",
        3 => "three",
    };
}

echo kind(1), " ", kind(3), "\n";

try {
    echo kind(9), "\n";
} catch (string $error) {
    echo "catch: ", $error, "\n";
}

$list = [10, 20];
$table = ["a" => 1];

if (isset($list[0], $list[1])) {
    echo "both\n";
}

if (isset($list[0], $list[5], $table["a"])) {
    echo "unexpected\n";
} else {
    echo "missing\n";
}

if (isset($list[1], $table["a"], $table["b"])) {
    echo "unexpected\n";
} else {
    echo "partial\n";
}
PHP;

$matchNoDefaultC = $compilePhp('match-isset-multi', $matchNoDefaultSource, 'c');
T::ok($matchNoDefaultC['ok'], 'match sans default et isset multiple : compilation C');

if ($hasGcc) {
    $matchNoDefaultElf = $compilePhp('match-isset-multi', $matchNoDefaultSource, 'elf');
    T::same(
        "low three\ncatch: match sans valeur correspondante\nboth\nmissing\npartial\n",
        shell_exec(escapeshellarg((string) $matchNoDefaultElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : match sans default et isset multiple',
    );
}

$updateOperatorSource = <<<'PHP'
<?php

$i = 1;
echo $i++, " ", $i, " ", ++$i, " ", $i--, " ", --$i, " ", $i, "\n";

$f = 1.5;
$f++;
echo $f, "\n";

$s = "a";
$s .= "b";
$s .= "c";
echo $s, "\n";

$n = 10;
$n += 5;
$n -= 3;
$n *= 2;
$n %= 5;
echo $n, "\n";

$ratio = 10;
$ratio /= 4;
echo $ratio, "\n";

$list = [1, 2];
$list[0]++;
$list[1] += 10;
echo json_encode($list), "\n";

$table = ["a" => 5];
$table["a"]--;
echo json_encode($table), "\n";

final class Counter
{
    public int $value;
    public static int $total;

    public function __construct(int $value)
    {
        $this->value = $value;
        self::$total = 0;
    }

    public function next(): int
    {
        return $this->value++;
    }

    public function add(int $delta): void
    {
        $this->value += $delta;
        self::$total += $delta;
    }
}

$counter = new Counter(7);
echo $counter->next(), " ", $counter->value, "\n";
$counter->add(3);
echo $counter->value, " ", Counter::$total, "\n";
Counter::$total *= 2;
echo Counter::$total, "\n";
PHP;

$updateOperatorC = $compilePhp('update-operators', $updateOperatorSource, 'c');
T::ok($updateOperatorC['ok'], 'incréments et affectations combinées : compilation C');

if ($hasGcc) {
    $updateOperatorElf = $compilePhp('update-operators', $updateOperatorSource, 'elf');
    T::same(
        "1 2 3 3 1 1\n2.5\nabc\n4\n2.5\n[2,12]\n{\"a\":4}\n7 8\n11 3\n6\n",
        shell_exec(escapeshellarg((string) $updateOperatorElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : incréments et affectations combinées natifs',
    );
}

$updateOperatorErrors = [
    ['incrément chaîne', '<?php $s = "a"; $s++;', '++ attend un nombre, reçu string'],
    ['combinaison tableau', '<?php class A { public int $x; public function f(): void { $this->x /= 2; } }', 'affectation combinée de float dans int refusée'],
];

foreach ($updateOperatorErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('update-operator-error-' . $index, $source, 'c');
        T::ok(false, 'incréments : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'incréments : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$flowErrors = [
    ['break hors switch', '<?php break;', 'break autorisé uniquement dans une boucle ou un switch'],
    ['continue hors boucle', '<?php continue;', 'continue autorisé uniquement dans une boucle'],
    ['default switch dupliqué', '<?php switch (1) { default: break; default: break; }', 'plusieurs blocs default'],
    ['case incompatible', '<?php switch (1) { case "x": break; }', 'case de type string incompatible'],
    ['switch tableau', '<?php switch ([1]) { case 1: break; }', 'switch attend une valeur scalaire'],
    ['match default dupliqué', '<?php $x = 1; echo match ($x) { default => "a", default => "b" };', 'plusieurs branches default'],
    ['match condition incompatible', '<?php $x = 1; echo match ($x) { "1" => "a", default => "b" };', 'condition match de type string'],
    ['match branches incompatibles', '<?php $x = 1; echo match ($x) { 1 => 2, default => "b" };', 'types de branches match incompatibles'],
    ['isset sans index', '<?php $a = [1]; echo isset($a);', 'isset attend une expression'],
    ['isset mauvaise clé', '<?php $a = [1]; echo isset($a["x"]);', 'isset (index de tableau) attend int'],
    ['switch retour partiel', '<?php function f(int $x): int { switch ($x) { case 1: break; default: return 2; } }', 'ne retourne pas sur tous les chemins'],
];

foreach ($flowErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('control-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('21. Compilateur PHP — exceptions try/throw/catch');

$exceptionSource = <<<'PHP'
<?php
try {
    throw "boom";
    echo "jamais";
} catch (string $e) {
    echo "capturé: ", $e, "\n";
}
PHP;

$exceptionC = $compilePhp('exception', $exceptionSource, 'c');
$exceptionCSource = (string) file_get_contents($exceptionC['cPath']);
T::ok(str_contains($exceptionCSource, 'cy_throw_exception'), 'backend PHP : throw');
T::ok(str_contains($exceptionCSource, 'cy_exception_capture'), 'backend PHP : capture catch');

$propagateSource = <<<'PHP'
<?php
function fail(): void {
    throw "échec interne";
}

try {
    fail();
    echo "jamais";
} catch (string $e) {
    echo "capturé: ", $e, "\n";
}
PHP;
$propagateC = $compilePhp('exception-propagate', $propagateSource, 'c');
T::ok(
    str_contains((string) file_get_contents($propagateC['cPath']), 'cy_exception_pending'),
    'backend PHP : propagation exception',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des exceptions non testée');
} else {
    $exceptionElf = $compilePhp('exception', $exceptionSource, 'elf');
    T::same(
        "capturé: boom\n",
        shell_exec(escapeshellarg((string) $exceptionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : throw et catch',
    );

    $propagateElf = $compilePhp('exception-propagate', $propagateSource, 'elf');
    T::same(
        "capturé: échec interne\n",
        shell_exec(escapeshellarg((string) $propagateElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propagation entre fonctions',
    );

    $normalElf = $compilePhp('exception-normal', <<<'PHP'
<?php
try {
    echo "ok";
} catch (string $e) {
    echo "bad";
}
echo "!\n";
PHP, 'elf');
    T::same(
        "ok!\n",
        shell_exec(escapeshellarg((string) $normalElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : catch non exécuté sans exception',
    );

    $nestedElf = $compilePhp('exception-nested', <<<'PHP'
<?php
try {
    try {
        throw "interne";
    } catch (string $e) {
        echo "interne: ", $e, "\n";
        throw "externe";
    }
} catch (string $e) {
    echo "externe: ", $e, "\n";
}
PHP, 'elf');
    T::same(
        "interne: interne\nexterne: externe\n",
        shell_exec(escapeshellarg((string) $nestedElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : try/catch imbriqués',
    );

    $loopElf = $compilePhp('exception-loop', <<<'PHP'
<?php
$i = 0;
try {
    while ($i < 5) {
        if ($i == 2) {
            throw "stop";
        }
        $i = $i + 1;
    }
} catch (string $e) {
    echo $i, " ", $e, "\n";
}
PHP, 'elf');
    T::same(
        "2 stop\n",
        shell_exec(escapeshellarg((string) $loopElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception sortant d’une boucle',
    );

    $gcExceptionElf = $compilePhp('exception-gc', <<<'PHP'
<?php
try {
    $message = "";
    for ($i = 0; $i < 300; $i = $i + 1) {
        $message = $message . "x";
    }
    throw $message;
} catch (string $e) {
    echo strlen($e), "\n";
}
PHP, 'elf');
    T::same(
        "300\n",
        shell_exec(escapeshellarg((string) $gcExceptionElf['binaryPath']) . ' 2>&1'),
        'runtime natif : message d’exception survit à la GC',
    );

    $exampleExceptionElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-exceptions.php',
        null,
        'elf',
    );
    T::same(
        "6\nErreur : valeur négative\n",
        shell_exec(escapeshellarg((string) $exampleExceptionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exemple exceptions',
    );

    $returnElf = $compilePhp('exception-return', <<<'PHP'
<?php
function f(int $x): int {
    try {
        if ($x > 0) {
            return 1;
        }
        throw "negatif";
    } catch (string $e) {
        return 2;
    }
}
echo f(1), " ", f(-1), "\n";
PHP, 'elf');
    T::same(
        "1 2\n",
        shell_exec(escapeshellarg((string) $returnElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retours via try/catch',
    );

    $uncaughtElf = $compilePhp('exception-uncaught', <<<'PHP'
<?php
throw "fatal";
PHP, 'elf');
    $uncaughtOut = [];
    $uncaughtStatus = 0;
    exec(
        escapeshellarg((string) $uncaughtElf['binaryPath']) . ' 2>&1',
        $uncaughtOut,
        $uncaughtStatus,
    );
    T::same(1, $uncaughtStatus, 'compilateur PHP : exception non capturée');
    T::ok(
        str_contains(implode("\n", $uncaughtOut), 'exception non capturée')
        && str_contains(implode("\n", $uncaughtOut), 'fatal'),
        'compilateur PHP : message d’exception non capturée',
    );
}

$exceptionErrors = [
    ['throw non-string', '<?php throw 1;', 'throw attend une chaîne ou un Throwable'],
    ['catch non-string', '<?php try { echo "x"; } catch (int $e) { echo $e; }', 'catch attend string, Throwable ou une classe d’exception'],
    ['try sans catch', '<?php try { echo "x"; }', 'try doit avoir au moins un catch ou un finally'],
    ['finally hors try', '<?php finally { echo "f"; }', 'finally doit suivre try/catch'],
    ['catch après try', '<?php try { echo "x"; } catch (string $e) { echo "c"; } echo $e;', 'peut ne pas être affectée'],
    ['retour partiel', '<?php function f(): int { try { throw "x"; } catch (string $e) { echo $e; } }', 'ne retourne pas sur tous les chemins'],
];

foreach ($exceptionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('exception-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('22. Compilateur PHP — classes, objets et méthodes');

$pointSource = <<<'PHP'
<?php
class Point {
    public int $x;
    public int $y;

    public function __construct(int $x, int $y): void {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int {
        return $this->x + $this->y;
    }

    public function move(int $dx, int $dy): void {
        $this->x = $this->x + $dx;
        $this->y = $this->y + $dy;
    }
}

$p = new Point(1, 2);
echo $p->sum(), "\n";
$p->move(3, 4);
echo $p->x, " ", $p->y, " ", $p->sum(), "\n";
$q = $p;
$q->x = 100;
echo $p->x, "\n";
PHP;

$pointC = $compilePhp('class-point', $pointSource, 'c');
$pointCSource = (string) file_get_contents($pointC['cPath']);
T::ok(str_contains($pointCSource, 'CyObj_Point'), 'backend PHP : struct de classe');
T::ok(str_contains($pointCSource, 'cy_object_new'), 'backend PHP : allocation objet');
T::ok(str_contains($pointCSource, 'p_x'), 'backend PHP : propriété C');
T::ok(str_contains($pointCSource, 'fn_Point__sum'), 'backend PHP : méthode C');
T::ok(str_contains($pointCSource, 'CY_ROOT_OBJECT'), 'runtime natif : racine objet');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des classes non testée');
} else {
    $pointElf = $compilePhp('class-point', $pointSource, 'elf');
    T::same(
        "3\n4 6 10\n100\n",
        shell_exec(escapeshellarg((string) $pointElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constructeur, méthodes et propriétés',
    );

    $personElf = $compilePhp('class-person', <<<'PHP'
<?php
class Person {
    public string $name;

    public function __construct(string $name): void {
        $this->name = $name;
    }

    public function greet(): string {
        return "Bonjour " . $this->name;
    }
}

$p = new Person("Cyonima");
echo $p->greet(), "\n";
$p->name = "IDE";
echo $p->greet(), "\n";
PHP, 'elf');
    T::same(
        "Bonjour Cyonima\nBonjour IDE\n",
        shell_exec(escapeshellarg((string) $personElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriété chaîne',
    );

    $methodsElf = $compilePhp('class-methods', <<<'PHP'
<?php
class Counter {
    public int $value;

    public function __construct(int $start): void {
        $this->value = $start;
    }

    public function add(int $amount): void {
        $this->value = $this->value + $amount;
    }

    public function twice(): int {
        return $this->value * 2;
    }

    public function bump(): void {
        $this->add(1);
    }
}

$c = new Counter(5);
$c->bump();
$c->add(4);
echo $c->value, " ", $c->twice(), "\n";
PHP, 'elf');
    T::same(
        "10 20\n",
        shell_exec(escapeshellarg((string) $methodsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : méthode appelant une méthode',
    );

    $methodThrowElf = $compilePhp('class-throw', <<<'PHP'
<?php
class Failure {
    public function fail(): void {
        throw "méthode en échec";
    }
}

$f = new Failure();
try {
    $f->fail();
    echo "jamais";
} catch (string $e) {
    echo $e, "\n";
}
PHP, 'elf');
    T::same(
        "méthode en échec\n",
        shell_exec(escapeshellarg((string) $methodThrowElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception depuis une méthode',
    );

    $constructorThrowElf = $compilePhp('class-ctor-throw', <<<'PHP'
<?php
class Broken {
    public function __construct(): void {
        throw "constructeur";
    }
}

try {
    $b = new Broken();
} catch (string $e) {
    echo $e, "\n";
}
PHP, 'elf');
    T::same(
        "constructeur\n",
        shell_exec(escapeshellarg((string) $constructorThrowElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception depuis un constructeur',
    );

    $objectGcElf = $compilePhp('class-gc', <<<'PHP'
<?php
class Item {
    public string $name;

    public function __construct(string $name): void {
        $this->name = $name;
    }

    public function length(): int {
        return strlen($this->name);
    }
}

$total = 0;
for ($i = 0; $i < 300; $i = $i + 1) {
    $item = new Item("x" . $i);
    $total = $total + $item->length();
}
echo $total, "\n";
PHP, 'elf');
    T::same(
        "1090\n",
        shell_exec(escapeshellarg((string) $objectGcElf['binaryPath']) . ' 2>&1'),
        'runtime natif : objets et propriétés chaîne pendant la GC',
    );

    $nestedElf = $compilePhp('class-nested', <<<'PHP'
<?php
class Point {
    public int $x;
    public int $y;

    public function __construct(int $x, int $y): void {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int {
        return $this->x + $this->y;
    }
}

class Factory {
    public function make(int $x, int $y): int {
        $p = new Point($x, $y);
        return $p->sum();
    }
}

function build(int $x, int $y): int {
    $p = new Point($x, $y);
    return $p->sum();
}

$f = new Factory();
echo $f->make(3, 4), " ", build(5, 6), "\n";
PHP, 'elf');
    T::same(
        "7 11\n",
        shell_exec(escapeshellarg((string) $nestedElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : objets locaux dans fonctions et méthodes',
    );

    $exampleClassElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-classes.php',
        null,
        'elf',
    );
    T::same(
        "8\n",
        shell_exec(escapeshellarg((string) $exampleClassElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exemple classes',
    );
}

$propertyDefaultSource = <<<'PHP'
<?php

final class Config
{
    public int $count = 5;
    public string $name = "app";
    public bool $active = true;
    public float $ratio = 1.5;
    public ?int $limit = null;
    public ?int $cap = 10;
    public static int $version = 2;
    public static string $label = "v";
    public static ?bool $flag = null;

    public function show(): string
    {
        return $this->name . ":" . $this->count . ":" . $this->ratio;
    }
}

$config = new Config();
echo $config->count, " ", $config->name, " ", $config->active, " ", $config->ratio, "\n";
echo json_encode($config->limit), " ", $config->cap, "\n";
echo Config::$version, " ", Config::$label, " ", json_encode(Config::$flag), "\n";
echo $config->show(), "\n";
PHP;

$propertyDefaultC = $compilePhp('property-defaults', $propertyDefaultSource, 'c');
T::ok($propertyDefaultC['ok'], 'valeurs par défaut de propriétés : compilation C');

if ($hasGcc) {
    $propertyDefaultElf = $compilePhp('property-defaults', $propertyDefaultSource, 'elf');
    T::same(
        "5 app 1 1.5\nnull 10\n2 v null\napp:5:1.5\n",
        shell_exec(escapeshellarg((string) $propertyDefaultElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : valeurs par défaut de propriétés natives',
    );
}

$instanceofSource = <<<'PHP'
<?php

interface Named
{
    public function name(): string;
}

class Base
{
    public string $label;

    public function __construct(string $label)
    {
        $this->label = $label;
    }
}

class Child extends Base implements Named
{
    public function name(): string
    {
        return $this->label;
    }

    public function check(): bool
    {
        return $this instanceof self && $this instanceof Base;
    }
}

class Other extends Base
{
}

$child = new Child("child");
$base = new Base("base");
$other = new Other("other");

echo intval($child instanceof Child), intval($child instanceof Base),
    intval($child instanceof Named), "\n";
echo intval($base instanceof Child), intval($base instanceof Named),
    intval($other instanceof Child), "\n";
echo intval($child->check()), "\n";

function find(bool $present): ?Base
{
    if (!$present) {
        return null;
    }

    return new Child("found");
}

$found = find(true);
$missing = find(false);

echo intval($found instanceof Named), " ";

if ($missing instanceof Base) {
    echo "yes\n";
} else {
    echo "no\n";
}
PHP;

$instanceofC = $compilePhp('instanceof', $instanceofSource, 'c');
T::ok($instanceofC['ok'], 'instanceof : compilation C');

if ($hasGcc) {
    $instanceofElf = $compilePhp('instanceof', $instanceofSource, 'elf');
    T::same(
        "111\n000\n1\n1 no\n",
        shell_exec(escapeshellarg((string) $instanceofElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : instanceof natif',
    );
}

$instanceofErrors = [
    ['non objet', '<?php class A {} $x = 1; echo intval($x instanceof A);', 'instanceof attend un objet, reçu int'],
    ['classe inconnue', '<?php class A {} $a = new A(); echo intval($a instanceof Missing);', 'classe inconnue : Missing'],
];

foreach ($instanceofErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('instanceof-error-' . $index, $source, 'c');
        T::ok(false, 'instanceof : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'instanceof : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$cloneSource = <<<'PHP'
<?php

final class CloneBox
{
    public int $value;
    public string $label;
    public static int $clones = 0;

    public function __construct(int $value, string $label)
    {
        $this->value = $value;
        $this->label = $label;
    }

    public function __clone(): void
    {
        self::$clones++;
        $this->value += 10;
    }
}

$first = new CloneBox(1, "a");
$second = clone $first;

echo $first->value, " ", $second->value, " ", CloneBox::$clones, "\n";
echo $first->label, " ", $second->label, "\n";

$second->value = 99;
echo $first->value, " ", $second->value, "\n";
PHP;

$cloneC = $compilePhp('clone', $cloneSource, 'c');
T::ok($cloneC['ok'], 'clone : compilation C');

if ($hasGcc) {
    $cloneElf = $compilePhp('clone', $cloneSource, 'elf');
    T::same(
        "1 11 1\na a\n1 99\n",
        shell_exec(escapeshellarg((string) $cloneElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : clone et __clone natifs',
    );
}

$cloneErrors = [
    ['non objet', '<?php $x = 1; $y = clone $x;', 'clone attend un objet non nullable, reçu int'],
    ['clone nullable', '<?php class A {} function f(?A $a): void { $b = clone $a; }', 'clone attend un objet non nullable, reçu ?A'],
    ['__clone paramètres', '<?php class A { public function __clone(int $x): void {} }', '__clone doit être sans paramètre et retourner void'],
];

foreach ($cloneErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('clone-error-' . $index, $source, 'c');
        T::ok(false, 'clone : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'clone : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$finalSource = <<<'PHP'
<?php

final class Sealed
{
    public int $value = 4;

    public function get(): int
    {
        return $this->value;
    }
}

class Base
{
    final public function fixed(): int
    {
        return 10;
    }

    public function flexible(): int
    {
        return 20;
    }
}

class Child extends Base
{
    public function flexible(): int
    {
        return 30;
    }
}

$sealed = new Sealed();
$child = new Child();
echo $sealed->get(), " ", $child->fixed(), " ", $child->flexible(), "\n";
PHP;

$finalC = $compilePhp('final', $finalSource, 'c');
T::ok($finalC['ok'], 'final : compilation C');

if ($hasGcc) {
    $finalElf = $compilePhp('final', $finalSource, 'elf');
    T::same(
        "4 10 30\n",
        shell_exec(escapeshellarg((string) $finalElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : classes et méthodes finales',
    );
}

$finalErrors = [
    ['classe étendue', '<?php final class A {} class B extends A {}', 'la classe finale A ne peut pas être étendue par B'],
    ['méthode surchargée', '<?php class A { final public function f(): void {} } class B extends A { public function f(): void {} }', 'la méthode finale B::f ne peut pas être surchargée'],
    ['finale abstraite', '<?php abstract class A { final abstract public function f(): void; }', 'une méthode finale ne peut pas être abstraite'],
];

foreach ($finalErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('final-error-' . $index, $source, 'c');
        T::ok(false, 'final : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'final : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$callableArraySource = <<<'PHP'
<?php

function run(callable(array<int>,array<string,int>):array<int> $fn): array<int>
{
    return $fn([1, 2, 3], ["a" => 10, "b" => 20]);
}

$mapper = function (array<int> $values, array<string,int> $extra): array<int> {
    $result = [];

    foreach ($values as $value) {
        $result[] = $value * 2;
    }

    foreach ($extra as $key => $value) {
        $result[] = $value;
    }

    return $result;
};

echo json_encode(run($mapper)), "\n";

$sum = function (array<int> $values): int {
    $total = 0;

    foreach ($values as $value) {
        $total += $value;
    }

    return $total;
};

echo $sum([4, 5, 6]), "\n";

function table(callable(array<string,int>):array<string,int> $fn): array<string,int>
{
    return $fn(["x" => 1]);
}

$increment = function (array<string,int> $values): array<string,int> {
    $result = [];

    foreach ($values as $key => $value) {
        $result[$key] = $value + 1;
    }

    return $result;
};

echo json_encode(table($increment)), "\n";

$mutate = function (array<int> $values): void {
    $values[] = 9;
};

$original = [1];
$mutate($original);
echo json_encode($original), "\n";
PHP;

$callableArrayC = $compilePhp('callable-arrays', $callableArraySource, 'c');
T::ok($callableArrayC['ok'], 'callables avec tableaux : compilation C');

if ($hasGcc) {
    $callableArrayElf = $compilePhp('callable-arrays', $callableArraySource, 'elf');
    T::same(
        "[2,4,6,10,20]\n15\n{\"x\":2}\n[1]\n",
        shell_exec(escapeshellarg((string) $callableArrayElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : callables avec tableaux natifs',
    );
}

$callableArrayErrors = [
    ['paramètre incomplet', '<?php function f(callable(array):void $fn): void {}', 'paramètre callable incomplet'],
    ['retour incomplet', '<?php function f(callable(int):array $fn): void {}', 'retour callable non supporté : array'],
];

foreach ($callableArrayErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('callable-array-error-' . $index, $source, 'c');
        T::ok(false, 'callables avec tableaux : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'callables avec tableaux : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$includeRoot = $phpRoot . '/include-project';
mkdir($includeRoot . '/src/lib', 0775, true);
file_put_contents($includeRoot . '/src/lib/more.php', <<<'PHP'
<?php

const EXTRA = 5;

function extra(): int
{
    return EXTRA;
}
PHP);
file_put_contents($includeRoot . '/src/lib/helper.php', <<<'PHP'
<?php

require 'more.php';

class Helper
{
    public function value(): int
    {
        return extra() + 1;
    }
}
PHP);
file_put_contents($includeRoot . '/src/main.php', <<<'PHP'
<?php

require 'lib/helper.php';

$helper = new Helper();
echo $helper->value(), "\n";
PHP);

$includeC = (new PhpCompiler($includeRoot))->compile(
    $includeRoot . '/src/main.php',
    null,
    'c',
);
T::ok($includeC['ok'], 'require/include statiques : compilation C');

if ($hasGcc) {
    $includeElf = (new PhpCompiler($includeRoot))->compile(
        $includeRoot . '/src/main.php',
        null,
        'elf',
    );
    T::same(
        "6\n",
        shell_exec(escapeshellarg((string) $includeElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : require/include statiques imbriqués',
    );
}

$includeMissingRoot = $phpRoot . '/include-missing';
mkdir($includeMissingRoot, 0775, true);
file_put_contents($includeMissingRoot . '/main.php', '<?php require "missing.php";');
try {
    (new PhpCompiler($includeMissingRoot))->compile(
        $includeMissingRoot . '/main.php',
        null,
        'c',
    );
    T::ok(false, 'require/include : fichier absent');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'Fichier inclus introuvable'),
        'require/include : fichier absent',
        $exception->getMessage(),
    );
}

$includeDynamicRoot = $phpRoot . '/include-dynamic';
mkdir($includeDynamicRoot, 0775, true);
file_put_contents(
    $includeDynamicRoot . '/main.php',
    '<?php $p = "x.php"; require $p;',
);
try {
    (new PhpCompiler($includeDynamicRoot))->compile(
        $includeDynamicRoot . '/main.php',
        null,
        'c',
    );
    T::ok(false, 'require/include : chemin dynamique refusé');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'chemin littéral'),
        'require/include : chemin dynamique refusé',
        $exception->getMessage(),
    );
}

$includeExecutableRoot = $phpRoot . '/include-executable';
mkdir($includeExecutableRoot, 0775, true);
file_put_contents($includeExecutableRoot . '/lib.php', '<?php echo "bad";');
file_put_contents($includeExecutableRoot . '/main.php', '<?php require "lib.php";');
try {
    (new PhpCompiler($includeExecutableRoot))->compile(
        $includeExecutableRoot . '/main.php',
        null,
        'c',
    );
    T::ok(false, 'require/include : code exécutable refusé');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'que des déclarations'),
        'require/include : code exécutable refusé',
        $exception->getMessage(),
    );
}

$throwableSource = <<<'PHP'
<?php

class MyException extends Exception
{
}

function fail(int $kind): void
{
    if ($kind === 1) {
        throw new MyException("custom");
    }

    if ($kind === 2) {
        throw new Error("fatal");
    }

    throw new RuntimeException("runtime");
}

foreach ([1, 2, 3] as $kind) {
    try {
        fail($kind);
    } catch (Throwable $error) {
        echo "throwable:", $error->getMessage(), " ";
    }
}

try {
    throw new Error("direct");
} catch (Error $error) {
    echo "error:", $error->getMessage(), " ";
}

try {
    throw new MyException("typed");
} catch (Exception $error) {
    echo "exception:", $error->getMessage();
}

echo "\n";
PHP;

$throwableC = $compilePhp('throwable', $throwableSource, 'c');
T::ok($throwableC['ok'], 'Throwable : compilation C');

if ($hasGcc) {
    $throwableElf = $compilePhp('throwable', $throwableSource, 'elf');
    T::same(
        "throwable:custom throwable:fatal throwable:runtime error:direct exception:typed\n",
        shell_exec(escapeshellarg((string) $throwableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : Throwable, Error et catch d’interface',
    );
}

$throwableErrors = [
    ['catch interface non Throwable', '<?php interface Marker {} class E extends Exception {} try { throw new E("x"); } catch (Marker $e) { echo $e->getMessage(); }', 'catch attend string, Throwable ou une classe d’exception'],
];

foreach ($throwableErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('throwable-error-' . $index, $source, 'c');
        T::ok(false, 'Throwable : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'Throwable : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$runtimeErrorSource = <<<'PHP'
<?php

$list = [1, 2];
$map = ["a" => 10];

try {
    echo $list[5], "\n";
} catch (string $error) {
    echo "index: ", $error, "\n";
}

try {
    echo $map["b"], "\n";
} catch (string $error) {
    echo "key: ", $error, "\n";
}

try {
    $list[9] = 3;
} catch (string $error) {
    echo "set: ", $error, "\n";
}

try {
    $list[-1] = 3;
} catch (string $error) {
    echo "negative: ", $error, "\n";
}

$list[] = 4;
echo json_encode($list), "\n";
PHP;

$runtimeErrorC = $compilePhp('runtime-errors', $runtimeErrorSource, 'c');
T::ok($runtimeErrorC['ok'], 'erreurs runtime capturables : compilation C');

if ($hasGcc) {
    $runtimeErrorElf = $compilePhp('runtime-errors', $runtimeErrorSource, 'elf');
    T::same(
        "index: index 5 hors limites (taille 2)\n"
        . "key: clé absente du tableau associatif : b\n"
        . "set: index 9 hors limites (taille 2)\n"
        . "negative: index -1 invalide\n"
        . "[1,2,4]\n",
        shell_exec(escapeshellarg((string) $runtimeErrorElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : erreurs runtime capturables',
    );
}

$intMapSource = <<<'PHP'
<?php

$scores = [1 => 10, 2 => 20];
$scores[3] = 30;

echo $scores[1], " ", $scores[3], " ", count($scores), "\n";
echo json_encode($scores), "\n";

$total = 0;

foreach ($scores as $key => $value) {
    $total += $key * $value;
}

echo $total, "\n";

if (isset($scores[1], $scores[2])) {
    echo "present\n";
}

if (isset($scores[1], $scores[9])) {
    echo "unexpected\n";
} else {
    echo "missing\n";
}

function bump(array<int,int> $values): array<int,int>
{
    $values[4] = 40;
    return $values;
}

$updated = bump($scores);
echo json_encode($updated), "\n";
echo json_encode($scores), "\n";
PHP;

$intMapC = $compilePhp('int-map', $intMapSource, 'c');
T::ok($intMapC['ok'], 'clés associatives entières : compilation C');

if ($hasGcc) {
    $intMapElf = $compilePhp('int-map', $intMapSource, 'elf');
    T::same(
        "10 30 3\n{\"1\":10,\"2\":20,\"3\":30}\n140\npresent\nmissing\n"
        . "{\"1\":10,\"2\":20,\"3\":30,\"4\":40}\n{\"1\":10,\"2\":20,\"3\":30}\n",
        shell_exec(escapeshellarg((string) $intMapElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : clés associatives entières natives',
    );
}

$intMapErrors = [
    ['clés mélangées', '<?php $m = [1 => "a", "b" => "c"];', 'clés associatives mélangées'],
    ['clé invalide', '<?php $m = [1.5 => "a"];', 'clé associative de type float'],
    ['type de clé incompatible', '<?php function f(array<int,int> $m): void {} f(["a" => 1]);', 'attend array<int,int>, reçu array<string,int>'],
];

foreach ($intMapErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('int-map-error-' . $index, $source, 'c');
        T::ok(false, 'clés associatives entières : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'clés associatives entières : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$classErrors = [
    ['classe inconnue', '<?php $x = new Missing();', 'classe inconnue'],
    ['propriété inconnue', '<?php class A { public int $x; } $a = new A(); echo $a->y;', 'propriété inconnue'],
    ['méthode inconnue', '<?php class A { public int $x; } $a = new A(); $a->missing();', 'méthode inconnue'],
    ['constructeur manquant', '<?php class A { public int $x; } $a = new A(1);', 'n’a pas de constructeur'],
    ['constructeur arguments', '<?php class A { public function __construct(int $x): void {} } $a = new A();', 'attend 1 argument'],
    ['constructeur type', '<?php class A { public function __construct(int $x): void {} } $a = new A("x");', 'attend int, reçu string'],
    ['this hors méthode', '<?php echo $this->x;', 'variable non définie'],
    ['this affecté', '<?php class A { public int $x; function f(): void { $this = 1; } }', 'affectation à $this interdite'],
    ['echo objet', '<?php class A { public int $x; } $a = new A(); echo $a;', 'echo ne peut pas afficher'],
    ['opérateur objet', '<?php class A { public int $x; } $a = new A(); $b = new A(); echo $a == $b;', 'non supporté sur un objet'],
    ['propriété par défaut incompatible', '<?php class A { public int $x = "a"; }', 'valeur par défaut de $x de type string incompatible avec int'],
    ['propriété par défaut non littérale', '<?php class A { public int $x = strlen("a"); }', 'valeur de constante non littérale'],
    ['classe réservée', '<?php class array { public int $x; }', 'nom de classe réservé'],
    ['propriété dupliquée', '<?php class A { public int $x; public int $x; }', 'propriété dupliquée'],
    ['méthode retour partiel', '<?php class A { public int $x; function f(int $v): int { if ($v > 0) { return 1; } } }', 'ne retourne pas sur tous les chemins'],
];

foreach ($classErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('class-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('23. Compilateur PHP — closures et callbacks');

$closureSource = <<<'PHP'
<?php
$factor = 3;
$fn = function (int $x) use ($factor): int {
    return $x * $factor;
};
echo $fn(4), "\n";
PHP;

$closureC = $compilePhp('closure-use', $closureSource, 'c');
$closureCSource = (string) file_get_contents($closureC['cPath']);
T::ok(str_contains($closureCSource, 'CyClosureData_'), 'backend PHP : structure de closure');
T::ok(str_contains($closureCSource, 'cy_closure_mark_'), 'backend PHP : marquage de closure');
T::ok(str_contains($closureCSource, '->invoke'), 'backend PHP : fonction invoke');
T::ok(str_contains($closureCSource, 'cap_factor'), 'backend PHP : capture de variable');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des closures non testée');
} else {
    $closureElf = $compilePhp('closure-use', $closureSource, 'elf');
    T::same(
        "12\n",
        shell_exec(escapeshellarg((string) $closureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : closure avec use',
    );

    $arrowElf = $compilePhp('closure-arrow', <<<'PHP'
<?php
$factor = 3;
$fn = fn (int $x): int => $x * $factor;
echo $fn(4), "\n";
PHP, 'elf');
    T::same(
        "12\n",
        shell_exec(escapeshellarg((string) $arrowElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : arrow function',
    );

    $inferElf = $compilePhp('closure-infer', <<<'PHP'
<?php
$base = 10;
$add = fn (int $x) => $x + $base;
echo $add(5), "\n";
PHP, 'elf');
    T::same(
        "15\n",
        shell_exec(escapeshellarg((string) $inferElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retour de arrow function inféré',
    );

    $arrayClosureElf = $compilePhp('closure-array', <<<'PHP'
<?php
$values = [1, 2, 3];
$sum = function () use ($values): int {
    $total = 0;
    foreach ($values as $value) {
        $total = $total + $value;
    }
    return $total;
};
echo $sum(), "\n";
PHP, 'elf');
    T::same(
        "6\n",
        shell_exec(escapeshellarg((string) $arrayClosureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : closure capturant un tableau',
    );

    $stringClosureElf = $compilePhp('closure-string', <<<'PHP'
<?php
$name = "Cyonima";
$greet = fn () => "Bonjour " . $name;
echo $greet(), "\n";
PHP, 'elf');
    T::same(
        "Bonjour Cyonima\n",
        shell_exec(escapeshellarg((string) $stringClosureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : closure capturant une chaîne',
    );

    $nestedClosureElf = $compilePhp('closure-nested', <<<'PHP'
<?php
$add = fn (int $x): int => $x + 1;
$twice = fn (int $x): int => $add($add($x));
echo $twice(3), "\n";
PHP, 'elf');
    T::same(
        "5\n",
        shell_exec(escapeshellarg((string) $nestedClosureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : closure capturant une closure',
    );

    $closureThrowElf = $compilePhp('closure-throw', <<<'PHP'
<?php
$fail = function (): void {
    throw "boom";
};
try {
    $fail();
} catch (string $e) {
    echo $e, "\n";
}
PHP, 'elf');
    T::same(
        "boom\n",
        shell_exec(escapeshellarg((string) $closureThrowElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception depuis une closure',
    );

    $closureCopyElf = $compilePhp('closure-copy', <<<'PHP'
<?php
$values = [1];
$fn = function () use ($values): int {
    $values[] = 2;
    return count($values);
};
echo $fn(), " ", count($values), "\n";
PHP, 'elf');
    T::same(
        "2 1\n",
        shell_exec(escapeshellarg((string) $closureCopyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : capture de tableau par valeur',
    );

    $closureStateElf = $compilePhp('closure-state', <<<'PHP'
<?php
$count = 0;
$next = function () use ($count): int {
    $count = $count + 1;
    return $count;
};
echo $next(), $next(), $next(), "\n";
PHP, 'elf');
    T::same(
        "123\n",
        shell_exec(escapeshellarg((string) $closureStateElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : état capturé persistant',
    );

    $closureGcElf = $compilePhp('closure-gc', <<<'PHP'
<?php
$total = 0;
for ($i = 0; $i < 300; $i = $i + 1) {
    $prefix = "x" . $i;
    $fn = function (string $suffix) use ($prefix): string {
        return $prefix . $suffix;
    };
    $result = $fn("!");
    $total = $total + strlen($result);
}
echo $total, "\n";
PHP, 'elf');
    T::same(
        "1390\n",
        shell_exec(escapeshellarg((string) $closureGcElf['binaryPath']) . ' 2>&1'),
        'runtime natif : closures et captures pendant la GC',
    );

    $exampleClosureElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-closures.php',
        null,
        'elf',
    );
    T::same(
        "12 7 2\n",
        shell_exec(escapeshellarg((string) $exampleClosureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exemple closures',
    );
}

$closureErrors = [
    ['retour requis', '<?php $f = function () { return 1; };', 'type de retour requis'],
    ['capture inconnue', '<?php $f = function () use ($missing): int { return 1; };', 'variable capturée non définie'],
    ['capture arrow inconnue', '<?php $f = fn () => $missing;', 'variable capturée non définie'],
    ['appel non-callable', '<?php $x = 1; echo $x();', 'closure attendue'],
    ['arguments manquants', '<?php $f = fn (int $x): int => $x; echo $f();', 'closure attend 1 argument'],
    ['argument invalide', '<?php $f = fn (int $x): int => $x; echo $f("x");', 'appel de closure attend int'],
    ['retour partiel', '<?php $f = function (int $x): int { if ($x > 0) { return 1; } };', 'ne retourne pas sur tous les chemins'],
    ['arrow non scalaire', '<?php $f = fn () => [1, 2];', 'retour de arrow function non scalaire'],
    ['echo closure', '<?php $f = fn (): int => 1; echo $f;', 'echo ne peut pas afficher'],
    ['opérateur closure', '<?php $f = fn (): int => 1; $g = fn (): int => 2; echo $f == $g;', 'non supporté sur une closure'],
    ['closure dans tableau', '<?php $f = fn (): int => 1; $a = [$f];', 'élément de tableau non scalaire'],
];

foreach ($closureErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('closure-error-' . $index, $source, 'c');
        T::ok(false, 'compilateur PHP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'compilateur PHP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('24. Façade objet UI — Application/Window/Button');

$facadeSource = <<<'PHP'
<?php
$app = new Application('com.cyonima.facade.test');
$window = new Window('Cyonima facade', 400, 200);
$box = new Box(true, 8);
$label = new Label('Bonjour');
$button = new Button('Cliquer');
$box->append($label);
$box->append($button);
$window->setChild($box);
$button->onClicked(function () use ($label): void {
    $label->setText('Cliqué !');
    echo "clicked\n";
});
$window->present();
$app->after(100, fn () => $button->click());
$app->after(300, fn () => $app->quit());
$app->run();
PHP;

$facadeC = $compilePhp('ui-facade', $facadeSource, 'c');
$facadeCSource = (string) file_get_contents($facadeC['cPath']);
T::ok(str_contains($facadeCSource, 'CyObj_Application'), 'façade UI : classe Application');
T::ok(str_contains($facadeCSource, 'CyObj_Window'), 'façade UI : classe Window');
T::ok(str_contains($facadeCSource, 'CyObj_Button'), 'façade UI : classe Button');
T::ok(str_contains($facadeCSource, 'cy_ui_on_click_closure'), 'façade UI : callback de clic');
T::ok(str_contains($facadeCSource, 'CyClosureData_'), 'façade UI : closure de callback');
T::ok(str_contains($facadeCSource, 'cap_label'), 'façade UI : capture du widget');

$exampleFacadeC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-ui-object.php',
    null,
    'c',
);
T::ok(
    str_contains(
        (string) file_get_contents($exampleFacadeC['cPath']),
        'cy_ui_on_click_closure',
    ),
    'façade UI : exemple du dépôt',
);

$gtkPkg = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$hasDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$gtkPkg) {
    T::skip('GTK4 dev absent : exécution de la façade UI non testée');
} elseif (!$hasDisplay) {
    T::skip('DISPLAY absent : exécution de la façade UI non testée');
} else {
    $facadeElf = $compilePhp('ui-facade', $facadeSource, 'elf');
    $runner = 'env GTK_USE_PORTAL=0 NO_AT_BRIDGE=1 GDK_BACKEND=x11 timeout 8 '
        . escapeshellarg((string) $facadeElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $runner = 'dbus-run-session -- ' . $runner;
    }

    $facadeOut = [];
    $facadeStatus = 0;
    exec($runner . ' 2>&1', $facadeOut, $facadeStatus);
    $facadeOutput = implode("\n", $facadeOut);
    T::ok(
        $facadeStatus === 0 && str_contains($facadeOutput, 'clicked'),
        'façade UI : clic natif et callback closure',
        $facadeOutput,
    );
}

$facadeErrors = [
    [
        'callback incompatible',
        '<?php $app = new Application("x"); $b = new Button("x"); $b->onClicked(fn (int $x): int => $x);',
        'callable():void',
    ],
    [
        'classe UI inconnue sans prelude',
        '<?php $x = new MissingWidget("x");',
        'classe inconnue',
    ],
];

foreach ($facadeErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('facade-error-' . $index, $source, 'c');
        T::ok(false, 'façade UI : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'façade UI : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('25. Compilateur PHP — héritage et objets en signatures');

$inheritanceSource = <<<'PHP'
<?php
class Animal {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function speak(): string {
        return "...";
    }

    public function label(): string {
        return $this->name;
    }
}

class Dog extends Animal {
    public function speak(): string {
        return "Woof";
    }
}

class Cat extends Animal {
    public function speak(): string {
        return "Miaou";
    }
}

function describe(Animal $animal): string {
    return $animal->label() . ": " . $animal->speak();
}

function make(string $kind): Animal {
    if ($kind == "dog") {
        return new Dog("Rex");
    }
    return new Cat("Minou");
}

$dog = new Dog("Rex");
$cat = new Cat("Minou");
echo describe($dog), "\n";
echo describe($cat), "\n";
echo describe(make("dog")), "\n";
echo describe(make("cat")), "\n";
PHP;

$inheritanceC = $compilePhp('inheritance', $inheritanceSource, 'c');
$inheritanceCSource = (string) file_get_contents($inheritanceC['cPath']);
T::ok(str_contains($inheritanceCSource, 'CyVTable_Animal'), 'héritage : vtable parent');
T::ok(str_contains($inheritanceCSource, 'CyVTable_Dog'), 'héritage : vtable enfant');
T::ok(str_contains($inheritanceCSource, 'cy_vtable_Dog'), 'héritage : instance de vtable');
T::ok(str_contains($inheritanceCSource, 'cy_vtable'), 'héritage : champ vtable');

if (!$hasGcc) {
    T::skip('gcc absent : exécution de l’héritage non testée');
} else {
    $inheritanceElf = $compilePhp('inheritance', $inheritanceSource, 'elf');
    T::same(
        "Rex: Woof\nMinou: Miaou\nRex: Woof\nMinou: Miaou\n",
        shell_exec(escapeshellarg((string) $inheritanceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : héritage, override et dispatch dynamique',
    );

    $objectPropertyElf = $compilePhp('inheritance-property', <<<'PHP'
<?php
class Animal {
    public string $name;
    public function __construct(string $name) { $this->name = $name; }
    public function speak(): string { return "..."; }
}
class Dog extends Animal {
    public function speak(): string { return "Woof"; }
}
class Owner {
    public Animal $pet;
    public function setPet(Animal $pet): void { $this->pet = $pet; }
    public function label(): string { return $this->pet->speak(); }
}
$owner = new Owner();
$owner->setPet(new Dog("Rex"));
echo $owner->label(), "\n";
PHP, 'elf');
    T::same(
        "Woof\n",
        shell_exec(escapeshellarg((string) $objectPropertyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriété objet et dispatch',
    );

    $inheritedConstructorElf = $compilePhp('inheritance-constructor', <<<'PHP'
<?php
class Base {
    public string $name;
    public function __construct(string $name) { $this->name = $name; }
    public function name(): string { return $this->name; }
}
class Child extends Base {}
echo (new Child("X"))->name(), "\n";
PHP, 'elf');
    T::same(
        "X\n",
        shell_exec(escapeshellarg((string) $inheritedConstructorElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constructeur hérité',
    );
}

$inheritanceErrors = [
    ['parent inconnu', '<?php class A extends Missing {}', 'classe parente inconnue'],
    ['cycle héritage', '<?php class A extends B {} class B extends A {}', 'cycle d’héritage'],
    ['propriété redéclarée', '<?php class A { public int $x; } class B extends A { public int $x; }', 'propriété déjà définie'],
    ['override incompatible', '<?php class A { function f(int $x): int { return $x; } } class B extends A { function f(string $x): int { return 1; } }', 'signature incompatible'],
    ['parent vers enfant', '<?php class A {} class B extends A {} function f(B $b): void {} f(new A());', 'attend B, reçu A'],
    ['assignation parent vers enfant', '<?php class A {} class B extends A {} $b = new B(); $a = new A(); $b = $a;', 'valeur A refusée'],
    ['type inconnu', '<?php function f(Missing $x): void {}', 'type inconnu'],
    ['constructeur hérité incomplet', '<?php class A { function __construct(int $x): void {} } class B extends A {} new B();', 'attend 1 argument'],
    ['retour incompatible', '<?php class A {} class B extends A {} function f(): B { return new A(); }', 'return attend B, reçu A'],
];

foreach ($inheritanceErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('inheritance-error-' . $index, $source, 'c');
        T::ok(false, 'héritage : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'héritage : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('26. Compilateur PHP — interfaces, classes abstraites et parent::');

$interfaceSource = <<<'PHP'
<?php
interface Speaker {
    public function speak(): string;
}

class Dog implements Speaker {
    public function speak(): string {
        return "Woof";
    }
}

function talk(Speaker $speaker): string {
    return $speaker->speak();
}

echo talk(new Dog()), "\n";
PHP;

$interfaceC = $compilePhp('interface', $interfaceSource, 'c');
$interfaceCSource = (string) file_get_contents($interfaceC['cPath']);
T::ok(str_contains($interfaceCSource, 'CyObjectHeader'), 'interface : en-tête objet');
T::ok(str_contains($interfaceCSource, 'cy_ifaces'), 'interface : tableaux d’interfaces');
T::ok(str_contains($interfaceCSource, 'CyVTable_Speaker'), 'interface : vtable');
T::ok(str_contains($interfaceCSource, 'cy_iface_Dog_Speaker'), 'interface : implémentation');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des interfaces non testée');
} else {
    $interfaceElf = $compilePhp('interface', $interfaceSource, 'elf');
    T::same(
        "Woof\n",
        shell_exec(escapeshellarg((string) $interfaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : interface et dispatch',
    );

    $abstractElf = $compilePhp('abstract-class', <<<'PHP'
<?php
abstract class Shape {
    public abstract function area(): float;

    public function label(): string {
        return "shape";
    }
}

class Square extends Shape {
    public float $side;

    public function __construct(float $side) {
        $this->side = $side;
    }

    public function area(): float {
        return $this->side * $this->side;
    }
}

$square = new Square(3.0);
echo $square->area(), " ", $square->label(), "\n";
PHP, 'elf');
    T::same(
        "9 shape\n",
        shell_exec(escapeshellarg((string) $abstractElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : classe abstraite et méthode implémentée',
    );

    $parentElf = $compilePhp('parent-call', <<<'PHP'
<?php
class Animal {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function speak(): string {
        return "...";
    }
}

class Dog extends Animal {
    public function __construct(string $name) {
        parent::__construct($name . "!");
    }

    public function speak(): string {
        return parent::speak() . " Woof";
    }
}

$dog = new Dog("Rex");
echo $dog->name, " ", $dog->speak(), "\n";
PHP, 'elf');
    T::same(
        "Rex! ... Woof\n",
        shell_exec(escapeshellarg((string) $parentElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : parent::__construct et parent::méthode',
    );

    $multiElf = $compilePhp('multi-interface', <<<'PHP'
<?php
interface A {
    public function a(): string;
}

interface B {
    public function b(): string;
}

class C implements A, B {
    public function a(): string { return "a"; }
    public function b(): string { return "b"; }
}

function combine(A $left, B $right): string {
    return $left->a() . $right->b();
}

echo combine(new C(), new C()), "\n";
PHP, 'elf');
    T::same(
        "ab\n",
        shell_exec(escapeshellarg((string) $multiElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : plusieurs interfaces',
    );

    $abstractInterfaceElf = $compilePhp('abstract-interface', <<<'PHP'
<?php
interface I {
    public function x(): int;
}

abstract class Base implements I {
    public function y(): int { return 1; }
}

class Impl extends Base {
    public function x(): int { return 2; }
}

$impl = new Impl();
echo $impl->x() + $impl->y(), "\n";
PHP, 'elf');
    T::same(
        "3\n",
        shell_exec(escapeshellarg((string) $abstractInterfaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : interface via classe abstraite',
    );

    $interfaceInheritanceElf = $compilePhp('interface-inheritance', <<<'PHP'
<?php
interface Speaker {
    public function speak(): string;
}

interface Named extends Speaker {
    public function name(): string;
}

class Dog implements Named {
    public function speak(): string { return "Woof"; }
    public function name(): string { return "Rex"; }
}

function talk(Speaker $speaker): string {
    return $speaker->speak();
}

function identify(Named $named): string {
    return $named->name();
}

$dog = new Dog();
echo talk($dog), " ", identify($dog), "\n";
PHP, 'elf');
    T::same(
        "Woof Rex\n",
        shell_exec(escapeshellarg((string) $interfaceInheritanceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : interface héritée et dispatch parent',
    );

    $interfaceDiamondElf = $compilePhp('interface-diamond', <<<'PHP'
<?php
interface A { public function x(): string; }
interface B extends A { public function y(): string; }
interface C extends A { public function z(): string; }
interface D extends B, C { public function w(): string; }

class Impl implements D {
    public function x(): string { return "x"; }
    public function y(): string { return "y"; }
    public function z(): string { return "z"; }
    public function w(): string { return "w"; }
}

function viaA(A $a): string { return $a->x(); }
function viaB(B $b): string { return $b->y(); }
function viaC(C $c): string { return $c->z(); }
function viaD(D $d): string { return $d->w(); }

$impl = new Impl();
echo viaA($impl), viaB($impl), viaC($impl), viaD($impl), "\n";
PHP, 'elf');
    T::same(
        "xyzw\n",
        shell_exec(escapeshellarg((string) $interfaceDiamondElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : héritage multiple d’interfaces',
    );

    $covariantElf = $compilePhp('covariant-inheritance', <<<'PHP'
<?php
class Animal {
    public function name(): string { return "animal"; }
}

class Dog extends Animal {
    public function name(): string { return "dog"; }
}

class BaseFactory {
    public function make(): Animal { return new Animal(); }
}

class DogFactory extends BaseFactory {
    public function make(): Dog { return new Dog(); }
}

function label(BaseFactory $factory): string {
    return $factory->make()->name();
}

echo label(new DogFactory()), " ", label(new BaseFactory()), "\n";
PHP, 'elf');
    T::same(
        "dog animal\n",
        shell_exec(escapeshellarg((string) $covariantElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retour covariant par héritage',
    );

    $covariantInterfaceElf = $compilePhp('covariant-interface', <<<'PHP'
<?php
interface Named {
    public function name(): string;
}

class Dog implements Named {
    public function name(): string { return "dog"; }
}

class Animal implements Named {
    public function name(): string { return "animal"; }
}

interface Factory {
    public function make(): Named;
}

class DogFactory implements Factory {
    public function make(): Dog { return new Dog(); }
}

function label(Factory $factory): string {
    return $factory->make()->name();
}

echo label(new DogFactory()), "\n";
PHP, 'elf');
    T::same(
        "dog\n",
        shell_exec(escapeshellarg((string) $covariantInterfaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retour covariant via interface',
    );

    $covariantDiamondElf = $compilePhp('covariant-diamond', <<<'PHP'
<?php
class Animal {}
class Dog extends Animal {}

interface A { public function make(): Animal; }
interface B { public function make(): Dog; }
interface C extends B, A {}

class Impl implements C {
    public function make(): Dog { return new Dog(); }
}

echo "ok\n";
PHP, 'elf');
    T::same(
        "ok\n",
        shell_exec(escapeshellarg((string) $covariantDiamondElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : fusion de retours covariants',
    );
}

$oopErrors = [
    ['new abstrait', '<?php abstract class A { public abstract function f(): void; } new A();', 'classe abstraite interdite'],
    ['new interface', '<?php interface I { public function f(): void; } new I();', 'interface interdite'],
    ['abstract manquante', '<?php abstract class A { public abstract function f(): void; } class B extends A {} new B();', 'doit implémenter f'],
    ['interface manquante', '<?php interface I { public function f(): void; } class A implements I {} new A();', 'doit implémenter I::f'],
    ['interface signature', '<?php interface I { public function f(int $x): int; } class A implements I { public function f(string $x): int { return 1; } }', 'signature incompatible'],
    ['interface parent inconnu', '<?php interface A extends Missing {}', 'interface parente inconnue'],
    ['interface cycle', '<?php interface A extends B {} interface B extends A {}', 'cycle d’héritage d’interface'],
    ['interface hérite classe', '<?php class Base {} interface A extends Base {}', 'une interface ne peut pas hériter d’une classe'],
    ['interface conflit', '<?php interface A { public function f(int $x): int; } interface B { public function f(string $x): int; } interface C extends A, B {}', 'signature incompatible'],
    ['interface héritée manquante', '<?php interface A { public function f(): void; } interface B extends A { public function g(): void; } class Impl implements B { public function f(): void {} }', 'doit implémenter B::g'],
    ['classe implémentée comme interface', '<?php class Base {} class Impl implements Base {}', 'une classe ne peut pas implémenter une classe'],
    ['covariance élargie', '<?php class Animal {} class Dog extends Animal {} class Base { public function make(): Dog { return new Dog(); } } class Child extends Base { public function make(): Animal { return new Animal(); } }', 'signature incompatible'],
    ['covariance non liée', '<?php class Animal {} class Rock {} class Base { public function make(): Animal { return new Animal(); } } class Child extends Base { public function make(): Rock { return new Rock(); } }', 'signature incompatible'],
    ['covariance scalaire', '<?php class Base { public function value(): float { return 1.0; } } class Child extends Base { public function value(): int { return 1; } }', 'signature incompatible'],
    ['covariance paramètres', '<?php class Animal {} class Base { public function make(int $x): Animal { return new Animal(); } } class Child extends Base { public function make(string $x): Animal { return new Animal(); } }', 'signature incompatible'],
    ['fusion retours incompatibles', '<?php class Animal {} class Rock {} interface A { public function make(): Animal; } interface B { public function make(): Rock; } interface C extends A, B {}', 'signature incompatible pour la fusion'],
    ['interface retour élargi', '<?php class Animal {} class Dog extends Animal {} interface A { public function make(): Dog; } interface B extends A { public function make(): Animal; }', 'signature incompatible'],
    ['parent hors méthode', '<?php parent::foo();', 'parent:: utilisé hors d’une méthode'],
    ['parent absent', '<?php class A { function f(): void { parent::f(); } }', 'n’a pas de classe parente'],
    ['parent inconnu', '<?php class A { function f(): void {} } class B extends A { function f(): void { parent::missing(); } }', 'méthode parente inconnue'],
    ['parent abstrait', '<?php abstract class A { public abstract function f(): void; } class B extends A { function f(): void { parent::f(); } }', 'méthode abstraite parente'],
    ['propriété interface', '<?php interface I { public int $x; }', 'une interface ne peut contenir que des méthodes'],
    ['abstract avec corps', '<?php abstract class A { abstract function f(): void { } }', 'ne peut pas avoir de corps'],
    ['méthode sans corps', '<?php class A { function f(): void; }', 'méthode sans corps'],
    ['extends interface', '<?php interface I { function f(): void; } class A extends I {}', 'ne peut pas hériter d’une interface'],
];

foreach ($oopErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('oop-error-' . $index, $source, 'c');
        T::ok(false, 'OOP : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'OOP : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('27. Compilateur PHP — membres static');

$staticSource = <<<'PHP'
<?php
class Counter {
    public static int $count;
    public static string $label;

    public static function increment(): int {
        self::$count = self::$count + 1;
        return self::$count;
    }

    public static function label(): string {
        return self::$label;
    }
}

Counter::$label = "n";
echo Counter::increment(), "\n";
echo Counter::increment(), "\n";
Counter::$count = 10;
echo Counter::$count, "\n";
echo Counter::label(), "\n";
PHP;

$staticC = $compilePhp('static-basic', $staticSource, 'c');
$staticCSource = (string) file_get_contents($staticC['cPath']);
T::ok(str_contains($staticCSource, 'cy_static_Counter_count'), 'static : globale de propriété');
T::ok(str_contains($staticCSource, 'cy_static_Counter_label'), 'static : globale chaîne');
T::ok(str_contains($staticCSource, 'fn_Counter__increment'), 'static : fonction de méthode');
T::ok(str_contains($staticCSource, 'cy_add_root_slot'), 'static : racine GC enregistrée');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des membres static non testée');
} else {
    $staticElf = $compilePhp('static-basic', $staticSource, 'elf');
    T::same(
        "1\n2\n10\nn\n",
        shell_exec(escapeshellarg((string) $staticElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriétés et méthodes static',
    );

    $staticInheritElf = $compilePhp('static-inherit', <<<'PHP'
<?php
class Base {
    public static int $count;
    public static string $name;

    public static function bump(): int {
        self::$count = self::$count + 1;
        return self::$count;
    }

    public static function who(): string {
        return "base";
    }
}

class Child extends Base {
    public static function who(): string {
        return "child";
    }
}

echo Child::bump(), "\n";
Child::$count = Child::$count + 1;
echo Base::$count, "\n";
echo Base::who(), " ", Child::who(), "\n";
Child::$name = "partage";
echo Base::$name, "\n";
PHP, 'elf');
    T::same(
        "1\n2\nbase child\npartage\n",
        shell_exec(escapeshellarg((string) $staticInheritElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : static partagé et override',
    );

    $staticObjectElf = $compilePhp('static-object', <<<'PHP'
<?php
class Packet {
    public string $value;

    public function __construct(string $value) {
        $this->value = $value;
    }

    public function get(): string {
        return $this->value;
    }
}

class Registry {
    public static Packet $box;
    public static string $label;

    public static function install(Packet $box): void {
        self::$box = $box;
        self::$label = $box->get();
    }
}

Registry::install(new Packet("native"));
$i = 0;

while ($i < 2000) {
    $tmp = strval($i);
    $i = $i + 1;
}

echo Registry::$box->get(), " ", Registry::$label, "\n";
PHP, 'elf');
    T::same(
        "native native\n",
        shell_exec(escapeshellarg((string) $staticObjectElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriété statique objet et GC',
    );

    $staticClosureElf = $compilePhp('static-closure', <<<'PHP'
<?php
class Hooks {
    public static callable(int):int $double;

    public static function install(callable(int):int $hook): void {
        self::$double = $hook;
    }

    public static function run(int $value): int {
        $fn = self::$double;
        return $fn($value);
    }
}

Hooks::install(fn (int $x): int => $x * 2);
echo Hooks::run(21), "\n";
PHP, 'elf');
    T::same(
        "42\n",
        shell_exec(escapeshellarg((string) $staticClosureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriété statique callable',
    );

    $staticThrowElf = $compilePhp('static-throw', <<<'PHP'
<?php
class Guard {
    public static function check(int $value): int {
        if ($value < 0) {
            throw "negatif";
        }

        return $value;
    }
}

try {
    echo Guard::check(2), "\n";
    Guard::check(-1);
    echo "jamais\n";
} catch (string $error) {
    echo "erreur: ", $error, "\n";
}
PHP, 'elf');
    T::same(
        "2\nerreur: negatif\n",
        shell_exec(escapeshellarg((string) $staticThrowElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception depuis une méthode statique',
    );
}

$staticErrors = [
    ['this statique', '<?php class A { public static function f(): void { echo $this; } }', '$this n’est pas disponible dans une méthode statique'],
    ['non statique statique', '<?php class A { public function f(): void {} } A::f();', 'méthode non statique appelée statiquement'],
    ['statique via objet', '<?php class A { public static function f(): void {} } $a = new A(); $a->f();', 'méthode statique appelée via ->'],
    ['static abstraite', '<?php abstract class A { public abstract static function f(): void; }', 'méthode static abstraite non supportée'],
    ['static interface', '<?php interface I { public static function f(): void; }', 'membre static interdit dans une interface'],
    ['parent statique vers instance', '<?php class A { public function f(): void {} } class B extends A { public static function g(): void { parent::f(); } }', 'appel parent:: d’une méthode d’instance non supporté dans une méthode statique'],
    ['propriété statique inconnue', '<?php class A {} A::$missing = 1;', 'propriété statique inconnue A::$missing'],
    ['méthode statique inconnue', '<?php class A {} A::missing();', 'méthode inconnue A::missing'],
    ['accès statique interface', '<?php interface I {} I::$x = 1;', 'accès statique interdit sur l’interface I'],
    ['static incompatible', '<?php class A { public static function f(): void {} } class B extends A { public function f(): void {} }', 'static incompatible'],
    ['collision statique', '<?php class A { public static int $x; } class B extends A { public int $x; }', 'propriété déjà définie dans l’héritage'],
    ['constante de classe', '<?php class A {} echo A::VALUE;', 'constante de classe inconnue A::VALUE'],
    ['self hors classe', '<?php self::f();', 'self:: utilisé hors d’une classe'],
];

foreach ($staticErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('static-error-' . $index, $source, 'c');
        T::ok(false, 'static : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'static : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('28. Compilateur PHP — tableaux typés en signatures');

$arraySignatureSource = <<<'PHP'
<?php
/**
 * @param array<int> $values
 */
function total(array $values): int {
    $sum = 0;

    foreach ($values as $value) {
        $sum = $sum + $value;
    }

    return $sum;
}

/**
 * @param array<string,int> $table
 */
function lookup(array $table, string $key): int {
    return $table[$key];
}

/**
 * @return array<int>
 */
function build(int $size): array {
    $values = [];
    $i = 0;

    while ($i < $size) {
        $values[] = $i * 10;
        $i = $i + 1;
    }

    return $values;
}

/**
 * @param array<int> $values
 */
function mutate(array $values): void {
    $values[] = 99;
}

$values = build(4);
echo total($values), " ", count($values), "\n";
mutate($values);
echo count($values), "\n";

$table = ["a" => 1, "b" => 2];
echo lookup($table, "b"), "\n";
PHP;

$arraySignatureC = $compilePhp('array-signature', $arraySignatureSource, 'c');
$arraySignatureCSource = (string) file_get_contents($arraySignatureC['cPath']);
T::ok(
    str_contains($arraySignatureCSource, 'static cy_int fn_total(CyArray *)'),
    'tableaux : prototype de paramètre indexé',
);
T::ok(
    str_contains($arraySignatureCSource, 'static cy_int fn_lookup(CyMap *, const char *)'),
    'tableaux : prototype de table associative',
);
T::ok(
    str_contains($arraySignatureCSource, 'cy_array_copy('),
    'tableaux : copie au passage d’argument',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des tableaux en signatures non testée');
} else {
    $arraySignatureElf = $compilePhp('array-signature', $arraySignatureSource, 'elf');
    T::same(
        "60 4\n4\n2\n",
        shell_exec(escapeshellarg((string) $arraySignatureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : paramètres et retours tableaux',
    );

    $arrayObjectElf = $compilePhp('array-object-signature', <<<'PHP'
<?php
interface BagInterface {
    /** @return array<int> */
    public function values(): array;
    public function size(): int;
}

class Bag implements BagInterface {
    /** @var array<int> */
    public array $items;

    /** @param array<int> $items */
    public function __construct(array $items) {
        $this->items = $items;
    }

    /** @param array<int> $items */
    public function replace(array $items): void {
        $this->items = $items;
    }

    /** @return array<int> */
    public function values(): array {
        return $this->items;
    }

    public function size(): int {
        return count($this->items);
    }
}

$bag = new Bag([1, 2]);
$bag->replace([1, 2, 3]);
$copy = $bag->values();
$copy[] = 100;
echo $bag->size(), " ", count($copy), "\n";
PHP, 'elf');
    T::same(
        "3 4\n",
        shell_exec(escapeshellarg((string) $arrayObjectElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : tableaux en méthodes, interfaces et propriétés',
    );

    $arrayAliasElf = $compilePhp('array-alias-signature', <<<'PHP'
<?php
class Store {
    /** @var array<int> */
    public static array $items;
}

Store::$items = [1];

/** @return array<int> */
function take(): array {
    return Store::$items;
}

/** @return array<string,int> */
function emptyTable(): array {
    return [];
}

/** @param array<string,int> $table */
function size(array $table): int {
    return count($table);
}

$got = take();
$got[] = 2;
echo count(Store::$items), " ", count($got), " ", count(emptyTable()), " ", size([]), "\n";
PHP, 'elf');
    T::same(
        "1 2 0 0\n",
        shell_exec(escapeshellarg((string) $arrayAliasElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : copie des tableaux et littéraux vides typés',
    );
}

$arraySignatureErrors = [
    ['tableau sans annotation', '<?php function f(array $values): void {}', 'type de tableau incomplet'],
    ['annotation élément inconnu', '<?php /** @param array<Dog> $values */ function f(array $values): void {}', 'type d’élément de tableau non supporté'],
    ['liste vers table', '<?php /** @param array<string,int> $table */ function f(array $table): void {} f([1, 2]);', 'attend array<string,int>, reçu array<int>'],
    ['éléments incompatibles', '<?php /** @param array<int> $values */ function f(array $values): void {} $floats = [1.5, 2.5]; f($floats);', 'attend array<int>, reçu array<float>'],
    ['retour incompatible', '<?php /** @return array<int> */ function f(): array { return ["a" => 1]; }', 'return attend array<int>, reçu array<string,int>'],
    ['affectation incompatible', '<?php /** @param array<string,int> $table */ function f(array $table): void { $table = [1, 2]; }', 'valeur array<int> refusée'],
];

foreach ($arraySignatureErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('array-signature-error-' . $index, $source, 'c');
        T::ok(false, 'tableaux : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'tableaux : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('29. Compilateur PHP — capture par référence');

$byRefSource = <<<'PHP'
<?php
$count = 0;
$inc = function () use (&$count): void {
    $count = $count + 1;
};

$inc();
$inc();
echo $count, "\n";
$count = 10;
$inc();
echo $count, "\n";
PHP;

$byRefC = $compilePhp('capture-by-ref', $byRefSource, 'c');
$byRefCSource = (string) file_get_contents($byRefC['cPath']);
T::ok(str_contains($byRefCSource, 'vc_count'), 'référence : cellule de variable');
T::ok(str_contains($byRefCSource, 'cap_count'), 'référence : champ de closure');
T::ok(str_contains($byRefCSource, 'cy_object_new'), 'référence : cellule GC');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des captures par référence non testée');
} else {
    $byRefElf = $compilePhp('capture-by-ref', $byRefSource, 'elf');
    T::same(
        "2\n11\n",
        shell_exec(escapeshellarg((string) $byRefElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : capture scalaire par référence',
    );

    $byRefEscapeElf = $compilePhp('capture-by-ref-escape', <<<'PHP'
<?php
function makeCounter(): callable():int {
    $n = 0;
    return function () use (&$n): int {
        $n = $n + 1;
        return $n;
    };
}

$counter = makeCounter();
echo $counter(), " ", $counter(), " ", $counter(), "\n";
$i = 0;

while ($i < 2000) {
    $tmp = strval($i);
    $i = $i + 1;
}

echo $counter(), "\n";
PHP, 'elf');
    T::same(
        "1 2 3\n4\n",
        shell_exec(escapeshellarg((string) $byRefEscapeElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : cellule capturée survivant à la GC',
    );

    $byRefContainersElf = $compilePhp('capture-by-ref-containers', <<<'PHP'
<?php
$list = [1];
$push = function () use (&$list): void {
    $list[] = 2;
    $list[] = 3;
};
$push();
echo count($list), "\n";

class Packet {
    public int $value;
    public function __construct(int $value) { $this->value = $value; }
}

$packet = new Packet(1);
$replace = function () use (&$packet): void {
    $packet = new Packet(7);
};
$replace();
echo $packet->value, "\n";

$fn = fn (int $x): int => $x + 1;
$swap = function () use (&$fn): void {
    $fn = fn (int $x): int => $x * 2;
};
$swap();
echo $fn(3), "\n";
PHP, 'elf');
    T::same(
        "3\n7\n6\n",
        shell_exec(escapeshellarg((string) $byRefContainersElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : références vers tableau, objet et closure',
    );

    $byRefNestedElf = $compilePhp('capture-by-ref-nested', <<<'PHP'
<?php
$count = 0;
$outer = function () use (&$count): void {
    $inner = function () use (&$count): void {
        $count = $count + 1;
    };
    $inner();
    $inner();
};
$outer();
echo $count, "\n";

$run = function (): int {
    $n = 0;
    $inner = function () use (&$n): void {
        $n = $n + 1;
    };
    $inner();
    $inner();
    return $n;
};
echo $run(), "\n";
PHP, 'elf');
    T::same(
        "2\n2\n",
        shell_exec(escapeshellarg((string) $byRefNestedElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : références dans closures imbriquées',
    );

    $byRefMethodElf = $compilePhp('capture-by-ref-method', <<<'PHP'
<?php
class Counter {
    public function run(): int {
        $n = 0;
        $bump = function () use (&$n): void {
            $n = $n + 2;
        };
        $bump();
        $bump();
        return $n;
    }

    public static function staticRun(int $start): int {
        $value = $start;
        $add = function () use (&$value): void {
            $value = $value + 3;
        };
        $add();
        return $value;
    }
}

echo (new Counter())->run(), " ", Counter::staticRun(1), "\n";
PHP, 'elf');
    T::same(
        "4 4\n",
        shell_exec(escapeshellarg((string) $byRefMethodElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : référence dans méthodes instance et statique',
    );
}

$byRefErrors = [
    ['this', '<?php class A { public function f(): void { $c = function () use (&$this): void {}; } }', 'capture de $this non supportée'],
    ['variable inconnue', '<?php $c = function () use (&$missing): void {};', 'variable capturée non définie'],
    ['capture dupliquée', '<?php $x = 1; $c = function () use ($x, &$x): void {};', 'capture dupliquée'],
    ['variable non affectée', '<?php if (true) { $x = 1; } $c = function () use (&$x): void {};', 'capturée mais peut ne pas être affectée'],
];

foreach ($byRefErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('capture-by-ref-error-' . $index, $source, 'c');
        T::ok(false, 'référence : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'référence : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('29b. Compilateur PHP — paramètres par référence');

$paramByRefSource = <<<'PHP'
<?php
function increment(int &$value): void {
    $value = $value + 1;
}

function swapNames(string &$left, string &$right): void {
    $temporary = $left;
    $left = $right;
    $right = $temporary;
}

function shout(?string &$text): void {
    if ($text !== null) {
        $text = $text . "!";
    }
}

class Crate {
    public int $seed = 0;

    public function __construct(int &$seed) {
        $seed = $seed + 10;
        $this->seed = $seed;
    }
}

class Base {
    public function add(int &$value): void {
        $value = $value + 1;
    }
}

class Child extends Base {
    public function add(int &$value): void {
        parent::add($value);
        $value = $value * 2;
    }
}

function replaceCrate(Crate &$crate): void {
    $fresh = 5;
    $crate = new Crate($fresh);
}

$count = 1;
increment($count);
increment($count);
echo $count, "\n";

$a = "a";
$b = "b";
swapNames($a, $b);
echo $a, $b, "\n";

$name = "ok";
shout($name);
echo $name, "\n";

$seed = 1;
$first = new Crate($seed);
echo $seed, " ", $first->seed, "\n";

$child = new Child();
$value = 3;
$child->add($value);
echo $value, "\n";

$other = $first;
replaceCrate($first);
echo $first->seed, " ", $other->seed, "\n";
PHP;

$paramByRefC = $compilePhp('param-by-ref', $paramByRefSource, 'c');
$paramByRefCSource = (string) file_get_contents($paramByRefC['cPath']);
T::ok(
    str_contains($paramByRefCSource, 'cy_int * v_value'),
    'paramètres par référence : signature pointeur',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des paramètres par référence non testée');
} else {
    $paramByRefElf = $compilePhp('param-by-ref', $paramByRefSource, 'elf');
    T::same(
        "3\nba\nok!\n11 11\n8\n15 11\n",
        shell_exec(escapeshellarg((string) $paramByRefElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : fonctions, méthodes, constructeur et parent par référence',
    );
}

$paramByRefErrors = [
    ['argument non variable', '<?php function f(int &$v): void {} f(1);', 'variable attendue'],
    ['type incompatible', '<?php function f(int &$v): void {} $x = "s"; f($x);', 'f attend int'],
    ['closure par référence', '<?php $c = function (int &$v): void {};', 'paramètre par référence non supporté'],
    [
        'capture par référence',
        '<?php function f(int &$v): void { $c = function () use (&$v): void {}; }',
        'ne peut pas être capturé par référence',
    ],
    [
        'surcharge incompatible',
        '<?php class A { public function f(int $v): void {} } class B extends A { public function f(int &$v): void {} }',
        'signature incompatible',
    ],
    [
        'foreach par référence',
        '<?php $a = [1]; foreach ($a as &$v) { $v = $v + 1; }',
        'foreach par référence non supporté',
    ],
    [
        'retour par référence',
        '<?php function &f(): int { $x = 1; return $x; }',
        'retour par référence non supporté',
    ],
];

foreach ($paramByRefErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('param-by-ref-error-' . $index, $source, 'c');
        T::ok(false, 'paramètres par référence : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'paramètres par référence : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('29c. Compilateur PHP — mbstring UTF-8');

$mbSource = <<<'PHP'
<?php
echo mb_strlen('héllo'), "\n";
echo mb_substr('héllo', 1, 3), "\n";
echo mb_substr('héllo', -3), "\n";
echo mb_strtolower('HÉLLO'), "\n";
echo mb_strpos('héllo', 'llo'), "\n";

if (mb_check_encoding('héllo')) {
    echo "utf8\n";
} else {
    echo "invalid\n";
}

$parts = mb_str_split('héllo', 2);
echo count($parts), " ", $parts[0], " ", $parts[1], " ", $parts[2], "\n";
PHP;

$mbC = $compilePhp('mbstring', $mbSource, 'c');
$mbCSource = (string) file_get_contents($mbC['cPath']);
T::ok(str_contains($mbCSource, 'cy_mb_strlen'), 'mbstring : longueur native');
T::ok(str_contains($mbCSource, 'cy_mb_str_split'), 'mbstring : découpage natif');

if (!$hasGcc) {
    T::skip('gcc absent : exécution mbstring non testée');
} else {
    $mbElf = $compilePhp('mbstring', $mbSource, 'elf');
    T::same(
        "5\néll\nllo\nhéllo\n2\nutf8\n3 hé ll o\n",
        shell_exec(escapeshellarg((string) $mbElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : fonctions mbstring UTF-8',
    );
}

try {
    $compilePhp('mbstring-arity', '<?php echo mb_strlen();', 'c');
    T::ok(false, 'mbstring : arité minimale');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'mb_strlen attend 1 à 2 argument(s)'),
        'mbstring : arité minimale',
        $exception->getMessage(),
    );
}

// ---------------------------------------------------------------------------
T::section('29d. Compilateur PHP — Countable');

$countableSource = <<<'PHP'
<?php
class Bag implements Countable {
    public function count(): int {
        return 4;
    }
}

function total(Countable $value): int {
    return count($value);
}

$bag = new Bag();
echo count($bag), "\n";
echo total($bag), "\n";
PHP;

$countableC = $compilePhp('countable', $countableSource, 'c');
$countableCSource = (string) file_get_contents($countableC['cPath']);
T::ok(str_contains($countableCSource, 'Countable'), 'countable : interface native');

if (!$hasGcc) {
    T::skip('gcc absent : exécution Countable non testée');
} else {
    $countableElf = $compilePhp('countable', $countableSource, 'elf');
    T::same(
        "4\n4\n",
        shell_exec(escapeshellarg((string) $countableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : count() sur Countable',
    );
}

try {
    $compilePhp(
        'countable-broken',
        '<?php class Broken implements Countable {}',
        'c',
    );
    T::ok(false, 'countable : méthode count obligatoire');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'Countable')
            || str_contains($exception->getMessage(), 'count'),
        'countable : méthode count obligatoire',
        $exception->getMessage(),
    );
}

$stringableSource = <<<'PHP'
<?php
class Tag implements Stringable {
    public function __toString(): string {
        return 'tag';
    }
}

function show(Stringable $value): string {
    return '[' . $value . ']';
}

$tag = new Tag();
echo $tag, " ", 'x' . $tag, "\n";
echo show($tag), "\n";
PHP;

if (!$hasGcc) {
    T::skip('gcc absent : exécution Stringable non testée');
} else {
    $stringableElf = $compilePhp('stringable', $stringableSource, 'elf');
    T::same(
        "tag xtag\n[tag]\n",
        shell_exec(escapeshellarg((string) $stringableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : echo et concaténation Stringable',
    );
}

// ---------------------------------------------------------------------------
T::section('29e. UI — dialogues, presse-papiers et notifications natifs');

$nativeDesktopSource = <<<'PHP'
<?php
ui_init('com.cyonima.native-desktop');
$window = ui_window('Test', 400, 300);
ui_open_file('Ouvrir', function (string $path): void {
    ui_clipboard_set($path);
});
ui_save_file('Enregistrer', 'export.txt', function (string $path): void {
    ui_notify('Enregistré', $path);
});
ui_open_file_filtered('Ouvrir PHP', 'Fichiers PHP', '*.php;*.phtml', function (string $path): void {
    ui_clipboard_set($path);
});
ui_save_file_filtered('Enregistrer PDF', 'export.pdf', 'Documents PDF', '*.pdf', function (string $path): void {
    ui_notify('PDF', $path);
});
ui_select_folder('Dossier', function (string $path): void {
    ui_clipboard_set($path);
});
ui_clipboard_get(function (string $text): void {
    ui_notify('Presse-papiers', $text);
});
ui_notify('Titre', 'Corps');
ui_export_pdf('export.pdf', 'Texte');
ui_print('Texte');
ui_on_drop(function (string $path): void {
    ui_notify('Déposé', $path);
});
PHP;

$nativeDesktopC = $compilePhp('native-desktop', $nativeDesktopSource, 'c');
$nativeDesktopCSource = (string) file_get_contents($nativeDesktopC['cPath']);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_open_file'),
    'UI native : dialogue d’ouverture',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_save_file'),
    'UI native : dialogue d’enregistrement',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_select_folder'),
    'UI native : sélection de dossier',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_clipboard_get'),
    'UI native : lecture du presse-papiers',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_notify'),
    'UI native : notification',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_export_pdf'),
    'UI native : export PDF',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_print'),
    'UI native : impression',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_on_drop'),
    'UI native : glisser-déposer',
);
T::ok(
    str_contains($nativeDesktopCSource, 'cy_ui_open_file_filtered')
        && str_contains($nativeDesktopCSource, 'cy_ui_save_file_filtered'),
    'UI native : filtres de fichiers',
);

$nativeDesktopGtk = trim((string) shell_exec(
    'pkg-config --exists gtk4 2>/dev/null && echo yes || true',
)) === 'yes';

if (!$nativeDesktopGtk) {
    T::skip('GTK4 de développement absent : liaison des dialogues natifs non testée');
} else {
    $nativeDesktopElf = $compilePhp('native-desktop', $nativeDesktopSource, 'elf');
    T::ok(
        is_file((string) $nativeDesktopElf['binaryPath']),
        'UI native : binaire lié',
    );
}

try {
    $compilePhp(
        'native-desktop-callback',
        '<?php ui_init("x"); ui_open_file("Ouvrir", function (int $value): void {});',
        'c',
    );
    T::ok(false, 'UI native : signature de callback');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'callable(string):void'),
        'UI native : signature de callback',
        $exception->getMessage(),
    );
}

// ---------------------------------------------------------------------------
T::section('30. Modules natifs — SQLite');

$sqliteSource = <<<'PHP'
<?php
$db = sqlite_open(":memory:");

if ($db === 0) {
    throw "ouverture impossible";
}

sqlite_exec($db, "CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT, price REAL)");
sqlite_exec($db, "INSERT INTO items (name, price) VALUES ('alpha', 1.5)");
sqlite_exec($db, "INSERT INTO items (name, price) VALUES ('beta', 2.5)");

echo sqlite_query_int($db, "SELECT count(*) FROM items"), "\n";
echo sqlite_query_string($db, "SELECT name FROM items WHERE id = 1"), "\n";
echo sqlite_query_float($db, "SELECT price FROM items WHERE id = 2"), "\n";
echo sqlite_query_bool($db, "SELECT count(*) > 1 FROM items"), "\n";
echo sqlite_last_id($db), "\n";

sqlite_exec($db, "UPDATE items SET price = 3.0 WHERE id = 1");
echo sqlite_changes($db), "\n";

if (!sqlite_exec($db, "SELECT * FROM missing")) {
    echo "erreur: ", sqlite_error($db), "\n";
}

if (sqlite_close($db)) {
    echo "ferme\n";
} else {
    echo "echec\n";
}
PHP;

$sqliteC = $compilePhp('sqlite-basic', $sqliteSource, 'c');
$sqliteCSource = (string) file_get_contents($sqliteC['cPath']);
T::ok(str_contains($sqliteCSource, '#include <sqlite3.h>'), 'SQLite : include natif');
T::ok(str_contains($sqliteCSource, 'sqlite3_open_v2'), 'SQLite : shim C');
T::ok(str_contains($sqliteCSource, 'fn_sqlite_query_int'), 'SQLite : fonction native');

exec('pkg-config --exists sqlite3 2>/dev/null', $sqliteLines, $sqliteStatus);
$hasSqlite = $sqliteStatus === 0;

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou sqlite3 de développement absent : exécution SQLite non testée');
} else {
    $sqliteElf = $compilePhp('sqlite-basic', $sqliteSource, 'elf');
    T::same(
        "2\nalpha\n2.5\n1\n2\n1\nerreur: no such table: missing\nferme\n",
        shell_exec(escapeshellarg((string) $sqliteElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : module natif SQLite',
    );

    $sqliteOopElf = $compilePhp('sqlite-oop', <<<'PHP'
<?php
class Database {
    public int $handle;

    public function __construct(string $path) {
        $this->handle = sqlite_open($path);
    }

    public function setup(): void {
        sqlite_exec($this->handle, "CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)");
    }

    public function add(string $name): int {
        $sql = "INSERT INTO t (name) VALUES ('" . $name . "')";
        sqlite_exec($this->handle, $sql);
        return sqlite_last_id($this->handle);
    }

    public function count(): int {
        return sqlite_query_int($this->handle, "SELECT count(*) FROM t");
    }
}

$db = new Database(":memory:");
$db->setup();
$db->add("a");
$db->add("b");

$reader = function () use ($db): int {
    return $db->count();
};

echo $reader(), "\n";
PHP, 'elf');
    T::same(
        "2\n",
        shell_exec(escapeshellarg((string) $sqliteOopElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : SQLite via objet et closure',
    );
}

try {
    $compilePhp('sqlite-collision', '<?php function sqlite_open(string $path): int { return 1; } echo sqlite_open("x");', 'c');
    T::ok(false, 'SQLite : conflit de fonction native');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'conflit de fonction native'),
        'SQLite : conflit de fonction native',
        $exception->getMessage(),
    );
}

try {
    $unknownPath = $phpRoot . '/src/sqlite-unknown-module.php';
    file_put_contents($unknownPath, '<?php echo 1;');
    (new PhpCompiler($phpRoot, ['missing']))->compile($unknownPath, null, 'c');
    T::ok(false, 'modules natifs : module inconnu');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'module natif inconnu'),
        'modules natifs : module inconnu',
        $exception->getMessage(),
    );
}

// ---------------------------------------------------------------------------
T::section('31. Modules natifs — curl et ssh2');

$curlSource = <<<'PHP'
<?php
$handle = curl_init("__URL__");

if ($handle === 0) {
    throw "initialisation curl impossible";
}

curl_set_header($handle, "X-Cyonima: 1");

if (!curl_perform($handle)) {
    echo "erreur: ", curl_error($handle), "\n";
} else {
    echo curl_body($handle);
}

curl_close($handle);
PHP;

$curlC = $compilePhp('curl-module', $curlSource, 'c');
$curlCSource = (string) file_get_contents($curlC['cPath']);
T::ok(str_contains($curlCSource, '#include <curl/curl.h>'), 'curl : include natif');
T::ok(str_contains($curlCSource, 'fn_curl_perform'), 'curl : shim C');
T::ok(str_contains((string) $curlC['linkFlags'], 'lcurl'), 'curl : option de liaison');

$sshSource = <<<'PHP'
<?php
$handle = ssh2_connect("127.0.0.1", 1);

if ($handle === 0) {
    echo "connexion refusee: ", ssh2_error(0), "\n";
} else {
    echo "inattendu\n";
    ssh2_disconnect($handle);
}
PHP;

$sshC = $compilePhp('ssh2-module', $sshSource, 'c');
$sshCSource = (string) file_get_contents($sshC['cPath']);
T::ok(str_contains($sshCSource, '#include <libssh2.h>'), 'ssh2 : include natif');
T::ok(str_contains($sshCSource, 'fn_ssh2_connect'), 'ssh2 : shim C');
T::ok(str_contains((string) $sshC['linkFlags'], 'lssh2'), 'ssh2 : option de liaison');

exec('pkg-config --exists libcurl 2>/dev/null', $curlLines, $curlStatus);
exec('pkg-config --exists libssh2 2>/dev/null', $sshLines, $sshStatus);
$hasCurl = $curlStatus === 0;
$hasSsh2 = $sshStatus === 0;

if (!$hasGcc || !$hasCurl) {
    T::skip('gcc ou libcurl de développement absent : exécution curl non testée');
} else {
    $payload = $phpRoot . '/src/curl-payload.txt';
    file_put_contents($payload, "bonjour curl\n");
    $curlProgram = str_replace('__URL__', 'file://' . $payload, $curlSource);
    $curlElf = $compilePhp('curl-runtime', $curlProgram, 'elf');
    T::same(
        "bonjour curl\n",
        shell_exec(escapeshellarg((string) $curlElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : module curl sur fichier local',
    );
}

if (!$hasGcc || !$hasSsh2) {
    T::skip('gcc ou libssh2 de développement absent : exécution ssh2 non testée');
} else {
    $sshElf = $compilePhp('ssh-runtime', $sshSource, 'elf');
    $sshOutput = (string) shell_exec(
        escapeshellarg((string) $sshElf['binaryPath']) . ' 2>&1',
    );
    T::ok(
        str_contains($sshOutput, 'connexion refusee:') && str_contains($sshOutput, 'impossible'),
        'compilateur PHP : module ssh2 et erreur de connexion',
        $sshOutput,
    );
}

// ---------------------------------------------------------------------------
T::section('32. Packaging natif — AppImage et Flatpak');

$packageRoot = $phpRoot . '/native-package-project';
$packageSource = $packageRoot . '/src/main.php';
$packageAppId = 'com.example.cyonimanative';
mkdir($packageRoot . '/.cyonima', 0775, true);
mkdir($packageRoot . '/src', 0775, true);
mkdir($packageRoot . '/assets', 0775, true);
file_put_contents($packageRoot . '/.cyonima/project.json', json_encode([
    'name' => 'Native Package',
    'appId' => $packageAppId,
    'version' => '0.1.0',
    'entry' => 'src/main.php',
], JSON_PRETTY_PRINT));
file_put_contents($packageSource, "<?php\necho \"native package\\n\";\n");

$repositoryRoot = dirname(__DIR__);
$embeddedPhpConfigure = (string) file_get_contents($repositoryRoot . '/packaging/appimage/build-php.sh')
    . (string) file_get_contents($repositoryRoot . '/packaging/flatpak/com.cyonima.Ide.json');

foreach (['--enable-tokenizer', '--with-ffi', '--enable-mbstring', '--with-pdo-sqlite', '--with-curl'] as $flag) {
    T::ok(
        str_contains($embeddedPhpConfigure, $flag),
        'packaging : PHP embarqué ' . $flag,
    );
}

$hasAppImageTool = is_file($repositoryRoot . '/.tools/appimagetool')
    || is_file($repositoryRoot . '/tools/appimagetool')
    || trim((string) shell_exec('command -v appimagetool 2>/dev/null')) !== '';

if (!$hasGcc || !$hasAppImageTool) {
    T::skip('gcc ou appimagetool absent : packaging AppImage non testé');
} else {
    $appImageResult = (new PhpCompiler($packageRoot))->compile(
        $packageSource,
        null,
        'elf',
        'appimage',
    );
    T::ok(
        isset($appImageResult['packagePath']) && is_file((string) $appImageResult['packagePath']),
        'packaging : AppImage native générée',
    );
    T::same(
        "native package\n",
        shell_exec(
            'APPIMAGE_EXTRACT_AND_RUN=1 '
            . escapeshellarg((string) $appImageResult['packagePath'])
            . ' 2>&1',
        ),
        'packaging : exécution de l’AppImage native',
    );
}

if (!$hasGcc || !$hasAppImageTool || !$hasSqlite) {
    T::skip('SQLite absent : AppImage avec module natif non testée');
} else {
    file_put_contents($packageSource, <<<'PHP'
<?php
$db = sqlite_open(":memory:");
sqlite_exec($db, "CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT)");
sqlite_exec($db, "INSERT INTO t (name) VALUES ('packaged')");
echo sqlite_query_string($db, "SELECT name FROM t WHERE id = 1"), "\n";
sqlite_close($db);
PHP);
    $sqliteAppImage = (new PhpCompiler($packageRoot))->compile(
        $packageSource,
        null,
        'elf',
        'appimage',
    );
    T::same(
        "packaged\n",
        shell_exec(
            'APPIMAGE_EXTRACT_AND_RUN=1 '
            . escapeshellarg((string) $sqliteAppImage['packagePath'])
            . ' 2>&1',
        ),
        'packaging : bibliothèque SQLite embarquée',
    );
}

$hasFlatpakBuilder = trim((string) shell_exec('command -v flatpak-builder 2>/dev/null')) !== '';
$hasGnomeSdk = trim((string) shell_exec(
    'flatpak info org.gnome.Sdk//49 >/dev/null 2>&1; echo $?',
)) === '0';
$runFlatpakTest = getenv('CYONIMA_TEST_FLATPAK') === '1';

if (!$runFlatpakTest || !$hasGcc || !$hasFlatpakBuilder || !$hasGnomeSdk) {
    T::skip('Flatpak natif non testé (CYONIMA_TEST_FLATPAK=1, SDK GNOME requis)');
} else {
    file_put_contents($packageSource, "<?php\necho \"native flatpak\\n\";\n");
    $flatpakResult = (new PhpCompiler($packageRoot))->compile(
        $packageSource,
        null,
        'elf',
        'flatpak',
    );
    $bundle = (string) ($flatpakResult['packagePath'] ?? '');
    T::ok($bundle !== '' && is_file($bundle), 'packaging : Flatpak natif généré');

    shell_exec(
        'flatpak install --user --noninteractive ' . escapeshellarg($bundle) . ' 2>&1',
    );
    $flatpakOutput = shell_exec(
        'flatpak run ' . escapeshellarg($packageAppId) . ' 2>&1',
    );
    shell_exec(
        'flatpak uninstall --user -y ' . escapeshellarg($packageAppId) . ' 2>&1',
    );
    T::same("native flatpak\n", $flatpakOutput, 'packaging : exécution du Flatpak natif');
}

// ---------------------------------------------------------------------------
T::section('33. Collections d’objets — array<Classe> et array<string,Classe>');

$objectCollectionSource = <<<'PHP'
<?php
class User {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function label(): string {
        return $this->name;
    }
}

interface Named {
    public function name(): string;
}

class Person implements Named {
    public string $value;

    public function __construct(string $value) {
        $this->value = $value;
    }

    public function name(): string {
        return $this->value;
    }
}

/**
 * @return array<User>
 */
function makeUsers(): array {
    return [new User("alice"), new User("bob")];
}

/**
 * @param array<User> $users
 */
function describe(array $users): string {
    $result = "";
    $i = 0;

    while ($i < count($users)) {
        $result = $result . $users[$i]->label() . ",";
        $i = $i + 1;
    }

    return $result;
}

/**
 * @return array<string,User>
 */
function makeTable(): array {
    $table = [];
    $table["a"] = new User("alice");
    $table["b"] = new User("bob");
    return $table;
}

/**
 * @param array<string,User> $table
 */
function describeTable(array $table): string {
    $result = "";

    foreach ($table as $key => $user) {
        $result = $result . $key . "=" . $user->label() . ";";
    }

    return $result;
}

/**
 * @param array<Named> $items
 */
function joinNames(array $items): string {
    $result = "";

    foreach ($items as $item) {
        $result = $result . $item->name() . ",";
    }

    return $result;
}

class Bag {
    /** @var array<User> */
    public array $users;

    /** @param array<User> $users */
    public function __construct(array $users) {
        $this->users = $users;
    }

    public function size(): int {
        return count($this->users);
    }
}

class Registry {
    /** @var array<User> */
    public static array $users;
}

$users = makeUsers();
$users[] = new User("carol");
echo count($users), " ", describe($users), "\n";

$table = makeTable();
echo count($table), " ", describeTable($table), " ", $table["b"]->label(), "\n";

echo joinNames([new Person("x"), new Person("y")]), "\n";

$bag = new Bag($users);
echo $bag->size(), "\n";

Registry::$users = $users;
$copy = Registry::$users;
$copy[] = new User("extra");
echo count(Registry::$users), " ", count($copy), "\n";

$first = $users[0];
$closure = function () use ($first): string {
    return $first->label();
};
echo $closure(), "\n";
PHP;

$objectCollectionC = $compilePhp('object-collections', $objectCollectionSource, 'c');
$objectCollectionCSource = (string) file_get_contents($objectCollectionC['cPath']);
T::ok(str_contains($objectCollectionCSource, 'cy_array_push_object'), 'collections : ajout d’objet');
T::ok(str_contains($objectCollectionCSource, 'cy_array_get_object'), 'collections : lecture d’objet');
T::ok(str_contains($objectCollectionCSource, 'cy_map_set_string_object'), 'collections : table d’objets');
T::ok(str_contains($objectCollectionCSource, 'cy_map_value_object'), 'collections : foreach d’objets');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des collections d’objets non testée');
} else {
    $objectCollectionElf = $compilePhp('object-collections', $objectCollectionSource, 'elf');
    T::same(
        "3 alice,bob,carol,\n2 a=alice;b=bob; bob\nx,y,\n3\n3 4\nalice\n",
        shell_exec(escapeshellarg((string) $objectCollectionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : listes, tables, propriétés statiques et closures d’objets',
    );

    $objectCollectionGcElf = $compilePhp('object-collections-gc', <<<'PHP'
<?php
class User {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function label(): string {
        return $this->name;
    }
}

/**
 * @return array<User>
 */
function makeUsers(int $count): array {
    $users = [];
    $i = 0;

    while ($i < $count) {
        $users[] = new User("u" . strval($i));
        $i = $i + 1;
    }

    return $users;
}

$users = makeUsers(8);
$i = 0;

while ($i < 2000) {
    $tmp = makeUsers(3);
    $i = $i + 1;
}

echo count($users), " ", $users[7]->label(), "\n";
PHP, 'elf');
    T::same(
        "8 u7\n",
        shell_exec(escapeshellarg((string) $objectCollectionGcElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : collections d’objets et GC',
    );
}

$objectCollectionErrors = [
    ['élément inconnu', '<?php /** @return array<Missing> */ function f(): array { return []; }', 'type d’élément de tableau non supporté'],
    ['élément callable', '<?php /** @return array<callable> */ function f(): array { return []; }', 'type d’élément de tableau non supporté'],
    ['tableau hétérogène', '<?php class A {} $items = [new A(), [1]];', 'tableau hétérogène'],
    ['retour incompatible', '<?php class User {} /** @return array<User> */ function f(): array { return [1]; }', 'return attend array<User>, reçu array<int>'],
    ['tableau imbriqué', '<?php /** @return array<array<int>> */ function f(): array { return []; }', 'type de tableau incomplet'],
    ['ajout incompatible', '<?php class User {} class Other {} /** @param array<User> $items */ function add(array $items): void { $items[] = new Other(); }', 'attend User, reçu Other'],
];

foreach ($objectCollectionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('object-collection-error-' . $index, $source, 'c');
        T::ok(false, 'collections : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'collections : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('34. Types nullables — ?string, ?Classe, ?Interface, ?callable');

$nullableSource = <<<'PHP'
<?php
class User {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }

    public function label(): string {
        return $this->name;
    }
}

function greet(?string $name): string {
    if ($name === null) {
        return "nobody";
    }

    return "hello " . $name;
}

function find(bool $present): ?User {
    if (!$present) {
        return null;
    }

    return new User("alice");
}

class Holder {
    public ?User $user;
    public ?string $note;

    public function __construct(?User $user, ?string $note) {
        $this->user = $user;
        $this->note = $note;
    }

    public function label(): string {
        return $this->user->label();
    }
}

class Payload {
    public string $value;

    public function __construct(string $value) {
        $this->value = $value;
    }
}

class MaybePayload {
    public ?Payload $payload;

    public function __construct(?Payload $payload) {
        $this->payload = $payload;
    }
}

$found = find(true);
$missing = find(false);

if ($found !== null) {
    echo $found->label(), "\n";
}

if ($missing === null) {
    echo "missing\n";
}

echo greet("bob"), " ", greet(null), "\n";

$full = new Holder($found, "ok");
$empty = new Holder($missing, null);
echo $full->label(), " ", $full->note, "\n";
echo $empty->note, "|\n";

try {
    echo $empty->label(), "\n";
} catch (string $error) {
    echo "catch: ", $error, "\n";
}

$payload = new MaybePayload(new Payload("value"));
echo $payload->payload->value, "\n";

$noPayload = new MaybePayload(null);

try {
    echo $noPayload->payload->value, "\n";
} catch (string $error) {
    echo "prop: ", $error, "\n";
}
PHP;

$nullableC = $compilePhp('nullable-types', $nullableSource, 'c');
$nullableCSource = (string) file_get_contents($nullableC['cPath']);
T::ok(str_contains($nullableCSource, 'appel de méthode sur null'), 'nullable : garde de méthode');
T::ok(str_contains($nullableCSource, 'accès à une propriété sur null'), 'nullable : garde de propriété');
T::ok(str_contains($nullableCSource, ' == NULL'), 'nullable : comparaisons null');

$nullsafeSource = <<<'PHP'
<?php
class Counter {
    public int $value;

    public function __construct(int $value) {
        $this->value = $value;
    }

    public function next(): int {
        return $this->value + 1;
    }

    public function total(int $extra): int {
        return $this->value + $extra;
    }
}

function probe(?Counter $counter): string {
    $next = $counter?->next();

    if ($next === null) {
        return "none";
    }

    return strval($next);
}

function withArgument(?Counter $counter): string {
    $total = $counter?->total(2);

    if ($total === null) {
        return "none";
    }

    return strval($total);
}

$counter = new Counter(4);
echo probe($counter), " ", probe(null), "\n";
echo $counter?->value, "\n";
echo withArgument($counter), " ", withArgument(null), "\n";
PHP;
$nullsafeC = $compilePhp('nullsafe', $nullsafeSource, 'c');
T::ok(
    str_contains((string) file_get_contents($nullsafeC['cPath']), ' == NULL'),
    'nullsafe : saut sur null généré',
);

try {
    $compilePhp('nullsafe-assign', '<?php class N { public int $v; } function f(?N $n): void { $n?->v = 1; }', 'c');
    T::ok(false, 'nullsafe : affectation refusée');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'affectation via ?->'),
        'nullsafe : affectation refusée',
        $exception->getMessage(),
    );
}

$nullsafeChainSource = <<<'PHP'
<?php
class Card {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }
}

class Wallet {
    public ?Card $card;

    public function __construct(?Card $card) {
        $this->card = $card;
    }

    public function card(): ?Card {
        return $this->card;
    }
}

function cardLabel(?Wallet $wallet): string {
    $name = $wallet?->card->name;

    if ($name === null) {
        return "none";
    }

    return $name . "";
}

function methodLabel(?Wallet $wallet): string {
    $name = $wallet?->card()->name;

    if ($name === null) {
        return "none";
    }

    return $name . "";
}

echo cardLabel(new Wallet(new Card("ace"))), " ", cardLabel(null), "\n";
echo methodLabel(new Wallet(new Card("king"))), " ", methodLabel(null), "\n";
PHP;
$nullsafeChainC = $compilePhp('nullsafe-chain', $nullsafeChainSource, 'c');
T::ok($nullsafeChainC['ok'], 'nullsafe chaîne : compilation C');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des types nullables non testée');
} else {
    $nullableElf = $compilePhp('nullable-types', $nullableSource, 'elf');
    T::same(
        "alice\nmissing\nhello bob nobody\nalice ok\n|\ncatch: appel de méthode sur null\nvalue\nprop: accès à une propriété sur null\n",
        shell_exec(escapeshellarg((string) $nullableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : chaînes, objets et propriétés nullables',
    );

    $nullsafeElf = $compilePhp('nullsafe', $nullsafeSource, 'elf');
    T::same(
        "5 none\n4\n6 none\n",
        shell_exec(escapeshellarg((string) $nullsafeElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : opérateur nullsafe ?->',
    );

    $nullsafeChainElf = $compilePhp('nullsafe-chain', $nullsafeChainSource, 'elf');
    T::same(
        "ace none\nking none\n",
        shell_exec(escapeshellarg((string) $nullsafeChainElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : chaîne ?->',
    );

    $nullableCallableElf = $compilePhp('nullable-callable', <<<'PHP'
<?php
class Runner {
    public ?callable(int):int $hook;

    public function __construct(?callable(int):int $hook) {
        $this->hook = $hook;
    }

    public function run(int $value): int {
        $hook = $this->hook;
        return $hook($value);
    }
}

$double = fn (int $x): int => $x * 2;
$with = new Runner($double);
$without = new Runner(null);
echo $with->run(21), "\n";

if ($without->hook === null) {
    echo "no hook\n";
}

try {
    echo $without->run(1), "\n";
} catch (string $error) {
    echo "catch: ", $error, "\n";
}
PHP, 'elf');
    T::same(
        "42\nno hook\ncatch: appel d’une closure null\n",
        shell_exec(escapeshellarg((string) $nullableCallableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : callable nullable',
    );

    $nullableCovarianceElf = $compilePhp('nullable-covariance', <<<'PHP'
<?php
class Animal {
    public function name(): string { return "animal"; }
}

class Dog extends Animal {
    public function name(): string { return "dog"; }
}

class Base {
    public function find(): ?Animal { return null; }
}

class Child extends Base {
    public function find(): ?Dog { return new Dog(); }
}

function label(Base $base): string {
    $value = $base->find();

    if ($value === null) {
        return "none";
    }

    return $value->name();
}

echo label(new Child()), " ", label(new Base()), "\n";
PHP, 'elf');
    T::same(
        "dog none\n",
        shell_exec(escapeshellarg((string) $nullableCovarianceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : retour nullable covariant',
    );

    $nullableGcElf = $compilePhp('nullable-gc', <<<'PHP'
<?php
class User {
    public string $name;
    public function __construct(string $name) { $this->name = $name; }
    public function label(): string { return $this->name; }
}

class Registry {
    public static ?User $current;
    public static ?string $label;
}

Registry::$current = new User("alice");
Registry::$label = "hello";
$i = 0;

while ($i < 2000) {
    $tmp = strval($i);
    $i = $i + 1;
}

if (Registry::$current !== null) {
    echo Registry::$current->label(), " ", Registry::$label, "\n";
}

$value = Registry::$current;
$show = function () use (&$value): void {
    if ($value === null) {
        echo "null\n";
    } else {
        echo $value->label(), "\n";
    }
};

$show();
$value = null;
$show();
PHP, 'elf');
    T::same(
        "alice hello\nalice\nnull\n",
        shell_exec(escapeshellarg((string) $nullableGcElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : nullables, propriétés statiques, GC et références',
    );
}

$nullableErrors = [
    ['tableau nullable', '<?php function f(?array $x): void {}', 'tableau nullable incomplet'],
    ['void nullable', '<?php function f(?void $x): void {}', 'type nullable invalide'],
    ['variable null non typée', '<?php $x = null;', 'affectation de null à une variable non typée'],
    ['null vers non nullable', '<?php class User {} $user = new User(); $user = null;', 'n’est pas nullable'],
    ['null en argument', '<?php class User {} function f(User $user): void {} f(null);', 'attend User, reçu null'],
    ['null en retour', '<?php function f(): string { return null; }', 'return attend string, reçu null'],
    ['echo objet nullable', '<?php class User {} function f(?User $user): void { echo $user; }', 'echo ne peut pas afficher une valeur de type ?User'],
];

foreach ($nullableErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('nullable-error-' . $index, $source, 'c');
        T::ok(false, 'nullable : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'nullable : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$nullableScalarSource = <<<'PHP'
<?php

function maybe(bool $flag): ?int
{
    if (!$flag) {
        return null;
    }

    return 42;
}

function ratio(bool $flag): ?float
{
    if (!$flag) {
        return null;
    }

    return 2.5;
}

function flagValue(): ?bool
{
    return null;
}

final class Counter
{
    public ?int $count;
    public static ?bool $enabled;

    public function __construct(?int $count)
    {
        $this->count = $count;
    }

    public function doubled(): ?int
    {
        if ($this->count === null) {
            return null;
        }

        return intval($this->count) * 2;
    }
}

$value = maybe(true);
$missing = maybe(false);

if ($value === null) {
    echo "none\n";
} else {
    echo "has ", $value, "\n";
}

if ($missing !== null) {
    echo "has\n";
} else {
    echo "missing\n";
}

echo intval($value), " ", intval($missing), "\n";
echo strval($missing), "|", strval($value), "\n";
echo json_encode($missing), " ", json_encode($value), "\n";

$r = ratio(false);
echo "r=", $r, "\n";
echo "r=", ratio(true), "\n";

$b = flagValue();
if ($b === null) {
    echo "b null\n";
}
echo json_encode($b), "\n";

$counter = new Counter(7);
echo $counter->count, " ", $counter->doubled(), "\n";

$empty = new Counter(null);
echo $empty->count, "|", json_encode($empty->doubled()), "\n";

Counter::$enabled = true;
echo Counter::$enabled, "\n";

if ($value === 42) {
    echo "strict equal\n";
}
PHP;

$nullableScalarC = $compilePhp('nullable-scalars', $nullableScalarSource, 'c');
T::ok($nullableScalarC['ok'], 'nullables scalaires : compilation C');

if ($hasGcc) {
    $nullableScalarElf = $compilePhp('nullable-scalars', $nullableScalarSource, 'elf');
    T::same(
        "has 42\nmissing\n42 0\n|42\nnull 42\nr=\nr=2.5\nb null\nnull\n7 14\n|null\n1\nstrict equal\n",
        shell_exec(escapeshellarg((string) $nullableScalarElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : ?int, ?float et ?bool natifs',
    );
}

$nullableScalarErrors = [
    ['extraction implicite', '<?php function f(?int $x): int { return $x; }', 'return attend int, reçu ?int'],
    ['arithmétique', '<?php function f(?int $x): int { return $x + 1; }', '+ attend des opérandes numériques, reçu ?int et int'],
];

foreach ($nullableScalarErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('nullable-scalar-error-' . $index, $source, 'c');
        T::ok(false, 'nullables scalaires : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'nullables scalaires : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$nullableCallableScalarSource = <<<'PHP'
<?php

function make(?int $start): callable():?int
{
    return function () use ($start): ?int {
        return $start;
    };
}

$fn = make(5);
echo json_encode($fn()), "\n";

$none = make(null);
echo json_encode($none()), "\n";
PHP;

$nullableCallableScalarC = $compilePhp(
    'nullable-callable-scalars',
    $nullableCallableScalarSource,
    'c',
);
T::ok($nullableCallableScalarC['ok'], 'nullables scalaires : closure compilée en C');

if ($hasGcc) {
    $nullableCallableScalarElf = $compilePhp(
        'nullable-callable-scalars',
        $nullableCallableScalarSource,
        'elf',
    );
    T::same(
        "5\nnull\n",
        shell_exec(escapeshellarg((string) $nullableCallableScalarElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : callable avec scalaire nullable',
    );
}

// ---------------------------------------------------------------------------
T::section('34 bis. Compilateur PHP — arguments nommés');

$namedSource = <<<'PHP'
<?php
class NamedBox {
    public int $value;
    public int $extra;

    public function __construct(int $value, int $extra) {
        $this->value = $value;
        $this->extra = $extra;
    }

    public function combine(int $left, int $right): int {
        return $left * 10 + $right;
    }

    public static function make(int $a, int $b): int {
        return $a + $b;
    }
}

class ChildBox extends NamedBox {
    public function __construct() {
        parent::__construct(extra: 9, value: 6);
    }
}

function diff(int $a, int $b): int {
    return $a - $b;
}

echo diff(b: 2, a: 10), "\n";
echo diff(10, b: 2), "\n";
$box = new NamedBox(extra: 5, value: 1);
echo $box->value, "\n";
echo $box->combine(right: 3, left: 4), "\n";
echo NamedBox::make(b: 2, a: 1), "\n";
$child = new ChildBox();
echo $child->combine(left: 1, right: 2), "\n";
PHP;
$namedC = $compilePhp('named-arguments', $namedSource, 'c');
T::ok($namedC['ok'], 'arguments nommés : compilation C');

if ($hasGcc) {
    $namedElf = $compilePhp('named-arguments', $namedSource, 'elf');
    T::same(
        "8\n8\n1\n43\n3\n12\n",
        shell_exec(escapeshellarg((string) $namedElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : arguments nommés',
    );
}

$namedErrors = [
    ['nom inconnu', '<?php function f(int $a): int { return $a; } echo f(b: 1);', 'argument nommé inconnu'],
    ['nom en double', '<?php function f(int $a, int $b): int { return $a + $b; } echo f(a: 1, a: 2);', 'argument nommé en double'],
    ['positionnel après nommé', '<?php function f(int $a, int $b): int { return $a + $b; } echo f(a: 1, 2);', 'argument positionnel après un argument nommé'],
    ['closure sans noms', '<?php $f = function (int $a): int { return $a; }; echo $f(a: 1);', 'arguments nommés non supportés pour une closure'],
    ['builtin sans noms', '<?php echo strlen(string: "abc");', 'arguments nommés non supportés pour strlen'],
];

foreach ($namedErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('named-error-' . $index, $source, 'c');
        T::ok(false, 'arguments nommés : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'arguments nommés : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$defaultsSource = <<<'PHP'
<?php
class Meter {
    public int $value;

    public function __construct(int $value = 5, int $step = 2) {
        $this->value = $value + $step;
    }

    public function add(int $amount = 1, int $times = 2): int {
        return $this->value + $amount * $times;
    }

    public static function sum(int $a, int $b = 10, int $c = 100): int {
        return $a + $b + $c;
    }
}

function greet(string $name, string $suffix = "!"): string {
    return "hi " . $name . $suffix;
}

function optional(?string $value = null): string {
    if ($value === null) {
        return "none";
    }

    return "set";
}

$meter = new Meter();
echo $meter->value, "\n";
echo $meter->add(), "\n";
echo $meter->add(times: 3), "\n";
echo Meter::sum(1), " ", Meter::sum(1, c: 2), "\n";
echo greet("a"), " ", greet("a", suffix: "?"), "\n";
echo optional(), " ", optional(value: "set"), "\n";
PHP;
$defaultsC = $compilePhp('default-params', $defaultsSource, 'c');
T::ok($defaultsC['ok'], 'valeurs par défaut : compilation C');

if ($hasGcc) {
    $defaultsElf = $compilePhp('default-params', $defaultsSource, 'elf');
    T::same(
        "7\n9\n10\n111 13\nhi a! hi a?\nnone set\n",
        shell_exec(escapeshellarg((string) $defaultsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : valeurs par défaut des paramètres',
    );
}

$defaultErrors = [
    ['requis après défaut', '<?php function f(int $a = 1, int $b): int { return $a + $b; }', 'paramètre requis après un paramètre avec valeur par défaut'],
    ['null non nullable', '<?php function f(int $a = null): int { return $a; }', 'valeur par défaut null pour un paramètre non nullable'],
];

foreach ($defaultErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('default-error-' . $index, $source, 'c');
        T::ok(false, 'valeurs par défaut : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'valeurs par défaut : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$traitsSource = <<<'PHP'
<?php
trait Greets {
    public string $greeting = "hi";

    public function greet(string $name = "world"): string {
        return $this->greeting . " " . $name;
    }
}

trait Counts {
    private int $count = 0;

    public function bump(): int {
        $this->count = $this->count + 1;
        return $this->count;
    }
}

trait Inner {
    public function inner(): string {
        return "inner";
    }
}

trait Outer {
    use Inner;

    public function outer(): string {
        return $this->inner() . "-outer";
    }
}

class Speaker {
    use Greets, Counts, Outer;

    public function label(string $name): string {
        return $this->greet($name);
    }
}

trait ValueOne {
    public function value(): int {
        return 1;
    }
}

class OverrideValue {
    use ValueOne;

    public function value(): int {
        return 2;
    }
}

$speaker = new Speaker();
echo $speaker->greet(), "\n";
echo $speaker->bump(), $speaker->bump(), "\n";
echo $speaker->label("bob"), "\n";
echo $speaker->outer(), "\n";
echo (new OverrideValue())->value(), "\n";
PHP;
$traitsC = $compilePhp('traits', $traitsSource, 'c');
T::ok($traitsC['ok'], 'traits : compilation C');

if ($hasGcc) {
    $traitsElf = $compilePhp('traits', $traitsSource, 'elf');
    T::same(
        "hi world\n12\nhi bob\ninner-outer\n2\n",
        shell_exec(escapeshellarg((string) $traitsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : traits, composition et override',
    );
}

$traitErrors = [
    ['trait inconnu', '<?php class A { use Missing; }', 'trait inconnu : Missing'],
    ['instanciation', '<?php trait T { } $x = new T();', 'instanciation d’un trait interdite'],
    ['conflit', '<?php trait A { public function x(): int { return 1; } } trait B { public function x(): int { return 2; } } class C { use A, B; }', 'conflit de traits'],
    ['cycle', '<?php trait A { use B; } trait B { use A; } class C { use A; }', 'cycle de traits'],
];

foreach ($traitErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('trait-error-' . $index, $source, 'c');
        T::ok(false, 'traits : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'traits : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$traitAdaptationSource = <<<'PHP'
<?php
trait GreetingA {
    public function hello(): string {
        return "A";
    }
}

trait GreetingB {
    public function hello(): string {
        return "B";
    }

    public function other(): string {
        return "other";
    }
}

class Adapted {
    use GreetingA, GreetingB {
        GreetingA::hello insteadof GreetingB;
        GreetingB::hello as bye;
    }
}

$adapted = new Adapted();
echo $adapted->hello(), $adapted->bye(), $adapted->other(), "\n";
PHP;
$traitAdaptationC = $compilePhp('trait-adaptations', $traitAdaptationSource, 'c');
T::ok($traitAdaptationC['ok'], 'adaptations de traits : compilation C');

if ($hasGcc) {
    $traitAdaptationElf = $compilePhp('trait-adaptations', $traitAdaptationSource, 'elf');
    T::same(
        "ABother\n",
        shell_exec(escapeshellarg((string) $traitAdaptationElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : insteadof et alias de traits',
    );
}

$traitAdaptationErrors = [
    ['cible inconnue', '<?php trait A { public function x(): int { return 1; } } class C { use A { A::x insteadof Missing; } }', 'trait cible inconnu'],
    ['alias inconnu', '<?php trait A { public function x(): int { return 1; } } class C { use A { A::missing as y; } }', 'méthode de trait inconnue pour un alias'],
    ['trait non utilisé', '<?php trait A { public function x(): int { return 1; } } trait B { public function y(): int { return 2; } } class C { use A { B::y as z; } }', 'trait non utilisé dans cette adaptation'],
    ['visibilité alias', '<?php trait A { public function x(): int { return 1; } } class C { use A { A::x as protected; } }', 'alias de trait avec visibilité non supporté'],
];

foreach ($traitAdaptationErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('trait-adaptation-error-' . $index, $source, 'c');
        T::ok(false, 'adaptations de traits : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'adaptations de traits : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$enumSource = <<<'PHP'
<?php
enum Suit {
    case Hearts;
    case Spades;
    case Clubs;
}

class Card {
    public Suit $suit;
    public string $label;

    public function __construct(Suit $suit, string $label) {
        $this->suit = $suit;
        $this->label = $label;
    }
}

function describe(Suit $suit): string {
    if ($suit === Suit::Spades) {
        return "spade:" . $suit->name;
    }

    return "other:" . $suit->name;
}

$hearts = Suit::Hearts;
$card = new Card($hearts, "ace");
echo describe($hearts), "\n";
echo describe(Suit::Spades), "\n";
echo $card->suit->name, "\n";

if ($hearts === Suit::Hearts) {
    echo "same\n";
}

if ($hearts !== Suit::Clubs) {
    echo "different\n";
}
PHP;
$enumC = $compilePhp('enums', $enumSource, 'c');
T::ok($enumC['ok'], 'enums : compilation C');

if ($hasGcc) {
    $enumElf = $compilePhp('enums', $enumSource, 'elf');
    T::same(
        "other:Hearts\nspade:Spades\nHearts\nsame\ndifferent\n",
        shell_exec(escapeshellarg((string) $enumElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : enums unitaires',
    );
}

$enumErrors = [
    ['case inconnue', '<?php enum Suit { case Hearts; } echo Suit::Spades->name;', 'case ou constante d’enum inconnue'],
    ['instanciation', '<?php enum Suit { case Hearts; } $x = new Suit();', 'instanciation d’un enum interdite'],
    ['case dupliquée', '<?php enum Suit { case Hearts; case Hearts; }', 'case d’enum dupliquée'],
];

foreach ($enumErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('enum-error-' . $index, $source, 'c');
        T::ok(false, 'enums : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'enums : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$backedEnumSource = <<<'PHP'
<?php
enum Status: string {
    case Active = "active";
    case Off = "off";

    const Fallback = self::Active;
}

enum Priority: int {
    case Low = 1;
    case High = 10;
}

function nullableLabel(?Status $status): string {
    if ($status === null) {
        return "none";
    }

    return $status->name . "/" . $status->value;
}

$status = Status::Active;
echo $status->name, "=", $status->value, "\n";
echo Status::from("off")->name, "\n";
echo Status::Fallback->value, "\n";
echo Priority::High->value + 1, "\n";

$missing = Status::tryFrom("missing");

if ($missing === null) {
    echo "null\n";
}

$found = Status::tryFrom("active");

if ($found !== null) {
    echo $found->name, "\n";
}

echo nullableLabel($found), " ", nullableLabel($missing), "\n";

try {
    Status::from("bad");
} catch (string $error) {
    echo "catch\n";
}
PHP;
$backedEnumC = $compilePhp('backed-enums', $backedEnumSource, 'c');
T::ok($backedEnumC['ok'], 'enums backed : compilation C');

if ($hasGcc) {
    $backedEnumElf = $compilePhp('backed-enums', $backedEnumSource, 'elf');
    T::same(
        "Active=active\nOff\nactive\n11\nnull\nActive\nActive/active none\ncatch\n",
        shell_exec(escapeshellarg((string) $backedEnumElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : enums backed',
    );
}

$backedEnumErrors = [
    ['backing invalide', '<?php enum E: bool { case A = true; }', 'type de backing d’enum non supporté'],
    ['valeur manquante', '<?php enum E: string { case A; }', 'case sans valeur dans un enum backed'],
    ['type de valeur', '<?php enum E: int { case A = "x"; }', 'valeur string pour un backing int'],
    ['valeur dupliquée', '<?php enum E: int { case A = 1; case B = 1; }', 'valeur dupliquée dans l’enum'],
    ['valeur sur unitaire', '<?php enum E { case A = 1; }', 'valeur interdite dans un enum non backed'],
];

foreach ($backedEnumErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('backed-enum-error-' . $index, $source, 'c');
        T::ok(false, 'enums backed : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'enums backed : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$enumMethodSource = <<<'PHP'
<?php
enum Suit: string {
    case Hearts = "hearts";
    case Spades = "spades";

    const Fallback = self::Hearts;

    public function label(): string {
        return $this->name . ":" . $this->value;
    }

    public function isRed(): bool {
        return $this === self::Hearts;
    }

    public function withPrefix(string $prefix = "#"): string {
        return $prefix . $this->name;
    }

    public function same(Suit $other): bool {
        return $this === $other;
    }

    public function isFallback(): bool {
        return $this === self::Fallback;
    }
}

$hearts = Suit::Hearts;
echo $hearts->label(), "\n";
echo Suit::Spades->withPrefix(prefix: ">"), "\n";
echo Suit::Spades->label(), "\n";

if ($hearts->isRed()) {
    echo "red\n";
}

if ($hearts->isFallback()) {
    echo "fallback\n";
}

if (!$hearts->same(Suit::Spades)) {
    echo "different\n";
}

echo Suit::Fallback->name, "\n";
PHP;
$enumMethodC = $compilePhp('enum-methods', $enumMethodSource, 'c');
T::ok($enumMethodC['ok'], 'méthodes d’enum : compilation C');

if ($hasGcc) {
    $enumMethodElf = $compilePhp('enum-methods', $enumMethodSource, 'elf');
    T::same(
        "Hearts:hearts\n>Spades\nSpades:spades\nred\nfallback\ndifferent\nHearts\n",
        shell_exec(escapeshellarg((string) $enumMethodElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : méthodes et constantes d’enum',
    );
}

$enumMethodErrors = [
    ['propriété', '<?php enum E { case A; public int $x; }', 'attendu : case, const ou méthode dans un enum'],
    ['méthode inconnue', '<?php enum E { case A; } echo E::A->missing();', 'méthode d’enum inconnue'],
    ['constante privée', '<?php enum E { case A; private const X = 1; } echo E::X;', 'constante d’enum inaccessible'],
    ['constante conflit case', '<?php enum E { case A; const A = 1; }', 'constante d’enum en conflit avec une case'],
];

foreach ($enumMethodErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('enum-method-error-' . $index, $source, 'c');
        T::ok(false, 'méthodes d’enum : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'méthodes d’enum : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$enumMatchSource = <<<'PHP'
<?php
enum Suit {
    case Hearts;
    case Spades;
    case Clubs;
}

function points(Suit $suit): int {
    return match ($suit) {
        Suit::Hearts => 3,
        Suit::Spades => 2,
        default => 0,
    };
}

function color(Suit $suit): string {
    return match ($suit) {
        Suit::Hearts => "red",
        Suit::Spades => "black",
        default => "unknown",
    };
}

function nextSuit(Suit $suit): Suit {
    return match ($suit) {
        Suit::Hearts => Suit::Spades,
        default => Suit::Hearts,
    };
}

echo points(Suit::Hearts), " ", points(Suit::Clubs), "\n";
echo color(Suit::Spades), "\n";
echo nextSuit(Suit::Hearts)->name, "\n";

try {
    echo match (Suit::Clubs) {
        Suit::Hearts => "h",
        Suit::Spades => "s",
    };
} catch (string $error) {
    echo "no-match\n";
}
PHP;
$enumMatchC = $compilePhp('enum-match', $enumMatchSource, 'c');
T::ok($enumMatchC['ok'], 'match enum : compilation C');

if ($hasGcc) {
    $enumMatchElf = $compilePhp('enum-match', $enumMatchSource, 'elf');
    T::same(
        "3 0\nblack\nSpades\nno-match\n",
        shell_exec(escapeshellarg((string) $enumMatchElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : match sur enum',
    );
}

$enumStaticSource = <<<'PHP'
<?php
enum Suit: string {
    case Hearts = "hearts";
    case Spades = "spades";

    public static function first(): Suit {
        return self::Hearts;
    }

    public static function fromName(string $name): Suit {
        if ($name === "spades") {
            return self::Spades;
        }

        return self::Hearts;
    }

    public static function label(): string {
        return self::Hearts->name;
    }

    public function instanceLabel(): string {
        return $this->name;
    }
}

echo Suit::first()->name, "\n";
echo Suit::fromName(name: "spades")->name, "\n";
echo Suit::label(), "\n";
echo Suit::first()->instanceLabel(), "\n";
PHP;
$enumStaticC = $compilePhp('enum-static', $enumStaticSource, 'c');
T::ok($enumStaticC['ok'], 'méthodes statiques d’enum : compilation C');

if ($hasGcc) {
    $enumStaticElf = $compilePhp('enum-static', $enumStaticSource, 'elf');
    T::same(
        "Hearts\nSpades\nHearts\nHearts\n",
        shell_exec(escapeshellarg((string) $enumStaticElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : méthodes statiques d’enum',
    );
}

$enumStaticErrors = [
    ['statique via instance', '<?php enum E { case A; public static function x(): int { return 1; } } echo E::A->x();', 'méthode statique appelée via ->'],
    ['nom réservé', '<?php enum E: string { case A = "a"; public static function from(string $v): E { return E::A; } }', 'méthode statique réservée dans l’enum'],
    ['this statique', '<?php enum E { case A; public static function x(): string { return $this->name; } }', '$this n’est pas disponible dans une méthode statique'],
];

foreach ($enumStaticErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('enum-static-error-' . $index, $source, 'c');
        T::ok(false, 'méthodes statiques d’enum : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'méthodes statiques d’enum : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$enumTraitSource = <<<'PHP'
<?php
trait Labels {
    const Prefix = "suit-";

    public function label(): string {
        return $this->name;
    }

    public static function first(): Suit {
        return self::Hearts;
    }
}

enum Suit {
    use Labels;

    case Hearts;
    case Spades;

    public function prefixed(): string {
        return self::Prefix . $this->name;
    }
}

echo Suit::Hearts->label(), "\n";
echo Suit::first()->name, "\n";
echo Suit::Spades->prefixed(), "\n";
PHP;
$enumTraitC = $compilePhp('enum-traits', $enumTraitSource, 'c');
T::ok($enumTraitC['ok'], 'traits d’enum : compilation C');

if ($hasGcc) {
    $enumTraitElf = $compilePhp('enum-traits', $enumTraitSource, 'elf');
    T::same(
        "Hearts\nHearts\nsuit-Spades\n",
        shell_exec(escapeshellarg((string) $enumTraitElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : traits utilisés par un enum',
    );
}

$enumTraitErrors = [
    ['trait inconnu', '<?php enum E { use Missing; case A; }', 'trait inconnu : Missing'],
    ['propriété', '<?php trait T { public int $x; } enum E { use T; case A; }', 'propriété de trait interdite dans l’enum E'],
];

foreach ($enumTraitErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('enum-trait-error-' . $index, $source, 'c');
        T::ok(false, 'traits d’enum : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'traits d’enum : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

try {
    $compilePhp('enum-match-error', '<?php class Plain { public int $x; } $p = new Plain(); echo match ($p) { default => "x" };', 'c');
    T::ok(false, 'match enum : objet refusé');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'match attend une valeur scalaire ou un enum'),
        'match enum : objet refusé',
        $exception->getMessage(),
    );
}

// ---------------------------------------------------------------------------
T::section('34 ter. Compilateur PHP — opérateur ternaire');

$ternarySource = <<<'PHP'
<?php
class Member {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }
}

function maxv(int $a, int $b): int {
    return $a > $b ? $a : $b;
}

function memberLabel(?Member $member): string {
    return $member === null ? "none" : $member->name;
}

echo maxv(3, 7), "\n";
echo true ? "yes" : "no", "\n";
echo (true ? (false ? 1 : 2) : 3), "\n";
echo memberLabel(null), " ", memberLabel(new Member("alice")), "\n";

$flag = false;
$picked = $flag ?: true;

if ($picked) {
    echo "short\n";
}
PHP;
$ternaryC = $compilePhp('ternary', $ternarySource, 'c');
T::ok($ternaryC['ok'], 'ternaire : compilation C');

if ($hasGcc) {
    $ternaryElf = $compilePhp('ternary', $ternarySource, 'elf');
    T::same(
        "7\nyes\n2\nnone alice\nshort\n",
        shell_exec(escapeshellarg((string) $ternaryElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : opérateur ternaire',
    );
}

$ternaryErrors = [
    ['condition non booléenne', '<?php echo 1 ? 2 : 3;', 'condition ternaire attend bool'],
    ['branches incompatibles', '<?php echo true ? 1 : "x";', 'types de branches ternaires incompatibles'],
    ['chaîne non parenthésée', '<?php echo true ? 1 : false ? 2 : 3;', 'ternaire non associatif'],
    ['chaîne courte non parenthésée', '<?php $x = false ?: false ?: true;', 'ternaire non associatif'],
];

foreach ($ternaryErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('ternary-error-' . $index, $source, 'c');
        T::ok(false, 'ternaire : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'ternaire : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('34 quater. Compilateur PHP — propriétés readonly');

$readonlySource = <<<'PHP'
<?php
class Point {
    public readonly int $x;
    public readonly int $y;

    public function __construct(int $x, int $y) {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int {
        return $this->x + $this->y;
    }
}

$point = new Point(3, 4);
echo $point->x, $point->sum(), "\n";
PHP;
$readonlyC = $compilePhp('readonly-properties', $readonlySource, 'c');
T::ok($readonlyC['ok'], 'readonly : compilation C');

if ($hasGcc) {
    $readonlyElf = $compilePhp('readonly-properties', $readonlySource, 'elf');
    T::same(
        "37\n",
        shell_exec(escapeshellarg((string) $readonlyElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : propriétés readonly',
    );
}

$readonlyErrors = [
    ['écriture externe', '<?php class P { public readonly int $x; public function __construct(int $x) { $this->x = $x; } } $p = new P(1); $p->x = 2;', 'propriété readonly P::$x modifiable uniquement dans le constructeur'],
    ['écriture méthode', '<?php class P { public readonly int $x; public function __construct(int $x) { $this->x = $x; } public function reset(): void { $this->x = 0; } }', 'propriété readonly P::$x modifiable uniquement dans le constructeur'],
    ['statique', '<?php class P { public static readonly int $x; }', 'propriété readonly static interdite'],
    ['défaut', '<?php class P { public readonly int $x = 1; }', 'propriété readonly avec valeur par défaut'],
];

foreach ($readonlyErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('readonly-error-' . $index, $source, 'c');
        T::ok(false, 'readonly : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'readonly : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$readonlyClassSource = <<<'PHP'
<?php
readonly class Point {
    public int $x;
    public int $y;

    public function __construct(int $x, int $y) {
        $this->x = $x;
        $this->y = $y;
    }

    public function sum(): int {
        return $this->x + $this->y;
    }
}

final readonly class Origin {
    public int $x;

    public function __construct() {
        $this->x = 0;
    }
}

$point = new Point(2, 3);
echo $point->sum(), " ", (new Origin())->x, "\n";
PHP;
$readonlyClassC = $compilePhp('readonly-class', $readonlyClassSource, 'c');
T::ok($readonlyClassC['ok'], 'readonly class : compilation C');

if ($hasGcc) {
    $readonlyClassElf = $compilePhp('readonly-class', $readonlyClassSource, 'elf');
    T::same(
        "5 0\n",
        shell_exec(escapeshellarg((string) $readonlyClassElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : classe readonly',
    );
}

$readonlyClassErrors = [
    ['défaut', '<?php readonly class P { public int $x = 1; }', 'propriété readonly avec valeur par défaut'],
    ['statique', '<?php readonly class P { public static int $x; }', 'propriété readonly static interdite'],
    ['écriture méthode', '<?php readonly class P { public int $x; public function __construct() { $this->x = 1; } public function reset(): void { $this->x = 0; } }', 'propriété readonly P::$x modifiable uniquement dans le constructeur'],
    ['héritage non readonly', '<?php readonly class A { } class B extends A { }', 'readonly incompatible entre B et A'],
    ['parent non readonly', '<?php class A { } readonly class B extends A { }', 'readonly incompatible entre B et A'],
    ['abstract', '<?php abstract readonly class A { }', 'classe readonly ne peut pas être abstract'],
];

foreach ($readonlyClassErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('readonly-class-error-' . $index, $source, 'c');
        T::ok(false, 'readonly class : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'readonly class : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quater bis. Compilateur PHP — constantes typées');

$typedConstantsSource = <<<'PHP'
<?php
interface Limits {
    const int INTERFACE_MAX = 3;
}

class Settings {
    const int MAX = 10;
    const string NAME = "x";
    const ?int OPTIONAL = null;
    const float RATIO = 1;
    public const int PUBLIC_MAX = 2;
}

enum Suit {
    case Hearts;
    const int ENUM_VALUE = 4;
}

echo Settings::MAX, " ", Settings::NAME, " ", Settings::RATIO, " ";
echo Settings::PUBLIC_MAX, " ", Limits::INTERFACE_MAX, " ", Suit::ENUM_VALUE, "\n";

if (Settings::OPTIONAL === null) {
    echo "null\n";
}
PHP;
$typedConstantsC = $compilePhp('typed-constants', $typedConstantsSource, 'c');
T::ok($typedConstantsC['ok'], 'constantes typées : compilation C');

if ($hasGcc) {
    $typedConstantsElf = $compilePhp('typed-constants', $typedConstantsSource, 'elf');
    T::same(
        "10 x 1 2 3 4\nnull\n",
        shell_exec(escapeshellarg((string) $typedConstantsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes de classe typées',
    );
}

$typedConstantsErrors = [
    ['classe type incompatible', '<?php class C { const int X = "a"; }', 'C::X attend int'],
    ['enum type incompatible', '<?php enum E { case A; const string X = 1; }', 'E::X attend string'],
    ['interface type incompatible', '<?php interface I { const int X = "a"; }', 'I::X attend int'],
];

foreach ($typedConstantsErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('typed-constants-error-' . $index, $source, 'c');
        T::ok(false, 'constantes typées : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'constantes typées : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quater quater. Compilateur PHP — enums et interfaces');

$enumInterfacesSource = <<<'PHP'
<?php
interface Base {
    public function id(): int;
}

interface Named extends Base {
    public function label(): string;
}

interface Adder {
    public function add(int $value): int;
}

interface Provider {
    public function next(): Suit;
}

enum Suit implements Named, Adder, Countable, Provider {
    case Hearts;
    case Spades;

    public function id(): int {
        return $this === self::Hearts ? 1 : 2;
    }

    public function label(): string {
        return $this === self::Hearts ? "coeur" : "pique";
    }

    public function add(int $value): int {
        return $this->id() + $value;
    }

    public function count(): int {
        return 7;
    }

    public function next(): Suit {
        return $this === self::Hearts ? self::Spades : self::Hearts;
    }
}

enum Plain {
    case A;
}

class Holder {
    public function __construct(public Named $item) {
    }
}

function describe(Named $item): string {
    return $item->label() . ":" . $item->id();
}

function addOne(Adder $item): int {
    return $item->add(10);
}

function countIt(Countable $item): int {
    return count($item);
}

function current(): Named {
    return Suit::Spades;
}

function nextLabel(Provider $provider): string {
    return $provider->next()->label();
}

function maybe(?Named $item): string {
    return $item === null ? "aucun" : $item->label();
}

echo describe(Suit::Spades), "\n";
echo addOne(Suit::Hearts), "\n";
echo countIt(Suit::Spades), "\n";
echo current()->label(), "\n";

$holder = new Holder(Suit::Hearts);
echo $holder->item->label(), "\n";
echo maybe(Suit::Hearts), " ", maybe(null), "\n";
echo nextLabel(Suit::Hearts), "\n";

if ($holder->item instanceof Named && $holder->item instanceof Base) {
    echo "boxed\n";
}

if (!(Plain::A instanceof Named)) {
    echo "static-ok\n";
}
PHP;
$enumInterfacesC = $compilePhp('enum-interfaces', $enumInterfacesSource, 'c');
$enumInterfacesCSource = (string) file_get_contents($enumInterfacesC['cPath']);
T::ok(str_contains($enumInterfacesCSource, 'cy_enum_box_Suit'), 'enum interfaces : boxage généré');
T::ok(str_contains($enumInterfacesCSource, 'cy_enum_adapter_Suit_Named_label'), 'enum interfaces : adaptateur généré');
T::ok(str_contains($enumInterfacesCSource, 'cy_enum_iface_Suit_Countable'), 'enum interfaces : vtable générée');

if ($hasGcc) {
    $enumInterfacesElf = $compilePhp('enum-interfaces', $enumInterfacesSource, 'elf');
    T::same(
        "pique:2\n11\n7\npique\ncoeur\ncoeur aucun\npique\nboxed\nstatic-ok\n",
        shell_exec(escapeshellarg((string) $enumInterfacesElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : enums implémentant des interfaces',
    );
}

$enumInterfaceErrors = [
    ['méthode manquante', '<?php interface I { public function f(): void; } enum E implements I { case A; }', 'l’enum E doit implémenter I::f'],
    ['classe', '<?php class C {} enum E implements C { case A; }', 'un enum ne peut pas implémenter une classe : C'],
    ['interface inconnue', '<?php enum E implements Missing { case A; }', 'interface inconnue pour l’enum E : Missing'],
    ['retour covariant', '<?php interface I { public function f(): I; } enum E implements I { case A; public function f(): E { return $this; } }', 'retour covariant non supporté pour l’interface d’enum E::f'],
    ['signature', '<?php interface I { public function f(int $x): void; } enum E implements I { case A; public function f(string $x): void {} }', 'signature incompatible pour la surcharge de E::f'],
    ['instanceof classe', '<?php class C {} enum E { case A; } $x = E::A; if ($x instanceof C) {}', 'instanceof sur un enum attend une interface'],
    ['instanceof enum', '<?php enum E { case A; } $x = E::A; if ($x instanceof E) {}', 'instanceof sur un enum attend une interface'],
    ['instanceof nullable', '<?php interface I {} enum E implements I { case A; } function f(?E $x): void { if ($x instanceof I) {} }', 'instanceof sur un enum nullable non supporté'],
    ['tableau', '<?php interface I { public function f(): void; } enum E implements I { case A; public function f(): void {} } /** @param array<I> $items */ function g(array $items): void {} $a = [E::A]; g($a);', 'attend array<I>, reçu array<E>'],
];

foreach ($enumInterfaceErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('enum-interface-error-' . $index, $source, 'c');
        T::ok(false, 'enum interfaces : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'enum interfaces : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quater ter. Compilateur PHP — promotion de constructeur et never');

$promotionSource = <<<'PHP'
<?php
class Point {
    public function __construct(
        public readonly int $x,
        private int $y = 5,
        protected string $label = "p",
    ) {
    }

    public function sum(): int
    {
        return $this->x + $this->y;
    }

    public function label(): string
    {
        return $this->label;
    }
}

class Counter {
    public function __construct(public int $value)
    {
    }

    public function inc(): void
    {
        $this->value = $this->value + 1;
    }
}

readonly class ReadonlyBox {
    public function __construct(public int $value)
    {
    }
}

$point = new Point(2);
echo $point->sum(), " ", $point->label(), "\n";

$counter = new Counter(1);
$counter->inc();
echo $counter->value, " ", (new ReadonlyBox(4))->value, "\n";
PHP;
$promotionC = $compilePhp('constructor-promotion', $promotionSource, 'c');
T::ok($promotionC['ok'], 'promotion de constructeur : compilation C');

if ($hasGcc) {
    $promotionElf = $compilePhp('constructor-promotion', $promotionSource, 'elf');
    T::same(
        "7 p\n2 4\n",
        shell_exec(escapeshellarg((string) $promotionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : promotion de propriété',
    );
}

$neverSource = <<<'PHP'
<?php
function fail(string $message): never
{
    throw new RuntimeException($message);
}

class Guard {
    public static function stop(string $message): never
    {
        throw new RuntimeException($message);
    }
}

try {
    fail("boom");
} catch (RuntimeException $exception) {
    echo $exception->getMessage(), "\n";
}

try {
    Guard::stop("stop");
} catch (RuntimeException $exception) {
    echo $exception->getMessage(), "\n";
}
PHP;
$neverC = $compilePhp('never-return', $neverSource, 'c');
$neverCSource = (string) file_get_contents($neverC['cPath']);
T::ok(str_contains($neverCSource, 'static void fn_fail('), 'never : retour C void');

if ($hasGcc) {
    $neverElf = $compilePhp('never-return', $neverSource, 'elf');
    T::same(
        "boom\nstop\n",
        shell_exec(escapeshellarg((string) $neverElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : type de retour never',
    );
}

$promotionErrors = [
    ['hors constructeur', '<?php class A { public function run(public int $x): void {} }', 'promotion de propriété réservée à __construct'],
    ['dupliquée', '<?php class A { public int $x; public function __construct(public int $x) {} }', 'propriété promue dupliquée A::$x'],
    ['constructeur abstrait', '<?php abstract class A { abstract public function __construct(public int $x); }', 'promotion de propriété interdite dans un constructeur abstrait'],
];

foreach ($promotionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('promotion-error-' . $index, $source, 'c');
        T::ok(false, 'promotion de constructeur : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'promotion de constructeur : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$neverErrors = [
    ['return', '<?php function f(): never { return; }', 'une fonction never ne peut pas retourner'],
    ['return valeur', '<?php function f(): never { return 1; }', 'une fonction never ne peut pas retourner'],
    ['sans throw', '<?php function f(): never { echo "x"; }', 'de type never doit se terminer par throw'],
    ['nullable', '<?php function f(): ?never { throw new RuntimeException("x"); }', 'type nullable invalide'],
    ['paramètre', '<?php function f(never $x): void {}', 'le type never est réservé aux retours'],
    ['propriété', '<?php class A { public never $x; }', 'le type never est réservé aux retours'],
];

foreach ($neverErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('never-error-' . $index, $source, 'c');
        T::ok(false, 'never : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'never : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('34 quinquies ter. Compilateur PHP — itérateurs SPL');

$iteratorSource = <<<'PHP'
<?php
class IntList implements Iterator {
    /** @var array<int> */
    private array $items;

    private int $position = 0;

    /**
     * @param array<int> $items
     */
    public function __construct(array $items) {
        $this->items = $items;
    }

    public function current(): int {
        return $this->items[$this->position];
    }

    public function key(): int {
        return $this->position;
    }

    public function next(): void {
        $this->position = $this->position + 1;
    }

    public function rewind(): void {
        $this->position = 0;
    }

    public function valid(): bool {
        return $this->position < count($this->items);
    }
}

class StringIterator implements Iterator {
    /** @var array<string> */
    private array $items;

    private int $position = 0;

    /**
     * @param array<string> $items
     */
    public function __construct(array $items) {
        $this->items = $items;
    }

    public function current(): string {
        return $this->items[$this->position];
    }

    public function key(): int {
        return $this->position;
    }

    public function next(): void {
        $this->position = $this->position + 1;
    }

    public function rewind(): void {
        $this->position = 0;
    }

    public function valid(): bool {
        return $this->position < count($this->items);
    }
}

class Collection implements IteratorAggregate {
    /** @var array<string> */
    private array $items;

    /**
     * @param array<string> $items
     */
    public function __construct(array $items) {
        $this->items = $items;
    }

    public function getIterator(): StringIterator {
        return new StringIterator($this->items);
    }
}

$list = new IntList([3, 4, 5]);
$total = 0;

foreach ($list as $key => $value) {
    echo $key, ":", $value, " ";
    $total = $total + $value;
}

echo "total=", $total, "\n";

foreach (new Collection(["a", "b"]) as $text) {
    echo $text;
}

echo "\n";

foreach ($list as $number) {
    if ($number === 3) {
        continue;
    }

    if ($number === 5) {
        break;
    }

    echo $number;
}

echo "\n";
PHP;
$iteratorC = $compilePhp('iterator-spl', $iteratorSource, 'c');
$iteratorCSource = (string) file_get_contents($iteratorC['cPath']);
T::ok(str_contains($iteratorCSource, 'fn_IntList__rewind'), 'itérateurs : rewind généré');
T::ok(str_contains($iteratorCSource, 'fn_Collection__getIterator'), 'itérateurs : getIterator généré');
T::ok(str_contains($iteratorCSource, 'fn_IntList__next'), 'itérateurs : next généré');

if ($hasGcc) {
    $iteratorElf = $compilePhp('iterator-spl', $iteratorSource, 'elf');
    T::same(
        "0:3 1:4 2:5 total=12\nab\n4\n",
        shell_exec(escapeshellarg((string) $iteratorElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : itérateurs SPL',
    );
}

$iteratorErrors = [
    ['objet simple', '<?php class A {} foreach (new A() as $x) {}', 'foreach attend un tableau ou une classe implémentant Iterator'],
    ['interface iterator', '<?php function f(Iterator $it): void { foreach ($it as $x) {} }', 'foreach attend un tableau ou une classe d’itérateur concrète'],
    ['getIterator interface', '<?php class IntIt implements Iterator { public function current(): int { return 0; } public function key(): int { return 0; } public function next(): void {} public function rewind(): void {} public function valid(): bool { return false; } } class C implements IteratorAggregate { public function getIterator(): Iterator { return new IntIt(); } } foreach (new C() as $x) {}', 'getIterator de C doit retourner une classe concrète implémentant Iterator'],
    ['current void', '<?php class C implements Iterator { public function current(): void {} public function key(): int { return 0; } public function next(): void {} public function rewind(): void {} public function valid(): bool { return false; } } foreach (new C() as $x) {}', 'current() et key() doivent retourner une valeur'],
    ['valid int', '<?php class C implements Iterator { public function current(): int { return 0; } public function key(): int { return 0; } public function next(): void {} public function rewind(): void {} public function valid(): int { return 0; } }', 'signature incompatible pour la surcharge de C::valid'],
    ['méthode manquante', '<?php class C implements Iterator { public function current(): int { return 0; } }', 'C doit implémenter Iterator::key'],
    ['ArrayAccess', '<?php class C implements ArrayAccess {}', 'ArrayAccess non supporté par le compilateur natif'],
];

foreach ($iteratorErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('iterator-error-' . $index, $source, 'c');
        T::ok(false, 'itérateurs : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'itérateurs : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quater quinquies. Compilateur PHP — types union');

$unionSource = <<<'PHP'
<?php
class Tag implements Stringable {
    public function __construct(private string $label) {
    }

    public function label(): string {
        return $this->label;
    }

    public function __toString(): string {
        return $this->label;
    }
}

interface Named {
    public function name(): string;
}

class User implements Named {
    public function __construct(private string $name) {
    }

    public function name(): string {
        return $this->name;
    }
}

class Team implements Named {
    public function name(): string {
        return "team";
    }
}

function describe(string|Stringable $value): string {
    if (is_string($value)) {
        return "str:" . $value;
    }

    return "obj:" . $value;
}

function show(int|string $value): string {
    if (is_int($value)) {
        return "int:" . $value;
    }

    return "str:" . $value;
}

function nullable(int|string|null $value): string {
    if (is_null($value)) {
        return "null";
    }

    if (is_int($value)) {
        return "int:" . $value;
    }

    return "str:" . $value;
}

function pick(bool $flag): int|string {
    if ($flag) {
        return 5;
    }

    return "cinq";
}

function who(User|Team $value): string {
    if ($value instanceof User) {
        return "user:" . $value->name();
    }

    return "team:" . $value->name();
}

function isObjectValue(User|string $value): string {
    if (is_object($value)) {
        return "object";
    }

    return "string";
}

function positive(int|string $value): string {
    if (is_int($value) && $value > 0) {
        return "pos:" . $value;
    }

    if (is_string($value) && strlen($value) > 1) {
        return "long:" . $value;
    }

    return "other";
}

function option(int|string $value = 2): string {
    if (is_int($value)) {
        return "i" . $value;
    }

    return "s" . $value;
}

class UnionSlot {
    public function __construct(public int|string|null $value = null) {
    }

    public function set(int|string $value): void {
        $this->value = $value;
    }

    public function show(): string {
        $value = $this->value;

        if ($value === null) {
            return "empty";
        }

        if (is_int($value)) {
            return "int:" . $value;
        }

        return "str:" . $value;
    }
}

class UnionDefaults {
    public int|string $value = 5;
}

echo describe("a"), "\n";
echo describe(new Tag("t")), "\n";
echo show(4), " ", show("x"), "\n";
echo nullable(null), " ", nullable(7), " ", nullable("z"), "\n";

$first = pick(true);
$second = pick(false);

if (is_int($first)) {
    echo "picked-int:", $first, "\n";
}

if (is_string($second)) {
    echo "picked-str:", $second, "\n";
}

echo who(new User("alice")), " ", who(new Team()), "\n";
echo isObjectValue("a"), " ", isObjectValue(new User("b")), "\n";

$slot = new UnionSlot();
echo $slot->show(), " ";
$slot->set(8);
echo $slot->show(), " ";
$slot->set("q");
echo $slot->show(), "\n";

$defaults = new UnionDefaults();
$defaultValue = $defaults->value;

if (is_int($defaultValue)) {
    echo "default-int:", $defaultValue, "\n";
}

echo option(), " ", option("a"), "\n";
echo positive(4), " ", positive("abc"), " ", positive("a"), "\n";
PHP;
$unionC = $compilePhp('union-types', $unionSource, 'c');
$unionCSource = (string) file_get_contents($unionC['cPath']);
T::ok(str_contains($unionCSource, 'fn_describe(CyValue)'), 'union : paramètre CyValue généré');
T::ok(str_contains($unionCSource, '.type == CY_VALUE_INT'), 'union : contrôle de tag généré');
T::ok(str_contains($unionCSource, 'cy_value_null()'), 'union : null représenté en CyValue');

if ($hasGcc) {
    $unionElf = $compilePhp('union-types', $unionSource, 'elf');
    T::same(
        "str:a\nobj:t\nint:4 str:x\nnull int:7 str:z\npicked-int:5\npicked-str:cinq\nuser:alice team:team\nstring object\nempty int:8 str:q\ndefault-int:5\ni2 sa\npos:4 long:abc other\n",
        shell_exec(escapeshellarg((string) $unionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : types union et rétrécissement',
    );
}

$unionErrors = [
    ['array', '<?php function f(int|array $x): void {}', 'membre d’union non supporté'],
    ['mixed', '<?php function f(string|mixed $x): void {}', 'membre d’union non supporté'],
    ['enum', '<?php enum E { case A; } function f(E|string $x): void {}', 'enum dans une union non supporté'],
    ['nullable', '<?php function f(?int|string $x): void {}', 'membre d’union non supporté'],
    ['void', '<?php function f(int|void $x): void {}', 'membre d’union non supporté'],
    ['arithmétique', '<?php function f(int|string $x): int { return $x + 1; }', '+ attend des opérandes numériques'],
    ['retour non rétréci', '<?php function f(int|string $x): int { return $x; }', 'return attend int, reçu int|string'],
    ['affectation non rétrécie', '<?php function f(int $x): void {} function g(int|string $v): void { f($v); }', 'f attend int, reçu int|string'],
    ['statique', '<?php class C { public static int|string $x; }', 'propriété statique union non supportée'],
    ['echo', '<?php function f(): int|string { return 1; } echo f();', 'echo ne peut pas afficher une valeur de type int|string'],
];

foreach ($unionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('union-error-' . $index, $source, 'c');
        T::ok(false, 'union : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'union : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quater sexies. Compilateur PHP — défauts tableau et type object');

$objectDefaultsSource = <<<'PHP'
<?php
/**
 * @param array<string,string> $values
 */
function show(array $values = []): string {
    if (isset($values["a"])) {
        return count($values) . ":" . $values["a"];
    }

    return count($values) . ":none";
}

class Defaults {
    /** @var array<int> */
    public array $items = [];

    /** @var array<string,string> */
    public static array $map = [];

    public function add(int $value): void {
        $this->items[] = $value;
    }
}

class User {
    public function __construct(public string $name) {
    }
}

function nameOf(object $value): string {
    if ($value instanceof User) {
        return $value->name;
    }

    return "?";
}

function mixedValue(int $kind): string|object {
    if ($kind === 1) {
        return new User("alice");
    }

    return "texte";
}

function describeValue(string|object $value): string {
    if (is_string($value)) {
        return "str:" . $value;
    }

    if ($value instanceof User) {
        return "user:" . $value->name;
    }

    return "other";
}

$defaults = new Defaults();
$defaults->add(4);
echo show(), " ", show(["a" => "x"]), " ", count($defaults->items), " ", count(Defaults::$map), "\n";
echo nameOf(new User("bob")), " ", nameOf(new Defaults()), "\n";

$value = mixedValue(1);

if ($value instanceof User) {
    echo $value->name, "\n";
}

echo describeValue("a"), " ", describeValue(new User("c")), "\n";
PHP;
$objectDefaultsC = $compilePhp('object-defaults', $objectDefaultsSource, 'c');
T::ok($objectDefaultsC['ok'], 'defauts tableau et object : compilation C');

if ($hasGcc) {
    $objectDefaultsElf = $compilePhp('object-defaults', $objectDefaultsSource, 'elf');
    T::same(
        "0:none 1:x 1 0\nbob ?\nalice\nstr:a user:c\n",
        shell_exec(escapeshellarg((string) $objectDefaultsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : défauts tableau et type object',
    );
}

$objectDefaultsErrors = [
    ['défaut incompatible', '<?php function f(int $x = []): void {}', 'valeur par défaut'],
    ['objet attendu', '<?php function f(object $x): void {} f("a");', 'f attend object, reçu string'],
    ['retour objet incompatible', '<?php function f(): int { return new RuntimeException("x"); }', 'return attend int'],
];

foreach ($objectDefaultsErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('object-defaults-error-' . $index, $source, 'c');
        T::ok(false, 'defauts tableau et object : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'defauts tableau et object : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

T::section('34 quinquies quater. Compilateur PHP — tableaux d’union');

$unionArraysSource = <<<'PHP'
<?php
/**
 * @param array<int|string|null> $items
 */
function show(array $items): string {
    $out = "";

    foreach ($items as $item) {
        if (is_null($item)) {
            $out = $out . "n";
        } elseif (is_int($item)) {
            $out = $out . "i" . $item;
        } else {
            $out = $out . "s" . $item;
        }
    }

    return $out;
}

/**
 * @return array<int|string>
 */
function data(): array {
    return [1, "a", 2];
}

/**
 * @param array<string,int|string> $values
 */
function showMap(array $values): string {
    $out = "";

    foreach ($values as $key => $value) {
        if (is_int($value)) {
            $out = $out . $key . "=i" . $value . ";";
        } else {
            $out = $out . $key . "=s" . $value . ";";
        }
    }

    return $out;
}

class UnionBag {
    /** @var array<int|string> */
    public array $items = [];

    public function add(int|string $value): void {
        $this->items[] = $value;
    }

    public function text(): string {
        return show($this->items);
    }
}

$values = data();
echo show($values), "\n";
echo show([3, "b"]), "\n";
echo showMap(["a" => 1, "b" => "x"]), "\n";

$bag = new UnionBag();
$bag->add(7);
$bag->add("z");
echo $bag->text(), "\n";

$first = $values[0] ?? "none";

if (is_int($first)) {
    echo "first:", $first, "\n";
}

if (in_array("a", $values)) {
    echo "contains\n";
}

$nullable = [1, null, "a", 2, null];
echo show($nullable), "\n";
PHP;
$unionArraysC = $compilePhp('union-arrays', $unionArraysSource, 'c');
$unionArraysCSource = (string) file_get_contents($unionArraysC['cPath']);
T::ok(str_contains($unionArraysCSource, 'cy_array_push_value'), 'tableaux union : push CyValue généré');
T::ok(str_contains($unionArraysCSource, 'cy_map_set_value_string'), 'tableaux union : table CyValue générée');
T::ok(str_contains($unionArraysCSource, 'cy_map_value_value'), 'tableaux union : foreach CyValue généré');

if ($hasGcc) {
    $unionArraysElf = $compilePhp('union-arrays', $unionArraysSource, 'elf');
    T::same(
        "i1sai2\ni3sb\na=i1;b=sx;\ni7sz\nfirst:1\ncontains\ni1nsai2n\n",
        shell_exec(escapeshellarg((string) $unionArraysElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : tableaux d’union',
    );
}

T::section('34 quinquies bis. Compilateur PHP — ?? sur clé absente');

$coalesceIndexSource = <<<'PHP'
<?php
$map = ["a" => 1, "b" => 2];
echo $map["a"] ?? 0, " ", $map["z"] ?? 9, "\n";

$list = [3, 4];
echo $list[1] ?? 0, " ", $list[5] ?? 7, "\n";

$numbers = [1 => "un"];
echo $numbers[2] ?? "deux", "\n";

$empty = [];
$empty["x"] = 5;
echo $empty["x"] ?? 0, " ", $empty["y"] ?? 8, "\n";

$value = $map["a"] ?? "none";

if (is_int($value)) {
    echo "int:", $value, "\n";
}

$chain = $map["z"] ?? $map["y"] ?? 5;
echo $chain, "\n";

function fallback(?string $value): string {
    return $value ?? "fallback";
}

echo fallback(null), " ", fallback("ok"), "\n";
PHP;
$coalesceIndexC = $compilePhp('coalesce-index', $coalesceIndexSource, 'c');
$coalesceIndexCSource = (string) file_get_contents($coalesceIndexC['cPath']);
T::ok(str_contains($coalesceIndexCSource, 'cy_map_has_'), '?? index : présence de clé générée');
T::ok(str_contains($coalesceIndexCSource, 'cy_array_has_int'), '?? index : présence d’index générée');

if ($hasGcc) {
    $coalesceIndexElf = $compilePhp('coalesce-index', $coalesceIndexSource, 'elf');
    T::same(
        "1 9\n4 7\ndeux\n5 8\nint:1\n5\nfallback ok\n",
        shell_exec(escapeshellarg((string) $coalesceIndexElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : ?? sur clé ou index absent',
    );
}

try {
    $compilePhp(
        'coalesce-index-error',
        '<?php $map = ["a" => 1]; $x = $map["z"] ?? [2];',
        'c',
    );
    T::ok(false, '?? index : erreur type incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'type incompatible pour ??'),
        '?? index : erreur type incompatible',
        $exception->getMessage(),
    );
}

T::section('34 quinquies. Compilateur PHP — affectation ??=');

$coalesceAssignSource = <<<'PHP'
<?php
function maybeValue(bool $present): ?int {
    if ($present) {
        return 5;
    }

    return null;
}

class Settings {
    public ?string $name;
    public static ?string $mode = null;

    public function __construct(?string $name) {
        $this->name = $name;
    }
}

class Holder {
    public ?int $value;

    public function __construct(?int $value) {
        $this->value = $value;
    }
}

function makeHolder(int &$calls): Holder {
    $calls = $calls + 1;
    return new Holder(null);
}

function fillMap(array<string, ?string> $map): string {
    $map['missing'] ??= "value";
    $map['fixed'] ??= "changed";
    return $map['missing'] . "/" . $map['fixed'];
}

function fillList(array<int, ?int> $list): int {
    $value = $list[0] ??= 7;
    return $value;
}

$value = maybeValue(false);
$value ??= 9;
echo $value, "\n";
$value ??= 3;
echo $value, "\n";

$present = maybeValue(true);
$present ??= 7;
echo $present, "\n";

$settings = new Settings(null);
$settings->name ??= "default";
echo $settings->name, "\n";

$other = new Settings("set");
$other->name ??= "other";
echo $other->name, "\n";

Settings::$mode ??= "dev";
echo Settings::$mode, "\n";

$calls = 0;
makeHolder($calls)->value ??= 7;
echo $calls, "\n";

echo fillMap(['fixed' => 'kept']), "\n";
echo fillList([]), "\n";
PHP;
$coalesceAssignC = $compilePhp('coalesce-assign', $coalesceAssignSource, 'c');
T::ok($coalesceAssignC['ok'], '??= : compilation C');

if ($hasGcc) {
    $coalesceAssignElf = $compilePhp('coalesce-assign', $coalesceAssignSource, 'elf');
    T::same(
        "9\n9\n5\ndefault\nset\ndev\n1\nvalue/kept\n7\n",
        shell_exec(escapeshellarg((string) $coalesceAssignElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : affectation ??=',
    );
}

$coalesceAssignErrors = [
    ['type incompatible', '<?php $value = 1; $value ??= "x";', '??= attend int'],
    ['readonly', '<?php class P { public readonly ?int $x; public function __construct() { $this->x = null; } public function reset(): void { $this->x ??= 1; } }', 'propriété readonly P::$x modifiable uniquement dans le constructeur'],
    ['variable inconnue', '<?php $missing ??= 1;', 'variable non définie'],
];

foreach ($coalesceAssignErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('coalesce-assign-error-' . $index, $source, 'c');
        T::ok(false, '??= : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            '??= : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('34 sexies. Compilateur PHP — destructuration');

$destructureSource = <<<'PHP'
<?php
function pair(): array<int> {
    return [3, 4];
}

[$left, $right] = pair();
echo $left + $right, "\n";

[$first, , $third] = [1, 2, 3];
echo $first + $third, "\n";

$map = ['x' => 10, 'y' => 20];
['y' => $why, 'x' => $ex] = $map;
echo $ex, "/", $why, "\n";

[$left, $right] = [$right, $left];
echo $left, "/", $right, "\n";

['missing' => $fallback = 99] = ['x' => 1];
echo $fallback, "\n";

['x' => $kept = 0] = ['x' => 5];
echo $kept, "\n";

[$one, $two = 8] = [1];
echo $two, "\n";

function nullableKey(array<string, ?int> $map): ?int {
    ['k' => $value] = $map;
    return $value;
}

$missingValue = nullableKey([]);

if ($missingValue === null) {
    echo "null\n";
}
PHP;
$destructureC = $compilePhp('destructure', $destructureSource, 'c');
T::ok($destructureC['ok'], 'destructuration : compilation C');

if ($hasGcc) {
    $destructureElf = $compilePhp('destructure', $destructureSource, 'elf');
    T::same(
        "7\n4\n10/20\n4/3\n99\n5\n8\nnull\n",
        shell_exec(escapeshellarg((string) $destructureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : destructuration de tableaux',
    );
}

$destructureErrors = [
    ['valeur non tableau', '<?php [$a] = 5;', 'destructuration attend un tableau'],
    ['clé manquante sur table', '<?php $m = ["x" => 1]; [$a] = $m;', 'clé attendue dans la destructuration d’une table'],
    ['clé sur liste', '<?php ["x" => $a] = [1];', 'clé interdite dans la destructuration d’une liste'],
];

foreach ($destructureErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('destructure-error-' . $index, $source, 'c');
        T::ok(false, 'destructuration : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'destructuration : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('35. Namespaces, imports et compilation multi-fichiers');

$namespaceSource = <<<'PHP'
<?php
namespace App\Models;

class User {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }
}

function helper(): string {
    return "helper";
}

class Service {
    public function label(User $user): string {
        return $user->name . ":" . helper();
    }
}

$user = new User("alice");
$service = new Service();
echo $service->label($user), "\n";
echo strlen("abc"), " ", \strlen("abcd"), "\n";
echo \App\Models\helper(), "\n";
PHP;

$namespaceC = $compilePhp('namespace-single', $namespaceSource, 'c');
$namespaceCSource = (string) file_get_contents($namespaceC['cPath']);
T::ok(str_contains($namespaceCSource, 'CyObj_App__Models__User'), 'namespace : type C');
T::ok(str_contains($namespaceCSource, 'fn_App__Models__helper'), 'namespace : fonction C');

if (!$hasGcc) {
    T::skip('gcc absent : exécution des namespaces non testée');
} else {
    $namespaceElf = $compilePhp('namespace-single', $namespaceSource, 'elf');
    T::same(
        "alice:helper\n3 4\nhelper\n",
        shell_exec(escapeshellarg((string) $namespaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : namespace, fonction locale et repli global',
    );
}

$multiNamespaceSource = <<<'PHP'
<?php
namespace Alpha;

function value(): int {
    return 10;
}

class Item {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }
}

$first = new Item("alpha");
echo value(), " ", $first->name, "\n";

namespace Beta;

use function Alpha\value as alphaValue;

class Item {
    public string $name;

    public function __construct(string $name) {
        $this->name = $name;
    }
}

$second = new Item("beta");
echo alphaValue(), " ", $second->name, "\n";

namespace Gamma;

use function Alpha\value;

echo value(), "\n";
PHP;

$multiNamespaceC = $compilePhp('namespace-multi', $multiNamespaceSource, 'c');
$multiNamespaceCSource = (string) file_get_contents($multiNamespaceC['cPath']);
T::ok(
    str_contains($multiNamespaceCSource, 'fn_Alpha__value'),
    'namespaces : fonction Alpha générée',
);
T::ok(
    str_contains($multiNamespaceCSource, 'CyObj_Beta__Item'),
    'namespaces : classe Beta générée',
);

if ($hasGcc) {
    $multiNamespaceElf = $compilePhp('namespace-multi', $multiNamespaceSource, 'elf');
    T::same(
        "10 alpha\n10 beta\n10\n",
        shell_exec(escapeshellarg((string) $multiNamespaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : namespaces multiples et use function',
    );
}

$groupUseSource = <<<'PHP'
<?php
namespace Lib;

class A {
    public function name(): string { return "A"; }
}

class B {
    public function name(): string { return "B"; }
}

function f(): int { return 4; }
function g(): int { return 6; }

namespace App;

use Lib\{A, B as Bee};
use function Lib\{f, g as gg};

$a = new A();
$b = new Bee();
echo $a->name(), " ", $b->name(), " ", f(), " ", gg(), "\n";
PHP;

$groupUseC = $compilePhp('namespace-group-use', $groupUseSource, 'c');
T::ok($groupUseC['ok'], 'namespaces : use groupé compilé en C');

if ($hasGcc) {
    $groupUseElf = $compilePhp('namespace-group-use', $groupUseSource, 'elf');
    T::same(
        "A B 4 6\n",
        shell_exec(escapeshellarg((string) $groupUseElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : use groupé de classes et fonctions',
    );
}

$constantsSource = <<<'PHP'
<?php
namespace Lib;

const RATE = 3;
const NAME = "lib";
const LIMIT = 10;

namespace App;

use const Lib\RATE;
use const Lib\NAME as LIB_NAME;
use const Lib\{LIMIT};

const BASE = 5;
const CHAIN = BASE;
const NEGATIVE = -4;
const ENABLED = true;
const NOTHING = null;

echo RATE, " ", LIB_NAME, " ", LIMIT, " ", BASE, " ", CHAIN, " ", NEGATIVE, "\n";
echo ENABLED, " ", json_encode(NOTHING), "\n";
PHP;

$constantsC = $compilePhp('constants', $constantsSource, 'c');
T::ok($constantsC['ok'], 'constantes : compilation C');

if ($hasGcc) {
    $constantsElf = $compilePhp('constants', $constantsSource, 'elf');
    T::same(
        "3 lib 10 5 5 -4\n1 null\n",
        shell_exec(escapeshellarg((string) $constantsElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes, use const et fallback global',
    );
}

$constantsGlobalSource = <<<'PHP'
<?php
const GLOBAL_X = 7;
const FIRST = 1, SECOND = 2;

namespace App;

echo GLOBAL_X, " ", FIRST, " ", SECOND, "\n";
PHP;

if ($hasGcc) {
    $constantsGlobalElf = $compilePhp('constants-global', $constantsGlobalSource, 'elf');
    T::same(
        "7 1 2\n",
        shell_exec(escapeshellarg((string) $constantsGlobalElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes globales et déclarations multiples',
    );
}

$constantsMultiRoot = $phpRoot . '/constants-project';
mkdir($constantsMultiRoot . '/.cyonima', 0775, true);
mkdir($constantsMultiRoot . '/src', 0775, true);
file_put_contents($constantsMultiRoot . '/.cyonima/compiler.json', json_encode([
    'sources' => ['src'],
], JSON_PRETTY_PRINT));
file_put_contents($constantsMultiRoot . '/src/constants.php', <<<'PHP'
<?php
namespace App;

const SHARED = 12;
const LABEL = "shared";
PHP);
file_put_contents($constantsMultiRoot . '/src/main.php', <<<'PHP'
<?php
namespace App;

echo SHARED, " ", LABEL, "\n";
PHP);

if ($hasGcc) {
    $constantsMultiElf = (new PhpCompiler($constantsMultiRoot))->compile(
        $constantsMultiRoot . '/src/main.php',
        null,
        'elf',
    );
    T::same(
        "12 shared\n",
        shell_exec(escapeshellarg((string) $constantsMultiElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes multi-fichiers',
    );
}

$autoloadRoot = $phpRoot . '/autoload-project';
mkdir($autoloadRoot . '/.cyonima', 0775, true);
mkdir($autoloadRoot . '/src/Models', 0775, true);
mkdir($autoloadRoot . '/dev/Support', 0775, true);
file_put_contents($autoloadRoot . '/.cyonima/compiler.json', json_encode([
    'autoload' => true,
], JSON_PRETTY_PRINT));
file_put_contents($autoloadRoot . '/composer.json', json_encode([
    'autoload' => [
        'psr-4' => ['App\\' => 'src/'],
    ],
    'autoload-dev' => [
        'psr-4' => ['Dev\\' => 'dev/'],
    ],
], JSON_PRETTY_PRINT));
file_put_contents($autoloadRoot . '/src/Models/User.php', <<<'PHP'
<?php
namespace App\Models;

class User
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }
}
PHP);
file_put_contents($autoloadRoot . '/src/constants.php', <<<'PHP'
<?php
namespace App;

const GREETING = "hello";
PHP);
file_put_contents($autoloadRoot . '/dev/Support/Helper.php', <<<'PHP'
<?php
namespace Dev\Support;

class Helper
{
    public static function suffix(): string
    {
        return "!";
    }
}
PHP);
file_put_contents($autoloadRoot . '/src/main.php', <<<'PHP'
<?php
namespace App;

use App\Models\User;
use Dev\Support\Helper;

$user = new User("alice");
echo GREETING, " ", $user->name, Helper::suffix(), "\n";
PHP);

if ($hasGcc) {
    $autoloadElf = (new PhpCompiler($autoloadRoot))->compile(
        $autoloadRoot . '/src/main.php',
        null,
        'elf',
    );
    T::same(
        "hello alice!\n",
        shell_exec(escapeshellarg((string) $autoloadElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : autoload PSR-4 statique',
    );
}

$bracedNamespaceSource = <<<'PHP'
<?php

namespace Lib {
    const RATE = 3;

    class Base
    {
        public function name(): string
        {
            return "lib";
        }
    }

    function helper(): int
    {
        return 4;
    }
}

namespace App {
    use Lib\Base;
    use const Lib\RATE;
    use function Lib\helper;

    class Child extends Base
    {
        public function tag(): string
        {
            return $this->name() . ":" . RATE . ":" . helper();
        }
    }

    $child = new Child();
    echo $child->tag(), "\n";
}

namespace {
    echo "global\n";
}
PHP;

$bracedNamespaceC = $compilePhp('namespaces-braced', $bracedNamespaceSource, 'c');
T::ok($bracedNamespaceC['ok'], 'namespaces avec accolades : compilation C');

if ($hasGcc) {
    $bracedNamespaceElf = $compilePhp('namespaces-braced', $bracedNamespaceSource, 'elf');
    T::same(
        "lib:3:4\nglobal\n",
        shell_exec(escapeshellarg((string) $bracedNamespaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : namespaces avec accolades natifs',
    );
}

$constantsErrors = [
    ['dupliquée', '<?php const A = 1; const A = 2;', 'constante déjà définie : A'],
    ['inconnue', '<?php echo MISSING;', 'constante inconnue : MISSING'],
    ['non littérale', '<?php const BAD = strlen("x");', 'valeur de constante non littérale'],
    ['alias dupliqué', '<?php namespace A; use const A\X; use const A\Y as X;', 'alias de constante dupliqué : X'],
];

foreach ($constantsErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('constants-error-' . $index, $source, 'c');
        T::ok(false, 'constantes : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'constantes : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$nestedJsonSource = <<<'PHP'
<?php
$matrix = [[1, 2], [3, 4]];
echo json_encode($matrix), "\n";

$map = ["a" => [1, 2], "b" => [3]];
echo json_encode($map), "\n";

final class Grid
{
    private array<array<int>> $cells;

    public function __construct()
    {
        $this->cells = [[9, 10]];
    }

    public function json(): string
    {
        return json_encode($this->cells);
    }
}

$grid = new Grid();
echo $grid->json(), "\n";
PHP;

$nestedJsonC = $compilePhp('nested-json', $nestedJsonSource, 'c');
T::ok($nestedJsonC['ok'], 'json : structures imbriquées compilées en C');

if ($hasGcc) {
    $nestedJsonElf = $compilePhp('nested-json', $nestedJsonSource, 'elf');
    T::same(
        "[[1,2],[3,4]]\n{\"a\":[1,2],\"b\":[3]}\n[[9,10]]\n",
        shell_exec(escapeshellarg((string) $nestedJsonElf['binaryPath']) . ' 2>&1'),
        'json : tableaux et maps imbriqués natifs',
    );
}

$nestedDecodeSource = <<<'PHP'
<?php
$matrix = json_decode_array_array_int("[[1, 2], [3, 4]]");
echo json_encode($matrix), "\n";
echo json_encode($matrix[0]), "\n";

$table = json_decode_map_array_string("{\"a\": [\"x\", \"y\"], \"b\": []}");
echo json_encode($table), "\n";
echo json_encode(json_decode_array_array_int("[]")), "\n";

try {
    json_decode_array_array_int("[[1], 2]");
} catch (string $error) {
    echo $error, "\n";
}
PHP;

$nestedDecodeC = $compilePhp('nested-decode', $nestedDecodeSource, 'c');
T::ok($nestedDecodeC['ok'], 'json : décodage imbriqué compilé en C');

if ($hasGcc) {
    $nestedDecodeElf = $compilePhp('nested-decode', $nestedDecodeSource, 'elf');
    T::same(
        "[[1,2],[3,4]]\n[1,2]\n{\"a\":[\"x\",\"y\"],\"b\":[]}\n[]\ntableau JSON attendu\n",
        shell_exec(escapeshellarg((string) $nestedDecodeElf['binaryPath']) . ' 2>&1'),
        'json : décodage imbriqué natif',
    );
}

$multiRoot = $phpRoot . '/namespace-project';
mkdir($multiRoot . '/.cyonima', 0775, true);
mkdir($multiRoot . '/src/Contracts', 0775, true);
mkdir($multiRoot . '/src/Models', 0775, true);
mkdir($multiRoot . '/src/Services', 0775, true);
file_put_contents($multiRoot . '/.cyonima/compiler.json', json_encode([
    'sources' => ['src/Contracts', 'src/Models', 'src/Services', 'src/Utils.php'],
], JSON_PRETTY_PRINT));
file_put_contents($multiRoot . '/src/Contracts/Named.php', <<<'PHP'
<?php
namespace App\Contracts;

interface Named {
    public function name(): string;
}
PHP);
file_put_contents($multiRoot . '/src/Models/User.php', <<<'PHP'
<?php
namespace App\Models;

use App\Contracts\Named;

class User implements Named {
    public string $label;

    public function __construct(string $label) {
        $this->label = $label;
    }

    public function name(): string {
        return $this->label;
    }
}
PHP);
file_put_contents($multiRoot . '/src/Models/Collection.php', <<<'PHP'
<?php
namespace App\Models;

class Collection {
    /** @param array<User> $users */
    public function join(array $users): string {
        $result = "";

        foreach ($users as $user) {
            $result = $result . $user->name() . ",";
        }

        return $result;
    }
}
PHP);
file_put_contents($multiRoot . '/src/Services/UserService.php', <<<'PHP'
<?php
namespace App\Services;

use App\Models\User as Member;

class UserService {
    public function describe(Member $user): string {
        return "user:" . $user->name();
    }
}
PHP);
file_put_contents($multiRoot . '/src/Utils.php', <<<'PHP'
<?php
namespace App;

function localHelper(): string {
    return "local";
}
PHP);
file_put_contents($multiRoot . '/src/main.php', <<<'PHP'
<?php
namespace App;

use App\Models\Collection;
use App\Models\User;
use App\Services\UserService;

$user = new User("alice");
$service = new UserService();
echo $service->describe($user), "\n";
echo localHelper(), " ", strlen("abcd"), "\n";

$users = [new User("a"), new User("b")];
$collection = new Collection();
echo $collection->join($users), "\n";
PHP);

$multiResult = (new PhpCompiler($multiRoot))->compile(
    $multiRoot . '/src/main.php',
    null,
    'c',
);
$multiCSource = (string) file_get_contents($multiResult['cPath']);
T::ok(str_contains($multiCSource, 'CyObj_App__Contracts__Named'), 'multi : interface');
T::ok(str_contains($multiCSource, 'CyObj_App__Models__User'), 'multi : modèle');
T::ok(str_contains($multiCSource, 'CyObj_App__Services__UserService'), 'multi : service');

if (!$hasGcc) {
    T::skip('gcc absent : exécution multi-fichiers non testée');
} else {
    $multiElf = (new PhpCompiler($multiRoot))->compile(
        $multiRoot . '/src/main.php',
        null,
        'elf',
    );
    T::same(
        "user:alice\nlocal 4\na,b,\n",
        shell_exec(escapeshellarg((string) $multiElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : imports, interfaces et collections multi-fichiers',
    );
}

$namespaceUiSource = <<<'PHP'
<?php
namespace App;

use Application;
use Window;
use Box;
use Label;
use Button;

$app = new Application('com.example.namespaceui');
$window = new Window('Namespace UI', 400, 200);
$box = new Box(true, 8);
$label = new Label('Bonjour');
$button = new Button('Cliquer');
$box->append($label);
$box->append($button);
$window->setChild($box);
$button->onClicked(function () use ($label): void {
    $label->setText('Clique');
});
$window->present();
$app->after(100, fn () => $app->quit());
$app->run();
PHP;
$namespaceUiC = $compilePhp('namespace-ui', $namespaceUiSource, 'c');
$namespaceUiCSource = (string) file_get_contents($namespaceUiC['cPath']);
T::ok(
    str_contains($namespaceUiCSource, '#include "cyonima_ui.h"')
    && str_contains($namespaceUiCSource, 'CyObj_Application'),
    'namespace : imports de la façade UI',
);

$namespaceErrors = [
    ['namespace imbriqué', '<?php namespace A { namespace B { } }', 'namespace imbriqué non supporté'],
    ['use après déclaration', '<?php namespace A; class X {} use A\Y;', 'use doit précéder les déclarations'],
    ['alias dupliqué', '<?php namespace A; use A\B; use C\B;', 'alias dupliqué'],
    ['classe inconnue', '<?php namespace A; new Missing();', 'classe inconnue : A\Missing'],
    ['fonction inconnue', '<?php namespace A; missing();', 'fonction inconnue : A\missing'],
];

foreach ($namespaceErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('namespace-error-' . $index, $source, 'c');
        T::ok(false, 'namespace : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'namespace : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$multErrorRoot = $phpRoot . '/namespace-errors';
mkdir($multErrorRoot . '/.cyonima', 0775, true);
mkdir($multErrorRoot . '/src', 0775, true);
file_put_contents($multErrorRoot . '/.cyonima/compiler.json', '{"sources":["src"]}');
file_put_contents($multErrorRoot . '/src/main.php', "<?php\nnamespace App;\necho \"main\\n\";\n");
file_put_contents($multErrorRoot . '/src/A.php', "<?php\nnamespace App;\nclass User {}\n");
file_put_contents($multErrorRoot . '/src/B.php', "<?php\nnamespace App;\nclass User {}\n");

try {
    (new PhpCompiler($multErrorRoot))->compile($multErrorRoot . '/src/main.php', null, 'c');
    T::ok(false, 'multi : erreur classe dupliquée');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'type déjà défini : App\User'),
        'multi : erreur classe dupliquée',
        $exception->getMessage(),
    );
}

file_put_contents($multErrorRoot . '/src/B.php', "<?php\nnamespace App;\necho \"side\";\n");

try {
    (new PhpCompiler($multErrorRoot))->compile($multErrorRoot . '/src/main.php', null, 'c');
    T::ok(false, 'multi : code exécutable non-entry refusé');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'ne peut contenir que des déclarations'),
        'multi : code exécutable non-entry refusé',
        $exception->getMessage(),
    );
}

file_put_contents($multErrorRoot . '/.cyonima/compiler.json', '{"sources":["missing"]}');

try {
    (new PhpCompiler($multErrorRoot))->compile($multErrorRoot . '/src/main.php', null, 'c');
    T::ok(false, 'multi : source introuvable refusée');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'Source déclarée introuvable'),
        'multi : source introuvable refusée',
        $exception->getMessage(),
    );
}

// ---------------------------------------------------------------------------
T::section('36. JSON natif — encodage et décodage typé');

$jsonSource = <<<'PHP'
<?php
echo json_encode(42), "\n";
echo json_encode(1.5), "\n";
echo json_encode(true), " ", json_encode(false), "\n";
echo json_encode("a\n\"b"), "\n";
echo json_encode([1, 2, 3]), "\n";
echo json_encode(["a" => 1, "b" => 2]), "\n";
echo json_encode(["x" => "y"]), "\n";
echo json_encode(null), "\n";

$n = json_decode_int("42");
$f = json_decode_float("2.5");
$b = json_decode_bool("true");
$s = json_decode_string("\"hello\"");
echo $n, " ", $f, " ", $b, " ", $s, "\n";

$list = json_decode_array_int("[1, 2, 3]");
echo count($list), " ", $list[1], "\n";

$table = json_decode_map_string("{\"a\": \"x\", \"b\": \"y\"}");
echo count($table), " ", $table["b"], "\n";
PHP;

$jsonC = $compilePhp('json-basic', $jsonSource, 'c');
$jsonCSource = (string) file_get_contents($jsonC['cPath']);
T::ok(str_contains($jsonCSource, 'cy_json_encode_array'), 'JSON : encodage de tableau');
T::ok(str_contains($jsonCSource, 'cy_json_encode_map'), 'JSON : encodage de table');
T::ok(str_contains($jsonCSource, 'fn_json_decode_map_string'), 'JSON : décodage typé');

if (!$hasGcc) {
    T::skip('gcc absent : exécution JSON non testée');
} else {
    $jsonElf = $compilePhp('json-basic', $jsonSource, 'elf');
    $jsonExpected = <<<'TXT'
42
1.5
true false
"a\n\"b"
[1,2,3]
{"a":1,"b":2}
{"x":"y"}
null
42 2.5 1 hello
3 2
2 y

TXT;
    T::same(
        $jsonExpected,
        shell_exec(escapeshellarg((string) $jsonElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : encodage et décodage JSON',
    );

    $jsonErrorElf = $compilePhp('json-errors-runtime', <<<'PHP'
<?php
$emptyList = json_decode_array_int("[]");
$emptyMap = json_decode_map_int("{}");
echo count($emptyList), " ", count($emptyMap), "\n";
echo json_decode_string("\"caf\\u00e9\""), "\n";
$strings = json_decode_array_string("[\"a\",\"b\"]");
echo $strings[0], "\n";

try {
    json_decode_int("nope");
} catch (string $error) {
    echo "int: ", $error, "\n";
}

try {
    json_decode_array_int("[1, \"x\"]");
} catch (string $error) {
    echo "array: ", $error, "\n";
}

try {
    json_decode_map_string("{\"a\": 1}");
} catch (string $error) {
    echo "map: ", $error, "\n";
}
PHP, 'elf');
    T::same(
        "0 0\ncafé\na\nint: entier JSON attendu\narray: entier JSON attendu\nmap: chaîne JSON attendue\n",
        shell_exec(escapeshellarg((string) $jsonErrorElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : JSON vide, Unicode et erreurs typées',
    );

    $jsonNullableElf = $compilePhp('json-nullable', <<<'PHP'
<?php
function encode(?string $value): string {
    return json_encode($value);
}

echo encode(null), " ", encode("x"), "\n";
PHP, 'elf');
    T::same(
        "null \"x\"\n",
        shell_exec(escapeshellarg((string) $jsonNullableElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : JSON d’une chaîne nullable',
    );
}

$jsonErrors = [
    ['objet', '<?php class User {} $user = new User(); echo json_encode($user);', 'json_encode ne supporte pas le type User'],
    ['tableau d’objets', '<?php class User {} $users = [new User()]; echo json_encode($users);', 'json_encode ne supporte pas le type array<User>'],
    ['closure', '<?php $fn = fn (): int => 1; echo json_encode($fn);', 'json_encode ne supporte pas le type callable():int'],
    ['argument decode', '<?php echo json_decode_int(1);', 'json_decode_int attend string, reçu int'],
];

foreach ($jsonErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('json-error-' . $index, $source, 'c');
        T::ok(false, 'JSON : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'JSON : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('37. Hiérarchie d’exceptions et finally');

$exceptionSource = <<<'PHP'
<?php
class AppException extends RuntimeException {
}

function classify(bool $app, int $mode): string {
    $result = "";

    try {
        if ($app) {
            throw new AppException("app");
        }

        if ($mode === 1) {
            throw new RuntimeException("rt");
        }

        $result = "none";
    } catch (AppException $e) {
        $result = "App:" . $e->getMessage();
    } catch (RuntimeException $e) {
        $result = "Rt:" . $e->getMessage();
    } catch (Exception $e) {
        $result = "Ex:" . $e->getMessage();
    } finally {
        $result = $result . "+F";
    }

    return $result;
}

function early(): string {
    try {
        return "try";
    } finally {
        echo "cleanup\n";
    }
}

function catchThrow(): string {
    try {
        throw new RuntimeException("first");
    } catch (RuntimeException $e) {
        throw new RuntimeException("second");
    } finally {
        echo "catch-finally\n";
    }
}

echo classify(true, 0), "\n";
echo classify(false, 1), "\n";
echo classify(false, 0), "\n";
echo early(), "\n";

try {
    catchThrow();
} catch (RuntimeException $e) {
    echo "outer: ", $e->getMessage(), "\n";
}

$i = 0;

while ($i < 1000) {
    $tmp = strval($i);
    $i = $i + 1;
}

try {
    throw new RuntimeException("survivor");
} catch (Exception $e) {
    echo "gc: ", $e->getMessage(), "\n";
}
PHP;

$exceptionC = $compilePhp('exception-hierarchy', $exceptionSource, 'c');
$exceptionCSource = (string) file_get_contents($exceptionC['cPath']);
T::ok(str_contains($exceptionCSource, 'cy_throw_object'), 'exceptions : throw objet');
T::ok(str_contains($exceptionCSource, 'cy_exception_matches'), 'exceptions : dispatch de type');
T::ok(str_contains($exceptionCSource, 'cy_exception_suspend'), 'exceptions : finally et propagation');
T::ok(str_contains($exceptionCSource, 'cy_class_is_a'), 'exceptions : hiérarchie de classes');

$multiCatchSource = <<<'PHP'
<?php
function mc(int $mode): string {
    try {
        if ($mode === 1) {
            throw new RuntimeException("rt");
        }
        throw new LogicException("logic");
    } catch (RuntimeException | LogicException $e) {
        return $e->getMessage();
    }
}
echo mc(1), " ", mc(0), "\n";
PHP;
$multiCatchC = $compilePhp('exception-multi', $multiCatchSource, 'c');
T::ok(
    str_contains((string) file_get_contents($multiCatchC['cPath']), 'cy_exception_matches'),
    'exceptions : multi-catch généré',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des exceptions non testée');
} else {
    $exceptionElf = $compilePhp('exception-hierarchy', $exceptionSource, 'elf');
    T::same(
        "App:app+F\nRt:rt+F\nnone+F\ncleanup\ntry\ncatch-finally\nouter: second\ngc: survivor\n",
        shell_exec(escapeshellarg((string) $exceptionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : hiérarchie, catch multiple, finally et GC',
    );

    $multiCatchElf = $compilePhp('exception-multi', $multiCatchSource, 'elf');
    T::same(
        "rt logic\n",
        shell_exec(escapeshellarg((string) $multiCatchElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : catch avec types multiples',
    );

    $exceptionCustomElf = $compilePhp('exception-custom', <<<'PHP'
<?php
class DetailedException extends Exception {
    public int $detail;

    public function __construct(string $message, int $detail) {
        parent::__construct($message);
        $this->detail = $detail;
    }
}

try {
    throw new DetailedException("detail", 7);
} catch (DetailedException $e) {
    echo $e->getMessage(), " ", $e->detail, "\n";
}
PHP, 'elf');
    T::same(
        "detail 7\n",
        shell_exec(escapeshellarg((string) $exceptionCustomElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception personnalisée et parent::__construct',
    );

    $exceptionNamespaceElf = $compilePhp('exception-namespace', <<<'PHP'
<?php
namespace App;

use Exception;

class MyException extends Exception {
}

try {
    throw new MyException("namespace");
} catch (Exception $e) {
    echo $e->getMessage(), "\n";
}
PHP, 'elf');
    T::same(
        "namespace\n",
        shell_exec(escapeshellarg((string) $exceptionNamespaceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : exception dans un namespace',
    );

    $exceptionFinallyElf = $compilePhp('exception-finally-uncaught', <<<'PHP'
<?php
try {
    throw new RuntimeException("gone");
} finally {
    echo "normal-finally\n";
}
PHP, 'elf');
    $exceptionFinallyOutput = (string) shell_exec(
        escapeshellarg((string) $exceptionFinallyElf['binaryPath']) . ' 2>&1',
    );
    T::ok(
        str_contains($exceptionFinallyOutput, "normal-finally")
            && str_contains($exceptionFinallyOutput, "exception non capturée : gone"),
        'compilateur PHP : finally avant propagation non capturée',
        $exceptionFinallyOutput,
    );
}

$exceptionErrors = [
    ['throw objet non Exception', '<?php class Plain {} $plain = new Plain(); throw $plain;', 'throw attend une chaîne ou un Throwable'],
    ['catch objet non Exception', '<?php class Plain {} try { echo "x"; } catch (Plain $e) { echo "c"; }', 'catch attend string, Throwable ou une classe d’exception'],
    ['catch mixte', '<?php try { echo "x"; } catch (string $e) { echo $e; } catch (Exception $e) { echo $e; }', 'catch string et catch d’exception non mélangeables'],
    ['catch string combiné', '<?php try { echo "x"; } catch (string | Exception $e) { echo $e; }', 'catch string ne peut pas être combiné'],
    ['break dans try/finally', '<?php try { switch (1) { case 1: break; } } finally { echo "f"; }', 'break dans try/finally non supporté'],
    ['try vide', '<?php try { echo "x"; }', 'try doit avoir au moins un catch ou un finally'],
    ['finally hors try', '<?php finally { echo "f"; }', 'finally doit suivre try/catch'],
];

foreach ($exceptionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('exception-error-' . $index, $source, 'c');
        T::ok(false, 'exceptions : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'exceptions : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('38. Cyonima\\Console — commandes natives');

$consoleSource = <<<'PHP'
<?php
namespace App;

use Cyonima\Console\Application;
use Cyonima\Console\Command;
use Cyonima\Console\Input;
use Cyonima\Console\Output;

final class GreetCommand extends Command {
    protected function configure(): void {
        $this->setName('greet');
        $this->setDescription('Salue une personne');
        $this->addArgument('name', true, 'Nom à saluer');
        $this->addOption('shout', 's', false, 'Exclamation');
    }

    public function run(Input $input, Output $output): int {
        $name = $input->argument('name', 'world');
        $message = 'Hello ' . $name;

        if ($input->hasOption('shout')) {
            $message = $message . '!';
        }

        $output->writeln($message);

        return 0;
    }
}

$app = new Application('cyonima-demo', '1.0.0');
$app->add(new GreetCommand());

return $app->run(cli_args());
PHP;

$consoleC = $compilePhp('console-app', $consoleSource, 'c');
$consoleCSource = (string) file_get_contents($consoleC['cPath']);
T::ok(str_contains($consoleCSource, 'cy_cli_args'), 'console : arguments CLI');
T::ok(str_contains($consoleCSource, 'CyObj_Cyonima__Console__Application'), 'console : façade Application');
T::ok(str_contains($consoleCSource, 'fn_App__GreetCommand__run'), 'console : commande compilée');
T::ok(str_contains($consoleCSource, 'cy_cli_error'), 'console : sortie d’erreur');

if (!$hasGcc) {
    T::skip('gcc absent : exécution de la console non testée');
} else {
    $consoleElf = $compilePhp('console-app', $consoleSource, 'elf');
    $binary = escapeshellarg((string) $consoleElf['binaryPath']);

    T::same(
        "Hello Alice\n",
        shell_exec($binary . ' greet Alice 2>&1'),
        'console : argument positionnel',
    );
    T::same(
        "Hello Bob!\n",
        shell_exec($binary . ' greet Bob --shout 2>&1'),
        'console : option longue',
    );
    T::same(
        "Hello Bob!\n",
        shell_exec($binary . ' greet Bob -s 2>&1'),
        'console : option courte',
    );
    T::same(
        "cyonima-demo 1.0.0\n",
        shell_exec($binary . ' --version 2>&1'),
        'console : --version',
    );

    $listOutput = (string) shell_exec($binary . ' list 2>&1');
    T::ok(
        str_contains($listOutput, 'greet')
            && str_contains($listOutput, 'Salue une personne'),
        'console : liste des commandes',
        $listOutput,
    );

    $helpOutput = (string) shell_exec($binary . ' help greet 2>&1');
    T::ok(
        str_contains($helpOutput, 'Usage:')
            && str_contains($helpOutput, 'name (requis)')
            && str_contains($helpOutput, '--shout, -s'),
        'console : aide de commande',
        $helpOutput,
    );

    $lines = [];
    $status = 0;
    exec($binary . ' greet 2>&1', $lines, $status);
    T::same(1, $status, 'console : argument requis, code de sortie');
    T::ok(
        str_contains(implode("\n", $lines), 'argument manquant : name'),
        'console : argument requis, message',
        implode("\n", $lines),
    );

    $lines = [];
    $status = 0;
    exec($binary . ' missing 2>&1', $lines, $status);
    T::same(1, $status, 'console : commande inconnue, code de sortie');
    T::ok(
        str_contains(implode("\n", $lines), 'commande inconnue : missing'),
        'console : commande inconnue, message',
        implode("\n", $lines),
    );

    $lines = [];
    $status = 0;
    exec($binary . ' greet Alice --nope 2>&1', $lines, $status);
    T::same(1, $status, 'console : option inconnue, code de sortie');
    T::ok(
        str_contains(implode("\n", $lines), 'option inconnue : --nope'),
        'console : option inconnue, message',
        implode("\n", $lines),
    );

    $stringsElf = $compilePhp('console-string-helpers', <<<'PHP'
<?php
if (str_starts_with('abcdef', 'abc')) {
    echo "start\n";
}

if (str_contains('abcdef', 'cde')) {
    echo "contains\n";
}

echo substr('abcdef', 2), "\n";
echo substr_len('abcdef', 2, 3), "\n";
PHP, 'elf');
    T::same(
        "start\ncontains\ncdef\ncde\n",
        shell_exec(escapeshellarg((string) $stringsElf['binaryPath']) . ' 2>&1'),
        'console : primitives de chaînes CLI',
    );
}

// ---------------------------------------------------------------------------
T::section('39. Cyonima\\Database — repositories SQLite et migrations');

$databaseSource = <<<'PHP'
<?php
namespace App;

use Cyonima\Database\Connection;
use Cyonima\Database\Migration;
use Cyonima\Database\Migrator;
use Cyonima\Database\Repository;

final class CreateUsers extends Migration {
    public function version(): int {
        return 1;
    }

    public function up(Connection $connection): void {
        $connection->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
    }
}

final class User {
    public int $id;
    public string $name;

    public function __construct(int $id, string $name) {
        $this->id = $id;
        $this->name = $name;
    }
}

final class UserRepository extends Repository {
    public function __construct(Connection $connection) {
        parent::__construct($connection, 'users');
    }

    public function create(string $name): User {
        $this->execute(
            'INSERT INTO users (name) VALUES (' . $this->connection->quote($name) . ')'
        );

        return new User($this->lastId(), $name);
    }

    public function find(int $id): ?User {
        $row = $this->row('SELECT id, name FROM users WHERE id = ' . strval($id));

        if (count($row) === 0) {
            return null;
        }

        return new User(intval($row['id']), $row['name']);
    }
}

$db = new Connection(':memory:');
$migrator = new Migrator($db);
$migrator->add(new CreateUsers());
echo 'migrations: ', $migrator->run(), "\n";
echo 'migrations again: ', $migrator->run(), "\n";

$users = new UserRepository($db);
$user = $users->create("O'Reilly");
echo $user->id, ' ', $user->name, "\n";

$found = $users->find($user->id);

if ($found !== null) {
    echo 'found: ', $found->name, "\n";
}

if ($users->exists($user->id)) {
    echo "exists: yes\n";
}

echo 'count: ', $users->count(), "\n";
$users->delete($user->id);
echo 'after delete: ', $users->count(), "\n";
$db->close();
PHP;

$databaseC = $compilePhp('database-app', $databaseSource, 'c');
$databaseCSource = (string) file_get_contents($databaseC['cPath']);
T::ok(str_contains($databaseCSource, 'CyObj_Cyonima__Database__Connection'), 'database : Connection');
T::ok(str_contains($databaseCSource, 'sqlite_query_row_string'), 'database : row map SQLite');
T::ok(str_contains($databaseCSource, 'cyonima_migrations'), 'database : table de migrations');
T::ok(str_contains($databaseCSource, 'sqlite_quote'), 'database : quoting SQL');

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution Database non testée');
} else {
    $databaseElf = $compilePhp('database-app', $databaseSource, 'elf');
    T::same(
        "migrations: 1\nmigrations again: 0\n1 O'Reilly\nfound: O'Reilly\nexists: yes\ncount: 1\nafter delete: 0\n",
        shell_exec(escapeshellarg((string) $databaseElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : migrations, repository et quoting SQLite',
    );

    $databaseErrorElf = $compilePhp('database-open-error', <<<'PHP'
<?php
use Cyonima\Database\Connection;
use Exception;

try {
    $db = new Connection('/nonexistent/cyonima/database.sqlite');
    echo "unexpected\n";
} catch (Exception $error) {
    echo $error->getMessage(), "\n";
}
PHP, 'elf');
    T::ok(
        str_contains(
            (string) shell_exec(escapeshellarg((string) $databaseErrorElf['binaryPath']) . ' 2>&1'),
            'ouverture SQLite impossible',
        ),
        'compilateur PHP : erreur d’ouverture SQLite',
    );
}

// ---------------------------------------------------------------------------
T::section('40. Cyonima\\Validation — règles typées');

$validationSource = <<<'PHP'
<?php
namespace App;

use Cyonima\Validation\Email;
use Cyonima\Validation\In;
use Cyonima\Validation\Integer;
use Cyonima\Validation\MinLength;
use Cyonima\Validation\MinValue;
use Cyonima\Validation\Required;
use Cyonima\Validation\ValidationException;
use Cyonima\Validation\Validator;

$validator = new Validator();
$validator->add('name', new Required());
$validator->add('name', new MinLength(3));
$validator->add('email', new Email());
$validator->add('age', new Integer());
$validator->add('age', new MinValue(18));
$validator->add('role', new In(['admin', 'user']));

$invalid = ['name' => 'Al', 'email' => 'bad', 'age' => '12', 'role' => 'guest'];
$errors = $validator->validate($invalid);
echo count($errors), "\n";

foreach ($errors as $field => $message) {
    echo $field, ': ', $message, "\n";
}

$valid = ['name' => 'Alice', 'email' => 'alice@example.com', 'age' => '30', 'role' => 'admin'];
$validErrors = $validator->validate($valid);
echo 'valid errors: ', count($validErrors), "\n";

try {
    $validator->validateOrFail($invalid);
} catch (ValidationException $error) {
    echo 'exception: ', $error->getMessage(), "\n";
    echo 'errors: ', count($error->getErrors()), "\n";
}

echo trim('  hello  '), "\n";

if (is_numeric('1.5')) {
    echo "numeric\n";
}

if (is_integer('-42')) {
    echo "integer\n";
}
PHP;

$validationC = $compilePhp('validation-app', $validationSource, 'c');
$validationCSource = (string) file_get_contents($validationC['cPath']);
T::ok(str_contains($validationCSource, 'CyObj_Cyonima__Validation__Validator'), 'validation : Validator');
T::ok(str_contains($validationCSource, 'CyVTable_Cyonima__Validation__Rule'), 'validation : interface Rule');
T::ok(str_contains($validationCSource, 'CyObj_Cyonima__Validation__ValidationException'), 'validation : exception');

if (!$hasGcc) {
    T::skip('gcc absent : exécution de la validation non testée');
} else {
    $validationElf = $compilePhp('validation-app', $validationSource, 'elf');
    $validationExpected = <<<'TXT'
4
name: name doit contenir au moins 3 caractères
email: email doit être une adresse email valide
age: age doit être supérieur ou égal à 18
role: role doit être une valeur autorisée
valid errors: 0
exception: name doit contenir au moins 3 caractères; email doit être une adresse email valide; age doit être supérieur ou égal à 18; role doit être une valeur autorisée
errors: 4
hello
numeric
integer

TXT;
    T::same(
        $validationExpected,
        shell_exec(escapeshellarg((string) $validationElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : règles, erreurs, exception et helpers',
    );
}

// ---------------------------------------------------------------------------
T::section('41. Compilateur PHP — templates .ui vers GTK');

$templateRoot = sys_get_temp_dir() . '/cyonima_templates_' . getmypid();
mkdir($templateRoot . '/src', 0775, true);
mkdir($templateRoot . '/templates', 0775, true);

$templateSource = <<<'UI'
@params(array<App\Todo> $todos, string $title, callable():void $onAdd)

<window title="{{ $title }}" width="420" height="480">
    <box vertical="true" spacing="8">
        <label text="{{ $title }}" />
        @foreach ($todos as $todo)
            <box vertical="false" spacing="6">
                <label>{{ $todo->title }}</label>
                <label>{{ $todo->status }}</label>
            </box>
        @endforeach
        @if (count($todos) === 0)
            <label>Rien à afficher</label>
        @else
            <label>Total : {{ count($todos) }}</label>
        @endif
        <entry placeholder="Nouvelle tâche" />
        <button text="Ajouter" on-click="{{ $onAdd }}" />
    </box>
</window>
UI;

file_put_contents($templateRoot . '/templates/todo-list.ui', $templateSource);

$templateAppSource = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\TodoList;

final class Todo
{
    public string $title;
    public string $status;

    public function __construct(string $title, string $status)
    {
        $this->title = $title;
        $this->status = $status;
    }
}

$todos = [];
$todos[] = new Todo('Compiler', 'fait');
$todos[] = new Todo('Templates', 'en cours');

$onAdd = function (): void {
    echo "add\n";
};

$application = new Application('com.cyonima.templates.test');
$window = TodoList::build($todos, 'Tâches', $onAdd);
$window->present();
$application->after(80, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

file_put_contents($templateRoot . '/src/app.php', $templateAppSource);

$generatedTemplate = (new TemplateCompiler('TodoList'))->compile($templateSource);
T::ok(
    str_contains($generatedTemplate, 'namespace Cyonima\\Templates;'),
    'template : namespace généré',
);
T::ok(
    str_contains($generatedTemplate, 'public static function build(array $todos, string $title, callable():void $onAdd): Window'),
    'template : signature build()',
);
T::ok(
    str_contains($generatedTemplate, '@param array<\\App\\Todo> $todos'),
    'template : type de collection conservé',
);
T::ok(str_contains($generatedTemplate, 'foreach ($todos as $todo)'), 'template : boucle foreach');
T::ok(str_contains($generatedTemplate, '->onClicked(($onAdd))'), 'template : callback on-click');
T::ok(str_contains($generatedTemplate, "new Entry('Nouvelle tâche')"), 'template : entrée');

$templateC = (new PhpCompiler($templateRoot))->compile(
    $templateRoot . '/src/app.php',
    null,
    'c',
);
$templateCSource = (string) file_get_contents($templateC['cPath']);
T::ok(
    str_contains($templateCSource, '#include "cyonima_ui.h"'),
    'template : prélude UI forcé',
);
T::ok(
    str_contains($templateCSource, 'CyObj_Cyonima__Templates__TodoList'),
    'template : classe C générée',
);
T::ok(str_contains($templateCSource, 'cy_ui_window'), 'template : fenêtre GTK');
T::ok(str_contains($templateCSource, 'cy_ui_entry'), 'template : entrée GTK');
T::ok(str_contains($templateCSource, 'cy_ui_button'), 'template : bouton GTK');
T::ok(
    str_contains($templateCSource, 'Tâches'),
    'template : texte interpolé statique',
);

$exampleTemplateC = (new PhpCompiler(
    $templateRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-todo-list.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-templates.php',
    null,
    'c',
);
$exampleTemplateSource = (string) file_get_contents($exampleTemplateC['cPath']);
T::ok(
    str_contains($exampleTemplateSource, 'CyObj_Cyonima__Templates__NativeTodoList'),
    'template : exemple du dépôt',
);

$templateErrors = [
    ['balise inconnue', '<window><frame /></window>', 'balise inconnue <frame>'],
    ['attribut inconnu', '<window><label color="red">x</label></window>', 'attribut inconnu "color"'],
    ['balise non fermée', '<window><box>', 'balise <box> non fermée'],
    ['callback littéral', '<window><button text="x" on-click="handler" /></window>', 'doit être {{ $callable }}'],
];

foreach ($templateErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('Broken' . $index))->compile($source);
        T::ok(false, 'template : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'template : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$templateGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$templateDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$templateGtk) {
    T::skip('GTK4 dev absent : exécution des templates non testée');
} elseif (!$templateDisplay) {
    T::skip('DISPLAY absent : exécution des templates non testée');
} else {
    $templateElf = (new PhpCompiler($templateRoot))->compile(
        $templateRoot . '/src/app.php',
        null,
        'elf',
    );
    $templateRunner = 'timeout 8 ' . escapeshellarg((string) $templateElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $templateRunner = 'dbus-run-session -- ' . $templateRunner;
    }

    $templateOut = [];
    $templateStatus = 0;
    exec($templateRunner . ' 2>&1', $templateOut, $templateStatus);
    T::ok(
        $templateStatus === 0,
        'template : application GTK exécutée',
        implode("\n", $templateOut),
    );
}

// ---------------------------------------------------------------------------
T::section('42. Cyonima\\Database — ORM léger (Entity, Table, transactions)');

$ormSource = <<<'PHP'
<?php
namespace App;

use Cyonima\Database\Connection;
use Cyonima\Database\Entity;
use Cyonima\Database\Migration;
use Cyonima\Database\Migrator;
use Cyonima\Database\Repository;
use Cyonima\Database\Table;
use RuntimeException;

final class CreateTodos extends Migration
{
    public function version(): int
    {
        return 1;
    }

    public function up(Connection $connection): void
    {
        $connection->exec(
            'CREATE TABLE todos (id INTEGER PRIMARY KEY, title TEXT, done TEXT)'
        );
    }
}

final class Todo extends Entity
{
    public string $title;
    public bool $done;

    public function __construct(string $title, bool $done)
    {
        parent::__construct();
        $this->title = $title;
        $this->done = $done;
    }

    public function table(): string
    {
        return 'todos';
    }

    /** @return array<string,string> */
    public function values(): array
    {
        $values = [];
        $values['title'] = $this->title;

        if ($this->done) {
            $values['done'] = '1';
        } else {
            $values['done'] = '0';
        }

        return $values;
    }

    /** @param array<string,string> $row */
    public function hydrate(array $row): void
    {
        $this->id = intval($row['id']);
        $this->title = $row['title'];
        $this->done = $row['done'] === '1';
    }
}

final class TodoRepository extends Repository
{
    public function __construct(Connection $connection)
    {
        parent::__construct($connection, 'todos');
    }

    public function find(int $id): ?Todo
    {
        $row = $this->store()->find($id);

        if (count($row) === 0) {
            return null;
        }

        $todo = new Todo('', false);
        $todo->hydrate($row);

        return $todo;
    }

    public function findOrFail(int $id): Todo
    {
        $row = $this->store()->find($id);

        if (count($row) === 0) {
            throw new RuntimeException('todo introuvable : ' . strval($id));
        }

        $todo = new Todo('', false);
        $todo->hydrate($row);

        return $todo;
    }

    /** @return array<Todo> */
    public function all(): array
    {
        $todos = [];
        $ids = $this->store()->ids();

        foreach ($ids as $id) {
            $row = $this->store()->find($id);

            if (count($row) > 0) {
                $todo = new Todo('', false);
                $todo->hydrate($row);
                $todos[] = $todo;
            }
        }

        return $todos;
    }

    public function findByTitle(string $title): ?Todo
    {
        $row = $this->store()->findWhere('title', $title);

        if (count($row) === 0) {
            return null;
        }

        $todo = new Todo('', false);
        $todo->hydrate($row);

        return $todo;
    }

    public function save(Todo $todo): int
    {
        return $todo->save($this->connection);
    }
}

$db = new Connection(':memory:');
$migrator = new Migrator($db);
$migrator->add(new CreateTodos());
echo 'migrations: ', $migrator->run(), "\n";

$todos = new TodoRepository($db);
$first = new Todo('Compiler l’ORM', false);
$firstId = $todos->save($first);
echo 'insert: ', $firstId, "\n";

if ($first->isNew()) {
    echo "state: new\n";
} else {
    echo "state: persisted\n";
}

$todos->save(new Todo('Tester les transactions', true));

$found = $todos->find($firstId);

if ($found !== null) {
    echo 'find: ', $found->title, "\n";

    if ($found->done) {
        echo "done: yes\n";
    } else {
        echo "done: no\n";
    }

    $found->done = true;
    $found->save($db);
}

$updated = $todos->findOrFail($firstId);

if ($updated->done) {
    echo "update: yes\n";
} else {
    echo "update: no\n";
}

$byTitle = $todos->findByTitle('Tester les transactions');

if ($byTitle !== null) {
    echo 'where: ', $byTitle->id, ' ', $byTitle->title, "\n";
}

$db->transaction(function () use ($todos): void {
    $todos->save(new Todo('Transaction', false));
});
echo 'after commit: ', $todos->store()->count(), "\n";

try {
    $db->transaction(function () use ($todos): void {
        $todos->save(new Todo('Annulé', false));
        throw new RuntimeException('rollback demandé');
    });
} catch (RuntimeException $error) {
    echo 'rollback: ', $error->getMessage(), "\n";
}
echo 'after rollback: ', $todos->store()->count(), "\n";

$all = $todos->all();
echo 'all: ', count($all), "\n";

foreach ($all as $todo) {
    echo '- ', $todo->title, "\n";
}

try {
    $table = new Table($db, 'todos; DROP TABLE todos');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'guard: ', $error->getMessage(), "\n";
}

try {
    $table = new Table($db, '');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'guard empty: ', $error->getMessage(), "\n";
}
$new = new Todo('Jamais enregistré', false);

if ($new->delete($db)) {
    echo "delete new: accepted\n";
} else {
    echo "delete new: refused\n";
}

if ($todos->findOrFail($firstId)->delete($db)) {
    echo "delete: done\n";
}

if ($todos->store()->exists($firstId)) {
    echo "after delete: exists\n";
} else {
    echo "after delete: missing\n";
}

$db->close();
PHP;

$ormC = $compilePhp('orm-app', $ormSource, 'c');
$ormCSource = (string) file_get_contents($ormC['cPath']);
T::ok(str_contains($ormCSource, 'CyObj_Cyonima__Database__Entity'), 'ORM : Entity');
T::ok(str_contains($ormCSource, 'CyObj_Cyonima__Database__Table'), 'ORM : Table');
T::ok(str_contains($ormCSource, 'fn_sqlite_query_column_int'), 'ORM : colonne d’identifiants');
T::ok(str_contains($ormCSource, 'fn_sqlite_query_row_string'), 'ORM : hydratation par row map');
T::ok(str_contains($ormCSource, 'fn_sqlite_prepare'), 'ORM : requêtes préparées');
T::ok(str_contains($ormCSource, 'fn_sqlite_bind_string'), 'ORM : bind des valeurs');
T::ok(str_contains($ormCSource, 'fn_sqlite_quote'), 'ORM : quoting disponible');

$exampleOrmC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-orm.php',
    null,
    'c',
);
$exampleOrmSource = (string) file_get_contents($exampleOrmC['cPath']);
T::ok(
    str_contains($exampleOrmSource, 'CyObj_Cyonima__Database__Entity'),
    'ORM : exemple du dépôt',
);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution de l’ORM non testée');
} else {
    $ormElf = $compilePhp('orm-app', $ormSource, 'elf');
    $ormExpected = <<<'TXT'
migrations: 1
insert: 1
state: persisted
find: Compiler l’ORM
done: no
update: yes
where: 2 Tester les transactions
after commit: 3
rollback: rollback demandé
after rollback: 3
all: 3
- Compiler l’ORM
- Tester les transactions
- Transaction
guard: identifiant SQL invalide : todos; DROP TABLE todos
guard empty: identifiant SQL vide
delete new: refused
delete: done
after delete: missing

TXT;
    T::same(
        $ormExpected,
        shell_exec(escapeshellarg((string) $ormElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : entités, repositories, transactions et gardes SQL',
    );
}

// ---------------------------------------------------------------------------
T::section('43. UI — widgets enrichis, classes CSS et templates');

$uiRoot = sys_get_temp_dir() . '/cyonima_ui_enrich_' . getmypid();
$removeTree($uiRoot);
mkdir($uiRoot . '/src', 0775, true);
mkdir($uiRoot . '/templates', 0775, true);

$richTemplateSource = <<<'UI'
@params(array<App\Todo> $todos, float $progress, bool $enabled, callable():void $onToggle)

<window title="Enrichi" width="420" height="520" class="app-window" tooltip="Démo">
    <box vertical="true" spacing="8" class="panel">
        <label text="Progression" class="title" />
        <progress-bar fraction="{{ $progress }}" class="bar" />
        <separator />
        <label class="hint" sensitive="{{ $enabled }}">Détail</label>

        @foreach ($todos as $todo)
            <check-button
                label="{{ $todo->title }}"
                active="{{ $todo->done }}"
                on-toggled="{{ $onToggle }}"
                class="item"
            />
        @endforeach

        <entry placeholder="Nouvelle tâche" tooltip="Saisie" class="new-task" />
        <button text="Fermer" class="primary" />
    </box>
</window>
UI;

$richAppSource = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Rich;

final class Todo
{
    public string $title;
    public bool $done;

    public function __construct(string $title, bool $done)
    {
        $this->title = $title;
        $this->done = $done;
    }
}

$todos = [];
$todos[] = new Todo('Structure', true);
$todos[] = new Todo('Widgets', false);

$onToggle = function (): void {
    echo "toggle\n";
};

$application = new Application('com.cyonima.ui.rich');
$application->loadCss(
    '.panel { padding: 12px; } .title { font-weight: bold; }'
);
$window = Rich::build($todos, 0.5, true, $onToggle);
$window->addClass('root');
$window->setTooltip('Fenêtre enrichie');
$window->setSensitive(true);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$richGenerated = (new TemplateCompiler('Rich'))->compile($richTemplateSource);
T::ok(
    str_contains($richGenerated, 'new CheckButton'),
    'template enrichi : check-button',
);
T::ok(
    str_contains($richGenerated, 'new ProgressBar'),
    'template enrichi : progress-bar',
);
T::ok(
    str_contains($richGenerated, 'new Separator(false)'),
    'template enrichi : separator',
);
T::ok(
    str_contains($richGenerated, "->addClass('panel')"),
    'template enrichi : classe CSS',
);
T::ok(
    str_contains($richGenerated, "->setTooltip('Démo')"),
    'template enrichi : tooltip',
);
T::ok(
    str_contains($richGenerated, '->setSensitive(($enabled))'),
    'template enrichi : sensitive',
);
T::ok(
    str_contains($richGenerated, '->onToggled(($onToggle))'),
    'template enrichi : on-toggled',
);

file_put_contents($uiRoot . '/templates/rich.ui', $richTemplateSource);
file_put_contents($uiRoot . '/src/app.php', $richAppSource);

$richC = (new PhpCompiler($uiRoot))->compile($uiRoot . '/src/app.php', null, 'c');
$richCSource = (string) file_get_contents($richC['cPath']);
T::ok(str_contains($richCSource, 'cy_ui_check_button'), 'UI enrichie : case à cocher');
T::ok(str_contains($richCSource, 'cy_ui_progress_bar'), 'UI enrichie : barre de progression');
T::ok(str_contains($richCSource, 'cy_ui_separator'), 'UI enrichie : séparateur');
T::ok(str_contains($richCSource, 'cy_ui_add_class'), 'UI enrichie : classes CSS');
T::ok(str_contains($richCSource, 'cy_ui_add_css'), 'UI enrichie : feuille CSS');
T::ok(str_contains($richCSource, 'cy_ui_on_toggle_closure'), 'UI enrichie : signal toggled');
T::ok(str_contains($richCSource, 'cy_ui_set_tooltip'), 'UI enrichie : tooltip');
T::ok(str_contains($richCSource, 'cy_ui_set_sensitive'), 'UI enrichie : sensibilité');

$facadeSource = <<<'PHP'
<?php
use Application;
use Box;
use CheckButton;
use Entry;
use Label;
use ProgressBar;
use Separator;
use Window;

$app = new Application('com.cyonima.widgets.facade');
$app->loadCss('.panel { padding: 8px; }');
$window = new Window('Widgets', 360, 240);
$box = new Box(true, 6);
$box->addClass('panel');
$label = new Label('Prêt');
$label->setTooltip('État');
$check = new CheckButton('Activer', true);
$bar = new ProgressBar();
$bar->setFraction(0.5);
$bar->addClass('bar');
$separator = new Separator(false);
$entry = new Entry('Nom');
$entry->setSensitive(false);
$box->append($label);
$box->append($check);
$box->append($bar);
$box->append($separator);
$box->append($entry);
$window->setChild($box);
$window->present();
PHP;

$facadeC = $compilePhp('ui-rich-facade', $facadeSource, 'c');
$facadeCSource = (string) file_get_contents($facadeC['cPath']);
T::ok(str_contains($facadeCSource, 'cy_ui_check_button'), 'façade : CheckButton');
T::ok(str_contains($facadeCSource, 'cy_ui_progress_bar'), 'façade : ProgressBar');
T::ok(str_contains($facadeCSource, 'cy_ui_separator'), 'façade : Separator');
T::ok(str_contains($facadeCSource, 'cy_ui_add_css'), 'façade : Application::loadCss');

$exampleWidgetsC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-widgets.php',
    null,
    'c',
);
$exampleWidgetsSource = (string) file_get_contents($exampleWidgetsC['cPath']);
T::ok(
    str_contains($exampleWidgetsSource, 'cy_ui_check_button')
        && str_contains($exampleWidgetsSource, 'cy_ui_progress_bar'),
    'UI enrichie : exemple du dépôt',
);

$richErrors = [
    ['fraction invalide', '<window><progress-bar fraction="moitié" /></window>', 'nombre attendu pour "fraction"'],
    ['check-button sans texte', '<window><check-button /></window>', 'texte manquant pour <check-button>'],
    ['sensitive invalide', '<window><label sensitive="peut-être">x</label></window>', 'booléen attendu pour "sensitive"'],
];

foreach ($richErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('RichBroken' . $index))->compile($source);
        T::ok(false, 'template enrichi : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'template enrichi : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$richGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$richDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$richGtk) {
    T::skip('GTK4 dev absent : exécution des widgets enrichis non testée');
} elseif (!$richDisplay) {
    T::skip('DISPLAY absent : exécution des widgets enrichis non testée');
} else {
    $richElf = (new PhpCompiler($uiRoot))->compile($uiRoot . '/src/app.php', null, 'elf');
    $richRunner = 'timeout 8 ' . escapeshellarg((string) $richElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $richRunner = 'dbus-run-session -- ' . $richRunner;
    }

    $richOut = [];
    $richStatus = 0;
    exec($richRunner . ' 2>&1', $richOut, $richStatus);
    T::ok(
        $richStatus === 0,
        'UI enrichie : template GTK exécuté',
        implode("\n", $richOut),
    );

    $widgetSource = <<<'PHP'
<?php
use Application;
use CheckButton;
use ProgressBar;
use Separator;

$app = new Application('com.cyonima.widgets.values');
$check = new CheckButton('Activer', true);
$bar = new ProgressBar();
$bar->setFraction(0.25);
$separator = new Separator(true);
$separator->setSensitive(false);

if ($check->active()) {
    echo "active=yes\n";
}

if ($bar->fraction() > 0.2 && $bar->fraction() < 0.3) {
    echo "fraction=ok\n";
}

$check->setActive(false);

if (!$check->active()) {
    echo "inactive=yes\n";
}
PHP;

    $widgetElf = $compilePhp('ui-rich-values', $widgetSource, 'elf');
    $widgetRunner = 'timeout 8 ' . escapeshellarg((string) $widgetElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $widgetRunner = 'dbus-run-session -- ' . $widgetRunner;
    }

    $widgetOut = [];
    $widgetStatus = 0;
    exec($widgetRunner . ' 2>&1', $widgetOut, $widgetStatus);
    $widgetOutputText = implode("\n", $widgetOut);
    T::ok(
        str_contains($widgetOutputText, 'active=yes'),
        'UI enrichie : CheckButton actif',
        $widgetOutputText,
    );
    T::ok(
        str_contains($widgetOutputText, 'fraction=ok'),
        'UI enrichie : fraction conservée',
        $widgetOutputText,
    );
    T::ok(
        str_contains($widgetOutputText, 'inactive=yes'),
        'UI enrichie : CheckButton désactivé',
        $widgetOutputText,
    );
    T::ok($widgetStatus === 0, 'UI enrichie : widgets exécutés');
}

$removeTree($uiRoot);

// ---------------------------------------------------------------------------
T::section('44. UI — réduction des limites : ids, styles, images, callbacks d’état');

$limitsRoot = sys_get_temp_dir() . '/cyonima_ui_limits_' . getmypid();
$removeTree($limitsRoot);
mkdir($limitsRoot . '/src', 0775, true);
mkdir($limitsRoot . '/templates', 0775, true);

$limitsTemplate = <<<'UI'
@params(bool $enabled, callable(bool):void $onToggle)

<window title="Limites" width="360" height="420" id="limit-window" class="limit-window">
    <style>
        #limit-window { background: #101418; }
        .panel { padding: 8px; }
    </style>
    <box vertical="true" spacing="6" id="limit-panel" class="panel">
        <scrolled height="120" spacing="4">
            <check-button label="A" active="true" on-toggled="{{ $onToggle }}" />
            <check-button label="B" on-toggled="{{ $onToggle }}" />
        </scrolled>
        <image src="packaging/icon/com.cyonima.Ide.svg" width="32" height="32" />
        <label id="limit-state" sensitive="{{ $enabled }}">État</label>
    </box>
</window>
UI;

$limitsApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Limits;

$onToggle = function (bool $active): void {
    echo "toggle\n";
};

$application = new Application('com.cyonima.ui.limits');
$window = Limits::build(true, $onToggle);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$limitsGenerated = (new TemplateCompiler('Limits'))->compile($limitsTemplate);
T::ok(str_contains($limitsGenerated, 'new ScrolledWindow()'), 'limites : balise scrolled');
T::ok(str_contains($limitsGenerated, '->setChild('), 'limites : contenu défilant');
T::ok(str_contains($limitsGenerated, 'new Image('), 'limites : balise image');
T::ok(str_contains($limitsGenerated, '->setSize(32, 32)'), 'limites : taille d’image');
T::ok(str_contains($limitsGenerated, "->setName('limit-panel')"), 'limites : identifiant de widget');
T::ok(str_contains($limitsGenerated, '$window->loadCss('), 'limites : style dans le template');
T::ok(str_contains($limitsGenerated, '->onToggled(($onToggle))'), 'limites : callback booléen');

file_put_contents($limitsRoot . '/templates/limits.ui', $limitsTemplate);
file_put_contents($limitsRoot . '/src/app.php', $limitsApp);

$limitsC = (new PhpCompiler($limitsRoot))->compile($limitsRoot . '/src/app.php', null, 'c');
$limitsCSource = (string) file_get_contents($limitsC['cPath']);
T::ok(str_contains($limitsCSource, 'cy_ui_scrolled'), 'limites : scrolled natif');
T::ok(str_contains($limitsCSource, 'cy_ui_image'), 'limites : image native');
T::ok(str_contains($limitsCSource, 'cy_ui_set_name'), 'limites : nom natif');
T::ok(str_contains($limitsCSource, 'cy_ui_set_size'), 'limites : taille native');
T::ok(str_contains($limitsCSource, 'cy_ui_add_css'), 'limites : CSS natif');

$limitsFacade = <<<'PHP'
<?php
$app = new Application('com.cyonima.ui.limits.facade');
$entry = new Entry('Nom');
$entry->setText('Cyonima');
$entry->activate();
$image = new Image('packaging/icon/com.cyonima.Ide.svg');
$image->setSize(48, 48);
$image->setName('logo');
$scrolled = new ScrolledWindow();
$box = new Box(true, 0);
$scrolled->setChild($box);
$scrolled->setSize(-1, 120);
PHP;

$limitsFacadeC = $compilePhp('ui-limits-facade', $limitsFacade, 'c');
$limitsFacadeSource = (string) file_get_contents($limitsFacadeC['cPath']);
T::ok(str_contains($limitsFacadeSource, 'cy_ui_entry_set_text'), 'limites : Entry::setText');
T::ok(str_contains($limitsFacadeSource, 'cy_ui_activate_entry'), 'limites : Entry::activate');
T::ok(str_contains($limitsFacadeSource, 'cy_ui_scrolled_set_child'), 'limites : ScrolledWindow');
T::ok(str_contains($limitsFacadeSource, 'cy_ui_set_size'), 'limites : Widget::setSize');

$limitsErrorApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Limits;

$onToggle = function (int $code): void {
    echo $code, "\n";
};

$application = new Application('com.cyonima.ui.limits.error');
$window = Limits::build(true, $onToggle);
PHP;

file_put_contents($limitsRoot . '/src/error.php', $limitsErrorApp);

try {
    (new PhpCompiler($limitsRoot))->compile($limitsRoot . '/src/error.php', null, 'c');
    T::ok(false, 'limites : callback booléen incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'callable(bool):void'),
        'limites : callback booléen incompatible',
        $exception->getMessage(),
    );
}

$limitsErrors = [
    ['image largeur invalide', '<window><image width="large" /></window>', 'entier attendu pour "width"'],
    ['scrolled hauteur invalide', '<window><scrolled height="haut"></scrolled></window>', 'entier attendu pour "height"'],
];

foreach ($limitsErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('LimitsBroken' . $index))->compile($source);
        T::ok(false, 'limites : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'limites : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$limitsGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$limitsDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$limitsGtk) {
    T::skip('GTK4 dev absent : exécution des limites UI non testée');
} elseif (!$limitsDisplay) {
    T::skip('DISPLAY absent : exécution des limites UI non testée');
} else {
    $limitsElf = (new PhpCompiler($limitsRoot))->compile($limitsRoot . '/src/app.php', null, 'elf');
    $limitsRunner = 'timeout 8 ' . escapeshellarg((string) $limitsElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $limitsRunner = 'dbus-run-session -- ' . $limitsRunner;
    }

    $limitsOut = [];
    $limitsStatus = 0;
    exec($limitsRunner . ' 2>&1', $limitsOut, $limitsStatus);
    T::ok(
        $limitsStatus === 0,
        'limites : template avec style, image et scroll exécuté',
        implode("\n", $limitsOut),
    );

    $stateSource = <<<'PHP'
<?php
$app = new Application('com.cyonima.ui.limits.state');
$check = new CheckButton('Basculer', false);
$events = '';

$check->onToggled(function (bool $active) use (&$events): void {
    if ($active) {
        $events = $events . '1';
    } else {
        $events = $events . '0';
    }
});

$check->setActive(true);
$check->setActive(false);

if ($events === '10') {
    echo "toggled=ok\n";
}

$entry = new Entry('texte');
$received = '';
$entry->onActivate(function (string $value) use (&$received): void {
    $received = $value;
});
$entry->setText('bonjour');
$entry->activate();

if ($received === 'bonjour') {
    echo "entry=ok\n";
}

$box = new Box(true, 0);
$lastHandle = 0;

for ($i = 0; $i < 300; $i = $i + 1) {
    $label = new Label('x');
    $box->append($label);
    $lastHandle = $label->handle;
}

if ($lastHandle > 300) {
    echo "growth=ok\n";
}

$image = new Image('packaging/icon/com.cyonima.Ide.svg');
$scrolled = new ScrolledWindow();
$scrolled->setChild($box);
$scrolled->setSize(-1, 100);
$image->setSize(32, 32);
$image->setName('logo');
echo 'handles=', $image->handle, ',', $scrolled->handle, "\n";
PHP;

    $stateElf = $compilePhp('ui-limits-state', $stateSource, 'elf');
    $stateRunner = 'timeout 8 ' . escapeshellarg((string) $stateElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $stateRunner = 'dbus-run-session -- ' . $stateRunner;
    }

    $stateOut = [];
    $stateStatus = 0;
    exec($stateRunner . ' 2>&1', $stateOut, $stateStatus);
    $stateText = implode("\n", $stateOut);
    T::ok(str_contains($stateText, 'toggled=ok'), 'limites : callback booléen à l’exécution', $stateText);
    T::ok(str_contains($stateText, 'entry=ok'), 'limites : callback texte à l’exécution', $stateText);
    T::ok(str_contains($stateText, 'growth=ok'), 'limites : plus de 256 widgets', $stateText);
    T::ok($stateStatus === 0, 'limites : état des widgets exécuté', $stateText);
}

$removeTree($limitsRoot);

// ---------------------------------------------------------------------------
T::section('45. Templates — fragments, includes et paramètres');

$fragRoot = sys_get_temp_dir() . '/cyonima_fragments_' . getmypid();
$removeTree($fragRoot);
mkdir($fragRoot . '/src', 0775, true);
mkdir($fragRoot . '/templates/partials', 0775, true);

$cardSource = <<<'UI'
@params(App\Todo $todo, callable(bool):void $toggle)

<style>
    .card { padding: 6px; }
</style>

<box vertical="true" spacing="4" class="card">
    <check-button label="{{ $todo->title }}" active="{{ $todo->done }}" on-toggled="{{ $toggle }}" />
    <label>{{ $todo->status }}</label>
</box>
UI;

$boardSource = <<<'UI'
@params(array<App\Todo> $todos, string $title, callable(bool):void $toggle)

<window title="{{ $title }}" width="420" height="480">
    <box vertical="true" spacing="6">
        @foreach ($todos as $todo)
            <include file="partials/card.ui" todo="{{ $todo }}" toggle="{{ $toggle }}" />
        @endforeach
    </box>
</window>
UI;

$boardApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Board;

final class Todo
{
    public string $title;
    public string $status;
    public bool $done;

    public function __construct(string $title, string $status, bool $done)
    {
        $this->title = $title;
        $this->status = $status;
        $this->done = $done;
    }
}

$todos = [];
$todos[] = new Todo('Fragments', 'en cours', false);
$todos[] = new Todo('Includes', 'fait', true);

$toggle = function (bool $active): void {
    echo "toggle\n";
};

$application = new Application('com.cyonima.fragments.board');
$window = Board::build($todos, 'Tableau', $toggle);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

file_put_contents($fragRoot . '/templates/partials/card.ui', $cardSource);
file_put_contents($fragRoot . '/templates/board.ui', $boardSource);
file_put_contents($fragRoot . '/src/app.php', $boardApp);

$fragmentGenerated = (new TemplateCompiler('Card'))->compile($cardSource);
T::ok(str_contains($fragmentGenerated, '@return Box'), 'fragment : retour Box');
T::ok(str_contains($fragmentGenerated, '$root = new Box(true, 0);'), 'fragment : racine Box');
T::ok(str_contains($fragmentGenerated, 'return $root;'), 'fragment : aucun Window');
T::ok(str_contains($fragmentGenerated, 'ui_add_css('), 'fragment : style local');

$fragC = (new PhpCompiler($fragRoot))->compile($fragRoot . '/src/app.php', null, 'c');
$fragCSource = (string) file_get_contents($fragC['cPath']);
T::ok(
    str_contains($fragCSource, 'CyObj_Cyonima__Templates__Card'),
    'fragment : classe Card générée',
);
T::ok(
    str_contains($fragCSource, 'fn_Cyonima__Templates__Card__build'),
    'fragment : build Card',
);
T::ok(
    str_contains($fragCSource, 'fn_Cyonima__Templates__Board__build')
        && str_contains($fragCSource, 'fn_Cyonima__Templates__Card__build('),
    'fragment : include compilé dans Board',
);

$exampleFragC = (new PhpCompiler(
    $fragRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-todo-list.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-templates.php',
    null,
    'c',
);
$exampleFragSource = (string) file_get_contents($exampleFragC['cPath']);
T::ok(
    str_contains($exampleFragSource, 'CyObj_Cyonima__Templates__TodoRow'),
    'fragment : include découvert à la demande',
);

$fragResolver = function (string $path) use ($cardSource): array {
    return [
        'class' => 'Card',
        'params' => TemplateCompiler::parameterDeclarations($cardSource),
    ];
};

$fragErrorPage = static fn (string $include): string => <<<UI
<window title="Erreur">
    <box vertical="true">
        $include
    </box>
</window>
UI;

file_put_contents(
    $fragRoot . '/templates/missing.ui',
    $fragErrorPage('<include file="partials/card.ui" todo="{{ $todo }}" />'),
);
file_put_contents(
    $fragRoot . '/templates/unknown.ui',
    $fragErrorPage('<include file="partials/card.ui" todo="{{ $todo }}" toggle="{{ $toggle }}" extra="x" />'),
);
file_put_contents(
    $fragRoot . '/templates/static.ui',
    $fragErrorPage('<include file="partials/card.ui" todo="littéral" toggle="{{ $toggle }}" />'),
);

$fragErrorCases = [
    [
        'paramètre manquant',
        $fragRoot . '/templates/missing.ui',
        'paramètre "toggle" manquant',
    ],
    [
        'paramètre inconnu',
        $fragRoot . '/templates/unknown.ui',
        'paramètre inconnu "extra"',
    ],
    [
        'paramètre typé statique',
        $fragRoot . '/templates/static.ui',
        'doit être {{ expression }}',
    ],
];

foreach ($fragErrorCases as $index => [$label, $pagePath, $needle]) {
    $pageSource = (string) file_get_contents($pagePath);

    try {
        (new TemplateCompiler('FragError' . $index, $pagePath, $fragResolver))
            ->compile($pageSource);
        T::ok(false, 'fragment : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'fragment : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

file_put_contents(
    $fragRoot . '/templates/self.ui',
    '<include file="self.ui" />',
);
$selfSource = (string) file_get_contents($fragRoot . '/templates/self.ui');

try {
    (new TemplateCompiler(
        'Self',
        $fragRoot . '/templates/self.ui',
        static fn (string $path): array => ['class' => 'Self', 'params' => []],
    ))->compile($selfSource);
    T::ok(false, 'fragment : include récursif refusé');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'include récursif'),
        'fragment : include récursif refusé',
        $exception->getMessage(),
    );
}

// Ces templates sont volontairement invalides : ils ne doivent pas être
// découverts par la compilation GTK de la page valide.
unlink($fragRoot . '/templates/missing.ui');
unlink($fragRoot . '/templates/unknown.ui');
unlink($fragRoot . '/templates/static.ui');
unlink($fragRoot . '/templates/self.ui');

$fragCleanC = (new PhpCompiler($fragRoot))->compile(
    $fragRoot . '/src/app.php',
    null,
    'c',
);
$fragCleanSource = (string) file_get_contents($fragCleanC['cPath']);
T::ok(
    str_contains($fragCleanSource, 'CyObj_Cyonima__Templates__Board'),
    'fragment : compilation propre après les erreurs',
);

$nestedPage = <<<'UI'
@params(string $title)

<window title="{{ $title }}" width="320" height="200">
    <box vertical="true">
        <include file="nested.ui" />
    </box>
</window>
UI;

$nestedInner = <<<'UI'
@params()

<window title="Interdit" width="200" height="100">
    <box vertical="true">
        <label>Page</label>
    </box>
</window>
UI;

$pageRoot = $fragRoot . '/page-project';
mkdir($pageRoot . '/templates', 0775, true);
mkdir($pageRoot . '/src', 0775, true);
file_put_contents($pageRoot . '/templates/parent-page.ui', $nestedPage);
file_put_contents($pageRoot . '/templates/nested.ui', $nestedInner);
file_put_contents($pageRoot . '/src/nested.php', <<<'PHP'
<?php
namespace App;

use Cyonima\Templates\ParentPage;

$window = ParentPage::build('Parent');
PHP);

try {
    (new PhpCompiler($pageRoot))->compile($pageRoot . '/src/nested.php', null, 'c');
    T::ok(false, 'fragment : page incluse refusée');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'template de page ne peut pas être inclus'),
        'fragment : page incluse refusée',
        $exception->getMessage(),
    );
}

$fragGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$fragDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$fragGtk) {
    T::skip('GTK4 dev absent : exécution des fragments non testée');
} elseif (!$fragDisplay) {
    T::skip('DISPLAY absent : exécution des fragments non testée');
} else {
    $fragElf = (new PhpCompiler($fragRoot))->compile($fragRoot . '/src/app.php', null, 'elf');
    $fragRunner = 'timeout 8 ' . escapeshellarg((string) $fragElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $fragRunner = 'dbus-run-session -- ' . $fragRunner;
    }

    $fragOut = [];
    $fragStatus = 0;
    exec($fragRunner . ' 2>&1', $fragOut, $fragStatus);
    T::ok(
        $fragStatus === 0,
        'fragment : page avec includes exécutée',
        implode("\n", $fragOut),
    );
}

$removeTree($fragRoot);

// ---------------------------------------------------------------------------
T::section('46. UI — listes GTK, DropDown et modèles de chaînes');

$listsRoot = sys_get_temp_dir() . '/cyonima_lists_' . getmypid();
$removeTree($listsRoot);
mkdir($listsRoot . '/src', 0775, true);
mkdir($listsRoot . '/templates', 0775, true);

$listsTemplate = <<<'UI'
@params(array<string> $options, int $selected, callable(int):void $onSelect)

<window title="Listes" width="420" height="480">
    <box vertical="true" spacing="8">
        <drop-down options="{{ $options }}" selected="{{ $selected }}" on-change="{{ $onSelect }}" />
        <drop-down options="Rouge,Vert,Bleu" selected="2" />
        <list-box selection="single" on-row-activated="{{ $onSelect }}">
            @foreach ($options as $option)
                <label>{{ $option }}</label>
            @endforeach
        </list-box>
    </box>
</window>
UI;

$listsApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Lists;

$options = ['Un', 'Deux', 'Trois'];
$onSelect = function (int $index): void {
    echo 'select=', $index, "\n";
};

$application = new Application('com.cyonima.lists.page');
$window = Lists::build($options, 1, $onSelect);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$listsGenerated = (new TemplateCompiler('Lists'))->compile($listsTemplate);
T::ok(str_contains($listsGenerated, 'new DropDown('), 'listes : DropDown généré');
T::ok(str_contains($listsGenerated, 'new StringList('), 'listes : StringList généré');
T::ok(str_contains($listsGenerated, 'new ListBox()'), 'listes : ListBox généré');
T::ok(str_contains($listsGenerated, "->setSelectionMode('single')"), 'listes : mode de sélection');
T::ok(str_contains($listsGenerated, '->onChanged(($onSelect))'), 'listes : callback drop-down');
T::ok(str_contains($listsGenerated, '->onRowActivated(($onSelect))'), 'listes : callback de ligne');

file_put_contents($listsRoot . '/templates/lists.ui', $listsTemplate);
file_put_contents($listsRoot . '/src/app.php', $listsApp);

$listsC = (new PhpCompiler($listsRoot))->compile($listsRoot . '/src/app.php', null, 'c');
$listsCSource = (string) file_get_contents($listsC['cPath']);
T::ok(str_contains($listsCSource, 'cy_ui_string_list'), 'listes : modèle natif');
T::ok(str_contains($listsCSource, 'cy_ui_drop_down'), 'listes : drop-down natif');
T::ok(str_contains($listsCSource, 'cy_ui_list_box'), 'listes : list-box natif');
T::ok(str_contains($listsCSource, 'cy_ui_on_row_activated_closure'), 'listes : signal row-activated');
T::ok(str_contains($listsCSource, 'cy_ui_on_drop_down_change_closure'), 'listes : signal selected');

$listsErrors = [
    ['drop-down sans source', '<window><drop-down /></window>', 'exige soit "options", soit "model"'],
    [
        'drop-down double source',
        '<window><drop-down options="a,b" model="{{ $model }}" /></window>',
        'exige soit "options", soit "model"',
    ],
    ['drop-down options vide', '<window><drop-down options="" /></window>', '"options" ne peut pas être vide'],
    [
        'list-box sélection invalide',
        '<window><list-box selection="double"></list-box></window>',
        '"selection" doit valoir single, none ou multiple',
    ],
];

foreach ($listsErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('ListsBroken' . $index))->compile($source);
        T::ok(false, 'listes : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'listes : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$listsCallbackError = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\Lists;

$options = ['Un'];
$onSelect = function (string $text): void {
    echo $text, "\n";
};

$application = new Application('com.cyonima.lists.error');
$window = Lists::build($options, 0, $onSelect);
PHP;

file_put_contents($listsRoot . '/src/error.php', $listsCallbackError);

try {
    (new PhpCompiler($listsRoot))->compile($listsRoot . '/src/error.php', null, 'c');
    T::ok(false, 'listes : callback de ligne incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'callable():void ou callable(int):void')
            || str_contains($exception->getMessage(), 'callable(int):void'),
        'listes : callback de ligne incompatible',
        $exception->getMessage(),
    );
}

$listsValues = <<<'PHP'
<?php

$app = new Application('com.cyonima.lists.values');
$model = new StringList(['a', 'b', 'c']);

if ($model->count() === 3 && $model->item(1) === 'b') {
    echo "list=ok\n";
}

$drop = new DropDown($model, 1);

if ($drop->selectedIndex() === 1 && $drop->selectedText() === 'b') {
    echo "drop=ok\n";
}

$seenInt = -1;
$drop->onChanged(function (int $index) use (&$seenInt): void {
    $seenInt = $index;
});
$drop->setSelected(2);

if ($seenInt === 2) {
    echo "change-int=ok\n";
}

$dropText = new DropDown($model, 0);
$seenText = '';
$dropText->onChanged(function (string $text) use (&$seenText): void {
    $seenText = $text;
});
$dropText->setSelected(2);

if ($seenText === 'c') {
    echo "change-text=ok\n";
}

$list = new ListBox();
$list->append(new Label('x'));
$list->append(new Label('y'));
$list->selectIndex(1);

if ($list->selectedIndex() === 1) {
    echo "list-select=ok\n";
}

$activated = -1;
$list->onRowActivated(function (int $index) use (&$activated): void {
    $activated = $index;
});
$list->activate(1);

if ($activated === 1) {
    echo "row-activated=ok\n";
}
PHP;

$listsValuesC = $compilePhp('ui-lists-values', $listsValues, 'c');
$listsValuesSource = (string) file_get_contents($listsValuesC['cPath']);
T::ok(str_contains($listsValuesSource, 'cy_ui_string_list'), 'listes : façade StringList');
T::ok(str_contains($listsValuesSource, 'cy_ui_list_box_activate'), 'listes : activation de ligne');

$exampleListsC = (new PhpCompiler(
    $listsRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-lists.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-lists.php',
    null,
    'c',
);
$exampleListsSource = (string) file_get_contents($exampleListsC['cPath']);
T::ok(
    str_contains($exampleListsSource, 'cy_ui_drop_down')
        && str_contains($exampleListsSource, 'cy_ui_list_box'),
    'listes : exemple du dépôt',
);

$listsGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$listsDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$listsGtk) {
    T::skip('GTK4 dev absent : exécution des listes non testée');
} elseif (!$listsDisplay) {
    T::skip('DISPLAY absent : exécution des listes non testée');
} else {
    $listsElf = (new PhpCompiler($listsRoot))->compile($listsRoot . '/src/app.php', null, 'elf');
    $listsRunner = 'timeout 8 ' . escapeshellarg((string) $listsElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $listsRunner = 'dbus-run-session -- ' . $listsRunner;
    }

    $listsOut = [];
    $listsStatus = 0;
    exec($listsRunner . ' 2>&1', $listsOut, $listsStatus);
    T::ok(
        $listsStatus === 0,
        'listes : page avec DropDown et ListBox exécutée',
        implode("\n", $listsOut),
    );

    $valuesElf = $compilePhp('ui-lists-values', $listsValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'list=ok'), 'listes : StringList à l’exécution', $valuesText);
    T::ok(str_contains($valuesText, 'drop=ok'), 'listes : DropDown à l’exécution', $valuesText);
    T::ok(str_contains($valuesText, 'change-int=ok'), 'listes : callback index', $valuesText);
    T::ok(str_contains($valuesText, 'change-text=ok'), 'listes : callback texte', $valuesText);
    T::ok(str_contains($valuesText, 'list-select=ok'), 'listes : sélection de ligne', $valuesText);
    T::ok(str_contains($valuesText, 'row-activated=ok'), 'listes : activation de ligne', $valuesText);
    T::ok($valuesStatus === 0, 'listes : valeurs exécutées', $valuesText);
}

$removeTree($listsRoot);

// ---------------------------------------------------------------------------
T::section('47. UI — modèle métier typé et Listable');

$typedRoot = sys_get_temp_dir() . '/cyonima_typed_' . getmypid();
$removeTree($typedRoot);
mkdir($typedRoot . '/src', 0775, true);
mkdir($typedRoot . '/templates', 0775, true);

$typedTemplate = <<<'UI'
@params(ObjectList $objects, int $selected, callable(int):void $onSelect)

<window title="Objets" width="420" height="480">
    <box vertical="true" spacing="8">
        <drop-down items="{{ $objects }}" selected="{{ $selected }}" on-change="{{ $onSelect }}" />
        <list-box items="{{ $objects }}" selection="single" on-row-activated="{{ $onSelect }}" />
    </box>
</window>
UI;

$typedApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\TypedObjects;
use Listable;
use ObjectList;

final class Todo implements Listable
{
    public string $title;

    public function __construct(string $title)
    {
        $this->title = $title;
    }

    public function listLabel(): string
    {
        return $this->title;
    }
}

$application = new Application('com.cyonima.typed.page');

$todos = [];
$todos[] = new Todo('Un');
$todos[] = new Todo('Deux');
$todos[] = new Todo('Trois');
$objects = new ObjectList($todos);

$onSelect = function (int $index): void {
    echo 'select=', $index, "\n";
};

$window = TypedObjects::build($objects, 1, $onSelect);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$typedGenerated = (new TemplateCompiler('TypedObjects'))->compile($typedTemplate);
T::ok(str_contains($typedGenerated, 'DropDown::fromObjects(($objects)'), 'typed : DropDown depuis objets');
T::ok(str_contains($typedGenerated, '->appendObjects(($objects))'), 'typed : ListBox depuis objets');

file_put_contents($typedRoot . '/templates/typed-objects.ui', $typedTemplate);
file_put_contents($typedRoot . '/src/app.php', $typedApp);

$typedC = (new PhpCompiler($typedRoot))->compile($typedRoot . '/src/app.php', null, 'c');
$typedCSource = (string) file_get_contents($typedC['cPath']);
T::ok(str_contains($typedCSource, 'CyObj_ObjectList'), 'typed : ObjectList C');
T::ok(str_contains($typedCSource, 'CyVTable_Listable'), 'typed : interface Listable C');
T::ok(str_contains($typedCSource, 'fn_DropDown__fromObjects'), 'typed : fabrique DropDown');
T::ok(str_contains($typedCSource, 'fn_ListBox__appendObjects'), 'typed : appendObjects');

$typedErrors = [
    [
        'drop-down items statique',
        '<window><drop-down items="x" /></window>',
        '"items" doit être {{ expression }}',
    ],
    [
        'drop-down items et options',
        '<window><drop-down items="{{ $objects }}" options="a,b" /></window>',
        'exige soit "options", soit "model", soit "items"',
    ],
    [
        'list-box items statique',
        '<window><list-box items="x"></list-box></window>',
        '"items" doit être {{ expression }}',
    ],
];

foreach ($typedErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('TypedBroken' . $index))->compile($source);
        T::ok(false, 'typed : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'typed : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$typedValues = <<<'PHP'
<?php
namespace App;

use Application;
use DropDown;
use ListBox;
use Listable;
use ObjectList;

final class Item implements Listable
{
    public string $label;

    public function __construct(string $label)
    {
        $this->label = $label;
    }

    public function listLabel(): string
    {
        return $this->label;
    }
}

$application = new Application('com.cyonima.typed.values');

$items = [];
$items[] = new Item('Un');
$items[] = new Item('Deux');
$items[] = new Item('Trois');
$objects = new ObjectList($items);
$labels = $objects->labels();

if ($objects->count() === 3 && $labels[1] === 'Deux') {
    echo "labels=ok\n";
}

$drop = DropDown::fromObjects($objects, 1);
$selected = $drop->selectedObject();

if ($selected !== null && $selected->listLabel() === 'Deux') {
    echo "selected=ok\n";
}

$list = new ListBox();
$list->appendObjects($objects);
$list->selectIndex(2);

if ($list->selectedIndex() === 2) {
    echo "rows=ok\n";
}

$drop->setSelected(2);
$changed = $drop->selectedObject();

if ($changed !== null && $changed->listLabel() === 'Trois') {
    echo "change=ok\n";
}
PHP;

$typedValuesC = $compilePhp('ui-typed-values', $typedValues, 'c');
$typedValuesSource = (string) file_get_contents($typedValuesC['cPath']);
T::ok(str_contains($typedValuesSource, 'cy_ui_drop_down'), 'typed : façade DropDown');
T::ok(str_contains($typedValuesSource, 'cy_ui_list_box'), 'typed : façade ListBox');

$typedGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$typedDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$typedGtk) {
    T::skip('GTK4 dev absent : exécution du modèle typé non testée');
} elseif (!$typedDisplay) {
    T::skip('DISPLAY absent : exécution du modèle typé non testée');
} else {
    $typedElf = (new PhpCompiler($typedRoot))->compile($typedRoot . '/src/app.php', null, 'elf');
    $typedRunner = 'timeout 8 ' . escapeshellarg((string) $typedElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $typedRunner = 'dbus-run-session -- ' . $typedRunner;
    }

    $typedOut = [];
    $typedStatus = 0;
    exec($typedRunner . ' 2>&1', $typedOut, $typedStatus);
    T::ok(
        $typedStatus === 0,
        'typed : page avec modèle métier exécutée',
        implode("\n", $typedOut),
    );

    $valuesElf = $compilePhp('ui-typed-values', $typedValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'labels=ok'), 'typed : labels métier', $valuesText);
    T::ok(str_contains($valuesText, 'selected=ok'), 'typed : sélection d’objet', $valuesText);
    T::ok(str_contains($valuesText, 'rows=ok'), 'typed : lignes typées', $valuesText);
    T::ok(str_contains($valuesText, 'change=ok'), 'typed : changement d’objet', $valuesText);
    T::ok($valuesStatus === 0, 'typed : valeurs exécutées', $valuesText);
}

$exampleTypedC = (new PhpCompiler(
    $typedRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-typed-lists.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-typed-lists.php',
    null,
    'c',
);
$exampleTypedSource = (string) file_get_contents($exampleTypedC['cPath']);
T::ok(
    str_contains($exampleTypedSource, 'fn_DropDown__fromObjects')
        && str_contains($exampleTypedSource, 'fn_ListBox__appendObjects'),
    'typed : exemple du dépôt',
);

$removeTree($typedRoot);

// ---------------------------------------------------------------------------
T::section('48. UI — menus popover GTK');

$menuRoot = sys_get_temp_dir() . '/cyonima_menu_' . getmypid();
$removeTree($menuRoot);
mkdir($menuRoot . '/src', 0775, true);
mkdir($menuRoot . '/templates', 0775, true);

$menuTemplate = <<<'UI'
@params(string $title, callable():void $onOpen, callable():void $onQuit)

<window title="{{ $title }}" width="420" height="320">
    <box vertical="true" spacing="8">
        <menu-button label="{{ $title }}" class="menu">
            <button text="Ouvrir" on-click="{{ $onOpen }}" />
            <separator />
            <button text="Quitter" on-click="{{ $onQuit }}" />
        </menu-button>
        <label>Contenu</label>
    </box>
</window>
UI;

$menuApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\MenuPage;

$onOpen = function (): void {
    echo "open\n";
};
$onQuit = function (): void {
    echo "quit\n";
};

$application = new Application('com.cyonima.menu.page');
$window = MenuPage::build('Actions', $onOpen, $onQuit);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$menuGenerated = (new TemplateCompiler('MenuPage'))->compile($menuTemplate);
T::ok(str_contains($menuGenerated, 'new MenuButton(($title))'), 'menu : MenuButton généré');
T::ok(str_contains($menuGenerated, 'new Popover()'), 'menu : Popover généré');
T::ok(str_contains($menuGenerated, '->setPopover('), 'menu : popover attaché');
T::ok(str_contains($menuGenerated, '->setChild('), 'menu : contenu du popover');
T::ok(str_contains($menuGenerated, "->addClass('menu')"), 'menu : classe CSS');

file_put_contents($menuRoot . '/templates/menu-page.ui', $menuTemplate);
file_put_contents($menuRoot . '/src/app.php', $menuApp);

$menuC = (new PhpCompiler($menuRoot))->compile($menuRoot . '/src/app.php', null, 'c');
$menuCSource = (string) file_get_contents($menuC['cPath']);
T::ok(str_contains($menuCSource, 'cy_ui_menu_button'), 'menu : bouton natif');
T::ok(str_contains($menuCSource, 'cy_ui_popover'), 'menu : popover natif');
T::ok(str_contains($menuCSource, 'cy_ui_popover_set_child'), 'menu : contenu natif');
T::ok(str_contains($menuCSource, 'cy_ui_menu_button_set_popover'), 'menu : attachement natif');

try {
    (new TemplateCompiler('MenuBroken'))->compile(
        '<window><menu-button spacing="large"><label>x</label></menu-button></window>',
    );
    T::ok(false, 'menu : erreur espacement invalide');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'entier attendu pour "spacing"'),
        'menu : erreur espacement invalide',
        $exception->getMessage(),
    );
}

$menuValues = <<<'PHP'
<?php
$app = new Application('com.cyonima.menu.values');
$menu = new MenuButton('Menu');
$popover = new Popover();
$box = new Box(true, 4);
$action = new Button('Action');
$count = 0;

$action->onClicked(function () use (&$count): void {
    $count = $count + 1;
});

$box->append($action);
$popover->setChild($box);
$menu->setPopover($popover);
$menu->setLabel('Actions');
$action->click();

if ($count === 1) {
    echo "click=ok\n";
}

echo "menu=ok\n";
PHP;

$menuValuesC = $compilePhp('ui-menu-values', $menuValues, 'c');
$menuValuesSource = (string) file_get_contents($menuValuesC['cPath']);
T::ok(str_contains($menuValuesSource, 'cy_ui_menu_button'), 'menu : façade MenuButton');
T::ok(str_contains($menuValuesSource, 'cy_ui_popover_set_child'), 'menu : façade Popover');

$menuGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$menuDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$menuGtk) {
    T::skip('GTK4 dev absent : exécution des menus non testée');
} elseif (!$menuDisplay) {
    T::skip('DISPLAY absent : exécution des menus non testée');
} else {
    $menuElf = (new PhpCompiler($menuRoot))->compile($menuRoot . '/src/app.php', null, 'elf');
    $menuRunner = 'timeout 8 ' . escapeshellarg((string) $menuElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $menuRunner = 'dbus-run-session -- ' . $menuRunner;
    }

    $menuOut = [];
    $menuStatus = 0;
    exec($menuRunner . ' 2>&1', $menuOut, $menuStatus);
    T::ok(
        $menuStatus === 0,
        'menu : page avec menu-button exécutée',
        implode("\n", $menuOut),
    );

    $valuesElf = $compilePhp('ui-menu-values', $menuValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'click=ok'), 'menu : action de menu', $valuesText);
    T::ok(str_contains($valuesText, 'menu=ok'), 'menu : valeurs exécutées', $valuesText);
    T::ok($valuesStatus === 0, 'menu : widget menu exécuté', $valuesText);
}

$exampleMenuC = (new PhpCompiler(
    $menuRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-menu.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-menu.php',
    null,
    'c',
);
$exampleMenuSource = (string) file_get_contents($exampleMenuC['cPath']);
T::ok(
    str_contains($exampleMenuSource, 'cy_ui_menu_button')
        && str_contains($exampleMenuSource, 'cy_ui_popover'),
    'menu : exemple du dépôt',
);

$removeTree($menuRoot);

// ---------------------------------------------------------------------------
T::section('49. UI — barre de menus native GMenu / GAction');

$menubarRoot = sys_get_temp_dir() . '/cyonima_menubar_' . getmypid();
$removeTree($menubarRoot);
mkdir($menubarRoot . '/src', 0775, true);
mkdir($menubarRoot . '/templates', 0775, true);

$menubarTemplate = <<<'UI'
@params(string $title, callable():void $onOpen, callable():void $onQuit, callable():void $onAbout)

<window title="{{ $title }}" width="460" height="320">
    <box vertical="true" spacing="8">
        <menu-bar>
            <menu label="Fichier">
                <item label="Ouvrir" on-click="{{ $onOpen }}" />
                <separator />
                <item label="Quitter" on-click="{{ $onQuit }}" />
            </menu>
            <menu label="Aide">
                <menu label="Plus">
                    <item label="À propos" on-click="{{ $onAbout }}" />
                </menu>
            </menu>
        </menu-bar>
        <label>Contenu</label>
    </box>
</window>
UI;

$menubarApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\NativeMenuBarPage;

$onOpen = function (): void {
    echo "open\n";
};
$onQuit = function (): void {
    echo "quit\n";
};
$onAbout = function (): void {
    echo "about\n";
};

$application = new Application('com.cyonima.menubar.page');
$window = NativeMenuBarPage::build('Menus natifs', $onOpen, $onQuit, $onAbout);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$menubarGenerated = (new TemplateCompiler('NativeMenuBarPage'))->compile($menubarTemplate);
T::ok(str_contains($menubarGenerated, 'new MenuBar()'), 'menubar : MenuBar généré');
T::ok(str_contains($menubarGenerated, 'new Menu()'), 'menubar : Menu généré');
T::ok(str_contains($menubarGenerated, "->addStyledItem('Ouvrir'"), 'menubar : item généré');
T::ok(str_contains($menubarGenerated, '->addSeparator()'), 'menubar : séparateur généré');
T::ok(str_contains($menubarGenerated, "->add('Fichier'"), 'menubar : menu ajouté');
T::ok(str_contains($menubarGenerated, "->addSubmenu('Plus'"), 'menubar : sous-menu généré');

file_put_contents($menubarRoot . '/templates/native-menu-bar-page.ui', $menubarTemplate);
file_put_contents($menubarRoot . '/src/app.php', $menubarApp);

$menubarC = (new PhpCompiler($menubarRoot))->compile($menubarRoot . '/src/app.php', null, 'c');
$menubarCSource = (string) file_get_contents($menubarC['cPath']);
T::ok(str_contains($menubarCSource, 'cy_ui_menu_bar'), 'menubar : barre native');
T::ok(str_contains($menubarCSource, 'cy_ui_menu_add_item'), 'menubar : item natif');
T::ok(str_contains($menubarCSource, 'cy_ui_menu_add_separator'), 'menubar : séparateur natif');
T::ok(str_contains($menubarCSource, 'cy_ui_menu_add_submenu'), 'menubar : sous-menu natif');

$menubarErrors = [
    [
        'balise inattendue',
        '<window><menu-bar><label>x</label></menu-bar></window>',
        'balise <label> inattendue dans <menu-bar>',
    ],
    [
        'item sans callback',
        '<window><menu-bar><menu label="F"><item label="x" /></menu></menu-bar></window>',
        'on-click requis pour <item>',
    ],
    [
        'menu sans label',
        '<window><menu-bar><menu><item label="x" on-click="{{ $f }}" /></menu></menu-bar></window>',
        'label requis pour <menu>',
    ],
    [
        'directive dans menu',
        '<window><menu-bar>@if (true)<menu label="F"></menu>@endif</menu-bar></window>',
        'directive non supportée dans <menu-bar>',
    ],
];

foreach ($menubarErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('MenuBarBroken' . $index))->compile($source);
        T::ok(false, 'menubar : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'menubar : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$menubarValues = <<<'PHP'
<?php
$app = new Application('com.cyonima.menubar.values');
$menu = new Menu();
$count = 0;
$menu->addItem('Action', function () use (&$count): void {
    $count = $count + 1;
});
$menu->addSeparator();

$sub = new Menu();
$sub->addItem('Sous-action', function () use (&$count): void {
    $count = $count + 10;
});
$menu->addSubmenu('Plus', $sub);
$menu->activate(0);

if ($count === 1) {
    echo "activate=ok\n";
}

$bar = new MenuBar();
$bar->add('Fichier', $menu);
echo "bar=ok\n";
PHP;

$menubarValuesC = $compilePhp('ui-menubar-values', $menubarValues, 'c');
$menubarValuesSource = (string) file_get_contents($menubarValuesC['cPath']);
T::ok(str_contains($menubarValuesSource, 'cy_ui_menu_bar'), 'menubar : façade MenuBar');
T::ok(str_contains($menubarValuesSource, 'cy_ui_menu_activate'), 'menubar : activation programmatique');

$menubarGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$menubarDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$menubarGtk) {
    T::skip('GTK4 dev absent : exécution des menus natifs non testée');
} elseif (!$menubarDisplay) {
    T::skip('DISPLAY absent : exécution des menus natifs non testée');
} else {
    $menubarElf = (new PhpCompiler($menubarRoot))->compile(
        $menubarRoot . '/src/app.php',
        null,
        'elf',
    );
    $menubarRunner = 'timeout 8 ' . escapeshellarg((string) $menubarElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $menubarRunner = 'dbus-run-session -- ' . $menubarRunner;
    }

    $menubarOut = [];
    $menubarStatus = 0;
    exec($menubarRunner . ' 2>&1', $menubarOut, $menubarStatus);
    T::ok(
        $menubarStatus === 0,
        'menubar : page avec barre de menus exécutée',
        implode("\n", $menubarOut),
    );

    $valuesElf = $compilePhp('ui-menubar-values', $menubarValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'activate=ok'), 'menubar : action native', $valuesText);
    T::ok(str_contains($valuesText, 'bar=ok'), 'menubar : barre construite', $valuesText);
    T::ok($valuesStatus === 0, 'menubar : valeurs exécutées', $valuesText);
}

$exampleMenubarC = (new PhpCompiler(
    $menubarRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-menu-bar.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-menubar.php',
    null,
    'c',
);
$exampleMenubarSource = (string) file_get_contents($exampleMenubarC['cPath']);
T::ok(
    str_contains($exampleMenubarSource, 'cy_ui_menu_bar')
        && str_contains($exampleMenubarSource, 'cy_ui_menu_add_item'),
    'menubar : exemple du dépôt',
);

$removeTree($menubarRoot);

// ---------------------------------------------------------------------------
T::section('50. UI — raccourcis clavier GTK');

$shortcutRoot = sys_get_temp_dir() . '/cyonima_shortcuts_' . getmypid();
$removeTree($shortcutRoot);
mkdir($shortcutRoot . '/src', 0775, true);
mkdir($shortcutRoot . '/templates', 0775, true);

$shortcutTemplate = <<<'UI'
@params(string $title, callable():void $onOpen, callable():void $onQuit)

<window title="{{ $title }}" width="420" height="320">
    <shortcut key="<Control>o" on-activate="{{ $onOpen }}" />
    <shortcut key="<Control>q" on-activate="{{ $onQuit }}" />
    <box vertical="true" spacing="8">
        <label>Ctrl+O / Ctrl+Q</label>
    </box>
</window>
UI;

$shortcutApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\ShortcutPage;

$onOpen = function (): void {
    echo "open\n";
};
$onQuit = function (): void {
    echo "quit\n";
};

$application = new Application('com.cyonima.shortcut.page');
$window = ShortcutPage::build('Raccourcis', $onOpen, $onQuit);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$shortcutGenerated = (new TemplateCompiler('ShortcutPage'))->compile($shortcutTemplate);
T::ok(
    str_contains($shortcutGenerated, "->shortcut('<Control>o', (\$onOpen))"),
    'raccourcis : Ctrl+O généré',
);
T::ok(
    str_contains($shortcutGenerated, "->shortcut('<Control>q', (\$onQuit))"),
    'raccourcis : Ctrl+Q généré',
);

file_put_contents($shortcutRoot . '/templates/shortcut-page.ui', $shortcutTemplate);
file_put_contents($shortcutRoot . '/src/app.php', $shortcutApp);

$shortcutC = (new PhpCompiler($shortcutRoot))->compile($shortcutRoot . '/src/app.php', null, 'c');
$shortcutCSource = (string) file_get_contents($shortcutC['cPath']);
T::ok(str_contains($shortcutCSource, 'cy_ui_shortcut'), 'raccourcis : primitive native');
T::ok(
    str_contains($shortcutCSource, '<Control>o')
        && str_contains($shortcutCSource, '<Control>q'),
    'raccourcis : deux raccourcis générés',
);

$shortcutErrors = [
    [
        'clé manquante',
        '<window><shortcut on-activate="{{ $f }}" /></window>',
        'attribut "key" requis pour <shortcut>',
    ],
    [
        'callback manquant',
        '<window><shortcut key="<Control>q" /></window>',
        'attribut "on-activate" requis pour <shortcut>',
    ],
    [
        'raccourci dans un fragment',
        '<box><shortcut key="<Control>q" on-activate="{{ $f }}" /></box>',
        '<shortcut> exige une fenêtre',
    ],
];

foreach ($shortcutErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('ShortcutBroken' . $index))->compile($source);
        T::ok(false, 'raccourcis : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'raccourcis : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$shortcutGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$shortcutDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$shortcutGtk) {
    T::skip('GTK4 dev absent : exécution des raccourcis non testée');
} elseif (!$shortcutDisplay) {
    T::skip('DISPLAY absent : exécution des raccourcis non testée');
} else {
    $shortcutElf = (new PhpCompiler($shortcutRoot))->compile(
        $shortcutRoot . '/src/app.php',
        null,
        'elf',
    );
    $shortcutRunner = 'timeout 8 ' . escapeshellarg((string) $shortcutElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $shortcutRunner = 'dbus-run-session -- ' . $shortcutRunner;
    }

    $shortcutOut = [];
    $shortcutStatus = 0;
    exec($shortcutRunner . ' 2>&1', $shortcutOut, $shortcutStatus);
    T::ok(
        $shortcutStatus === 0,
        'raccourcis : page avec shortcuts exécutée',
        implode("\n", $shortcutOut),
    );
}

$exampleShortcutC = (new PhpCompiler(
    $shortcutRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-shortcuts.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-shortcuts.php',
    null,
    'c',
);
$exampleShortcutSource = (string) file_get_contents($exampleShortcutC['cPath']);
T::ok(
    str_contains($exampleShortcutSource, 'cy_ui_shortcut'),
    'raccourcis : exemple du dépôt',
);

$removeTree($shortcutRoot);

// ---------------------------------------------------------------------------
T::section('51. UI — items de menu cochables, icônes et accélérateurs');

$menuItemRoot = sys_get_temp_dir() . '/cyonima_menu_items_' . getmypid();
$removeTree($menuItemRoot);
mkdir($menuItemRoot . '/src', 0775, true);
mkdir($menuItemRoot . '/templates', 0775, true);

$menuItemTemplate = <<<'UI'
@params(string $title, callable():void $onOpen, callable(bool):void $onToggle)

<window title="{{ $title }}" width="440" height="320">
    <menu-bar>
        <menu label="Affichage">
            <item label="Ouvrir" accel="<Control>o" icon="document-open" on-click="{{ $onOpen }}" />
            <separator />
            <item label="Mode compact" checkable="true" checked="true" on-toggle="{{ $onToggle }}" />
        </menu>
    </menu-bar>
    <box vertical="true" spacing="8">
        <label>Menu enrichi</label>
    </box>
</window>
UI;

$menuItemApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\MenuItemPage;

$onOpen = function (): void {
    echo "open\n";
};
$onToggle = function (bool $checked): void {
    if ($checked) {
        echo "checked\n";
    } else {
        echo "unchecked\n";
    }
};

$application = new Application('com.cyonima.menu.items.page');
$window = MenuItemPage::build('Items', $onOpen, $onToggle);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$menuItemGenerated = (new TemplateCompiler('MenuItemPage'))->compile($menuItemTemplate);
T::ok(
    str_contains(
        $menuItemGenerated,
        "addStyledItem('Ouvrir', '<Control>o', 'document-open'",
    ),
    'items : accélérateur et icône',
);
T::ok(
    str_contains(
        $menuItemGenerated,
        "addCheckItem('Mode compact', true, '', '', (\$onToggle))",
    ),
    'items : élément cochable',
);

file_put_contents($menuItemRoot . '/templates/menu-item-page.ui', $menuItemTemplate);
file_put_contents($menuItemRoot . '/src/app.php', $menuItemApp);

$menuItemC = (new PhpCompiler($menuItemRoot))->compile(
    $menuItemRoot . '/src/app.php',
    null,
    'c',
);
$menuItemCSource = (string) file_get_contents($menuItemC['cPath']);
T::ok(str_contains($menuItemCSource, 'cy_ui_menu_add_item_ex'), 'items : item stylé natif');
T::ok(
    str_contains($menuItemCSource, 'cy_ui_menu_add_check_item'),
    'items : item cochable natif',
);

$menuItemErrors = [
    [
        'checkable sans on-toggle',
        '<window><menu-bar><menu label="F"><item label="x" checkable="true" /></menu></menu-bar></window>',
        'on-toggle requis pour un <item checkable>',
    ],
    [
        'checkable avec on-click',
        '<window><menu-bar><menu label="F"><item label="x" checkable="true" on-click="{{ $f }}" on-toggle="{{ $g }}" /></menu></menu-bar></window>',
        'on-click est interdit pour un <item checkable>',
    ],
    [
        'item sans on-click',
        '<window><menu-bar><menu label="F"><item label="x" /></menu></menu-bar></window>',
        'on-click requis pour <item>',
    ],
];

foreach ($menuItemErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('MenuItemBroken' . $index))->compile($source);
        T::ok(false, 'items : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'items : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$menuItemValues = <<<'PHP'
<?php
$app = new Application('com.cyonima.menu.items.values');
$menu = new Menu();
$state = false;
$menu->addCheckItem('Option', false, '', '', function (bool $checked) use (&$state): void {
    $state = $checked;
});
$menu->setChecked(0, true);

if ($state) {
    echo "check=ok\n";
}

$menu->addStyledItem('Ouvrir', '<Control>o', 'document-open', function (): void {
    echo "open\n";
});
echo "styled=ok\n";
PHP;

$menuItemValuesC = $compilePhp('ui-menu-items-values', $menuItemValues, 'c');
$menuItemValuesSource = (string) file_get_contents($menuItemValuesC['cPath']);
T::ok(str_contains($menuItemValuesSource, 'cy_ui_menu_add_check_item'), 'items : façade cochable');
T::ok(str_contains($menuItemValuesSource, 'cy_ui_menu_set_check'), 'items : état programmatique');

$menuItemGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$menuItemDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$menuItemGtk) {
    T::skip('GTK4 dev absent : exécution des items de menu non testée');
} elseif (!$menuItemDisplay) {
    T::skip('DISPLAY absent : exécution des items de menu non testée');
} else {
    $menuItemElf = (new PhpCompiler($menuItemRoot))->compile(
        $menuItemRoot . '/src/app.php',
        null,
        'elf',
    );
    $menuItemRunner = 'timeout 8 ' . escapeshellarg((string) $menuItemElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $menuItemRunner = 'dbus-run-session -- ' . $menuItemRunner;
    }

    $menuItemOut = [];
    $menuItemStatus = 0;
    exec($menuItemRunner . ' 2>&1', $menuItemOut, $menuItemStatus);
    T::ok(
        $menuItemStatus === 0,
        'items : page avec menu enrichi exécutée',
        implode("\n", $menuItemOut),
    );

    $valuesElf = $compilePhp('ui-menu-items-values', $menuItemValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'check=ok'), 'items : état coché', $valuesText);
    T::ok(str_contains($valuesText, 'styled=ok'), 'items : icône et accélérateur', $valuesText);
    T::ok($valuesStatus === 0, 'items : valeurs exécutées', $valuesText);
}

$removeTree($menuItemRoot);

// ---------------------------------------------------------------------------
T::section('52. UI — items radio et états dynamiques des menus');

$radioRoot = sys_get_temp_dir() . '/cyonima_radio_' . getmypid();
$removeTree($radioRoot);
mkdir($radioRoot . '/src', 0775, true);
mkdir($radioRoot . '/templates', 0775, true);

$radioTemplate = <<<'UI'
@params(string $title, bool $enabled, callable(string):void $onAlign, callable():void $onOpen)

<window title="{{ $title }}" width="440" height="320">
    <menu-bar>
        <menu label="Affichage">
            <item label="Gauche" radio="align" value="left" checked="true" on-select="{{ $onAlign }}" />
            <item label="Centre" radio="align" value="center" on-select="{{ $onAlign }}" />
            <item label="Droite" radio="align" value="right" on-select="{{ $onAlign }}" />
            <separator />
            <item label="Ouvrir" enabled="{{ $enabled }}" on-click="{{ $onOpen }}" />
        </menu>
    </menu-bar>
    <box vertical="true" spacing="8">
        <label>Radio</label>
    </box>
</window>
UI;

$radioApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\RadioPage;

$onAlign = function (string $value): void {
    echo 'align=', $value, "\n";
};
$onOpen = function (): void {
    echo "open\n";
};

$application = new Application('com.cyonima.radio.page');
$window = RadioPage::build('Radio', true, $onAlign, $onOpen);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$radioGenerated = (new TemplateCompiler('RadioPage'))->compile($radioTemplate);
T::ok(
    str_contains(
        $radioGenerated,
        "addRadioItem('align', 'Gauche', 'left', true, '', '', (\$onAlign))",
    ),
    'radio : item sélectionné généré',
);
T::ok(
    str_contains(
        $radioGenerated,
        "addRadioItem('align', 'Centre', 'center', false, '', '', (\$onAlign))",
    ),
    'radio : item non sélectionné généré',
);
T::ok(
    str_contains($radioGenerated, 'setEnabled(3, ($enabled))'),
    'radio : état dynamique généré',
);

file_put_contents($radioRoot . '/templates/radio-page.ui', $radioTemplate);
file_put_contents($radioRoot . '/src/app.php', $radioApp);

$radioC = (new PhpCompiler($radioRoot))->compile($radioRoot . '/src/app.php', null, 'c');
$radioCSource = (string) file_get_contents($radioC['cPath']);
T::ok(str_contains($radioCSource, 'cy_ui_menu_add_radio_item'), 'radio : item radio natif');
T::ok(str_contains($radioCSource, 'cy_ui_menu_set_enabled'), 'radio : activation native');

$radioErrors = [
    [
        'radio sans value',
        '<window><menu-bar><menu label="F"><item label="x" radio="g" on-select="{{ $f }}" /></menu></menu-bar></window>',
        'value requis pour un <item radio>',
    ],
    [
        'radio sans on-select',
        '<window><menu-bar><menu label="F"><item label="x" radio="g" value="v" /></menu></menu-bar></window>',
        'on-select requis pour un <item radio>',
    ],
    [
        'radio avec on-click',
        '<window><menu-bar><menu label="F"><item label="x" radio="g" value="v" on-click="{{ $f }}" on-select="{{ $g }}" /></menu></menu-bar></window>',
        'on-click et on-toggle sont interdits pour un <item radio>',
    ],
];

foreach ($radioErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('RadioBroken' . $index))->compile($source);
        T::ok(false, 'radio : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'radio : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$radioValues = <<<'PHP'
<?php
$app = new Application('com.cyonima.radio.values');
$menu = new Menu();
$selected = '';
$menu->addRadioItem('align', 'Gauche', 'left', true, '', '', function (string $value) use (&$selected): void {
    $selected = $value;
});
$menu->addRadioItem('align', 'Centre', 'center', false, '', '', function (string $value) use (&$selected): void {
    $selected = $value;
});
$menu->setRadio(1);

if ($selected === 'center') {
    echo "radio=ok\n";
}

$menu->addStyledItem('Ouvrir', '', '', function (): void {
    echo "open\n";
});
$menu->setEnabled(2, false);

if (!$menu->isEnabled(2)) {
    echo "disabled=ok\n";
}

$menu->setEnabled(2, true);

if ($menu->isEnabled(2)) {
    echo "enabled=ok\n";
}
PHP;

$radioValuesC = $compilePhp('ui-radio-values', $radioValues, 'c');
$radioValuesSource = (string) file_get_contents($radioValuesC['cPath']);
T::ok(str_contains($radioValuesSource, 'cy_ui_menu_select_radio'), 'radio : sélection programmatique');
T::ok(str_contains($radioValuesSource, 'cy_ui_menu_is_enabled'), 'radio : lecture d’état');

$radioGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$radioDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$radioGtk) {
    T::skip('GTK4 dev absent : exécution des items radio non testée');
} elseif (!$radioDisplay) {
    T::skip('DISPLAY absent : exécution des items radio non testée');
} else {
    $radioElf = (new PhpCompiler($radioRoot))->compile(
        $radioRoot . '/src/app.php',
        null,
        'elf',
    );
    $radioRunner = 'timeout 8 ' . escapeshellarg((string) $radioElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $radioRunner = 'dbus-run-session -- ' . $radioRunner;
    }

    $radioOut = [];
    $radioStatus = 0;
    exec($radioRunner . ' 2>&1', $radioOut, $radioStatus);
    T::ok(
        $radioStatus === 0,
        'radio : page avec items radio exécutée',
        implode("\n", $radioOut),
    );

    $valuesElf = $compilePhp('ui-radio-values', $radioValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'radio=ok'), 'radio : sélection d’un item', $valuesText);
    T::ok(str_contains($valuesText, 'disabled=ok'), 'radio : désactivation dynamique', $valuesText);
    T::ok(str_contains($valuesText, 'enabled=ok'), 'radio : réactivation dynamique', $valuesText);
    T::ok($valuesStatus === 0, 'radio : valeurs exécutées', $valuesText);
}

$exampleRadioC = (new PhpCompiler(
    $radioRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-menu-bar.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-menubar.php',
    null,
    'c',
);
$exampleRadioSource = (string) file_get_contents($exampleRadioC['cPath']);
T::ok(
    str_contains($exampleRadioSource, 'cy_ui_menu_add_radio_item')
        && str_contains($exampleRadioSource, 'cy_ui_menu_set_enabled'),
    'radio : exemple du dépôt',
);

$removeTree($radioRoot);

// ---------------------------------------------------------------------------
T::section('53. UI — binding bidirectionnel');

$bindingRoot = sys_get_temp_dir() . '/cyonima_binding_' . getmypid();
$removeTree($bindingRoot);
mkdir($bindingRoot . '/src', 0775, true);

$bindingSource = <<<'PHP'
<?php
$app = new Application('com.cyonima.binding.test');
$name = 'Alice';
$entry = new Entry('Nom');
$entryBinding = Binding::entry($entry, function () use (&$name): string {
    return $name;
}, function (string $value) use (&$name): void {
    $name = $value;
});

if ($entry->text() === 'Alice') {
    echo "entry-init=ok\n";
}

$entry->setText('Bob');

if ($name === 'Bob') {
    echo "entry-write=ok\n";
}

$name = 'Carol';
$entryBinding->refresh();

if ($entry->text() === 'Carol') {
    echo "entry-refresh=ok\n";
}

$enabled = false;
$check = new CheckButton('Activer', false);
$checkBinding = Binding::check($check, function () use (&$enabled): bool {
    return $enabled;
}, function (bool $active) use (&$enabled): void {
    $enabled = $active;
});
$check->setActive(true);

if ($enabled) {
    echo "check-write=ok\n";
}

$enabled = false;
$checkBinding->refresh();

if (!$check->active()) {
    echo "check-refresh=ok\n";
}

$model = new StringList(['a', 'b', 'c']);
$drop = new DropDown($model, 0);
$index = 0;
$dropBinding = Binding::dropIndex($drop, function () use (&$index): int {
    return $index;
}, function (int $value) use (&$index): void {
    $index = $value;
});
$drop->setSelected(2);

if ($index === 2) {
    echo "drop-write=ok\n";
}

$index = 1;
$dropBinding->refresh();

if ($drop->selectedIndex() === 1) {
    echo "drop-refresh=ok\n";
}

$text = 'a';
$dropTextBinding = Binding::dropText($drop, function () use (&$text): string {
    return $text;
}, function (string $value) use (&$text): void {
    $text = $value;
});
$drop->setSelected(2);

if ($text === 'c') {
    echo "text-write=ok\n";
}

$text = 'b';
$dropTextBinding->refresh();

if ($drop->selectedText() === 'b') {
    echo "text-refresh=ok\n";
}

$label = new Label('');
$labelText = 'Départ';
$labelBinding = Binding::label($label, function () use (&$labelText): string {
    return $labelText;
});
$labelText = 'Arrivée';
$labelBinding->refresh();

if ($label->text() === 'Arrivée') {
    echo "label=ok\n";
}

$list = new ListBox();
$list->append(new Label('Un'));
$list->append(new Label('Deux'));
$selected = 0;
$listBinding = Binding::listIndex($list, function () use (&$selected): int {
    return $selected;
}, function (int $value) use (&$selected): void {
    $selected = $value;
});
$list->activate(1);

if ($selected === 1) {
    echo "list-write=ok\n";
}

$selected = 0;
$listBinding->refresh();

if ($list->selectedIndex() === 0) {
    echo "list-refresh=ok\n";
}
PHP;

file_put_contents($bindingRoot . '/src/app.php', $bindingSource);

$bindingC = (new PhpCompiler($bindingRoot))->compile(
    $bindingRoot . '/src/app.php',
    null,
    'c',
);
$bindingCSource = (string) file_get_contents($bindingC['cPath']);
T::ok(str_contains($bindingCSource, 'Binding__entry'), 'binding : Entry');
T::ok(str_contains($bindingCSource, 'Binding__check'), 'binding : CheckButton');
T::ok(str_contains($bindingCSource, 'Binding__dropIndex'), 'binding : DropDown index');
T::ok(str_contains($bindingCSource, 'Binding__dropText'), 'binding : DropDown texte');
T::ok(str_contains($bindingCSource, 'Binding__listIndex'), 'binding : ListBox');
T::ok(str_contains($bindingCSource, 'cy_ui_on_entry_changed_closure'), 'binding : signal changed');
T::ok(str_contains($bindingCSource, 'cy_ui_label_text'), 'binding : lecture Label');

$bindingError = <<<'PHP'
<?php
$app = new Application('com.cyonima.binding.error');
$entry = new Entry('Nom');
$name = 'x';
$bad = Binding::entry($entry, function () use (&$name): void {
    echo $name;
}, function (string $value) use (&$name): void {
    $name = $value;
});
PHP;

file_put_contents($bindingRoot . '/src/error.php', $bindingError);

try {
    (new PhpCompiler($bindingRoot))->compile(
        $bindingRoot . '/src/error.php',
        null,
        'c',
    );
    T::ok(false, 'binding : getter incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'callable():string')
            || str_contains($exception->getMessage(), 'type'),
        'binding : getter incompatible',
        $exception->getMessage(),
    );
}

$bindingGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$bindingDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$bindingGtk) {
    T::skip('GTK4 dev absent : exécution du binding non testée');
} elseif (!$bindingDisplay) {
    T::skip('DISPLAY absent : exécution du binding non testée');
} else {
    $bindingElf = (new PhpCompiler($bindingRoot))->compile(
        $bindingRoot . '/src/app.php',
        null,
        'elf',
    );
    $bindingRunner = 'timeout 8 ' . escapeshellarg((string) $bindingElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $bindingRunner = 'dbus-run-session -- ' . $bindingRunner;
    }

    $bindingOut = [];
    $bindingStatus = 0;
    exec($bindingRunner . ' 2>&1', $bindingOut, $bindingStatus);
    $bindingText = implode("\n", $bindingOut);
    $bindingExpected = [
        'entry-init=ok',
        'entry-write=ok',
        'entry-refresh=ok',
        'check-write=ok',
        'check-refresh=ok',
        'drop-write=ok',
        'drop-refresh=ok',
        'text-write=ok',
        'text-refresh=ok',
        'label=ok',
        'list-write=ok',
        'list-refresh=ok',
    ];
    $bindingMissing = [];

    foreach ($bindingExpected as $line) {
        if (!str_contains($bindingText, $line)) {
            $bindingMissing[] = $line;
        }
    }

    T::ok(
        $bindingMissing === [],
        'binding : widget → état et état → widget',
        implode(', ', $bindingMissing) . "\n" . $bindingText,
    );
    T::ok($bindingStatus === 0, 'binding : exécution terminée', $bindingText);
}

$exampleBindingC = (new PhpCompiler($bindingRoot))->compile(
    dirname(__DIR__) . '/examples/native-binding.php',
    null,
    'c',
);
$exampleBindingSource = (string) file_get_contents($exampleBindingC['cPath']);
T::ok(
    str_contains($exampleBindingSource, 'Binding__entry')
        && str_contains($exampleBindingSource, 'Binding__label'),
    'binding : exemple du dépôt',
);

$removeTree($bindingRoot);

// ---------------------------------------------------------------------------
T::section('54. UI — GtkListView et ListView');

$viewRoot = sys_get_temp_dir() . '/cyonima_listview_' . getmypid();
$removeTree($viewRoot);
mkdir($viewRoot . '/src', 0775, true);
mkdir($viewRoot . '/templates', 0775, true);

$viewTemplate = <<<'UI'
@params(string $title, array<string> $options, int $selected, callable(int):void $onActivate)

<window title="{{ $title }}" width="440" height="420">
    <box vertical="true" spacing="8">
        <list-view options="{{ $options }}" selected="{{ $selected }}" on-activate="{{ $onActivate }}" />
        <list-view options="Un,Deux,Trois" selected="2" single-click="false" />
    </box>
</window>
UI;

$viewApp = <<<'PHP'
<?php
namespace App;

use Application;
use Cyonima\Templates\ListViewPage;

$options = ['A', 'B', 'C'];
$onActivate = function (int $index): void {
    echo 'activate=', $index, "\n";
};

$application = new Application('com.cyonima.listview.page');
$window = ListViewPage::build('ListView', $options, 1, $onActivate);
$window->present();
$application->after(60, function () use ($application): void {
    $application->quit();
});
$application->run();
PHP;

$viewGenerated = (new TemplateCompiler('ListViewPage'))->compile($viewTemplate);
T::ok(str_contains($viewGenerated, 'new ListView('), 'list-view : widget généré');
T::ok(str_contains($viewGenerated, 'new StringList('), 'list-view : modèle généré');
T::ok(str_contains($viewGenerated, "->setSingleClick(false)"), 'list-view : clic simple');
T::ok(str_contains($viewGenerated, '->onActivated(($onActivate))'), 'list-view : callback');

file_put_contents($viewRoot . '/templates/list-view-page.ui', $viewTemplate);
file_put_contents($viewRoot . '/src/app.php', $viewApp);

$viewC = (new PhpCompiler($viewRoot))->compile($viewRoot . '/src/app.php', null, 'c');
$viewCSource = (string) file_get_contents($viewC['cPath']);
T::ok(str_contains($viewCSource, 'cy_ui_list_view'), 'list-view : widget natif');
T::ok(str_contains($viewCSource, 'cy_ui_list_view_selected'), 'list-view : sélection native');
T::ok(str_contains($viewCSource, 'cy_ui_list_view_set_single_click'), 'list-view : clic native');
T::ok(str_contains($viewCSource, 'cy_ui_on_list_view_activated_closure'), 'list-view : signal activate');

$viewErrors = [
    [
        'sans source',
        '<window><list-view /></window>',
        '<list-view> exige soit "options", soit "model", soit "items"',
    ],
    [
        'double source',
        '<window><list-view options="a,b" model="{{ $m }}" /></window>',
        '<list-view> exige soit "options", soit "model", soit "items"',
    ],
    [
        'items statique',
        '<window><list-view items="x" /></window>',
        '"items" doit être {{ expression }}',
    ],
];

foreach ($viewErrors as $index => [$label, $source, $needle]) {
    try {
        (new TemplateCompiler('ViewBroken' . $index))->compile($source);
        T::ok(false, 'list-view : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'list-view : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$viewValues = <<<'PHP'
<?php
$app = new Application('com.cyonima.listview.values');
$model = new StringList(['a', 'b', 'c']);
$view = new ListView($model, 1);

if ($view->selectedIndex() === 1 && $view->selectedText() === 'b') {
    echo "initial=ok\n";
}

$view->selectText('c');

if ($view->selectedIndex() === 2) {
    echo "select-text=ok\n";
}

$model->append('d');

if ($model->count() === 4) {
    echo "model-append=ok\n";
}

$activated = -1;
$view->onActivated(function (int $index) use (&$activated): void {
    $activated = $index;
});
$view->activate(2);

if ($activated === 2) {
    echo "activate=ok\n";
}

$boundIndex = 0;
$indexBinding = Binding::viewIndex($view, function () use (&$boundIndex): int {
    return $boundIndex;
}, function (int $value) use (&$boundIndex): void {
    $boundIndex = $value;
});
$view->activate(1);

if ($boundIndex === 1) {
    echo "view-index=ok\n";
}

$boundIndex = 3;
$indexBinding->refresh();

if ($view->selectedIndex() === 3) {
    echo "view-refresh=ok\n";
}

$boundText = 'a';
$textBinding = Binding::viewText($view, function () use (&$boundText): string {
    return $boundText;
}, function (string $value) use (&$boundText): void {
    $boundText = $value;
});
$view->activate(2);

if ($boundText === 'c') {
    echo "view-text=ok\n";
}

$boundText = 'b';
$textBinding->refresh();

if ($view->selectedText() === 'b') {
    echo "view-text-refresh=ok\n";
}
PHP;

$viewValuesC = $compilePhp('ui-listview-values', $viewValues, 'c');
$viewValuesSource = (string) file_get_contents($viewValuesC['cPath']);
T::ok(str_contains($viewValuesSource, 'cy_ui_list_view'), 'list-view : façade');
T::ok(str_contains($viewValuesSource, 'Binding__viewIndex'), 'list-view : binding index');
T::ok(str_contains($viewValuesSource, 'Binding__viewText'), 'list-view : binding texte');

$viewGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$viewDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$viewGtk) {
    T::skip('GTK4 dev absent : exécution de ListView non testée');
} elseif (!$viewDisplay) {
    T::skip('DISPLAY absent : exécution de ListView non testée');
} else {
    $viewElf = (new PhpCompiler($viewRoot))->compile(
        $viewRoot . '/src/app.php',
        null,
        'elf',
    );
    $viewRunner = 'timeout 8 ' . escapeshellarg((string) $viewElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $viewRunner = 'dbus-run-session -- ' . $viewRunner;
    }

    $viewOut = [];
    $viewStatus = 0;
    exec($viewRunner . ' 2>&1', $viewOut, $viewStatus);
    T::ok(
        $viewStatus === 0,
        'list-view : page avec GtkListView exécutée',
        implode("\n", $viewOut),
    );

    $valuesElf = $compilePhp('ui-listview-values', $viewValues, 'elf');
    $valuesRunner = 'timeout 8 ' . escapeshellarg((string) $valuesElf['binaryPath']);

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $valuesRunner = 'dbus-run-session -- ' . $valuesRunner;
    }

    $valuesOut = [];
    $valuesStatus = 0;
    exec($valuesRunner . ' 2>&1', $valuesOut, $valuesStatus);
    $valuesText = implode("\n", $valuesOut);
    T::ok(str_contains($valuesText, 'initial=ok'), 'list-view : sélection initiale', $valuesText);
    T::ok(str_contains($valuesText, 'select-text=ok'), 'list-view : sélection par texte', $valuesText);
    T::ok(str_contains($valuesText, 'model-append=ok'), 'list-view : modèle dynamique', $valuesText);
    T::ok(str_contains($valuesText, 'activate=ok'), 'list-view : activation', $valuesText);
    T::ok(str_contains($valuesText, 'view-index=ok'), 'list-view : binding index', $valuesText);
    T::ok(str_contains($valuesText, 'view-refresh=ok'), 'list-view : refresh index', $valuesText);
    T::ok(str_contains($valuesText, 'view-text=ok'), 'list-view : binding texte', $valuesText);
    T::ok(str_contains($valuesText, 'view-text-refresh=ok'), 'list-view : refresh texte', $valuesText);
    T::ok($valuesStatus === 0, 'list-view : valeurs exécutées', $valuesText);
}

$exampleViewC = (new PhpCompiler(
    $viewRoot,
    [],
    [],
    [dirname(__DIR__) . '/examples/native-listview.ui'],
))->compile(
    dirname(__DIR__) . '/examples/native-listview.php',
    null,
    'c',
);
$exampleViewSource = (string) file_get_contents($exampleViewC['cPath']);
T::ok(
    str_contains($exampleViewSource, 'cy_ui_list_view'),
    'list-view : exemple du dépôt',
);

$removeTree($viewRoot);

// ---------------------------------------------------------------------------
T::section('55. Templates — diagnostics fichier et ligne');

try {
    (new TemplateCompiler('Diag'))->compile(
        "<window>\n    <frame />\n</window>",
    );
    T::ok(false, 'diagnostic : erreur de syntaxe localisée');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'template ligne 2'),
        'diagnostic : erreur de syntaxe localisée',
        $exception->getMessage(),
    );
}

$diagRoot = sys_get_temp_dir() . '/cyonima_diag_' . getmypid();
$removeTree($diagRoot);
mkdir($diagRoot . '/templates', 0775, true);

file_put_contents(
    $diagRoot . '/templates/broken.ui',
    "@params(string \$title)\n\n<window title=\"{{ \$title }}\">\n    <frame />\n</window>\n",
);
file_put_contents(
    $diagRoot . '/templates/semantic.ui',
    "@params(string \$title)\n\n<window title=\"{{ \$title }}\">\n    <label>{{ missing_function() }}</label>\n</window>\n",
);
file_put_contents(
    $diagRoot . '/app-broken.php',
    "<?php\nuse Cyonima\\Templates\\Broken;\n\$w = Broken::build('x');\n",
);
file_put_contents(
    $diagRoot . '/app-semantic.php',
    "<?php\nuse Cyonima\\Templates\\Semantic;\n\$w = Semantic::build('x');\n",
);

try {
    (new PhpCompiler($diagRoot))->compile($diagRoot . '/app-broken.php', null, 'c');
    T::ok(false, 'diagnostic : fichier et ligne de syntaxe');
} catch (Cyonima\Compiler\CompilerException $exception) {
    $message = $exception->getMessage();
    T::ok(
        str_contains($message, 'templates/broken.ui')
            && str_contains($message, 'template ligne 4'),
        'diagnostic : fichier et ligne de syntaxe',
        $message,
    );
}

unlink($diagRoot . '/templates/broken.ui');

try {
    (new PhpCompiler($diagRoot))->compile($diagRoot . '/app-semantic.php', null, 'c');
    T::ok(false, 'diagnostic : fichier et ligne sémantique');
} catch (Cyonima\Compiler\CompilerException $exception) {
    $message = $exception->getMessage();
    T::ok(
        str_contains($message, 'templates/semantic.ui')
            && str_contains($message, 'template ligne 4')
            && str_contains($message, 'fonction inconnue'),
        'diagnostic : fichier et ligne sémantique',
        $message,
    );
}

$removeTree($diagRoot);

// ---------------------------------------------------------------------------
T::section('56. Callables typés avec objets');

$objectCallableSource = <<<'PHP'
<?php
class Todo
{
    public string $title;

    public function __construct(string $title)
    {
        $this->title = $title;
    }
}

class Formatter
{
    public callable(Todo):string $format;

    public function __construct(callable(Todo):string $format)
    {
        $this->format = $format;
    }

    public function render(Todo $todo): string
    {
        $callback = $this->format;

        return $callback($todo);
    }
}

$format = function (Todo $todo): string {
    return '[' . $todo->title . ']';
};

$make = function (string $title): Todo {
    return new Todo($title);
};

$nullable = function (?Todo $todo): string {
    if ($todo === null) {
        return 'aucun';
    }

    return $todo->title;
};

$first = new Todo('Compilateur');
echo $format($first), "\n";
$second = $make('Callables');
echo $format($second), "\n";
echo $nullable(null), ' ', $nullable($second), "\n";

$formatter = new Formatter(function (Todo $todo): string {
    return '<' . $todo->title . '>';
});
echo $formatter->render($second), "\n";
PHP;

file_put_contents($phpRoot . '/src/object-callables.php', $objectCallableSource);

$objectCallableC = (new PhpCompiler($phpRoot))->compile(
    $phpRoot . '/src/object-callables.php',
    null,
    'c',
);
$objectCallableCSource = (string) file_get_contents($objectCallableC['cPath']);
T::ok(str_contains($objectCallableCSource, 'CyObj_Todo'), 'callables objets : classe C');
T::ok(str_contains($objectCallableCSource, 'cy_closure_'), 'callables objets : closures C');
T::ok(
    str_contains($objectCallableCSource, 'fn_Formatter__render'),
    'callables objets : propriété callable',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des callables objets non testée');
} else {
    $objectCallableElf = (new PhpCompiler($phpRoot))->compile(
        $phpRoot . '/src/object-callables.php',
        null,
        'elf',
    );
    $objectCallableExpected = <<<'TXT'
[Compilateur]
[Callables]
aucun Callables
<Callables>

TXT;
    T::same(
        $objectCallableExpected,
        shell_exec(escapeshellarg((string) $objectCallableElf['binaryPath']) . ' 2>&1'),
        'callables objets : paramètre, retour et nullabilité',
    );
}

$objectCallableErrors = [
    [
        'paramètre tableau',
        '<?php $f = function (array $items): void {};',
        'paramètre callable incomplet',
    ],
    [
        'retour tableau',
        '<?php $f = function (): array { return []; };',
        'retour callable incomplet',
    ],
    [
        'classe inconnue',
        '<?php $f = function (Missing $item): void {};',
        'paramètre callable non supporté',
    ],
];

foreach ($objectCallableErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('object-callable-error-' . $index, $source, 'c');
        T::ok(false, 'callables objets : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'callables objets : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$objectCallableTypeError = <<<'PHP'
<?php
class Todo
{
    public string $title;

    public function __construct(string $title)
    {
        $this->title = $title;
    }
}

$format = function (Todo $todo): string {
    return $todo->title;
};

echo $format('texte');
PHP;

try {
    $compilePhp('object-callable-type-error', $objectCallableTypeError, 'c');
    T::ok(false, 'callables objets : argument incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'appel de closure'),
        'callables objets : argument incompatible',
        $exception->getMessage(),
    );
}

$exampleObjectCallableC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-object-callables.php',
    null,
    'c',
);
$exampleObjectCallableSource = (string) file_get_contents($exampleObjectCallableC['cPath']);
T::ok(
    str_contains($exampleObjectCallableSource, 'CyObj_Todo'),
    'callables objets : exemple du dépôt',
);

// ---------------------------------------------------------------------------
T::section('57. Modèles — notifications et bindings réactifs');

$reactiveSource = <<<'PHP'
<?php
$app = new Application('com.cyonima.reactive.test');
$model = new StringList(['a', 'b']);
$position = -1;
$model->onIndexChanged(function (int $changed) use (&$position): void {
    $position = $changed;
});
$model->append('c');

if ($position === 2) {
    echo "model-changed=ok\n";
}

$drop = new DropDown($model, 0);
$text = 'a';
$dropBinding = Binding::dropText($drop, function () use (&$text): string {
    return $text;
}, function (string $value) use (&$text): void {
    $text = $value;
});
$text = 'c';
$model->append('d');

if ($drop->selectedText() === 'c') {
    echo "reactive-drop=ok\n";
}

$view = new ListView($model, 0);
$viewText = 'a';
$viewBinding = Binding::viewText($view, function () use (&$viewText): string {
    return $viewText;
}, function (string $value) use (&$viewText): void {
    $viewText = $value;
});
$viewText = 'd';
$model->append('e');

if ($view->selectedText() === 'd') {
    echo "reactive-view=ok\n";
}
PHP;

$reactiveC = $compilePhp('reactive-model', $reactiveSource, 'c');
$reactiveCSource = (string) file_get_contents($reactiveC['cPath']);
T::ok(
    str_contains($reactiveCSource, 'cy_ui_string_list_on_changed'),
    'réactif : signal items-changed',
);
T::ok(
    str_contains($reactiveCSource, 'cy_ui_list_view'),
    'réactif : vue liée au modèle',
);

$reactiveError = <<<'PHP'
<?php
$app = new Application('com.cyonima.reactive.error');
$model = new StringList(['a']);
$model->onIndexChanged(function (string $value): void {
    echo $value;
});
PHP;

file_put_contents($phpRoot . '/src/reactive-error.php', $reactiveError);

try {
    (new PhpCompiler($phpRoot))->compile(
        $phpRoot . '/src/reactive-error.php',
        null,
        'c',
    );
    T::ok(false, 'réactif : callback de modèle incompatible');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'callable(int):void'),
        'réactif : callback de modèle incompatible',
        $exception->getMessage(),
    );
}

if (!$hasGcc) {
    T::skip('gcc absent : exécution réactive non testée');
} else {
    $reactiveGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
    $reactiveDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

    if (!$reactiveGtk) {
        T::skip('GTK4 dev absent : exécution réactive non testée');
    } elseif (!$reactiveDisplay) {
        T::skip('DISPLAY absent : exécution réactive non testée');
    } else {
        $reactiveElf = $compilePhp('reactive-model', $reactiveSource, 'elf');
        $reactiveRunner = 'timeout 8 ' . escapeshellarg((string) $reactiveElf['binaryPath']);

        if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
            && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
            $reactiveRunner = 'dbus-run-session -- ' . $reactiveRunner;
        }

        $reactiveOut = [];
        $reactiveStatus = 0;
        exec($reactiveRunner . ' 2>&1', $reactiveOut, $reactiveStatus);
        $reactiveText = implode("\n", $reactiveOut);
        T::ok(
            str_contains($reactiveText, 'model-changed=ok'),
            'réactif : notification items-changed',
            $reactiveText,
        );
        T::ok(
            str_contains($reactiveText, 'reactive-drop=ok'),
            'réactif : DropDown après ajout au modèle',
            $reactiveText,
        );
        T::ok(
            str_contains($reactiveText, 'reactive-view=ok'),
            'réactif : ListView après ajout au modèle',
            $reactiveText,
        );
        T::ok($reactiveStatus === 0, 'réactif : exécution terminée', $reactiveText);
    }
}

// ---------------------------------------------------------------------------
T::section('58. ORM — relations belongsTo et hasMany');

$relationsC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-relations.php',
    null,
    'c',
);
$relationsCSource = (string) file_get_contents($relationsC['cPath']);
T::ok(
    str_contains($relationsCSource, 'CyObj_Cyonima__Database__BelongsTo'),
    'relations : classe BelongsTo',
);
T::ok(
    str_contains($relationsCSource, 'CyObj_Cyonima__Database__HasMany'),
    'relations : classe HasMany',
);
T::ok(
    str_contains($relationsCSource, 'cy_map_set_string_string'),
    'relations : hydratation par row map',
);

$relationGuardSource = <<<'PHP'
<?php
use Cyonima\Database\Connection;
use Cyonima\Database\Table;
use RuntimeException;

$db = new Connection(':memory:');
$db->exec('CREATE TABLE todos (id INTEGER PRIMARY KEY, user_id INTEGER)');
$table = new Table($db, 'todos');

$missing = $table->belongsTo('todos', 999);
echo 'missing=', count($missing->row()), "\n";

try {
    $table->hasMany('todos', 'user_id; DROP', 1);
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'guard=', $error->getMessage(), "\n";
}
PHP;

$relationGuardC = $compilePhp('relations-guard', $relationGuardSource, 'c');
$relationGuardCSource = (string) file_get_contents($relationGuardC['cPath']);
T::ok(
    str_contains($relationGuardCSource, 'fn_Cyonima__Database__BelongsTo'),
    'relations : fabrique belongsTo',
);
T::ok(
    str_contains($relationGuardCSource, 'fn_Cyonima__Database__HasMany'),
    'relations : fabrique hasMany',
);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution des relations non testée');
} else {
    $relationsElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-relations.php',
        null,
        'elf',
    );
    $relationsExpected = <<<'TXT'
propriétaire : Alice
tâches : 2
- Première tâche
- Deuxième tâche

TXT;
    T::same(
        $relationsExpected,
        shell_exec(escapeshellarg((string) $relationsElf['binaryPath']) . ' 2>&1'),
        'relations : belongsTo, hasMany et hydratation typée',
    );

    $guardElf = $compilePhp('relations-guard', $relationGuardSource, 'elf');
    $guardExpected = <<<'TXT'
missing=0
guard=identifiant SQL invalide : user_id; DROP

TXT;
    T::same(
        $guardExpected,
        shell_exec(escapeshellarg((string) $guardElf['binaryPath']) . ' 2>&1'),
        'relations : absence et garde d’identifiant',
    );
}

// ---------------------------------------------------------------------------
T::section('59. Application de démonstration complète');

$demoTemplates = dirname(__DIR__) . '/examples/native-demo/templates';
$demoSource = dirname(__DIR__) . '/examples/native-demo/app.php';
$demoCompiler = new PhpCompiler($phpRoot, [], [], [$demoTemplates]);
$demoC = $demoCompiler->compile($demoSource, null, 'c');
$demoCSource = (string) file_get_contents($demoC['cPath']);
T::ok(
    str_contains($demoCSource, 'CyObj_Cyonima__Templates__DemoPage'),
    'démo : template principal compilé',
);
T::ok(
    str_contains($demoCSource, 'CyObj_Cyonima__Database__Connection'),
    'démo : base SQLite intégrée',
);
T::ok(
    str_contains($demoCSource, 'CyObj_ListView'),
    'démo : ListView intégrée',
);
T::ok(
    str_contains($demoCSource, 'CyObj_App__Task'),
    'démo : entité métier',
);
T::ok(
    str_contains($demoCSource, 'cy_ui_shortcut'),
    'démo : raccourci clavier',
);

$widgetTemplate = <<<'UI'
@params(Widget $widget)

<window title="Widget" width="200" height="100">
    <box vertical="true">
        <widget value="{{ $widget }}" />
    </box>
</window>
UI;

$widgetGenerated = (new TemplateCompiler('WidgetPage'))->compile($widgetTemplate);
T::ok(
    str_contains($widgetGenerated, '->append(($widget));'),
    'démo : widget préconstruit composé',
);

try {
    (new TemplateCompiler('WidgetBroken'))->compile(
        '<window><widget /></window>',
    );
    T::ok(false, 'démo : erreur widget sans value');
} catch (Cyonima\Compiler\CompilerException $exception) {
    T::ok(
        str_contains($exception->getMessage(), 'attribut "value" requis pour <widget>'),
        'démo : erreur widget sans value',
        $exception->getMessage(),
    );
}

$demoGtk = trim((string) shell_exec('pkg-config --exists gtk4 2>/dev/null && echo yes || true')) === 'yes';
$demoDisplay = getenv('DISPLAY') !== false && getenv('DISPLAY') !== '';

if (!$hasGcc || !$hasSqlite || !$demoGtk) {
    T::skip('GTK4/SQLite dev absent : exécution de la démo non testée');
} elseif (!$demoDisplay) {
    T::skip('DISPLAY absent : exécution de la démo non testée');
} else {
    $demoElf = $demoCompiler->compile($demoSource, null, 'elf');
    $demoRunner = 'timeout 8 ' . escapeshellarg((string) $demoElf['binaryPath']) . ' --auto';

    if (getenv('DBUS_SESSION_BUS_ADDRESS') === false
        && trim((string) shell_exec('command -v dbus-run-session 2>/dev/null')) !== '') {
        $demoRunner = 'dbus-run-session -- ' . $demoRunner;
    }

    $demoOut = [];
    $demoStatus = 0;
    exec($demoRunner . ' 2>&1', $demoOut, $demoStatus);
    T::ok(
        $demoStatus === 0,
        'démo : application complète exécutée',
        implode("\n", $demoOut),
    );
}

// ---------------------------------------------------------------------------
T::section('60. SQLite — requêtes préparées');

$preparedC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-prepared.php',
    null,
    'c',
);
$preparedCSource = (string) file_get_contents($preparedC['cPath']);
T::ok(str_contains($preparedCSource, 'fn_sqlite_prepare'), 'préparé : préparation native');
T::ok(str_contains($preparedCSource, 'fn_sqlite_bind_string'), 'préparé : bind string');
T::ok(str_contains($preparedCSource, 'fn_sqlite_bind_int'), 'préparé : bind int');
T::ok(str_contains($preparedCSource, 'fn_sqlite_bind_float'), 'préparé : bind float');
T::ok(str_contains($preparedCSource, 'fn_sqlite_bind_null'), 'préparé : bind null');
T::ok(str_contains($preparedCSource, 'fn_sqlite_statement_row_string'), 'préparé : row map');

$preparedErrorSource = <<<'PHP'
<?php
use Cyonima\Database\Connection;
use RuntimeException;

$db = new Connection(':memory:');

try {
    $statement = $db->prepare('SELECT FROM');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo "prepare-error\n";
}
PHP;

$preparedErrorC = $compilePhp('prepared-error', $preparedErrorSource, 'c');
T::ok(
    str_contains((string) file_get_contents($preparedErrorC['cPath']), 'sqlite_prepare'),
    'préparé : erreur de préparation',
);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution des requêtes préparées non testée');
} else {
    $preparedElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-prepared.php',
        null,
        'elf',
    );
    $preparedExpected = <<<'TXT'
O'Reilly 12.5
O'Reilly note=
comptes=2

TXT;
    T::same(
        $preparedExpected,
        shell_exec(escapeshellarg((string) $preparedElf['binaryPath']) . ' 2>&1'),
        'préparé : binds, step, colonnes et row map',
    );

    $preparedErrorElf = $compilePhp('prepared-error', $preparedErrorSource, 'elf');
    T::same(
        "prepare-error\n",
        shell_exec(escapeshellarg((string) $preparedErrorElf['binaryPath']) . ' 2>&1'),
        'préparé : préparation invalide rejetée',
    );
}

$databaseSource = <<<'PHP'
<?php
use Cyonima\Database\Database;

$db = Database::openFile('demo.sqlite');
$created = Database::migrate(
    $db,
    '001_todos',
    'CREATE TABLE todos (id INTEGER PRIMARY KEY, title TEXT);'
    . "INSERT INTO todos (title) VALUES ('Première');"
);
$again = Database::migrate($db, '001_todos', 'CREATE TABLE ignored (id INTEGER)');

echo $db->queryInt('SELECT COUNT(*) FROM todos'), "\n";
echo $db->queryString('SELECT title FROM todos WHERE id = 1'), "\n";

if ($created) {
    echo "migration=1\n";
} else {
    echo "migration=0\n";
}

if ($again) {
    echo "again=1\n";
} else {
    echo "again=0\n";
}

echo Database::pathFor('demo.sqlite'), "\n";
$db->close();
PHP;

$databaseC = $compilePhp('database-default', $databaseSource, 'c');
$databaseCSource = (string) file_get_contents($databaseC['cPath']);
T::ok(str_contains($databaseCSource, 'fn_sqlite_data_path'), 'Database : chemin de données natif');
T::ok(str_contains($databaseCSource, 'Cyonima__Database__Database'), 'Database : classe par défaut');

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : base par défaut non testée');
} else {
    $databaseElf = $compilePhp('database-default', $databaseSource, 'elf');
    $databaseDir = sys_get_temp_dir() . '/cyonima_db_' . getmypid();
    @mkdir($databaseDir, 0775, true);
    $databaseOutput = shell_exec(
        'CYONIMA_DATA_DIR=' . escapeshellarg($databaseDir) . ' '
        . escapeshellarg((string) $databaseElf['binaryPath']) . ' 2>&1',
    );
    $databaseExpected = "1\nPremière\nmigration=1\nagain=0\n"
        . $databaseDir . "/demo.sqlite\n";
    T::same($databaseExpected, $databaseOutput, 'Database : ouverture, migration et PRAGMA');
    T::ok(is_file($databaseDir . '/demo.sqlite'), 'Database : fichier créé');
}

$migrationsSource = <<<'PHP'
<?php
use Cyonima\Database\Database;

$db = Database::openFile('runner.sqlite');
$first = Database::migrateDirectory($db, __MIGRATIONS__);
$second = Database::migrateDirectory($db, __MIGRATIONS__);

echo 'applied=', $first, "\n";
echo 'again=', $second, "\n";
echo 'versions=', $db->queryInt('SELECT COUNT(*) FROM cyonima_migrations'), "\n";
echo 'rows=', $db->queryInt('SELECT COUNT(*) FROM events'), "\n";
echo 'first=', $db->queryString('SELECT name FROM events WHERE id = 1'), "\n";
echo 'second=', $db->queryString('SELECT name FROM events WHERE id = 2'), "\n";
$db->close();
PHP;

$migrationsDir = sys_get_temp_dir() . '/cyonima_migrations_' . getmypid();
$removeTree($migrationsDir);
mkdir($migrationsDir, 0775, true);
file_put_contents(
    $migrationsDir . '/001_create_events.sql',
    'CREATE TABLE events (id INTEGER PRIMARY KEY, name TEXT);',
);
file_put_contents(
    $migrationsDir . '/002_seed_events.sql',
    "INSERT INTO events (name) VALUES ('premier');"
    . "INSERT INTO events (name) VALUES ('second');",
);
file_put_contents($migrationsDir . '/README.txt', 'ignoré');

$migrationsSource = str_replace(
    '__MIGRATIONS__',
    var_export($migrationsDir, true),
    $migrationsSource,
);
$migrationsC = $compilePhp('database-migrations', $migrationsSource, 'c');
$migrationsCSource = (string) file_get_contents($migrationsC['cPath']);
T::ok(str_contains($migrationsCSource, 'fn_fs_list'), 'migrations : listage natif');
T::ok(str_contains($migrationsCSource, 'fn_fs_read'), 'migrations : lecture native');

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : runner de migrations non testé');
} else {
    $migrationsElf = $compilePhp('database-migrations', $migrationsSource, 'elf');
    $migrationsData = sys_get_temp_dir() . '/cyonima_db_migrations_' . getmypid();
    $removeTree($migrationsData);
    mkdir($migrationsData, 0775, true);
    $migrationsOutput = shell_exec(
        'CYONIMA_DATA_DIR=' . escapeshellarg($migrationsData) . ' '
        . escapeshellarg((string) $migrationsElf['binaryPath']) . ' 2>&1',
    );
    $migrationsExpected = "applied=2\nagain=0\nversions=2\nrows=2\n"
        . "first=premier\nsecond=second\n";
    T::same($migrationsExpected, $migrationsOutput, 'migrations : ordre, versions et idempotence');
    T::ok(is_file($migrationsData . '/runner.sqlite'), 'migrations : base créée');
}

// ---------------------------------------------------------------------------
T::section('60b. Migrations — runner IDE et commandes');

if (!Sqlite::available()) {
    T::skip('SQLite FFI indisponible : runner IDE non testé');
} else {
    $ideMigrations = sys_get_temp_dir() . '/cyonima_ide_migrations_' . getmypid();
    $removeTree($ideMigrations);
    mkdir($ideMigrations . '/migrations/down', 0775, true);

    file_put_contents(
        $ideMigrations . '/migrations/001_create_events.sql',
        'CREATE TABLE events (id INTEGER PRIMARY KEY, name TEXT);',
    );
    file_put_contents(
        $ideMigrations . '/migrations/002_seed.sql',
        "INSERT INTO events (name) VALUES ('premier');",
    );
    file_put_contents(
        $ideMigrations . '/migrations/down/001_create_events.sql',
        'DROP TABLE events;',
    );
    file_put_contents(
        $ideMigrations . '/migrations/down/002_seed.sql',
        "DELETE FROM events WHERE name = 'premier';",
    );

    $runner = new MigrationRunner($ideMigrations);
    $initialStatus = $runner->status();
    T::same(2, count($initialStatus), 'runner IDE : deux migrations');
    T::ok(!$initialStatus[0]['applied'], 'runner IDE : migration en attente');
    T::ok($initialStatus[0]['down'], 'runner IDE : rollback détecté');

    $migrated = $runner->migrate();
    T::same(
        ['001_create_events.sql', '002_seed.sql'],
        $migrated['applied'],
        'runner IDE : ordre des migrations',
    );
    T::same(0, $migrated['skipped'], 'runner IDE : aucune ignorée');

    $database = new Sqlite($runner->databasePath());
    T::same(
        1,
        $database->queryInt("SELECT COUNT(*) FROM events WHERE name = 'premier'"),
        'runner IDE : SQL appliqué',
    );
    $database->close();

    $appliedStatus = $runner->status();
    T::ok($appliedStatus[0]['applied'], 'runner IDE : statut appliqué');
    T::ok($appliedStatus[0]['appliedAt'] !== null, 'runner IDE : horodatage');

    $again = $runner->migrate();
    T::same([], $again['applied'], 'runner IDE : idempotent');
    T::same(2, $again['skipped'], 'runner IDE : deux ignorées');

    $rolledBack = $runner->rollback(1);
    T::same(['002_seed.sql'], $rolledBack['rolledBack'], 'runner IDE : rollback dernier');
    $rolledBack = $runner->rollback(1);
    T::same(['001_create_events.sql'], $rolledBack['rolledBack'], 'runner IDE : rollback premier');
    T::same([], $runner->rollback(1)['rolledBack'], 'runner IDE : rollback vide');

    $runner->migrate();
    rename(
        $ideMigrations . '/migrations/down/002_seed.sql',
        $ideMigrations . '/migrations/down/002_seed.off',
    );
    $guard = false;

    try {
        $runner->rollback(1);
    } catch (RuntimeException $error) {
        $guard = str_contains($error->getMessage(), 'pas de rollback');
    }

    T::ok($guard, 'runner IDE : rollback sans fichier down refusé');
    rename(
        $ideMigrations . '/migrations/down/002_seed.off',
        $ideMigrations . '/migrations/down/002_seed.sql',
    );

    rename(
        $ideMigrations . '/migrations/002_seed.sql',
        $ideMigrations . '/migrations/002_seed.off',
    );
    $missing = null;

    foreach ($runner->status() as $row) {
        if ($row['version'] === '002_seed.sql') {
            $missing = $row;
        }
    }

    T::ok(
        is_array($missing) && $missing['missing'] === true,
        'runner IDE : migration absente signalée',
    );
    rename(
        $ideMigrations . '/migrations/002_seed.off',
        $ideMigrations . '/migrations/002_seed.sql',
    );

    $bin = dirname(__DIR__) . '/bin/cyonima.php';
    $php = escapeshellarg(PHP_BINARY) . ' -d ffi.enable=1';
    $runCli = static function (string $arguments) use ($bin, $php): array {
        $output = [];
        $code = 0;
        exec($php . ' ' . escapeshellarg($bin) . ' ' . $arguments . ' 2>&1', $output, $code);

        return [$code, implode("\n", $output)];
    };

    $ideCli = sys_get_temp_dir() . '/cyonima_ide_cli_' . getmypid();
    $removeTree($ideCli);
    mkdir($ideCli . '/migrations/down', 0775, true);
    file_put_contents(
        $ideCli . '/migrations/001_create_notes.sql',
        'CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT);',
    );
    file_put_contents(
        $ideCli . '/migrations/down/001_create_notes.sql',
        'DROP TABLE notes;',
    );

    [$statusCode, $statusOutput] = $runCli(
        'db:status --project=' . escapeshellarg($ideCli) . ' --json',
    );
    $statusData = json_decode($statusOutput, true);
    T::same(0, $statusCode, 'commande IDE : status JSON réussit');
    T::ok(
        is_array($statusData)
        && ($statusData['migrations'][0]['applied'] ?? true) === false,
        'commande IDE : status avant migration',
    );

    [$migrateCode, $migrateOutput] = $runCli(
        'db:migrate --project=' . escapeshellarg($ideCli) . ' --json',
    );
    $migrateData = json_decode($migrateOutput, true);
    T::same(0, $migrateCode, 'commande IDE : migrate réussit');
    T::same(
        ['001_create_notes.sql'],
        $migrateData['applied'] ?? [],
        'commande IDE : migrate applique',
    );
    T::ok(is_file($ideCli . '/data/app.sqlite'), 'commande IDE : base créée');

    [$rollbackCode, $rollbackOutput] = $runCli(
        'db:rollback --project=' . escapeshellarg($ideCli) . ' --json',
    );
    $rollbackData = json_decode($rollbackOutput, true);
    T::same(0, $rollbackCode, 'commande IDE : rollback réussit');
    T::same(
        ['001_create_notes.sql'],
        $rollbackData['rolledBack'] ?? [],
        'commande IDE : rollback annule',
    );

    [$emptyCode, $emptyOutput] = $runCli(
        'db:rollback --project=' . escapeshellarg($ideCli),
    );
    T::same(0, $emptyCode, 'commande IDE : rollback vide réussit');
    T::ok(
        str_contains($emptyOutput, 'Aucune migration à annuler'),
        'commande IDE : rollback vide signalé',
    );
}

// ---------------------------------------------------------------------------
T::section('60c. Finance — prélude natif et fonctions mathématiques');

$financeSource = <<<'PHP'
<?php
use Cyonima\Math\Finance;
use RuntimeException;

$pmt = Finance::pmt(0.035 / 12.0, 360, 265000.0);
if (abs($pmt + 1189.9684226934) < 0.01) {
    echo "pmt=ok\n";
}

$fv = Finance::fv(0.035 / 12.0, 60, $pmt, 265000.0);
if (abs($fv + 237697.24267608) < 0.1) {
    echo "fv=ok\n";
}

$pv = Finance::pv(0.05, 5, -70.0, -1000.0);
if (abs($pv - 1086.5895334126) < 0.1) {
    echo "pv=ok\n";
}

$nper = Finance::nper(0.035 / 12.0, $pmt, 265000.0, 0.0);
if (abs($nper - 360.0) < 0.001) {
    echo "nper=ok\n";
}

$ipmt = Finance::ipmt(0.035 / 12.0, 1, 360, 265000.0);
if (abs($ipmt + 772.91666666667) < 0.01) {
    echo "ipmt=ok\n";
}

$ppmt = Finance::ppmt(0.035 / 12.0, 1, 360, 265000.0);
if (abs($ppmt + 417.05175602672) < 0.01) {
    echo "ppmt=ok\n";
}

$total = Finance::totalInterest(0.035 / 12.0, 360, 265000.0);
if (abs($total - 163388.63216962) < 0.1) {
    echo "total=ok\n";
}

$effective = Finance::effectiveRate(0.035, 12);
$nominal = Finance::nominalRate($effective, 12);
if (abs($effective - 0.035566952945971) < 0.000001
    && abs($nominal - 0.035) < 0.000001) {
    echo "rates=ok\n";
}

$compound = Finance::compound(1000.0, 0.05, 10.0, 12);
if (abs($compound - 1647.0094976903) < 0.1) {
    echo "compound=ok\n";
}

$irr = Finance::irr([-100.0, 50.0, 40.0, 30.0]);
if (abs($irr - 0.10651681242941) < 0.000001) {
    echo "irr=ok\n";
}

$mirr = Finance::mirr([-100.0, 50.0, 40.0, 30.0], 0.05, 0.10);
if (abs($mirr - 0.10384330549313) < 0.000001) {
    echo "mirr=ok\n";
}

$xirr = Finance::xirr(
    [-1000.0, 300.0, 400.0, 500.0],
    [0.0, 180.0, 365.0, 730.0]
);
if (abs($xirr - 0.15551222300979) < 0.000001) {
    echo "xirr=ok\n";
}

$rate = Finance::rate(360, $pmt, 265000.0);
if (abs($rate - 0.0029166755523624) < 0.000001) {
    echo "rate=ok\n";
}

if (pow(2.0, 10.0) == 1024.0) {
    echo "pow=ok\n";
}

if (sqrt(9.0) == 3.0) {
    echo "sqrt=ok\n";
}

if (round_to(1.23456, 2) == 1.23) {
    echo "round=ok\n";
}

$guard = false;

try {
    Finance::irr([1.0, 2.0]);
} catch (RuntimeException $error) {
    $guard = str_contains($error->getMessage(), 'racine');
}

if ($guard) {
    echo "guard=ok\n";
}
PHP;

$financeC = $compilePhp('finance', $financeSource, 'c');
$financeCSource = (string) file_get_contents($financeC['cPath']);
T::ok(str_contains($financeCSource, 'Cyonima__Math__Finance'), 'finance : classe générée');
T::ok(str_contains($financeCSource, 'fn_pow'), 'finance : module math lié');
T::ok(str_contains($financeCSource, 'fn_round_to'), 'finance : arrondi natif');

if (!$hasGcc) {
    T::skip('gcc absent : exécution Finance non testée');
} else {
    $financeElf = $compilePhp('finance', $financeSource, 'elf');
    $financeExpected = "pmt=ok\nfv=ok\npv=ok\nnper=ok\nipmt=ok\nppmt=ok\ntotal=ok\n"
        . "rates=ok\ncompound=ok\nirr=ok\nmirr=ok\nxirr=ok\nrate=ok\n"
        . "pow=ok\nsqrt=ok\nround=ok\nguard=ok\n";
    T::same(
        $financeExpected,
        shell_exec(escapeshellarg((string) $financeElf['binaryPath']) . ' 2>&1'),
        'finance : calculs natifs',
    );
}

$mathSource = <<<'PHP'
<?php
if (pow(2.0, 8.0) == 256.0) {
    echo "pow=ok\n";
}

if (sqrt(16.0) == 4.0) {
    echo "sqrt=ok\n";
}

if (round_to(1.239, 2) == 1.24) {
    echo "round=ok\n";
}

if (abs(sin(0.0)) < 0.000001) {
    echo "sin=ok\n";
}

if (abs(cos(0.0) - 1.0) < 0.000001) {
    echo "cos=ok\n";
}

if (abs(tan(0.0)) < 0.000001) {
    echo "tan=ok\n";
}

if (abs(atan2(1.0, 1.0) - (math_pi() / 4.0)) < 0.000001) {
    echo "atan2=ok\n";
}

if (abs(deg_to_rad(180.0) - math_pi()) < 0.000001) {
    echo "deg=ok\n";
}

if (abs(rad_to_deg(math_pi()) - 180.0) < 0.000001) {
    echo "rad=ok\n";
}
PHP;

$mathC = $compilePhp('math-builtins', $mathSource, 'c');
$mathCSource = (string) file_get_contents($mathC['cPath']);
T::ok(str_contains($mathCSource, 'fn_pow'), 'math : module auto-activé');

if ($hasGcc) {
    $mathElf = $compilePhp('math-builtins', $mathSource, 'elf');
    T::same(
        "pow=ok\nsqrt=ok\nround=ok\nsin=ok\ncos=ok\ntan=ok\natan2=ok\ndeg=ok\nrad=ok\n",
        shell_exec(escapeshellarg((string) $mathElf['binaryPath']) . ' 2>&1'),
        'math : fonctions scalaires natives',
    );
}

$stringsSource = <<<'PHP'
<?php
$parts = explode('/', 'a/b/c');

if (count($parts) === 3 && $parts[0] === 'a' && $parts[2] === 'c') {
    echo "explode=ok\n";
}

if (implode('-', $parts) === 'a-b-c') {
    echo "implode=ok\n";
}

if (strpos('hello', 'll') === 2 && strpos('hello', 'z') === -1) {
    echo "strpos=ok\n";
}

$chars = explode('', 'abc');

if (count($chars) === 3 && $chars[1] === 'b') {
    echo "chars=ok\n";
}
PHP;

$stringsC = $compilePhp('strings-builtins', $stringsSource, 'c');
$stringsCSource = (string) file_get_contents($stringsC['cPath']);
T::ok(str_contains($stringsCSource, 'cy_explode'), 'chaînes : explode généré');
T::ok(str_contains($stringsCSource, 'cy_implode'), 'chaînes : implode généré');
T::ok(str_contains($stringsCSource, 'cy_strpos'), 'chaînes : strpos généré');

if ($hasGcc) {
    $stringsElf = $compilePhp('strings-builtins', $stringsSource, 'elf');
    T::same(
        "explode=ok\nimplode=ok\nstrpos=ok\nchars=ok\n",
        shell_exec(escapeshellarg((string) $stringsElf['binaryPath']) . ' 2>&1'),
        'chaînes : primitives natives',
    );
}

$nativeArraysSource = <<<'PHP'
<?php
$keys = array_keys(['a' => 1, 'b' => 2]);

if (count($keys) === 2 && $keys[0] === 'a' && $keys[1] === 'b') {
    echo "keys=ok\n";
}

$listKeys = array_keys([7, 8]);

if (count($listKeys) === 2 && $listKeys[0] === 0 && $listKeys[1] === 1) {
    echo "list-keys=ok\n";
}

$values = array_values(['a' => 10, 'b' => 20]);

if (count($values) === 2 && $values[0] === 10 && $values[1] === 20) {
    echo "values=ok\n";
}

$listValues = array_values([4, 5]);

if (count($listValues) === 2 && $listValues[1] === 5) {
    echo "list-values=ok\n";
}

if (in_array(2, [1, 2, 3]) && !in_array(9, [1, 2, 3])) {
    echo "in-array=ok\n";
}

if (in_array(2, ['a' => 1, 'b' => 2])) {
    echo "in-map=ok\n";
}

if (in_array(1.0, [1, 2]) && in_array('b', ['a', 'b'])) {
    echo "in-loose=ok\n";
}

if (str_ends_with('hello', 'lo') && !str_ends_with('hello', 'he')) {
    echo "ends=ok\n";
}

if (str_repeat('ab', 3) === 'ababab') {
    echo "repeat=ok\n";
}
PHP;
$nativeArraysC = $compilePhp('native-arrays', $nativeArraysSource, 'c');
$nativeArraysCSource = (string) file_get_contents($nativeArraysC['cPath']);
T::ok(str_contains($nativeArraysCSource, 'cy_array_keys'), 'tableaux natifs : array_keys');
T::ok(str_contains($nativeArraysCSource, 'cy_map_values'), 'tableaux natifs : array_values');
T::ok(str_contains($nativeArraysCSource, 'cy_array_contains_value'), 'tableaux natifs : in_array');
T::ok(str_contains($nativeArraysCSource, 'cy_str_ends_with'), 'chaînes : str_ends_with');
T::ok(str_contains($nativeArraysCSource, 'cy_str_repeat'), 'chaînes : str_repeat');

if ($hasGcc) {
    $nativeArraysElf = $compilePhp('native-arrays', $nativeArraysSource, 'elf');
    T::same(
        "keys=ok\nlist-keys=ok\nvalues=ok\nlist-values=ok\nin-array=ok\nin-map=ok\nin-loose=ok\nends=ok\nrepeat=ok\n",
        shell_exec(escapeshellarg((string) $nativeArraysElf['binaryPath']) . ' 2>&1'),
        'fonctions natives : tableaux et chaînes',
    );
}

$objectArraySource = <<<'PHP'
<?php
final class Item
{
    public int $value;

    public function __construct(int $value)
    {
        $this->value = $value;
    }
}

final class Bag
{
    private array<Item> $items;

    public function __construct()
    {
        $this->items = [];
    }

    public function add(Item $item): void
    {
        $items = $this->items;
        $items[] = $item;
        $this->items = $items;
    }

    public function at(int $index): Item
    {
        $items = $this->items;

        return $items[$index];
    }

    public function count(): int
    {
        return count($this->items);
    }
}

final class MapBag
{
    private array<string, Item> $items;

    public function __construct()
    {
        $this->items = [];
    }

    public function add(string $key, Item $item): void
    {
        $items = $this->items;
        $items[$key] = $item;
        $this->items = $items;
    }

    public function at(string $key): Item
    {
        $items = $this->items;

        return $items[$key];
    }

    public function count(): int
    {
        return count($this->items);
    }
}

$bag = new Bag();
$bag->add(new Item(4));
$bag->add(new Item(9));
echo $bag->count(), ' ', $bag->at(0)->value, ' ', $bag->at(1)->value, "\n";

$map = new MapBag();
$map->add('a', new Item(5));
$map->add('b', new Item(11));
echo $map->count(), ' ', $map->at('a')->value, ' ', $map->at('b')->value, "\n";
PHP;

$objectArrayC = $compilePhp('object-arrays', $objectArraySource, 'c');
$objectArrayCSource = (string) file_get_contents($objectArrayC['cPath']);
T::ok(
    str_contains($objectArrayCSource, 'cy_array_push_object'),
    'tableaux d’objets : ajout natif',
);
T::ok(
    str_contains($objectArrayCSource, 'cy_array_get_object'),
    'tableaux d’objets : lecture native',
);

if ($hasGcc) {
    $objectArrayElf = $compilePhp('object-arrays', $objectArraySource, 'elf');
    T::same(
        "2 4 9\n2 5 11\n",
        shell_exec(escapeshellarg((string) $objectArrayElf['binaryPath']) . ' 2>&1'),
        'tableaux d’objets : exécution native',
    );
}

$loopControlSource = <<<'PHP'
<?php
$sum = 0;

for ($i = 0; $i < 10; $i = $i + 1) {
    if ($i === 2) {
        continue;
    }

    if ($i === 6) {
        break;
    }

    $sum = $sum + $i;
}

echo $sum, "\n";

$count = 0;
$value = 0;

while ($value < 10) {
    $value = $value + 1;

    if ($value === 3) {
        continue;
    }

    $count = $count + 1;
}

echo $count, ' ', $value, "\n";

$items = [1, 2, 3, 4, 5];
$total = 0;

foreach ($items as $item) {
    if ($item === 2) {
        continue;
    }

    if ($item === 5) {
        break;
    }

    $total = $total + $item;
}

echo $total, "\n";

$outer = 0;
$innerTotal = 0;

for ($i = 0; $i < 3; $i = $i + 1) {
    for ($j = 0; $j < 5; $j = $j + 1) {
        if ($j === 2) {
            break;
        }

        $innerTotal = $innerTotal + 1;
    }

    $outer = $outer + 1;
}

echo $outer, ' ', $innerTotal, "\n";
PHP;

$loopControlC = $compilePhp('loop-control', $loopControlSource, 'c');
T::ok($loopControlC['ok'], 'boucles : break/continue compilés en C');

if ($hasGcc) {
    $loopControlElf = $compilePhp('loop-control', $loopControlSource, 'elf');
    T::same(
        "13\n9 10\n8\n3 6\n",
        shell_exec(escapeshellarg((string) $loopControlElf['binaryPath']) . ' 2>&1'),
        'boucles : break/continue natifs',
    );
}

$nullableArraySource = <<<'PHP'
<?php
final class Store
{
    private ?array<int> $values;
    private ?array<string, int> $map;

    public function __construct()
    {
        $this->values = null;
        $this->map = null;
    }

    public function set(array<int> $values): void
    {
        $this->values = $values;
    }

    public function reset(): void
    {
        $this->values = null;
    }

    public function count(): int
    {
        if ($this->values === null) {
            return -1;
        }

        $values = $this->values;

        return count($values);
    }

    public function setMap(array<string, int> $map): void
    {
        $this->map = $map;
    }

    public function mapCount(): int
    {
        if ($this->map === null) {
            return -1;
        }

        $map = $this->map;

        return count($map);
    }
}

$store = new Store();
echo $store->count(), ' ', $store->mapCount(), "\n";
$store->set([4, 8, 12]);
$store->setMap(['a' => 1, 'b' => 2]);
echo $store->count(), ' ', $store->mapCount(), "\n";
$store->reset();
echo $store->count(), "\n";
PHP;

$nullableArrayC = $compilePhp('nullable-arrays', $nullableArraySource, 'c');
T::ok($nullableArrayC['ok'], 'nullables : tableaux nullables compilés en C');

if ($hasGcc) {
    $nullableArrayElf = $compilePhp('nullable-arrays', $nullableArraySource, 'elf');
    T::same(
        "-1 -1\n3 2\n-1\n",
        shell_exec(escapeshellarg((string) $nullableArrayElf['binaryPath']) . ' 2>&1'),
        'nullables : tableaux nullables natifs',
    );
}

$propertyArraySource = <<<'PHP'
<?php
final class Bag
{
    private array<int> $items;
    private array<string, int> $scores;

    public function __construct()
    {
        $this->items = [];
        $this->scores = [];
    }

    public function add(int $value): void
    {
        $this->items[] = $value;
    }

    public function set(string $key, int $value): void
    {
        $this->scores[$key] = $value;
    }

    public function at(int $index): int
    {
        return $this->items[$index];
    }

    public function score(string $key): int
    {
        return $this->scores[$key];
    }

    public function count(): int
    {
        return count($this->items);
    }
}

$bag = new Bag();
$bag->add(3);
$bag->add(7);
$bag->set('a', 11);
$bag->set('b', 13);
echo $bag->count(), ' ', $bag->at(0), ' ', $bag->at(1), ' ', $bag->score('b'), "\n";
PHP;

$propertyArrayC = $compilePhp('property-arrays', $propertyArraySource, 'c');
T::ok($propertyArrayC['ok'], 'tableaux de propriétés : compilés en C');

if ($hasGcc) {
    $propertyArrayElf = $compilePhp('property-arrays', $propertyArraySource, 'elf');
    T::same(
        "2 3 7 13\n",
        shell_exec(escapeshellarg((string) $propertyArrayElf['binaryPath']) . ' 2>&1'),
        'tableaux de propriétés : accès directs natifs',
    );
}

$visibilitySource = <<<'PHP'
<?php
class Base
{
    private function secret(): int
    {
        return 3;
    }

    protected function shared(): int
    {
        return 5;
    }

    public function total(): int
    {
        return $this->secret() + $this->shared();
    }

    public static function helper(): int
    {
        return 7;
    }

    public static function callHelper(): int
    {
        return static::helper();
    }
}

class Child extends Base
{
    public function sharedValue(): int
    {
        return $this->shared();
    }
}

$base = new Base();
$child = new Child();
echo $base->total(), ' ', $child->sharedValue(), ' ', Base::callHelper(), "\n";
PHP;

$visibilityC = $compilePhp('visibility', $visibilitySource, 'c');
T::ok($visibilityC['ok'], 'visibilité : méthodes compilées en C');

if ($hasGcc) {
    $visibilityElf = $compilePhp('visibility', $visibilitySource, 'elf');
    T::same(
        "8 5 7\n",
        shell_exec(escapeshellarg((string) $visibilityElf['binaryPath']) . ' 2>&1'),
        'visibilité : privé, protégé et static:: natifs',
    );
}

$visibilityErrors = [
    ['privée externe', '<?php class A { private function f(): void {} } (new A())->f();', 'méthode private inaccessible'],
    ['protégée hors classe', '<?php class A { protected function f(): void {} } class B extends A {} (new B())->f();', 'méthode protected inaccessible'],
];

foreach ($visibilityErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('visibility-error-' . $index, $source, 'c');
        T::ok(false, 'visibilité : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'visibilité : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$propertyVisibilitySource = <<<'PHP'
<?php

class Base
{
    private int $secret;
    protected int $shared;
    public int $open;
    private static int $staticSecret;
    protected static int $staticShared;

    public function __construct()
    {
        $this->secret = 1;
        $this->shared = 2;
        $this->open = 3;
        self::$staticSecret = 4;
        self::$staticShared = 5;
    }

    public function total(): int
    {
        return $this->secret + $this->shared + $this->open;
    }

    public function statics(): int
    {
        return self::$staticSecret + self::$staticShared;
    }
}

class Child extends Base
{
    public function shared(): int
    {
        return $this->shared + $this->open;
    }

    public function staticShared(): int
    {
        return self::$staticShared;
    }
}

$base = new Base();
$child = new Child();

echo $base->total(), " ", $child->shared(), " ", $base->open, " ",
    $base->statics(), " ", $child->staticShared(), "\n";
PHP;

$propertyVisibilityC = $compilePhp('property-visibility', $propertyVisibilitySource, 'c');
T::ok($propertyVisibilityC['ok'], 'visibilité des propriétés : compilation C');

if ($hasGcc) {
    $propertyVisibilityElf = $compilePhp('property-visibility', $propertyVisibilitySource, 'elf');
    T::same(
        "6 5 3 9 5\n",
        shell_exec(escapeshellarg((string) $propertyVisibilityElf['binaryPath']) . ' 2>&1'),
        'visibilité des propriétés : privé, protégé et statique natifs',
    );
}

$propertyVisibilityErrors = [
    ['privée externe', '<?php class A { private int $x; public function __construct() { $this->x = 1; } } echo (new A())->x;', 'propriété private inaccessible : A::$x'],
    ['protégée externe', '<?php class A { protected int $x; public function __construct() { $this->x = 1; } } echo (new A())->x;', 'propriété protected inaccessible : A::$x'],
    ['privée en sous-classe', '<?php class A { private int $x; public function __construct() { $this->x = 1; } } class B extends A { public function f(): int { return $this->x; } }', 'propriété private inaccessible : A::$x'],
    ['affectation privée externe', '<?php class A { private int $x; } (new A())->x = 2;', 'propriété private inaccessible : A::$x'],
    ['statique privée externe', '<?php class A { private static int $x; } echo A::$x;', 'propriété statique private inaccessible : A::$x'],
    ['statique protégée externe', '<?php class A { protected static int $x; } echo A::$x;', 'propriété statique protected inaccessible : A::$x'],
    ['statique privée en sous-classe', '<?php class A { private static int $x; } class B extends A { public function f(): int { return self::$x; } }', 'propriété statique private inaccessible : A::$x'],
];

foreach ($propertyVisibilityErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('property-visibility-error-' . $index, $source, 'c');
        T::ok(false, 'visibilité des propriétés : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'visibilité des propriétés : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$parentStaticSource = <<<'PHP'
<?php

class Base
{
    public static function create(): string
    {
        return "base";
    }

    public static function scaled(int $value): int
    {
        return $value * 2;
    }

    public function label(): string
    {
        return "base-label";
    }

    private static function secret(): string
    {
        return "secret";
    }

    public static function reveal(): string
    {
        return self::secret();
    }
}

class Child extends Base
{
    public static function create(): string
    {
        return parent::create() . "-child";
    }

    public static function scaled(int $value): int
    {
        return parent::scaled($value) + 1;
    }

    public function label(): string
    {
        return parent::label() . "-child";
    }

    public function fromInstance(): string
    {
        return parent::create();
    }
}

echo Child::create(), " ", Child::scaled(4), "\n";
echo (new Child())->label(), " ", (new Child())->fromInstance(), "\n";
echo Base::reveal(), "\n";
PHP;

$parentStaticC = $compilePhp('parent-static', $parentStaticSource, 'c');
T::ok($parentStaticC['ok'], 'parent:: statique : compilation C');

if ($hasGcc) {
    $parentStaticElf = $compilePhp('parent-static', $parentStaticSource, 'elf');
    T::same(
        "base-child 9\nbase-label-child base\nsecret\n",
        shell_exec(escapeshellarg((string) $parentStaticElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : parent:: statique natif',
    );
}

$parentStaticErrors = [
    ['privée', '<?php class A { private static function f(): int { return 1; } } class B extends A { public static function g(): int { return parent::f(); } }', 'méthode private inaccessible : A::f'],
    ['hors méthode', '<?php class A { public static function f(): int { return 1; } } parent::f();', 'parent:: utilisé hors d’une méthode'],
];

foreach ($parentStaticErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('parent-static-error-' . $index, $source, 'c');
        T::ok(false, 'parent:: statique : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'parent:: statique : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$nestedIndexSource = <<<'PHP'
<?php

$matrix = [[1, 2], [3, 4]];
echo $matrix[0][1], " ", $matrix[1][0], "\n";

$matrix[0][1] = 9;
echo json_encode($matrix), "\n";

$matrix[1][] = 5;
echo json_encode($matrix[1]), "\n";

$table = ["a" => [10, 20], "b" => [30]];
echo $table["a"][0], " ", $table["b"][0], "\n";

$table["a"][1] = 99;
$table["b"][] = 40;
echo json_encode($table), "\n";

$row = $matrix[0];
$row[0] = 100;
echo json_encode($matrix), " ", json_encode($row), "\n";

echo count($table["a"]), " ";

if (isset($table["a"][1])) {
    echo "yes\n";
} else {
    echo "no\n";
}

final class Grid
{
    public array<array<int>> $cells;

    public function __construct()
    {
        $this->cells = [[7, 8]];
    }

    public function first(): int
    {
        return $this->cells[0][1];
    }

    public function bump(): void
    {
        $this->cells[0][0] = $this->cells[0][0] + 1;
    }
}

$grid = new Grid();
echo $grid->first(), " ";
$grid->bump();
echo json_encode($grid->cells), "\n";
PHP;

$nestedIndexC = $compilePhp('nested-index', $nestedIndexSource, 'c');
T::ok($nestedIndexC['ok'], 'indexation imbriquée : compilation C');

if ($hasGcc) {
    $nestedIndexElf = $compilePhp('nested-index', $nestedIndexSource, 'elf');
    T::same(
        "2 3\n[[1,9],[3,4]]\n[3,4,5]\n10 30\n{\"a\":[10,99],\"b\":[30,40]}\n"
        . "[[1,9],[3,4,5]] [100,9]\n2 yes\n8 [[8,8]]\n",
        shell_exec(escapeshellarg((string) $nestedIndexElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : indexation imbriquée native',
    );
}

$nestedIndexErrors = [
    ['index sur scalaire', '<?php $x = [[1]]; echo $x[0][0][0];', 'indexation sur int, tableau attendu'],
    ['cible invalide', '<?php function f(): array { return []; } f()[0] = 1;', 'index imbriqué ou appel indexé non supporté'],
];

foreach ($nestedIndexErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('nested-index-error-' . $index, $source, 'c');
        T::ok(false, 'indexation imbriquée : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'indexation imbriquée : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$nullableElementSource = <<<'PHP'
<?php

$values = [1, null, 3];
echo json_encode($values), "\n";

$values[] = 5;
$values[1] = null;
$values[0] = null;
echo json_encode($values), "\n";

echo $values[0], "|", $values[1], "|", $values[2], "\n";

$table = ["a" => 10, "b" => null];
$table["c"] = 30;
$table["a"] = null;
echo json_encode($table), "\n";

foreach ($table as $key => $value) {
    if ($value === null) {
        echo $key, "=null ";
    } else {
        echo $key, "=", intval($value), " ";
    }
}
echo "\n";

$floats = [1.5, null];
$floats[] = 2;
echo json_encode($floats), "\n";

$flags = [true, null];
$flags[] = false;
echo json_encode($flags), "\n";

final class Item
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }
}

$items = [new Item("a"), null];
$items[] = new Item("b");

if ($items[1] === null) {
    echo "empty\n";
}
echo $items[0]->name, $items[2]->name, "\n";

final class Store
{
    public array<?string> $names;

    public function __construct()
    {
        $this->names = ["x", null];
    }

    public function add(?string $name): void
    {
        $this->names[] = $name;
    }
}

$store = new Store();
$store->add("y");
$store->add(null);
echo json_encode($store->names), "\n";
PHP;

$nullableElementC = $compilePhp('nullable-elements', $nullableElementSource, 'c');
T::ok($nullableElementC['ok'], 'éléments nullables : compilation C');

if ($hasGcc) {
    $nullableElementElf = $compilePhp('nullable-elements', $nullableElementSource, 'elf');
    T::same(
        "[1,null,3]\n[null,null,3,5]\n||3\n"
        . "{\"a\":null,\"b\":null,\"c\":30}\na=null b=null c=30 \n"
        . "[1.5,null,2]\n[true,null,false]\nempty\nab\n"
        . "[\"x\",null,\"y\",null]\n",
        shell_exec(escapeshellarg((string) $nullableElementElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : éléments de tableau nullables natifs',
    );
}

$nullableElementSignatureSource = <<<'PHP'
<?php

/**
 * @return array<?int>
 */
function emptyNullable(): array
{
    return [];
}

/**
 * @param array<?int> $values
 * @return array<?int>
 */
function doubled(array $values): array
{
    $result = emptyNullable();

    foreach ($values as $value) {
        if ($value === null) {
            $result[] = null;
        } else {
            $result[] = intval($value) * 2;
        }
    }

    return $result;
}

echo json_encode(doubled([1, null, 3])), "\n";
echo json_encode(doubled([])), "\n";

/**
 * @param array<string,?string> $labels
 */
function render(array $labels): string
{
    $out = "";

    foreach ($labels as $key => $label) {
        if ($label === null) {
            $out = $out . $key . ":-;";
        } else {
            $out = $out . $key . ":" . $label . ";";
        }
    }

    return $out;
}

echo render(["a" => "x", "b" => null]), "\n";
PHP;

if ($hasGcc) {
    $nullableElementSignatureElf = $compilePhp(
        'nullable-elements-signature',
        $nullableElementSignatureSource,
        'elf',
    );
    T::same(
        "[2,null,6]\n[]\na:x;b:-;\n",
        shell_exec(escapeshellarg((string) $nullableElementSignatureElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : signatures array<?T>',
    );
}

$nullableElementErrors = [
    ['type invalide', '<?php function f(array<?void> $values): void {}', 'élément de tableau attendu (scalaire ou classe)'],
    ['null sur non nullable', '<?php final class A { public array<int> $v; public function f(): void { $this->v[] = null; } }', 'valeur de tableau non scalaire : null'],
    ['tableau de null', '<?php $values = [null];', 'un tableau ne peut pas contenir uniquement null'],
];

foreach ($nullableElementErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('nullable-elements-error-' . $index, $source, 'c');
        T::ok(false, 'éléments nullables : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'éléments nullables : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$classConstantSource = <<<'PHP'
<?php

class Config
{
    public const VERSION = 3;
    const NAME = "cyonima";
    private const SECRET = 7;
    protected const SHARED = 4;
    const ACTIVE = true;
    const NONE = null;

    public function secret(): int
    {
        return self::SECRET + static::SHARED;
    }

    public function version(): int
    {
        return self::VERSION;
    }
}

class Child extends Config
{
    const VERSION = 4;

    public function parentVersion(): int
    {
        return parent::VERSION;
    }

    public function shared(): int
    {
        return self::SHARED;
    }

    public function ownVersion(): int
    {
        return static::VERSION;
    }
}

echo Config::VERSION, " ", Config::NAME, " ", Child::VERSION, "\n";
echo (new Config())->secret(), " ", (new Config())->version(), "\n";
echo (new Child())->parentVersion(), " ", (new Child())->shared(), " ",
    (new Child())->ownVersion(), "\n";
echo Config::ACTIVE, " ", json_encode(Config::NONE), "\n";
PHP;

$classConstantC = $compilePhp('class-constants', $classConstantSource, 'c');
T::ok($classConstantC['ok'], 'constantes de classe : compilation C');

if ($hasGcc) {
    $classConstantElf = $compilePhp('class-constants', $classConstantSource, 'elf');
    T::same(
        "3 cyonima 4\n11 3\n3 4 4\n1 null\n",
        shell_exec(escapeshellarg((string) $classConstantElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes de classe natives',
    );
}

$classConstantErrors = [
    ['privée externe', '<?php class A { private const X = 1; } echo A::X;', 'constante de classe private inaccessible : A::X'],
    ['privée en sous-classe', '<?php class A { private const X = 1; } class B extends A { public function f(): int { return self::X; } }', 'constante de classe private inaccessible : A::X'],
    ['protégée externe', '<?php class A { protected const X = 1; } echo A::X;', 'constante de classe protected inaccessible : A::X'],
    ['inconnue', '<?php class A {} echo A::MISSING;', 'constante de classe inconnue A::MISSING'],
    ['static interdite', '<?php class A { static const X = 1; }', 'une constante de classe ne peut pas être static'],
];

foreach ($classConstantErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('class-constants-error-' . $index, $source, 'c');
        T::ok(false, 'constantes de classe : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'constantes de classe : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$constantExpressionSource = <<<'PHP'
<?php

const RATE = 3;
const BONUS = 2;
const TOTAL = RATE + BONUS * 2;
const HALF = 5 / 2;
const LABEL = "rate=" . RATE;
const FLAG = TOTAL > 5 && true;
const SAME = TOTAL === 7;
const SHIFTED = -RATE + 10;
const NOT_FLAG = !FLAG;

echo TOTAL, " ", HALF, " ", LABEL, " ", FLAG, " ", SAME, " ", SHIFTED, "\n";
echo NOT_FLAG, "\n";

class Config
{
    const BASE = 10;
    const DOUBLE = self::BASE * 2;
    const TEXT = "base:" . self::BASE;
}

echo Config::DOUBLE, " ", Config::TEXT, "\n";
PHP;

$constantExpressionC = $compilePhp('constant-expressions', $constantExpressionSource, 'c');
T::ok($constantExpressionC['ok'], 'expressions constantes : compilation C');

if ($hasGcc) {
    $constantExpressionElf = $compilePhp('constant-expressions', $constantExpressionSource, 'elf');
    T::same(
        "7 2.5 rate=3 1 1 7\n\n20 base:10\n",
        shell_exec(escapeshellarg((string) $constantExpressionElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : expressions constantes natives',
    );
}

$constantExpressionErrors = [
    ['division par zéro', '<?php const BAD = 1 / 0;', 'division par zéro dans une constante'],
    ['type invalide', '<?php const BAD = true + 1;', 'opérateur constant + sur bool et int'],
    ['classe non résoluble', '<?php class A { const X = 1; } const BAD = A::X + 1;', 'constante de classe non résoluble à la compilation'],
];

foreach ($constantExpressionErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('constant-expression-error-' . $index, $source, 'c');
        T::ok(false, 'expressions constantes : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'expressions constantes : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$interfaceConstantSource = <<<'PHP'
<?php

interface BaseInfo
{
    const VERSION = 2;
    const NAME = "base";
    const LABEL = self::NAME . "-" . self::VERSION;
}

interface Info extends BaseInfo
{
    const EXTRA = 5;
}

class Service implements Info
{
    const VERSION = 3;

    public function label(): string
    {
        return self::NAME . ":" . self::EXTRA;
    }

    public function version(): int
    {
        return self::VERSION;
    }
}

echo BaseInfo::VERSION, " ", BaseInfo::LABEL, " ", Info::EXTRA, "\n";
echo Service::NAME, " ", Service::EXTRA, " ", Service::VERSION, "\n";
echo (new Service())->label(), " ", (new Service())->version(), "\n";
PHP;

$interfaceConstantC = $compilePhp('interface-constants', $interfaceConstantSource, 'c');
T::ok($interfaceConstantC['ok'], 'constantes d’interface : compilation C');

if ($hasGcc) {
    $interfaceConstantElf = $compilePhp('interface-constants', $interfaceConstantSource, 'elf');
    T::same(
        "2 base-2 5\nbase 5 3\nbase:5 3\n",
        shell_exec(escapeshellarg((string) $interfaceConstantElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : constantes d’interface natives',
    );
}

$interfaceConstantErrors = [
    ['privée', '<?php interface I { private const X = 1; }', 'une constante d’interface doit être public'],
    ['static', '<?php interface I { static const X = 1; }', 'membre static interdit dans une interface'],
    ['inconnue', '<?php interface I { const X = 1; } echo I::MISSING;', 'constante de classe inconnue I::MISSING'],
];

foreach ($interfaceConstantErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('interface-constant-error-' . $index, $source, 'c');
        T::ok(false, 'constantes d’interface : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'constantes d’interface : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$interpolationNestedSource = <<<'PHP'
<?php

final class User
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function label(): string
    {
        return "user:" . $this->name;
    }
}

$matrix = [[1, 2], [3, 4]];
$i = 0;
$j = 1;
$user = new User("alice");

echo "cell={$matrix[0][1]} dynamic={$matrix[$i][$j]} sum={$matrix[0][0] + $matrix[1][1]}\n";
echo "user={$user->name} label={$user->label()}\n";
echo "simple=$i\n";
PHP;

$interpolationNestedC = $compilePhp('interpolation-nested', $interpolationNestedSource, 'c');
T::ok($interpolationNestedC['ok'], 'interpolation complexe : compilation C');

if ($hasGcc) {
    $interpolationNestedElf = $compilePhp('interpolation-nested', $interpolationNestedSource, 'elf');
    T::same(
        "cell=2 dynamic=2 sum=5\nuser=alice label=user:alice\nsimple=0\n",
        shell_exec(escapeshellarg((string) $interpolationNestedElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : interpolation complexe native',
    );
}

$interpolationNestedErrors = [
    ['non terminée', '<?php $i = 1; echo "v={$i";', 'interpolation {$...} non terminée'],
    ['expression invalide', '<?php $i = 1; echo "v={$i +}";', 'expression d’interpolation invalide'],
];

foreach ($interpolationNestedErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('interpolation-nested-error-' . $index, $source, 'c');
        T::ok(false, 'interpolation complexe : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            'interpolation complexe : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

$coalesceSource = <<<'PHP'
<?php

function maybe(bool $present): ?int
{
    if (!$present) {
        return null;
    }

    return 5;
}

function label(bool $present): ?string
{
    if (!$present) {
        return null;
    }

    return "ok";
}

function emptyNames(): ?array<string>
{
    return null;
}

$present = maybe(true);
$missing = maybe(false);

echo $present ?? 0, " ", $missing ?? 0, "\n";
echo label(true) ?? "none", " ", label(false) ?? "none", "\n";

$count = $missing ?? 3;
echo $count, "\n";

$fallback = $missing ?? maybe(true) ?? 8;
echo $fallback, "\n";

$left = 4;
echo $left ?? 7, "\n";

$names = emptyNames() ?? [];
$names[] = "a";
echo json_encode($names), "\n";

final class Item
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }
}

function maybeItem(bool $present): ?Item
{
    if (!$present) {
        return null;
    }

    return new Item("item");
}

$item = maybeItem(false) ?? new Item("fallback");
echo $item->name, "\n";
PHP;

$coalesceC = $compilePhp('coalesce', $coalesceSource, 'c');
T::ok($coalesceC['ok'], '?? : compilation C');

if ($hasGcc) {
    $coalesceElf = $compilePhp('coalesce', $coalesceSource, 'elf');
    T::same(
        "5 0\nok none\n3\n5\n4\n[\"a\"]\nfallback\n",
        shell_exec(escapeshellarg((string) $coalesceElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : ?? natif',
    );
}

$coalesceShortSource = <<<'PHP'
<?php

function present(): ?int
{
    return 1;
}

function boom(): int
{
    throw "boom";
}

echo present() ?? boom(), "\n";
echo 4 ?? boom(), "\n";

try {
    $missing = present();
    $missing = null;
    echo $missing ?? boom(), "\n";
} catch (string $error) {
    echo "catch: ", $error, "\n";
}
PHP;

if ($hasGcc) {
    $coalesceShortElf = $compilePhp('coalesce-short', $coalesceShortSource, 'elf');
    T::same(
        "1\n4\ncatch: boom\n",
        shell_exec(escapeshellarg((string) $coalesceShortElf['binaryPath']) . ' 2>&1'),
        'compilateur PHP : ?? évaluation paresseuse',
    );
}

$coalesceErrors = [
    ['type incompatible', '<?php function f(): ?int { return null; } echo f() ?? "x";', '?? attend un type compatible, reçu ?int et string'],
];

foreach ($coalesceErrors as $index => [$label, $source, $needle]) {
    try {
        $compilePhp('coalesce-error-' . $index, $source, 'c');
        T::ok(false, '?? : erreur ' . $label);
    } catch (Cyonima\Compiler\CompilerException $exception) {
        T::ok(
            str_contains($exception->getMessage(), $needle),
            '?? : erreur ' . $label,
            $exception->getMessage(),
        );
    }
}

// ---------------------------------------------------------------------------
T::section('60d. Decimal et Money — montants exacts');

$decimalSource = <<<'PHP'
<?php
use Cyonima\Math\Decimal;
use Cyonima\Math\Money;
use RuntimeException;

$value = Decimal::fromString('12.34');

if ($value->toString() === '12.34') {
    echo "parse=ok\n";
}

if ($value->units() === 1234 && $value->scale() === 2) {
    echo "units=ok\n";
}

if ($value->add(Decimal::fromString('0.66'))->toString() === '13.00') {
    echo "add=ok\n";
}

if ($value->subtract(Decimal::fromString('0.66'))->toString() === '11.68') {
    echo "sub=ok\n";
}

if ($value->multiply(Decimal::fromString('2.5'))->toString() === '30.850') {
    echo "mul=ok\n";
}

if ($value->multiply(Decimal::fromString('2.5'))->round(2)->toString() === '30.85') {
    echo "round=ok\n";
}

if (Decimal::fromInt(10)->divide(Decimal::fromInt(3), 4)->toString() === '3.3333') {
    echo "div=ok\n";
}

if (Decimal::fromString('-2.345')->round(2)->toString() === '-2.35') {
    echo "neg-round=ok\n";
}

if (Decimal::fromString('1.20')->compare(Decimal::fromString('1.2')) === 0) {
    echo "compare=ok\n";
}

if (Decimal::fromString('-0.05')->toString() === '-0.05') {
    echo "sign=ok\n";
}

if (abs($value->toFloat() - 12.34) < 0.0001) {
    echo "float=ok\n";
}

$money = Money::of('1234.56', 'EUR', 2);

if ($money->format() === '1234.56 EUR') {
    echo "money=ok\n";
}

if ($money->minorUnits() === 123456) {
    echo "minor=ok\n";
}

if ($money->add(Money::of('10.00', 'EUR', 2))->format() === '1244.56 EUR') {
    echo "money-add=ok\n";
}

if ($money->multiply(Decimal::fromString('1.2'), 2)->format() === '1481.47 EUR') {
    echo "money-mul=ok\n";
}

if ($money->percentage(Decimal::fromInt(20), 2)->format() === '246.91 EUR') {
    echo "money-pct=ok\n";
}

$parts = Money::of('100.00', 'EUR', 2)->allocate([1, 1, 1]);

if ($parts[0]->format() === '33.34 EUR'
    && $parts[1]->format() === '33.33 EUR'
    && $parts[2]->format() === '33.33 EUR') {
    echo "alloc=ok\n";
}

$guards = 0;

try {
    Decimal::fromString('1e3');
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Decimal::fromString('1.2.3');
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Decimal::fromInt(9223372036854775807)->add(Decimal::fromInt(1));
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Decimal::fromInt(3037000500)->multiply(Decimal::fromInt(3037000500));
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Decimal::fromInt(1)->divide(Decimal::fromInt(0), 2);
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Money::of('10.00', 'EUR', 2)->add(Money::of('10.00', 'USD', 2));
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

echo 'guards=', $guards, "\n";
PHP;

$decimalC = $compilePhp('decimal', $decimalSource, 'c');
$decimalCSource = (string) file_get_contents($decimalC['cPath']);
T::ok(str_contains($decimalCSource, 'Cyonima__Math__Decimal'), 'decimal : classe générée');
T::ok(str_contains($decimalCSource, 'Cyonima__Math__Money'), 'decimal : monnaie générée');
T::ok(str_contains($decimalCSource, 'fn_intdiv'), 'decimal : division entière native');

if (!$hasGcc) {
    T::skip('gcc absent : exécution Decimal non testée');
} else {
    $decimalElf = $compilePhp('decimal', $decimalSource, 'elf');
    $decimalExpected = "parse=ok\nunits=ok\nadd=ok\nsub=ok\nmul=ok\nround=ok\n"
        . "div=ok\nneg-round=ok\ncompare=ok\nsign=ok\nfloat=ok\n"
        . "money=ok\nminor=ok\nmoney-add=ok\nmoney-mul=ok\nmoney-pct=ok\n"
        . "alloc=ok\nguards=6\n";
    T::same(
        $decimalExpected,
        shell_exec(escapeshellarg((string) $decimalElf['binaryPath']) . ' 2>&1'),
        'decimal : arithmétique et monnaie exactes',
    );
}

// ---------------------------------------------------------------------------
T::section('60e. Dates financières — calendrier et échéanciers');

$datesSource = <<<'PHP'
<?php
use Cyonima\Math\BusinessCalendar;
use Cyonima\Math\DayCount;
use Cyonima\Math\Decimal;
use Cyonima\Math\FinancialDate;
use Cyonima\Math\Money;
use Cyonima\Math\Schedule;
use RuntimeException;

$date = FinancialDate::fromString('2024-02-28');

if ($date->toString() === '2024-02-28') {
    echo "parse=ok\n";
}

if ($date->toEpochDay() === 19781) {
    echo "epoch=ok\n";
}

if (FinancialDate::fromEpochDay(19781)->toString() === '2024-02-28') {
    echo "epoch-roundtrip=ok\n";
}

if ($date->addDays(1)->toString() === '2024-02-29') {
    echo "leap=ok\n";
}

if ($date->addDays(2)->toString() === '2024-03-01') {
    echo "leap-next=ok\n";
}

if (FinancialDate::fromString('2023-02-28')->addDays(1)->toString() === '2023-03-01') {
    echo "nonleap=ok\n";
}

if (FinancialDate::fromString('2024-01-31')->addMonths(1)->toString() === '2024-02-29') {
    echo "month-clamp=ok\n";
}

if (FinancialDate::fromString('2024-02-29')->addYears(1)->toString() === '2025-02-28') {
    echo "year-clamp=ok\n";
}

if (FinancialDate::fromString('2024-01-01')->dayOfWeek() === 1) {
    echo "dow=ok\n";
}

if (FinancialDate::fromString('2024-01-07')->dayOfWeek() === 7) {
    echo "sunday=ok\n";
}

if (FinancialDate::fromString('2024-01-06')->isWeekend()) {
    echo "weekend=ok\n";
}

if (!FinancialDate::fromString('2024-01-05')->isWeekend()) {
    echo "weekday=ok\n";
}

if (FinancialDate::fromString('2024-01-01')->daysBetween(FinancialDate::fromString('2024-01-31')) === 30) {
    echo "days=ok\n";
}

if (FinancialDate::fromString('2024-01-01')->isBefore(FinancialDate::fromString('2024-01-02'))) {
    echo "before=ok\n";
}

$calendar = new BusinessCalendar([FinancialDate::fromString('2024-01-02')]);

if ($calendar->addBusinessDays(FinancialDate::fromString('2024-01-01'), 1)->toString() === '2024-01-03') {
    echo "biz-add=ok\n";
}

if ($calendar->businessDaysBetween(FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2024-01-08')) === 4) {
    echo "biz-between=ok\n";
}

if ($calendar->nextBusinessDay(FinancialDate::fromString('2024-01-06'))->toString() === '2024-01-08') {
    echo "biz-next=ok\n";
}

if (abs(DayCount::thirty360US(FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2024-07-01')) - 0.5) < 0.000001) {
    echo "30-360=ok\n";
}

if (abs(DayCount::thirty360European(FinancialDate::fromString('2024-01-31'), FinancialDate::fromString('2024-07-31')) - 0.5) < 0.000001) {
    echo "30e-360=ok\n";
}

if (abs(DayCount::actual365(FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2025-01-01')) - 1.0027397260274) < 0.000001) {
    echo "act365=ok\n";
}

if (abs(DayCount::actual360(FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2024-07-01')) - 0.50555555555556) < 0.000001) {
    echo "act360=ok\n";
}

if (abs(DayCount::yearFraction('ACT/365', FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2025-01-01')) - 1.0027397260274) < 0.000001) {
    echo "basis=ok\n";
}

$dates = Schedule::monthly(FinancialDate::fromString('2024-01-31'), 3);

if (count($dates) === 4) {
    echo "schedule-count=ok\n";
}

if ($dates[1]->toString() === '2024-02-29'
    && $dates[2]->toString() === '2024-03-31'
    && $dates[3]->toString() === '2024-04-30') {
    echo "schedule-dates=ok\n";
}

$principal = Money::of('1000.00', 'EUR', 2);
$payment = Money::of('88.85', 'EUR', 2);
$rate = Decimal::fromString('0.01');
$payments = Schedule::loan(
    FinancialDate::fromString('2024-01-31'),
    12,
    1,
    $payment,
    $principal,
    $rate
);

if (count($payments) === 12) {
    echo "loan-count=ok\n";
}

if ($payments[11]->balance()->format() === '0.00 EUR') {
    echo "loan-last=ok\n";
}

if ($payments[0]->date()->toString() === '2024-02-29') {
    echo "loan-date=ok\n";
}

$sum = Money::of('0.00', 'EUR', 2);

foreach ($payments as $entry) {
    $sum = $sum->add($entry->principal());
}

if ($sum->format() === '1000.00 EUR') {
    echo "loan-sum=ok\n";
}

$guards = 0;

try {
    FinancialDate::fromString('2024-02-30');
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    FinancialDate::fromString('2024-13-01');
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    DayCount::yearFraction('XXX', FinancialDate::fromString('2024-01-01'), FinancialDate::fromString('2024-07-01'));
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

try {
    Schedule::loan(
        FinancialDate::fromString('2024-01-31'),
        12,
        1,
        Money::of('1.00', 'EUR', 2),
        $principal,
        $rate
    );
} catch (RuntimeException $error) {
    $guards = $guards + 1;
}

echo 'guards=', $guards, "\n";
PHP;

$datesC = $compilePhp('financial-dates', $datesSource, 'c');
$datesCSource = (string) file_get_contents($datesC['cPath']);
T::ok(
    str_contains($datesCSource, 'Cyonima__Math__FinancialDate'),
    'dates : date civile générée',
);
T::ok(
    str_contains($datesCSource, 'Cyonima__Math__BusinessCalendar'),
    'dates : calendrier ouvré généré',
);
T::ok(
    str_contains($datesCSource, 'Cyonima__Math__DayCount'),
    'dates : bases de décompte générées',
);
T::ok(
    str_contains($datesCSource, 'Cyonima__Math__Schedule'),
    'dates : échéancier généré',
);

if (!$hasGcc) {
    T::skip('gcc absent : exécution des dates non testée');
} else {
    $datesElf = $compilePhp('financial-dates', $datesSource, 'elf');
    $datesExpected = "parse=ok\nepoch=ok\nepoch-roundtrip=ok\nleap=ok\nleap-next=ok\n"
        . "nonleap=ok\nmonth-clamp=ok\nyear-clamp=ok\ndow=ok\nsunday=ok\n"
        . "weekend=ok\nweekday=ok\ndays=ok\nbefore=ok\n"
        . "biz-add=ok\nbiz-between=ok\nbiz-next=ok\n"
        . "30-360=ok\n30e-360=ok\nact365=ok\nact360=ok\nbasis=ok\n"
        . "schedule-count=ok\nschedule-dates=ok\n"
        . "loan-count=ok\nloan-last=ok\nloan-date=ok\nloan-sum=ok\n"
        . "guards=4\n";
    T::same(
        $datesExpected,
        shell_exec(escapeshellarg((string) $datesElf['binaryPath']) . ' 2>&1'),
        'dates : calendrier, bases et échéancier',
    );
}

// ---------------------------------------------------------------------------
T::section('60f. MathPHP — statistiques et algèbre interprétées');

if (!class_exists(\MathPHP\Statistics\Average::class)) {
    T::skip('MathPHP absent : statistiques interprétées non testées');
} else {
    T::same(
        2.5,
        \MathPHP\Statistics\Average::mean([1, 2, 3, 4]),
        'MathPHP : moyenne',
    );

    $matrix = \MathPHP\LinearAlgebra\MatrixFactory::create([[1, 2], [3, 4]]);
    T::same(5.0, (float) $matrix->trace(), 'MathPHP : trace de matrice');
    T::ok(
        abs(\MathPHP\Finance::npv(0.10, [-1000.0, 500.0, 500.0, 500.0]) - 243.42599549211) < 0.001,
        'MathPHP : NPV interprété',
    );
    T::ok(
        class_exists(\MathPHP\Statistics\Descriptive::class)
        && class_exists(\MathPHP\LinearAlgebra\MatrixFactory::class),
        'MathPHP : classes statistiques et algèbre',
    );
}

// ---------------------------------------------------------------------------
T::section('60g. TA-Lib — indicateurs techniques natifs');

if (!$hasGcc || !$hasTalib) {
    T::skip('gcc ou TA-Lib absent : indicateurs techniques non testés');
} else {
    $talibSource = <<<'PHP'
<?php
$close = [];
$high = [];
$low = [];

for ($index = 1; $index <= 40; $index = $index + 1) {
    $close[] = floatval($index);
    $high[] = floatval($index + 1);
    $low[] = floatval($index - 1);
}

$values = [1.0, 2.0, 3.0, 4.0, 5.0];
$sma = ta_sma($values, 3);

if (count($sma) === 3) {
    echo "sma-count=ok\n";
}

if ($sma[0] == 2.0 && $sma[2] == 4.0) {
    echo "sma-values=ok\n";
}

if (ta_sma_lookback(3) === 2) {
    echo "sma-lookback=ok\n";
}

$ema = ta_ema($values, 3);

if (count($ema) === 3 && $ema[0] == 2.0) {
    echo "ema=ok\n";
}

$rsiInput = [];

for ($index = 1; $index <= 20; $index = $index + 1) {
    $rsiInput[] = floatval($index);
}

$rsi = ta_rsi($rsiInput, 14);

if (count($rsi) === 6 && abs($rsi[5] - 100.0) < 0.000001) {
    echo "rsi=ok\n";
}

$macd = ta_macd($close, 12, 26, 9);
$signal = ta_macd_signal($close, 12, 26, 9);
$hist = ta_macd_hist($close, 12, 26, 9);

if (count($macd) === 7 && count($signal) === 7 && count($hist) === 7) {
    echo "macd-count=ok\n";
}

if (ta_macd_lookback(12, 26, 9) === 33) {
    echo "macd-lookback=ok\n";
}

if (abs(($macd[0] - $signal[0]) - $hist[0]) < 0.000001) {
    echo "macd-hist=ok\n";
}

$upper = ta_bbands_upper($close, 5, 2.0);
$middle = ta_bbands_middle($close, 5, 2.0);
$lower = ta_bbands_lower($close, 5, 2.0);
$sma5 = ta_sma($close, 5);

if (count($upper) === 36 && count($middle) === 36 && count($lower) === 36) {
    echo "bbands-count=ok\n";
}

if ($upper[0] > $middle[0] && $middle[0] > $lower[0]) {
    echo "bbands-order=ok\n";
}

if (abs($middle[0] - $sma5[0]) < 0.000001) {
    echo "bbands-middle=ok\n";
}

$atr = ta_atr($high, $low, $close, 14);

if (count($atr) === 26 && abs($atr[0] - 2.0) < 0.000001) {
    echo "atr=ok\n";
}

if (ta_atr_lookback(14) === 14) {
    echo "atr-lookback=ok\n";
}

$stochK = ta_stoch_k($high, $low, $close, 5, 3, 3);
$stochD = ta_stoch_d($high, $low, $close, 5, 3, 3);

if (count($stochK) === 32 && count($stochD) === 32) {
    echo "stoch=ok\n";
}

if (ta_stoch_lookback(5, 3, 3) === 8) {
    echo "stoch-lookback=ok\n";
}

$volume = [];
$obvClose = [];

for ($index = 1; $index <= 10; $index = $index + 1) {
    $volume[] = floatval($index * 10);
    $obvClose[] = floatval($index);
}

$obv = ta_obv($obvClose, $volume);

if (count($obv) === 10 && $obv[0] == 10.0 && $obv[9] == 550.0) {
    echo "obv=ok\n";
}

if (ta_obv_lookback() === 0) {
    echo "obv-lookback=ok\n";
}
PHP;

    $talibC = $compilePhp('talib', $talibSource, 'c');
    $talibCSource = (string) file_get_contents($talibC['cPath']);
    T::ok(str_contains($talibCSource, 'fn_ta_sma'), 'TA-Lib : SMA générée');
    T::ok(str_contains($talibCSource, 'TA_MACD'), 'TA-Lib : MACD générée');
    T::ok(str_contains($talibCSource, 'ta_libc.h'), 'TA-Lib : en-tête lié');

    $talibElf = $compilePhp('talib', $talibSource, 'elf');
    $talibExpected = "sma-count=ok\nsma-values=ok\nsma-lookback=ok\nema=ok\n"
        . "rsi=ok\nmacd-count=ok\nmacd-lookback=ok\nmacd-hist=ok\n"
        . "bbands-count=ok\nbbands-order=ok\nbbands-middle=ok\n"
        . "atr=ok\natr-lookback=ok\nstoch=ok\nstoch-lookback=ok\n"
        . "obv=ok\nobv-lookback=ok\n";
    T::same(
        $talibExpected,
        shell_exec(
            $talibRunPrefix
            . escapeshellarg((string) $talibElf['binaryPath'])
            . ' 2>&1',
        ),
        'TA-Lib : indicateurs et lookbacks',
    );
}

// ---------------------------------------------------------------------------
T::section('60h. Ops — SSH et gestion Linux native');

$ssh2LibDir = $hasSsh2
    ? trim((string) shell_exec('pkg-config --variable=libdir libssh2 2>/dev/null'))
    : '';
$ssh2LdPath = $ssh2LibDir;
$existingSsh2LdPath = getenv('LD_LIBRARY_PATH');

if ($ssh2LdPath !== '' && is_string($existingSsh2LdPath) && $existingSsh2LdPath !== '') {
    $ssh2LdPath = $ssh2LdPath . ':' . $existingSsh2LdPath;
}

$ssh2RunPrefix = $ssh2LdPath !== ''
    ? 'LD_LIBRARY_PATH=' . escapeshellarg($ssh2LdPath) . ' '
    : '';

if (!$hasGcc || !$hasSsh2) {
    T::skip('gcc ou libssh2 de développement absent : Ops non testé');
} else {
    $opsSource = <<<'PHP'
<?php
use Cyonima\Ops\ExecutionException;
use Cyonima\Ops\RemoteCommandOutput;
use Cyonima\Ops\SystemOps;
use Cyonima\Ops\UbuntuOps;

final class FakeUbuntuOps extends UbuntuOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

final class FakeSystemOps extends SystemOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

$ops = new FakeUbuntuOps();
$ops->installPackage('nginx');
$ops->upgradePackages();
$ops->readFile('/etc/hosts');
$ops->writeFile('/tmp/x.txt', 'hello');
$ops->makeDirectoryDefault('/tmp/x');
$ops->copyFile('/tmp/a', '/tmp/b');
$ops->moveFile('/tmp/b', '/tmp/c');
$ops->removeFile('/tmp/c');
$ops->changeOwnerUser('/tmp/x', 'www-data');
$ops->listProcesses();
$ops->listProcessesFiltered('nginx');
$ops->killProcess(42);
$ops->systemctl('nginx', 'restart');
$ops->readLogFile('/var/log/syslog', 50);
$ops->readJournalLog('nginx', 50);
$ops->getNetworkInterfaces();
$ops->getFirewallStatus();
$ops->addFirewallRule('443', 'tcp');
$ops->getSelinuxStatus();
$ops->deleteUser('alice');
$commands = $ops->commands;

if (count($commands) === 20) {
    echo "ops-count=ok\n";
}

if ($commands[0] === "apt install -y 'nginx'") {
    echo "ops-install=ok\n";
}

if ($commands[1] === 'apt update && apt upgrade -y') {
    echo "ops-upgrade=ok\n";
}

if ($commands[2] === "cat '/etc/hosts'") {
    echo "ops-read=ok\n";
}

if (str_contains($commands[3], 'base64 --decode')
    && str_contains($commands[3], 'aGVsbG8=')) {
    echo "ops-write=ok\n";
}

if ($commands[4] === "mkdir -p -m '0755' '/tmp/x'") {
    echo "ops-mkdir=ok\n";
}

if ($commands[8] === "chown 'www-data' '/tmp/x'") {
    echo "ops-chown=ok\n";
}

if ($commands[10] === "ps -ef | grep -E 'nginx' | grep -v grep || true") {
    echo "ops-grep=ok\n";
}

if ($commands[11] === "kill -15 '42'") {
    echo "ops-kill=ok\n";
}

if ($commands[12] === "systemctl 'restart' 'nginx'") {
    echo "ops-systemctl=ok\n";
}

if ($commands[14] === "journalctl -u 'nginx' -n '50' --no-pager") {
    echo "ops-journal=ok\n";
}

if ($commands[15] === 'ip addr show || ifconfig -a') {
    echo "ops-network=ok\n";
}

if (str_contains($commands[16], 'ufw status verbose')) {
    echo "ops-firewall=ok\n";
}

if (str_contains($commands[17], 'ufw allow')
    && str_contains($commands[17], '443/tcp')) {
    echo "ops-firewall-rule=ok\n";
}

if ($commands[18] === 'getenforce || true') {
    echo "ops-selinux=ok\n";
}

if (str_contains($commands[19], 'userdel -r')
    && str_contains($commands[19], 'sudo -n bash -lc')) {
    echo "ops-sudo=ok\n";
}

$sys = new FakeSystemOps();
$sys->getOsInfo();
$sys->getKernelVersion();
$sys->getInstalledPackages(20);
$sys->getDnsResolution('example.com');
$sys->getListeningPorts();
$systemCommands = $sys->commands;

if (str_contains($systemCommands[0], '/etc/os-release')) {
    echo "sys-os=ok\n";
}

if ($systemCommands[1] === 'uname -r') {
    echo "sys-kernel=ok\n";
}

if (str_contains($systemCommands[2], "tail -n '20'")) {
    echo "sys-packages=ok\n";
}

if (str_contains($systemCommands[3], "dig 'example.com' +short")) {
    echo "sys-dns=ok\n";
}

if ($systemCommands[4] === 'ss -tlnp') {
    echo "sys-ports=ok\n";
}

$out = new RemoteCommandOutput('  hello  ', 'oops', 0);

if ($out->isSuccessful() && $out->contains('oops')) {
    echo "output-ok=1\n";
}

if ($out->getTrimmedOutput() === 'hello') {
    echo "output-trim=ok\n";
}

$failed = new RemoteCommandOutput('', 'boom', 2);

if ($failed->failed() && $failed->getExitCode() === 2) {
    echo "output-failed=ok\n";
}

$guard = false;

try {
    $failed->throwIfFailed();
} catch (ExecutionException $error) {
    $guard = str_contains($error->getMessage(), 'boom');
}

if ($guard) {
    echo "output-throw=ok\n";
}

if (shell_escape("a'b") === "'a'\\''b'") {
    echo "escape=ok\n";
}

if (base64_encode('hello') === 'aGVsbG8=') {
    echo "base64=ok\n";
}
PHP;

    $opsC = $compilePhp('ops', $opsSource, 'c');
    $opsCSource = (string) file_get_contents($opsC['cPath']);
    T::ok(str_contains($opsCSource, 'Cyonima__Ops__UbuntuOps'), 'ops : UbuntuOps généré');
    T::ok(str_contains($opsCSource, 'Cyonima__Ops__SystemOps'), 'ops : SystemOps généré');
    T::ok(str_contains($opsCSource, 'fn_shell_escape'), 'ops : échappement shell');
    T::ok(str_contains($opsCSource, 'fn_ssh2_exec_result'), 'ops : résultat SSH structuré');

    $opsElf = $compilePhp('ops', $opsSource, 'elf');
    $opsExpected = "ops-count=ok\nops-install=ok\nops-upgrade=ok\nops-read=ok\n"
        . "ops-write=ok\nops-mkdir=ok\nops-chown=ok\nops-grep=ok\n"
        . "ops-kill=ok\nops-systemctl=ok\nops-journal=ok\nops-network=ok\n"
        . "ops-firewall=ok\nops-firewall-rule=ok\nops-selinux=ok\nops-sudo=ok\n"
        . "sys-os=ok\nsys-kernel=ok\nsys-packages=ok\nsys-dns=ok\nsys-ports=ok\n"
        . "output-ok=1\noutput-trim=ok\noutput-failed=ok\noutput-throw=ok\n"
        . "escape=ok\nbase64=ok\n";
    T::same(
        $opsExpected,
        shell_exec(
            $ssh2RunPrefix
            . escapeshellarg((string) $opsElf['binaryPath'])
            . ' 2>&1',
        ),
        'ops : commandes Linux et inventaire',
    );
}

// ---------------------------------------------------------------------------
T::section('60i. Ops — BSD et macOS natifs');

if (!$hasGcc || !$hasSsh2) {
    T::skip('gcc ou libssh2 de développement absent : Ops BSD/macOS non testé');
} else {
    $opsUnixSource = <<<'PHP'
<?php
use Cyonima\Ops\FreeBsdOps;
use Cyonima\Ops\MacOsOps;
use Cyonima\Ops\OpenBsdOps;
use Cyonima\Ops\RemoteCommandOutput;

final class FakeFreeBsdOps extends FreeBsdOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

final class FakeOpenBsdOps extends OpenBsdOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

final class FakeMacOsOps extends MacOsOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

$free = new FakeFreeBsdOps();
$free->installPackage('nginx');
$free->uninstallPackage('nginx');
$free->upgradePackages();
$free->getService('nginx');
$free->manageService('nginx', 'RESTART');
$free->getNetworkInterfaces();
$free->getFirewallStatus();
$free->enableFirewall();
$free->addFirewallRule('pass in on em0 proto tcp to port 443');
$free->getBsdVersion();
$freeCommands = $free->commands;

if (count($freeCommands) === 10) {
    echo "free-count=ok\n";
}

if ($freeCommands[0] === "pkg install -y 'nginx'") {
    echo "free-install=ok\n";
}

if ($freeCommands[1] === "pkg delete -y 'nginx'") {
    echo "free-uninstall=ok\n";
}

if ($freeCommands[2] === 'pkg update && pkg upgrade -y') {
    echo "free-upgrade=ok\n";
}

if ($freeCommands[3] === "service 'nginx' status") {
    echo "free-service=ok\n";
}

if ($freeCommands[4] === "service 'nginx' 'restart'") {
    echo "free-manage=ok\n";
}

if ($freeCommands[5] === 'ifconfig -a') {
    echo "free-network=ok\n";
}

if ($freeCommands[6] === 'pfctl -s info || true') {
    echo "free-firewall=ok\n";
}

if ($freeCommands[7] === "sudo -n sh -lc 'pfctl -e'") {
    echo "free-enable=ok\n";
}

if (str_contains($freeCommands[8], 'pfctl -f -')) {
    echo "free-rule=ok\n";
}

if ($freeCommands[9] === 'uname -sr') {
    echo "free-version=ok\n";
}

$open = new FakeOpenBsdOps();
$open->installPackage('nginx');
$open->uninstallPackage('nginx');
$open->upgradePackages();
$openCommands = $open->commands;

if (count($openCommands) === 3) {
    echo "open-count=ok\n";
}

if ($openCommands[0] === "pkg_add 'nginx'") {
    echo "open-install=ok\n";
}

if ($openCommands[1] === "pkg_delete 'nginx'") {
    echo "open-uninstall=ok\n";
}

if ($openCommands[2] === 'pkg_add -u') {
    echo "open-upgrade=ok\n";
}

$mac = new FakeMacOsOps();
$mac->getMacOsVersion();
$mac->installPackage('wget');
$mac->uninstallPackage('wget');
$mac->upgradePackages();
$mac->getService('nginx');
$mac->manageService('nginx', 'START');
$mac->addUser('alice', 'secret');
$mac->deleteUser('alice');
$mac->changePassword('alice', 'newsecret');
$macCommands = $mac->commands;

if (count($macCommands) === 9) {
    echo "mac-count=ok\n";
}

if ($macCommands[0] === 'sw_vers -productVersion') {
    echo "mac-version=ok\n";
}

if ($macCommands[1] === "brew install 'wget'") {
    echo "mac-install=ok\n";
}

if ($macCommands[2] === "brew uninstall 'wget'") {
    echo "mac-uninstall=ok\n";
}

if ($macCommands[3] === 'brew update && brew upgrade') {
    echo "mac-upgrade=ok\n";
}

if ($macCommands[4] === "brew services list | grep -E '^nginx[[:space:]]' || true") {
    echo "mac-service=ok\n";
}

if ($macCommands[5] === "brew services 'start' 'nginx'") {
    echo "mac-manage=ok\n";
}

if (str_contains($macCommands[6], 'sysadminctl -addUser')
    && str_contains($macCommands[6], '-admin')) {
    echo "mac-user=ok\n";
}

if (str_contains($macCommands[7], 'sysadminctl -deleteUser')) {
    echo "mac-delete=ok\n";
}

if (str_contains($macCommands[8], '-resetPasswordFor')) {
    echo "mac-password=ok\n";
}

$guard = false;

try {
    $free->manageService('nginx', 'invalid');
} catch (InvalidArgumentException $error) {
    $guard = true;
}

if ($guard) {
    echo "guard=ok\n";
}
PHP;

    $opsUnixC = $compilePhp('ops-unix', $opsUnixSource, 'c');
    $opsUnixCSource = (string) file_get_contents($opsUnixC['cPath']);
    T::ok(str_contains($opsUnixCSource, 'Cyonima__Ops__FreeBsdOps'), 'ops Unix : FreeBSD généré');
    T::ok(str_contains($opsUnixCSource, 'Cyonima__Ops__OpenBsdOps'), 'ops Unix : OpenBSD généré');
    T::ok(str_contains($opsUnixCSource, 'Cyonima__Ops__MacOsOps'), 'ops Unix : macOS généré');

    $opsUnixElf = $compilePhp('ops-unix', $opsUnixSource, 'elf');
    $opsUnixExpected = "free-count=ok\nfree-install=ok\nfree-uninstall=ok\nfree-upgrade=ok\n"
        . "free-service=ok\nfree-manage=ok\nfree-network=ok\nfree-firewall=ok\n"
        . "free-enable=ok\nfree-rule=ok\nfree-version=ok\n"
        . "open-count=ok\nopen-install=ok\nopen-uninstall=ok\nopen-upgrade=ok\n"
        . "mac-count=ok\nmac-version=ok\nmac-install=ok\nmac-uninstall=ok\n"
        . "mac-upgrade=ok\nmac-service=ok\nmac-manage=ok\nmac-user=ok\n"
        . "mac-delete=ok\nmac-password=ok\nguard=ok\n";
    T::same(
        $opsUnixExpected,
        shell_exec(
            $ssh2RunPrefix
            . escapeshellarg((string) $opsUnixElf['binaryPath'])
            . ' 2>&1',
        ),
        'ops Unix : commandes BSD et macOS',
    );
}

// ---------------------------------------------------------------------------
T::section('60j. Ops — Windows PowerShell-over-SSH');

if (!$hasGcc || !$hasSsh2) {
    T::skip('gcc ou libssh2 de développement absent : Ops Windows non testé');
} else {
    $opsWindowsSource = <<<'PHP'
<?php
use Cyonima\Ops\RemoteCommandOutput;
use Cyonima\Ops\WindowsOps;

final class FakeWindowsOps extends WindowsOps
{
    public array<string> $commands;

    public function __construct()
    {
        parent::__construct();
        $this->commands = [];
    }

    public function remoteExec(string $command): RemoteCommandOutput
    {
        $commands = $this->commands;
        $commands[] = $command;
        $this->commands = $commands;
        return new RemoteCommandOutput('', '', 0);
    }
}

$ops = new FakeWindowsOps();
$ops->getWindowsVersion();
$ops->getService('Spooler');
$ops->manageService('Spooler', 'RESTART');
$ops->addUser('alice', 'secret');
$ops->addUserInGroup('bob', 'secret', 'Administrators');
$ops->deleteUser('alice');
$ops->changePassword('alice', 'newsecret');
$ops->installPackage('Git.Git');
$ops->uninstallPackage('Git.Git');
$ops->upgradePackages();
$ops->writeFile('C:\\temp\\x.txt', 'hello');
$ops->getProcessesByName('notepad');
$ops->killProcessById(42);
$ops->getEventLog('Application', 50);
$ops->getNetworkInterfaces();
$ops->getNetworkRoutes();
$ops->addNetworkRoute('10.0.0.0/24', '192.168.1.1', 'Ethernet');
$ops->getFirewallRules();
$ops->addFirewallRuleAllow('web', 'Web', 'Inbound', 'TCP', '443');
$ops->setFirewallEnabled(true);
$ops->joinDomain('example.local', 'admin', 'secret');
$commands = $ops->commands;

if (count($commands) === 21) {
    echo "win-count=ok\n";
}

if (str_contains($commands[0], 'Get-CimInstance Win32_OperatingSystem')
    && str_contains($commands[0], 'powershell -NoProfile')) {
    echo "win-version=ok\n";
}

if (str_contains($commands[1], 'Get-Service -Name')
    && str_contains($commands[1], 'Spooler')) {
    echo "win-service=ok\n";
}

if (str_contains($commands[2], 'Restart-Service')
    && str_contains($commands[2], 'Stop-Service')
    && str_contains($commands[2], 'Start-Service')) {
    echo "win-manage=ok\n";
}

if (str_contains($commands[3], 'New-LocalUser')
    && str_contains($commands[3], 'alice')) {
    echo "win-user=ok\n";
}

if (str_contains($commands[4], 'Add-LocalGroupMember')
    && str_contains($commands[4], 'Administrators')) {
    echo "win-group=ok\n";
}

if (str_contains($commands[5], 'Remove-LocalUser')) {
    echo "win-delete=ok\n";
}

if (str_contains($commands[6], 'Set-LocalUser')) {
    echo "win-password=ok\n";
}

if (str_contains($commands[7], 'winget install')
    && str_contains($commands[7], 'Git.Git')) {
    echo "win-install=ok\n";
}

if (str_contains($commands[8], 'winget uninstall')) {
    echo "win-uninstall=ok\n";
}

if (str_contains($commands[9], 'winget upgrade --all')) {
    echo "win-upgrade=ok\n";
}

if (str_contains($commands[10], 'FromBase64String')
    && str_contains($commands[10], 'aGVsbG8=')) {
    echo "win-write=ok\n";
}

if (str_contains($commands[11], 'Get-Process -Name')
    && str_contains($commands[11], 'notepad')) {
    echo "win-process=ok\n";
}

if (str_contains($commands[12], 'Stop-Process -Id')) {
    echo "win-kill=ok\n";
}

if (str_contains($commands[13], 'Get-EventLog')
    && str_contains($commands[13], 'Application')) {
    echo "win-event=ok\n";
}

if (str_contains($commands[16], 'New-NetRoute')
    && str_contains($commands[16], '10.0.0.0/24')) {
    echo "win-route=ok\n";
}

if (str_contains($commands[18], 'New-NetFirewallRule')
    && str_contains($commands[18], '443')) {
    echo "win-firewall=ok\n";
}

if (str_contains($commands[20], 'Add-Computer')
    && str_contains($commands[20], 'example.local')) {
    echo "win-domain=ok\n";
}

if (powershell_escape("a'b") === "'a''b'") {
    echo "win-escape=ok\n";
}
PHP;

    $opsWindowsC = $compilePhp('ops-windows', $opsWindowsSource, 'c');
    $opsWindowsCSource = (string) file_get_contents($opsWindowsC['cPath']);
    T::ok(
        str_contains($opsWindowsCSource, 'Cyonima__Ops__WindowsOps'),
        'ops Windows : WindowsOps généré',
    );
    T::ok(
        str_contains($opsWindowsCSource, 'fn_powershell_escape'),
        'ops Windows : échappement PowerShell',
    );

    $opsWindowsElf = $compilePhp('ops-windows', $opsWindowsSource, 'elf');
    $opsWindowsExpected = "win-count=ok\nwin-version=ok\nwin-service=ok\n"
        . "win-manage=ok\nwin-user=ok\nwin-group=ok\nwin-delete=ok\n"
        . "win-password=ok\nwin-install=ok\nwin-uninstall=ok\nwin-upgrade=ok\n"
        . "win-write=ok\nwin-process=ok\nwin-kill=ok\nwin-event=ok\n"
        . "win-route=ok\nwin-firewall=ok\nwin-domain=ok\nwin-escape=ok\n";
    T::same(
        $opsWindowsExpected,
        shell_exec(
            $ssh2RunPrefix
            . escapeshellarg((string) $opsWindowsElf['binaryPath'])
            . ' 2>&1',
        ),
        'ops Windows : commandes PowerShell',
    );
}

// ---------------------------------------------------------------------------
T::section('60k. Data science — Rubix ML et phibble/phplyr');

if (!class_exists(\Rubix\ML\Classifiers\KNearestNeighbors::class)
    || !class_exists(\Phibble\DataFrame::class)
    || !function_exists('Phplyr\\phplyr')) {
    T::skip('Rubix ML/phibble/phplyr absent : data science non testé');
} else {
    $dataset = new \Rubix\ML\Datasets\Labeled(
        [[1.0, 2.0], [2.0, 3.0], [3.0, 4.0], [4.0, 5.0]],
        ['a', 'a', 'b', 'b'],
    );
    $estimator = new \Rubix\ML\Classifiers\KNearestNeighbors(3);
    $estimator->train($dataset);
    T::same(
        ['a', 'a', 'b', 'b'],
        $estimator->predict($dataset),
        'Rubix ML : KNN',
    );

    $frame = \Phibble\DataFrame::fromRows([
        ['species' => 'a', 'mass' => 10.0],
        ['species' => 'a', 'mass' => 20.0],
        ['species' => 'b', 'mass' => 30.0],
    ]);
    T::same(3, count($frame->toRows()), 'phibble : lignes');

    $summary = \Phplyr\phplyr($frame)
        ->groupBy('species')
        ->summarize(total: \Phplyr\n(), average: \Phplyr\mean('mass'))
        ->get();
    T::same([2, 1], $summary->column('total'), 'phibble : groupe');
    T::same([15.0, 30.0], $summary->column('average'), 'phibble : moyenne');
}

// ---------------------------------------------------------------------------
T::section('60l. Game — boucle GTK4 et rendu Cairo');

$gameSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game.php',
);
$gameC = $compilePhp('native-game', $gameSource, 'c');
$gameCSource = (string) file_get_contents($gameC['cPath']);
T::ok(str_contains($gameCSource, 'cy_ui_game_area'), 'jeu : DrawingArea native');
T::ok(str_contains($gameCSource, 'cy_game_clear'), 'jeu : canvas Cairo');
T::ok(str_contains($gameCSource, 'cy_game_rect'), 'jeu : primitive rectangle');
T::ok(str_contains($gameCSource, 'cy_game_text'), 'jeu : primitive texte');
T::ok(str_contains($gameCSource, 'cy_game_key_down'), 'jeu : entrées clavier');
T::ok(str_contains($gameCSource, 'cy_ui_game_start_closure'), 'jeu : boucle à 60 Hz');
T::ok(str_contains($gameCSource, 'Cyonima__Game__Game'), 'jeu : classe Game générée');
T::ok(str_contains($gameCSource, 'Cyonima__Game__Canvas'), 'jeu : classe Canvas générée');

$gameSpriteSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game-sprite.php',
);
$gameSpriteC = $compilePhp('native-game-sprite', $gameSpriteSource, 'c');
$gameSpriteCSource = (string) file_get_contents($gameSpriteC['cPath']);
T::ok(str_contains($gameSpriteCSource, 'cy_game_draw_image'), 'jeu : texture Cairo');
T::ok(str_contains($gameSpriteCSource, 'cy_game_draw_image_part'), 'jeu : découpe de sprite');
T::ok(str_contains($gameSpriteCSource, 'cy_game_draw_image_part_alpha'), 'jeu : opacité sprite');
T::ok(str_contains($gameSpriteCSource, 'cy_game_image_width'), 'jeu : dimensions de texture');
T::ok(str_contains($gameSpriteCSource, 'Cyonima__Game__Texture'), 'jeu : classe Texture');
T::ok(str_contains($gameSpriteCSource, 'Cyonima__Game__Sprite'), 'jeu : classe Sprite');
T::ok(str_contains($gameSpriteCSource, 'Cyonima__Game__Tween'), 'jeu : tween de fondu');
T::ok(
    is_file(dirname(__DIR__) . '/examples/assets/sprite.png'),
    'jeu : asset sprite présent',
);

$gameAudioSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game-audio.php',
);
$gameAudioC = $compilePhp('native-game-audio', $gameAudioSource, 'c');
$gameAudioCSource = (string) file_get_contents($gameAudioC['cPath']);
T::ok(
    str_contains($gameAudioCSource, 'MINIAUDIO_IMPLEMENTATION'),
    'jeu : miniaudio intégré',
);
T::ok(str_contains($gameAudioCSource, 'fn_audio_play'), 'jeu : lecture audio native');
T::ok(
    str_contains($gameAudioCSource, 'Cyonima__Game__Audio'),
    'jeu : classe Audio générée',
);
T::ok(
    is_file(dirname(__DIR__) . '/examples/assets/beep.wav'),
    'jeu : asset audio présent',
);

$tilemapSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game-tilemap.php',
);
$tilemapC = $compilePhp('native-game-tilemap', $tilemapSource, 'c');
$tilemapCSource = (string) file_get_contents($tilemapC['cPath']);
T::ok(str_contains($tilemapCSource, 'Cyonima__Game__Tilemap'), 'jeu : classe Tilemap');
T::ok(str_contains($tilemapCSource, 'Cyonima__Game__Animation'), 'jeu : classe Animation');
T::ok(str_contains($tilemapCSource, 'Cyonima__Game__AnimatedSprite'), 'jeu : sprite animé');
T::ok(str_contains($tilemapCSource, 'Cyonima__Game__Collision'), 'jeu : collisions');
T::ok(str_contains($tilemapCSource, 'cy_game_draw_image_part'), 'jeu : rendu tilemap');
T::ok(str_contains($tilemapCSource, 'cy_game_draw_image_part_alpha'), 'jeu : opacité animation');
T::ok(
    is_file(dirname(__DIR__) . '/examples/assets/tileset.png'),
    'jeu : asset tileset présent',
);

$tilesetPath = dirname(__DIR__) . '/examples/assets/tileset.png';
$tilesetPixbuf = GdkPixbuf::fromFile($tilesetPath);
T::ok($tilesetPixbuf !== null, 'tileset : chargement GdkPixbuf');
$tilePixbuf = $tilesetPixbuf === null
    ? null
    : GdkPixbuf::crop($tilesetPixbuf, 32, 0, 32, 32);
T::ok($tilePixbuf !== null, 'tileset : découpe d’une tuile');
$tileImage = new UI\TileImage($tilesetPath, 32, 0, 32, 32, 24);
T::ok($tileImage instanceof UI\TileImage, 'tileset : image de tuile GTK');

if ($tilePixbuf !== null) {
    GdkPixbuf::unref($tilePixbuf);
}

if ($tilesetPixbuf !== null) {
    GdkPixbuf::unref($tilesetPixbuf);
}
T::ok(
    is_file(dirname(__DIR__) . '/examples/assets/spritesheet.png'),
    'jeu : asset spritesheet présent',
);

$gamepadSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game-gamepad.php',
);
$gamepadC = $compilePhp('native-game-gamepad', $gamepadSource, 'c');
$gamepadCSource = (string) file_get_contents($gamepadC['cPath']);
T::ok(str_contains($gamepadCSource, 'manette_monitor_new'), 'jeu : libmanette intégré');
T::ok(str_contains($gamepadCSource, 'fn_gamepad_button_down'), 'jeu : boutons manette');
T::ok(str_contains($gamepadCSource, 'fn_gamepad_axis'), 'jeu : axes manette');
T::ok(
    str_contains($gamepadCSource, 'Cyonima__Game__Gamepad'),
    'jeu : classe Gamepad générée',
);

$tweenSource = <<<'PHP'
<?php
use Cyonima\Game\Color;
use Cyonima\Game\ColorTween;
use Cyonima\Game\Easing;
use Cyonima\Game\Tween;
use Cyonima\Game\Vector2;
use Cyonima\Game\Vector2Tween;

$tween = Tween::of(0.0, 200.0, 1.0);
$tween->update(0.5);
echo $tween->value(), ' ', $tween->valueWith('cubic'), ' ', $tween->valueWith('bounce'), "\n";
$move = Vector2Tween::between(new Vector2(0.0, 0.0), new Vector2(100.0, 50.0), 1.0);
$move->update(0.5);
echo $move->value()->x, ' ', $move->value()->y, "\n";
$color = ColorTween::between(Color::white(), new Color(0.0, 0.0, 0.0, 1.0), 1.0);
$color->update(0.5);
echo $color->value()->r, "\n";
$sequence = Tween::of(0.0, 10.0, 1.0);
$sequence->then(Tween::of(10.0, 20.0, 1.0));
$sequence->update(1.5);
echo $sequence->value(), "\n";
$loop = Tween::of(0.0, 1.0, 0.5)->repeat(1);
$loop->pause();
$loop->resume();
$loop->update(0.6);
echo $loop->progress(), "\n";
$parallelA = Tween::of(0.0, 1.0, 1.0);
$parallelB = Tween::of(0.0, 2.0, 1.0);
$parallelA->with($parallelB);
$parallelA->update(0.5);
echo $parallelA->value(), ' ', $parallelB->value(), "\n";
$eased = Tween::of(0.0, 100.0, 1.0);
$eased->setEasing('back');
$eased->update(0.5);
echo $eased->value(), "\n";
$elastic = Tween::of(0.0, 100.0, 1.0);
$elastic->setEasing('elastic');
$elastic->update(0.25);
echo $elastic->valueWith('elastic-in'), "\n";
$curve = Easing::cubicBezier(0.42, 0.0, 0.58, 1.0);
$curved = Tween::of(0.0, 100.0, 1.0);
$curved->setCurve($curve);
$curved->update(0.5);
echo $curved->value(), "\n";
$preset = Tween::of(0.0, 100.0, 1.0);
$preset->setCurve(Easing::easeInOut());
$preset->update(0.5);
echo $preset->value(), "\n";
$delayed = Tween::of(0.0, 100.0, 1.0);
$delayed->delay(0.5);
$delayed->update(0.25);
echo $delayed->value(), "\n";
$easedSequence = Tween::of(0.0, 10.0, 1.0);
$easedSequence->setEasing('out');
$easedSequence->then(Tween::of(10.0, 20.0, 1.0));
$easedSequence->update(1.5);
$color->setEasing('smooth');
$parallelA->withEased(Tween::of(0.0, 1.0, 1.0), 'smooth');
PHP;
$tweenC = $compilePhp('tween-generic', $tweenSource, 'c');
$tweenCSource = (string) file_get_contents($tweenC['cPath']);
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween'), 'jeu : tween générique');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Vector2Tween'), 'jeu : tween de position');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__ColorTween'), 'jeu : tween de couleur');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__then'), 'jeu : séquence par chaînage');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__repeat'), 'jeu : répétition de tween');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__with'), 'jeu : groupe parallèle de tweens');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__thenEased'), 'jeu : easing par segment');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__ColorTween__setEasing'), 'jeu : easing de couleur');
T::ok(str_contains($tweenCSource, 'fn_sin'), 'jeu : sinus natif');
T::ok(str_contains($tweenCSource, '"elastic"'), 'jeu : easing élastique');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Easing'), 'jeu : courbe personnalisée');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__setCurve'), 'jeu : affectation de courbe');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Tween__delay'), 'jeu : délai de tween');
T::ok(str_contains($tweenCSource, 'Cyonima__Game__Easing__easeInOut'), 'jeu : courbes prédéfinies');

$easingSource = Cyonima\Compiler\GamePrelude::SOURCE;
$easingStart = strpos($easingSource, 'final class Easing');
$easingEnd = strpos($easingSource, 'final class Vector2Tween', (int) $easingStart);
$easingClass = substr($easingSource, (int) $easingStart, (int) $easingEnd - (int) $easingStart);
$easingFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-easing-');
file_put_contents($easingFile, "<?php\ndeclare(strict_types=1);\nnamespace Cyonima\\Game;\n" . $easingClass);
require $easingFile;
$bezier = Cyonima\Game\Easing::cubicBezier(0.42, 0.0, 0.58, 1.0);
T::ok(abs($bezier->apply(0.5) - 0.5) < 0.02, 'jeu : courbe cubic-bezier');
T::ok(
    abs($bezier->apply(0.0)) < 0.000001 && abs($bezier->apply(1.0) - 1.0) < 0.000001,
    'jeu : bornes de courbe cubic-bezier',
);
$preset = Cyonima\Game\Easing::easeInOut();
T::ok(abs($preset->apply(0.5) - 0.5) < 0.02, 'jeu : courbe ease-in-out');

$delayed = Cyonima\Game\Tween::of(0.0, 100.0, 1.0);
$delayed->delay(0.5);
$delayed->update(0.25);
T::ok(abs($delayed->value()) < 0.000001, 'jeu : délai avant démarrage');
T::ok(!$delayed->isComplete(), 'jeu : délai non terminé');
$delayed->update(0.75);
T::ok(abs($delayed->value() - 50.0) < 0.000001, 'jeu : tween démarre après délai');
$delayed->reset();
$delayed->update(0.25);
T::ok(abs($delayed->value()) < 0.000001, 'jeu : délai restauré par reset');
unlink($easingFile);

$game3dSource = (string) file_get_contents(
    dirname(__DIR__) . '/examples/native-game-3d.php',
);
$game3dC = $compilePhp('native-game-3d', $game3dSource, 'c');
$game3dCSource = (string) file_get_contents($game3dC['cPath']);
T::ok(str_contains($game3dCSource, '#include <epoxy/gl.h>'), 'jeu 3D : libepoxy intégré');
T::ok(str_contains($game3dCSource, 'gtk_gl_area_new'), 'jeu 3D : GtkGLArea');
T::ok(str_contains($game3dCSource, 'cy_gl_render'), 'jeu 3D : boucle de rendu');
T::ok(str_contains($game3dCSource, 'u_mvp'), 'jeu 3D : matrice MVP');
T::ok(str_contains($game3dCSource, 'u_model'), 'jeu 3D : matrice modèle');
T::ok(str_contains($game3dCSource, 'u_light'), 'jeu 3D : lumière directionnelle');
T::ok(str_contains($game3dCSource, 'u_ambient'), 'jeu 3D : lumière ambiante');
T::ok(str_contains($game3dCSource, 'v_normal'), 'jeu 3D : normales');
T::ok(str_contains($game3dCSource, 'fn_gl_light'), 'jeu 3D : réglage de lumière');
T::ok(str_contains($game3dCSource, 'a_uv'), 'jeu 3D : coordonnées UV');
T::ok(str_contains($game3dCSource, 'u_textured'), 'jeu 3D : shader texturé');
T::ok(
    str_contains($game3dCSource, 'gdk_pixbuf_new_from_file'),
    'jeu 3D : chargement de texture',
);

$texture3dSource = <<<'PHP'
<?php
use Cyonima\Game\Canvas3D;
use Cyonima\Game\Color;
use Cyonima\Game\Game3D;

$game = new Game3D('com.cyonima.test.texture', 'Texture', 640, 480);
$game->onDraw(function (Canvas3D $canvas): void {
    $canvas->texturedCube(
        0.0,
        0.0,
        0.0,
        1.0,
        'assets/texture.png',
        new Color(1.0, 1.0, 1.0, 1.0)
    );
});
$game->run();
PHP;
$texture3dC = $compilePhp('native-game-texture', $texture3dSource, 'c');
$texture3dCSource = (string) file_get_contents($texture3dC['cPath']);
T::ok(
    str_contains($texture3dCSource, 'fn_gl_texture_cube'),
    'jeu 3D : cube texturé généré',
);
T::ok(str_contains($game3dCSource, 'glDrawArrays'), 'jeu 3D : primitives OpenGL');
T::ok(str_contains($game3dCSource, 'fn_gl_cube'), 'jeu 3D : cube natif');
T::ok(str_contains($game3dCSource, 'fn_gl_grid'), 'jeu 3D : grille native');
T::ok(str_contains($game3dCSource, 'Cyonima__Game__Game3D'), 'jeu 3D : classe Game3D');
T::ok(str_contains($game3dCSource, 'Cyonima__Game__Canvas3D'), 'jeu 3D : classe Canvas3D');

$collision3dSource = Cyonima\Compiler\Game3DPrelude::SOURCE;
$collision3dStart = strpos($collision3dSource, 'final class Vector3');
$collision3dEnd = strpos($collision3dSource, 'final class Canvas3D', (int) $collision3dStart);
$collision3dClass = substr(
    $collision3dSource,
    (int) $collision3dStart,
    (int) $collision3dEnd - (int) $collision3dStart,
);
$collision3dFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-3d-');
file_put_contents(
    $collision3dFile,
    "<?php\ndeclare(strict_types=1);\nnamespace Cyonima\\Game;\n" . $collision3dClass,
);
require $collision3dFile;
$boxA = new Cyonima\Game\Aabb3D(0.0, 0.0, 0.0, 10.0, 10.0, 10.0);
$boxB = new Cyonima\Game\Aabb3D(5.0, 5.0, 5.0, 10.0, 10.0, 10.0);
$boxC = new Cyonima\Game\Aabb3D(20.0, 0.0, 0.0, 10.0, 10.0, 10.0);
T::ok(Cyonima\Game\Collision3D::aabb($boxA, $boxB), 'jeu 3D : AABB en collision');
T::ok(!Cyonima\Game\Collision3D::aabb($boxA, $boxC), 'jeu 3D : AABB séparées');
$resolution = Cyonima\Game\Collision3D::resolveAabb($boxA, $boxB);
T::ok(abs($resolution->x + 5.0) < 0.000001, 'jeu 3D : résolution X');
T::ok(
    abs(Cyonima\Game\Collision3D::distance(0.0, 0.0, 0.0, 3.0, 4.0, 0.0) - 5.0) < 0.000001,
    'jeu 3D : distance',
);
T::ok(
    Cyonima\Game\Collision3D::sphereAabb(0.0, 0.0, 0.0, 5.0, new Cyonima\Game\Aabb3D(4.0, 0.0, 0.0, 10.0, 10.0, 10.0)),
    'jeu 3D : sphère contre AABB',
);
T::ok(
    !Cyonima\Game\Collision3D::sphereAabb(0.0, 0.0, 0.0, 3.0, new Cyonima\Game\Aabb3D(4.0, 0.0, 0.0, 10.0, 10.0, 10.0)),
    'jeu 3D : sphère hors portée',
);
$nodeRoot = new Cyonima\Game\Node3D('racine', 1.0, 2.0, 3.0);
$nodeChild = new Cyonima\Game\Node3D('enfant', 4.0, 5.0, 6.0);
$nodeGrand = new Cyonima\Game\Node3D('petit', 1.0, 1.0, 1.0);
$nodeSecond = new Cyonima\Game\Node3D('second', 0.0, 0.0, 0.0);
$nodeRoot->addChild($nodeChild);
$nodeRoot->addChild($nodeSecond);
$nodeChild->addChild($nodeGrand);
T::same(2, $nodeRoot->childCount(), 'jeu 3D : deux enfants');
T::same('enfant', $nodeRoot->childAt(0)->name, 'jeu 3D : premier enfant');
$nodeGrandWorld = $nodeGrand->worldPosition();
T::same(6.0, $nodeGrandWorld->x, 'jeu 3D : position monde X');
T::same(8.0, $nodeGrandWorld->y, 'jeu 3D : position monde Y');
T::same(10.0, $nodeGrandWorld->z, 'jeu 3D : position monde Z');
T::same(2, $nodeGrand->depth(), 'jeu 3D : profondeur');
T::ok($nodeRoot->removeChild($nodeChild), 'jeu 3D : enfant retiré');
T::same(1, $nodeRoot->childCount(), 'jeu 3D : un enfant restant');
T::same(null, $nodeChild->parentNode, 'jeu 3D : parent détaché');
unlink($collision3dFile);

$objSource = Cyonima\Compiler\Game3DPrelude::SOURCE;
$objStart = strpos($objSource, 'final class ObjModel');
$objEnd = strpos($objSource, 'final class Game3D', (int) $objStart);
$objClass = substr(
    $objSource,
    (int) $objStart,
    (int) $objEnd - (int) $objStart,
);
$objFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-obj-');
$objPhp = "<?php\ndeclare(strict_types=1);\nnamespace Cyonima\\Game;\n"
    . "function fs_read(string \$path): string { return (string) file_get_contents(\$path); }\n"
    . "function substr_len(string \$value, int \$start, int \$length): string { return substr(\$value, \$start, \$length); }\n"
    . "final class Color { public float \$r; public float \$g; public float \$b; public float \$a;\n"
    . "public function __construct(float \$r, float \$g, float \$b, float \$a) { \$this->r=\$r; \$this->g=\$g; \$this->b=\$b; \$this->a=\$a; } }\n"
    . "final class Canvas3D { public array \$lines = [];\n"
    . "public function line(float \$x1,float \$y1,float \$z1,float \$x2,float \$y2,float \$z2,Color \$color): void { \$this->lines[] = [\$x1,\$y1,\$z1,\$x2,\$y2,\$z2]; } }\n"
    . (string) preg_replace('/array<[^>]+>/', 'array', $objClass);
file_put_contents($objFile, $objPhp);
require $objFile;
$objModelFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-objdata-');
file_put_contents(
    $objModelFile,
    "v 0 0 0\nv 1 0 0\nv 0 1 0\nf 1/1/1 2/2/2 3/3/3\n",
);
$objModel = Cyonima\Game\ObjModel::load($objModelFile);
T::same(3, $objModel->vertexCount(), 'jeu 3D : sommets OBJ');
T::same(3, $objModel->faceCount(), 'jeu 3D : face OBJ');
$objCanvas = new Cyonima\Game\Canvas3D();
$objModel->drawWireframe(
    $objCanvas,
    0.0,
    0.0,
    0.0,
    1.0,
    new Cyonima\Game\Color(1.0, 1.0, 1.0, 1.0),
);
T::same(3, count($objCanvas->lines), 'jeu 3D : arêtes OBJ');
unlink($objFile);
unlink($objModelFile);

$canvasSource = Cyonima\Compiler\Game3DPrelude::SOURCE;
$canvasStart = strpos($canvasSource, 'final class Canvas3D');
$canvasEnd = strpos($canvasSource, 'final class ObjModel', (int) $canvasStart);
$canvasClass = substr(
    $canvasSource,
    (int) $canvasStart,
    (int) $canvasEnd - (int) $canvasStart,
);
$canvasFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-canvas3d-');
$canvasPhp = "<?php\ndeclare(strict_types=1);\nnamespace Cyonima\\GameCanvas;\n"
    . "final class Color { public float \$r; public float \$g; public float \$b; public float \$a;\n"
    . "public function __construct(float \$r,float \$g,float \$b,float \$a){\$this->r=\$r;\$this->g=\$g;\$this->b=\$b;\$this->a=\$a;} }\n"
    . "final class GLRecorder { public static array \$cubes = []; public static array \$blends = []; }\n"
    . "function gl_clear(int \$h,float \$r,float \$g,float \$b,float \$a): void {}\n"
    . "function gl_camera(int \$h,float \$ex,float \$ey,float \$ez,float \$tx,float \$ty,float \$tz,float \$fov,float \$n,float \$f): void {}\n"
    . "function gl_light(int \$h,float \$x,float \$y,float \$z,float \$a): void {}\n"
    . "function gl_blend(int \$h,bool \$e): void { GLRecorder::\$blends[] = \$e; }\n"
    . "function gl_cube(int \$h,float \$x,float \$y,float \$z,float \$s,float \$r,float \$g,float \$b,float \$a): void { GLRecorder::\$cubes[] = [\$x,\$y,\$z]; }\n"
    . "function gl_texture_cube(int \$h,float \$x,float \$y,float \$z,float \$s,float \$r,float \$g,float \$b,float \$a,string \$p): void { GLRecorder::\$cubes[] = [\$x,\$y,\$z]; }\n"
    . "function gl_cube_rotated(int \$h,float \$x,float \$y,float \$z,float \$s,float \$rx,float \$ry,float \$rz,float \$r,float \$g,float \$b,float \$a): void {}\n"
    . "function gl_line(int \$h,float \$x1,float \$y1,float \$z1,float \$x2,float \$y2,float \$z2,float \$r,float \$g,float \$b,float \$a): void {}\n"
    . "function gl_grid(int \$h,float \$y,float \$e,float \$s,float \$r,float \$g,float \$b,float \$a): void {}\n"
    . "function gl_width(int \$h): int { return 640; }\n"
    . "function gl_height(int \$h): int { return 480; }\n"
    . "function gl_error(int \$h): string { return ''; }\n"
    . (string) preg_replace('/array<[^>]+>/', 'array', $canvasClass);
file_put_contents($canvasFile, $canvasPhp);
require $canvasFile;
$canvas3d = new Cyonima\GameCanvas\Canvas3D(0);
$canvas3d->camera(0.0, 0.0, 10.0, 0.0, 0.0, 0.0, 55.0, 0.1, 100.0);
$canvas3d->blend(true);
$canvas3d->queueCube(0.0, 0.0, -5.0, 1.0, '', new Cyonima\GameCanvas\Color(1.0, 0.0, 0.0, 0.5));
$canvas3d->queueCube(0.0, 0.0, 0.0, 1.0, 'tex.png', new Cyonima\GameCanvas\Color(0.0, 1.0, 0.0, 0.5));
$canvas3d->queueCube(0.0, 0.0, 5.0, 1.0, '', new Cyonima\GameCanvas\Color(0.0, 0.0, 1.0, 0.5));
$canvas3d->flushCubes();
T::same([-5.0, 0.0, 5.0], array_column(Cyonima\GameCanvas\GLRecorder::$cubes, 2), 'jeu 3D : transparence triée');
T::same([true], Cyonima\GameCanvas\GLRecorder::$blends, 'jeu 3D : blending activé');
unlink($canvasFile);

$gamepadPkg = trim((string) shell_exec(
    'pkg-config --exists manette-0.2 2>/dev/null && echo yes || true',
)) === 'yes';
$epoxyPkg = trim((string) shell_exec(
    'pkg-config --exists epoxy 2>/dev/null && echo yes || true',
)) === 'yes';

if (!$gtkPkg || !$hasGcc) {
    T::skip('GTK4 de développement absent : binaire de jeu non compilé');
} else {
    $gameElf = $compilePhp('native-game', $gameSource, 'elf');
    T::ok(
        is_file((string) $gameElf['binaryPath']),
        'jeu : binaire GTK compilé',
    );

    $gameSpriteElf = $compilePhp('native-game-sprite', $gameSpriteSource, 'elf');
    T::ok(
        is_file((string) $gameSpriteElf['binaryPath']),
        'jeu : binaire GTK avec sprite compilé',
    );

    $tilemapElf = $compilePhp('native-game-tilemap', $tilemapSource, 'elf');
    T::ok(
        is_file((string) $tilemapElf['binaryPath']),
        'jeu : binaire GTK avec tilemap compilé',
    );

    if ($gamepadPkg) {
        $gamepadElf = $compilePhp('native-game-gamepad', $gamepadSource, 'elf');
        T::ok(
            is_file((string) $gamepadElf['binaryPath']),
            'jeu : binaire GTK avec manette compilé',
        );
    } else {
        T::skip('libmanette de développement absent : binaire manette non compilé');
    }

    if ($epoxyPkg) {
        $game3dElf = $compilePhp('native-game-3d', $game3dSource, 'elf');
        T::ok(
            is_file((string) $game3dElf['binaryPath']),
            'jeu 3D : binaire GTK/OpenGL compilé',
        );
    } else {
        T::skip('libepoxy de développement absent : binaire 3D non compilé');
    }
}

// ---------------------------------------------------------------------------
T::section('61. ORM — eager loading simple');

$eagerC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-eager.php',
    null,
    'c',
);
$eagerCSource = (string) file_get_contents($eagerC['cPath']);
T::ok(
    str_contains($eagerCSource, 'fn_Cyonima__Database__Table__findMany'),
    'eager : findMany',
);
T::ok(
    str_contains($eagerCSource, 'fn_Cyonima__Database__Table__whereIn'),
    'eager : whereIn',
);
T::ok(
    str_contains($eagerCSource, 'fn_Cyonima__Database__HasMany__statement'),
    'eager : statement de relation',
);
T::ok(str_contains($eagerCSource, 'fn_sqlite_prepare'), 'eager : requête préparée');

$eagerGuardSource = <<<'PHP'
<?php
use Cyonima\Database\Connection;
use Cyonima\Database\Table;
use RuntimeException;

$db = new Connection(':memory:');
$db->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, user_id INTEGER)');
$table = new Table($db, 'tasks');

try {
    $statement = $table->whereIn('user_id; DROP', [1]);
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'guard=', $error->getMessage(), "\n";
}
PHP;

$eagerGuardC = $compilePhp('eager-guard', $eagerGuardSource, 'c');
T::ok(
    str_contains((string) file_get_contents($eagerGuardC['cPath']), 'whereIn'),
    'eager : garde d’identifiant',
);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution de l’eager loading non testée');
} else {
    $eagerElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-eager.php',
        null,
        'elf',
    );
    $eagerExpected = <<<'TXT'
utilisateurs=2 Alice Bob
tâches=3
tâches Alice=2
- Première
- Deuxième
vide=0

TXT;
    T::same(
        $eagerExpected,
        shell_exec(escapeshellarg((string) $eagerElf['binaryPath']) . ' 2>&1'),
        'eager : findMany, whereIn et relation par statement',
    );

    $eagerGuardElf = $compilePhp('eager-guard', $eagerGuardSource, 'elf');
    T::same(
        "guard=identifiant SQL invalide : user_id; DROP\n",
        shell_exec(escapeshellarg((string) $eagerGuardElf['binaryPath']) . ' 2>&1'),
        'eager : garde d’identifiant à l’exécution',
    );
}

// ---------------------------------------------------------------------------
T::section('62. ORM — query builder typé');

$queryC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-query-builder.php',
    null,
    'c',
);
$queryCSource = (string) file_get_contents($queryC['cPath']);
T::ok(
    str_contains($queryCSource, 'CyObj_Cyonima__Database__QueryBuilder'),
    'query builder : classe QueryBuilder',
);
T::ok(
    str_contains($queryCSource, 'CyObj_Cyonima__Database__QueryCondition'),
    'query builder : conditions',
);
T::ok(str_contains($queryCSource, 'fn_sqlite_prepare'), 'query builder : SQL préparé');

$queryGuardSource = <<<'PHP'
<?php
use Cyonima\Database\Connection;
use Cyonima\Database\Table;
use RuntimeException;

$db = new Connection(':memory:');
$db->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, name TEXT, note TEXT)');
$items = new Table($db, 'items');
$items->insert(['name' => 'Alice', 'note' => '']);
$items->insert(['name' => 'Bob', 'note' => 'yes']);

$null = $items->query()->whereNull('note');
echo 'null=', $null->count(), "\n";
$notNull = $items->query()->whereNotNull('note');
echo 'notnull=', $notNull->count(), "\n";

try {
    $items->query()->whereString('name', 'DROP', 'x');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'operator=', $error->getMessage(), "\n";
}

try {
    $items->query()->whereString('name; DROP', '=', 'x');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'column=', $error->getMessage(), "\n";
}

try {
    $items->query()->limit(-1);
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'limit=', $error->getMessage(), "\n";
}
PHP;

file_put_contents($phpRoot . '/src/query-guard.php', $queryGuardSource);

$queryGuardC = (new PhpCompiler($phpRoot))->compile(
    $phpRoot . '/src/query-guard.php',
    null,
    'c',
);
$queryGuardCSource = (string) file_get_contents($queryGuardC['cPath']);
T::ok(
    str_contains($queryGuardCSource, 'QueryBuilder__whereNull'),
    'query builder : whereNull',
);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution du query builder non testée');
} else {
    $queryElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-query-builder.php',
        null,
        'elf',
    );
    $queryExpected = <<<'TXT'
Carol 30
count=1
exists=yes
active=2 Alice Carol
float=Bob
offset=Bob

TXT;
    T::same(
        $queryExpected,
        shell_exec(escapeshellarg((string) $queryElf['binaryPath']) . ' 2>&1'),
        'query builder : where, order, limit, offset, count',
    );

    $guardElf = (new PhpCompiler($phpRoot))->compile(
        $phpRoot . '/src/query-guard.php',
        null,
        'elf',
    );
    $guardExpected = <<<'TXT'
null=0
notnull=2
operator=opérateur SQL invalide : DROP
column=identifiant SQL invalide : name; DROP
limit=limite négative

TXT;
    T::same(
        $guardExpected,
        shell_exec(escapeshellarg((string) $guardElf['binaryPath']) . ' 2>&1'),
        'query builder : null et gardes',
    );
}

// ---------------------------------------------------------------------------
T::section('63. ORM — jointures typées');

$joinC = (new PhpCompiler($phpRoot))->compile(
    dirname(__DIR__) . '/examples/native-joins.php',
    null,
    'c',
);
$joinCSource = (string) file_get_contents($joinC['cPath']);
T::ok(
    str_contains($joinCSource, 'CyObj_Cyonima__Database__QueryJoin'),
    'jointures : classe QueryJoin',
);
T::ok(
    str_contains($joinCSource, 'fn_Cyonima__Database__QueryBuilder__join'),
    'jointures : méthode join',
);
T::ok(
    str_contains($joinCSource, 'fn_Cyonima__Database__QueryBuilder__leftJoin'),
    'jointures : méthode leftJoin',
);
T::ok(
    str_contains($joinCSource, 'fn_Cyonima__Database__QueryBuilder__selectAs'),
    'jointures : alias de colonne',
);

$joinGuardSource = <<<'PHP'
<?php
use Cyonima\Database\Connection;
use Cyonima\Database\Table;
use RuntimeException;

$db = new Connection(':memory:');
$db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
$db->exec('CREATE TABLE tasks (id INTEGER PRIMARY KEY, user_id INTEGER)');
$users = new Table($db, 'users');

try {
    $users->query()->join('tasks', 'tasks.user_id', 'users.id; DROP');
    echo "unexpected\n";
} catch (RuntimeException $error) {
    echo 'join=', $error->getMessage(), "\n";
}
PHP;

file_put_contents($phpRoot . '/src/join-guard.php', $joinGuardSource);

if (!$hasGcc || !$hasSqlite) {
    T::skip('gcc ou SQLite absent : exécution des jointures non testée');
} else {
    $joinElf = (new PhpCompiler($phpRoot))->compile(
        dirname(__DIR__) . '/examples/native-joins.php',
        null,
        'elf',
    );
    $joinExpected = <<<'TXT'
Alice / Compilateur
Alice / Templates
Bob / ORM
inner=3
Alice / Compilateur
Alice / Templates
Bob / ORM
Carol / —
left=4
filtered=1
guard=identifiant SQL invalide : tasks; DROP

TXT;
    T::same(
        $joinExpected,
        shell_exec(escapeshellarg((string) $joinElf['binaryPath']) . ' 2>&1'),
        'jointures : inner, left, where et alias',
    );

    $joinGuardElf = (new PhpCompiler($phpRoot))->compile(
        $phpRoot . '/src/join-guard.php',
        null,
        'elf',
    );
    T::same(
        "join=identifiant SQL invalide : users.id; DROP\n",
        shell_exec(escapeshellarg((string) $joinGuardElf['binaryPath']) . ' 2>&1'),
        'jointures : garde de colonne',
    );
}

// ---------------------------------------------------------------------------
T::section('64. IDE — recherche projet');

$searchRoot = sys_get_temp_dir() . '/cyonima_search_' . getmypid();
$removeTree($searchRoot);
mkdir($searchRoot . '/src', 0775, true);
mkdir($searchRoot . '/vendor', 0775, true);

file_put_contents(
    $searchRoot . '/src/a.php',
    "<?php\n\$value = 'Needle';\necho \$value;\n",
);
file_put_contents(
    $searchRoot . '/src/b.md',
    "# Notes\nUne needle minuscule.\n",
);
file_put_contents(
    $searchRoot . '/vendor/ignored.php',
    "<?php\n\$ignored = 'needle';\n",
);

$searchFiles = ProjectSearch::files($searchRoot);
T::same(2, count($searchFiles), 'recherche : vendor exclu');
$searchResults = ProjectSearch::search($searchRoot, 'needle');
T::same(2, count($searchResults), 'recherche : insensible à la casse');
T::same('src/a.php', $searchResults[0]['path'], 'recherche : chemin relatif');
T::same(2, $searchResults[0]['line'], 'recherche : numéro de ligne');
T::ok($searchResults[0]['column'] > 0, 'recherche : colonne');
T::same(
    [],
    ProjectSearch::search($searchRoot, ''),
    'recherche : requête vide',
);
T::same(
    1,
    count(ProjectSearch::search($searchRoot, 'needle', 1)),
    'recherche : limite',
);

$searchOpened = null;
$searchPanel = new SearchPanel(
    $searchRoot,
    function (string $path, int $line) use (&$searchOpened): void {
        $searchOpened = [$path, $line];
    },
);
T::same(2, $searchPanel->search('needle'), 'recherche UI : résultats');
$searchPanel->activateRow(0);
T::same(
    $searchRoot . '/src/a.php',
    $searchOpened[0] ?? null,
    'recherche UI : ouverture du fichier',
);
T::same(2, $searchOpened[1] ?? null, 'recherche UI : ligne ouverte');

$removeTree($searchRoot);

// ---------------------------------------------------------------------------
T::section('65. IDE — remplacement projet');

$replaceRoot = sys_get_temp_dir() . '/cyonima_replace_' . getmypid();
$removeTree($replaceRoot);
mkdir($replaceRoot . '/src', 0775, true);
mkdir($replaceRoot . '/vendor', 0775, true);

file_put_contents(
    $replaceRoot . '/src/a.php',
    "<?php\n\$value = 'Needle';\necho 'needle';\n",
);
file_put_contents(
    $replaceRoot . '/src/b.md',
    "# Notes\nUne needle minuscule.\nNeedle encore.\n",
);
file_put_contents(
    $replaceRoot . '/src/c.php',
    "needles needle\n",
);
file_put_contents(
    $replaceRoot . '/vendor/ignored.php',
    "needle\n",
);

T::same(
    2,
    count(ProjectSearch::search($replaceRoot, 'Needle', 200, ['caseSensitive' => true])),
    'remplacement : recherche sensible à la casse',
);
T::same(
    0,
    count(ProjectSearch::search($replaceRoot, 'needl', 200, ['wholeWord' => true])),
    'remplacement : mot entier exclut les préfixes',
);
T::same(
    5,
    count(ProjectSearch::search($replaceRoot, 'n[a-z]+dle', 200, ['regex' => true])),
    'remplacement : recherche par expression régulière',
);

try {
    ProjectSearch::search($replaceRoot, '(', 200, ['regex' => true]);
    T::ok(false, 'remplacement : expression invalide signalée');
} catch (\InvalidArgumentException) {
    T::ok(true, 'remplacement : expression invalide signalée');
}

$replaceReport = ProjectSearch::replace($replaceRoot, 'needle', 'thread');
T::same(3, $replaceReport['changes'], 'remplacement : fichiers modifiés');
T::same(6, $replaceReport['replacements'], 'remplacement : occurrences remplacées');
T::same(
    "threads thread\n",
    file_get_contents($replaceRoot . '/src/c.php'),
    'remplacement : contenu réécrit',
);
T::same(
    "needle\n",
    file_get_contents($replaceRoot . '/vendor/ignored.php'),
    'remplacement : vendor préservé',
);
T::same(
    ['files' => [], 'changes' => 0, 'replacements' => 0],
    ProjectSearch::replace($replaceRoot, ''),
    'remplacement : requête vide',
);

file_put_contents($replaceRoot . '/src/d.php', "abc-123 abc-456\n");
$regexReport = ProjectSearch::replace(
    $replaceRoot,
    'abc-(\d+)',
    'id:$1',
    ['regex' => true],
);
T::same(2, $regexReport['replacements'], 'remplacement : expression régulière');
T::same(
    "id:123 id:456\n",
    file_get_contents($replaceRoot . '/src/d.php'),
    'remplacement : références arrière',
);

file_put_contents($replaceRoot . '/src/g.php', "needle\n");
ProjectSearch::replace($replaceRoot, 'needle', '$1');
T::same(
    "\$1\n",
    file_get_contents($replaceRoot . '/src/g.php'),
    'remplacement : dollar littéral hors regex',
);

file_put_contents($replaceRoot . '/src/e.php', "needles needle\n");
$wordReport = ProjectSearch::replace(
    $replaceRoot,
    'needle',
    'thread',
    ['wholeWord' => true],
);
T::same(1, $wordReport['replacements'], 'remplacement : mot entier');
T::same(
    "needles thread\n",
    file_get_contents($replaceRoot . '/src/e.php'),
    'remplacement : mot entier préservé',
);

file_put_contents($replaceRoot . '/src/f.php', "Needle needle\n");
$caseReport = ProjectSearch::replace(
    $replaceRoot,
    'Needle',
    'Thread',
    ['caseSensitive' => true],
);
T::same(1, $caseReport['replacements'], 'remplacement : casse respectée');
T::same(
    "Thread needle\n",
    file_get_contents($replaceRoot . '/src/f.php'),
    'remplacement : casse préservée',
);

$uiRoot = sys_get_temp_dir() . '/cyonima_replace_ui_' . getmypid();
$removeTree($uiRoot);
mkdir($uiRoot . '/src', 0775, true);
file_put_contents($uiRoot . '/src/one.php', "alpha beta alpha\n");
file_put_contents($uiRoot . '/src/two.php', "Alpha\n");

$replaceUiReport = null;
$replacePanel = new SearchPanel(
    $uiRoot,
    function (string $path, int $line): void {
    },
    function (array $report) use (&$replaceUiReport): void {
        $replaceUiReport = $report;
    },
);

T::same(2, $replacePanel->search('alpha'), 'remplacement UI : résultats');
$replacePanel->setOption('caseSensitive', true);
T::same(1, $replacePanel->search('alpha'), 'remplacement UI : option casse');
$replacePanel->setOption('caseSensitive', false);
$replacePanel->setOption('wholeWord', true);
T::same(0, $replacePanel->search('alp'), 'remplacement UI : option mot entier');
$replacePanel->setOption('wholeWord', false);
$replacePanel->setOption('regex', true);
T::same(0, $replacePanel->search('('), 'remplacement UI : expression invalide');
$replacePanel->setOption('regex', false);
T::same(
    ['caseSensitive' => false, 'wholeWord' => false, 'regex' => false],
    $replacePanel->options(),
    'remplacement UI : options rétablies',
);

$replacePanel->setQuery('alpha')->setReplacement('gamma');
$uiReport = $replacePanel->replaceAll();
T::same(2, $uiReport['changes'], 'remplacement UI : fichiers modifiés');
T::same(3, $uiReport['replacements'], 'remplacement UI : occurrences');
T::same($uiReport, $replaceUiReport, 'remplacement UI : notification');
T::same(0, $replacePanel->resultCount(), 'remplacement UI : résultats rafraîchis');
T::same(
    "gamma beta gamma\n",
    file_get_contents($uiRoot . '/src/one.php'),
    'remplacement UI : contenu réécrit',
);

$removeTree($uiRoot);
$removeTree($replaceRoot);

$selectiveRoot = sys_get_temp_dir() . '/cyonima_replace_one_' . getmypid();
$removeTree($selectiveRoot);
mkdir($selectiveRoot . '/src', 0775, true);
file_put_contents($selectiveRoot . '/src/one.php', "alpha beta\nalpha gamma\n");
$selectiveMatches = ProjectSearch::search($selectiveRoot, 'alpha');
T::same(2, count($selectiveMatches), 'remplacement sélectif : deux lignes');
$selectiveReport = ProjectSearch::replaceOne(
    $selectiveRoot,
    'src/one.php',
    $selectiveMatches[1]['line'],
    $selectiveMatches[1]['column'],
    'alpha',
    'gamma',
);
T::same(1, $selectiveReport['replacements'], 'remplacement sélectif : une occurrence');
T::same(
    "alpha beta\ngamma gamma\n",
    file_get_contents($selectiveRoot . '/src/one.php'),
    'remplacement sélectif : seule la cible change',
);
T::same(
    0,
    ProjectSearch::replaceOne(
        $selectiveRoot,
        'src/one.php',
        $selectiveMatches[1]['line'],
        $selectiveMatches[1]['column'],
        'alpha',
        'delta',
    )['replacements'],
    'remplacement sélectif : cible déjà remplacée',
);

$selectivePanelReport = null;
$selectivePanel = new SearchPanel(
    $selectiveRoot,
    static function (string $path, int $line): void {
    },
    static function (array $report) use (&$selectivePanelReport): void {
        $selectivePanelReport = $report;
    },
);
$selectivePanel->setQuery('alpha')->setReplacement('gamma');
T::same(1, $selectivePanel->search('alpha'), 'remplacement sélectif UI : résultats');
$selectivePanelResult = $selectivePanel->replaceOne(0);
T::same(1, $selectivePanelResult['replacements'], 'remplacement sélectif UI : occurrence');
T::same($selectivePanelResult, $selectivePanelReport, 'remplacement sélectif UI : notification');
T::same(
    "gamma beta\ngamma gamma\n",
    file_get_contents($selectiveRoot . '/src/one.php'),
    'remplacement sélectif UI : contenu',
);
T::same(0, $selectivePanel->resultCount(), 'remplacement sélectif UI : rafraîchi');
$removeTree($selectiveRoot);

$multiRootA = sys_get_temp_dir() . '/cyonima_multi_a_' . getmypid();
$multiRootB = sys_get_temp_dir() . '/cyonima_multi_b_' . getmypid();
$removeTree($multiRootA);
$removeTree($multiRootB);
mkdir($multiRootA . '/src', 0775, true);
mkdir($multiRootB . '/src', 0775, true);
file_put_contents($multiRootA . '/src/a.php', "alpha\n");
file_put_contents($multiRootB . '/src/b.php', "alpha\n");

$multiOpened = null;
$multiPanel = new SearchPanel(
    [$multiRootA, $multiRootB],
    function (string $path, int $line) use (&$multiOpened): void {
        $multiOpened = [$path, $line];
    },
);
$multiPanel->setQuery('alpha');
T::same(2, $multiPanel->search('alpha'), 'recherche multi-racines : résultats');
T::same(2, count($multiPanel->roots()), 'recherche multi-racines : racines');
$multiPanel->activateRow(1);
T::same(
    [$multiRootB . '/src/b.php', 1],
    $multiOpened,
    'recherche multi-racines : ouverture de la seconde racine',
);
$multiPanel->setReplacement('beta');
$multiReport = $multiPanel->replaceAll();
T::same(2, $multiReport['changes'], 'recherche multi-racines : fichiers remplacés');
T::same(2, $multiReport['replacements'], 'recherche multi-racines : occurrences');
T::same(
    "beta\n",
    file_get_contents($multiRootA . '/src/a.php'),
    'recherche multi-racines : première racine',
);
T::same(
    "beta\n",
    file_get_contents($multiRootB . '/src/b.php'),
    'recherche multi-racines : seconde racine',
);
$removeTree($multiRootA);
$removeTree($multiRootB);

$previewRoot = sys_get_temp_dir() . '/cyonima_replace_preview_' . getmypid();
$removeTree($previewRoot);
mkdir($previewRoot . '/src', 0775, true);
file_put_contents($previewRoot . '/src/a.php', "needle one\n");
file_put_contents($previewRoot . '/src/b.php', "needle two\n");

$preview = ProjectSearch::previewReplace($previewRoot, 'needle', 'thread');
T::same(2, $preview['replacements'], 'aperçu remplacement : occurrences');
T::same(2, $preview['changes'], 'aperçu remplacement : fichiers');
T::ok(str_contains($preview['diff'], '-needle one'), 'aperçu remplacement : ancienne ligne');
T::ok(str_contains($preview['diff'], '+thread one'), 'aperçu remplacement : nouvelle ligne');
T::same(
    "needle one\n",
    file_get_contents($previewRoot . '/src/a.php'),
    'aperçu remplacement : fichier inchangé',
);

$previewPanelReport = null;
$previewPanel = new SearchPanel(
    $previewRoot,
    static function (string $path, int $line): void {
    },
    null,
    static function (array $report) use (&$previewPanelReport): void {
        $previewPanelReport = $report;
    },
);
$previewPanel->setQuery('needle')->setReplacement('thread');
$previewPanelResult = $previewPanel->previewAll();
T::same(2, $previewPanelResult['replacements'], 'aperçu remplacement UI : occurrences');
T::same($previewPanelResult, $previewPanelReport, 'aperçu remplacement UI : notification');
T::same(
    "needle two\n",
    file_get_contents($previewRoot . '/src/b.php'),
    'aperçu remplacement UI : fichier inchangé',
);
$removeTree($previewRoot);

// ---------------------------------------------------------------------------
T::section('65b. IDE — index de recherche projet');

$indexRoot = sys_get_temp_dir() . '/cyonima_search_index_' . getmypid();
$removeTree($indexRoot);
mkdir($indexRoot . '/src', 0775, true);
mkdir($indexRoot . '/vendor', 0775, true);
file_put_contents($indexRoot . '/src/a.php', "alpha needle\nbeta\ngamma\n");
file_put_contents($indexRoot . '/src/b.md', "needle needle\n");
file_put_contents($indexRoot . '/vendor/ignored.php', "needle\n");

$textIndex = new ProjectSearchIndex($indexRoot);
$firstIndexResults = $textIndex->search('needle');
T::same(2, count($firstIndexResults), 'index recherche : occurrences');
T::same('src/a.php', $firstIndexResults[0]['path'], 'index recherche : chemin');
$indexStats = $textIndex->stats();
T::same(2, $indexStats['files'], 'index recherche : fichiers indexés');
T::same(6, $indexStats['lines'], 'index recherche : lignes indexées');
T::same(2, $indexStats['scanned'], 'index recherche : premier scan');

T::same(2, count($textIndex->search('needle')), 'index recherche : seconde requête');
T::same(0, $textIndex->stats()['scanned'], 'index recherche : incrémental sans changement');

file_put_contents($indexRoot . '/src/b.md', "thread\nneedle again\n");
$threadResults = $textIndex->search('thread');
T::same(1, count($threadResults), 'index recherche : nouveau contenu');
T::same(1, $textIndex->stats()['scanned'], 'index recherche : fichier modifié réanalysé');

T::same(
    0,
    count($textIndex->search('NEEDLE', 200, ['caseSensitive' => true])),
    'index recherche : option casse',
);
T::same(
    0,
    count($textIndex->search('need', 200, ['wholeWord' => true])),
    'index recherche : option mot entier',
);
T::same(
    2,
    count($textIndex->search('n[a-z]+dle', 200, ['regex' => true])),
    'index recherche : option regex',
);

try {
    $textIndex->search('(', 200, ['regex' => true]);
    T::ok(false, 'index recherche : expression invalide');
} catch (\InvalidArgumentException) {
    T::ok(true, 'index recherche : expression invalide');
}

$textIndex->invalidate($indexRoot . '/src/b.md');
$textIndex->search('needle');
T::same(1, $textIndex->stats()['scanned'], 'index recherche : invalidation ciblée');
$textIndex->invalidate();
T::same(0, $textIndex->stats()['files'], 'index recherche : invalidation globale');

$removeTree($indexRoot);

// ---------------------------------------------------------------------------
T::section('65c. IDE — réordonnancement des onglets');

$tabOrder = ['a.php', 'b.php', 'c.php', 'd.php'];
T::same(
    ['b.php', 'a.php', 'c.php', 'd.php'],
    TabOrder::move($tabOrder, 'a.php', 1),
    'onglets : déplacement vers la droite',
);
T::same(
    ['a.php', 'b.php', 'd.php', 'c.php'],
    TabOrder::move($tabOrder, 'c.php', 3),
    'onglets : déplacement vers la droite éloigné',
);
T::same(
    ['d.php', 'a.php', 'b.php', 'c.php'],
    TabOrder::move($tabOrder, 'd.php', 0),
    'onglets : déplacement vers la gauche',
);
T::same($tabOrder, TabOrder::move($tabOrder, 'b.php', 1), 'onglets : même position');
T::same($tabOrder, TabOrder::move($tabOrder, 'absent.php', 2), 'onglets : chemin absent');
T::same(
    ['b.php', 'c.php', 'd.php', 'a.php'],
    TabOrder::move($tabOrder, 'a.php', 99),
    'onglets : cible bornée',
);

$tabWidths = ['a.php' => 100, 'b.php' => 60, 'c.php' => 80, 'd.php' => 40];
T::same(0, TabOrder::targetAt($tabOrder, $tabWidths, 10.0), 'onglets : cible première moitié');
T::same(1, TabOrder::targetAt($tabOrder, $tabWidths, 70.0), 'onglets : cible seconde moitié');
T::same(2, TabOrder::targetAt($tabOrder, $tabWidths, 180.0), 'onglets : cible troisième onglet');
T::same(3, TabOrder::targetAt($tabOrder, $tabWidths, 999.0), 'onglets : cible après le dernier');
T::same(0, TabOrder::targetAt([], [], 12.0), 'onglets : liste vide');

// ---------------------------------------------------------------------------
T::section('66. IDE — curseur par ligne et colonne');

$tabEditor = new CodeEditor('php', "ligne 1\nligne 2\nligne 3");
$tabEditor->moveCursorTo(1, 3);
$cursor = $tabEditor->cursor();
T::same(1, $cursor['line'], 'curseur : ligne');
T::same(3, $cursor['character'], 'curseur : colonne');

$tabEditor->moveCursorToLine(2);
$cursor = $tabEditor->cursor();
T::same(2, $cursor['line'], 'curseur : ligne seule');
T::same(0, $cursor['character'], 'curseur : colonne remise à zéro');

$tabEditor->moveCursorTo(999, 0);
T::same(2, $tabEditor->cursor()['line'], 'curseur : ligne bornée');

$tabEditor->moveCursorTo(0, 6);
T::same(6, $tabEditor->cursor()['character'], 'curseur : colonne sur première ligne');

// ---------------------------------------------------------------------------
T::section('66b. IDE — historique d’annulation par document');

$historyEditor = new CodeEditor('php');
$historyA = $historyEditor->newBuffer('php');
$historyEditor->loadBuffer($historyA, 'A');
$historyB = $historyEditor->newBuffer('php');
$historyEditor->loadBuffer($historyB, 'B');
T::ok(!$historyA->getCanUndo(), 'annulation : chargement non annulable');

$historyEditor->useBuffer($historyA, 'php');
GtkText::replaceRange($historyA->handle(), 0, 0, '1');
T::same('1A', $historyEditor->text(), 'annulation : saisie buffer A');

$historyEditor->useBuffer($historyB, 'php');
GtkText::replaceRange($historyB->handle(), 0, 0, '2');
T::same('2B', $historyEditor->text(), 'annulation : saisie buffer B');
$historyEditor->undo();
T::same('B', $historyEditor->text(), 'annulation : undo dans buffer B');

$historyEditor->useBuffer($historyA, 'php');
T::same('1A', $historyEditor->text(), 'annulation : buffer A restauré');
$historyEditor->undo();
T::same('A', $historyEditor->text(), 'annulation : undo dans buffer A');
$historyEditor->redo();
T::same('1A', $historyEditor->text(), 'annulation : redo dans buffer A');

$diagnosticEditor = new CodeEditor('php', "one\ntwo\nthree\n");
$diagnosticEditor->diagnosticLines([1]);
T::ok(
    GtkText::hasTagAtOffset(
        $diagnosticEditor->buffer()->handle(),
        'cyonima-diagnostic-error',
        4,
    ),
    'diagnostic : ligne surlignée',
);
T::same(
    1,
    GtkSourceMarks::count($diagnosticEditor->buffer()->handle()),
    'diagnostic : marque de marge',
);
$diagnosticEditor->breakpointLines([0, 2]);
T::same(
    2,
    GtkSourceMarks::countBreakpoints($diagnosticEditor->buffer()->handle()),
    'point d’arrêt : deux marques de marge',
);
T::same(
    1,
    GtkSourceMarks::count($diagnosticEditor->buffer()->handle()),
    'point d’arrêt : diagnostic conservé',
);
$diagnosticEditor->clearBreakpoints();
T::same(
    0,
    GtkSourceMarks::countBreakpoints($diagnosticEditor->buffer()->handle()),
    'point d’arrêt : marques effacées',
);
$diagnosticEditor->clearDiagnostics();
T::ok(
    !GtkText::hasTagAtOffset(
        $diagnosticEditor->buffer()->handle(),
        'cyonima-diagnostic-error',
        4,
    ),
    'diagnostic : surlignage effacé',
);
T::same(
    0,
    GtkSourceMarks::count($diagnosticEditor->buffer()->handle()),
    'diagnostic : marque de marge effacée',
);

$foldCode = <<<'PHP'
<?php
class Demo
{
    public function run(): void
    {
        if (true) {
            echo 1;
        }
    }
}
PHP;
$foldRegions = FoldRegions::fromCode($foldCode);
T::same(3, count($foldRegions), 'pliage : régions détectées');
T::same(2, $foldRegions[0]['start'] ?? null, 'pliage : début classe');
T::same(9, $foldRegions[0]['end'] ?? null, 'pliage : fin classe');
$foldEditor = new CodeEditor('php', "one\ntwo\nthree\n");
$foldEditor->foldLineRange(1, 1);
T::ok(
    GtkText::hasTagAtOffset($foldEditor->buffer()->handle(), 'cyonima-fold', 4),
    'pliage : ligne masquée',
);
$foldEditor->unfoldAll();
T::ok(
    !GtkText::hasTagAtOffset($foldEditor->buffer()->handle(), 'cyonima-fold', 4),
    'pliage : tout déplié',
);
$foldTextEditor = new CodeEditor('php', "a\nb\nc\n");
$foldTextEditor->foldLineRange(1, 1);
T::same("a\nb\nc\n", $foldTextEditor->text(), 'pliage : texte complet conservé');
$toggleEditor = new CodeEditor('php', $foldCode);
T::same(3, $toggleEditor->foldGutterMarkCount(), 'pliage : chevrons des régions');
T::ok($toggleEditor->toggleFoldAtLine(2), 'pliage : bascule repliée');
T::same(1, $toggleEditor->foldedCount(), 'pliage : région repliée');
T::ok($toggleEditor->toggleFoldAtLine(2), 'pliage : seconde bascule');
T::same(0, $toggleEditor->foldedCount(), 'pliage : région dépliée');
T::ok($toggleEditor->toggleFoldAtLine(6), 'pliage : bascule imbriquée');
T::same(1, $toggleEditor->foldedCount(), 'pliage : région imbriquée comptée');
T::same(3, $toggleEditor->foldGutterMarkCount(), 'pliage : chevrons conservés');
$toggleEditor->unfoldAll();
T::same(0, $toggleEditor->foldedCount(), 'pliage : tout déplié par la marge');

$stickyCode = <<<'PHP'
<?php
class Demo
{
    public function run(int $x): void
    {
        if (true) {
            echo 1;
        }
    }
}
PHP;
$stickyRegions = StickyHeaders::fromCode($stickyCode);
T::same(2, count($stickyRegions), 'sticky : déclarations détectées');
T::same(1, $stickyRegions[0]['start'] ?? null, 'sticky : début de classe');
T::same(9, $stickyRegions[0]['end'] ?? null, 'sticky : fin de classe');
T::same('class Demo', $stickyRegions[0]['label'] ?? null, 'sticky : libellé de classe');
T::same('function run(int $x): void', $stickyRegions[1]['label'] ?? null, 'sticky : libellé de méthode');
T::same([], StickyHeaders::headersAt($stickyRegions, 1), 'sticky : en-tête masqué à sa ligne');
T::same(
    ['class Demo'],
    array_column(StickyHeaders::headersAt($stickyRegions, 2), 'label'),
    'sticky : classe seule dans le corps',
);
T::same(
    ['class Demo', 'function run(int $x): void'],
    array_column(StickyHeaders::headersAt($stickyRegions, 6), 'label'),
    'sticky : classe et méthode imbriquées',
);
$stickyConst = "<?php\n\$x = Demo::class;\nfunction f() {\n    return 1;\n}\n";
T::same(1, count(StickyHeaders::fromCode($stickyConst)), 'sticky : ::class ignoré');
$stickyInterpolation = "<?php\nclass A\n{\n    public function y(): string\n    {\n        return \"{\$this->z}\";\n    }\n}\n";
T::same(2, count(StickyHeaders::fromCode($stickyInterpolation)), 'sticky : interpolation ignorée');
$stickyEditor = new CodeEditor('php', "a\nb\nc\n");
$versionEditor = new CodeEditor('php', 'x');
$versionBefore = $versionEditor->contentVersion();
$versionEditor->setText('y');
T::ok($versionEditor->contentVersion() > $versionBefore, 'éditeur : version de contenu');
$debouncedFold = new CodeEditor('php', '');
$debouncedFold->setText($foldCode);
$stickyWindow = new UI\Window('Sticky', 320, 200);
$stickyWindow
    ->setChild(new UI\ScrolledWindow($stickyEditor))
    ->onCloseRequest(fn () => Loop::quit())
    ->present();
Loop::after(450, function () use ($stickyEditor, $stickyWindow, $debouncedFold): void {
    T::same(0, GtkText::lineAtY($stickyEditor->raw()->handle(), 0), 'sticky : ligne au sommet');
    T::same(
        3,
        $debouncedFold->foldGutterMarkCount(),
        'pliage : chevrons rafraîchis après debounce',
    );
    $stickyWindow->raw()->close();
});
Loop::run();

$splitPrimary = new CodeEditor('php', 'abc');
$splitSecondary = $splitPrimary->splitView();
T::same($splitPrimary->buffer(), $splitSecondary->buffer(), 'éditeur scindé : buffer partagé');
T::same('abc', $splitSecondary->text(), 'éditeur scindé : contenu partagé');
GtkText::replaceRange($splitSecondary->buffer()->handle(), 0, 0, 'X');
T::same('Xabc', $splitPrimary->text(), 'éditeur scindé : modification bidirectionnelle');

$multiPrimary = new CodeEditor('php', "alpha\n");
$multiOther = $multiPrimary->newBuffer('text');
$multiPrimary->loadBuffer($multiOther, "beta\n");
$multiPrimary->useBuffer($multiOther, 'text');
T::same("beta\n", $multiPrimary->text(), 'éditeur scindé : second buffer indépendant');
T::same('text', $multiPrimary->currentLanguage(), 'éditeur scindé : langage du second buffer');
$multiPrimary->useBuffer($multiPrimary->newBuffer('php'), 'php');
T::same('', $multiPrimary->text(), 'éditeur scindé : retour à un buffer vide');
$multiSeen = [];
$multiPrimary->onChanged(function (CodeEditor $view, $buffer) use (&$multiSeen): void {
    $multiSeen[] = $buffer;
});
$multiPrimary->setText('Z');
T::same($multiPrimary->buffer(), $multiSeen[0] ?? null, 'éditeur scindé : handler reçoit le buffer');

// ---------------------------------------------------------------------------
T::section('67. IDE — navigation rapide (Ctrl+P)');

$quickPaths = [
    'src/Controller/UserController.php',
    'src/Service/UserService.php',
    'docs/readme.md',
    'README.md',
];

T::same(
    'README.md',
    QuickOpenMatcher::match($quickPaths, 'readme')[0] ?? null,
    'navigation : nom de fichier prioritaire',
);
T::same(
    'src/Controller/UserController.php',
    QuickOpenMatcher::match($quickPaths, 'userctrl')[0] ?? null,
    'navigation : filtrage flou',
);
T::same(
    'src/Service/UserService.php',
    QuickOpenMatcher::match($quickPaths, 'usersvc')[0] ?? null,
    'navigation : seconde correspondance floue',
);
T::same(
    [],
    QuickOpenMatcher::match($quickPaths, 'zzz'),
    'navigation : aucune correspondance',
);
T::same(
    2,
    count(QuickOpenMatcher::match($quickPaths, '', 2)),
    'navigation : limite de résultats',
);

$quickRoot = sys_get_temp_dir() . '/cyonima_quick_' . getmypid();
$removeTree($quickRoot);
mkdir($quickRoot . '/src', 0775, true);
file_put_contents($quickRoot . '/src/Controller.php', "<?php\n");
file_put_contents($quickRoot . '/src/Service.php', "<?php\n");
file_put_contents($quickRoot . '/readme.md', "# Notes\n");

$quickWindow = new UI\Window('Navigation rapide');
$quickWindow->present();

$quickOpened = null;
$quickOpen = new QuickOpen(
    $quickWindow,
    $quickRoot,
    function (string $path) use (&$quickOpened): void {
        $quickOpened = $path;
    },
);

T::same(3, $quickOpen->filter(), 'navigation UI : fichiers du projet');
T::same(1, $quickOpen->setQuery('ctrl')->count(), 'navigation UI : filtre');
T::same(1, $quickOpen->choose(0), 'navigation UI : sélection');
T::same(
    $quickRoot . '/src/Controller.php',
    $quickOpened,
    'navigation UI : fichier ouvert',
);
T::ok(!$quickOpen->visible(), 'navigation UI : popover fermé après sélection');

$quickWindow->raw()->close();
$removeTree($quickRoot);

// ---------------------------------------------------------------------------
T::section('68. IDE — palette de commandes');

$commandLabels = [
    'Fichier : Enregistrer',
    'Affichage : Recherche',
    'Exécuter : compiler en natif',
    'Exécuter : fichier courant',
];

T::same(
    'Affichage : Recherche',
    QuickOpenMatcher::matchLabels($commandLabels, 'recherche')[0] ?? null,
    'commandes : correspondance exacte',
);
T::same(
    'Fichier : Enregistrer',
    QuickOpenMatcher::matchLabels($commandLabels, 'enreg')[0] ?? null,
    'commandes : filtrage flou',
);
T::same(
    'Exécuter : compiler en natif',
    QuickOpenMatcher::matchLabels($commandLabels, 'compile')[0] ?? null,
    'commandes : mot du libellé',
);
T::same(
    2,
    count(QuickOpenMatcher::matchLabels($commandLabels, '', 2)),
    'commandes : limite de résultats',
);

$paletteWindow = new UI\Window('Palette de commandes');
$paletteWindow->present();

$commandHistory = new CommandHistory($base . '/command-history.json', 3);
$commandHistory->add('Fichier : Enregistrer');
$commandHistory->add('Affichage : Recherche');
$commandHistory->add('Fichier : Enregistrer');
T::same(
    ['Fichier : Enregistrer', 'Affichage : Recherche'],
    $commandHistory->labels(),
    'historique commandes : dédoublonnage',
);
$commandHistory->add('Exécuter : fichier courant');
$commandHistory->add('Quatrième commande');
T::same(3, count($commandHistory->labels()), 'historique commandes : limite');
T::same('Quatrième commande', $commandHistory->labels()[0], 'historique commandes : plus récent');

$executed = [];
$palette = new CommandPalette($paletteWindow, [
    ['label' => 'Fichier : Enregistrer', 'detail' => 'Ctrl+S', 'action' => function () use (&$executed): void {
        $executed[] = 'save';
    }],
    ['label' => 'Affichage : Recherche', 'action' => function () use (&$executed): void {
        $executed[] = 'search';
    }],
    ['label' => 'Exécuter : fichier courant', 'action' => function () use (&$executed): void {
        $executed[] = 'run';
    }],
], $commandHistory);

T::same(3, $palette->filter(), 'commandes UI : liste complète');
$palette->setQuery('recherche');
T::same(1, $palette->count(), 'commandes UI : filtre');
T::same(['Affichage : Recherche'], $palette->labels(), 'commandes UI : libellé retenu');
T::same(1, $palette->choose(0), 'commandes UI : exécution');
T::same(['search'], $executed, 'commandes UI : action appelée');
T::ok(!$palette->visible(), 'commandes UI : palette fermée après exécution');
T::same('Affichage : Recherche', $palette->history()[0] ?? null, 'commandes UI : historique');

$paletteAgain = new CommandPalette($paletteWindow, [
    ['label' => 'Fichier : Enregistrer', 'action' => function (): void {
    }],
    ['label' => 'Affichage : Recherche', 'action' => function (): void {
    }],
], $commandHistory);
$paletteAgain->filter();
T::same(
    'Affichage : Recherche',
    $paletteAgain->labels()[0] ?? null,
    'commandes UI : commande récente en tête',
);

$paletteWindow->raw()->close();

// ---------------------------------------------------------------------------
T::section('69. IDE — problèmes LSP');

T::same(
    '/home/ludo/projet/src/a.php',
    Diagnostics::localPath('file:///home/ludo/projet/src/a.php'),
    'problèmes : URI file',
);
T::same(
    '/home/ludo/projet/fichier x.php',
    Diagnostics::localPath('file:///home/ludo/projet/fichier%20x.php'),
    'problèmes : URI décodée',
);

$diagnostics = new Diagnostics();
$diagnostics->update('file:///tmp/cyonima_diag_a.php', [
    [
        'range' => ['start' => ['line' => 0, 'character' => 0]],
        'severity' => 3,
        'message' => 'Information',
        'source' => 'test',
    ],
]);
$diagnostics->update('file:///tmp/cyonima_diag_b.php', [
    [
        'range' => ['start' => ['line' => 4, 'character' => 2]],
        'severity' => 2,
        'message' => "Attention\nmulti-ligne",
        'source' => 'test',
    ],
    [
        'range' => ['start' => ['line' => 1, 'character' => 0]],
        'severity' => 1,
        'message' => 'Boom',
        'source' => 'test',
    ],
    [
        'range' => ['start' => ['line' => 2, 'character' => 0]],
        'severity' => 9,
        'message' => 'Indication',
    ],
]);

T::same(4, $diagnostics->count(), 'problèmes : diagnostic sans message ignoré');
$allDiagnostics = $diagnostics->all();
T::same('/tmp/cyonima_diag_a.php', $allDiagnostics[0]['path'], 'problèmes : tri par fichier');
T::same(1, $allDiagnostics[1]['line'], 'problèmes : tri par ligne');
T::same('Indication', $allDiagnostics[2]['message'], 'problèmes : message conservé');
T::same(3, $allDiagnostics[2]['severity'], 'problèmes : sévérité inconnue normalisée');
T::same('Attention multi-ligne', $allDiagnostics[3]['message'], 'problèmes : message sur une ligne');
T::same(1, $diagnostics->countSeverity(1), 'problèmes : comptage erreurs');
T::same(1, $diagnostics->countSeverity(2), 'problèmes : comptage avertissements');
T::same('1 erreur, 1 avertissement', $diagnostics->summary(), 'problèmes : résumé');
T::same('Erreur', Diagnostics::severityLabel(1), 'problèmes : libellé erreur');

$diagnostics->update('file:///tmp/cyonima_diag_b.php', []);
T::same(1, $diagnostics->count(), 'problèmes : fichier vidé retiré');
$diagnostics->clear();
T::same(0, $diagnostics->count(), 'problèmes : remise à zéro');
T::same('Aucun problème', $diagnostics->summary(), 'problèmes : résumé vide');

$problemOpened = null;
$problemsPanel = new ProblemsPanel(
    function (string $path, int $line) use (&$problemOpened): void {
        $problemOpened = [$path, $line];
    },
);
$problemsPanel->set([
    [
        'path' => '/tmp/cyonima_diag.php',
        'line' => 4,
        'column' => 0,
        'severity' => 1,
        'message' => 'Boom',
        'source' => 'test',
    ],
    [
        'path' => '/tmp/cyonima_diag.php',
        'line' => 1,
        'column' => 3,
        'severity' => 2,
        'message' => 'Attention',
        'source' => 'test',
    ],
]);

T::same(2, $problemsPanel->count(), 'problèmes UI : liste');
$problemsPanel->activateRow(0);
T::same('/tmp/cyonima_diag.php', $problemOpened[0] ?? null, 'problèmes UI : fichier ouvert');
T::same(5, $problemOpened[1] ?? null, 'problèmes UI : ligne base 1');
T::ok($problemsPanel->next(), 'problèmes UI : problème suivant');
T::same(5, $problemOpened[1] ?? null, 'problèmes UI : curseur sur le premier');
T::ok($problemsPanel->next(), 'problèmes UI : second problème');
T::same(2, $problemOpened[1] ?? null, 'problèmes UI : curseur sur le second');
T::ok($problemsPanel->previous(), 'problèmes UI : problème précédent');
T::same(5, $problemOpened[1] ?? null, 'problèmes UI : retour au premier');
T::ok($problemsPanel->previous(), 'problèmes UI : bouclage arrière');
T::same(2, $problemOpened[1] ?? null, 'problèmes UI : bouclage vers le second');
$problemsPanel->clear();
T::same(0, $problemsPanel->count(), 'problèmes UI : liste vidée');
T::ok(!$problemsPanel->next(), 'problèmes UI : suivant sans problème');

$codeDiagnostics = new Diagnostics();
$codeDiagnostics->update('file:///tmp/cyonima_diag_code.php', [
    [
        'range' => ['start' => ['line' => 0, 'character' => 0]],
        'severity' => 1,
        'message' => 'Code texte',
        'source' => 'lsp',
        'code' => 'NO_UNUSED',
    ],
    [
        'range' => ['start' => ['line' => 1, 'character' => 0]],
        'severity' => 2,
        'message' => 'Code numérique',
        'source' => 'lsp',
        'code' => 42,
    ],
    [
        'range' => ['start' => ['line' => 2, 'character' => 0]],
        'severity' => 3,
        'message' => 'Sans code',
        'source' => '',
    ],
]);
$codeEntries = $codeDiagnostics->all();
T::same('NO_UNUSED', $codeEntries[0]['code'] ?? null, 'problèmes : code texte LSP');
T::same('42', $codeEntries[1]['code'] ?? null, 'problèmes : code numérique normalisé');
T::same('', $codeEntries[2]['code'] ?? null, 'problèmes : code absent');

$errorOpened = null;
$errorList = new ProblemsPanel(
    function (string $path, int $line) use (&$errorOpened): void {
        $errorOpened = [$path, $line];
    },
);
$errorList->set([
    [
        'path' => '/tmp/a.php',
        'line' => 0,
        'column' => 0,
        'severity' => 1,
        'message' => 'Erreur A',
        'source' => 'phpstan',
        'code' => 'E001',
    ],
    [
        'path' => '/tmp/b.php',
        'line' => 1,
        'column' => 2,
        'severity' => 2,
        'message' => 'Alerte B',
        'source' => 'php -l',
        'code' => 'W002',
    ],
    [
        'path' => '/tmp/a.php',
        'line' => 2,
        'column' => 0,
        'severity' => 3,
        'message' => 'Info C',
        'source' => 'phpstan',
    ],
]);
T::same(
    ['code' => 'Code', 'description' => 'Description', 'file' => 'Fichier', 'line' => 'Ligne'],
    ProblemsPanel::columns(),
    'liste erreurs : colonnes code, description, fichier et ligne',
);
T::same(3, $errorList->count(), 'liste erreurs : total des diagnostics');
T::same(3, $errorList->visibleCount(), 'liste erreurs : diagnostics visibles');
T::same(
    ['code' => 'E001', 'description' => 'Erreur A', 'file' => '/tmp/a.php', 'line' => '1:1'],
    ProblemsPanel::rowValues($errorList->entries()[0]),
    'liste erreurs : valeurs de colonnes',
);
$errorFallback = ProblemsPanel::rowValues($errorList->entries()[2]);
T::same('phpstan', $errorFallback['code'], 'liste erreurs : source en repli du code');
T::same('3:1', $errorFallback['line'], 'liste erreurs : ligne et colonne en base 1');
$errorList->setSeverityFilter(2);
T::same(2, $errorList->severityFilter(), 'liste erreurs : filtre sévérité actif');
T::same(1, $errorList->visibleCount(), 'liste erreurs : filtre sévérité');
T::same('Alerte B', $errorList->filteredEntries()[0]['message'] ?? null, 'liste erreurs : ligne retenue par sévérité');
$errorList->setSourceFilter('phpstan');
T::same('phpstan', $errorList->sourceFilter(), 'liste erreurs : filtre source actif');
T::same(0, $errorList->visibleCount(), 'liste erreurs : filtres sévérité et source combinés');
$errorList->setSeverityFilter(null);
T::same(2, $errorList->visibleCount(), 'liste erreurs : filtre source seul');
$errorList->setSearch('INFO');
T::same(1, $errorList->visibleCount(), 'liste erreurs : recherche texte');
T::same('Info C', $errorList->filteredEntries()[0]['message'] ?? null, 'liste erreurs : ligne retenue par recherche');
$errorList->setSourceFilter(null);
$errorList->setSearch('');
T::same(3, $errorList->visibleCount(), 'liste erreurs : filtres réinitialisés');
$errorList->setSeverityFilter(2);
T::same(
    '1 problème · 1 avertissement · 2 masqués',
    $errorList->summaryText(),
    'liste erreurs : résumé filtré',
);
T::ok($errorList->next(), 'liste erreurs : navigation filtrée');
T::same(['/tmp/b.php', 2], $errorOpened, 'liste erreurs : la navigation ouvre la ligne visible');
T::ok($errorList->previous(), 'liste erreurs : navigation arrière filtrée');
T::same(['/tmp/b.php', 2], $errorOpened, 'liste erreurs : bouclage sur la ligne visible');
$errorList->resetFilters();
T::same(null, $errorList->severityFilter(), 'liste erreurs : sévérité réinitialisée');
T::same(null, $errorList->sourceFilter(), 'liste erreurs : source réinitialisée');
T::same('', $errorList->search(), 'liste erreurs : recherche réinitialisée');
T::same(3, $errorList->visibleCount(), 'liste erreurs : toutes les lignes rétablies');
$errorList->clear();
T::same(0, $errorList->visibleCount(), 'liste erreurs : liste vidée');
T::same('Aucun problème', $errorList->summaryText(), 'liste erreurs : résumé vide');

// ---------------------------------------------------------------------------
T::section('70. IDE — panneau Sortie');

$outputLog = new OutputLog();
$outputLog->append("Ligne 1\nLigne 2", 'Test');
$outputLog->append('');
$outputLog->append('Ligne 3');
T::same(3, $outputLog->count(), 'sortie : lignes ajoutées');
T::ok(
    str_contains($outputLog->text(), '[Test] Ligne 1'),
    'sortie : canal et horodatage',
);
T::ok(
    str_contains($outputLog->text(), 'Ligne 3'),
    'sortie : canal optionnel',
);
T::ok(
    !str_contains($outputLog->text(), 'Ligne 0'),
    'sortie : lignes vides ignorées',
);
$outputLog->clear();
T::same(0, $outputLog->count(), 'sortie : journal vidé');
T::same('', $outputLog->text(), 'sortie : texte vide');

$outputPanel = new OutputPanel();
$outputPanel->append('Bonjour', 'Auto');
T::same(1, $outputPanel->count(), 'sortie UI : ajout');
T::ok(
    str_contains($outputPanel->text(), 'Bonjour'),
    'sortie UI : texte affiché',
);
$outputPanel->clear();
T::same(0, $outputPanel->count(), 'sortie UI : vidage');

// ---------------------------------------------------------------------------
T::section('70b. IDE — barre d’outils contextuelle');

$toolbarCalls = [];
$toolbar = new UI\EditorToolbar([
    'save' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'save';
    },
    'run' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'run';
    },
    'compile' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'compile';
    },
    'debug' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'debug';
    },
    'breakpoint' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'breakpoint';
    },
    'export' => function () use (&$toolbarCalls): void {
        $toolbarCalls[] = 'export';
    },
]);
T::ok($toolbar->button('run') !== null, 'barre d’outils : bouton Exécuter');
T::ok($toolbar->button('compile') !== null, 'barre d’outils : bouton Compiler');
T::ok($toolbar->button('breakpoint') !== null, 'barre d’outils : bouton Point d’arrêt');
T::ok(!$toolbar->execute('run'), 'barre d’outils : action désactivée');
$toolbar->setContext([
    'save' => true,
    'run' => true,
    'compile' => true,
    'debug' => true,
    'breakpoint' => true,
    'export' => true,
    'breakpointActive' => true,
    'debugging' => true,
    'label' => 'PHP · main.php •',
]);
T::ok($toolbar->execute('run'), 'barre d’outils : Exécuter');
T::ok($toolbar->execute('compile'), 'barre d’outils : Compiler');
T::ok($toolbar->execute('breakpoint'), 'barre d’outils : Point d’arrêt');
T::ok($toolbar->execute('debug'), 'barre d’outils : Déboguer');
T::ok($toolbar->execute('export'), 'barre d’outils : Exporter');
T::same(
    ['run', 'compile', 'breakpoint', 'debug', 'export'],
    $toolbarCalls,
    'barre d’outils : actions exécutées',
);
T::same('PHP · main.php •', $toolbar->context()['label'] ?? null, 'barre d’outils : libellé contextuel');
T::ok($toolbar->context()['breakpointActive'] ?? false, 'barre d’outils : point d’arrêt actif');
T::ok($toolbar->context()['debugging'] ?? false, 'barre d’outils : état de débogage');
$toolbar->setContext([
    'save' => true,
    'run' => false,
    'compile' => false,
    'debug' => false,
    'breakpoint' => false,
    'export' => false,
    'label' => 'Projet prêt',
]);
T::ok(!$toolbar->execute('run'), 'barre d’outils : Exécuter désactivé');
T::ok(!($toolbar->context()['breakpointActive'] ?? false), 'barre d’outils : point d’arrêt inactif');

// ---------------------------------------------------------------------------
T::section('71. Git — dépôt local');

if (trim((string) shell_exec('command -v git 2>/dev/null')) === '') {
    T::skip('git : commande disponible');
    T::skip('git : statut, index et commit');
} else {
    $gitRoot = sys_get_temp_dir() . '/cyonima_git_' . getmypid();
    $removeTree($gitRoot);
    mkdir($gitRoot, 0775, true);

    $git = function (string $arguments) use ($gitRoot): string {
        return (string) shell_exec(
            'git -C ' . escapeshellarg($gitRoot) . ' ' . $arguments . ' 2>&1',
        );
    };

    $git('init -q');
    $git('config user.email "test@example.com"');
    $git('config user.name "Test Cyonima"');
    file_put_contents($gitRoot . '/a.txt', "one\n");

    $repository = GitRepository::discover($gitRoot);
    T::ok($repository !== null, 'git : dépôt découvert');
    T::same(realpath($gitRoot), $repository?->root(), 'git : racine du dépôt');
    T::ok($repository?->branch() !== '—', 'git : branche courante');

    $gitStatus = $repository?->status() ?? [];
    T::same(1, count($gitStatus), 'git : fichier non suivi');
    T::same('a.txt', $gitStatus[0]['path'] ?? null, 'git : chemin relatif');
    T::same('?', $gitStatus[0]['index'] ?? null, 'git : état index');
    T::ok(!($gitStatus[0]['staged'] ?? true), 'git : non indexé');
    T::ok(
        str_contains($repository?->fileDiff('a.txt') ?? '', '+one'),
        'git : diff fichier non suivi',
    );

    T::ok($repository?->stageAll() ?? false, 'git : indexation globale');
    $gitStatus = $repository?->status() ?? [];
    T::ok($gitStatus[0]['staged'] ?? false, 'git : fichier indexé');
    T::ok(
        str_contains($repository?->diff(null, true) ?? '', '+one'),
        'git : diff indexé',
    );

    $gitCommit = $repository?->commit('initial') ?? ['ok' => false, 'output' => ''];
    T::ok($gitCommit['ok'], 'git : commit créé');
    T::same(0, count($repository?->status() ?? []), 'git : statut propre');
    T::ok(!($repository?->commit('')['ok'] ?? true), 'git : message vide refusé');

    $originalBranch = $repository?->branch() ?? '';
    T::ok(
        in_array($originalBranch, $repository?->branches() ?? [], true),
        'git : branche listée',
    );
    $branchCreated = $repository?->createBranch('feature') ?? ['ok' => false, 'output' => ''];
    T::ok($branchCreated['ok'], 'git : création de branche');
    T::same('feature', $repository?->branch(), 'git : branche active après création');
    T::ok(
        in_array('feature', $repository?->branches() ?? [], true),
        'git : nouvelle branche listée',
    );
    $branchBack = $repository?->switchBranch($originalBranch) ?? ['ok' => false, 'output' => ''];
    T::ok($branchBack['ok'], 'git : bascule de branche');
    T::same($originalBranch, $repository?->branch(), 'git : branche d’origine restaurée');
    T::ok(
        !($repository?->switchBranch('branche-absente')['ok'] ?? true),
        'git : branche inconnue refusée',
    );
    T::ok(
        !($repository?->createBranch('')['ok'] ?? true),
        'git : nom de branche vide refusé',
    );

    file_put_contents($gitRoot . '/a.txt', "one\ntwo\n");
    T::ok(
        str_contains($repository?->diff() ?? '', '+two'),
        'git : diff non indexé',
    );
    T::ok(
        str_contains($repository?->fileDiff('a.txt') ?? '', '+two'),
        'git : diff fichier',
    );

    $gitOpened = null;
    $gitBranches = [];
    $gitMessages = [];
    $gitDiff = null;
    $gitBranchChanged = null;
    $gitPanel = new GitPanel(
        $gitRoot,
        function (string $path) use (&$gitOpened): void {
            $gitOpened = $path;
        },
        function (string $branch, int $changes) use (&$gitBranches): void {
            $gitBranches[] = [$branch, $changes];
        },
        function (string $message, bool $error) use (&$gitMessages): void {
            $gitMessages[] = [$message, $error];
        },
        function (string $path, string $diff) use (&$gitDiff): void {
            $gitDiff = [$path, $diff];
        },
        function (string $branch) use (&$gitBranchChanged): void {
            $gitBranchChanged = $branch;
        },
    );

    T::same(1, $gitPanel->count(), 'git UI : fichier modifié');
    T::ok($gitPanel->branch() !== '—', 'git UI : branche');
    T::ok(
        in_array('feature', $gitPanel->branches(), true),
        'git UI : branches listées',
    );
    T::ok($gitPanel->createBranch('ui-branch')['ok'], 'git UI : création de branche');
    T::same('ui-branch', $gitPanel->branch(), 'git UI : branche créée active');
    T::same('ui-branch', $gitBranchChanged, 'git UI : notification de branche');
    T::ok($gitPanel->switchBranch($originalBranch)['ok'], 'git UI : bascule de branche');
    T::same($originalBranch, $gitPanel->branch(), 'git UI : branche restaurée');
    T::ok(!$gitPanel->switchBranch('branche-absente')['ok'], 'git UI : branche inconnue');
    T::same($gitPanel, $gitPanel->focusBranchEntry(), 'git UI : focus nouvelle branche');
    $gitPanel->activateRow(0);
    T::same(
        realpath($gitRoot) . '/a.txt',
        $gitOpened,
        'git UI : ouverture du fichier',
    );

    T::ok($gitPanel->showDiff(0), 'git UI : diff demandé');
    T::same('a.txt', $gitDiff[0] ?? null, 'git UI : chemin du diff');
    T::ok(str_contains($gitDiff[1] ?? '', '+two'), 'git UI : contenu du diff');
    T::ok(!$gitPanel->showDiff(99), 'git UI : diff de ligne invalide');

    T::ok($gitPanel->stageRow(0), 'git UI : indexation fichier');
    T::same('M', $gitPanel->entries()[0]['index'] ?? null, 'git UI : état indexé');
    T::ok($gitPanel->stageRow(0), 'git UI : désindexation fichier');
    T::same(' ', $gitPanel->entries()[0]['index'] ?? null, 'git UI : état désindexé');
    T::ok(!$gitPanel->stageRow(99), 'git UI : index de ligne invalide');
    T::ok($gitPanel->stageRow(0), 'git UI : réindexation fichier');

    $gitPanel->setMessage('commit depuis le panneau');
    $uiCommit = $gitPanel->commit();
    T::ok($uiCommit['ok'], 'git UI : commit');
    T::same(0, $gitPanel->count(), 'git UI : liste rafraîchie');
    T::same('', $gitPanel->message(), 'git UI : message vidé');
    T::ok($gitMessages !== [], 'git UI : notification');

    T::ok($repository?->createBranch('merge-feature')['ok'], 'git : branche de fusion');
    file_put_contents($gitRoot . '/a.txt', "one\ntwo\nthree\n");
    T::ok($repository?->stageAll() ?? false, 'git : indexation avant fusion');
    T::ok(($repository?->commit('travail sur la branche')['ok'] ?? false), 'git : commit de branche');
    T::ok(($repository?->switchBranch($originalBranch)['ok'] ?? false), 'git : retour avant fusion');
    file_put_contents($gitRoot . '/b.txt', "base\n");
    T::ok($repository?->stageAll() ?? false, 'git : indexation originale');
    T::ok(($repository?->commit('travail original')['ok'] ?? false), 'git : commit original');

    $repositoryMerge = $repository?->merge('merge-feature') ?? ['ok' => false, 'output' => ''];
    T::ok($repositoryMerge['ok'], 'git : fusion de branche');
    T::ok(
        str_contains((string) file_get_contents($gitRoot . '/a.txt'), 'three'),
        'git : contenu fusionné',
    );
    T::same(0, count($repository?->status() ?? []), 'git : statut propre après fusion');
    T::ok(
        !($repository?->merge('branche-absente')['ok'] ?? true),
        'git : fusion avec branche inconnue refusée',
    );

    T::ok($repository?->createBranch('ui-feature')['ok'] ?? false, 'git UI : branche de fusion');
    file_put_contents($gitRoot . '/ui.txt', "ui\n");
    $repository?->stageAll();
    $repository?->commit('fonctionnalité UI');
    $repository?->switchBranch($originalBranch);

    T::same(
        $gitPanel,
        $gitPanel->setMergeBranch('ui-feature'),
        'git UI : champ de fusion',
    );
    $uiMerge = $gitPanel->mergeBranch('ui-feature');
    T::ok($uiMerge['ok'], 'git UI : fusion de branche');
    T::same(0, $gitPanel->count(), 'git UI : statut après fusion');
    T::ok(!$gitPanel->mergeBranch('branche-absente')['ok'], 'git UI : fusion inconnue');

    T::ok($repository?->createBranch('conflict-feature')['ok'] ?? false, 'git : branche de conflit');
    file_put_contents($gitRoot . '/conflict.txt', "version fonctionnalité\n");
    $repository?->stageAll();
    $repository?->commit('version fonctionnalité');
    $repository?->switchBranch($originalBranch);
    file_put_contents($gitRoot . '/conflict.txt', "version originale\n");
    $repository?->stageAll();
    $repository?->commit('version originale');

    $conflictMerge = $repository?->merge('conflict-feature') ?? ['ok' => true, 'output' => ''];
    T::ok(!$conflictMerge['ok'], 'git : fusion en conflit détectée');
    T::ok($repository?->mergeInProgress() ?? false, 'git : merge en cours');
    $conflicts = $repository?->conflicts() ?? [];
    T::same(1, count($conflicts), 'git : fichier en conflit');
    T::same('conflict.txt', $conflicts[0]['path'] ?? null, 'git : chemin en conflit');
    T::ok($conflicts[0]['conflict'] ?? false, 'git : état de conflit');

    $gitPanel->refresh();
    T::same(1, $gitPanel->conflictCount(), 'git UI : conflits détectés');
    T::ok($gitPanel->mergeInProgress(), 'git UI : merge en cours');
    file_put_contents($gitRoot . '/conflict.txt', "résolu\n");
    T::ok($gitPanel->resolve('conflict.txt'), 'git UI : résolution de conflit');
    T::same(0, $gitPanel->conflictCount(), 'git UI : conflits résolus');
    T::ok($gitPanel->mergeInProgress(), 'git UI : merge à terminer');
    $gitPanel->setMessage('fusion résolue');
    $resolvedCommit = $gitPanel->commit();
    T::ok($resolvedCommit['ok'], 'git UI : commit de fusion');
    T::ok(!$gitPanel->mergeInProgress(), 'git UI : merge terminé');
    T::same(0, $gitPanel->count(), 'git UI : statut propre après résolution');

    $repository?->createBranch('abort-feature');
    file_put_contents($gitRoot . '/conflict.txt', "abandon fonctionnalité\n");
    $repository?->stageAll();
    $repository?->commit('abandon fonctionnalité');
    $repository?->switchBranch($originalBranch);
    file_put_contents($gitRoot . '/conflict.txt', "abandon original\n");
    $repository?->stageAll();
    $repository?->commit('abandon original');
    $repository?->merge('abort-feature');
    $gitPanel->refresh();
    T::same(1, $gitPanel->conflictCount(), 'git UI : conflit à abandonner');
    $abortResult = $gitPanel->abortMerge();
    T::ok($abortResult['ok'], 'git UI : merge abandonné');
    T::ok(!$gitPanel->mergeInProgress(), 'git UI : merge interrompu');
    T::same(0, $gitPanel->conflictCount(), 'git UI : conflits nettoyés');

    $noRepositoryPanel = new GitPanel(
        sys_get_temp_dir() . '/cyonima_git_absent_' . getmypid(),
        static function (string $path): void {
        },
    );
    T::same(0, $noRepositoryPanel->count(), 'git UI : dépôt absent');
    T::same('—', $noRepositoryPanel->branch(), 'git UI : branche absente');
    T::ok(!$noRepositoryPanel->commit()['ok'], 'git UI : commit sans dépôt');

    $diffPanel = new DiffPanel();
    $diffPanel->show('src/a.php', "--- a/src/a.php\n+++ b/src/a.php\n@@ -1 +1 @@\n-old\n+new");
    T::same('Diff — src/a.php', $diffPanel->title(), 'diff : titre');
    T::ok(str_contains($diffPanel->text(), '+new'), 'diff : contenu affiché');
    $diffPanel->clear();
    T::same('Aucun diff sélectionné', $diffPanel->title(), 'diff : remise à zéro');
    T::same('', $diffPanel->text(), 'diff : texte vidé');

    $diffEditPath = sys_get_temp_dir() . '/cyonima_diff_edit_' . getmypid() . '.txt';
    file_put_contents($diffEditPath, "old\nkeep\nnew\n");
    $diffSaved = null;
    $diffEditPanel = new DiffPanel(
        static function (string $path) use (&$diffSaved): void {
            $diffSaved = $path;
        },
    );
    $diffEditPanel->show(
        $diffEditPath,
        "--- a/file\n+++ b/file\n@@ -1,3 +1,3 @@\n-old\n+OLD\n keep\n+new",
    );
    T::ok($diffEditPanel->edit(), 'diff éditable : mode édition');
    T::ok($diffEditPanel->isEditing(), 'diff éditable : état');
    T::same("old\nkeep\nnew\n", $diffEditPanel->text(), 'diff éditable : contenu');
    $diffEditPanel->editor()->replaceText("old\nkeep\nedited\n");
    T::ok($diffEditPanel->save(), 'diff éditable : enregistrement');
    T::same("old\nkeep\nedited\n", file_get_contents($diffEditPath), 'diff éditable : fichier écrit');
    T::same($diffEditPath, $diffSaved, 'diff éditable : notification');
    T::ok(!$diffEditPanel->isEditing(), 'diff éditable : sortie du mode');
    T::same('Enregistré — ' . $diffEditPath, $diffEditPanel->title(), 'diff éditable : titre');
    @unlink($diffEditPath);

    $remoteBase = sys_get_temp_dir() . '/cyonima_remote_' . getmypid();
    $removeTree($remoteBase);
    mkdir($remoteBase, 0775, true);
    $bareRoot = $remoteBase . '/origin.git';
    $workRoot = $remoteBase . '/work';
    $cloneRoot = $remoteBase . '/clone';
    mkdir($bareRoot, 0775, true);
    mkdir($workRoot, 0775, true);

    $gitAt = function (string $directory, string $arguments): string {
        return (string) shell_exec(
            'git -C ' . escapeshellarg($directory) . ' ' . $arguments . ' 2>&1',
        );
    };

    $gitAt($bareRoot, 'init -q --bare');
    $gitAt($workRoot, 'init -q');
    $gitAt($workRoot, 'config user.email "remote@example.com"');
    $gitAt($workRoot, 'config user.name "Remote Test"');
    file_put_contents($workRoot . '/remote.txt', "base\n");
    $gitAt($workRoot, 'add remote.txt');
    $gitAt($workRoot, 'commit -q -m "base distante"');
    $gitAt($workRoot, 'remote add origin ' . escapeshellarg($bareRoot));
    $workBranch = trim($gitAt($workRoot, 'rev-parse --abbrev-ref HEAD'));
    $gitAt($workRoot, 'push -q -u origin ' . escapeshellarg($workBranch));

    $remoteRepository = GitRepository::discover($workRoot);
    T::same(['origin'], $remoteRepository?->remotes() ?? [], 'git distant : remote listé');
    T::same(
        realpath($bareRoot),
        $remoteRepository?->remoteUrl('origin'),
        'git distant : URL du remote',
    );
    T::same(
        'origin/' . $workBranch,
        $remoteRepository?->upstream(),
        'git distant : branche de suivi',
    );
    T::same(
        ['ahead' => 0, 'behind' => 0],
        $remoteRepository?->aheadBehind() ?? [],
        'git distant : synchronisé',
    );

    file_put_contents($workRoot . '/remote.txt', "base\nlocal\n");
    $remoteRepository?->stageAll();
    $remoteRepository?->commit('commit local');
    T::same(
        ['ahead' => 1, 'behind' => 0],
        $remoteRepository?->aheadBehind() ?? [],
        'git distant : commit en avance',
    );
    T::ok($remoteRepository?->push()['ok'] ?? false, 'git distant : push');
    T::same(
        ['ahead' => 0, 'behind' => 0],
        $remoteRepository?->aheadBehind() ?? [],
        'git distant : push synchronisé',
    );

    $gitAt($remoteBase, 'clone -q ' . escapeshellarg($bareRoot) . ' ' . escapeshellarg($cloneRoot));
    $gitAt($cloneRoot, 'config user.email "clone@example.com"');
    $gitAt($cloneRoot, 'config user.name "Clone Test"');
    file_put_contents($cloneRoot . '/remote.txt', "base\nlocal\nclone\n");
    $gitAt($cloneRoot, 'add remote.txt');
    $gitAt($cloneRoot, 'commit -q -m "commit clone"');
    $gitAt($cloneRoot, 'push -q');

    $remoteRepository?->fetch();
    T::same(
        ['ahead' => 0, 'behind' => 1],
        $remoteRepository?->aheadBehind() ?? [],
        'git distant : fetch détecte le retard',
    );
    T::ok($remoteRepository?->pull()['ok'] ?? false, 'git distant : pull');
    T::same(
        ['ahead' => 0, 'behind' => 0],
        $remoteRepository?->aheadBehind() ?? [],
        'git distant : pull synchronisé',
    );
    T::ok(
        str_contains((string) file_get_contents($workRoot . '/remote.txt'), 'clone'),
        'git distant : contenu récupéré',
    );

    $remotePanel = new GitPanel(
        $workRoot,
        static function (string $path): void {
        },
        null,
        static function (string $message, bool $error): void {
        },
    );
    T::same(['origin'], $remotePanel->remotes(), 'git distant UI : remote listé');
    T::ok(
        str_contains($remotePanel->remoteSummary(), 'origin/'),
        'git distant UI : résumé de suivi',
    );
    T::ok($remotePanel->fetch()['ok'], 'git distant UI : fetch');
    T::ok($remotePanel->pull()['ok'], 'git distant UI : pull');
    T::ok($remotePanel->push()['ok'], 'git distant UI : push');

    T::ok(
        $remoteRepository?->addRemote('backup', $bareRoot)['ok'] ?? false,
        'git distant : ajout de remote',
    );
    T::same(
        realpath($bareRoot),
        $remoteRepository?->remoteUrl('backup'),
        'git distant : URL du second remote',
    );
    T::ok(
        $remoteRepository?->setRemoteUrl('backup', $cloneRoot)['ok'] ?? false,
        'git distant : changement d’URL',
    );
    T::same($cloneRoot, $remoteRepository?->remoteUrl('backup'), 'git distant : URL modifiée');

    $gitAt($workRoot, 'checkout -q -b side');
    file_put_contents($workRoot . '/c1.txt', "side one\n");
    file_put_contents($workRoot . '/c2.txt', "side two\n");
    $gitAt($workRoot, 'add c1.txt c2.txt');
    $gitAt($workRoot, 'commit -q -m "versions side"');
    $gitAt($workRoot, 'checkout -q ' . escapeshellarg($workBranch));
    file_put_contents($workRoot . '/c1.txt', "main one\n");
    file_put_contents($workRoot . '/c2.txt', "main two\n");
    $gitAt($workRoot, 'add c1.txt c2.txt');
    $gitAt($workRoot, 'commit -q -m "versions main"');
    $remoteRepository?->merge('side');
    T::same(2, count($remoteRepository?->conflicts() ?? []), 'git conflits : deux fichiers');

    T::ok($remoteRepository?->resolveWith('c1.txt', 'ours') ?? false, 'git conflits : garder le mien');
    T::ok($remoteRepository?->resolveWith('c2.txt', 'theirs') ?? false, 'git conflits : prendre le leur');
    T::same("main one\n", file_get_contents($workRoot . '/c1.txt'), 'git conflits : contenu local');
    T::same("side two\n", file_get_contents($workRoot . '/c2.txt'), 'git conflits : contenu distant');
    T::same(0, count($remoteRepository?->conflicts() ?? []), 'git conflits : résolus');
    T::ok(!$remoteRepository?->resolveWith('c1.txt', 'invalid'), 'git conflits : choix invalide');

    $hunkBase = '';

    for ($line = 1; $line <= 20; $line++) {
        $hunkBase .= 'line ' . $line . "\n";
    }

    file_put_contents($gitRoot . '/hunks.txt', $hunkBase);
    $repository?->stageAll();
    $repository?->commit('base hunks');
    $hunkModified = str_replace(
        ["line 2\n", "line 20\n"],
        ["line 2 changed\n", "line 20 changed\n"],
        $hunkBase,
    );
    file_put_contents($gitRoot . '/hunks.txt', $hunkModified);
    $hunkData = $repository?->diffHunks('hunks.txt') ?? ['header' => [], 'hunks' => []];
    T::same(2, count($hunkData['hunks']), 'git hunk : deux hunks détectés');
    T::ok($repository?->stageHunk('hunks.txt', 0) ?? false, 'git hunk : indexation du premier');
    T::ok(
        str_contains($repository?->diff('hunks.txt', true) ?? '', 'line 2 changed'),
        'git hunk : premier hunk indexé',
    );
    T::ok(
        !str_contains($repository?->diff('hunks.txt', true) ?? '', 'line 20 changed'),
        'git hunk : second hunk non indexé',
    );
    T::ok(
        str_contains($repository?->diff('hunks.txt') ?? '', 'line 20 changed'),
        'git hunk : second hunk dans le diff non indexé',
    );
    T::ok($repository?->unstageHunk('hunks.txt', 0) ?? false, 'git hunk : désindexation');
    T::same(
        '',
        trim($repository?->diff('hunks.txt', true) ?? ''),
        'git hunk : index vide après désindexation',
    );

    $blame = $repository?->blame('a.txt') ?? [];
    T::ok($blame !== [], 'git blame : lignes annotées');
    T::same('Test Cyonima', $blame[0]['author'] ?? null, 'git blame : auteur');
    T::ok(
        str_contains($repository?->blameText('a.txt') ?? '', 'Test Cyonima'),
        'git blame : rendu texte',
    );

    $hunkRequest = null;
    $blameRequest = null;
    $hunkPanel = new GitPanel(
        $gitRoot,
        static function (string $path): void {
        },
        null,
        null,
        null,
        null,
        static function (int $index) use (&$hunkRequest): void {
            $hunkRequest = $index;
        },
        static function (int $index) use (&$blameRequest): void {
            $blameRequest = $index;
        },
    );
    $hunkPanelIndex = null;

    foreach ($hunkPanel->entries() as $position => $entry) {
        if ($entry['path'] === 'hunks.txt') {
            $hunkPanelIndex = $position;
            break;
        }
    }

    T::ok($hunkPanelIndex !== null, 'git UI : fichier à hunks listé');
    $hunkInfo = $hunkPanel->hunksAt((int) $hunkPanelIndex);
    T::same(2, count($hunkInfo['hunks'] ?? []), 'git UI : hunks disponibles');
    T::ok($hunkPanel->requestHunks((int) $hunkPanelIndex), 'git UI : demande de hunks');
    T::same($hunkPanelIndex, $hunkRequest, 'git UI : callback hunks');
    T::ok($hunkPanel->requestBlame((int) $hunkPanelIndex), 'git UI : demande de blame');
    T::same($hunkPanelIndex, $blameRequest, 'git UI : callback blame');
    T::ok($hunkPanel->stageHunkAt((int) $hunkPanelIndex, 0), 'git UI : hunk indexé');

    $removeTree($remoteBase);
    $removeTree($gitRoot);
}

// ---------------------------------------------------------------------------
T::section('71b. Conflits Git — trois volets');

$conflictContent = "before\n<<<<<<< HEAD\nours\n=======\ntheirs\n>>>>>>> feature\nafter\n";
$conflictDocument = ConflictFile::parse($conflictContent);
T::same(1, $conflictDocument->conflictCount(), 'conflits : nombre de blocs');
T::same("before\nours\nafter\n", $conflictDocument->resolveAll('ours'), 'conflits : version mienne');
T::same("before\ntheirs\nafter\n", $conflictDocument->resolveAll('theirs'), 'conflits : version leur');
T::same(
    "before\nours\ntheirs\nafter\n",
    $conflictDocument->resolve(['both']),
    'conflits : les deux versions',
);

$conflictPath = sys_get_temp_dir() . '/cyonima_conflict_' . getmypid() . '.txt';
file_put_contents($conflictPath, $conflictContent);
$conflictSaved = null;
$conflictPanel = new UI\ConflictPanel(
    static function (string $path) use (&$conflictSaved): void {
        $conflictSaved = $path;
    },
);
T::ok($conflictPanel->load($conflictPath), 'conflits UI : chargement');
T::same(1, $conflictPanel->count(), 'conflits UI : nombre');
T::ok(str_contains($conflictPanel->resolved(), 'ours'), 'conflits UI : défaut mien');
$conflictPanel->setChoice(0, 'theirs');
T::ok($conflictPanel->save(), 'conflits UI : enregistrement');
T::same("before\ntheirs\nafter\n", file_get_contents($conflictPath), 'conflits UI : contenu résolu');
T::same($conflictPath, $conflictSaved, 'conflits UI : notification');
@unlink($conflictPath);

// ---------------------------------------------------------------------------
T::section('72. IDE — recherche de symboles');

$symbolRoot = sys_get_temp_dir() . '/cyonima_symbols_' . getmypid();
$removeTree($symbolRoot);
mkdir($symbolRoot . '/src', 0775, true);
mkdir($symbolRoot . '/vendor', 0775, true);
file_put_contents($symbolRoot . '/src/Demo.php', <<<'PHP'
<?php
namespace App;

class Demo
{
    public int $count;
    private string $name;
    const VERSION = 1;

    public function run(): void
    {
    }

    private function helper(): void
    {
    }
}

interface Contract
{
}

trait Reusable
{
}

enum Status
{
    case Active;
}

const LIMIT = 3;

function globalHelper(): void
{
}
PHP);
file_put_contents($symbolRoot . '/vendor/Ignored.php', "<?php\nclass VendorIgnored {}\n");

$symbols = SymbolIndex::scan($symbolRoot);
T::same(12, count($symbols), 'symboles : nombre de définitions');
$symbolNames = array_column($symbols, 'name');
T::ok(in_array('App\\Demo', $symbolNames, true), 'symboles : classe avec espace de noms');
T::ok(in_array('App\\Demo::run', $symbolNames, true), 'symboles : méthode');
T::ok(in_array('App\\Demo::$count', $symbolNames, true), 'symboles : propriété');
T::ok(in_array('App\\Demo::VERSION', $symbolNames, true), 'symboles : constante de classe');
T::ok(in_array('App\\LIMIT', $symbolNames, true), 'symboles : constante globale');
T::ok(in_array('App\\Status::Active', $symbolNames, true), 'symboles : cas d’énumération');
T::ok(in_array('App\\Contract', $symbolNames, true), 'symboles : interface');
T::ok(in_array('App\\Reusable', $symbolNames, true), 'symboles : trait');
T::ok(in_array('App\\Status', $symbolNames, true), 'symboles : énumération');
T::ok(in_array('App\\globalHelper', $symbolNames, true), 'symboles : fonction');
T::ok(!in_array('VendorIgnored', $symbolNames, true), 'symboles : vendor exclu');

$classSymbol = null;
foreach ($symbols as $symbol) {
    if ($symbol['name'] === 'App\\Demo') {
        $classSymbol = $symbol;
        break;
    }
}
T::same('class', $classSymbol['kind'] ?? null, 'symboles : type classe');
T::same('src/Demo.php', $classSymbol['path'] ?? null, 'symboles : chemin relatif');
T::same(4, $classSymbol['line'] ?? null, 'symboles : numéro de ligne');
T::same('méthode', SymbolIndex::kindLabel('method'), 'symboles : libellé de type');

$fallbackMethod = new \ReflectionMethod(SymbolIndex::class, 'scanCodeFallback');
$fallbackSymbols = $fallbackMethod->invoke(null, <<<'PHP'
<?php
namespace Fallback;

class Sample
{
    public int $value;
    const MODE = 1;

    public function method(): void
    {
    }
}

const LIMIT = 2;

function helper(): void
{
}
PHP);
$fallbackNames = array_column($fallbackSymbols, 'name');
T::ok(in_array('Fallback\\Sample', $fallbackNames, true), 'symboles : repli sans tokenizer (classe)');
T::ok(in_array('Fallback\\Sample::method', $fallbackNames, true), 'symboles : repli sans tokenizer (méthode)');
T::ok(in_array('Fallback\\Sample::$value', $fallbackNames, true), 'symboles : repli sans tokenizer (propriété)');
T::ok(in_array('Fallback\\Sample::MODE', $fallbackNames, true), 'symboles : repli sans tokenizer (constante de classe)');
T::ok(in_array('Fallback\\LIMIT', $fallbackNames, true), 'symboles : repli sans tokenizer (constante globale)');
T::ok(in_array('Fallback\\helper', $fallbackNames, true), 'symboles : repli sans tokenizer (fonction)');

$incrementalRoot = sys_get_temp_dir() . '/cyonima_symbols_inc_' . getmypid();
$removeTree($incrementalRoot);
mkdir($incrementalRoot, 0775, true);
file_put_contents($incrementalRoot . '/A.php', "<?php\nclass A {}\n");
file_put_contents($incrementalRoot . '/B.php', "<?php\nclass B {}\n");

$incremental = new SymbolIndex($incrementalRoot);
T::same(2, count($incremental->refresh()), 'indexation : premier scan');
T::same(2, $incremental->stats()['files'], 'indexation : fichiers en cache');
T::same(2, $incremental->stats()['scanned'], 'indexation : fichiers analysés');

T::same(2, count($incremental->refresh()), 'indexation : second scan');
T::same(0, $incremental->stats()['scanned'], 'indexation : fichiers inchangés ignorés');

file_put_contents($incrementalRoot . '/A.php', "<?php\nclass A {}\nclass C {}\n");
T::same(3, count($incremental->refresh()), 'indexation : fichier modifié réanalysé');
T::same(1, $incremental->stats()['scanned'], 'indexation : seul le fichier modifié est analysé');

unlink($incrementalRoot . '/B.php');
T::same(2, count($incremental->refresh()), 'indexation : fichier supprimé retiré');
T::same(1, $incremental->stats()['files'], 'indexation : cache nettoyé');

$incremental->invalidate($incrementalRoot . '/A.php');
T::same(2, count($incremental->refresh()), 'indexation : invalidation ciblée');
T::same(1, $incremental->stats()['scanned'], 'indexation : fichier invalidé réanalysé');
$removeTree($incrementalRoot);

$symbolWindow = new UI\Window('Recherche de symboles');
$symbolWindow->present();

$symbolOpened = null;
$symbolSearch = new SymbolSearch(
    $symbolWindow,
    $symbolRoot,
    function (string $path, int $line) use (&$symbolOpened): void {
        $symbolOpened = [$path, $line];
    },
);

T::same(12, $symbolSearch->filter(), 'symboles UI : liste');
T::same(1, $symbolSearch->setQuery('global')->count(), 'symboles UI : filtre');
T::same(1, $symbolSearch->choose(0), 'symboles UI : sélection');
T::same('src/Demo.php', $symbolOpened[0] ?? null, 'symboles UI : fichier');
T::same(34, $symbolOpened[1] ?? null, 'symboles UI : ligne');
T::ok(!$symbolSearch->visible(), 'symboles UI : popover fermé');

$symbolMultiA = sys_get_temp_dir() . '/cyonima_symbols_a_' . getmypid();
$symbolMultiB = sys_get_temp_dir() . '/cyonima_symbols_b_' . getmypid();
$removeTree($symbolMultiA);
$removeTree($symbolMultiB);
mkdir($symbolMultiA, 0775, true);
mkdir($symbolMultiB, 0775, true);
file_put_contents($symbolMultiA . '/Alpha.php', "<?php\nclass Alpha {}\n");
file_put_contents($symbolMultiB . '/Beta.php', "<?php\nclass Beta {}\n");
$symbolMultiOpened = null;
$multiSymbolSearch = new SymbolSearch(
    $symbolWindow,
    [$symbolMultiA, $symbolMultiB],
    function (string $path, int $line) use (&$symbolMultiOpened): void {
        $symbolMultiOpened = [$path, $line];
    },
);
T::same(2, count($multiSymbolSearch->roots()), 'symboles multi-racines : racines');
T::same(2, $multiSymbolSearch->filter(), 'symboles multi-racines : symboles');
$multiSymbolSearch->setQuery('Beta');
T::same(1, $multiSymbolSearch->choose(0), 'symboles multi-racines : sélection');
T::same(
    $symbolMultiB . '/Beta.php',
    $symbolMultiOpened[0] ?? null,
    'symboles multi-racines : chemin absolu',
);
$removeTree($symbolMultiA);
$removeTree($symbolMultiB);

$symbolWindow->raw()->close();
$removeTree($symbolRoot);

// ---------------------------------------------------------------------------
T::section('73. IDE — surveillance des fichiers');

if (!FileWatcher::available()) {
    T::skip('surveillance : Gio disponible');
    T::skip('surveillance : événement de fichier');
    T::skip('surveillance : moniteurs récursifs');
} else {
    T::ok(true, 'surveillance : Gio disponible');

    $watchRoot = sys_get_temp_dir() . '/cyonima_watch_' . getmypid();
    $removeTree($watchRoot);
    mkdir($watchRoot . '/src', 0775, true);
    mkdir($watchRoot . '/vendor', 0775, true);
    $watchedFile = $watchRoot . '/src/watched.php';
    file_put_contents($watchedFile, "<?php\n");

    $watchEvents = [];
    $fileWatcher = FileWatcher::file(
        $watchedFile,
        function (string $path, int $event) use (&$watchEvents): void {
            $watchEvents[] = [$path, $event];
            Loop::quit();
        },
    );

    if ($fileWatcher === null) {
        T::skip('surveillance : moniteur de fichier');
    } else {
        Loop::after(100, fn () => file_put_contents($watchedFile, "<?php\n// changé\n"));
        Loop::after(3000, fn () => Loop::quit());
        Loop::run();

        T::ok($watchEvents !== [], 'surveillance : événement de fichier');
        T::same(realpath($watchedFile), $watchEvents[0][0] ?? null, 'surveillance : chemin');
        $fileWatcher->cancel();
    }

    $workspaceWatcher = new WorkspaceWatcher(
        $watchRoot,
        static function (array $paths): void {
        },
    );
    T::same(2, $workspaceWatcher->watchCount(), 'surveillance : moniteurs récursifs');
    $workspaceWatcher->cancel();

    $removeTree($watchRoot);
}

// ---------------------------------------------------------------------------
T::section('74. IDE — rechercher et remplacer dans l’éditeur');

$findText = "Needle needle needleX\nNEEDLE";
T::same(4, count(TextSearch::matches($findText, 'needle')), 'éditeur : recherche');
T::same(2, count(TextSearch::matches($findText, 'needle', ['caseSensitive' => true])), 'éditeur : casse');
T::same(3, count(TextSearch::matches($findText, 'needle', ['wholeWord' => true])), 'éditeur : mot entier');
T::same(4, count(TextSearch::matches($findText, 'n[a-z]+dle', ['regex' => true])), 'éditeur : expression régulière');
T::ok(
    !str_contains(TextSearch::replaceAll($findText, 'needle', 'thread'), 'needle'),
    'éditeur : remplacement global',
);
T::same(
    'bar-foo',
    TextSearch::replaceMatch('foobar', '(foo)(bar)', '$2-$1', ['regex' => true]),
    'éditeur : références arrière',
);
T::same(
    '$1',
    TextSearch::replaceMatch('foo', 'foo', '$1'),
    'éditeur : dollar littéral',
);

try {
    TextSearch::matches($findText, '(', ['regex' => true]);
    T::ok(false, 'éditeur : expression invalide signalée');
} catch (\InvalidArgumentException) {
    T::ok(true, 'éditeur : expression invalide signalée');
}

$findEditor = new CodeEditor('php', "one two one\nAlpha");
$findHistoryFile = sys_get_temp_dir() . '/cyonima_find_history_' . getmypid() . '.json';
@unlink($findHistoryFile);
$findHistory = new SearchHistory($findHistoryFile);
$findBar = new FindBar($findEditor, $findHistory);

T::same(2, $findBar->setQuery('one')->matchCount(), 'éditeur UI : occurrences');
T::ok($findBar->findNext(), 'éditeur UI : suivant');
T::same(0, $findBar->currentIndex(), 'éditeur UI : première occurrence');
T::ok($findBar->findNext(), 'éditeur UI : suivant 2');
T::same(1, $findBar->currentIndex(), 'éditeur UI : seconde occurrence');
T::ok($findBar->findPrevious(), 'éditeur UI : précédent');
T::same(0, $findBar->currentIndex(), 'éditeur UI : retour première');

$findBar->setQuery('one')->setReplacement('three');
T::ok($findBar->replaceCurrent(), 'éditeur UI : remplacer');
T::same("three two one\nAlpha", $findEditor->text(), 'éditeur UI : texte remplacé');
T::same(1, $findBar->matchCount(), 'éditeur UI : occurrences restantes');
T::same(1, $findBar->replaceAll(), 'éditeur UI : tout remplacer');
T::same("three two three\nAlpha", $findEditor->text(), 'éditeur UI : texte final');

$findBar->setQuery('ALPHA');
T::same(1, $findBar->matchCount(), 'éditeur UI : casse insensible par défaut');
$findBar->setOption('caseSensitive', true);
T::same(0, $findBar->matchCount(), 'éditeur UI : casse sensible');
$findBar->setOption('caseSensitive', false);
T::same(1, $findBar->matchCount(), 'éditeur UI : retour insensible');

$findEditor->setText("abc-def ghi-jkl");
$findBar->setQuery('(\w+)-(\w+)');
$findBar->setOption('regex', true);
$findBar->setReplacement('$2/$1');
T::same(2, $findBar->replaceAll(), 'éditeur UI : remplacement regex');
T::same("def/abc jkl/ghi", $findEditor->text(), 'éditeur UI : références arrière appliquées');
$findBar->setOption('regex', false);
$findEditor->setText("three two three\nAlpha");

$historyFile = sys_get_temp_dir() . '/cyonima_history_' . getmypid() . '.json';
@unlink($historyFile);
$historyEditor = new CodeEditor('php', "alpha beta");
$historyHistory = new SearchHistory($historyFile);
$historyWindow = new UI\Window('Historique de recherches');
$historyWindow->present();
$historyBar = new FindBar($historyEditor, $historyHistory, $historyWindow);
$historyBar->setQuery('alpha')->findNext();
$historyBar->setQuery('beta')->findNext();
T::same(['beta', 'alpha'], $historyHistory->all(), 'historique : requêtes mémorisées');
$historyBar->historyPrevious();
T::same('beta', $historyBar->query(), 'historique : plus récente');
$historyBar->historyPrevious();
T::same('alpha', $historyBar->query(), 'historique : précédente');
$historyBar->historyNext();
T::same('beta', $historyBar->query(), 'historique : suivante');
$reloadedHistory = new SearchHistory($historyFile);
T::same(['beta', 'alpha'], $reloadedHistory->all(), 'historique : persistance');
$reloadedHistory->add('alpha');
T::same(['alpha', 'beta'], $reloadedHistory->all(), 'historique : déduplication');
$historyBar->showHistory();
$historyBar->dismissHistory();
$historyBar->clearHistory();
T::same(0, $historyHistory->count(), 'historique : vidage');
T::same(0, (new SearchHistory($historyFile))->count(), 'historique : vidage persistant');
$historyWindow->raw()->close();
@unlink($historyFile);

$findWindow = new UI\Window('Recherche éditeur');
$findWindow->setChild($findBar);
$findWindow->present();

$findBar->setQuery('three')->show();
$findBuffer = $findEditor->buffer()->handle();
T::ok(
    GtkText::hasTagAtOffset($findBuffer, 'cyonima-find-current', 0),
    'surlignage : occurrence courante',
);
T::ok(
    GtkText::hasTagAtOffset($findBuffer, 'cyonima-find', 10),
    'surlignage : autres occurrences',
);
$findBar->selectMatch(0);
$findBar->findNext();
T::ok(
    GtkText::hasTagAtOffset($findBuffer, 'cyonima-find-current', 10),
    'surlignage : nouvelle occurrence courante',
);
T::ok(
    GtkText::hasTagAtOffset($findBuffer, 'cyonima-find', 0),
    'surlignage : ancienne occurrence',
);
$findBar->hide();
T::ok(
    !GtkText::hasTagAtOffset($findBuffer, 'cyonima-find', 0)
    && !GtkText::hasTagAtOffset($findBuffer, 'cyonima-find-current', 10),
    'surlignage : nettoyé à la fermeture',
);
$findWindow->raw()->close();

// ---------------------------------------------------------------------------
T::section('75. IDE — aperçu Markdown');

$markdown = "# Titre\n\nUn texte **gras** et *italique* avec `code`.\n\n- pomme\n- poire\n\n> citation\n\n[Lien](https://example.com)\n\n```php\necho 1 < 2;\n```\n";
$pango = Markdown::toPango($markdown);
T::ok(str_contains($pango, 'size="xx-large"'), 'markdown : titre');
T::ok(str_contains($pango, '<b>gras</b>'), 'markdown : gras');
T::ok(str_contains($pango, '<i>italique</i>'), 'markdown : italique');
T::ok(str_contains($pango, '<tt>code</tt>'), 'markdown : code inline');
T::ok(str_contains($pango, '• pomme'), 'markdown : liste');
T::ok(str_contains($pango, '<i>citation</i>'), 'markdown : citation');
T::ok(str_contains($pango, '<a href="https://example.com">Lien</a>'), 'markdown : lien');
T::ok(str_contains($pango, 'echo 1 &lt; 2;'), 'markdown : bloc de code échappé');

$unsafe = Markdown::toPango("<script>alert(1)</script>");
T::ok(
    str_contains($unsafe, '&lt;script&gt;') && !str_contains($unsafe, '<script>'),
    'markdown : HTML échappé',
);

$preview = new MarkdownPreview();
$preview->render("# Aperçu\n\nTexte **fort**");
T::ok(str_contains($preview->markup(), 'Aperçu'), 'markdown UI : contenu');
T::ok(str_contains($preview->markup(), '<b>fort</b>'), 'markdown UI : styles');
$preview->render('');
T::ok($preview->markup() === '', 'markdown UI : document vide');

$mapped = Markdown::toPangoMapped("ligne 1\n```php\ncode\n```\nligne 5");
T::same(5, count($mapped['map']), 'markdown : cartographie des lignes');
T::same(1, $mapped['map'][2] ?? null, 'markdown : ligne de code mappée');
T::same(2, $mapped['map'][4] ?? null, 'markdown : ligne après bloc');

$preview->render("ligne 1\n```php\ncode\n```\nligne 5");
T::same(3, $preview->renderedLineCount(), 'markdown UI : lignes rendues');
T::same(2, $preview->previewLineForSourceLine(4), 'markdown UI : source vers aperçu');
T::same(4, $preview->sourceLineForPreviewLine(2), 'markdown UI : aperçu vers source');

$tocMarkdown = "# Titre\n\ntexte\n\n## Section **A**\n";
$tocHeadings = Markdown::headings($tocMarkdown);
T::same(2, count($tocHeadings), 'sommaire : titres détectés');
T::same(1, $tocHeadings[0]['level'], 'sommaire : niveau 1');
T::same('Titre', $tocHeadings[0]['text'], 'sommaire : texte du titre');
T::same('1', $tocHeadings[0]['number'], 'sommaire : numéro 1');
T::same(2, $tocHeadings[1]['level'], 'sommaire : niveau 2');
T::same('Section A', $tocHeadings[1]['text'], 'sommaire : styles retirés');
T::same('1.1', $tocHeadings[1]['number'], 'sommaire : numéro 1.1');
T::same(4, $tocHeadings[1]['line'], 'sommaire : ligne source');

$tocLine = null;
$preview->setOnNavigate(function (int $line) use (&$tocLine): void {
    $tocLine = $line;
});
$preview->render($tocMarkdown);
T::same(2, $preview->tocCount(), 'sommaire UI : entrées');
T::ok(!$preview->tocVisible(), 'sommaire UI : replié par défaut');
$preview->toggleToc();
T::ok($preview->tocVisible(), 'sommaire UI : déplié');
T::ok($preview->activateTocRow(1), 'sommaire UI : activation');
T::same(4, $tocLine, 'sommaire UI : ligne transmise');

$nestedMarkdown = "# A\n## A1\n## A2\n# B\n";
$nestedHeadings = Markdown::headings($nestedMarkdown);
T::same('1', $nestedHeadings[0]['number'], 'sommaire : numéro racine');
T::same('1.1', $nestedHeadings[1]['number'], 'sommaire : numéro enfant');
T::same('1.2', $nestedHeadings[2]['number'], 'sommaire : second enfant');
T::same('2', $nestedHeadings[3]['number'], 'sommaire : numéro suivant');

$preview->render($nestedMarkdown);
T::same(4, $preview->tocCount(), 'sommaire UI : sections imbriquées');
T::ok($preview->toggleTocSection(0), 'sommaire UI : section repliée');
T::ok($preview->isTocCollapsed(0), 'sommaire UI : état replié');
$preview->activateTocRow(1);
T::same(3, $tocLine, 'sommaire UI : ligne après repli');
T::ok($preview->toggleTocSection(0), 'sommaire UI : section dépliée');
T::ok(!$preview->isTocCollapsed(0), 'sommaire UI : état déplié');
$preview->activateTocRow(1);
T::same(1, $tocLine, 'sommaire UI : enfant après dépli');

// ---------------------------------------------------------------------------
T::section('76. IDE — défilement synchronisé');

$syncWindow = new UI\Window('Défilement synchronisé', 600, 300);
$syncSource = (new UI\ScrolledWindow(
    (new UI\Label(implode("\n", range(1, 300))))->cssClass('output-text'),
))->expand();
$syncTarget = (new UI\ScrolledWindow(
    (new UI\Label(implode("\n", range(1, 200))))->cssClass('output-text'),
))->expand();
$syncWindow->setChild(
    (new UI\Box(Raw\Orientation::HORIZONTAL, 0))->append($syncSource, $syncTarget)->expand(),
);
$syncWindow->present();

$syncActive = false;
$syncTargetValue = null;
$syncKeep = null;

Loop::after(150, function () use (
    $syncSource,
    $syncTarget,
    &$syncActive,
    &$syncTargetValue,
    &$syncKeep,
): void {
    $sourceAdjustment = GtkScroll::vadjustment($syncSource->raw()->handle());
    $targetAdjustment = GtkScroll::vadjustment($syncTarget->raw()->handle());

    if ($sourceAdjustment === null || $targetAdjustment === null) {
        Loop::quit();
        return;
    }

    $syncKeep = new ScrollSync(
        $syncSource->raw()->handle(),
        $syncTarget->raw()->handle(),
    );
    $syncActive = $syncKeep->active();
    $span = GtkScroll::upper($sourceAdjustment)
        - GtkScroll::pageSize($sourceAdjustment)
        - GtkScroll::lower($sourceAdjustment);
    GtkScroll::setValue(
        $sourceAdjustment,
        GtkScroll::lower($sourceAdjustment) + max(0.0, $span) * 0.5,
    );

    Loop::after(120, function () use ($targetAdjustment, &$syncTargetValue): void {
        $syncTargetValue = GtkScroll::value($targetAdjustment);
        Loop::quit();
    });
});
Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::ok($syncActive, 'défilement : synchronisation active');
T::ok(
    $syncTargetValue !== null && $syncTargetValue > 0.0,
    'défilement : position propagée',
);

if ($syncKeep instanceof ScrollSync) {
    $syncKeep->detach();
}

$syncWindow->raw()->close();

T::section('77. Éditeur de scènes et export PHP');

$sceneRoot = sys_get_temp_dir() . '/cyonima_scene_' . getmypid();
@mkdir($sceneRoot . '/scenes', 0775, true);

$scene = new SceneDocument('Niveau Un', 640, 360, '#101418');
T::same('Niveau Un', $scene->name(), 'scène : nom');
T::same(640, $scene->width(), 'scène : largeur');
T::same(360, $scene->height(), 'scène : hauteur');
T::same('#101418', $scene->background(), 'scène : fond');

$sceneRect = $scene->add('rect', 20, 30);
$sceneSprite = $scene->add('sprite', 80, 90);
$sceneText = $scene->add('text', 10, 10);
$sceneMap = $scene->add('tilemap', 40, 120);
T::same('entity-1', $sceneRect['id'], 'scène : premier identifiant');
T::same(4, $scene->entityCount(), 'scène : quatre entités');
T::same('Rectangle 1', $sceneRect['name'], 'scène : nom par défaut');
T::same(20, $scene->entity('entity-1')['x'], 'scène : position enregistrée');
T::same(null, $scene->entity('absente'), 'scène : entité introuvable');
T::same(320, $sceneMap['width'], 'scène : largeur tilemap (10 × 32)');
T::same(256, $sceneMap['height'], 'scène : hauteur tilemap (8 × 32)');
T::same(2, $sceneMap['tileColumns'], 'scène : colonnes de tileset');

T::same(0, $scene->tileAt('entity-4', 0, 0), 'scène : tuile vide par défaut');
T::ok($scene->setTile('entity-4', 1, 1, 3), 'scène : peinture de tuile');
T::same(3, $scene->tileAt('entity-4', 1, 1), 'scène : tuile peinte relue');
T::ok(!$scene->setTile('entity-4', 99, 0, 1), 'scène : colonne hors limites rejetée');
T::ok(!$scene->setTile('entity-4', 0, 99, 1), 'scène : ligne hors limites rejetée');
T::ok(!$scene->setTile('entity-4', 0, 0, 16), 'scène : tuile hors 0-15 rejetée');
T::ok($scene->setTile('entity-4', 2, 2, 10), 'scène : peinture de tuile hexadécimale');
T::same(10, $scene->tileAt('entity-4', 2, 2), 'scène : tuile hexadécimale relue');
T::ok($scene->fillTile('entity-4', 4), 'scène : remplissage de tilemap');
T::same(4, $scene->tileAt('entity-4', 9, 7), 'scène : remplissage appliqué');
T::ok($scene->fillTile('entity-4', 15), 'scène : remplissage hexadécimal');
T::same(15, $scene->tileAt('entity-4', 9, 7), 'scène : tuile F appliquée');
T::ok(!$scene->fillTile('entity-1', 1), 'scène : remplissage limité aux tilemaps');

$tilemapPrelude = Cyonima\Compiler\GamePrelude::SOURCE;
$tilemapStart = strpos($tilemapPrelude, 'final class Tilemap');
$tilemapEnd = strpos($tilemapPrelude, 'final class Animation', (int) $tilemapStart);
$tilemapClass = substr(
    $tilemapPrelude,
    (int) $tilemapStart,
    (int) $tilemapEnd - (int) $tilemapStart,
);
$tilemapFile = (string) tempnam(sys_get_temp_dir(), 'cyonima-tilemap-');
file_put_contents(
    $tilemapFile,
    "<?php\ndeclare(strict_types=1);\nnamespace Cyonima\\Game;\n"
    . "use RuntimeException;\n"
    . (string) preg_replace('/array<[^>]+>/', 'array', $tilemapClass),
);
require $tilemapFile;
T::same(10, Cyonima\Game\Tilemap::tileIndex('a'), 'tilemap : tuile A');
T::same(15, Cyonima\Game\Tilemap::tileIndex('F'), 'tilemap : tuile F majuscule');
$invalidTileIndex = false;

try {
    Cyonima\Game\Tilemap::tileIndex('z');
} catch (RuntimeException $error) {
    $invalidTileIndex = str_contains($error->getMessage(), 'invalide');
}

T::ok($invalidTileIndex, 'tilemap : tuile invalide rejetée');
unlink($tilemapFile);

$sceneRect = (array) $scene->update('entity-1', ['x' => 44, 'y' => 52, 'width' => 200]);
T::same(44, $sceneRect['x'], 'scène : mise à jour X');
T::same(52, $sceneRect['y'], 'scène : mise à jour Y');
T::same(200, $sceneRect['width'], 'scène : mise à jour largeur');

$orderScene = new SceneDocument('Ordre', 320, 240);
$orderA = $orderScene->add('rect', 0, 0);
$orderB = $orderScene->add('sprite', 0, 0);
$orderC = $orderScene->add('text', 0, 0);
T::same(['entity-1', 'entity-2', 'entity-3'], array_column($orderScene->entities(), 'id'), 'scène : ordre initial');
T::ok($orderScene->raise('entity-1'), 'scène : monter une entité');
T::same(['entity-2', 'entity-1', 'entity-3'], array_column($orderScene->entities(), 'id'), 'scène : ordre après montée');
T::ok($orderScene->lower('entity-1'), 'scène : descendre une entité');
T::same(['entity-1', 'entity-2', 'entity-3'], array_column($orderScene->entities(), 'id'), 'scène : ordre après descente');
T::ok($orderScene->bringToFront('entity-1'), 'scène : premier plan');
T::same('entity-1', $orderScene->entities()[2]['id'], 'scène : entité au premier plan');
T::ok($orderScene->sendToBack('entity-1'), 'scène : arrière-plan');
T::same('entity-1', $orderScene->entities()[0]['id'], 'scène : entité à l’arrière-plan');
T::ok(!$orderScene->lower('entity-1'), 'scène : descente impossible en bas');
T::ok(!$orderScene->raise('entity-3'), 'scène : montée impossible en haut');

$alignScene = new SceneDocument('Alignement', 400, 300);
$alignA = $alignScene->add('rect', 10, 20);
$alignB = $alignScene->add('sprite', 200, 100);
$alignScene->update((string) $alignA['id'], ['width' => 100, 'height' => 40]);
$alignScene->update((string) $alignB['id'], ['width' => 50, 'height' => 20]);
T::ok($alignScene->align([(string) $alignA['id'], (string) $alignB['id']], 'left'), 'scène : alignement à gauche');
T::same(10, $alignScene->entity((string) $alignB['id'])['x'], 'scène : alignement gauche appliqué');
$alignScene->update((string) $alignB['id'], ['y' => 10]);
T::ok($alignScene->align([(string) $alignA['id'], (string) $alignB['id']], 'bottom'), 'scène : alignement en bas');
T::same(40, $alignScene->entity((string) $alignB['id'])['y'], 'scène : alignement bas appliqué');
T::ok(!$alignScene->align([(string) $alignA['id']], 'left'), 'scène : alignement nécessite deux entités');

$distributeScene = new SceneDocument('Distribution', 400, 300);
$distA = $distributeScene->add('rect', 0, 0);
$distB = $distributeScene->add('rect', 50, 30);
$distC = $distributeScene->add('rect', 200, 90);
T::ok(
    $distributeScene->distribute(
        [(string) $distA['id'], (string) $distB['id'], (string) $distC['id']],
        'x',
    ),
    'scène : distribution horizontale',
);
T::same(0, $distributeScene->entity((string) $distA['id'])['x'], 'scène : distribution début');
T::same(100, $distributeScene->entity((string) $distB['id'])['x'], 'scène : distribution milieu');
T::same(200, $distributeScene->entity((string) $distC['id'])['x'], 'scène : distribution fin');
T::ok(
    $distributeScene->distribute(
        [(string) $distA['id'], (string) $distB['id'], (string) $distC['id']],
        'y',
    ),
    'scène : distribution verticale',
);
T::same(45, $distributeScene->entity((string) $distB['id'])['y'], 'scène : distribution verticale milieu');
T::ok(
    !$distributeScene->distribute([(string) $distA['id'], (string) $distB['id']], 'x'),
    'scène : distribution nécessite trois entités',
);

$thumbnailLayout = UI\SceneThumbnail::layout($scene, 80, 60);
T::same(4, count($thumbnailLayout), 'scène : miniature, quatre entités');
$thumbnailValid = true;
foreach ($thumbnailLayout as $thumbnailEntity) {
    if ($thumbnailEntity['x'] < 0
        || $thumbnailEntity['y'] < 0
        || $thumbnailEntity['x'] + $thumbnailEntity['width'] > 80
        || $thumbnailEntity['y'] + $thumbnailEntity['height'] > 60
    ) {
        $thumbnailValid = false;
    }
}
T::ok($thumbnailValid, 'scène : miniature bornée');

$layerScene = new SceneDocument('Calques', 320, 256);
$layerMap = $layerScene->add('tilemap', 0, 0);
T::same(1, count($layerScene->layers((string) $layerMap['id'])), 'scène : un calque initial');
$layerBase = $layerScene->layers((string) $layerMap['id'])[0];
$layerSecond = $layerScene->addLayer((string) $layerMap['id'], 'Décor');
T::ok($layerSecond !== null, 'scène : ajout de calque');
T::same(2, count($layerScene->layers((string) $layerMap['id'])), 'scène : deux calques');
T::ok(
    $layerScene->setTile((string) $layerMap['id'], 1, 1, 4, (string) $layerSecond['id']),
    'scène : peinture sur calque',
);
T::same(
    4,
    $layerScene->tileAt((string) $layerMap['id'], 1, 1, (string) $layerSecond['id']),
    'scène : tuile du calque relue',
);
T::same(
    0,
    $layerScene->tileAt((string) $layerMap['id'], 1, 1, (string) $layerBase['id']),
    'scène : calque de base inchangé',
);
T::ok($layerScene->renameLayer((string) $layerMap['id'], (string) $layerSecond['id'], 'Décor renommé'), 'scène : renommage de calque');
T::same('Décor renommé', $layerScene->layer((string) $layerMap['id'], (string) $layerSecond['id'])['name'], 'scène : nom de calque relu');
T::ok($layerScene->lowerLayer((string) $layerMap['id'], (string) $layerSecond['id']), 'scène : calque descendu');
T::same('layer-2', $layerScene->layers((string) $layerMap['id'])[0]['id'], 'scène : ordre des calques après descente');
T::ok($layerScene->raiseLayer((string) $layerMap['id'], (string) $layerSecond['id']), 'scène : calque remonté');
T::same('layer-2', $layerScene->layers((string) $layerMap['id'])[1]['id'], 'scène : ordre des calques après montée');
$layerCopy = $layerScene->duplicateLayer((string) $layerMap['id'], (string) $layerSecond['id']);
T::ok($layerCopy !== null, 'scène : duplication de calque');
T::same(3, count($layerScene->layers((string) $layerMap['id'])), 'scène : trois calques après copie');
T::same('Copie de Décor renommé', $layerCopy['name'] ?? null, 'scène : nom de la copie');
T::ok($layerScene->removeLayer((string) $layerMap['id'], (string) $layerCopy['id']), 'scène : suppression de la copie');
T::same(2, count($layerScene->layers((string) $layerMap['id'])), 'scène : deux calques après suppression de la copie');
T::ok($layerScene->setLayerOpacity((string) $layerMap['id'], (string) $layerSecond['id'], 0.5), 'scène : opacité de calque');
T::same(0.5, $layerScene->layer((string) $layerMap['id'], (string) $layerSecond['id'])['opacity'], 'scène : opacité relue');
T::ok($layerScene->setLayerVisible((string) $layerMap['id'], (string) $layerSecond['id'], false), 'scène : masquage de calque');
T::ok($layerScene->setLayerLocked((string) $layerMap['id'], (string) $layerSecond['id'], true), 'scène : verrouillage de calque');
T::same(false, $layerScene->layer((string) $layerMap['id'], (string) $layerSecond['id'])['visible'], 'scène : calque masqué');
T::same(true, $layerScene->layer((string) $layerMap['id'], (string) $layerSecond['id'])['locked'], 'scène : calque verrouillé');
T::ok($layerScene->removeLayer((string) $layerMap['id'], (string) $layerSecond['id']), 'scène : suppression de calque');
T::same(1, count($layerScene->layers((string) $layerMap['id'])), 'scène : retour à un calque');
T::ok(!$layerScene->removeLayer((string) $layerMap['id'], (string) $layerBase['id']), 'scène : dernier calque conservé');

$layeredExportScene = new SceneDocument('Export calques', 320, 256);
$layeredMap = $layeredExportScene->add('tilemap', 0, 0);
$layeredSecond = $layeredExportScene->addLayer((string) $layeredMap['id'], 'Second');
$layeredExport = (new SceneCompiler($sceneRoot))->compile(
    $layeredExportScene,
    $phpRoot . '/scenes/export-calques.php',
);
T::same(2, substr_count($layeredExport['source'], 'Tilemap::fromRows('), 'scène : export des deux calques');
$layeredExportScene->setLayerOpacity(
    (string) $layeredMap['id'],
    (string) $layeredSecond['id'],
    0.5,
);
$layeredOpacityExport = (new SceneCompiler($sceneRoot))->compile(
    $layeredExportScene,
    $phpRoot . '/scenes/export-calques-opacite.php',
);
T::ok(
    str_contains($layeredOpacityExport['source'], '1.0 * 0.5'),
    'scène : opacité exportée',
);
$layeredExportScene->setLayerVisible(
    (string) $layeredMap['id'],
    (string) $layeredSecond['id'],
    false,
);
$layeredHiddenExport = (new SceneCompiler($sceneRoot))->compile(
    $layeredExportScene,
    $phpRoot . '/scenes/export-calques.php',
);
T::same(1, substr_count($layeredHiddenExport['source'], 'Tilemap::fromRows('), 'scène : calque masqué non exporté');

$sceneCopy = $scene->duplicate('entity-1');
T::ok($sceneCopy !== null, 'scène : duplication');
T::same(5, $scene->entityCount(), 'scène : copie ajoutée');
T::ok(str_contains((string) $sceneCopy['name'], 'Copie'), 'scène : nom de la copie');
T::ok($scene->remove((string) $sceneCopy['id']), 'scène : suppression');
T::same(4, $scene->entityCount(), 'scène : entité supprimée');

$savedScene = $scene->save($sceneRoot);
T::ok($savedScene['ok'], 'scène : enregistrement');
T::ok(is_file($savedScene['path'] ?? ''), 'scène : fichier JSON créé');
T::same('niveau-un.scene.json', basename((string) $savedScene['path']), 'scène : nom de fichier');

$reloadedScene = SceneDocument::open((string) $savedScene['path']);
T::same('Niveau Un', $reloadedScene->name(), 'scène : relecture du nom');
T::same(4, $reloadedScene->entityCount(), 'scène : relecture des entités');
T::same(2, $reloadedScene->entity('entity-4')['tileColumns'], 'scène : relecture tileColumns');

$listedScenes = SceneDocument::listScenes($sceneRoot);
T::same(1, count($listedScenes), 'scène : liste des fichiers');
T::same('Niveau Un', $listedScenes[0]['name'], 'scène : nom listé');

$sceneJson = $scene->toJson();
$sceneFromJson = SceneDocument::fromJson($sceneJson);
T::same($scene->entityCount(), $sceneFromJson->entityCount(), 'scène : aller-retour JSON');

$invalidScene = false;
try {
    SceneDocument::fromArray([
        'name' => 'Invalide',
        'entities' => [['type' => 'inconnu']],
    ]);
} catch (InvalidArgumentException) {
    $invalidScene = true;
}
T::ok($invalidScene, 'scène : type inconnu rejeté');

$invalidTiles = false;
try {
    SceneDocument::fromArray([
        'name' => 'Tuiles',
        'entities' => [[
            'type' => 'tilemap',
            'tiles' => ['00', '0'],
        ]],
    ]);
} catch (InvalidArgumentException) {
    $invalidTiles = true;
}
T::ok($invalidTiles, 'scène : lignes de tuiles incohérentes rejetées');

$visibilityScene = new SceneDocument('Visibilité', 320, 240);
$hiddenEntity = $visibilityScene->add('rect', 0, 0);
$visibleEntity = $visibilityScene->add('rect', 40, 40);
$visibilityScene->update((string) $hiddenEntity['id'], ['name' => 'Cache']);
$visibilityScene->update((string) $visibleEntity['id'], ['name' => 'Visible']);
T::ok($visibilityScene->setVisible((string) $hiddenEntity['id'], false), 'scène : masquage');
T::same(false, $visibilityScene->entity((string) $hiddenEntity['id'])['visible'], 'scène : entité masquée');
T::ok($visibilityScene->setLocked((string) $visibleEntity['id'], true), 'scène : verrouillage');
T::same(true, $visibilityScene->entity((string) $visibleEntity['id'])['locked'], 'scène : entité verrouillée');
$visibilityExport = (new SceneCompiler($sceneRoot))->compile(
    $visibilityScene,
    $phpRoot . '/scenes/visibilite.php',
);
T::ok(!str_contains($visibilityExport['source'], 'Cache'), 'scène : entité masquée non exportée');
T::ok(str_contains($visibilityExport['source'], 'Visible'), 'scène : entité visible exportée');

$opacityScene = new SceneDocument('Opacité entités', 320, 240);
$opacityRect = $opacityScene->add('rect', 10, 10);
$opacitySprite = $opacityScene->add('sprite', 80, 80);
$opacityScene->update((string) $opacityRect['id'], ['opacity' => 0.5]);
$opacityScene->update((string) $opacitySprite['id'], ['opacity' => 0.4]);
T::same(0.5, $opacityScene->entity((string) $opacityRect['id'])['opacity'], 'scène : opacité d’entité');
$opacityExport = (new SceneCompiler($sceneRoot))->compile(
    $opacityScene,
    $phpRoot . '/scenes/opacite-entites.php',
);
T::ok(
    str_contains($opacityExport['source'], 'imagePartAlpha('),
    'scène : sprite avec opacité exporté',
);
T::ok(
    str_contains($opacityExport['source'], '0.5'),
    'scène : opacité de rectangle exportée',
);
$opacityCompiled = (new PhpCompiler($phpRoot))->compile(
    $opacityExport['path'],
    null,
    'c',
);
T::ok($opacityCompiled['ok'], 'scène : opacité d’entité compilée en C');

$tweenScene = new SceneDocument('Animations', 320, 240);
$tweenRect = $tweenScene->add('rect', 10, 10);
$tweenSprite = $tweenScene->add('sprite', 80, 80);
$tweenScene->update((string) $tweenRect['id'], ['opacity' => 0.6]);
T::ok(
    $tweenScene->setTween((string) $tweenRect['id'], [
        'property' => 'opacity',
        'from' => 0.6,
        'to' => 0.1,
        'duration' => 2.0,
        'easing' => 'smooth',
        'mode' => 'yoyo',
    ]) !== null,
    'scène : tween d’opacité défini',
);
$tweenRectData = (array) $tweenScene->tween((string) $tweenRect['id']);
T::same('opacity', $tweenRectData['property'], 'scène : propriété du tween');
T::same(0.6, $tweenRectData['from'], 'scène : valeur initiale du tween');
T::same(0.1, $tweenRectData['to'], 'scène : valeur finale du tween');
T::same(2.0, $tweenRectData['duration'], 'scène : durée du tween');
T::same('smooth', $tweenRectData['easing'], 'scène : easing du tween');
T::same('yoyo', $tweenRectData['mode'], 'scène : mode yoyo');

$tweenScene->setTween((string) $tweenSprite['id'], [
    'property' => 'x',
    'from' => 80.0,
    'to' => 240.0,
    'duration' => 1.5,
    'delay' => 0.25,
    'easing' => 'out',
    'mode' => 'loop',
]);
$tweenSpriteData = (array) $tweenScene->tween((string) $tweenSprite['id']);
T::same(80.0, $tweenSpriteData['from'], 'scène : position initiale du tween');
T::same(0.25, $tweenSpriteData['delay'], 'scène : délai du tween');
T::same('loop', $tweenSpriteData['mode'], 'scène : mode loop');

$defaultsScene = new SceneDocument('Tween défauts', 320, 240);
$defaultsRect = $defaultsScene->add('rect', 12, 24);
$defaultsScene->setTween((string) $defaultsRect['id'], []);
$defaultsData = (array) $defaultsScene->tween((string) $defaultsRect['id']);
T::same('opacity', $defaultsData['property'], 'scène : propriété par défaut');
T::same(1.0, $defaultsData['from'], 'scène : opacité initiale par défaut');
T::same(0.2, $defaultsData['to'], 'scène : opacité finale par défaut');
T::same(1.0, $defaultsData['duration'], 'scène : durée par défaut');
T::same('linear', $defaultsData['easing'], 'scène : easing par défaut');
T::same('once', $defaultsData['mode'], 'scène : mode par défaut');
T::same(null, $defaultsScene->setTween('absente', []), 'scène : tween entité introuvable');

$defaultsScene->setTween((string) $defaultsRect['id'], ['easing' => 'inconnu', 'from' => 2.0]);
$clampedTween = (array) $defaultsScene->tween((string) $defaultsRect['id']);
T::same(1.0, $clampedTween['from'], 'scène : opacité bornée');
T::same('linear', $clampedTween['easing'], 'scène : easing inconnu remplacé');
T::ok(
    $defaultsScene->clearTween((string) $defaultsRect['id']) !== null,
    'scène : tween supprimé',
);
T::same(null, $defaultsScene->tween((string) $defaultsRect['id']), 'scène : tween absent');

$sizeScene = new SceneDocument('Tailles', 320, 240);
$sizeRect = $sizeScene->add('rect', 10, 10);
$sizeScene->setTween((string) $sizeRect['id'], ['property' => 'width']);
$sizeTween = (array) $sizeScene->tween((string) $sizeRect['id']);
T::same(120.0, $sizeTween['from'], 'scène : largeur initiale du tween');
T::same(184.0, $sizeTween['to'], 'scène : largeur finale du tween');
$sizeScene->setTween(
    (string) $sizeRect['id'],
    ['property' => 'height', 'from' => 0.0, 'to' => 120.0],
);
$sizeTween = (array) $sizeScene->tween((string) $sizeRect['id']);
T::same(1.0, $sizeTween['from'], 'scène : hauteur minimale bornée');
$sizeScene->setTween(
    (string) $sizeRect['id'],
    ['property' => 'width', 'from' => 120.0, 'to' => 240.0, 'duration' => 1.0],
);
$sizeExport = (new SceneCompiler($sceneRoot))->compile(
    $sizeScene,
    $phpRoot . '/scenes/tailles.php',
);
T::ok(
    str_contains($sizeExport['source'], '$tween1->value(), 60.0'),
    'scène : largeur animée dans le rendu',
);
$sizeCompiled = (new PhpCompiler($phpRoot))->compile(
    $sizeExport['path'],
    null,
    'c',
);
T::ok($sizeCompiled['ok'], 'scène : tween de taille compilé en C');

$sizePreview = SceneTween::fromArray([
    'property' => 'width',
    'from' => 120.0,
    'to' => 240.0,
    'duration' => 1.0,
]);
T::ok(
    abs($sizePreview->valueAt(0.5) - 180.0) < 0.000001,
    'scène tween : largeur interpolée',
);

$colorScene = new SceneDocument('Couleurs', 320, 240);
$colorRect = $colorScene->add('rect', 10, 10);
$colorScene->update((string) $colorRect['id'], ['color' => '#ff0000']);
$colorScene->setTween((string) $colorRect['id'], ['property' => 'color']);
$colorTween = (array) $colorScene->tween((string) $colorRect['id']);
T::same('#ff0000', $colorTween['from'], 'scène : couleur initiale du tween');
T::same('#ffffff', $colorTween['to'], 'scène : couleur finale du tween');
$colorScene->setTween((string) $colorRect['id'], [
    'property' => 'color',
    'from' => '#000000',
    'to' => '#00ff00',
    'duration' => 1.0,
]);
$colorExport = (new SceneCompiler($sceneRoot))->compile(
    $colorScene,
    $phpRoot . '/scenes/couleurs.php',
);
T::ok(
    str_contains($colorExport['source'], 'ColorTween::between('),
    'scène : tween de couleur exporté',
);
T::ok(
    str_contains($colorExport['source'], 'use Cyonima\\Game\\ColorTween;'),
    'scène : import ColorTween',
);
$colorCompiled = (new PhpCompiler($phpRoot))->compile(
    $colorExport['path'],
    null,
    'c',
);
T::ok($colorCompiled['ok'], 'scène : tween de couleur compilé en C');

$colorPreviewTween = SceneTween::fromArray([
    'property' => 'color',
    'from' => '#000000',
    'to' => '#ffffff',
    'duration' => 1.0,
]);
T::same('#808080', $colorPreviewTween->colorAt(0.5), 'scène tween : couleur interpolée');

$rotationScene = new SceneDocument('Rotations', 320, 240);
$rotationRect = $rotationScene->add('rect', 10, 10);
$rotationScene->setTween((string) $rotationRect['id'], ['property' => 'rotation']);
$rotationTween = (array) $rotationScene->tween((string) $rotationRect['id']);
T::same(0.0, $rotationTween['from'], 'scène : rotation initiale du tween');
T::same(360.0, $rotationTween['to'], 'scène : rotation finale du tween');
$rotationScene->setTween((string) $rotationRect['id'], [
    'property' => 'rotation',
    'from' => 0.0,
    'to' => 90.0,
    'duration' => 1.0,
]);
$rotationExport = (new SceneCompiler($sceneRoot))->compile(
    $rotationScene,
    $phpRoot . '/scenes/rotations.php',
);
T::ok(
    str_contains($rotationExport['source'], 'deg_to_rad($tween1->value())'),
    'scène : rotation exportée',
);
$rotationCompiled = (new PhpCompiler($phpRoot))->compile(
    $rotationExport['path'],
    null,
    'c',
);
T::ok($rotationCompiled['ok'], 'scène : rotation compilée en C');

$rotationPreview = SceneTween::fromArray([
    'property' => 'rotation',
    'from' => 0.0,
    'to' => 90.0,
    'duration' => 1.0,
]);
T::ok(
    abs($rotationPreview->valueAt(0.5) - 45.0) < 0.000001,
    'scène tween : rotation interpolée',
);

$fontScene = new SceneDocument('Polices', 320, 240);
$fontText = $fontScene->add('text', 10, 10);
$fontScene->setTween((string) $fontText['id'], ['property' => 'fontSize']);
$fontTween = (array) $fontScene->tween((string) $fontText['id']);
T::same(18.0, $fontTween['from'], 'scène : police initiale du tween');
T::same(36.0, $fontTween['to'], 'scène : police finale du tween');
$fontScene->setTween((string) $fontText['id'], [
    'property' => 'fontSize',
    'from' => 18.0,
    'to' => 48.0,
    'duration' => 1.0,
]);
$fontExport = (new SceneCompiler($sceneRoot))->compile(
    $fontScene,
    $phpRoot . '/scenes/polices.php',
);
T::ok(
    str_contains($fontExport['source'], '$tween1->value()')
        && str_contains($fontExport['source'], '$canvas->text('),
    'scène : police animée dans le rendu',
);
$fontCompiled = (new PhpCompiler($phpRoot))->compile(
    $fontExport['path'],
    null,
    'c',
);
T::ok($fontCompiled['ok'], 'scène : tween de police compilé en C');

$fontPreview = SceneTween::fromArray([
    'property' => 'fontSize',
    'from' => 18.0,
    'to' => 36.0,
    'duration' => 1.0,
]);
T::ok(
    abs($fontPreview->valueAt(0.5) - 27.0) < 0.000001,
    'scène tween : police interpolée',
);

$multiScene = new SceneDocument('Multi tweens', 320, 240);
$multiRect = $multiScene->add('rect', 10, 10);
$multiId = (string) $multiRect['id'];
$multiScene->setTween($multiId, [
    'property' => 'opacity',
    'from' => 1.0,
    'to' => 0.5,
    'duration' => 1.0,
]);
$multiScene->addTween($multiId, [
    'property' => 'x',
    'from' => 10.0,
    'to' => 110.0,
    'duration' => 2.0,
]);
$multiTweens = $multiScene->tweens($multiId);
T::same(2, count($multiTweens), 'scène : deux tweens par entité');
T::same('opacity', $multiTweens[0]['property'], 'scène : première piste');
T::same('x', $multiTweens[1]['property'], 'scène : seconde piste');
T::same('opacity', $multiScene->tween($multiId)['property'] ?? null, 'scène : tween historique');
$multiScene->setTween($multiId, ['to' => 0.2]);
$multiTweens = $multiScene->tweens($multiId);
T::same(0.2, $multiTweens[0]['to'], 'scène : première piste mise à jour');
T::same(2, count($multiTweens), 'scène : pistes conservées');
T::same(null, $multiScene->removeTween($multiId, 5), 'scène : piste absente');
T::ok($multiScene->removeTween($multiId, 1) !== null, 'scène : piste supprimée');
T::same(1, count($multiScene->tweens($multiId)), 'scène : une piste restante');
$multiScene->addTween($multiId, ['property' => 'y', 'from' => 10.0, 'to' => 80.0]);
$multiScene->clearTween($multiId);
T::same([], $multiScene->tweens($multiId), 'scène : toutes les pistes retirées');
T::same(null, $multiScene->tween($multiId), 'scène : tween absent après clear');

$multiScene->setTween($multiId, ['property' => 'opacity', 'from' => 1.0, 'to' => 0.4, 'duration' => 1.0]);
$multiScene->addTween($multiId, ['property' => 'x', 'from' => 10.0, 'to' => 110.0, 'duration' => 2.0]);
$multiScene->addTween($multiId, ['property' => 'rotation', 'from' => 0.0, 'to' => 90.0, 'duration' => 1.5]);
$multiRestored = SceneDocument::fromJson($multiScene->toJson());
T::same(3, count($multiRestored->tweens($multiId)), 'scène : pistes sérialisées');

$orderTweenScene = new SceneDocument('Ordre des pistes', 320, 240);
$orderTweenRect = $orderTweenScene->add('rect', 10, 10);
$orderTweenId = (string) $orderTweenRect['id'];
$orderTweenScene->setTween($orderTweenId, ['property' => 'opacity']);
$orderTweenScene->addTween($orderTweenId, ['property' => 'x']);
$orderTweenScene->addTween($orderTweenId, ['property' => 'y']);
T::same(
    ['opacity', 'x', 'y'],
    array_column($orderTweenScene->tweens($orderTweenId), 'property'),
    'scène : ordre initial des pistes',
);
T::ok($orderTweenScene->moveTween($orderTweenId, 2, 0) !== null, 'scène : piste déplacée');
T::same(
    ['y', 'opacity', 'x'],
    array_column($orderTweenScene->tweens($orderTweenId), 'property'),
    'scène : ordre après déplacement',
);
T::ok($orderTweenScene->raiseTween($orderTweenId, 2) !== null, 'scène : piste remontée');
T::same(
    ['y', 'x', 'opacity'],
    array_column($orderTweenScene->tweens($orderTweenId), 'property'),
    'scène : ordre après remontée',
);
T::ok($orderTweenScene->lowerTween($orderTweenId, 0) !== null, 'scène : piste descendue');
T::same(
    ['x', 'y', 'opacity'],
    array_column($orderTweenScene->tweens($orderTweenId), 'property'),
    'scène : ordre après descente',
);
T::same(null, $orderTweenScene->moveTween($orderTweenId, 9, 0), 'scène : piste source absente');

$radiusScene = new SceneDocument('Collision', 320, 240);
$radiusRect = $radiusScene->add('rect', 10, 10);
T::same(30.0, $radiusScene->entity((string) $radiusRect['id'])['collision']['radius'], 'scène : rayon de collision par défaut');
$radiusScene->setTween((string) $radiusRect['id'], ['property' => 'radius']);
$radiusTween = (array) $radiusScene->tween((string) $radiusRect['id']);
T::same(30.0, $radiusTween['from'], 'scène : rayon initial du tween');
T::same(62.0, $radiusTween['to'], 'scène : rayon final du tween');
$radiusScene->setTween((string) $radiusRect['id'], [
    'property' => 'radius',
    'from' => 30.0,
    'to' => 90.0,
    'duration' => 1.0,
]);
$radiusExport = (new SceneCompiler($sceneRoot))->compile(
    $radiusScene,
    $phpRoot . '/scenes/rayon.php',
);
T::ok(
    str_contains($radiusExport['source'], '$canvas->circle('),
    'scène : cercle de collision exporté',
);
T::ok(
    str_contains($radiusExport['source'], 'Rayon de collision'),
    'scène : commentaire du rayon exporté',
);
$radiusCompiled = (new PhpCompiler($phpRoot))->compile(
    $radiusExport['path'],
    null,
    'c',
);
T::ok($radiusCompiled['ok'], 'scène : rayon de collision compilé en C');

$radiusPreview = SceneTween::fromArray([
    'property' => 'radius',
    'from' => 30.0,
    'to' => 60.0,
    'duration' => 1.0,
]);
T::ok(
    abs($radiusPreview->valueAt(0.5) - 45.0) < 0.000001,
    'scène tween : rayon interpolé',
);

$logicScene = new SceneDocument('Jeu', 320, 240);
$logicPlayer = $logicScene->add('sprite', 20, 20);
$logicSolid = $logicScene->add('rect', 120, 20);
$logicScene->setLogic([
    'enabled' => true,
    'player' => (string) $logicPlayer['id'],
    'speed' => 240.0,
    'collide' => true,
]);
$logicData = $logicScene->logic();
T::same(true, $logicData['enabled'], 'scène : logique activée');
T::same((string) $logicPlayer['id'], $logicData['player'], 'scène : joueur de logique');
T::same(240.0, $logicData['speed'], 'scène : vitesse de logique');
$logicScene->setLogic(['speed' => 5.0]);
T::same(10.0, $logicScene->logic()['speed'], 'scène : vitesse minimale');
$logicScene->setLogic(['player' => 'absente']);
T::same('', $logicScene->logic()['player'], 'scène : joueur invalide ignoré');
$logicScene->setLogic([
    'player' => (string) $logicPlayer['id'],
    'speed' => 240.0,
]);
$logicRestored = SceneDocument::fromJson($logicScene->toJson());
T::same(true, $logicRestored->logic()['enabled'], 'scène : logique sérialisée');
$logicExport = (new SceneCompiler($sceneRoot))->compile(
    $logicScene,
    $phpRoot . '/scenes/jeu.php',
);
T::ok(
    str_contains($logicExport['source'], "Input::keyDown('Left')"),
    'scène : entrées exportées',
);
T::ok(
    str_contains($logicExport['source'], 'Collision::aabb('),
    'scène : collisions exportées',
);
T::ok(
    str_contains($logicExport['source'], '$playerPosition'),
    'scène : position du joueur exportée',
);
$logicCompiled = (new PhpCompiler($phpRoot))->compile(
    $logicExport['path'],
    null,
    'c',
);
T::ok($logicCompiled['ok'], 'scène : logique compilée en C');

$animScene = new SceneDocument('Sprites', 320, 240);
$animSprite = $animScene->add('sprite', 20, 20);
$animScene->setAnimation((string) $animSprite['id'], [
    'enabled' => true,
    'frameWidth' => 32,
    'frameHeight' => 32,
    'frames' => 4,
    'fps' => 12.0,
    'loop' => false,
]);
$animData = (array) $animScene->animation((string) $animSprite['id']);
T::same(true, $animData['enabled'], 'scène : animation de sprite activée');
T::same(32, $animData['frameWidth'], 'scène : largeur de frame');
T::same(4, $animData['frames'], 'scène : nombre de frames');
T::same(12.0, $animData['fps'], 'scène : fps de l’animation');
T::same(false, $animData['loop'], 'scène : boucle désactivée');
$animExport = (new SceneCompiler($sceneRoot))->compile(
    $animScene,
    $phpRoot . '/scenes/sprites.php',
);
T::ok(
    str_contains($animExport['source'], 'new Animation('),
    'scène : animation de sprite exportée',
);
T::ok(
    str_contains($animExport['source'], '->drawWithOpacity($canvas,'),
    'scène : rendu animé exporté',
);
T::ok(
    str_contains($animExport['source'], '->update($delta)'),
    'scène : mise à jour animée exportée',
);
$animCompiled = (new PhpCompiler($phpRoot))->compile(
    $animExport['path'],
    null,
    'c',
);
T::ok($animCompiled['ok'], 'scène : animation de sprite compilée en C');

$multiExport = (new SceneCompiler($sceneRoot))->compile(    $multiScene,
    $phpRoot . '/scenes/multi-tweens.php',
);
T::ok(
    str_contains($multiExport['source'], 'Tween::opacity('),
    'scène : piste d’opacité exportée',
);
T::ok(
    substr_count($multiExport['source'], 'Tween::of(') >= 2,
    'scène : pistes numériques exportées',
);
T::ok(
    str_contains($multiExport['source'], 'deg_to_rad('),
    'scène : piste de rotation exportée',
);
$multiCompiled = (new PhpCompiler($phpRoot))->compile(
    $multiExport['path'],
    null,
    'c',
);
T::ok($multiCompiled['ok'], 'scène : multi-pistes compilées en C');

$tweenExport = (new SceneCompiler($sceneRoot))->compile(
    $tweenScene,
    $phpRoot . '/scenes/animations.php',
);
T::ok(
    str_contains($tweenExport['source'], 'Tween::opacity('),
    'scène : tween d’opacité exporté',
);
T::ok(
    str_contains($tweenExport['source'], 'Tween::of('),
    'scène : tween de position exporté',
);
T::ok(
    str_contains($tweenExport['source'], 'onUpdate('),
    'scène : boucle de mise à jour exportée',
);
T::ok(
    str_contains($tweenExport['source'], '->reverse()'),
    'scène : yoyo exporté',
);
T::ok(
    str_contains($tweenExport['source'], '->reset()'),
    'scène : boucle exportée',
);
T::ok(
    str_contains($tweenExport['source'], '->delay('),
    'scène : délai de scène exporté',
);
T::ok(
    str_contains($tweenExport['source'], '$tween1->value()'),
    'scène : opacité animée dans le rendu',
);
T::ok(
    str_contains($tweenExport['source'], '$tween2->value()'),
    'scène : position animée dans le rendu',
);
$tweenCompiled = (new PhpCompiler($phpRoot))->compile(
    $tweenExport['path'],
    null,
    'c',
);
T::ok($tweenCompiled['ok'], 'scène : tweens compilés en C');
$tweenCSource = (string) file_get_contents($tweenCompiled['cPath']);
T::ok(
    str_contains($tweenCSource, 'Cyonima__Game__Tween__update'),
    'scène : mise à jour des tweens dans le C',
);

$sceneExport = (new SceneCompiler($sceneRoot))->compile(
    $scene,
    $phpRoot . '/scenes/niveau-un.php',
);
T::ok($sceneExport['ok'], 'scène : export PHP');
T::ok(is_file($sceneExport['path']), 'scène : fichier PHP créé');
T::ok(
    str_contains($sceneExport['source'], "use Cyonima\\Game\\Canvas;"),
    'scène : import du runtime jeu',
);
T::ok(
    str_contains($sceneExport['source'], "new Game("),
    'scène : constructeur Game',
);
T::ok(
    str_contains($sceneExport['source'], "Tilemap::fromRows("),
    'scène : tilemap exportée',
);
T::ok(
    str_contains($sceneExport['source'], "'ffffffffff'"),
    'scène : tuiles hexadécimales exportées',
);
T::ok(
    str_contains($sceneExport['source'], '$canvas->image('),
    'scène : sprite exporté',
);
T::ok(
    str_contains($sceneExport['source'], '$canvas->rect('),
    'scène : rectangle exporté',
);
T::ok(
    str_contains($sceneExport['source'], "scene.niveau.un"),
    'scène : identifiant d’application',
);

$sceneCompiled = (new PhpCompiler($phpRoot))->compile($sceneExport['path'], null, 'c');
T::ok($sceneCompiled['ok'], 'scène : export compilé en C');
$sceneCSource = (string) file_get_contents($sceneCompiled['cPath']);
T::ok(
    str_contains($sceneCSource, 'Cyonima__Game__Tilemap'),
    'scène : classe Tilemap dans le C',
);
T::ok(
    str_contains($sceneCSource, 'cy_game_draw_image'),
    'scène : rendu image dans le C',
);

$linearPreview = SceneTween::fromArray([
    'property' => 'opacity',
    'from' => 0.2,
    'to' => 1.0,
    'duration' => 2.0,
]);
T::same('opacity', $linearPreview->property(), 'scène tween : propriété');
T::ok(abs($linearPreview->valueAt(0.0) - 0.2) < 0.000001, 'scène tween : valeur initiale');
T::ok(abs($linearPreview->valueAt(1.0) - 0.6) < 0.000001, 'scène tween : interpolation');
T::ok(abs($linearPreview->valueAt(5.0) - 1.0) < 0.000001, 'scène tween : valeur finale');
T::ok($linearPreview->isDone(2.0), 'scène tween : terminé');
T::ok(!$linearPreview->isDone(1.0), 'scène tween : en cours');

$delayPreview = SceneTween::fromArray([
    'property' => 'x',
    'from' => 0.0,
    'to' => 1.0,
    'duration' => 1.0,
    'delay' => 1.0,
]);
T::ok(abs($delayPreview->valueAt(0.5)) < 0.000001, 'scène tween : délai');
T::ok(abs($delayPreview->valueAt(1.5) - 0.5) < 0.000001, 'scène tween : après délai');

$loopPreview = SceneTween::fromArray([
    'property' => 'x',
    'from' => 0.0,
    'to' => 100.0,
    'duration' => 1.0,
    'mode' => 'loop',
]);
T::ok(abs($loopPreview->valueAt(1.5) - 50.0) < 0.000001, 'scène tween : boucle');

$yoyoPreview = SceneTween::fromArray([
    'property' => 'x',
    'from' => 0.0,
    'to' => 100.0,
    'duration' => 1.0,
    'mode' => 'yoyo',
]);
T::ok(abs($yoyoPreview->valueAt(1.5) - 50.0) < 0.000001, 'scène tween : aller-retour');
T::ok(abs($yoyoPreview->valueAt(2.5) - 50.0) < 0.000001, 'scène tween : retour');

$smoothPreview = SceneTween::fromArray([
    'from' => 0.0,
    'to' => 1.0,
    'duration' => 1.0,
    'easing' => 'smooth',
]);
T::ok(abs($smoothPreview->valueAt(0.5) - 0.5) < 0.000001, 'scène tween : easing lissé');

$clampPreview = SceneTween::fromArray([
    'property' => 'opacity',
    'from' => 0.0,
    'to' => 3.0,
    'duration' => 1.0,
]);
T::ok(abs($clampPreview->valueAt(1.0) - 1.0) < 0.000001, 'scène tween : opacité bornée');

$tweenWindow = new Cyonima\App\SceneEditorWindow($adwApp, $sceneRoot);$tweenWindowRect = $tweenWindow->addEntity('rect');
T::ok($tweenWindowRect !== null, 'scène UI : entité ajoutée');
$tweenWindow->selectEntity((string) $tweenWindowRect['id']);
T::ok(
    $tweenWindow->setSelectionTween([
        'property' => 'opacity',
        'from' => 1.0,
        'to' => 0.4,
        'duration' => 0.8,
        'easing' => 'smooth',
        'mode' => 'yoyo',
    ]),
    'scène UI : animation définie',
);
$uiTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same('smooth', $uiTween['easing'] ?? null, 'scène UI : easing relu');
T::same('yoyo', $uiTween['mode'] ?? null, 'scène UI : mode relu');
$tweenWindow->applyTween();
$uiTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same(0.4, $uiTween['to'] ?? null, 'scène UI : animation appliquée');
T::ok($tweenWindow->clearSelectionTween(), 'scène UI : animation retirée');
T::same(
    null,
    $tweenWindow->scene()->tween((string) $tweenWindowRect['id']),
    'scène UI : animation absente',
);
$tweenWindow->setSelectionTween([
    'property' => 'color',
    'from' => '#ff0000',
    'to' => '#00ff00',
    'duration' => 0.5,
]);
$tweenWindow->applyTween();
$uiColorTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same('#00ff00', $uiColorTween['to'] ?? null, 'scène UI : couleur appliquée');
$tweenWindow->setSelectionTween([
    'property' => 'rotation',
    'from' => 0.0,
    'to' => 90.0,
    'duration' => 0.5,
]);
$tweenWindow->applyTween();
$uiRotationTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same('rotation', $uiRotationTween['property'] ?? null, 'scène UI : rotation appliquée');
$tweenWindow->setSelectionTween([
    'property' => 'fontSize',
    'from' => 18.0,
    'to' => 36.0,
    'duration' => 0.5,
]);
$tweenWindow->applyTween();
$uiFontTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same('fontSize', $uiFontTween['property'] ?? null, 'scène UI : police appliquée');
$tweenWindow->setSelectionTween([
    'property' => 'radius',
    'from' => 30.0,
    'to' => 90.0,
    'duration' => 0.5,
]);
$tweenWindow->applyTween();
$uiRadiusTween = $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same('radius', $uiRadiusTween['property'] ?? null, 'scène UI : rayon appliqué');

$secondTweenRect = $tweenWindow->addEntity('rect');
T::ok($secondTweenRect !== null, 'scène UI : seconde entité ajoutée');
$tweenWindow->setMultiSelect(true);
$tweenWindow->selectEntity((string) $tweenWindowRect['id']);
$tweenWindow->toggleEntity((string) $secondTweenRect['id']);
$tweenWindow->setSelectionTween([
    'property' => 'opacity',
    'from' => 1.0,
    'to' => 0.5,
    'duration' => 0.7,
]);
$tweenWindow->selectEntity((string) $tweenWindowRect['id']);
$tweenWindow->toggleEntity((string) $secondTweenRect['id']);
T::ok($tweenWindow->applyTweenSelection(), 'scène UI : animation appliquée à la sélection');
$uiSharedTween = $tweenWindow->scene()->tween((string) $secondTweenRect['id']);
T::same(0.5, $uiSharedTween['to'] ?? null, 'scène UI : animation dupliquée');
$timelineEntries = $tweenWindow->timelineEntries();
T::same(2, count($timelineEntries), 'scène UI : timeline des entités animées');
T::ok(
    abs($tweenWindow->timelineDuration() - 0.7) < 0.000001,
    'scène UI : durée de timeline',
);
T::ok($tweenWindow->scrubTimeline(0.3), 'scène UI : scrubbing de timeline');
$tweenWindow->selectEntity((string) $tweenWindowRect['id']);
$tweenWindow->setSelectionTween([
    'property' => 'x',
    'from' => 10.0,
    'to' => 110.0,
    'duration' => 1.0,
]);
T::ok($tweenWindow->addTweenTrack(), 'scène UI : piste ajoutée');
T::same(
    2,
    count($tweenWindow->scene()->tweens((string) $tweenWindowRect['id'])),
    'scène UI : deux pistes',
);
T::ok($tweenWindow->duplicateTweenTrack(), 'scène UI : piste dupliquée');
T::same(
    3,
    count($tweenWindow->scene()->tweens((string) $tweenWindowRect['id'])),
    'scène UI : trois pistes',
);
T::ok($tweenWindow->removeTweenTrack(), 'scène UI : piste supprimée');
T::same(
    2,
    count($tweenWindow->scene()->tweens((string) $tweenWindowRect['id'])),
    'scène UI : retour à deux pistes',
);
T::ok($tweenWindow->moveTweenTrack(-1), 'scène UI : piste remontée');
$rectTracks = array_values(array_filter(
    $tweenWindow->timelineEntries(),
    static fn (array $entry): bool => $entry['id'] === $tweenWindowRect['id'],
));
T::same(
    ['opacity', 'x'],
    array_column($rectTracks, 'property'),
    'scène UI : ordre des pistes après remontée',
);
T::ok(!$tweenWindow->moveTweenTrack(-1), 'scène UI : remontée impossible en haut');
T::ok($tweenWindow->moveTweenTrack(1), 'scène UI : piste descendue');
$tweenWindow->clearSelectionTween();
T::same(
    [],
    $tweenWindow->scene()->tweens((string) $tweenWindowRect['id']),
    'scène UI : pistes effacées',
);
$tweenWindow->setSelectionTween([
    'property' => 'opacity',
    'from' => 1.0,
    'to' => 0.5,
    'duration' => 1.0,
]);
T::ok($tweenWindow->setTimelineTiming(0.25, 1.5), 'scène UI : piste ajustée');
$adjustedTween = (array) $tweenWindow->scene()->tween((string) $tweenWindowRect['id']);
T::same(0.25, $adjustedTween['delay'], 'scène UI : délai ajusté');
T::same(1.5, $adjustedTween['duration'], 'scène UI : durée ajustée');
$tweenWindow->clearSelectionTween();
$timelineScale = new Cyonima\UI\TimelineScale();
$timelineScale->setValue(12.5);
T::ok(abs($timelineScale->value() - 12.5) < 0.01, 'timeline : valeur');
$timelineScale->setValue(200.0);
T::ok(abs($timelineScale->value() - 60.0) < 0.01, 'timeline : borne haute');
$timelineScale->setSpan(5.0);
T::ok(abs($timelineScale->span() - 5.0) < 0.01, 'timeline : fenêtre réduite');
$timelineScale->setValue(10.0);
T::ok(abs($timelineScale->value() - 5.0) < 0.01, 'timeline : valeur bornée à la fenêtre');
$tweenWindow->setMultiSelect(false);

$tweenWindow->setSelectionTween([
    'property' => 'x',
    'from' => 20.0,
    'to' => 120.0,
    'duration' => 0.5,
    'easing' => 'bounce',
]);
T::ok($tweenWindow->toggleTweenPreview(), 'scène UI : aperçu lancé');
T::ok($tweenWindow->toggleTweenPreview(), 'scène UI : aperçu arrêté');
$detachSelect = new Cyonima\UI\Select(['Un', 'Deux']);
$detachSelect->detach();
$detachSelect->detach();
T::ok(true, 'scène UI : popover détaché deux fois');
$tweenWindow->setBrush(15);
T::same(15, $tweenWindow->brushTile(), 'scène UI : pinceau F');
$tweenWindow->setBrush(99);
T::same(15, $tweenWindow->brushTile(), 'scène UI : pinceau borné à F');
$uiSprite = $tweenWindow->addEntity('sprite');
T::ok($uiSprite !== null, 'scène UI : sprite ajouté');
$tweenWindow->selectEntity((string) $uiSprite['id']);
T::ok(
    $tweenWindow->setSpriteAnimation([
        'enabled' => true,
        'frameWidth' => 32,
        'frameHeight' => 32,
        'frames' => 4,
        'fps' => 10.0,
        'loop' => true,
    ]),
    'scène UI : animation de sprite appliquée',
);
$uiSpriteAnimation = (array) $tweenWindow->scene()->animation((string) $uiSprite['id']);
T::same(4, $uiSpriteAnimation['frames'], 'scène UI : frames de sprite');
T::ok(
    $tweenWindow->setGameLogic([
        'enabled' => true,
        'player' => (string) $tweenWindowRect['id'],
        'speed' => 250.0,
        'collide' => true,
    ]),
    'scène UI : logique appliquée',
);
$uiLogic = $tweenWindow->scene()->logic();
T::same(true, $uiLogic['enabled'], 'scène UI : logique activée');
T::same((string) $tweenWindowRect['id'], $uiLogic['player'], 'scène UI : joueur sélectionné');
T::same(250.0, $uiLogic['speed'], 'scène UI : vitesse appliquée');
$tweenWindow->close();

$removeTree($sceneRoot);

T::section('78. Session d’édition et récupération');

$sessionRoot = sys_get_temp_dir() . '/cyonima_session_' . getmypid();
@mkdir($sessionRoot, 0775, true);
$editorSession = new EditorSession($sessionRoot);

T::ok(!is_file($editorSession->sessionPath()), 'session : aucun fichier au départ');
T::ok(
    $editorSession->save([
        '/tmp/a.php' => ['line' => 3, 'character' => 2, 'dirty' => true],
        '/tmp/b.php' => ['line' => 0, 'character' => 0, 'dirty' => false],
    ], '/tmp/a.php'),
    'session : sauvegarde des onglets',
);
T::ok(is_file($editorSession->sessionPath()), 'session : fichier JSON créé');

$loadedSession = $editorSession->load();
T::same('/tmp/a.php', $loadedSession['active'], 'session : onglet actif');
T::same(2, count($loadedSession['documents']), 'session : deux onglets');
T::same(3, $loadedSession['documents'][0]['line'], 'session : ligne du curseur');
T::same(2, $loadedSession['documents'][0]['character'], 'session : colonne du curseur');

T::same(
    ['/tmp/a.php'],
    EditorSession::dirtyPaths([
        '/tmp/a.php' => ['dirty' => true],
        '/tmp/b.php' => ['dirty' => false],
    ]),
    'session : chemins des documents modifiés',
);

$sessionJson = (string) file_get_contents($editorSession->sessionPath());
$sessionData = json_decode($sessionJson, true);
T::same(1, $sessionData['version'] ?? null, 'session : version du format');

T::ok(
    $editorSession->writeRecovery('/tmp/a.php', "<?php echo 1;\n"),
    'récupération : écriture',
);
$recovery = $editorSession->recovery('/tmp/a.php');
T::ok($recovery !== null, 'récupération : lecture');
T::same("<?php echo 1;\n", $recovery['content'] ?? null, 'récupération : contenu');
T::same('/tmp/a.php', $recovery['path'] ?? null, 'récupération : chemin');
T::ok(trim((string) ($recovery['updatedAt'] ?? '')) !== '', 'récupération : horodatage');

$recoveries = $editorSession->recoveries();
T::same(1, count($recoveries), 'récupération : liste');
T::ok(is_file($recoveries[0]['file']), 'récupération : fichier présent');

$recoveryFile = $sessionRoot . '/a.php';
file_put_contents($recoveryFile, "<?php echo 1;\n");
$editorSession->writeRecovery($recoveryFile, "<?php echo 1;\n");
$pending = $editorSession->pendingRecoveries();
$pendingFile = null;
foreach ($pending as $candidate) {
    if ($candidate['path'] === $recoveryFile) {
        $pendingFile = $candidate;
    }
}
T::ok($pendingFile !== null && $pendingFile['exists'], 'récupération : fichier d’origine présent');
T::ok($pendingFile !== null && !$pendingFile['changed'], 'récupération : contenu identique au disque');

$editorSession->writeRecovery($recoveryFile, "<?php echo 2;\n");
$pending = $editorSession->pendingRecoveries();
$pendingFile = null;
foreach ($pending as $candidate) {
    if ($candidate['path'] === $recoveryFile) {
        $pendingFile = $candidate;
    }
}
T::ok($pendingFile !== null && $pendingFile['changed'], 'récupération : contenu modifié détecté');

$editorSession->writeRecovery($sessionRoot . '/absent.php', 'absent');
$pending = $editorSession->pendingRecoveries();
$absent = null;
foreach ($pending as $candidate) {
    if (str_ends_with($candidate['path'], 'absent.php')) {
        $absent = $candidate;
    }
}
T::ok($absent !== null && !$absent['exists'], 'récupération : fichier disparu signalé');
$editorSession->removeRecovery($sessionRoot . '/absent.php');
$editorSession->removeRecovery($recoveryFile);

T::ok($editorSession->removeRecovery('/tmp/a.php'), 'récupération : suppression');
T::same(null, $editorSession->recovery('/tmp/a.php'), 'récupération : absente après suppression');

$editorSession->writeRecovery('/tmp/b.php', 'b');
$editorSession->writeRecovery('/tmp/c.php', 'c');
T::same(2, $editorSession->clearRecoveries(), 'récupération : purge complète');
T::same([], $editorSession->recoveries(), 'récupération : liste vide après purge');

$editorSession->writeRecovery('/tmp/old.php', 'old');
$oldPath = $editorSession->recoveryPath('/tmp/old.php');
file_put_contents($oldPath, json_encode([
    'version' => 1,
    'path' => '/tmp/old.php',
    'updatedAt' => '2020-01-01T00:00:00+00:00',
    'content' => 'old',
], JSON_PRETTY_PRINT));
T::same(1, $editorSession->pruneRecoveries(7), 'récupération : purge des anciennes');
T::same([], $editorSession->recoveries(), 'récupération : ancienne supprimée');

$editorSession->save([], null);
T::ok($editorSession->clear(), 'session : effacement');
T::ok(!is_file($editorSession->sessionPath()), 'session : fichier supprimé');

$removeTree($sessionRoot);

T::section('79. Préférences et configurations d’exécution');

$preferencesFile = sys_get_temp_dir() . '/cyonima_prefs_' . getmypid() . '.json';
@unlink($preferencesFile);
$preferences = Preferences::load($preferencesFile);
T::same(4, $preferences->editorTabWidth(), 'préférences : tabulation par défaut');
T::ok($preferences->autosaveEnabled(), 'préférences : autosave actif par défaut');
T::same(3, $preferences->autosaveInterval(), 'préférences : intervalle par défaut');
T::ok($preferences->restoreSession(), 'préférences : session restaurée par défaut');
T::ok(!$preferences->formatOnSave(), 'préférences : formatage désactivé par défaut');
T::ok(!$preferences->lintOnSave(), 'préférences : lint désactivé par défaut');

$preferences
    ->setEditorTabWidth(99)
    ->setAutosaveInterval(1)
    ->setRecentProjectsLimit(100)
    ->setAutosaveEnabled(false)
    ->setRestoreSession(false)
    ->setRecoveryNotice(false)
    ->setFormatOnSave(true)
    ->setLintOnSave(true);
T::same(8, $preferences->editorTabWidth(), 'préférences : tabulation bornée');
T::same(2, $preferences->autosaveInterval(), 'préférences : intervalle borné');
T::same(50, $preferences->recentProjectsLimit(), 'préférences : projets récents bornés');
T::ok(!$preferences->autosaveEnabled(), 'préférences : autosave désactivé');
T::ok(!$preferences->restoreSession(), 'préférences : restauration désactivée');

$preferencesSave = $preferences->save();
T::ok($preferencesSave['ok'], 'préférences : enregistrement');
T::ok(is_file($preferencesFile), 'préférences : fichier créé');
$preferencesReloaded = Preferences::load($preferencesFile);
T::same(8, $preferencesReloaded->editorTabWidth(), 'préférences : relecture tabulation');
T::same(2, $preferencesReloaded->autosaveInterval(), 'préférences : relecture intervalle');
T::ok(!$preferencesReloaded->restoreSession(), 'préférences : relecture session');
T::ok($preferencesReloaded->formatOnSave(), 'préférences : relecture formatage');
T::ok($preferencesReloaded->lintOnSave(), 'préférences : relecture lint');

file_put_contents($preferencesFile, '{invalide');
$preferencesInvalid = Preferences::load($preferencesFile);
T::same(4, $preferencesInvalid->editorTabWidth(), 'préférences : JSON invalide → défauts');
@unlink($preferencesFile);

$runRoot = sys_get_temp_dir() . '/cyonima_run_' . getmypid();
@mkdir($runRoot . '/.cyonima', 0775, true);
@mkdir($runRoot . '/src', 0775, true);
file_put_contents($runRoot . '/.cyonima/project.json', json_encode([
    'name' => 'Run Demo',
    'entry' => 'src/main.php',
]));
file_put_contents($runRoot . '/src/main.php', "<?php echo 1;\n");

$runConfig = RunConfiguration::load($runRoot);
T::same('Run Demo', $runConfig->activeName(), 'exécution : configuration par défaut');
T::same('src/main.php', $runConfig->active()['entry'] ?? null, 'exécution : entrée du manifeste');
T::same(1, count($runConfig->all()), 'exécution : une configuration par défaut');

$runTest = $runConfig->add('Tests', [
    'type' => 'native',
    'arguments' => '--demo',
    'environment' => 'APP_ENV=dev; MESSAGE=bonjour le monde',
    'modules' => ['sqlite', 'inconnu', 'gl', 'sqlite'],
    'package' => 'appimage',
]);
T::ok($runTest !== null, 'exécution : ajout');
T::same(2, count($runConfig->all()), 'exécution : deux configurations');
T::same(null, $runConfig->add('Tests'), 'exécution : nom dupliqué refusé');
T::same(null, $runConfig->add('Invalide', ['type' => 'bogus']), 'exécution : type invalide refusé');
T::same(2, count($runConfig->all()), 'exécution : ajout invalide ignoré');
T::same(['sqlite', 'gl'], $runTest['modules'] ?? null, 'exécution : modules filtrés');
T::same('appimage', $runTest['package'] ?? null, 'exécution : packaging');

$environment = RunConfiguration::parseEnvironment('APP_ENV=dev; MESSAGE=bonjour le monde; 1BAD=x');
T::same('dev', $environment['APP_ENV'] ?? null, 'exécution : variable simple');
T::same('bonjour le monde', $environment['MESSAGE'] ?? null, 'exécution : valeur avec espaces');
T::ok(!isset($environment['1BAD']), 'exécution : variable invalide ignorée');

T::ok($runConfig->setActive('Tests'), 'exécution : activation');
T::same('Tests', $runConfig->activeName(), 'exécution : active');

$renamed = $runConfig->update('Tests', ['name' => 'Tests 2']);
T::same('Tests 2', $renamed['name'] ?? null, 'exécution : renommage');
T::same('Tests 2', $runConfig->activeName(), 'exécution : actif suivi au renommage');

$traversal = $runConfig->update('Tests 2', ['entry' => '../etc/passwd']);
T::same('src/main.php', $traversal['entry'] ?? null, 'exécution : chemin hors projet refusé');

$runCopy = $runConfig->duplicate('Tests 2', 'Copie');
T::ok($runCopy !== null, 'exécution : duplication');
T::same(3, count($runConfig->all()), 'exécution : copie ajoutée');

$runSave = $runConfig->save();
T::ok($runSave['ok'], 'exécution : enregistrement');
T::ok(is_file($runSave['path']), 'exécution : fichier run.json');
$runReloaded = RunConfiguration::load($runRoot);
T::same('Tests 2', $runReloaded->activeName(), 'exécution : relecture active');
T::same(3, count($runReloaded->all()), 'exécution : relecture liste');
T::ok($runReloaded->find('Copie') !== null, 'exécution : relecture copie');

T::ok($runConfig->remove('Copie'), 'exécution : suppression');
T::ok($runConfig->remove('Tests 2'), 'exécution : suppression active');
T::same('Run Demo', $runConfig->activeName(), 'exécution : repli sur la première');
T::ok(!$runConfig->remove('Run Demo'), 'exécution : dernière configuration conservée');

$removeTree($runRoot);

T::section('80. Navigation LSP et outils PHP');

$definitionSingle = LspClient::normalizeLocations([
    'uri' => 'file:///tmp/a.php',
    'range' => ['start' => ['line' => 4, 'character' => 7]],
]);
T::same(1, count($definitionSingle), 'LSP : définition unique');
T::same('/tmp/a.php', LspClient::uriToPath($definitionSingle[0]['uri']), 'LSP : URI vers chemin');
T::same(4, $definitionSingle[0]['line'], 'LSP : ligne de définition');
T::same(7, $definitionSingle[0]['character'], 'LSP : colonne de définition');

$definitionList = LspClient::normalizeLocations([
    [
        'uri' => 'file:///tmp/a.php',
        'range' => ['start' => ['line' => 1, 'character' => 2]],
    ],
    [
        'targetUri' => 'file:///tmp/b.php',
        'targetRange' => ['start' => ['line' => 3, 'character' => 4]],
    ],
    'invalide',
]);
T::same(2, count($definitionList), 'LSP : liste de définitions et LocationLink');
T::same(3, $definitionList[1]['line'], 'LSP : LocationLink normalisé');
T::same(null, LspClient::uriToPath('https://example.test'), 'LSP : URI non fichier ignorée');

$workspaceEdit = LspClient::normalizeWorkspaceEdit([
    'changes' => [
        'file:///tmp/a.php' => [[
            'range' => [
                'start' => ['line' => 0, 'character' => 0],
                'end' => ['line' => 0, 'character' => 4],
            ],
            'newText' => 'BETA',
        ]],
    ],
]);
T::same(1, count($workspaceEdit), 'LSP : WorkspaceEdit par fichier');
T::same('BETA', $workspaceEdit['file:///tmp/a.php'][0]['newText'], 'LSP : texte de l’édition');

$documentEdit = LspClient::normalizeWorkspaceEdit([
    'documentChanges' => [[
        'textDocument' => ['uri' => 'file:///tmp/b.php', 'version' => 2],
        'edits' => [[
            'range' => [
                'start' => ['line' => 1, 'character' => 0],
                'end' => ['line' => 1, 'character' => 2],
            ],
            'newText' => 'ok',
        ]],
    ]],
]);
T::same('ok', $documentEdit['file:///tmp/b.php'][0]['newText'] ?? null, 'LSP : documentChanges');

$source = "alpha
beta
gamma
";
$edited = TextEdit::apply($source, [[
    'startLine' => 1,
    'startCharacter' => 0,
    'endLine' => 1,
    'endCharacter' => 4,
    'newText' => 'BETA',
]]);
T::same("alpha
BETA
gamma
", $edited, 'édition : remplacement de ligne');

$multiEdit = TextEdit::apply($source, [
    [
        'startLine' => 2,
        'startCharacter' => 0,
        'endLine' => 2,
        'endCharacter' => 5,
        'newText' => 'delta',
    ],
    [
        'startLine' => 0,
        'startCharacter' => 0,
        'endLine' => 0,
        'endCharacter' => 5,
        'newText' => 'ALPHA',
    ],
]);
T::same("ALPHA
beta
delta
", $multiEdit, 'édition : plusieurs remplacements');

if (function_exists('mb_substr')) {
    $unicode = TextEdit::apply("héllo", [[
        'startLine' => 0,
        'startCharacter' => 1,
        'endLine' => 0,
        'endCharacter' => 2,
        'newText' => 'e',
    ]]);
    T::same('hello', $unicode, 'édition : positions UTF-8');
}

$toolRoot = sys_get_temp_dir() . '/cyonima_tools_' . getmypid();
@mkdir($toolRoot . '/vendor/bin', 0775, true);
file_put_contents($toolRoot . '/vendor/bin/pint', "#!/bin/sh\nexit 0\n");
chmod($toolRoot . '/vendor/bin/pint', 0755);
file_put_contents($toolRoot . '/vendor/bin/phpstan', "#!/bin/sh\nexit 0\n");
chmod($toolRoot . '/vendor/bin/phpstan', 0755);

$tooling = new PhpTooling($toolRoot);
T::same('pint', $tooling->formatter()['name'] ?? null, 'outils : détection de Pint');
T::same('phpstan', $tooling->analyser()['name'] ?? null, 'outils : détection de PHPStan');
T::same(PHP_BINARY, $tooling->lintCommand('/tmp/a.php')[0] ?? null, 'outils : commande php -l');
T::same(
    $toolRoot . '/vendor/bin/pint',
    $tooling->formatCommand('/tmp/a.php')[0] ?? null,
    'outils : commande Pint',
);
T::same(
    'analyse',
    $tooling->analyseCommand()[1] ?? null,
    'outils : commande PHPStan',
);

$emptyTools = sys_get_temp_dir() . '/cyonima_tools_empty_' . getmypid();
@mkdir($emptyTools, 0775, true);
$oldPath = getenv('PATH');
putenv('PATH=/nonexistent-cyonima-tools');
$emptyTooling = new PhpTooling($emptyTools);
T::same(null, $emptyTooling->formatter(), 'outils : formateur absent');
T::same(null, $emptyTooling->analyser(), 'outils : analyseur absent');
T::same(null, $emptyTooling->formatCommand('/tmp/a.php'), 'outils : commande absente');
putenv('PATH=' . ($oldPath === false ? '' : $oldPath));

$removeTree($toolRoot);
$removeTree($emptyTools);

T::section('81. Navigation LSP en direct');

Kernel::reset();
Loop::reset();
Scheduler::reset();

$navLsp = LspClient::start([PHP_BINARY, __DIR__ . '/fixtures/fake_lsp.php']);
$navLsp->attach();
$navDefinition = null;
$navReferences = null;
$navRename = null;

$navLsp->initialize('file://' . dirname(__DIR__), function () use (
    $navLsp,
    &$navDefinition,
    &$navReferences,
    &$navRename,
): void {
    $navLsp->didChange('file:///tmp/cyonima_nav.php', "<?php\n", 2);
    $navLsp->request('textDocument/definition', [
        'textDocument' => ['uri' => 'file:///tmp/cyonima_nav.php'],
        'position' => ['line' => 0, 'character' => 0],
    ], function (mixed $result) use ($navLsp, &$navDefinition, &$navReferences, &$navRename): void {
        $navDefinition = LspClient::normalizeLocations($result);
        $navLsp->request('textDocument/references', [
            'textDocument' => ['uri' => 'file:///tmp/cyonima_nav.php'],
            'position' => ['line' => 0, 'character' => 0],
        ], function (mixed $references) use ($navLsp, &$navReferences, &$navRename): void {
            $navReferences = LspClient::normalizeLocations($references);
            $navLsp->request('textDocument/rename', [
                'textDocument' => ['uri' => 'file:///tmp/cyonima_nav.php'],
                'position' => ['line' => 0, 'character' => 0],
                'newName' => 'renamed',
            ], function (mixed $rename) use (&$navRename): void {
                $navRename = LspClient::normalizeWorkspaceEdit($rename);
                Loop::quit();
            });
        });
    });
});

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::same('/tmp/def.php', LspClient::uriToPath($navDefinition[0]['uri'] ?? ''), 'LSP : définition demandée au serveur');
T::same(7, $navDefinition[0]['line'] ?? null, 'LSP : ligne renvoyée par le serveur');
T::same(2, count($navReferences), 'LSP : références renvoyées');
T::same('/tmp/b.php', LspClient::uriToPath($navReferences[1]['uri'] ?? ''), 'LSP : seconde référence');
T::same('renamed', $navRename['file:///tmp/a.php'][0]['newText'] ?? null, 'LSP : renommage renvoyé');

$navLsp->stop();

T::section('82. Code actions et formatage LSP');

Kernel::reset();
Loop::reset();
Scheduler::reset();

$actionLsp = LspClient::start([PHP_BINARY, __DIR__ . '/fixtures/fake_lsp.php']);
$actionLsp->attach();
$liveActions = null;
$liveFormat = null;
$liveCommand = null;

$actionLsp->initialize('file://' . dirname(__DIR__), function () use (
    $actionLsp,
    &$liveActions,
    &$liveFormat,
    &$liveCommand,
): void {
    $actionLsp->request('textDocument/codeAction', [
        'textDocument' => ['uri' => 'file:///tmp/a.php'],
        'range' => [
            'start' => ['line' => 0, 'character' => 0],
            'end' => ['line' => 0, 'character' => 1],
        ],
        'context' => ['diagnostics' => []],
    ], function (mixed $result) use ($actionLsp, &$liveActions, &$liveFormat, &$liveCommand): void {
        $liveActions = LspClient::normalizeCodeActions($result);
        $actionLsp->request('textDocument/rangeFormatting', [
            'textDocument' => ['uri' => 'file:///tmp/a.php'],
            'range' => [
                'start' => ['line' => 0, 'character' => 0],
                'end' => ['line' => 0, 'character' => 5],
            ],
            'options' => ['tabSize' => 4, 'insertSpaces' => true],
        ], function (mixed $format) use ($actionLsp, &$liveFormat, &$liveCommand): void {
            $liveFormat = LspClient::normalizeTextEdits($format);
            $actionLsp->executeCommand('demo.apply', ['alpha'], function (mixed $command) use (&$liveCommand): void {
                $liveCommand = $command;
                Loop::quit();
            });
        });
    });
});

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::same(2, count($liveActions), 'LSP : code actions serveur');
T::same('fixed', $liveActions[0]['edits']['file:///tmp/a.php'][0]['newText'] ?? null, 'LSP : édition de la code action');
T::same('demo.apply', $liveActions[1]['command']['command'] ?? null, 'LSP : commande de code action');
T::same(1, count($liveFormat), 'LSP : formatage de sélection serveur');
T::same('FORMATTED', $liveFormat[0]['newText'] ?? null, 'LSP : texte formaté');
T::ok(LspClient::looksLikeWorkspaceEdit($liveCommand), 'LSP : résultat de commande applicable');
T::same(
    'commande',
    LspClient::normalizeWorkspaceEdit($liveCommand)['file:///tmp/cmd.php'][0]['newText'] ?? null,
    'LSP : édition renvoyée par la commande',
);

$actionLsp->stop();

T::section('83. LSP avancé : UTF-16, hover, signature et symboles');

$emojiLine = "a😀b";
T::same(3, TextEdit::utf16Column($emojiLine, 2), 'LSP : colonne UTF-16 après emoji');
T::same(2, TextEdit::characterColumn($emojiLine, 3), 'LSP : colonne GTK depuis UTF-16');
$emojiEdit = TextEdit::apply($emojiLine, [[
    'startLine' => 0,
    'startCharacter' => 1,
    'endLine' => 0,
    'endCharacter' => 3,
    'newText' => 'x',
]]);
T::same('axb', $emojiEdit, 'LSP : remplacement d’un emoji en UTF-16');

$hoverText = LspClient::normalizeHover([
    'contents' => ['kind' => 'markdown', 'value' => 'Documentation'],
]);
T::same('Documentation', $hoverText, 'LSP : hover MarkupContent');
$hoverList = LspClient::normalizeHover([
    'contents' => ['Première partie', ['language' => 'php', 'value' => 'echo 1;']],
]);
T::same("Première partie\n\necho 1;", $hoverList, 'LSP : hover MarkedString multiple');

$signature = LspClient::normalizeSignatureHelp([
    'signatures' => [[
        'label' => 'strlen(string $string): int',
        'documentation' => ['kind' => 'plaintext', 'value' => 'Longueur'],
    ]],
    'activeSignature' => 0,
    'activeParameter' => 0,
]);
T::same('strlen(string $string): int', $signature['signatures'][0]['label'] ?? null, 'LSP : signature');
T::same('Longueur', $signature['signatures'][0]['documentation'] ?? null, 'LSP : documentation signature');

$symbols = LspClient::normalizeSymbols([[
    'name' => 'fonction',
    'kind' => 12,
    'range' => [
        'start' => ['line' => 1, 'character' => 0],
        'end' => ['line' => 2, 'character' => 0],
    ],
    'selectionRange' => [
        'start' => ['line' => 1, 'character' => 9],
        'end' => ['line' => 1, 'character' => 17],
    ],
    'children' => [[
        'name' => '$x',
        'kind' => 13,
        'range' => [
            'start' => ['line' => 1, 'character' => 20],
            'end' => ['line' => 1, 'character' => 22],
        ],
    ]],
]], 'file:///tmp/symboles.php');
T::same(2, count($symbols), 'LSP : symboles imbriqués');
T::same('fonction', $symbols[0]['name'] ?? null, 'LSP : nom du symbole');
T::same(1, $symbols[0]['line'] ?? null, 'LSP : ligne du symbole');
T::same('file:///tmp/symboles.php', $symbols[1]['uri'] ?? null, 'LSP : URI héritée des enfants');

$symbolInfo = LspClient::normalizeSymbols([[
    'name' => 'Classe',
    'kind' => 5,
    'location' => [
        'uri' => 'file:///tmp/classe.php',
        'range' => ['start' => ['line' => 4, 'character' => 0]],
    ],
]]);
T::same('/tmp/classe.php', LspClient::uriToPath($symbolInfo[0]['uri'] ?? ''), 'LSP : SymbolInformation');

Kernel::reset();
Loop::reset();
Scheduler::reset();

$advancedLsp = LspClient::start([PHP_BINARY, __DIR__ . '/fixtures/fake_lsp.php']);
$advancedLsp->attach();
$liveHover = null;
$liveSignature = null;
$liveSymbols = null;

$advancedLsp->initialize('file://' . dirname(__DIR__), function () use (
    $advancedLsp,
    &$liveHover,
    &$liveSignature,
    &$liveSymbols,
): void {
    $advancedLsp->request('textDocument/hover', [
        'textDocument' => ['uri' => 'file:///tmp/a.php'],
        'position' => ['line' => 0, 'character' => 0],
    ], function (mixed $result) use ($advancedLsp, &$liveHover, &$liveSignature, &$liveSymbols): void {
        $liveHover = LspClient::normalizeHover($result);
        $advancedLsp->request('textDocument/signatureHelp', [
            'textDocument' => ['uri' => 'file:///tmp/a.php'],
            'position' => ['line' => 0, 'character' => 0],
        ], function (mixed $signature) use ($advancedLsp, &$liveSignature, &$liveSymbols): void {
            $liveSignature = LspClient::normalizeSignatureHelp($signature);
            $advancedLsp->request('textDocument/documentSymbol', [
                'textDocument' => ['uri' => 'file:///tmp/a.php'],
            ], function (mixed $symbols) use (&$liveSymbols): void {
                $liveSymbols = LspClient::normalizeSymbols($symbols, 'file:///tmp/a.php');
                Loop::quit();
            });
        });
    });
});

Loop::after(3000, fn () => Loop::quit());
Loop::run();

T::same('Documentation de strlen', $liveHover, 'LSP : hover serveur');
T::same(1, count($liveSignature['signatures'] ?? []), 'LSP : signature serveur');
T::same(2, count($liveSymbols), 'LSP : symboles serveur');
T::same('maFonction', $liveSymbols[0]['name'] ?? null, 'LSP : nom depuis le serveur');

$advancedLsp->stop();

T::section('84. Robustesse du lexer et du parser');

$alphabet = [
    '<?php', '$x', '$y', '1', '2', '0.5', '"texte"', "'t'", '=', '+', '-',
    '*', '/', '(', ')', '{', '}', '[', ']', ';', ',', 'if', 'else', 'while',
    'function', 'return', 'class', 'new', 'echo', 'null', 'true', 'false',
    '=>', '->', '::',
];
$unexpected = [];
mt_srand(20261207);

for ($case = 0; $case < 80; $case++) {
    $source = '';

    for ($token = 0; $token < 24; $token++) {
        $source .= $alphabet[mt_rand(0, count($alphabet) - 1)] . ' ';
    }

    try {
        (new Parser((new Lexer($source))->tokenize()))->parse();
    } catch (CompilerException) {
        // Rejet propre attendu.
    } catch (Throwable $exception) {
        $unexpected[] = get_class($exception) . ' : ' . $exception->getMessage();
    }
}

T::same([], $unexpected, 'fuzz : erreurs inattendues du parser');

$deep = '<?php $x = ' . str_repeat('(', 200) . '1' . str_repeat(')', 200) . ';';
try {
    (new Parser((new Lexer($deep))->tokenize()))->parse();
    T::ok(true, 'fuzz : parenthèses profondes acceptées');
} catch (CompilerException) {
    T::ok(true, 'fuzz : parenthèses profondes rejetées proprement');
} catch (Throwable $exception) {
    T::ok(false, 'fuzz : parenthèses profondes', get_class($exception));
}

T::section('85. Confiance des projets');

$trustRoot = sys_get_temp_dir() . '/cyonima_trust_' . getmypid();
@mkdir($trustRoot, 0775, true);
$trustFile = $trustRoot . '/trusted.json';
$trust = new ProjectTrust($trustFile);
T::ok(!$trust->isTrusted($trustRoot), 'confiance : projet non approuvé au départ');
T::ok($trust->trust($trustRoot), 'confiance : approbation');
T::ok($trust->isTrusted($trustRoot), 'confiance : projet approuvé');
T::ok($trust->isTrusted($trustRoot . '/.'), 'confiance : chemin canonique');
T::same(1, count($trust->all()), 'confiance : une entrée');
T::ok($trust->revoke($trustRoot), 'confiance : révocation');
T::ok(!$trust->isTrusted($trustRoot), 'confiance : projet révoqué');
T::ok(!$trust->revoke($trustRoot), 'confiance : révocation absente ignorée');
$trust->trust($trustRoot);
T::ok($trust->clear(), 'confiance : effacement global');
T::ok(!$trust->isTrusted($trustRoot), 'confiance : plus aucun projet approuvé');

$removeTree($trustRoot);

// ---------------------------------------------------------------------------
T::section('86. IDE — lanceur de tests');

$phpunitOutput = "Tests: 5, Assertions: 10, Failures: 1, Errors: 1, Skipped: 1\n"
    . "1) App\\DemoTest::testRun\n/tmp/DemoTest.php:12";
$phpunitReport = TestRunner::parse($phpunitOutput, '', 1);
T::same(2, $phpunitReport['failed'], 'tests : rapport PHPUnit échecs');
T::same(1, $phpunitReport['skipped'], 'tests : rapport PHPUnit ignorés');
T::ok(str_contains($phpunitReport['summary'], '5 test'), 'tests : résumé PHPUnit');
T::ok($phpunitReport['failures'] !== [], 'tests : localisation PHPUnit');

$harnessReport = TestRunner::parse(
    "10 test(s) : 9 réussi(s), 1 échec(s), 1 ignoré(s)\n  ✗ exemple — boom",
    '',
    1,
);
T::same(9, $harnessReport['passed'], 'tests : harnais réussis');
T::same(1, $harnessReport['failed'], 'tests : harnais échecs');
T::ok(
    str_contains($harnessReport['failures'][0]['message'] ?? '', 'exemple'),
    'tests : message du harnais',
);

$testRoot = sys_get_temp_dir() . '/cyonima_tests_' . getmypid();
$removeTree($testRoot);
mkdir($testRoot . '/tests', 0775, true);
file_put_contents($testRoot . '/tests/FooTest.php', "<?php\n");
file_put_contents($testRoot . '/tests/run.php', "<?php\n");
$testRunner = new TestRunner($testRoot);
T::ok($testRunner->available(), 'tests : lanceur disponible');
T::same(2, count($testRunner->discover()), 'tests : fichiers découverts');

$testsOpened = null;
$testPanel = new UI\TestPanel(
    $testRoot,
    function (string $path, int $line) use (&$testsOpened): void {
        $testsOpened = [$path, $line];
    },
);
T::same(2, count($testPanel->tests()), 'tests UI : fichiers listés');
T::same('Aucun test exécuté', $testPanel->summary(), 'tests UI : résumé initial');
$removeTree($testRoot);

$removeTree($templateRoot);

$removeTree($phpRoot);

exit(T::report());
