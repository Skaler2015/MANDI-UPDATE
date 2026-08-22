<?php
declare(strict_types=1);

/**
 * data.gov.in connection + structure test (brief §53, §62).
 *
 * Makes REAL requests to the configured resource and reports exactly what came
 * back: envelope keys, record field names, how they map onto the application's
 * canonical fields, how normalisation behaves, what the importer would write,
 * and which filter spellings the API actually honours. Nothing is written to
 * the database.
 *
 * Usage:
 *   php bin/api_test.php
 *   php bin/api_test.php --limit=5 --state=Rajasthan --district=Sikar --commodity=Mustard
 *   php bin/api_test.php --probe --report=storage/api-tests/report.md --raw
 *
 * Options:
 *   --limit=N        records to request (1-100, default 5)
 *   --resource=ID    test a different resource id than the one in .env
 *   --state=NAME     add a state filter to the main request
 *   --district=NAME  add a district filter
 *   --market=NAME    add a market filter
 *   --commodity=NAME add a commodity filter
 *   --probe          additionally test each filter spelling separately
 *   --raw            print the raw (redacted) response body
 *   --no-preview     skip the database dry-run preview
 *   --report=PATH    write a Markdown report to PATH
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs on the command line only.');
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Models\ApiHealthRepository;
use MandiUpdate\Services\DataGov\ApiSettings;
use MandiUpdate\Services\DataGov\ApiTestMarkdownWriter;
use MandiUpdate\Services\DataGov\ApiTestService;
use MandiUpdate\Services\DataGov\DataGovApiClient;
use MandiUpdate\Services\DataGov\FieldMap;
use MandiUpdate\Services\DataGov\NormalizationResult;

$options = parseArgs(array_slice($argv, 1));
$limit = max(1, min(100, (int) ($options['limit'] ?? 5)));

$settings = ApiSettings::fromConfig();

// Try a candidate resource id without editing .env — useful when hunting for
// the current id of a dataset that has been re-published.
if (isset($options['resource']) && is_string($options['resource']) && $options['resource'] !== '') {
    $settings = $settings->withResourceId(trim($options['resource']));
}

line('MandiUpdate — data.gov.in API test');
line(str_repeat('=', 60));
line('Endpoint      : ' . $settings->endpoint());
line('Resource id   : ' . ($settings->resourceId !== '' ? $settings->resourceId : 'NOT SET'));
line('API key       : ' . Redactor::mask($settings->hasKey() ? $settings->apiKey() : null));
line('Format        : ' . $settings->format);
line('Timeout       : ' . $settings->timeout . 's, retries: ' . $settings->maxRetries);
line('');

if (!$settings->hasKey()) {
    line('No API key configured.');
    line('Register at https://data.gov.in, then put the key in .env as MANDI_API_KEY=');
    exit(1);
}

// The database is optional here: the API test must work before any schema is
// in place, so a missing database downgrades to "no preview", not a failure.
$db = null;
$health = null;
try {
    $candidate = Database::instance();
    if ($candidate->isConnected()) {
        $db = $candidate;
        $health = tableExists($db, 'api_health_checks') ? new ApiHealthRepository($db) : null;
    } else {
        line('Note: database not reachable — insert preview and health logging are skipped.');
        line('');
    }
} catch (Throwable $e) {
    line('Note: database not reachable — insert preview and health logging are skipped.');
    line('');
}

$client = new DataGovApiClient($settings);
$service = new ApiTestService($client, $db, $health);

$filters = [];
foreach (['state', 'district', 'market', 'commodity'] as $field) {
    if (isset($options[$field]) && $options[$field] !== '') {
        $filters[$field] = (string) $options[$field];
    }
}

line(sprintf('Requesting %d record(s)%s ...', $limit, $filters === [] ? '' : ' with filters ' . json_encode($filters, JSON_UNESCAPED_UNICODE)));
$report = $service->inspect($limit, $filters, !isset($options['no-preview']));
line('');

line('--- 1. Request outcome ---');
line('Status        : ' . ($report->ok() ? 'SUCCESS' : 'FAILED'));
line('HTTP          : ' . ($report->result->httpStatus ?? '—'));
line('Attempts      : ' . $report->result->attempts);
line('Duration      : ' . round($report->result->durationMs) . ' ms');
line('URL           : ' . $report->result->redactedUrl);

if (!$report->ok()) {
    line('Error         : ' . (string) $report->result->error);
    if ($report->result->rawBodyExcerpt !== null && trim($report->result->rawBodyExcerpt) !== '') {
        line('');
        line('--- Response body (excerpt) ---');
        line(substr(Redactor::scrub($report->result->rawBodyExcerpt), 0, 1200));
    }
    line('');
    line('The importer must not be enabled until this request succeeds.');
    writeReportIfRequested($report, [], $options);
    exit(1);
}

$page = $report->result->page;
line('Records       : ' . $report->recordCount());
line('');

line('--- 2. Response envelope ---');
line('Top-level keys: ' . implode(', ', $page->envelopeKeys));
line('total         : ' . ($page->total ?? '— not present'));
line('count         : ' . ($page->count ?? '—'));
line('limit/offset  : ' . ($page->limit ?? '—') . ' / ' . ($page->offset ?? '—'));
line('status        : ' . ($page->status ?? '—'));
line('message       : ' . ($page->message ?? '—'));
line('updated       : ' . ($page->updatedAt ?? '—'));

if ($page->fieldDefinitions !== []) {
    line('');
    line('Field definitions declared by the API:');
    foreach ($page->fieldDefinitions as $definition) {
        line(sprintf(
            '  %-28s %-28s %s',
            (string) ($definition['id'] ?? ''),
            (string) ($definition['name'] ?? ''),
            (string) ($definition['type'] ?? '')
        ));
    }
}
line('');

line('--- 3. Record fields actually returned ---');
foreach ($page->allRecordKeys() as $key) {
    line('  ' . $key);
}
line('');

if ($report->fieldMap !== null) {
    $map = $report->fieldMap;
    line('--- 4. Canonical field mapping ---');
    foreach (array_merge(FieldMap::REQUIRED, FieldMap::OPTIONAL) as $field) {
        $required = in_array($field, FieldMap::REQUIRED, true) ? 'required' : 'optional';
        line(sprintf(
            '  %-18s %-10s -> %s',
            $field,
            $required,
            $map->mapping[$field] ?? 'NOT FOUND'
        ));
    }

    if ($map->unmapped !== []) {
        line('');
        line('  Unused response fields: ' . implode(', ', $map->unmapped));
    }
    if ($map->suggestions !== []) {
        line('');
        line('  Suggestions for unmatched canonical fields (verify manually):');
        foreach ($map->suggestions as $field => $keys) {
            line(sprintf('    %-18s -> %s', $field, implode(', ', $keys)));
        }
    }
    if ($map->missingRequired !== []) {
        line('');
        line('  REQUIRED FIELDS MISSING: ' . implode(', ', $map->missingRequired));
        line('  Do not enable the importer until the mapping is resolved.');
    }
    line('');
}

if ($page->records !== []) {
    line('--- 5. First record, verbatim ---');
    line((string) json_encode(
        Redactor::scrubArray((array) $page->records[0]),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ));
    line('');
}

if ($report->normalized !== []) {
    line('--- 6. Normalisation ---');
    line(sprintf('%d of %d records normalised cleanly.', $report->validCount(), count($report->normalized)));

    foreach ($report->normalized as $item) {
        if ($item->valid && $item->price !== null) {
            line('');
            line('Example normalised row:');
            line((string) json_encode($item->price->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            break;
        }
    }

    $rejected = array_filter($report->normalized, static fn (NormalizationResult $r): bool => !$r->valid);
    if ($rejected !== []) {
        line('');
        line('Rejected records:');
        foreach (array_slice($rejected, 0, 10) as $item) {
            line('  - ' . $item->errorSummary());
        }
    }
    line('');
}

if ($report->preview !== [] || $report->previewNotes !== []) {
    line('--- 7. Database insert preview (dry run) ---');
    foreach ($report->previewNotes as $note) {
        line('  ' . $note);
    }
    if ($report->preview !== []) {
        $counts = $report->previewCounts();
        line(sprintf('  would insert: %d   would update: %d   would skip: %d', $counts['insert'], $counts['update'], $counts['skip']));
        foreach (array_slice($report->preview, 0, 5) as $outcome) {
            line(sprintf(
                '    %-6s %s / %s / %s — %s',
                strtoupper($outcome->action),
                $outcome->price->market,
                $outcome->price->commodity,
                $outcome->price->priceDate,
                $outcome->reason
            ));
        }
    }
    line('');
}

$probes = [];
if (isset($options['probe'])) {
    line('--- 8. Filter behaviour ---');
    $probeValues = [
        'state'     => (string) ($options['state'] ?? 'Rajasthan'),
        'district'  => (string) ($options['district'] ?? 'Sikar'),
        'market'    => (string) ($options['market'] ?? 'Sikar'),
        'commodity' => (string) ($options['commodity'] ?? 'Mustard'),
    ];

    foreach ($probeValues as $field => $value) {
        $outcomes = $service->probeFilter($field, $value, $report->fieldMap, 5);
        $probes[$field] = $outcomes;
        foreach ($outcomes as $outcome) {
            line(sprintf(
                '  filters[%-22s] = %-14s %s',
                $outcome->parameter,
                $value,
                $outcome->summary()
            ));
        }
    }
    line('');
}

if (isset($options['raw'])) {
    line('--- Raw response body (redacted, truncated) ---');
    line((string) $report->result->rawBodyExcerpt);
    line('');
}

writeReportIfRequested($report, $probes, $options);

line('API test complete.');
exit($report->fieldMap !== null && !$report->fieldMap->isUsable() ? 2 : 0);

/**
 * @param list<string> $argv
 * @return array<string,string|bool>
 */
