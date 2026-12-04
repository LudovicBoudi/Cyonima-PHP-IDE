<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use RuntimeException;
use Throwable;

/**
 * Runner de migrations côté IDE (PHP + FFI SQLite).
 *
 * Convention :
 *  - `migrations/NNN_nom.sql`       : migration montante ;
 *  - `migrations/down/NNN_nom.sql`  : rollback optionnel, même nom de fichier.
 *
 * Le nom du fichier sert de version et reste compatible avec
 * `Cyonima\Database\Database::migrateDirectory()` du runtime compilé.
 */
final class MigrationRunner
{
    public const TABLE = 'cyonima_migrations';

    public function __construct(
        private readonly string $projectRoot,
        private readonly ?string $database = null,
    ) {
    }

    public function projectRoot(): string
    {
        return $this->projectRoot;
    }

    public function migrationsDirectory(): string
    {
        return rtrim($this->projectRoot, '/') . '/migrations';
    }

    public function downDirectory(): string
    {
        return $this->migrationsDirectory() . '/down';
    }

    public function databasePath(): string
    {
        $database = $this->database;

        if ($database !== null && $database !== '') {
            if (str_starts_with($database, '/')) {
                return $database;
            }

            return rtrim($this->projectRoot, '/') . '/' . $database;
        }

        $override = getenv('CYONIMA_DATA_DIR');

        if (is_string($override) && $override !== '') {
            return rtrim($override, '/') . '/app.sqlite';
        }

        return rtrim($this->projectRoot, '/') . '/data/app.sqlite';
    }

    /**
     * @return list<array{
     *     version: string,
     *     applied: bool,
     *     appliedAt: null|string,
     *     down: bool,
     *     missing: bool
     * }>
     */
    public function status(): array
    {
        $database = $this->connect();
        $this->ensureTable($database);
        $applied = [];

        foreach ($database->query(
            'SELECT version, applied_at FROM ' . self::TABLE . ' ORDER BY rowid ASC',
        ) as $row) {
            $applied[(string) ($row['version'] ?? '')] = $row['applied_at'] ?? null;
        }

        $rows = [];
        $seen = [];

        foreach ($this->migrationFiles() as $path) {
            $version = basename($path);
            $seen[$version] = true;
            $rows[] = [
                'version' => $version,
                'applied' => array_key_exists($version, $applied),
                'appliedAt' => $applied[$version] ?? null,
                'down' => is_file($this->downDirectory() . '/' . $version),
                'missing' => false,
            ];
        }

        foreach ($applied as $version => $appliedAt) {
            if (isset($seen[$version])) {
                continue;
            }

            $rows[] = [
                'version' => $version,
                'applied' => true,
                'appliedAt' => $appliedAt,
                'down' => is_file($this->downDirectory() . '/' . $version),
                'missing' => true,
            ];
        }

        return $rows;
    }

    /**
     * @return array{applied: list<string>, skipped: int}
     */
    public function migrate(): array
    {
        $database = $this->connect();
        $this->ensureTable($database);
        $known = $this->appliedVersions($database);
        $applied = [];
        $skipped = 0;

        foreach ($this->migrationFiles() as $path) {
            $version = basename($path);

            if (isset($known[$version])) {
                $skipped++;
                continue;
            }

            $sql = (string) file_get_contents($path);
            $this->transaction($database, function () use ($database, $version, $sql): void {
                if (trim($sql) !== '') {
                    $database->exec($sql);
                }

                $database->exec(
                    'INSERT INTO ' . self::TABLE . ' (version) VALUES ('
                    . $database->quote($version) . ')',
                );
            }, 'migration ' . $version);

            $applied[] = $version;
        }

        return ['applied' => $applied, 'skipped' => $skipped];
    }

    /**
     * @return array{rolledBack: list<string>}
     */
    public function rollback(int $steps = 1): array
    {
        if ($steps < 1) {
            throw new RuntimeException('le nombre de rollbacks doit être positif');
        }

        $database = $this->connect();
        $this->ensureTable($database);
        $rows = $database->query(
            'SELECT version FROM ' . self::TABLE . ' ORDER BY rowid DESC LIMIT ' . $steps,
        );

        if ($rows === []) {
            return ['rolledBack' => []];
        }

        $rolledBack = [];

        foreach ($rows as $row) {
            $version = (string) ($row['version'] ?? '');
            $down = $this->downDirectory() . '/' . $version;

            if (!is_file($down)) {
                throw new RuntimeException(
                    'pas de rollback pour ' . $version
                    . ' (fichier migrations/down/' . $version . ' absent)',
                );
            }

            $sql = (string) file_get_contents($down);
            $this->transaction($database, function () use ($database, $version, $sql): void {
                if (trim($sql) !== '') {
                    $database->exec($sql);
                }

                $database->exec(
                    'DELETE FROM ' . self::TABLE . ' WHERE version = '
                    . $database->quote($version),
                );
            }, 'rollback ' . $version);

            $rolledBack[] = $version;
        }

        return ['rolledBack' => $rolledBack];
    }

    /** @return list<string> */
    public function migrationFiles(): array
    {
        $directory = $this->migrationsDirectory();

        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $entries = scandir($directory);

        if ($entries === false) {
            return [];
        }

        foreach ($entries as $entry) {
            $path = $directory . '/' . $entry;

            if ($entry === '.' || $entry === '..' || !is_file($path)) {
                continue;
            }

            if (!str_ends_with($entry, '.sql')) {
                continue;
            }

            $files[] = $path;
        }

        sort($files, SORT_STRING);

        return $files;
    }

    private function connect(): Sqlite
    {
        $path = $this->databasePath();
        $directory = dirname($path);

        if (!is_dir($directory)
            && !mkdir($directory, 0775, true)
            && !is_dir($directory)) {
            throw new RuntimeException('impossible de créer le dossier : ' . $directory);
        }

        $database = new Sqlite($path);

        try {
            $database->exec('PRAGMA foreign_keys = ON');
            $database->exec('PRAGMA journal_mode = WAL');
            $database->exec('PRAGMA busy_timeout = 5000');
        } catch (Throwable $error) {
            $database->close();
            throw $error;
        }

        return $database;
    }

    private function ensureTable(Sqlite $database): void
    {
        $database->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' ('
            . 'version TEXT PRIMARY KEY, '
            . 'applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
        );
    }

    /** @return array<string, true> */
    private function appliedVersions(Sqlite $database): array
    {
        $known = [];

        foreach ($database->query('SELECT version FROM ' . self::TABLE) as $row) {
            $version = (string) ($row['version'] ?? '');

            if ($version !== '') {
                $known[$version] = true;
            }
        }

        return $known;
    }

    /** @param callable(): void $operation */
    private function transaction(Sqlite $database, callable $operation, string $label): void
    {
        $database->exec('BEGIN');

        try {
            $operation();
            $database->exec('COMMIT');
        } catch (Throwable $error) {
            try {
                $database->exec('ROLLBACK');
            } catch (Throwable) {
                // la transaction est peut-être déjà terminée.
            }

            throw new RuntimeException($label . ' : ' . $error->getMessage(), 0, $error);
        }
    }
}
