<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Database;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Services\Seo\SitemapGenerator;

/**
 * Serves /sitemap.xml, /sitemaps/{section}.xml and /robots.txt (brief §26, §27).
 *
 * robots.txt is generated rather than a static file so the Sitemap line always
 * points at the site's real domain (APP_URL), whatever it is deployed as.
 */
final class SitemapController
{
    private SitemapGenerator $generator;

    public function __construct(private readonly Database $db)
    {
        $this->generator = new SitemapGenerator($db);
    }

    public function index(): void
    {
        $this->emitXml($this->generator->indexXml());
    }

    public function section(string $section): void
    {
        $xml = $this->generator->sectionXml($section);

        if ($xml === null) {
            if (!headers_sent()) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo "Sitemap not found.\n";
            return;
        }

        $this->emitXml($xml);
    }

    public function robots(): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
        }

        $lines = [
            '# MandiUpdate — robots.txt',
            '# Price pages are crawlable; the admin panel and internal endpoints are not.',
            '',
            'User-agent: *',
            'Allow: /',
            '',
            'Disallow: /admin/',
            'Disallow: /admin',
            'Disallow: /cron/',
            'Disallow: /api/',
            'Disallow: /login',
            '',
            '# Filtered, sorted and paginated views duplicate the canonical pages.',
            'Disallow: /*?q=',
            'Disallow: /*?search=',
            'Disallow: /*?page=',
            'Disallow: /*?per=',
            'Disallow: /*?sort=',
            'Disallow: /*?state=',
            'Disallow: /*?commodity=',
            'Disallow: /*?range=',
            '',
            'Sitemap: ' . Url::absolute('/sitemap.xml'),
        ];

        echo implode("\n", $lines) . "\n";
    }

    private function emitXml(string $xml): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/xml; charset=utf-8');
            header('X-Robots-Tag: noindex');
            header('Cache-Control: public, max-age=3600');
        }

        echo $xml;
    }
}
