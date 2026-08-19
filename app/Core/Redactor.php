<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Masks secrets before text is logged, displayed or dumped.
 *
 * Two layers, because either one alone can be defeated:
 *   1. exact-value replacement of registered secrets (the configured API key,
 *      the cron secret, the DB password);
 *   2. pattern replacement of `api-key=...` / `api_key=...` query parameters,
 *      which catches keys this process never knew about (e.g. a key typed into
 *      the admin test form).
 */
final class Redactor
{
    private const MASK = '***REDACTED***';

    /** @var list<string> */
    private static array $secrets = [];

    public static function addSecret(?string $secret): void
    {
        if (is_string($secret) && strlen($secret) >= 8 && !in_array($secret, self::$secrets, true)) {
            self::$secrets[] = $secret;
        }
    }

    public static function scrub(string $text): string
    {
        foreach (self::$secrets as $secret) {
            $text = str_replace($secret, self::MASK, $text);
        }

        // api-key=XXXX / api_key=XXXX / apikey: "XXXX" in URLs, JSON and headers.
        $text = (string) preg_replace(
            '/((?:api[-_]?key)["\']?\s*[=:]\s*["\']?)([A-Za-z0-9._\-]{8,})/i',
            '$1' . self::MASK,
            $text
        );

        return $text;
    }

    /** Shows only the shape of a key, for "is a key configured?" displays. */
    public static function mask(?string $secret): string
    {
        if ($secret === null || $secret === '') {
            return 'NOT SET';
        }
        $len = strlen($secret);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($secret, 0, 4) . str_repeat('*', min(24, $len - 8)) . substr($secret, -4);
    }

    /**
     * Recursively scrubs an array before it is encoded for display.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function scrubArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::scrubArray($value);
            } elseif (is_string($value)) {
                $data[$key] = is_string($key) && preg_match('/api[-_]?key|secret|password|token/i', $key)
                    ? self::MASK
                    : self::scrub($value);
            }
        }
        return $data;
    }
}
