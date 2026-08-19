<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;
use MandiUpdate\Services\DataGov\ApiResult;

/**
 * Feeds the admin API health monitor (brief §23).
 */
final class ApiHealthRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function record(ApiResult $result, string $context = 'health'): void
    {
        $this->db->insert('api_health_checks', [
            'checked_at'       => date('Y-m-d H:i:s'),
            'context'          => $context,
            'success'          => $result->ok ? 1 : 0,
            'http_status'      => $result->httpStatus,
            'response_ms'      => (int) round($result->durationMs),
            'records_returned' => $result->page === null ? null : count($result->page->records),
            'attempts'         => max(1, $result->attempts),
            'error_message'    => $result->error === null ? null : Str::limit($result->error, 900, ''),
        ]);
    }

    /** @return array<string,mixed>|null */
    public function lastSuccess(): ?array
    {
        return $this->db->selectOne('SELECT * FROM api_health_checks WHERE success = 1 ORDER BY checked_at DESC LIMIT 1');
    }

    /** @return array<string,mixed>|null */
    public function lastCheck(): ?array
    {
        return $this->db->selectOne('SELECT * FROM api_health_checks ORDER BY checked_at DESC LIMIT 1');
    }

    public function countToday(bool $onlySuccessful = false): int
    {
        $sql = 'SELECT COUNT(*) FROM api_health_checks WHERE DATE(checked_at) = CURDATE()'
            . ($onlySuccessful ? ' AND success = 1' : '');
        return (int) $this->db->scalar($sql);
    }

    /** Consecutive failures at the head of the log — drives the admin warning. */
    public function consecutiveFailures(): int
    {
        $rows = $this->db->select('SELECT success FROM api_health_checks ORDER BY checked_at DESC LIMIT 20');
        $count = 0;
        foreach ($rows as $row) {
            if ((int) $row['success'] === 1) {
                break;
            }
            $count++;
        }
        return $count;
    }

    /** @return list<array<string,mixed>> */
    public function recent(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->select("SELECT * FROM api_health_checks ORDER BY checked_at DESC LIMIT $limit");
    }
}
