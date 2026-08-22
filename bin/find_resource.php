<?php
declare(strict_types=1);

/**
 * Searches data.gov.in for a resource id by title keyword.
 *
 *   php bin/find_resource.php mandi
 *   php bin/find_resource.php "daily price" --pages=20
 *   php bin/find_resource.php --dump          show what the catalogue returns
 *
 * Why this exists: resource ids get retired when a dataset is re-published, and
 * hunting for the current one through the portal is slow. This asks the API
 * itself and prints the ids of everything whose title matches.
 *
 * It is best-effort by design. data.gov.in does not document a stable catalogue
 * endpoint, so this tries the ones that have worked and, if none answer with a
 * usable list, says so plainly and points back at the website rather than
 * guessing an id. An id printed here is only a candidate — confirm it with
 * `php bin/api_test.php --resource=<id>` before putting it in .env.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs on the command line only.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Http\CurlHttpClient;
use MandiUpdate\Core\Redactor;
use MandiUpdate\Services\DataGov\ApiSettings;

$args = array_slice($argv, 1);
$keywords = [];
$pages = 10;
$perPage = 100;
$dump = false;

foreach ($args as $arg) {
    if (str_starts_with($arg, '--pages=')) {
        $pages = max(1, min(100, (int) substr($arg, 8)));
    } elseif ($arg === '--dump') {
        $dump = true;
    } elseif (!str_starts_with($arg, '--')) {
        $keywords[] = mb_strtolower($arg, 'UTF-8');
    }
}

if ($keywords === []) {
    $keywords = ['mandi', 'commodit', 'agmarknet', 'market price'];
}

$settings = ApiSettings::fromConfig();

if (!$settings->hasKey()) {
    fwrite(STDERR, "No API key in .env (MANDI_API_KEY).\n");
    exit(1);
}

// The configured base is …/resource; the catalogue endpoints sit next to it.
$root = rtrim(preg_replace('#/resource/?$#', '', $settings->baseUrl) ?? '', '/');
$http = new CurlHttpClient();

echo "data.gov.in resource search\n";
echo str_repeat('=', 72), "\n";
echo 'Looking for titles containing: ', implode(', ', $keywords), "\n\n";

$matches = [];
$workingEndpoint = null;

foreach (['/lists', '/resources', '/catalogs'] as $path) {
    $probe = sprintf(
        '%s%s?api-key=%s&format=json&limit=5&offset=0',
        $root,
        $path,
        rawurlencode($settings->apiKey())
    );

    $response = $http->get($probe, $settings->timeout, $settings->connectTimeout);

    if (!$response->ok()) {
        printf("  %-12s HTTP %d — skipping\n", $path, $response->status);
        continue;
    }

    $decoded = json_decode($response->body, true);
    $records = is_array($decoded) ? ($decoded['records'] ?? $decoded['data'] ?? null) : null;

    if (!is_array($records) || $records === []) {
        $message = is_array($decoded) && isset($decoded['message']) ? (string) $decoded['message'] : 'no record list';
        printf("  %-12s %s — skipping\n", $path, $message);
        continue;
    }

    $workingEndpoint = $path;
    printf("  %-12s works — %s entries in the catalogue\n\n", $path, $decoded['total'] ?? '?');

    if ($dump) {
        // Print one entry verbatim: the field names decide which search
        // parameter can work, and guessing them is what this avoids.
        echo "First catalogue entry, as returned:\n\n";
        echo Redactor::scrub((string) json_encode(
            $records[0],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        )), "\n\n";
        echo "Envelope keys: ", implode(', ', array_keys($decoded)), "\n";
        exit(0);
    }

    break;
}

if ($workingEndpoint === null) {
    echo "\nNo catalogue endpoint answered with a usable list.\n";
    echo "Find the id on the website instead:\n";
    echo "  1. https://data.gov.in — search for the dataset\n";
    echo "  2. open it, find its API section\n";
    echo "  3. the id is the part after /resource/ in the endpoint URL\n";
    echo "  4. check it with: php bin/api_test.php --resource=<id>\n";
    exit(2);
}

// Server-side search first: the catalogue holds hundreds of thousands of
// entries, and paging through them all would be both slow and rude to a
// government endpoint. Whichever parameter narrows the result set wins.
$searchParam = null;
$term = $keywords[0];

foreach (['q', 'filters[title]', 'title', 'search', 'filters[desc]'] as $candidate) {
    $url = sprintf(
        '%s%s?api-key=%s&format=json&limit=5&offset=0&%s=%s',
        $root,
        $workingEndpoint,
        rawurlencode($settings->apiKey()),
        rawurlencode($candidate),
        rawurlencode($term)
    );

    $response = $http->get($url, $settings->timeout, $settings->connectTimeout);
    if (!$response->ok()) {
        continue;
    }

    $decoded = json_decode($response->body, true);
    $records = is_array($decoded) ? ($decoded['records'] ?? []) : [];

    if (!is_array($records) || $records === []) {
        continue;
    }

    // Did it actually filter? Check the titles that came back.
    $hit = false;
    foreach ($records as $record) {
        $title = is_array($record) ? mb_strtolower((string) ($record['title'] ?? ''), 'UTF-8') : '';
        if ($title !== '' && str_contains($title, $term)) {
            $hit = true;
            break;
        }
    }

    printf("  %-16s -> %s\n", $candidate, $hit ? 'FILTERS — using this' : 'ignored');

    if ($hit) {
        $searchParam = $candidate;
        break;
    }
}

echo "\n";

for ($page = 0; $page < $pages; $page++) {
    $url = sprintf(
        '%s%s?api-key=%s&format=json&limit=%d&offset=%d%s',
        $root,
        $workingEndpoint,
        rawurlencode($settings->apiKey()),
        $perPage,
        $page * $perPage,
        $searchParam === null ? '' : '&' . rawurlencode($searchParam) . '=' . rawurlencode($term)
    );

    $response = $http->get($url, $settings->timeout, $settings->connectTimeout);

    // One retry: a dropped connection mid-scan is common on a busy endpoint.
    if (!$response->ok()) {
        sleep(2);
        $response = $http->get($url, $settings->timeout, $settings->connectTimeout);
    }

    if (!$response->ok()) {
        echo 'Stopped: HTTP ', $response->status, ' at offset ', $page * $perPage, "\n";
        if ($searchParam === null) {
            echo "The catalogue has too many entries to scan blindly — see the note below.\n";
        }
        break;
    }

    $decoded = json_decode($response->body, true);
    $records = is_array($decoded) ? ($decoded['records'] ?? $decoded['data'] ?? []) : [];

    if (!is_array($records) || $records === []) {
        break;
    }

    foreach ($records as $record) {
        if (!is_array($record)) {
            continue;
        }

        $title = '';
        foreach (['title', 'name', 'desc', 'description'] as $key) {
            if (isset($record[$key]) && is_string($record[$key]) && $record[$key] !== '') {
                $title = $record[$key];
                break;
            }
        }

        $id = '';
        foreach (['index_name', 'resource_id', 'resource', 'id', 'uuid'] as $key) {
            $value = $record[$key] ?? null;
            if (is_string($value) && preg_match('/^[0-9a-f-]{20,}$/i', $value) === 1) {
                $id = $value;
                break;
            }
        }

        if ($title === '' || $id === '') {
            continue;
        }

        $haystack = mb_strtolower($title, 'UTF-8');
        foreach ($keywords as $keyword) {
            if (str_contains($haystack, $keyword)) {
                $matches[$id] = $title;
                break;
            }
        }
    }

    echo '  scanned ', ($page + 1) * $perPage, " entries, ", count($matches), " match(es) so far\n";

    if (count($records) < $perPage) {
        break;
    }

    usleep($settings->throttleMs * 1000); // stay polite to a government endpoint
}

echo "\n", str_repeat('-', 72), "\n";

if ($matches === []) {
    echo "Nothing matched. Try a different keyword, or more pages:\n";
    echo "  php bin/find_resource.php \"daily price\" --pages=30\n";
    exit(2);
}

printf("%d matching dataset(s):\n\n", count($matches));

foreach ($matches as $id => $title) {
    echo '  ', $title, "\n";
    echo '    id: ', $id, "\n";
    echo '    check it: php bin/api_test.php --limit=5 --resource=', $id, "\n\n";
}

echo "These are candidates, not confirmations — run the check above before\n";
echo "putting an id in .env.\n";

// Nothing above prints the key, but be certain of it.
echo Redactor::scrub('');
