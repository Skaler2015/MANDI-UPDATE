<?php
declare(strict_types=1);

/**
 * Offline test suite:  php tests/run_tests.php
 *
 * Exercises normalisation, field discovery, response parsing, retry behaviour
 * and the duplicate rules. No network and no MySQL: HTTP is replayed through
 * ArrayHttpClient and persistence runs against an in-memory SQLite database.
 *
 * ------------------------------------------------------------------------
 * ABOUT THE FIXTURES
 * Every record below is SYNTHETIC TEST DATA invented for this suite. The
 * values are deliberately marked (TEST-STATE, TEST-MANDI …) so they can never
 * be mistaken for real mandi prices, and the field *names* used here are
 * hypothetical spellings chosen to exercise the discovery code — they are NOT
 * a claim about what data.gov.in returns. The authoritative field names come
 * from `php bin/api_test.php` run against the live API.
 * ------------------------------------------------------------------------
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Tests run on the command line only.');
}

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/schema_sqlite.php';

use MandiUpdate\Core\Config;
use MandiUpdate\Core\Database;
use MandiUpdate\Core\Http\ArrayHttpClient;
use MandiUpdate\Core\Http\HttpResponse;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Str;
use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Services\DataGov\ApiResponseParser;
use MandiUpdate\Services\DataGov\ApiSettings;
use MandiUpdate\Services\DataGov\DataGovApiClient;
use MandiUpdate\Services\DataGov\FieldMap;
use MandiUpdate\Services\DataGov\RecordNormalizer;
use MandiUpdate\Services\Import\PersistOutcome;
use MandiUpdate\Core\Cache;
use MandiUpdate\Core\PageCache;
use MandiUpdate\Core\RateLimiter;
use MandiUpdate\Core\Router;
use MandiUpdate\Services\Maintenance\DatabaseBackup;
use MandiUpdate\Models\SeoPageRepository;
use MandiUpdate\Models\SiteSettingsRepository;
use MandiUpdate\Models\TaxonomyAdminRepository;
use MandiUpdate\Services\Chart\SvgLineChart;
use MandiUpdate\Services\Seo\SchemaBuilder;
use MandiUpdate\Services\Seo\SitemapGenerator;
use MandiUpdate\Helpers\Trend;
use MandiUpdate\Helpers\Url;
use MandiUpdate\Services\Import\ImportFactory;
use MandiUpdate\Services\Import\ImportOptions;
use MandiUpdate\Services\Import\PricePersister;

$passed = 0;
$failed = 0;

function test(string $name, callable $fn): void
{
    global $passed, $failed;

    try {
        $fn();
        $passed++;
        echo "  ✓ {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ {$name}\n      {$e->getMessage()}\n";
    }
}

function assertTrue(bool $condition, string $message = 'expected true'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            '%sexpected %s, got %s',
            $message === '' ? '' : $message . ': ',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

echo "\nString helpers\n";
test('squish collapses whitespace', function (): void {
    assertSame('Shri Ganganagar', Str::squish("  Shri   Ganganagar \n"));
});
test('cleanName normalises casing', function (): void {
    assertSame('Sikar', Str::cleanName('  SIKAR '));
    assertSame('West Bengal', Str::cleanName('west   bengal'));
});
test('cleanName treats NA/-/null tokens as missing', function (): void {
    foreach (['', ' ', '-', 'NA', 'n/a', 'NULL', 'Other'] as $token) {
        assertSame(null, Str::cleanName($token), "token '{$token}'");
    }
});
test('cleanName leaves Devanagari untouched', function (): void {
    assertSame('सीकर', Str::cleanName('  सीकर '));
});
test('compareKey folds case and punctuation', function (): void {
    assertSame(Str::compareKey('Shri Ganganagar'), Str::compareKey('shri-ganganagar'));
    assertTrue(Str::compareKey('Sikar') !== Str::compareKey('Sikandra'));
});
test('slug builds URL-safe segments', function (): void {
    assertSame('sikar-mandi', Str::slug('Sikar  Mandi'));
    assertSame('shri-ganganagar', Str::slug('Shri Ganganagar'));
});
test('fieldKey canonicalises API field spellings', function (): void {
    assertSame('modalprice', Str::fieldKey('Modal_Price'));
    assertSame('modalprice', Str::fieldKey('Modal_x0020_Price'));
    assertSame('modalprice', Str::fieldKey('modal price'));
});

echo "\nFormatting\n";
test('Indian digit grouping', function (): void {
    assertSame('5,400', Format::indianNumber(5400));
    assertSame('12,34,567', Format::indianNumber(1234567));
    assertSame('999', Format::indianNumber(999));
});
test('rupee formatting', function (): void {
    assertSame('₹5,850', Format::rupees(5850));
    assertSame('—', Format::rupees(null));
});
test('Hindi date formatting', function (): void {
    assertSame('19 अगस्त 2026', Format::hindiDate('2026-08-19'));
});

echo "\nSecret redaction\n";
test('registered secret is masked', function (): void {
    Redactor::addSecret('super-secret-api-key-value');
    assertTrue(!str_contains(Redactor::scrub('key=super-secret-api-key-value'), 'super-secret-api-key-value'));
});
test('unknown api-key query parameter is masked', function (): void {
    $scrubbed = Redactor::scrub('https://api.example.com/x?api-key=abcdef1234567890&format=json');
    assertTrue(!str_contains($scrubbed, 'abcdef1234567890'), 'key leaked: ' . $scrubbed);
    assertTrue(str_contains($scrubbed, 'format=json'), 'other params must survive');
});
test('mask shows only the shape of a key', function (): void {
    assertSame('NOT SET', Redactor::mask(null));
    assertTrue(str_contains(Redactor::mask('abcdefghijklmnop'), '****'));
});

echo "\nResponse parsing\n";
$parser = new ApiResponseParser();
test('envelope with records is parsed', function () use ($parser): void {
    $page = $parser->parse('{"status":"ok","total":2,"count":1,"limit":1,"offset":0,"records":[{"a":"1"}]}');
    assertSame(1, count($page->records));
    assertSame(2, $page->total);
    assertSame('ok', $page->status);
    assertTrue(in_array('records', $page->envelopeKeys, true));
});
test('bare array of records is accepted', function () use ($parser): void {
    $page = $parser->parse('[{"a":"1"},{"a":"2"}]');
    assertSame(2, count($page->records));
});
test('XML response is reported, not parsed', function () use ($parser): void {
    try {
        $parser->parse('<?xml version="1.0"?><result/>', 'application/xml');
        throw new RuntimeException('expected an exception');
    } catch (RuntimeException $e) {
        assertTrue(str_contains($e->getMessage(), 'XML'), $e->getMessage());
    }
});
test('an error envelope is a failure even when the HTTP status is 200', function () use ($parser): void {
    // The shape data.gov.in returns for a retired or mistyped resource id.
    $body = '{"message":"Meta not found","version":"2.2.0","status":"error","total":0,'
        . '"count":0,"limit":"5","offset":"0","field":[],"records":[]}';

    try {
        $parser->parse($body);
        throw new RuntimeException('expected an exception');
    } catch (RuntimeException $e) {
        assertTrue(str_contains($e->getMessage(), 'Meta not found'), $e->getMessage());
        assertTrue(str_contains($e->getMessage(), 'resource id'), 'the message should point at the likely cause');
    }
});
test('a healthy envelope with status ok still parses', function () use ($parser): void {
    $page = $parser->parse('{"status":"ok","total":1,"count":1,"records":[{"state":"TEST-STATE"}]}');
    assertSame(1, count($page->records));
});
test('missing record list names the keys that were present', function () use ($parser): void {
    try {
        $parser->parse('{"status":"error","message":"Invalid API key"}');
        throw new RuntimeException('expected an exception');
    } catch (RuntimeException $e) {
        assertTrue(str_contains($e->getMessage(), 'status'), $e->getMessage());
        assertTrue(str_contains($e->getMessage(), 'Invalid API key'), $e->getMessage());
    }
});

echo "\nField discovery\n";
test('snake_case spellings resolve', function (): void {
    $map = (new FieldMap())->resolve(['state', 'district', 'market', 'commodity', 'variety', 'grade', 'arrival_date', 'min_price', 'max_price', 'modal_price']);
    assertTrue($map->isUsable(), 'required fields: ' . implode(',', $map->missingRequired));
    assertSame('modal_price', $map->key('modal_price'));
});
test('Title_Case and _x0020_ spellings resolve to the same canonical fields', function (): void {
    $map = (new FieldMap())->resolve(['State', 'District', 'Market', 'Commodity', 'Arrival_Date', 'Modal_x0020_Price', 'Min_x0020_Price']);
    assertTrue($map->isUsable(), 'required fields missing: ' . implode(',', $map->missingRequired));
    assertSame('Modal_x0020_Price', $map->key('modal_price'));
    assertSame('Min_x0020_Price', $map->key('min_price'));
});
test('missing required fields are reported, not guessed', function (): void {
    $map = (new FieldMap())->resolve(['state', 'district', 'market', 'commodity', 'arrival_date']);
    assertTrue(!$map->isUsable());
    assertSame(['modal_price'], $map->missingRequired);
});
test('unrecognised fields are listed with suggestions', function (): void {
    $map = (new FieldMap())->resolve(['state', 'district', 'market', 'commodity', 'arrival_date', 'modal_price', 'msp_price_reference']);
    assertTrue(in_array('msp_price_reference', $map->unmapped, true));
});
test('a pinned mapping wins over discovery', function (): void {
    $map = (new FieldMap(['modal_price' => 'custom_modal']))
        ->resolve(['state', 'district', 'market', 'commodity', 'arrival_date', 'custom_modal', 'modal_price']);
    assertSame('custom_modal', $map->key('modal_price'));
});

echo "\nRecord normalisation\n";
$fields = (new FieldMap())->resolve(['state', 'district', 'market', 'commodity', 'variety', 'grade', 'arrival_date', 'min_price', 'max_price', 'modal_price', 'arrivals']);
$normalizer = new RecordNormalizer($fields);

/** SYNTHETIC TEST RECORD — not real mandi data. */
$sampleRecord = [
    'state'        => 'TEST-STATE',
    'district'     => 'TEST-DISTRICT',
    'market'       => 'TEST-MANDI',
    'commodity'    => 'TEST-CROP',
    'variety'      => 'Other',
    'grade'        => 'FAQ',
    'arrival_date' => '19/08/2026',
    'min_price'    => '5,400',
    'max_price'    => '6100',
    'modal_price'  => '5850',
    'arrivals'     => '12.5',
];

