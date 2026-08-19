<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * Homepage (brief §6, §7, §56).
 */
final class HomeController extends BaseController
{
    public function handle(): string
    {
        $latestDate = $this->prices->latestDate();

        $content = $this->view->render('public.home', [
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'prices'      => $latestDate === null ? [] : $this->prices->latestPrices($latestDate, [], 30),
            'states'      => $this->prices->statesWithData(12),
            'commodities' => $this->prices->popularCommodities([], 12),
            'stats'       => $this->prices->siteStats(),
            'intro'       => $this->seo->homeIntro(),
            'adsense'     => $this->adsenseClient(),
            'allPricesUrl' => Url::allPrices(),
        ]);

        $description = 'भारत की प्रमुख मंडियों के नवीनतम उपलब्ध कृषि भाव — मंडी, जिला, राज्य और फसल के अनुसार '
            . 'न्यूनतम, अधिकतम और मॉडल भाव देखें।'
            . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।');

        $schema = $this->schema()->website($this->seo->siteName(), $description);

        if ($latestDate !== null) {
            $schema->dataset(
                'भारत — आज का मंडी भाव',
                'भारत की मंडियों में ' . Format::hindiDate($latestDate) . ' को दर्ज कृषि उपज भाव।',
                '/',
                $latestDate,
                $latestDate,
                'India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => 'आज का मंडी भाव — भारत की मंडियों के ताजा भाव | ' . $this->seo->titleSuffix(),
            'description' => $description,
            'canonical'   => $this->canonical('/'),
            'path'        => '/',
            'robots'      => $latestDate === null ? 'noindex, follow' : 'index, follow',
            'schema'      => $schema,
        ], $content);
    }
}
