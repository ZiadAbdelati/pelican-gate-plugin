<?php

namespace ZiadAbdelati\GateSync\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use WeakMap;
use ZiadAbdelati\GateSync\Services\AllocationDisplayService;
use ZiadAbdelati\GateSync\Services\GateSyncService;

/**
 * @property int $id
 * @property int $server_id
 * @property string $name
 * @property int|null $synced_allocation_id
 * @property string|null $original_ip_alias
 * @property bool|null $original_show_port
 * @property Server $server
 * @property-read string $fqdn
 */
class GateSubdomain extends Model
{
    protected $fillable = [
        'server_id',
        'name',
    ];

    protected static function booted(): void
    {
        /** @var WeakMap<GateSubdomain, array{allocation_id: ?int, ip_alias: ?string, show_port: ?bool}> $deletingSnapshots */
        $deletingSnapshots = new WeakMap();

        static::saved(fn () => DB::afterCommit(fn () => self::sync()));

        static::deleting(function (GateSubdomain $subdomain) use ($deletingSnapshots) {
            try {
                $deletingSnapshots[$subdomain] = app(AllocationDisplayService::class)->snapshotForSubdomain($subdomain->id);
            } catch (Throwable $e) {
                Log::error('[gate-sync] failed to snapshot allocation display state: ' . $e->getMessage());
                report($e);
            }
        });

        static::deleted(function (GateSubdomain $subdomain) use ($deletingSnapshots) {
            $snapshot = $deletingSnapshots[$subdomain] ?? null;
            unset($deletingSnapshots[$subdomain]);

            DB::afterCommit(function () use ($snapshot) {
                if ($snapshot !== null && $snapshot['allocation_id'] !== null) {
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

                self::sync();
            });
        });
    }

    /**
     * Regenerate the Gate config. Failures (e.g. an unwritable path or a
     * malformed config.yml) are reported, never thrown — a bad sync must not
     * turn a subdomain save, server delete, or allocation change into a 500.
     */
    private static function sync(): void
    {
        try {
            app(GateSyncService::class)->syncAll();
        } catch (Throwable $e) {
            Log::error('[gate-sync] sync failed: ' . $e->getMessage());
            report($e);
        }
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function getFqdnAttribute(): string
    {
        $suffix = ltrim(trim((string) config('gate-sync.domain_suffix')), '.');

        return $suffix !== '' ? $this->name . '.' . $suffix : $this->name;
    }
}