test('a well-formed record normalises', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize($sampleRecord);
    assertTrue($result->valid, $result->errorSummary());
    assertSame('2026-08-19', $result->price->priceDate);
    assertSame(5400.0, $result->price->minPrice);
    assertSame(5850.0, $result->price->modalPrice);
    assertSame(12.5, $result->price->arrival);
    assertSame(null, $result->price->variety, '"Other" carries no information');
    assertSame('FAQ', $result->price->grade);
});
test('currency symbols and separators are stripped', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize(['modal_price' => '₹ 5,850', 'min_price' => 'Rs 5400'] + $sampleRecord);
    assertTrue($result->valid, $result->errorSummary());
    assertSame(5850.0, $result->price->modalPrice);
});
test('a missing modal price is rejected with a reason', function () use ($normalizer, $sampleRecord): void {
    $record = $sampleRecord;
    $record['modal_price'] = '';
    $result = $normalizer->normalize($record);
    assertTrue(!$result->valid);
    assertTrue(str_contains($result->errorSummary(), 'modal_price'), $result->errorSummary());
    assertSame($record, $result->raw, 'the raw record travels with the failure');
});
test('an unparseable date is rejected', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize(['arrival_date' => 'not-a-date'] + $sampleRecord);
    assertTrue(!$result->valid);
    assertTrue(str_contains($result->errorSummary(), 'arrival_date'), $result->errorSummary());
});
test('a future date is rejected', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize(['arrival_date' => (new DateTimeImmutable('+10 days'))->format('d/m/Y')] + $sampleRecord);
    assertTrue(!$result->valid);
    assertTrue(str_contains($result->errorSummary(), 'future'), $result->errorSummary());
});
test('min > max is kept but flagged', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize(['min_price' => '7000', 'max_price' => '6000'] + $sampleRecord);
    assertTrue($result->valid, $result->errorSummary());
    assertTrue($result->warnings !== [], 'expected a warning');
});
test('missing state is rejected', function () use ($normalizer, $sampleRecord): void {
    $result = $normalizer->normalize(['state' => '  '] + $sampleRecord);
    assertTrue(!$result->valid);
    assertTrue(str_contains($result->errorSummary(), 'state'), $result->errorSummary());
});
test('the record hash ignores casing and spacing', function () use ($normalizer, $sampleRecord): void {
    $a = $normalizer->normalize($sampleRecord)->price->recordHash();
    $b = $normalizer->normalize(['market' => ' test-mandi ', 'state' => 'test-state'] + $sampleRecord)->price->recordHash();
    assertSame($a, $b);
});
test('the record hash separates different commodities', function () use ($normalizer, $sampleRecord): void {
    $a = $normalizer->normalize($sampleRecord)->price->recordHash();
    $b = $normalizer->normalize(['commodity' => 'TEST-CROP-2'] + $sampleRecord)->price->recordHash();
    assertTrue($a !== $b);
});

echo "\nAPI client behaviour\n";
$settings = new ApiSettings('https://api.example.test/resource', 'test-resource-id', 'test-key-1234567890', 'json', 5, 2, 2, 0, 10, 3, 0);

test('the request URL carries key, format, limit and offset', function () use ($settings): void {
    $client = new DataGovApiClient($settings, new ArrayHttpClient([]));
    $url = $client->buildUrl(10, 20, ['state' => 'Rajasthan']);
    assertTrue(str_contains($url, 'api-key=test-key-1234567890'));
    assertTrue(str_contains($url, 'format=json'));
    assertTrue(str_contains($url, 'limit=10'));
    assertTrue(str_contains($url, 'offset=20'));
    assertTrue(str_contains(urldecode($url), 'filters[state]=Rajasthan'), urldecode($url));
});
test('the displayed URL never contains the key', function () use ($settings): void {
    $client = new DataGovApiClient($settings, new ArrayHttpClient([]));
    assertTrue(!str_contains($client->buildRedactedUrl(10, 0), 'test-key-1234567890'));
});
test('a 500 is retried and then succeeds', function () use ($settings): void {
    $http = new ArrayHttpClient([
        new HttpResponse(500, 'upstream error', 12.0),
        new HttpResponse(200, '{"records":[{"state":"TEST-STATE"}]}', 15.0),
    ]);
    $result = (new DataGovApiClient($settings, $http))->fetchPage(1);
    assertTrue($result->ok, (string) $result->error);
    assertSame(2, $result->attempts);
});
test('a 401 is not retried', function () use ($settings): void {
    $http = new ArrayHttpClient([
        new HttpResponse(401, 'invalid key', 5.0),
        new HttpResponse(200, '{"records":[]}', 5.0),
    ]);
    $result = (new DataGovApiClient($settings, $http))->fetchPage(1);
    assertTrue(!$result->ok);
    assertSame(1, $result->attempts, 'a rejected key must not be retried');
    assertTrue(str_contains((string) $result->error, 'API key'), (string) $result->error);
});
test('a network timeout is retried up to the configured limit', function () use ($settings): void {
    $http = new ArrayHttpClient([
        new HttpResponse(0, '', 1.0, 'cURL error 28: timed out'),
        new HttpResponse(0, '', 1.0, 'cURL error 28: timed out'),
        new HttpResponse(0, '', 1.0, 'cURL error 28: timed out'),
    ]);
    $result = (new DataGovApiClient($settings, $http))->fetchPage(1);
    assertTrue(!$result->ok);
    assertSame(3, $result->attempts, 'maxRetries=2 means 3 attempts');
});
test('failures are values, not exceptions', function () use ($settings): void {
    $result = (new DataGovApiClient($settings, new ArrayHttpClient([new HttpResponse(503, 'down', 1.0)])))->fetchPage(1);
    assertTrue(!$result->ok);
    assertTrue($result->error !== null);
});
test('pagination stops when a short page comes back', function () use ($settings): void {
    $full = '{"records":[' . implode(',', array_fill(0, 10, '{"state":"TEST-STATE"}')) . ']}';
    $http = new ArrayHttpClient([
        new HttpResponse(200, $full, 5.0),
        new HttpResponse(200, '{"records":[{"state":"TEST-STATE"}]}', 5.0),
    ]);
    $client = new DataGovApiClient($settings, $http);
    $pages = 0;
    $client->fetchAll([], null, function () use (&$pages): void {
        $pages++;
    });
    assertSame(2, $pages);
    assertTrue(str_contains($http->requestedUrls[1], 'offset=10'), $http->requestedUrls[1]);
});
test('pagination cannot exceed the configured page ceiling', function () use ($settings): void {
    $full = '{"records":[' . implode(',', array_fill(0, 10, '{"state":"TEST-STATE"}')) . ']}';
    $http = new ArrayHttpClient(array_fill(0, 20, new HttpResponse(200, $full, 1.0)));
    $client = new DataGovApiClient($settings, $http);
    $client->fetchAll();
    assertSame(3, count($http->requestedUrls), 'maxPages=3');
});

echo "\nDuplicate handling (SQLite)\n";
$pdo = makeSqliteSchema();
Database::setTestConnection($pdo);
$db = Database::instance();
$taxonomy = new TaxonomyRepository($db);
$prices = new MandiPriceRepository($db);
$persister = new PricePersister($taxonomy, $prices);
$price = $normalizer->normalize($sampleRecord)->price;

