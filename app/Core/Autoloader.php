<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * Minimal PSR-4 style autoloader.
 *
 * The project deliberately avoids Composer so it can be uploaded to a plain
 * PHP + MySQL shared host (Hostinger) without a build step.
 */
final class Autoloader
{
    /** @var array<string,string> namespace prefix => base directory */
    private array $prefixes = [];

    public function addNamespace(string $prefix, string $baseDir): void
    {
        $this->prefixes[trim($prefix, '\\') . '\\'] = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;
    }

    public function register(): void
    {
        spl_autoload_register([$this, 'load']);
    }

    public function load(string $class): void
    {
        foreach ($this->prefixes as $prefix => $baseDir) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $relative = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
            if (is_file($file)) {
                require_once $file;
                return;
            }
        }
    }
}
