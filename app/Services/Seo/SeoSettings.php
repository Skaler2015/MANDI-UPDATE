<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Seo;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Models\SiteSettingsRepository;

/**
 * Resolves the SEO and site-identity values a page needs (brief §36).
 *
 * Order of precedence: what an administrator saved in `site_settings`, then the
 * value from `.env`/config, then a sensible built-in default. Nothing here is
 * required for the site to render — a fresh install with an empty database
 * still produces complete, valid metadata.
 */
final class SeoSettings
{
    public const TITLE_TEMPLATES = [
        'seo_title_state'            => '{state} मंडी भाव आज',
        'seo_title_district'         => '{district} मंडी भाव आज',
        'seo_title_market'           => '{market} मंडी भाव आज',
        'seo_title_market_commodity' => '{market} मंडी {commodity} भाव आज',
        'seo_title_commodity'        => '{commodity} मंडी भाव आज',
    ];

    private SiteSettingsRepository $settings;

    public function __construct(Database $db)
    {
        $this->settings = new SiteSettingsRepository($db);
    }

    public function siteName(): string
    {
        return $this->settings->get('site_name', (string) Config::get('app.name', 'MandiUpdate'));
    }

    public function tagline(): string
    {
        return $this->settings->get('site_tagline', (string) Config::get('app.tagline', ''));
    }

    /** Appended to page titles: "… | MandiUpdate". */
    public function titleSuffix(): string
    {
        return $this->settings->get('seo_title_suffix', $this->siteName());
    }

    public function defaultDescription(): string
    {
        return $this->settings->get(
            'seo_default_description',
            'भारत की मंडियों के नवीनतम उपलब्ध कृषि भाव — मंडी, जिला, राज्य और फसल के अनुसार।'
        );
    }

    public function homeIntro(): string
    {
        return $this->settings->get('home_intro', '');
    }

    public function footerNote(): string
    {
        return $this->settings->get('footer_note', '');
    }

    public function socialImage(): string
    {
        return $this->settings->get('seo_social_image', '');
    }

    public function analyticsId(): string
    {
        return $this->settings->get('analytics_id', (string) Config::get('app.analytics.google_analytics_id', ''));
    }

    public function searchConsoleVerification(): string
    {
        return $this->settings->get('search_console', (string) Config::get('app.analytics.search_console', ''));
    }

    public function clarityId(): string
    {
        return $this->settings->get('clarity_id', (string) Config::get('app.analytics.clarity_id', ''));
    }

    public function adsenseClient(): string
    {
        return $this->settings->get('adsense_client', (string) Config::get('app.analytics.adsense_client_id', ''));
    }

    /**
     * Fills a title template.
     *
     * @param array<string,string> $values e.g. ['market' => 'Sikar', 'commodity' => 'Mustard']
     */
    public function title(string $templateKey, array $values): string
    {
        $template = $this->settings->get($templateKey, self::TITLE_TEMPLATES[$templateKey] ?? '');

        $filled = str_replace(
            array_map(static fn (string $k): string => '{' . $k . '}', array_keys($values)),
            array_values($values),
            $template
        );

        // A template an administrator left with an unfilled placeholder must not
        // reach the page as a literal "{state}".
        $filled = trim((string) preg_replace('/\{[a-z_]+\}/', '', $filled));
        $filled = trim((string) preg_replace('/\s{2,}/', ' ', $filled));

        return ($filled === '' ? $this->siteName() : $filled) . ' | ' . $this->titleSuffix();
    }

    public function repository(): SiteSettingsRepository
    {
        return $this->settings;
    }
}
