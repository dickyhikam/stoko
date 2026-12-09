<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Email bertemplate Tosellba (resources/views/emails/action*.blade.php):
 * sapaan, paragraf, satu tombol, kotak keterangan opsional, catatan kaki opsional.
 * Teks boleh memakai **tebal**; selain itu semua di-escape.
 */
trait BuildsActionMail
{
    /**
     * @param  array<int, string>  $lines
     * @param  array{text: string, tone?: 'info'|'warning', icon?: string}|null  $callout
     */
    protected function brandMail(
        object $notifiable,
        string $subject,
        string $heading,
        array $lines,
        string $actionText,
        string $actionUrl,
        ?array $callout = null,
        ?string $footnote = null,
        bool $showLinkFallback = true,
    ): MailMessage {
        $plain = fn (string $t) => str_replace('**', '', $t);
        $rich = fn (string $t) => new HtmlString(self::richText($t));

        $data = [
            'preheader'        => $plain($lines[0] ?? $heading),
            'heading'          => $heading,
            'greeting'         => 'Halo, '.($notifiable->name ?? 'Kak').'!',
            'lines'            => array_map($rich, $lines),
            'plainLines'       => array_map($plain, $lines),
            'actionText'       => $actionText,
            'actionUrl'        => $actionUrl,
            'callout'          => $callout ? [
                'html'  => $rich($callout['text']),
                'text'  => $plain($callout['text']),
                'tone'  => $callout['tone'] ?? 'info',
                'icon'  => new HtmlString($callout['icon'] ?? ''),
            ] : null,
            'footnote'         => $footnote,
            'showLinkFallback' => $showLinkFallback,
        ];

        return (new MailMessage)
            ->subject($subject)
            ->view(['html' => 'emails.action', 'text' => 'emails.action-text'], $data);
    }

    /** Email tautan sekali pakai (verifikasi, reset kata sandi) dengan keterangan masa berlaku. */
    protected function actionMail(
        object $notifiable,
        string $subject,
        string $heading,
        array $lines,
        string $actionText,
        string $actionUrl,
        int $expireMinutes,
        string $footnote,
    ): MailMessage {
        $until = now()->addMinutes($expireMinutes)->locale('id')->translatedFormat('l, j F Y \p\u\k\u\l H.i').' '.self::zoneLabel();

        return $this->brandMail($notifiable, $subject, $heading, $lines, $actionText, $actionUrl,
            callout: [
                'icon' => '&#9201;',
                'text' => 'Tautan ini berlaku **'.self::durationLabel($expireMinutes)."**, sampai {$until}. Setelah itu tautan tidak bisa dipakai dan Anda perlu meminta yang baru.",
            ],
            footnote: $footnote,
        );
    }

    /** 60 → "60 menit", 90 → "90 menit", 1440 → "24 jam", 150 → "2 jam 30 menit". */
    public static function durationLabel(int $minutes): string
    {
        if ($minutes < 120) {
            return "{$minutes} menit";
        }
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest ? "{$hours} jam {$rest} menit" : "{$hours} jam";
    }

    /** "**x**" → <b>x</b>, sisanya di-escape. */
    private static function richText(string $text): string
    {
        return preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', e($text));
    }

    private static function zoneLabel(): string
    {
        return match (config('app.timezone')) {
            'Asia/Jakarta', 'Asia/Pontianak' => 'WIB',
            'Asia/Makassar'                  => 'WITA',
            'Asia/Jayapura'                  => 'WIT',
            default                          => now()->format('T'),
        };
    }
}
