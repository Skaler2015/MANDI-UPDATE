<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Daily rotating file logger.
 *
 * Every message passes through Redactor, so an API key that slips into a URL
 * or an exception message is masked before it reaches disk.
 */
final class Logger
{
    public const DEBUG   = 'DEBUG';
    public const INFO    = 'INFO';
    public const WARNING = 'WARNING';
    public const ERROR   = 'ERROR';

    private static ?string $directory = null;

    public static function setDirectory(string $dir): void
    {
        self::$directory = rtrim($dir, '/');
    }

    /** @param array<string,mixed> $context */
    public static function log(string $level, string $channel, string $message, array $context = []): void
    {
        $dir = self::$directory ?? sys_get_temp_dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $line = sprintf(
            "[%s] %s.%s: %s%s\n",
            date('Y-m-d H:i:s'),
            $channel,
            $level,
            Redactor::scrub($message),
            $context === [] ? '' : ' ' . Redactor::scrub((string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        );

        @file_put_contents($dir . '/' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string,mixed> $context */
    public static function debug(string $channel, string $message, array $context = []): void
    {
        if (Config::get('app.debug', false)) {
            self::log(self::DEBUG, $channel, $message, $context);
        }
    }

    /** @param array<string,mixed> $context */
    public static function info(string $channel, string $message, array $context = []): void
    {
        self::log(self::INFO, $channel, $message, $context);
    }

    /** @param array<string,mixed> $context */
    public static function warning(string $channel, string $message, array $context = []): void
    {
        self::log(self::WARNING, $channel, $message, $context);
    }

    /** @param array<string,mixed> $context */
    public static function error(string $channel, string $message, array $context = []): void
    {
        self::log(self::ERROR, $channel, $message, $context);
    }
}
