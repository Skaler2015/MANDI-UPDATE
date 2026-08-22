<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;

/**
 * Queries behind the sitemaps (brief §26).
 *
 * Only entities that actually carry price data are listed — a sitemap full of
 * empty pages is worse than a smaller, honest one. Mandi + crop pairs are
 * additionally restricted to those seen recently, so pages for a crop a mandi
 * stopped trading years ago are not offered up as fresh content.
 */
final class SitemapRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array{slug:string,lastmod:string}> */
    public function states(): array
    {
        return $this->rows(
            'SELECT s.slug AS slug, MAX(p.price_date) AS lastmod
               FROM states s
               INNER JOIN mandi_prices p ON p.state_id = s.id
              WHERE s.status = 1
              GROUP BY s.id, s.slug
              ORDER BY s.slug ASC'
        );
    }

    /** @return list<array{state_slug:string,slug:string,lastmod:string}> */
    public function districts(): array
    {
        return $this->db->select(
            'SELECT s.slug AS state_slug, d.slug AS slug, MAX(p.price_date) AS lastmod
               FROM districts d
               INNER JOIN states s ON s.id = d.state_id
               INNER JOIN mandi_prices p ON p.district_id = d.id
              WHERE d.status = 1 AND s.status = 1
              GROUP BY d.id, s.slug, d.slug
              ORDER BY s.slug ASC, d.slug ASC'
        );
    }

    /** @return list<array{state_slug:string,district_slug:string,slug:string,lastmod:string}> */
    public function markets(int $limit = 50000, int $offset = 0): array
    {
        $limit = max(1, min(50000, $limit));
        $offset = max(0, $offset);

        return $this->db->select(
            "SELECT s.slug AS state_slug, d.slug AS district_slug, m.slug AS slug, MAX(p.price_date) AS lastmod
               FROM markets m
               INNER JOIN districts d ON d.id = m.district_id
               INNER JOIN states s    ON s.id = m.state_id
               INNER JOIN mandi_prices p ON p.market_id = m.id
              WHERE m.status = 1 AND d.status = 1 AND s.status = 1
              GROUP BY m.id, s.slug, d.slug, m.slug
              ORDER BY s.slug ASC, d.slug ASC, m.slug ASC
              LIMIT {$limit} OFFSET {$offset}"
        );
    }

    /** @return list<array{slug:string,lastmod:string}> */
    public function commodities(): array
    {
        return $this->rows(
            'SELECT c.slug AS slug, MAX(p.price_date) AS lastmod
               FROM commodities c
               INNER JOIN mandi_prices p ON p.commodity_id = c.id
              WHERE c.status = 1
              GROUP BY c.id, c.slug
              ORDER BY c.slug ASC'
        );
    }

    /**
     * Mandi + crop pages, restricted to pairs with data in the recent window.
     *
     * @return list<array{state_slug:string,district_slug:string,market_slug:string,slug:string,lastmod:string}>
     */
    public function marketCommodities(int $days = 120, int $limit = 20000, int $offset = 0): array
    {
        $limit = max(1, min(50000, $limit));
        $offset = max(0, $offset);
        $since = date('Y-m-d', strtotime("-{$days} days"));

        return $this->db->select(
            "SELECT s.slug AS state_slug, d.slug AS district_slug, m.slug AS market_slug,
                    c.slug AS slug, MAX(p.price_date) AS lastmod
               FROM mandi_prices p
               INNER JOIN markets m     ON m.id = p.market_id
               INNER JOIN districts d   ON d.id = p.district_id
               INNER JOIN states s      ON s.id = p.state_id
               INNER JOIN commodities c ON c.id = p.commodity_id
              WHERE p.price_date >= :since
                AND m.status = 1 AND d.status = 1 AND s.status = 1 AND c.status = 1
              GROUP BY m.id, c.id, s.slug, d.slug, m.slug, c.slug
              ORDER BY s.slug ASC, d.slug ASC, m.slug ASC, c.slug ASC
              LIMIT {$limit} OFFSET {$offset}",
            ['since' => $since]
        );
    }

    public function countMarketCommodities(int $days = 120): int
    {
        $since = date('Y-m-d', strtotime("-{$days} days"));

        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM (
                SELECT 1 FROM mandi_prices p
                 WHERE p.price_date >= :since
                 GROUP BY p.market_id, p.commodity_id
             ) AS pairs',
            ['since' => $since]
        );
    }

    public function countMarkets(): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM (
                SELECT 1 FROM mandi_prices p GROUP BY p.market_id
             ) AS m'
        );
    }

    public function latestDate(): ?string
    {
        $value = $this->db->scalar('SELECT MAX(price_date) FROM mandi_prices');
        return is_string($value) ? $value : null;
    }

    /** @return list<array{slug:string,lastmod:string}> */
    private function rows(string $sql): array
    {
        /** @var list<array{slug:string,lastmod:string}> $rows */
        $rows = $this->db->select($sql);
        return $rows;
    }
}
