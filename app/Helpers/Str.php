<?php
declare(strict_types=1);

namespace MandiUpdate\Helpers;

/**
 * String helpers used by the normalizer and by URL generation.
 */
final class Str
{
    /**
     * Tokens the AGMARKNET feed is known to use for "no value". They are
     * treated as NULL rather than stored as literal text.
     *
     * Extend this list only from values actually observed in an API response.
     */
    private const NULL_TOKENS = ['', '-', '--', 'na', 'n/a', 'nil', 'null', 'none', 'other', '0'];

    /** Collapses whitespace (including non-breaking space) and trims. */
    public static function squish(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        $value = str_replace(["\xC2\xA0", "\t", "\r", "\n"], ' ', $value);
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * Cleans a name field (state / district / market / commodity / variety).
     * Returns null when the source value carries no information.
     */
    public static function cleanName(?string $value, bool $treatZeroAsNull = false, bool $preserveShortCodes = false): ?string
    {
        // Feed values should never contain markup, but a name is rendered in
        // dozens of places; stripping tags here means one forgotten escape
        // downstream cannot become an injection.
        $value = self::squish($value === null ? null : strip_tags($value));
        $value = self::squish(str_replace(['<', '>'], '', $value));

        if ($value === '') {
            return null;
        }

        $tokens = self::NULL_TOKENS;
        if (!$treatZeroAsNull) {
            $tokens = array_values(array_diff($tokens, ['0']));
        }

        if (in_array(mb_strtolower($value, 'UTF-8'), $tokens, true)) {
            return null;
        }

        return self::titleCase($value, $preserveShortCodes);
    }

    /**
     * Title-cases an English name while leaving non-Latin scripts untouched.
     * "SIKAR" -> "Sikar",  "west  bengal" -> "West Bengal".
     *
     * With $preserveShortCodes, tokens of up to four characters that are
     * already all-caps are kept verbatim. That is only correct for code-like
     * fields such as grade ("FAQ" must not become "Faq") — place names are
     * frequently published in all caps and must still be title-cased.
     */
    public static function titleCase(string $value, bool $preserveShortCodes = false): string
    {
        if (preg_match('/[^\x00-\x7F]/', $value)) {
            return $value; // Devanagari or other non-ASCII: leave exactly as sent.
        }

        $value = implode(' ', array_map(
            static fn (string $word): string => $preserveShortCodes && preg_match('/^[A-Z0-9]{2,4}$/', $word) === 1
                ? $word
                : mb_convert_case(mb_strtolower($word, 'UTF-8'), MB_CASE_TITLE, 'UTF-8'),
            explode(' ', $value)
        ));

        // Restore casing conventions that title case gets wrong.
        $value = (string) preg_replace_callback(
            '/\b(\p{L})\.(\p{L})\./u',
            static fn (array $m): string => strtoupper($m[1]) . '.' . strtoupper($m[2]) . '.',
            $value
        );

        return $value;
    }

    /**
     * URL slug. ASCII input becomes a normal slug; non-ASCII input keeps its
     * characters (MySQL/utf8mb4 and modern browsers handle them), so a Hindi
     * name never collapses to an empty slug.
     */
    public static function slug(string $value, string $separator = '-'): string
    {
        $value = self::squish($value);
        if ($value === '') {
            return '';
        }

        $value = mb_strtolower($value, 'UTF-8');
        $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', $separator, $value);
        $value = trim($value, $separator);

        return $value;
    }

    /**
     * Comparison key: lowercase, punctuation-free, whitespace-free.
     * "Shri Ganganagar" and "shri-ganganagar" collapse to the same key, which
     * is what stops the same mandi being stored twice under two spellings.
     */
    public static function compareKey(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = mb_strtolower(self::squish($value), 'UTF-8');

        // \p{M} keeps combining marks: in Devanagari the vowel signs are marks,
        // so dropping them would fold "सीकर" to "सकर" and match the wrong name.
        return (string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '', $value);
    }

    /** Canonical form of an API field name: "Modal_x0020_Price" -> "modalprice". */
    public static function fieldKey(string $value): string
    {
        $value = str_replace(['_x0020_', '_x0026_'], [' ', '&'], $value);
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $value));
    }

    public static function limit(string $value, int $length, string $suffix = '…'): string
    {
        return mb_strlen($value, 'UTF-8') <= $length
            ? $value
            : rtrim(mb_substr($value, 0, $length, 'UTF-8')) . $suffix;
    }
}
