<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Thin PDO wrapper. Every query in the application goes through here so that
 * prepared statements are the only way data reaches MySQL.
 */
final class Database
{
    private static ?Database $instance = null;
    private ?PDO $pdo = null;
    private ?string $lastError = null;

    /** @param array<string,mixed> $config */
    private function __construct(private array $config)
    {
    }

    public static function instance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self((array) Config::get('database', []));
        }
        return self::$instance;
    }

    /** Used by tests to inject an already-open connection (e.g. SQLite). */
    public static function setTestConnection(PDO $pdo): void
    {
        self::$instance = new self([]);
        self::$instance->pdo = $pdo;
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $c = $this->config;
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($c['host'] ?? 'localhost'),
            (int) ($c['port'] ?? 3306),
            (string) ($c['database'] ?? ''),
            (string) ($c['charset'] ?? 'utf8mb4')
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                (string) ($c['username'] ?? ''),
                (string) ($c['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                ]
            );
        } catch (PDOException $e) {
            // The DSN carries no credentials, but the driver message can; keep
            // it out of anything user-facing.
            $this->lastError = $e->getMessage();
            Logger::error('database', 'Connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection failed.', 0, $e);
        }

        return $this->pdo;
    }

    /** Connectivity probe for the admin dashboard — never throws. */
    public function isConnected(): bool
    {
        try {
            $this->pdo()->query('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /** @param array<string|int,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<string|int,mixed> $params
     * @return array<string,mixed>|null
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<string|int,mixed> $params
     * @return list<array<string,mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @param array<string|int,mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @param array<string,mixed> $data */
    public function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', array_map(static fn (string $c): string => "`$c`", $columns)),
            implode(', ', array_map(static fn (string $c): string => ':' . $c, $columns))
        );

        $this->run($sql, $data);
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $where
     */
    public function update(string $table, array $data, array $where): int
    {
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = :set_$c", array_keys($data)));
        $cond = implode(' AND ', array_map(static fn (string $c): string => "`$c` = :where_$c", array_keys($where)));

        $params = [];
        foreach ($data as $k => $v) {
            $params['set_' . $k] = $v;
        }
        foreach ($where as $k => $v) {
            $params['where_' . $k] = $v;
        }

        return $this->run("UPDATE `$table` SET $set WHERE $cond", $params)->rowCount();
    }

    public function beginTransaction(): void
    {
        if (!$this->pdo()->inTransaction()) {
            $this->pdo()->beginTransaction();
        }
    }

    public function commit(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->commit();
        }
    }

    public function rollBack(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->rollBack();
        }
    }
}
