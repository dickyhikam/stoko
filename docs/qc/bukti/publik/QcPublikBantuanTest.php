<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC area publik & bantuan pengguna — halaman Bantuan (/bantuan).
 * Test berawalan test_bug_ LULUS kalau bug-nya MASIH ADA (yang di-assert adalah perilaku yang salah).
 */
class QcPublikBantuanTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Tim Tosellba', 'email' => 'cs-qc@tosellba.test', 'password' => 'password']);
    }

    private function staff(Tenant $tenant, string $role): User
    {
        $u = User::create(['name' => ucfirst($role).' QC', 'email' => $role.uniqid().'@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => $role]);

        return $u;
    }

    private function adminReplies(Admin $admin, SupportTicket $ticket, string $body): void
    {
        Livewire::actingAs($admin, 'admin')->test('admin.support')
            ->call('select', $ticket->id)->set('reply', $body)->call('sendReply')->assertHasNoErrors();
    }

    /** Pemilik membuka /bantuan -> penanda "balasan baru" milik KASIR ikut hilang, padahal kasir belum membaca. */
    public function test_bug_pemilik_membuka_bantuan_menghapus_penanda_balasan_milik_kasir(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $kasir = $this->staff($tenant, 'kasir');
        $ticket = SupportTicket::open($tenant, $kasir, 'kasir', 'Tombol bayar tidak bisa ditekan sejak pagi', []);
        TenantContext::clear();

        $this->travel(10)->minutes();
        $this->adminReplies($this->admin(), $ticket, 'Coba muat ulang halamannya ya Kak.');
        $this->assertSame(1, SupportTicket::unseenFor($kasir, $tenant), 'kasir punya 1 balasan baru');

        // Pemilik (bukan pengirim laporan) membuka halaman Bantuan
        $this->travel(5)->minutes();
        TenantContext::clear();
        $this->actingAs($owner)->get(route('support'))->assertOk();

        // Yang benar: tetap 1 sampai kasir sendiri membuka /bantuan
        $this->assertSame(0, SupportTicket::unseenFor($kasir->fresh(), $tenant->fresh()));
    }

    /**
     * Membuka /bantuan menulis seen_at lewat Builder::update() -> updated_at SEMUA laporan yang pernah dibalas ikut maju.
     * Daftar pengguna & kotak masuk admin diurutkan latest('updated_at'), jadi laporan lama naik ke atas tanpa ada kegiatan baru.
     */
    public function test_bug_membuka_bantuan_mengubah_updated_at_dan_urutan_laporan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $lama = SupportTicket::open($tenant, $owner, 'bayar', 'Laporan lama yang sudah dijawab tim', []);
        TenantContext::clear();
        $admin = $this->admin();

        $this->travel(10)->minutes();
        $this->adminReplies($admin, $lama, 'Sudah kami bereskan.');
        $dibalasPada = $lama->fresh()->updated_at->copy();

        // Dua hari kemudian ada laporan baru dari usaha lain
        $this->travel(2)->days();
        [$other, $otherTenant] = $this->makeUserWithTenant('owner', 'Warung Lain');
        $baru = SupportTicket::open($otherTenant, $other, 'printer', 'Laporan baru dari usaha lain', []);
        TenantContext::clear();

        $urut = fn () => SupportTicket::withoutGlobalScope('tenant')->latest('updated_at')->pluck('id')->all();
        $this->assertSame([$baru->id, $lama->id], $urut(), 'sebelum: laporan baru di atas');

        // Sehari kemudian pemilik pertama cuma MEMBUKA halaman Bantuan (tidak menulis apa-apa)
        $this->travel(1)->days();
        $this->actingAs($owner)->get(route('support'))->assertOk();

        $this->assertTrue($lama->fresh()->updated_at->gt($dibalasPada), 'updated_at ikut berubah');
        $this->assertSame([$lama->id, $baru->id], $urut(), 'sesudah: laporan lama naik ke atas di kotak masuk admin');

        // Dan terulang setiap kali halaman dibuka
        $sebelum = $lama->fresh()->updated_at->copy();
        $this->travel(3)->hours();
        TenantContext::clear();
        $this->actingAs($owner)->get(route('support'))->assertOk();
        $this->assertTrue($lama->fresh()->updated_at->gt($sebelum));
    }

    /** Laporan berstatus "Selesai": kotak balas disembunyikan di layar, tapi aksi replyTo tetap menerima dan membuka lagi laporannya. */
    public function test_bug_laporan_selesai_masih_bisa_dibalas_lewat_panggilan_langsung(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $ticket = SupportTicket::open($tenant, $owner, 'lainnya', 'Laporan yang nanti ditutup tim', []);
        $ticket->forceFill(['status' => 'closed'])->save();

        $this->actingAs($owner);
        $page = Livewire::test('support.index')
            ->assertSee('Selesai')
            ->assertDontSee('Tulis balasan');      // kotak balas memang tidak tampil

        $page->call('replyTo', $ticket->id, 'Balasan ke laporan yang sudah selesai')->assertHasNoErrors();

        $this->assertSame('open', $ticket->fresh()->status);       // yang benar: tetap closed / ditolak
        $this->assertSame(2, $ticket->messages()->count());
    }

    /** Batas 5 laporan per jam hanya berlaku untuk laporan baru; balasan tidak dibatasi sama sekali. */
    public function test_bug_balasan_tidak_dibatasi(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $ticket = SupportTicket::open($tenant, $owner, 'lainnya', 'Laporan untuk uji balasan beruntun', []);

        $this->actingAs($owner);
        $page = Livewire::test('support.index');
        foreach (range(1, 40) as $i) {
            $page->call('replyTo', $ticket->id, "Balasan beruntun nomor $i");
        }

        $this->assertSame(41, $ticket->messages()->count());
    }

    /** ?dari[]=x : parameter query berupa array dipaksa jadi string -> halaman Bantuan jadi error 500. */
    public function test_bug_parameter_dari_berupa_array_membuat_error_500(): void
    {
        [$owner] = $this->makeUserWithTenant('owner', 'Toko Maju');
        TenantContext::clear();

        $res = $this->actingAs($owner)->get('/bantuan?dari[]=x');

        $res->assertStatus(500);       // yang benar: 200, parameter aneh diabaikan
        $this->assertStringContainsString('Array to string conversion', (string) $res->exception?->getMessage());
    }

    /** Pembanding yang harus tetap benar: usaha lain tidak bisa membalas / melihat laporan usaha ini. */
    public function test_pembanding_laporan_usaha_lain_tidak_bisa_dibalas(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $ticket = SupportTicket::open($tenant, $owner, 'lainnya', 'Rahasia Toko Maju jangan bocor', []);
        [$other, $otherTenant] = $this->makeUserWithTenant('owner', 'Toko Sebelah');

        $this->actingAs($other);
        TenantContext::set($otherTenant, 'owner');
        $page = Livewire::test('support.index')->assertDontSee('Rahasia Toko Maju');
        try {
            $page->call('replyTo', $ticket->id, 'Menyusup ke laporan orang');
            $this->fail('seharusnya ditolak');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            // ditolak: benar
        }
        $this->assertSame(1, $ticket->messages()->count());
    }

    /** Pembanding: kasir tidak bisa membalas laporan milik pemilik di usaha yang sama. */
    public function test_pembanding_kasir_tidak_bisa_membalas_laporan_pemilik(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Maju');
        $ticket = SupportTicket::open($tenant, $owner, 'bayar', 'Tagihan pemilik', []);
        $kasir = $this->staff($tenant, 'kasir');

        $this->actingAs($kasir);
        TenantContext::set($tenant, 'kasir');
        $page = Livewire::test('support.index')->assertDontSee('Tagihan pemilik');
        try {
            $page->call('replyTo', $ticket->id, 'Kasir ikut membalas');
            $this->fail('seharusnya ditolak');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            // ditolak: benar
        }
        $this->assertSame(1, $ticket->messages()->count());
    }
}
