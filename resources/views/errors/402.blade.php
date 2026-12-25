@extends('errors.layout')

@section('code', '402')
@section('title', 'Paket perlu diperpanjang')
@section('message', 'Fitur ini butuh paket aktif. Data toko Anda tetap aman.')
@section('icon')<x-icon name="wallet" stroke="2" />@endsection
@if(isset($exception) && trim($exception->getMessage()) !== '' && ! str_contains($exception->getMessage(), 'could not be found'))
@section('detail'){{ $exception->getMessage() }}@endsection
@endif
@section('actions')
    <a href="{{ route('billing.expired') }}" class="btn btn-primary">Lihat paket
        <span class="arrow"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
    </a>
    <a href="{{ \App\Support\ErrorPage::home(402) }}" class="btn btn-ghost">Ke Beranda</a>
@endsection
