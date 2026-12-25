@extends('errors.layout')

@section('code', '401')
@section('title', 'Perlu masuk dulu')
@section('message', 'Halaman ini hanya untuk pengguna yang sudah masuk ke akunnya.')
@section('icon')<x-icon name="lock" stroke="2" />@endsection
@section('actions')
    <a href="{{ \App\Support\ErrorPage::login() }}" class="btn btn-primary">Masuk
        <span class="arrow"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
    </a>
    <a href="{{ \App\Support\ErrorPage::home(401) }}" class="btn btn-ghost">Ke Beranda</a>
@endsection
