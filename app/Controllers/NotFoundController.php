<?php
declare(strict_types=1);

namespace MandiUpdate\Controllers;

use MandiUpdate\Helpers\Url;

final class NotFoundController extends BaseController
{
    public function handle(string $path = ''): string
    {
        if (!headers_sent()) {
            http_response_code(404);
        }

        $suggestions = [];
        try {
            $suggestions = $this->prices->statesWithData(8);
        } catch (\Throwable) {
            // A 404 must render even when the database is unavailable.
        }

        return $this->page(
            [
                'title'       => 'पेज नहीं मिला — MandiUpdate',
                'description' => 'यह पेज उपलब्ध नहीं है। मंडी, फसल या राज्य खोजें।',
                'canonical'   => $this->canonical($path),
                'robots'      => 'noindex, follow',
            ],
            $this->view->render('public.not-found', ['states' => $suggestions, 'allPricesUrl' => Url::allPrices()])
        );
    }
}
