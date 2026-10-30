<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrialEndingSoon extends Notification
{
    use Queueable;

    public function __construct(public Tenant $tenant, public int $daysLeft) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hari = $this->daysLeft === 1 ? '1 hari lagi' : "{$this->daysLeft} hari lagi";

        return (new MailMessage)
            ->subject("Trial Tosellba {$hari}")
            ->greeting("Halo {$notifiable->name},")
            ->line("Masa coba gratis untuk toko **{$this->tenant->name}** akan habis {$hari}.")
            ->line($this->tenant->qualifiesForFree()
                ? 'Setelah itu toko pindah ke Paket Gratis: kasir tetap jalan, tapi hanya untuk Anda sendiri, maksimal 150 barang, dan ada iklan. Naikkan paket supaya kasir & semua fitur tetap terbuka.'
                : 'Setelah itu toko ini terkunci sampai berlangganan. Naikkan paket sekarang supaya transaksi tetap lancar.')
            ->action('Pilih Paket', route('more.plan'))
            ->line('Kalau butuh bantuan, balas email ini.')
            ->salutation('Tim Tosellba');
    }
}
