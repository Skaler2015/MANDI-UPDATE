<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Core\Database;
use MandiUpdate\Models\ApiHealthRepository;
use MandiUpdate\Models\ImportLogRepository;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Services\DataGov\ApiSettings;
use MandiUpdate\Services\DataGov\DataGovApiClient;

/**
 * Builds a fully wired ImportService. Used by the CLI cron script, the
 * token-protected web endpoint and the admin "run now" button, so all three
 * run exactly the same code path.
 */
final class ImportFactory
{
    public static function make(Database $db, ?DataGovApiClient $client = null): ImportService
    {
        return new ImportService(
            $client ?? new DataGovApiClient(ApiSettings::fromConfig()),
            $db,
            new ImportLogRepository($db),
            new ApiHealthRepository($db),
            new TaxonomyRepository($db),
            new MandiPriceRepository($db),
        );
    }
}
