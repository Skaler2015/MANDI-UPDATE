<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Models\MandiPriceRepository;
use MandiUpdate\Models\TaxonomyRepository;
use MandiUpdate\Services\DataGov\NormalizedPrice;

/**
 * Writes one normalised price, with the duplicate rules from brief §17:
 *
 *   1. look the record up by its logical key (record_hash);
 *   2. if it exists, update ONLY when the source values actually differ;
 *   3. otherwise insert.
 *
 * Running the importer twice over the same feed therefore produces zero writes
 * the second time, instead of a second copy of every price.
 *
 * In dry-run mode nothing is written and no taxonomy row is created: the same
 * decision is computed and returned, which is what the admin "insert preview"
 * displays before the cron is switched on.
 */
final class PricePersister
{
    /** Source-owned columns. A difference in any of these means the feed changed. */
    private const COMPARED_COLUMNS = ['min_price', 'max_price', 'modal_price', 'arrival', 'source_record_id'];

    public function __construct(
        private readonly TaxonomyRepository $taxonomy,
        private readonly MandiPriceRepository $prices,
        private readonly bool $dryRun = false,
    ) {
    }

    public function persist(NormalizedPrice $price): PersistOutcome
    {
        $newEntities = [];
        $ids = $this->dryRun
            ? $this->resolveIdsReadOnly($price, $newEntities)
            : $this->resolveIds($price);

        $existing = $this->prices->findByHash($price->recordHash());

        if ($existing === null) {
            if (!$this->dryRun) {
                $id = $this->prices->insertPrice($this->row($price, $ids));
                return new PersistOutcome(PersistOutcome::INSERT, $price, $id, 'new record');
            }

            return new PersistOutcome(
                PersistOutcome::INSERT,
                $price,
                null,
                'no existing record with this logical key',
                [],
                $newEntities
            );
        }

        // A price an administrator corrected by hand is not overwritten by the
        // feed; the correction and its audit row stand until someone clears the
        // flag (brief §44).
        if ((int) ($existing['is_manually_edited'] ?? 0) === 1) {
            return new PersistOutcome(
                PersistOutcome::SKIP,
                $price,
                (int) $existing['id'],
                'record was manually edited; automatic update withheld',
                [],
                $newEntities
            );
        }

        $changes = $this->diff($existing, $price);

        if ($changes === []) {
            return new PersistOutcome(
                PersistOutcome::SKIP,
                $price,
                (int) $existing['id'],
                'identical to the stored record',
                [],
                $newEntities
            );
        }

        if (!$this->dryRun) {
            $update = [];
            foreach ($changes as $column => $change) {
                $update[$column] = $change['to'];
            }
            $update['imported_at'] = date('Y-m-d H:i:s');
            $this->prices->updatePrice((int) $existing['id'], $update);
        }

        return new PersistOutcome(
            PersistOutcome::UPDATE,
            $price,
            (int) $existing['id'],
            'source values changed',
            $changes,
            $newEntities
        );
    }

    /**
     * @return array<string,array{from:mixed,to:mixed}>
     * @param array<string,mixed> $existing
     */
    private function diff(array $existing, NormalizedPrice $price): array
    {
        $incoming = [
            'min_price'        => $price->minPrice,
            'max_price'        => $price->maxPrice,
            'modal_price'      => $price->modalPrice,
            'arrival'          => $price->arrival,
            'source_record_id' => $price->sourceRecordId,
        ];

        $changes = [];
        foreach (self::COMPARED_COLUMNS as $column) {
            $old = $existing[$column] ?? null;
            $new = $incoming[$column];

            if ($column === 'source_record_id') {
                if ((string) $old !== (string) $new && $new !== null) {
                    $changes[$column] = ['from' => $old, 'to' => $new];
                }
                continue;
            }

            $oldFloat = $old === null ? null : (float) $old;
            $newFloat = $new === null ? null : (float) $new;

            // A null from the feed does not erase a value already stored: the
            // feed omitting a field is not the same as the field becoming empty.
            if ($newFloat === null) {
                continue;
            }

            if ($oldFloat === null || abs($oldFloat - $newFloat) > 0.001) {
                $changes[$column] = ['from' => $old, 'to' => $newFloat];
            }
        }

        return $changes;
    }

    /** @param array<string,int> $ids */
    private function row(NormalizedPrice $price, array $ids): array
    {
        return [
            'price_date'       => $price->priceDate,
            'state_id'         => $ids['state_id'],
            'district_id'      => $ids['district_id'],
            'market_id'        => $ids['market_id'],
            'commodity_id'     => $ids['commodity_id'],
            'variety'          => $price->variety,
            'grade'            => $price->grade,
            'min_price'        => $price->minPrice,
            'max_price'        => $price->maxPrice,
            'modal_price'      => $price->modalPrice,
            'arrival'          => $price->arrival,
            'source'           => $price->source,
            'source_record_id' => $price->sourceRecordId,
            'record_hash'      => $price->recordHash(),
            'imported_at'      => date('Y-m-d H:i:s'),
        ];
    }

    /** @return array{state_id:int,district_id:int,market_id:int,commodity_id:int} */
    private function resolveIds(NormalizedPrice $price): array
    {
        $stateId = $this->taxonomy->resolveState($price->state);
        $districtId = $this->taxonomy->resolveDistrict($stateId, $price->district);

        return [
            'state_id'     => $stateId,
            'district_id'  => $districtId,
            'market_id'    => $this->taxonomy->resolveMarket($stateId, $districtId, $price->market),
            'commodity_id' => $this->taxonomy->resolveCommodity($price->commodity),
        ];
    }

    /**
     * Dry-run resolution: looks ids up without creating anything and records
     * which taxonomy rows a real run would add.
     *
     * @param list<string> $newEntities
     * @return array{state_id:int,district_id:int,market_id:int,commodity_id:int}
     */
    private function resolveIdsReadOnly(NormalizedPrice $price, array &$newEntities): array
    {
        $key = static fn (string $value): string => \MandiUpdate\Helpers\Str::compareKey($value);

        $stateId = $this->taxonomy->findId('states', ['name_key' => $key($price->state)]);
        if ($stateId === null) {
            $newEntities[] = 'state: ' . $price->state;
        }

        $districtId = $stateId === null ? null : $this->taxonomy->findId('districts', [
            'state_id' => $stateId,
            'name_key' => $key($price->district),
        ]);
        if ($districtId === null) {
            $newEntities[] = 'district: ' . $price->district;
        }

        $marketId = $districtId === null ? null : $this->taxonomy->findId('markets', [
            'district_id' => $districtId,
            'name_key'    => $key($price->market),
        ]);
        if ($marketId === null) {
            $newEntities[] = 'market: ' . $price->market;
        }

        $commodityId = $this->taxonomy->findId('commodities', ['name_key' => $key($price->commodity)]);
        if ($commodityId === null) {
            $newEntities[] = 'commodity: ' . $price->commodity;
        }

        return [
            'state_id'     => (int) $stateId,
            'district_id'  => (int) $districtId,
            'market_id'    => (int) $marketId,
            'commodity_id' => (int) $commodityId,
        ];
    }
}
