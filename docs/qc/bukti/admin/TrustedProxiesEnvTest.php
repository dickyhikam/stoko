<?php

namespace Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * QC panel admin: apakah TRUSTED_PROXIES dari file .env benar-benar terbaca saat request web?
 *
 * Sengaja TIDAK memakai Tests\TestCase: di PHPUnit, Tests\TestCase mem-boot aplikasi lewat kernel konsol dulu
 * (file .env sudah dimuat) baru kernel HTTP dibuat, jadi urutannya terbalik dari produksi dan bug-nya tertutup.
 * Di sini aplikasi dibuat persis seperti public/index.php: require bootstrap/app.php → make(HttpKernel) → bootstrap.
 * File .env yang dipakai adalah file sementara di folder scratch (bukan .env proyek), tanpa request, tanpa database.
 *
 * Jalankan sendiri: vendor/bin/phpunit <path file ini>
 */
class TrustedProxiesEnvTest extends TestCase
{
    private string $envDir;

    protected function setUp(): void
    {
        $this->envDir = __DIR__.'/proxy-env-'.getmypid();
        @mkdir($this->envDir);
        file_put_contents($this->envDir.'/.env', implode("\n", [
            'APP_NAME=Tosellba',
            'APP_KEY=base64:'.base64_encode(str_repeat('k', 32)),
            'APP_URL=https://tosellba.test',
            'TRUSTED_PROXIES=10.1.2.3',
            'QC_PROBE=terbaca',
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
    }

    public function test_trusted_proxies_di_file_env_tidak_dipakai_karena_dibaca_sebelum_env_dimuat(): void
    {
        $this->assertFalse(getenv('TRUSTED_PROXIES'), 'Prasyarat: TRUSTED_PROXIES bukan variabel lingkungan proses');

        $root = getcwd();
        /** @var \Illuminate\Foundation\Application $app */
        $app = require $root.'/bootstrap/app.php';
        $app->useEnvironmentPath($this->envDir);

        // Sama seperti Application::handleRequest(): kernel HTTP dibuat dulu → callback withMiddleware() jalan di sini
        $probeAtKernel = 'belum';
        $app->afterResolving(HttpKernel::class, function () use (&$probeAtKernel) {
            $probeAtKernel = env('QC_PROBE');
        });
        $kernel = $app->make(HttpKernel::class);

        // ... baru kemudian bootstrap (memuat .env, config, provider), seperti di dalam $kernel->handle()
        $kernel->bootstrap();

        $request = Request::create('https://tosellba.test/masuk', 'GET', server: [
            'REMOTE_ADDR'          => '10.1.2.3',       // IP proxy / load balancer
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',    // IP asli pengunjung
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        $ip = (new TrustProxies)->handle($request, fn (Request $r) => $r->ip());

        fwrite(STDERR, "\n[env saat kernel HTTP dibuat] QC_PROBE = ".var_export($probeAtKernel, true)
            ."\n[env setelah bootstrap]       QC_PROBE = ".var_export(env('QC_PROBE'), true).', TRUSTED_PROXIES = '.var_export(env('TRUSTED_PROXIES'), true)
            ."\n[IP yang dibaca aplikasi]     ".$ip." (proxy = 10.1.2.3, pengunjung asli = 203.0.113.9)\n");

        $this->assertSame('10.1.2.3', env('TRUSTED_PROXIES'), 'File .env sementara termuat setelah bootstrap');
        // Yang BENAR: IP pengunjung asli. Tes ini gagal kalau TRUSTED_PROXIES dari .env diabaikan.
        $this->assertSame('203.0.113.9', $ip, 'TRUSTED_PROXIES di .env tidak berpengaruh: aplikasi membaca IP proxy, bukan IP pengunjung');
    }
}
