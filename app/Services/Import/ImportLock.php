<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Import;

use MandiUpdate\Core\Config;

/**
 * Advisory file lock that stops two importer runs overlapping.
 *
 * Cron on shared hosting is not exactly punctual: a slow run can still be
 * fetching when the next one fires, and two concurrent runs would race on the
 * same `record_hash` rows and double the load on the government endpoint.
 *
 * `flock` is released automatically if the process dies, so a crashed run does
 * not leave the importer permanently locked out.
 */
final class ImportLock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly string $path = '')
    {
    }

    public function acquire(): bool
    {
        $path = $this->path !== ''
            ? $this->path
            : rtrim((string) Config::get('app.paths.cache', sys_get_temp_dir()), '/') . '/import.lock';

        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return false;
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }

        ftruncate($handle, 0);
        fwrite($handle, sprintf("pid=%d started=%s\n", getmypid(), date('c')));
        fflush($handle);

        $this->handle = $handle;
        return true;
    }

    public function release(): void
    {
        if ($this->handle !== null) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
