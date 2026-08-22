<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Url;

/**
 * /commodity/{commodity}/ — one crop across every mandi that reports it.
 */
final class CommodityController extends BaseController
{
    public function handle(string $commoditySlug): string
    {
        $commodity = $this->prices->commodityBySlug($commoditySlug);

        if ($commodity === null) {
            return (new NotFoundController($this->db))->handle(Url::commodity($commoditySlug));
        }

        $commodityId = (int) $commodity['id'];
        $latestDate = $this->prices->latestDateFor('commodity_id', $commodityId);
        $rows = $this->prices->marketsForCommodity($commodityId, 100);

        $content = $this->view->render('public.commodity', [
            'commodity'  => $commodity,
            'rows'       => $rows,
            'latestDate' => $latestDate,
            'freshness'  => $this->dataFreshness($latestDate),
            'sourceName' => $this->sourceName($commodity),
            'adsense'    => $this->adsenseClient(),
        ]);

        $name = (string) $commodity['name'];

        $sourceName = $this->sourceName($commodity);

        $description = 'विभिन्न मंडियों में ' . $name
            . ($sourceName === null ? '' : ' (' . $sourceName . ')')
            . ' का नवीनतम उपलब्ध भाव — मंडी के अनुसार न्यूनतम, अधिकतम और मॉडल भाव की तुलना करें।';

        $schema = $this->schema();
        if ($rows !== []) {
            $dates = array_map(static fn (array $row): string => (string) $row['price_date'], $rows);
            $schema->dataset(
                $name . ' मंडी भाव',
                $description,
                Url::commodity($commoditySlug),
                (string) min($dates),
                (string) max($dates),
                'India',
                $this->licenseUrl(),
                $this->seo->siteName()
            );
        }

        return $this->page([
            'title'       => $this->seo->title('seo_title_commodity', ['commodity' => $name]),
            'description' => $description,
            'canonical'   => $this->canonical(Url::commodity($commoditySlug)),
            'path'        => Url::commodity($commoditySlug),
            'schema'      => $schema,
            'robots'      => $rows === [] ? 'noindex, follow' : 'index, follow',
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'फसलें', 'url' => '/commodities/'],
                ['label' => $name, 'url' => null],
            ],
        ], $content);
    }
}
