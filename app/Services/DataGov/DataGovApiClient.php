<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Core\Http\CurlHttpClient;
use MandiUpdate\Core\Http\HttpClientInterface;
use MandiUpdate\Core\Http\HttpResponse;
use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;
use RuntimeException;
use Throwable;

/**
 * Client for the data.gov.in resource API.
 *
 * Responsibilities: build the request URL (api-key stays server-side), apply a
 * timeout, retry retryable failures with exponential backoff, throttle
 * consecutive calls, and hand the body to ApiResponseParser. It knows nothing
 * about the database.
 *
 * Rate-limit discipline (brief §47): a fixed pause between requests, a bounded
 * retry count with doubling delay, and a hard page ceiling so a bug can never
 * hammer a government endpoint in a loop.
 */
final class DataGovApiClient
{
    private float $lastRequestAt = 0.0;
    private int $requestsMade = 0;

    public function __construct(
        private readonly ApiSettings $settings,
        private ?HttpClientInterface $http = null,
        private ?ApiResponseParser $parser = null,
    ) {
        $this->http ??= new CurlHttpClient();
        $this->parser ??= new ApiResponseParser();
    }

    public function settings(): ApiSettings
    {
        return $this->settings;
    }

    public function requestsMade(): int
    {
        return $this->requestsMade;
    }

    /**
     * Fetches a single page.
     *
     * @param array<string,string|int> $filters API field name => value, sent as filters[field]=value
     */
    public function fetchPage(int $limit = 10, int $offset = 0, array $filters = [], ?string $sortField = null, string $sortOrder = 'desc'): ApiResult
    {
        $url = $this->buildUrl($limit, $offset, $filters, $sortField, $sortOrder);
        $redactedUrl = Redactor::scrub($url);

        if (!$this->settings->hasKey()) {
            return ApiResult::failure(
                'No API key configured. Set MANDI_API_KEY in .env (get a key from https://data.gov.in).',
                $redactedUrl,
                0,
                0.0
            );
        }

        if ($this->settings->resourceId === '') {
            return ApiResult::failure('No resource id configured. Set MANDI_RESOURCE_ID in .env.', $redactedUrl, 0, 0.0);
        }

        // Asking past the result window always fails, so it is not worth a
        // round trip: refuse locally with the same signal the API would give.
        if ($offset > $this->settings->maxOffsetFor($limit)) {
            return ApiResult::failure(
                sprintf(
                    'Not requested: offset %d with limit %d goes past the API result window of %d. '
                    . 'Split the query instead of paging deeper.',
                    $offset,
                    $limit,
                    $this->settings->resultWindow
                ),
                $redactedUrl,
                0,
                0.0,
                null,
                true
            );
        }

        $started = microtime(true);
        $attempts = 0;
        $lastResponse = null;
        $lastError = 'Unknown error.';
        $maxAttempts = max(1, $this->settings->maxRetries + 1);

        while ($attempts < $maxAttempts) {
            $attempts++;
            $this->throttle();

            /** @var HttpResponse $response */
            $response = $this->http->get($url, $this->settings->timeout, $this->settings->connectTimeout);
            $this->requestsMade++;
            $lastResponse = $response;

            if ($response->ok()) {
                try {
                    $page = $this->parser->parse($response->body, $response->contentType);
                } catch (ResultWindowExceeded $e) {
                    // Not a fault: the caller asked for a page the API will not
                    // serve. Logged as a warning so a run that hits it does not
                    // read as a broken feed.
                    Logger::warning('api', $e->getMessage(), ['url' => $redactedUrl]);
                    return ApiResult::failure(
                        $e->getMessage(),
                        $redactedUrl,
                        $attempts,
                        round((microtime(true) - $started) * 1000, 2),
                        $response,
                        true
                    );
                } catch (Throwable $e) {
                    // A malformed body is not worth retrying — the endpoint
                    // answered, it just answered with something unusable.
                    Logger::error('api', 'Response parse failed: ' . $e->getMessage(), ['url' => $redactedUrl]);
                    return ApiResult::failure(
                        $e->getMessage(),
                        $redactedUrl,
                        $attempts,
                        round((microtime(true) - $started) * 1000, 2),
                        $response
                    );
                }

                Logger::info('api', sprintf(
                    'Fetched %d record(s) in %.0f ms (attempt %d)',
                    count($page->records),
                    $response->durationMs,
                    $attempts
                ), ['url' => $redactedUrl]);

                return ApiResult::success(
                    $page,
                    $redactedUrl,
                    $attempts,
                    round((microtime(true) - $started) * 1000, 2),
                    $response->status,
                    substr(Redactor::scrub($response->body), 0, 4000)
                );
            }

            $lastError = $this->describeFailure($response);

            if (!$response->isRetryable() || $attempts >= $maxAttempts) {
                break;
            }

            $delay = $this->settings->retryBaseDelay * (2 ** ($attempts - 1)); // 2s, 4s, 8s ...
            Logger::warning('api', sprintf('Attempt %d failed (%s); retrying in %ds', $attempts, $lastError, $delay));
            sleep($delay);
        }

        Logger::error('api', 'Request failed: ' . $lastError, ['url' => $redactedUrl, 'attempts' => $attempts]);

        return ApiResult::failure(
            $lastError,
            $redactedUrl,
            $attempts,
            round((microtime(true) - $started) * 1000, 2),
            $lastResponse
        );
    }

