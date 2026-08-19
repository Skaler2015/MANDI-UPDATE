<?php
declare(strict_types=1);

namespace MandiUpdate\Models;

use MandiUpdate\Core\Database;
use Throwable;

/**
 * Key/value site configuration edited from the admin panel (brief §36).
 *
 * Loaded once per request and cached in memory. A missing table (migrations not
 * yet run) is not an error — callers fall back to their defaults, so the site
 * still renders on a fresh install.
 */
final class SiteSettingsRepository
{
    /** @var array<string,string>|null */
    private ?array $cache = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        try {
            $rows = $this->db->select('SELECT setting_key, setting_value FROM site_settings');
        } catch (Throwable) {
            return $this->cache = [];
        }

        $settings = [];
        foreach ($rows as $row) {
            $settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }

        return $this->cache = $settings;
    }

    public function get(string $key, string $default = ''): string
    {
        $value = $this->all()[$key] ?? '';
        return $value !== '' ? $value : $default;
    }

    public function set(string $key, string $value, string $group = 'general'): void
    {
        $exists = $this->db->selectOne(
            'SELECT setting_key FROM site_settings WHERE setting_key = :key LIMIT 1',
            ['key' => $key]
        );

        if ($exists === null) {
            $this->db->insert('site_settings', [
                'setting_key'   => $key,
                'setting_value' => $value,
                'setting_group' => $group,
            ]);
        } else {
            $this->db->update(
                'site_settings',
                ['setting_value' => $value, 'setting_group' => $group],
                ['setting_key' => $key]
            );
        }

        $this->cache = null;
    }

    /** @param array<string,string> $values */
    public function setMany(array $values, string $group = 'general'): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $group);
        }
    }
}
