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

        $recentDates = $this->prices->recentDatesForMarket($marketId, 10);

        $content = $this->view->render('public.market', [
            'state'       => $state,
            'district'    => $district,
            'market'      => $market,
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'prices'      => $latestDate === null ? [] : $this->prices->latestPrices($latestDate, $scope, 200),
            'crops'       => $latestDate === null ? [] : $this->prices->commoditiesForMarketOnDate($marketId, $latestDate),
            'recentDates' => $recentDates,
            'nearby'      => $this->prices->nearbyMarkets((int) $state['id'], (int) $district['id'], $marketId, 10),
            'sourceName'  => $this->sourceName($market),
            'adsense'     => $this->adsenseClient(),
        ]);

        $marketName = (string) $market['name'];

        $sourceName = $this->sourceName($market);

        $description = $marketName . ' मंडी'
            . ($sourceName === null ? '' : ' (' . $sourceName . ')')
            . ' में उपलब्ध नवीनतम कृषि भाव — फसल, किस्म और ग्रेड के अनुसार '
            . 'न्यूनतम, अधिकतम, मॉडल भाव और आवक।'
            . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।');

        // Temporal coverage spans the dates actually held for this mandi.
        $dates = array_map(static fn (array $row): string => (string) $row['price_date'], $recentDates);

        $schema = $this->schema();
        if ($latestDate !== null) {
            $schema->dataset(
                $marketName . ' मंडी भाव',
                $description,
                Url::market($stateSlug, $districtSlug, (string) $market['slug']),
                $dates === [] ? $latestDate : (string) min($dates),
                $dates === [] ? $latestDate : (string) max($dates),
                $marketName . ', ' . (string) $district['name'] . ', ' . (string) $state['name'] . ', India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => $this->seo->title('seo_title_market', [
                'market'   => $marketName,
                'district' => (string) $district['name'],
                'state'    => (string) $state['name'],
            ]),
            'description' => $description,
            'canonical'   => $this->canonical(Url::market($stateSlug, $districtSlug, (string) $market['slug'])),
            'path'        => Url::market($stateSlug, $districtSlug, (string) $market['slug']),
            'schema'      => $schema,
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
