<?php
declare(strict_types=1);

namespace MandiUpdate\Core\Http;

use MandiUpdate\Core\Logger;
use MandiUpdate\Core\Redactor;

/**
 * cURL transport. Verification of TLS certificates is mandatory and is not
 * configurable — a data feed is not worth a downgraded connection.
 */
final class CurlHttpClient implements HttpClientInterface
{
    public function __construct(private readonly string $userAgent = 'MandiUpdate/1.0 (+https://mandiupdate.in)')
    {
    }

    /** @param array<string,string> $headers */
    public function get(string $url, int $timeout = 30, int $connectTimeout = 10, array $headers = []): HttpResponse
    {
        $start = microtime(true);

        $ch = curl_init();
        if ($ch === false) {
            return new HttpResponse(0, '', 0.0, 'curl_init() failed — is ext-curl installed?');
        }

        $headerLines = [];
        foreach ($headers + ['Accept' => 'application/json'] as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',            // accept gzip/deflate
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_HTTPHEADER     => $headerLines,
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $errno = curl_errno($ch);
        $error = $errno !== 0 ? sprintf('cURL error %d: %s', $errno, curl_error($ch)) : null;
        curl_close($ch);

        $durationMs = round((microtime(true) - $start) * 1000, 2);

        if ($error !== null) {
            Logger::warning('http', 'Request failed: ' . $error, ['url' => Redactor::scrub($url)]);
        }

        return new HttpResponse(
            $status,
            is_string($body) ? $body : '',
            $durationMs,
            $error,
            is_string($contentType) ? $contentType : null
        );
    }
}
