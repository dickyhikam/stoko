<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\Faq;
use App\Models\Payment;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Notifications\MovedToFreePlan;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\SubscriptionExpired;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use App\Support\Site;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Langganan & panel admin: PL-6, PL-7, PL-13, AD-3, AD-4, AD-5, AD-6 (docs/qc). */
class LanggananAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $email = 'tim@tosellba.test'): Admin
    {
        return Admin::create(['name' => 'Tim', 'email' => $email, 'password' => 'password-lama']);
    }

    private function store(array $plan, string $name = 'Toko'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', $name);
        $tenant->update($plan);
        TenantContext::clear(); // cron dan panel admin berjalan tanpa toko aktif

        return [$user, $tenant];
    }

    private function paid(\DateTimeInterface $ends): array
    {
        return ['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => $ends];
    }

    private function bill(Tenant $tenant, int $amount, string $status = 'paid'): Payment
    {
        return Payment::create(['tenant_id' => $tenant->id, 'order_id' => uniqid('T-'), 'plan' => 'lengkap', 'amount' => $amount, 'days' => 30,
            'status' => $status, 'gateway' => 'demo', 'paid_at' => $status === 'paid' ? now() : null]);
    }

    // --- PL-7 ---

    public function test_email_paket_habis_tetap_terkirim_sekali_walau_toko_dibuka_sebelum_cron(): void
    {
        Notification::fake();
        [$user, $tenant] = $this->store(['subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->subHour()]);

        $this->actingAs($user)->get('/beranda')->assertOk();
        $this->assertSame('gratis', $tenant->fresh()->subscription_plan);
        Notification::assertNothingSent();

        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentToTimes($user, MovedToFreePlan::class, 1);
    }

    public function test_email_paket_habis_batal_kalau_sudah_bayar_lagi(): void
    {
        Notification::fake();
        [$user, $tenant] = $this->store(['subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->subHour()]);
        $tenant->fresh()->lapse();
        app(PaymentService::class)->markPaid($this->bill($tenant, 35000, 'pending'));

        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertNull($tenant->fresh()->lapse_notice);
    }

    // --- PL-13 ---

    /** Pengiriman ke alamat ini gagal seperti SMTP yang menolak. */
    private function rejectMailTo(string $email): void
    {
        Event::listen(NotificationSending::class, function ($e) use ($email) {
            if ($e->notifiable->email === $email) {
                throw new \RuntimeException('550 ditolak');
            }
        });
    }

    public function test_satu_email_gagal_tidak_menahan_toko_lain_dan_dicoba_lagi(): void
    {
        $this->travelTo('2026-12-23 06:00:00');
        [$bad, $a] = $this->store($this->paid(now()->subHour()), 'Toko A');
        [, $a3] = $this->store($this->paid(now()->addDays(3)), 'Toko A3');
        $a3->update(['owner_user_id' => $bad->id, 'parent_id' => $a->id]);
        [$good, $b] = $this->store($this->paid(now()->subHour()), 'Toko B');
        config(['mail.default' => 'array']);
        $sent = fn () => Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->countBy()->all();
        $this->rejectMailTo($bad->email);

        $this->artisan('subscriptions:process')->expectsOutputToContain('Gagal: 2 toko')->assertSuccessful();
        $this->assertSame([$good->email => 1], $sent());
        $this->assertSame(['gratis', 'gratis'], [$a->fresh()->subscription_plan, $b->fresh()->subscription_plan]);

        // Besoknya server email pulih: yang gagal menyusul, termasuk pengingat H-3 (sekarang H-2)
        Event::forget(NotificationSending::class);
        $this->travelTo('2026-12-24 06:00:00');
        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->assertEquals([$good->email => 1, $bad->email => 2], $sent());
        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->assertEquals([$good->email => 1, $bad->email => 2], $sent());
    }

    public function test_pengingat_tidak_dobel_dan_hari_cron_mati_disusulkan(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-01 06:00:00');
        [$user] = $this->store($this->paid(now()->addDays(10)->setTime(20, 0)));
        $run = fn (string $day) => [$this->travelTo("$day 06:00:00"), $this->artisan('subscriptions:process')->assertSuccessful()];

        $run('2026-12-03');                         // H-8
        Notification::assertNothingSent();
        $run('2026-12-05');                         // H-7 terlewat, sekarang H-6
        $run('2026-12-05');
        $run('2026-12-06');
        Notification::assertSentToTimes($user, SubscriptionEndingSoon::class, 1);
        Notification::assertSentTo($user, SubscriptionEndingSoon::class, fn ($n) => $n->daysLeft === 6);
        $run('2026-12-10');                         // H-3 terlewat dan H-1 hari ini: cukup satu email
        Notification::assertSentToTimes($user, SubscriptionEndingSoon::class, 2);
        $run('2026-12-11');                         // hari terakhir
        Notification::assertSentToTimes($user, SubscriptionEndingSoon::class, 2);
    }

    public function test_no_mail_hanya_melewati_email_proses_itu(): void
    {
        Notification::fake();
        [$user] = $this->store($this->paid(now()->addDays(3)->endOfDay()));
        [$habis] = $this->store($this->paid(now()->subHour()));

        $this->artisan('subscriptions:process --no-mail')->assertSuccessful();
        Notification::assertNothingSent();
        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentToTimes($user, SubscriptionEndingSoon::class, 1);
        Notification::assertNotSentTo($habis, MovedToFreePlan::class);
    }

    public function test_cabang_yang_terkunci_saat_dibuka_tetap_dapat_email(): void
    {
        Notification::fake();
        [$user, $pusat] = $this->store($this->paid(now()->addDays(20)));
        $cabang = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-x', 'owner_user_id' => $user->id, 'parent_id' => $pusat->id] + $this->paid(now()->subHour()));
        $this->assertSame('expired', $cabang->lapse());

        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentToTimes($user, SubscriptionExpired::class, 1);
    }

    // --- PL-6 ---

    public function test_harga_perkenalan_bertahan_saat_promo_dihapus_atau_diganti(): void
    {
        $this->travelTo('2026-12-15');
        [, $lama] = $this->store([]);
        [, $baru] = $this->store([]);
        $service = app(PaymentService::class);
        $service->markPaid($service->createCheckout($lama, 'lengkap'));

        Site::put('promo', ['normal' => 50000, 'price' => 0, 'until' => null, 'label' => null], 'plans.price');
        $this->assertSame([35000, true], array_values(array_intersect_key(PlanLimits::pricing('lengkap', $lama), ['price' => 1, 'locked' => 1])));
        $this->assertSame(50000, PlanLimits::price('lengkap', $baru));
        $this->assertSame(35000, $service->createCheckout($lama, 'lengkap')->amount);
        TenantContext::set($lama, 'owner');
        $this->actingAs($lama->owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Harga perkenalan Anda tetap berlaku');
        TenantContext::clear();

        // Harga normal naik: tetap terkunci. Promo baru yang lebih mahal kalah, yang lebih murah dipakai.
        Site::put('promo', ['normal' => 60000, 'price' => 40000, 'until' => '2027-12-31', 'label' => 'Promo'], 'plans.price');
        $this->assertSame([35000, 40000], [PlanLimits::price('lengkap', $lama), PlanLimits::price('lengkap', $baru)]);
        Site::put('promo', ['normal' => 60000, 'price' => 30000, 'until' => '2027-12-31', 'label' => 'Promo'], 'plans.price');
        $this->assertSame([30000, false], [PlanLimits::price('lengkap', $lama), PlanLimits::pricing('lengkap', $lama)['locked']]);
    }

    public function test_yang_membayar_harga_normal_tidak_ikut_terkunci(): void
    {
        $this->travelTo('2027-04-01');
        [, $tenant] = $this->store([]);
        $service = app(PaymentService::class);
        $service->markPaid($service->createCheckout($tenant, 'lengkap'));

        Site::put('promo', ['normal' => 60000, 'price' => 0, 'until' => null, 'label' => null], 'plans.price');
        $this->assertSame(60000, PlanLimits::price('lengkap', $tenant));
    }

    // --- AD-3 ---

    public function test_setiap_toko_masuk_satu_kelompok_dan_mrr_hanya_yang_membayar(): void
    {
        $this->withActivePromo();
        $trial = fn ($ends, $status = 'trial') => ['subscription_plan' => 'trial', 'subscription_status' => $status, 'trial_ends_at' => $ends];
        $this->store($trial(now()->addDays(10)), 'Trial Jalan');
        $this->store($trial(now()->addDays(2)), 'Trial Mepet');
        $this->store($trial(now()->subDay()), 'Trial Lewat');
        $this->store($trial(now()->addDays(5), 'suspended'), 'Trial Suspend');
        $this->store(['subscription_plan' => 'gratis', 'subscription_status' => 'active'], 'Toko Gratis');
        $this->store(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => null, 'trial_ends_at' => null], 'Toko Demo');
        [, $bayar] = $this->store($this->paid(now()->addDays(9)), 'Toko Bayar');
        [, $lewat] = $this->store($this->paid(now()->subDay()), 'Bayar Lewat');
        $this->bill($bayar, 35000);
        $this->bill($lewat, 35000);
        $this->bill($bayar, 35000, 'pending');
        $admin = $this->admin();

        $d = Livewire::actingAs($admin, 'admin')->test('admin.dashboard');
        $want = ['total' => 8, 'active' => 5, 'expired' => 3, 'trial' => 2, 'free' => 1, 'unpaid' => 1, 'paying' => 1, 'mrr' => 35000];
        $this->assertSame($want, array_map(fn ($k) => $d->viewData($k), array_combine(array_keys($want), array_keys($want))));
        $this->assertSame(['trialEnding' => 1, 'pending' => 1], array_intersect_key($d->viewData('todo'), ['trialEnding' => 1, 'pending' => 1]));

        // Query-nya sama dengan isActive() di model
        $this->assertEqualsCanonicalizing(Tenant::all()->filter->isActive()->pluck('id')->all(), Tenant::whereActive()->pluck('id')->all());

        $t = Livewire::actingAs($admin, 'admin')->test('admin.tenants');
        $this->assertSame(['all' => 8, 'active' => 5, 'trial' => 2, 'free' => 1, 'expired' => 3], $t->viewData('counts')->all());
        $t->set('filter', 'trial')->assertSee('Trial Jalan')->assertSee('Trial Mepet')->assertDontSee('Trial Lewat')->assertDontSee('Trial Suspend');

        $this->actingAs($admin, 'admin')->get('/admin/tenants?saring=ending')->assertOk()
            ->assertSee('Trial habis dalam 3 hari')->assertSee('Trial Mepet')->assertDontSee('Trial Jalan');
        $this->get('/admin/tenants?saring=awaiting')->assertOk()->assertSee('Toko Bayar')->assertDontSee('Bayar Lewat');
        $this->get('/admin')->assertOk()->assertSee('saring=ending', false)->assertSee('saring=awaiting', false)->assertSee('Lewat masa aktif');
    }

    // --- AD-4 ---

    public function test_teks_panjang_di_log_dipotong_dan_aksinya_selesai(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $text = str_repeat('Gangguan QRIS ', 13).'selesai';

        Livewire::test('admin.support')->set('announcementText', $text)->call('saveAnnouncement')
            ->assertHasNoErrors()->assertDispatched('toast');
        $log = AdminActivityLog::where('action', 'announcement.set')->sole();
        $this->assertLessThanOrEqual(120, mb_strlen($log->subject));
        $this->assertStringEndsWith('...', $log->subject);
        $this->assertSame('Pasang pengumuman', $log->label());

        $faq = Faq::create(['question' => str_repeat('Bagaimana? ', 17), 'answer' => 'Begini', 'sort_order' => 1]);
        Livewire::test('admin.faqs')->call('delete', $faq->id);
        $this->assertNull($faq->fresh());
    }

    // --- AD-5 ---

    public function test_laporan_paling_lama_menunggu_tampil_paling_atas(): void
    {
        [$user, $tenant] = $this->store([]);
        $now = now()->startOfSecond();
        for ($i = 1; $i <= 35; $i++) {
            $this->travelTo($now->copy()->subMinutes(100 - $i));
            $t = SupportTicket::open($tenant, $user, 'lainnya', sprintf('Laporan nomor %02d', $i), []);
            $first ??= $t;
        }
        // Pesan susulan tidak menggeser antreannya ke belakang
        $this->travelTo($now);
        $first->messages()->create(['user_id' => $user->id, 'body' => 'Halo?']);
        $first->touch();

        $c = Livewire::actingAs($this->admin(), 'admin')->test('admin.support');
        $this->assertSame('Laporan nomor 01', $c->viewData('tickets')->first()->subject);
        $c->assertSee('Laporan nomor 30')->assertDontSee('Laporan nomor 31')
            ->call('nextPage')->assertSee('Laporan nomor 35')->assertDontSee('Laporan nomor 01')
            ->set('status', 'all')->assertSee('Laporan nomor 01');
    }

    // --- AD-6 ---

    public function test_ganti_sandi_admin_mengeluarkan_perangkat_lain(): void
    {
        $admin = $this->admin();
        $this->admin('lain@tosellba.test');
        Livewire::test('admin.login')->set('email', $admin->email)->set('password', 'password-lama')->call('submit')->assertRedirect(route('admin.dashboard'));
        $this->assertSame($admin->fresh()->sessionStamp(), session(Admin::SESSION_KEY));
        $this->get('/admin/tenants')->assertOk();

        $this->artisan('admin:create', ['email' => $admin->email])
            ->expectsConfirmation("Admin {$admin->email} sudah ada. Ganti kata sandinya?", 'yes')
            ->expectsQuestion('Kata sandi (min. 12 karakter)', 'password-baru-1')
            ->expectsQuestion('Ulangi kata sandi', 'password-baru-1')->assertSuccessful();

        $this->app['auth']->forgetGuards();
        $this->get('/admin/tenants')->assertNotFound();
        $this->get('/admin')->assertRedirect(route('admin.login'));

        Livewire::test('admin.login')->set('email', $admin->email)->set('password', 'password-baru-1')->call('submit')->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/tenants')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->artisan('admin:remove', ['email' => $admin->email, '--force' => true])->assertSuccessful();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/tenants')->assertNotFound();
        $this->assertSame('Hapus admin', AdminActivityLog::where('action', 'admin.remove')->sole()->label());

        // Admin terakhir tidak bisa dihapus: panel tidak punya jalan masuk lain
        $this->artisan('admin:remove', ['email' => 'lain@tosellba.test', '--force' => true])->assertFailed();
        $this->assertSame(1, Admin::count());
    }
}
