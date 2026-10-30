<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Trial / langganan usaha pertama habis: toko tetap jalan di Paket Gratis. */
class MovedToFreePlan extends Notification
{
    use Queueable;

    public function __construct(public Tenant $tenant) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->tenant->name} sekarang memakai Paket Gratis")
            ->greeting("Halo {$notifiable->name},")
            ->line("Masa aktif **{$this->tenant->name}** sudah habis, jadi toko pindah ke Paket Gratis. Kasir tetap bisa dipakai dan semua data aman.")
            ->line('Di Paket Gratis: hanya pemilik yang bisa masuk, maksimal 150 barang, laporan 30 hari terakhir, dan ada iklan.')
            ->action('Buka lagi semua fitur', route('more.plan'))
            ->salutation('Tim Tosellba');
    }
}
