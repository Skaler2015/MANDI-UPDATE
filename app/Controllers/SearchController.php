<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\RateLimiter;
use MandiUpdate\Core\Request;
use MandiUpdate\Helpers\Str;
use MandiUpdate\Helpers\Url;

/**
 * Site search (brief §8).
 *
 * Everything is answered from MySQL. The external API is never touched by a
 * visitor request — it is reached only by the importer.
 */
final class SearchController extends BaseController
{
    public function handle(): string
    {
        $query = Str::limit((string) Request::get('q', ''), 80, '');

        // Search hits the database on every request and cannot be page-cached,
        // so it is rate-limited per IP.
        $throttled = $query !== '' && !(new RateLimiter())->hit('search:' . Request::ip(), 60, 60);
        $results = ($query === '' || $throttled) ? [] : $this->prices->search($query, 30);

        $content = $this->view->render('public.search', [
            'query'     => $query,
            'results'   => $results,
            'states'    => $this->prices->statesWithData(12),
            'throttled' => $throttled,
        ]);

        return $this->page([
            'title'       => $query === '' ? 'खोजें — MandiUpdate' : '"' . $query . '" — खोज परिणाम | MandiUpdate',
            'description' => 'मंडी, जिला, राज्य या फसल के नाम से खोजें और नवीनतम उपलब्ध मंडी भाव देखें।',
            'canonical'   => $this->canonical('/search/'),
            'robots'      => 'noindex, follow', // search result pages are not landing pages
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'खोज', 'url' => null],
            ],
        ], $content);
    }

    /**
     * JSON suggestions for the header search box.
     *
     * Internal endpoint: same-origin, no key, database-only, and capped so it
     * cannot be used to page through the whole taxonomy.
     */
    public function suggest(): void
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: public, max-age=60');
        }

        $query = Str::limit((string) Request::get('q', ''), 60, '');

        if (mb_strlen($query, 'UTF-8') < 2) {
            echo json_encode(['results' => []]);
            return;
        }

        // Type-ahead fires several times per search, so the ceiling is higher
        // than the search page's — but it is still a ceiling.
        if (!(new RateLimiter())->hit('suggest:' . Request::ip(), 120, 60)) {
            if (!headers_sent()) {
                http_response_code(429);
            }
            echo json_encode(['results' => [], 'error' => 'rate_limited']);
            return;
        }

        $results = [];
        foreach ($this->prices->search($query, 8) as $row) {
            $results[] = [
                'label'   => (string) $row['name'],
                'type'    => (string) $row['type'],
                'context' => $this->context($row),
                'url'     => $this->urlFor($row),
            ];
        }

        echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string,mixed> $row */
    private function context(array $row): string
    {
        return match ((string) $row['type']) {
            'market'    => trim((string) $row['district_name'] . ', ' . (string) $row['state_name'], ', '),
            'district'  => (string) $row['state_name'],
            'commodity' => 'फसल',
            default     => 'राज्य',
        };
    }

    /** @param array<string,mixed> $row */
    private function urlFor(array $row): string
    {
        return match ((string) $row['type']) {
            'market'    => Url::market((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['slug']),
            'district'  => Url::district((string) $row['state_slug'], (string) $row['slug']),
            'commodity' => Url::commodity((string) $row['slug']),
            default     => Url::state((string) $row['slug']),
        };
    }
}
