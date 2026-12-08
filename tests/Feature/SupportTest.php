<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SiteSetting;
use App\Models\SupportTicket;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\Announcement;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bantuan tanpa sales (replica/fixes.md #4): keluhan nomor 2 di riset pesaing adalah CS/sales
 * yang menghilang setelah dibayar. Laporan masalah dari dalam aplikasi, konteksnya terisi sendiri,
 * statusnya kelihatan, dan ada pengumuman kalau sedang gangguan.
 */
class SupportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Tim Tosellba', 'email' => 'cs@tosellba.test', 'password' => 'password']);
    }

    private function staff($tenant, string $role): User
    {
        $u = User::create(['name' => ucfirst($role).' Warung', 'email' => $role.uniqid().'@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => $role]);

        return $u;
    }

    public function test_kirim_laporan_dengan_konteks_otomatis_dan_janji_waktu_balas(): void
    {
        config(['services.support.response_promise' => 'Kami balas paling lambat 1 hari kerja.']);
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $this->actingAs($owner);

        Livewire::withQueryParams(['dari' => '/kasir'])->test('support.index')
            ->assertSee('Kami balas paling lambat 1 hari kerja.')
            ->set('category', 'printer')->set('message', 'Struk tidak keluar di printer bluetooth sejak pagi')
            ->call('send')->assertHasNoErrors()
            ->assertSee('Struk tidak keluar')->assertSee('Terkirim');

        $t = SupportTicket::sole();
        $this->assertSame($tenant->id, $t->tenant_id);
        $this->assertSame($owner->id, $t->user_id);
        $this->assertSame('open', $t->status);
        $this->assertSame('/kasir', $t->context['page']);
        $this->assertSame('owner', $t->context['role']);
        $this->assertArrayHasKey('plan', $t->context);
        $this->assertSame('Struk tidak keluar di printer bluetooth sejak pagi', $t->messages()->sole()->body);
    }

    public function test_validasi_dan_batas_kirim(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);

        Livewire::test('support.index')->set('message', 'x')->call('send')->assertHasErrors(['category', 'message']);

        $page = Livewire::test('support.index');
        foreach (range(1, 5) as $i) {
            $page->set('category', 'lainnya')->set('message', "Laporan nomor $i yang cukup panjang")->call('send')->assertHasNoErrors();
        }
        $page->set('category', 'lainnya')->set('message', 'Laporan keenam dalam satu jam')->call('send')->assertHasErrors('message');
        $this->assertSame(5, SupportTicket::count());
    }

    public function test_kasir_hanya_melihat_laporannya_owner_melihat_semua_di_usahanya(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $kasir = $this->staff($tenant, 'kasir');
        SupportTicket::open($tenant, $owner, 'bayar', 'Laporan dari pemilik soal tagihan', []);
        SupportTicket::open($tenant, $kasir, 'kasir', 'Laporan dari kasir soal tombol bayar', []);
        [$other, $otherTenant] = $this->makeUserWithTenant('owner');
        SupportTicket::open($otherTenant, $other, 'akun', 'Rahasia usaha lain', []);
        TenantContext::clear();

        $this->actingAs($owner)->get(route('support'))->assertOk()
            ->assertSee('soal tagihan')->assertSee('soal tombol bayar')->assertDontSee('Rahasia usaha lain');

        TenantContext::clear();
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth()]);
        $this->actingAs($kasir)->get(route('support'))->assertOk()
            ->assertSee('soal tombol bayar')->assertDontSee('soal tagihan');
    }

    public function test_balasan_tim_terlihat_bertanda_lalu_pengguna_bisa_membalas(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $ticket = SupportTicket::open($tenant, $owner, 'bayar', 'Sudah bayar tapi paket belum aktif', ['page' => '/billing/selesai']);
        TenantContext::clear();
        $admin = $this->admin();
        $this->travel(10)->minutes();   // tim membalas beberapa saat kemudian

        $this->actingAs($admin, 'admin')->get(route('admin.support'))->assertOk()
            ->assertSee('Sudah bayar tapi paket belum aktif');
        Livewire::actingAs($admin, 'admin')->test('admin.support')
            ->call('select', $ticket->id)->assertSee('/billing/selesai')->set('reply', 'Sudah kami aktifkan manual, maaf ya Bu.')->call('sendReply');

        $this->assertSame('answered', $ticket->fresh()->status);
        $this->assertSame($admin->id, $ticket->messages()->reorder('id', 'desc')->first()->admin_id);

        // Penanda di menu sampai halaman bantuan dibuka
        $this->assertSame(1, SupportTicket::unseenFor($owner, $tenant));
        $this->travel(5)->minutes();
        $this->actingAs($owner);
        TenantContext::set($tenant, 'owner');
        Livewire::test('support.index')->assertSee('Sudah kami aktifkan manual')
            ->call('replyTo', $ticket->id, 'Terima kasih, sudah aktif sekarang.');
        $this->assertSame(0, SupportTicket::unseenFor($owner, $tenant));
        $this->assertSame('open', $ticket->fresh()->status);
        $this->assertSame(3, $ticket->messages()->count());

        Livewire::actingAs($admin, 'admin')->test('admin.support')->call('select', $ticket->id)->call('close');
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_usaha_yang_paketnya_habis_tetap_bisa_melapor(): void
    {
        [$owner] = $this->makeUserWithTenant('owner', 'Kedai Pertama');
        $tenant = \App\Models\Tenant::create(['name' => 'Kedai Kedua', 'slug' => 'kedai-kedua-'.uniqid(), 'owner_user_id' => $owner->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'expired', 'subscription_ends_at' => now()->subDay()]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $tenant->id])->save();
        TenantContext::clear();

        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->actingAs($owner)->get(route('billing.expired'))->assertOk()->assertSee('Ada masalah? Laporkan');
        $this->actingAs($owner)->get(route('support'))->assertOk()->assertSee('Laporkan masalah');
    }

    public function test_bukan_admin_tidak_bisa_membuka_bantuan_admin(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/admin/bantuan')->assertNotFound();
    }

    public function test_pengumuman_gangguan_tampil_di_aplikasi_sampai_waktunya(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')->test('admin.support')
            ->set('announcementText', 'QRIS sedang gangguan dari bank, pakai tunai dulu ya.')
            ->set('announcementLevel', 'warning')->set('announcementFor', '1h')
            ->call('saveAnnouncement')->assertHasNoErrors();

        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertOk()->assertSee('QRIS sedang gangguan dari bank');

        $this->travel(2)->hours();
        Announcement::forget();
        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertOk()->assertDontSee('QRIS sedang gangguan dari bank');
        $this->assertNotNull(SiteSetting::where('key', 'announcement')->first());
    }
}
