<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * /{state}/{district}/{market}-mandi/ — one mandi (brief §11).
 */
final class MarketController extends BaseController
{
    public function handle(string $stateSlug, string $districtSlug, string $marketSegment): string
    {
        $state = $this->prices->stateBySlug($stateSlug);
        if ($state === null) {
            return (new NotFoundController($this->db))->handle();
        }

        $district = $this->prices->districtBySlug((int) $state['id'], $districtSlug);
        if ($district === null) {
            return (new NotFoundController($this->db))->handle();
        }

        $market = $this->prices->marketBySlug((int) $district['id'], Url::marketSlugCandidates($marketSegment));
        if ($market === null) {
            return (new NotFoundController($this->db))->handle();
        }

        $marketId = (int) $market['id'];
        $latestDate = $this->prices->latestDateFor('market_id', $marketId);
        $scope = ['market_id' => $marketId];

        $content = $this->view->render('public.market', [
            'state'       => $state,
            'district'    => $district,
            'market'      => $market,
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'prices'      => $latestDate === null ? [] : $this->prices->latestPrices($latestDate, $scope, 200),
            'crops'       => $latestDate === null ? [] : $this->prices->commoditiesForMarketOnDate($marketId, $latestDate),
            'recentDates' => $this->prices->recentDatesForMarket($marketId, 10),
            'nearby'      => $this->prices->nearbyMarkets((int) $state['id'], (int) $district['id'], $marketId, 10),
            'adsense'     => $this->adsenseClient(),
        ]);

        $marketName = (string) $market['name'];

        return $this->page([
            'title'       => $marketName . ' मंडी भाव आज — ' . (string) $district['name'] . ', ' . (string) $state['name'] . ' | MandiUpdate',
            'description' => $marketName . ' मंडी में उपलब्ध नवीनतम कृषि भाव — फसल, किस्म और ग्रेड के अनुसार '
                . 'न्यूनतम, अधिकतम, मॉडल भाव और आवक।'
                . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।'),
            'canonical'   => $this->canonical(Url::market($stateSlug, $districtSlug, (string) $market['slug'])),
            'robots'      => $latestDate === null ? 'noindex, follow' : 'index, follow',
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => (string) $state['name'], 'url' => Url::state($stateSlug)],
                ['label' => (string) $district['name'], 'url' => Url::district($stateSlug, $districtSlug)],
                ['label' => $marketName . ' मंडी', 'url' => null],
            ],
        ], $content);
    }
}