test('the first import inserts', function () use ($persister, $price): void {
    assertSame(PersistOutcome::INSERT, $persister->persist($price)->action);
});
test('re-importing the same record inserts nothing', function () use ($persister, $price, $prices): void {
    $outcome = $persister->persist($price);
    assertSame(PersistOutcome::SKIP, $outcome->action, $outcome->reason);
    assertSame(1, $prices->countAll(), 'no duplicate row');
});
test('a differently-cased duplicate still matches', function () use ($persister, $normalizer, $sampleRecord, $prices): void {
    $variant = $normalizer->normalize(['market' => 'test-mandi', 'state' => 'test-state'] + $sampleRecord)->price;
    assertSame(PersistOutcome::SKIP, $persister->persist($variant)->action);
    assertSame(1, $prices->countAll());
});
test('a changed price updates in place', function () use ($persister, $normalizer, $sampleRecord, $prices): void {
    $changed = $normalizer->normalize(['modal_price' => '5900'] + $sampleRecord)->price;
    $outcome = $persister->persist($changed);
    assertSame(PersistOutcome::UPDATE, $outcome->action, $outcome->reason);
    assertTrue(isset($outcome->changes['modal_price']));
    assertSame(1, $prices->countAll(), 'an update must not add a row');
    assertSame(5900.0, (float) $prices->findByHash($changed->recordHash())['modal_price']);
});
test('a null from the feed does not erase a stored value', function () use ($persister, $normalizer, $sampleRecord, $prices, $price): void {
    // The row now holds modal 5900 from the previous test; resend it with the
    // min price missing, so the only difference is the absent field.
    $stripped = ['modal_price' => '5900', 'min_price' => ''] + $sampleRecord;
    $outcome = $persister->persist($normalizer->normalize($stripped)->price);
    assertSame(PersistOutcome::SKIP, $outcome->action, $outcome->reason);
    assertSame(5400.0, (float) $prices->findByHash($price->recordHash())['min_price']);
});
test('a manually edited row is not overwritten by the feed', function () use ($persister, $normalizer, $sampleRecord, $prices, $db, $price): void {
    $db->run('UPDATE mandi_prices SET is_manually_edited = 1 WHERE record_hash = :h', ['h' => $price->recordHash()]);
    $changed = $normalizer->normalize(['modal_price' => '9999'] + $sampleRecord)->price;
    $outcome = $persister->persist($changed);
    assertSame(PersistOutcome::SKIP, $outcome->action);
    assertTrue(str_contains($outcome->reason, 'manually edited'), $outcome->reason);
    assertSame(5900.0, (float) $prices->findByHash($price->recordHash())['modal_price']);
    $db->run('UPDATE mandi_prices SET is_manually_edited = 0 WHERE record_hash = :h', ['h' => $price->recordHash()]);
});
test('taxonomy rows are reused, not duplicated', function () use ($persister, $normalizer, $sampleRecord, $db): void {
    $other = $normalizer->normalize(['commodity' => 'TEST-CROP-2'] + $sampleRecord)->price;
    $persister->persist($other);
    assertSame(1, (int) $db->scalar('SELECT COUNT(*) FROM markets'));
    assertSame(2, (int) $db->scalar('SELECT COUNT(*) FROM commodities'));
});
test('a dry run writes nothing', function () use ($taxonomy, $prices, $normalizer, $sampleRecord, $db): void {
    $before = (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices');
    $dry = new PricePersister($taxonomy, $prices, true);
    $outcome = $dry->persist($normalizer->normalize(['market' => 'TEST-MANDI-NEW'] + $sampleRecord)->price);
    assertSame(PersistOutcome::INSERT, $outcome->action);
    assertTrue($outcome->newEntities !== [], 'a new market should be reported');
    assertSame($before, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'), 'dry run must not write');
});

echo "\nImporter end-to-end (SQLite + replayed HTTP)\n";

/** Builds a synthetic feed page. SYNTHETIC TEST DATA — not real mandi prices. */
$feedPage = static function (int $count, string $modal = '5850', bool $withBadRecord = false, ?int $total = null): string {
    $records = [];
    for ($i = 0; $i < $count; $i++) {
        $records[] = [
            'state' => 'TEST-STATE', 'district' => 'TEST-DISTRICT', 'market' => 'TEST-MANDI',
            'commodity' => 'TEST-CROP-' . $i, 'variety' => 'Local', 'grade' => 'FAQ',
            'arrival_date' => '19/08/2026', 'min_price' => '5400', 'max_price' => '6100',
            'modal_price' => $modal, 'arrivals' => '10',
        ];
    }
    if ($withBadRecord) {
        $records[] = [
            'state' => 'TEST-STATE', 'district' => 'TEST-DISTRICT', 'market' => 'TEST-MANDI',
            'commodity' => 'TEST-CROP-BAD', 'variety' => '', 'grade' => '',
            'arrival_date' => 'not-a-date', 'min_price' => '', 'max_price' => '', 'modal_price' => '', 'arrivals' => '',
        ];
    }
    // `total` is the size of the whole dataset, not of this page — the importer
    // uses it to know when to stop paginating.
    return (string) json_encode([
        'status'  => 'ok',
        'total'   => $total ?? count($records),
        'count'   => count($records),
        'records' => $records,
    ]);
};

$importSettings = new ApiSettings('https://api.example.test/resource', 'rid', 'test-key-1234567890', 'json', 5, 2, 0, 0, 5, 3, 0);

test('a first import inserts every valid record and logs the run', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    $client = new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(3), 10.0)]));

    $summary = ImportFactory::make($db, $client)->run(new ImportOptions([], null, 'test'));

    assertSame('success', $summary->status, (string) $summary->error);
    assertSame(3, $summary->fetched);
    assertSame(3, $summary->inserted);
    assertSame(3, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'));

    $log = $db->selectOne('SELECT * FROM import_logs ORDER BY id DESC LIMIT 1');
    assertSame('success', (string) $log['status']);
    assertSame(3, (int) $log['records_inserted']);
    assertTrue($log['completed_at'] !== null, 'the log row must be closed');
});

test('re-importing the same feed writes nothing new', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $first = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(3), 10.0)])));
    $first->run(new ImportOptions([], null, 'test'));

    $second = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(3), 10.0)])));
    $summary = $second->run(new ImportOptions([], null, 'test'));

    assertSame(0, $summary->inserted);
    assertSame(0, $summary->updated);
    assertSame(3, $summary->skipped);
    assertSame(3, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'), 'no duplicate rows');
});

test('a changed feed updates in place', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(2), 10.0)])))
        ->run(new ImportOptions([], null, 'test'));

    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(2, '6000'), 10.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame(2, $summary->updated);
    assertSame(2, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'));
    assertSame(6000.0, (float) $db->scalar('SELECT modal_price FROM mandi_prices LIMIT 1'));
});

test('rejected records are counted, stored and do not stop the run', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    $client = new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(2, '5850', true), 10.0)]));

    $summary = ImportFactory::make($db, $client)->run(new ImportOptions([], null, 'test'));

    assertSame('partial', $summary->status);
    assertSame(2, $summary->inserted);
    assertSame(1, $summary->failed);
    assertSame(1, (int) $db->scalar('SELECT COUNT(*) FROM import_record_errors'));

    $error = $db->selectOne('SELECT * FROM import_record_errors LIMIT 1');
    assertTrue(str_contains((string) $error['reason'], 'arrival_date'), (string) $error['reason']);
    assertTrue(str_contains((string) $error['raw_record'], 'TEST-CROP-BAD'), 'the raw record must be kept');
});

test('a missing required field aborts before anything is written', function () use ($importSettings): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    // A response with no price column at all — the shape an upstream rename would produce.
    $body = (string) json_encode(['records' => [[
        'state' => 'TEST-STATE', 'district' => 'TEST-DISTRICT', 'market' => 'TEST-MANDI',
        'commodity' => 'TEST-CROP', 'arrival_date' => '19/08/2026', 'some_new_price_name' => '5850',
    ]]]);

    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $body, 10.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame('failed', $summary->status);
    assertTrue(str_contains((string) $summary->error, 'modal_price'), (string) $summary->error);
    assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'), 'nothing may be written');
});

test('an API failure is logged and never throws', function () use ($importSettings): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(503, 'upstream down', 5.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame('failed', $summary->status);
    assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'));

    $log = $db->selectOne('SELECT * FROM import_logs ORDER BY id DESC LIMIT 1');
    assertSame('failed', (string) $log['status']);
    assertTrue($log['error_message'] !== null);
    assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM api_health_checks WHERE success = 1'));
    assertTrue((int) $db->scalar('SELECT COUNT(*) FROM api_health_checks') > 0, 'the failure must reach the health log');
});

test('an error envelope fails the import instead of logging a clean empty run', function () use ($importSettings): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $body = '{"message":"Meta not found","status":"error","total":0,"count":0,"records":[]}';
    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $body, 12.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame('failed', $summary->status, 'a 200 carrying an error envelope must not count as success');
    assertTrue(str_contains((string) $summary->error, 'Meta not found'), (string) $summary->error);
    assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'));
});
test('pagination walks until the feed is exhausted', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    // pageLimit is 5: a full page then a short page.
    $http = new ArrayHttpClient([
        new HttpResponse(200, $feedPage(5, '5850', false, 7), 10.0),
        new HttpResponse(200, $feedPage(2, '5850', false, 7), 10.0),
    ]);
    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, $http))->run(new ImportOptions([], null, 'test'));

    assertSame(7, $summary->fetched);
    assertSame(2, $summary->apiRequests);
    assertTrue(str_contains($http->requestedUrls[1], 'offset=5'), $http->requestedUrls[1]);
});

echo "\nResult window and query splitting\n";

/**
 * The refusal the live endpoint sends when offset + limit passes 10,000:
 * HTTP 200, no `records` key, and the Elasticsearch complaint nested inside
 * `message`. Copied from a real response, not invented.
 */
$windowRefusal = (string) json_encode([
    'message' => (string) json_encode([
        'error' => ['root_cause' => [[
            'type'   => 'query_phase_execution_exception',
            'reason' => 'Result window is too large, from + size must be less than or equal to: [10000] but was [10001]. '
                . 'See the scroll api for a more efficient way to request large data sets. This limit can be set by '
                . 'changing the [index.max_result_window] index level setting.',
        ]]],
        'status' => 500,
    ]),
    'version' => '2.2.0',
    'status'  => 'error',
]);

test('the result-window refusal is recognised, not reported as a broken feed', function () use ($parser, $windowRefusal): void {
    try {
        $parser->parse($windowRefusal, 'application/json');
        assertTrue(false, 'parsing should have raised');
    } catch (\MandiUpdate\Services\DataGov\ResultWindowExceeded $e) {
        assertSame(10000, $e->window);
        assertSame(10001, $e->requested);
        assertTrue(str_contains($e->getMessage(), 'Split') || str_contains($e->getMessage(), 'split'), $e->getMessage());
    }
});

test('a page past the window is refused locally instead of being requested', function (): void {
    $settings = new ApiSettings('https://api.example.test/resource', 'rid', 'test-key-1234567890', 'json', 5, 2, 0, 0, 5, 20, 0, [], 10);
    $http = new ArrayHttpClient([]);

    $result = (new DataGovApiClient($settings, $http))->fetchPage(5, 10);

    assertTrue(!$result->ok);
    assertTrue($result->resultWindowExceeded, 'the caller must be able to tell this apart from a real failure');
    assertSame(0, count($http->requestedUrls), 'a guaranteed refusal is not worth a round trip');
});

/** SYNTHETIC TEST DATA — not real mandi prices. */
$rowsFor = static function (string $state, int $from, int $to): array {
    $rows = [];
    for ($i = $from; $i < $to; $i++) {
        $rows[] = [
            'state' => $state, 'district' => 'TEST-DISTRICT', 'market' => 'TEST-MANDI',
            'commodity' => 'TEST-CROP-' . $i, 'variety' => 'Local', 'grade' => 'FAQ',
            'arrival_date' => '19/08/2026', 'min_price' => '5400', 'max_price' => '6100',
            'modal_price' => '5850',
        ];
    }

    return $rows;
};
$envelope = static fn (array $records, int $total): string => (string) json_encode([
    'status' => 'ok', 'total' => $total, 'count' => count($records), 'records' => $records,
]);

// pageLimit 5 and a result window of 10: the walk may ask for offset 0 and 5,
// and offset 10 is past the window — the same shape as the live feed, scaled
// down so a test can reach the edge in two pages.
$windowedSettings = new ApiSettings('https://api.example.test/resource', 'rid', 'test-key-1234567890', 'json', 5, 2, 0, 0, 5, 20, 0, [], 10, 'state', 'district');

