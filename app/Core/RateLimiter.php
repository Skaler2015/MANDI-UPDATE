<?php
declare(strict_types=1);

namespace MandiUpdate\Core;

/**
 * File-backed fixed-window rate limiter.
 *
 * Used for admin login attempts and for the web cron endpoint. No APCu/Redis
 * dependency, because shared hosting usually offers neither.
 */
final class RateLimiter
{
    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = rtrim($directory ?? (string) Config::get('app.paths.cache', sys_get_temp_dir()), '/') . '/ratelimit';
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0750, true);
        }
    }

    /** Records a hit and reports whether the key is now over the limit. */
    public function hit(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $state = $this->state($key, $windowSeconds);
        $state['count']++;
        $this->write($key, $state);

        return $state['count'] <= $maxAttempts;
    }

    public function tooManyAttempts(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        return $this->state($key, $windowSeconds)['count'] >= $maxAttempts;
    }

    public function remaining(string $key, int $maxAttempts, int $windowSeconds): int
    {
        return max(0, $maxAttempts - $this->state($key, $windowSeconds)['count']);
    }

    public function availableIn(string $key, int $windowSeconds): int
    {
        $state = $this->state($key, $windowSeconds);
        return max(0, ($state['started_at'] + $windowSeconds) - time());
    }

    public function clear(string $key): void
    {
        @unlink($this->path($key));
    }

    /** @return array{count:int,started_at:int} */
    private function state(string $key, int $windowSeconds): array
    {
        $file = $this->path($key);
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)
                && isset($decoded['count'], $decoded['started_at'])
                && (time() - (int) $decoded['started_at']) < $windowSeconds
            ) {
                return ['count' => (int) $decoded['count'], 'started_at' => (int) $decoded['started_at']];
            }
        }

        return ['count' => 0, 'started_at' => time()];
    }

    /** @param array{count:int,started_at:int} $state */
    private function write(string $key, array $state): void
    {
        @file_put_contents($this->path($key), json_encode($state), LOCK_EX);
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . sha1($key) . '.json';
    }
}
