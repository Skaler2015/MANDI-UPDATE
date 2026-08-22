<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Core\Config;

/**
 * Immutable API configuration. Built from config/api.php (which reads .env);
 * the admin panel can override the non-secret parts at runtime.
 */
final class ApiSettings
{
    /** @param array<string,string> $fieldMap pinned canonical => API key */
    public function __construct(
        public readonly string $baseUrl,
        public readonly string $resourceId,
        private readonly string $apiKey,
        public readonly string $format = 'json',
        public readonly int $timeout = 30,
        public readonly int $connectTimeout = 10,
        public readonly int $maxRetries = 3,
        public readonly int $retryBaseDelay = 2,
        public readonly int $pageLimit = 1000,
        public readonly int $maxPages = 100,
        public readonly int $throttleMs = 500,
        public readonly array $fieldMap = [],
        public readonly int $resultWindow = 10000,
        public readonly string $partitionField = 'state',
        public readonly string $subPartitionField = 'district',
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) Config::get('api.base_url', 'https://api.data.gov.in/resource'), '/'),
            (string) Config::get('api.resource_id', ''),
            (string) Config::get('api.key', ''),
            (string) Config::get('api.format', 'json'),
            (int) Config::get('api.timeout', 30),
            (int) Config::get('api.connect_timeout', 10),
            (int) Config::get('api.max_retries', 3),
            (int) Config::get('api.retry_base_delay', 2),
            (int) Config::get('api.page_limit', 1000),
            (int) Config::get('api.max_pages', 100),
            (int) Config::get('api.throttle_ms', 500),
            (array) Config::get('api.field_map', []),
            (int) Config::get('api.result_window', 10000),
            (string) Config::get('api.partition_field', 'state'),
            (string) Config::get('api.sub_partition_field', 'district'),
        );
    }

    /**
     * The key never leaves this object except when a URL is built.
     * Views ask hasKey()/maskedKey() instead.
     */
    public function apiKey(): string
    {
        return $this->apiKey;
    }

    public function hasKey(): bool
    {
        return trim($this->apiKey) !== '';
    }

    public function withKey(string $apiKey): self
    {
        return new self(
            $this->baseUrl,
            $this->resourceId,
            $apiKey,
            $this->format,
            $this->timeout,
            $this->connectTimeout,
            $this->maxRetries,
            $this->retryBaseDelay,
            $this->pageLimit,
            $this->maxPages,
            $this->throttleMs,
            $this->fieldMap,
            $this->resultWindow,
            $this->partitionField,
            $this->subPartitionField
        );
    }

    public function withResourceId(string $resourceId): self
    {
        return new self(
            $this->baseUrl,
            $resourceId,
            $this->apiKey,
            $this->format,
            $this->timeout,
            $this->connectTimeout,
            $this->maxRetries,
            $this->retryBaseDelay,
            $this->pageLimit,
            $this->maxPages,
            $this->throttleMs,
            $this->fieldMap,
            $this->resultWindow,
            $this->partitionField,
            $this->subPartitionField
        );
    }

    public function endpoint(): string
    {
        return $this->baseUrl . '/' . $this->resourceId;
    }

    /**
     * Highest offset that may still be requested for a page of `$limit` rows.
     * Anything past this is refused by the API's result window, so the importer
     * splits the query instead of asking.
     */
    public function maxOffsetFor(int $limit): int
    {
        if ($this->resultWindow <= 0) {
            return PHP_INT_MAX;
        }

        return max(0, $this->resultWindow - max(1, $limit));
    }

    public function partitioningEnabled(): bool
    {
        return $this->resultWindow > 0 && trim($this->partitionField) !== '';
    }
}
