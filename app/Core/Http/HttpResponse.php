<?php
declare(strict_types=1);

namespace MandiUpdate\Core\Http;

/**
 * Transport-level result. Carries no knowledge of data.gov.in.
 */
final class HttpResponse
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly float $durationMs,
        public readonly ?string $transportError = null,
        public readonly ?string $contentType = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->transportError === null && $this->status >= 200 && $this->status < 300;
    }

    /** 5xx and 429 are worth retrying; 4xx (bad key, bad resource id) are not. */
    public function isRetryable(): bool
    {
        if ($this->transportError !== null) {
            return true; // timeout / DNS / connection reset
        }
        return $this->status === 429 || $this->status >= 500;
    }

    public function looksLikeJson(): bool
    {
        $trimmed = ltrim($this->body);
        return $trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[');
    }

    public function looksLikeXml(): bool
    {
        $trimmed = ltrim($this->body);
        return str_starts_with($trimmed, '<?xml') || str_starts_with($trimmed, '<');
    }
}
