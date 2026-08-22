<?php
declare(strict_types=1);

namespace MandiUpdate\Services\DataGov;

use MandiUpdate\Helpers\Str;

/**
 * Resolves the canonical fields this application needs against the field names
 * an API response actually contains.
 *
 * WHY THIS EXISTS
 * ---------------
 * The project brief is explicit: do not assume data.gov.in field names. Across
 * versions of the AGMARKNET resource the same column has been published as
 * `state`, `State` and `State.keyword`, and prices have appeared both as
 * `modal_price` and in `_x0020_`-escaped forms. Hard-coding one spelling makes
 * the importer silently import nothing the day the feed changes.
 *
 * So: nothing here is a claim about what the API returns. Each canonical field
 * carries a list of *candidate* spellings; resolve() reports which candidate
 * (if any) was actually present, which response keys went unrecognised, and
 * which required fields are missing. The admin API-test page prints that report
 * so a human confirms the mapping against a real response before the importer
 * is switched on. A confirmed mapping can then be pinned in config/api.php
 * (`field_map`), after which discovery is bypassed.
 */
final class FieldMap
{
    public const REQUIRED = ['state', 'district', 'market', 'commodity', 'arrival_date', 'modal_price'];

    public const OPTIONAL = ['variety', 'grade', 'min_price', 'max_price', 'arrival', 'source_record_id'];

    /**
     * Candidate spellings per canonical field, compared after canonicalisation
     * by Str::fieldKey() (lowercase, punctuation stripped, `_x0020_` decoded),
     * so `Modal_Price`, `modal price` and `MODALPRICE` all collapse together.
     *
     * @var array<string,list<string>>
     */
    private const CANDIDATES = [
        'state'            => ['state', 'statename', 'stateid'],
        'district'         => ['district', 'districtname'],
        'market'           => ['market', 'marketname', 'mandi', 'mandiname'],
        'commodity'        => ['commodity', 'commodityname', 'crop', 'cropname'],
        'variety'          => ['variety', 'varietyname'],
        'grade'            => ['grade', 'gradename'],
        'arrival_date'     => ['arrivaldate', 'pricedate', 'reporteddate', 'date'],
        'min_price'        => ['minprice', 'minimumprice', 'minpricers', 'minpricersquintal'],
        'max_price'        => ['maxprice', 'maximumprice', 'maxpricers', 'maxpricersquintal'],
        'modal_price'      => ['modalprice', 'modelprice', 'modalpricers', 'modalpricersquintal'],
        'arrival'          => ['arrivals', 'arrival', 'arrivalquantity', 'arrivalintonnes', 'arrivaltonnes', 'quantity'],
        'source_record_id' => ['id', 'recordid', 'uid'],
    ];

    /** @param array<string,string> $pinned canonical => exact API key, from config */
    public function __construct(private readonly array $pinned = [])
    {
    }

    /**
     * @param list<string> $responseKeys keys of one record as returned by the API
     * @return FieldMapResult
     */
    public function resolve(array $responseKeys): FieldMapResult
    {
        $byCanonical = [];
        foreach ($responseKeys as $key) {
            $byCanonical[Str::fieldKey($key)][] = $key;
        }

        $mapping = [];
        $ambiguous = [];
        $usedKeys = [];

        foreach (array_merge(self::REQUIRED, self::OPTIONAL) as $field) {
            // A pinned mapping wins, but only if the key is really present.
            if (isset($this->pinned[$field]) && in_array($this->pinned[$field], $responseKeys, true)) {
                $mapping[$field] = $this->pinned[$field];
                $usedKeys[] = $this->pinned[$field];
                continue;
            }

            foreach (self::CANDIDATES[$field] as $candidate) {
                if (!isset($byCanonical[$candidate])) {
                    continue;
                }

                $matches = $byCanonical[$candidate];
                if (count($matches) > 1) {
                    $ambiguous[$field] = $matches;
                }

                $mapping[$field] = $matches[0];
                $usedKeys[] = $matches[0];
                break;
            }
        }

        $unmapped = array_values(array_diff($responseKeys, $usedKeys));
        $missingRequired = array_values(array_diff(self::REQUIRED, array_keys($mapping)));
        $missingOptional = array_values(array_diff(self::OPTIONAL, array_keys($mapping)));

        return new FieldMapResult(
            $mapping,
            $unmapped,
            $missingRequired,
            $missingOptional,
            $ambiguous,
            $this->suggestions($unmapped, array_merge($missingRequired, $missingOptional))
        );
    }

    /**
     * Best-effort hints for unrecognised keys — reported to the operator, never
     * applied automatically. A wrong automatic guess would corrupt the price
     * history; a hint costs nothing.
     *
     * @param list<string> $unmapped
     * @param list<string> $missing
     * @return array<string,list<string>> canonical field => candidate keys
     */
    private function suggestions(array $unmapped, array $missing): array
    {
        $out = [];

        foreach ($missing as $field) {
            foreach ($unmapped as $key) {
                $canonical = Str::fieldKey($key);
                foreach (self::CANDIDATES[$field] ?? [] as $candidate) {
                    if (str_contains($canonical, $candidate) || str_contains($candidate, $canonical)) {
                        $out[$field][] = $key;
                        continue 2;
                    }
                }
                // Loose token overlap, e.g. "modal" appearing in an odd spelling.
                $token = str_replace('_', '', $field);
                if ($canonical !== '' && (str_contains($canonical, $token) || str_contains($token, $canonical))) {
                    $out[$field][] = $key;
                }
            }
        }

        return $out;
    }

    /** @return array<string,list<string>> */
    public static function candidates(): array
    {
        return self::CANDIDATES;
    }
}
