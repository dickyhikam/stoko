<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Testimonial;
use App\Support\Guide;
use App\Support\ReviewPrompt;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Pengingat penilaian di aplikasi untuk pemilik usaha. */
class ReviewPromptTest extends TestCase
{
    use RefreshDatabase;

    private function owner(int $daysAgo = 31): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        $user->forceFill(['guide' => ['tours' => ['home' => now()->subDays(2)->toIso8601String()]]])->save();
        $this->actingAs($user, 'web');   // tanpa 'web', pengguna ini masuk ke guard admin kalau tes sudah actingAs admin

        return [$user, $tenant];
    }

    public function test_muncul_setelah_sebulan_lalu_mingguan_sampai_dinilai(): void
    {
        [$user] = $this->owner(10);
        $this->assertFalse(ReviewPrompt::shouldShow($user, 'owner'));   // belum sebulan

        [$user] = $this->owner(31);
        $this->assertTrue(ReviewPrompt::shouldShow($user, 'owner'));
        $this->assertFalse(ReviewPrompt::shouldShow($user, 'kasir'));    // hanya pemilik

        Livewire::test('review.prompt')->assertSet('show', true)->call('later')->assertSet('show', false);
        $this->assertFalse(ReviewPrompt::shouldShow($user->fresh(), 'owner'));

        $this->travel(8)->days();
        $this->assertTrue(ReviewPrompt::shouldShow($user->fresh(), 'owner'));  // muncul lagi setelah seminggu
    }

    public function test_tidak_bertumpuk_dengan_tur_sambutan(): void
    {
        [$user] = $this->owner();
        $user->forceFill(['guide' => null])->save();

        // Tur belum dilihat: hanya tur yang tampil
        $this->get(route('dashboard'))->assertOk()->assertSee('Selamat datang di Tosellba')->assertDontSee('Bagaimana pengalaman Anda');

        // Baru selesai tur: belum langsung diminta menilai
        Guide::markSeen($user, 'home');
        $this->assertFalse(ReviewPrompt::shouldShow($user->fresh(), 'owner'));

        $this->travel(25)->hours();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()
            ->assertDontSee('Selamat datang di Tosellba')->assertSee('Bagaimana pengalaman Anda');
    }

    public function test_kirim_penilaian_menghentikan_pengingat(): void
    {
        [$user, $tenant] = $this->owner();

        Livewire::test('review.prompt')
            ->call('submit')->assertHasErrors(['rating', 'quote'])
            ->set('rating', 5)->set('quote', 'Stok jadi rapi, tutup kasir cepat.')->set('publishable', true)
            ->call('submit')->assertHasNoErrors()->assertSet('done', true);

        $t = Testimonial::first();
        $this->assertSame([5, 'app', true, Testimonial::PENDING, $user->id, $tenant->id], [$t->rating, $t->source, $t->publishable, $t->status, $t->user_id, $t->tenant_id]);
        $this->assertFalse(ReviewPrompt::shouldShow($user->fresh(), 'owner'));
        $this->assertSame(0, Testimonial::visible()->count());   // tetap ditinjau admin dulu
    }

    public function test_penilaian_rendah_atau_tanpa_izin_hanya_jadi_masukan(): void
    {
        $this->owner();
        Livewire::test('review.prompt')->set('rating', 2)->set('quote', 'Laporan masih membingungkan.')->set('publishable', true)->call('submit');
        $t = Testimonial::first();
        $this->assertFalse($t->publishable);

        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@stoko.test', 'password' => 'password']);
        $this->actingAs($admin, 'admin');
        Livewire::test('admin.testimonials')->call('approve', $t->id)->assertStatus(422);
        $this->assertSame(Testimonial::PENDING, $t->fresh()->status);
    }

    public function test_admin_mengatur_jadwal_pengingat(): void
    {
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@stoko.test', 'password' => 'password']);
        $this->actingAs($admin, 'admin');

        Livewire::test('admin.testimonials')
            ->set('prompt.first_after_days', 14)->set('prompt.repeat_days', 3)->call('savePrompt')->assertHasNoErrors();
        $this->assertEquals(['enabled' => true, 'first_after_days' => 14, 'repeat_days' => 3], ReviewPrompt::settings());   // MySQL mengurutkan ulang kunci JSON

        [$user] = $this->owner(15);
        $this->assertTrue(ReviewPrompt::shouldShow($user, 'owner'));

        Site::put('review_prompt', ['enabled' => false, 'first_after_days' => 14, 'repeat_days' => 3]);
        $this->assertFalse(ReviewPrompt::shouldShow($user, 'owner'));
    }

    public function test_beranda_pemilik_memuat_pengingat(): void
    {
        $this->owner();
        $this->get(route('dashboard'))->assertOk()->assertSee('Bagaimana pengalaman Anda memakai Tosellba?');
    }
}