test('a walk cut short by the window is re-asked state by state', function () use ($windowedSettings, $rowsFor, $envelope): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $http = new ArrayHttpClient([
        // Pass 1: two full pages, and the feed says there are 12 rows in all.
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 0, 5), 12), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-B', 0, 5), 12), 10.0),
        // Split by state: each query starts again at offset 0 and reaches rows
        // pass 1 never could.
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 0, 5), 6), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 5, 6), 6), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-B', 0, 5), 6), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-B', 5, 6), 6), 10.0),
    ]);

    $summary = ImportFactory::make($db, new DataGovApiClient($windowedSettings, $http))->run(new ImportOptions([], null, 'test'));

    assertSame('success', $summary->status, (string) $summary->error);
    assertSame(6, count($http->requestedUrls), 'two pages, then one split query per state');
    assertTrue(str_contains(urldecode($http->requestedUrls[2]), 'filters[state]=TEST-STATE-A'), urldecode($http->requestedUrls[2]));
    assertTrue(str_contains(urldecode($http->requestedUrls[4]), 'filters[state]=TEST-STATE-B'), urldecode($http->requestedUrls[4]));
    assertSame(12, $summary->inserted, 'the rows beyond the window are reached');
    assertSame(10, $summary->skipped, 'the overlap with pass 1 is recognised by record hash');
    assertSame(12, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'));
});

test('a state known only to the database is still queried for', function () use ($windowedSettings, $rowsFor, $envelope): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    // A state from an earlier run whose rows all sit past the window this time:
    // without the database half of the split it would never be asked for.
    $db->insert('states', ['name' => 'TEST-STATE-C', 'name_key' => 'test state c', 'slug' => 'test-state-c']);

    $http = new ArrayHttpClient([
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 0, 5), 12), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 5, 10), 12), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 0, 5), 10), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 5, 10), 10), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-C', 0, 2), 2), 10.0),
    ]);

    $summary = ImportFactory::make($db, new DataGovApiClient($windowedSettings, $http))->run(new ImportOptions([], null, 'test'));

    assertSame('success', $summary->status, (string) $summary->error);
    assertTrue(str_contains(urldecode($http->requestedUrls[4]), 'filters[state]=TEST-STATE-C'), urldecode($http->requestedUrls[4]));
    assertSame(12, $summary->inserted, '10 for state A plus the 2 only the database knew where to look for');
});

test('--no-partition stops at the window and imports only what one query reaches', function () use ($windowedSettings, $rowsFor, $envelope): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $http = new ArrayHttpClient([
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-A', 0, 5), 12), 10.0),
        new HttpResponse(200, $envelope($rowsFor('TEST-STATE-B', 0, 5), 12), 10.0),
    ]);

    $summary = ImportFactory::make($db, new DataGovApiClient($windowedSettings, $http))
        ->run(new ImportOptions([], null, 'test', false, false));

    assertSame('success', $summary->status, 'a window that stops the walk is a limit, not a failure');
    assertSame(2, count($http->requestedUrls), 'no split queries are made');
    assertSame(10, $summary->inserted);
});

test('a query already narrowed to one state is split on district instead', function () use ($windowedSettings, $rowsFor, $envelope): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $withDistrict = static function (array $rows, string $district): array {
        return array_map(static fn (array $row): array => ['district' => $district] + $row, $rows);
    };

    $http = new ArrayHttpClient([
        new HttpResponse(200, $envelope($withDistrict($rowsFor('TEST-STATE-A', 0, 5), 'TEST-DIST-1'), 12), 10.0),
        new HttpResponse(200, $envelope($withDistrict($rowsFor('TEST-STATE-A', 5, 10), 'TEST-DIST-2'), 12), 10.0),
        new HttpResponse(200, $envelope($withDistrict($rowsFor('TEST-STATE-A', 0, 5), 'TEST-DIST-1'), 5), 10.0),
        new HttpResponse(200, $envelope($withDistrict($rowsFor('TEST-STATE-A', 5, 10), 'TEST-DIST-2'), 5), 10.0),
    ]);

    $summary = ImportFactory::make($db, new DataGovApiClient($windowedSettings, $http))
        ->run(new ImportOptions(['state' => 'TEST-STATE-A'], null, 'test'));

    assertSame('success', $summary->status, (string) $summary->error);
    assertTrue(str_contains(urldecode($http->requestedUrls[2]), 'filters[district]=TEST-DIST-1'), urldecode($http->requestedUrls[2]));
    assertTrue(str_contains(urldecode($http->requestedUrls[2]), 'filters[state]=TEST-STATE-A'), 'the caller\'s own filter is kept');
});

test('maxRecords caps the run', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    $http = new ArrayHttpClient([new HttpResponse(200, $feedPage(2), 10.0), new HttpResponse(200, $feedPage(5), 10.0)]);

    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, $http))->run(new ImportOptions([], 2, 'test'));

    assertSame(2, $summary->fetched);
    assertSame(1, count($http->requestedUrls), 'only one request should be made');
});

test('a dry run writes no prices but still logs', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $summary = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(3), 10.0)])))
        ->run(new ImportOptions([], null, 'test', true));

    assertSame('success', $summary->status);
    assertSame(3, $summary->inserted, 'the decision is still reported');
    assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM mandi_prices'), 'but nothing is written');
});

test('the frequency guard blocks a too-early run', function () use ($importSettings, $feedPage): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    $service = ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(1), 10.0)])));

    assertTrue($service->isDueToRun(60), 'the first run is always due');
    $service->run(new ImportOptions([], null, 'test'));
    assertTrue(!$service->isDueToRun(60), 'a run minutes later is not due');
    assertTrue($service->isDueToRun(0), 'a zero interval is always due');
});

test('the import lock refuses a second concurrent run', function (): void {
    $path = sys_get_temp_dir() . '/mandiupdate-test-' . getmypid() . '.lock';
    $first = new \MandiUpdate\Services\Import\ImportLock($path);
    $second = new \MandiUpdate\Services\Import\ImportLock($path);

    assertTrue($first->acquire(), 'the first lock should be granted');
    assertTrue(!$second->acquire(), 'the second must be refused');

    $first->release();
    assertTrue($second->acquire(), 'released locks are reusable');
    $second->release();
    @unlink($path);
});

echo "\nURL building\n";
test('market URLs carry the -mandi suffix exactly once', function (): void {
    assertSame('/rajasthan/sikar/sikar-mandi/', Url::market('rajasthan', 'sikar', 'sikar'));
    assertSame('/rajasthan/sikar/sikar-mandi/', Url::market('rajasthan', 'sikar', 'sikar-mandi'));
});
test('a market URL segment resolves back to both candidate slugs', function (): void {
    assertSame(['sikar-mandi', 'sikar'], Url::marketSlugCandidates('sikar-mandi'));
    assertSame(['sikar'], Url::marketSlugCandidates('sikar'));
});
test('nested URLs nest correctly', function (): void {
    assertSame('/rajasthan/sikar/sikar-mandi/mustard/', Url::marketCommodity('rajasthan', 'sikar', 'sikar', 'mustard'));
    assertSame('/commodity/mustard/', Url::commodity('mustard'));
});

echo "\nTrend arithmetic\n";
test('a rise is तेजी with the right delta', function (): void {
    $trend = Trend::between(5850.0, 5720.0, '2026-08-18');
    assertSame('तेजी', $trend->label());
    assertSame(130.0, $trend->change());
    assertSame(2.27, $trend->percent());
});
test('a fall is मंदी', function (): void {
    assertSame('मंदी', Trend::between(5600.0, 5720.0)->label());
});
test('no change is स्थिर', function (): void {
    assertSame('स्थिर', Trend::between(5720.0, 5720.0)->label());
});
test('a missing comparison is reported, not shown as flat', function (): void {
    $trend = Trend::between(5850.0, null);
    assertTrue(!$trend->known());
    assertSame('—', $trend->formatted());
    assertSame('तुलना उपलब्ध नहीं', $trend->label());
});

echo "\nPublic site routes (SQLite + replayed HTTP)\n";

/**
 * Seeds two mandis x two crops across two dates by running the real importer,
 * so the routing tests read exactly what an import would have written.
 * SYNTHETIC TEST DATA throughout.
 */
$seedSite = static function (): Database {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();

    $settings = new ApiSettings('https://api.example.test/resource', 'rid', 'test-key-1234567890', 'json', 5, 2, 0, 0, 50, 3, 0);

    $build = static function (string $date, string $modal): string {
        $records = [];
        foreach (['TEST-SIKAR', 'TEST-JAIPUR'] as $market) {
            foreach (['TEST-MUSTARD', '<b>TEST-GUAR</b>'] as $commodity) {
                $records[] = [
                    'state' => 'TEST-STATE', 'district' => 'TEST-DISTRICT', 'market' => $market,
                    'commodity' => $commodity, 'variety' => 'Local', 'grade' => 'FAQ',
                    'arrival_date' => $date, 'min_price' => '5400', 'max_price' => '6100',
                    'modal_price' => $modal, 'arrivals' => '12.5',
                ];
            }
        }
        return (string) json_encode(['status' => 'ok', 'total' => count($records), 'count' => count($records), 'records' => $records]);
    };

    $yesterday = date('d/m/Y', strtotime('-1 day'));
    $today = date('d/m/Y');

    ImportFactory::make($db, new DataGovApiClient($settings, new ArrayHttpClient([new HttpResponse(200, $build($yesterday, '5720'), 5.0)])))
        ->run(new ImportOptions([], null, 'test'));
    ImportFactory::make($db, new DataGovApiClient($settings, new ArrayHttpClient([new HttpResponse(200, $build($today, '5850'), 5.0)])))
        ->run(new ImportOptions([], null, 'test'));

    return $db;
};

/** Dispatches a path through the real router and returns the HTML. */
$get = static function (Database $db, string $path, array $query = []): string {
    $_GET = $query;
    ob_start();
    (new Router($db))->dispatch($path);
    return (string) ob_get_clean();
};

$siteDb = $seedSite();

