<?php
declare(strict_types=1);

namespace MandiUpdate\Core\Http;

interface HttpClientInterface
{
    /**
     * Performs a single GET request. Implementations must not throw on a
     * network failure — they return an HttpResponse carrying transportError.
     *
     * @param array<string,string> $headers
     */
    public function get(string $url, int $timeout = 30, int $connectTimeout = 10, array $headers = []): HttpResponse;
}
