#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$arguments = array_slice($argv, 1);

$migrationCommands = [
    'migrate' => 'migrate',
    'db:migrate' => 'migrate',
    'status' => 'status',
    'db:status' => 'status',
    'rollback' => 'rollback',
    'db:rollback' => 'rollback',
];

$commandName = $arguments[0] ?? null;

if ($commandName !== null && isset($migrationCommands[$commandName])) {
    require_once $root . '/autoload.php';

    exit(runMigrationCommand($migrationCommands[$commandName], array_slice($arguments, 1)));
}

if (in_array('--version', $arguments, true)) {
    require_once $root . '/autoload.php';
    echo \Cyonima\Runtime\Version::label() . "\n";
    exit(0);
}

if (in_array('--help', $arguments, true)) {
    echo <<<HELP
    Cyonima-PHP-IDE — PHP natif GTK4

    Usage : cyonima [options]
            cyonima db:status [--project=DIR] [--database=PATH] [--json]
            cyonima db:migrate [--project=DIR] [--database=PATH] [--json]
            cyonima db:rollback [--project=DIR] [--steps=N] [--json]

      --project=DIR  ouvre l'IDE sur un projet (ou cible une commande)
      --solution=DIR ouvre une solution multi-projets (.cyonima/solution.json)
      --solution-project=NOM choisit le projet de la solution
      --auto         scénario automatique (démonstration, fermeture seule)
      --version      affiche la version
      --help         affiche cette aide

    Commandes de migration (alias : migrate, status, rollback) :

      db:status      affiche les migrations appliquées et en attente
      db:migrate     applique les migrations en attente
      db:rollback    annule la dernière migration (--steps=N pour plusieurs)

    Une migration est un fichier migrations/NNN_nom.sql. Son rollback optionnel
    se place dans migrations/down/NNN_nom.sql.

    Sans option, la fenêtre de démarrage propose de créer ou d'ouvrir un projet.

    Prérequis : PHP 8.3+ (ext-ffi), GTK4, libadwaita, GtkSourceView 5, VTE.
    Variables : CYONIMA_LSP (serveur LSP), CYONIMA_XDEBUG_PORT (débogueur),
    CYONIMA_CONFIG_DIR (projets récents), CYONIMA_HOME (runtime).

    HELP;
    exit(0);
}

require_once $root . '/autoload.php';

$project = null;
$solutionPath = null;
$solutionProject = null;
for ($index = 0, $count = count($arguments); $index < $count; $index++) {
    $argument = $arguments[$index];

    if (str_starts_with($argument, '--project=')) {
        $project = substr($argument, strlen('--project='));
        continue;
    }

    if ($argument === '--project' && isset($arguments[$index + 1])) {
        $project = $arguments[++$index];
        continue;
    }

    if (str_starts_with($argument, '--solution=')) {
        $solutionPath = substr($argument, strlen('--solution='));
        continue;
    }

    if ($argument === '--solution' && isset($arguments[$index + 1])) {
        $solutionPath = $arguments[++$index];
        continue;
    }

    if (str_starts_with($argument, '--solution-project=')) {
        $solutionProject = substr($argument, strlen('--solution-project='));
        continue;
    }

    if ($argument === '--solution-project' && isset($arguments[$index + 1])) {
        $solutionProject = $arguments[++$index];
    }
}

if ($project === null && $solutionPath !== null && $solutionPath !== '') {
    $solution = \Cyonima\Runtime\Solution::open($solutionPath)
        ?? \Cyonima\Runtime\Solution::discover($solutionPath);

    if ($solution === null) {
        fwrite(STDERR, "Solution introuvable : {$solutionPath}\n");
        exit(1);
    }

    $selected = $solutionProject !== null && $solutionProject !== ''
        ? $solution->project($solutionProject)
        : $solution->defaultProject();

    if ($selected === null) {
        fwrite(STDERR, "Projet de solution introuvable : " . ($solutionProject ?? '') . "\n");
        exit(1);
    }

    if (!$selected['exists']) {
        fwrite(STDERR, "Projet de solution absent : {$selected['path']}\n");
        exit(1);
    }

    $project = str_starts_with($selected['path'], '/')
        ? $selected['path']
        : rtrim($solution->root(), '/') . '/' . $selected['path'];
    putenv('CYONIMA_SOLUTION=' . $solution->file());
}

$auto = in_array('--auto', $arguments, true);

if ($project !== null && $project !== '') {
    $path = realpath($project);
    if ($path === false || !is_dir($path)) {
        fwrite(STDERR, "Projet introuvable : {$project}\n");
        exit(1);
    }

    putenv('CYONIMA_PROJECT=' . $path);
    putenv('CYONIMA_HOME=' . $root);

    require $root . '/examples/ide.php';
    exit(0);
}

if ($auto) {
    putenv('CYONIMA_HOME=' . $root);
    require $root . '/examples/ide.php';
    exit(0);
}

\Cyonima\App\StartWindow::run($root);

/**
 * @param list<string> $arguments
 */
