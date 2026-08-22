<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Services\Import\PersistOutcome;

/**
 * Everything the admin API test page needs to display for one probe run.
 */
final class ApiTestReport
{
    /**
     * @param array<string,string|int>   $filters
     * @param list<NormalizationResult>  $normalized
     * @param list<PersistOutcome>       $preview
     * @param list<string>               $previewNotes problems that stopped the DB preview
     */
    public function __construct(
        public readonly ApiResult $result,
        public readonly array $filters = [],
        public readonly ?FieldMapResult $fieldMap = null,
        public readonly array $normalized = [],
        public readonly array $preview = [],
        public readonly array $previewNotes = [],
    ) {
    }

    public function ok(): bool
    {
        return $this->result->ok;
    }

    public function recordCount(): int
    {
        return $this->result->page === null ? 0 : count($this->result->page->records);
    }

    public function validCount(): int
    {
        return count(array_filter($this->normalized, static fn (NormalizationResult $r): bool => $r->valid));
    }

    public function invalidCount(): int
    {
        return count($this->normalized) - $this->validCount();
    }

    /** @return array{insert:int,update:int,skip:int} */
    public function previewCounts(): array
    {
        $counts = ['insert' => 0, 'update' => 0, 'skip' => 0];
        foreach ($this->preview as $outcome) {
            $counts[$outcome->action]++;
        }
        return $counts;
    }

    /**
     * Distinct values a canonical field took across the returned records —
     * used to sanity-check that a filter actually filtered.
     *
     * @return list<string>
     */
    public function distinctValues(string $canonicalField, int $limit = 12): array
    {
        if ($this->result->page === null || $this->fieldMap === null) {
            return [];
        }

        $values = [];
        foreach ($this->result->page->records as $record) {
            $value = $this->fieldMap->value($record, $canonicalField);
            if (is_scalar($value) && (string) $value !== '') {
                $values[(string) $value] = true;
            }
            if (count($values) >= $limit) {
                break;
            }
        }

        return array_keys($values);
    }
}
