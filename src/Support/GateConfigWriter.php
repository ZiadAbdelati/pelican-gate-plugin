<?php

namespace ZiadAbdelati\GateSync\Support;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;

class GateConfigWriter
{
    /**
     * Splice the given routes into the Gate config at $path, preserving every
     * other key. Writes atomically (temp file + rename).
     *
     * @param  list<array{host: string, backend: string}>  $routes
     */
    public function write(string $path, array $routes): void
    {
        if (trim($path) === '') {
            throw new RuntimeException('Gate config path is not configured — set it in the plugin settings.');
        }

        $dir = dirname($path);

        if (!is_dir($dir)) {
            throw new RuntimeException("Gate config directory does not exist: $dir");
        }

        $config = $this->read($path);

        $config['config'] ??= [];
        $config['config']['lite'] ??= [];
        $config['config']['lite']['enabled'] = true;
        $config['config']['lite']['routes'] = array_values($routes);

        $yaml = Yaml::dump($config, 6, 2);

        $tmp = $path . '.tmp';

        if (@file_put_contents($tmp, $yaml) === false) {
            throw new RuntimeException("Failed to write Gate config temp file: $tmp");
        }

        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Failed to replace Gate config: $path");
        }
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
