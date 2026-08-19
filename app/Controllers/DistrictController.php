<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

/**
 * /{state}/{district}/ — a district's mandis and latest prices (brief §10).
 */
final class DistrictController extends BaseController
{
    public function handle(string $stateSlug, string $districtSlug): string
    {
        $state = $this->prices->stateBySlug($stateSlug);
        if ($state === null) {
            return (new NotFoundController($this->db))->handle();
        }

        $district = $this->prices->districtBySlug((int) $state['id'], $districtSlug);
        if ($district === null) {
            return (new NotFoundController($this->db))->handle(Url::district($stateSlug, $districtSlug));
        }

        $districtId = (int) $district['id'];
        $latestDate = $this->prices->latestDateFor('district_id', $districtId);
        $perPage = $this->perPage();
        $page = $this->currentPage();
        $scope = ['district_id' => $districtId];

        $content = $this->view->render('public.district', [
            'state'       => $state,
            'district'    => $district,
            'latestDate'  => $latestDate,
            'freshness'   => $this->dataFreshness($latestDate),
            'prices'      => $latestDate === null ? [] : $this->prices->latestPrices($latestDate, $scope, $perPage, ($page - 1) * $perPage),
            'total'       => $latestDate === null ? 0 : $this->prices->countLatestPrices($latestDate, $scope),
            'page'        => $page,
            'perPage'     => $perPage,
            'markets'     => $this->prices->marketsForDistrict($districtId),
            'commodities' => $this->prices->popularCommodities($scope, 12),
            'adsense'     => $this->adsenseClient(),
        ]);

        $districtName = (string) $district['name'];
        $stateName = (string) $state['name'];

        $description = $districtName . ' (' . $stateName . ') की मंडियों के नवीनतम उपलब्ध कृषि भाव — '
            . 'फसल के अनुसार न्यूनतम, अधिकतम और मॉडल भाव।'
            . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।');

        $schema = $this->schema();
        if ($latestDate !== null) {
            $schema->dataset(
                $districtName . ' मंडी भाव',
                $description,
                Url::district($stateSlug, $districtSlug),
                $latestDate,
                $latestDate,
                $districtName . ', ' . $stateName . ', India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => $this->seo->title('seo_title_district', ['district' => $districtName, 'state' => $stateName]),
            'description' => $description,
            'canonical'   => $this->canonical(Url::district($stateSlug, $districtSlug)),
            'path'        => Url::district($stateSlug, $districtSlug),
            'schema'      => $schema,
            'robots'      => $latestDate === null ? 'noindex, follow' : ($page > 1 ? 'noindex, follow' : 'index, follow'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => $stateName, 'url' => Url::state($stateSlug)],
                ['label' => $districtName, 'url' => null],
            ],
        ], $content);
    }
}
