<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;

/**
 * Admin editing of taxonomy names (brief §21, §36).
 *
 * Exists so an operator can add Hindi names for the mandis and districts their
 * own users search for. The feed publishes English only, and machine
 * transliteration of a place name is a guess — a mandi shown under the wrong
 * name is as misleading as a wrong price — so these are typed by a human.
 *
 * The table name is never taken from input: it is resolved against a fixed
 * whitelist before it reaches a query.
 */
final class TaxonomyAdminRepository
{
    /** type => [table, label] */
    public const TYPES = [
        'states'      => ['states', 'राज्य'],
        'districts'   => ['districts', 'जिले'],
        'markets'     => ['markets', 'मंडियां'],
        'commodities' => ['commodities', 'फसलें'],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public static function isValidType(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /**
     * @return list<array<string,mixed>> id, name, name_hi, slug, context
     */
    public function list(string $type, string $search = '', int $limit = 50, int $offset = 0): array
    {
        if (!self::isValidType($type)) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        [$where, $params] = $this->searchCondition($type, $search);

        $sql = match ($type) {
            'markets' => "SELECT m.id, m.name, m.name_hi, m.slug, m.status,
                                 COALESCE(NULLIF(d.name_hi, ''), d.name) AS context,
                                 (SELECT COUNT(*) FROM mandi_prices p WHERE p.market_id = m.id) AS record_count
                            FROM markets m
                            INNER JOIN districts d ON d.id = m.district_id
                           WHERE {$where}
                           ORDER BY record_count DESC, m.name ASC
                           LIMIT {$limit} OFFSET {$offset}",

            'districts' => "SELECT d.id, d.name, d.name_hi, d.slug, d.status,
                                   COALESCE(NULLIF(s.name_hi, ''), s.name) AS context,
                                   (SELECT COUNT(*) FROM markets m WHERE m.district_id = d.id) AS record_count
                              FROM districts d
                              INNER JOIN states s ON s.id = d.state_id
                             WHERE {$where}
                             ORDER BY d.name ASC
                             LIMIT {$limit} OFFSET {$offset}",

            'commodities' => "SELECT c.id, c.name, c.name_hi, c.slug, c.status, '' AS context,
                                     (SELECT COUNT(*) FROM mandi_prices p WHERE p.commodity_id = c.id) AS record_count
                                FROM commodities c
                               WHERE {$where}
                               ORDER BY record_count DESC, c.name ASC
                               LIMIT {$limit} OFFSET {$offset}",

            default => "SELECT s.id, s.name, s.name_hi, s.slug, s.status, '' AS context,
                               (SELECT COUNT(*) FROM markets m WHERE m.state_id = s.id) AS record_count
                          FROM states s
                         WHERE {$where}
                         ORDER BY s.name ASC
                         LIMIT {$limit} OFFSET {$offset}",
        };

        return $this->db->select($sql, $params);
    }

    public function count(string $type, string $search = ''): int
    {
        if (!self::isValidType($type)) {
            return 0;
        }

        [$table] = self::TYPES[$type];
        [$where, $params] = $this->searchCondition($type, $search, true);

        return (int) $this->db->scalar("SELECT COUNT(*) FROM `{$table}` WHERE {$where}", $params);
    }

    /** How many rows of this type still have no Hindi name. */
    public function missingHindiCount(string $type): int
    {
        if (!self::isValidType($type)) {
            return 0;
        }

        [$table] = self::TYPES[$type];

        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM `{$table}` WHERE name_hi IS NULL OR name_hi = ''"
        );
    }

    public function updateHindiName(string $type, int $id, string $nameHi): bool
    {
        if (!self::isValidType($type)) {
            return false;
        }

        [$table] = self::TYPES[$type];
        $nameHi = Str::limit(Str::squish($nameHi), 150, '');

        $this->db->update($table, ['name_hi' => $nameHi === '' ? null : $nameHi], ['id' => $id]);

        return true;
    }

    /**
     * @return array{0:string,1:array<string,string>}
     * @param bool $unqualified use bare column names (for the COUNT query)
     */
    private function searchCondition(string $type, string $search, bool $unqualified = false): array
    {
        $prefix = $unqualified ? '' : match ($type) {
            'markets'     => 'm.',
            'districts'   => 'd.',
            'commodities' => 'c.',
            default       => 's.',
        };

        $key = Str::compareKey($search);

        if ($key === '') {
            return ['1 = 1', []];
        }

        return [
            "({$prefix}name_key LIKE :search OR {$prefix}name_hi LIKE :search_hi)",
            ['search' => '%' . $key . '%', 'search_hi' => '%' . Str::squish($search) . '%'],
        ];
    }
}
