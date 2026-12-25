<?php

namespace Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * TRUSTED_PROXIES di file .env benar-benar dipakai saat request web (temuan QC UM-2).
 *
 * Sengaja TIDAK memakai Tests\TestCase: di sana aplikasi dimuat lewat kernel konsol dulu, urutannya terbalik dari
 * public/index.php sehingga bug "env dibaca sebelum .env dimuat" tidak kelihatan. File .env-nya sementara, bukan milik proyek.
 */
class TrustedProxiesEnvTest extends TestCase
{
    private string $envDir;

    protected function setUp(): void
    {
        $this->envDir = sys_get_temp_dir().'/proxy-env-'.getmypid();
        @mkdir($this->envDir);
        file_put_contents($this->envDir.'/.env', implode("\n", [
            'APP_NAME=Tosellba',
            'APP_KEY=base64:'.base64_encode(str_repeat('k', 32)),
            'APP_URL=https://tosellba.test',
            'TRUSTED_PROXIES=10.1.2.3',
            'DB_CONNECTION=sqlite',
            'DB_DATABASE=:memory:',
            'CACHE_STORE=array',
            'SESSION_DRIVER=array',
            '',
        ]));
        TrustProxies::flushState();
    }

    protected function tearDown(): void
    {
        @unlink($this->envDir.'/.env');
        @rmdir($this->envDir);
        TrustProxies::flushState();
        restore_error_handler();
        restore_exception_handler();
    }

    /** Proses terpisah: isi .env sementara tidak boleh terbawa ke tes lain. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_trusted_proxies_di_file_env_dipakai_saat_request_web(): void
    {
        $this->assertFalse(getenv('TRUSTED_PROXIES'), 'Prasyarat: TRUSTED_PROXIES bukan variabel lingkungan proses');

        $root = dirname(__DIR__, 2);
        /** @var \Illuminate\Foundation\Application $app */
        $app = require $root.'/bootstrap/app.php';
        $app->useEnvironmentPath($this->envDir);

        // Sama seperti Application::handleRequest(): kernel HTTP dibuat dulu, baru .env, config, dan provider dimuat
        $kernel = $app->make(HttpKernel::class);
        $kernel->bootstrap();

        $request = Request::create('https://tosellba.test/masuk', 'GET', server: [
            'REMOTE_ADDR'          => '10.1.2.3',       // IP proxy / load balancer
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',    // IP asli pengunjung
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        $ip = (new TrustProxies)->handle($request, fn (Request $r) => $r->ip());

        $this->assertSame('10.1.2.3', env('TRUSTED_PROXIES'), 'File .env sementara termuat setelah bootstrap');
        $this->assertSame('203.0.113.9', $ip, 'TRUSTED_PROXIES di .env tidak berpengaruh: aplikasi membaca IP proxy, bukan IP pengunjung');
    }
}
