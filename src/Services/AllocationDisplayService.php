<?php

namespace ZiadAbdelati\GateSync\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZiadAbdelati\GateSync\Support\AllocationDisplayPlan;
use ZiadAbdelati\GateSync\Support\GateRoute;

class AllocationDisplayService
{
    /**
     * Synchronize `allocations.ip_alias` and `allocations.show_port` for every
     * server with a Gate subdomain so Pelican's Console and Server List display
     * the Gate FQDN without a port suffix.
     *
     * Runs in two phases (restores first, then snapshots/applies) so an
     * allocation handed off from one server to another is restored to its
     * original alias before the new server snapshots it.
     */
    public function syncAll(string $suffix): void
    {
        if (!$this->hasTrackingColumns()) {
            return;
        }

        $hasShowPort = $this->hasShowPortColumn();

        // Phase 1: restore any previously managed allocation that is no longer
        // the server's active Gate-routed primary allocation.
        foreach ($this->fetchRows($hasShowPort) as $row) {
            $desiredHost = $this->desiredHost($row, $suffix);
            $syncedId = $row->synced_allocation_id !== null ? (int) $row->synced_allocation_id : null;
            $currentId = $row->allocation_id !== null ? (int) $row->allocation_id : null;

            $plan = AllocationDisplayPlan::plan(
                $syncedId,
                $row->original_ip_alias !== null ? (string) $row->original_ip_alias : null,
                $row->original_show_port !== null ? (bool) $row->original_show_port : null,
                $currentId,
                $row->ip_alias !== null ? (string) $row->ip_alias : null,
                $hasShowPort ? ($row->show_port !== null ? (bool) $row->show_port : null) : false,
                $desiredHost,
            );

            if ($plan['restore'] !== null) {
                $this->restoreAllocation(
                    $plan['restore']['allocation_id'],
                    $plan['restore']['ip_alias'],
                    $plan['restore']['show_port'],
                );

                DB::table('gate_subdomains')
                    ->where('id', $row->id)
                    ->update([
                        'synced_allocation_id' => null,
                        'original_ip_alias' => null,
                        'original_show_port' => null,
                    ]);
            }
        }

        // Phase 2: snapshot any newly owned primary allocations and apply the
        // Gate FQDN + hide port.
        foreach ($this->fetchRows($hasShowPort) as $row) {
            $desiredHost = $this->desiredHost($row, $suffix);
            $syncedId = $row->synced_allocation_id !== null ? (int) $row->synced_allocation_id : null;
            $currentId = $row->allocation_id !== null ? (int) $row->allocation_id : null;

            $plan = AllocationDisplayPlan::plan(
                $syncedId,
                $row->original_ip_alias !== null ? (string) $row->original_ip_alias : null,
                $row->original_show_port !== null ? (bool) $row->original_show_port : null,
                $currentId,
                $row->ip_alias !== null ? (string) $row->ip_alias : null,
                $hasShowPort ? ($row->show_port !== null ? (bool) $row->show_port : null) : false,
                $desiredHost,
            );

            if ($plan['subdomain_update'] !== null) {
                DB::table('gate_subdomains')
                    ->where('id', $row->id)
                    ->update($plan['subdomain_update']);
            }

            if ($plan['apply'] !== null) {
                $update = ['ip_alias' => $plan['apply']['ip_alias']];
                if ($hasShowPort) {
                    $update['show_port'] = $plan['apply']['show_port'];
                }

                DB::table('allocations')
                    ->where('id', $plan['apply']['allocation_id'])
                    ->update($update);
            }
        }
    }

    /**
     * Read the saved allocation-restore snapshot for a single subdomain row.
     *
     * @return array{allocation_id: ?int, ip_alias: ?string, show_port: ?bool}
     */
    public function snapshotForSubdomain(int $subdomainId): array
    {
        if (!$this->hasTrackingColumns()) {
            return ['allocation_id' => null, 'ip_alias' => null, 'show_port' => null];
        }

        $row = DB::table('gate_subdomains')
            ->where('id', $subdomainId)
            ->first(['synced_allocation_id', 'original_ip_alias', 'original_show_port']);

        return $this->rowToSnapshot($row);
    }

