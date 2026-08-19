<?php
declare(strict_types=1);

namespace MandiUpdate\Helpers;

use MandiUpdate\Core\Config;

/**
 * Canonical URL construction (brief §25).
 *
 * Clean, hierarchical paths only — no `?id=` for landing pages:
 *
 *   /                                             home
 *   /mandi-bhav/                                  all latest prices
 *   /rajasthan/                                   state
 *   /rajasthan/sikar/                             district
 *   /rajasthan/sikar/sikar-mandi/                 market
 *   /rajasthan/sikar/sikar-mandi/mustard/         market + commodity
 *   /commodity/mustard/                           commodity across markets
 *
 * Market URLs carry a `-mandi` suffix, which reads naturally and keeps a market
 * segment from colliding with its district segment. marketSegment() adds it and
 * marketSlugFromSegment() removes it, both idempotent for names that already
 * end in "mandi".
 */
final class Url
{
    public static function base(): string
    {
        return rtrim((string) Config::get('app.url', ''), '/');
    }

    public static function absolute(string $path): string
    {
        return self::base() . '/' . ltrim($path, '/');
    }

    public static function home(): string
    {
        return '/';
    }

    public static function allPrices(): string
    {
        return '/mandi-bhav/';
    }

    public static function state(string $stateSlug): string
    {
        return '/' . $stateSlug . '/';
    }

    public static function district(string $stateSlug, string $districtSlug): string
    {
        return '/' . $stateSlug . '/' . $districtSlug . '/';
    }

    public static function market(string $stateSlug, string $districtSlug, string $marketSlug): string
    {
        return '/' . $stateSlug . '/' . $districtSlug . '/' . self::marketSegment($marketSlug) . '/';
    }

    public static function marketCommodity(
        string $stateSlug,
        string $districtSlug,
        string $marketSlug,
        string $commoditySlug
    ): string {
        return self::market($stateSlug, $districtSlug, $marketSlug) . $commoditySlug . '/';
    }

    public static function commodity(string $commoditySlug): string
    {
        return '/commodity/' . $commoditySlug . '/';
    }

    public static function search(string $query = ''): string
    {
        return '/search/' . ($query === '' ? '' : '?q=' . rawurlencode($query));
    }

    /** "sikar" -> "sikar-mandi"; "sikar-mandi" -> "sikar-mandi". */
    public static function marketSegment(string $marketSlug): string
    {
        return str_ends_with($marketSlug, '-mandi') || $marketSlug === 'mandi'
            ? $marketSlug
            : $marketSlug . '-mandi';
    }

    /**
     * Inverse of marketSegment(). Both the stripped and the original form are
     * returned, because a market genuinely named "… Mandi" stores the suffix in
     * its own slug — the caller tries each against the database.
     *
     * @return list<string>
     */
    public static function marketSlugCandidates(string $segment): array
    {
        $candidates = [$segment];

        if (str_ends_with($segment, '-mandi')) {
            $stripped = substr($segment, 0, -strlen('-mandi'));
            if ($stripped !== '') {
                $candidates[] = $stripped;
            }
        }

        return array_values(array_unique($candidates));
    }
}
