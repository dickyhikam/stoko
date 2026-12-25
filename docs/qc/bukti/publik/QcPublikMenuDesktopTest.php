<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SupportTicket;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC area publik & bantuan pengguna — jalur menu ke Bantuan / Yang Baru di layar lebar (komputer/tablet >= 1024px).
 * Test berawalan test_bug_ LULUS kalau masalahnya MASIH ADA.
 */
class QcPublikMenuDesktopTest extends TestCase
{
    use RefreshDatabase;

    /** Ambil semua <a href> beserta apakah ia berada di dalam navigasi bawah (lg:hidden = hanya HP). */
    private function links(string $html): array
    {
        preg_match_all('/<a\b[^>]*href="([^"]+)"/i', $html, $m);

        return array_values(array_unique($m[1]));
    }

    public function test_bug_beranda_pemilik_tidak_punya_tautan_ke_bantuan_dan_yang_baru(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');

        // Ada balasan tim yang belum dibaca + pembaruan "Yang Baru" yang belum dibaca
        $ticket = SupportTicket::open($tenant, $owner, 'bayar', 'Sudah bayar tapi paket belum aktif', []);
        TenantContext::clear();
        $this->travel(10)->minutes();   // tim membalas beberapa saat kemudian
        $admin = Admin::create(['name' => 'Tim', 'email' => 'cs-menu@tosellba.test', 'password' => 'password']);
        Livewire::actingAs($admin, 'admin')->test('admin.support')->call('select', $ticket->id)->set('reply', 'Sudah aktif ya.')->call('sendReply');
        $this->assertSame(1, SupportTicket::unseenFor($owner, $tenant));
        $owner->forceFill(['created_at' => now()->subYear()])->save();   // akun lama -> "Yang Baru" dianggap belum dibaca

        TenantContext::clear();
        $html = $this->actingAs($owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $links = $this->links($html);

        $this->assertNotContains(route('support'), $links, 'tidak ada tautan ke /bantuan di Beranda (sidebar, rail, header)');
        $this->assertNotContains(route('whats-new'), $links, 'tidak ada tautan ke /lainnya/yang-baru');

        // Satu-satunya jalan ke halaman "Lainnya" adalah navigasi bawah, yang disembunyikan di layar lebar (lg:hidden)
        $this->assertContains(route('more'), $links);
        $this->assertSame(1, substr_count($html, 'href="'.route('more').'"'), 'tautan /lainnya cuma satu');
        $pos = strpos($html, 'href="'.route('more').'"');
        $navStart = strrpos(substr($html, 0, $pos), '<nav');
        $wrapper = trim(substr($html, $navStart - 60, 60));       // pembungkus di layouts/app.blade.php: <div class="lg:hidden">
        $this->assertStringEndsWith('<div class="lg:hidden">', $wrapper);

        // Panduan ada di sidebar, jadi Bantuan hanya terjangkau lewat Panduan > "Masih bingung?"
        $this->assertContains(route('guide'), $links);
    }

    /** Di halaman Lainnya (HP) penanda itu memang ada: pembanding. */
    public function test_pembanding_halaman_lainnya_menampilkan_penanda(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $ticket = SupportTicket::open($tenant, $owner, 'bayar', 'Sudah bayar tapi paket belum aktif', []);
        TenantContext::clear();
        $this->travel(10)->minutes();
        $admin = Admin::create(['name' => 'Tim', 'email' => 'cs-menu2@tosellba.test', 'password' => 'password']);
        Livewire::actingAs($admin, 'admin')->test('admin.support')->call('select', $ticket->id)->set('reply', 'Sudah aktif ya.')->call('sendReply');

        TenantContext::clear();
        $this->actingAs($owner->fresh())->get(route('more'))->assertOk()
            ->assertSee('1 balasan baru dari tim Tosellba');
    }
}
