<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

/**
 * Outcome of paging through one query (one partition of the feed).
 *
 * `truncated` is the interesting flag: it means the query still had rows left
 * when the API's result window stopped us, so the query has to be split rather
 * than paged further.
 */
final class PartitionWalk
{
    private function __construct(
        public readonly ?string $error,
        public readonly bool $truncated,
        public readonly int $fetched,
        public readonly ?int $total,
    ) {
    }

    public static function completed(int $fetched, ?int $total = null): self
    {
        return new self(null, false, $fetched, $total);
    }

    public static function truncated(int $fetched, ?int $total = null): self
    {
        return new self(null, true, $fetched, $total);
    }

    public static function failed(string $error, int $fetched = 0): self
    {
        return new self($error, false, $fetched, null);
    }

    /** How much is left behind, said only as far as the API actually told us. */
    public function remainderLabel(): string
    {
        if ($this->total === null) {
            return sprintf('%d row(s) read; the API did not say how many more there are', $this->fetched);
        }

        return sprintf('%d of %d row(s) read', $this->fetched, $this->total);
    }
}
