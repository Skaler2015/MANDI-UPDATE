<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;

final class ImportLogRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string,string> $filters */
    public function start(string $triggerSource, array $filters = []): int
    {
        return $this->db->insert('import_logs', [
            'started_at'     => date('Y-m-d H:i:s'),
            'status'         => 'running',
            'trigger_source' => $triggerSource,
            'filters'        => $filters === [] ? null : Str::limit((string) json_encode($filters, JSON_UNESCAPED_UNICODE), 480, ''),
        ]);
    }

    /** @param array<string,mixed> $stats */
    public function finish(int $id, string $status, array $stats, ?string $errorMessage = null): void
    {
        $this->db->update('import_logs', [
            'completed_at'     => date('Y-m-d H:i:s'),
            'status'           => $status,
            'api_requests'     => (int) ($stats['api_requests'] ?? 0),
            'records_fetched'  => (int) ($stats['fetched'] ?? 0),
            'records_inserted' => (int) ($stats['inserted'] ?? 0),
            'records_updated'  => (int) ($stats['updated'] ?? 0),
            'records_skipped'  => (int) ($stats['skipped'] ?? 0),
            'records_failed'   => (int) ($stats['failed'] ?? 0),
            'duration_ms'      => (int) ($stats['duration_ms'] ?? 0),
            'error_message'    => $errorMessage === null ? null : Str::limit($errorMessage, 2000, ''),
        ], ['id' => $id]);
    }

    /** @param array<string,mixed> $rawRecord */
    public function recordError(int $importLogId, string $reason, array $rawRecord): void
    {
        $this->db->insert('import_record_errors', [
            'import_log_id' => $importLogId,
            'reason'        => Str::limit($reason, 480, ''),
            'raw_record'    => json_encode($rawRecord, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function recent(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->select("SELECT * FROM import_logs ORDER BY started_at DESC LIMIT $limit");
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM import_logs WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    /** @return list<array<string,mixed>> */
    public function errorsFor(int $importLogId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->select(
            "SELECT * FROM import_record_errors WHERE import_log_id = :id ORDER BY id ASC LIMIT $limit",
            ['id' => $importLogId]
        );
    }

    public function countErrorsFor(int $importLogId): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM import_record_errors WHERE import_log_id = :id',
            ['id' => $importLogId]
        );
    }

    /** Rows imported since midnight, for the dashboard. */
    public function recordsImportedToday(): int
    {
        return (int) $this->db->scalar(
            "SELECT COALESCE(SUM(records_inserted + records_updated), 0)
               FROM import_logs
              WHERE DATE(started_at) = CURDATE()"
        );
    }

    /** @return array<string,mixed>|null */
    public function lastSuccessful(): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM import_logs WHERE status IN ('success','partial') ORDER BY started_at DESC LIMIT 1"
        );
    }

    /** @return array<string,mixed>|null */
    public function lastFailed(): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM import_logs WHERE status = 'failed' ORDER BY started_at DESC LIMIT 1"
        );
    }

    /** @return array<string,mixed>|null */
    public function last(): ?array
    {
        return $this->db->selectOne('SELECT * FROM import_logs ORDER BY started_at DESC LIMIT 1');
    }
}
