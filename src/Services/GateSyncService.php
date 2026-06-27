<?php

namespace ZiadAbdelati\GateSync\Services;

use Illuminate\Support\Facades\Log;
use ZiadAbdelati\GateSync\Models\GateSubdomain;
use ZiadAbdelati\GateSync\Support\GateConfigWriter;
use ZiadAbdelati\GateSync\Support\GateRoute;

class GateSyncService
{
    public function __construct(private GateConfigWriter $writer) {}

    /**
     * Regenerate the entire Gate Lite routes block from all stored subdomains
     * and write it to config.yml. Idempotent — safe to call from any trigger.
     *
     * @return array{path: string, subdomains: int, routes: int} a summary of
     *         what was written, for notifications and logging.
     */
    public function syncAll(): array
    {
        $suffix = (string) config('gate-sync.domain_suffix');
        $path = (string) config('gate-sync.config_path');

        $routes = [];

        // withoutGlobalScopes is defensive: this sync must always see EVERY
        // server's subdomain (and load each server's allocation) regardless of
        // the panel/tenant context the trigger fired in.
        $subdomains = GateSubdomain::query()
            ->withoutGlobalScopes()
            ->with(['server' => fn ($query) => $query->withoutGlobalScopes()->with('allocation')])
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

                continue;
            }

            Log::warning('[gate-sync] skipped subdomain — no usable route', [
                'id' => $subdomain->id,
                'server_id' => $subdomain->server_id,
                'name' => $subdomain->name,
                'server_loaded' => $subdomain->server !== null,
                'ip' => $allocation?->ip,
                'port' => $allocation?->port,
            ]);
        }

        $this->writer->write($path, $routes);

        $summary = [
            'path' => $path,
            'subdomains' => $subdomains->count(),
            'routes' => count($routes),
        ];

        Log::info('[gate-sync] wrote Gate config', $summary + ['hosts' => array_column($routes, 'host')]);

        return $summary;
    }
}
