<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Core\Config;

/**
 * Trust and legal pages (brief §57, §58).
 */
final class StaticPageController extends BaseController
{
    /** slug => [title, meta description, view] */
    private const PAGES = [
        'about-us' => [
            'MandiUpdate के बारे में — हमारा उद्देश्य और डेटा',
            'MandiUpdate क्या है, भाव कहाँ से आते हैं और वेबसाइट किस तरह काम करती है।',
            'public.pages.about-us',
        ],
        'contact' => [
            'संपर्क करें — MandiUpdate',
            'सुझाव, त्रुटि सूचना या किसी प्रश्न के लिए MandiUpdate से संपर्क करें।',
            'public.pages.contact',
        ],
        'privacy-policy' => [
            'प्राइवेसी पॉलिसी — MandiUpdate',
            'MandiUpdate किस प्रकार का डेटा एकत्र करता है और उसका उपयोग कैसे होता है।',
            'public.pages.privacy-policy',
        ],
        'terms-and-conditions' => [
            'नियम व शर्तें — MandiUpdate',
            'MandiUpdate के उपयोग की शर्तें।',
            'public.pages.terms',
        ],
        'disclaimer' => [
            'अस्वीकरण — MandiUpdate',
            'मंडी भाव की सटीकता और उपयोग को लेकर महत्वपूर्ण अस्वीकरण।',
            'public.pages.disclaimer',
        ],
        'data-source' => [
            'डेटा स्रोत — MandiUpdate',
            'MandiUpdate पर दिखाए जाने वाले मंडी भाव का स्रोत और अपडेट प्रक्रिया।',
            'public.pages.data-source',
        ],
    ];

    public static function exists(string $slug): bool
    {
        return isset(self::PAGES[$slug]);
    }

    public function handle(string $slug): string
    {
        if (!isset(self::PAGES[$slug])) {
            return (new NotFoundController($this->db))->handle('/' . $slug . '/');
        }

        [$title, $description, $template] = self::PAGES[$slug];

        $content = $this->view->render($template, [
            'contactEmail'      => (string) Config::get('app.contact_email', ''),
            'siteUrl'           => (string) Config::get('app.url', ''),
            'frequencyMinutes'  => (int) Config::get('api.cron.frequency_minutes', 60),
        ]);

        return $this->page([
            'title'       => $title . ' | MandiUpdate',
            'description' => $description,
            'canonical'   => $this->canonical('/' . $slug . '/'),
            'breadcrumbs' => [
                ['label' => 'होम', 'url' => '/'],
                ['label' => $title, 'url' => null],
            ],
        ], $content);
    }
}
