<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Request;
use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * /mandi-bhav/ — every mandi's latest prices, paginated and filterable
 * by state and crop (brief §30, §46).
 */
final class PriceListController extends BaseController
{
    public function handle(): string
    {
        // Filters are resolved against the database, so an unknown slug simply
        // drops the filter instead of producing an empty, indexable page.
        $stateSlug = (string) Request::get('state', '');
        $commoditySlug = (string) Request::get('commodity', '');

        $state = $stateSlug === '' ? null : $this->prices->stateBySlug($stateSlug);
        $commodity = $commoditySlug === '' ? null : $this->prices->commodityBySlug($commoditySlug);

        $scope = [];
        if ($state !== null) {
            $scope['state_id'] = (int) $state['id'];
        }
        if ($commodity !== null) {
            $scope['commodity_id'] = (int) $commodity['id'];
        }

        $isFiltered = $scope !== [];
        $latestDate = $this->prices->latestDateForScope($scope);

        $perPage = $this->perPage();
        $page = $this->currentPage();
        $offset = ($page - 1) * $perPage;

        $total = $latestDate === null ? 0 : $this->prices->countLatestPrices($latestDate, $scope);
        $rows = $latestDate === null ? [] : $this->prices->latestPrices($latestDate, $scope, $perPage, $offset);

        $filterParams = array_filter([
            'state'     => $state === null ? '' : $stateSlug,
            'commodity' => $commodity === null ? '' : $commoditySlug,
        ]);

        $content = $this->view->render('public.price-list', [
            'prices'      => $rows,
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'total'       => $total,
            'page'        => $page,
            'perPage'     => $perPage,
            'states'      => $this->prices->statesWithData(40),
            'commodities' => $this->prices->popularCommodities([], 40, 90),
            'filters'     => [
                'state'          => $stateSlug,
                'commodity'      => $commoditySlug,
                'state_name'     => $state === null ? '' : (string) $state['name'],
                'commodity_name' => $commodity === null ? '' : (string) $commodity['name'],
                'active'         => $isFiltered,
                'params'         => $filterParams,
            ],
            'adsense'     => $this->adsenseClient(),
        ]);

        $heading = 'मंडी भाव आज';
        if ($state !== null) {
            $heading = (string) $state['name'] . ' मंडी भाव आज';
        }
        if ($commodity !== null) {
            $heading = (string) $commodity['name'] . ' ' . $heading;
        }

        $description = 'भारत की मंडियों में उपलब्ध नवीनतम कृषि भाव की पूरी सूची'
            . ($latestDate === null ? '' : ' — भाव तिथि ' . Format::hindiDate($latestDate))
            . '। न्यूनतम, अधिकतम और मॉडल भाव के साथ।';

        $schema = $this->schema();
        if (!$isFiltered && $latestDate !== null) {
            $schema->dataset(
                'भारत — मंडी भाव सूची',
                $description,
                Url::allPrices(),
                $latestDate,
                $latestDate,
                'India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        // Filtered and paginated views are duplicates of the canonical listing,
        // so they are not offered for indexing and the canonical stays clean.
        $indexable = !$isFiltered && $page === 1 && $latestDate !== null;

        return $this->page([
            'title'       => $heading . ' — सभी राज्यों की मंडियों के ताजा भाव | ' . $this->seo->titleSuffix(),
            'description' => $description,
            'canonical'   => $this->canonical(Url::allPrices()),
            'path'        => Url::allPrices(),
            'robots'      => $indexable ? 'index, follow' : 'noindex, follow',
            'schema'      => $schema,
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'मंडी भाव', 'url' => null],
            ],
        ], $content);
    }
}
