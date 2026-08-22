<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Core\Http\HttpResponse;

/**
 * Result of one logical API call (including any retries).
 *
 * A failure is a value, not an exception: the website must keep serving the
 * data it already has when the feed is down.
 */
final class ApiResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly ?ApiPage $page,
        public readonly ?string $error,
        public readonly string $redactedUrl,
        public readonly int $attempts,
        public readonly float $durationMs,
        public readonly ?int $httpStatus,
        public readonly ?string $rawBodyExcerpt,
        /**
         * True when the call failed only because the API refuses to page that
         * deep. The importer treats it as the end of a partition, not as a
         * broken feed.
         */
        public readonly bool $resultWindowExceeded = false,
    ) {
    }

    public static function success(
        ApiPage $page,
        string $redactedUrl,
        int $attempts,
        float $durationMs,
        int $httpStatus,
        string $rawBodyExcerpt
    ): self {
        return new self(true, $page, null, $redactedUrl, $attempts, $durationMs, $httpStatus, $rawBodyExcerpt);
    }

    public static function failure(
        string $error,
        string $redactedUrl,
        int $attempts,
        float $durationMs,
        ?HttpResponse $response = null,
        bool $resultWindowExceeded = false
    ): self {
        return new self(
            false,
            null,
            $error,
            $redactedUrl,
            $attempts,
            $durationMs,
            $response?->status,
            $response === null ? null : substr($response->body, 0, 2000),
            $resultWindowExceeded
        );
    }
}
