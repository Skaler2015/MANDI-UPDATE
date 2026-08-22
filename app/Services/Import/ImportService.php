<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Helpers\Str;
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

    /** API requests still allowed this run, shared across every split query. */
    private int $pageBudget = 0;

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

        // New prices make every cached page and sitemap stale.
        if ($stats['inserted'] > 0 || $stats['updated'] > 0) {
            \MandiUpdate\Core\Cache::flushAll();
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
     * Imports everything the query covers, splitting it when the API refuses to
     * page deep enough to reach the end.
     *
     * The endpoint serves this resource from Elasticsearch and will not answer
     * a request whose `offset + limit` passes 10,000 — the tenth page is the
     * last one any single query can reach. That is a limit on one query, not on
     * the dataset, so a feed with more rows than that is imported by asking for
     * it in narrower slices (per state, and per district inside a state that is
     * itself too big), each of which starts again at offset 0.
     *
     * @param array<string,int> $stats
     * @return string|null error message, or null on success
     */
    private function fetchAndStore(int $logId, ImportOptions $options, array &$stats): ?string
    {
        $settings = $this->client->settings();

        // One ceiling for the whole run, not per query: splitting must never
        // turn a bounded walk into an unbounded one (§47).
        $this->pageBudget = max(1, $settings->maxPages);

        $fields = [];
        if ($options->partition && $settings->partitioningEnabled()) {
            foreach ([$settings->partitionField, $settings->subPartitionField] as $field) {
                $field = trim($field);
                // A field the caller already pinned with --state/--district
                // cannot narrow anything further.
                if ($field !== '' && !isset($options->filters[$field]) && !in_array($field, $fields, true)) {
                    $fields[] = $field;
                }
            }
        }

        return $this->importQuery($logId, $options, $options->filters, $fields, $stats, 'the feed');
    }

    /**
     * Walks one query and, if the result window cut it short, splits it on the
     * next available field and walks each part.
     *
     * @param array<string,string> $filters
     * @param list<string>         $fields  fields still available to split on
     * @param array<string,int>    $stats
     */
    private function importQuery(
        int $logId,
        ImportOptions $options,
        array $filters,
        array $fields,
        array &$stats,
        string $label
    ): ?string {
        $splitField = $fields[0] ?? null;
        $observed = [];

        $walk = $this->walkPages($logId, $options, $filters, $stats, $observed, $splitField);

        if ($walk->error !== null) {
            return $walk->error;
        }
        if (!$walk->truncated) {
            return null;
        }

        if ($splitField === null) {
            Logger::warning('import', sprintf(
                '%s holds more rows than one API query can page through (%s) and no field is left to split it '
                . 'on, so the remainder was not imported. Set MANDI_API_SUB_PARTITION_FIELD to a field that '
                . 'narrows it further.',
                ucfirst($label),
                $walk->remainderLabel()
            ));

            return null;
        }

        $values = $this->partitionValues($splitField, $observed, $filters);

        if ($values === []) {
            Logger::warning('import', sprintf(
                '%s was cut short by the API result window (%s) and no "%s" values were available to split it on.',
                ucfirst($label),
                $walk->remainderLabel(),
                $splitField
            ));

            return null;
        }

        Logger::info('import', sprintf(
            '%s was cut short by the API result window (%s); splitting it into %d quer%s by %s.',
            ucfirst($label),
            $walk->remainderLabel(),
            count($values),
            count($values) === 1 ? 'y' : 'ies',
            $splitField
        ));

        $rest = array_slice($fields, 1);

        foreach ($values as $value) {
            if ($this->pageBudget <= 0) {
                Logger::warning('import', sprintf(
                    'Page ceiling (%d) reached before %s "%s" was imported; the rest of the split was skipped. '
                    . 'Raise MANDI_API_MAX_PAGES if the feed is genuinely this large.',
                    max(1, $this->client->settings()->maxPages),
                    $splitField,
                    $value
                ));
                break;
            }

            if ($options->maxRecords !== null && $stats['fetched'] >= $options->maxRecords) {
                break;
            }

            $error = $this->importQuery(
                $logId,
                $options,
                array_merge($filters, [$splitField => $value]),
                $rest,
                $stats,
                sprintf('%s "%s"', $splitField, $value)
            );

            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    /**
     * Pages through a single query until the feed runs out, the record cap is
     * reached, or the API's result window stops us.
     *
     * @param array<string,string> $filters
     * @param array<string,int>    $stats
     * @param array<string,string> $observed    filled with the split field's raw values, folded key => raw value
     */
    private function walkPages(
        int $logId,
        ImportOptions $options,
        array $filters,
        array &$stats,
        array &$observed,
        ?string $splitField
    ): PartitionWalk {
        $settings = $this->client->settings();
        $offset = 0;
        $fetchedHere = 0;
        $total = null;

        while (true) {
            if ($this->pageBudget <= 0) {
                // Whether anything is left is unknown, so this counts as cut
                // short; the caller reports the ceiling.
                return PartitionWalk::truncated($fetchedHere, $total);
            }

            $limit = $settings->pageLimit;
            if ($options->maxRecords !== null) {
                $remaining = $options->maxRecords - $stats['fetched'];
                if ($remaining <= 0) {
                    return PartitionWalk::completed($fetchedHere, $total);
                }
                $limit = min($limit, $remaining);
            }

            // Asking past the window is a guaranteed refusal; split instead.
            if ($offset > $settings->maxOffsetFor($limit)) {
                return PartitionWalk::truncated($fetchedHere, $total);
            }

            $result = $this->client->fetchPage($limit, $offset, $filters);
            $this->pageBudget--;
            $this->recordHealth($result);

            if ($result->resultWindowExceeded) {
                return PartitionWalk::truncated($fetchedHere, $total);
            }

            if (!$result->ok || $result->page === null) {
                // Pages already written stay written: they are committed, and
                // the log records how far the run got.
                return PartitionWalk::failed(sprintf(
                    '%s (%s, offset %d)',
                    (string) $result->error,
                    $filters === [] ? 'unfiltered' : (string) json_encode($filters, JSON_UNESCAPED_UNICODE),
                    $offset
                ), $fetchedHere);
            }

            $page = $result->page;
            $records = $page->records;
            $total = $page->total ?? $total;

            if ($records === []) {
                return PartitionWalk::completed($fetchedHere, $total);
            }

            if ($this->fieldMap === null) {
                $this->fieldMap = (new FieldMap((array) Config::get('api.field_map', [])))
                    ->resolve($page->allRecordKeys());

                if (!$this->fieldMap->isUsable()) {
                    return PartitionWalk::failed(sprintf(
                        'Field mapping failed — required field(s) missing from the API response: %s. '
                        . 'Fields returned: %s. Run `php bin/api_test.php` and pin api.field_map before importing.',
                        implode(', ', $this->fieldMap->missingRequired),
                        implode(', ', $page->allRecordKeys())
                    ), $fetchedHere);
                }

                Logger::info('import', 'Field mapping resolved', $this->fieldMap->mapping);
            }

            if ($splitField !== null) {
                $this->collectPartitionValues($records, $splitField, $observed);
            }

            $stats['fetched'] += count($records);
            $fetchedHere += count($records);
            $this->storePage($logId, $records, $options, $stats);

            if (count($records) < $limit) {
                return PartitionWalk::completed($fetchedHere, $total); // short page — no more rows
            }
            if ($total !== null && ($offset + count($records)) >= $total) {
                return PartitionWalk::completed($fetchedHere, $total);
            }

            $offset += $limit;
        }
    }

    /**
     * Records the raw values of the split field as the feed spelled them.
     *
     * The raw string matters: the filter is sent back to the API verbatim, so a
     * cleaned or title-cased copy could fail to match.
     *
     * @param list<array<string,mixed>> $records
     * @param array<string,string>      $observed
     */
    private function collectPartitionValues(array $records, string $field, array &$observed): void
    {
        $key = $this->fieldMap?->key($field) ?? $field;

        foreach ($records as $record) {
            $value = $record[$key] ?? null;
            if (!is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }

            $observed[Str::compareKey($value)] ??= $value;
        }
    }

    /**
     * The values a cut-short query is split on: what this run saw in the feed,
     * plus what the database already knows.
     *
     * The database half matters because a state whose rows all sit past the
     * result window is invisible to the first pass — without it, that state
     * would never be queried for. Every name in either half came from the feed
     * at some point; none is invented (§61). A value that turns out to hold no
     * rows costs one request and shows up in the log as an empty query.
     *
     * @param array<string,string> $observed
     * @param array<string,string> $filters
     * @return list<string>
     */
    private function partitionValues(string $field, array $observed, array $filters): array
    {
        $values = $observed;

        try {
            $known = match ($field) {
                'state'    => $this->taxonomy->stateNames(),
                'district' => isset($filters['state'])
                    ? $this->taxonomy->districtNames((string) $filters['state'])
                    : [],
                default    => [],
            };
        } catch (Throwable $e) {
            Logger::warning('import', sprintf('Could not read known %s names: %s', $field, $e->getMessage()));
            $known = [];
        }

        foreach ($known as $name) {
            $values[Str::compareKey($name)] ??= $name;
        }

        $list = array_values($values);
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return $list;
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
