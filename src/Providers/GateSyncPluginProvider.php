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

        // Re-sync when a server's allocation changes IP/port.
        Allocation::saved(function (Allocation $allocation) {
            // Memoized: the table either exists for the whole worker lifetime
            // or it doesn't. Avoids a SHOW TABLES query on every allocation save.
            static $tableExists = null;
            $tableExists ??= Schema::hasTable('gate_subdomains');

            if (!$tableExists) {
                return;
            }

            if ($allocation->server_id === null) {
                return;
            }

            if (!GateSubdomain::where('server_id', $allocation->server_id)->exists()) {
                return;
            }

            try {
                app(GateSyncService::class)->syncAll();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
