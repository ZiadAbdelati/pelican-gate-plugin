<?php

namespace ZiadAbdelati\GateSync\Providers;

use App\Filament\Admin\Resources\Servers\ServerResource;
use App\Models\Allocation;
use App\Models\Server;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;
use ZiadAbdelati\GateSync\Filament\Admin\Resources\Servers\RelationManagers\GateSubdomainRelationManager;
use ZiadAbdelati\GateSync\Models\GateSubdomain;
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

        // Re-sync when an allocation tied to a server is saved (e.g. its IP/port
        // changes, or it is (un)assigned to a server).
        Allocation::saved(function (Allocation $allocation) {
            if ($allocation->server_id !== null) {
                $this->resyncForServer($allocation->server_id);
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
    }

    private function resyncForServer(int $serverId): void
    {
        // Memoized: the table either exists for the whole worker lifetime or it
        // doesn't. Avoids a SHOW TABLES query on every server/allocation save.
        static $tableExists = null;
        $tableExists ??= Schema::hasTable('gate_subdomains');

        if (!$tableExists) {
            return;
        }

        if (!GateSubdomain::where('server_id', $serverId)->exists()) {
            return;
        }

        try {
            app(GateSyncService::class)->syncAll();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
