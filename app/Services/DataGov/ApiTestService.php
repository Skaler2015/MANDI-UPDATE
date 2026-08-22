<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Models\ApiHealthRepository;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Services\Import\PricePersister;
use Throwable;

/**
 * Drives the admin API test page and `php bin/api_test.php` (brief §38, §53).
 *
 * This is the tool that answers "what does the API actually return?" — field
 * discovery, filter behaviour, normalisation and a dry-run database preview,
 * all without writing a single row.
 */
final class ApiTestService
{
    public function __construct(
        private readonly DataGovApiClient $client,
        private readonly ?Database $db = null,
        private readonly ?ApiHealthRepository $health = null,
    ) {
    }

    /**
     * One request, fully analysed.
     *
     * @param array<string,string|int> $filters API field name => value
     */
    public function inspect(int $limit = 10, array $filters = [], bool $withPreview = true): ApiTestReport
    {
        $limit = max(1, min(100, $limit));
        $result = $this->client->fetchPage($limit, 0, $filters);

        $this->health?->record($result, 'test');

        if (!$result->ok || $result->page === null) {
            Logger::warning('api-test', 'Test request failed: ' . (string) $result->error);
            return new ApiTestReport($result, $filters);
        }

        $page = $result->page;
        $fieldMap = (new FieldMap((array) Config::get('api.field_map', [])))->resolve($page->allRecordKeys());

        if (!$fieldMap->isUsable()) {
            // Field discovery failed: normalisation would be meaningless, so the
            // report stops here and shows what the response did contain.
            return new ApiTestReport($result, $filters, $fieldMap);
        }

        $normalizer = new RecordNormalizer($fieldMap, (string) Config::get('app.timezone', 'Asia/Kolkata'));
        $normalized = $normalizer->normalizeAll($page->records);

        [$preview, $notes] = $withPreview
            ? $this->preview($normalized)
            : [[], ['Preview not requested.']];

        return new ApiTestReport($result, $filters, $fieldMap, $normalized, $preview, $notes);
    }

    /**
     * Tries each configured filter-parameter spelling for a canonical field and
     * reports which one the API actually honours.
     *
     * @return list<FilterProbeOutcome>
     */
    public function probeFilter(string $canonicalField, string $value, ?FieldMapResult $fieldMap = null, int $limit = 5): array
    {
        $apiField = $fieldMap?->key($canonicalField) ?? $canonicalField;
        $variants = (array) Config::get('api.filter_field_variants', ['%s']);
        $outcomes = [];

        foreach ($variants as $pattern) {
            $parameter = sprintf((string) $pattern, $apiField);
            $result = $this->client->fetchPage($limit, 0, [$parameter => $value]);
            $this->health?->record($result, 'test');

            $samples = [];
            if ($result->ok && $result->page !== null) {
                $map = $fieldMap ?? (new FieldMap((array) Config::get('api.field_map', [])))->resolve($result->page->allRecordKeys());
                foreach ($result->page->records as $record) {
                    $sample = $map->value($record, $canonicalField);
                    if (is_scalar($sample)) {
                        $samples[] = (string) $sample;
                    }
                }
            }

            $outcomes[] = new FilterProbeOutcome(
                $parameter,
                $value,
                $result->ok,
                $result->page === null ? 0 : count($result->page->records),
                array_values(array_unique($samples)),
                $result->error,
                $result->durationMs
            );
        }

        return $outcomes;
    }

    /**
     * Dry-run persistence: what the importer would do with these records.
     *
     * @param list<NormalizationResult> $normalized
     * @return array{0:list<\MandiUpdate\Services\Import\PersistOutcome>,1:list<string>}
     */
    private function preview(array $normalized): array
    {
        if ($this->db === null) {
            return [[], ['Database not configured — insert preview skipped.']];
        }

        try {
            if (!$this->db->isConnected()) {
                return [[], ['Database unreachable — insert preview skipped: ' . (string) $this->db->lastError()]];
            }

            $persister = new PricePersister(
                new TaxonomyRepository($this->db),
                new MandiPriceRepository($this->db),
                true // dry run: nothing is written
            );

            $outcomes = [];
            foreach ($normalized as $item) {
                if ($item->valid && $item->price !== null) {
                    $outcomes[] = $persister->persist($item->price);
                }
            }

            return [$outcomes, []];
        } catch (Throwable $e) {
            return [[], ['Insert preview failed: ' . Redactor::scrub($e->getMessage()) . ' (have the migrations been run?)']];
        }
    }

    /**
     * Writes a redacted copy of a raw response for offline inspection.
     * Stored outside the web root, under storage/api-tests/.
     */
    public function saveRawSample(ApiResult $result, string $label = 'sample'): ?string
    {
        if ($result->rawBodyExcerpt === null) {
            return null;
        }

        $dir = (string) Config::get('app.paths.api_tests', '');
        if ($dir === '') {
            return null;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $file = sprintf('%s/%s-%s.json', $dir, date('Ymd-His'), preg_replace('/[^a-z0-9_-]/i', '', $label) ?: 'sample');
        $written = @file_put_contents($file, Redactor::scrub($result->rawBodyExcerpt));

        return $written === false ? null : $file;
    }
}
