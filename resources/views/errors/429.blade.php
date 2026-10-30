@extends('errors.layout')

@section('code', '429')
@section('title', 'Terlalu banyak permintaan')
@section('message', 'Pelan-pelan dulu ya. Tunggu sebentar sebelum mencoba lagi.')
@section('icon')<x-icon name="hourglass" stroke="2" />@endsection
@php $retry = isset($exception) && method_exists($exception, 'getHeaders') ? ($exception->getHeaders()['Retry-After'] ?? null) : null; @endphp
@if($retry)
@section('detail')Coba lagi dalam {{ (int) $retry >= 60 ? ceil($retry / 60).' menit' : (int) $retry.' detik' }}@endsection
@endif
