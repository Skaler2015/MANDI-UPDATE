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
    ) {
    }
}
