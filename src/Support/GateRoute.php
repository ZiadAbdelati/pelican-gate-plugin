<?php

namespace ZiadAbdelati\GateSync\Support;

class GateRoute
{
    /**
     * Build a single Gate Lite route from a server's subdomain + primary
     * allocation. Returns null when the route should be skipped (blank
     * subdomain/suffix, missing allocation, or wildcard bind IP).
     *
     * @return array{host: string, backend: string}|null
     */
    public static function build(string $name, string $suffix, ?string $ip, ?int $port): ?array
    {
        $name = trim($name);
        $suffix = ltrim(trim($suffix), '.');
        $ip = $ip !== null ? trim($ip) : null;

        if ($name === '' || $suffix === '' || $ip === null || $ip === '' || $port === null) {
            return null;
        }

        if (in_array($ip, ['0.0.0.0', '::'], true)) {
            return null;
        }

        $hostIp = str_contains($ip, ':') && !str_starts_with($ip, '[')
            ? '[' . $ip . ']'
            : $ip;

        return [
            'host' => $name . '.' . $suffix,
            'backend' => $hostIp . ':' . $port,
        ];
    }
}
