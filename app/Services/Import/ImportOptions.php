<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

/**
 * One importer invocation's parameters.
 */
final class ImportOptions
{
    /** @param array<string,string> $filters API field name => value */
    public function __construct(
        public readonly array $filters = [],
        public readonly ?int $maxRecords = null,
        public readonly string $triggerSource = 'cron',
        public readonly bool $dryRun = false,
        /**
         * Split the query when the API's result window cuts the walk short.
         * Off means the run imports the first window's worth and logs what it
         * could not reach — useful for a quick manual run, wrong for a cron
         * that is meant to keep the whole feed current.
         */
        public readonly bool $partition = true,
    ) {
    }
}