test('the seed produced the expected rows', function () use ($siteDb): void {
    assertSame(8, (int) $siteDb->scalar('SELECT COUNT(*) FROM mandi_prices'), '2 mandis x 2 crops x 2 days');
    assertSame(2, (int) $siteDb->scalar('SELECT COUNT(*) FROM markets'));
    assertSame(2, (int) $siteDb->scalar('SELECT COUNT(*) FROM commodities'));
});

test('the homepage lists real prices', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/');
    assertTrue(str_contains($html, 'आज का मंडी भाव'), 'missing H1');
    assertTrue(str_contains($html, 'Test-Sikar'), 'missing mandi name');
    assertTrue(str_contains($html, '₹5,850'), 'missing rupee-formatted modal price');
    assertTrue(str_contains($html, 'test-state'), 'missing state link');
});

test('the all-prices page paginates', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/mandi-bhav/', ['per' => '20']);
    assertTrue(str_contains($html, 'मंडी भाव आज'));
    assertTrue(str_contains($html, 'Test-Jaipur'));
});

test('the state page resolves and links its districts', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/');
    assertTrue(str_contains($html, 'Test-State मंडी भाव आज'), 'missing state H1');
    assertTrue(str_contains($html, '/test-state/test-district/'), 'missing district link');
});

test('the district page resolves and links its mandis', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/test-district/');
    assertTrue(str_contains($html, 'Test-District मंडी भाव आज'));
    assertTrue(str_contains($html, '/test-state/test-district/test-sikar-mandi/'), 'missing mandi link');
});

test('the mandi page resolves through the -mandi suffix', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/test-district/test-sikar-mandi/');
    assertTrue(str_contains($html, 'Test-Sikar मंडी भाव आज'), 'missing mandi H1');
    assertTrue(str_contains($html, 'Test-Mustard'), 'missing crop');
    assertTrue(str_contains($html, 'आसपास की मंडियां'), 'missing nearby mandis');
    assertTrue(str_contains($html, 'Test-Jaipur'), 'nearby mandi should be listed');
});

test('the mandi + crop page shows today, the trend and the history', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/test-district/test-sikar-mandi/test-mustard/');
    assertTrue(str_contains($html, 'Test-Sikar मंडी Test-Mustard भाव आज'), 'missing H1');
    assertTrue(str_contains($html, '₹5,850'), 'missing today price');
    assertTrue(str_contains($html, 'तेजी'), 'yesterday 5720 -> today 5850 is a rise');
    assertTrue(str_contains($html, 'भाव इतिहास'), 'missing history section');
    assertTrue(str_contains($html, '₹5,720'), 'missing yesterday price in the history');
});

test('history range switching works', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/test-district/test-sikar-mandi/test-mustard/', ['range' => '7']);
    assertTrue(str_contains($html, 'पिछले 7 दिन'));
    // Non-default ranges must not be indexed as separate landing pages.
    assertTrue(str_contains($html, 'name="robots" content="noindex, follow"'), 'range pages should be noindex');
});

test('the commodity page compares mandis', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/commodity/test-mustard/');
    assertTrue(str_contains($html, 'Test-Mustard मंडी भाव आज'));
    assertTrue(str_contains($html, 'Test-Sikar'));
    assertTrue(str_contains($html, 'Test-Jaipur'));
});

test('search finds a mandi by name', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/search/', ['q' => 'sikar']);
    assertTrue(str_contains($html, 'Test-Sikar'), 'mandi should be found');
    assertTrue(str_contains($html, '/test-state/test-district/test-sikar-mandi/'), 'result should link to the mandi');
});

test('search tolerates punctuation and casing', function () use ($siteDb): void {
    $repo = new \MandiUpdate\Models\PriceQueryRepository($siteDb);
    assertTrue($repo->search('TEST SIKAR') !== [], 'spaced query');
    assertTrue($repo->search('test-sikar') !== [], 'hyphenated query');
});

test('the suggest endpoint returns JSON, not HTML', function () use ($get, $siteDb): void {
    $json = $get($siteDb, '/api/suggest', ['q' => 'test-sik']);
    $data = json_decode($json, true);
    assertTrue(is_array($data) && isset($data['results']), 'expected a results key: ' . substr($json, 0, 120));
    assertTrue($data['results'] !== [], 'expected at least one suggestion');
    assertSame('market', $data['results'][0]['type']);
});

test('the suggest endpoint ignores one-character queries', function () use ($get, $siteDb): void {
    $data = json_decode($get($siteDb, '/api/suggest', ['q' => 't']), true);
    assertSame([], $data['results']);
});

test('an unknown path returns a 404 page that is not indexed', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/no-such-state/');
    assertTrue(str_contains($html, 'यह पेज नहीं मिला'), 'missing 404 content');
    assertTrue(str_contains($html, 'noindex'), '404 pages must not be indexed');
});

test('an invalid URL segment never reaches a query', function () use ($get, $siteDb): void {
    $html = $get($siteDb, '/test-state/<script>/');
    assertTrue(str_contains($html, 'यह पेज नहीं मिला'));
    assertTrue(!str_contains($html, '<script>'), 'the segment must not be echoed');
});

test('markup in a feed value is stripped before storage and never renders', function () use ($get, $siteDb): void {
    $name = (string) $siteDb->scalar("SELECT name FROM commodities WHERE slug LIKE '%guar%'");
    assertTrue(!str_contains($name, '<'), 'tags must be stripped from the stored name, got: ' . $name);

    $html = $get($siteDb, '/test-state/test-district/test-sikar-mandi/');
    assertTrue(!str_contains($html, '<b>TEST-GUAR</b>'), 'raw markup from the feed must never render');
    assertTrue(str_contains($html, 'Test-Guar'), 'the cleaned name should still be shown');
});

test('the arrival column is hidden when the feed carries no quantity', function () use ($get, $seedSite): void {
    Cache::flushAll();
    $db = $seedSite();

    // The real data.gov.in mandi feed has no arrival field at all.
    $db->run('UPDATE mandi_prices SET arrival = NULL');
    Cache::flushAll();

    $html = $get($db, '/test-state/test-district/test-sikar-mandi/');
    assertTrue(!str_contains($html, '<th class="num">आवक</th>'), 'an all-empty column should not be shown');
    assertTrue(str_contains($html, 'मॉडल भाव'), 'the price columns must still be there');
});
test('the arrival column appears when the data has it', function () use ($get, $seedSite): void {
    Cache::flushAll();
    $db = $seedSite(); // the seeder sends arrivals

    $html = $get($db, '/test-state/test-district/test-sikar-mandi/');
    assertTrue(str_contains($html, 'आवक'), 'a populated column should be shown');
});
test('every price page states the data date rather than claiming to be live', function () use ($get, $siteDb): void {
    foreach (['/', '/test-state/', '/test-state/test-district/test-sikar-mandi/'] as $path) {
        $html = $get($siteDb, $path);
        assertTrue(str_contains($html, 'उपलब्ध नवीनतम मंडी डेटा'), "missing freshness line on {$path}");
    }
});

test('legal and trust pages render', function () use ($get, $siteDb): void {
    foreach (['about-us', 'contact', 'privacy-policy', 'terms-and-conditions', 'disclaimer', 'data-source'] as $slug) {
        $html = $get($siteDb, '/' . $slug . '/');
        assertTrue(str_contains($html, '<h1>'), "no heading on /{$slug}/");
        assertTrue(!str_contains($html, 'यह पेज नहीं मिला'), "/{$slug}/ should exist");
    }
});

test('directory pages link every state and crop', function () use ($get, $siteDb): void {
    $states = $get($siteDb, '/states/');
    assertTrue(str_contains($states, '/test-state/'));

    $commodities = $get($siteDb, '/commodities/');
    assertTrue(str_contains($commodities, '/commodity/test-mustard/'));
});

test('an empty database still renders the homepage', function () use ($get): void {
    Database::setTestConnection(makeSqliteSchema());
    $html = $get(Database::instance(), '/');
    assertTrue(str_contains($html, 'अभी कोई मंडी भाव उपलब्ध नहीं'), 'expected the honest empty state');
    assertTrue(str_contains($html, 'noindex'), 'an empty homepage should not be indexed');
});

test('a broken database renders a service page, not a stack trace', function () use ($get): void {
    $broken = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    Database::setTestConnection($broken); // no tables at all

    $debug = Config::get('app.debug', false);

    Config::set('app.debug', false); // production behaviour
    $html = $get(Database::instance(), '/');
    assertTrue(str_contains($html, 'सेवा अस्थायी रूप से अनुपलब्ध'), 'expected the graceful failure page');
    assertTrue(!str_contains($html, 'SQLSTATE'), 'internals must not leak to visitors');

    Config::set('app.debug', true); // developer behaviour
    assertTrue(str_contains($get(Database::instance(), '/'), 'SQLSTATE'), 'debug mode should show the cause');

    Config::set('app.debug', $debug);
});

