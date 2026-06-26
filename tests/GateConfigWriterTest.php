<?php

namespace ZiadAbdelati\GateSync\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use ZiadAbdelati\GateSync\Support\GateConfigWriter;

class GateConfigWriterTest extends TestCase
{
    private string $dir;
    private string $path;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gate-sync-test-' . uniqid();
        mkdir($this->dir);
        $this->path = $this->dir . '/config.yml';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @unlink($this->path . '.tmp');
        @rmdir($this->dir);
    }

    public function test_writes_routes_into_new_file(): void
    {
        (new GateConfigWriter())->write($this->path, [
            ['host' => 'survival.mc.example.com', 'backend' => '10.0.0.10:25568'],
        ]);

        $config = Yaml::parseFile($this->path);

        $this->assertTrue($config['config']['lite']['enabled']);
        $this->assertSame([
            ['host' => 'survival.mc.example.com', 'backend' => '10.0.0.10:25568'],
        ], $config['config']['lite']['routes']);
    }

    public function test_preserves_other_config_keys(): void
    {
        file_put_contents($this->path, Yaml::dump([
            'config' => [
                'bind' => '0.0.0.0:25565',
                'onlineMode' => true,
                'lite' => ['enabled' => true, 'routes' => [
                    ['host' => 'old.mc.example.com', 'backend' => '10.0.0.1:25565'],
                ]],
                'api' => ['bind' => 'localhost:8080', 'enabled' => true],
            ],
        ], 6, 2));

        (new GateConfigWriter())->write($this->path, [
            ['host' => 'survival.mc.example.com', 'backend' => '10.0.0.10:25568'],
        ]);

        $config = Yaml::parseFile($this->path);

        // Untouched keys preserved
        $this->assertSame('0.0.0.0:25565', $config['config']['bind']);
        $this->assertTrue($config['config']['onlineMode']);
        $this->assertSame('localhost:8080', $config['config']['api']['bind']);

        // Routes replaced, not appended
        $this->assertSame([
            ['host' => 'survival.mc.example.com', 'backend' => '10.0.0.10:25568'],
        ], $config['config']['lite']['routes']);
    }

    public function test_writes_empty_routes_list(): void
    {
        (new GateConfigWriter())->write($this->path, []);

        $config = Yaml::parseFile($this->path);
        $this->assertSame([], $config['config']['lite']['routes']);
    }

    public function test_throws_when_directory_missing(): void
    {
        $this->expectException(RuntimeException::class);
        (new GateConfigWriter())->write('/no/such/dir/config.yml', []);
    }

    public function test_throws_when_path_empty(): void
    {
        $this->expectException(RuntimeException::class);
        (new GateConfigWriter())->write('', []);
    }

    public function test_leaves_no_tmp_file_behind(): void
    {
        (new GateConfigWriter())->write($this->path, []);
        $this->assertFileDoesNotExist($this->path . '.tmp');
    }
}
