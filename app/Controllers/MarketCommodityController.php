<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Request;
use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Trend;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Services\Chart\SvgLineChart;

/**
 * /{state}/{district}/{market}-mandi/{commodity}/ — one crop in one mandi,
 * with its price history (brief §12, §13, §14).
 */
final class MarketCommodityController extends BaseController
{
    /** Selectable history windows, in days. */
    private const RANGES = [
        '7'   => 'पिछले 7 दिन',
        '15'  => 'पिछले 15 दिन',
        '30'  => 'पिछले 30 दिन',
        '90'  => 'पिछले 3 महीने',
        '180' => 'पिछले 6 महीने',
        '365' => 'पिछले 1 वर्ष',
    ];

    /**
     * "Sikar / Mustard" — the source names, when Hindi ones are being shown.
     *
     * @param array<string,mixed> $market
     * @param array<string,mixed> $commodity
     */
    private function sourceNamePair(array $market, array $commodity): ?string
    {
        $parts = array_filter([$this->sourceName($market), $this->sourceName($commodity)]);

        return $parts === [] ? null : implode(' / ', $parts);
    }

    public function handle(string $stateSlug, string $districtSlug, string $marketSegment, string $commoditySlug): string
    {
        $state = $this->prices->stateBySlug($stateSlug);
        $district = $state === null ? null : $this->prices->districtBySlug((int) $state['id'], $districtSlug);
        $market = $district === null ? null : $this->prices->marketBySlug((int) $district['id'], Url::marketSlugCandidates($marketSegment));
        $commodity = $this->prices->commodityBySlug($commoditySlug);

        if ($state === null || $district === null || $market === null || $commodity === null) {
            return (new NotFoundController($this->db))->handle();
        }

        $marketId = (int) $market['id'];
        $commodityId = (int) $commodity['id'];

        // PHP turns numeric-string array keys into integers, so the allow-list
        // has to be cast back to strings for Request::enum's strict comparison.
        $allowedRanges = array_map('strval', array_keys(self::RANGES));
        $range = Request::enum('range', $allowedRanges, '30');
        $days = (int) $range;
        $fromDate = date('Y-m-d', strtotime("-{$days} days"));

        $series = $this->prices->dailySeries($marketId, $commodityId, $fromDate);
        $latestDate = $series === [] ? null : (string) $series[0]['price_date'];

        // Day-on-day comparison uses the previous day that actually has data,
        // which may be older than yesterday when a mandi did not report.
        if ($latestDate !== null) {
            $previous = $this->prices->previousDay($marketId, $commodityId, $latestDate);
            $trend = Trend::between(
                (float) $series[0]['modal_price'],
                $previous['modal_price'] ?? null,
                $previous['price_date'] ?? null
            );
        } else {
            $trend = Trend::between(null, null);
        }

        $content = $this->view->render('public.market-commodity', [
            'state'      => $state,
            'district'   => $district,
            'market'     => $market,
            'commodity'  => $commodity,
            'latestDate' => $latestDate,
            'freshness'  => $this->dataFreshness($latestDate),
            'todayRows'  => $latestDate === null ? [] : $this->prices->rowsForDate($marketId, $commodityId, $latestDate),
            'series'     => $series,
            'chart'      => (new SvgLineChart())->render($series),
            'trend'      => $trend,
            'range'      => $range,
            'ranges'     => self::RANGES,
            'baseUrl'    => Url::marketCommodity($stateSlug, $districtSlug, (string) $market['slug'], $commoditySlug),
            'otherCrops' => $latestDate === null ? [] : $this->prices->commoditiesForMarketOnDate($marketId, $latestDate),
            'sourceName' => $this->sourceNamePair($market, $commodity),
            'adsense'    => $this->adsenseClient(),
        ]);

        $marketName = (string) $market['name'];
        $commodityName = (string) $commodity['name'];

        $pair = $this->sourceNamePair($market, $commodity);

        $description = $marketName . ' मंडी'
            . ($pair === null ? '' : ' (' . $pair . ')')
            . ' में ' . $commodityName . ' का नवीनतम उपलब्ध भाव — न्यूनतम, अधिकतम '
            . 'और मॉडल भाव के साथ पिछले दिनों का भाव इतिहास।'
            . ($latestDate === null ? '' : ' भाव तिथि: ' . Format::hindiDate($latestDate) . '।');

        $canonicalPath = Url::marketCommodity($stateSlug, $districtSlug, (string) $market['slug'], $commoditySlug);

        $schema = $this->schema();
        if ($series !== []) {
            $dates = array_map(static fn (array $row): string => (string) $row['price_date'], $series);
            $schema->dataset(
                $marketName . ' मंडी ' . $commodityName . ' भाव',
                $description,
                $canonicalPath,
                (string) min($dates),
                (string) max($dates),
                $marketName . ', ' . (string) $district['name'] . ', ' . (string) $state['name'] . ', India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => $this->seo->title('seo_title_market_commodity', [
                'market'    => $marketName,
                'commodity' => $commodityName,
                'district'  => (string) $district['name'],
                'state'     => (string) $state['name'],
            ]),
            'description' => $description,
            'canonical'   => $this->canonical($canonicalPath),
            'path'        => $canonicalPath,
            'schema'      => $schema,
            'robots'      => $latestDate === null ? 'noindex, follow' : ($range === '30' ? 'index, follow' : 'noindex, follow'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => (string) $state['name'], 'url' => Url::state($stateSlug)],
                ['label' => (string) $district['name'], 'url' => Url::district($stateSlug, $districtSlug)],
                ['label' => $marketName . ' मंडी', 'url' => Url::market($stateSlug, $districtSlug, (string) $market['slug'])],
                ['label' => $commodityName, 'url' => null],
            ],
        ], $content);
    }
}
