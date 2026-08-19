<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use Throwable;

/**
 * Per-page SEO overrides (brief §24, §36).
 *
 * Rows exist only for pages an administrator has customised; every other page
 * uses the generated metadata. A missing table degrades to "no overrides".
 */
final class SeoPageRepository
{
    /** @var array<string,array<string,mixed>>|null */
    private ?array $cache = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function forPath(string $path): ?array
    {
        if ($this->cache === null) {
            try {
                $rows = $this->db->select('SELECT * FROM seo_pages');
            } catch (Throwable) {
                $rows = [];
            }

            $this->cache = [];
            foreach ($rows as $row) {
                $this->cache[(string) $row['path']] = $row;
            }
        }

        return $this->cache[$path] ?? null;
    }

    /** @return list<array<string,mixed>> */
    public function all(int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));

        try {
            return $this->db->select("SELECT * FROM seo_pages ORDER BY path ASC LIMIT {$limit}");
        } catch (Throwable) {
            return [];
        }
    }

    /** @param array<string,mixed> $data */
    public function save(string $path, array $data): void
    {
        $existing = $this->db->selectOne('SELECT id FROM seo_pages WHERE path = :path LIMIT 1', ['path' => $path]);

        if ($existing !== null) {
            $this->db->update('seo_pages', $data, ['id' => (int) $existing['id']]);
        } else {
            $this->db->insert('seo_pages', $data + ['path' => $path]);
        }

        $this->cache = null;
    }

    public function delete(int $id): void
    {
        $this->db->run('DELETE FROM seo_pages WHERE id = :id', ['id' => $id]);
        $this->cache = null;
    }
}
