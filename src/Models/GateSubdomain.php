<?php

namespace ZiadAbdelati\GateSync\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use ZiadAbdelati\GateSync\Services\GateSyncService;

/**
 * @property int $id
 * @property int $server_id
 * @property string $name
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
        static::saved(fn () => DB::afterCommit(fn () => self::sync()));
        static::deleted(fn () => DB::afterCommit(fn () => self::sync()));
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
