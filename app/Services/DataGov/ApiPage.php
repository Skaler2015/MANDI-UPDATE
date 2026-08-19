<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

/**
 * One decoded page of an API response.
 *
 * Everything except `records` is optional: the parser reports what the envelope
 * actually contained rather than insisting on a shape.
 */
final class ApiPage
{
    /**
     * @param list<array<string,mixed>> $records
     * @param array<string,mixed>       $raw           full decoded payload
     * @param list<string>              $envelopeKeys  top-level keys of the payload
     * @param list<array<string,mixed>> $fieldDefinitions contents of the envelope's field/column list, if any
     */
    public function __construct(
        public readonly array $records,
        public readonly array $raw,
        public readonly array $envelopeKeys,
        public readonly array $fieldDefinitions = [],
        public readonly ?int $total = null,
        public readonly ?int $count = null,
        public readonly ?int $limit = null,
        public readonly ?int $offset = null,
        public readonly ?string $status = null,
        public readonly ?string $message = null,
        public readonly ?string $updatedAt = null,
    ) {
    }

    /** Keys of the first record — the basis for field discovery. */
    public function recordKeys(): array
    {
        $first = $this->records[0] ?? null;
        return is_array($first) ? array_keys($first) : [];
    }

    /**
     * Union of keys across every record on the page. A field that is null for
     * the first record but present later still shows up here.
     *
     * @return list<string>
     */
    public function allRecordKeys(): array
    {
        $keys = [];
        foreach ($this->records as $record) {
            if (is_array($record)) {
                foreach (array_keys($record) as $key) {
                    $keys[(string) $key] = true;
                }
            }
        }
        return array_keys($keys);
    }

    public function isEmpty(): bool
    {
        return $this->records === [];
    }
}
