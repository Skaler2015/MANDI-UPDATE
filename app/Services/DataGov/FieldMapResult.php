<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

/**
 * Outcome of matching this application's canonical fields against the keys a
 * real API response contained.
 */
final class FieldMapResult
{
    /**
     * @param array<string,string>      $mapping         canonical field => actual API key
     * @param list<string>              $unmapped        response keys the app does not use
     * @param list<string>              $missingRequired canonical fields with no match (importer cannot run)
     * @param list<string>              $missingOptional canonical fields with no match (importer degrades)
     * @param array<string,list<string>> $ambiguous      canonical field => several keys matched
     * @param array<string,list<string>> $suggestions    canonical field => keys a human should check
     */
    public function __construct(
        public readonly array $mapping,
        public readonly array $unmapped,
        public readonly array $missingRequired,
        public readonly array $missingOptional,
        public readonly array $ambiguous,
        public readonly array $suggestions,
    ) {
    }

    public function isUsable(): bool
    {
        return $this->missingRequired === [];
    }

    public function key(string $canonicalField): ?string
    {
        return $this->mapping[$canonicalField] ?? null;
    }

    /**
     * @param array<string,mixed> $record
     */
    public function value(array $record, string $canonicalField): mixed
    {
        $key = $this->key($canonicalField);
        return $key !== null ? ($record[$key] ?? null) : null;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'mapping'          => $this->mapping,
            'unmapped'         => $this->unmapped,
            'missing_required' => $this->missingRequired,
            'missing_optional' => $this->missingOptional,
            'ambiguous'        => $this->ambiguous,
            'suggestions'      => $this->suggestions,
            'usable'           => $this->isUsable(),
        ];
    }
}
