<?php
declare(strict_types=1);

namespace MandiUpdate\Helpers;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Display formatting: Indian currency/number grouping and Hindi dates.
 */
final class Format
{
    private const HINDI_MONTHS = [
        1 => 'जनवरी', 2 => 'फ़रवरी', 3 => 'मार्च', 4 => 'अप्रैल', 5 => 'मई', 6 => 'जून',
        7 => 'जुलाई', 8 => 'अगस्त', 9 => 'सितंबर', 10 => 'अक्टूबर', 11 => 'नवंबर', 12 => 'दिसंबर',
    ];

    /** 5400 -> "5,400"; 1234567 -> "12,34,567" (Indian digit grouping). */
    public static function indianNumber(float|int|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $number = (float) $value;
        $negative = $number < 0;
        $number = abs($number);

        $formatted = number_format($number, $decimals, '.', '');
        [$integer, $fraction] = array_pad(explode('.', $formatted, 2), 2, '');

        if (strlen($integer) > 3) {
            $last3 = substr($integer, -3);
            $rest = substr($integer, 0, -3);
            $rest = (string) preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $integer = $rest . ',' . $last3;
        }

        $out = $integer . ($fraction !== '' ? '.' . $fraction : '');
        return ($negative ? '-' : '') . $out;
    }

    /** 5400 -> "₹5,400" */
    public static function rupees(float|int|string|null $value, int $decimals = 0): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        return '₹' . self::indianNumber($value, $decimals);
    }

    /** "2026-08-19 15:00:00" -> "19 अगस्त 2026, 03:00 PM" */
    public static function hindiDateTime(DateTimeImmutable|string|null $value, string $timezone = 'Asia/Kolkata'): string
    {
        $date = self::toDate($value, $timezone);
        if ($date === null) {
            return '—';
        }

        return sprintf(
            '%d %s %d, %s',
            (int) $date->format('j'),
            self::HINDI_MONTHS[(int) $date->format('n')],
            (int) $date->format('Y'),
            $date->format('h:i A')
        );
    }

    /** "2026-08-19" -> "19 अगस्त 2026" */
    public static function hindiDate(DateTimeImmutable|string|null $value, string $timezone = 'Asia/Kolkata'): string
    {
        $date = self::toDate($value, $timezone);
        if ($date === null) {
            return '—';
        }

        return sprintf(
            '%d %s %d',
            (int) $date->format('j'),
            self::HINDI_MONTHS[(int) $date->format('n')],
            (int) $date->format('Y')
        );
    }

    private static function toDate(DateTimeImmutable|string|null $value, string $timezone): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = $value instanceof DateTimeImmutable
                ? $value
                : new DateTimeImmutable($value, new DateTimeZone($timezone));
            return $date->setTimezone(new DateTimeZone($timezone));
        } catch (\Throwable) {
            return null;
        }
    }

    /** Escapes for HTML output. Every dynamic value in a view goes through this. */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $size = (float) $bytes;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            $i++;
        }
        return round($size, $i === 0 ? 0 : 1) . ' ' . $units[$i];
    }
}
