<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Jejak perubahan oleh super-admin (siapa, kapan, apa). */
class AdminActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['admin_id', 'action', 'subject', 'subject_type', 'subject_id', 'changes', 'ip', 'created_at'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    /** Nama pendek objek di kolom subject_type (bukan nama class, supaya aman di-rename). */
    private const TYPES = [Tenant::class => 'tenant', User::class => 'user'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /** @param  Model|null  $target  toko/akun yang dikenai aksi, untuk riwayat per halaman */
    public static function record(string $action, ?string $subject = null, ?array $changes = null, ?Model $target = null): void
    {
        self::create([
            'admin_id'     => auth('admin')->id(),
            'action'       => $action,
            // Kolomnya 120 huruf; MySQL menolak yang lebih panjang padahal aksinya sudah tersimpan
            'subject'      => $subject === null ? null : Str::limit($subject, 117),
            'subject_type' => $target ? (self::TYPES[$target::class] ?? null) : null,
            'subject_id'   => $target?->getKey(),
            'changes'      => $changes,
            'ip'           => request()->ip(),
            'created_at'   => now(),
        ]);
    }

    /** Label aksi yang mudah dibaca; aksi tanpa label tampil sebagai kodenya. */
    public function label(): string
    {
        $a = $this->action;

        return [
            'tenant.suspend' => 'Suspend toko', 'tenant.activate' => 'Aktifkan toko', 'tenant.extend_trial' => 'Perpanjang trial',
            'user.suspend' => 'Tangguhkan akun', 'user.unsuspend' => 'Aktifkan akun',
            'plans.update' => 'Ubah paket', 'plans.price' => 'Ubah harga paket', 'plans.reset' => 'Reset paket ke bawaan',
            'faq.create' => 'Tambah FAQ', 'faq.update' => 'Ubah FAQ', 'faq.delete' => 'Hapus FAQ', 'faq.import' => 'Salin FAQ bawaan',
            'faq.show' => 'Tampilkan FAQ', 'faq.hide' => 'Sembunyikan FAQ',
            'testimonial.create' => 'Tambah testimoni', 'testimonial.update' => 'Ubah testimoni', 'testimonial.invite' => 'Undang testimoni',
            'testimonial.approve' => 'Setujui testimoni', 'testimonial.reject' => 'Tolak testimoni', 'testimonial.read' => 'Tandai masukan dibaca', 'testimonial.delete' => 'Hapus testimoni',
            'testimonial.show' => 'Tampilkan testimoni', 'testimonial.hide' => 'Sembunyikan testimoni',
            'review_prompt.update' => 'Ubah pengingat penilaian',
            'ad.create' => 'Tambah iklan', 'ad.update' => 'Ubah iklan', 'ad.delete' => 'Hapus iklan',
            'ad.show' => 'Tayangkan iklan', 'ad.hide' => 'Hentikan iklan',
            'voucher.create' => 'Buat voucher', 'voucher.update' => 'Ubah voucher', 'voucher.delete' => 'Hapus voucher',
            'support.reply' => 'Balas laporan', 'support.close' => 'Tandai laporan selesai',
            'announcement.set' => 'Pasang pengumuman', 'announcement.clear' => 'Hapus pengumuman',
            'admin.remove' => 'Hapus admin', 'admin.login' => 'Masuk panel', 'admin.login_failed' => 'Gagal masuk panel', 'admin.logout' => 'Keluar panel',
            'voucher.show' => 'Aktifkan voucher', 'voucher.hide' => 'Nonaktifkan voucher',
        ][$a] ?? (str_starts_with($a, 'landing.') ? 'Ubah landing ('.substr($a, 8).')' : $a);
    }

    /** Warna badge aksi: merah untuk tindakan yang menutup/menghapus. */
    public static function tone(string $a): string
    {
        return match (true) {
            str_contains($a, 'delete') || in_array($a, ['admin.remove', 'admin.login_failed'], true) || str_contains($a, 'reject') || in_array($a, ['tenant.suspend', 'user.suspend'], true) => 'bg-rose-50 text-rose-600',
            str_starts_with($a, 'tenant.') || str_starts_with($a, 'user.') || str_starts_with($a, 'plans.') => 'bg-forest-900 text-zest',
            default => 'bg-canvas text-forest-900/70',
        };
    }

    /** Riwayat aksi admin pada satu toko/akun. */
    public function scopeFor(Builder $q, Model $target): Builder
    {
        return $q->where('subject_type', self::TYPES[$target::class] ?? null)->where('subject_id', $target->getKey());
    }
}
