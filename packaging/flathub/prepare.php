<?php

declare(strict_types=1);

/**
 * Prépare un manifeste Flatpak pour une soumission Flathub.
 *
 * Le manifeste de développement référence le dépôt local (`type: dir`).
 * Flathub exige une source distante reproductible (tag ou commit).
 *
 *   php packaging/flathub/prepare.php --tag v0.10.0
 *   php packaging/flathub/prepare.php --commit <sha> --output /tmp/app.json
 */

$root = dirname(__DIR__, 2);
$basePath = $root . '/packaging/flatpak/com.cyonima.Ide.json';
$output = $root . '/packaging/flathub/com.cyonima.Ide.json';
$tag = null;
$commit = null;

foreach (array_slice($argv, 1) as $index => $argument) {
    if ($argument === '--tag') {
        $tag = $argv[$index + 2] ?? null;
    } elseif ($argument === '--commit') {
        $commit = $argv[$index + 2] ?? null;
    } elseif ($argument === '--output') {
        $output = $argv[$index + 2] ?? $output;
    }
}

if (($tag === null) === ($commit === null)) {
    fwrite(STDERR, "Usage : prepare.php --tag v0.10.0 | --commit <sha> [--output FILE]\n");
    exit(1);
}

if ($tag !== null && preg_match('/^v?[0-9A-Za-z._-]+$/', $tag) !== 1) {
    fwrite(STDERR, "Tag invalide : {$tag}\n");
    exit(1);
}

if ($commit !== null && preg_match('/^[0-9a-f]{7,40}$/i', $commit) !== 1) {
    fwrite(STDERR, "Commit invalide : {$commit}\n");
    exit(1);
}

$json = file_get_contents($basePath);
$manifest = is_string($json) ? json_decode($json, true) : null;

if (!is_array($manifest)) {
    fwrite(STDERR, "Manifeste source illisible : {$basePath}\n");
    exit(1);
}

$manifest['finish-args'] = array_values(array_map(
    static fn (string $argument): string => $argument === '--filesystem=host'
        ? '--filesystem=home'
        : $argument,
    (array) ($manifest['finish-args'] ?? []),
));

$gitSource = [
    'type' => 'git',
    'url' => 'https://github.com/LudovicBoudi/Cyonima-PHP-IDE.git',
];

if ($tag !== null) {
    $gitSource['tag'] = $tag;
} else {
    $gitSource['commit'] = $commit;
}

foreach ($manifest['modules'] ?? [] as $moduleIndex => $module) {
    if (($module['name'] ?? '') !== 'cyonima') {
        continue;
    }

    $sources = [];

    foreach ((array) ($module['sources'] ?? []) as $source) {
        if (($source['type'] ?? '') === 'dir') {
            $sources[] = $gitSource;
            continue;
        }

        $sources[] = $source;
    }

    $manifest['modules'][$moduleIndex]['sources'] = $sources;
}

$encoded = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
);

if ($encoded === false) {
    fwrite(STDERR, "Encodage JSON impossible\n");
    exit(1);
}

$directory = dirname($output);

if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    fwrite(STDERR, "Dossier impossible à créer : {$directory}\n");
    exit(1);
}

if (file_put_contents($output, $encoded . "\n") === false) {
    fwrite(STDERR, "Écriture impossible : {$output}\n");
    exit(1);
}

echo "Manifeste Flathub : {$output}\n";
echo 'Source : ' . ($tag !== null ? 'tag ' . $tag : 'commit ' . $commit) . "\n";
