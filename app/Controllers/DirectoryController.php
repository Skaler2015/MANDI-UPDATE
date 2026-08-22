<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

/**
 * Hub pages: /states/ and /commodities/.
 *
 * These exist so every state, mandi and crop page is reachable by crawling as
 * well as by search (brief §29).
 */
final class DirectoryController extends BaseController
{
    public function states(): string
    {
        $states = $this->prices->statesWithData(60);

        $content = $this->view->render('public.states', ['states' => $states]);

        return $this->page([
            'title'       => 'राज्य के अनुसार मंडी भाव — सभी राज्य | MandiUpdate',
            'description' => 'भारत के जिन राज्यों की मंडियों का डेटा उपलब्ध है, उनकी सूची — राज्य चुनकर '
                . 'जिला और मंडी अनुसार नवीनतम भाव देखें।',
            'canonical'   => $this->canonical('/states/'),
            'robots'      => $states === [] ? 'noindex, follow' : 'index, follow',
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'राज्य', 'url' => null],
            ],
        ], $content);
    }

    public function commodities(): string
    {
        $commodities = $this->prices->popularCommodities([], 50, 90);

        $content = $this->view->render('public.commodities', ['commodities' => $commodities]);

        return $this->page([
            'title'       => 'फसल के अनुसार मंडी भाव — सभी फसलें | MandiUpdate',
            'description' => 'जिन कृषि उपजों का नवीनतम मंडी भाव उपलब्ध है, उनकी सूची — फसल चुनकर '
                . 'विभिन्न मंडियों के भाव की तुलना करें।',
            'canonical'   => $this->canonical('/commodities/'),
            'robots'      => $commodities === [] ? 'noindex, follow' : 'index, follow',
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => 'फसलें', 'url' => null],
            ],
        ], $content);
    }
}