echo "\nStructured data\n";
test('the homepage graph carries WebSite with a SearchAction', function (): void {
    $json = (new SchemaBuilder('https://example.test'))->website('MandiUpdate', 'desc')->render();
    assertTrue(str_contains($json, 'application/ld+json'));

    $data = json_decode(strip_tags($json), true);
    assertSame('WebSite', $data['@graph'][0]['@type']);
    assertSame('SearchAction', $data['@graph'][0]['potentialAction']['@type']);
    assertTrue(str_contains($data['@graph'][0]['potentialAction']['target']['urlTemplate'], '{search_term_string}'));
});
test('breadcrumbs become a BreadcrumbList with absolute item URLs', function (): void {
    $builder = (new SchemaBuilder('https://example.test'))->breadcrumbs([
        ['label' => 'होम', 'url' => '/'],
        ['label' => 'Rajasthan', 'url' => '/rajasthan/'],
        ['label' => 'Sikar', 'url' => null],
    ], 'https://example.test/rajasthan/sikar/');

    $data = json_decode(strip_tags($builder->render()), true);
    $list = $data['@graph'][0];

    assertSame('BreadcrumbList', $list['@type']);
    assertSame(3, count($list['itemListElement']));
    assertSame('https://example.test/rajasthan/', $list['itemListElement'][1]['item']);
    assertSame('https://example.test/rajasthan/sikar/', $list['itemListElement'][2]['item'], 'the last crumb points at the current page');
});
test('a single breadcrumb produces no list', function (): void {
    $builder = (new SchemaBuilder('https://example.test'))->breadcrumbs([['label' => 'होम', 'url' => null]], 'https://example.test/');
    assertTrue($builder->isEmpty());
});
test('a price page is a Dataset with its real date range', function (): void {
    $data = json_decode(strip_tags((new SchemaBuilder('https://example.test'))
        ->dataset('Sikar', 'desc', '/rajasthan/sikar/', '2026-07-20', '2026-08-19', 'Sikar, India')
        ->render()), true);

    $node = $data['@graph'][0];
    assertSame('Dataset', $node['@type']);
    assertSame('2026-07-20/2026-08-19', $node['temporalCoverage']);
    assertSame('Sikar, India', $node['spatialCoverage']['name']);
});
test('a licence is claimed only when one has been configured', function (): void {
    $without = json_decode(strip_tags((new SchemaBuilder('https://example.test'))
        ->dataset('x', 'y', '/x/', null, null, null, '')->render()), true);
    assertTrue(!isset($without['@graph'][0]['license']), 'no licence may be asserted by default');

    $with = json_decode(strip_tags((new SchemaBuilder('https://example.test'))
        ->dataset('x', 'y', '/x/', null, null, null, 'https://example.test/licence')->render()), true);
    assertSame('https://example.test/licence', $with['@graph'][0]['license']);
});
test('no misleading commerce types are emitted', function () use (&$siteDb): void {
    $builder = (new SchemaBuilder('https://example.test'))->dataset('x', 'y', '/x/');
    $json = $builder->render();
    foreach (['Product', 'Offer', 'AggregateRating', 'Article'] as $type) {
        assertTrue(!str_contains($json, '"' . $type . '"'), "{$type} must not appear in structured data");
    }
});

echo "\nSEO settings and overrides\n";
test('title templates fill from the admin-configured value', function (): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    (new SiteSettingsRepository($db))->setMany([
        'seo_title_market' => '{market} मंडी का भाव',
        'seo_title_suffix' => 'MU',
    ], 'seo');

    $seo = new \MandiUpdate\Services\Seo\SeoSettings($db);
    assertSame('Sikar मंडी का भाव | MU', $seo->title('seo_title_market', ['market' => 'Sikar']));
});
test('an unfilled placeholder never reaches the page', function (): void {
    Database::setTestConnection(makeSqliteSchema());
    $db = Database::instance();
    (new SiteSettingsRepository($db))->set('seo_title_state', '{state} {district} मंडी भाव', 'seo');

    $title = (new \MandiUpdate\Services\Seo\SeoSettings($db))->title('seo_title_state', ['state' => 'Rajasthan']);
    assertTrue(!str_contains($title, '{'), 'got: ' . $title);
    assertTrue(str_contains($title, 'Rajasthan मंडी भाव'), 'got: ' . $title);
});
test('settings survive a second save of the same key', function (): void {
    Database::setTestConnection(makeSqliteSchema());
    $repo = new SiteSettingsRepository(Database::instance());
    $repo->set('site_name', 'First');
    $repo->set('site_name', 'Second');
    $repo->set('site_name', 'Second'); // unchanged value must not fail
    assertSame('Second', $repo->get('site_name'));
});

echo "\nSEO on real pages\n";
$seoDb = $seedSite();

test('a state page carries its Dataset and BreadcrumbList', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/test-state/');
    assertTrue(str_contains($html, 'application/ld+json'), 'missing JSON-LD');

    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m);
    $data = json_decode($m[1] ?? '', true);
    assertTrue(is_array($data), 'JSON-LD must parse: ' . substr($m[1] ?? '', 0, 200));

    $types = array_column($data['@graph'], '@type');
    assertTrue(in_array('Dataset', $types, true), 'expected a Dataset');
    assertTrue(in_array('BreadcrumbList', $types, true), 'expected breadcrumbs');
});
test('inline scripts carry a per-request nonce', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/test-state/');

    assertTrue(
        preg_match('#<script type="application/ld\+json" nonce="[A-Za-z0-9+/=]{16,}">#', $html) === 1,
        'the JSON-LD block should be nonced so the CSP need not allow all inline script'
    );
});
test('an seo_pages override replaces the generated metadata', function () use ($get, $seoDb): void {
    (new SeoPageRepository($seoDb))->save('/test-state/', [
        'page_type'        => 'state',
        'title'            => 'Custom Title From Admin',
        'meta_description' => 'Custom description from admin.',
        'index_status'     => 'noindex',
    ]);

    $html = $get($seoDb, '/test-state/');
    assertTrue(str_contains($html, '<title>Custom Title From Admin</title>'), 'override title not applied');
    assertTrue(str_contains($html, 'Custom description from admin.'), 'override description not applied');
    assertTrue(str_contains($html, 'content="noindex, follow"'), 'override noindex not applied');
});
test('pages without an override keep their generated metadata', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/test-state/test-district/');
    assertTrue(!str_contains($html, 'Custom Title From Admin'));
    assertTrue(str_contains($html, 'Test-District मंडी भाव आज'));
});

echo "\nSitemaps and robots\n";
test('robots.txt is generated with an absolute Sitemap line', function () use ($get, $seoDb): void {
    $txt = $get($seoDb, '/robots.txt');
    assertTrue(str_contains($txt, 'Disallow: /admin/'), 'admin must be disallowed');
    assertTrue(str_contains($txt, 'Disallow: /api/'), 'internal endpoints must be disallowed');
    assertTrue(str_contains($txt, 'Sitemap: http'), 'a fully-qualified sitemap URL is required, got: ' . $txt);
});
test('the sitemap index lists every section', function () use ($get, $seoDb): void {
    SitemapGenerator::clearCache();
    $xml = $get($seoDb, '/sitemap.xml');

    assertTrue(str_contains($xml, '<sitemapindex'), 'not a sitemap index');
    foreach (['states', 'districts', 'mandis', 'commodities', 'prices', 'static'] as $section) {
        assertTrue(str_contains($xml, '/sitemaps/' . $section . '.xml'), "missing {$section}");
    }
    assertTrue(simplexml_load_string($xml) !== false, 'the index must be valid XML');
});
test('section sitemaps contain the real URLs', function () use ($get, $seoDb): void {
    SitemapGenerator::clearCache();

    $states = $get($seoDb, '/sitemaps/states.xml');
    assertTrue(str_contains($states, '/test-state/'), 'state URL missing');
    assertTrue(simplexml_load_string($states) !== false, 'must be valid XML');

    $mandis = $get($seoDb, '/sitemaps/mandis.xml');
    assertTrue(str_contains($mandis, '/test-state/test-district/test-sikar-mandi/'), 'mandi URL missing');

    $prices = $get($seoDb, '/sitemaps/prices.xml');
    assertTrue(str_contains($prices, '/test-sikar-mandi/test-mustard/'), 'mandi+crop URL missing');
});
test('entities with no price data are left out of the sitemap', function () use ($get, $seoDb): void {
    SitemapGenerator::clearCache();
    $seoDb->insert('states', ['name' => 'TEST-EMPTY', 'name_key' => 'testempty', 'slug' => 'test-empty', 'status' => 1]);

    $xml = $get($seoDb, '/sitemaps/states.xml');
    assertTrue(str_contains($xml, '/test-state/'), 'a state with data must be listed');
    assertTrue(!str_contains($xml, '/test-empty/'), 'a state with no prices must not be listed');
});
test('an unknown sitemap section 404s instead of returning empty XML', function () use ($get, $seoDb): void {
    $body = $get($seoDb, '/sitemaps/nonsense.xml');
    assertTrue(str_contains($body, 'Sitemap not found'), 'got: ' . substr($body, 0, 120));
});
test('an import clears the cached sitemaps', function () use ($get, $seoDb, $feedPage, $importSettings): void {
    SitemapGenerator::clearCache();
    $get($seoDb, '/sitemap.xml'); // populates the cache

    $cacheDir = rtrim((string) Config::get('app.paths.cache'), '/') . '/sitemaps';
    assertTrue(glob($cacheDir . '/*.xml') !== [], 'the cache should have been written');

    ImportFactory::make($seoDb, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(1), 5.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame([], glob($cacheDir . '/*.xml') ?: [], 'new prices must invalidate the sitemap cache');
});

echo "\nPrice chart\n";
test('a multi-point series renders a line chart', function (): void {
    $svg = (new SvgLineChart())->render([
        ['price_date' => '2026-08-19', 'modal_price' => 5850],
        ['price_date' => '2026-08-18', 'modal_price' => 5720],
        ['price_date' => '2026-08-17', 'modal_price' => 5600],
    ]);

    assertTrue(str_contains($svg, '<svg'), 'expected an SVG');
    assertTrue(str_contains($svg, 'polyline'), 'expected a line');
    assertTrue(substr_count($svg, '<circle') === 3, 'one point per day');
    assertTrue(str_contains($svg, 'role="img"'), 'the chart must be labelled for screen readers');
    assertTrue(simplexml_load_string($svg) !== false, 'the SVG must be well-formed');
});
test('the chart plots oldest to newest', function (): void {
    $svg = (new SvgLineChart())->render([
        ['price_date' => '2026-08-19', 'modal_price' => 6000],
        ['price_date' => '2026-08-17', 'modal_price' => 5000],
    ]);
    preg_match('/points="([^"]+)"/', $svg, $m);
    [$first, $second] = explode(' ', $m[1]);
    [, $y1] = array_map('floatval', explode(',', $first));
    [, $y2] = array_map('floatval', explode(',', $second));
    assertTrue($y1 > $y2, 'the older, lower price should sit lower on the chart');
});
test('an empty series renders nothing at all', function (): void {
    assertSame('', (new SvgLineChart())->render([]));
});
test('a flat series does not divide by zero', function (): void {
    $svg = (new SvgLineChart())->render([
        ['price_date' => '2026-08-19', 'modal_price' => 5000],
        ['price_date' => '2026-08-18', 'modal_price' => 5000],
    ]);
    assertTrue(str_contains($svg, '<svg'));
    assertTrue(!str_contains($svg, 'NAN') && !str_contains($svg, 'INF'), 'no degenerate coordinates');
});
test('a single point still renders', function (): void {
    $svg = (new SvgLineChart())->render([['price_date' => '2026-08-19', 'modal_price' => 5000]]);
    assertTrue(str_contains($svg, '<circle'), 'expected the single point');
    assertTrue(simplexml_load_string($svg) !== false);
});
test('the chart appears on a crop page with history', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/test-state/test-district/test-sikar-mandi/test-mustard/');
    assertTrue(str_contains($html, 'class="price-chart"'), 'the crop page should render its chart');
});

