<?php

namespace ZiadAbdelati\GateSync\Providers;

use App\Filament\Admin\Resources\Servers\ServerResource;
use App\Models\Allocation;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;
use WeakMap;
use ZiadAbdelati\GateSync\Filament\Admin\Resources\Servers\RelationManagers\GateSubdomainRelationManager;
use ZiadAbdelati\GateSync\Models\GateSubdomain;
use ZiadAbdelati\GateSync\Services\AllocationDisplayService;
use ZiadAbdelati\GateSync\Services\GateSyncService;

class GateSyncPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        ServerResource::registerCustomRelations(GateSubdomainRelationManager::class);
    }

    public function boot(): void
    {
        // hasMany + unique(server_id) => effectively one subdomain per server.
        Server::resolveRelationUsing(
            'gateSubdomains',
            fn (Server $server) => $server->hasMany(GateSubdomain::class, 'server_id', 'id'),
        );

        // Re-sync when a server's primary allocation has its IP or port changed.
        // Secondary allocations and non-routing fields (e.g. notes, ip_alias)
        // don't affect Gate routes and are skipped.
        Allocation::saved(function (Allocation $allocation) {
            if ($allocation->server_id === null || !$allocation->wasChanged(['ip', 'port'])) {
                return;
            }

            if (
                $this->hasSubdomain($allocation->server_id)
                && DB::table('servers')->where('id', $allocation->server_id)->where('allocation_id', $allocation->id)->exists()
            ) {
                DB::afterCommit(fn () => $this->sync());
            }
        });

        // Re-sync when a server's PRIMARY allocation changes. Switching the
        // primary writes servers.allocation_id (a Server update), NOT an
        // Allocation save, so it would otherwise be missed.
        Server::saved(function (Server $server) {
            if ($server->wasChanged('allocation_id')) {
                $this->resyncForServer($server->id);
            }
        });

        // Re-sync when a server with a subdomain is deleted. Because
        // gate_subdomains.server_id uses ON DELETE CASCADE, the database
        // removes the row directly without firing GateSubdomain::deleted.
        // We snapshot the row in `deleting` (while it still exists), then
        // restore its original allocation display fields and resync Gate in
        // `deleted` via afterCommit (once the delete is committed).
        /** @var WeakMap<Server, array{allocation_id: ?int, ip_alias: ?string, show_port: ?bool}> $deletingWithSubdomain */
        $deletingWithSubdomain = new WeakMap();

        Server::deleting(function (Server $server) use ($deletingWithSubdomain) {
            if (!$this->hasSubdomain($server->id)) {
                return;
            }

            try {
                $deletingWithSubdomain[$server] = app(AllocationDisplayService::class)->snapshotForServer($server->id);
            } catch (Throwable $e) {
                $deletingWithSubdomain[$server] = ['allocation_id' => null, 'ip_alias' => null, 'show_port' => null];
                Log::error('[gate-sync] failed to snapshot allocation display state: ' . $e->getMessage());
                report($e);
            }
        });

        Server::deleted(function (Server $server) use ($deletingWithSubdomain) {
            if (!isset($deletingWithSubdomain[$server])) {
                return;
            }

            $snapshot = $deletingWithSubdomain[$server];
            unset($deletingWithSubdomain[$server]);

            DB::afterCommit(function () use ($snapshot) {
                if ($snapshot['allocation_id'] !== null) {
                    try {
                        app(AllocationDisplayService::class)->restoreAllocation(
                            $snapshot['allocation_id'],
                            $snapshot['ip_alias'],
                            $snapshot['show_port'],
                        );
                    } catch (Throwable $e) {
                        Log::error('[gate-sync] failed to restore allocation display address: ' . $e->getMessage());
                        report($e);
                    }
                }

                $this->sync();
            });
        });
    }

    private function resyncForServer(int $serverId): void
    {
        if (!$this->hasSubdomain($serverId)) {
            return;
        }

        DB::afterCommit(fn () => $this->sync());
    }

    private function hasSubdomain(int $serverId): bool
    {
        if (!$this->tableExists()) {
            return false;
        }

        return GateSubdomain::where('server_id', $serverId)->exists();
    }

    private function tableExists(): bool
    {
        // Memoized once true: avoids a SHOW TABLES query on every save/delete.
        static $tableExists = false;

        return $tableExists ?: ($tableExists = Schema::hasTable('gate_subdomains'));
    }

    private function sync(): void
    {
        try {
            app(GateSyncService::class)->syncAll();
        } catch (Throwable $e) {
            Log::error('[gate-sync] sync failed: ' . $e->getMessage());
            report($e);
        }
    }
}
