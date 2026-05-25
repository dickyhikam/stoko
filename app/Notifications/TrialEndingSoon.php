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
            ->subject("Trial Stoko {$hari}")
            ->greeting("Halo {$notifiable->name},")
            ->line("Masa coba gratis untuk toko **{$this->tenant->name}** akan habis {$hari}.")
            ->line('Naikkan paket sekarang supaya transaksi tetap lancar.')
            ->action('Pilih Paket', route('more.plan'))
            ->line('Kalau butuh bantuan, balas email ini.')
            ->salutation('Tim Stoko');
    }
}
