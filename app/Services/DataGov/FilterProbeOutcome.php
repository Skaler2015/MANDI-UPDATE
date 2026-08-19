<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

/**
 * Result of trying one filter-parameter spelling, e.g. `filters[state]` vs
 * `filters[state.keyword]`.
 */
final class FilterProbeOutcome
{
    /** @param list<string> $sampleValues */
    public function __construct(
        public readonly string $parameter,
        public readonly string $value,
        public readonly bool $requestOk,
        public readonly int $recordCount,
        public readonly array $sampleValues,
        public readonly ?string $error,
        public readonly float $durationMs,
    ) {
    }

    /**
     * A filter "works" when the request succeeded, records came back, and every
     * sampled value matches what was asked for. A filter that is silently
     * ignored returns records too — matching the values is what distinguishes
     * the two.
     */
    public function looksEffective(): bool
    {
        if (!$this->requestOk || $this->recordCount === 0 || $this->sampleValues === []) {
            return false;
        }

        $wanted = mb_strtolower(trim($this->value), 'UTF-8');
        foreach ($this->sampleValues as $sample) {
            if (mb_strtolower(trim($sample), 'UTF-8') !== $wanted) {
                return false;
            }
        }

        return true;
    }

    public function summary(): string
    {
        if (!$this->requestOk) {
            return 'request failed: ' . (string) $this->error;
        }
        if ($this->recordCount === 0) {
            return 'request succeeded but returned 0 records';
        }
        if (!$this->looksEffective()) {
            return sprintf(
                '%d record(s) returned, but values did not all match "%s" — the filter was probably ignored',
                $this->recordCount,
                $this->value
            );
        }

        return sprintf('%d record(s), all matching "%s"', $this->recordCount, $this->value);
    }
}
