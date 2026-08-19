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
            'adsense'     => $this->adsenseClient(),
            'allPricesUrl' => Url::allPrices(),
        ]);

        return $this->page([
            'title'       => 'आज का मंडी भाव — भारत की मंडियों के ताजा भाव | MandiUpdate',
            'description' => 'भारत की प्रमुख मंडियों के नवीनतम उपलब्ध कृषि भाव — मंडी, जिला, राज्य और फसल के अनुसार '
                . 'न्यूनतम, अधिकतम और मॉडल भाव देखें।'
                . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।'),
            'canonical'   => $this->canonical('/'),
            'robots'      => $latestDate === null ? 'noindex, follow' : 'index, follow',
        ], $content);
    }
}
