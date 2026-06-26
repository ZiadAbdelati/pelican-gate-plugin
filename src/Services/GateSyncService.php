<?php

namespace ZiadAbdelati\GateSync\Services;

use ZiadAbdelati\GateSync\Models\GateSubdomain;
use ZiadAbdelati\GateSync\Support\GateConfigWriter;
use ZiadAbdelati\GateSync\Support\GateRoute;

class GateSyncService
{
    public function __construct(private GateConfigWriter $writer) {}

    /**
     * Regenerate the entire Gate Lite routes block from all stored subdomains
     * and write it to config.yml. Idempotent — safe to call from any trigger.
     */
    public function syncAll(): void
    {
        $suffix = (string) config('gatesync.domain_suffix');
        $path = (string) config('gatesync.config_path');

        $routes = [];

        $subdomains = GateSubdomain::query()
            ->with('server.allocation')
            ->get();

        foreach ($subdomains as $subdomain) {
            $allocation = $subdomain->server?->allocation;

            $route = GateRoute::build(
                $subdomain->name,
                $suffix,
                $allocation?->ip,
                $allocation?->port !== null ? (int) $allocation->port : null,
            );

            if ($route !== null) {
                $routes[] = $route;
            }
        }

        $this->writer->write($path, $routes);
    }
}