    /**
     * Read the saved allocation-restore snapshot for a server's subdomain row.
     *
     * @return array{allocation_id: ?int, ip_alias: ?string, show_port: ?bool}
     */
    public function snapshotForServer(int $serverId): array
    {
        if (!$this->hasTrackingColumns()) {
            return ['allocation_id' => null, 'ip_alias' => null, 'show_port' => null];
        }

        $row = DB::table('gate_subdomains')
            ->where('server_id', $serverId)
            ->first(['synced_allocation_id', 'original_ip_alias', 'original_show_port']);

        return $this->rowToSnapshot($row);
    }

    /**
     * Restore a single allocation back to its pre-Gate `ip_alias` and
     * `show_port` values. Released allocations (`server_id === null`) always
     * have `show_port` reset to `true` to match Pelican's release behavior.
     */
    public function restoreAllocation(?int $allocationId, ?string $originalIpAlias, ?bool $originalShowPort): void
    {
        if ($allocationId === null) {
            return;
        }

        $allocation = DB::table('allocations')
            ->where('id', $allocationId)
            ->first(['id', 'server_id']);

        if ($allocation === null) {
            return;
        }

        $update = ['ip_alias' => $originalIpAlias];

        if ($this->hasShowPortColumn()) {
            $update['show_port'] = $allocation->server_id === null
                ? true
                : ($originalShowPort ?? true);
        }

        DB::table('allocations')
            ->where('id', $allocationId)
            ->update($update);
    }

    /**
     * Restore every managed allocation (used when rolling back migration 003
     * on plugin uninstall).
     */
    public function restoreAll(): void
    {
        if (!$this->hasTrackingColumns()) {
            return;
        }

        $rows = DB::table('gate_subdomains')
            ->whereNotNull('synced_allocation_id')
            ->get(['id', 'synced_allocation_id', 'original_ip_alias', 'original_show_port']);

        foreach ($rows as $row) {
            $this->restoreAllocation(
                (int) $row->synced_allocation_id,
                $row->original_ip_alias !== null ? (string) $row->original_ip_alias : null,
                $row->original_show_port !== null ? (bool) $row->original_show_port : null,
            );

            DB::table('gate_subdomains')
                ->where('id', $row->id)
                ->update([
                    'synced_allocation_id' => null,
                    'original_ip_alias' => null,
                    'original_show_port' => null,
                ]);
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function fetchRows(bool $hasShowPort)
    {
        $columns = [
            'gate_subdomains.id',
            'gate_subdomains.name',
            'gate_subdomains.synced_allocation_id',
            'gate_subdomains.original_ip_alias',
            'gate_subdomains.original_show_port',
            'servers.allocation_id',
            'allocations.ip',
            'allocations.port',
            'allocations.ip_alias',
        ];

        if ($hasShowPort) {
            $columns[] = 'allocations.show_port';
        }

        return DB::table('gate_subdomains')
            ->join('servers', 'servers.id', '=', 'gate_subdomains.server_id')
            ->leftJoin('allocations', 'allocations.id', '=', 'servers.allocation_id')
            ->orderBy('gate_subdomains.id')
            ->get($columns);
    }

    private function desiredHost(object $row, string $suffix): ?string
    {
        $route = GateRoute::build(
            (string) $row->name,
            $suffix,
            $row->ip !== null ? (string) $row->ip : null,
            $row->port !== null ? (int) $row->port : null,
        );

        return $route['host'] ?? null;
    }

    /**
     * @return array{allocation_id: ?int, ip_alias: ?string, show_port: ?bool}
     */
    private function rowToSnapshot(?object $row): array
    {
        if ($row === null || $row->synced_allocation_id === null) {
            return ['allocation_id' => null, 'ip_alias' => null, 'show_port' => null];
        }

        return [
            'allocation_id' => (int) $row->synced_allocation_id,
            'ip_alias' => $row->original_ip_alias !== null ? (string) $row->original_ip_alias : null,
            'show_port' => $row->original_show_port !== null ? (bool) $row->original_show_port : null,
        ];
    }

    private function hasTrackingColumns(): bool
    {
        // Memoize once true so a pre-migration check doesn't stick at false.
        static $hasColumns = false;

        if ($hasColumns) {
            return true;
        }

        if (
            Schema::hasTable('gate_subdomains')
            && Schema::hasColumns('gate_subdomains', [
                'synced_allocation_id',
                'original_ip_alias',
                'original_show_port',
            ])
        ) {
            $hasColumns = true;
        }

        return $hasColumns;
    }

    private function hasShowPortColumn(): bool
    {
        static $hasShowPort = null;

        if ($hasShowPort === null) {
            $hasShowPort = Schema::hasColumn('allocations', 'show_port');
        }

        return $hasShowPort;
    }
}
