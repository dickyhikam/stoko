<?php

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pantau waktu respons (replica/fixes.md #8): "pas lagi rame aplikasi tiba-tiba gk bisa dibuka".
 * Request yang lebih lambat dari batas dicatat ke storage/logs/slow-*.log, supaya lambat di jam ramai
 * ketahuan dari data, bukan dari keluhan.
 */
class SlowRequestLogTest extends TestCase
{
    use RefreshDatabase;

    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = sys_get_temp_dir().'/tosellba-slow-'.uniqid().'.log';
        config(['logging.channels.slow' => ['driver' => 'single', 'path' => $this->log, 'level' => 'info']]);
    }

    protected function tearDown(): void
    {
        @unlink($this->log);
        parent::tearDown();
    }

    public function test_request_di_atas_batas_dicatat_dengan_konteks(): void
    {
        config(['logging.slow_request_ms' => 0]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        $this->actingAs($owner)->get('/beranda')->assertOk();

        $line = (string) @file_get_contents($this->log);
        $this->assertStringContainsString('Request lambat', $line);
        $this->assertStringContainsString('"route":"dashboard"', $line);
        $this->assertStringContainsString('"tenant_id":'.$tenant->id, $line);
        $this->assertStringContainsString('"status":200', $line);
        $this->assertMatchesRegularExpression('/"ms":\d+/', $line);
    }

    public function test_request_cepat_tidak_dicatat(): void
    {
        config(['logging.slow_request_ms' => 60000]);
        [$owner] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        $this->actingAs($owner)->get('/beranda')->assertOk();

        $this->assertFileDoesNotExist($this->log);
    }
}
