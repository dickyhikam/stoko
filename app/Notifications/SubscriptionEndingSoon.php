<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Support\PlanLimits;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionEndingSoon extends Notification
{
    use Queueable;

    public function __construct(public Tenant $tenant, public int $daysLeft) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hari = "{$this->daysLeft} hari lagi";
        $paket = PlanLimits::plan($this->tenant->subscription_plan)['name'] ?? $this->tenant->subscription_plan;
        $sampai = $this->tenant->subscription_ends_at->translatedFormat('j F Y');

        return (new MailMessage)
            ->subject("Paket Tosellba {$this->tenant->name} habis {$hari}")
            ->greeting("Halo {$notifiable->name},")
            ->line("Paket **{$paket}** untuk toko **{$this->tenant->name}** berakhir {$hari}, tanggal **{$sampai}**.")
            ->line($this->tenant->qualifiesForFree()
                ? 'Kalau tidak diperpanjang, toko pindah ke Paket Gratis: kasir tetap jalan, tapi hanya untuk Anda sendiri, jumlah barang dibatasi, dan ada iklan.'
                : 'Kalau tidak diperpanjang, toko ini terkunci sampai berlangganan lagi.')
            ->line('Sisa hari tidak hilang: perpanjangan ditambahkan setelah tanggal berakhir.')
            ->action('Perpanjang Paket', route('more.plan'))
            ->line('Kalau butuh bantuan, balas email ini.')
            ->salutation('Tim Tosellba');
    }
}
