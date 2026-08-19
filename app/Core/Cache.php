<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * File-backed cache (brief §31).
 *
 * Shared hosting rarely offers APCu, Redis or Memcached, so the cache is plain
 * files under storage/cache — which is fast enough when the alternative is a
 * multi-table join per request, and needs no service to be installed.
 *
 * Entries are namespaced so one namespace can be dropped without touching the
 * others (page HTML, query results and sitemaps all expire on different
 * schedules).
 */
final class Cache
{
    private string $directory;

    public function __construct(private readonly string $namespace = 'default')
    {
        $this->directory = rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/')
            . '/' . preg_replace('/[^a-z0-9_-]/i', '', $namespace);
    }

    public function get(string $key): mixed
    {
        $file = $this->path($key);

        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }

        $entry = @unserialize($raw, ['allowed_classes' => false]);

        if (!is_array($entry) || !array_key_exists('expires_at', $entry)) {
            return null;
        }

        if ($entry['expires_at'] !== 0 && $entry['expires_at'] < time()) {
            @unlink($file);
            return null;
        }

        return $entry['value'] ?? null;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * @param int $ttl seconds. Exactly 0 stores until the namespace is flushed;
     *                 a negative value is already expired, which is what a
     *                 caller passing a computed-and-elapsed TTL means.
     */
    public function put(string $key, mixed $value, int $ttl = 300): void
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0750, true);
        }

        $entry = [
            'expires_at' => $ttl === 0 ? 0 : time() + $ttl,
            'value'      => $value,
        ];

        // Write to a temporary file and rename, so a reader never sees a
        // half-written entry.
        $file = $this->path($key);
        $temp = $file . '.' . getmypid() . '.tmp';

        if (@file_put_contents($temp, serialize($entry), LOCK_EX) !== false) {
            @rename($temp, $file);
        }
    }

    /**
     * Returns the cached value, or runs the callback and caches its result.
     * A callback returning null is not cached, so a transient failure does not
     * get stored as an answer.
     */
    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();
        if ($value !== null) {
            $this->put($key, $value, $ttl);
        }

        return $value;
    }

    public function forget(string $key): void
    {
        @unlink($this->path($key));
    }

    public function flush(): void
    {
        foreach (glob($this->directory . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** Drops every namespace — used after an import changes the data. */
    public static function flushAll(): void
    {
        $root = rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/');

        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            foreach (glob($dir . '/*.cache') ?: [] as $file) {
                @unlink($file);
            }
        }

        foreach (glob($root . '/sitemaps/*.xml') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** @return array{namespaces:int,entries:int,bytes:int} */
    public static function stats(): array
    {
        $root = rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/');
        $namespaces = 0;
        $entries = 0;
        $bytes = 0;

        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $files = array_merge(glob($dir . '/*.cache') ?: [], glob($dir . '/*.xml') ?: []);
            if ($files !== []) {
                $namespaces++;
            }
            foreach ($files as $file) {
                $entries++;
                $bytes += (int) @filesize($file);
            }
        }

        return ['namespaces' => $namespaces, 'entries' => $entries, 'bytes' => $bytes];
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . sha1($key) . '.cache';
    }
}
