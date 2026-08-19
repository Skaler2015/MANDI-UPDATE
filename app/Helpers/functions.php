<?php
declare(strict_types=1);

/**
 * Template helpers. Loaded by the bootstrap so views can stay terse.
 */

use MandiUpdate\Helpers\Format;

if (!function_exists('e')) {
    /** HTML-escape. Every dynamic value printed by a view goes through this. */
    function e(?string $value): string
    {
        return Format::e($value);
    }
}

if (!function_exists('rupees')) {
    function rupees(float|int|string|null $value): string
    {
        return Format::rupees($value);
    }
}

if (!function_exists('hindi_date')) {
    function hindi_date(?string $value): string
    {
        return Format::hindiDate($value);
    }
}

if (!function_exists('hindi_datetime')) {
    function hindi_datetime(?string $value): string
    {
        return Format::hindiDateTime($value);
    }
}
