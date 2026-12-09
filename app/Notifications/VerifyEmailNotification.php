<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsActionMail;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/** Email verifikasi alamat email pemilik toko, berlaku sesuai auth.verification.expire. */
class VerifyEmailNotification extends VerifyEmail
{
    use BuildsActionMail;

    public function toMail($notifiable): MailMessage
    {
        return $this->actionMail(
            $notifiable,
            subject: 'Konfirmasi email akun Tosellba Anda',
            heading: 'Konfirmasi alamat email Anda',
            lines: [
                'Terima kasih sudah mendaftar di Tosellba. Satu langkah lagi: pastikan email ini benar milik Anda.',
                'Email yang terkonfirmasi kami pakai untuk mengirim tautan lupa kata sandi dan pengingat masa paket toko Anda.',
            ],
            actionText: 'Konfirmasi Email',
            actionUrl: $this->verificationUrl($notifiable),
            expireMinutes: (int) config('auth.verification.expire', 1440),
            footnote: 'Tidak merasa mendaftar di Tosellba? Abaikan saja email ini, tidak ada yang berubah pada akun mana pun.',
        );
    }
}
