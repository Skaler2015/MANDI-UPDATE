<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use RuntimeException;

/**
 * Turns a raw response body into an ApiPage without assuming an envelope shape.
 *
 * The record list is looked for under several plausible keys, and a bare JSON
 * array of records is accepted too. If none is found the parser fails loudly
 * and names the keys it did see, which is the information an operator needs.
 */
final class ApiResponseParser
{
    /** Envelope keys that have been used to carry the record list. */
    private const RECORD_KEYS = ['records', 'data', 'results', 'rows'];

    /** Envelope keys that have been used to carry the column/field definitions. */
    private const FIELD_DEF_KEYS = ['field', 'fields', 'columns'];

    public function parse(string $body, ?string $contentType = null): ApiPage
    {
        $trimmed = trim($body);

        if ($trimmed === '') {
            throw new RuntimeException('API returned an empty body.');
        }

        if ($trimmed[0] === '<') {
            throw new RuntimeException(
                'API returned XML/HTML, not JSON'
                . ($contentType !== null ? " (Content-Type: {$contentType})" : '')
                . '. Add format=json to the request, or check whether an error page was returned.'
            );
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('API response is not valid JSON: ' . json_last_error_msg());
        }

        // Case 1: a bare list of records.
        if (array_is_list($decoded)) {
            /** @var list<array<string,mixed>> $records */
            $records = array_values(array_filter($decoded, 'is_array'));
            return new ApiPage($records, ['records' => $records], ['(top-level array)'], [], count($records), count($records));
        }

        // Case 2: an envelope.
        $records = null;
        foreach (self::RECORD_KEYS as $key) {
            if (isset($decoded[$key]) && is_array($decoded[$key])) {
                $records = array_values(array_filter($decoded[$key], 'is_array'));
                break;
            }
        }

        if ($records === null) {
            $keys = array_keys($decoded);
            $hint = '';
            foreach (['message', 'error', 'status', 'detail'] as $errKey) {
                if (isset($decoded[$errKey]) && is_scalar($decoded[$errKey])) {
                    $hint .= sprintf(' %s="%s"', $errKey, (string) $decoded[$errKey]);
                }
            }
            throw new RuntimeException(
                'No record list found in the API response. Top-level keys: '
                . implode(', ', array_map('strval', $keys)) . '.' . $hint
            );
        }

        // HTTP 200 does not mean success here: data.gov.in answers a bad
        // resource id with a 200 whose envelope carries status="error" and an
        // explanation. Treating that as an empty-but-valid page would make the
        // importer log a clean run that imported nothing.
        $envelopeStatus = isset($decoded['status']) && is_scalar($decoded['status'])
            ? strtolower(trim((string) $decoded['status']))
            : '';

        if (in_array($envelopeStatus, ['error', 'failed', 'failure'], true)) {
            $message = isset($decoded['message']) && is_scalar($decoded['message'])
                ? (string) $decoded['message']
                : 'no message given';

            throw new RuntimeException(sprintf(
                'The API returned an error: "%s". A "Meta not found" here usually means the '
                . 'resource id is wrong or has been retired — check it on data.gov.in.',
                $message
            ));
        }

        $fieldDefinitions = [];
        foreach (self::FIELD_DEF_KEYS as $key) {
            if (isset($decoded[$key]) && is_array($decoded[$key])) {
                $fieldDefinitions = array_values(array_filter($decoded[$key], 'is_array'));
                break;
            }
        }

        return new ApiPage(
            $records,
            $decoded,
            array_map('strval', array_keys($decoded)),
            $fieldDefinitions,
            isset($decoded['total']) && is_numeric($decoded['total']) ? (int) $decoded['total'] : null,
            isset($decoded['count']) && is_numeric($decoded['count']) ? (int) $decoded['count'] : count($records),
            isset($decoded['limit']) && is_numeric($decoded['limit']) ? (int) $decoded['limit'] : null,
            isset($decoded['offset']) && is_numeric($decoded['offset']) ? (int) $decoded['offset'] : null,
            isset($decoded['status']) && is_scalar($decoded['status']) ? (string) $decoded['status'] : null,
            isset($decoded['message']) && is_scalar($decoded['message']) ? (string) $decoded['message'] : null,
            isset($decoded['updated_date']) && is_scalar($decoded['updated_date'])
                ? (string) $decoded['updated_date']
                : (isset($decoded['updated']) && is_scalar($decoded['updated']) ? (string) $decoded['updated'] : null),
        );
    }
}
