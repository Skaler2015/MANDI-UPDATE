<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Request;
use MandiUpdate\Core\View;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Models\PriceQueryRepository;

/**
 * Shared plumbing for the public controllers: the view, the read repository,
 * and the page shell with its SEO metadata.
 */
abstract class BaseController
{
    protected View $view;
    protected PriceQueryRepository $prices;

    public function __construct(protected Database $db)
    {
        $this->view = new View((string) Config::get('app.paths.views'));
        $this->prices = new PriceQueryRepository($db);
    }

    /**
     * Wraps rendered content in the site shell.
     *
     * @param array{
     *   title:string, description:string, canonical:string,
     *   breadcrumbs?:list<array{label:string,url:string|null}>, robots?:string
     * } $meta
     */
    protected function page(array $meta, string $content): string
    {
        return $this->view->render('public.layout', [
            'title'       => $meta['title'],
            'description' => $meta['description'],
            'canonical'   => $meta['canonical'],
            'breadcrumbs' => $meta['breadcrumbs'] ?? [],
            'robots'      => $meta['robots'] ?? 'index, follow',
            'content'     => $content,
            'site'        => [
                'analytics_id'   => Config::get('app.analytics.google_analytics_id', ''),
                'search_console' => Config::get('app.analytics.search_console', ''),
                'adsense_client' => Config::get('app.analytics.adsense_client_id', ''),
                'query'          => Request::get('q', ''),
            ],
        ]);
    }

    protected function adsenseClient(): ?string
    {
        $client = (string) Config::get('app.analytics.adsense_client_id', '');
        return $client === '' ? null : $client;
    }

    /** Page size, honouring ?per= within the configured options (brief §46). */
    protected function perPage(): int
    {
        $options = (array) Config::get('app.pagination.options', [20, 50, 100]);
        $default = (int) Config::get('app.pagination.default', 50);
        $requested = Request::int('per', $default);

        return in_array($requested, $options, true) ? $requested : $default;
    }

    protected function currentPage(): int
    {
        return Request::int('page', 1, 1, 10000);
    }

    protected function canonical(string $path): string
    {
        return Url::absolute($path);
    }

    /**
     * "अंतिम अपडेट" line shown on every price page (brief §42).
     * Reports the data's own date — never the words "live".
     */
    protected function dataFreshness(?string $priceDate): string
    {
        if ($priceDate === null) {
            return 'अभी कोई भाव उपलब्ध नहीं';
        }

        return 'उपलब्ध नवीनतम मंडी डेटा — भाव तिथि: ' . \MandiUpdate\Helpers\Format::hindiDate($priceDate);
    }
}
