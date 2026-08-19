<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

/**
 * Result of an importer run. Also what the cron script prints and what the
 * admin "run now" button displays.
 */
final class ImportSummary
{
    public function __construct(
        public readonly int $importLogId,
        public readonly string $status,          // success | partial | failed | skipped
        public readonly int $fetched = 0,
        public readonly int $inserted = 0,
        public readonly int $updated = 0,
        public readonly int $skipped = 0,
        public readonly int $failed = 0,
        public readonly int $apiRequests = 0,
        public readonly int $durationMs = 0,
        public readonly ?string $error = null,
    ) {
    }

    public function ok(): bool
    {
        return in_array($this->status, ['success', 'partial'], true);
    }

    public function line(): string
    {
        if ($this->status === 'failed') {
            return 'FAILED: ' . (string) $this->error;
        }
        if ($this->status === 'skipped') {
            return 'SKIPPED: ' . (string) $this->error;
        }

        return sprintf(
            '%s — fetched %d, inserted %d, updated %d, skipped %d, failed %d (%d API request(s), %.1fs)',
            strtoupper($this->status),
            $this->fetched,
            $this->inserted,
            $this->updated,
            $this->skipped,
            $this->failed,
            $this->apiRequests,
            $this->durationMs / 1000
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'import_log_id' => $this->importLogId,
            'status'        => $this->status,
            'fetched'       => $this->fetched,
            'inserted'      => $this->inserted,
            'updated'       => $this->updated,
            'skipped'       => $this->skipped,
            'failed'        => $this->failed,
            'api_requests'  => $this->apiRequests,
            'duration_ms'   => $this->durationMs,
            'error'         => $this->error,
        ];
    }
}