echo "\nListing filters\n";
test('filtering by state narrows the listing', function () use ($get, $seoDb): void {
    $all = $get($seoDb, '/mandi-bhav/');
    assertTrue(str_contains($all, 'Test-Sikar'));

    $filtered = $get($seoDb, '/mandi-bhav/', ['commodity' => 'test-mustard']);
    assertTrue(str_contains($filtered, 'Test-Mustard'), 'the chosen crop should be listed');
    assertTrue(str_contains($filtered, 'Test-Mustard मंडी भाव आज'), 'the heading should reflect the filter');
    assertTrue(str_contains($filtered, 'content="noindex, follow"'), 'filtered views must not be indexed');
});
test('an unknown filter slug is ignored rather than emptying the page', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/mandi-bhav/', ['state' => 'no-such-state']);
    assertTrue(str_contains($html, 'Test-Sikar'), 'the unfiltered listing should still render');
});
test('the filter form offers only states and crops that have data', function () use ($get, $seoDb): void {
    $html = $get($seoDb, '/mandi-bhav/');
    assertTrue(str_contains($html, '<option value="test-state"'), 'state option missing');
    assertTrue(!str_contains($html, '<option value="test-empty"'), 'a state with no data must not be offered');
});

echo "\nCaching\n";
test('values round-trip through the cache', function (): void {
    $cache = new Cache('tests');
    $cache->flush();

    $cache->put('k', ['a' => 1], 60);
    assertSame(['a' => 1], $cache->get('k'));
    assertTrue($cache->has('k'));

    $cache->forget('k');
    assertSame(null, $cache->get('k'));
});
test('an expired entry is not served', function (): void {
    $cache = new Cache('tests');
    $cache->put('short', 'value', -1); // already past its expiry
    assertSame(null, $cache->get('short'), 'an expired entry must be treated as a miss');
});
test('remember runs the callback once', function (): void {
    $cache = new Cache('tests');
    $cache->flush();
    $calls = 0;

    $callback = function () use (&$calls): string {
        $calls++;
        return 'computed';
    };

    assertSame('computed', $cache->remember('memo', 60, $callback));
    assertSame('computed', $cache->remember('memo', 60, $callback));
    assertSame(1, $calls, 'the second call must come from the cache');
});
test('a null result is not cached', function (): void {
    $cache = new Cache('tests');
    $cache->flush();
    $calls = 0;

    $callback = function () use (&$calls) {
        $calls++;
        return null;
    };

    $cache->remember('nothing', 60, $callback);
    $cache->remember('nothing', 60, $callback);
    assertSame(2, $calls, 'a failed computation must not be stored as an answer');
});

echo "\nPage cache rules\n";
test('page caching stays off outside production', function (): void {
    $env = Config::get('app.env');
    $ttl = Config::get('app.cache.page_ttl');
    $force = Config::get('app.cache.force');

    Config::set('app.env', 'local');
    Config::set('app.cache.force', false);
    Config::set('app.cache.page_ttl', 300);
    assertTrue(!(new PageCache())->enabled(), 'local must render fresh');

    Config::set('app.env', 'production');
    assertTrue((new PageCache())->enabled(), 'production should cache');

    Config::set('app.cache.page_ttl', 0);
    assertTrue(!(new PageCache())->enabled(), 'a zero TTL disables caching entirely');

    Config::set('app.env', $env);
    Config::set('app.cache.page_ttl', $ttl);
    Config::set('app.cache.force', $force);
});
test('only public GETs with known parameters are cacheable', function (): void {
    $ttl = Config::get('app.cache.page_ttl');
    $force = Config::get('app.cache.force');
    Config::set('app.cache.page_ttl', 300);
    Config::set('app.cache.force', true);

    $cache = new PageCache();
    assertTrue($cache->isCacheable('GET', '/rajasthan/', []), 'a plain page should cache');
    assertTrue($cache->isCacheable('GET', '/mandi-bhav/', ['page' => '2', 'per' => '50']), 'known params should cache');
    assertTrue(!$cache->isCacheable('POST', '/rajasthan/', []), 'POST must never cache');
    assertTrue(!$cache->isCacheable('GET', '/admin/', []), 'admin must never cache');
    assertTrue(!$cache->isCacheable('GET', '/api/suggest', ['q' => 'x']), 'internal endpoints must never cache');
    assertTrue(!$cache->isCacheable('GET', '/mandi-bhav/', ['utm_source' => 'x']), 'unknown params must not create variants');

    Config::set('app.cache.page_ttl', $ttl);
    Config::set('app.cache.force', $force);
});
test('the cache key ignores parameter order', function (): void {
    $cache = new PageCache();
    assertSame(
        $cache->key('/mandi-bhav/', ['per' => '50', 'page' => '2']),
        $cache->key('/mandi-bhav/', ['page' => '2', 'per' => '50'])
    );
});
test('a cached page is served without touching the database', function () use ($get, $seedSite): void {
    $ttl = Config::get('app.cache.page_ttl');
    $force = Config::get('app.cache.force');
    Config::set('app.cache.page_ttl', 300);
    Config::set('app.cache.force', true);
    (new PageCache())->flush();

    $db = $seedSite();
    $first = $get($db, '/test-state/');
    assertTrue(str_contains($first, 'Test-State मंडी भाव आज'), 'first render should hit the database');

    // Swap in an empty database: a second identical response can only have come
    // from the cache.
    Database::setTestConnection(makeSqliteSchema());
    $second = $get(Database::instance(), '/test-state/');
    assertSame($first, $second, 'the second request should be served from the cache');

    // After a flush the empty database is visible again.
    Cache::flushAll();
    $third = $get(Database::instance(), '/test-state/');
    assertTrue(!str_contains($third, 'Test-State मंडी भाव आज'), 'a flushed cache must re-render');

    Config::set('app.cache.page_ttl', $ttl);
    Config::set('app.cache.force', $force);
});
test('a cached page keeps the nonce its HTML was rendered with', function () use ($get, $seedSite): void {
    $ttl = Config::get('app.cache.page_ttl');
    $force = Config::get('app.cache.force');
    Config::set('app.cache.page_ttl', 300);
    Config::set('app.cache.force', true);
    Cache::flushAll();

    $db = $seedSite();
    $first = $get($db, '/test-state/');
    preg_match('/nonce="([^"]+)"/', $first, $m);
    $renderedNonce = $m[1] ?? '';
    assertTrue($renderedNonce !== '', 'the fresh render should carry a nonce');

    $cached = (new PageCache())->get((new PageCache())->key('/test-state/', []));
    assertTrue($cached !== null, 'the page should be cached');
    assertSame(
        $renderedNonce,
        $cached['nonce'],
        'the cached entry must remember its nonce, or the CSP will block the page\'s own JSON-LD'
    );

    Config::set('app.cache.page_ttl', $ttl);
    Config::set('app.cache.force', $force);
});
test('an import flushes cached pages, not just sitemaps', function () use ($get, $seedSite, $feedPage, $importSettings): void {
    $ttl = Config::get('app.cache.page_ttl');
    $force = Config::get('app.cache.force');
    Config::set('app.cache.page_ttl', 300);
    Config::set('app.cache.force', true);
    Cache::flushAll();

    $db = $seedSite();
    $get($db, '/test-state/');
    assertTrue(Cache::stats()['entries'] > 0, 'the page should have been cached');

    ImportFactory::make($db, new DataGovApiClient($importSettings, new ArrayHttpClient([new HttpResponse(200, $feedPage(1, '9999'), 5.0)])))
        ->run(new ImportOptions([], null, 'test'));

    assertSame(0, Cache::stats()['entries'], 'new prices must invalidate cached pages');

    Config::set('app.cache.page_ttl', $ttl);
    Config::set('app.cache.force', $force);
});

echo "\nRate limiting\n";
test('the limiter blocks past its ceiling and recovers on clear', function (): void {
    $limiter = new RateLimiter();
    $key = 'test:' . uniqid('', true);

    for ($i = 0; $i < 3; $i++) {
        assertTrue($limiter->hit($key, 3, 60), "hit {$i} should be allowed");
    }

    assertTrue(!$limiter->hit($key, 3, 60), 'the fourth hit exceeds the ceiling');
    assertTrue($limiter->tooManyAttempts($key, 3, 60));

    $limiter->clear($key);
    assertTrue($limiter->hit($key, 3, 60), 'clearing resets the window');
});
test('the suggest endpoint refuses to be hammered', function () use ($get, $seedSite): void {
    $db = $seedSite();
    $limiter = new RateLimiter();
    $key = 'suggest:0.0.0.0'; // Request::ip() falls back to this off-request

    $limiter->clear($key);
    for ($i = 0; $i < 120; $i++) {
        $limiter->hit($key, 120, 60);
    }

    $data = json_decode($get($db, '/api/suggest', ['q' => 'test-sik']), true);
    assertSame('rate_limited', $data['error'] ?? null, 'expected the request to be throttled');
    assertSame([], $data['results']);

    $limiter->clear($key);
    $ok = json_decode($get($db, '/api/suggest', ['q' => 'test-sik']), true);
    assertTrue($ok['results'] !== [], 'suggestions resume once the window clears');
});

