<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Seo;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Models\SitemapRepository;

/**
 * Sitemap index and section sitemaps (brief §26).
 *
 * Sections: static, states, districts, mandis, commodities, prices.
 * `prices` (mandi + crop pages) is the only one that can grow large, so it is
 * chunked at 20,000 URLs — well inside the 50,000 / 50 MB protocol limits — and
 * only covers pairs seen in the recent window.
 *
 * Output is cached on disk; the cache is keyed by section and expires, so a new
 * import shows up without anyone regenerating anything by hand, while a crawler
 * hitting the sitemap repeatedly does not re-run the queries each time.
 */
final class SitemapGenerator
{
    private const CHUNK_SIZE = 20000;
    private const RECENT_DAYS = 120;

    private SitemapRepository $repository;

    public function __construct(
        Database $db,
        private readonly int $cacheTtlSeconds = 21600, // 6 hours
    ) {
        $this->repository = new SitemapRepository($db);
    }

    /** Section names this generator can produce, excluding chunk suffixes. */
    public function sections(): array
    {
        return ['static', 'states', 'districts', 'mandis', 'commodities', 'prices'];
    }

    public function indexXml(): string
    {
        return $this->cached('index', function (): string {
            $lastmod = $this->repository->latestDate();
            $entries = [];

            foreach (['static', 'states', 'districts', 'mandis', 'commodities'] as $section) {
                $entries[] = ['loc' => Url::absolute('/sitemaps/' . $section . '.xml'), 'lastmod' => $lastmod];
            }

            $chunks = max(1, (int) ceil($this->repository->countMarketCommodities(self::RECENT_DAYS) / self::CHUNK_SIZE));
            for ($i = 1; $i <= $chunks; $i++) {
                $entries[] = [
                    'loc'     => Url::absolute('/sitemaps/prices' . ($i === 1 ? '' : '-' . $i) . '.xml'),
                    'lastmod' => $lastmod,
                ];
            }

            $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
            foreach ($entries as $entry) {
                $xml[] = '  <sitemap>';
                $xml[] = '    <loc>' . $this->escape($entry['loc']) . '</loc>';
                if ($entry['lastmod'] !== null) {
                    $xml[] = '    <lastmod>' . $this->escape($entry['lastmod']) . '</lastmod>';
                }
                $xml[] = '  </sitemap>';
            }
            $xml[] = '</sitemapindex>';

            return implode("\n", $xml);
        });
    }

    /**
     * One section sitemap. `$section` may carry a chunk suffix ("prices-2").
     * Returns null for an unknown section, which the controller turns into a 404.
     */
    public function sectionXml(string $section): ?string
    {
        $chunk = 1;
        if (preg_match('/^([a-z]+)-(\d{1,3})$/', $section, $matches) === 1) {
            $section = $matches[1];
            $chunk = max(1, (int) $matches[2]);
        }

        if (!in_array($section, $this->sections(), true)) {
            return null;
        }

        return $this->cached($section . '-' . $chunk, function () use ($section, $chunk): string {
            return $this->renderUrlSet($this->urlsFor($section, $chunk));
        });
    }

    /**
     * @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string}>
     */
    private function urlsFor(string $section, int $chunk): array
    {
        $offset = ($chunk - 1) * self::CHUNK_SIZE;

        return match ($section) {
            'static' => $this->staticUrls(),

            'states' => array_map(
                fn (array $row): array => $this->url(Url::state((string) $row['slug']), $row['lastmod'], 'daily', '0.8'),
                $this->repository->states()
            ),

            'districts' => array_map(
                fn (array $row): array => $this->url(
                    Url::district((string) $row['state_slug'], (string) $row['slug']),
                    $row['lastmod'],
                    'daily',
                    '0.7'
                ),
                $this->repository->districts()
            ),

            'mandis' => array_map(
                fn (array $row): array => $this->url(
                    Url::market((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['slug']),
                    $row['lastmod'],
                    'daily',
                    '0.9'
                ),
                $this->repository->markets(self::CHUNK_SIZE, $offset)
            ),

            'commodities' => array_map(
                fn (array $row): array => $this->url(Url::commodity((string) $row['slug']), $row['lastmod'], 'daily', '0.7'),
                $this->repository->commodities()
            ),

            'prices' => array_map(
                fn (array $row): array => $this->url(
                    Url::marketCommodity(
                        (string) $row['state_slug'],
                        (string) $row['district_slug'],
                        (string) $row['market_slug'],
                        (string) $row['slug']
                    ),
                    $row['lastmod'],
                    'daily',
                    '0.8'
                ),
                $this->repository->marketCommodities(self::RECENT_DAYS, self::CHUNK_SIZE, $offset)
            ),

            default => [],
        };
    }

    /** @return list<array{loc:string,lastmod:?string,changefreq:string,priority:string}> */
    private function staticUrls(): array
    {
        $lastmod = $this->repository->latestDate();

        $urls = [
            $this->url('/', $lastmod, 'hourly', '1.0'),
            $this->url('/mandi-bhav/', $lastmod, 'hourly', '0.9'),
            $this->url('/states/', $lastmod, 'daily', '0.6'),
            $this->url('/commodities/', $lastmod, 'daily', '0.6'),
        ];

        // Legal pages change rarely and carry no price data.
        foreach (['about-us', 'contact', 'privacy-policy', 'terms-and-conditions', 'disclaimer', 'data-source'] as $slug) {
            $urls[] = $this->url('/' . $slug . '/', null, 'yearly', '0.3');
        }

        return $urls;
    }

    /** @return array{loc:string,lastmod:?string,changefreq:string,priority:string} */
    private function url(string $path, ?string $lastmod, string $changefreq, string $priority): array
    {
        return [
            'loc'        => Url::absolute($path),
            'lastmod'    => $lastmod,
            'changefreq' => $changefreq,
            'priority'   => $priority,
        ];
    }

    /** @param list<array{loc:string,lastmod:?string,changefreq:string,priority:string}> $urls */
    private function renderUrlSet(array $urls): string
    {
        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($urls as $url) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>' . $this->escape($url['loc']) . '</loc>';
            if ($url['lastmod'] !== null) {
                $xml[] = '    <lastmod>' . $this->escape((string) $url['lastmod']) . '</lastmod>';
            }
            $xml[] = '    <changefreq>' . $url['changefreq'] . '</changefreq>';
            $xml[] = '    <priority>' . $url['priority'] . '</priority>';
            $xml[] = '  </url>';
        }

        $xml[] = '</urlset>';

        return implode("\n", $xml);
    }

    /** Disk cache. A generation failure is never cached. */
    private function cached(string $key, callable $generate): string
    {
        $dir = rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/') . '/sitemaps';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $file = $dir . '/' . preg_replace('/[^a-z0-9-]/', '', $key) . '.xml';

        if ($this->cacheTtlSeconds > 0 && is_file($file) && (time() - (int) filemtime($file)) < $this->cacheTtlSeconds) {
            $cached = @file_get_contents($file);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $xml = (string) $generate();

        if ($this->cacheTtlSeconds > 0) {
            @file_put_contents($file, $xml, LOCK_EX);
        }

        return $xml;
    }

    /** Clears every cached sitemap — called after an import writes new data. */
    public static function clearCache(): void
    {
        $dir = rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/') . '/sitemaps';

        foreach (glob($dir . '/*.xml') ?: [] as $file) {
            @unlink($file);
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
