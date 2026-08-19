<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * /{state}/ — one state's mandis and latest prices (brief §9).
 */
final class StateController extends BaseController
{
    public function handle(string $stateSlug): string
    {
        $state = $this->prices->stateBySlug($stateSlug);

        if ($state === null) {
            return (new NotFoundController($this->db))->handle('/' . $stateSlug . '/');
        }

        $stateId = (int) $state['id'];
        $latestDate = $this->prices->latestDateFor('state_id', $stateId);
        $perPage = $this->perPage();
        $page = $this->currentPage();

        $scope = ['state_id' => $stateId];
        $total = $latestDate === null ? 0 : $this->prices->countLatestPrices($latestDate, $scope);

        $content = $this->view->render('public.state', [
            'state'       => $state,
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'prices'      => $latestDate === null ? [] : $this->prices->latestPrices($latestDate, $scope, $perPage, ($page - 1) * $perPage),
            'total'       => $total,
            'page'        => $page,
            'perPage'     => $perPage,
            'districts'   => $this->prices->districtsForState($stateId),
            'markets'     => $this->prices->popularMarkets($stateId, 12),
            'commodities' => $this->prices->popularCommodities($scope, 12),
            'adsense'     => $this->adsenseClient(),
        ]);

        $name = (string) $state['name'];

        return $this->page([
            'title'       => $name . ' मंडी भाव आज — सभी मंडियों के ताजा भाव | MandiUpdate',
            'description' => $name . ' की मंडियों के नवीनतम उपलब्ध भाव — जिला और फसल के अनुसार न्यूनतम, '
                . 'अधिकतम और मॉडल भाव।'
                . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।'),
            'canonical'   => $this->canonical(Url::state($stateSlug)),
            'robots'      => $total === 0 ? 'noindex, follow' : ($page > 1 ? 'noindex, follow' : 'index, follow'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'मंडी भाव', 'url' => Url::allPrices()],
                ['label' => $name, 'url' => null],
            ],
        ], $content);
    }
}
