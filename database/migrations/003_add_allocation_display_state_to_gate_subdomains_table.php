<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use ZiadAbdelati\GateSync\Services\AllocationDisplayService;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_subdomains', function (Blueprint $table) {
            $table->unsignedInteger('synced_allocation_id')->nullable()->after('name');
            $table->text('original_ip_alias')->nullable()->after('synced_allocation_id');
            $table->boolean('original_show_port')->nullable()->after('original_ip_alias');
        });

        // Backfill existing subdomains so their primary allocations immediately
        // show the Gate subdomain in the Console and Server List.
        try {
            $suffix = (string) (config('gate-sync.domain_suffix') ?: env('GATESYNC_DOMAIN_SUFFIX', ''));
            if (trim($suffix) !== '') {
                app(AllocationDisplayService::class)->syncAll($suffix);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function down(): void
    {
        // Restore every managed allocation before removing the tracking columns
        // so uninstalling the plugin leaves original aliases and port visibility intact.
        try {
            app(AllocationDisplayService::class)->restoreAll();
        } catch (Throwable $e) {
            report($e);
        }

        Schema::table('gate_subdomains', function (Blueprint $table) {
            $table->dropColumn([
                'synced_allocation_id',
                'original_ip_alias',
                'original_show_port',
            ]);
        });
    }
};
