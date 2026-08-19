<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

use MandiUpdate\Controllers\CommodityController;
use MandiUpdate\Controllers\DirectoryController;
use MandiUpdate\Controllers\DistrictController;
use MandiUpdate\Controllers\HomeController;
use MandiUpdate\Controllers\MarketCommodityController;
use MandiUpdate\Controllers\MarketController;
use MandiUpdate\Controllers\NotFoundController;
use MandiUpdate\Controllers\PriceListController;
use MandiUpdate\Controllers\SearchController;
use MandiUpdate\Controllers\SitemapController;
use MandiUpdate\Controllers\StateController;
use MandiUpdate\Controllers\StaticPageController;
use Throwable;

/**
 * Public router (brief §25).
 *
 * Fixed paths are matched first; anything left is read as
 * state / district / market / commodity and resolved against the database.
 * Slugs are validated before they reach a query, so a hand-crafted URL cannot
 * push anything unexpected into a lookup.
 */
final class Router
{
    /** http_response_code() returns false in CLI; treat that as a 200. */
    private function responseCode(): int
    {
        $code = http_response_code();
        return is_int($code) ? $code : 200;
    }

    private const STATIC_ROUTES = [
        ''             => 'home',
        'mandi-bhav'   => 'prices',
        'states'       => 'states',
        'commodities'  => 'commodities',
        'search'       => 'search',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public function dispatch(string $path): void
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn (string $s): bool => $s !== ''));

        $cache = new PageCache();
        $cacheable = $cache->isCacheable(Request::method(), $path, $_GET);
        $key = $cacheable ? $cache->key($path, $_GET) : '';

        if ($cacheable) {
            $hit = $cache->get($key);

            if ($hit !== null) {
                // The cached HTML carries the nonce it was rendered with, so
                // the policy must name that same value.
                if (($hit['nonce'] ?? '') !== '') {
                    Security::setNonce((string) $hit['nonce']);
                }

                ContentSecurityPolicy::send($this->db);

                if (!headers_sent()) {
                    header('X-Cache: HIT');
                }

                // A conditional request gets a 304 and no body at all.
                if ($cache->sendHeaders($hit['html'], $hit['created_at'])) {
                    return;
                }

                echo $hit['html'];
                return;
            }
        }

        // Fixes the nonce for this response before anything renders with it.
        ContentSecurityPolicy::send($this->db);

        try {
            $html = $this->route($segments, $path);

            // Only a complete, successful HTML response is worth storing.
            if ($cacheable && $html !== '' && $this->responseCode() === 200) {
                $cache->put($key, $html);

                if (!headers_sent()) {
                    header('X-Cache: MISS');
                }
                $cache->sendHeaders($html, time());
            }

            echo $html;
        } catch (Throwable $e) {
            // A page must never die on a database or query error (brief §41).
            Logger::error('web', 'Request failed: ' . $e->getMessage(), ['path' => $path]);

            if (!headers_sent()) {
                http_response_code(503);
            }

            echo $this->serviceUnavailable($e);
        }
    }

    /** @param list<string> $segments */
    private function route(array $segments, string $path): string
    {
        $first = $segments[0] ?? '';

        if (count($segments) <= 1 && isset(self::STATIC_ROUTES[$first])) {
            return match (self::STATIC_ROUTES[$first]) {
                'home'        => (new HomeController($this->db))->handle(),
                'prices'      => (new PriceListController($this->db))->handle(),
                'states'      => (new DirectoryController($this->db))->states(),
                'commodities' => (new DirectoryController($this->db))->commodities(),
                'search'      => (new SearchController($this->db))->handle(),
                default       => (new NotFoundController($this->db))->handle($path),
            };
        }

        // Internal JSON endpoint for the search box.
        if ($first === 'api' && ($segments[1] ?? '') === 'suggest') {
            (new SearchController($this->db))->suggest();
            return '';
        }

        // robots.txt and the sitemaps are generated, not static files, so they
        // always carry the deployment's real domain.
        if (count($segments) === 1 && $first === 'robots.txt') {
            (new SitemapController($this->db))->robots();
            return '';
        }

        if (count($segments) === 1 && $first === 'sitemap.xml') {
            (new SitemapController($this->db))->index();
            return '';
        }

        if (count($segments) === 2
            && $first === 'sitemaps'
            && preg_match('/^([a-z]+(?:-\d{1,3})?)\.xml$/', $segments[1], $matches) === 1
        ) {
            (new SitemapController($this->db))->section($matches[1]);
            return '';
        }

        if (count($segments) === 1 && StaticPageController::exists($first)) {
            return (new StaticPageController($this->db))->handle($first);
        }

        if ($first === 'commodity' && count($segments) === 2 && $this->isSlug($segments[1])) {
            return (new CommodityController($this->db))->handle($segments[1]);
        }

        foreach ($segments as $segment) {
            if (!$this->isSlug($segment)) {
                return (new NotFoundController($this->db))->handle($path);
            }
        }

        return match (count($segments)) {
            1       => (new StateController($this->db))->handle($segments[0]),
            2       => (new DistrictController($this->db))->handle($segments[0], $segments[1]),
            3       => (new MarketController($this->db))->handle($segments[0], $segments[1], $segments[2]),
            4       => (new MarketCommodityController($this->db))->handle($segments[0], $segments[1], $segments[2], $segments[3]),
            default => (new NotFoundController($this->db))->handle($path),
        };
    }

    /**
     * Slugs are lowercase letters (any script), digits and hyphens. Anything
     * else is a 404 before it reaches the database.
     */
    private function isSlug(string $segment): bool
    {
        return $segment !== ''
            && mb_strlen($segment, 'UTF-8') <= 190
            && preg_match('/^[\p{L}\p{N}][\p{L}\p{N}-]*$/u', $segment) === 1;
    }

    private function serviceUnavailable(Throwable $e): string
    {
        // The cause is shown only with APP_DEBUG on — never to a visitor.
        $detail = Config::get('app.debug', false)
            ? '<pre>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
            : '';

        return '<!DOCTYPE html><html lang="hi"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>सेवा अस्थायी रूप से अनुपलब्ध</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head><body>'
            . '<main class="wrap"><section class="card"><h1>सेवा अस्थायी रूप से अनुपलब्ध</h1>'
            . '<p>कृपया कुछ देर बाद पुनः प्रयास करें।</p>'
            . '<p><a href="/">होम पेज</a></p>' . $detail . '</section></main></body></html>';
    }
}