function runMigrationCommand(string $command, array $arguments): int
{
    $project = null;
    $database = null;
    $steps = 1;
    $json = false;
    $help = false;
    $count = count($arguments);

    for ($index = 0; $index < $count; $index++) {
        $argument = $arguments[$index];

        if ($argument === '--json') {
            $json = true;
            continue;
        }

        if ($argument === '--help' || $argument === '-h') {
            $help = true;
            continue;
        }

        if (str_starts_with($argument, '--project=')) {
            $project = substr($argument, strlen('--project='));
            continue;
        }

        if ($argument === '--project' && isset($arguments[$index + 1])) {
            $project = $arguments[++$index];
            continue;
        }

        if (str_starts_with($argument, '--database=')) {
            $database = substr($argument, strlen('--database='));
            continue;
        }

        if ($argument === '--database' && isset($arguments[$index + 1])) {
            $database = $arguments[++$index];
            continue;
        }

        if (str_starts_with($argument, '--steps=')) {
            $steps = max(1, (int) substr($argument, strlen('--steps=')));
            continue;
        }

        if ($argument === '--steps' && isset($arguments[$index + 1])) {
            $steps = max(1, (int) $arguments[++$index]);
            continue;
        }

        fwrite(STDERR, "Option inconnue : {$argument}\n");
        return 2;
    }

    if ($help) {
        echo migrationHelp($command);
        return 0;
    }

    $project ??= getcwd() ?: '.';
    $path = realpath($project);

    if ($path === false || !is_dir($path)) {
        fwrite(STDERR, "Projet introuvable : {$project}\n");
        return 1;
    }

    if (!\Cyonima\Runtime\Sqlite::available()) {
        $reason = \Cyonima\Runtime\Sqlite::loadError() ?? 'raison inconnue';
        fwrite(STDERR, "SQLite indisponible : {$reason}\n");
        return 1;
    }

    $runner = new \Cyonima\Runtime\MigrationRunner($path, $database);

    try {
        return match ($command) {
            'status' => printMigrationStatus($runner, $json),
            'migrate' => printMigrationResult($runner->migrate(), $json),
            'rollback' => printMigrationRollback($runner->rollback($steps), $json),
            default => 2,
        };
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage() . "\n");
        return 1;
    }
}

function printMigrationStatus(\Cyonima\Runtime\MigrationRunner $runner, bool $json): int
{
    $rows = $runner->status();

    if ($json) {
        echo json_encode([
            'database' => $runner->databasePath(),
            'directory' => $runner->migrationsDirectory(),
            'migrations' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";

        return 0;
    }

    echo 'Base de données : ', $runner->databasePath(), "\n";
    echo 'Migrations      : ', $runner->migrationsDirectory(), "\n\n";

    if ($rows === []) {
        echo "Aucune migration.\n";
        return 0;
    }

    echo str_pad('Version', 38), str_pad('État', 14), str_pad('Appliquée le', 22), "Rollback\n";

    foreach ($rows as $row) {
        $version = $row['version'] . (($row['missing'] ?? false) ? ' [absent]' : '');
        echo str_pad($version, 38), str_pad($row['applied'] ? 'appliquée' : 'en attente', 14),
            str_pad($row['appliedAt'] ?? '-', 22), $row['down'] ? 'oui' : 'non', "\n";
    }

    return 0;
}

/**
 * @param array{applied: list<string>, skipped: int} $result
 */
function printMigrationResult(array $result, bool $json): int
{
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
        return 0;
    }

    foreach ($result['applied'] as $version) {
        echo 'Appliquée : ', $version, "\n";
    }

    if ($result['applied'] === []) {
        echo "Aucune migration à appliquer.\n";
    } else {
        echo count($result['applied']), " migration(s) appliquée(s).\n";
    }

    if ($result['skipped'] > 0) {
        echo $result['skipped'], " déjà appliquée(s).\n";
    }

    return 0;
}

/**
 * @param array{rolledBack: list<string>} $result
 */
function printMigrationRollback(array $result, bool $json): int
{
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";
        return 0;
    }

    foreach ($result['rolledBack'] as $version) {
        echo 'Annulée : ', $version, "\n";
    }

    if ($result['rolledBack'] === []) {
        echo "Aucune migration à annuler.\n";
    } else {
        echo count($result['rolledBack']), " migration(s) annulée(s).\n";
    }

    return 0;
}

function migrationHelp(string $command): string
{
    return match ($command) {
        'status' => <<<TXT
            Usage : cyonima db:status [options]

              --project=DIR    projet à inspecter (défaut : dossier courant)
              --database=PATH  fichier SQLite (défaut : data/app.sqlite)
              --json           sortie JSON

            TXT,
        'migrate' => <<<TXT
            Usage : cyonima db:migrate [options]

              --project=DIR    projet à migrer (défaut : dossier courant)
              --database=PATH  fichier SQLite (défaut : data/app.sqlite)
              --json           sortie JSON

            TXT,
        'rollback' => <<<TXT
            Usage : cyonima db:rollback [options]

              --project=DIR    projet concerné (défaut : dossier courant)
              --database=PATH  fichier SQLite (défaut : data/app.sqlite)
              --steps=N        nombre de migrations à annuler (défaut : 1)
              --json           sortie JSON

            Le rollback lit migrations/down/<même-nom>.sql.

            TXT,
        default => '',
    };
}
