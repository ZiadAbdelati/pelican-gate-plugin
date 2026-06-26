<?php

namespace ZiadAbdelati\GateSync\Tests;

use PHPUnit\Framework\TestCase;
use ZiadAbdelati\GateSync\Support\GateRoute;

class GateRouteTest extends TestCase
{
    public function test_builds_host_and_backend(): void
    {
        $route = GateRoute::build('survival', '.mc.example.com', '10.0.0.10', 25568);

        $this->assertSame([
            'host' => 'survival.mc.example.com',
            'backend' => '10.0.0.10:25568',
        ], $route);
    }

    public function test_returns_null_for_blank_subdomain(): void
    {
        $this->assertNull(GateRoute::build('   ', '.mc.example.com', '10.0.0.10', 25568));
    }

    public function test_returns_null_when_allocation_missing(): void
    {
        $this->assertNull(GateRoute::build('survival', '.mc.example.com', null, null));
    }

    public function test_returns_null_for_wildcard_ip(): void
    {
        $this->assertNull(GateRoute::build('survival', '.mc.example.com', '0.0.0.0', 25565));
        $this->assertNull(GateRoute::build('survival', '.mc.example.com', '::', 25565));
    }

    public function test_trims_subdomain(): void
    {
        $route = GateRoute::build('  lobby ', '.mc.example.com', '10.0.0.11', 25571);
        $this->assertSame('lobby.mc.example.com', $route['host']);
    }
}
