<?php
declare(strict_types=1);

use MandiUpdate\Core\Env;

/**
 * data.gov.in resource API configuration.
 *
 * The key is read from .env only — it is never written into any file that is
 * served, committed, or rendered.
 */
return [
    'provider'    => 'data.gov.in',
    'key'         => Env::string('MANDI_API_KEY', ''),
    'resource_id' => Env::string('MANDI_RESOURCE_ID', '9ef84268-d588-465a-a308-a864a43d0070'),
    'base_url'    => Env::string('MANDI_API_BASE_URL', 'https://api.data.gov.in/resource'),
    'format'      => Env::string('MANDI_API_FORMAT', 'json'),

    'timeout'           => Env::int('MANDI_API_TIMEOUT', 30),
    'connect_timeout'   => Env::int('MANDI_API_CONNECT_TIMEOUT', 10),
    'max_retries'       => Env::int('MANDI_API_MAX_RETRIES', 3),
    'retry_base_delay'  => Env::int('MANDI_API_RETRY_BASE_DELAY', 2),
    'page_limit'        => Env::int('MANDI_API_PAGE_LIMIT', 1000),
    'max_pages'         => Env::int('MANDI_API_MAX_PAGES', 100),
    'throttle_ms'       => Env::int('MANDI_API_THROTTLE_MS', 500),

    /**
     * Pinned field mapping: canonical field => exact API field name.
     *
     * LEAVE THIS EMPTY until a real response has been inspected on the admin
     * API test page (/admin/?page=api-test). While it is empty the application
     * discovers field names from the response itself and reports what it found.
     * Once the mapping is confirmed, pin it here so a silent upstream rename is
     * caught as an error instead of being guessed at.
     *
     * Example shape (values must come from a real response, not from memory):
     *   'state' => 'state', 'modal_price' => 'modal_price', ...
     */
    'field_map' => [
        // Confirmed on 2026-08-22 against a live response from resource
        // 9ef84268-… ("Current Daily Price of Various Commodities from Various
        // Markets (Mandi)"). Pinned so a rename upstream fails loudly instead
        // of silently importing nothing.
        //
        // Two canonical fields are deliberately absent because the feed does
        // not carry them: `arrival` (आवक) and `source_record_id`. Both are
        // optional, and inventing either would be worse than leaving it empty.
        //
        // A pinned name is used only when the response really contains it, so
        // the Title_Case sibling dataset (35985678-…, State/District/Min_Price)
        // still resolves through discovery.
        'state'        => 'state',
        'district'     => 'district',
        'market'       => 'market',
        'commodity'    => 'commodity',
        'variety'      => 'variety',
        'grade'        => 'grade',
        'arrival_date' => 'arrival_date',
        'min_price'    => 'min_price',
        'max_price'    => 'max_price',
        'modal_price'  => 'modal_price',
    ],

    /**
     * Filter parameter names to probe on the API test page.
     *
     * data.gov.in has served this resource with plain field filters
     * (filters[state]=Rajasthan) and with keyword-suffixed ones
     * (filters[state.keyword]=Rajasthan) at different times. The probe tries
     * each form and reports which one actually returns records; nothing is
     * assumed here.
     */
    'filter_field_variants' => ['%s', '%s.keyword'],

    'cron' => [
        'secret'            => Env::string('CRON_SECRET', ''),
        'frequency_minutes' => Env::int('IMPORT_FREQUENCY_MINUTES', 60),
        'allowed_frequencies' => [15, 30, 60, 120, 360, 1440],
    ],
];
