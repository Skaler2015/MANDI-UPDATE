<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use RuntimeException;

/**
 * The API refused a page because `offset + limit` went past its result window.
 *
 * data.gov.in serves this resource from Elasticsearch, whose
 * `index.max_result_window` defaults to 10,000. Asking for offset 10000 returns
 * HTTP 200 with an envelope that carries no records and a nested error blob:
 *
 *   "Result window is too large, from + size must be less than or equal to:
 *    [10000] but was [10001]."
 *
 * This is a limit on how deep one *query* can be paged — not on how much data
 * the dataset holds. The importer answers it by splitting the query (per state,
 * then per district), each split starting again at offset 0. It is therefore a
 * distinct condition from a genuine API failure, and carries its own type so
 * the importer can end a partition cleanly instead of failing the whole run.
 */
final class ResultWindowExceeded extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $window = null,
        public readonly ?int $requested = null,
    ) {
        parent::__construct($message);
    }
}
