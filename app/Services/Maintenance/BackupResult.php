<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Maintenance;

final class BackupResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $path = null,
        public readonly int $bytes = 0,
        public readonly string $method = '',
        public readonly int $durationMs = 0,
        public readonly int $tables = 0,
        public readonly int $rows = 0,
        public readonly ?string $error = null,
        public readonly int $pruned = 0,
    ) {
    }

    public function line(): string
    {
        if (!$this->ok) {
            return 'BACKUP FAILED: ' . (string) $this->error;
        }

        return sprintf(
            'Backup written to %s (%s, %d tables, %d rows, via %s, %.1fs%s)',
            (string) $this->path,
            \MandiUpdate\Helpers\Format::bytes($this->bytes),
            $this->tables,
            $this->rows,
            $this->method,
            $this->durationMs / 1000,
            $this->pruned > 0 ? sprintf(', %d old backup(s) removed', $this->pruned) : ''
        );
    }
}
