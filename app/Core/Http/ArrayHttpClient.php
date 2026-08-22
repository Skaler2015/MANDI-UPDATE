<?php
declare(strict_types=1);

namespace MandiUpdate\Core\Http;

/**
 * Test double: replays canned responses in order, recording the URLs it was
 * asked for. Used by tests/run_tests.php so the suite never touches the
 * network. Never wired into production code.
 */
final class ArrayHttpClient implements HttpClientInterface
{
    /** @var list<string> */
    public array $requestedUrls = [];

    /** @param list<HttpResponse> $responses */
    public function __construct(private array $responses)
    {
    }

    /** @param array<string,string> $headers */
    public function get(string $url, int $timeout = 30, int $connectTimeout = 10, array $headers = []): HttpResponse
    {
        $this->requestedUrls[] = $url;

        $response = array_shift($this->responses);
        return $response ?? new HttpResponse(0, '', 0.0, 'ArrayHttpClient: no response queued');
    }
}
