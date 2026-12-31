<?php

namespace ZiadAbdelati\GateSync\Support;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;

class GateConfigWriter
{
    /** @var array<string, true> */
    private static array $heldLocks = [];

    /**
     * Execute $callback under an exclusive process lock keyed by $path.
     * Re-entrant within the same process so syncAll() and write() can both
     * acquire the lock without deadlocking.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public function withLock(string $path, callable $callback): mixed
    {
        $path = trim($path);

        if ($path === '') {
            return $callback();
        }

        $key = sha1($path);

        if (isset(self::$heldLocks[$key])) {
            return $callback();
        }

        $lockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'gate-sync-' . $key . '.lock';

        $handle = @fopen($lockPath, 'c');

        if ($handle === false) {
            return $callback();
        }

        try {
            @flock($handle, LOCK_EX);
            self::$heldLocks[$key] = true;

            return $callback();
        } finally {
            unset(self::$heldLocks[$key]);
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /**
     * Splice the given routes into the Gate config at $path, preserving every
     * other key. Writes atomically (unique temp file + rename) under a lock.
     *
     * @param  list<array{host: string, backend: string}>  $routes
     */
    public function write(string $path, array $routes): void
    {
        $path = trim($path);

        if ($path === '') {
            throw new RuntimeException('Gate config path is not configured — set it in the plugin settings.');
        }

        $dir = dirname($path);

        if (!is_dir($dir)) {
            throw new RuntimeException("Gate config directory does not exist: $dir");
        }

        $this->withLock($path, function () use ($path, $routes): void {
            $config = $this->read($path);

            if (!is_array($config['config'] ?? null)) {
                $config['config'] = [];
            }

            if (!is_array($config['config']['lite'] ?? null)) {
                $config['config']['lite'] = [];
            }

            $config['config']['lite']['enabled'] = true;
            $config['config']['lite']['routes'] = array_values($routes);

            $yaml = Yaml::dump($config, 6, 2);

            $tmp = $path . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';

            if (@file_put_contents($tmp, $yaml) === false) {
                throw new RuntimeException("Failed to write Gate config temp file: $tmp");
            }

            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new RuntimeException("Failed to replace Gate config: $path");
            }
        });
    }

    /** @return array<string, mixed> */
    private function read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }

        $parsed = Yaml::parseFile($path);

        return is_array($parsed) ? $parsed : [];
    }
}
