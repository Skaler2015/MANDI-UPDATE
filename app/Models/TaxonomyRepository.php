<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Str;

/**
 * Resolves state / district / market / commodity names to ids, creating rows
 * the first time a name appears in the feed.
 *
 * Lookups use `name_key` (case- and punctuation-folded), so a feed that switches
 * between "SIKAR", "Sikar" and "sikar" keeps pointing at one row instead of
 * spawning three. An in-process cache keeps a full import to a handful of
 * queries per distinct name rather than one per record.
 */
final class TaxonomyRepository
{
    /** @var array<string,int> */
    private array $cache = [];

    public function __construct(private readonly Database $db)
    {
    }

    public function resolveState(string $name): int
    {
        return $this->resolve('states', ['name_key' => Str::compareKey($name)], [
            'name'     => $name,
            'name_key' => Str::compareKey($name),
            'slug'     => $this->uniqueSlug('states', Str::slug($name), []),
        ]);
    }

    public function resolveDistrict(int $stateId, string $name): int
    {
        return $this->resolve('districts', ['state_id' => $stateId, 'name_key' => Str::compareKey($name)], [
            'state_id' => $stateId,
            'name'     => $name,
            'name_key' => Str::compareKey($name),
            'slug'     => $this->uniqueSlug('districts', Str::slug($name), ['state_id' => $stateId]),
        ]);
    }

    public function resolveMarket(int $stateId, int $districtId, string $name): int
    {
        return $this->resolve('markets', ['district_id' => $districtId, 'name_key' => Str::compareKey($name)], [
            'state_id'    => $stateId,
            'district_id' => $districtId,
            'name'        => $name,
            'name_key'    => Str::compareKey($name),
            'slug'        => $this->uniqueSlug('markets', Str::slug($name), ['district_id' => $districtId]),
        ]);
    }

    public function resolveCommodity(string $name): int
    {
        return $this->resolve('commodities', ['name_key' => Str::compareKey($name)], [
            'name'     => $name,
            'name_key' => Str::compareKey($name),
            'slug'     => $this->uniqueSlug('commodities', Str::slug($name), []),
        ]);
    }

    /**
     * State names already known, exactly as the feed spelled them.
     *
     * Used to supplement the values the importer observes while walking, so a
     * state whose rows all sit beyond the API's result window on this run is
     * still queried for. Names come from the feed, never from a hard-coded
     * list, so a spelling only data.gov.in uses stays intact.
     *
     * @return list<string>
     */
    public function stateNames(): array
    {
        $rows = $this->db->select('SELECT name FROM states ORDER BY name');

        return array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            $rows
        ), static fn (string $name): bool => $name !== ''));
    }

    /**
     * District names known for one state, matched on the folded state name so
     * the caller can pass whatever spelling the feed used.
     *
     * @return list<string>
     */
    public function districtNames(string $stateName): array
    {
        $rows = $this->db->select(
            'SELECT d.name FROM districts d JOIN states s ON s.id = d.state_id '
            . 'WHERE s.name_key = :key ORDER BY d.name',
            ['key' => Str::compareKey($stateName)]
        );

        return array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['name'] ?? '')),
            $rows
        ), static fn (string $name): bool => $name !== ''));
    }

    /** Read-only lookup used by the dry-run preview: never creates a row. */
    public function findId(string $table, array $where): ?int
    {
        $id = $this->db->scalar(
            sprintf('SELECT id FROM `%s` WHERE %s LIMIT 1', $table, $this->conditions($where)),
            $where
        );

        return $id === null ? null : (int) $id;
    }

    /**
     * @param array<string,mixed> $where
     * @param array<string,mixed> $insert
     */
    private function resolve(string $table, array $where, array $insert): int
    {
        $cacheKey = $table . ':' . implode('|', array_map('strval', $where));
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $id = $this->findId($table, $where);

        if ($id === null) {
            $id = $this->db->insert($table, $insert);
        }

        return $this->cache[$cacheKey] = $id;
    }

    /**
     * Appends -2, -3 … when a slug is already taken inside its scope, so two
     * genuinely different mandis with the same name keep distinct URLs.
     *
     * @param array<string,mixed> $scope
     */
    private function uniqueSlug(string $table, string $slug, array $scope): string
    {
        $slug = $slug !== '' ? $slug : 'item';
        $candidate = $slug;
        $suffix = 2;

        while ($this->findId($table, $scope + ['slug' => $candidate]) !== null) {
            $candidate = $slug . '-' . $suffix;
            $suffix++;

            if ($suffix > 50) {
                $candidate = $slug . '-' . substr(sha1($slug . microtime()), 0, 6);
                break;
            }
        }

        return $candidate;
    }

    /** @param array<string,mixed> $where */
    private function conditions(array $where): string
    {
        return implode(' AND ', array_map(
            static fn (string $column): string => sprintf('`%s` = :%s', $column, $column),
            array_keys($where)
        ));
    }

    public function counts(): array
    {
        return [
            'states'      => (int) $this->db->scalar('SELECT COUNT(*) FROM states'),
            'districts'   => (int) $this->db->scalar('SELECT COUNT(*) FROM districts'),
            'markets'     => (int) $this->db->scalar('SELECT COUNT(*) FROM markets'),
            'commodities' => (int) $this->db->scalar('SELECT COUNT(*) FROM commodities'),
        ];
    }
}
