{{-- "ke halo@…" kalau email kontak sudah diisi di panel admin (Landing › Kontak), selain itu "lewat menu Bantuan".
     Tanpa baris baru di akhir file, supaya titik sesudahnya menempel. --}}
{!! ($email = \App\Support\Site::contactEmail())
    ? 'ke <a href="mailto:'.e($email).'">'.e($email).'</a>'
    : 'lewat menu <a href="'.e(route('support')).'">Lainnya › Bantuan</a> di aplikasi' !!}