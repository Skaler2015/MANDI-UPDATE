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

if (!function_exists('asset')) {
    /**
     * Versioned asset URL: /assets/css/app.css?v=<mtime>.
     *
     * The query string changes whenever the file does, which is what makes a
     * one-year Cache-Control safe — a deploy invalidates it automatically.
     */
    function asset(string $path): string
    {
        $path = '/' . ltrim($path, '/');
        $file = (string) \MandiUpdate\Core\Config::get('app.paths.public') . $path;
        $version = is_file($file) ? (int) filemtime($file) : 0;

        return $version > 0 ? $path . '?v=' . $version : $path;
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
