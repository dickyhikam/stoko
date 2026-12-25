<?php
// Apakah TRUSTED_PROXIES dari file .env benar-benar sampai ke middleware TrustProxies?
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
if (! empty($argv[2])) { $app->useEnvironmentPath($argv[2]); }
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
$p = new ReflectionProperty(\Illuminate\Http\Middleware\TrustProxies::class, 'alwaysTrustProxies');
echo "env('TRUSTED_PROXIES') setelah bootstrap = "; var_dump(env('TRUSTED_PROXIES'));
echo "TrustProxies yang terpasang = "; var_dump($p->getValue());
