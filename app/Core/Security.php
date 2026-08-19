<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Per-request security primitives.
 *
 * The nonce lets the Content-Security-Policy allow exactly the inline blocks
 * this application emits (the JSON-LD graph and, when configured, the analytics
 * snippets) without opening the page to `'unsafe-inline'` generally.
 */
final class Security
{
    private static ?string $nonce = null;

    public static function nonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = base64_encode(random_bytes(16));
        }

        return self::$nonce;
    }

    /**
     * Restores the nonce that was used when a cached page was rendered.
     *
     * A page served from the cache carries the nonce baked into its HTML, so
     * the policy header must name that same value or the browser blocks the
     * page's own JSON-LD. The nonce is therefore shared by everyone who gets
     * that cached copy, for as long as it lives (minutes). That is an accepted
     * trade-off here: cached pages are public, identical for every visitor and
     * contain no user-supplied markup, so the nonce is guarding static content
     * of our own making.
     */
    public static function setNonce(string $nonce): void
    {
        if (preg_match('#^[A-Za-z0-9+/=]{16,64}$#', $nonce) === 1) {
            self::$nonce = $nonce;
        }
    }

    /** `nonce="…"` ready to drop into a <script> tag. */
    public static function nonceAttribute(): string
    {
        return 'nonce="' . htmlspecialchars(self::nonce(), ENT_QUOTES, 'UTF-8') . '"';
    }
}
