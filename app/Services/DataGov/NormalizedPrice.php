<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Helpers\Str;

/**
 * A single cleaned price row, ready to be resolved against the taxonomy tables
 * and written to `mandi_prices`.
 */
final class NormalizedPrice
{
    /**
     * @param list<string> $warnings non-fatal problems worth logging
     */
    public function __construct(
        public readonly string $priceDate,          // Y-m-d
        public readonly string $state,
        public readonly string $district,
        public readonly string $market,
        public readonly string $commodity,
        public readonly ?string $variety,
        public readonly ?string $grade,
        public readonly ?float $minPrice,
        public readonly ?float $maxPrice,
        public readonly float $modalPrice,
        public readonly ?float $arrival,
        public readonly ?string $sourceRecordId,
        public readonly string $source = 'data.gov.in',
        public readonly array $warnings = [],
    ) {
    }

    /**
     * Deterministic identity of a price row.
     *
     * Built from the logical key the brief specifies (date + state + district +
     * market + commodity + variety + grade) after case/punctuation folding, so
     * "Shri Ganganagar" and "SHRI GANGANAGAR" collapse to one record instead of
     * two. Stored as a unique column — a composite UNIQUE index over these
     * varchars would exceed InnoDB's key-length limit under utf8mb4.
     */
    public function recordHash(): string
    {
        return sha1(implode('|', [
            $this->priceDate,
            Str::compareKey($this->state),
            Str::compareKey($this->district),
            Str::compareKey($this->market),
            Str::compareKey($this->commodity),
            Str::compareKey($this->variety ?? ''),
            Str::compareKey($this->grade ?? ''),
        ]));
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'price_date'       => $this->priceDate,
            'state'            => $this->state,
            'district'         => $this->district,
            'market'           => $this->market,
            'commodity'        => $this->commodity,
            'variety'          => $this->variety,
            'grade'            => $this->grade,
            'min_price'        => $this->minPrice,
            'max_price'        => $this->maxPrice,
            'modal_price'      => $this->modalPrice,
            'arrival'          => $this->arrival,
            'source'           => $this->source,
            'source_record_id' => $this->sourceRecordId,
            'record_hash'      => $this->recordHash(),
            'warnings'         => $this->warnings,
        ];
    }
}
