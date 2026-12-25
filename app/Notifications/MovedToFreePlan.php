<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Notifications\Concerns\BuildsActionMail;
use App\Notifications\Concerns\DescribesFreePlan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Trial / langganan usaha pertama habis: toko tetap jalan di Paket Gratis. */
class MovedToFreePlan extends Notification
{
    use BuildsActionMail, DescribesFreePlan, Queueable;

    public function __construct(public Tenant $tenant) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $gratis = \App\Support\PlanLimits::label(\App\Support\PlanLimits::FREE);
        return $this->brandMail(
            $notifiable,
            subject: "{$this->tenant->name} sekarang memakai {$gratis}",
            heading: "Toko Anda pindah ke {$gratis}",
            lines: [
                "Masa aktif **{$this->tenant->name}** sudah habis, jadi toko pindah ke {$gratis}. Kasir tetap bisa dipakai dan semua data aman.",
            ],
            actionText: 'Buka Lagi Semua Fitur',
            actionUrl: route('more.plan'),
            callout: [
                'icon' => '&#8505;&#65039;',
                'text' => 'Di '.$gratis.': '.$this->freePlanLimits().'.',
            ],
            footnote: 'Butuh bantuan? Balas email ini atau buka menu Bantuan di aplikasi.',
            showLinkFallback: false,
        );
    }
}
