<?php

namespace Tests\Feature;

use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AddressMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_cari_alamat_lewat_server_dengan_identitas_aplikasi_dan_cache(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::response([
            ['display_name' => 'Jalan Mawar, Sleman, DIY', 'lat' => '-7.7', 'lon' => '110.4'],
        ])]);

        $this->actingAs($owner)->getJson('/alamat/cari?q=jalan mawar sleman')
            ->assertOk()->assertJsonPath('results.0.label', 'Jalan Mawar, Sleman, DIY')->assertJsonPath('results.0.lat', -7.7);
        $this->actingAs($owner)->getJson('/alamat/cari?q=Jalan Mawar Sleman')->assertOk();

        Http::assertSentCount(1); // kedua kali dari cache
        Http::assertSent(fn ($r) => str_contains($r->header('User-Agent')[0] ?? '', 'Tosellba') && $r['countrycodes'] === 'id');
    }

    public function test_alamat_dari_titik_peta(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Http::fake(['nominatim.openstreetmap.org/reverse*' => Http::response(['display_name' => 'Jl. Kaliurang No. 5, Sleman'])]);

        $this->actingAs($owner)->getJson('/alamat/titik?lat=-7.75&lng=110.38')
            ->assertOk()->assertJsonPath('label', 'Jl. Kaliurang No. 5, Sleman');
    }

    public function test_validasi_dan_hanya_untuk_pengguna_login(): void
    {
        $this->getJson('/alamat/cari?q=jalan')->assertUnauthorized();

        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->getJson('/alamat/cari?q=ab')->assertUnprocessable();
        $this->actingAs($owner)->getJson('/alamat/titik?lat=200&lng=10')->assertUnprocessable();
    }

    public function test_layanan_peta_gagal_tidak_disimpan_di_cache(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()->push([], 503)->push([['display_name' => 'OK', 'lat' => '1', 'lon' => '2']])]);

        $this->actingAs($owner)->getJson('/alamat/cari?q=jalan mawar')->assertStatus(503);
        $this->actingAs($owner)->getJson('/alamat/cari?q=jalan mawar')->assertOk()->assertJsonPath('results.0.label', 'OK');
    }

    public function test_titik_peta_tersimpan_di_toko_dan_supplier(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.settings')
            ->set('address', 'Jl. Mawar 12')->set('latitude', -7.7712345)->set('longitude', 110.3776543)
            ->call('save')->assertHasNoErrors();
        $tenant->refresh();
        $this->assertEqualsWithDelta(-7.7712345, (float) $tenant->latitude, 0.0000001);

        Livewire::actingAs($owner)->test('suppliers.index')
            ->call('openCreate')->set('name', 'CV Sumber')->set('latitude', -7.8)->set('longitude', 110.4)
            ->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta(110.4, (float) Supplier::first()->longitude, 0.0000001);

        Livewire::actingAs($owner)->test('more.settings')->set('latitude', 95)->call('save')->assertHasErrors('latitude');
    }
}
