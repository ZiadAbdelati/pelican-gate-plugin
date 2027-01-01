<?php

namespace ZiadAbdelati\GateSync\Tests;

use PHPUnit\Framework\TestCase;
use ZiadAbdelati\GateSync\Support\EggTagMatcher;

class EggTagMatcherTest extends TestCase
{
    public function test_defaults_to_minecraft_and_gate_tags_when_null(): void
    {
        $this->assertSame(['minecraft', 'gate'], EggTagMatcher::parseAllowedTags(null));
        $this->assertTrue(EggTagMatcher::matches(['minecraft'], null));
        $this->assertTrue(EggTagMatcher::matches(['gate'], null));
        $this->assertFalse(EggTagMatcher::matches(['palworld'], null));
        $this->assertFalse(EggTagMatcher::matches([], null));
        $this->assertFalse(EggTagMatcher::matches(null, null));
    }

    public function test_matches_tags_case_insensitively_and_trims_whitespace(): void
    {
        $this->assertTrue(EggTagMatcher::matches([' Minecraft '], 'minecraft,gate'));
        $this->assertTrue(EggTagMatcher::matches(['GATE'], 'minecraft, gate'));
        $this->assertTrue(EggTagMatcher::matches(['survival', 'Proxy'], ['proxy']));
    }

    public function test_empty_filter_allows_all_servers(): void
    {
        $this->assertSame([], EggTagMatcher::parseAllowedTags(''));
        $this->assertSame([], EggTagMatcher::parseAllowedTags('  ,  '));
        $this->assertSame([], EggTagMatcher::parseAllowedTags([]));
        $this->assertSame([], EggTagMatcher::parseAllowedTags(false));

        $this->assertTrue(EggTagMatcher::matches(['palworld'], ''));
        $this->assertTrue(EggTagMatcher::matches([], ''));
        $this->assertTrue(EggTagMatcher::matches(null, []));
    }

    public function test_supports_custom_configured_tags(): void
    {
        $this->assertTrue(EggTagMatcher::matches(['velocity', 'proxy'], 'proxy,minecraft-java'));
        $this->assertFalse(EggTagMatcher::matches(['minecraft'], 'proxy,minecraft-java'));
    }

    public function test_serializes_tags_cleanly(): void
    {
        $this->assertSame('minecraft,gate', EggTagMatcher::serializeTags([' Minecraft ', 'gate', 'MINECRAFT', '']));
        $this->assertSame('', EggTagMatcher::serializeTags([]));
        $this->assertSame('mc,proxy', EggTagMatcher::serializeTags(['mc, proxy']));
    }
}
