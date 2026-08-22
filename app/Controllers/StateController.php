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
            'sourceName'  => $this->sourceName($state),
            'adsense'     => $this->adsenseClient(),
        ]);

        $name = (string) $state['name'];

        $description = $name . ' की मंडियों के नवीनतम उपलब्ध भाव — जिला और फसल के अनुसार न्यूनतम, '
            . 'अधिकतम और मॉडल भाव।'
            . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।');

        $schema = $this->schema();
        if ($latestDate !== null) {
            $schema->dataset(
                $name . ' मंडी भाव',
                $description,
                Url::state($stateSlug),
                $latestDate,
                $latestDate,
                $name . ', India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => $this->seo->title('seo_title_state', ['state' => $name]),
            'description' => $description,
            'canonical'   => $this->canonical(Url::state($stateSlug)),
            'path'        => Url::state($stateSlug),
            'schema'      => $schema,
            'robots'      => $total === 0 ? 'noindex, follow' : ($page > 1 ? 'noindex, follow' : 'index, follow'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'मंडी भाव', 'url' => Url::allPrices()],
                ['label' => $name, 'url' => null],
            ],
        ], $content);
    }
}
