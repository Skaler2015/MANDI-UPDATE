<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;

/**
 * Read queries for the public site.
 *
 * Query shapes here are written against the indexes in migration 003:
 * `price_date`, `(state_id, price_date)`, `(district_id, price_date)`,
 * `(market_id, price_date)`, `(commodity_id, price_date)` and the composite
 * `(market_id, commodity_id, price_date)` that serves the history pages.
 *
 * Every method returns whatever the database holds. Nothing is invented: if a
 * mandi has no rows for a date, the caller gets an empty list and the page says
 * so rather than showing a stale price as if it were today's.
 */
final class PriceQueryRepository
{
    /**
     * Joined columns every price listing needs.
     *
     * Names come out as `COALESCE(NULLIF(name_hi, ''), name)`: the Hindi name
     * when an administrator has supplied one, otherwise the name exactly as the
     * feed published it. The feed is English, so most rows show English until
     * the Hindi names are filled in — that is a gap in the data, not a bug, and
     * a blank is never shown for it. Slugs stay English so URLs never move.
     */
    private const PRICE_SELECT = "
        p.id, p.price_date, p.variety, p.grade, p.min_price, p.max_price, p.modal_price,
        p.arrival, p.arrival_unit, p.updated_at, p.is_manually_edited,
        COALESCE(NULLIF(s.name_hi, ''), s.name) AS state_name, s.slug AS state_slug,
        COALESCE(NULLIF(d.name_hi, ''), d.name) AS district_name, d.slug AS district_slug,
        COALESCE(NULLIF(m.name_hi, ''), m.name) AS market_name, m.slug AS market_slug,
        COALESCE(NULLIF(c.name_hi, ''), c.name) AS commodity_name, c.slug AS commodity_slug";

    private const PRICE_JOINS = '
        FROM mandi_prices p
        INNER JOIN states s      ON s.id = p.state_id
        INNER JOIN districts d   ON d.id = p.district_id
        INNER JOIN markets m     ON m.id = p.market_id
        INNER JOIN commodities c ON c.id = p.commodity_id';

    public function __construct(private readonly Database $db)
    {
    }

    // ---------------------------------------------------------------- dates

    /** Most recent price date in the whole dataset. */
    public function latestDate(): ?string
    {
        $value = $this->db->scalar('SELECT MAX(price_date) FROM mandi_prices');
        return is_string($value) ? $value : null;
    }

    /** Most recent price date for one scope, e.g. ['state_id' => 3]. */
    public function latestDateFor(string $column, int $id): ?string
    {
        if (!in_array($column, ['state_id', 'district_id', 'market_id', 'commodity_id'], true)) {
            return null;
        }

        $value = $this->db->scalar(
            "SELECT MAX(price_date) FROM mandi_prices WHERE {$column} = :id",
            ['id' => $id]
        );

        return is_string($value) ? $value : null;
    }

    /**
     * Most recent price date within an arbitrary scope, e.g. a state *and* a
     * commodity together — which is what a filtered listing needs.
     *
     * @param array<string,int> $scope
     */
    public function latestDateForScope(array $scope): ?string
    {
        if ($scope === []) {
            return $this->latestDate();
        }

        [$where, $params] = $this->scopeConditions($scope);

        $value = $this->db->scalar(
            'SELECT MAX(p.price_date) FROM mandi_prices p WHERE ' . implode(' AND ', $where),
            $params
        );

        return is_string($value) ? $value : null;
    }

    // --------------------------------------------------------------- listing

    /**
     * Latest prices, optionally scoped to a state/district/market/commodity.
     *
     * @param array{state_id?:int,district_id?:int,market_id?:int,commodity_id?:int} $scope
     * @return list<array<string,mixed>>
     */
    public function latestPrices(?string $date, array $scope = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->scopeConditions($scope);

        if ($date !== null) {
            $where[] = 'p.price_date = :date';
            $params['date'] = $date;
        }

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);

