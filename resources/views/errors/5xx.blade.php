@extends('errors.layout')

@section('code'){{ isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : '500' }}@endsection
@section('title', 'Layanan sedang bermasalah')
@section('message', 'Ada gangguan di server kami. Coba lagi beberapa saat lagi.')
@section('icon')<x-icon name="server" stroke="2" />@endsection
@section('actions')
    <button type="button" class="btn btn-primary" onclick="location.reload()">Coba lagi
        <span class="arrow"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span>
    </button>
    <a href="{{ \App\Support\ErrorPage::home(500) }}" class="btn btn-ghost">Ke Beranda</a>
@endsection
