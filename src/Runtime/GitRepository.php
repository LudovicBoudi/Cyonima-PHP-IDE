<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

/**
 * Accès Git local, sans dépendance externe.
 *
 * Les commandes sont lancées avec un tableau d'arguments (pas de shell), le
 * dépôt comme répertoire courant et `GIT_TERMINAL_PROMPT=0` pour éviter toute
 * invite interactive.
 */
final class GitRepository
{
    private static ?bool $available = null;

    private function __construct(private readonly string $root)
    {
    }

    public static function available(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }

        $paths = explode(PATH_SEPARATOR, getenv('PATH') ?: '');

        foreach ($paths as $directory) {
            if ($directory !== '' && is_file($directory . '/git') && is_executable($directory . '/git')) {
                return self::$available = true;
            }
        }

        return self::$available = false;
    }

    public static function discover(string $path): ?self
    {
        if (!self::available() || !is_dir($path)) {
            return null;
        }

        $result = self::execIn($path, ['rev-parse', '--show-toplevel']);

        if ($result['exit'] !== 0) {
            return null;
        }

        $root = trim($result['stdout']);

        return $root === '' ? null : new self($root);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function branch(): string
    {
        $result = $this->git(['rev-parse', '--abbrev-ref', 'HEAD']);
        $branch = trim($result['stdout']);

        if ($result['exit'] !== 0 || $branch === 'HEAD' || $branch === '') {
            $result = $this->git(['symbolic-ref', '--short', 'HEAD']);
            $branch = trim($result['stdout']);
        }

        return $branch === '' ? '—' : $branch;
    }

    /** @return list<string> branches locales */
    public function branches(): array
    {
        $result = $this->git(['for-each-ref', '--format=%(refname:short)', 'refs/heads']);

        if ($result['exit'] !== 0) {
            return [];
        }

        $lines = preg_split('/\R/', trim($result['stdout'])) ?: [];

        return array_values(array_filter(
            array_map('trim', $lines),
            static fn (string $branch): bool => $branch !== '',
        ));
    }

    /** @return array{ok: bool, output: string} */
    public function createBranch(string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            return ['ok' => false, 'output' => 'Nom de branche vide'];
        }

        return $this->result(['checkout', '-b', $name]);
    }

    /** @return array{ok: bool, output: string} */
    public function switchBranch(string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            return ['ok' => false, 'output' => 'Nom de branche vide'];
        }

        if (!in_array($name, $this->branches(), true)) {
            return ['ok' => false, 'output' => 'Branche inconnue : ' . $name];
        }

        return $this->result(['checkout', $name]);
    }

    /** @return array{ok: bool, output: string} */
    public function merge(string $branch): array
    {
        $branch = trim($branch);

        if ($branch === '') {
            return ['ok' => false, 'output' => 'Nom de branche vide'];
        }

        if (!in_array($branch, $this->branches(), true)) {
            return ['ok' => false, 'output' => 'Branche inconnue : ' . $branch];
        }

        return $this->result(['merge', '--no-edit', $branch]);
    }

    public function mergeInProgress(): bool
    {
        $result = $this->git(['rev-parse', '--git-path', 'MERGE_HEAD']);

        if ($result['exit'] !== 0) {
            return false;
        }

        $path = trim($result['stdout']);

        if ($path === '') {
            return false;
        }

        if (!str_starts_with($path, '/')) {
            $path = $this->root . '/' . $path;
        }

        clearstatcache(true, $path);

        return is_file($path);
    }

    /** @return list<array{path: string, index: string, worktree: string, staged: bool, conflict: bool}> */
    public function conflicts(): array
    {
        return array_values(array_filter(
            $this->status(),
            static fn (array $entry): bool => $entry['conflict'],
        ));
    }

    public function resolve(string $path): bool
    {
        return $this->git(['add', '-A', '--', $path])['exit'] === 0;
    }

    /**
     * Résout un conflit en gardant la version locale (`ours`) ou distante
     * (`theirs`), puis indexe le fichier.
     */
    public function resolveWith(string $path, string $choice): bool
    {
        if ($choice !== 'ours' && $choice !== 'theirs') {
            return false;
        }

        if ($this->git(['checkout', '--' . $choice, '--', $path])['exit'] !== 0) {
            return false;
        }

        return $this->resolve($path);
    }

    /** @return list<string> */
    public function remotes(): array
    {
        $result = $this->git(['remote']);

        if ($result['exit'] !== 0) {
            return [];
        }

        return array_values(array_filter(array_map(
            'trim',
            preg_split('/\r\n|\r|\n/', $result['stdout']) ?: [],
        )));
    }

    public function remoteUrl(string $remote = 'origin'): ?string
    {
        $result = $this->git(['remote', 'get-url', $remote]);

        if ($result['exit'] !== 0) {
            return null;
        }

        $url = trim($result['stdout']);

        return $url === '' ? null : $url;
    }

    /** @return array{ok: bool, output: string} */
    public function addRemote(string $name, string $url): array
    {
        $name = trim($name);
        $url = trim($url);

        if ($name === '' || $url === '') {
            return ['ok' => false, 'output' => 'Nom ou URL de distant vide'];
        }

        return $this->result(['remote', 'add', $name, $url]);
    }

    /** @return array{ok: bool, output: string} */
    public function setRemoteUrl(string $name, string $url): array
    {
        $name = trim($name);
        $url = trim($url);

        if ($name === '' || $url === '') {
            return ['ok' => false, 'output' => 'Nom ou URL de distant vide'];
        }

        return $this->result(['remote', 'set-url', $name, $url]);
    }

    public function upstream(): ?string
    {
        $result = $this->git([
            'rev-parse',
            '--abbrev-ref',
            '--symbolic-full-name',
            '@{upstream}',
        ]);

        if ($result['exit'] !== 0) {
            return null;
        }

        $upstream = trim($result['stdout']);

        return $upstream === '' ? null : $upstream;
    }

    /** @return array{ahead: int, behind: int} */
    public function aheadBehind(): array
    {
        if ($this->upstream() === null) {
            return ['ahead' => 0, 'behind' => 0];
        }

        $result = $this->git([
            'rev-list',
            '--left-right',
            '--count',
            'HEAD...@{upstream}',
        ]);

        if ($result['exit'] !== 0) {
            return ['ahead' => 0, 'behind' => 0];
        }

        $parts = preg_split('/\s+/', trim($result['stdout'])) ?: [];

        return [
            'ahead' => (int) ($parts[0] ?? 0),
            'behind' => (int) ($parts[1] ?? 0),
        ];
    }

    /** @return array{ok: bool, output: string} */
    public function fetch(?string $remote = null): array
    {
        $arguments = ['fetch', '--prune'];

        if ($remote !== null && trim($remote) !== '') {
            $arguments[] = trim($remote);
        }

        return $this->result($arguments);
    }

    /** @return array{ok: bool, output: string} */
    public function pull(?string $remote = null, ?string $branch = null): array
    {
        $arguments = ['pull', '--no-edit'];

        if ($remote !== null && trim($remote) !== '') {
            $arguments[] = trim($remote);
        }

        if ($branch !== null && trim($branch) !== '') {
            $arguments[] = trim($branch);
        }

        return $this->result($arguments);
    }

    /** @return array{ok: bool, output: string} */
    public function push(
        ?string $remote = null,
        ?string $branch = null,
        bool $setUpstream = false,
    ): array {
        $arguments = ['push'];

        if ($setUpstream) {
            $arguments[] = '--set-upstream';
        }

        if ($remote !== null && trim($remote) !== '') {
            $arguments[] = trim($remote);
        }

        if ($branch !== null && trim($branch) !== '') {
            $arguments[] = trim($branch);
        }

        return $this->result($arguments);
    }

    /** @return array{ok: bool, output: string} */
    public function abortMerge(): array
    {
        return $this->result(['merge', '--abort']);
    }

    public static function isConflictState(string $index, string $worktree): bool
    {
        return $index === 'U'
            || $worktree === 'U'
            || ($index === 'A' && $worktree === 'A')
            || ($index === 'D' && $worktree === 'D');
    }

    /** @return array{ok: bool, output: string} */
    private function result(array $arguments): array
    {
        $result = $this->git($arguments);
        $output = trim($result['stdout'] . "\n" . $result['stderr']);

        return ['ok' => $result['exit'] === 0, 'output' => $output];
    }

    /**
     * @return list<array{path: string, index: string, worktree: string, staged: bool, conflict: bool}>
     */
    public function status(): array
    {
        $result = $this->git(['status', '--porcelain=v1', '-z', '--untracked-files=all']);

        if ($result['exit'] !== 0) {
            return [];
        }

        $tokens = explode("\0", $result['stdout']);
        $entries = [];
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            $line = $tokens[$index];

            if (strlen($line) < 4) {
                continue;
            }

            $state = $line[0];
            $worktree = $line[1];
            $path = substr($line, 3);

            if ($state === 'R' || $state === 'C' || $worktree === 'R' || $worktree === 'C') {
                $index++;
            }

            $entries[] = [
                'path' => $path,
                'index' => $state,
                'worktree' => $worktree,
                'staged' => $state !== ' ' && $state !== '?',
                'conflict' => self::isConflictState($state, $worktree),
            ];
        }

        return $entries;
    }

    public function diff(?string $path = null, bool $staged = false): string
    {
        $arguments = ['diff', '--no-color'];

        if ($staged) {
            $arguments[] = '--cached';
        }

        if ($path !== null && $path !== '') {
            $arguments[] = '--';
            $arguments[] = $path;
        }

        return $this->git($arguments)['stdout'];
    }

    public function stagedDiff(): string
    {
        return $this->diff(null, true);
    }

    /** Diff d'un fichier : indexé puis non indexé, contenu complet si non suivi. */
    public function fileDiff(string $path): string
    {
        $parts = [];

        $staged = $this->diff($path, true);
        if (trim($staged) !== '') {
            $parts[] = $staged;
        }

        $unstaged = $this->diff($path);
        if (trim($unstaged) !== '') {
            $parts[] = $unstaged;
        }

        if ($parts === [] && $this->isUntracked($path)) {
            $result = $this->git([
                'diff',
                '--no-color',
                '--no-index',
                '--',
                '/dev/null',
                $this->root . '/' . $path,
            ]);

            if (trim($result['stdout']) !== '') {
                $parts[] = $result['stdout'];
            }
        }

        return implode("\n", $parts);
    }

    /**
     * Découpe un diff de fichier en hunks indexables.
     *
     * @return array{
     *     header: list<string>,
     *     hunks: list<array{header: string, lines: list<string>}>
     * }
     */
    public function diffHunks(string $path, bool $staged = false): array
    {
        $diff = $this->diff($path, $staged);
        $empty = ['header' => [], 'hunks' => []];

        if (trim($diff) === '') {
            return $empty;
        }

        $lines = preg_split('/\r\n|\r|\n/', $diff) ?: [];
        $header = [];
        $hunks = [];
        $current = null;

        foreach ($lines as $line) {
            if ($current === null
                && (str_starts_with($line, 'diff --git ')
                    || str_starts_with($line, 'index ')
                    || str_starts_with($line, '--- ')
                    || str_starts_with($line, '+++ '))) {
                $header[] = $line;
                continue;
            }

            if (str_starts_with($line, '@@')) {
                if ($current !== null) {
                    $hunks[] = $current;
                }

                $current = ['header' => $line, 'lines' => [$line]];
                continue;
            }

            if ($current !== null) {
                $current['lines'][] = $line;
            }
        }

        if ($current !== null) {
            $hunks[] = $current;
        }

        return ['header' => $header, 'hunks' => $hunks];
    }

    public function stageHunk(string $path, int $index): bool
    {
        $data = $this->diffHunks($path);
        $hunk = $data['hunks'][$index] ?? null;

        if ($hunk === null || $data['header'] === []) {
            return false;
        }

        $patch = implode("\n", $data['header'])
            . "\n" . implode("\n", $hunk['lines']) . "\n";

        return $this->applyPatch($patch, false);
    }

    public function unstageHunk(string $path, int $index): bool
    {
        $data = $this->diffHunks($path, true);
        $hunk = $data['hunks'][$index] ?? null;

        if ($hunk === null || $data['header'] === []) {
            return false;
        }

        $patch = implode("\n", $data['header'])
            . "\n" . implode("\n", $hunk['lines']) . "\n";

        return $this->applyPatch($patch, true);
    }

    private function applyPatch(string $patch, bool $reverse): bool
    {
        $temporary = tempnam(sys_get_temp_dir(), 'cyonima-hunk-');

        if ($temporary === false || file_put_contents($temporary, $patch) === false) {
            return false;
        }

        $arguments = ['apply', '--cached', '--whitespace=nowarn'];

        if ($reverse) {
            $arguments[] = '--reverse';
        }

        $arguments[] = $temporary;
        $result = $this->git($arguments);
        @unlink($temporary);

        return $result['exit'] === 0;
    }

    /**
     * @return list<array{
     *     line: int,
     *     commit: string,
     *     short: string,
     *     author: string,
     *     date: string,
     *     summary: string,
     *     text: string
     * }>
     */
    public function blame(string $path): array
    {
        $result = $this->git(['blame', '--line-porcelain', '--', $path]);

        if ($result['exit'] !== 0) {
            return [];
        }

        $lines = preg_split('/\r\n|\r|\n/', $result['stdout']) ?: [];
        $entries = [];
        $current = null;

        foreach ($lines as $line) {
            if (preg_match('/^([0-9a-f]{40}) \d+ (\d+)/', $line, $match) === 1) {
                $current = [
                    'line' => (int) $match[2],
                    'commit' => $match[1],
                    'author' => '',
                    'date' => '',
                    'summary' => '',
                    'text' => '',
                ];
                continue;
            }

            if ($current === null) {
                continue;
            }

            if (str_starts_with($line, 'author ')) {
                $current['author'] = substr($line, 7);
            } elseif (str_starts_with($line, 'author-time ')) {
                $timestamp = (int) substr($line, 12);
                $current['date'] = date('Y-m-d', $timestamp);
            } elseif (str_starts_with($line, 'summary ')) {
                $current['summary'] = substr($line, 8);
            } elseif (str_starts_with($line, "\t")) {
                $current['text'] = substr($line, 1);
                $current['short'] = substr($current['commit'], 0, 8);
                $entries[] = $current;
                $current = null;
            }
        }

        usort(
            $entries,
            static fn (array $left, array $right): int => $left['line'] <=> $right['line'],
        );

        return $entries;
    }

    public function blameText(string $path): string
    {
        $lines = [];

        foreach ($this->blame($path) as $entry) {
            $lines[] = sprintf(
                '%s  %-18s %s %4d  %s',
                $entry['short'],
                $entry['author'] === '' ? '—' : $entry['author'],
                $entry['date'] === '' ? '—' : $entry['date'],
                $entry['line'],
                $entry['text'],
            );
        }

        return implode("\n", $lines);
    }

    private function isUntracked(string $path): bool
    {
        foreach ($this->status() as $entry) {
            if ($entry['path'] === $path) {
                return $entry['index'] === '?';
            }
        }

        return false;
    }

    /** @param list<string> $paths */
    public function stage(array $paths): bool
    {
        if ($paths === []) {
            return false;
        }

        return $this->git(array_merge(['add', '--'], $paths))['exit'] === 0;
    }

    public function stageAll(): bool
    {
        return $this->git(['add', '-A'])['exit'] === 0;
    }

    /** @param list<string> $paths */
    public function unstage(array $paths): bool
    {
        if ($paths === []) {
            return false;
        }

        return $this->git(array_merge(['reset', '--'], $paths))['exit'] === 0;
    }

    /** @return array{ok: bool, output: string} */
    public function commit(string $message): array
    {
        $message = trim($message);

        if ($message === '') {
            return ['ok' => false, 'output' => 'Message de commit vide'];
        }

        $result = $this->git(['commit', '-m', $message]);
        $output = trim($result['stdout'] . "\n" . $result['stderr']);

        return ['ok' => $result['exit'] === 0, 'output' => $output];
    }

    /** @param list<string> $arguments @return array{exit: int, stdout: string, stderr: string} */
    private function git(array $arguments): array
    {
        return self::execIn($this->root, $arguments);
    }

    /** @param list<string> $arguments @return array{exit: int, stdout: string, stderr: string} */
    private static function execIn(string $cwd, array $arguments): array
    {
        if (!self::available()) {
            return ['exit' => 1, 'stdout' => '', 'stderr' => 'Git indisponible'];
        }

        $command = array_merge(['git', '-c', 'core.quotepath=false', '-C', $cwd], $arguments);
        $descriptors = [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }
        $environment['GIT_TERMINAL_PROMPT'] = '0';

        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes, $cwd, $environment);

        if (!is_resource($process)) {
            return ['exit' => 1, 'stdout' => '', 'stderr' => 'Git indisponible'];
        }

        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [
            'exit' => proc_close($process),
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }
}
