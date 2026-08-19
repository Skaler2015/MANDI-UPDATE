<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * /mandi-bhav/ — every mandi's latest prices, paginated.
 */
final class PriceListController extends BaseController
{
    public function handle(): string
    {
        $latestDate = $this->prices->latestDate();
        $perPage = $this->perPage();
        $page = $this->currentPage();
        $offset = ($page - 1) * $perPage;

        $total = $latestDate === null ? 0 : $this->prices->countLatestPrices($latestDate);
        $rows = $latestDate === null ? [] : $this->prices->latestPrices($latestDate, [], $perPage, $offset);

        $content = $this->view->render('public.price-list', [
            'prices'     => $rows,
            'latestDate' => $latestDate,
            'freshness'  => $this->dataFreshness($latestDate),
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $perPage,
            'states'     => $this->prices->statesWithData(12),
            'adsense'    => $this->adsenseClient(),
        ]);

        return $this->page([
            'title'       => 'मंडी भाव आज — सभी राज्यों की मंडियों के ताजा भाव | MandiUpdate',
            'description' => 'भारत की मंडियों में उपलब्ध नवीनतम कृषि भाव की पूरी सूची'
                . ($latestDate === null ? '' : ' — भाव तिथि ' . Format::hindiDate($latestDate))
                . '। न्यूनतम, अधिकतम और मॉडल भाव के साथ।',
            'canonical'   => $this->canonical(Url::allPrices()),
            'robots'      => $latestDate === null ? 'noindex, follow' : ($page > 1 ? 'noindex, follow' : 'index, follow'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'मंडी भाव', 'url' => null],
            ],
        ], $content);
    }
}
