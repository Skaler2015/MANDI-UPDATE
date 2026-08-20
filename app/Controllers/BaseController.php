<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Request;
use MandiUpdate\Core\View;
use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Str;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Models\PriceQueryRepository;
use MandiUpdate\Models\SeoPageRepository;
use MandiUpdate\Services\Seo\SchemaBuilder;
use MandiUpdate\Services\Seo\SeoSettings;

/**
 * Shared plumbing for the public controllers: the view, the read repository,
 * SEO settings, and the page shell with its metadata and structured data.
 */
abstract class BaseController
{
    protected View $view;
    protected PriceQueryRepository $prices;
    protected SeoSettings $seo;
    protected SeoPageRepository $seoPages;

    public function __construct(protected Database $db)
    {
        $this->view = new View((string) Config::get('app.paths.views'));
        $this->prices = new PriceQueryRepository($db);
        $this->seo = new SeoSettings($db);
        $this->seoPages = new SeoPageRepository($db);
    }

    /**
     * Wraps rendered content in the site shell.
     *
     * Metadata is generated from the page's own data, then any per-path
     * override an administrator saved in `seo_pages` is applied on top.
     *
     * @param array{
     *   title:string, description:string, canonical:string, path?:string,
     *   breadcrumbs?:list<array{label:string,url:string|null}>, robots?:string,
     *   schema?:SchemaBuilder
     * } $meta
     */
    protected function page(array $meta, string $content): string
    {
        $path = $meta['path'] ?? Request::path();
        $override = $this->seoPages->forPath($path);

        $title = $meta['title'];
        $description = $meta['description'];
        $canonical = $meta['canonical'];
        $robots = $meta['robots'] ?? 'index, follow';

        if ($override !== null) {
            $title = $this->overrideValue($override, 'title', $title);
            $description = $this->overrideValue($override, 'meta_description', $description);
            $canonical = $this->overrideValue($override, 'canonical_url', $canonical);

            if (($override['index_status'] ?? 'index') === 'noindex') {
                $robots = 'noindex, follow';
            }
        }

        $breadcrumbs = $meta['breadcrumbs'] ?? [];
        $schema = $meta['schema'] ?? new SchemaBuilder(Url::base());
        $schema->breadcrumbs($breadcrumbs, $canonical);

        return $this->view->render('public.layout', [
            'title'       => Str::limit($title, 120, ''),
            'description' => Str::limit($description, 300, ''),
            'canonical'   => $canonical,
            'breadcrumbs' => $breadcrumbs,
            'robots'      => $robots,
            'content'     => $content,
            'schema'      => $schema->render(),
            'site'        => [
                'name'           => $this->seo->siteName(),
                'tagline'        => $this->seo->tagline(),
                'footer_note'    => $this->seo->footerNote(),
                'social_image'   => $this->socialImage($override),
                'analytics_id'   => $this->seo->analyticsId(),
                'search_console' => $this->seo->searchConsoleToken(),
                'clarity_id'     => $this->seo->clarityId(),
                'adsense_client' => $this->seo->adsenseClient(),
                'query'          => Request::get('q', ''),
            ],
        ]);
    }

    /** @param array<string,mixed> $override */
    private function overrideValue(array $override, string $key, string $fallback): string
    {
        $value = $override[$key] ?? null;
        return is_string($value) && trim($value) !== '' ? $value : $fallback;
    }

    /** @param array<string,mixed>|null $override */
    private function socialImage(?array $override): string
    {
        $image = is_array($override) && is_string($override['og_image'] ?? null) && $override['og_image'] !== ''
            ? (string) $override['og_image']
            : $this->seo->socialImage();

        if ($image === '') {
            return '';
        }

        return str_starts_with($image, 'http') ? $image : Url::absolute($image);
    }

    /**
     * The name the feed published, when a Hindi name is being shown instead.
     *
     * Worth surfacing: it confirms which mandi a page is about for anyone who
     * knows it by its English name, and keeps that spelling on the page for
     * search engines. Returns null when the two are the same.
     *
     * @param array<string,mixed>|null $row a row from a *BySlug lookup
     */
    protected function sourceName(?array $row): ?string
    {
        if ($row === null) {
            return null;
        }

        $display = trim((string) ($row['name'] ?? ''));
        $source = trim((string) ($row['name_en'] ?? ''));

        return ($source !== '' && $source !== $display) ? $source : null;
    }

    protected function schema(): SchemaBuilder
    {
        return new SchemaBuilder(Url::base());
    }

    /**
     * Licence URL for structured data — empty unless an administrator has
     * confirmed the source licence and saved it.
     */
    protected function licenseUrl(): string
    {
        return $this->seo->repository()->get('data_license_url', '');
    }

    protected function adsenseClient(): ?string
    {
        $client = $this->seo->adsenseClient();
        return $client === '' ? null : $client;
    }

    /** Page size, honouring ?per= within the configured options (brief §46). */
    protected function perPage(): int
    {
        $options = (array) Config::get('app.pagination.options', [20, 50, 100]);
        $default = (int) Config::get('app.pagination.default', 50);
        $requested = Request::int('per', $default);

        return in_array($requested, array_map('intval', $options), true) ? $requested : $default;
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

        return 'उपलब्ध नवीनतम मंडी डेटा — भाव तिथि: ' . Format::hindiDate($priceDate);
    }
}
