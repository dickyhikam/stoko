<?php

namespace App\Notifications;

use App\Models\Tenant;
use App\Notifications\Concerns\BuildsActionMail;
use App\Notifications\Concerns\DescribesFreePlan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrialEndingSoon extends Notification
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
        $sampai = $this->tenant->trial_ends_at?->locale('id')->translatedFormat('l, j F Y');

        return $this->brandMail(
            $notifiable,
            subject: "Trial Tosellba {$hari}",
            heading: "Masa coba gratis tinggal {$hari}",
            lines: [
                "Masa coba gratis untuk toko **{$this->tenant->name}** akan habis {$hari}.",
                $this->tenant->qualifiesForFree()
                    ? 'Setelah itu toko pindah ke '.$gratis.': kasir tetap jalan, tapi '.$this->freePlanLimits().'. Naikkan paket supaya kasir & semua fitur tetap terbuka.'
                    : 'Setelah itu toko ini terkunci sampai berlangganan. Naikkan paket sekarang supaya transaksi tetap lancar.',
            ],
            actionText: 'Pilih Paket',
            actionUrl: route('more.plan'),
            callout: $sampai ? [
                'icon' => '&#9203;',
                'tone' => $this->daysLeft <= 1 ? 'warning' : 'info',
                'text' => "Masa coba berakhir **{$sampai}**.",
            ] : null,
            footnote: 'Butuh bantuan memilih paket? Balas email ini atau buka menu Bantuan di aplikasi.',
            showLinkFallback: false,
        );
    }
}
