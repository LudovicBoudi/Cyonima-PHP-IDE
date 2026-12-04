<?php

declare(strict_types=1);

namespace Cyonima\Runtime;

use FFI;
use FFI\CData;
use RuntimeException;
use Throwable;

/**
 * Pont FFI minimal vers SQLite pour l’IDE.
 *
 * Le PHP local n’embarque pas toujours `pdo_sqlite` ; FFI permet d’utiliser
 * `libsqlite3.so.0` déjà présente sur les systèmes GTK. Le sous-ensemble
 * exposé couvre l’exécution de scripts et la lecture de lignes.
 */
final class Sqlite
{
    private const CDEF = <<<'C'
        typedef struct sqlite3 sqlite3;
        typedef struct sqlite3_stmt sqlite3_stmt;

        int sqlite3_open_v2(const char *filename, sqlite3 **ppDb, int flags, const char *zVfs);
        int sqlite3_close(sqlite3 *db);
        int sqlite3_exec(sqlite3 *db, const char *sql, void *callback, void *arg, char **errmsg);
        const char *sqlite3_errmsg(sqlite3 *db);
        int sqlite3_busy_timeout(sqlite3 *db, int ms);
        int sqlite3_prepare_v2(
            sqlite3 *db,
            const char *zSql,
            int nByte,
            sqlite3_stmt **ppStmt,
            const char **pzTail
        );
        int sqlite3_step(sqlite3_stmt *pStmt);
        int sqlite3_column_count(sqlite3_stmt *pStmt);
        const char *sqlite3_column_name(sqlite3_stmt *pStmt, int i);
        const unsigned char *sqlite3_column_text(sqlite3_stmt *pStmt, int i);
        int sqlite3_finalize(sqlite3_stmt *pStmt);
        C;

    private const OPEN_READWRITE = 0x00000002;
    private const OPEN_CREATE = 0x00000004;
    private const ROW = 100;
    private const DONE = 101;

    private static ?FFI $ffi = null;
    private static ?string $loadError = null;

    private CData $handle;

    private bool $closed = false;

    public function __construct(string $path)
    {
        $ffi = self::ffi();
        $this->handle = $ffi->new('sqlite3*');

        $status = $ffi->sqlite3_open_v2(
            $path,
            FFI::addr($this->handle),
            self::OPEN_READWRITE | self::OPEN_CREATE,
            null,
        );

        if ($status !== 0) {
            $message = $this->errorMessage();

            try {
                $ffi->sqlite3_close($this->handle);
            } catch (Throwable) {
                // handle incomplet : rien à libérer de fiable.
            }

            throw new RuntimeException(
                'ouverture SQLite impossible : ' . $path
                . ($message !== '' ? ' (' . $message . ')' : ''),
            );
        }

        $ffi->sqlite3_busy_timeout($this->handle, 5000);
    }

    public function __destruct()
    {
        $this->close();
    }

    public static function available(): bool
    {
        try {
            self::ffi();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function loadError(): ?string
    {
        if (self::$ffi === null) {
            try {
                self::ffi();
            } catch (Throwable $error) {
                self::$loadError = $error->getMessage();
            }
        }

        return self::$loadError;
    }

    public function exec(string $sql): void
    {
        $ffi = self::ffi();
        $status = $ffi->sqlite3_exec($this->handle, $sql, null, null, null);

        if ($status !== 0) {
            throw new RuntimeException('SQLite : ' . $this->errorMessage());
        }
    }

    /** @return list<array<string, null|string>> */
    public function query(string $sql): array
    {
        $ffi = self::ffi();
        $statement = $ffi->new('sqlite3_stmt*');
        $status = $ffi->sqlite3_prepare_v2(
            $this->handle,
            $sql,
            -1,
            FFI::addr($statement),
            null,
        );

        if ($status !== 0) {
            throw new RuntimeException('SQLite : ' . $this->errorMessage());
        }

        $rows = [];

        try {
            while (($step = $ffi->sqlite3_step($statement)) === self::ROW) {
                $count = $ffi->sqlite3_column_count($statement);
                $row = [];

                for ($index = 0; $index < $count; $index++) {
                    $name = (string) $ffi->sqlite3_column_name($statement, $index);
                    $value = $ffi->sqlite3_column_text($statement, $index);
                    $row[$name] = $value === null
                        ? null
                        : FFI::string($ffi->cast('char*', $value));
                }

                $rows[] = $row;
            }

            if ($step !== self::DONE) {
                throw new RuntimeException('SQLite : ' . $this->errorMessage());
            }
        } finally {
            $ffi->sqlite3_finalize($statement);
        }

        return $rows;
    }

    public function queryInt(string $sql): int
    {
        $rows = $this->query($sql);

        if ($rows === []) {
            return 0;
        }

        $first = $rows[0];

        return (int) ($first === [] ? 0 : reset($first));
    }

    /** Échappe une chaîne pour un littéral SQL entre guillemets simples. */
    public function quote(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        try {
            self::ffi()->sqlite3_close($this->handle);
        } catch (Throwable) {
            // fermeture best-effort.
        }
    }

    private function errorMessage(): string
    {
        try {
            return (string) self::ffi()->sqlite3_errmsg($this->handle);
        } catch (Throwable) {
            return '';
        }
    }

    private static function ffi(): FFI
    {
        if (self::$ffi !== null) {
            return self::$ffi;
        }

        if (self::$loadError !== null) {
            throw new RuntimeException(self::$loadError);
        }

        try {
            return self::$ffi = FFI::cdef(self::CDEF, 'libsqlite3.so.0');
        } catch (Throwable $error) {
            self::$loadError = 'libsqlite3 introuvable : ' . $error->getMessage();

            throw new RuntimeException(self::$loadError);
        }
    }
}
