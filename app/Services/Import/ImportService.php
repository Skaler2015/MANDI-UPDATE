<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Models\ApiHealthRepository;
use MandiUpdate\Models\ImportLogRepository;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Services\DataGov\ApiResult;
use MandiUpdate\Services\DataGov\DataGovApiClient;
use MandiUpdate\Services\DataGov\FieldMap;
use MandiUpdate\Services\DataGov\FieldMapResult;
use MandiUpdate\Services\DataGov\RecordNormalizer;
use Throwable;

/**
 * The importer (brief §15, §16, §17, §41).
 *
 *   fetch page → validate → normalise → resolve taxonomy → insert/update/skip
 *   → log every reject → repeat until the feed runs out
 *
 * Design rules that matter here:
 *
 * - **Field names are resolved from the first page of the real response**, not
 *   assumed. If a required field is absent the run aborts before writing
 *   anything, with the missing names in the log. Pinning `api.field_map` in
 *   config turns discovery off and makes an upstream rename fail loudly.
 * - **Nothing throws out of run().** A failure is recorded in `import_logs`,
 *   the API health log and the file log, and the site keeps serving the data it
 *   already has.
 * - **Rejected records are stored**, never dropped (§18).
 * - Each page is written in one transaction, so a mid-page crash cannot leave
 *   half a page applied.
 */
final class ImportService
{
    private ?FieldMapResult $fieldMap = null;

    public function __construct(
        private readonly DataGovApiClient $client,
        private readonly Database $db,
        private readonly ImportLogRepository $logs,
        private readonly ApiHealthRepository $health,
        private readonly TaxonomyRepository $taxonomy,
        private readonly MandiPriceRepository $prices,
    ) {
    }

    /**
     * Guard for scheduled runs: has enough time passed since the last
     * successful import? Keeps a mis-set cron from hammering the API (§47).
     */
    public function isDueToRun(int $frequencyMinutes): bool
    {
        $last = $this->logs->lastSuccessful();
        $completedAt = $last['completed_at'] ?? null;

        if (!is_string($completedAt) || $completedAt === '') {
            return true;
        }

        $elapsed = time() - (int) strtotime($completedAt);

        // 60 seconds of slack, so an hourly cron firing a few seconds early is
        // not mistaken for a duplicate run.
        return $elapsed >= ($frequencyMinutes * 60) - 60;
    }

    public function minutesSinceLastSuccess(): ?int
    {
        $last = $this->logs->lastSuccessful();
        $completedAt = $last['completed_at'] ?? null;

        if (!is_string($completedAt) || $completedAt === '') {
            return null;
        }

        return (int) floor((time() - (int) strtotime($completedAt)) / 60);
    }