echo "\nDatabase backup\n";
test('a backup contains the schema and the rows', function () use ($seedSite): void {
    $db = $seedSite();
    $dir = sys_get_temp_dir() . '/mandiupdate-backup-test-' . getmypid();
    array_map('unlink', glob($dir . '/*') ?: []);

    $result = (new DatabaseBackup($db, $dir, 5))->run();

    assertTrue($result->ok, (string) $result->error);
    assertTrue($result->bytes > 0, 'the dump should not be empty');
    assertTrue($result->rows > 0, 'rows should have been written');

    $sql = (string) gzdecode((string) file_get_contents((string) $result->path));
    assertTrue(str_contains($sql, 'CREATE TABLE'), 'schema missing from the dump');
    assertTrue(str_contains($sql, 'INSERT INTO'), 'data missing from the dump');
    assertTrue(str_contains($sql, 'mandi_prices'), 'the price table must be included');
});
test('values containing quotes are escaped in the dump', function () use ($seedSite): void {
    $db = $seedSite();
    $db->run("UPDATE markets SET name = :name WHERE id = 1", ['name' => "Test O'Mandi"]);

    $dir = sys_get_temp_dir() . '/mandiupdate-backup-quote-' . getmypid();
    array_map('unlink', glob($dir . '/*') ?: []);
    $result = (new DatabaseBackup($db, $dir, 5))->run();

    $sql = (string) gzdecode((string) file_get_contents((string) $result->path));
    assertTrue(
        str_contains($sql, "Test O''Mandi") || str_contains($sql, "Test O\\'Mandi"),
        'an apostrophe must be escaped, not break the statement'
    );
});
test('retention keeps only the newest backups', function () use ($seedSite): void {
    $db = $seedSite();
    $dir = sys_get_temp_dir() . '/mandiupdate-backup-prune-' . getmypid();
    array_map('unlink', glob($dir . '/*') ?: []);

    $backup = new DatabaseBackup($db, $dir, 2);

    // Distinct timestamps come from the filename, which has second resolution.
    for ($i = 0; $i < 3; $i++) {
        $backup->run();
        if ($i < 2) {
            sleep(1);
        }
    }

    assertSame(2, count($backup->list()), 'only the two newest backups should remain');
});
test('the backup directory denies web access', function () use ($seedSite): void {
    $db = $seedSite();
    $dir = sys_get_temp_dir() . '/mandiupdate-backup-guard-' . getmypid();
    array_map('unlink', glob($dir . '/{,.}*', GLOB_BRACE) ?: []);

    (new DatabaseBackup($db, $dir, 2))->run();

    assertTrue(is_file($dir . '/.htaccess'), 'a deny-all .htaccess must sit beside the dumps');
});
test('deleting a backup rejects anything but a real backup filename', function () use ($seedSite): void {
    $backup = new DatabaseBackup($seedSite(), sys_get_temp_dir() . '/mandiupdate-backup-test-' . getmypid(), 5);

    foreach (['../../etc/passwd', 'other.sql.gz', '..', 'mandiupdate-2026.sql.gz'] as $name) {
        assertTrue(!$backup->delete($name), "must refuse: {$name}");
    }
});

echo "\nHindi names\n";
test('the curated list folds onto the keys the database stores', function (): void {
    $lists = require dirname(__DIR__) . '/database/seeders/hindi_names.php';

    $commodities = [];
    foreach ($lists['commodities'] as $english => $hindi) {
        $commodities[Str::compareKey((string) $english)] = $hindi;
    }
    $states = [];
    foreach ($lists['states'] as $english => $hindi) {
        $states[Str::compareKey((string) $english)] = $hindi;
    }

    assertSame('सरसों', $commodities[Str::compareKey('Mustard')] ?? null);
    assertSame('गेहूँ', $commodities[Str::compareKey('Wheat')] ?? null);
    assertSame('ग्वार', $commodities[Str::compareKey('Guar Seed')] ?? null);
    assertSame('राजस्थान', $states[Str::compareKey('Rajasthan')] ?? null);
    assertSame('मध्य प्रदेश', $states[Str::compareKey('Madhya Pradesh')] ?? null);
});
test('every curated value is actually Devanagari', function (): void {
    $lists = require dirname(__DIR__) . '/database/seeders/hindi_names.php';

    foreach (array_merge($lists['states'], $lists['commodities']) as $english => $hindi) {
        assertTrue(
            preg_match('/^[\p{Devanagari}\s\p{P}]+$/u', (string) $hindi) === 1,
            "not a Hindi name for {$english}: {$hindi}"
        );
    }
});

$hindiDb = $seedSite();
$hindiDb->run("UPDATE commodities SET name_hi = 'सरसों' WHERE slug = 'test-mustard'");
$hindiDb->run("UPDATE markets SET name_hi = 'सीकर' WHERE slug = 'test-sikar'");
$hindiDb->run("UPDATE states SET name_hi = 'राजस्थान' WHERE slug = 'test-state'");
Cache::flushAll();

test('pages show the Hindi name once it is filled in', function () use ($get, $hindiDb): void {
    $html = $get($hindiDb, '/test-state/test-district/test-sikar-mandi/test-mustard/');

    assertTrue(str_contains($html, 'सीकर मंडी सरसों भाव आज'), 'the H1 should use the Hindi names');
    assertTrue(str_contains($html, 'राजस्थान'), 'the breadcrumb should use the Hindi state name');
});
test('names without a Hindi entry keep the English the feed published', function () use ($get, $hindiDb): void {
    $html = $get($hindiDb, '/test-state/test-district/test-sikar-mandi/');

    assertTrue(str_contains($html, 'Test-Wheat') || str_contains($html, 'Test-Guar'), 'untranslated crops stay in English');
    assertTrue(!str_contains($html, '<td></td>'), 'a missing Hindi name must never render as a blank');
});
test('adding a Hindi name never moves a URL', function () use ($get, $hindiDb): void {
    $html = $get($hindiDb, '/test-state/');

    assertTrue(str_contains($html, '/test-state/test-district/test-sikar-mandi/'), 'the English slug must be unchanged');
    assertTrue(!str_contains($html, '/सीकर/'), 'URLs must not switch to Devanagari');
});
test('search works in both scripts', function () use ($hindiDb): void {
    $repo = new \MandiUpdate\Models\PriceQueryRepository($hindiDb);

    $english = $repo->search('sikar');
    assertTrue($english !== [], 'the English name should still find the mandi');
    assertSame('सीकर', $english[0]['name'], 'but the result should display in Hindi');

    assertTrue($repo->search('सीकर') !== [], 'the Hindi name should find it too');
    assertTrue($repo->search('सरसों') !== [], 'Hindi crop search should work');
});

test('the source English name is kept visible for identification', function () use ($get, $hindiDb): void {
    $html = $get($hindiDb, '/test-state/test-district/test-sikar-mandi/test-mustard/');

    assertTrue(str_contains($html, 'अंग्रेज़ी में:'), 'the page should still name the mandi as the feed does');
    assertTrue(str_contains($html, 'Test-Sikar'), 'the source spelling should appear');
    assertTrue(str_contains($html, 'सीकर मंडी सरसों भाव आज'), 'while the heading stays Hindi');
});

echo "\nAdmin name editor\n";
test('the editor lists rows and counts what is still missing', function () use ($hindiDb): void {
    $repo = new TaxonomyAdminRepository($hindiDb);

    $rows = $repo->list('commodities', '', 50, 0);
    assertTrue($rows !== [], 'commodities should be listed');
    assertTrue($repo->count('commodities') >= 2);
    assertTrue($repo->missingHindiCount('commodities') >= 1, 'untranslated crops should be counted');
});
test('the editor saves and clears a Hindi name', function () use ($hindiDb): void {
    $repo = new TaxonomyAdminRepository($hindiDb);
    $row = $repo->list('markets', 'jaipur', 5, 0)[0] ?? null;
    assertTrue($row !== null, 'expected to find the mandi');

    $repo->updateHindiName('markets', (int) $row['id'], '  जयपुर  ');
    assertSame('जयपुर', (string) $hindiDb->scalar('SELECT name_hi FROM markets WHERE id = :id', ['id' => $row['id']]));

    $repo->updateHindiName('markets', (int) $row['id'], '');
    assertSame(null, $hindiDb->scalar('SELECT name_hi FROM markets WHERE id = :id', ['id' => $row['id']]));
});
test('the editor searches in both scripts', function () use ($hindiDb): void {
    $repo = new TaxonomyAdminRepository($hindiDb);

    assertTrue($repo->list('markets', 'sikar', 10, 0) !== [], 'English search');
    assertTrue($repo->list('markets', 'सीकर', 10, 0) !== [], 'Hindi search');
});
test('an unknown taxonomy type is refused, not queried', function () use ($hindiDb): void {
    $repo = new TaxonomyAdminRepository($hindiDb);

    assertTrue(!TaxonomyAdminRepository::isValidType('users'));
    assertSame([], $repo->list('users; DROP TABLE users', '', 10, 0));
    assertSame(0, $repo->count('users'));
    assertTrue(!$repo->updateHindiName('users', 1, 'x'));
    assertTrue((int) $hindiDb->scalar('SELECT COUNT(*) FROM markets') > 0, 'the database must be untouched');
});

echo "\nCombined schema file\n";
test('schema.sql covers every migration', function (): void {
    $root = dirname(__DIR__);
    $schema = (string) file_get_contents($root . '/database/schema.sql');
    $files = glob($root . '/database/migrations/*.sql') ?: [];

    assertTrue($files !== [], 'no migrations found');

    foreach ($files as $file) {
        $name = basename($file);
        assertTrue(
            str_contains($schema, "'" . $name . "'"),
            "{$name} is missing from schema.sql — run: php bin/build_schema_sql.php"
        );
    }
});
test('schema.sql creates every table the migrations create', function (): void {
    $root = dirname(__DIR__);
    $schema = (string) file_get_contents($root . '/database/schema.sql');

    $tables = [];
    foreach (glob($root . '/database/migrations/*.sql') ?: [] as $file) {
        preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`([a-z_]+)`/i', (string) file_get_contents($file), $m);
        $tables = array_merge($tables, $m[1]);
    }

    assertTrue(count($tables) >= 10, 'expected the full schema, found ' . count($tables) . ' tables');

    foreach ($tables as $table) {
        assertTrue(
            str_contains($schema, '`' . $table . '`'),
            "table {$table} is missing from schema.sql — run: php bin/build_schema_sql.php"
        );
    }

    // The bookkeeping table has to be there too, or a later CLI migrate would
    // try to apply everything a second time.
    assertTrue(str_contains($schema, '`migrations`'), 'schema.sql must create the migrations table');
});

echo "\n" . str_repeat('-', 50) . "\n";
printf("%d passed, %d failed\n\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
