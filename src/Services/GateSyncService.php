<?php

namespace ZiadAbdelati\GateSync\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use ZiadAbdelati\GateSync\Support\GateConfigWriter;
use ZiadAbdelati\GateSync\Support\GateRoute;

class GateSyncService
{
    public function __construct(
        private GateConfigWriter $writer,
        private ?AllocationDisplayService $allocationDisplay = null,
    ) {}

    /**
     * Regenerate the entire Gate Lite routes block from all stored subdomains
     * and write it to config.yml. Idempotent — safe to call from any trigger.
     *
     * Reads the primary allocation straight from the query builder
     * (gate_subdomains -> servers -> allocations via servers.allocation_id).
     * Going through the Eloquent `server.allocation` relationship returns a
     * null allocation for any server that is NOT the current Filament tenant,
     * which silently dropped every other server's route. The query builder is
     * immune to model global scopes and the panel's tenant context.
     *
     * @return array{path: string, subdomains: int, routes: int} a summary of
     *         what was written, for notifications and logging.
     */
    public function syncAll(): array
    {
        $suffix = (string) config('gate-sync.domain_suffix');
        $path = trim((string) config('gate-sync.config_path'));

        return $this->writer->withLock($path, function () use ($suffix, $path): array {
            $rows = DB::table('gate_subdomains')
                ->join('servers', 'servers.id', '=', 'gate_subdomains.server_id')
                ->leftJoin('allocations', 'allocations.id', '=', 'servers.allocation_id')
                ->orderBy('gate_subdomains.id')
                ->get(['gate_subdomains.name', 'allocations.ip', 'allocations.port']);

            $routes = [];

            foreach ($rows as $row) {
                $route = GateRoute::build(
                    (string) $row->name,
                    $suffix,
                    $row->ip,
                    $row->port !== null ? (int) $row->port : null,
                );

                if ($route !== null) {
                    $routes[] = $route;

                    continue;
                }

                Log::warning('[gate-sync] skipped subdomain — no usable route', [
                    'name' => $row->name,
                    'ip' => $row->ip,
                    'port' => $row->port,
                ]);
            }

            $this->writer->write($path, $routes);

            try {
                ($this->allocationDisplay ?? app(AllocationDisplayService::class))->syncAll($suffix);
            } catch (Throwable $e) {
                Log::error('[gate-sync] failed to sync allocation display addresses: ' . $e->getMessage());
                report($e);
            }

            $summary = [
                'path' => $path,
                'subdomains' => $rows->count(),
                'routes' => count($routes),
            ];

            Log::info('[gate-sync] wrote Gate config', $summary + ['hosts' => array_column($routes, 'host')]);

            return $summary;
        });
    }
}