        return $this->db->select(
            'SELECT ' . self::PRICE_SELECT . self::PRICE_JOINS
            . ' WHERE ' . implode(' AND ', $where)
            . " ORDER BY s.name ASC, m.name ASC, c.name ASC, p.variety ASC LIMIT {$limit} OFFSET {$offset}",
            $params
        );
    }

    /** @param array<string,int> $scope */
    public function countLatestPrices(?string $date, array $scope = []): int
    {
        [$where, $params] = $this->scopeConditions($scope);

        if ($date !== null) {
            $where[] = 'p.price_date = :date';
            $params['date'] = $date;
        }

        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM mandi_prices p WHERE ' . implode(' AND ', $where),
            $params
        );
    }

    /**
     * @param array<string,int> $scope
     * @return array{0:list<string>,1:array<string,int|string>}
     */
    private function scopeConditions(array $scope): array
    {
        $where = ['1 = 1'];
        $params = [];

        foreach (['state_id', 'district_id', 'market_id', 'commodity_id'] as $column) {
            if (isset($scope[$column])) {
                $where[] = "p.{$column} = :{$column}";
                $params[$column] = (int) $scope[$column];
            }
        }

        return [$where, $params];
    }

    // -------------------------------------------------------------- history

    /**
     * Daily series for one market + commodity.
     *
     * A mandi can report several rows for the same day (different variety or
     * grade), so a day is summarised as: lowest min, highest max, average modal,
     * total arrival, and how many rows went into it — `rows` is surfaced in the
     * UI so an averaged figure is never passed off as a single quoted price.
     *
     * @return list<array<string,mixed>>
     */
    public function dailySeries(int $marketId, int $commodityId, string $fromDate, int $limit = 400): array
    {
        $limit = max(1, min(2000, $limit));

        return $this->db->select(
            "SELECT p.price_date,
                    MIN(p.min_price)              AS min_price,
                    MAX(p.max_price)              AS max_price,
                    ROUND(AVG(p.modal_price), 2)  AS modal_price,
                    SUM(p.arrival)                AS arrival,
                    COUNT(*)                      AS rows_count
               FROM mandi_prices p
              WHERE p.market_id = :market AND p.commodity_id = :commodity AND p.price_date >= :from
              GROUP BY p.price_date
              ORDER BY p.price_date DESC
              LIMIT {$limit}",
            ['market' => $marketId, 'commodity' => $commodityId, 'from' => $fromDate]
        );
    }

    /** Every row (all varieties/grades) for one market + commodity on one date. */
    public function rowsForDate(int $marketId, int $commodityId, string $date): array
    {
        return $this->db->select(
            'SELECT ' . self::PRICE_SELECT . self::PRICE_JOINS
            . ' WHERE p.market_id = :market AND p.commodity_id = :commodity AND p.price_date = :date
                ORDER BY p.variety ASC, p.grade ASC',
            ['market' => $marketId, 'commodity' => $commodityId, 'date' => $date]
        );
    }

    /**
     * The day before `$date` that actually has data for this market+commodity,
     * with its averaged modal price — the basis of the तेजी/मंदी comparison.
     *
     * @return array{price_date:string,modal_price:float}|null
     */
    public function previousDay(int $marketId, int $commodityId, string $date): ?array
    {
        $row = $this->db->selectOne(
            'SELECT p.price_date, ROUND(AVG(p.modal_price), 2) AS modal_price
               FROM mandi_prices p
              WHERE p.market_id = :market AND p.commodity_id = :commodity AND p.price_date < :date
              GROUP BY p.price_date
              ORDER BY p.price_date DESC
              LIMIT 1',
            ['market' => $marketId, 'commodity' => $commodityId, 'date' => $date]
        );

        return $row === null
            ? null
            : ['price_date' => (string) $row['price_date'], 'modal_price' => (float) $row['modal_price']];
    }

    // ------------------------------------------------------------ taxonomy

    /**
     * @return array<string,mixed>|null `name` is the display name (Hindi when
     *         available); `name_en` is always the name the feed published.
     */
    public function stateBySlug(string $slug): ?array
    {
        return $this->db->selectOne(
            "SELECT id, slug, status, name AS name_en, name_hi,
                    COALESCE(NULLIF(name_hi, ''), name) AS name
               FROM states WHERE slug = :slug AND status = 1 LIMIT 1",
            ['slug' => $slug]
        );
    }

    /** @return array<string,mixed>|null */
    public function districtBySlug(int $stateId, string $slug): ?array
    {
        return $this->db->selectOne(
            "SELECT id, state_id, slug, status, name AS name_en, name_hi,
                    COALESCE(NULLIF(name_hi, ''), name) AS name
               FROM districts WHERE state_id = :state AND slug = :slug AND status = 1 LIMIT 1",
            ['state' => $stateId, 'slug' => $slug]
        );
    }

    /**
     * @param list<string> $slugCandidates
     * @return array<string,mixed>|null
     */
    public function marketBySlug(int $districtId, array $slugCandidates): ?array
    {
        foreach ($slugCandidates as $slug) {
            $row = $this->db->selectOne(
                "SELECT id, state_id, district_id, slug, status, name AS name_en, name_hi,
                        COALESCE(NULLIF(name_hi, ''), name) AS name
                   FROM markets WHERE district_id = :district AND slug = :slug AND status = 1 LIMIT 1",
                ['district' => $districtId, 'slug' => $slug]
            );
            if ($row !== null) {
                return $row;
            }
        }

        return null;
    }

    /** @return array<string,mixed>|null */
    public function commodityBySlug(string $slug): ?array
    {
        return $this->db->selectOne(
            "SELECT id, slug, status, name AS name_en, name_hi,
                    COALESCE(NULLIF(name_hi, ''), name) AS name
               FROM commodities WHERE slug = :slug AND status = 1 LIMIT 1",
            ['slug' => $slug]
        );
    }

    /**
     * States that actually have price data, with their mandi counts.
     *
     * @return list<array<string,mixed>>
     */
    public function statesWithData(int $limit = 40): array
    {
        $limit = max(1, min(100, $limit));

        return $this->db->select(
            "SELECT s.id, COALESCE(NULLIF(s.name_hi, ''), s.name) AS name, s.slug,
                    (SELECT COUNT(*) FROM markets m WHERE m.state_id = s.id AND m.status = 1) AS market_count
               FROM states s
              WHERE s.status = 1
                AND EXISTS (SELECT 1 FROM mandi_prices p WHERE p.state_id = s.id)
              ORDER BY market_count DESC, s.name ASC
              LIMIT {$limit}"
        );
    }

    /** @return list<array<string,mixed>> */
    public function districtsForState(int $stateId): array
    {
        return $this->db->select(
            "SELECT d.id, COALESCE(NULLIF(d.name_hi, ''), d.name) AS name, d.slug,
                    (SELECT COUNT(*) FROM markets m WHERE m.district_id = d.id AND m.status = 1) AS market_count
               FROM districts d
              WHERE d.state_id = :state AND d.status = 1
              ORDER BY d.name ASC",
            ['state' => $stateId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function marketsForDistrict(int $districtId): array
    {
        return $this->db->select(
            "SELECT id, COALESCE(NULLIF(name_hi, ''), name) AS name, slug
               FROM markets WHERE district_id = :district AND status = 1 ORDER BY name ASC",
            ['district' => $districtId]
        );
    }

    /**
     * Markets in a state ordered by how much data they carry — the "popular
     * mandis" list. Counting is restricted to recent dates so a mandi that
     * stopped reporting years ago does not stay top of the list.
     *
     * @return list<array<string,mixed>>
     */
    public function popularMarkets(int $stateId, int $limit = 12, int $days = 30): array
    {
        $limit = max(1, min(50, $limit));
        $since = date('Y-m-d', strtotime("-{$days} days"));

        return $this->db->select(
            "SELECT m.id, COALESCE(NULLIF(m.name_hi, ''), m.name) AS name, m.slug,
                    COALESCE(NULLIF(d.name_hi, ''), d.name) AS district_name, d.slug AS district_slug,
                    COUNT(p.id) AS record_count
               FROM markets m
               INNER JOIN districts d ON d.id = m.district_id
               LEFT JOIN mandi_prices p
                      ON p.market_id = m.id
                     AND p.price_date >= :since
              WHERE m.state_id = :state AND m.status = 1
              GROUP BY m.id, m.name, m.name_hi, m.slug, d.name, d.name_hi, d.slug
              HAVING record_count > 0
              ORDER BY record_count DESC, m.name ASC
              LIMIT {$limit}",
            ['state' => $stateId, 'since' => $since]
        );
    }

    /**
     * Commodities with the most recent activity in a scope — "popular crops".
     *
     * @param array<string,int> $scope
     * @return list<array<string,mixed>>
     */
    public function popularCommodities(array $scope = [], int $limit = 12, int $days = 30): array
    {
        [$where, $params] = $this->scopeConditions($scope);
        $limit = max(1, min(50, $limit));
        $params['since'] = date('Y-m-d', strtotime("-{$days} days"));

        return $this->db->select(
            "SELECT c.id, COALESCE(NULLIF(c.name_hi, ''), c.name) AS name, c.slug, COUNT(p.id) AS record_count
               FROM mandi_prices p
               INNER JOIN commodities c ON c.id = p.commodity_id
              WHERE " . implode(' AND ', $where) . "
                AND p.price_date >= :since
              GROUP BY c.id, c.name, c.name_hi, c.slug
              ORDER BY record_count DESC, c.name ASC
              LIMIT {$limit}",
            $params
        );
    }

    /**
     * Other markets a visitor on this mandi page is likely to want: same
     * district first, then the rest of the state.
     *
     * @return list<array<string,mixed>>
     */
    public function nearbyMarkets(int $stateId, int $districtId, int $excludeMarketId, int $limit = 10): array
    {
        $limit = max(1, min(30, $limit));

        return $this->db->select(
            "SELECT m.id, COALESCE(NULLIF(m.name_hi, ''), m.name) AS name, m.slug,
                    COALESCE(NULLIF(d.name_hi, ''), d.name) AS district_name, d.slug AS district_slug,
                    s.slug AS state_slug,
                    CASE WHEN m.district_id = :district THEN 0 ELSE 1 END AS distance_rank
               FROM markets m
               INNER JOIN districts d ON d.id = m.district_id
               INNER JOIN states s    ON s.id = m.state_id
              WHERE m.state_id = :state AND m.id <> :exclude AND m.status = 1
              ORDER BY distance_rank ASC, m.name ASC
              LIMIT {$limit}",
            ['state' => $stateId, 'district' => $districtId, 'exclude' => $excludeMarketId]
        );
    }

    /**
     * Where a commodity is trading right now, across markets — one row per
     * market, its own latest date.
     *
     * @return list<array<string,mixed>>
     */
    public function marketsForCommodity(int $commodityId, int $limit = 60): array
    {
        $limit = max(1, min(200, $limit));

        return $this->db->select(
            "SELECT " . self::PRICE_SELECT . self::PRICE_JOINS . "
              INNER JOIN (
                    SELECT market_id, MAX(price_date) AS max_date
                      FROM mandi_prices
                     WHERE commodity_id = :commodity
                     GROUP BY market_id
              ) latest ON latest.market_id = p.market_id AND latest.max_date = p.price_date
              WHERE p.commodity_id = :commodity
              ORDER BY p.price_date DESC, s.name ASC, m.name ASC
              LIMIT {$limit}",
            ['commodity' => $commodityId]
        );
    }

    /**
     * Dates a mandi has data for, most recent first — shown so a visitor can
     * see the history really exists rather than being told it does.
     *
     * @return list<array<string,mixed>>
     */
    public function recentDatesForMarket(int $marketId, int $limit = 10): array
    {
        $limit = max(1, min(60, $limit));

        return $this->db->select(
            "SELECT price_date, COUNT(*) AS rows_count
               FROM mandi_prices
              WHERE market_id = :market
              GROUP BY price_date
              ORDER BY price_date DESC
              LIMIT {$limit}",
            ['market' => $marketId]
        );
    }

    /**
     * Commodities a mandi traded on a given date, with that day's averaged
     * modal price — the mandi page's crop list.
     *
     * @return list<array<string,mixed>>
     */
    public function commoditiesForMarketOnDate(int $marketId, string $date): array
    {
        return $this->db->select(
            "SELECT c.id, COALESCE(NULLIF(c.name_hi, ''), c.name) AS name, c.slug,
                    MIN(p.min_price)             AS min_price,
                    MAX(p.max_price)             AS max_price,
                    ROUND(AVG(p.modal_price), 2) AS modal_price,
                    COUNT(*)                     AS rows_count
               FROM mandi_prices p
               INNER JOIN commodities c ON c.id = p.commodity_id
              WHERE p.market_id = :market AND p.price_date = :date
              GROUP BY c.id, c.name, c.name_hi, c.slug
              ORDER BY c.name ASC",
            ['market' => $marketId, 'date' => $date]
        );
    }

    // --------------------------------------------------------------- search

    /**
     * Site search across mandis, districts, states and commodities (brief §8).
     *
     * Prefix matches are tried first because they can use the `name_key`
     * indexes; a contains-match pass follows only when the prefix pass is thin.
     * All matching is against the folded `name_key`, so "shri ganganagar",
     * "Shri-Ganganagar" and "SHRIGANGANAGAR" all find the same mandi.
     *
     * @return list<array<string,mixed>>
     */
    public function search(string $term, int $limit = 20): array
    {
        $key = Str::compareKey($term);
        $raw = Str::squish($term);

        if ($key === '') {
            return [];
        }

        $results = $this->searchPass($key . '%', $raw . '%', $limit);

        if (count($results) < $limit) {
            $seen = [];
            foreach ($results as $row) {
                $seen[$row['type'] . ':' . $row['id']] = true;
            }

            foreach ($this->searchPass('%' . $key . '%', '%' . $raw . '%', $limit) as $row) {
                $id = $row['type'] . ':' . $row['id'];
                if (!isset($seen[$id])) {
                    $results[] = $row;
                    $seen[$id] = true;
                }
                if (count($results) >= $limit) {
                    break;
                }
            }
        }

        return array_slice($results, 0, $limit);
    }

    /**
     * @param string $pattern   folded pattern, matched against `name_key`
     * @param string $hiPattern pattern as typed, matched against `name_hi`
     * @return list<array<string,mixed>>
     */
    private function searchPass(string $pattern, string $hiPattern, int $limit): array
    {
        $limit = max(1, min(50, $limit));

        // Markets rank first: a farmer searching "Sikar" wants the mandi.
        $sql = "
            SELECT 'market' AS type, m.id, COALESCE(NULLIF(m.name_hi, ''), m.name) AS name, m.slug, d.slug AS district_slug, s.slug AS state_slug,
                   COALESCE(NULLIF(d.name_hi, ''), d.name) AS district_name,
                   COALESCE(NULLIF(s.name_hi, ''), s.name) AS state_name, 1 AS rank_order
              FROM markets m
              INNER JOIN districts d ON d.id = m.district_id
              INNER JOIN states s    ON s.id = m.state_id
             WHERE m.status = 1 AND (m.name_key LIKE :p1 OR m.name_hi LIKE :p2)
        ";

        $sql .= "
            UNION ALL
            SELECT 'commodity' AS type, c.id, COALESCE(NULLIF(c.name_hi, ''), c.name) AS name, c.slug, NULL AS district_slug, NULL AS state_slug,
                   NULL AS district_name, NULL AS state_name, 2 AS rank_order
              FROM commodities c
             WHERE c.status = 1 AND (c.name_key LIKE :p3 OR c.name_hi LIKE :p4)
        ";

        $sql .= "
            UNION ALL
            SELECT 'district' AS type, d.id, COALESCE(NULLIF(d.name_hi, ''), d.name) AS name, d.slug, d.slug AS district_slug, s.slug AS state_slug,
                   NULL AS district_name, COALESCE(NULLIF(s.name_hi, ''), s.name) AS state_name, 3 AS rank_order
              FROM districts d
              INNER JOIN states s ON s.id = d.state_id
             WHERE d.status = 1 AND (d.name_key LIKE :p5 OR d.name_hi LIKE :p6)
        ";

        $sql .= "
            UNION ALL
            SELECT 'state' AS type, s.id, COALESCE(NULLIF(s.name_hi, ''), s.name) AS name, s.slug, NULL AS district_slug, s.slug AS state_slug,
                   NULL AS district_name, NULL AS state_name, 4 AS rank_order
              FROM states s
             WHERE s.status = 1 AND (s.name_key LIKE :p7 OR s.name_hi LIKE :p8)
        ";

        return $this->db->select(
            "SELECT * FROM ({$sql}) AS results ORDER BY rank_order ASC, name ASC LIMIT {$limit}",
            [
                'p1' => $pattern, 'p2' => $hiPattern,
                'p3' => $pattern, 'p4' => $hiPattern,
                'p5' => $pattern, 'p6' => $hiPattern,
                'p7' => $pattern, 'p8' => $hiPattern,
            ]
        );
    }

    // ---------------------------------------------------------------- stats

    /** @return array<string,int|string|null> */
    public function siteStats(): array
    {
        return [
            'total_records' => (int) $this->db->scalar('SELECT COUNT(*) FROM mandi_prices'),
            'markets'       => (int) $this->db->scalar('SELECT COUNT(*) FROM markets WHERE status = 1'),
            'commodities'   => (int) $this->db->scalar('SELECT COUNT(*) FROM commodities WHERE status = 1'),
            'states'        => (int) $this->db->scalar('SELECT COUNT(*) FROM states WHERE status = 1'),
            'latest_date'   => $this->latestDate(),
        ];
    }
}
