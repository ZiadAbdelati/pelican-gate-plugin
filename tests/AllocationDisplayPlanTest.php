<?php

namespace ZiadAbdelati\GateSync\Tests;

use PHPUnit\Framework\TestCase;
use ZiadAbdelati\GateSync\Support\AllocationDisplayPlan;

class AllocationDisplayPlanTest extends TestCase
{
    public function test_snapshots_and_applies_on_first_sync(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: null,
            originalIpAlias: null,
            originalShowPort: null,
            currentAllocationId: 42,
            currentIpAlias: 'mc.example.com',
            currentShowPort: true,
            desiredHost: 'loml.mc.example.com',
        );

        $this->assertNull($plan['restore']);
        $this->assertSame([
            'synced_allocation_id' => 42,
            'original_ip_alias' => 'mc.example.com',
            'original_show_port' => true,
        ], $plan['subdomain_update']);
        $this->assertSame([
            'allocation_id' => 42,
            'ip_alias' => 'loml.mc.example.com',
            'show_port' => false,
        ], $plan['apply']);
    }

    public function test_is_noop_when_already_synced(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: 42,
            originalIpAlias: 'mc.example.com',
            originalShowPort: true,
            currentAllocationId: 42,
            currentIpAlias: 'loml.mc.example.com',
            currentShowPort: false,
            desiredHost: 'loml.mc.example.com',
        );

        $this->assertNull($plan['restore']);
        $this->assertNull($plan['subdomain_update']);
        $this->assertNull($plan['apply']);
    }

    public function test_preserves_original_snapshot_when_subdomain_is_renamed(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: 42,
            originalIpAlias: 'mc.example.com',
            originalShowPort: true,
            currentAllocationId: 42,
            currentIpAlias: 'loml.mc.example.com',
            currentShowPort: false,
            desiredHost: 'survival.mc.example.com',
        );

        $this->assertNull($plan['restore']);
        $this->assertNull($plan['subdomain_update']);
        $this->assertSame([
            'allocation_id' => 42,
            'ip_alias' => 'survival.mc.example.com',
            'show_port' => false,
        ], $plan['apply']);
    }

    public function test_restores_old_allocation_and_snapshots_new_one_when_primary_switches(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: 42,
            originalIpAlias: 'mc.example.com',
            originalShowPort: true,
            currentAllocationId: 99,
            currentIpAlias: 'node2.example.com',
            currentShowPort: true,
            desiredHost: 'loml.mc.example.com',
        );

        $this->assertSame([
            'allocation_id' => 42,
            'ip_alias' => 'mc.example.com',
            'show_port' => true,
        ], $plan['restore']);
        $this->assertSame([
            'synced_allocation_id' => 99,
            'original_ip_alias' => 'node2.example.com',
            'original_show_port' => true,
        ], $plan['subdomain_update']);
        $this->assertSame([
            'allocation_id' => 99,
            'ip_alias' => 'loml.mc.example.com',
            'show_port' => false,
        ], $plan['apply']);
    }

    public function test_restores_and_clears_tracking_when_route_becomes_inactive(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: 42,
            originalIpAlias: 'mc.example.com',
            originalShowPort: true,
            currentAllocationId: 42,
            currentIpAlias: 'loml.mc.example.com',
            currentShowPort: false,
            desiredHost: null,
        );

        $this->assertSame([
            'allocation_id' => 42,
            'ip_alias' => 'mc.example.com',
            'show_port' => true,
        ], $plan['restore']);
        $this->assertSame([
            'synced_allocation_id' => null,
            'original_ip_alias' => null,
            'original_show_port' => null,
        ], $plan['subdomain_update']);
        $this->assertNull($plan['apply']);
    }

    public function test_preserves_null_original_ip_alias_on_restore(): void
    {
        $plan = AllocationDisplayPlan::plan(
            syncedAllocationId: 42,
            originalIpAlias: null,
            originalShowPort: false,
            currentAllocationId: 42,
            currentIpAlias: 'loml.mc.example.com',
            currentShowPort: false,
            desiredHost: null,
        );

        $this->assertSame([
            'allocation_id' => 42,
            'ip_alias' => null,
            'show_port' => false,
        ], $plan['restore']);
    }
}
