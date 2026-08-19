<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;

/**
 * Persistence for `mandi_prices`. Reads used by the public site land here too,
 * so query shapes stay next to the indexes that serve them.
 */
final class MandiPriceRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function findByHash(string $recordHash): ?array
    {
        return $this->db->selectOne(
            'SELECT * FROM mandi_prices WHERE record_hash = :hash LIMIT 1',
            ['hash' => $recordHash]
        );
    }

    /** @param array<string,mixed> $data */
    public function insertPrice(array $data): int
    {
        return $this->db->insert('mandi_prices', $data);
    }

    /** @param array<string,mixed> $data */
    public function updatePrice(int $id, array $data): int
    {
        return $this->db->update('mandi_prices', $data, ['id' => $id]);
    }

    public function countAll(): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM mandi_prices');
    }

    public function countForDate(string $date): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM mandi_prices WHERE price_date = :date',
            ['date' => $date]
        );
    }

    public function countImportedSince(string $datetime): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM mandi_prices WHERE imported_at >= :since',
            ['since' => $datetime]
        );
    }

    public function latestPriceDate(): ?string
    {
        $value = $this->db->scalar('SELECT MAX(price_date) FROM mandi_prices');
        return is_string($value) ? $value : null;
    }

    public function lastImportedAt(): ?string
    {
        $value = $this->db->scalar('SELECT MAX(imported_at) FROM mandi_prices');
        return is_string($value) ? $value : null;
    }
}
