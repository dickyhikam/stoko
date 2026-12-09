<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Notifications\Concerns\BuildsActionMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionExpired extends Notification
{
    use BuildsActionMail, Queueable;

    public function __construct(public Tenant $tenant) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->brandMail(
            $notifiable,
            subject: "Paket Tosellba {$this->tenant->name} sudah habis",
            heading: 'Paket langganan sudah habis',
            lines: [
                "Paket langganan untuk toko **{$this->tenant->name}** sudah habis.",
                'Sementara waktu aplikasi tidak bisa dipakai sampai paket diperpanjang.',
            ],
            actionText: 'Perpanjang Sekarang',
            actionUrl: route('billing.expired'),
            callout: [
                'icon' => '&#128190;',
                'tone' => 'warning',
                'text' => 'Data penjualan tetap bisa diunduh dari halaman paket habis, dan langsung bisa dipakai lagi begitu paket diperpanjang.',
            ],
            footnote: 'Butuh bantuan? Balas email ini atau buka menu Bantuan di aplikasi.',
            showLinkFallback: false,
        );
    }
}
