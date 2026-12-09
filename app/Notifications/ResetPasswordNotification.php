<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsActionMail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Email tautan buat kata sandi baru, berlaku sesuai auth.passwords.users.expire. */
class ResetPasswordNotification extends ResetPassword
{
    use BuildsActionMail;

    public function toMail($notifiable): MailMessage
    {
        return $this->actionMail(
            $notifiable,
            subject: 'Buat kata sandi baru untuk akun Tosellba',
            heading: 'Permintaan ganti kata sandi',
            lines: [
                'Kami menerima permintaan untuk membuat kata sandi baru bagi akun '.$notifiable->getEmailForPasswordReset().'.',
                'Klik tombol di bawah untuk membuat kata sandi baru. Kata sandi lama tetap berlaku sampai Anda menggantinya.',
            ],
            actionText: 'Buat Kata Sandi Baru',
            actionUrl: $this->resetUrl($notifiable),
            expireMinutes: (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
            footnote: 'Tidak merasa meminta ganti kata sandi? Abaikan email ini; kata sandi Anda tidak berubah. Jangan teruskan email ini ke siapa pun, termasuk yang mengaku dari tim Tosellba.',
        );
    }
}
