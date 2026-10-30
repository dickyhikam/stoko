<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionExpired extends Notification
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
            ->subject("Paket Tosellba {$this->tenant->name} sudah habis")
            ->greeting("Halo {$notifiable->name},")
            ->line("Paket langganan untuk toko **{$this->tenant->name}** sudah habis.")
            ->line('Sementara waktu aplikasi tidak bisa dipakai sampai paket diperpanjang.')
            ->action('Perpanjang Sekarang', route('billing.expired'))
            ->salutation('Tim Tosellba');
    }
}
