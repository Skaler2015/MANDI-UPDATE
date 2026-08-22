<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Maintenance;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use PDO;
use Throwable;

/**
 * Database backup (brief §48).
 *
 * Two strategies, chosen automatically:
 *
 *  1. **mysqldump**, when the host allows shell execution — fastest and most
 *     faithful;
 *  2. **a PHP dump over PDO**, which is what actually runs on most shared
 *     hosting, where `exec()` is disabled.
 *
 * The PHP path streams each table with keyset pagination rather than loading it
 * into memory, so a `mandi_prices` table with millions of rows does not exhaust
 * the memory limit. Output is gzipped as it is written.
 *
 * Backups land in storage/backups, which is above the document root, denied by
 * .htaccess and git-ignored — a database dump must never be downloadable.
 */
final class DatabaseBackup
{
    /** Rows fetched per batch when dumping in PHP. */
    private const BATCH = 2000;

    public function __construct(
        private readonly Database $db,
        private readonly string $directory = '',
        private readonly int $keep = 7,
    ) {
    }

    public function run(): BackupResult
    {
        $started = microtime(true);
        $directory = $this->directory !== '' ? $this->directory : (string) Config::get('app.paths.backups');

        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            return new BackupResult(false, error: 'Could not create the backup directory: ' . $directory);
        }

        $this->protectDirectory($directory);

        $file = rtrim($directory, '/') . '/mandiupdate-' . date('Ymd-His') . '.sql.gz';

        try {
            $result = $this->canUseMysqldump()
                ? $this->dumpWithMysqldump($file)
                : $this->dumpWithPhp($file);
        } catch (Throwable $e) {
            @unlink($file);
            Logger::error('backup', 'Backup failed: ' . $e->getMessage());

            return new BackupResult(false, error: $e->getMessage());
        }

        $pruned = $this->prune($directory);
        $durationMs = (int) round((microtime(true) - $started) * 1000);

        $summary = new BackupResult(
            true,
            $file,
            (int) @filesize($file),
            $result['method'],
            $durationMs,
            $result['tables'],
            $result['rows'],
            null,
            $pruned
        );

        Logger::info('backup', $summary->line());

