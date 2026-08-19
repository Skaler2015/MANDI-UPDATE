<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

/**
 * Outcome of normalising one raw API record.
 *
 * Rejected records are never dropped silently (brief §18): the raw record and
 * the reasons travel with the result so the importer can write them to
 * `import_record_errors` for inspection.
 */
final class NormalizationResult
{
    /**
     * @param array<string,mixed> $raw
     * @param list<string>        $errors
     * @param list<string>        $warnings
     */
    private function __construct(
        public readonly bool $valid,
        public readonly ?NormalizedPrice $price,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly array $raw,
    ) {
    }

    /** @param array<string,mixed> $raw */
    public static function valid(NormalizedPrice $price, array $raw): self
    {
        return new self(true, $price, [], $price->warnings, $raw);
    }

    /**
     * @param list<string>        $errors
     * @param array<string,mixed> $raw
     * @param list<string>        $warnings
     */
    public static function invalid(array $errors, array $raw, array $warnings = []): self
    {
        return new self(false, null, $errors, $warnings, $raw);
    }

    public function errorSummary(): string
    {
        return implode('; ', $this->errors);
    }
}
