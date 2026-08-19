<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Services\DataGov\NormalizedPrice;

/**
 * What the persister did — or, in dry-run mode, what it would have done.
 */
final class PersistOutcome
{
    public const INSERT = 'insert';
    public const UPDATE = 'update';
    public const SKIP   = 'skip';

    /**
     * @param array<string,array{from:mixed,to:mixed}> $changes
     * @param list<string>                             $newEntities taxonomy rows that would be created
     */
    public function __construct(
        public readonly string $action,
        public readonly NormalizedPrice $price,
        public readonly ?int $priceId = null,
        public readonly string $reason = '',
        public readonly array $changes = [],
        public readonly array $newEntities = [],
    ) {
    }

    public function isInsert(): bool
    {
        return $this->action === self::INSERT;
    }

    public function isUpdate(): bool
    {
        return $this->action === self::UPDATE;
    }

    public function isSkip(): bool
    {
        return $this->action === self::SKIP;
    }
}
