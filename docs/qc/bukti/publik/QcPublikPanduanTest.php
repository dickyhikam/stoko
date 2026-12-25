<?php

namespace Tests\Feature;

use App\Models\TenantUser;
use App\Models\User;
use App\Support\Guide;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QC area publik & bantuan pengguna — Panduan / tur.
 * Semua test di sini LULUS kalau bug-nya MASIH ADA (yang di-assert adalah perilaku yang salah).
 */
class QcPublikPanduanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tombol "Layar kasir" (Lainnya › Panduan) dan "Tunjukkan di layar" (topik "Mencatat pesanan")
     * untuk WARUNG mengirim POST /panduan/fnb_cashier/putar. Route itu di luar middleware `tenant`,
     * jadi TenantContext kosong -> dianggap toko -> diarahkan ke /jual (kasir toko), bukan /kasir.
     */
    public function test_bug_putar_tur_kasir_warung_diarahkan_ke_kasir_toko(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $tenant->update(['business_type' => 'fnb']);
        Guide::markSeen($owner, 'fnb_cashier');

        // Request baru di produksi: konteks tenant hanya diisi oleh middleware `tenant`
        TenantContext::clear();

        $res = $this->actingAs($owner->fresh())->post(route('guide.replay', 'fnb_cashier'));

        // Yang benar: route('fnb.cashier') = /kasir
        $res->assertRedirect(route('pos'));
        $this->assertStringEndsWith('/jual', route('pos'));
        $this->assertNotSame(route('fnb.cashier'), $res->headers->get('Location'));

        // Halaman tujuan terbuka untuk warung dan menampilkan tur kasir TOKO (teks soal scan barcode)
        TenantContext::clear();
        $this->actingAs($owner->fresh())->get(route('pos'))->assertOk()
            ->assertSee('Selamat datang di layar kasir')
            ->assertSee('scan barcode');
    }

    /** Pembanding: kalau konteks tenant sudah terisi (seperti di test bawaan), arahnya benar ke /kasir. */
    public function test_pembanding_dengan_konteks_tenant_terisi_arahnya_benar(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $tenant->update(['business_type' => 'fnb']);
        TenantContext::set($tenant->fresh(), 'owner');

        $this->actingAs($owner->fresh())->post(route('guide.replay', 'fnb_cashier'))
            ->assertRedirect(route('fnb.cashier'));
    }

    /** Kasir warung juga kena (tombol yang sama ada di Akun › Panduan pada mode kasir). */
    public function test_bug_kasir_warung_juga_diarahkan_ke_kasir_toko(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $tenant->update(['business_type' => 'fnb']);
        $kasir = User::create(['name' => 'Kasir Warung', 'email' => 'kasir-qc@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        TenantContext::clear();

        $this->actingAs($kasir)->post(route('guide.replay', 'fnb_cashier'))->assertRedirect(route('pos'));
    }
}