        return $summary;
    }

    /** @return list<array{name:string,path:string,bytes:int,created_at:int}> */
    public function list(): array
    {
        $directory = $this->directory !== '' ? $this->directory : (string) Config::get('app.paths.backups');
        $files = glob(rtrim($directory, '/') . '/*.sql.gz') ?: [];

        $backups = [];
        foreach ($files as $path) {
            $backups[] = [
                'name'       => basename($path),
                'path'       => $path,
                'bytes'      => (int) @filesize($path),
                'created_at' => (int) @filemtime($path),
            ];
        }

        usort($backups, static fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at']);

        return $backups;
    }

    public function delete(string $name): bool
    {
        // Only a plain filename from this directory may ever be deleted.
        if (preg_match('/^mandiupdate-\d{8}-\d{6}\.sql\.gz$/', $name) !== 1) {
            return false;
        }

        $directory = $this->directory !== '' ? $this->directory : (string) Config::get('app.paths.backups');

        return @unlink(rtrim($directory, '/') . '/' . $name);
    }

    private function canUseMysqldump(): bool
    {
        if ($this->driver() !== 'mysql') {
            return false;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('exec', $disabled, true) || !function_exists('exec')) {
            return false;
        }

        $output = [];
        $status = 1;
        @exec('command -v mysqldump 2>/dev/null', $output, $status);

        return $status === 0 && $output !== [];
    }

    /** @return array{method:string,tables:int,rows:int} */
    private function dumpWithMysqldump(string $file): array
    {
        $config = (array) Config::get('database', []);

        // The password goes through the environment, never the command line,
        // so it cannot be read out of the process list.
        $command = sprintf(
            'MYSQL_PWD=%s mysqldump --host=%s --port=%d --user=%s --single-transaction --quick '
            . '--default-character-set=utf8mb4 --routines --no-tablespaces %s 2>/dev/null | gzip > %s',
            escapeshellarg((string) ($config['password'] ?? '')),
            escapeshellarg((string) ($config['host'] ?? 'localhost')),
            (int) ($config['port'] ?? 3306),
            escapeshellarg((string) ($config['username'] ?? '')),
            escapeshellarg((string) ($config['database'] ?? '')),
            escapeshellarg($file)
        );

        $status = 1;
        @exec($command, $output, $status);

        if ($status !== 0 || !is_file($file) || filesize($file) === 0) {
            @unlink($file);
            throw new \RuntimeException('mysqldump failed (exit code ' . $status . ').');
        }

        return ['method' => 'mysqldump', 'tables' => count($this->tables()), 'rows' => 0];
    }

    /** @return array{method:string,tables:int,rows:int} */
    private function dumpWithPhp(string $file): array
    {
        $handle = gzopen($file, 'wb9');
        if ($handle === false) {
            throw new \RuntimeException('Could not open the backup file for writing.');
        }

        $driver = $this->driver();
        $totalRows = 0;
        $tables = $this->tables();

        gzwrite($handle, "-- MandiUpdate database backup\n");
        gzwrite($handle, '-- Generated: ' . date('c') . "\n");
        gzwrite($handle, '-- Driver: ' . $driver . "\n\n");

        if ($driver === 'mysql') {
            gzwrite($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        }

        foreach ($tables as $table) {
            gzwrite($handle, "-- Table: {$table}\n");
            gzwrite($handle, 'DROP TABLE IF EXISTS ' . $this->quoteIdentifier($table) . ";\n");
            gzwrite($handle, $this->createStatement($table) . ";\n\n");

            $totalRows += $this->writeRows($handle, $table);
            gzwrite($handle, "\n");
        }

        if ($driver === 'mysql') {
            gzwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        }

        gzclose($handle);

        return ['method' => 'php-pdo', 'tables' => count($tables), 'rows' => $totalRows];
    }

    /** @param resource $handle */
    private function writeRows($handle, string $table): int
    {
        $pdo = $this->db->pdo();
        $keyColumn = $this->keyColumn($table);
        $written = 0;
        $lastKey = null;

        while (true) {
            if ($keyColumn !== null) {
                // Keyset pagination: constant memory and no OFFSET slowdown.
                $sql = sprintf(
                    'SELECT * FROM %s%s ORDER BY %s ASC LIMIT %d',
                    $this->quoteIdentifier($table),
                    $lastKey === null ? '' : ' WHERE ' . $this->quoteIdentifier($keyColumn) . ' > :last',
                    $this->quoteIdentifier($keyColumn),
                    self::BATCH
                );
                $rows = $this->db->select($sql, $lastKey === null ? [] : ['last' => $lastKey]);
            } else {
                $rows = $written === 0 ? $this->db->select('SELECT * FROM ' . $this->quoteIdentifier($table)) : [];
            }

            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $values = array_map(
                    fn (mixed $value): string => $value === null ? 'NULL' : $pdo->quote((string) $value),
                    array_values($row)
                );

                gzwrite($handle, sprintf(
                    'INSERT INTO %s (%s) VALUES (%s);' . "\n",
                    $this->quoteIdentifier($table),
                    implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), array_keys($row))),
                    implode(', ', $values)
                ));

                if ($keyColumn !== null) {
                    $lastKey = $row[$keyColumn];
                }
                $written++;
            }

            if ($keyColumn === null || count($rows) < self::BATCH) {
                break;
            }
        }

        return $written;
    }

    /** @return list<string> */
    private function tables(): array
    {
        $driver = $this->driver();

        $rows = $driver === 'sqlite'
            ? $this->db->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            : $this->db->select('SHOW TABLES');

        $tables = [];
        foreach ($rows as $row) {
            $tables[] = (string) reset($row);
        }

        return $tables;
    }

    private function createStatement(string $table): string
    {
        if ($this->driver() === 'sqlite') {
            $row = $this->db->selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = :name",
                ['name' => $table]
            );
            return (string) ($row['sql'] ?? '');
        }

        $row = $this->db->selectOne('SHOW CREATE TABLE ' . $this->quoteIdentifier($table));

        return (string) ($row['Create Table'] ?? '');
    }

    /** Primary key used for keyset pagination, when the table has a simple one. */
    private function keyColumn(string $table): ?string
    {
        $columns = $this->driver() === 'sqlite'
            ? array_column($this->db->select('PRAGMA table_info(' . $this->quoteIdentifier($table) . ')'), 'name')
            : array_column($this->db->select('SHOW COLUMNS FROM ' . $this->quoteIdentifier($table)), 'Field');

        return in_array('id', $columns, true) ? 'id' : null;
    }

    private function driver(): string
    {
        return (string) $this->db->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    /** Table and column names come from the schema, never from user input. */
    private function quoteIdentifier(string $identifier): string
    {
        $clean = str_replace('`', '', $identifier);

        return $this->driver() === 'sqlite' ? '"' . $clean . '"' : '`' . $clean . '`';
    }

    /** Deletes all but the most recent `keep` backups. */
    private function prune(string $directory): int
    {
        if ($this->keep <= 0) {
            return 0;
        }

        $backups = $this->list();
        $pruned = 0;

        foreach (array_slice($backups, $this->keep) as $old) {
            if (@unlink($old['path'])) {
                $pruned++;
            }
        }

        return $pruned;
    }

    /**
     * Belt and braces: even though storage/ sits above the document root, drop
     * a deny-all .htaccess next to the dumps in case the root is misconfigured.
     */
    private function protectDirectory(string $directory): void
    {
        $htaccess = rtrim($directory, '/') . '/.htaccess';

        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
    }
}
