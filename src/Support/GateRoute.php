<?php

namespace ZiadAbdelati\GateSync\Support;

class GateRoute
{
    /**
     * Build a single Gate Lite route from a server's subdomain + primary
     * allocation. Returns null when the route should be skipped (blank
     * subdomain, missing allocation, or wildcard bind IP).
     *
     * @return array{host: string, backend: string}|null
     */
    public static function build(string $name, string $suffix, ?string $ip, ?int $port): ?array
    {
        $name = trim($name);

        if ($name === '' || $ip === null || $port === null) {
            return null;
        }

        if (in_array($ip, ['0.0.0.0', '::'], true)) {
            return null;
        }

        return [
            'host' => $name . $suffix,
            'backend' => $ip . ':' . $port,
        ];
    }
}
