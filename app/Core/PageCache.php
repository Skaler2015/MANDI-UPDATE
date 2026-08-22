<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Full-page cache for public GET requests (brief §31).
 *
 * A price page is identical for every visitor between imports, so rendering it
 * per request is pure waste. A cache hit skips routing, every query and the
 * whole template pass.
 *
 * Rules:
 *   - GET only, HTTP 200 only, public pages only (never /admin, /api, /cron);
 *   - only a known set of query parameters is cached, so a crawler appending
 *     junk parameters cannot fill the disk with variants;
 *   - the cache is dropped whenever an import writes new prices;
 *   - enabled in production by default; local and staging always render fresh,
 *     because a stale page while developing costs more than it saves.
 *
 * Conditional requests are answered too: an ETag and Last-Modified go out with
 * every cacheable page, so a repeat visitor gets a 304 and no body at all.
 */
final class PageCache
{
    /** Query parameters that legitimately change a page's content. */
    private const CACHEABLE_PARAMS = ['page', 'per', 'range', 'state', 'commodity'];

    private const NEVER_CACHE_PREFIXES = ['/admin', '/api/', '/cron/'];

    private Cache $store;

    public function __construct()
    {
        $this->store = new Cache('pages');
    }

    public function enabled(): bool
    {
        if ((int) Config::get('app.cache.page_ttl', 0) <= 0) {
            return false;
        }

        return Config::get('app.env') === 'production' || (bool) Config::get('app.cache.force', false);
    }

    public function ttl(): int
    {
        return max(0, (int) Config::get('app.cache.page_ttl', 300));
    }

    /** @param array<string,mixed> $query */
    public function isCacheable(string $method, string $path, array $query): bool
    {
        if (!$this->enabled() || strtoupper($method) !== 'GET') {
            return false;
        }

        foreach (self::NEVER_CACHE_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return false;
            }
        }

        // Any unexpected parameter means "do not cache" rather than "cache under
        // a new key" — that is what keeps the variant count bounded.
        foreach (array_keys($query) as $key) {
            if (!in_array((string) $key, self::CACHEABLE_PARAMS, true)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string,mixed> $query */
    public function key(string $path, array $query): string
    {
        $filtered = [];
        foreach (self::CACHEABLE_PARAMS as $param) {
            if (isset($query[$param]) && is_scalar($query[$param])) {
                $filtered[$param] = (string) $query[$param];
            }
        }
        ksort($filtered);

        return $path . '?' . http_build_query($filtered);
    }

    /** @return array{html:string,created_at:int,nonce:string}|null */
    public function get(string $key): ?array
    {
        $entry = $this->store->get($key);

        return is_array($entry) && isset($entry['html'], $entry['created_at'])
            ? [
                'html'       => (string) $entry['html'],
                'created_at' => (int) $entry['created_at'],
                'nonce'      => (string) ($entry['nonce'] ?? ''),
            ]
            : null;
    }

    public function put(string $key, string $html): void
    {
        // The nonce travels with the HTML: a cache hit must be served under the
        // same policy value that is embedded in the markup.
        $this->store->put(
            $key,
            ['html' => $html, 'created_at' => time(), 'nonce' => Security::nonce()],
            $this->ttl()
        );
    }

    public function flush(): void
    {
        $this->store->flush();
    }

    /**
     * Sends caching headers and, when the client already has this exact
     * version, returns true after emitting a 304 with no body.
     */
    public function sendHeaders(string $html, int $createdAt): bool
    {
        if (headers_sent()) {
            return false;
        }

        $etag = '"' . substr(sha1($html), 0, 32) . '"';
        $lastModified = gmdate('D, d M Y H:i:s', $createdAt) . ' GMT';

        header('Cache-Control: public, max-age=' . $this->ttl());
        header('ETag: ' . $etag);
        header('Last-Modified: ' . $lastModified);
        header('Vary: Accept-Encoding');

        $ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        $ifModifiedSince = trim((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));

        if (($ifNoneMatch !== '' && $ifNoneMatch === $etag)
            || ($ifModifiedSince !== '' && strtotime($ifModifiedSince) >= $createdAt)
        ) {
            http_response_code(304);
            return true;
        }

        return false;
    }
}