    public function run(ImportOptions $options): ImportSummary
    {
        $startedAt = microtime(true);
        $logId = 0;

        try {
            $logId = $this->logs->start($options->triggerSource, $options->filters);
        } catch (Throwable $e) {
            // Without an import_logs row there is nowhere to record progress;
            // this is a schema problem, not a data problem.
            Logger::error('import', 'Could not open an import log: ' . $e->getMessage());
            return new ImportSummary(0, 'failed', error: 'Could not write to import_logs — have the migrations been run?');
        }

        $stats = ['fetched' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        try {
            $error = $this->fetchAndStore($logId, $options, $stats);
        } catch (Throwable $e) {
            Logger::error('import', 'Import aborted: ' . $e->getMessage());
            $error = Redactor::scrub($e->getMessage());
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $stats['duration_ms'] = $durationMs;
        $stats['api_requests'] = $this->client->requestsMade();

        $status = match (true) {
            $error !== null       => 'failed',
            $stats['failed'] > 0  => 'partial',
            default               => 'success',
        };

        try {
            $this->logs->finish($logId, $status, $stats, $error);
        } catch (Throwable $e) {
            Logger::error('import', 'Could not close import log ' . $logId . ': ' . $e->getMessage());
        }

        // New prices mean the sitemaps' lastmod values are stale.
        if ($stats['inserted'] > 0 || $stats['updated'] > 0) {
            \MandiUpdate\Services\Seo\SitemapGenerator::clearCache();
        }

        $summary = new ImportSummary(
            $logId,
            $status,
            $stats['fetched'],
            $stats['inserted'],
            $stats['updated'],
            $stats['skipped'],
            $stats['failed'],
            $stats['api_requests'],
            $durationMs,
            $error
        );

        Logger::info('import', $summary->line());

        return $summary;
    }

    /**
     * @param array<string,int> $stats
     * @return string|null error message, or null on success
     */
    private function fetchAndStore(int $logId, ImportOptions $options, array &$stats): ?string
    {
        $settings = $this->client->settings();
        $pageLimit = $settings->pageLimit;
        $maxPages = max(1, $settings->maxPages);
        $offset = 0;

        for ($pageNumber = 1; $pageNumber <= $maxPages; $pageNumber++) {
            $limit = $pageLimit;
            if ($options->maxRecords !== null) {
                $remaining = $options->maxRecords - $stats['fetched'];
                if ($remaining <= 0) {
                    return null;
                }
                $limit = min($pageLimit, $remaining);
            }

            $result = $this->client->fetchPage($limit, $offset, $options->filters);
            $this->recordHealth($result);

            if (!$result->ok || $result->page === null) {
                // A failure on a later page still keeps the earlier pages: they
                // are already committed, and the log records how far we got.
                return sprintf('%s (page %d, offset %d)', (string) $result->error, $pageNumber, $offset);
            }

            $page = $result->page;
            $records = $page->records;

            if ($records === []) {
                return null; // feed exhausted
            }

            if ($this->fieldMap === null) {
                $this->fieldMap = (new FieldMap((array) Config::get('api.field_map', [])))
                    ->resolve($page->allRecordKeys());

                if (!$this->fieldMap->isUsable()) {
                    return sprintf(
                        'Field mapping failed — required field(s) missing from the API response: %s. '
                        . 'Fields returned: %s. Run `php bin/api_test.php` and pin api.field_map before importing.',
                        implode(', ', $this->fieldMap->missingRequired),
                        implode(', ', $page->allRecordKeys())
                    );
                }

                Logger::info('import', 'Field mapping resolved', $this->fieldMap->mapping);
            }

            $stats['fetched'] += count($records);
            $this->storePage($logId, $records, $options, $stats);

            if (count($records) < $limit) {
                return null; // short page — the feed has no more rows
            }
            if ($page->total !== null && ($offset + count($records)) >= $page->total) {
                return null;
            }

            $offset += $limit;
        }

        Logger::warning('import', sprintf(
            'Stopped at the page ceiling (%d pages, %d records). Raise MANDI_API_MAX_PAGES if the feed is genuinely larger.',
            $maxPages,
            $stats['fetched']
        ));

        return null;
    }

    /**
     * @param list<array<string,mixed>> $records
     * @param array<string,int>         $stats
     */
    private function storePage(int $logId, array $records, ImportOptions $options, array &$stats): void
    {
        $normalizer = new RecordNormalizer(
            $this->fieldMap,
            (string) Config::get('app.timezone', 'Asia/Kolkata')
        );
        $persister = new PricePersister($this->taxonomy, $this->prices, $options->dryRun);

        $rejects = [];

        $this->db->beginTransaction();

        try {
            foreach ($records as $record) {
                $result = $normalizer->normalize($record);

                if (!$result->valid || $result->price === null) {
                    $stats['failed']++;
                    $rejects[] = [$result->errorSummary(), $result->raw];
                    continue;
                }

                $outcome = $persister->persist($result->price);

                match ($outcome->action) {
                    PersistOutcome::INSERT => $stats['inserted']++,
                    PersistOutcome::UPDATE => $stats['updated']++,
                    default               => $stats['skipped']++,
                };

                if ($result->warnings !== []) {
                    Logger::debug('import', 'Record stored with warnings', [
                        'market'   => $result->price->market,
                        'warnings' => $result->warnings,
                    ]);
                }
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        // Rejects are written outside the price transaction so a rollback of the
        // page cannot also erase the record of why rows were rejected.
        foreach ($rejects as [$reason, $raw]) {
            try {
                $this->logs->recordError($logId, $reason, $raw);
            } catch (Throwable $e) {
                Logger::warning('import', 'Could not store a rejected record: ' . $e->getMessage());
            }
        }
    }

    private function recordHealth(ApiResult $result): void
    {
        try {
            $this->health->record($result, 'import');
        } catch (Throwable $e) {
            Logger::warning('import', 'Could not write an API health row: ' . $e->getMessage());
        }
    }

    public function fieldMap(): ?FieldMapResult
    {
        return $this->fieldMap;
    }
}
