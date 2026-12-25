<?php
// Probe QC (bukan bagian proyek): meniru public/index.php sampai titik kernel HTTP dibuat,
// TANPA menangani request, TANPA boot provider, TANPA menyentuh database.
// Menjawab: saat callback withMiddleware() di bootstrap/app.php jalan, apakah isi .env sudah terbaca?
// Tidak mencetak nilai apa pun dari .env, hanya true/false.

$root = $argv[1] ?? '';
if ($root === '' || ! is_file($root.'/bootstrap/app.php')) {
    fwrite(STDERR, "usage: php env_timing_probe.php <project root>\n");
    exit(2);
}

require $root.'/vendor/autoload.php';

// Cari satu kunci yang HANYA ada di .env (tidak ada di environment proses ini).
$candidate = null;
foreach (file($root.'/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(\S.*)$/', $line, $m) && getenv($m[1]) === false && ! isset($_ENV[$m[1]]) && ! isset($_SERVER[$m[1]])) {
        $candidate = $m[1];
        break;
    }
}

/** @var \Illuminate\Foundation\Application $app */
$app = require $root.'/bootstrap/app.php';

$seenInCallback = null;
// Callback ini jalan tepat setelah callback withMiddleware() milik proyek (sama-sama afterResolving kernel HTTP).
$app->afterResolving(\Illuminate\Contracts\Http\Kernel::class, function () use (&$seenInCallback, $candidate) {
    $seenInCallback = $candidate !== null && env($candidate) !== null;
});

// Persis yang dilakukan Application::handleRequest() sebelum $kernel->handle().
$app->make(\Illuminate\Contracts\Http\Kernel::class);

// Baru di dalam $kernel->handle() -> bootstrap() file .env dimuat. Jalankan HANYA langkah itu.
$configCached = is_file($app->getCachedConfigPath());
(new \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables)->bootstrap($app);
$seenAfterEnvLoaded = $candidate !== null && env($candidate) !== null;

echo json_encode([
    'ada_kunci_khusus_env'              => $candidate !== null,
    'config_cache_aktif'                => $configCached,
    'env_terbaca_saat_withMiddleware'   => $seenInCallback,
    'env_terbaca_setelah_env_dimuat'    => $seenAfterEnvLoaded,
]), "\n";
