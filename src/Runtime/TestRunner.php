<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Lanceur de tests PHPUnit ou du harnais `tests/run.php` du projet.
 */
final class TestRunner
{
    private string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim(realpath($root) ?: $root, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function available(): bool
    {
        return $this->command() !== null;
    }

    /** @return null|list<string> */
    public function command(?string $path = null): ?array
    {
        $phpunit = $this->root . '/vendor/bin/phpunit';

        if (is_file($phpunit)) {
            $command = [PHP_BINARY, $phpunit];
            $configuration = $this->configuration();

            if ($configuration !== null) {
                $command[] = '--configuration';
                $command[] = $configuration;
            }

            if ($path !== null && $path !== '') {
                $command[] = $path;
            }

            return $command;
        }

        $harness = $this->root . '/tests/run.php';

        if (is_file($harness)) {
            return [PHP_BINARY, '-d', 'ffi.enable=true', $harness];
        }

        return null;
    }

    private function configuration(): ?string
    {
        foreach (['phpunit.xml', 'phpunit.xml.dist'] as $name) {
            $path = $this->root . '/' . $name;

            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /** @return list<string> chemins relatifs des fichiers de test */
    public function discover(): array
    {
        $tests = [];

        foreach (ProjectSearch::files($this->root) as $path) {
            $relative = str_starts_with($path, $this->root . '/')
                ? substr($path, strlen($this->root) + 1)
                : $path;
            $base = basename($relative);

            if ($base === 'run.php' && str_starts_with($relative, 'tests/')) {
                $tests[] = $relative;
                continue;
            }

            if (str_ends_with($base, 'Test.php')) {
                $tests[] = $relative;
            }
        }

        sort($tests);

        return array_values(array_unique($tests));
    }

    /**
     * @param callable(array{
     *     passed: int,
     *     failed: int,
     *     skipped: int,
     *     summary: string,
     *     failures: list<array{file: string, line: int, message: string}>,
     *     output: string
     * }): void $onComplete
     */
    public function run(?string $path, callable $onComplete): ?Process
    {
        $command = $this->command($path);

        if ($command === null) {
            return null;
        }

        $process = Process::start($command, null, null, $this->root);
        $process->onComplete(function (Process $process) use ($onComplete): void {
            $result = $process->result();
            $onComplete(self::parse(
                $result->stdout,
                $result->stderr,
                $result->exitCode,
            ));
        });

        return $process;
    }

    /**
     * @return array{
     *     passed: int,
     *     failed: int,
     *     skipped: int,
     *     summary: string,
     *     failures: list<array{file: string, line: int, message: string}>,
     *     output: string
     * }
     */
    public static function parse(string $stdout, string $stderr, int $exitCode): array
    {
        $output = trim($stdout . "\n" . $stderr);
        $passed = 0;
        $failed = 0;
        $skipped = 0;
        $summary = '';

        if (preg_match(
            '/Tests:\s*(\d+).*?Failures:\s*(\d+).*?Errors:\s*(\d+).*?Skipped:\s*(\d+)/s',
            $output,
            $match,
        ) === 1) {
            $total = (int) $match[1];
            $failures = (int) $match[2];
            $errors = (int) $match[3];
            $skipped = (int) $match[4];
            $failed = $failures + $errors;
            $passed = max(0, $total - $failed - $skipped);
            $summary = sprintf(
                '%d test(s) · %d réussi(s) · %d échec(s) · %d ignoré(s)',
                $total,
                $passed,
                $failed,
                $skipped,
            );
        } elseif (preg_match(
            '/(\d+) test\(s\) : (\d+) réussi\(s\), (\d+) échec\(s\), (\d+) ignoré\(s\)/',
            $output,
            $match,
        ) === 1) {
            $total = (int) $match[1];
            $passed = (int) $match[2];
            $failed = (int) $match[3];
            $skipped = (int) $match[4];
            $summary = sprintf(
                '%d test(s) · %d réussi(s) · %d échec(s) · %d ignoré(s)',
                $total,
                $passed,
                $failed,
                $skipped,
            );
        } else {
            $summary = $exitCode === 0 ? 'Tests réussis' : 'Tests en échec (code ' . $exitCode . ')';
        }

        $failures = [];

        if (preg_match_all('/([A-Za-z0-9_\.\/-]+\.php):(\d+)/', $output, $locations) > 0) {
            foreach ($locations[1] as $index => $file) {
                $failure = [
                    'file' => $file,
                    'line' => (int) ($locations[2][$index] ?? 1),
                    'message' => 'Échec de test',
                ];
                $key = $failure['file'] . ':' . $failure['line'];

                if (!isset($failures[$key])) {
                    $failures[$key] = $failure;
                }
            }
        }

        if (preg_match_all('/✗\s+(.+?)(?:\s+—\s+(.*))?$/m', $output, $marks) > 0) {
            foreach ($marks[1] as $index => $message) {
                $failures[] = [
                    'file' => '',
                    'line' => 0,
                    'message' => trim($message . (isset($marks[2][$index]) ? ' — ' . $marks[2][$index] : '')),
                ];
            }
        }

        return [
            'passed' => $passed,
            'failed' => $failed,
            'skipped' => $skipped,
            'summary' => $summary,
            'failures' => array_values($failures),
            'output' => $output,
        ];
    }
}