function parseArgs(array $argv): array
{
    $options = [];
    foreach ($argv as $arg) {
        if (!str_starts_with($arg, '--')) {
            continue;
        }
        $arg = substr($arg, 2);
        if (str_contains($arg, '=')) {
            [$key, $value] = explode('=', $arg, 2);
            $options[$key] = $value;
        } else {
            $options[$arg] = true;
        }
    }
    return $options;
}

function line(string $text = ''): void
{
    echo $text, PHP_EOL;
}

/** @param array<string,mixed> $options */
function writeReportIfRequested(
    \MandiUpdate\Services\DataGov\ApiTestReport $report,
    array $probes,
    array $options
): void {
    if (!isset($options['report'])) {
        return;
    }

    $path = $options['report'] === true
        ? rtrim((string) Config::get('app.paths.api_tests'), '/') . '/api-test-' . date('Ymd-His') . '.md'
        : (string) $options['report'];

    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }

    $markdown = (new ApiTestMarkdownWriter())->render($report, $probes);

    if (@file_put_contents($path, $markdown) === false) {
        line('Could not write the report to ' . $path);
        return;
    }

    line('Report written to ' . $path);
}

function tableExists(Database $db, string $table): bool
{
    try {
        $db->run("SELECT 1 FROM `$table` LIMIT 1");
        return true;
    } catch (Throwable) {
        return false;
    }
}
