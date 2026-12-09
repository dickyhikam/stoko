{{--
    Email Tosellba satu tombol (verifikasi, reset kata sandi, pengingat paket).
    Tabel + gaya inline: banyak aplikasi email (Gmail, Outlook) membuang <style> dan flex/grid.
    Dibangun lewat App\Notifications\Concerns\BuildsActionMail; $lines & $callout['html'] sudah di-escape.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f6f2;-webkit-text-size-adjust:100%;">
    {{-- Teks pratinjau di daftar kotak masuk; tidak tampil di isi email --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f5f6f2;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;font-family:'Plus Jakarta Sans',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0c2629;">

                    {{-- Merek --}}
                    <tr>
                        <td style="padding:0 4px 20px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="36" height="36" align="center" valign="middle" style="width:36px;height:36px;border-radius:18px;background:#0c2629;color:#cdf065;font-size:17px;font-weight:800;line-height:36px;">T</td>
                                    <td style="padding-left:10px;font-size:20px;font-weight:800;letter-spacing:-0.5px;color:#0c2629;">Tosellba<span style="color:#275a60;">.</span></td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Kartu --}}
                    <tr>
                        <td style="background:#ffffff;border-radius:24px;border:1px solid rgba(12,38,41,0.08);padding:36px 32px;">
                            <h1 style="margin:0 0 16px;font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.5px;color:#0c2629;">{{ $heading }}</h1>

                            <p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:#0c2629;">{{ $greeting }}</p>
                            @foreach($lines as $line)
                                <p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:rgba(12,38,41,0.72);">{{ $line }}</p>
                            @endforeach

                            {{-- Tombol --}}
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
                                <tr>
                                    <td align="center" bgcolor="#0c2629" style="border-radius:999px;">
                                        <a href="{{ $actionUrl }}" target="_blank"
                                           style="display:inline-block;padding:15px 30px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:999px;">
                                            {{ $actionText }} &nbsp;<span style="color:#cdf065;">&rarr;</span>
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            {{-- Kotak keterangan: masa berlaku tautan, tanggal paket, dll. --}}
                            @if($callout)
                                @php $warn = $callout['tone'] === 'warning'; @endphp
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td style="background:{{ $warn ? '#fffbeb' : '#f1fad3' }};border:1px solid {{ $warn ? '#fde68a' : '#cdf065' }};border-radius:16px;padding:14px 16px;font-size:14px;line-height:1.5;color:{{ $warn ? '#78350f' : '#123236' }};">
                                            @if((string) $callout['icon'] !== ''){{ $callout['icon'] }}&nbsp; @endif{{ $callout['html'] }}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- Cadangan bila tombol tidak bisa diklik --}}
                            @if($showLinkFallback)
                                <p style="margin:24px 0 6px;font-size:13px;line-height:1.5;color:rgba(12,38,41,0.55);">Tombol tidak bisa diklik? Salin tautan ini ke browser:</p>
                                <p style="margin:0;font-size:12px;line-height:1.5;word-break:break-all;"><a href="{{ $actionUrl }}" target="_blank" style="color:#1b4247;">{{ $actionUrl }}</a></p>
                            @endif

                            @if($footnote)
                                <hr style="border:none;border-top:1px solid rgba(12,38,41,0.08);margin:24px 0 16px;">
                                <p style="margin:0;font-size:13px;line-height:1.6;color:rgba(12,38,41,0.55);">{{ $footnote }}</p>
                            @endif
                        </td>
                    </tr>

                    {{-- Kaki --}}
                    <tr>
                        <td align="center" style="padding:20px 16px 0;font-size:12px;line-height:1.6;color:rgba(12,38,41,0.45);">
                            Email otomatis dari Tosellba.<br>
                            &copy; {{ date('Y') }} Tosellba
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
