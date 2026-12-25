<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Notifications\Concerns\BuildsActionMail;
use App\Notifications\Concerns\DescribesFreePlan;
use App\Support\PlanLimits;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionEndingSoon extends Notification
{
    use BuildsActionMail, DescribesFreePlan, Queueable;

    public function __construct(public Tenant $tenant, public int $daysLeft) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $gratis = \App\Support\PlanLimits::label(\App\Support\PlanLimits::FREE);
        $hari = "{$this->daysLeft} hari lagi";
        $paket = PlanLimits::plan($this->tenant->subscription_plan)['name'] ?? $this->tenant->subscription_plan;
        $sampai = $this->tenant->subscription_ends_at->locale('id')->translatedFormat('l, j F Y');

        return $this->brandMail(
            $notifiable,
            subject: "Paket Tosellba {$this->tenant->name} habis {$hari}",
            heading: "Paket {$paket} berakhir {$hari}",
            lines: [
                "Paket **{$paket}** untuk toko **{$this->tenant->name}** berakhir {$hari}.",
                $this->tenant->qualifiesForFree()
                    ? 'Kalau tidak diperpanjang, toko pindah ke '.$gratis.': kasir tetap jalan, tapi '.$this->freePlanLimits().'.'
                    : 'Kalau tidak diperpanjang, toko ini terkunci sampai berlangganan lagi.',
            ],
            actionText: 'Perpanjang Paket',
            actionUrl: route('more.plan'),
            callout: [
                'icon' => '&#128197;',
                'tone' => $this->daysLeft <= 1 ? 'warning' : 'info',
                'text' => "Berakhir **{$sampai}**. Sisa hari tidak hilang: perpanjangan ditambahkan setelah tanggal berakhir.",
            ],
            footnote: 'Butuh bantuan? Balas email ini atau buka menu Bantuan di aplikasi.',
            showLinkFallback: false,
        );
    }
}
