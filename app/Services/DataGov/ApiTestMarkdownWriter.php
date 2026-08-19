<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Core\Redactor;
use MandiUpdate\Services\Import\PersistOutcome;

/**
 * Renders an ApiTestReport as Markdown.
 *
 * The output is the artefact the brief asks for in §53/§62.10: a written record
 * of the API response structure as it actually came back, suitable for pasting
 * into documentation or an issue.
 */
final class ApiTestMarkdownWriter
{
    /** @param array<string,list<FilterProbeOutcome>> $probes canonical field => outcomes */
    public function render(ApiTestReport $report, array $probes = []): string
    {
        $out = [];
        $out[] = '# data.gov.in API test report';
        $out[] = '';
        $out[] = 'Generated: ' . date('Y-m-d H:i:s T');
        $out[] = 'Endpoint: `' . $report->result->redactedUrl . '`';
        $out[] = '';

        $out[] = '## 1. Request outcome';
        $out[] = '';
        $out[] = '| | |';
        $out[] = '|---|---|';
        $out[] = '| Result | ' . ($report->ok() ? '**SUCCESS**' : '**FAILED**') . ' |';
        $out[] = '| HTTP status | ' . ($report->result->httpStatus ?? '—') . ' |';
        $out[] = '| Attempts | ' . $report->result->attempts . ' |';
        $out[] = '| Duration | ' . round($report->result->durationMs) . ' ms |';
        $out[] = '| Records returned | ' . $report->recordCount() . ' |';
        if ($report->filters !== []) {
            $out[] = '| Filters sent | `' . $this->inlineJson($report->filters) . '` |';
        }
        if (!$report->ok()) {
            $out[] = '| Error | ' . $this->escape((string) $report->result->error) . ' |';
        }
        $out[] = '';

        if (!$report->ok()) {
            if ($report->result->rawBodyExcerpt !== null && trim($report->result->rawBodyExcerpt) !== '') {
                $out[] = '### Response body (excerpt, redacted)';
                $out[] = '';
                $out[] = '```';
                $out[] = Redactor::scrub(substr($report->result->rawBodyExcerpt, 0, 1500));
                $out[] = '```';
                $out[] = '';
            }
            return implode("\n", $out);
        }

        $page = $report->result->page;

        $out[] = '## 2. Response envelope';
        $out[] = '';
        $out[] = 'Top-level keys returned by the API:';
        $out[] = '';
        $out[] = '```';
        $out[] = implode(', ', $page?->envelopeKeys ?? []);
        $out[] = '```';
        $out[] = '';
        $out[] = '- `total`: ' . ($page?->total ?? '— (not present)');
        $out[] = '- `count`: ' . ($page?->count ?? '—');
        $out[] = '- `limit`: ' . ($page?->limit ?? '—');
        $out[] = '- `offset`: ' . ($page?->offset ?? '—');
        $out[] = '- `status`: ' . ($page?->status ?? '—');
        $out[] = '- `message`: ' . ($page?->message ?? '—');
        $out[] = '- last updated (per envelope): ' . ($page?->updatedAt ?? '—');
        $out[] = '';

        if (($page?->fieldDefinitions ?? []) !== []) {
            $out[] = '### Field definitions declared by the API';
            $out[] = '';
            $out[] = '| id | name | type |';
            $out[] = '|---|---|---|';
            foreach ($page->fieldDefinitions as $definition) {
                $out[] = sprintf(
                    '| `%s` | %s | %s |',
                    $this->escape((string) ($definition['id'] ?? '')),
                    $this->escape((string) ($definition['name'] ?? '')),
                    $this->escape((string) ($definition['type'] ?? ''))
                );
            }
            $out[] = '';
        }

        $out[] = '## 3. Record fields actually returned';
        $out[] = '';
        $out[] = 'Keys present across the returned records:';
        $out[] = '';
        $out[] = '```';
        $out[] = implode("\n", $page?->allRecordKeys() ?? []);
        $out[] = '```';
        $out[] = '';

        if ($report->fieldMap !== null) {
            $map = $report->fieldMap;

            $out[] = '### Mapping onto the application\'s canonical fields';
            $out[] = '';
            $out[] = '| canonical field | API field | required |';
            $out[] = '|---|---|---|';
            foreach (array_merge(FieldMap::REQUIRED, FieldMap::OPTIONAL) as $field) {
                $out[] = sprintf(
                    '| `%s` | %s | %s |',
                    $field,
                    isset($map->mapping[$field]) ? '`' . $this->escape($map->mapping[$field]) . '`' : '**not found**',
                    in_array($field, FieldMap::REQUIRED, true) ? 'yes' : 'no'
                );
            }
            $out[] = '';

            if ($map->missingRequired !== []) {
                $out[] = '> **Required fields missing: ' . implode(', ', $map->missingRequired) . '.** '
                    . 'The importer must not be enabled until these are resolved.';
                $out[] = '';
            }
            if ($map->unmapped !== []) {
                $out[] = 'Response fields the application does not currently use: `'
                    . implode('`, `', $map->unmapped) . '`';
                $out[] = '';
            }
            if ($map->suggestions !== []) {
                $out[] = 'Suggestions for unmatched fields (verify before pinning):';
                $out[] = '';
                foreach ($map->suggestions as $field => $keys) {
                    $out[] = sprintf('- `%s` → `%s`', $field, implode('`, `', $keys));
                }
                $out[] = '';
            }
        }

        if (($page?->records ?? []) !== []) {
            $out[] = '## 4. First record, verbatim';
            $out[] = '';
            $out[] = '```json';
            $out[] = (string) json_encode(
                Redactor::scrubArray((array) $page->records[0]),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            $out[] = '```';
            $out[] = '';
        }

        if ($report->normalized !== []) {
            $out[] = '## 5. Normalisation';
            $out[] = '';
            $out[] = sprintf('%d of %d records normalised cleanly.', $report->validCount(), count($report->normalized));
            $out[] = '';

            $sample = null;
            foreach ($report->normalized as $item) {
                if ($item->valid && $item->price !== null) {
                    $sample = $item->price;
                    break;
                }
            }

            if ($sample !== null) {
                $out[] = 'Example of a normalised row as it would be stored:';
                $out[] = '';
                $out[] = '```json';
                $out[] = (string) json_encode($sample->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $out[] = '```';
                $out[] = '';
            }

            $rejected = array_filter($report->normalized, static fn (NormalizationResult $r): bool => !$r->valid);
            if ($rejected !== []) {
                $out[] = 'Rejected records (kept for the error log, never discarded):';
                $out[] = '';
                foreach (array_slice($rejected, 0, 10) as $item) {
                    $out[] = '- ' . $this->escape($item->errorSummary());
                }
                $out[] = '';
            }
        }

        if ($report->preview !== [] || $report->previewNotes !== []) {
            $out[] = '## 6. Database insert preview (dry run — nothing written)';
            $out[] = '';
            foreach ($report->previewNotes as $note) {
                $out[] = '- ' . $this->escape($note);
            }
            if ($report->preview !== []) {
                $counts = $report->previewCounts();
                $out[] = sprintf(
                    '- would insert: **%d**, would update: **%d**, would skip as duplicate: **%d**',
                    $counts['insert'],
                    $counts['update'],
                    $counts['skip']
                );
                $out[] = '';
                foreach (array_slice($report->preview, 0, 5) as $outcome) {
                    $out[] = sprintf(
                        '  - `%s` %s / %s / %s — %s',
                        strtoupper($outcome->action),
                        $this->escape($outcome->price->market),
                        $this->escape($outcome->price->commodity),
                        $outcome->price->priceDate,
                        $this->escape($outcome->reason)
                    );
                }
            }
            $out[] = '';
        }

        if ($probes !== []) {
            $out[] = '## 7. Filter behaviour';
            $out[] = '';
            $out[] = '| field | parameter tried | value | result | honoured? |';
            $out[] = '|---|---|---|---|---|';
            foreach ($probes as $field => $outcomes) {
                foreach ($outcomes as $outcome) {
                    $out[] = sprintf(
                        '| `%s` | `filters[%s]` | %s | %s | %s |',
                        $field,
                        $this->escape($outcome->parameter),
                        $this->escape($outcome->value),
                        $this->escape($outcome->summary()),
                        $outcome->looksEffective() ? '**yes**' : 'no'
                    );
                }
            }
            $out[] = '';
        }

        return implode("\n", $out);
    }

    /** @param array<string,mixed> $data */
    private function inlineJson(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function escape(string $value): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], Redactor::scrub($value));
    }
}
