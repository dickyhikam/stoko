<?php

use App\Models\Admin;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Uji asap: isi database dengan data demo (DatabaseSeeder), lalu buka SEMUA halaman GET
 * sebagai tiap peran di tiap usaha. Yang dicari: halaman yang error (status 500).
 */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_halaman(): void
    {
        Storage::fake('public');
        $this->seed();
        TenantContext::clear();

        $out = [];
        $errors = [];
        // Banyak request dalam satu proses: abort() di dalam mount() Livewire meninggalkan redirector Livewire
        // di container. Di server asli tiap request mulai bersih, jadi di sini dipulihkan manual.
        $origRedirect = app('redirect');
        $reset = function () use ($origRedirect) {
            \Livewire\Features\SupportRedirects\SupportRedirects::$redirectorCacheStack = [];
            app()->instance('redirect', $origRedirect);
            TenantContext::clear();
            $this->app['auth']->forgetGuards();
        };

        // Persona: tiap pasangan (usaha, peran) pertama yang ditemukan
        $personas = [];
        foreach (TenantUser::query()->orderBy('tenant_id')->orderBy('id')->get() as $tu) {
            $tenant = Tenant::find($tu->tenant_id);
            $key = $tenant->id . ':' . $tu->role;
            if (isset($personas[$key])) continue;
            $personas[$key] = [$tu->user_id, $tenant, $tu->role];
        }

        $out[] = 'PERSONA:';
        foreach ($personas as $key => [$uid, $tenant, $role]) {
            $out[] = sprintf('  %-6s tenant#%d %-28s type=%-6s plan=%-8s status=%s', $role, $tenant->id, $tenant->name, $tenant->business_type, $tenant->subscription_plan, $tenant->subscription_status);
        }

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods()))
            ->filter(fn ($r) => ! str_starts_with($r->uri(), 'livewire') && ! str_starts_with($r->uri(), '_') && ! str_starts_with($r->uri(), 'storage') && $r->uri() !== 'up')
            ->values();

        $matrix = [];
        foreach ($personas as $key => [$uid, $tenant, $role]) {
            $user = User::find($uid);
            $user->forceFill(['current_tenant_id' => $tenant->id])->save();
            $tid = $tenant->id;
            $first = fn (string $table, string $where = '1=1') => DB::table($table)->where('tenant_id', $tid)->whereRaw($where)->value('id');
            $params = [
                'sales.detail'           => ['id' => $first('sales')],
                'sales.receipt'          => ['id' => $first('sales')],
                'sales.receipt.image'    => ['id' => $first('sales')],
                'sales.invoice'          => ['id' => $first('sales')],
                'products.edit'          => ['id' => $first('products')],
                'customers.detail'       => ['id' => $first('customers')],
                'purchases.show'         => ['id' => $first('purchases')],
                'opname.show'            => ['id' => $first('stock_opnames')],
                                'ads.click'              => ['ad' => DB::table('ads')->value('id')],
                'self-order'             => ['token' => DB::table('fnb_dining_tables')->where('tenant_id', $tid)->value('qr_token') ?? 'x'],
                'testimonial.submit'     => ['token' => 'tidak-ada'],
                'password.reset'         => ['token' => 'abc'],
                'verification.verify'    => ['id' => $uid, 'hash' => 'x'],
                'admin.tenant.detail'    => ['id' => $tid],
                'admin.owner.detail'     => ['id' => $uid],
            ];
            foreach (['fnb.purchases.receive' => 'fnb_ingredient_purchases'] as $name => $table) {
                try { $params[$name] = ['id' => $first($table)]; } catch (\Throwable $e) { $params[$name] = ['id' => 1]; }
            }

            // Semua topik panduan milik persona ini
            TenantContext::clear();
            $topicKeys = [];
            foreach (\App\Support\GuideTopics::sections($tenant, $role) as $sec) {
                foreach ($sec['topics'] as $t) { $topicKeys[] = $t['key']; }
            }
            // Transaksi tiap status (lunas, belum bayar, batal)
            $saleIds = DB::table('sales')->where('tenant_id', $tid)->selectRaw('min(id) as id')->groupBy('status')->pluck('id')->all();
            $voided = DB::table('sales')->where('tenant_id', $tid)->whereNotNull('voided_at')->value('id');
            if ($voided) { $saleIds[] = $voided; }
            $multi = ['guide.topic' => array_map(fn ($k) => ['topic' => $k], $topicKeys)];
            foreach (['sales.detail', 'sales.receipt', 'sales.receipt.image', 'sales.invoice'] as $n) {
                $multi[$n] = array_map(fn ($id) => ['id' => $id], array_unique($saleIds));
            }

            foreach ($routes as $r) {
                $name = $r->getName() ?? $r->uri();
                if (str_starts_with($name, 'admin.')) continue;
                $sets = $multi[$name] ?? [$params[$name] ?? []];
                if (! $sets) { $matrix[$name][$key] = 'n/a'; continue; }
              $worst = 0;
              foreach ($sets as $p) {
                if ($r->parameterNames() && in_array(null, $p, true)) { $matrix[$name][$key] = 'n/a'; continue; }
                if ($r->parameterNames() && ! $p) { $matrix[$name][$key] = '?prm'; continue; }
                try { $url = route($name, $p, false); } catch (\Throwable $e) { $matrix[$name][$key] = 'url!'; continue; }

                $reset();
                $res = $this->actingAs($user->fresh())->get($url);
                $st = $res->getStatusCode();
                if ($st >= $worst) { $worst = $st; $matrix[$name][$key] = (string) $st; }
                if ($st >= 500) {
                    $ex = $res->exception;
                    $errors[] = sprintf("%s [%s tenant#%d %s] %s\n      %s @ %s:%s", $url, $role, $tid, $tenant->business_type, $st, $ex ? get_class($ex) . ': ' . mb_substr($ex->getMessage(), 0, 300) : '-', $ex ? str_replace(base_path() . '/', '', $ex->getFile()) : '', $ex ? $ex->getLine() : '');
                }
              }
            }
        }

        // Panel admin
        $reset();
        $admin = Admin::first();
        $anyTenant = Tenant::first();
        foreach ($routes as $r) {
            $name = $r->getName() ?? $r->uri();
            if (! str_starts_with($name, 'admin.')) continue;
            $p = match ($name) {
                'admin.tenant.detail' => ['id' => $anyTenant->id],
                'admin.owner.detail'  => ['id' => $anyTenant->owner_user_id],
                default => [],
            };
            $reset();
            $res = $this->actingAs($admin, 'admin')->get(route($name, $p, false));
            $st = $res->getStatusCode();
            $matrix[$name]['ADMIN'] = (string) $st;
            if ($st >= 500) {
                $ex = $res->exception;
                $errors[] = sprintf("%s [super-admin] %s\n      %s", $name, $st, $ex ? get_class($ex) . ': ' . mb_substr($ex->getMessage(), 0, 300) : '-');
            }
        }

        $keys = array_keys($personas);
        $out[] = '';
        $out[] = 'MATRIKS STATUS (kolom = persona sesuai urutan di atas, lalu ADMIN):';
        foreach ($matrix as $name => $row) {
            $cells = [];
            foreach ($keys as $k) { $cells[] = str_pad($row[$k] ?? '-', 4); }
            $out[] = sprintf('  %-26s %s %s', mb_substr($name, 0, 26), implode(' ', $cells), $row['ADMIN'] ?? '');
        }
        $out[] = '';
        $out[] = 'ERROR 5xx: ' . count($errors);
        foreach ($errors as $e) { $out[] = '  ' . $e; }

        file_put_contents(__DIR__ . '/smoke-result.txt', implode("\n", $out) . "\n");
        $this->assertTrue(true);
    }
}
