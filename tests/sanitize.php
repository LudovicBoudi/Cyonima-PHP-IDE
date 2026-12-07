<?php

declare(strict_types=1);

/**
 * Compile quelques programmes natifs avec AddressSanitizer et
 * UndefinedBehaviorSanitizer, puis les exécute.
 *
 *   php tests/sanitize.php
 *
 * À lancer hors de la suite principale : plus lent et dépendant de gcc.
 */

require_once dirname(__DIR__) . '/autoload.php';

use Cyonima\Compiler\CompilerException;
use Cyonima\Compiler\PhpCompiler;

$root = dirname(__DIR__);
$gcc = trim((string) shell_exec('command -v gcc 2>/dev/null'));

if ($gcc === '') {
    fwrite(STDERR, "gcc introuvable : sanitizers ignorés\n");
    exit(0);
}

$runtime = $root . '/runtime/native';
$work = sys_get_temp_dir() . '/cyonima-sanitize-' . getmypid();
$examples = [
    'native-hello.php',
    'native-classes.php',
    'native-closures.php',
    'native-exceptions.php',
    'native-nullable.php',
    'native-maps.php',
    'native-array-types.php',
];

if (!is_dir($work) && !mkdir($work, 0775, true) && !is_dir($work)) {
    fwrite(STDERR, "Impossible de créer {$work}\n");
    exit(1);
}

$failed = 0;

foreach ($examples as $example) {
    $source = $root . '/examples/' . $example;

    if (!is_file($source)) {
        fwrite(STDERR, "Exemple absent : {$example}\n");
        $failed++;
        continue;
    }

    try {
        $compiled = (new PhpCompiler($work))->compile($source, null, 'c');
    } catch (CompilerException $exception) {
        fwrite(STDERR, "[sanitize] {$example} : {$exception->getMessage()}\n");
        $failed++;
        continue;
    }

    $binary = $work . '/' . pathinfo($example, PATHINFO_FILENAME);
    $command = sprintf(
        '%s -std=c11 -O1 -g -fsanitize=address,undefined -fno-omit-frame-pointer '
        . '-o %s %s -I %s -lm -lpthread -ldl 2>&1',
        escapeshellarg($gcc),
        escapeshellarg($binary),
        escapeshellarg((string) $compiled['cPath']),
        escapeshellarg($runtime),
    );
    exec($command, $buildLines, $buildStatus);

    if ($buildStatus !== 0) {
        fwrite(STDERR, "[sanitize] {$example} : échec de compilation\n");
        fwrite(STDERR, implode("\n", array_slice($buildLines, -8)) . "\n");
        $failed++;
        continue;
    }

    $environment = getenv();
    $environment['ASAN_OPTIONS'] = 'detect_leaks=0:abort_on_error=1';
    $environment['UBSAN_OPTIONS'] = 'halt_on_error=1:print_stacktrace=1';

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open([$binary], $descriptors, $pipes, $work, $environment);

    if (!is_resource($process)) {
        fwrite(STDERR, "[sanitize] {$example} : exécution impossible\n");
        $failed++;
        continue;
    }

    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    if ($status !== 0) {
        fwrite(STDERR, "[sanitize] {$example} : code {$status}\n");
        fwrite(STDERR, substr($stdout . $stderr, -2000) . "\n");
        $failed++;
        continue;
    }

    echo "[sanitize] ok {$example}\n";
}

// Nettoyage récursif.
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST,
);

foreach ($iterator as $entry) {
    if ($entry->isDir()) {
        @rmdir($entry->getPathname());
    } else {
        @unlink($entry->getPathname());
    }
}

@rmdir($work);

exit($failed === 0 ? 0 : 1);
