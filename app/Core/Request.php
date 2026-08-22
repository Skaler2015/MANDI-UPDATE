<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Input access with validation. Nothing in the app reads $_GET/$_POST directly.
 */
final class Request
{
    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_GET[$key] ?? null;
        return is_string($value) ? trim($value) : $default;
    }

    public static function post(string $key, ?string $default = null): ?string
    {
        $value = $_POST[$key] ?? null;
        return is_string($value) ? trim($value) : $default;
    }

    public static function input(string $key, ?string $default = null): ?string
    {
        return self::post($key) ?? self::get($key) ?? $default;
    }

    public static function int(string $key, int $default = 0, ?int $min = null, ?int $max = null): int
    {
        $value = self::input($key);
        $int = is_numeric($value) ? (int) $value : $default;

        if ($min !== null && $int < $min) {
            $int = $min;
        }
        if ($max !== null && $int > $max) {
            $int = $max;
        }

        return $int;
    }

    /** @param list<string> $allowed */
    public static function enum(string $key, array $allowed, string $default): string
    {
        $value = self::input($key);
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    public static function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? (string) $ip : '0.0.0.0';
    }

    public static function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
    }

    public static function path(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        return is_string($path) ? $path : '/';
    }
}