    /**
     * Walks pages until the API stops returning records, `maxRecords` is
     * reached, or the configured page ceiling is hit.
     *
     * @param array<string,string|int> $filters
     * @param callable(ApiPage,int):void|null $onPage called per successful page
     * @return ApiResult the last result; on failure, the failure that stopped the walk
     */
    public function fetchAll(array $filters = [], ?int $maxRecords = null, ?callable $onPage = null): ApiResult
    {
        $limit = $this->settings->pageLimit;
        $offset = 0;
        $fetched = 0;
        $pages = 0;
        $last = null;

        while ($pages < $this->settings->maxPages) {
            $result = $this->fetchPage($limit, $offset, $filters);
            $pages++;

            if (!$result->ok || $result->page === null) {
                return $result;
            }

            $last = $result;
            $page = $result->page;
            $count = count($page->records);
            $fetched += $count;

            if ($onPage !== null) {
                $onPage($page, $offset);
            }

            if ($count < $limit) {
                break; // last page
            }
            if ($maxRecords !== null && $fetched >= $maxRecords) {
                break;
            }
            if ($page->total !== null && $offset + $count >= $page->total) {
                break;
            }

            $offset += $limit;

            if ($offset > $this->settings->maxOffsetFor($limit)) {
                Logger::warning('api', sprintf(
                    'Stopped at the API result window (%d records). Deeper pages are refused by the endpoint; '
                    . 'split the query to reach the rest.',
                    $fetched
                ));
                break;
            }
        }

        if ($pages >= $this->settings->maxPages) {
            Logger::warning('api', sprintf(
                'Stopped at the configured page ceiling (%d pages, %d records). Raise MANDI_API_MAX_PAGES if this is expected.',
                $this->settings->maxPages,
                $fetched
            ));
        }

        return $last ?? ApiResult::failure('No pages were fetched.', $this->settings->endpoint(), 0, 0.0);
    }

    /**
     * Builds the request URL. The api-key is a query parameter because that is
     * what the endpoint accepts; it is never rendered anywhere client-side, and
     * Redactor::scrub() masks it in logs and admin output.
     *
     * @param array<string,string|int> $filters
     */
    public function buildUrl(int $limit, int $offset, array $filters = [], ?string $sortField = null, string $sortOrder = 'desc'): string
    {
        $params = [
            'api-key' => $this->settings->apiKey(),
            'format'  => $this->settings->format,
            'limit'   => max(1, $limit),
            'offset'  => max(0, $offset),
        ];

        foreach ($filters as $field => $value) {
            $field = trim((string) $field);
            if ($field === '' || $value === '' || $value === null) {
                continue;
            }
            $params['filters'][$field] = (string) $value;
        }

        if ($sortField !== null && $sortField !== '') {
            $params['sort'][$sortField] = strtolower($sortOrder) === 'asc' ? 'asc' : 'desc';
        }

        return $this->settings->endpoint() . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** Same URL as buildUrl(), safe to display. */
    public function buildRedactedUrl(int $limit, int $offset, array $filters = []): string
    {
        return Redactor::scrub($this->buildUrl($limit, $offset, $filters));
    }

    private function describeFailure(HttpResponse $response): string
    {
        if ($response->transportError !== null) {
            return $response->transportError;
        }

        $body = trim(Redactor::scrub(substr($response->body, 0, 300)));

        return match (true) {
            $response->status === 401,
            $response->status === 403 => sprintf('HTTP %d — the API key was rejected or lacks access to this resource. %s', $response->status, $body),
            $response->status === 404 => sprintf('HTTP 404 — resource id "%s" not found at %s. %s', $this->settings->resourceId, $this->settings->baseUrl, $body),
            $response->status === 429 => 'HTTP 429 — rate limited by the API. Lower the import frequency or the page size.',
            $response->status >= 500  => sprintf('HTTP %d — the API is failing on its side. %s', $response->status, $body),
            default                   => sprintf('HTTP %d — unexpected response. %s', $response->status, $body),
        };
    }

    /** Keeps at least throttleMs between consecutive requests. */
    private function throttle(): void
    {
        $throttle = $this->settings->throttleMs;
        if ($throttle <= 0 || $this->lastRequestAt === 0.0) {
            $this->lastRequestAt = microtime(true);
            return;
        }

        $elapsedMs = (microtime(true) - $this->lastRequestAt) * 1000;
        if ($elapsedMs < $throttle) {
            usleep((int) (($throttle - $elapsedMs) * 1000));
        }

        $this->lastRequestAt = microtime(true);
    }
}
