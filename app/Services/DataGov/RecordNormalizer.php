<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use DateTimeImmutable;
use DateTimeZone;
use MandiUpdate\Helpers\Str;

/**
 * Cleans and validates one raw API record (brief §18).
 *
 * Rules applied here:
 *   - names: whitespace collapsed, casing normalised, "NA"/"-"/"" treated as null;
 *   - dates: several layouts accepted, then range-checked;
 *   - prices: currency symbols/commas/spaces stripped, numeric and sanity checked;
 *   - nothing is deleted quietly — a record either normalises, or comes back as
 *     invalid with reasons attached for the error log.
 *
 * Field *names* are supplied by FieldMapResult, which is derived from a real
 * response, so this class never hard-codes an API spelling.
 */
final class RecordNormalizer
{
    /** Prices are per quintal in this feed's own units; these bounds only catch nonsense. */
    private const MIN_PLAUSIBLE_PRICE = 1.0;
    private const MAX_PLAUSIBLE_PRICE = 10_000_000.0;

    /** Date layouts to try, in order. */
    private const DATE_FORMATS = ['d/m/Y', 'Y-m-d', 'd-m-Y', 'd/m/y', 'Y/m/d', 'd.m.Y', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s'];

    private DateTimeZone $timezone;

    public function __construct(
        private readonly FieldMapResult $fields,
        string $timezone = 'Asia/Kolkata',
        private readonly string $source = 'data.gov.in',
    ) {
        $this->timezone = new DateTimeZone($timezone);
    }

    /** @param array<string,mixed> $record */
    public function normalize(array $record): NormalizationResult
    {
        $errors = [];
        $warnings = [];

        $state     = Str::cleanName($this->str($record, 'state'));
        $district  = Str::cleanName($this->str($record, 'district'));
        $market    = Str::cleanName($this->str($record, 'market'));
        $commodity = Str::cleanName($this->str($record, 'commodity'));
        $variety   = Str::cleanName($this->str($record, 'variety'));
        // Grade values are codes (FAQ, XL …), so short all-caps tokens survive.
        $grade     = Str::cleanName($this->str($record, 'grade'), false, true);

        foreach (['state' => $state, 'district' => $district, 'market' => $market, 'commodity' => $commodity] as $name => $value) {
            if ($value === null) {
                $errors[] = sprintf('%s is empty or unusable', $name);
            }
        }

        // Some feeds publish the district as the market name when a mandi is
        // the district headquarters. That is legitimate data, not an error.
        $priceDate = $this->parseDate($this->str($record, 'arrival_date'), $errors);

        $modal = $this->parsePrice($this->str($record, 'modal_price'), 'modal_price', $errors, $warnings, true);
        $min   = $this->parsePrice($this->str($record, 'min_price'), 'min_price', $errors, $warnings, false);
        $max   = $this->parsePrice($this->str($record, 'max_price'), 'max_price', $errors, $warnings, false);

        if ($min !== null && $max !== null && $min > $max) {
            $warnings[] = sprintf('min_price (%s) is greater than max_price (%s); stored as received', $min, $max);
        }
        if ($modal !== null && $min !== null && $max !== null && ($modal < $min || $modal > $max)) {
            $warnings[] = sprintf('modal_price (%s) falls outside min–max (%s–%s); stored as received', $modal, $min, $max);
        }

        // Arrival quantity: the unit is NOT assumed. It is stored as the number
        // the feed gave, and the unit column stays NULL until a real response
        // is inspected and the unit confirmed.
        $arrival = $this->parseNumber($this->str($record, 'arrival'));
        if ($arrival !== null && $arrival < 0) {
            $warnings[] = 'arrival is negative; ignored';
            $arrival = null;
        }

        $sourceRecordId = $this->str($record, 'source_record_id');
        $sourceRecordId = $sourceRecordId === null ? null : Str::limit(Str::squish($sourceRecordId), 100, '');

        if ($errors !== [] || $priceDate === null || $modal === null || $state === null || $district === null || $market === null || $commodity === null) {
            return NormalizationResult::invalid($errors, $record, $warnings);
        }

        return NormalizationResult::valid(
            new NormalizedPrice(
                $priceDate,
                $state,
                $district,
                $market,
                $commodity,
                $variety,
                $grade,
                $min,
                $max,
                $modal,
                $arrival,
                $sourceRecordId !== '' ? $sourceRecordId : null,
                $this->source,
                $warnings
            ),
            $record
        );
    }

    /**
     * @param list<array<string,mixed>> $records
     * @return list<NormalizationResult>
     */
    public function normalizeAll(array $records): array
    {
        return array_map(fn (array $record): NormalizationResult => $this->normalize($record), $records);
    }

    /** @param array<string,mixed> $record */
    private function str(array $record, string $canonicalField): ?string
    {
        $value = $this->fields->value($record, $canonicalField);

        if ($value === null || is_array($value)) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    /** @param list<string> $errors */
    private function parseDate(?string $value, array &$errors): ?string
    {
        $value = Str::squish($value);
        if ($value === '') {
            $errors[] = 'arrival_date is empty';
            return null;
        }

        $date = null;
        foreach (self::DATE_FORMATS as $format) {
            $candidate = DateTimeImmutable::createFromFormat('!' . $format, $value, $this->timezone);
            if ($candidate instanceof DateTimeImmutable) {
                $date = $candidate;
                break;
            }
        }

        if ($date === null) {
            try {
                $date = new DateTimeImmutable($value, $this->timezone);
            } catch (\Throwable) {
                $errors[] = sprintf('arrival_date "%s" is not a recognised date', Str::limit($value, 40));
                return null;
            }
        }

        $year = (int) $date->format('Y');
        $tomorrow = (new DateTimeImmutable('tomorrow', $this->timezone));

        if ($year < 2000) {
            $errors[] = sprintf('arrival_date "%s" is implausibly old', $date->format('Y-m-d'));
            return null;
        }
        if ($date > $tomorrow) {
            $errors[] = sprintf('arrival_date "%s" is in the future', $date->format('Y-m-d'));
            return null;
        }

        return $date->format('Y-m-d');
    }

    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    private function parsePrice(?string $value, string $label, array &$errors, array &$warnings, bool $required): ?float
    {
        $number = $this->parseNumber($value);

        if ($number === null) {
            if ($required) {
                $errors[] = sprintf('%s is missing or not numeric ("%s")', $label, Str::limit(Str::squish($value), 30));
            }
            return null;
        }

        if ($number < self::MIN_PLAUSIBLE_PRICE) {
            if ($required) {
                $errors[] = sprintf('%s is %s, which is not a usable price', $label, $number);
            } else {
                $warnings[] = sprintf('%s is %s; treated as missing', $label, $number);
            }
            return null;
        }

        if ($number > self::MAX_PLAUSIBLE_PRICE) {
            $errors[] = sprintf('%s is %s, which is outside the plausible range', $label, $number);
            return null;
        }

        return round($number, 2);
    }

    /** Strips ₹, Rs., commas, spaces and stray quotes before casting. */
    private function parseNumber(?string $value): ?float
    {
        $value = Str::squish($value);
        if ($value === '') {
            return null;
        }

        $cleaned = str_ireplace(['₹', 'rs.', 'rs', ',', ' ', '"', "'"], '', $value);
        $cleaned = trim($cleaned);

        if ($cleaned === '' || !is_numeric($cleaned)) {
            return null;
        }

        return (float) $cleaned;
    }
}
