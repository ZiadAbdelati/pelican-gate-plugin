<?php

namespace ZiadAbdelati\GateSync\Support;

class AllocationDisplayPlan
{
    /**
     * Plan the display-field (`ip_alias`, `show_port`) transitions for a single
     * Gate subdomain and its server's primary allocation.
     *
     * @return array{
     *     restore: array{allocation_id: int, ip_alias: ?string, show_port: bool}|null,
     *     apply: array{allocation_id: int, ip_alias: string, show_port: bool}|null,
     *     subdomain_update: array{synced_allocation_id: ?int, original_ip_alias: ?string, original_show_port: ?bool}|null,
     * }
     */
    public static function plan(
        ?int $syncedAllocationId,
        ?string $originalIpAlias,
        ?bool $originalShowPort,
        ?int $currentAllocationId,
        ?string $currentIpAlias,
        ?bool $currentShowPort,
        ?string $desiredHost,
    ): array {
        $restore = null;
        $apply = null;
        $subdomainUpdate = null;

        $hasActiveRoute = $desiredHost !== null && $desiredHost !== '' && $currentAllocationId !== null;

        // Restore the previously synced allocation if the route is no longer
        // active or the server switched to a different primary allocation.
        if ($syncedAllocationId !== null && (!$hasActiveRoute || $syncedAllocationId !== $currentAllocationId)) {
            $restore = [
                'allocation_id' => $syncedAllocationId,
                'ip_alias' => $originalIpAlias,
                'show_port' => $originalShowPort ?? true,
            ];
        }

        if (!$hasActiveRoute) {
            if ($syncedAllocationId !== null || $originalIpAlias !== null || $originalShowPort !== null) {
                $subdomainUpdate = [
                    'synced_allocation_id' => null,
                    'original_ip_alias' => null,
                    'original_show_port' => null,
                ];
            }

            return [
                'restore' => $restore,
                'apply' => null,
                'subdomain_update' => $subdomainUpdate,
            ];
        }

        // Taking ownership of a new allocation: snapshot its existing display
        // fields before overwriting them so they can be cleanly restored later.
        if ($syncedAllocationId !== $currentAllocationId) {
            $subdomainUpdate = [
                'synced_allocation_id' => $currentAllocationId,
                'original_ip_alias' => $currentIpAlias,
                'original_show_port' => $currentShowPort ?? true,
            ];
        }

        if ($currentIpAlias !== $desiredHost || $currentShowPort !== false) {
            $apply = [
                'allocation_id' => $currentAllocationId,
                'ip_alias' => $desiredHost,
                'show_port' => false,
            ];
        }

        return [
            'restore' => $restore,
            'apply' => $apply,
            'subdomain_update' => $subdomainUpdate,
        ];
    }
}
